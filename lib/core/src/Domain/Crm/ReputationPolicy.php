<?php

/**
 * Complaint and bounce thresholds shared by both hosts.
 *
 * The rates are 7-day rates supplied by the host; the policy only decides the
 * action. A throttled identity halves its daily cap; a paused identity has a
 * cap of zero until an operator clears it.
 *
 * Industry reference points: Google's bulk-sender guidance and the M3AAWG
 * sender guidance both treat 0.1% complaint as the warning line and 0.3% as
 * the stop line; a 2% bounce rate is the common list-hygiene ceiling.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

final class ReputationPolicy
{
    public const ACTION_NONE     = 'none';
    public const ACTION_WARN     = 'warn';
    public const ACTION_THROTTLE = 'throttle';
    public const ACTION_PAUSE    = 'pause';

    public const WARN_COMPLAINT_RATE = 0.001;
    public const STOP_COMPLAINT_RATE = 0.003;
    public const WARN_BOUNCE_RATE    = 0.015;
    public const STOP_BOUNCE_RATE    = 0.02;

    /**
     * Evaluate a 7-day metrics window.
     *
     * @param array{sent?: int, complaints?: int, bounces?: int} $metrics  Host counters.
     * @param int                                                $dailyCap Current cap.
     * @return array{action: string, reasons: list<string>, complaint_rate: float, bounce_rate: float, daily_cap: int, paused: bool}
     */
    public function evaluate(array $metrics, int $dailyCap = SendingIdentity::DEFAULT_DAILY_CAP): array
    {
        $sent       = max(0, (int) ( $metrics['sent'] ?? 0 ));
        $complaints = max(0, (int) ( $metrics['complaints'] ?? 0 ));
        $bounces    = max(0, (int) ( $metrics['bounces'] ?? 0 ));

        $complaintRate = $sent > 0 ? $complaints / $sent : 0.0;
        $bounceRate    = $sent > 0 ? $bounces / $sent : 0.0;

        $reasons = array();
        $action  = self::ACTION_NONE;

        if ($sent < 1) {
            $reasons[] = 'insufficient_data';

            return $this->verdict(self::ACTION_NONE, $reasons, $complaintRate, $bounceRate, $dailyCap, false);
        }

        if ($complaintRate >= self::STOP_COMPLAINT_RATE) {
            $action = self::ACTION_PAUSE;
            $reasons[] = 'complaint_rate_stop';
        } elseif ($complaintRate >= self::WARN_COMPLAINT_RATE) {
            $action = self::ACTION_THROTTLE;
            $reasons[] = 'complaint_rate_warn';
        }

        if ($bounceRate >= self::STOP_BOUNCE_RATE) {
            $action = self::ACTION_PAUSE;
            $reasons[] = 'bounce_rate_stop';
        } elseif ($bounceRate >= self::WARN_BOUNCE_RATE && self::ACTION_PAUSE !== $action) {
            $action = self::ACTION_THROTTLE;
            $reasons[] = 'bounce_rate_warn';
        }

        $cap    = $dailyCap;
        $paused = false;

        if (self::ACTION_THROTTLE === $action) {
            $cap = max(1, intdiv(max(1, $dailyCap), 2));
        } elseif (self::ACTION_PAUSE === $action) {
            $cap    = 0;
            $paused = true;
        }

        return $this->verdict($action, $reasons, $complaintRate, $bounceRate, $cap, $paused);
    }

    /**
     * @param list<string> $reasons Reasons.
     * @return array{action: string, reasons: list<string>, complaint_rate: float, bounce_rate: float, daily_cap: int, paused: bool}
     */
    private function verdict(
        string $action,
        array $reasons,
        float $complaintRate,
        float $bounceRate,
        int $dailyCap,
        bool $paused
    ): array {
        return array(
            'action'         => $action,
            'reasons'        => $reasons,
            'complaint_rate' => round($complaintRate, 6),
            'bounce_rate'    => round($bounceRate, 6),
            'daily_cap'      => $dailyCap,
            'paused'         => $paused,
        );
    }
}
