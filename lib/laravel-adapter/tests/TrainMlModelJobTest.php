<?php
/**
 * Queued ML training job.
 *
 * @package Nvoos\Laravel\Tests
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\Laravel\Adapter\EloquentMlModelStore;

final class TrainMlModelJobTest extends TestCase {

	use RefreshDatabase;

	public function test_job_trains_the_serialised_request(): void {
		$request = $this->request();

		$job = new \Nvoos\Laravel\Jobs\TrainMlModelJob( $request->toArray() );
		$job->handle( $this->app->make( MlService::class ) );

		$store = $this->app->make( EloquentMlModelStore::class );
		$this->assertCount( 1, $store->list() );
	}

	private function request(): TrainingRequest {
		$rows = array();
		for ( $index = 1; $index <= 30; $index++ ) {
			$rows[] = array(
				'x' => (float) $index,
				'y' => 3.0 * $index,
			);
		}

		return new TrainingRequest(
			algorithm: EstimatorFactory::LINEAR_REGRESSION,
			rows: $rows,
			target: 'y',
			featureKeys: array( 'x' ),
			testSize: 0.2,
			seed: 7
		);
	}
}
