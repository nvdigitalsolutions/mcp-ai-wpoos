<?php

/**
 * Canonical JSON encoding for model integrity hashes.
 *
 * Associative arrays are key-sorted recursively and floats are rounded to a
 * fixed precision so the same payload always produces the same hash.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use JsonException;

final class CanonicalJson
{
    /**
     * @throws JsonException When the value cannot be encoded.
     */
    public static function encode(mixed $value): string
    {
        $encoded = json_encode(
            self::canonicalize($value),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return $encoded;
    }

    /**
     * @throws JsonException When the value cannot be encoded.
     */
    public static function hash(mixed $value): string
    {
        return hash('sha256', self::encode($value));
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (is_float($value)) {
            return round($value, 12);
        }

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            $list = array();
            foreach ($value as $item) {
                $list[] = self::canonicalize($item);
            }

            return $list;
        }

        ksort($value, SORT_STRING);

        $map = array();
        foreach ($value as $key => $item) {
            $map[(string) $key] = self::canonicalize($item);
        }

        return $map;
    }
}
