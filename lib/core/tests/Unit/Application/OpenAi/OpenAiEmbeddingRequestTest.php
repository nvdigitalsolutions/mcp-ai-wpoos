<?php

/**
 * Embedding request parsing: selectors, input shapes, and the batch cap.
 *
 * @package Nvoos\Core\Tests
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\OpenAi;

use Nvoos\Core\Application\OpenAi\OpenAiEmbeddingRequest;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiEmbeddingRequestTest extends TestCase
{
    public function test_parses_the_canonical_selector(): void
    {
        $request = $this->request(
            array(
                'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
                'input' => 'hello',
            )
        );

        $this->assertInstanceOf(OpenAiEmbeddingRequest::class, $request);
        $this->assertSame('openai', $request->provider);
        $this->assertSame('text-embedding-3-small', $request->providerModel);
        $this->assertSame(array( 'hello' ), $request->inputs);
        $this->assertNull($request->dimensions);
    }

    public function test_accepts_the_litellm_stripped_and_short_forms(): void
    {
        foreach (
            array(
            'embeddings/openai/text-embedding-3-small',
            'openai/text-embedding-3-small',
            ) as $model
        ) {
            $request = $this->request(array( 'model' => $model, 'input' => array( 'a' ) ));

            $this->assertInstanceOf(OpenAiEmbeddingRequest::class, $request);
            $this->assertSame('openai', $request->provider);
            $this->assertSame('text-embedding-3-small', $request->providerModel);
        }
    }

    public function test_a_bare_model_uses_the_default_provider(): void
    {
        $request = $this->request(
            array(
                'model' => 'text-embedding-3-large',
                'input' => array( 'a', 'b' ),
            )
        );

        $this->assertInstanceOf(OpenAiEmbeddingRequest::class, $request);
        $this->assertSame('openai', $request->provider);
        $this->assertSame('text-embedding-3-large', $request->providerModel);
        $this->assertSame(array( 'a', 'b' ), $request->inputs);
    }

    public function test_refuses_more_than_the_batch_cap(): void
    {
        $result = $this->request(
            array(
                'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
                'input' => array_fill(0, OpenAiEmbeddingRequest::MAX_INPUTS + 1, 'x'),
            )
        );

        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
        $this->assertArrayHasKey('input', $result['error']['data']['errors']);
    }

    public function test_refuses_token_array_inputs(): void
    {
        $result = $this->request(
            array(
                'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
                'input' => array( array( 1, 2, 3 ) ),
            )
        );

        $this->assertIsArray($result);
        $this->assertStringContainsString('token arrays are not supported', $result['error']['message']);
    }

    public function test_refuses_a_non_float_encoding(): void
    {
        $result = $this->request(
            array(
                'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
                'input' => 'hello',
                'encoding_format' => 'base64',
            )
        );

        $this->assertIsArray($result);
        $this->assertSame('validation_failed', $result['error']['code']);
    }

    public function test_validates_dimensions(): void
    {
        $ok = $this->request(
            array(
                'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
                'input' => 'hello',
                'dimensions' => 256,
            )
        );

        $this->assertInstanceOf(OpenAiEmbeddingRequest::class, $ok);
        $this->assertSame(256, $ok->dimensions);

        $bad = $this->request(
            array(
                'model' => 'nvoos/embeddings/openai/text-embedding-3-small',
                'input' => 'hello',
                'dimensions' => 0,
            )
        );

        $this->assertIsArray($bad);
        $this->assertSame('validation_failed', $bad['error']['code']);
    }

    public function test_requires_a_model_and_input(): void
    {
        $noModel = $this->request(array( 'input' => 'hello' ));
        $this->assertIsArray($noModel);
        $this->assertStringContainsString('model', $noModel['error']['message']);

        $noInput = $this->request(array( 'model' => 'nvoos/embeddings/openai/text-embedding-3-small' ));
        $this->assertIsArray($noInput);
        $this->assertStringContainsString('input', $noInput['error']['message']);
    }

    /**
     * @param array<string, mixed> $body Request body.
     *
     * @return OpenAiEmbeddingRequest|mixed
     */
    private function request(array $body): mixed
    {
        return OpenAiEmbeddingRequest::fromArray($body, new ArrayErrorFactory());
    }
}
