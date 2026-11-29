<?php

/**
 * Captcha gate — optional, and fail-closed when enabled.
 *
 * Depends on {@see \Nvoos\FormsCore\Captcha\CaptchaVerifier}, never on a
 * concrete provider, so swapping or adding one is an adapter decision. The gate
 * contributes exactly one thing: if the mode is not `disabled`, a request that
 * cannot be verified does not reach the sink.
 *
 * Disabled means the gate is not in the ladder at all; enabled means a missing,
 * oversized, expired, replayed or mis-pinned token is refused. There is no
 * "warn and continue" mode, because a captcha that does not block is a captcha
 * that only inconveniences humans.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Captcha\CaptchaVerifier;
use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;

/**
 * Optional human check.
 */
final class CaptchaGate
{
    /**
     * Payload key holding the client token.
     */
    public const TOKEN = 'token';

    /**
     * Payload key holding the allowlisted origin.
     */
    public const ORIGIN = 'origin';

    /**
     * Payload key holding the resolved client address.
     */
    public const RESOLVED_IP = 'resolved_ip';

    /**
     * The mode value that turns the gate off.
     */
    public const MODE_DISABLED = 'disabled';

    /**
     * Verifier for the configured provider.
     *
     * @var CaptchaVerifier
     */
    private $verifier;

    /**
     * Whether the last evaluation saw a retryable provider failure.
     *
     * The adapter uses this to say "please try again" instead of a flat denial
     * on an expiry, which is the ordinary case not evidence of a bot.
     *
     * @var bool
     */
    private $retryable = false;

    /**
     * Constructor.
     *
     * @param CaptchaVerifier $verifier Verifier for the configured provider.
     */
    public function __construct(CaptchaVerifier $verifier)
    {
        $this->verifier = $verifier;
    }

    /**
     * Evaluate the request.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        $this->retryable = false;

        if (self::MODE_DISABLED === $config->captcha()) {
            return Verdict::allow();
        }

        $origin = (string) $request->payload(self::ORIGIN, '');

        $provider = $this->verifier->verify(
            (string) $request->payload(self::TOKEN, ''),
            $origin,
            (string) $request->payload(self::RESOLVED_IP, '')
        );

        if (null === $provider) {
            return Verdict::reject('captcha_failed', 403);
        }

        if (! $this->verifier->accepts($provider, $origin)) {
            $this->retryable = $this->verifier->isRetryable($provider);

            return Verdict::reject('captcha_failed', 403);
        }

        return Verdict::allow();
    }

    /**
     * Whether the last rejection is worth a user-visible retry.
     *
     * @return bool
     */
    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}
