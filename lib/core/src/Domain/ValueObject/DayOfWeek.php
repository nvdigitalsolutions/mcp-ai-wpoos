<?php

/**
 * A day of the week, in the order a place's hours are displayed.
 *
 * The Places toolkit stores a place's opening hours as a per-day map; the forge
 * and every human-facing surface render them in Monday-first order. A plain
 * string cannot express "this value is a day" or "these are the only seven", and
 * a typo in a legacy import (`Tues`) would silently drop a day, so the domain
 * holds the seven canonical cases and each adapter maps its source vocabulary
 * inward.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

// phpcs:disable PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext
//
// False positive: PHPCompatibilityWP 2.1.8 (PHPCompatibility 9.3.5) predates
// PHP 8.1 enums, so it does not treat an enum body as an object scope and
// reports `$this` in enum methods as "$this in a plain function". Remove this
// when the standard understands enums.

namespace Nvoos\Core\Domain\ValueObject;

enum DayOfWeek: string
{
    case Monday    = 'monday';
    case Tuesday   = 'tuesday';
    case Wednesday = 'wednesday';
    case Thursday  = 'thursday';
    case Friday    = 'friday';
    case Saturday  = 'saturday';
    case Sunday    = 'sunday';

    /**
     * The display label, as schema.org and a listing page spell it.
     */
    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * The position in a Monday-first week (0 = Monday).
     */
    public function index(): int
    {
        return match ($this) {
            self::Monday    => 0,
            self::Tuesday   => 1,
            self::Wednesday => 2,
            self::Thursday  => 3,
            self::Friday    => 4,
            self::Saturday  => 5,
            self::Sunday    => 6,
        };
    }

    /**
     * All seven days in display order.
     *
     * @return list<self>
     */
    public static function sequence(): array
    {
        return self::cases();
    }
}
