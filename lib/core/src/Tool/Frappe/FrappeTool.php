<?php

/**
 * Shared ground for the Frappe toolkit.
 *
 * Three jobs, and nothing else:
 *
 *  - **One capability.** Business data is not editorial content, so every
 *    Frappe tool requires `manage_options` on WordPress. The Frappe user's own
 *    DocPerms remain the real boundary.
 *  - **One failure shape.** A classified client exception becomes the canonical
 *    envelope with the core code, HTTP status, Frappe error type and any
 *    `retry_after`.
 *  - **Argument hygiene.** DocType, field, filter and order-by validation lives
 *    here so the five tools cannot drift apart.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tool\Frappe;

use Nvoos\Core\Domain\Contract\ErrorFactoryInterface;
use Nvoos\Core\Domain\Contract\FrappeClientInterface;
use Nvoos\Core\Domain\Contract\ToolCapabilityFlagsInterface;
use Nvoos\Core\Domain\Error\FrappeApiException;
use Nvoos\Core\Tool\AbstractTool;

abstract class FrappeTool extends AbstractTool implements ToolCapabilityFlagsInterface
{
    private const MAX_FIELDS = 50;
    private const MAX_FILTERS = 20;
    private const MAX_OUTPUT_BYTES = 1048576;

    /**
     * Fields whose values never leave the bridge, regardless of DocPerm.
     *
     * A generic document reader can otherwise return an API secret stored on a
     * settings-like DocType, or a payroll field on a custom app. This is a
     * safety net, not a substitute for permissions.
     */
    private const SENSITIVE_KEY = '/^(password|passwd|secret|token|api_key|api_secret|access_token'
        . '|refresh_token|private_key|client_secret)$/i';

    private const SENSITIVE_SUFFIX = '/(_password|_secret|_token|_private_key|_api_key)$/i';

    /**
     * Configured business-sensitive terms, resolved once.
     *
     * @var list<string>|null
     */
    private ?array $sensitiveTerms = null;

    public function __construct(
        ErrorFactoryInterface $errors,
        protected readonly FrappeClientInterface $client,
    ) {
        parent::__construct($errors);
    }

    public function getRequiredCapability(): string
    {
        return 'manage_options';
    }

    /**
     * @return string[]
     */
    public function getCapabilityFlags(): array
    {
        return array( 'external-api', 'network-dependent', 'read-only', 'requires-credentials' );
    }

    /**
     * Refuse before a request when the site is not configured.
     */
    protected function guard(): mixed
    {
        if ($this->client->isConfigured()) {
            return null;
        }

        return $this->errors->create(
            'frappe_not_configured',
            $this->client->configurationError() ?: 'The Frappe integration is not configured.'
        );
    }

    /**
     * A refused site call, as the canonical error envelope.
     */
    protected function failure(FrappeApiException $error): mixed
    {
        $data = array();

        if ($error->statusCode > 0) {
            $data['status'] = $error->statusCode;
        }

        if ('' !== $error->apiCode) {
            $data['api_code'] = $error->apiCode;
        }

        if ($error->retryAfter > 0) {
            $data['retry_after'] = $error->retryAfter;
        }

        if (array() !== $error->payload) {
            $data = array_merge($data, $error->payload);
        }

        return $this->errors->create($error->errorCode, $error->getMessage(), $data);
    }

    /**
     * The site label for tool output.
     */
    protected function site(): string
    {
        return $this->client->siteLabel();
    }

    /**
     * A DocType name from the arguments, or '' when unusable.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    protected function doctypeArg(array $arguments): string
    {
        $value = isset($arguments['doctype']) && is_scalar($arguments['doctype'])
            ? trim((string) $arguments['doctype'])
            : '';

        return 1 === preg_match('/^[A-Za-z][A-Za-z0-9 _-]{0,99}$/', $value) ? $value : '';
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
     * A document name, or '' when unusable.
     *
     * Frappe names can contain spaces (a Customer is named after the company),
     * so only control characters and an over-long value are refused.
     */
    protected function documentName(mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $value = trim((string) $value);

        if ('' === $value || strlen($value) > 140) {
            return '';
        }

        return 1 === preg_match('/^[^\x00-\x1F\x7F]+$/u', $value) ? $value : '';
    }

    /**
     * A document name from the arguments, or '' when unusable.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    protected function nameArg(array $arguments): string
    {
        return $this->documentName($arguments['name'] ?? null);
    }

    /**
     * Validate `fields`. Returns null on an invalid shape (never on empty).
     *
     * @param array<string, mixed> $arguments Tool arguments.
     * @return list<string>|null
     */
    protected function fieldsArg(array $arguments): ?array
    {
        if (! array_key_exists('fields', $arguments) || array() === $arguments['fields']) {
            return array();
        }

        $raw = $arguments['fields'];

        if (! is_array($raw) || count($raw) > self::MAX_FIELDS) {
            return null;
        }

        $fields = array();

        foreach ($raw as $field) {
            if (! is_string($field) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $field)) {
                return null;
            }

            $fields[ $field ] = true;
        }

        return array_keys($fields);
    }

    /**
     * Validate `filters` as a flat equality map. Returns null when invalid.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     * @return array<string, string|int|float|bool|null>|null
     */
    protected function filtersArg(array $arguments): ?array
    {
        if (! array_key_exists('filters', $arguments) || array() === $arguments['filters']) {
            return array();
        }

        $raw = $arguments['filters'];

        if (! is_array($raw) || count($raw) > self::MAX_FILTERS) {
            return null;
        }

        $filters = array();

        foreach ($raw as $field => $value) {
            if (! is_string($field) || 1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $field)) {
                return null;
            }

            if (! is_scalar($value) && null !== $value) {
                return null;
            }

            $filters[ $field ] = $value;
        }

        return $filters;
    }

    /**
     * Validate `order_by` (`field asc|desc`). Returns null when invalid.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    protected function orderByArg(array $arguments): ?string
    {
        if (! array_key_exists('order_by', $arguments) || '' === trim((string) $arguments['order_by'])) {
            return '';
        }

        $value = trim((string) $arguments['order_by']);

        return 1 === preg_match('/^[A-Za-z_][A-Za-z0-9_]*\s+(asc|desc)$/i', $value) ? $value : null;
    }

    /**
     * Clamp a limit to the schema's range.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    protected function limitArg(array $arguments, int $default, int $max = 200): int
    {
        return $this->intArg($arguments, 'limit', $default, 1, $max);
    }

    /**
     * Clamp a named integer argument to a range, falling back to a default.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    protected function intArg(array $arguments, string $key, int $default, int $min, int $max): int
    {
        $value = isset($arguments[ $key ]) && is_numeric($arguments[ $key ])
            ? (int) $arguments[ $key ]
            : $default;

        return max($min, min($max, $value));
    }

    /**
     * Clamp a start offset.
     *
     * @param array<string, mixed> $arguments Tool arguments.
     */
    protected function startArg(array $arguments): int
    {
        $value = isset($arguments['start']) && is_numeric($arguments['start'])
            ? (int) $arguments['start']
            : 0;

        return max(0, min(1000000, $value));
    }

    /**
     * Recursively drop secret-like keys from a document or row.
     *
     * @param array<mixed, mixed> $data
     *
     * @return array<mixed, mixed>
     */
    protected function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                unset($data[ $key ]);
                continue;
            }

            if (is_array($value)) {
                $data[ $key ] = $this->redact($value);
            }
        }

        return $data;
    }

    /**
     * Refuse an output that would blow the prompt budget. Null means "fits".
     *
     * @param array<string, mixed> $payload
     */
    protected function enforceOutputCap(array $payload): mixed
    {
        $encoded = json_encode($payload);

        if (false === $encoded || strlen($encoded) <= self::MAX_OUTPUT_BYTES) {
            return null;
        }

        return $this->errors->create(
            'frappe_response_too_large',
            'The projected Frappe response is too large. Pass `fields` to select fewer columns, or lower `limit`.',
            array( 'limit_bytes' => self::MAX_OUTPUT_BYTES )
        );
    }

    protected function isSensitiveKey(string $key): bool
    {
        return 1 === preg_match(self::SENSITIVE_KEY, $key)
            || 1 === preg_match(self::SENSITIVE_SUFFIX, $key)
            || $this->matchesSensitiveTerm($key);
    }

    /**
     * Whether a field name belongs to a configured sensitive family.
     *
     * Read tools use this through `redact()`; the aggregate tool uses it to
     * refuse a summary of a payroll or bank column.
     */
    protected function isSensitiveField(string $field): bool
    {
        return $this->isSensitiveKey($field);
    }

    /**
     * Whether a key contains a configured sensitive term as whole tokens.
     *
     * Matching is token-based, not a raw substring: `ssn` does not redact
     * `class_name`, while `bank_account` redacts `bank_account_no` and
     * `salary` redacts `salary_mode`. Over-redacting payroll metadata is the
     * safer direction.
     */
    private function matchesSensitiveTerm(string $key): bool
    {
        $keyTokens = $this->tokens($key);

        if (array() === $keyTokens) {
            return false;
        }

        foreach ($this->sensitiveTerms() as $term) {
            $termTokens = $this->tokens($term);
            $width     = count($termTokens);

            if (0 === $width) {
                continue;
            }

            for ($offset = 0; $offset + $width <= count($keyTokens); $offset++) {
                if (array_slice($keyTokens, $offset, $width) === $termTokens) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Lowercase alphanumeric tokens for a field name or term.
     *
     * @return list<string>
     */
    private function tokens(string $value): array
    {
        $parts = preg_split('/[^a-z0-9]+/', strtolower($value)) ?: array();
        $tokens = array();

        foreach ($parts as $part) {
            if ('' !== $part) {
                $tokens[] = $part;
            }
        }

        return $tokens;
    }

    /**
     * The configured sensitive terms, defaulting to the shipping list.
     *
     * @return list<string>
     */
    private function sensitiveTerms(): array
    {
        if (null === $this->sensitiveTerms) {
            $this->sensitiveTerms = $this->client->sensitiveFields();
        }

        return $this->sensitiveTerms;
    }
}
