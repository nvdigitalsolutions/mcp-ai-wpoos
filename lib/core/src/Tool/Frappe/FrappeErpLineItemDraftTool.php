<?php

/**
 * Shared ground for ERPNext transaction drafts that carry line items.
 *
 * Purchase Order and Quotation both take a fixed header plus an `items` child
 * table. This base owns the outer shape: a non-empty list, a line cap, an
 * exact field allowlist per tool, and header defaults copied into lines that
 * omit them. Each tool owns its per-line rules, because a purchase line needs
 * `item_code` and `schedule_date` while a quotation line may be free text.
 *
 * The client still refuses a child row that is not a flat scalar object, so a
 * line cannot smuggle a nested document.
 *
 * @package Nvoos\Core
 * @since   3.4.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

abstract class FrappeErpLineItemDraftTool extends FrappeCreateTool
{
    protected const MAX_LINES = 50;
    protected const MAX_NAME = 140;
    protected const MAX_DESCRIPTION = 1000;
    protected const MAX_UOM = 20;
    protected const MAX_QTY = 1000000000.0;
    protected const MAX_RATE = 1000000000000.0;

    /**
     * The line fields this tool accepts, exactly.
     *
     * @return list<string>
     */
    abstract protected function lineFields(): array;

    /**
     * Header values applied to a line that omits the field.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     * @return array<string, string>
     */
    protected function lineDefaults(array $arguments): array
    {
        return array();
    }

    /**
     * Validate one line row.
     *
     * @param array<string, mixed> $row      The raw line.
     * @param int                  $index    Zero-based line index.
     * @param array<string, string> $defaults Header defaults for this call.
     * @return array{line: array<string, mixed>|null, error: string|null}
     */
    abstract protected function validateLine(array $row, int $index, array $defaults): array;

    /**
     * Validate and normalise the `items` argument.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     * @return array{lines: list<array<string, mixed>>, error: string|null}
     */
    protected function lineItems(array $arguments): array
    {
        $raw = $arguments['items'] ?? null;

        if (! is_array($raw) || ! array_is_list($raw) || array() === $raw) {
            return array( 'lines' => array(), 'error' => 'At least one line item is required.' );
        }

        if (count($raw) > self::MAX_LINES) {
            return array(
                'lines' => array(),
                'error' => sprintf('At most %d line items are allowed.', self::MAX_LINES),
            );
        }

        $allowed  = $this->lineFields();
        $defaults = $this->lineDefaults($arguments);
        $lines    = array();

        foreach (array_values($raw) as $index => $row) {
            if (! is_array($row) || array_is_list($row) || array() === $row) {
                return array(
                    'lines' => array(),
                    'error' => sprintf('Line %d must be an object.', $index + 1),
                );
            }

            foreach (array_keys($row) as $key) {
                if (! is_string($key) || ! in_array($key, $allowed, true)) {
                    return array(
                        'lines' => array(),
                        'error' => sprintf('Line %d has an unsupported field.', $index + 1),
                    );
                }
            }

            $checked = $this->validateLine($row, $index, $defaults);

            if (null !== $checked['error']) {
                return array( 'lines' => array(), 'error' => $checked['error'] );
            }

            if (null !== $checked['line']) {
                $lines[] = $checked['line'];
            }
        }

        if (array() === $lines) {
            return array( 'lines' => array(), 'error' => 'At least one line item is required.' );
        }

        return array( 'lines' => $lines, 'error' => null );
    }

    /**
     * A trimmed line string, or null when absent or empty.
     *
     * @param array<string, mixed> $row The line.
     *
     * @return string|false|null The text; false when present but invalid.
     */
    protected function lineString(array $row, string $key, int $max): string|false|null
    {
        if (! array_key_exists($key, $row)) {
            return null;
        }

        if (! is_scalar($row[ $key ])) {
            return false;
        }

        $value = trim((string) $row[ $key ]);

        if ('' === $value) {
            return null;
        }

        if (strlen($value) > $max) {
            return false;
        }

        return 1 === preg_match('/^[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*$/u', $value) ? $value : false;
    }

    /**
     * A line number inside a range, or null when absent.
     *
     * @param array<string, mixed> $row The line.
     *
     * @return float|false|null The number; false when present but invalid.
     */
    protected function lineNumber(array $row, string $key, float $min, float $max): float|false|null
    {
        if (! array_key_exists($key, $row)) {
            return null;
        }

        if (! is_numeric($row[ $key ])) {
            return false;
        }

        $value = (float) $row[ $key ];

        return $value >= $min && $value <= $max ? $value : false;
    }

    /**
     * A number argument inside a range, or null when absent.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return float|false|null The number; false when present but invalid.
     */
    protected function numberArg(array $arguments, string $key, float $min, float $max): float|false|null
    {
        if (! array_key_exists($key, $arguments)) {
            return null;
        }

        if (! is_numeric($arguments[ $key ])) {
            return false;
        }

        $value = (float) $arguments[ $key ];

        return $value >= $min && $value <= $max ? $value : false;
    }

    /**
     * A strict `YYYY-MM-DD` date, or null.
     */
    protected function validDate(string $value): ?string
    {
        if (1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $match)) {
            return null;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? $match[0] : null;
    }

    /**
     * A line-scoped validation result.
     *
     * @return array{line: null, error: string}
     */
    protected function lineError(int $index, string $message): array
    {
        return array(
            'line'  => null,
            'error' => sprintf('Line %d: %s', $index + 1, $message),
        );
    }

    /**
     * Copy an optional string onto a line.
     *
     * @param array<string, mixed> $line The line being built.
     * @param string|false|null    $value A validated line string.
     */
    protected function setString(array &$line, string $key, string|false|null $value): void
    {
        if (is_string($value)) {
            $line[ $key ] = $value;
        }
    }

    /**
     * Copy an optional number onto a line.
     *
     * @param array<string, mixed> $line The line being built.
     * @param float|false|null     $value A validated line number.
     */
    protected function setNumber(array &$line, string $key, float|false|null $value): void
    {
        if (is_float($value)) {
            $line[ $key ] = $value;
        }
    }
}
