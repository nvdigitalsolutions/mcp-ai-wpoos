<?php

/**
 * ReputationEvaluator contract.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use InvalidArgumentException;
use Nvoos\Core\Application\Crm\ReputationEvaluator;
use Nvoos\Core\Domain\Contract\ReputationStoreInterface;
use Nvoos\Core\Domain\Contract\SendingIdentityStoreInterface;
use Nvoos\Core\Domain\Crm\ReputationPolicy;
use Nvoos\Core\Domain\Crm\SendingIdentity;
use PHPUnit\Framework\TestCase;

final class ReputationEvaluatorTest extends TestCase
{
    public function test_it_combines_the_identity_the_counters_and_the_policy(): void
    {
        $identity = new SendingIdentity('sales', 'Sales', 'sales@example.test', '', 100);
        $evaluator = new ReputationEvaluator(
            $this->identities(array($identity)),
            new class implements ReputationStoreInterface {
                public function metrics(string $identityId, int $days = 7): array
                {
                    return array('sent' => 1000, 'complaints' => 4, 'bounces' => 0);
                }
            },
            new ReputationPolicy()
        );

        $report = $evaluator->evaluate('sales', 7);

        $this->assertSame('sales', $report['identity']['id']);
        $this->assertSame(7, $report['days']);
        $this->assertSame(ReputationPolicy::ACTION_PAUSE, $report['verdict']['action']);
        $this->assertSame(0, $report['verdict']['daily_cap']);
    }

    public function test_an_unknown_identity_is_refused(): void
    {
        $evaluator = new ReputationEvaluator(
            $this->identities(array()),
            new class implements ReputationStoreInterface {
                public function metrics(string $identityId, int $days = 7): array
                {
                    return array('sent' => 0, 'complaints' => 0, 'bounces' => 0);
                }
            },
            new ReputationPolicy()
        );

        $this->expectException(InvalidArgumentException::class);

        $evaluator->evaluate('missing');
    }

    /**
     * @param list<SendingIdentity> $rows Rows.
     */
    private function identities(array $rows): SendingIdentityStoreInterface
    {
        return new class ($rows) implements SendingIdentityStoreInterface {
            /**
             * @param list<SendingIdentity> $rows Rows.
             */
            public function __construct(private readonly array $rows)
            {
            }

            public function listIdentities(): array
            {
                return $this->rows;
            }

            public function getIdentity(string $id): ?SendingIdentity
            {
                foreach ($this->rows as $row) {
                    if ($row->id === $id) {
                        return $row;
                    }
                }

                return null;
            }

            public function saveIdentity(SendingIdentity $identity): SendingIdentity
            {
                return $identity;
            }
        };
    }
}
