<?php

/**
 * Proxy-trust gate — decides which address the ladder should believe.
 *
 * This is a DERIVATION, not a stop condition: every outcome is `allow`. An
 * untrusted peer is not punished for sending a forwarding header, it is simply
 * ignored — punishing it would tell an attacker whether a proxy is configured
 * and where, which is the mistake F-1 made in the Astro Bridge.
 *
 * `REMOTE_ADDR` is the only value a client cannot forge, so it is the default.
 * A forwarding header is honoured only when the direct peer is a configured
 * trusted proxy; the chain is then walked from the right, skipping trusted
 * hops, so a client-supplied prefix cannot spoof the result.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Forwarded-For
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;

/**
 * Resolves the client address.
 */
final class ProxyTrustGate
{
    /**
     * Bucket used when no usable address exists.
     *
     * One shared bucket is the fail-safe: it throttles every unidentifiable
     * caller together instead of giving each one a fresh allowance.
     */
    public const UNKNOWN = 'unknown';

    /**
     * The gate is a derivation, so it never stops a request.
     *
     * It sits in the ladder so its position is explicit and so the oracle's
     * "derivation gates never reject" assertion has something to bind to.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        return Verdict::allow();
    }

    /**
     * The address the rest of the ladder should use.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return string A validated IP address, or {@see self::UNKNOWN}.
     */
    public function resolve(RequestSnapshot $request, IngressConfig $config): string
    {
        $peer = self::normalizeIp($request->peer());
        if ('' === $peer) {
            // No peer at all: one shared bucket rather than a per-request key.
            return self::UNKNOWN;
        }

        if (! self::isTrusted($peer, $config->trustedProxies())) {
            // Untrusted peer: its forwarding headers are attacker-controlled.
            return $peer;
        }

        // A single-value header set by the managed storefront's own proxy.
        $client = self::normalizeIp($request->header('x-nvoos-client-ip'));
        if ('' !== $client) {
            return $client;
        }

        return self::resolveChain($peer, $request->header('x-forwarded-for'), $config->trustedProxies());
    }

    /**
     * Walk a forwarding chain from the right, skipping trusted hops.
     *
     * The rightmost entry is the one written by the hop that spoke to us, so it
     * is the only entry that starts out trustworthy; each further step is
     * trusted only because the hop before it was.
     *
     * @param string   $peer    Normalised direct peer.
     * @param string   $header  Raw `X-Forwarded-For` value.
     * @param string[] $trusted Trusted proxy list.
     * @return string
     */
    private static function resolveChain(string $peer, string $header, array $trusted): string
    {
        if ('' === trim($header)) {
            return $peer;
        }

        $hops = array_reverse(array_map('trim', explode(',', $header)));

        foreach ($hops as $hop) {
            $hop = self::normalizeIp($hop);
            if ('' === $hop) {
                // A malformed hop means the chain was tampered with, so nothing
                // to its left can be believed.
                return $peer;
            }

            if (! self::isTrusted($hop, $trusted)) {
                return $hop;
            }
        }

        // Every hop was a trusted proxy: the peer is the client.
        return $peer;
    }

    /**
     * Whether an address is in the trusted list.
     *
     * @param string   $ip      Validated address.
     * @param string[] $entries Addresses and/or CIDR blocks.
     * @return bool
     */
    private static function isTrusted(string $ip, array $entries): bool
    {
        foreach ($entries as $entry) {
            $entry = trim((string) $entry);
            if ('' === $entry) {
                continue;
            }

            if (false !== strpos($entry, '/')) {
                if (self::ipInCidr($ip, $entry)) {
                    return true;
                }
                continue;
            }

            if (self::normalizeIp($entry) === $ip) {
                return true;
            }
        }

        return false;
    }

    /**
     * CIDR membership, for IPv4 and IPv6 alike.
     *
     * @param string $ip   Validated address.
     * @param string $cidr Block such as `10.0.0.0/8`.
     * @return bool
     */
    private static function ipInCidr(string $ip, string $cidr): bool
    {
        $parts = explode('/', $cidr);
        if (2 !== count($parts)) {
            return false;
        }

        $network = self::normalizeIp($parts[0]);
        if ('' === $network || ! ctype_digit($parts[1])) {
            return false;
        }

        $net = inet_pton($network);
        $addr = inet_pton($ip);
        if (false === $net || false === $addr || strlen($net) !== strlen($addr)) {
            return false;
        }

        $bits = (int) $parts[1];
        $max = strlen($net) * 8;
        if ($bits < 0 || $bits > $max) {
            return false;
        }

        $whole = intdiv($bits, 8);
        if (substr($net, 0, $whole) !== substr($addr, 0, $whole)) {
            return false;
        }

        $remainder = $bits % 8;
        if (0 === $remainder) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($net[$whole]) & $mask) === (ord($addr[$whole]) & $mask);
    }

    /**
     * Normalise an address, dropping a port or IPv6 brackets.
     *
     * @param string $ip Candidate address.
     * @return string '' when the value is not a valid IP.
     */
    public static function normalizeIp(string $ip): string
    {
        $ip = trim($ip);

        // `[2001:db8::1]:443` and `2001:db8::1` are the same address.
        if (0 === strncmp($ip, '[', 1)) {
            $end = strpos($ip, ']');
            if (false !== $end) {
                $ip = substr($ip, 1, $end - 1);
            }
        } elseif (substr_count($ip, ':') === 1) {
            // IPv4 with a port.
            $ip = (string) strtok($ip, ':');
        }

        return false === filter_var($ip, FILTER_VALIDATE_IP) ? '' : $ip;
    }
}
