<?php

/**
 * Evaluate a segment rule over a bounded contact set.
 *
 * The evaluator is pure: the host loads the contacts, the rule decides. The
 * preview reports how many rows it scanned, so a bounded scan cannot be
 * mistaken for a complete count.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use Nvoos\Core\Domain\Crm\SegmentRule;

final class SegmentEvaluator
{
    public const DEFAULT_SCAN = 2000;
    public const DEFAULT_SAMPLE = 10;

    /**
     * @param list<array<string, mixed>> $contacts
     */
    public function count(array $contacts, SegmentRule $rule): int
    {
        return $this->preview( $contacts, $rule, 0 )['count'];
    }

    /**
     * @param list<array<string, mixed>> $contacts
     * @return array{count: int, sample: list<array<string, mixed>>, scanned: int, truncated: bool}
     */
    public function preview(
        array $contacts,
        SegmentRule $rule,
        int $limit = self::DEFAULT_SAMPLE,
        int $maxScan = self::DEFAULT_SCAN,
    ): array {
        $limit   = max( 0, $limit );
        $maxScan = max( 1, $maxScan );
        $scanned = 0;
        $matched = array();

        foreach ($contacts as $contact) {
            if ($scanned >= $maxScan) {
                break;
            }

            ++$scanned;

            if (is_array( $contact ) && $rule->matches( $contact )) {
                $matched[] = $contact;
            }
        }

        return array(
            'count'     => count( $matched ),
            'sample'    => $limit > 0 ? array_slice( $matched, 0, $limit ) : array(),
            'scanned'   => $scanned,
            'truncated' => count( $contacts ) > $scanned,
        );
    }
}
