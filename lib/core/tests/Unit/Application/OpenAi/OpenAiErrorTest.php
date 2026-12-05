<?php

/**
 * Host error → OpenAI error envelope.
 *
 * @package Nvoos\Core\Tests
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\OpenAi;

use Nvoos\Core\Application\OpenAi\OpenAiError;
use Nvoos\Core\Tests\Support\ArrayErrorFactory;
use PHPUnit\Framework\TestCase;

final class OpenAiErrorTest extends TestCase
{
    public function test_maps_validation_failed_to_400(): void
    {
        $errors = new ArrayErrorFactory();
        $mapped = OpenAiError::fromError(
            $errors->validationFailed('The model field is required.', array( 'model' => array( 'Required.' ) )),
            $errors
        );

        $this->assertSame(400, $mapped['status']);
        $this->assertSame('invalid_request_error', $mapped['body']['error']['type']);
        $this->assertSame('model', $mapped['body']['error']['param']);
        $this->assertSame('validation_failed', $mapped['body']['error']['code']);
        $this->assertSame('The model field is required.', $mapped['body']['error']['message']);
    }

    public function test_maps_not_found_to_404(): void
    {
        $errors = new ArrayErrorFactory();
        $mapped = OpenAiError::fromError($errors->notFound('No model.'), $errors);

        $this->assertSame(404, $mapped['status']);
        $this->assertSame('not_found_error', $mapped['body']['error']['type']);
    }

    public function test_maps_rate_limited_to_429_with_retry_after(): void
    {
        $errors = new ArrayErrorFactory();
        $mapped = OpenAiError::fromError($errors->rateLimited('Slow down.', 7), $errors);

        $this->assertSame(429, $mapped['status']);
        $this->assertSame('rate_limit_error', $mapped['body']['error']['type']);
        $this->assertSame('7', $mapped['headers']['Retry-After']);
    }

    public function test_keeps_a_status_from_the_error_payload(): void
    {
        $errors = new ArrayErrorFactory();
        $mapped = OpenAiError::fromError(
            $errors->create('provider_down', 'Upstream is unavailable.', array( 'status' => 503 )),
            $errors
        );

        $this->assertSame(503, $mapped['status']);
        $this->assertSame('server_error', $mapped['body']['error']['type']);
        $this->assertSame('provider_down', $mapped['body']['error']['code']);
    }

    public function test_redacts_credentials_from_the_message(): void
    {
        $errors = new ArrayErrorFactory();
        $mapped = OpenAiError::fromError(
            $errors->create(
                'upstream_error',
                'Rejected key sk-abcdefgh12345678, Bearer abcdefgh12345678, cred_42.super-secret and AIzaABCDEFGHIJKLMNOPQRSTUVWX.'
            ),
            $errors
        );

        $message = $mapped['body']['error']['message'];

        $this->assertStringNotContainsString('sk-abcdefgh12345678', $message);
        $this->assertStringNotContainsString('super-secret', $message);
        $this->assertStringNotContainsString('AIzaABCDEFGHIJKLMNOPQRSTUVWX', $message);
        $this->assertStringContainsString('sk-[redacted]', $message);
        $this->assertStringContainsString('Bearer [redacted]', $message);
        $this->assertStringContainsString('cred_[redacted]', $message);
    }

    public function test_leaves_ordinary_text_alone(): void
    {
        $errors = new ArrayErrorFactory();
        $mapped = OpenAiError::fromError(
            $errors->create('upstream_error', 'The model gpt-4.1 is not available; try again later.'),
            $errors
        );

        $this->assertSame(
            'The model gpt-4.1 is not available; try again later.',
            $mapped['body']['error']['message']
        );
    }

    public function test_defaults_to_500(): void
    {
        $errors = new ArrayErrorFactory();
        $mapped = OpenAiError::fromError($errors->create('mystery', 'Something happened.'), $errors);

        $this->assertSame(500, $mapped['status']);
        $this->assertSame('server_error', $mapped['body']['error']['type']);
    }
}
