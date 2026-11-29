<?php

/**
 * An immutable snapshot of the parts of a request the ladder is allowed to see.
 *
 * The ladder never touches a superglobal, a framework request object or a
 * WordPress function. It receives this value object, so the same gate code runs
 * unchanged inside WordPress and inside a unit test.
 *
 * Header names are lowercased on the way in, because HTTP field names are
 * case-insensitive and every platform disagrees about casing in practice.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Http;

/**
 * The request as the ladder sees it.
 */
final class RequestSnapshot
{
    /**
     * HTTP method, uppercased.
     *
     * @var string
     */
    private $method;

    /**
     * Header name (lowercase) to first value.
     *
     * @var array<string,string>
     */
    private $headers;

    /**
     * Raw body bytes.
     *
     * @var string
     */
    private $body;

    /**
     * The direct peer address (`REMOTE_ADDR`), never a forwarded value.
     *
     * @var string
     */
    private $peer;

    /**
     * Parsed carrier values (honeypot, timestamp, resolved_ip, …).
     *
     * The ladder needs the *semantic* request — which timestamp the body
     * carried, what the honeypot held, which address the proxy gate resolved —
     * but parsing is the adapter's job (it needs `json_decode`, `wp_unslash`
     * and a body reader). Attaching the parsed result here keeps the gates on
     * plain values instead of teaching the core how each host parses a body.
     *
     * @var array<string,mixed>
     */
    private $payload;

    /**
     * Private constructor — use {@see self::fromArray()}.
     *
     * @param string                $method  HTTP method.
     * @param array<string,string>  $headers Lowercase name to value.
     * @param string                $body    Raw body.
     * @param string                $peer    Direct peer address.
     * @param array<string,mixed>   $payload Parsed carrier values.
     */
    private function __construct(string $method, array $headers, string $body, string $peer, array $payload)
    {
        $this->method = $method;
        $this->headers = $headers;
        $this->body = $body;
        $this->peer = $peer;
        $this->payload = $payload;
    }

    /**
     * Build a snapshot from a plain array.
     *
     * Recognised keys: `method`, `headers`, `body`, `peer`. Header values may be
     * a string or a list of strings; the first value wins, which is what every
     * server does for a repeated field.
     *
     * @param array<string,mixed> $raw Raw request parts.
     * @return self
     */
    public static function fromArray(array $raw): self
    {
        $headers = [];
        foreach ((array) ($raw['headers'] ?? []) as $name => $value) {
            $name = strtolower(trim((string) $name));
            if ('' === $name) {
                continue;
            }

            if (is_array($value)) {
                $value = [] === $value ? '' : reset($value);
            }

            $headers[$name] = is_scalar($value) ? (string) $value : '';
        }

        return new self(
            strtoupper(trim((string) ($raw['method'] ?? 'POST'))),
            $headers,
            (string) ($raw['body'] ?? ''),
            (string) ($raw['peer'] ?? ''),
            (array) ($raw['payload'] ?? [])
        );
    }

    /**
     * A copy carrying parsed carrier values.
     *
     * Immutable: the adapter parses once and hands the gates a new snapshot,
     * so no gate can mutate the request another gate already evaluated.
     *
     * @param array<string,mixed> $payload Parsed carrier values.
     * @return self
     */
    public function withPayload(array $payload): self
    {
        return new self($this->method, $this->headers, $this->body, $this->peer, $payload);
    }

    /**
     * One parsed carrier value.
     *
     * @param string $key     Carrier name.
     * @param mixed  $default Value when absent.
     * @return mixed
     */
    public function payload(string $key, $default = null)
    {
        return array_key_exists($key, $this->payload) ? $this->payload[$key] : $default;
    }

    /**
     * Whether a parsed carrier is present.
     *
     * `payload()` cannot distinguish "absent" from "present but null", and the
     * timestamp gate needs that distinction: a JSON submission with no
     * timestamp is a bot signal, while a form-encoded one legitimately omits
     * it.
     *
     * @param string $key Carrier name.
     * @return bool
     */
    public function hasPayload(string $key): bool
    {
        return array_key_exists($key, $this->payload);
    }

    /**
     * Every parsed carrier value.
     *
     * @return array<string,mixed>
     */
    public function payloads(): array
    {
        return $this->payload;
    }

    /**
     * HTTP method, uppercased.
     *
     * @return string
     */
    public function method(): string
    {
        return $this->method;
    }

    /**
     * One header value, or '' when absent.
     *
     * @param string $name Header name, any case.
     * @return string
     */
    public function header(string $name): string
    {
        $name = strtolower($name);

        return $this->headers[$name] ?? '';
    }

    /**
     * All headers, lowercased.
     *
     * @return array<string,string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Raw body bytes.
     *
     * @return string
     */
    public function body(): string
    {
        return $this->body;
    }

    /**
     * Actual body length in bytes.
     *
     * This is the trustworthy value. `Content-Length` is client-declared and
     * may be absent (chunked) or wrong, so a cap check consults both.
     *
     * @return int
     */
    public function bodyBytes(): int
    {
        return strlen($this->body);
    }

    /**
     * The client-declared `Content-Length`, or null when missing or invalid.
     *
     * @return int|null
     */
    public function declaredLength(): ?int
    {
        $raw = trim($this->header('content-length'));
        if ('' === $raw || ! ctype_digit($raw)) {
            return null;
        }

        return (int) $raw;
    }

    /**
     * The direct peer address (`REMOTE_ADDR`).
     *
     * @return string
     */
    public function peer(): string
    {
        return $this->peer;
    }
}
