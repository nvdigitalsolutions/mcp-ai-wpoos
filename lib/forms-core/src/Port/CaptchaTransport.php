<?php

/**
 * Captcha transport port.
 *
 * The only side effect the ladder needs is one HTTPS call to the provider, so
 * it sits behind a port. The adapter supplies the transport (`wp_remote_post`
 * in WordPress), and the core never learns how the request is made — which is
 * what keeps the package free of I/O.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Port;

/**
 * Calls a captcha provider's verification endpoint.
 */
interface CaptchaTransport
{
    /**
     * Verify one token.
     *
     * Implementations MUST return null (never throw) when the call fails, so
     * the caller can fail closed without catching provider-specific errors.
     *
     * @param string $secret         Provider secret.
     * @param string $token          Client token.
     * @param string $remoteIp       Visitor address, or '' when unknown.
     * @param string $idempotencyKey Retry key; the same value on a retry makes
     *                               the provider treat it as one attempt.
     * @return array<string,mixed>|null Decoded response, or null on transport failure.
     */
    public function verify(string $secret, string $token, string $remoteIp, string $idempotencyKey): ?array;
}
