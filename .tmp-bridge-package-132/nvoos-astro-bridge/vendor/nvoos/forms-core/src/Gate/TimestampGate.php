<?php

/**
 * Timestamp gate — a submission too old or too new is not a human typing.
 *
 * Both directions matter. A stale timestamp is a replayed body; a timestamp far
 * in the future is a forged one. The window is symmetric for that reason.
 *
 * The JSON path always carries a timestamp, so its absence is itself a signal.
 * The no-JS floor may legitimately omit it (a plain form POST cannot compute
 * one), so absence is only suspicious on the enhanced path.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use Nvoos\FormsCore\Port\Clock;

/**
 * Submission freshness.
 */
final class TimestampGate
{
    /**
     * Payload key holding the browser timestamp in milliseconds.
     */
    public const FIELD = 'timestamp';

    /**
     * Payload key stating whether the body arrived as JSON.
     */
    public const IS_JSON = 'is_json';

    /**
     * Clock.
     *
     * @var Clock
     */
    private $clock;

    /**
     * Constructor.
     *
     * @param Clock $clock Clock.
     */
    public function __construct(Clock $clock)
    {
        $this->clock = $clock;
    }

    /**
     * Evaluate the request.
     *
     * A discard, not a rejection: telling a scripted client that its timestamp
     * was wrong invites it to correct it.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        $isJson = (bool) $request->payload(self::IS_JSON, false);
        $raw = $request->payload(self::FIELD, null);

        if (! is_numeric($raw)) {
            // The enhanced path always sends one; the no-JS floor may not.
            return $isJson ? Verdict::discard() : Verdict::allow();
        }

        $age = abs($this->clock->nowMs() - (int) $raw);

        return $age > $config->timestampWindowMs() ? Verdict::discard() : Verdict::allow();
    }
}
