<?php

/**
 * Resource guard tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Exception\ResourceLimitException;
use Nvoos\Core\Domain\Ml\Service\ResourceGuard;
use Nvoos\Core\Domain\Ml\ValueObject\MlBudget;
use PHPUnit\Framework\TestCase;

final class ResourceGuardTest extends TestCase
{
    public function test_accepts_work_within_budget(): void
    {
        $guard  = new ResourceGuard();
        $budget = new MlBudget(10, 2, 3, 2, 30, 2048);
        $rows   = array_fill(0, 10, array('x' => 1.0));

        $guard->assertTraining($rows, 2, array('n_estimators' => 3, 'max_depth' => 2, 'timeout' => 30), $budget);
        $guard->assertPrediction(10, 2, $budget);
        $guard->assertPayload(2048, $budget);

        $this->addToAssertionCount(1);
    }

    public function test_refuses_too_many_rows(): void
    {
        $this->expectException(ResourceLimitException::class);

        (new ResourceGuard())->assertTraining(
            array_fill(0, 11, array('x' => 1.0)),
            1,
            array(),
            new MlBudget(maxRows: 10)
        );
    }

    public function test_refuses_too_many_features(): void
    {
        try {
            (new ResourceGuard())->assertPrediction(1, 3, new MlBudget(maxFeatures: 2));
            $this->fail('Expected a feature limit refusal.');
        } catch (ResourceLimitException $exception) {
            $this->assertSame('features', $exception->limitName());
            $this->assertSame(2, $exception->limitValue());
            $this->assertSame(3, $exception->actualValue());
        }
    }

    public function test_refuses_too_many_trees(): void
    {
        $this->expectException(ResourceLimitException::class);

        (new ResourceGuard())->assertTraining(
            array(array('x' => 1.0)),
            1,
            array('n_estimators' => 4),
            new MlBudget(maxTrees: 3)
        );
    }

    public function test_refuses_excessive_depth(): void
    {
        $this->expectException(ResourceLimitException::class);

        (new ResourceGuard())->assertTraining(
            array(array('x' => 1.0)),
            1,
            array('max_depth' => 3),
            new MlBudget(maxDepth: 2)
        );
    }

    public function test_refuses_an_oversized_payload(): void
    {
        $this->expectException(ResourceLimitException::class);

        (new ResourceGuard())->assertPayload(2049, new MlBudget(maxPayloadBytes: 2048));
    }
}
