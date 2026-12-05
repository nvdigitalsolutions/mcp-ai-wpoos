<?php

/**
 * A Frappe call that did not produce a usable payload.
 *
 * Mirrors `GtmetrixApiException`: the core error code a tool can put in its
 * envelope, the HTTP status, and Frappe's own error type are kept apart. The
 * upstream body is never used as the message — it can contain a document, a
 * traceback, or a reflected credential.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Error;

class FrappeApiException extends \RuntimeException
{
    /**
     * @param string               $message    Human-readable reason.
     * @param string               $errorCode  One of the `frappe_*` codes.
     * @param int                  $statusCode HTTP status, or 0 when no response arrived.
     * @param string               $apiCode    Frappe's own error type (`PermissionError`), or ''.
     * @param int                  $retryAfter Seconds the server asked the caller to wait, or 0.
     * @param array<string, mixed> $payload    Safe, structured context (never the raw body).
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'frappe_upstream_error',
        public readonly int $statusCode = 0,
        public readonly string $apiCode = '',
        public readonly int $retryAfter = 0,
        public readonly array $payload = array(),
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
