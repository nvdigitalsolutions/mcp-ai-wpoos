<?php
/**
 * `ml:evaluate` — score a stored model on a JSON rows file.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Console\Commands;

use Illuminate\Console\Command;
use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\ValueObject\EvaluationRequest;

class MlEvaluateCommand extends Command {

	/**
	 * Command signature.
	 *
	 * @var string
	 */
	protected $signature = 'ml:evaluate
		{model : Model id or alias}
		{--rows= : Path to a JSON array of labelled rows}
		{--target= : Label key}';

	/**
	 * Command description.
	 *
	 * @var string
	 */
	protected $description = 'Evaluate a stored ML model on a JSON rows file.';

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

		$report = $service->evaluate(
			new EvaluationRequest(
				(string) $this->argument( 'model' ),
				$rows,
				(string) $this->option( 'target' ),
				array(),
				true
			)
		);

		$this->table(
			array( 'Metric', 'Value' ),
			array_map(
				static fn ( string $name, float|int|null $value ): array => array( $name, null === $value ? '—' : (string) $value ),
				array_keys( $report->metrics() ),
				array_values( $report->metrics() )
			)
		);

		$calibration = $report->calibration();
		if ( null !== $calibration ) {
			$this->line( 'Calibration: ' . $calibration->method . ', ECE=' . (string) $calibration->ece );
		}

		foreach ( $report->warnings() as $warning ) {
			$this->warn( $warning );
		}

		return self::SUCCESS;
	}
}
