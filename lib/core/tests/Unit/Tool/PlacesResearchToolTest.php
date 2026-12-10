<?php

/**
 * The research tool: grounding, one completion, defensive JSON parsing.
 *
 * What is pinned: fenced and prose-wrapped JSON both parse, a Google row fills
 * what the model omitted, a Google failure degrades to unaided research, a
 * provider error is passed through, a response with no JSON object is a named
 * error, and only http(s) sources survive.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Tool;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Tests\Support\FakeCompletion;
use Nvoos\Core\Tests\Support\FakeGooglePlacesClient;
use Nvoos\Core\Tool\Places\ResearchPlaceTool;
use PHPUnit\Framework\TestCase;

final class PlacesResearchToolTest extends TestCase
{
    private const CONTEXT = array('user_id' => 1);

    private ErrorFactoryInterface $errors;

    protected function setUp(): void
    {
        $this->errors = $this->createMock(ErrorFactoryInterface::class);

        $this->errors->method('create')->willReturnCallback(
            static fn (string $code, string $message, array $data = array()): array => array(
                'success' => false,
                'error'   => array('code' => $code, 'message' => $message, 'data' => $data),
            )
        );

        $this->errors->method('validationFailed')->willReturnCallback(
            static fn (string $message, array $fields = array()): array => array(
                'success' => false,
                'error'   => array('code' => 'validation_failed', 'message' => $message, 'data' => $fields),
            )
        );

        $this->errors->method('isError')->willReturnCallback(
            static fn (mixed $value): bool => $value instanceof \Throwable
        );
    }

    public function test_a_fenced_json_response_is_parsed(): void
    {
        $completion = $this->completion(
            "```json\n" . json_encode($this->research('Rick\'s Cafe')) . "\n```"
        );

        $result = $this->tool(new FakeGooglePlacesClient(), $completion)->execute(
            array('query' => 'Rick\'s Cafe Negril'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);

        $place = $result['data'];

        $this->assertSame('Rick\'s Cafe', $place['name']);
        $this->assertSame('Sunset bar.', $place['description']);
        $this->assertSame('Negril', $place['city']);
        $this->assertSame(18.36, $place['latitude']);
        $this->assertSame(4.5, $place['rating']);
        $this->assertSame(2, $place['price_level']);
        $this->assertSame(array('Ocean view'), $place['amenities']);
        $this->assertSame(array('https://ricks.example/'), $place['sources'], 'A javascript: URL is dropped.');
        $this->assertSame('fake-model', $place['research_model']);
        $this->assertSame('fake-provider', $place['research_provider']);
        $this->assertStringContainsString('## Place Research Complete', $place['report']);
        $this->assertStringContainsString('https://ricks.example/', $place['report']);
    }

    public function test_json_wrapped_in_prose_is_still_parsed(): void
    {
        $content = 'Here is the result: ' . json_encode($this->research('Sips')) . ' Hope that helps.';

        $result = $this->tool(new FakeGooglePlacesClient(), $this->completion($content))->execute(
            array('query' => 'Sips'),
            self::CONTEXT
        );

        $this->assertTrue($result['success']);
        $this->assertSame('Sips', $result['data']['name']);
    }

    public function test_google_grounding_fills_what_the_model_omitted(): void
    {
        $google = new FakeGooglePlacesClient(
            array(
                array(
                    'googlePlaceId' => 'ChIJ1',
                    'name'          => 'Rick\'s Cafe',
                    'coordinates'   => array('latitude' => 18.4, 'longitude' => -78.2),
                    'phone'         => '+1 876-000-0000',
                    'address'       => array('city' => 'Negril', 'country' => 'JM'),
                ),
            )
        );

        $data = $this->research('Rick\'s Cafe');
        unset($data['latitude'], $data['longitude'], $data['phone'], $data['google_place_id'], $data['country']);

        $result = $this->tool($google, $this->completion((string) json_encode($data)))->execute(
            array('query' => 'Rick\'s Cafe'),
            self::CONTEXT
        );

        $this->assertSame('ChIJ1', $result['data']['google_place_id']);
        $this->assertSame(18.4, $result['data']['latitude']);
        $this->assertSame('+1 876-000-0000', $result['data']['phone']);
        $this->assertSame('JM', $result['data']['country']);
    }

    public function test_a_google_failure_degrades_to_unaided_research(): void
    {
        $google = new FakeGooglePlacesClient(array(), array(), true, new \RuntimeException('quota'));

        $result = $this->tool($google, $this->completion((string) json_encode($this->research('Rick\'s Cafe'))))
            ->execute(array('query' => 'Rick\'s Cafe'), self::CONTEXT);

        $this->assertTrue($result['success']);
        $this->assertSame('Rick\'s Cafe', $result['data']['name']);
    }

    public function test_google_is_not_called_when_disabled(): void
    {
        $google = new FakeGooglePlacesClient(array(array('googlePlaceId' => 'ChIJ1')));

        $this->tool($google, $this->completion((string) json_encode($this->research('Rick\'s Cafe'))))
            ->execute(array('query' => 'Rick\'s Cafe', 'use_google_places' => false), self::CONTEXT);

        $this->assertSame(array(), $google->searches);
    }

    public function test_a_response_without_json_is_a_named_error(): void
    {
        $result = $this->tool(new FakeGooglePlacesClient(), $this->completion('I could not find that place.'))
            ->execute(array('query' => 'Nowhere'), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertSame('research_parse_failed', $result['error']['code']);
    }

    public function test_a_provider_error_is_passed_through(): void
    {
        $failure = new \RuntimeException('No AI provider configured.');

        $result = $this->tool(new FakeGooglePlacesClient(), $this->completion($failure))
            ->execute(array('query' => 'Rick\'s Cafe'), self::CONTEXT);

        $this->assertSame($failure, $result);
    }

    public function test_a_missing_query_is_refused(): void
    {
        $result = $this->tool(new FakeGooglePlacesClient(), $this->completion('{}'))
            ->execute(array(), self::CONTEXT);

        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('query', $result['error']['data']);
    }

    /**
     * @return array<string, mixed>
     */
    private function research(string $name): array
    {
        return array(
            'name'            => $name,
            'description'     => 'Sunset bar.',
            'place_type'      => 'restaurant',
            'street'          => '123 West End Rd',
            'city'            => 'Negril',
            'country'         => 'JM',
            'latitude'        => 18.36,
            'longitude'       => -78.16,
            'phone'           => '+1 876-000-0000',
            'website'         => 'https://ricks.example/',
            'rating'          => 4.5,
            'price_level'     => 2,
            'amenities'       => array('Ocean view'),
            'google_place_id' => 'ChIJ1',
            'sources'         => array('https://ricks.example/', 'javascript:alert(1)'),
        );
    }

    private function completion(mixed $content): FakeCompletion
    {
        if ($content instanceof \Throwable) {
            return new FakeCompletion($content);
        }

        return new FakeCompletion(
            array(
                'content'  => $content,
                'provider' => 'fake-provider',
                'model'    => 'fake-model',
                'usage'    => array(),
                'raw'      => array(),
            )
        );
    }

    private function tool(FakeGooglePlacesClient $google, FakeCompletion $completion): ResearchPlaceTool
    {
        return new ResearchPlaceTool($this->errors, $google, $completion);
    }
}
