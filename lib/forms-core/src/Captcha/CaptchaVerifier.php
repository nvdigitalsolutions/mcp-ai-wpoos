<?php

/**
 * Captcha verifier contract — provider-neutral.
 *
 * The ladder only needs three answers, and none of them mention a vendor:
 *
 *   * did the provider accept this token, for this origin?
 *   * is the response as trustworthy as it claims (action/hostname/score pin)?
 *   * is a failure ordinary enough that the user should simply retry?
 *
 * Everything vendor-specific — Turnstile's `action`, reCAPTCHA v3's score
 * threshold, hCaptcha's lack of an action, Friendly Captcha's sitekey-only
 * handshake — belongs in an implementation of this interface, not in the gate
 * and not in `IngressConfig`.
 *
 * **Adding a provider** is therefore: one class implementing this interface,
 * one adapter line choosing it from the configured mode, and a fixture row or
 * two. No change to the gate, the config or the ladder.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Captcha;

/**
 * Verifies a captcha token with one provider.
 */
interface CaptchaVerifier
{
    /**
     * Verify a token and return the provider's decoded response.
     *
     * Implementations MUST return null (never throw) when the token cannot be
     * verified — empty, over the provider's length bound, or a transport
     * failure — so the gate can fail closed without vendor-specific catches.
     *
     * @param string $token    Client token.
     * @param string $origin   Allowlisted origin the submission came from.
     * @param string $remoteIp Resolved visitor address, or ''.
     * @return array<string,mixed>|null
     */
    public function verify(string $token, string $origin, string $remoteIp): ?array;

    /**
     * Whether a successful response satisfies THIS provider's pin.
     *
     * @param array<string,mixed> $provider Decoded response.
     * @param string              $origin   Allowlisted origin.
     * @return bool
     */
    public function accepts(array $provider, string $origin): bool;

    /**
     * Whether a failed response is worth the user retrying.
     *
     * @param array<string,mixed> $provider Decoded response.
     * @return bool
     */
    public function isRetryable(array $provider): bool;
}
