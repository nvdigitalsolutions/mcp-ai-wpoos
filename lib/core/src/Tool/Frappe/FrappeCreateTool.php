<?php

/**
 * Shared ground for the Frappe draft-writing tools.
 *
 * Writes are the first Frappe operation with a side effect, so the contract is
 * narrow on purpose:
 *
 *  - **Draft only.** The client forces `docstatus` to 0. Nothing in this
 *    toolkit submits, cancels or deletes a document.
 *  - **Typed field allowlists.** Each tool names its DocType and maps a small,
 *    fixed argument set. There is no generic "create any document" tool, so a
 *    model cannot invent a field, a child table or a target DocType.
 *  - **Preview first.** `dry_run` returns the exact payload without calling the
 *    site. On WordPress the destructive-operations gate additionally requires
 *    `confirm_destructive` before the call proceeds.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Error\FrappeApiException;

abstract class FrappeCreateTool extends FrappeTool
{
    /**
     * A write is state-changing on the site, so the flag vocabulary says so.
     *
     * `write` and `state-changing` are what the read-only profile guard and the
     * WordPress destructive-operations gate look for.
     *
     * @return string[]
     */
    public function getCapabilityFlags(): array
    {
        return array( 'external-api', 'network-dependent', 'state-changing', 'write', 'requires-credentials' );
    }

    /**
     * Create a draft, or preview the exact payload when `dry_run` is set.
     *
     * @param array<string, mixed>       $arguments Raw tool arguments.
     * @param array<string, scalar|null> $values    Validated field values.
     */
    protected function createDraft(string $doctype, array $arguments, array $values): mixed
    {
        if ($this->boolArg($arguments, 'dry_run')) {
            $payload = array(
                'dry_run'      => true,
                'doctype'      => $doctype,
                'site'         => $this->site(),
                'would_create' => $values,
            );

            $cap = $this->enforceOutputCap($payload);

            if (null !== $cap) {
                return $cap;
            }

            return $this->success(sprintf('Dry run: would create a %s draft.', $doctype), $payload);
        }

        try {
            $document = $this->client->createDocument($doctype, $values);
        } catch (FrappeApiException $error) {
            return $this->failure($error);
        }

        $payload = array(
            'doctype'  => $doctype,
            'site'     => $this->site(),
            'document' => $this->redact($document),
        );

        $cap = $this->enforceOutputCap($payload);

        if (null !== $cap) {
            return $cap;
        }

        $name = is_string($document['name'] ?? null) ? $document['name'] : '';

        return $this->success(
            '' === $name ? sprintf('Created a %s draft.', $doctype) : sprintf('Created %s draft %s.', $doctype, $name),
            $payload
        );
    }

    /**
     * Validated text for a field.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return string|false|null The text; null when absent or empty; false when
     *                           present but invalid (too long or control bytes).
     */
    protected function textArg(array $arguments, string $key, int $max): string|false|null
    {
        if (! array_key_exists($key, $arguments)) {
            return null;
        }

        if (! is_scalar($arguments[$key])) {
            return false;
        }

        $value = trim((string) $arguments[$key]);

        if ('' === $value) {
            return null;
        }

        if (strlen($value) > $max) {
            return false;
        }

        // Text editors accept newlines and tabs; refuse every other control byte.
        return 1 === preg_match('/^[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*$/u', $value) ? $value : false;
    }

    /**
     * Validated `YYYY-MM-DD` date.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return string|false|null The date; null when absent; false when invalid.
     */
    protected function dateArg(array $arguments, string $key): string|false|null
    {
        if (! array_key_exists($key, $arguments)) {
            return null;
        }

        if (
            ! is_string($arguments[$key])
            || 1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($arguments[$key]), $match)
        ) {
            return false;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? $match[0] : false;
    }

    /**
     * A value constrained to a fixed vocabulary.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     * @param list<string>         $allowed   Allowed values, exact case.
     *
     * @return string|false|null The value; null when absent; false when outside
     *                           the vocabulary.
     */
    protected function selectArg(array $arguments, string $key, array $allowed): string|false|null
    {
        if (! array_key_exists($key, $arguments)) {
            return null;
        }

        if (! is_string($arguments[$key])) {
            return false;
        }

        $value = trim($arguments[$key]);

        return in_array($value, $allowed, true) ? $value : false;
    }

    /**
     * A boolean argument with a default.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    protected function boolArg(array $arguments, string $key, bool $default = false): bool
    {
        if (! array_key_exists($key, $arguments)) {
            return $default;
        }

        $value = $arguments[$key];

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return 0 !== (int) $value;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), array( '1', 'true', 'yes', 'on' ), true);
        }

        return $default;
    }

    /**
     * A validated email address.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return string|false|null The address; null when absent or empty; false when invalid.
     */
    protected function emailArg(array $arguments, string $key): string|false|null
    {
        if (! array_key_exists($key, $arguments)) {
            return null;
        }

        if (! is_string($arguments[$key])) {
            return false;
        }

        $value = trim($arguments[$key]);

        if ('' === $value) {
            return null;
        }

        if (strlen($value) > 140) {
            return false;
        }

        return false !== filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : false;
    }

    /**
     * A validated phone number: digits, spaces, dashes, parentheses and a leading +.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return string|false|null The number; null when absent or empty; false when invalid.
     */
    protected function phoneArg(array $arguments, string $key): string|false|null
    {
        if (! array_key_exists($key, $arguments)) {
            return null;
        }

        if (! is_string($arguments[$key])) {
            return false;
        }

        $value = trim($arguments[$key]);

        if ('' === $value) {
            return null;
        }

        return 1 === preg_match('/^\+?[0-9][0-9 ()\-]{4,39}$/', $value) ? $value : false;
    }

    /**
     * A Frappe User name: an email address, or a login such as `Administrator`.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     *
     * @return string|false|null The user; null when absent; false when invalid.
     */
    protected function userArg(array $arguments, string $key): string|false|null
    {
        if (! array_key_exists($key, $arguments)) {
            return null;
        }

        if (! is_string($arguments[$key])) {
            return false;
        }

        $value = trim($arguments[$key]);

        if ('' === $value || strlen($value) > 140) {
            return false;
        }

        $pattern = '/^(?:[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}|[A-Za-z0-9._-]{1,140})$/';

        return 1 === preg_match($pattern, $value) ? $value : false;
    }
}
