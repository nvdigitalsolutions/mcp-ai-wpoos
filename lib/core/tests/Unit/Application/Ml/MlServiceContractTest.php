<?php

/**
 * MlService dataset-contract and metric-baseline tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml;

use InvalidArgumentException;
use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\Core\Tests\Unit\Application\Ml\Support\InMemoryModelStore;
use PHPUnit\Framework\TestCase;

final class MlServiceContractTest extends TestCase
{
    public function test_a_run_without_a_contract_is_unchanged(): void
    {
        $result = (new MlService(new InMemoryModelStore()))->train($this->request());

        $this->assertNull($result->model->datasetContract());
        $this->assertNull($result->model->evaluationEvidence());
        $this->assertNull($result->evaluation->evidence());
        $this->assertSame(array(), $result->evaluation->metricComparison());
        $this->assertSame(ModelArtifact::SCHEMA_VERSION, $result->model->schemaVersion());
        $this->assertGreaterThanOrEqual(0, $result->evaluation->runtimeMs());
    }

    public function test_a_valid_contract_is_stored_and_hashed(): void
    {
        $rows   = $this->rows();
        $result = (new MlService(new InMemoryModelStore()))->train($this->request($this->contract(count($rows))));

        $contract = $result->model->datasetContract();
        $this->assertInstanceOf(DatasetContract::class, $contract);
        $this->assertSame('orders-regression', $contract->id());
        $this->assertNotNull($contract->contentHash());
        $this->assertSame($contract->hash($rows), $contract->contentHash());

        $card = $result->model->modelCard();
        $this->assertNotNull($card);
        $evaluation_data = $card->toArray()['evaluation_data'];
        $this->assertArrayHasKey('dataset_contract', $evaluation_data);
        $this->assertSame('orders-regression', $evaluation_data['dataset_contract']['id']);
    }

    public function test_a_population_violation_aborts_training(): void
    {
        $rows = $this->rows();
        unset($rows[0]['y']);

        $this->expectException(InvalidTrainingDataException::class);
        $this->expectExceptionMessageMatches('/Dataset contract violation: .*missing_field:y/');

        (new MlService(new InMemoryModelStore()))->train(
            $this->request($this->contract(count($rows)), array(), $rows)
        );
    }

    public function test_a_row_count_mismatch_aborts_training(): void
    {
        $contract = $this->contract(10);

        $this->expectException(InvalidTrainingDataException::class);
        $this->expectExceptionMessageMatches('/row_count_mismatch:declared=10,actual=40/');

        (new MlService(new InMemoryModelStore()))->train($this->request($contract));
    }

    public function test_the_metric_baseline_comparison_flags_adverse_change(): void
    {
        $result = (new MlService(new InMemoryModelStore()))->train(
            $this->request(
                null,
                array(
                    'baseline'  => array('r2' => 2.0),
                    'tolerance' => array('r2' => 0.5),
                )
            )
        );

        $comparison = $result->evaluation->metricComparison();

        $this->assertSame('r2', $comparison['worst']);
        $this->assertGreaterThan(0.5, $comparison['worst_delta']);
        $this->assertContains('r2', $comparison['breached']);
        $this->assertArrayHasKey('r2', $comparison['deltas']);
    }

    public function test_a_tolerance_free_metric_cannot_breach(): void
    {
        $result = (new MlService(new InMemoryModelStore()))->train(
            $this->request(null, array('baseline' => array('r2' => 2.0)))
        );

        $comparison = $result->evaluation->metricComparison();

        $this->assertSame('r2', $comparison['worst']);
        $this->assertSame(array(), $comparison['breached']);
    }

    public function test_direction_inverts_the_adverse_delta(): void
    {
        $result = (new MlService(new InMemoryModelStore()))->train(
            $this->request(
                null,
                array(
                    'baseline'  => array('r2' => 2.0),
                    'direction' => array('r2' => 'lower'),
                )
            )
        );

        $comparison = $result->evaluation->metricComparison();

        $this->assertNull($comparison['worst']);
        $this->assertLessThan(0.0, $comparison['deltas']['r2']);
    }

    public function test_a_request_round_trips_the_contract_and_metric_baseline(): void
    {
        $request = $this->request(
            $this->contract(40),
            array(
                'baseline'  => array('r2' => 0.9),
                'tolerance' => array('r2' => 0.05),
                'direction' => array('r2' => 'higher'),
            )
        );

        $restored = TrainingRequest::fromArray($request->toArray());

        $this->assertInstanceOf(DatasetContract::class, $restored->datasetContract);
        $this->assertSame('orders-regression', $restored->datasetContract->id());
        $this->assertSame('r2', array_key_first($restored->metricBaseline['baseline']));
        $this->assertSame('higher', $restored->metricBaseline['direction']['r2']);
    }

    public function test_an_unknown_direction_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->request(null, array('direction' => array('r2' => 'sideways')));
    }

    /**
     * @param array<string,mixed>        $metric_baseline
     * @param list<array<string,mixed>>|null $rows
     */
    private function request(?DatasetContract $contract = null, array $metric_baseline = array(), ?array $rows = null): TrainingRequest
    {
        return new TrainingRequest(
            algorithm: EstimatorFactory::LINEAR_REGRESSION,
            rows: $rows ?? $this->rows(),
            target: 'y',
            featureKeys: array('x'),
            testSize: 0.2,
            seed: 42,
            datasetContract: $contract,
            metricBaseline: $metric_baseline
        );
    }

    private function contract(int $declared_rows): DatasetContract
    {
        return new DatasetContract(
            'orders-regression',
            1,
            array(
                'required_fields' => array('x', 'y'),
                'features'        => array('x'),
                'target'          => 'y',
                'label_source'    => 'execution',
                'time_key'        => 'created_at',
                'min_rows'        => 20,
            ),
            $declared_rows,
            'execution',
            'created_at',
            null,
            array(),
            null,
            '2026-02-01T00:00:00+00:00',
            7
        );
    }

    /** @return list<array<string,mixed>> */
    private function rows(): array
    {
        $rows = array();
        for ($index = 1; $index <= 40; ++$index) {
            $rows[] = array(
                'x' => (float) $index,
                'y' => 2.0 * $index + 3.0,
            );
        }

        return $rows;
    }
}
