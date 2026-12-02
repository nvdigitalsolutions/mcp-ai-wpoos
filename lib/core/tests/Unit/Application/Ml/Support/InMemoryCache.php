<?php

/**
 * In-memory cache store for service tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml\Support;

use Nvoos\Core\Domain\Contract\CacheStoreInterface;

final class InMemoryCache implements CacheStoreInterface
{
    /** @var array<string,mixed> */
    public array $values = array();

    /** @var list<string> */
    public array $deleted = array();

    public function getValue(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    public function setValue(string $key, mixed $value, int $ttl = 3600): bool
    {
        $this->values[$key] = $value;

        return true;
    }

    public function deleteValue(string $key): bool
    {
        $this->deleted[] = $key;
        unset($this->values[$key]);

        return true;
    }

    public function increment(string $key, int $by = 1, int $ttl = 3600): int
    {
        $current            = (int) ($this->values[$key] ?? 0) + $by;
        $this->values[$key] = $current;

        return $current;
    }

    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        if (array_key_exists($key, $this->values)) {
            return $this->values[$key];
        }

        $value              = $callback();
        $this->values[$key] = $value;

        return $value;
    }
}
