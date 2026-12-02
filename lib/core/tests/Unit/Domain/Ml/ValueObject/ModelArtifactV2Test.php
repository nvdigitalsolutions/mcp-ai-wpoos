<?php

/**
 * ModelArtifact v2 tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\ValueObject;

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\ModelCard;
use PHPUnit\Framework\TestCase;

final class ModelArtifactV2Test extends TestCase
{
    public function test_v2_fields_and_integrity_round_trip(): void
    {
        $card = new ModelCard(
            intendedUse: 'use',
            outOfScope: 'scope',
            factors: array('algorithm' => 'linear_regression'),
            trainingWindow: array('from' => '2026-01-01', 'to' => '2026-01-31'),
            rowCount: 10,
            featureCount: 1,
            labelDefinition: 'y',
            metrics: array('r2' => 0.9),
            baseline: array('r2' => 0.1),
            owner: 'owner',
            approver: 'approver',
            createdAt: '2026-02-01'
        );

        $artifact = new ModelArtifact(
            id: 'm1',
            algorithm: 'linear_regression',
            version: 1,
            params: array('seed' => 1),
            seed: 1,
            feature_spec: new FeatureSpec(array('x')),
            metrics: array('r2' => 0.9),
            payload: array('weights' => array(2.0)),
            created_at: '2026-01-01',
            schema_version: ModelArtifact::SCHEMA_VERSION,
            content_hash: 'hash',
            training_data_hash: 'data',
            code_version: '3.1.0',
            model_card: $card,
            size_bytes: 100,
            created_by: 7
        );

        $this->assertSame(2, $artifact->schemaVersion());
        $this->assertSame('hash', $artifact->contentHash());
        $this->assertSame('data', $artifact->trainingDataHash());
        $this->assertSame('3.1.0', $artifact->codeVersion());
        $this->assertSame(100, $artifact->sizeBytes());
        $this->assertSame(7, $artifact->createdBy());
        $this->assertNotNull($artifact->modelCard());

        $restored = ModelArtifact::fromArray($artifact->toArray());
        $this->assertSame($artifact->toArray(), $restored->toArray());
        $this->assertSame('hash', $restored->contentHash());
        $this->assertNotNull($restored->modelCard());
        $this->assertSame(7, $restored->createdBy());
    }

    public function test_with_integrity_preserves_the_model_card(): void
    {
        $card = new ModelCard(intendedUse: 'use');

        $artifact = new ModelArtifact(
            id: 'm1',
            algorithm: 'linear_regression',
            version: 1,
            params: array(),
            seed: null,
            feature_spec: new FeatureSpec(array('x')),
            metrics: array(),
            payload: array('weights' => array(1.0)),
            created_at: '2026-01-01',
            model_card: $card
        );

        $updated = $artifact->withIntegrity('newhash', 'newdata', 120);

        $this->assertSame('newhash', $updated->contentHash());
        $this->assertSame('newdata', $updated->trainingDataHash());
        $this->assertSame(120, $updated->sizeBytes());
        $this->assertNotNull($updated->modelCard());
    }

    public function test_v1_schema_still_loads(): void
    {
        $artifact = ModelArtifact::fromArray(array(
            'id'             => 'm1',
            'algorithm'      => 'linear_regression',
            'version'        => 1,
            'params'         => array(),
            'seed'           => null,
            'feature_spec'   => array('names' => array('x')),
            'metrics'        => array(),
            'payload'        => array('weights' => array()),
            'created_at'     => '2026-01-01',
            'schema_version' => 1,
        ));

        $this->assertSame(1, $artifact->schemaVersion());
        $this->assertNull($artifact->contentHash());
    }
}
