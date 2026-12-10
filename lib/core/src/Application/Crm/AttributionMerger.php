<?php

/**
 * Merge an incoming attribution touch into the first/last pair.
 *
 * The rules are deliberately conservative:
 *
 * - The first touch is immutable once set.
 * - The last touch is replaced only by a touch that is at least as new.
 * - A touch of the wrong kind never overwrites the other slot.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use Nvoos\Core\Domain\Crm\AttributionTouch;

final class AttributionMerger
{
    /**
     * Merge one touch.
     *
     * @param AttributionTouch|null $first    Existing first touch.
     * @param AttributionTouch|null $last     Existing last touch.
     * @param AttributionTouch      $incoming The incoming touch.
     * @return array{first: AttributionTouch|null, last: AttributionTouch|null}
     */
    public function merge(
        ?AttributionTouch $first,
        ?AttributionTouch $last,
        AttributionTouch $incoming,
    ): array {
        if (AttributionTouch::TOUCH_FIRST === $incoming->touch) {
            if (null === $first) {
                $first = $incoming;
            }

            return array(
                'first' => $first,
                'last'  => $last,
            );
        }

        if (null === $last || $incoming->capturedAt >= $last->capturedAt) {
            $last = $incoming;
        }

        return array(
            'first' => $first,
            'last'  => $last,
        );
    }
}
