<?php
/**
 * WP-CLI confidence calibration commands for NV oOS Pro.
 *
 * Proposal 198 (WS1): fit and inspect isotonic calibrations that map raw
 * response confidence to empirical correctness. Fitting lives in the
 * framework-agnostic core; this command only performs file I/O, validation
 * and persistence.
 *
 * ## EXAMPLES
 *
 *     # Fit a calibration and write it to a JSON artefact.
 *     $ wp mcp-ai confidence calibrate --provider=openai --model=gpt-tier1 \
 *         --input=cases.json --output=calibration.json
 *
 *     # Fit and persist it for the runtime calibrator.
 *     $ wp mcp-ai confidence calibrate --provider=openai --model=gpt-tier1 \
 *         --input=cases.json --persist --force
 *
 *     # Inspect stored calibrations.
 *     $ wp mcp-ai confidence report --model=gpt-tier1
 *
 * @package WP_MCP_AI_Pro
 * @subpackage CLI
 * @since 3.5.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! defined( 'WP_MCP_AI_PATH' ) ) {
	return;
}

require_once __DIR__ . '/class-wp-mcp-ai-pro-cli-base-command.php';

/**
 * Fit and inspect response-confidence calibrations.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Pro_CLI_Confidence_Command extends WP_MCP_AI_Pro_CLI_Base_Command {

	/**
	 * Metric version stamped on fitted artefacts (Proposal 198, 0.3).
	 *
	 * @var string
	 */
	const METRIC_VERSION = '2026-12-1';

	/**
	 * Fit an isotonic calibration from labelled cases.
	 *
	 * Cases are a JSON array of `{"confidence": 0.0-1.0, "correct": true|false}`.
	 * At least 50 cases are required; a calibration is only meaningful when
	 * the confidence values vary.
	 *
	 * ## OPTIONS
	 *
	 * --input=<file>
	 * : Path to the JSON cases file.
	 *
	 * --provider=<slug>
	 * : Provider slug the calibration is keyed by (e.g. `openai`).
	 *
	 * --model=<id>
	 * : Model id the calibration is keyed by (e.g. `gpt-5.6-terra`).
	 *
	 * [--method=<method>]
	 * : Aggregation method the cases were produced with.
	 * ---
	 * default: min
	 * options:
	 *   - min
	 *   - geometric_mean
	 *   - p10
	 * ---
	 *
	 * [--output=<file>]
	 * : Write the fitted artefact to this JSON file.
	 *
	 * [--persist]
	 * : Store the artefact in the runtime calibration option.
	 *
	 * [--force]
	 * : Replace an existing persisted calibration for the same key.
	 *
	 * [--metric-version=<version>]
	 * : Metric version to stamp on the artefact.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp mcp-ai confidence calibrate --provider=openai --model=gpt-tier1 \
	 *         --input=cases.json --output=calibration.json
	 *
	 *     $ wp mcp-ai confidence calibrate --provider=openai --model=gpt-tier1 \
	 *         --input=cases.json --persist
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function calibrate( $args, $assoc_args ) {
		$input          = isset( $assoc_args['input'] ) ? (string) $assoc_args['input'] : '';
		$provider       = isset( $assoc_args['provider'] ) ? sanitize_key( (string) $assoc_args['provider'] ) : '';
		$model          = isset( $assoc_args['model'] ) ? sanitize_text_field( (string) $assoc_args['model'] ) : '';
		$method         = isset( $assoc_args['method'] ) ? (string) $assoc_args['method'] : \Nvoos\Core\Domain\ValueObject\ResponseConfidence::METHOD_MIN;
		$output         = isset( $assoc_args['output'] ) ? (string) $assoc_args['output'] : '';
		$metric_version = isset( $assoc_args['metric-version'] ) ? sanitize_text_field( (string) $assoc_args['metric-version'] ) : self::METRIC_VERSION;
		$persist        = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'persist', false );
		$force          = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		if ( '' === $input ) {
			WP_CLI::error( __( 'Provide --input=<file>.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( '' === $provider || '' === $model ) {
			WP_CLI::error( __( 'Provide both --provider=<slug> and --model=<id>.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! in_array( $method, \Nvoos\Core\Domain\ValueObject\ResponseConfidence::METHODS, true ) ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s: comma-separated list of methods */
					__( 'Unknown --method. Use one of: %s.', 'mcp-ai-wpoos-pro' ),
					implode( ', ', \Nvoos\Core\Domain\ValueObject\ResponseConfidence::METHODS )
				)
			);
		}

		if ( '' === $output && ! $persist ) {
			WP_CLI::error( __( 'Nothing to do: pass --output=<file> and/or --persist.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! is_readable( $input ) ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s: input file path */
					__( 'Cannot read --input file: %s', 'mcp-ai-wpoos-pro' ),
					$input
				)
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local calibration input file.
		$raw = file_get_contents( $input );

		if ( false === $raw ) {
			WP_CLI::error( __( 'Failed to read the --input file.', 'mcp-ai-wpoos-pro' ) );
		}

		$data = json_decode( $raw, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s: JSON parser error */
					__( 'Invalid JSON in --input: %s', 'mcp-ai-wpoos-pro' ),
					json_last_error_msg()
				)
			);
		}

		if ( ! is_array( $data ) || ! array_is_list( $data ) ) {
			WP_CLI::error( __( 'The --input file must contain a JSON array of cases.', 'mcp-ai-wpoos-pro' ) );
		}

		$cases = array();

		foreach ( $data as $index => $case ) {
			if ( ! is_array( $case ) || ! isset( $case['confidence'] ) || ! is_numeric( $case['confidence'] ) ) {
				WP_CLI::error(
					sprintf(
						/* translators: %d: 1-based case number */
						__( 'Case %d is malformed: expected a numeric "confidence".', 'mcp-ai-wpoos-pro' ),
						$index + 1
					)
				);
			}

			$confidence = (float) $case['confidence'];

			if ( $confidence < 0.0 || $confidence > 1.0 ) {
				WP_CLI::error(
					sprintf(
						/* translators: 1: case number, 2: confidence value */
						__( 'Case %1$d has confidence %2$s outside 0..1.', 'mcp-ai-wpoos-pro' ),
						$index + 1,
						(string) $confidence
					)
				);
			}

			$cases[] = array(
				'confidence' => $confidence,
				'correct'    => isset( $case['correct'] ) && ! empty( $case['correct'] ),
			);
		}

		$fitter = new \Nvoos\Core\Application\Provider\Confidence\Calibration\IsotonicFitter();
		$points = $fitter->fit( $cases );

		if ( count( $points ) < 2 ) {
			WP_CLI::error(
				__( 'Confidence values do not vary enough to fit a calibration. Collect cases across a wider confidence range.', 'mcp-ai-wpoos-pro' )
			);
		}

		$metrics = new \Nvoos\Core\Application\Provider\Confidence\Calibration\CalibrationMetrics();

		try {
			$record = \Nvoos\Core\Domain\ValueObject\ConfidenceCalibration::fromArray(
				array(
					'provider'       => $provider,
					'model'          => $model,
					'method'         => $method,
					'sample_size'    => count( $cases ),
					'points'         => $points,
					'ece'            => $metrics->ece( $cases ),
					'brier'          => $metrics->brier( $cases ),
					'fitted_at'      => gmdate( 'c' ),
					'metric_version' => $metric_version,
				)
			);
		} catch ( \InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}

		if ( '' !== $output ) {
			$json = wp_json_encode( $record->toArray(), JSON_PRETTY_PRINT );

			if ( false === $json ) {
				WP_CLI::error( __( 'Failed to encode the calibration.', 'mcp-ai-wpoos-pro' ) );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Explicit user-supplied output path.
			$written = file_put_contents( $output, $json . "\n" );

			if ( false === $written ) {
				WP_CLI::error(
					sprintf(
						/* translators: %s: output file path */
						__( 'Failed to write --output file: %s', 'mcp-ai-wpoos-pro' ),
						$output
					)
				);
			}
		}

		if ( $persist ) {
			require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-confidence-calibration-store.php';

			$store = new \WP_MCP_AI_Confidence_Calibration_Store();

			if ( ! $force && null !== $store->find( $provider, $model, $method ) ) {
				WP_CLI::error(
					__( 'A calibration already exists for this provider/model/method. Pass --force to replace it.', 'mcp-ai-wpoos-pro' )
				);
			}

			if ( ! $store->save( $record ) ) {
				WP_CLI::error( __( 'Failed to persist the calibration.', 'mcp-ai-wpoos-pro' ) );
			}
		}

		$this->render_envelope(
			array(
				'id'          => $record->id(),
				'provider'    => $record->provider(),
				'model'       => $record->model(),
				'method'      => $record->method(),
				'sample_size' => $record->sampleSize(),
				'points'      => count( $record->points() ),
				'ece'         => round( $record->ece(), 4 ),
				'brier'       => round( $record->brier(), 4 ),
			),
			'table'
		);

		WP_CLI::success(
			sprintf(
				/* translators: 1: point count, 2: case count, 3: provider, 4: model, 5: method */
				__( 'Fitted %1$d points from %2$d cases for %3$s/%4$s (%5$s).', 'mcp-ai-wpoos-pro' ),
				count( $record->points() ),
				$record->sampleSize(),
				$record->provider(),
				$record->model(),
				$record->method()
			)
		);
	}

	/**
	 * List stored calibrations.
	 *
	 * ## OPTIONS
	 *
	 * [--model=<id>]
	 * : Only show calibrations for this model.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 *   - csv
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp mcp-ai confidence report
	 *     $ wp mcp-ai confidence report --model=gpt-tier1 --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function report( $args, $assoc_args ) {
		require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-confidence-calibration-store.php';

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		$model  = isset( $assoc_args['model'] ) ? sanitize_text_field( (string) $assoc_args['model'] ) : '';
		$store  = new \WP_MCP_AI_Confidence_Calibration_Store();
		$rows   = array();

		foreach ( $store->all() as $record ) {
			if ( '' !== $model && $record->model() !== $model ) {
				continue;
			}

			$rows[] = array(
				'id'          => $record->id(),
				'provider'    => $record->provider(),
				'model'       => $record->model(),
				'method'      => $record->method(),
				'sample_size' => $record->sampleSize(),
				'ece'         => round( $record->ece(), 4 ),
				'brier'       => round( $record->brier(), 4 ),
				'fitted_at'   => $record->fittedAt(),
			);
		}

		if ( array() === $rows ) {
			WP_CLI::warning( __( 'No valid calibrations are stored.', 'mcp-ai-wpoos-pro' ) );
			return;
		}

		\WP_CLI\Utils\format_items(
			$format,
			$rows,
			array( 'id', 'provider', 'model', 'method', 'sample_size', 'ece', 'brier', 'fitted_at' )
		);
	}
}

if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_command( 'mcp-ai confidence', 'WP_MCP_AI_Pro_CLI_Confidence_Command' );
}
