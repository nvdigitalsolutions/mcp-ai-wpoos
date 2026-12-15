<?php

/**
 * An in-memory cache store for tool tests.
 *
 * `remember()` caches like the real contract, and `calls` counts how often the
 * callback ran, so a test can prove the weekly review's daily cache is used and
 * that `force_refresh` bypasses it.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\CacheStoreInterface;

final class InMemoryCacheStore implements CacheStoreInterface
{
    /** @var array<string, mixed> */
    public array $values = array();

    public int $calls = 0;

    public function getValue(string $key, mixed $default = null): mixed
    {
        return $this->values[ $key ] ?? $default;
    }

    public function setValue(string $key, mixed $value, int $ttl = 3600): bool
    {
        $this->values[ $key ] = $value;

        return true;
    }

    public function deleteValue(string $key): bool
    {
        unset($this->values[ $key ]);

        return true;
    }

    public function increment(string $key, int $by = 1, int $ttl = 3600): int
    {
        $value = (int) ( $this->values[ $key ] ?? 0 ) + $by;

        $this->values[ $key ] = $value;

        return $value;
    }

    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        if (array_key_exists($key, $this->values)) {
            return $this->values[ $key ];
        }

        $this->calls++;
        $value = $callback();

        $this->values[ $key ] = $value;

        return $value;
    }
}
