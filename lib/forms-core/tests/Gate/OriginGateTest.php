<?php

/**
 * OriginGate conformance — driven directly off the shared fixture table.
 *
 * The `origin` and `fetch-metadata` rows in `tests/fixtures/verdicts.php` are
 * the contract both bridges will be held to. Running the gate straight from
 * that table means the core cannot drift from the oracle without this suite
 * going red, which is the entire point of Proposal 171 §6.4.
 *
 * Data providers are deliberately NOT used: they would need PHP 8 attributes to
 * avoid PHPUnit 11 deprecations, and this package must parse on PHP 7.4. A loop
 * with the row name in the assertion message gives the same diagnosis.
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
use Nvoos\FormsCore\Gate\OriginGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * Origin allowlist and Fetch Metadata.
 */
final class OriginGateTest extends TestCase
{
    /**
     * The gates this class implements.
     *
     * @var string[]
     */
    private const GATES = ['origin', 'fetch-metadata'];

    /**
     * Load the conformance rows for this gate pair.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function rows(): array
    {
        $all = require __DIR__ . '/../fixtures/verdicts.php';

        return array_values(
            array_filter(
                (array) $all,
                static function ($row) {
                    return in_array($row['gate'], self::GATES, true);
                }
            )
        );
    }

    /**
     * Every fixture row produces its expected verdict.
     *
     * @return void
     */
    public function test_every_fixture_row(): void
    {
        $rows = self::rows();
        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $where = 'row "' . $row['name'] . '"';

            $headers = [];
            $map = ['origin' => 'origin', 'referer' => 'referer', 'sec_fetch_site' => 'sec-fetch-site'];
            foreach ($map as $key => $header) {
                if (isset($row['request'][$key]) && '' !== $row['request'][$key]) {
                    $headers[$header] = (string) $row['request'][$key];
                }
            }

            $request = RequestSnapshot::fromArray(
                [
                    'method' => 'POST',
                    'headers' => $headers,
                    'body' => '',
                    'peer' => '203.0.113.7',
                ]
            );

            $config = IngressConfig::fromArray(['origins' => $row['config']['origins'] ?? []]);
            $verdict = (new OriginGate())->evaluate($request, $config);

            self::assertSame($row['expect']['verdict'], $verdict->kind(), $where . ': verdict kind');
            if (Verdict::REJECT === $row['expect']['verdict']) {
                self::assertSame($row['expect']['reason'], $verdict->reason(), $where . ': reason');
                self::assertSame($row['expect']['status'], $verdict->status(), $where . ': status');
            }
        }
    }

    /**
     * `Origin: null` never matches, even if an operator allowlists "null".
     *
     * Belt and braces on top of the fixture row: an allowlist entry that
     * normalises away must not resurrect the value.
     *
     * @return void
     */
    public function test_null_origin_cannot_be_allowlisted(): void
    {
        $config = IngressConfig::fromArray(['origins' => ['null', 'https://store.example.com']]);
        self::assertSame(['https://store.example.com'], $config->origins());

        $request = RequestSnapshot::fromArray(['headers' => ['origin' => 'null']]);

        $verdict = (new OriginGate())->evaluate($request, $config);
        self::assertSame(Verdict::REJECT, $verdict->kind());
        self::assertSame('bad_origin', $verdict->reason());
    }

    /**
     * A malformed origin must not fall through to a valid referer.
     *
     * Otherwise `Origin: null` + a real `Referer` would be believed, which
     * defeats the whole point of preferring the Origin header.
     *
     * @return void
     */
    public function test_malformed_origin_does_not_fall_through_to_referer(): void
    {
        $config = IngressConfig::fromArray(['origins' => ['https://store.example.com']]);

        $request = RequestSnapshot::fromArray(
            [
                'headers' => [
                    'origin' => 'null',
                    'referer' => 'https://store.example.com/contact/',
                ],
            ]
        );

        self::assertSame(Verdict::REJECT, (new OriginGate())->evaluate($request, $config)->kind());
    }

    /**
     * The managed-proxy header is honoured only when configured.
     *
     * @return void
     */
    public function test_extra_origin_header_is_configuration(): void
    {
        $config = IngressConfig::fromArray(
            [
                'origins' => ['https://store.example.com'],
                'origin_headers' => ['origin', 'x-nvoos-form-origin'],
            ]
        );

        $request = RequestSnapshot::fromArray(
            ['headers' => ['x-nvoos-form-origin' => 'https://store.example.com']]
        );

        self::assertTrue((new OriginGate())->evaluate($request, $config)->isAllowed());

        // The same request without the configured header is refused.
        $default = IngressConfig::fromArray(['origins' => ['https://store.example.com']]);
        self::assertFalse((new OriginGate())->evaluate($request, $default)->isAllowed());
    }

    /**
     * Normalisation matches the RFC 6454 serialisation.
     *
     * @return void
     */
    public function test_normalize_origin(): void
    {
        $cases = [
            'plain' => ['https://store.example.com', 'https://store.example.com'],
            'upper-and-slash' => ['HTTPS://Store.Example.COM/', 'https://store.example.com'],
            'bare-host' => ['store.example.com', 'https://store.example.com'],
            'bare-host-with-slash' => ['store.example.com/', 'https://store.example.com'],
            'default-https-port-dropped' => ['https://store.example.com:443', 'https://store.example.com'],
            'default-http-port-dropped' => ['http://store.example.com:80', 'http://store.example.com'],
            'explicit-port-kept' => ['https://store.example.com:8443', 'https://store.example.com:8443'],
            'http-allowed' => ['http://localhost:8080', 'http://localhost:8080'],
            'null-literal' => ['null', ''],
            'empty' => ['', ''],
            'whitespace' => ['   ', ''],
            'protocol-relative' => ['//store.example.com', ''],
            'javascript-scheme' => ['javascript:alert(1)', ''],
            'data-scheme' => ['data:text/html,x', ''],
            'credentials' => ['https://user:pass@store.example.com', ''],
            'scheme-only' => ['https://', ''],
        ];

        foreach ($cases as $name => $case) {
            self::assertSame($case[1], OriginGate::normalizeOrigin($case[0]), 'case "' . $name . '"');
        }
    }

    /**
     * A referer is reduced to its origin, dropping path, query and fragment.
     *
     * @return void
     */
    public function test_origin_of_url(): void
    {
        self::assertSame(
            'https://store.example.com',
            OriginGate::originOfUrl('https://store.example.com/contact/?a=1#x')
        );
        self::assertSame('', OriginGate::originOfUrl('not-a-url'));
        self::assertSame('', OriginGate::originOfUrl(''));
    }
}
