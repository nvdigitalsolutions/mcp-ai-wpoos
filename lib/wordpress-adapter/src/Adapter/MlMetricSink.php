<?php

/**
 * WordPress adapter: ML metric sink.
 *
 * Routes `MlService` metric samples into the existing measurement event store
 * so ML training/prediction telemetry is queryable alongside the rest of the
 * platform metrics. Writes are low-frequency (one row per train/predict call)
 * and use the store's batched insert path.
 *
 * @package Nvoos\WordPress
 * @since   3.1.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Nvoos\WordPress\Adapter;

use Nvoos\Core\Domain\Contract\MetricSinkInterface;

class MlMetricSink implements MetricSinkInterface
{
	public function record(string $metric_id, float $value, array $context = array()): void
	{
		if (! \class_exists('WP_MCP_AI_Metric_Event_Store')) {
			return;
		}

		$store = \WP_MCP_AI_Metric_Event_Store::get_instance();
		if (! $store instanceof \WP_MCP_AI_Metric_Event_Store) {
			return;
		}

		$type    = 'gauge';
		$privacy = 'internal';
		if (\class_exists('WP_MCP_AI_Measurement_Registry')) {
			$type    = \WP_MCP_AI_Measurement_Registry::TYPE_GAUGE;
			$privacy = \WP_MCP_AI_Measurement_Registry::PRIVACY_INTERNAL;
		}

		$store->insert_batch(
			array(
				array(
					'id'        => $metric_id,
					'value'     => $value,
					'type'      => $type,
					'unit'      => '',
					'privacy'   => $privacy,
					'timestamp' => \time(),
					'context'   => $context,
				),
			)
		);
	}
}
