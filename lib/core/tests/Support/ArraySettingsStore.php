<?php

/**
 * A settings store backed by an array, for client tests.
 *
 * The interface is broad, so one shared fake beats an anonymous class per test
 * file: a second copy drifts the first time the contract grows.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Support;

use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

final class ArraySettingsStore implements SettingsStoreInterface
{
    /**
     * @param array<string, mixed> $values Settings.
     */
    public function __construct(private array $values)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[ $key ] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[ $key ] = $value;
    }

    public function delete(string $key): void
    {
        unset($this->values[ $key ]);
    }

    public function getDefaultProvider(): string
    {
        return 'openai';
    }

    public function getDefaultModel(): string
    {
        return 'gpt-4o';
    }

    public function getApiKey(string $provider): ?string
    {
        $key = $this->values[ $provider ] ?? null;

        return is_scalar($key) ? (string) $key : null;
    }

    public function getApiBaseUrl(string $provider): ?string
    {
        return null;
    }

    public function getRequestTimeout(): int
    {
        return 30;
    }

    public function isEnabled(string $feature): bool
    {
        return (bool) ( $this->values[ $feature ] ?? false );
    }
}
