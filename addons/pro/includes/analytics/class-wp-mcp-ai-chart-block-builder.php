<?php
/**
 * Chart block builder.
 *
 * Converts Pro analytics report data (or Chart.js config) into the
 * `nvoos-chart` v2 Portable Text block the velocity storefront renders
 * (Proposal 181 §6 item 5, Proposal 186 W6). The block schema lives in
 * `examples/nvoos-astro-velocity/src/lib/content/portable-text.ts`; the caps
 * here mirror that schema so a report can never emit a block the CMS rejects.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.7.0
 * @author  NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build chart Portable Text blocks from report data.
 *
 * @since 1.7.0
 */
class WP_MCP_AI_Chart_Block_Builder {

	/**
	 * Mirrors chartSchema: 40 labels.
	 */
	const MAX_LABELS = 40;

	/**
	 * Mirrors chartSchema: 12 series.
	 */
	const MAX_SERIES = 12;

	/**
	 * Mirrors chartSchema: 120 points per series.
	 */
	const MAX_POINTS = 120;

	/**
	 * Mirrors chartSchema: 60-character labels and series names.
	 */
	const MAX_TEXT = 60;

	/**
	 * Chart.js type to Portable Text type. A null value is unsupported.
	 *
	 * Chart.js `bar` is a VERTICAL bar, which is `column` in the block schema;
	 * the block schema's `bar` is horizontal.
	 *
	 * @var array<string, string|null>
	 */
	const TYPE_MAP = array(
		'bar'        => 'column',
		'column'     => 'column',
		'line'       => 'line',
		'area'       => 'area',
		'pie'        => 'pie',
		'doughnut'   => 'donut',
		'donut'      => 'donut',
		'sparkline'  => 'sparkline',
		'histogram'  => 'histogram',
		'lollipop'   => 'lollipop',
		'waterfall'  => 'waterfall',
		'bullet'     => 'bullet',
		'heatmap'    => 'heatmap',
		'waffle'     => 'waffle',
		'dial'       => 'dial',
		'radar'      => null,
		'polarArea'  => null,
		'bubble'     => null,
		'scatter'    => null,
	);

	/**
	 * Build the blocks array for a report tool result.
	 *
	 * @param array $report_data Metric key => value or array( 'value' => … ).
	 * @param array $args        Optional `title`, `series`, `unit`, `key`.
	 * @return array<int, array<string, mixed>> Zero or one chart block.
	 */
	public static function blocks( array $report_data, array $args = array() ) {
		$block = self::from_report_data( $report_data, $args );

		return null === $block ? array() : array( $block );
	}

	/**
	 * Build one chart block from report data.
	 *
	 * @param array $report_data Metric key => value or array( 'value' => … ).
	 * @param array $args        Optional `title`, `series`, `unit`, `key`.
	 * @return array<string, mixed>|null
	 */
	public static function from_report_data( array $report_data, array $args = array() ) {
		$labels = array();
		$values = array();

		foreach ( $report_data as $metric => $entry ) {
			if ( is_array( $entry ) ) {
				if ( ! array_key_exists( 'value', $entry ) ) {
					continue;
				}
				$value = $entry['value'];
			} else {
				$value = $entry;
			}
			if ( ! is_numeric( $value ) ) {
				continue;
			}

			$labels[] = self::label( (string) $metric );
			$values[] = (float) $value;

			if ( count( $labels ) >= self::MAX_LABELS ) {
				break;
			}
		}

		if ( empty( $values ) ) {
			return null;
		}

		$name = isset( $args['series'] ) ? (string) $args['series'] : __( 'Value', 'mcp-ai-wpoos-pro' );

		return self::block(
			'column',
			$labels,
			array(
				array(
					'name'   => $name,
					'values' => $values,
				),
			),
			$args
		);
	}

	/**
	 * Build one chart block from a Chart.js configuration.
	 *
	 * @param array $chart Chart.js config (`type`, `data.labels`, `data.datasets`).
	 * @param array $args  Optional `title`, `unit`, `key`.
	 * @return array<string, mixed>|null
	 */
	public static function from_chartjs( array $chart, array $args = array() ) {
		$raw_type = isset( $chart['type'] ) ? (string) $chart['type'] : 'bar';
		$type     = self::TYPE_MAP[ $raw_type ] ?? null;

		if ( empty( $type ) ) {
			return null;
		}

		$raw_labels = isset( $chart['data']['labels'] ) && is_array( $chart['data']['labels'] )
			? $chart['data']['labels']
			: array();
		$labels     = array();
		foreach ( $raw_labels as $label ) {
			if ( is_scalar( $label ) ) {
				$labels[] = (string) $label;
			}
			if ( count( $labels ) >= self::MAX_LABELS ) {
				break;
			}
		}

		$raw_datasets = isset( $chart['data']['datasets'] ) && is_array( $chart['data']['datasets'] )
			? $chart['data']['datasets']
			: array();

		$series = array();
		foreach ( $raw_datasets as $dataset ) {
			if ( ! is_array( $dataset ) || empty( $dataset['data'] ) || ! is_array( $dataset['data'] ) ) {
				continue;
			}

			$values = array();
			foreach ( $dataset['data'] as $value ) {
				if ( is_numeric( $value ) ) {
					$values[] = (float) $value;
				}
				if ( count( $values ) >= self::MAX_POINTS ) {
					break;
				}
			}
			if ( empty( $values ) ) {
				continue;
			}

			$series[] = array(
				'name'   => isset( $dataset['label'] ) ? (string) $dataset['label'] : sprintf( 'Series %d', count( $series ) + 1 ),
				'values' => $values,
			);

			if ( count( $series ) >= self::MAX_SERIES ) {
				break;
			}
		}

		if ( empty( $series ) ) {
			return null;
		}

		if ( empty( $labels ) ) {
			$longest = 0;
			foreach ( $series as $entry ) {
				$longest = max( $longest, count( $entry['values'] ) );
			}
			$longest = min( $longest, self::MAX_LABELS );
			for ( $index = 0; $index < $longest; $index++ ) {
				/* translators: %d: 1-based item position. */
				$labels[] = sprintf( __( 'Item %d', 'mcp-ai-wpoos-pro' ), $index + 1 );
			}
		}

		return self::block( $type, $labels, $series, $args );
	}

	/**
	 * Assemble the block, enforcing the schema caps.
	 *
	 * @param string $type   Block chart type.
	 * @param array  $labels Labels.
	 * @param array  $series Series entries.
	 * @param array  $args   Optional `title`, `unit`, `key`.
	 * @return array<string, mixed>
	 */
	private static function block( $type, array $labels, array $series, array $args ) {
		$labels = array_slice( $labels, 0, self::MAX_LABELS );
		$count  = count( $labels );

		$clean_series = array();
		foreach ( array_slice( $series, 0, self::MAX_SERIES ) as $entry ) {
			$clean_series[] = array(
				'name'   => self::text( $entry['name'] ),
				'values' => array_slice( $entry['values'], 0, $count ),
			);
		}

		$block = array(
			'_type'  => 'chart',
			'type'   => $type,
			'labels' => array_map( array( __CLASS__, 'text' ), $labels ),
			'series' => $clean_series,
			'table'  => true,
		);

		if ( ! empty( $args['title'] ) ) {
			$block['title'] = self::text( $args['title'] );
		}
		if ( ! empty( $args['unit'] ) ) {
			$block['unit'] = self::text( $args['unit'] );
		}
		if ( ! empty( $args['key'] ) ) {
			$block['_key'] = sanitize_key( (string) $args['key'] );
		}

		return $block;
	}

	/**
	 * Sanitize and bound a human string (schema: 60 chars).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function text( $value ) {
		$clean = sanitize_text_field( (string) $value );

		return mb_substr( $clean, 0, self::MAX_TEXT );
	}

	/**
	 * Humanize a metric key: `total_revenue` -> `Total Revenue`.
	 *
	 * @param string $key Metric key.
	 * @return string
	 */
	private static function label( $key ) {
		$words = str_replace( array( '_', '-' ), ' ', sanitize_key( $key ) );

		return ucwords( $words );
	}
}
