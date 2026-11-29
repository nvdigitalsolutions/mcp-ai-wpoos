<?php

/**
 * Redirect gate — the no-JS floor's open-redirect guard.
 *
 * The client sends where it wants to land after a successful submission. That
 * is an attacker-controlled URL arriving on a public endpoint, so it is only
 * honoured when it resolves to an allowlisted origin; anything else falls back
 * to a refusal rather than the origin root, because silently redirecting to a
 * different page than asked is its own confusing failure.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 *
 * @see https://cheatsheetseries.owasp.org/cheatsheets/Unvalidated_Redirects_and_Forwards_Cheat_Sheet.html
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;

/**
 * Validates the post-submit redirect target.
 */
final class RedirectGate
{
    /**
     * Payload key holding the requested target.
     */
    public const FIELD = 'redirect';

    /**
     * Payload key holding the allowlisted origin.
     */
    public const ORIGIN = 'origin';

    /**
     * Evaluate the request.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        $path = trim((string) $request->payload(self::FIELD, ''));
        if ('' === $path) {
            return Verdict::allow();
        }

        $origin = rtrim((string) $request->payload(self::ORIGIN, ''), '/');

        // `//evil.example.com` inherits the scheme and becomes a different
        // origin, so it must never be treated as a path.
        if (0 === strncmp($path, '//', 2)) {
            return Verdict::reject('bad_redirect', 400);
        }

        if (1 === preg_match('#^https?://#i', $path)) {
            $target = OriginGate::normalizeOrigin($path);
            if ('' === $target || ! in_array($target, $config->origins(), true)) {
                return Verdict::reject('bad_redirect', 400);
            }

            // Validate the ORIGIN, then keep the requested path: normalising the
            // whole URL would silently drop it and land the visitor on the
            // site root. The fragment is dropped because it never reaches a
            // server, and the query is kept because it often carries the
            // "thanks" state the page reads.
            $parts = parse_url($path);
            $suffix = is_array($parts) && isset($parts['path']) ? (string) $parts['path'] : '/';
            if ('' === $suffix) {
                $suffix = '/';
            }
            if (is_array($parts) && isset($parts['query']) && '' !== $parts['query']) {
                $suffix .= '?' . $parts['query'];
            }

            return Verdict::redirect($target . $suffix);
        }

        if ('' === $origin) {
            return Verdict::reject('bad_redirect', 400);
        }

        return Verdict::redirect(0 === strncmp($path, '/', 1) ? $origin . $path : $origin . '/' . $path);
    }
}
