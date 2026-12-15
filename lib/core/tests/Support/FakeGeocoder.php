<?php

/**
 * A geocoder that answers from memory and records its addresses.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\GeocoderInterface;
use Nvoos\Core\Domain\ValueObject\GeoPoint;

final class FakeGeocoder implements GeocoderInterface
{
    /** @var list<string> */
    public array $addresses = array();

    public function __construct(
        private string $id = 'google',
        private bool $configured = true,
        private ?GeoPoint $point = null,
        private ?\Throwable $error = null,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function label(): string
    {
        return ucfirst($this->id);
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function geocode(string $address): ?GeoPoint
    {
        $this->addresses[] = $address;

        if (null !== $this->error) {
            throw $this->error;
        }

        return $this->point;
    }
}
