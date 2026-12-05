<?php

/**
 * The DPD buckets shared by the ageing and lending tools.
 *
 * One definition so a receivable and a loan cannot disagree about which band
 * a 45-day exposure belongs to.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

final class FrappeDpdBuckets
{
    /**
     * Bucket keys, oldest first. `current` is not yet due.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return array( 'current', '1-30', '31-60', '61-90', '91-180', '181+' );
    }

    /**
     * The bucket a day count belongs to. Non-positive means not yet due.
     */
    public static function for(int $days): string
    {
        if ($days <= 0) {
            return 'current';
        }

        if ($days <= 30) {
            return '1-30';
        }

        if ($days <= 60) {
            return '31-60';
        }

        if ($days <= 90) {
            return '61-90';
        }

        if ($days <= 180) {
            return '91-180';
        }

        return '181+';
    }
}
