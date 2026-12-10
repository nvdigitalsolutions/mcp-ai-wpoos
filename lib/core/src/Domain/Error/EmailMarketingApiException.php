<?php

/**
 * A transactional-email API call that did not produce a usable send.
 *
 * Same contract as `CloudwaysApiException`: the provider's own classification
 * travels with the message so a tool can pass a code and an HTTP status to the
 * caller without embedding either in prose. A missing credential is a
 * configuration error, not a network one, and stays distinguishable.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Error;

class EmailMarketingApiException extends \RuntimeException
{
    /**
     * @param string               $message    Human-readable reason.
     * @param string               $errorCode  One of the `<provider>_*` codes.
     * @param int                  $statusCode HTTP status, or 0 when no response arrived.
     * @param array<string, mixed> $payload    Decoded error body, when there was one.
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'email_marketing_api_error',
        public readonly int $statusCode = 0,
        public readonly array $payload = array(),
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
