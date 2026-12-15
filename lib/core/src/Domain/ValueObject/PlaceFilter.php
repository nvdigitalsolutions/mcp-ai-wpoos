<?php

/**
 * The directory filters a `PlaceQuery` cannot carry.
 *
 * `PlaceQuery` answers "which places match this browse axis": a search term,
 * the three term taxonomies, featured and minimum rating. Four reference
 * filters are a different kind of question — an exact price tier, one amenity,
 * "not closed now", and "within N km of here" — and none of them is a term
 * axis. Putting them on `PlaceQuery` would push them onto every store that
 * implements the browse contract, including hosts that cannot answer them;
 * they live here, and a store opts in through `PlaceFilterStoreInterface`.
 *
 * ## The rules, and why they are not the reference's
 *
 * - **A radius needs a centre.** A distance with nothing to measure from is
 *   not a filter; the reference ignored a `radius` sent without coordinates.
 * - **A place with no coordinates cannot be inside a radius.** The reference
 *   kept it and sorted it last, which puts a record that may be on another
 *   continent into a ten-kilometre result. Unknown is not "near".
 * - **"Closed" means known closed.** A day with no hours entry is unknown, and
 *   an unknown day never excludes the place: a directory that hides records
 *   because it does not know their hours is lying about them.
 * - **An overnight window belongs to the day it opened on.** A Friday
 *   `22:00`–`02:00` row covers Saturday `01:00`; checking only the current
 *   day's row is the classic "open now" bug.
 * - **Times are wall-clock.** `OpeningHours` carries the place's local clock
 *   and the aggregate has no timezone field, so `openState()` interprets the
 *   hours against `$at` (default: now, in the runtime's default timezone).
 *   A host that knows each venue's timezone should pass an instant in it.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

use Nvoos\Core\Domain\Entity\Place;

final readonly class PlaceFilter
{
    /**
     * The largest radius the filter will compute.
     *
     * A continental-scale radius is a full scan wearing a filter's clothes; the
     * tool surface caps at 100 km (the reference bound), and this ceiling keeps
     * a direct caller from turning one query into a world walk.
     */
    public const MAX_RADIUS_KM = 1000.0;

    /** Mean Earth radius (IUGG), kilometres. */
    private const EARTH_RADIUS_KM = 6371.0088;

    /**
     * The amenity to match, trimmed, or null for no amenity filter.
     */
    public readonly ?string $amenity;

    /**
     * @param int|null               $priceLevel    Exact tier, 1 (cheap) … 4 (expensive).
     * @param string|null            $amenity       One amenity label, matched case-insensitively.
     * @param bool                   $excludeClosed Drop places whose known hours say they are closed at `$at`.
     * @param GeoPoint|null          $near          Distance centre; also orders the result by distance.
     * @param float|null             $radiusKm      Maximum distance from `$near`, in kilometres.
     * @param \DateTimeImmutable|null $at           Reference instant for the open/closed test.
     *
     * @throws \InvalidArgumentException When a bound is violated or a radius has no centre.
     */
    public function __construct(
        public ?int $priceLevel = null,
        ?string $amenity = null,
        public bool $excludeClosed = false,
        public ?GeoPoint $near = null,
        public ?float $radiusKm = null,
        public ?\DateTimeImmutable $at = null,
    ) {
        if (null !== $priceLevel && ($priceLevel < 1 || $priceLevel > 4)) {
            throw new \InvalidArgumentException('A price level must be between 1 and 4.');
        }

        $amenity       = null === $amenity ? null : trim($amenity);
        $this->amenity = '' === $amenity ? null : $amenity;

        if (null !== $radiusKm) {
            if (null === $near) {
                throw new \InvalidArgumentException('A radius needs a centre: give a near point.');
            }

            if (!is_finite($radiusKm) || $radiusKm <= 0.0 || $radiusKm > self::MAX_RADIUS_KM) {
                throw new \InvalidArgumentException(
                    'A radius must be a finite value greater than 0 and at most ' . self::MAX_RADIUS_KM . ' km.'
                );
            }
        }
    }

    /**
     * Whether this filter would admit every place (a plain browse).
     */
    public function isEmpty(): bool
    {
        return null === $this->priceLevel
            && null === $this->amenity
            && !$this->excludeClosed
            && null === $this->near;
    }

    /**
     * Whether a centre is set, which makes distance the result order.
     *
     * The reference sorted by distance whenever coordinates were supplied, with
     * or without a radius; one centre therefore means one ordering, so a caller
     * cannot accidentally get "nearest" pages sorted by rating.
     */
    public function ordersByDistance(): bool
    {
        return null !== $this->near;
    }

    /**
     * Whether the place passes every filter.
     *
     * The page is taken after this predicate over the whole selection, never
     * over one page: a filter applied to a page is a page-size change.
     *
     * @param \DateTimeImmutable|null $at Reference instant for the open/closed test;
     *                                     defaults to this filter's `$at`, then to now.
     *                                     A caller filtering many places should resolve
     *                                     `resolveInstant()` once and pass it, so one
     *                                     query cannot straddle a minute boundary.
     */
    public function admits(Place $place, ?\DateTimeImmutable $at = null): bool
    {
        if (null !== $this->priceLevel && $place->priceLevel !== $this->priceLevel) {
            return false;
        }

        if (null !== $this->amenity && !$this->hasAmenity($place)) {
            return false;
        }

        if (null !== $this->near) {
            $distance = $this->distanceKm($place);

            // No coordinates means the place cannot be shown to be near; it is
            // excluded rather than sorted last, because "unknown" is not "here".
            if (null === $distance) {
                return false;
            }

            if (null !== $this->radiusKm && $distance > $this->radiusKm) {
                return false;
            }
        }

        if ($this->excludeClosed && false === $this->openState($place, $at)) {
            return false;
        }

        return true;
    }

    /**
     * The great-circle distance from `$near`, or null without a centre or a position.
     */
    public function distanceKm(Place $place): ?float
    {
        if (null === $this->near || null === $place->coordinates) {
            return null;
        }

        $lat1 = deg2rad($this->near->latitude);
        $lat2 = deg2rad($place->coordinates->latitude);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad($place->coordinates->longitude - $this->near->longitude);

        $a = sin($dLat / 2.0) ** 2
            + cos($lat1) * cos($lat2) * sin($dLng / 2.0) ** 2;

        return 2.0 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }

    /**
     * The reference instant this filter evaluates against.
     *
     * `$at` when given, otherwise the current time in the runtime's default
     * timezone. Resolve it once per selection, not once per place.
     */
    public function resolveInstant(): \DateTimeImmutable
    {
        return $this->at ?? new \DateTimeImmutable('now');
    }

    /**
     * Whether the place is open at the reference instant.
     *
     * `true` open, `false` known closed, `null` unknown (no hours at all, or no
     * entry for today and no overnight window from yesterday carries over).
     *
     * An overnight check walks yesterday's row as well as today's: a Friday
     * `22:00`–`02:00` window is still open at Saturday `01:00`, and a schedule
     * that marks Saturday closed does not close the Friday-night shift.
     */
    public function openState(Place $place, ?\DateTimeImmutable $at = null): ?bool
    {
        if (array() === $place->hours) {
            return null;
        }

        $at    = $at ?? $this->resolveInstant();
        $clock = $at->format('H:i');
        $days  = DayOfWeek::cases();
        $index = (int) $at->format('N') - 1;

        $byDay = array();

        foreach ($place->hours as $entry) {
            $byDay[ $entry->day->value ] = $entry;
        }

        $today = $byDay[ $days[ $index ]->value ] ?? null;

        if (null !== $today && $today->covers($clock)) {
            return true;
        }

        $yesterday = $byDay[ $days[ ( $index + 6 ) % 7 ]->value ] ?? null;

        if (null !== $yesterday && $yesterday->crossesMidnight() && $yesterday->covers($clock)) {
            return true;
        }

        return null === $today ? null : false;
    }

    /**
     * Whether the place lists the amenity, ignoring case and surrounding space.
     *
     * Case folding is ASCII-only, which is the same fold a MySQL `utf8mb4_*_ci`
     * collation applies to Latin labels; the alternative is a locale-dependent
     * answer that differs between hosts.
     */
    private function hasAmenity(Place $place): bool
    {
        if (null === $this->amenity) {
            return true;
        }

        foreach ($place->amenities as $amenity) {
            if (0 === strcasecmp(trim($amenity), $this->amenity)) {
                return true;
            }
        }

        return false;
    }
}
