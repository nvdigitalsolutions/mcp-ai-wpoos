<?php

/**
 * A Google Places client that answers from memory and records its calls.
 *
 * The tools are tested against this rather than the HTTP client: the question
 * is which tool asked for what, not how the request is encoded (that is
 * `GooglePlacesClientTest`).
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\GooglePlacesClientInterface;
use Nvoos\Core\Domain\ValueObject\GeoPoint;

final class FakeGooglePlacesClient implements GooglePlacesClientInterface
{
    /** @var list<array{query: string, bias: GeoPoint|null, radius: int, type: string|null, limit: int}> */
    public array $searches = array();

    /** @var list<array{latitude: float, longitude: float, radius: int, type: string|null, limit: int}> */
    public array $nearbyCalls = array();

    /** @var list<array{placeId: string, fields: list<string>}> */
    public array $detailCalls = array();

    /**
     * @param list<array<string, mixed>>               $rows    Rows a search returns.
     * @param array<string, array<string, mixed>>      $details Rows keyed by place id.
     */
    public function __construct(
        private array $rows = array(),
        private array $details = array(),
        private bool $configured = true,
        private ?\Throwable $searchError = null,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function searchText(
        string $query,
        ?GeoPoint $bias = null,
        int $radiusMetres = 1500,
        ?string $type = null,
        int $limit = 20,
        string $language = 'en',
    ): array {
        $this->searches[] = array(
            'query'  => $query,
            'bias'   => $bias,
            'radius' => $radiusMetres,
            'type'   => $type,
            'limit'  => $limit,
        );

        if (null !== $this->searchError) {
            throw $this->searchError;
        }

        return $this->rows;
    }

    public function searchNearby(
        float $latitude,
        float $longitude,
        int $radiusMetres = 1500,
        ?string $type = null,
        int $limit = 20,
        string $language = 'en',
    ): array {
        $this->nearbyCalls[] = array(
            'latitude'  => $latitude,
            'longitude' => $longitude,
            'radius'    => $radiusMetres,
            'type'      => $type,
            'limit'     => $limit,
        );

        return $this->rows;
    }

    public function details(string $placeId, array $fields, string $language = 'en'): ?array
    {
        $this->detailCalls[] = array(
            'placeId' => $placeId,
            'fields'  => array_values($fields),
        );

        return $this->details[ $placeId ] ?? null;
    }
}
