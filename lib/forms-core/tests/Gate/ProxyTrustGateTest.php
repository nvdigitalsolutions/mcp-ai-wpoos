<?php

/**
 * ProxyTrustGate — resolution semantics.
 *
 * The fixture rows for this gate assert only `allow`, because resolution is a
 * derivation rather than a verdict. The meaningful contract is the resolved
 * address, so each case is asserted explicitly here against the same request
 * shapes the table uses.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Tests\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Gate\ProxyTrustGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * Which address the ladder should believe.
 */
final class ProxyTrustGateTest extends TestCase
{
    /**
     * Build a snapshot from a fixture-shaped request.
     *
     * @param array<string,mixed> $request Fixture request.
     * @return RequestSnapshot
     */
    private static function snapshot(array $request): RequestSnapshot
    {
        $headers = [];

        if (isset($request['client_ip_header'])) {
            $headers['x-nvoos-client-ip'] = (string) $request['client_ip_header'];
        }

        if (isset($request['forwarded_for']) && is_array($request['forwarded_for'])) {
            $headers['x-forwarded-for'] = implode(', ', $request['forwarded_for']);
        }

        return RequestSnapshot::fromArray(
            [
                'method' => 'POST',
                'headers' => $headers,
                'peer' => (string) ($request['peer'] ?? ''),
            ]
        );
    }

    /**
     * Every fixture row for this gate allows — it never stops a request.
     *
     * @return void
     */
    public function test_every_fixture_row_allows(): void
    {
        $all = require __DIR__ . '/../fixtures/verdicts.php';
        $rows = array_filter(
            (array) $all,
            static function ($row) {
                return 'proxy-trust' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $config = IngressConfig::fromArray(
                ['trusted_proxies' => $row['config']['trusted_proxies'] ?? []]
            );

            $verdict = (new ProxyTrustGate())->evaluate(self::snapshot($row['request']), $config);

            self::assertSame(Verdict::ALLOW, $verdict->kind(), 'row "' . $row['name'] . '"');
        }
    }

    /**
     * An untrusted peer's forwarding headers are ignored.
     *
     * @return void
     */
    public function test_untrusted_peer_ignores_forwarded_header(): void
    {
        $config = IngressConfig::fromArray(['trusted_proxies' => []]);

        self::assertSame(
            '198.51.100.9',
            (new ProxyTrustGate())->resolve(
                self::snapshot(['peer' => '198.51.100.9', 'client_ip_header' => '1.2.3.4']),
                $config
            )
        );
    }

    /**
     * A trusted peer's explicit client header wins.
     *
     * @return void
     */
    public function test_trusted_peer_honours_client_header(): void
    {
        $config = IngressConfig::fromArray(['trusted_proxies' => ['203.0.113.5']]);

        self::assertSame(
            '1.2.3.4',
            (new ProxyTrustGate())->resolve(
                self::snapshot(['peer' => '203.0.113.5', 'client_ip_header' => '1.2.3.4']),
                $config
            )
        );
    }

    /**
     * A CIDR entry trusts a whole proxy range.
     *
     * @return void
     */
    public function test_trusted_cidr_honours_client_header(): void
    {
        $config = IngressConfig::fromArray(['trusted_proxies' => ['10.0.0.0/8']]);

        self::assertSame(
            '1.2.3.4',
            (new ProxyTrustGate())->resolve(
                self::snapshot(['peer' => '10.1.2.3', 'client_ip_header' => '1.2.3.4']),
                $config
            )
        );
    }

    /**
     * The chain is walked from the right and stops at the first untrusted hop.
     *
     * The leftmost values are attacker-supplied: a client can send
     * `X-Forwarded-For: 9.9.9.9` and the proxy appends the real address.
     *
     * @return void
     */
    public function test_multi_hop_stops_at_first_untrusted_hop(): void
    {
        $config = IngressConfig::fromArray(['trusted_proxies' => ['203.0.113.5']]);

        self::assertSame(
            '1.2.3.4',
            (new ProxyTrustGate())->resolve(
                self::snapshot(
                    [
                        'peer' => '203.0.113.5',
                        'forwarded_for' => ['9.9.9.9', '1.2.3.4', '203.0.113.5'],
                    ]
                ),
                $config
            )
        );
    }

    /**
     * A malformed hop invalidates everything left of it.
     *
     * @return void
     */
    public function test_malformed_hop_falls_back_to_peer(): void
    {
        $config = IngressConfig::fromArray(['trusted_proxies' => ['203.0.113.5']]);

        self::assertSame(
            '203.0.113.5',
            (new ProxyTrustGate())->resolve(
                self::snapshot(['peer' => '203.0.113.5', 'forwarded_for' => ['not-an-ip']]),
                $config
            )
        );
    }

    /**
     * A missing peer collapses everyone into one bucket.
     *
     * @return void
     */
    public function test_missing_peer_is_one_shared_bucket(): void
    {
        $config = IngressConfig::fromArray(['trusted_proxies' => ['203.0.113.5']]);

        self::assertSame(
            ProxyTrustGate::UNKNOWN,
            (new ProxyTrustGate())->resolve(self::snapshot(['peer' => '', 'forwarded_for' => []]), $config)
        );
    }

    /**
     * Address normalisation.
     *
     * @return void
     */
    public function test_normalize_ip(): void
    {
        self::assertSame('1.2.3.4', ProxyTrustGate::normalizeIp(' 1.2.3.4 '));
        self::assertSame('1.2.3.4', ProxyTrustGate::normalizeIp('1.2.3.4:5678'));
        self::assertSame('2001:db8::1', ProxyTrustGate::normalizeIp('[2001:db8::1]:443'));
        self::assertSame('2001:db8::1', ProxyTrustGate::normalizeIp('2001:db8::1'));
        self::assertSame('', ProxyTrustGate::normalizeIp('not-an-ip'));
        self::assertSame('', ProxyTrustGate::normalizeIp(''));
    }

    /**
     * CIDR matching, including the boundaries.
     *
     * @return void
     */
    public function test_cidr_matching(): void
    {
        $config = IngressConfig::fromArray(['trusted_proxies' => ['10.0.0.0/8', '2001:db8::/32']]);

        self::assertSame('9.9.9.9', (new ProxyTrustGate())->resolve(
            self::snapshot(['peer' => '10.255.255.255', 'client_ip_header' => '9.9.9.9']),
            $config
        ));

        // Outside the block: not trusted, so the header is ignored.
        self::assertSame('11.0.0.1', (new ProxyTrustGate())->resolve(
            self::snapshot(['peer' => '11.0.0.1', 'client_ip_header' => '9.9.9.9']),
            $config
        ));

        // IPv6 CIDR.
        self::assertSame('9.9.9.9', (new ProxyTrustGate())->resolve(
            self::snapshot(['peer' => '2001:db8:1::5', 'client_ip_header' => '9.9.9.9']),
            $config
        ));
    }
}
