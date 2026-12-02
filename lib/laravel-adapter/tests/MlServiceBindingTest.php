<?php
/**
 * ML service container binding and end-to-end round trip.
 *
 * @package Nvoos\Laravel\Tests
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Ml\ValueObject\PredictionRequest;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\Laravel\Adapter\EloquentMlModelStore;

final class MlServiceBindingTest extends TestCase {

	use RefreshDatabase;

	public function test_container_resolves_the_shared_service_and_store(): void {
		$this->assertInstanceOf( MlService::class, $this->app->make( MlService::class ) );
		$this->assertInstanceOf( EloquentMlModelStore::class, $this->app->make( ModelStoreInterface::class ) );
	}

	public function test_training_then_prediction_round_trip(): void {
		$service = $this->app->make( MlService::class );
		$result  = $service->train( $this->request() );

		$this->assertTrue( ctype_digit( $result->model->id() ) );
		$this->assertGreaterThan( 0.99, (float) $result->metrics['r2'] );

		$prediction = $service->predict(
			new PredictionRequest( $result->model->id(), array( array( 'x' => 5.0 ) ) )
		);

		$this->assertEqualsWithDelta( 13.0, (float) $prediction->predictions[0], 0.01 );
	}

	private function request(): TrainingRequest {
		$rows = array();
		for ( $index = 1; $index <= 40; $index++ ) {
			$rows[] = array(
				'x' => (float) $index,
				'y' => 2.0 * $index + 3.0,
			);
		}

		return new TrainingRequest(
			algorithm: EstimatorFactory::LINEAR_REGRESSION,
			rows: $rows,
			target: 'y',
			featureKeys: array( 'x' ),
			testSize: 0.2,
			seed: 42
		);
	}
}
