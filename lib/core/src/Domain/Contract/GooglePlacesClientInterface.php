<?php

/**
 * Google Places lookups over Places API (New).
 *
 * Two reads and one details fetch. The client normalises the response into the
 * domain's vocabulary — `googlePlaceId`, `coordinates`, `priceLevel` as 1–4 —
 * because `priceLevel` is an enum string in the API and a nullable integer in
 * the aggregate, and that translation must happen exactly once.
 *
 * ## Field masks are part of the contract
 *
 * Places API (New) refuses a request without a field mask, and bills by the
 * mask: `places.addressComponents` is the Pro SKU while `places.rating` and
 * `places.priceLevel` are Enterprise. The client therefore requests only the
 * fields the caller asked for, and never `*`.
 *
 * ## Normalised row
 *
 * Every method returns rows with these keys, omitting any that were not
 * requested or not present:
 *
 *     googlePlaceId     string   the bare place id (`ChIJ…`), never `places/…`
 *     name              string   display name
 *     formattedAddress  string   the one-line address
 *     address           array{street, city, state, postalCode, country}|null
 *     coordinates       array{latitude, longitude}|null
 *     rating            float|null
 *     reviewsCount      int|null
 *     priceLevel        int|null  1 (cheap) … 4 (expensive)
 *     types             list<string>
 *     phone             string|null
 *     website           string|null
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\ValueObject\GeoPoint;

interface GooglePlacesClientInterface
{
    /**
     * Whether an API key is configured.
     */
    public function isConfigured(): bool;

    /**
     * Text Search (New) — `places:searchText`.
     *
     * @param string        $query          Free-text query.
     * @param GeoPoint|null $bias           Location bias; results may fall outside it.
     * @param int           $radiusMetres   Bias radius, 0 … 50000.
     * @param string|null   $type           A Table A place type, or null for none.
     * @param int           $limit          Results per page, 1 … 20.
     * @param string        $language       Response language.
     *
     * @return list<array<string, mixed>>
     *
     * @throws \Nvoos\Core\Domain\Error\GooglePlacesApiException On a transport or API failure.
     */
    public function searchText(
        string $query,
        ?GeoPoint $bias = null,
        int $radiusMetres = 1500,
        ?string $type = null,
        int $limit = 20,
        string $language = 'en',
    ): array;

    /**
     * Nearby Search (New) — `places:searchNearby`.
     *
     * The radius is a restriction here, not a bias: results outside it are not
     * returned.
     *
     * @param float       $latitude       Centre latitude.
     * @param float       $longitude      Centre longitude.
     * @param int         $radiusMetres   Search radius, 1 … 50000.
     * @param string|null $type           A Table A place type, or null for all types.
     * @param int         $limit          Results, 1 … 20.
     * @param string      $language       Response language.
     *
     * @return list<array<string, mixed>>
     *
     * @throws \Nvoos\Core\Domain\Error\GooglePlacesApiException On a transport or API failure.
     */
    public function searchNearby(
        float $latitude,
        float $longitude,
        int $radiusMetres = 1500,
        ?string $type = null,
        int $limit = 20,
        string $language = 'en',
    ): array;

    /**
     * Place Details (New) — `places/{placeId}`.
     *
     * `$fields` is the toolkit's vocabulary, not the API's: `rating`,
     * `place_id`, `phone`, `website`, `price_level`. An unknown entry is
     * ignored rather than sent, so a caller cannot widen the field mask (and
     * the bill) with a typo.
     *
     * @param string             $placeId Google place id, with or without the `places/` prefix.
     * @param list<string>       $fields  Requested fields.
     * @param string             $language Response language.
     *
     * @return array<string, mixed>|null Null when the place no longer exists.
     *
     * @throws \Nvoos\Core\Domain\Error\GooglePlacesApiException On a transport or API failure.
     */
    public function details(string $placeId, array $fields, string $language = 'en'): ?array;
}
