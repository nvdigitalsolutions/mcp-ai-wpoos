<?php

/**
 * ModelArtifact schema v3 tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\ValueObject;

use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;
use Nvoos\Core\Domain\Ml\ValueObject\EvalEvidence;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\ModelCard;
use PHPUnit\Framework\TestCase;

final class ModelArtifactV3Test extends TestCase
{
    public function test_schema_version_is_three_and_older_versions_still_hydrate(): void
    {
        $this->assertSame(3, ModelArtifact::SCHEMA_VERSION);
        $this->assertSame(array(1, 2, 3), ModelArtifact::SUPPORTED_SCHEMA_VERSIONS);
    }

    public function test_v3_round_trips_the_contract_and_evidence(): void
    {
        $contract = $this->contract();
        $evidence = $this->evidence();

        $artifact = $this->artifact($contract, $evidence);

        $restored = ModelArtifact::fromArray($artifact->toArray());

        $this->assertSame($artifact->toArray(), $restored->toArray());
        $this->assertInstanceOf(DatasetContract::class, $restored->datasetContract());
        $this->assertSame('orders-churn', $restored->datasetContract()->id());
        $this->assertInstanceOf(EvalEvidence::class, $restored->evaluationEvidence());
        $this->assertSame('run-1', $restored->evaluationEvidence()->runId());
        $this->assertSame(3, $restored->schemaVersion());
    }

    public function test_a_v1_fixture_hydrates_with_null_v3_fields(): void
    {
        $fixture = $this->legacyFixture(1);

        $artifact = ModelArtifact::fromArray($fixture);

        $this->assertSame(1, $artifact->schemaVersion());
        $this->assertNull($artifact->datasetContract());
        $this->assertNull($artifact->evaluationEvidence());

        $serialised = $artifact->toArray();
        foreach ($fixture as $key => $value) {
            $this->assertArrayHasKey($key, $serialised);
            $this->assertSame($value, $serialised[$key], 'v1 key changed: ' . $key);
        }

        $this->assertArrayHasKey('dataset_contract', $serialised);
        $this->assertArrayHasKey('evaluation_evidence', $serialised);
        $this->assertNull($serialised['dataset_contract']);
        $this->assertNull($serialised['evaluation_evidence']);
    }

    public function test_a_v2_fixture_hydrates_with_null_v3_fields(): void
    {
        $fixture = $this->legacyFixture(2);

        $artifact = ModelArtifact::fromArray($fixture);

        $this->assertSame(2, $artifact->schemaVersion());
        $this->assertNull($artifact->datasetContract());
        $this->assertNull($artifact->evaluationEvidence());
        $this->assertNotNull($artifact->modelCard());
        $this->assertNotNull($artifact->calibration());
    }

    public function test_with_id_preserves_the_v3_fields(): void
    {
        $artifact = $this->artifact($this->contract(), $this->evidence());

        $renamed = $artifact->withId('99');

        $this->assertSame('99', $renamed->id());
        $this->assertNotNull($renamed->datasetContract());
        $this->assertNotNull($renamed->evaluationEvidence());
        $this->assertSame($artifact->evaluationEvidence()->runId(), $renamed->evaluationEvidence()->runId());
    }

    public function test_with_integrity_preserves_the_v3_fields(): void
    {
        $artifact = $this->artifact($this->contract(), $this->evidence());

        $rehashed = $artifact->withIntegrity('new-content', 'new-data', 321);

        $this->assertSame('new-content', $rehashed->contentHash());
        $this->assertSame('new-data', $rehashed->trainingDataHash());
        $this->assertSame(321, $rehashed->sizeBytes());
        $this->assertNotNull($rehashed->datasetContract());
        $this->assertNotNull($rehashed->evaluationEvidence());
    }

    private function contract(): DatasetContract
    {
        return (new DatasetContract(
            'orders-churn',
            1,
            array(
                'required_fields' => array('order_id', 'total'),
                'target'          => 'churned',
                'min_rows'        => 20,
            ),
            50,
            'execution',
            'created_at',
            'customer_id',
            array('from' => '2026-01-01', 'to' => '2026-01-31'),
            null,
            '2026-02-01T00:00:00+00:00',
            7
        ))->withContentHash(str_repeat('c', 64));
    }

    private function evidence(): EvalEvidence
    {
        return new EvalEvidence(
            'run-1',
            '42',
            str_repeat('a', 64),
            str_repeat('b', 64),
            str_repeat('c', 64),
            '1.0.0',
            array('accuracy' => 0.93),
            array(),
            array(),
            150,
            '3.5.0',
            '2026-02-01T00:00:00+00:00',
            '2026-02-01T00:05:00+00:00'
        );
    }

    private function artifact(?DatasetContract $contract = null, ?EvalEvidence $evidence = null): ModelArtifact
    {
        return new ModelArtifact(
            id: '42',
            algorithm: 'logistic_regression',
            version: 1,
            params: array('seed' => 1),
            seed: 1,
            feature_spec: new FeatureSpec(array('x')),
            metrics: array('accuracy' => 0.93),
            payload: array('weights' => array(1.0)),
            created_at: '2026-02-01T00:00:00+00:00',
            content_hash: str_repeat('a', 64),
            training_data_hash: str_repeat('b', 64),
            code_version: '3.5.0',
            model_card: new ModelCard(
                intendedUse: 'use',
                rowCount: 50,
                featureCount: 1,
                labelDefinition: 'churned',
                createdAt: '2026-02-01T00:00:00+00:00'
            ),
            size_bytes: 123,
            created_by: 7,
            dataset_contract: $contract,
            evaluation_evidence: $evidence
        );
    }

    /**
     * Build a fixture shaped like a pre-v3 artifact.
     *
     * @param int $version Schema version.
     *
     * @return array<string,mixed>
     */
    private function legacyFixture(int $version): array
    {
        $fixture = array(
            'id'                 => '42',
            'algorithm'          => 'logistic_regression',
            'version'            => 1,
            'params'             => array('seed' => 1),
            'seed'               => 1,
            'feature_spec'       => (new FeatureSpec(array('x')))->toArray(),
            'metrics'            => array('accuracy' => 0.93),
            'schema_version'     => $version,
            'payload'            => array('weights' => array(1.0)),
            'created_at'         => '2026-02-01T00:00:00+00:00',
            'content_hash'       => str_repeat('a', 64),
            'training_data_hash' => str_repeat('b', 64),
            'code_version'       => '3.1.0',
            'parent_version'     => null,
            'size_bytes'         => 123,
            'created_by'         => 7,
        );

        if ($version >= 2) {
            $fixture['model_card']  = array('intended_use' => 'use', 'row_count' => 50);
            $fixture['calibration'] = array('method' => 'sigmoid');
        }

        return $fixture;
    }
}
