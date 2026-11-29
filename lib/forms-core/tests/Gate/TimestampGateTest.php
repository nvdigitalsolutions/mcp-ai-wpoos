<?php

/**
 * TimestampGate — freshness in both directions.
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
use Nvoos\FormsCore\Gate\TimestampGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Port\Clock;
use PHPUnit\Framework\TestCase;

/**
 * Submission freshness.
 */
final class TimestampGateTest extends TestCase
{
    /**
     * A clock stuck at a fixed instant.
     *
     * @param int $now Milliseconds.
     * @return Clock
     */
    private static function clock(int $now): Clock
    {
        return new class ($now) implements Clock {
            /**
             * Fixed time.
             *
             * @var int
             */
            private $now;

            /**
             * Constructor.
             *
             * @param int $now Fixed time.
             */
            public function __construct(int $now)
            {
                $this->now = $now;
            }

            /**
             * Current time.
             *
             * @return int
             */
            public function nowMs(): int
            {
                return $this->now;
            }
        };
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
                return 'timestamp' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $now = (int) $row['request']['now_ms'];
            $gate = new TimestampGate(self::clock($now));

            $payload = ['is_json' => (bool) $row['request']['is_json']];
            if (null !== $row['request']['timestamp_ms']) {
                $payload['timestamp'] = $row['request']['timestamp_ms'];
            }

            $config = IngressConfig::fromArray(
                ['timestamp_window_ms' => $row['config']['timestamp_window_ms'] ?? 7200000]
            );

            $verdict = $gate->evaluate(RequestSnapshot::fromArray(['payload' => $payload]), $config);

            self::assertSame($row['expect']['verdict'], $verdict->kind(), 'row "' . $row['name'] . '"');
        }
    }

    /**
     * The window is inclusive at the boundary, in both directions.
     *
     * @return void
     */
    public function test_window_boundary(): void
    {
        $config = IngressConfig::fromArray(['timestamp_window_ms' => 1000]);
        $now = 1764500000000;

        $gate = new TimestampGate(self::clock($now));

        // Exactly at the window: still fresh.
        foreach ([-1000, 0, 1000] as $offset) {
            $request = RequestSnapshot::fromArray(
                ['payload' => ['is_json' => true, 'timestamp' => $now + $offset]]
            );

            self::assertTrue($gate->evaluate($request, $config)->isAllowed(), 'offset ' . $offset);
        }

        // One millisecond outside: stale.
        foreach ([-1001, 1001] as $offset) {
            $request = RequestSnapshot::fromArray(
                ['payload' => ['is_json' => true, 'timestamp' => $now + $offset]]
            );

            self::assertFalse($gate->evaluate($request, $config)->isAllowed(), 'offset ' . $offset);
        }
    }
}
