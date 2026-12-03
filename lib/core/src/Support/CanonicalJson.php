<?php

/**
 * Deterministic JSON encoding for signing and hashing.
 *
 * RFC 8785 (JCS) is the reference for canonical JSON, but it fixes number
 * formatting and UTF-16 key sorting in ways this package does not need and
 * cannot reproduce exactly without a full ECMAScript number formatter. This is
 * a documented **canonical v1** subset: object keys are sorted byte-wise,
 * arrays keep their order, whitespace is omitted, strings are UTF-8 and
 * unescaped where JSON permits, and floats are rejected so two platforms can
 * never disagree about `0.1 + 0.2`. Audit envelopes use integers and strings,
 * so the subset is sufficient for the chain.
 *
 * Rejecting a float is deliberate. A hash that silently depends on PHP's
 * `serialize_precision` is worse than a loud failure at the boundary.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Support;

final class CanonicalJson
{
    /**
     * Encode a value as canonical v1 JSON.
     *
     * @param mixed $value Scalars, null, and arrays thereof.
     *
     * @throws \InvalidArgumentException When the value is a float, an object,
     *                                   a resource, or an invalid UTF-8 string.
     * @throws \RuntimeException         When the JSON encoder itself fails.
     */
    public static function encode(mixed $value): string
    {
        if (null === $value) {
            return 'null';
        }

        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (\is_int($value)) {
            return (string) $value;
        }

        if (\is_string($value)) {
            if (1 !== \preg_match('//u', $value)) {
                throw new \InvalidArgumentException('Canonical JSON requires valid UTF-8 strings.');
            }

            return Json::encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        if (\is_array($value)) {
            if (\array_is_list($value)) {
                $items = \array_map(
                    static fn (mixed $item): string => self::encode($item),
                    $value
                );

                return '[' . \implode(',', $items) . ']';
            }

            /** @var list<int|string> $keys */
            $keys = \array_keys($value);

            \usort(
                $keys,
                static fn (int|string $left, int|string $right): int => \strcmp((string) $left, (string) $right)
            );

            $parts = array();

            foreach ($keys as $key) {
                $parts[] = self::encode((string) $key) . ':' . self::encode($value[$key]);
            }

            return '{' . \implode(',', $parts) . '}';
        }

        throw new \InvalidArgumentException(
            \sprintf(
                'Canonical JSON v1 cannot encode %s; use int, string, bool, null, or array.',
                \get_debug_type($value)
            )
        );
    }
}
