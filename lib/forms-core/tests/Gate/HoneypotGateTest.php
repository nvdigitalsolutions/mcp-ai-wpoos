<?php

/**
 * HoneypotGate — a filled trap is a silent discard.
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
use Nvoos\FormsCore\Gate\HoneypotGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * The trap field.
 */
final class HoneypotGateTest extends TestCase
{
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
                return 'honeypot' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $request = RequestSnapshot::fromArray(
                ['payload' => ['honeypot' => $row['request']['honeypot'] ?? '']]
            );

            $verdict = (new HoneypotGate())->evaluate($request, IngressConfig::fromArray([]));

            self::assertSame($row['expect']['verdict'], $verdict->kind(), 'row "' . $row['name'] . '"');
        }
    }

    /**
     * Whitespace alone is not a filled trap.
     *
     * @return void
     */
    public function test_whitespace_is_empty(): void
    {
        $request = RequestSnapshot::fromArray(['payload' => ['honeypot' => "  \t\n"]]);

        self::assertTrue((new HoneypotGate())->evaluate($request, IngressConfig::fromArray([]))->isAllowed());
    }

    /**
     * A non-scalar trap value is treated as filled.
     *
     * @return void
     */
    public function test_array_is_filled(): void
    {
        $request = RequestSnapshot::fromArray(['payload' => ['honeypot' => ['x']]]);

        self::assertSame(
            Verdict::DISCARD,
            (new HoneypotGate())->evaluate($request, IngressConfig::fromArray([]))->kind()
        );
    }
}
