<?php

/**
 * ACP StopReason values and host status translation.
 *
 * Keeps the mapping between ChatOrchestrator `status` events and the ACP v1
 * `StopReason` enum in one place so the bridge and tests share a truth table.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Acp;

final class AcpStopReason
{
    public const END_TURN = 'end_turn';
    public const MAX_TOKENS = 'max_tokens';
    public const MAX_TURN_REQUESTS = 'max_turn_requests';
    public const REFUSAL = 'refusal';
    public const CANCELLED = 'cancelled';

    /**
     * Map an orchestrator `status` payload `type` to a stop reason, or null
     * when the status is informational progress only.
     */
    public static function fromStatusType(string $type): ?string
    {
        switch ($type) {
            case 'rejected':
                return self::REFUSAL;
            case 'max_iterations':
                return self::MAX_TURN_REQUESTS;
            case 'budget_limit':
                return self::MAX_TOKENS;
            case 'cancelled':
            case 'deadline_exceeded':
                return self::CANCELLED;
            default:
                return null;
        }
    }

    /**
     * Map an orchestrator `error` event code to a stop reason.
     */
    public static function fromErrorCode(string $code): string
    {
        if ('cancelled' === $code) {
            return self::CANCELLED;
        }

        return self::REFUSAL;
    }
}
