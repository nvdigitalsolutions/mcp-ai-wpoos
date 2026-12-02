<?php
/**
 * Queued ML training job.
 *
 * Carries the serialised `TrainingRequest` so the worker does not need the
 * caller's container state. The shared `MlService` is resolved on handle().
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;

class TrainMlModelJob implements ShouldQueue {

	use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

	/**
	 * Training is expensive; one attempt avoids duplicate models.
	 *
	 * @var int
	 */
	public int $tries = 1;

	/**
	 * Per-attempt ceiling in seconds.
	 *
	 * @var int
	 */
	public int $timeout = 600;

	/**
	 * @param array<string, mixed> $request Serialised training request.
	 */
	public function __construct( public readonly array $request ) {
	}

	/**
	 * Execute the training request.
	 *
	 * @param MlService $service Shared ML service.
	 */
	public function handle( MlService $service ): void {
		$service->train( TrainingRequest::fromArray( $this->request ) );
	}
}
