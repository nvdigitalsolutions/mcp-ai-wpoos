<?php

/**
 * Structural normalisation of submitted fields.
 *
 * This class is deliberately WordPress-free. Both bridges used to call
 * `sanitize_text_field` / `sanitize_textarea_field` inline, which is exactly
 * what made the logic impossible to test without a WordPress host, so the
 * *sanitiser* is injected and the *structure* lives here:
 *
 *   * protocol carriers are dropped (`token`, `honeypot`, …);
 *   * `form_fields[name]` wire keys are flattened to `name`;
 *   * non-scalar leaves are not allowed to reach a sink;
 *   * values longer than the cap are truncated, not rejected — a long message
 *     field is a normal thing for a human to write.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Payload;

use Nvoos\FormsCore\Config\IngressConfig;

/**
 * Turns raw submitted fields into the map a sink receives.
 */
final class FieldNormalizer
{
    /**
     * Per-value sanitiser supplied by the adapter, or null for raw values.
     *
     * @var callable|null
     */
    private $sanitizeValue;

    /**
     * Per-name sanitiser supplied by the adapter, or null for raw names.
     *
     * @var callable|null
     */
    private $sanitizeName;

    /**
     * Constructor.
     *
     * @param callable|null $sanitizeValue Applied to every scalar leaf.
     * @param callable|null $sanitizeName  Applied to every field name.
     */
    public function __construct(?callable $sanitizeValue = null, ?callable $sanitizeName = null)
    {
        $this->sanitizeValue = $sanitizeValue;
        $this->sanitizeName = $sanitizeName;
    }

    /**
     * Normalise a raw field map.
     *
     * Reserved carriers are dropped, empty names are dropped, and every leaf is
     * truncated to the configured length and then passed to the sanitiser.
     * Order matters: truncating after sanitising would let a sanitiser expand a
     * value past the cap.
     *
     * @param array<string|int,mixed> $raw    Raw fields.
     * @param IngressConfig           $config Ladder configuration.
     * @return array<string,mixed>
     */
    public function normalize(array $raw, IngressConfig $config): array
    {
        $reserved = $config->reserved();
        $max = $config->maxFieldLength();
        $out = [];

        foreach ($raw as $name => $value) {
            $name = trim((string) $name);
            if ('' === $name || in_array($name, $reserved, true)) {
                continue;
            }

            if (null !== $this->sanitizeName) {
                $name = (string) call_user_func($this->sanitizeName, $name);
                if ('' === $name) {
                    continue;
                }
            }

            $out[$name] = $this->normalizeValue($value, $max);
        }

        return $out;
    }

    /**
     * Normalise one value (scalar or nested array).
     *
     * @param mixed $value Raw value.
     * @param int   $max   Character cap.
     * @return mixed
     */
    private function normalizeValue($value, int $max)
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = $this->normalizeValue($item, $max);
            }

            return $out;
        }

        // An object arrives only from a JSON body that used a nested structure
        // this contract does not define. It is not a value a sink can store, so
        // it becomes empty rather than fataling mid-submission.
        if (is_object($value) || is_resource($value)) {
            return '';
        }

        $value = null === $value ? '' : (string) $value;
        if (strlen($value) > $max) {
            $value = substr($value, 0, $max);
        }

        if (null !== $this->sanitizeValue) {
            $value = (string) call_user_func($this->sanitizeValue, $value);
        }

        return $value;
    }

    /**
     * Drop protocol-carrier keys from an already-flat field map.
     *
     * @param array<string,mixed> $fields   Fields.
     * @param string[]            $carriers Carrier names.
     * @return array<string,mixed>
     */
    public static function withoutReservedCarriers(array $fields, array $carriers): array
    {
        foreach ($carriers as $carrier) {
            unset($fields[(string) $carrier]);
        }

        return $fields;
    }

    /**
     * Flatten `form_fields[name]` wire keys into a `name => value` map.
     *
     * Only bracket keys are returned; a plain key belongs to no field group.
     * This is the shape a no-JS form POSTs when the front end has not been
     * enhanced yet.
     *
     * @param array<string,mixed> $fields Fields.
     * @return array<string,mixed>
     */
    public static function bracketFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $name => $value) {
            if (preg_match('/^form_fields\[(.+)\]$/', (string) $name, $matches)) {
                $out[$matches[1]] = $value;
            }
        }

        return $out;
    }
}
