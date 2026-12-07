<?php

/**
 * Rate-limit gate — per resolved address, per window.
 *
 * The bucket key is the address the proxy-trust gate resolved, never a raw
 * header. That is the F-1 lesson: a limit keyed on an attacker-controlled value
 * is not a limit at all.
 *
 * The gate reads the resolved address from the snapshot's parsed payload
 * (`resolved_ip`), because resolution is a separate step the adapter runs
 * before the ladder.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 *
 * @see https://www.rfc-editor.org/rfc/rfc6585#section-4 (429)
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use Nvoos\FormsCore\Port\RateLimitStore;

/**
 * Counts requests per address.
 */
final class RateLimitGate
{
    /**
     * HTTP status for a throttled request.
     */
    private const STATUS = 429;

    /**
     * Counter storage.
     *
     * @var RateLimitStore
     */
    private $store;

    /**
     * Seconds the client should wait, from the last rejection.
     *
     * Read by the adapter immediately after `evaluate()` returns a
     * `rate_limited` verdict, to render `Retry-After` (Proposal 171 F-5).
     *
     * @var int
     */
    private $retryAfter = 0;

    /**
     * Constructor.
     *
     * @param RateLimitStore $store Counter storage.
     */
    public function __construct(RateLimitStore $store)
    {
        $this->store = $store;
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
        $this->retryAfter = 0;

        $ip = trim((string) $request->payload('resolved_ip', ''));
        $key = '' === $ip ? ProxyTrustGate::UNKNOWN : $ip;

        $state = $this->store->hit($key, $config->rateWindow());

        // `count` includes this hit, so a limit of 5 allows the fifth request.
        if ((int) ($state['count'] ?? 0) > $config->rateMax()) {
            $this->retryAfter = max(1, (int) ($state['reset_in'] ?? $config->rateWindow()));

            return Verdict::reject('rate_limited', self::STATUS);
        }

        return Verdict::allow();
    }

    /**
     * Seconds to advertise in `Retry-After`.
     *
     * @return int Zero unless the last evaluation was throttled.
     */
    public function retryAfter(): int
    {
        return $this->retryAfter;
    }
}
