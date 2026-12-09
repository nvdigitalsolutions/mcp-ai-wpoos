<?php

/**
 * A parsed OpenAI Embeddings request.
 *
 * Model ids select the provider:
 *
 *  - `nvoos/embeddings/<provider>/<model>` — canonical;
 *  - `embeddings/<provider>/<model>`       — after LiteLLM strips its prefix;
 *  - `<provider>/<model>`                  — same, shorter;
 *  - `<model>`                             — the estate's default provider
 *                                            (`openai`), matching the domain
 *                                            contract's own default.
 *
 * Input is text only: a string or a list of strings. Token-array inputs are
 * refused by name rather than forwarded half-understood.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\OpenAi;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;

final readonly class OpenAiEmbeddingRequest
{
    /**
     * Flow's own embedder batches at 96 and never exceeds it in one call.
     */
    public const MAX_INPUTS = 96;

    private const MAX_INPUT_BYTES = 400000;
    private const MAX_MODEL_LENGTH = 256;
    private const DEFAULT_PROVIDER = 'openai';

    /**
     * @param list<string> $inputs Input texts, in request order.
     */
    private function __construct(
        public string $model,
        public string $provider,
        public string $providerModel,
        public array $inputs,
        public ?int $dimensions,
    ) {
    }

    /**
     * Parse a decoded JSON body.
     *
     * @param mixed $body Decoded request body.
     *
     * @return self|mixed The request, or the host's error object.
     */
    public static function fromArray(mixed $body, ErrorFactoryInterface $errors): mixed
    {
        if (! is_array($body)) {
            return $errors->validationFailed('The request body must be a JSON object.');
        }

        try {
            return self::parse($body);
        } catch (OpenAiRequestException $error) {
            $fieldErrors = '' !== $error->field
                ? array( $error->field => array( $error->getMessage() ) )
                : array();

            return $errors->validationFailed($error->getMessage(), $fieldErrors);
        }
    }

    /**
     * @param array<mixed> $body Decoded request body.
     */
    private static function parse(array $body): self
    {
        $model = isset($body['model']) && is_string($body['model']) ? trim($body['model']) : '';

        if ('' === $model) {
            throw new OpenAiRequestException('The model field is required.', 'model');
        }

        [ $provider, $providerModel ] = self::parseModel($model);

        $inputs = self::normalizeInput($body['input'] ?? null);

        $dimensions = null;

        if (array_key_exists('dimensions', $body) && null !== $body['dimensions']) {
            if (! is_numeric($body['dimensions'])) {
                throw new OpenAiRequestException('dimensions must be an integer.', 'dimensions');
            }

            $dimensions = (int) $body['dimensions'];

            if ($dimensions < 1 || $dimensions > 8192) {
                throw new OpenAiRequestException('dimensions must be between 1 and 8192.', 'dimensions');
            }
        }

        if (array_key_exists('encoding_format', $body) && null !== $body['encoding_format']) {
            if ('float' !== $body['encoding_format']) {
                throw new OpenAiRequestException(
                    'Only float encoding is supported; omit encoding_format or send "float".',
                    'encoding_format'
                );
            }
        }

        return new self($model, $provider, $providerModel, $inputs, $dimensions);
    }

    /**
     * Split a model id into provider and provider-facing model.
     *
     * @return array{0: string, 1: string}
     */
    private static function parseModel(string $model): array
    {
        if (strlen($model) > self::MAX_MODEL_LENGTH) {
            throw new OpenAiRequestException('The model id is too long.', 'model');
        }

        $selector = $model;

        if (0 === strpos($selector, 'nvoos/')) {
            $selector = substr($selector, 6);
        }

        if (0 === strpos($selector, 'embeddings/')) {
            $selector = substr($selector, 11);
        }

        $parts = explode('/', $selector, 2);

        if (2 === count($parts)) {
            [ $provider, $providerModel ] = $parts;

            if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $provider)) {
                throw new OpenAiRequestException('The provider segment is malformed.', 'model');
            }

            if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,190}$/', $providerModel)) {
                throw new OpenAiRequestException('The model segment is malformed.', 'model');
            }

            return array( $provider, $providerModel );
        }

        if (1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/-]{0,190}$/', $selector)) {
            return array( self::DEFAULT_PROVIDER, $selector );
        }

        throw new OpenAiRequestException(
            'The model id must be nvoos/embeddings/<provider>/<model>, <provider>/<model>, or a bare model id.',
            'model'
        );
    }

    /**
     * Normalise `input` to a non-empty list of texts.
     *
     * @return list<string>
     */
    private static function normalizeInput(mixed $raw): array
    {
        if (is_string($raw)) {
            if ('' === trim($raw)) {
                throw new OpenAiRequestException('input must not be empty.', 'input');
            }

            return array( $raw );
        }

        if (! is_array($raw)) {
            throw new OpenAiRequestException('input must be a string or an array of strings.', 'input');
        }

        if (array() === $raw) {
            throw new OpenAiRequestException('input must not be empty.', 'input');
        }

        if (count($raw) > self::MAX_INPUTS) {
            throw new OpenAiRequestException(
                sprintf('At most %d inputs are accepted in one request.', self::MAX_INPUTS),
                'input'
            );
        }

        $inputs = array();
        $bytes  = 0;

        foreach (array_values($raw) as $position => $item) {
            if (! is_string($item)) {
                // An array here is OpenAI's token-array form. Refusing it by
                // name beats forwarding a shape no provider on this estate has
                // been tested with.
                throw new OpenAiRequestException(
                    sprintf('input[%d] must be a string; token arrays are not supported.', $position),
                    'input'
                );
            }

            if ('' === trim($item)) {
                throw new OpenAiRequestException(sprintf('input[%d] must not be empty.', $position), 'input');
            }

            $bytes += strlen($item);

            if ($bytes > self::MAX_INPUT_BYTES) {
                throw new OpenAiRequestException('input exceeds the 400 KB request budget.', 'input');
            }

            $inputs[] = $item;
        }

        return $inputs;
    }
}
