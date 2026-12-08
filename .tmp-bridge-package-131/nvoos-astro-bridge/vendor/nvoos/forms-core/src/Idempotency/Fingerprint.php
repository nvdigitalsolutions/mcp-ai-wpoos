<?php

/**
 * Canonical fingerprint of a submission.
 *
 * The fingerprint answers "is this the same submission?" independently of field
 * order, so a client that serialises its JSON differently on a retry is still
 * recognised as replaying rather than as a new payload. Field order must NOT
 * change the hash: that is the whole point.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Idempotency;

/**
 * Stable hash of form + fields.
 */
final class Fingerprint
{
    /**
     * Hash one submission.
     *
     * @param string $form   Form identifier.
     * @param array<string,mixed> $fields Normalised fields.
     * @return string Lowercase hex sha256.
     */
    public static function of(string $form, array $fields): string
    {
        return hash(
            'sha256',
            $form . "\0" . json_encode(self::canonicalize($fields), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Sort keys recursively so map order cannot change the hash.
     *
     * @param mixed $value Value.
     * @return mixed
     */
    private static function canonicalize($value)
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_keys($value) === range(0, count($value) - 1);
        if ($isList) {
            return array_map([self::class, 'canonicalize'], $value);
        }

        ksort($value, SORT_STRING);

        return array_map([self::class, 'canonicalize'], $value);
    }
}
