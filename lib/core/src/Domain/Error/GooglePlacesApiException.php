<?php

/**
 * A Google Places API (New) call that did not produce a usable resource.
 *
 * The legacy Places API answered HTTP 200 with a `status` of `REQUEST_DENIED`
 * or `OVER_QUERY_LIMIT` in the body, so WordPress never saw an HTTP failure and
 * every client re-invented the discriminator. Places API (New) returns a real
 * non-2xx and puts the discriminator in `error.status` (`INVALID_ARGUMENT`,
 * `PERMISSION_DENIED`, `RESOURCE_EXHAUSTED`), which this exception carries
 * beside the HTTP status so a caller can decide whether a retry could help.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Error;

class GooglePlacesApiException extends \RuntimeException
{
    /**
     * @param string               $message    Human-readable reason.
     * @param string               $errorCode  One of the `google_places_*` codes.
     * @param int                  $statusCode HTTP status, or 0 when no response arrived.
     * @param string               $apiCode    Google's own `error.status`, or ''.
     * @param int                  $retryAfter Seconds the server asked the caller to wait, or 0.
     * @param array<string, mixed> $payload    Decoded response body, when there was one.
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'google_places_api_error',
        public readonly int $statusCode = 0,
        public readonly string $apiCode = '',
        public readonly int $retryAfter = 0,
        public readonly array $payload = array(),
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /**
     * Whether retrying the same request could succeed.
     *
     * A rate limit clears; an invalid argument never does. The distinction is
     * the one a batch tool needs, because it decides whether to stop the run or
     * record the item and continue.
     */
    public function isTransient(): bool
    {
        return in_array(
            $this->errorCode,
            array('google_places_rate_limited', 'google_places_unavailable'),
            true
        );
    }
}
