<?php

/**
 * What an outbound partner link is FOR.
 *
 * The distinction is not cosmetic — it is the Tripadvisor display rule expressed
 * as a type. Its terms forbid showing its marks or content in conjunction with
 * a non-Tripadvisor booking function, so `reviews` and the two commercial kinds
 * must never be rendered as one call-to-action row. A grouping that keeps them
 * apart structurally is cheaper to trust than a comment asking a template to
 * remember.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

enum PlaceLinkKind: string
{
    /** Editorial attribution: "read reviews on Tripadvisor". */
    case Reviews = 'reviews';

    /** A bookable stay (Booking.com). */
    case Booking = 'booking';

    /** Food ordering (Uber Eats). */
    case Ordering = 'ordering';

    /**
     * Whether following the link earns the site a commission.
     */
    public function isCommercial(): bool
    {
        return self::Reviews !== $this;
    }
}
