<?php

/**
 * CapGate — body size and field count.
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
use Nvoos\FormsCore\Gate\CapGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use PHPUnit\Framework\TestCase;

/**
 * The pre-parse bounds.
 */
final class CapGateTest extends TestCase
{
    /**
     * The fixture rows produce their expected verdicts.
     *
     * The declared length carries the fixture's `body_bytes`, so a 256 KB case
     * does not need a 256 KB string in the test.
     *
     * @return void
     */
    public function test_every_fixture_row(): void
    {
        $all = require __DIR__ . '/../fixtures/verdicts.php';
        $rows = array_filter(
            (array) $all,
            static function ($row) {
                return 'payload-caps' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $count = (int) $row['request']['field_count'];
            $fields = [];
            for ($i = 0; $i < $count; $i++) {
                $fields['field_' . $i] = 'v';
            }

            $request = RequestSnapshot::fromArray(
                [
                    'method' => 'POST',
                    'headers' => ['content-length' => (string) $row['request']['body_bytes']],
                    'body' => str_repeat('a', 16),
                    'payload' => ['fields' => $fields],
                ]
            );

            $config = IngressConfig::fromArray(
                [
                    'max_fields' => $row['config']['max_fields'] ?? 100,
                    'max_field_length' => $row['config']['max_field_length'] ?? 10000,
                    'max_body_bytes' => $row['config']['max_body_bytes'] ?? 262144,
                ]
            );

            $verdict = (new CapGate())->evaluate($request, $config);
            $where = 'row "' . $row['name'] . '"';

            self::assertSame($row['expect']['verdict'], $verdict->kind(), $where);

            if (Verdict::REJECT === $row['expect']['verdict']) {
                self::assertSame($row['expect']['reason'], $verdict->reason(), $where);
                self::assertSame($row['expect']['status'], $verdict->status(), $where);
            }
        }
    }

    /**
     * Actual bytes are checked even when `Content-Length` lies.
     *
     * @return void
     */
    public function test_actual_bytes_are_checked(): void
    {
        $config = IngressConfig::fromArray(['max_body_bytes' => 10]);

        $request = RequestSnapshot::fromArray(
            [
                'method' => 'POST',
                'headers' => ['content-length' => '5'],
                'body' => str_repeat('a', 11),
            ]
        );

        $verdict = (new CapGate())->evaluate($request, $config);

        self::assertSame('too_large', $verdict->reason());
        self::assertSame(413, $verdict->status());
    }

    /**
     * A chunked request (no `Content-Length`) is still bounded.
     *
     * @return void
     */
    public function test_missing_content_length_is_still_bounded(): void
    {
        $config = IngressConfig::fromArray(['max_body_bytes' => 10]);

        $request = RequestSnapshot::fromArray(['method' => 'POST', 'body' => str_repeat('a', 10)]);

        self::assertTrue((new CapGate())->evaluate($request, $config)->isAllowed());
    }
}
