<?php

/**
 * URL query helper for the partner link providers.
 *
 * Merge semantics, not replacement: a partner URL routinely already carries
 * parameters (a Booking.com property URL has its own tracking, a Tripadvisor
 * listing carries `#REVIEWS`), and dropping them changes what the visitor
 * sees. The fragment is preserved and re-appended last, because a `#` inside a
 * query string is not a fragment.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Place;

final class LinkUrl
{
    /**
     * Whether a value is an absolute http(s) URL with a host.
     *
     * A configured tracking URL with no host would replace a working
     * destination with a dead link, so partner deeplinks are only used when
     * this passes.
     */
    public static function isAbsoluteHttp(string $url): bool
    {
        return false !== filter_var($url, \FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, \PHP_URL_SCHEME)), array('http', 'https'), true);
    }

    /**
     * Append parameters to an absolute http(s) URL.
     *
     * Empty values are skipped so an unconfigured affiliate id never renders
     * as `?aid=`.
     *
     * @param array<string, string|int|null> $params Parameters.
     */
    public static function addQuery(string $url, array $params): string
    {
        $fragment = '';

        $hash = strpos($url, '#');

        if (false !== $hash) {
            $fragment = substr($url, $hash);
            $url      = substr($url, 0, $hash);
        }

        $query = array();
        $mark  = strpos($url, '?');

        if (false !== $mark) {
            $base = substr($url, 0, $mark);
            parse_str(substr($url, $mark + 1), $query);
        } else {
            $base = $url;
        }

        foreach ($params as $key => $value) {
            if (null === $value || '' === (string) $value) {
                continue;
            }

            $query[ $key ] = (string) $value;
        }

        $encoded = array() === $query ? '' : '?' . http_build_query($query, '', '&', \PHP_QUERY_RFC3986);

        return $base . $encoded . $fragment;
    }
}
