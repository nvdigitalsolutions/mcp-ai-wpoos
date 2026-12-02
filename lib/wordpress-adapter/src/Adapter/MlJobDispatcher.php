<?php

/**
 * WordPress adapter: async ML training job handler.
 *
 * Listens for the core `nvoos.ml.train` queue handler, rebuilds a
 * `TrainingRequest`, runs the shared service, and records the outcome in the
 * platform job store so `ml_job_status` can report it.
 *
 * @package Nvoos\WordPress
 * @since   3.1.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Nvoos\WordPress\Adapter;

use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Throwable;

class MlJobDispatcher
{
	public const HOOK = MlService::TRAIN_HANDLER;

	private MlService $service;

	public function __construct(MlService $service)
	{
		$this->service = $service;
	}

	/**
	 * Bind the handler to the queue hook.
	 */
	public function register(): void
	{
		\add_action(self::HOOK, array($this, 'handle'), 10, 2);
	}

	/**
	 * Execute a queued training request.
	 *
	 * Action Scheduler passes the wrapped request and the synthetic job id as
	 * positional arguments; the WP-Cron fallback passes the merged map as a
	 * single argument, so both shapes are accepted.
	 *
	 * @param mixed  $request Wrapped request or merged payload map.
	 * @param string $job_id  Synthetic job id assigned by the queue client.
	 */
	public function handle(mixed $request = array(), string $job_id = ''): void
	{
		$payload = is_array($request) ? $request : array();

		if (isset($payload['request']) && is_array($payload['request'])) {
			$payload = $payload['request'];
		}

		if ($job_id === '' && isset($request['_job_id'])) {
			$job_id = (string) $request['_job_id'];
		}

		if ($payload === array()) {
			$this->finish($job_id, null, 'Empty ML training payload.');

			return;
		}

		if ($job_id !== '' && \class_exists('WP_MCP_AI_Job_Store')) {
			\WP_MCP_AI_Job_Store::update_status($job_id, 'running');
		}

		try {
			$training = TrainingRequest::fromArray($payload);
			$result   = $this->service->train($training);

			$this->finish(
				$job_id,
				array(
					'model_id' => $result->model->id(),
					'metrics'  => $result->metrics,
					'warnings' => $result->warnings,
					'eval'     => $result->evaluation?->toArray(),
				)
			);
		} catch (Throwable $exception) {
			$this->finish($job_id, null, $exception->getMessage());
			throw $exception;
		}
	}

	/**
	 * @param array<string,mixed>|null $result Job result payload.
	 */
	private function finish(string $job_id, ?array $result, string $error = ''): void
	{
		if ($job_id === '' || ! \class_exists('WP_MCP_AI_Job_Store')) {
			return;
		}

		\WP_MCP_AI_Job_Store::complete($job_id, $result, '' !== $error ? $error : null);
	}
}
