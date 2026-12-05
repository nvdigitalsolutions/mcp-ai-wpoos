<?php

/**
 * Embedding dispatch: the provider call, the OpenAI envelope, and its errors.
 *
 * @package Nvoos\Core\Tests
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\OpenAi;

use Nvoos\Core\Application\OpenAi\OpenAiEmbeddingDispatcher;
use Nvoos\Core\Application\OpenAi\OpenAiEmbeddingRequest;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiEmbeddingDispatcherTest extends TestCase
{
    public function test_returns_the_openai_list_envelope(): void
    {
        $captured = array();
        $http     = $this->http(
            new HttpResponse(200, json_encode(array(
                'object' => 'list',
                'data'   => array(
                    array( 'object' => 'embedding', 'index' => 0, 'embedding' => array( 0.1, 0.2, 0.3 ) ),
                    array( 'object' => 'embedding', 'index' => 1, 'embedding' => array( 0.4, 0.5, 0.6 ) ),
                ),
                'usage'  => array( 'prompt_tokens' => 8, 'total_tokens' => 8 ),
            )), array()),
            $captured
        );

        $dispatcher = new OpenAiEmbeddingDispatcher($http, $this->settings(true), new ArrayErrorFactory());

        $body = $dispatcher->dispatch($this->request());

        $this->assertIsArray($body);
        $this->assertSame('list', $body['object']);
        $this->assertSame('nvoos/embeddings/openai/text-embedding-3-small', $body['model']);
        $this->assertSame(8, $body['usage']['prompt_tokens']);
        $this->assertCount(2, $body['data']);
        $this->assertSame(array( 0.1, 0.2, 0.3 ), $body['data'][0]['embedding']);
        $this->assertSame(1, $body['data'][1]['index']);

        $this->assertSame('POST', $captured['method']);
        $this->assertSame('https://api.example.test/v1/embeddings', $captured['url']);
        $this->assertSame('Bearer sk-test', $captured['headers']['Authorization']);
        $this->assertSame('application/json', $captured['headers']['Content-Type']);
        $this->assertSame(
            array(
                'model' => 'text-embedding-3-small',
                'input' => array( 'alpha', 'beta' ),
            ),
            json_decode((string) $captured['body'], true)
        );
    }

    public function test_passes_dimensions_through(): void
    {
        $captured = array();
        $http     = $this->http(
            new HttpResponse(200, json_encode(array(
                'data' => array(
                    array( 'index' => 0, 'embedding' => array( 0.1 ) ),
                    array( 'index' => 1, 'embedding' => array( 0.2 ) ),
                ),
            )), array()),
            $captured
        );

        $dispatcher = new OpenAiEmbeddingDispatcher($http, $this->settings(true), new ArrayErrorFactory());
        $request    = $this->request(array( 'dimensions' => 256 ));

        $dispatcher->dispatch($request);

        $decoded = json_decode((string) $captured['body'], true);

        $this->assertSame(256, $decoded['dimensions']);
    }

    public function test_refuses_a_provider_without_an_api_key(): void
    {
        $captured = array();
        $http     = $this->http(new HttpResponse(200, '{}'), $captured);

        $dispatcher = new OpenAiEmbeddingDispatcher($http, $this->settings(false), new ArrayErrorFactory());

        $result = $dispatcher->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('provider_not_configured', $result['error']['code']);
        $this->assertSame(503, $result['error']['data']['status']);
        $this->assertArrayNotHasKey('method', $captured);
    }

    public function test_refuses_an_incompatible_provider(): void
    {
        $captured = array();
        $http     = $this->http(new HttpResponse(200, '{}'), $captured);

        $dispatcher = new OpenAiEmbeddingDispatcher($http, $this->settings(true), new ArrayErrorFactory());
        $request    = OpenAiEmbeddingRequest::fromArray(
            array(
                'model' => 'nvoos/embeddings/gemini/text-embedding-004',
                'input' => 'hello',
            ),
            new ArrayErrorFactory()
        );

        $this->assertInstanceOf(OpenAiEmbeddingRequest::class, $request);

        $result = $dispatcher->dispatch($request);

        $this->assertIsArray($result);
        $this->assertSame('unsupported_provider', $result['error']['code']);
        $this->assertSame(400, $result['error']['data']['status']);
        $this->assertArrayNotHasKey('method', $captured);
    }

    public function test_maps_a_rate_limit(): void
    {
        $captured = array();
        $http     = $this->http(new HttpResponse(429, '{}'), $captured);

        $dispatcher = new OpenAiEmbeddingDispatcher($http, $this->settings(true), new ArrayErrorFactory());

        $result = $dispatcher->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('rate_limited', $result['error']['code']);
        $this->assertSame(429, $result['error']['data']['status']);
    }

    public function test_maps_an_upstream_failure_without_echoing_the_key(): void
    {
        $captured = array();
        $http     = $this->http(new HttpResponse(500, 'upstream exploded sk-secret'), $captured);

        $dispatcher = new OpenAiEmbeddingDispatcher($http, $this->settings(true), new ArrayErrorFactory());

        $result = $dispatcher->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('upstream_error', $result['error']['code']);
        $this->assertStringNotContainsString('sk-test', $result['error']['message']);
    }

    public function test_refuses_a_partial_vector_response(): void
    {
        $captured = array();
        $http     = $this->http(
            new HttpResponse(200, json_encode(array(
                'data' => array( array( 'index' => 0, 'embedding' => array( 0.1 ) ) ),
            )), array()),
            $captured
        );

        $dispatcher = new OpenAiEmbeddingDispatcher($http, $this->settings(true), new ArrayErrorFactory());

        $result = $dispatcher->dispatch($this->request());

        $this->assertIsArray($result);
        $this->assertSame('invalid_response', $result['error']['code']);
    }

    /**
     * @param array<string, mixed> $overrides Body overrides.
     */
    private function request(array $overrides = array()): OpenAiEmbeddingRequest
    {
        $request = OpenAiEmbeddingRequest::fromArray(
            array_merge(
                array(
                    'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
                    'input' => array( 'alpha', 'beta' ),
                ),
                $overrides
            ),
            new ArrayErrorFactory()
        );

        if (! $request instanceof OpenAiEmbeddingRequest) {
            $this->fail('Expected a parsed embedding request.');
        }

        return $request;
    }

    private function settings(bool $withKey): SettingsStoreInterface
    {
        $settings = $this->createMock(SettingsStoreInterface::class);
        $settings->method('getApiKey')->willReturn($withKey ? 'sk-test' : null);
        $settings->method('getApiBaseUrl')->willReturn('https://api.example.test/v1');

        return $settings;
    }

    /**
     * @param array<string, mixed> $captured Receives the HTTP call.
     */
    private function http(HttpResponse $response, array &$captured): HttpClientInterface
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->method('send')->willReturnCallback(
            static function (string $method, string $url, array $headers = array(), ?string $body = null) use (&$captured, $response): HttpResponse {
                $captured = array(
                    'method'  => $method,
                    'url'     => $url,
                    'headers' => $headers,
                    'body'    => $body,
                );

                return $response;
            }
        );

        return $http;
    }
}
