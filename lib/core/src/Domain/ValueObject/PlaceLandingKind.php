<?php

/**
 * Which facet a landing page belongs to.
 *
 * Only two kinds are generated. A category × location cross-product is exactly
 * the pattern Google's scaled-content-abuse policy names — "location or keyword
 * landing pages generated for every permutation" — and a real directory rarely
 * has enough data behind each combination to justify one.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

enum PlaceLandingKind: string
{
    /** `/what-to-do/<category>/`. */
    case Category = 'category';

    /** `/where-to-go/<location>/`. */
    case Location = 'location';
}
