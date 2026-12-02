<?php
/**
 * `ml:train` — train a model from a JSON rows file.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Console\Commands;

use Illuminate\Console\Command;
use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;

class MlTrainCommand extends Command {

	/**
	 * Command signature.
	 *
	 * @var string
	 */
	protected $signature = 'ml:train
		{--algorithm=logistic_regression : Algorithm key}
		{--rows= : Path to a JSON array of row objects}
		{--target= : Label key}
		{--features=* : Feature keys}
		{--params= : JSON hyperparameters}
		{--seed= : Random seed}';

	/**
	 * Command description.
	 *
	 * @var string
	 */
	protected $description = 'Train and store an ML model from a JSON rows file.';

	/**
	 * Execute the command.
	 *
	 * @param MlService $service Shared ML service.
	 */
	public function handle( MlService $service ): int {
		$path = (string) $this->option( 'rows' );
		if ( '' === $path || ! is_readable( $path ) ) {
			$this->error( 'A readable --rows JSON file is required.' );

			return self::FAILURE;
		}

		$rows = json_decode( (string) file_get_contents( $path ), true );
		if ( ! is_array( $rows ) || array() === $rows ) {
			$this->error( 'The rows file must contain a non-empty JSON array.' );

			return self::FAILURE;
		}

		$params = array();
		$raw    = (string) $this->option( 'params' );
		if ( '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) ) {
				$this->error( '--params must be a JSON object.' );

				return self::FAILURE;
			}
			$params = $decoded;
		}

		$seed = $this->option( 'seed' );
		if ( null !== $seed && '' !== $seed ) {
			$params['seed'] = (int) $seed;
		}

		$request = new TrainingRequest(
			algorithm: (string) $this->option( 'algorithm' ),
			rows: $rows,
			target: (string) $this->option( 'target' ),
			featureKeys: array_values( array_map( 'strval', (array) $this->option( 'features' ) ) ),
			params: $params,
			seed: isset( $params['seed'] ) ? (int) $params['seed'] : null,
		);

		$result = $service->train( $request );

		$this->info( 'Model: ' . $result->model->id() . ' (' . $result->model->algorithm() . ')' );
		$this->table(
			array( 'Metric', 'Value' ),
			array_map(
				static fn ( string $name, float|int|null $value ): array => array( $name, null === $value ? '—' : (string) $value ),
				array_keys( $result->metrics ),
				array_values( $result->metrics )
			)
		);

		foreach ( $result->warnings as $warning ) {
			$this->warn( $warning );
		}

		return self::SUCCESS;
	}
}
