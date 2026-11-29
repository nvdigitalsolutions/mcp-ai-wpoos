<?php

/**
 * IdempotencyGate — claim, replay and the two rejection codes.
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
use Nvoos\FormsCore\Gate\IdempotencyGate;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use Nvoos\FormsCore\Port\IdempotencyStore;
use PHPUnit\Framework\TestCase;

/**
 * Deduplication of retried submissions.
 */
final class IdempotencyGateTest extends TestCase
{
    /**
     * A store seeded with one prior claim.
     *
     * @param array<string,mixed>|null $prior Prior claim.
     * @param int                      $claims Claim counter, by reference.
     * @return IdempotencyStore
     */
    private static function store(?array $prior, int &$claims): IdempotencyStore
    {
        $claims = 0;

        return new class ($prior, $claims) implements IdempotencyStore {
            /**
             * Prior claim.
             *
             * @var array<string,mixed>|null
             */
            private $prior;

            /**
             * Claim counter.
             *
             * @var int
             */
            private $claims;

            /**
             * Constructor.
             *
             * @param array<string,mixed>|null $prior  Prior claim.
             * @param int                      $claims Counter.
             */
            public function __construct(?array $prior, int &$claims)
            {
                $this->prior = $prior;
                $this->claims = &$claims;
            }

            /**
             * Find a claim.
             *
             * @param string $key Key.
             * @return array<string,mixed>|null
             */
            public function find(string $key): ?array
            {
                return $this->prior;
            }

            /**
             * Claim a key.
             *
             * @param string $key         Key.
             * @param string $fingerprint Fingerprint.
             * @param int    $ttl         TTL.
             * @return bool
             */
            public function claim(string $key, string $fingerprint, int $ttl): bool
            {
                ++$this->claims;

                return true;
            }

            /**
             * Complete a claim.
             *
             * @param string              $key    Key.
             * @param array<string,mixed> $result Result.
             * @param int                 $ttl    TTL.
             * @return void
             */
            public function complete(string $key, array $result, int $ttl): void
            {
            }

            /**
             * Release a claim.
             *
             * @param string $key Key.
             * @return void
             */
            public function release(string $key): void
            {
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
                return 'idempotency' === $row['gate'];
            }
        );

        self::assertNotEmpty($rows);

        foreach ($rows as $row) {
            $claims = 0;
            $gate = new IdempotencyGate(self::store($row['request']['prior_state'], $claims));

            $request = RequestSnapshot::fromArray(
                [
                    'method' => 'POST',
                    'payload' => [
                        'idempotency_key' => (string) $row['request']['idempotency_key'],
                        'fingerprint' => (string) $row['request']['fingerprint'],
                    ],
                ]
            );

            $config = IngressConfig::fromArray($row['config']);
            $verdict = $gate->evaluate($request, $config);
            $where = 'row "' . $row['name'] . '"';

            self::assertSame($row['expect']['verdict'], $verdict->kind(), $where);

            if (Verdict::REJECT === $row['expect']['verdict']) {
                self::assertSame($row['expect']['reason'], $verdict->reason(), $where);
                self::assertSame($row['expect']['status'], $verdict->status(), $where);
            }
        }
    }

    /**
     * A fresh key is claimed exactly once.
     *
     * @return void
     */
    public function test_new_key_is_claimed(): void
    {
        $claims = 0;
        $gate = new IdempotencyGate(self::store(null, $claims));

        $verdict = $gate->evaluate(
            RequestSnapshot::fromArray(['payload' => ['idempotency_key' => 'k1', 'fingerprint' => 'aaa']]),
            IngressConfig::fromArray([])
        );

        self::assertTrue($verdict->isAllowed());
        self::assertSame(1, $claims);
        self::assertFalse($gate->isReplay());
    }

    /**
     * A completed claim with the same payload is a replay, not a new claim.
     *
     * @return void
     */
    public function test_same_payload_is_a_replay(): void
    {
        $claims = 0;
        $gate = new IdempotencyGate(self::store(['state' => 'done', 'fingerprint' => 'aaa'], $claims));

        $verdict = $gate->evaluate(
            RequestSnapshot::fromArray(['payload' => ['idempotency_key' => 'k1', 'fingerprint' => 'aaa']]),
            IngressConfig::fromArray([])
        );

        self::assertTrue($verdict->isAllowed());
        self::assertTrue($gate->isReplay());
        self::assertSame(0, $claims, 'a replay must not claim again');
    }

    /**
     * An absent key is not a claim, so nothing is written.
     *
     * @return void
     */
    public function test_absent_key_does_not_claim(): void
    {
        $claims = 0;
        $gate = new IdempotencyGate(self::store(null, $claims));

        $gate->evaluate(RequestSnapshot::fromArray(['payload' => ['fingerprint' => 'aaa']]), IngressConfig::fromArray([]));

        self::assertSame(0, $claims);
    }

    /**
     * Key shapes that are accepted and refused.
     *
     * @return void
     */
    public function test_key_validation(): void
    {
        $config = IngressConfig::fromArray([]);

        foreach (['a', '8e03978e-40d5-43e8-bc93-6894a57f9324', 'abc.DEF_123:xyz'] as $good) {
            $claims = 0;
            $gate = new IdempotencyGate(self::store(null, $claims));

            self::assertTrue(
                $gate->evaluate(
                    RequestSnapshot::fromArray(['payload' => ['idempotency_key' => $good, 'fingerprint' => 'f']]),
                    $config
                )->isAllowed(),
                'should accept: ' . $good
            );
        }

        foreach (['key with spaces', '-leading-dash', 'tab	key'] as $bad) {
            $claims = 0;
            $gate = new IdempotencyGate(self::store(null, $claims));

            $verdict = $gate->evaluate(
                RequestSnapshot::fromArray(['payload' => ['idempotency_key' => $bad, 'fingerprint' => 'f']]),
                $config
            );

            self::assertSame('idempotency_invalid', $verdict->reason(), 'should refuse: ' . $bad);
        }
    }
}
