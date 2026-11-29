<?php

/**
 * RedirectGate — the no-JS open-redirect guard.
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
use Nvoos\FormsCore\Gate\RedirectGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * Post-submit redirect validation.
 */
final class RedirectGateTest extends TestCase
{
    /**
     * Build a snapshot from a fixture row.
     *
     * @param array<string,mixed> $request Fixture request.
     * @return RequestSnapshot
     */
    private static function snapshot(array $request): RequestSnapshot
    {
        return RequestSnapshot::fromArray(
            [
                'method' => 'POST',
                'payload' => [
                    'redirect' => (string) ($request['redirect'] ?? ''),
                    'origin' => (string) ($request['origin'] ?? ''),
                ],
            ]
        );
    }

    /**
     * The fixture rows produce their expected verdicts.
     *
     * @return void
     */
    public function test_every_fixture_row(): void
    {
        $all = require __DIR__ . '/../fixtures/verdicts.php';
        $rows = array_filter(
            (array) $all,
            static function ($row) {
                return 'redirect' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $config = IngressConfig::fromArray($row['config']);
            $verdict = (new RedirectGate())->evaluate(self::snapshot($row['request']), $config);
            $where = 'row "' . $row['name'] . '"';

            self::assertSame($row['expect']['verdict'], $verdict->kind(), $where);

            if (Verdict::REJECT === $row['expect']['verdict']) {
                self::assertSame($row['expect']['reason'], $verdict->reason(), $where);
                self::assertSame($row['expect']['status'], $verdict->status(), $where);
            }
        }
    }

    /**
     * A relative path is resolved against the allowlisted origin.
     *
     * @return void
     */
    public function test_relative_path_resolves_against_origin(): void
    {
        $config = IngressConfig::fromArray(['origins' => ['https://store.example.com']]);

        $verdict = (new RedirectGate())->evaluate(
            self::snapshot(['redirect' => '/thanks/', 'origin' => 'https://store.example.com']),
            $config
        );

        self::assertSame(Verdict::REDIRECT, $verdict->kind());
        self::assertSame('https://store.example.com/thanks/', $verdict->target());
    }

    /**
     * A same-origin absolute URL is allowed.
     *
     * @return void
     */
    public function test_same_origin_absolute_is_allowed(): void
    {
        $config = IngressConfig::fromArray(['origins' => ['https://store.example.com']]);

        $verdict = (new RedirectGate())->evaluate(
            self::snapshot(['redirect' => 'https://store.example.com/ok', 'origin' => 'https://store.example.com']),
            $config
        );

        self::assertSame(Verdict::REDIRECT, $verdict->kind());
        self::assertSame('https://store.example.com/ok', $verdict->target());
    }

    /**
     * A path without a leading slash is still joined, never treated as a host.
     *
     * @return void
     */
    public function test_bare_path_is_joined(): void
    {
        $config = IngressConfig::fromArray(['origins' => ['https://store.example.com']]);

        $verdict = (new RedirectGate())->evaluate(
            self::snapshot(['redirect' => 'thanks', 'origin' => 'https://store.example.com']),
            $config
        );

        self::assertSame('https://store.example.com/thanks', $verdict->target());
    }

    /**
     * With no known origin, a relative path cannot be resolved safely.
     *
     * @return void
     */
    public function test_no_origin_rejects_relative_path(): void
    {
        $config = IngressConfig::fromArray(['origins' => ['https://store.example.com']]);

        $verdict = (new RedirectGate())->evaluate(
            self::snapshot(['redirect' => '/thanks', 'origin' => '']),
            $config
        );

        self::assertSame('bad_redirect', $verdict->reason());
    }
}
