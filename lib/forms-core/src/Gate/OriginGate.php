<?php

/**
 * Origin and Fetch Metadata gate — the same-origin decision, made once.
 *
 * Two checks, one gate, because they answer one question: did a page on an
 * allowlisted origin initiate this submission?
 *
 *   1. `Sec-Fetch-Site` is browser-set and page script cannot forge it, so
 *      `cross-site` is decisive on its own. A missing value is NOT a pass — it
 *      falls through to the allowlist below.
 *   2. The origin is taken from the first header that carries one (the header
 *      list is configuration, because the managed storefront proxies
 *      server-side and states its public origin explicitly), falling back to a
 *      `Referer` reduced to its origin. The result must match the allowlist.
 *
 * Fail-closed by construction: an unparseable, absent, or literal `null` origin
 * is a rejection, never a pass.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Sec-Fetch-Site
 * @see https://www.rfc-editor.org/rfc/rfc6454 (origin serialisation)
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;

/**
 * Same-origin enforcement.
 */
final class OriginGate
{
    /**
     * HTTP status for a refused origin.
     */
    private const STATUS = 403;

    /**
     * Evaluate the request.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        // Fetch Metadata first: a cross-site initiator is decisive, so it must
        // not be able to reach the allowlist check at all.
        if ('cross-site' === strtolower(trim($request->header('sec-fetch-site')))) {
            return Verdict::reject('bad_origin', self::STATUS);
        }

        $origin = self::requestOrigin($request, $config);
        if ('' === $origin) {
            return Verdict::reject('bad_origin', self::STATUS);
        }

        if (! in_array($origin, $config->origins(), true)) {
            return Verdict::reject('bad_origin', self::STATUS);
        }

        return Verdict::allow();
    }

    /**
     * The request origin, normalised, or '' when there is not a usable one.
     *
     * The FIRST header carrying a non-empty value wins and is the only one
     * normalised. Falling through on a *malformed* value would let a request
     * send `Origin: null` with a valid `Referer` and be believed — so a
     * present-but-useless origin stays useless.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return string
     */
    public static function requestOrigin(RequestSnapshot $request, IngressConfig $config): string
    {
        foreach ($config->originHeaders() as $header) {
            $value = trim($request->header($header));
            if ('' !== $value) {
                return self::normalizeOrigin($value);
            }
        }

        foreach ($config->refererHeaders() as $header) {
            $value = trim($request->header($header));
            if ('' === $value) {
                continue;
            }

            return self::normalizeOrigin(self::originOfUrl($value));
        }

        return '';
    }

    /**
     * Reduce a URL to its origin (`scheme://host[:port]`).
     *
     * @param string $url Absolute URL.
     * @return string '' when the value is not a usable absolute URL.
     */
    public static function originOfUrl(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $origin = strtolower((string) $parts['scheme']) . '://' . strtolower((string) $parts['host']);
        if (isset($parts['port'])) {
            $origin .= ':' . (int) $parts['port'];
        }

        return $origin;
    }

    /**
     * Normalise an origin to its RFC 6454 serialisation.
     *
     * Rules, each of which closes a real ambiguity:
     *
     *   * `''` and the literal string `null` are not origins. Browsers send
     *     `Origin: null` for a sandboxed iframe or a `file://` page, and it
     *     must never match an entry.
     *   * A bare host is what an admin types into a settings field, so it is
     *     read as `https://<host>`. Without this, an operator who typed
     *     `store.example.com` would silently lock out every submission.
     *   * Only `http` and `https` are origins. `javascript:`, `data:` and
     *     protocol-relative `//host` values are rejected.
     *   * Credentials are rejected: `https://user@host` is a URL, not an
     *     origin, and accepting it hides a misconfiguration.
     *   * A default port is dropped. `https://host:443` and `https://host` are
     *     the same origin, and treating them as different is a lockout bug.
     *
     * @param string $value Candidate origin.
     * @return string Normalised origin, or '' when invalid.
     */
    public static function normalizeOrigin(string $value): string
    {
        $value = strtolower(trim($value));
        if ('' === $value || 'null' === $value) {
            return '';
        }

        // A protocol-relative value has no scheme to inherit here.
        if (0 === strncmp($value, '//', 2)) {
            return '';
        }

        if (false === strpos($value, '://')) {
            $value = 'https://' . $value;
        }

        // Strip the trailing slash AFTER the scheme is settled: rtrim first
        // turns `https://` into `https:`, which then looks scheme-less and gets
        // a second scheme prepended.
        $value = rtrim($value, '/');

        $parts = parse_url($value);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $scheme = strtolower((string) $parts['scheme']);
        if ('http' !== $scheme && 'https' !== $scheme) {
            return '';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }

        $port = '';
        if (isset($parts['port'])) {
            $number = (int) $parts['port'];
            $default = 'https' === $scheme ? 443 : 80;
            if ($number !== $default) {
                $port = ':' . $number;
            }
        }

        return $scheme . '://' . strtolower((string) $parts['host']) . $port;
    }
}
