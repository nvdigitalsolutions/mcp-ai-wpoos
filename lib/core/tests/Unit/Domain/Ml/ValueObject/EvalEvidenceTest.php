<?php

/**
 * EvalEvidence tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\ValueObject;

use InvalidArgumentException;
use LogicException;
use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;
use Nvoos\Core\Domain\Ml\ValueObject\EvalEvidence;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use PHPUnit\Framework\TestCase;

final class EvalEvidenceTest extends TestCase
{
    private const CONTENT_HASH = 'a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1';

    private const DATASET_HASH = 'b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2';

    private const CONTRACT_HASH = 'c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3c3';

    public function test_round_trip_preserves_every_field(): void
    {
        $evidence = $this->evidence();

        $restored = EvalEvidence::fromArray($evidence->toArray());

        $this->assertSame($evidence->toArray(), $restored->toArray());
        $this->assertSame('run-1', $restored->runId());
        $this->assertSame('42', $restored->modelId());
        $this->assertSame('1.0.0', $restored->metricVersion());
        $this->assertSame(120, $restored->runtimeMs());
        $this->assertSame('2026-02-01T00:00:00+00:00', $restored->frozenAt());
        $this->assertTrue($restored->isFrozen());
    }

    public function test_freeze_is_one_way(): void
    {
        $unfrozen = $this->evidence(null);

        $this->assertFalse($unfrozen->isFrozen());

        $frozen = $unfrozen->freeze('2026-02-01T00:00:00+00:00');

        $this->assertTrue($frozen->isFrozen());
        $this->assertSame('2026-02-01T00:00:00+00:00', $frozen->frozenAt());

        $this->expectException(LogicException::class);
        $frozen->freeze('2026-02-02T00:00:00+00:00');
    }

    public function test_verify_accepts_matching_hashes(): void
    {
        $contract = $this->contract();
        $artifact = $this->artifact($contract);

        $verdict = $this->evidence()->verify($artifact);

        $this->assertTrue($verdict['valid']);
        $this->assertSame(array(), $verdict['errors']);
    }

    public function test_verify_requires_a_frozen_record(): void
    {
        $verdict = $this->evidence(null)->verify($this->artifact($this->contract()));

        $this->assertFalse($verdict['valid']);
        $this->assertContains('evidence_not_frozen', $verdict['errors']);
    }

    public function test_verify_reports_a_model_id_mismatch(): void
    {
        $artifact = $this->artifact($this->contract(), '43');

        $verdict = $this->evidence()->verify($artifact);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('model_id_mismatch:evidence=42,artifact=43', $verdict['errors']);
    }

    public function test_verify_reports_hash_mismatches(): void
    {
        $artifact = $this->artifact($this->contract(), '42', 'ffff', 'eeee');

        $verdict = $this->evidence()->verify($artifact);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('model_content_hash_mismatch', $verdict['errors']);
        $this->assertContains('dataset_hash_mismatch', $verdict['errors']);
    }

    public function test_verify_requires_hashed_artifacts(): void
    {
        $artifact = $this->artifact($this->contract(), '42', null, null);

        $verdict = $this->evidence()->verify($artifact);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('artifact_not_hashed', $verdict['errors']);
        $this->assertContains('artifact_dataset_not_hashed', $verdict['errors']);
    }

    public function test_verify_reports_a_contract_the_artifact_does_not_have(): void
    {
        $artifact = $this->artifact(null);

        $verdict = $this->evidence()->verify($artifact);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('contract_missing_on_artifact', $verdict['errors']);
    }

    public function test_verify_reports_a_missing_contract_hash(): void
    {
        $artifact = $this->artifact($this->contract());
        $evidence = $this->evidence('2026-02-01T00:00:00+00:00', null);

        $verdict = $evidence->verify($artifact);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('contract_hash_missing', $verdict['errors']);
    }

    public function test_verify_reports_an_unhashed_contract(): void
    {
        $contract = new DatasetContract('orders-churn', 1, array('required_fields' => array('order_id')), 1);
        $artifact = $this->artifact($contract);

        $verdict = $this->evidence()->verify($artifact);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('contract_not_hashed', $verdict['errors']);
    }

    public function test_verify_reports_a_contract_hash_mismatch(): void
    {
        $artifact = $this->artifact($this->contract('d4d4'));

        $verdict = $this->evidence()->verify($artifact);

        $this->assertFalse($verdict['valid']);
        $this->assertContains('contract_hash_mismatch', $verdict['errors']);
    }

    public function test_non_numeric_metrics_are_dropped(): void
    {
        $evidence = new EvalEvidence(
            'run-1',
            '42',
            null,
            null,
            null,
            '1.0.0',
            array('accuracy' => 0.9, 'note' => 'kept?', 'tp' => 4, 'auc' => null),
            array(),
            array(),
            0,
            '3.5.0'
        );

        $this->assertSame(
            array('accuracy' => 0.9, 'tp' => 4, 'auc' => null),
            $evidence->metrics()
        );
    }

    public function test_an_empty_run_id_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EvalEvidence('', '42', null, null, null, '1.0.0', array(), array(), array(), 0, '3.5.0');
    }

    public function test_a_missing_code_version_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EvalEvidence('run-1', '42', null, null, null, '1.0.0', array(), array(), array(), 0, '');
    }

    private function evidence(?string $frozen_at = '2026-02-01T00:00:00+00:00', ?string $contract_hash = self::CONTRACT_HASH): EvalEvidence
    {
        return new EvalEvidence(
            'run-1',
            '42',
            self::CONTENT_HASH,
            self::DATASET_HASH,
            $contract_hash,
            '1.0.0',
            array('accuracy' => 0.93),
            array('accuracy' => 0.9),
            array('worst' => 'accuracy', 'worst_delta' => -0.03),
            120,
            '3.5.0',
            '2026-02-01T00:00:00+00:00',
            $frozen_at
        );
    }

    private function contract(string $hash = self::CONTRACT_HASH): DatasetContract
    {
        return (new DatasetContract('orders-churn', 1, array('required_fields' => array('order_id')), 1))
            ->withContentHash($hash);
    }

    private function artifact(
        ?DatasetContract $contract,
        string $id = '42',
        ?string $content_hash = self::CONTENT_HASH,
        ?string $dataset_hash = self::DATASET_HASH
    ): ModelArtifact {
        return new ModelArtifact(
            id: $id,
            algorithm: 'logistic_regression',
            version: 1,
            params: array(),
            seed: 1,
            feature_spec: new FeatureSpec(array('x')),
            metrics: array('accuracy' => 0.93),
            payload: array('weights' => array(1.0)),
            created_at: '2026-02-01T00:00:00+00:00',
            content_hash: $content_hash,
            training_data_hash: $dataset_hash,
            code_version: '3.5.0',
            dataset_contract: $contract
        );
    }
}
