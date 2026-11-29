<?php

/**
 * Cloudflare Turnstile verifier.
 *
 * The policy is deliberately stricter than the two bridges' inline versions
 * were, because both had the same three holes (research §6.4):
 *
 *   1. **No length bound.** A 1 MB "token" was POSTed to Cloudflare before
 *      anything rejected it. The 2,048-character cap is now enforced *before*
 *      the call.
 *   2. **No `idempotency_key`.** Turnstile tokens are single-use, and
 *      `internal-error` means "retry". Without a stable key the retry is
 *      indistinguishable from a replay and is refused with
 *      `timeout-or-duplicate`. The key is derived from the token, so retrying
 *      the same token is one logical attempt.
 *   3. **`action`/`hostname` only checked when present.** A provider response
 *      that omitted them was accepted, so the pinning could be bypassed by
 *      omitting the field. Both are now required to match.
 *
 * Provider-specific settings (`secret`, `action`) are constructor arguments
 * rather than core configuration, so adding reCAPTCHA or hCaptcha later does
 * not touch the gate or `IngressConfig`.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 *
 * @see https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Captcha;

use Nvoos\FormsCore\Port\CaptchaTransport;

/**
 * Turnstile token verification.
 */
final class TurnstileVerifier implements CaptchaVerifier
{
    /**
     * Turnstile's documented maximum token length.
     *
     * @see https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
     */
    public const MAX_TOKEN_LENGTH = 2048;

    /**
     * Error code meaning "already redeemed or older than 300 seconds".
     */
    public const ERROR_DUPLICATE = 'timeout-or-duplicate';

    /**
     * Error code meaning "Cloudflare's side; retry".
     */
    public const ERROR_INTERNAL = 'internal-error';

    /**
     * Transport.
     *
     * @var CaptchaTransport
     */
    private $transport;

    /**
     * Widget secret.
     *
     * @var string
     */
    private $secret;

    /**
     * The action the widget must have used.
     *
     * @var string
     */
    private $expectedAction;

    /**
     * Constructor.
     *
     * @param CaptchaTransport $transport      Transport.
     * @param string           $secret         Widget secret.
     * @param string           $expectedAction Action the widget was rendered with.
     */
    public function __construct(CaptchaTransport $transport, string $secret, string $expectedAction)
    {
        $this->transport = $transport;
        $this->secret = $secret;
        $this->expectedAction = $expectedAction;
    }

    /**
     * Verify a token with Cloudflare.
     *
     * A token that is empty or longer than the documented maximum is refused
     * WITHOUT a network call: the bound exists to stop a huge body reaching a
     * third party, so checking it afterwards would defeat it.
     *
     * @param string $token    Client token.
     * @param string $origin   Allowlisted origin.
     * @param string $remoteIp Resolved visitor address, or ''.
     * @return array<string,mixed>|null
     */
    public function verify(string $token, string $origin, string $remoteIp): ?array
    {
        if ('' === $token || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return null;
        }

        return $this->transport->verify(
            $this->secret,
            $token,
            $remoteIp,
            self::idempotencyKey($token)
        );
    }

    /**
     * Whether the response is acceptable for this action and origin.
     *
     * @param array<string,mixed> $provider Decoded response.
     * @param string              $origin   Allowlisted origin.
     * @return bool
     */
    public function accepts(array $provider, string $origin): bool
    {
        if (empty($provider['success'])) {
            return false;
        }

        // A success response that omits the action cannot be pinned, and an
        // unpinnable success is not evidence the challenge was for THIS form.
        if (! isset($provider['action']) || (string) $provider['action'] !== $this->expectedAction) {
            return false;
        }

        $host = self::hostOf($origin);
        if ('' === $host) {
            return false;
        }

        if (! isset($provider['hostname']) || strtolower((string) $provider['hostname']) !== $host) {
            return false;
        }

        return true;
    }

    /**
     * Whether a failure is worth the user retrying the widget.
     *
     * `timeout-or-duplicate` is the ordinary "your five minutes ran out" path,
     * and `internal-error` is Cloudflare's side. Neither is evidence of a bot,
     * so the adapter may show "please try again" rather than a hard denial.
     *
     * @param array<string,mixed> $provider Decoded response.
     * @return bool
     */
    public function isRetryable(array $provider): bool
    {
        $codes = isset($provider['error-codes']) && is_array($provider['error-codes'])
            ? $provider['error-codes']
            : [];

        return in_array(self::ERROR_DUPLICATE, $codes, true)
            || in_array(self::ERROR_INTERNAL, $codes, true);
    }

    /**
     * A stable retry key for one token.
     *
     * Deterministic on purpose: retrying the same token must present the same
     * idempotency key, or Cloudflare treats the retry as a replay and answers
     * `timeout-or-duplicate`. The value is formatted as a UUID because that is
     * what the API documents, but its entropy comes from the token.
     *
     * @param string $token Client token.
     * @return string
     */
    public static function idempotencyKey(string $token): string
    {
        $hash = hash('sha256', 'turnstile|' . $token);

        return sprintf(
            '%s-%s-5%s-%s%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            dechex((hexdec($hash[16]) & 0x3) | 0x8),
            substr($hash, 17, 3),
            substr($hash, 20, 12)
        );
    }

    /**
     * The host of an absolute origin.
     *
     * @param string $origin Origin.
     * @return string Lowercased host, or ''.
     */
    private static function hostOf(string $origin): string
    {
        $parts = parse_url($origin);
        if (! is_array($parts) || empty($parts['host'])) {
            return '';
        }

        return strtolower((string) $parts['host']);
    }
}
