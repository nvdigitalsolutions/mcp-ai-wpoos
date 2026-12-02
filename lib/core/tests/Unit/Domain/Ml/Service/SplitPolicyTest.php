<?php

/**
 * Split-policy tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\SplitPolicy;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use PHPUnit\Framework\TestCase;

final class SplitPolicyTest extends TestCase
{
    public function test_random_is_overridden_to_temporal_when_a_time_key_is_present(): void
    {
        $rows     = $this->timestampedRows(10);
        $request  = $this->request($rows, array('timeKey' => 'created_at', 'splitPolicy' => TrainingRequest::SPLIT_RANDOM));
        $decision = SplitPolicy::decide($request, $rows, array(), false, 42);

        $this->assertSame(TrainingRequest::SPLIT_TEMPORAL, $decision['policy']);
        $this->assertTrue($decision['overridden']);
        $this->assertContains('temporal_split_forced', $decision['warnings']);
    }

    public function test_explicit_random_opt_out_is_honoured(): void
    {
        $rows     = $this->timestampedRows(10);
        $request  = $this->request($rows, array(
            'timeKey'          => 'created_at',
            'splitPolicy'      => TrainingRequest::SPLIT_RANDOM,
            'allowRandomSplit' => true,
        ));
        $decision = SplitPolicy::decide($request, $rows, array(), false, 42);

        $this->assertSame(TrainingRequest::SPLIT_RANDOM, $decision['policy']);
        $this->assertFalse($decision['overridden']);
    }

    public function test_group_is_forced_when_an_entity_key_is_present(): void
    {
        $rows = array();
        foreach (array('a', 'a', 'b', 'c', 'd') as $index => $group) {
            $rows[] = array('customer_id' => $group, 'x' => (float) $index, 'y' => (float) $index);
        }

        $request  = $this->request($rows, array('entityKey' => 'customer_id', 'splitPolicy' => TrainingRequest::SPLIT_RANDOM));
        $decision = SplitPolicy::decide($request, $rows, array(), false, 42);

        $this->assertSame(TrainingRequest::SPLIT_GROUP, $decision['policy']);
        $this->assertTrue($decision['overridden']);
        $this->assertContains('group_split_forced', $decision['warnings']);
    }

    public function test_auto_selects_stratified_for_imbalanced_classification(): void
    {
        $rows   = $this->rows(10);
        $labels = array(0, 0, 0, 0, 0, 0, 0, 0, 0, 1);
        $request = $this->request($rows, array('splitPolicy' => TrainingRequest::SPLIT_AUTO));
        $decision = SplitPolicy::decide($request, $rows, $labels, true, 42);

        $this->assertSame(TrainingRequest::SPLIT_STRATIFIED, $decision['policy']);
    }

    public function test_temporal_split_keeps_time_order(): void
    {
        $rows     = $this->timestampedRows(10);
        $request  = $this->request($rows, array('timeKey' => 'created_at'));
        $decision = SplitPolicy::decide($request, $rows, array(), false, 42);

        list($train, $test) = SplitPolicy::split($rows, $decision);

        $train_max = max(array_column($train, 'created_at'));
        $test_min  = min(array_column($test, 'created_at'));

        $this->assertLessThan($test_min, $train_max);
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,mixed>       $overrides
     */
    private function request(array $rows, array $overrides = array()): TrainingRequest
    {
        return new TrainingRequest(
            algorithm: 'linear_regression',
            rows: $rows,
            target: 'y',
            featureKeys: array('x'),
            splitPolicy: $overrides['splitPolicy'] ?? TrainingRequest::SPLIT_AUTO,
            timeKey: $overrides['timeKey'] ?? null,
            entityKey: $overrides['entityKey'] ?? null,
            testSize: 0.2,
            seed: 42,
            allowRandomSplit: (bool) ($overrides['allowRandomSplit'] ?? false)
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function rows(int $count): array
    {
        $rows = array();
        for ($index = 1; $index <= $count; ++$index) {
            $rows[] = array('x' => (float) $index, 'y' => 2.0 * $index);
        }

        return $rows;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function timestampedRows(int $count): array
    {
        $rows = array();
        for ($index = 1; $index <= $count; ++$index) {
            $rows[] = array(
                'created_at' => sprintf('2026-01-%02d', $index),
                'x'          => (float) $index,
                'y'          => 2.0 * $index,
            );
        }

        return $rows;
    }
}
