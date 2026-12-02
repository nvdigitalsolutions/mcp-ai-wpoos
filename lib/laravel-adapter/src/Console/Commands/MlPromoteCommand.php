<?php
/**
 * `ml:promote` — point an alias at a stored model.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Console\Commands;

use Illuminate\Console\Command;
use Nvoos\Core\Application\Ml\MlService;

class MlPromoteCommand extends Command {

	/**
	 * Command signature.
	 *
	 * @var string
	 */
	protected $signature = 'ml:promote {model : Model id} {alias : Alias name (for example champion)}';

	/**
	 * Command description.
	 *
	 * @var string
	 */
	protected $description = 'Promote a stored ML model to an alias.';

	/**
	 * Execute the command.
	 *
	 * @param MlService $service Shared ML service.
	 */
	public function handle( MlService $service ): int {
		$artifact = $service->promote(
			(string) $this->argument( 'model' ),
			(string) $this->argument( 'alias' )
		);

		$this->info( 'Promoted ' . $artifact->id() . ' to ' . (string) $this->argument( 'alias' ) . '.' );

		return self::SUCCESS;
	}
}
