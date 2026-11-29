<?php

/**
 * Immutable configuration for one run of the ingress ladder.
 *
 * Configuration arrives as plain arrays and is validated here, once, so every
 * gate can assume its inputs are sane. Nothing in this class reads a setting,
 * an option, a filter or an environment variable: the adapter decides where the
 * values come from, and the core never learns which host it is running on.
 *
 * Defaults are the shared contract. A product that wants a different value
 * states it at construction; a product that wants a different *behaviour* is
 * asking for a core change, not a config change.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Config;

use InvalidArgumentException;
use Nvoos\FormsCore\Gate\OriginGate;

/**
 * The ladder's configuration.
 */
final class IngressConfig
{
    /**
     * Request-body keys that are protocol carriers, never form fields.
     *
     * Both bridges used this exact list before the extraction. A field named
     * `token` is the captcha token; it must not be stored as a submitted value
     * or it could be mistaken for user input downstream.
     *
     * @var string[]
     */
    private const DEFAULT_RESERVED = [
        'form',
        'post_id',
        'fields',
        'honeypot',
        'timestamp',
        'page',
        'token',
        '_redirect',
        'idempotency_key',
    ];

    /**
     * Headers whose value IS an origin, in precedence order.
     *
     * @var string[]
     */
    private $originHeaders;

    /**
     * Headers whose value is a URL to reduce to its origin, in precedence order.
     *
     * @var string[]
     */
    private $refererHeaders;

    /**
     * Allowlisted origins, already normalised.
     *
     * @var string[]
     */
    private $origins;

    /**
     * Protocol carrier keys.
     *
     * @var string[]
     */
    private $reserved;

    /**
     * Maximum number of submitted fields.
     *
     * @var int
     */
    private $maxFields;

    /**
     * Maximum characters per field value; longer values are truncated.
     *
     * @var int
     */
    private $maxFieldLength;

    /**
     * Maximum request-body bytes.
     *
     * @var int
     */
    private $maxBodyBytes;

    /**
     * Peer addresses (or CIDR blocks) whose forwarding headers are believed.
     *
     * Empty by default: an empty list means every forwarded header is ignored, which is the safe default for an install that has not
     * configured a proxy.
     *
     * @var string[]
     */
    private $trustedProxies;

    /**
     * Rate-limit allowance per window.
     *
     * @var int
     */
    private $rateMax;

    /**
     * Rate-limit window, in seconds.
     *
     * @var int
     */
    private $rateWindow;

    /**
     * Accepted timestamp age, in milliseconds, in either direction.
     *
     * @var int
     */
    private $timestampWindowMs;

    /**
     * Captcha mode: `disabled`, or the provider id the adapter should use.
     *
     * The ladder only distinguishes on/off; naming the provider here lets the
     * adapter choose a verifier without the core knowing which vendors exist.
     *
     * @var string
     */
    private $captcha;

    /**
     * How long an idempotency claim lives, in seconds.
     *
     * @var int
     */
    private $idempotencyTtl;

    /**
     * Private constructor — use {@see self::fromArray()}.
     *
     * @param string[] $originHeaders  Headers that carry an origin.
     * @param string[] $refererHeaders Headers that carry a URL.
     * @param string[] $origins        Normalised allowlist.
     * @param string[] $reserved       Protocol carriers.
     * @param int      $maxFields      Field-count cap.
     * @param int      $maxFieldLength Per-value character cap.
     * @param int      $maxBodyBytes   Body-byte cap.
     * @param string[] $trustedProxies Trusted peer list.
     * @param int      $rateMax        Requests per window.
     * @param int      $rateWindow     Window in seconds.
     * @param int      $timestampWindowMs Timestamp tolerance in ms.
     * @param string   $captcha        Captcha mode (`disabled` or a provider id).
     * @param int      $idempotencyTtl  Claim lifetime in seconds.
     */
    private function __construct(
        array $originHeaders,
        array $refererHeaders,
        array $origins,
        array $reserved,
        int $maxFields,
        int $maxFieldLength,
        int $maxBodyBytes,
        array $trustedProxies,
        int $rateMax,
        int $rateWindow,
        int $timestampWindowMs,
        string $captcha,
        int $idempotencyTtl
    ) {
        $this->originHeaders = $originHeaders;
        $this->refererHeaders = $refererHeaders;
        $this->origins = $origins;
        $this->reserved = $reserved;
        $this->maxFields = $maxFields;
        $this->maxFieldLength = $maxFieldLength;
        $this->maxBodyBytes = $maxBodyBytes;
        $this->trustedProxies = $trustedProxies;
        $this->rateMax = $rateMax;
        $this->rateWindow = $rateWindow;
        $this->timestampWindowMs = $timestampWindowMs;
        $this->captcha = $captcha;
        $this->idempotencyTtl = $idempotencyTtl;
    }

    /**
     * Build a config from a plain array.
     *
     * Recognised keys: `origins`, `origin_headers`, `referer_headers`,
     * `reserved`, `max_fields`, `max_field_length`, `max_body_bytes`.
     *
     * @param array<string,mixed> $raw Raw configuration.
     * @return self
     *
     * @throws InvalidArgumentException When a cap is not a positive integer.
     */
    public static function fromArray(array $raw): self
    {
        $captcha = strtolower(trim((string) ($raw['captcha'] ?? 'disabled')));
        if (1 !== preg_match('/^[a-z][a-z0-9_]*$/', $captcha)) {
            // A free-form value is rejected so a typo cannot silently leave the
            // gate enabled but pointed at a provider nothing implements.
            throw new InvalidArgumentException('captcha must be a provider id such as "turnstile", or "disabled".');
        }

        $origins = [];
        foreach ((array) ($raw['origins'] ?? []) as $origin) {
            $normalised = OriginGate::normalizeOrigin((string) $origin);
            if ('' !== $normalised) {
                $origins[] = $normalised;
            }
        }

        return new self(
            self::stringList($raw['origin_headers'] ?? ['origin']),
            self::stringList($raw['referer_headers'] ?? ['referer']),
            array_values(array_unique($origins)),
            self::stringList($raw['reserved'] ?? self::DEFAULT_RESERVED),
            self::positiveInt($raw['max_fields'] ?? 100, 'max_fields'),
            self::positiveInt($raw['max_field_length'] ?? 10000, 'max_field_length'),
            self::positiveInt($raw['max_body_bytes'] ?? 262144, 'max_body_bytes'),
            self::stringList($raw['trusted_proxies'] ?? []),
            self::positiveInt($raw['rate_max'] ?? 5, 'rate_max'),
            self::positiveInt($raw['rate_window'] ?? 600, 'rate_window'),
            self::positiveInt($raw['timestamp_window_ms'] ?? 7200000, 'timestamp_window_ms'),
            $captcha,
            self::positiveInt($raw['idempotency_ttl'] ?? 600, 'idempotency_ttl')
        );
    }

    /**
     * Normalise a header-name or key list.
     *
     * @param mixed $value Raw list.
     * @return string[] Lowercased, non-empty, de-duplicated.
     */
    private static function stringList($value): array
    {
        $out = [];
        foreach ((array) $value as $item) {
            $item = strtolower(trim((string) $item));
            if ('' !== $item) {
                $out[] = $item;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Validate a cap.
     *
     * A zero or negative cap would make every request fail (or, worse, make the
     * cap vacuous); it is a configuration error, not a request error, so it is
     * rejected loudly at construction rather than at 3am under load.
     *
     * @param mixed  $value Raw value.
     * @param string $name  Key name, for the message.
     * @return int
     *
     * @throws InvalidArgumentException When the value is not positive.
     */
    private static function positiveInt($value, string $name): int
    {
        $int = (int) $value;
        if ($int < 1) {
            throw new InvalidArgumentException(sprintf('%s must be a positive integer.', $name));
        }

        return $int;
    }

    /**
     * Headers whose value is an origin, in precedence order.
     *
     * @return string[]
     */
    public function originHeaders(): array
    {
        return $this->originHeaders;
    }

    /**
     * Headers whose value is a URL to reduce to an origin, in precedence order.
     *
     * @return string[]
     */
    public function refererHeaders(): array
    {
        return $this->refererHeaders;
    }

    /**
     * Normalised allowlist.
     *
     * @return string[]
     */
    public function origins(): array
    {
        return $this->origins;
    }

    /**
     * Protocol carriers.
     *
     * @return string[]
     */
    public function reserved(): array
    {
        return $this->reserved;
    }

    /**
     * Field-count cap.
     *
     * @return int
     */
    public function maxFields(): int
    {
        return $this->maxFields;
    }

    /**
     * Per-value character cap.
     *
     * @return int
     */
    public function maxFieldLength(): int
    {
        return $this->maxFieldLength;
    }

    /**
     * Body-byte cap.
     *
     * @return int
     */
    public function maxBodyBytes(): int
    {
        return $this->maxBodyBytes;
    }

    /**
     * Peer addresses (or CIDR blocks) whose forwarding headers are believed.
     *
     * @return string[]
     */
    public function trustedProxies(): array
    {
        return $this->trustedProxies;
    }

    /**
     * Rate-limit allowance per window.
     *
     * @return int
     */
    public function rateMax(): int
    {
        return $this->rateMax;
    }

    /**
     * Rate-limit window, in seconds.
     *
     * @return int
     */
    public function rateWindow(): int
    {
        return $this->rateWindow;
    }

    /**
     * Accepted timestamp age, in milliseconds.
     *
     * @return int
     */
    public function timestampWindowMs(): int
    {
        return $this->timestampWindowMs;
    }

    /**
     * Captcha mode.
     *
     * @return string `disabled` or a provider id.
     */
    public function captcha(): string
    {
        return $this->captcha;
    }

    /**
     * Idempotency claim lifetime.
     *
     * @return int
     */
    public function idempotencyTtl(): int
    {
        return $this->idempotencyTtl;
    }
}
