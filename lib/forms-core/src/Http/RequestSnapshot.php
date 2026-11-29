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
     * Private constructor — use {@see self::fromArray()}.
     *
     * @param string                $method  HTTP method.
     * @param array<string,string>  $headers Lowercase name to value.
     * @param string                $body    Raw body.
     * @param string                $peer    Direct peer address.
     */
    private function __construct(string $method, array $headers, string $body, string $peer)
    {
        $this->method = $method;
        $this->headers = $headers;
        $this->body = $body;
        $this->peer = $peer;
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
            (string) ($raw['peer'] ?? '')
        );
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
