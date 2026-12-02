<?php
/**
 * `ml:models` — list stored ML artifacts.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Console\Commands;

use Illuminate\Console\Command;
use Nvoos\Laravel\Adapter\EloquentMlModelStore;

class MlModelsCommand extends Command {

	/**
	 * Command signature.
	 *
	 * @var string
	 */
	protected $signature = 'ml:models
		{--algorithm= : Filter by algorithm}
		{--limit=50 : Maximum rows}';

	/**
	 * Command description.
	 *
	 * @var string
	 */
	protected $description = 'List stored ML model artifacts.';

	/**
	 * Execute the command.
	 *
	 * @param EloquentMlModelStore $store Model store.
	 */
	public function handle( EloquentMlModelStore $store ): int {
		$algorithm = (string) $this->option( 'algorithm' );
		$limit     = (int) $this->option( 'limit' );

		$rows = array();
		foreach ( $store->list( $algorithm, $limit ) as $artifact ) {
			$rows[] = array(
				$artifact->id(),
				$artifact->algorithm(),
				$artifact->version(),
				$artifact->createdAt(),
				$this->formatMetrics( $artifact->metrics() ),
			);
		}

		if ( array() === $rows ) {
			$this->info( 'No models found.' );

			return self::SUCCESS;
		}

		$this->table( array( 'ID', 'Algorithm', 'Version', 'Created', 'Metrics' ), $rows );

		return self::SUCCESS;
	}

	/**
	 * @param array<string,float|int|null> $metrics Metrics map.
	 */
	private function formatMetrics( array $metrics ): string {
		$parts = array();
		foreach ( $metrics as $name => $value ) {
			if ( is_numeric( $value ) ) {
				$parts[] = $name . '=' . number_format( (float) $value, 3, '.', '' );
			}
		}

		return array() === $parts ? '—' : implode( ', ', $parts );
	}
}
