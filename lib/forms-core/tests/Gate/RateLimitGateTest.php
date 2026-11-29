<?php

/**
 * RateLimitGate — allowance, rejection and Retry-After.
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
use Nvoos\FormsCore\Gate\RateLimitGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use Nvoos\FormsCore\Port\RateLimitStore;
use PHPUnit\Framework\TestCase;

/**
 * The per-address counter.
 */
final class RateLimitGateTest extends TestCase
{
    /**
     * A store that reports a fixed prior state.
     *
     * `hit()` returns the prior count plus the hit being recorded, which is the
     * contract the gate documents.
     *
     * @param int $prior Prior count from the fixture.
     * @param int $reset Seconds until the window resets.
     * @return RateLimitStore
     */
    private static function store(int $prior, int $reset): RateLimitStore
    {
        return new class ($prior, $reset) implements RateLimitStore {
            /**
             * Prior count.
             *
             * @var int
             */
            private $prior;

            /**
             * Reset delay.
             *
             * @var int
             */
            private $reset;

            /**
             * Constructor.
             *
             * @param int $prior Prior count.
             * @param int $reset Reset delay.
             */
            public function __construct(int $prior, int $reset)
            {
                $this->prior = $prior;
                $this->reset = $reset;
            }

            /**
             * Record a hit.
             *
             * @param string $key           Bucket key.
             * @param int    $windowSeconds Window.
             * @return array{count: int, reset_in: int}
             */
            public function hit(string $key, int $windowSeconds): array
            {
                return ['count' => $this->prior + 1, 'reset_in' => $this->reset];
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
                return 'rate-limit' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $prior = (int) ($row['request']['prior_state']['count'] ?? 0);
            $reset = (int) ($row['request']['prior_state']['reset_in'] ?? 60);

            $gate = new RateLimitGate(self::store($prior, $reset));
            $config = IngressConfig::fromArray(
                [
                    'rate_max' => $row['config']['rate_max'] ?? 5,
                    'rate_window' => $row['config']['rate_window'] ?? 600,
                ]
            );

            $request = RequestSnapshot::fromArray(
                [
                    'method' => 'POST',
                    'payload' => ['resolved_ip' => (string) $row['request']['resolved_ip']],
                ]
            );

            $verdict = $gate->evaluate($request, $config);
            $where = 'row "' . $row['name'] . '"';

            self::assertSame($row['expect']['verdict'], $verdict->kind(), $where);

            if (Verdict::REJECT === $row['expect']['verdict']) {
                self::assertSame('rate_limited', $verdict->reason(), $where);
                self::assertSame(429, $verdict->status(), $where);
                self::assertGreaterThan(0, $gate->retryAfter(), $where . ': Retry-After must be positive');
            } else {
                self::assertSame(0, $gate->retryAfter(), $where . ': no Retry-After on an allowed request');
            }
        }
    }

    /**
     * A missing resolved address shares one bucket rather than getting a fresh
     * allowance per request.
     *
     * @return void
     */
    public function test_missing_address_shares_one_bucket(): void
    {
        $seen = [];

        $store = new class ($seen) implements RateLimitStore {
            /**
             * Keys seen.
             *
             * @var array<int,string>
             */
            private $seen;

            /**
             * Constructor.
             *
             * @param array<int,string> $seen Shared collection.
             */
            public function __construct(array &$seen)
            {
                $this->seen = &$seen;
            }

            /**
             * Record a hit.
             *
             * @param string $key           Bucket key.
             * @param int    $windowSeconds Window.
             * @return array{count: int, reset_in: int}
             */
            public function hit(string $key, int $windowSeconds): array
            {
                $this->seen[] = $key;

                return ['count' => 1, 'reset_in' => 60];
            }
        };

        $gate = new RateLimitGate($store);
        $config = IngressConfig::fromArray(['rate_max' => 5]);

        $gate->evaluate(RequestSnapshot::fromArray(['payload' => []]), $config);
        $gate->evaluate(RequestSnapshot::fromArray(['payload' => ['resolved_ip' => '']]), $config);

        self::assertSame(['unknown', 'unknown'], $seen);
    }
}
