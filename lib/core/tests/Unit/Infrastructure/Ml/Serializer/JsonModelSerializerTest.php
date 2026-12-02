<?php

/**
 * Model serializer tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Serializer;

use Nvoos\Core\Domain\Ml\Exception\ModelSchemaException;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Infrastructure\Ml\Algorithm\LinearRegression;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\Core\Infrastructure\Ml\Serializer\JsonModelSerializer;
use PHPUnit\Framework\TestCase;

final class JsonModelSerializerTest extends TestCase
{
    private function artifact(): ModelArtifact
    {
        $model = new LinearRegression();
        $model->fit(array(array('x' => 1.0), array('x' => 2.0)), array(3.0, 5.0));

        return new ModelArtifact(
            'model-1',
            EstimatorFactory::LINEAR_REGRESSION,
            1,
            $model->get_params(),
            42,
            new FeatureSpec(array('x'), array('x' => 'numeric')),
            array('r2' => 1.0),
            EstimatorFactory::export($model),
            '2026-12-02T00:00:00+00:00'
        );
    }

    public function test_round_trip(): void
    {
        $serializer = new JsonModelSerializer();
        $restored   = $serializer->deserialize($serializer->serialize($this->artifact()));

        $this->assertSame('model-1', $restored->id());
        $this->assertSame(EstimatorFactory::LINEAR_REGRESSION, $restored->algorithm());

        $model = EstimatorFactory::import($restored->algorithm(), $restored->payload());
        $this->assertEqualsWithDelta(7.0, $model->predict(array(array('x' => 3.0)))[0], 1.0e-9);
    }

    public function test_unknown_algorithm_is_rejected(): void
    {
        $payload = array(
            'id'             => 'x',
            'algorithm'      => 'not_a_model',
            'version'        => 1,
            'params'         => array(),
            'seed'           => null,
            'feature_spec'   => array('names' => array('x')),
            'metrics'        => array(),
            'schema_version' => ModelArtifact::SCHEMA_VERSION,
            'payload'        => array(),
            'created_at'     => '2026-12-02T00:00:00+00:00',
        );

        $this->expectException(ModelSchemaException::class);
        (new JsonModelSerializer())->deserialize((string) json_encode($payload));
    }

    public function test_unknown_schema_is_rejected(): void
    {
        $payload = $this->artifact()->to_array();
        $payload['schema_version'] = 999;

        $this->expectException(ModelSchemaException::class);
        (new JsonModelSerializer())->deserialize((string) json_encode($payload));
    }

    public function test_oversized_payload_is_rejected(): void
    {
        $this->expectException(ModelSchemaException::class);
        (new JsonModelSerializer())->deserialize(str_repeat('x', JsonModelSerializer::MAX_PAYLOAD_BYTES + 1));
    }
}
