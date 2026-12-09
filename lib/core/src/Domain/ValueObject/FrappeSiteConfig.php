<?php

/**
 * Immutable configuration for one Frappe site.
 *
 * Read from the host's SettingsStoreInterface so the same keys work on
 * WordPress (`wp_mcp_ai_settings` + `frappe_api_key`) and Laravel
 * (`config/oos` + `nvoos_settings` + `services.frappe.key`). No adapter needs
 * to change: the credential is resolved through `getApiKey('frappe')`.
 *
 * The object is deliberately tolerant: `fromSettings()` never throws for a
 * half-configured site. `problems()` explains what is missing and the tools
 * turn that into `frappe_not_configured`, which a model can report without a
 * stack trace.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

use Nvoos\Core\Domain\Contract\SettingsStoreInterface;

final readonly class FrappeSiteConfig
{
    public const TRANSPORT_MCP = 'mcp';
    public const TRANSPORT_REST = 'rest';

    public const AUTH_TOKEN = 'token';
    public const AUTH_BEARER = 'bearer';
    public const AUTH_BASIC = 'basic';
    public const AUTH_HEADER = 'header';
    public const AUTH_NONE = 'none';

    public const TRANSPORTS = array( self::TRANSPORT_MCP, self::TRANSPORT_REST );
    public const AUTH_MODES = array(
        self::AUTH_TOKEN,
        self::AUTH_BEARER,
        self::AUTH_BASIC,
        self::AUTH_HEADER,
        self::AUTH_NONE,
    );

    /**
     * Field families the tools remove from every response by default.
     *
     * These are not credentials; they are business-sensitive columns (payroll,
     * bank, tax) that a DocPerm cannot distinguish from the rest of a document.
     * Operators can replace the list with `frappe_sensitive_fields`, or disable
     * it with the value `none`.
     */
    public const DEFAULT_SENSITIVE_FIELDS = array(
        'salary',
        'gross_pay',
        'net_pay',
        'bank_account',
        'bank_account_no',
        'iban',
        'swift',
        'tax_id',
        'national_id',
        'ssn',
    );

    /**
     * @param bool   $enabled          Master switch.
     * @param string $baseUrl          Site origin (and optional sub-path), no trailing slash.
     * @param string $transport        `mcp` or `rest`.
     * @param string $authMode         One of AUTH_MODES.
     * @param string $credential       Secret used by the auth mode; never logged.
     * @param string $headerName       Header name for `header` auth.
     * @param int    $timeout          Request timeout in seconds.
     * @param int    $maxRows          Hard cap for list limits.
     * @param int    $maxResponseBytes Hard cap for a response body.
     * @param string $siteLabel        Cosmetic site name for tool output.
     * @param list<string> $sensitiveFields Field families removed from every response.
     */
    public function __construct(
        public bool $enabled,
        public string $baseUrl,
        public string $transport,
        public string $authMode,
        public string $credential,
        public string $headerName,
        public int $timeout,
        public int $maxRows,
        public int $maxResponseBytes,
        public string $siteLabel,
        public array $sensitiveFields = self::DEFAULT_SENSITIVE_FIELDS,
    ) {
    }

    /**
     * Build the configuration from the host settings store.
     */
    public static function fromSettings(SettingsStoreInterface $settings): self
    {
        $baseUrl = trim((string) $settings->get('frappe_base_url', ''));
        $baseUrl = rtrim($baseUrl, '/');

        $transport = strtolower(trim((string) $settings->get('frappe_transport', self::TRANSPORT_MCP)));

        if (! in_array($transport, self::TRANSPORTS, true)) {
            $transport = self::TRANSPORT_MCP;
        }

        $authMode = strtolower(trim((string) $settings->get('frappe_auth_mode', self::AUTH_TOKEN)));

        if (! in_array($authMode, self::AUTH_MODES, true)) {
            $authMode = self::AUTH_TOKEN;
        }

        $credential = $settings->getApiKey('frappe');

        $headerName = trim((string) $settings->get('frappe_header_name', 'Authorization'));

        if ('' === $headerName) {
            $headerName = 'Authorization';
        }

        return new self(
            (bool) $settings->get('frappe_enabled', false),
            $baseUrl,
            $transport,
            $authMode,
            is_string($credential) ? trim($credential) : '',
            $headerName,
            self::clamp((int) $settings->get('frappe_timeout', 20), 3, 120),
            self::clamp((int) $settings->get('frappe_max_rows', 100), 1, 500),
            self::clamp((int) $settings->get('frappe_max_response_bytes', 1048576), 65536, 8388608),
            trim((string) $settings->get('frappe_site_label', '')),
            self::parseSensitiveFields((string) $settings->get('frappe_sensitive_fields', '')),
        );
    }

    /**
     * Parse the comma-separated sensitive field list.
     *
     * Empty keeps the defaults; `none` disables the list. Terms are lowercased
     * and tokenised by the tools, so `bank_account` matches `bank_account_no`.
     *
     * @return list<string>
     */
    private static function parseSensitiveFields(string $raw): array
    {
        $raw = trim($raw);

        if ('' === $raw) {
            return self::DEFAULT_SENSITIVE_FIELDS;
        }

        if (0 === strcasecmp($raw, 'none')) {
            return array();
        }

        $terms = array();

        foreach (explode(',', strtolower($raw)) as $term) {
            $term = trim($term);

            if ('' === $term || 1 !== preg_match('/^[a-z0-9_ -]{1,40}$/', $term)) {
                continue;
            }

            $terms[$term] = true;

            if (count($terms) >= 50) {
                break;
            }
        }

        return array() === $terms ? self::DEFAULT_SENSITIVE_FIELDS : array_keys($terms);
    }

    /**
     * What prevents this configuration from serving a request.
     *
     * @return array<string, string> Field name → human sentence.
     */
    public function problems(): array
    {
        $problems = array();

        if (! $this->enabled) {
            $problems['enabled'] = 'The Frappe integration is disabled.';
        }

        if ('' === $this->baseUrl) {
            $problems['base_url'] = 'The Frappe base URL is not configured.';
        } else {
            $parts = parse_url($this->baseUrl);

            if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
                $problems['base_url'] = 'The Frappe base URL must be an absolute http(s) URL.';
            } elseif (! in_array(strtolower((string) $parts['scheme']), array( 'http', 'https' ), true)) {
                $problems['base_url'] = 'The Frappe base URL must use http or https.';
            } elseif (isset($parts['user']) || isset($parts['pass'])) {
                $problems['base_url'] = 'The Frappe base URL must not contain credentials.';
            } elseif (isset($parts['fragment']) || isset($parts['query'])) {
                $problems['base_url'] = 'The Frappe base URL must not contain a query string or fragment.';
            }
        }

        if (self::AUTH_NONE !== $this->authMode && '' === $this->credential) {
            $problems['credential'] = 'No Frappe credential is configured (expected frappe_api_key).';
        }

        if (self::AUTH_HEADER === $this->authMode && '' === trim($this->headerName)) {
            $problems['header_name'] = 'The Frappe header name is empty.';
        }

        return $problems;
    }

    /**
     * Whether every required field is present and valid.
     */
    public function isConfigured(): bool
    {
        return array() === $this->problems();
    }

    /**
     * One sentence explaining the first configuration problem.
     */
    public function configurationError(): string
    {
        $problems = $this->problems();

        return array() === $problems ? '' : (string) reset($problems);
    }

    /**
     * A site label for tool output: the configured name, else the host.
     */
    public function label(): string
    {
        if ('' !== $this->siteLabel) {
            return $this->siteLabel;
        }

        $host = (string) parse_url($this->baseUrl, PHP_URL_HOST);

        return '' !== $host ? $host : 'frappe';
    }

    /**
     * Clamp an integer to a closed range.
     */
    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }
}
