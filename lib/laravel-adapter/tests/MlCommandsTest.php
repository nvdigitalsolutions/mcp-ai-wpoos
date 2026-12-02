<?php
/**
 * ML artisan commands.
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

final class MlCommandsTest extends TestCase {

	use RefreshDatabase;

	public function test_models_command_reports_an_empty_store(): void {
		$this->artisan( 'ml:models' )
			->expectsOutput( 'No models found.' )
			->assertExitCode( 0 );
	}

	public function test_train_command_reads_a_json_rows_file(): void {
		$path = (string) tempnam( sys_get_temp_dir(), 'ml-rows-' );
		file_put_contents( $path, (string) json_encode( $this->rows() ) );

		try {
			$this->artisan(
				'ml:train',
				array(
					'--algorithm' => EstimatorFactory::LINEAR_REGRESSION,
					'--rows'      => $path,
					'--target'    => 'y',
					'--features'  => array( 'x' ),
					'--seed'      => 11,
				)
			)->assertExitCode( 0 );
		} finally {
			unlink( $path );
		}

		$this->assertCount( 1, $this->app->make( EloquentMlModelStore::class )->list() );
	}

	public function test_promote_command_points_the_alias(): void {
		$result = $this->app->make( MlService::class )->train(
			new TrainingRequest(
				algorithm: EstimatorFactory::LINEAR_REGRESSION,
				rows: $this->rows(),
				target: 'y',
				featureKeys: array( 'x' ),
				seed: 5
			)
		);

		$this->artisan( 'ml:promote', array( 'model' => $result->model->id(), 'alias' => 'champion' ) )
			->assertExitCode( 0 );

		$this->assertSame(
			$result->model->id(),
			$this->app->make( EloquentMlModelStore::class )->resolveAlias( 'champion' )
		);
	}

	/**
	 * @return list<array<string,float>>
	 */
	private function rows(): array {
		$rows = array();
		for ( $index = 1; $index <= 30; $index++ ) {
			$rows[] = array(
				'x' => (float) $index,
				'y' => 2.0 * $index + 1.0,
			);
		}

		return $rows;
	}
}
