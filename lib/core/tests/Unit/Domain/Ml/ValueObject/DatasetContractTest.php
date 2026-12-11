<?php

/**
 * DatasetContract tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\ValueObject;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;
use PHPUnit\Framework\TestCase;

final class DatasetContractTest extends TestCase
{
    public function test_a_matching_population_is_valid(): void
    {
        $verdict = $this->contract()->validate($this->rows());

        $this->assertTrue($verdict['valid']);
        $this->assertSame(array(), $verdict['errors']);
        $this->assertSame(3, $verdict['actual_rows']);
    }

    public function test_declared_rows_must_match(): void
    {
        $contract = new DatasetContract(
            'orders-churn',
            1,
            $this->population(),
            10,
            'execution',
            'created_at',
            'customer_id',
            array(),
            null,
            '2026-02-01T00:00:00+00:00'
        );

        $verdict = $contract->validate($this->rows());

        $this->assertFalse($verdict['valid']);
        $this->assertContains('row_count_mismatch:declared=10,actual=3', $verdict['errors']);
    }

    public function test_undeclared_row_count_is_an_error(): void
    {
        $contract = new DatasetContract(
            'orders-churn',
            1,
            $this->population(),
            0,
            'execution',
            'created_at',
            'customer_id'
        );

        $verdict = $contract->validate($this->rows());

        $this->assertFalse($verdict['valid']);
        $this->assertContains('declared_rows_missing', $verdict['errors']);
    }

    public function test_minimum_rows_is_enforced(): void
    {
        $population          = $this->population();
        $population['min_rows'] = 5;

        $contract = new DatasetContract(
            'orders-churn',
            1,
            $population,
            3,
            'execution',
            'created_at',
            'customer_id',
            array(),
            null,
            '2026-02-01T00:00:00+00:00'
        );

        $verdict = $contract->validate($this->rows());

        $this->assertFalse($verdict['valid']);
        $this->assertContains('below_min_rows:min=5,actual=3', $verdict['errors']);
    }

    public function test_missing_required_fields_are_aggregated(): void
    {
        $rows = $this->rows();
        unset($rows[0]['total'], $rows[1]['total']);

        $verdict = $this->contract()->validate($rows);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('missing_field:total (rows 0,1; 2 of 3)', $verdict['errors']);
    }

    public function test_null_required_fields_are_reported_separately(): void
    {
        $rows        = $this->rows();
        $rows[2]['total'] = null;

        $verdict = $this->contract()->validate($rows);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('null_field:total (rows 2; 1 of 3)', $verdict['errors']);
    }

    public function test_the_target_may_not_be_a_feature(): void
    {
        $population             = $this->population();
        $population['features'] = array('total', 'churned');

        $contract = new DatasetContract(
            'orders-churn',
            1,
            $population,
            3,
            'execution',
            'created_at',
            'customer_id',
            array(),
            null,
            '2026-02-01T00:00:00+00:00'
        );

        $verdict = $contract->validate($this->rows());

        $this->assertFalse($verdict['valid']);
        $this->assertContains('target_in_features:churned', $verdict['errors']);
    }

    public function test_a_target_requires_label_provenance(): void
    {
        $contract = new DatasetContract(
            'orders-churn',
            1,
            $this->population(),
            3,
            null,
            null,
            'customer_id'
        );

        $verdict = $contract->validate($this->rows());

        $this->assertFalse($verdict['valid']);
        $this->assertContains('label_source_missing', $verdict['errors']);
        $this->assertContains('label_time_key_missing', $verdict['errors']);
    }

    public function test_an_unsupervised_contract_needs_no_label_provenance(): void
    {
        $contract = new DatasetContract(
            'orders-segments',
            1,
            array(
                'required_fields' => array('order_id', 'total'),
                'min_rows'        => 1,
            ),
            3
        );

        $verdict = $contract->validate($this->rows());

        $this->assertTrue($verdict['valid']);
    }

    public function test_the_hash_is_deterministic_and_covers_the_rows(): void
    {
        $contract = $this->contract();
        $rows     = $this->rows();

        $this->assertSame($contract->hash($rows), $contract->hash($rows));
        $this->assertSame(64, strlen($contract->hash($rows)));

        $changed        = $rows;
        $changed[0]['total'] = 11.0;

        $this->assertNotSame($contract->hash($rows), $contract->hash($changed));
    }

    public function test_key_order_does_not_change_the_hash(): void
    {
        $rows = $this->rows();

        $reordered = array();
        foreach ($rows as $row) {
            $reordered[] = array(
                'created_at'  => $row['created_at'],
                'customer_id' => $row['customer_id'],
                'churned'     => $row['churned'],
                'total'       => $row['total'],
                'order_id'    => $row['order_id'],
            );
        }

        $this->assertSame($this->contract()->hash($rows), $this->contract()->hash($reordered));
    }

    public function test_attaching_the_content_hash_does_not_change_the_hash(): void
    {
        $contract = $this->contract();
        $rows     = $this->rows();

        $hashed = $contract->withContentHash($contract->hash($rows));

        $this->assertSame($contract->hash($rows), $hashed->hash($rows));
        $this->assertTrue($hashed->validate($rows)['valid']);
    }

    public function test_a_stored_hash_that_does_not_match_the_rows_is_rejected(): void
    {
        $contract = $this->contract()->withContentHash(str_repeat('a', 64));

        $verdict = $contract->validate($this->rows());

        $this->assertFalse($verdict['valid']);
        $this->assertContains('content_hash_mismatch', $verdict['errors']);
    }

    public function test_round_trip_preserves_every_field(): void
    {
        $contract = $this->contract();

        $restored = DatasetContract::fromArray($contract->toArray());

        $this->assertSame($contract->toArray(), $restored->toArray());
        $this->assertSame('orders-churn', $restored->id());
        $this->assertSame(3, $restored->declaredRows());
        $this->assertSame('churned', $restored->target());
        $this->assertSame(array('order_id', 'total'), $restored->requiredFields());
        $this->assertSame(2, $restored->minRows());
        $this->assertSame('2026-01-01', $restored->timeWindow()['from']);
    }

    public function test_from_array_resolves_population_fallbacks(): void
    {
        $contract = DatasetContract::fromArray(
            array(
                'id'            => 'orders-churn',
                'version'       => 1,
                'declared_rows' => 3,
                'population'    => array(
                    'required_fields' => array('order_id', 'total'),
                    'target'          => 'churned',
                    'label_source'    => 'execution',
                    'time_key'        => 'created_at',
                    'entity_key'      => 'customer_id',
                    'min_rows'        => 2,
                ),
            )
        );

        $this->assertSame('execution', $contract->labelSource());
        $this->assertSame('created_at', $contract->labelTimeKey());
        $this->assertSame('customer_id', $contract->entityKey());
    }

    public function test_an_empty_population_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DatasetContract('orders-churn', 1, array(), 3);
    }

    public function test_an_unknown_label_source_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DatasetContract(
            'orders-churn',
            1,
            $this->population(),
            3,
            'scraped',
            'created_at'
        );
    }

    /** @return array<string,mixed> */
    private function population(): array
    {
        return array(
            'required_fields' => array('order_id', 'total'),
            'target'          => 'churned',
            'label_source'    => 'execution',
            'time_key'        => 'created_at',
            'entity_key'      => 'customer_id',
            'min_rows'        => 2,
        );
    }

    private function contract(): DatasetContract
    {
        return new DatasetContract(
            'orders-churn',
            1,
            $this->population(),
            3,
            'execution',
            'created_at',
            'customer_id',
            array('from' => '2026-01-01', 'to' => '2026-01-31'),
            null,
            '2026-02-01T00:00:00+00:00',
            7
        );
    }

    /** @return list<array<string,mixed>> */
    private function rows(): array
    {
        return array(
            array(
                'order_id'    => 1,
                'total'       => 10.0,
                'churned'     => 0,
                'customer_id' => 'c1',
                'created_at'  => '2026-01-01',
            ),
            array(
                'order_id'    => 2,
                'total'       => 20.0,
                'churned'     => 1,
                'customer_id' => 'c2',
                'created_at'  => '2026-01-02',
            ),
            array(
                'order_id'    => 3,
                'total'       => 30.0,
                'churned'     => 0,
                'customer_id' => 'c3',
                'created_at'  => '2026-01-03',
            ),
        );
    }
}
