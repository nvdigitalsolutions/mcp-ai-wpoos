<?php

/**
 * Research a place from a grounded prompt and one model completion.
 *
 * Port of `WP_MCP_AI_Tool_Research_Place` (Proposal 164 §164.193).
 *
 * ## What this port keeps
 *
 * Google Places is used as ground truth when a key is configured and
 * `use_google_places` is true; the model is asked for the same JSON vocabulary
 * the WordPress tool requests; the result is returned ready for `create_place`
 * (or `import_places`) with a markdown report and the sources the model cited.
 *
 * ## Corrections and reductions
 *
 * 1. **One completion, through the runtime's router.** WordPress resolved a
 *    provider by probing credential classes and built a client by hand. Here
 *    `CompletionInterface` delegates to `ProviderRouter`, so provider choice,
 *    health and model fallback stay in one place.
 * 2. **Google failure is not research failure.** An unconfigured or failing
 *    Places lookup is ignored and the model researches unaided, as the
 *    reference silently did.
 * 3. **The JSON is parsed defensively.** A fenced block, or the first balanced
 *    `{…}` span, is accepted; prose before or after the object does not fail
 *    the tool. A response with no JSON object is a named error.
 * 4. **No 24-hour object-cache entry.** The reference cached by query for a
 *    day; a tool result that says when it was researched is cacheable by the
 *    caller, and a hidden day-old entry is a surprise a directory cannot
 *    afford.
 * 5. **`edit_posts`, not `read`.** The reference's `execute()` checked `read`
 *    while it spends tokens and writes nothing; `PlaceToolCatalog` freezes
 *    `edit_posts`, which is what this port enforces.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Places;

use Nvoos\Core\Domain\Contract\CompletionInterface;
use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\GooglePlacesClientInterface;
use Nvoos\Core\Tool\AbstractTool;

final class ResearchPlaceTool extends AbstractTool
{
    public function __construct(
        ErrorFactoryInterface $errors,
        private readonly GooglePlacesClientInterface $google,
        private readonly CompletionInterface $completion,
    ) {
        parent::__construct($errors);
    }

    public function getSlug(): string
    {
        return 'research_place';
    }

    public function getName(): string
    {
        return 'Research Place';
    }

    public function getDescription(): string
    {
        return 'Researches a place, attraction or business with Google Places grounding and one model completion, returning name, description, type, address and components, coordinates, contact details, hours, rating, amenities, Google place id and cited sources, ready for create_place or import_places.';
    }

    public function getRequiredCapability(): string
    {
        return 'edit_posts';
    }

    public function getParametersSchema(): array
    {
        return array(
            'type'                 => 'object',
            'properties'           => array(
                'query'             => array(
                    'type'        => 'string',
                    'description' => 'The place to research (for example "Eiffel Tower Paris").',
                ),
                'include_details'   => array(
                    'type'        => 'boolean',
                    'description' => 'Ask for hours, rating, price level, amenities and the Google place id.',
                    'default'     => true,
                ),
                'use_google_places' => array(
                    'type'        => 'boolean',
                    'description' => 'Use Google Places as grounding when a key is configured.',
                    'default'     => true,
                ),
            ),
            'required'             => array('query'),
            'additionalProperties' => false,
        );
    }

    public function execute(array $arguments = array(), array $context = array()): mixed
    {
        $this->authorize($context, 'edit_posts');

        $query = $this->stringParam($arguments, 'query');

        if ('' === $query) {
            return $this->errors->validationFailed(
                'A research query is required.',
                array('query' => array('Provide the place to research.'))
            );
        }

        $includeDetails = $this->boolParam($arguments, 'include_details', true);
        $useGoogle      = $this->boolParam($arguments, 'use_google_places', true);

        $grounding = $useGoogle ? $this->grounding($query) : null;

        $completion = $this->completion->complete(
            array(
                array(
                    'role'    => 'system',
                    'content' => 'You research places, attractions and businesses. Reply with a single valid JSON object and nothing else. Use only facts you can support, and cite the sources.',
                ),
                array(
                    'role'    => 'user',
                    'content' => $this->prompt($query, $grounding, $includeDetails),
                ),
            ),
            array(
                'temperature' => 0.2,
                'max_tokens'  => 2000,
            )
        );

        if ($this->errors->isError($completion)) {
            return $completion;
        }

        $content = is_array($completion) && is_string($completion['content'] ?? null)
            ? $completion['content']
            : '';

        if ('' === trim($content)) {
            return $this->errors->create(
                'research_empty_response',
                'The model returned no content.',
                array('status' => 502)
            );
        }

        $data = $this->decode($content);

        if (null === $data) {
            return $this->errors->create(
                'research_parse_failed',
                'The model response did not contain a JSON object.',
                array('status' => 502)
            );
        }

        $place = $this->placeData($query, $data, $grounding, $completion);

        return $this->success(
            sprintf('Research complete for %s.', $place['name']),
            $place
        );
    }

    /**
     * A Google Places row for grounding, or null when unavailable.
     *
     * @return array<string, mixed>|null
     */
    private function grounding(string $query): ?array
    {
        if (! $this->google->isConfigured()) {
            return null;
        }

        try {
            $rows = $this->google->searchText($query, null, 1500, null, 1);
        } catch (\Throwable) {
            // Grounding is an aid; research still runs without it.
            return null;
        }

        return $rows[0] ?? null;
    }

    /**
     * The research prompt, with the same fields the reference asks for.
     *
     * @param array<string, mixed>|null $grounding Google row, when any.
     */
    private function prompt(string $query, ?array $grounding, bool $includeDetails): string
    {
        $prompt = "Research comprehensive information about this place, attraction or business:\n\n";
        $prompt .= 'Query: ' . $query . "\n\n";

        if (null !== $grounding) {
            $encoded = json_encode($grounding, JSON_PRETTY_PRINT);

            if (false !== $encoded) {
                $prompt .= "Reference data from Google Places (verify, do not copy blindly):\n";
                $prompt .= $encoded . "\n\n";
            }
        }

        $prompt .= "Return one JSON object with these keys:\n";
        $prompt .= "- name, description (200-500 words), place_type, address, street, city, state, country, postal_code\n";
        $prompt .= "- latitude, longitude, phone, email, website\n";

        if ($includeDetails) {
            $prompt .= "- business_hours (map of day to \"09:00-17:00\" or \"closed\"), rating (0-5), price_level (1-4), amenities (list), google_place_id\n";
        }

        $prompt .= "- sources (list of the URLs you used)\n\n";
        $prompt .= "Use null for a fact you cannot support. Do not wrap the JSON in prose.\n";

        return $prompt;
    }

    /**
     * Decode a JSON object from the model text.
     *
     * @return array<string, mixed>|null
     */
    private function decode(string $content): ?array
    {
        $json = null;

        if (1 === preg_match('/```(?:json)?\s*(.*?)\s*```/s', $content, $matches)) {
            $json = $matches[1];
        } else {
            $start = strpos($content, '{');
            $end   = strrpos($content, '}');

            if (false !== $start && false !== $end && $end > $start) {
                $json = substr($content, $start, $end - $start + 1);
            }
        }

        if (null === $json) {
            return null;
        }

        $decoded = json_decode($json, true);

        if (JSON_ERROR_NONE !== json_last_error() || ! is_array($decoded) || array_is_list($decoded)) {
            return null;
        }

        return $decoded;
    }

    /**
     * The reference's place payload, with Google filling anything the model omitted.
     *
     * @param array<string, mixed>      $data      Decoded model JSON.
     * @param array<string, mixed>|null $grounding Google row, when any.
     * @param array<string, mixed>      $completion Completion envelope.
     *
     * @return array<string, mixed>
     */
    private function placeData(string $query, array $data, ?array $grounding, array $completion): array
    {
        $google = null === $grounding ? array() : $grounding;

        $name = $this->text($data, 'name') ?? $query;

        $street = $this->text($data, 'street');
        $city   = $this->text($data, 'city');
        $state  = $this->text($data, 'state');
        $postal = $this->text($data, 'postal_code');
        $country = $this->text($data, 'country');

        if (isset($google['address']) && is_array($google['address'])) {
            $street  ??= $google['address']['street'] ?? null;
            $city    ??= $google['address']['city'] ?? null;
            $state   ??= $google['address']['state'] ?? null;
            $postal  ??= $google['address']['postalCode'] ?? null;
            $country ??= $google['address']['country'] ?? null;
        }

        $place = array(
            'success'           => true,
            'query'             => $query,
            'name'              => $name,
            'description'       => $this->text($data, 'description') ?? '',
            'place_type'        => $this->text($data, 'place_type') ?? '',
            'address'           => $this->text($data, 'address') ?? '',
            'street'            => (string) ( $street ?? '' ),
            'city'              => (string) ( $city ?? '' ),
            'state'             => (string) ( $state ?? '' ),
            'country'           => (string) ( $country ?? '' ),
            'postal_code'       => (string) ( $postal ?? '' ),
            'latitude'          => $this->number($data, 'latitude') ?? ( isset($google['coordinates']['latitude']) ? (float) $google['coordinates']['latitude'] : null ),
            'longitude'         => $this->number($data, 'longitude') ?? ( isset($google['coordinates']['longitude']) ? (float) $google['coordinates']['longitude'] : null ),
            'phone'             => $this->text($data, 'phone') ?? ( isset($google['phone']) ? (string) $google['phone'] : '' ),
            'email'             => $this->text($data, 'email') ?? '',
            'website'           => $this->text($data, 'website') ?? ( isset($google['website']) ? (string) $google['website'] : '' ),
            'rating'            => $this->number($data, 'rating') ?? ( isset($google['rating']) ? (float) $google['rating'] : null ),
            'price_level'       => $this->integer($data, 'price_level') ?? ( isset($google['priceLevel']) ? (int) $google['priceLevel'] : null ),
            'business_hours'    => is_array($data['business_hours'] ?? null) ? $data['business_hours'] : array(),
            'amenities'         => $this->listOf($data['amenities'] ?? null),
            'google_place_id'   => $this->text($data, 'google_place_id') ?? ( isset($google['googlePlaceId']) ? (string) $google['googlePlaceId'] : '' ),
            'sources'           => $this->urls($data['sources'] ?? null),
            'researched_at'     => gmdate('Y-m-d\TH:i:s\Z'),
            'research_model'    => is_string($completion['model'] ?? null) ? $completion['model'] : '',
            'research_provider' => is_string($completion['provider'] ?? null) ? $completion['provider'] : '',
        );

        $place['report'] = $this->report($place);

        return $place;
    }

    /**
     * The markdown summary the reference returns beside the data.
     *
     * @param array<string, mixed> $place Place payload.
     */
    private function report(array $place): string
    {
        $lines = array('## Place Research Complete', '');

        $lines[] = '**Name:** ' . (string) $place['name'];

        if ('' !== $place['place_type']) {
            $lines[] = '**Type:** ' . ucwords(str_replace('_', ' ', (string) $place['place_type']));
        }

        if (null !== $place['rating']) {
            $lines[] = '**Rating:** ' . $place['rating'] . ' / 5.0';
        }

        $address = implode(
            ', ',
            array_filter(
                array($place['street'], $place['city'], $place['state'], $place['postal_code'], $place['country']),
                static fn (string $part): bool => '' !== $part
            )
        );

        if ('' !== $address) {
            $lines[] = '**Address:** ' . $address;
        }

        if ('' !== $place['google_place_id']) {
            $lines[] = '**Google place id:** ' . $place['google_place_id'];
        }

        if (array() !== $place['sources']) {
            $lines[] = '**Sources:**';
            $lines[] = '';

            foreach ($place['sources'] as $source) {
                $lines[] = '- ' . $source;
            }
        }

        if ('' !== $place['description']) {
            $lines[] = '';
            $lines[] = (string) $place['description'];
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $item Payload.
     */
    private function text(array $item, string $key): ?string
    {
        if (! isset($item[ $key ]) || ! is_scalar($item[ $key ])) {
            return null;
        }

        $value = trim((string) $item[ $key ]);

        return '' === $value ? null : $value;
    }

    /**
     * @param array<string, mixed> $item Payload.
     */
    private function number(array $item, string $key): ?float
    {
        if (! isset($item[ $key ]) || ! is_numeric($item[ $key ])) {
            return null;
        }

        $value = (float) $item[ $key ];

        return is_finite($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $item Payload.
     */
    private function integer(array $item, string $key): ?int
    {
        $value = $this->number($item, $key);

        return null === $value ? null : (int) $value;
    }

    /**
     * @return list<string>
     */
    private function listOf(mixed $value): array
    {
        if (! is_array($value)) {
            return array();
        }

        $list = array();

        foreach ($value as $entry) {
            if (is_scalar($entry)) {
                $entry = trim((string) $entry);

                if ('' !== $entry) {
                    $list[] = $entry;
                }
            }
        }

        return array_values(array_unique($list));
    }

    /**
     * Valid http(s) URLs from a list.
     *
     * @return list<string>
     */
    private function urls(mixed $value): array
    {
        $urls = array();

        foreach ($this->listOf($value) as $url) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

            if (in_array($scheme, array('http', 'https'), true)) {
                $urls[] = $url;
            }
        }

        return $urls;
    }
}
