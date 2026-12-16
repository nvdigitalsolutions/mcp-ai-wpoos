<?php
/**
 * Robotics Training — AdvantageScope CSV Run Parser.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-parser.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-metrics.php';

/**
 * Parses AdvantageScope-style wide CSV exports.
 *
 * First row = headers, delimiter auto-detected among comma, semicolon and
 * tab, UTF-8 only, timestamps normalised to seconds. Non-numeric cells are
 * skipped with a `non_numeric_samples` warning. Raw rows are never stored.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Run_Parser_CSV implements WP_MCP_AI_Robotics_Training_Run_Parser {

	/**
	 * Maximum data rows.
	 *
	 * @var int
	 */
	private $max_rows;

	/**
	 * Maximum payload bytes (1 MB).
	 *
	 * @var int
	 */
	const MAX_BYTES = 1048576;

	/**
	 * Constructor.
	 *
	 * @param int $max_rows Maximum number of data rows.
	 */
	public function __construct( $max_rows = 50000 ) {
		$this->max_rows = max( 100, absint( $max_rows ) );
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array|string $payload Raw CSV text.
	 * @return array|WP_Error
	 */
	public function parse( $payload ) {
		if ( ! is_string( $payload ) ) {
			return new WP_Error(
				'robotics_invalid_run_data',
				__( 'CSV run data must be supplied as text.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( strlen( $payload ) > self::MAX_BYTES ) {
			return new WP_Error(
				'robotics_run_too_large',
				__( 'The run payload exceeds the 1 MB limit.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$checked = wp_check_invalid_utf8( $payload, true );
			if ( '' === $checked && '' !== trim( $payload ) ) {
				return new WP_Error(
					'robotics_invalid_run_data',
					__( 'The CSV payload is not valid UTF-8.', 'mcp-ai-wpoos-pro' )
				);
			}
			$payload = $checked;
		}

		// Strip UTF-8 BOM and normalise line endings.
		$payload = preg_replace( '/^\xEF\xBB\xBF/', '', $payload );
		$payload = str_replace( array( "\r\n", "\r" ), "\n", (string) $payload );
		$payload = trim( (string) $payload );

		if ( '' === $payload ) {
			return new WP_Error(
				'robotics_invalid_run_data',
				__( 'The CSV payload is empty.', 'mcp-ai-wpoos-pro' )
			);
		}

		$lines = explode( "\n", $payload );
		if ( count( $lines ) < 2 ) {
			return new WP_Error(
				'robotics_invalid_run_data',
				__( 'The CSV payload must include a header row and at least one data row.', 'mcp-ai-wpoos-pro' )
			);
		}

		$header_line = array_shift( $lines );
		$delimiter   = $this->detect_delimiter( $header_line );
		$headers     = str_getcsv( $header_line, $delimiter, '"', '\\' );
		$headers     = array_map(
			static function ( $header ) {
				return trim( (string) $header );
			},
			$headers
		);

		if ( empty( $headers ) || '' === $headers[0] ) {
			return new WP_Error(
				'robotics_invalid_run_data',
				__( 'The CSV header row is empty.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Locate the timestamp column.
		$ts_index   = null;
		$ts_divisor = 1.0;
		foreach ( $headers as $index => $header ) {
			if ( preg_match( '/^(timestamp|time)(?:\s*\(([^)]+)\))?$/i', $header, $matches ) ) {
				$ts_index = $index;
				$unit     = isset( $matches[2] ) ? strtolower( trim( $matches[2] ) ) : 's';
				if ( in_array( $unit, array( 'ms', 'milliseconds', 'millis' ), true ) ) {
					$ts_divisor = 1000.0;
				}
				break;
			}
		}

		// Prepare channel slots for every non-timestamp header.
		$channel_map = array();
		foreach ( $headers as $index => $header ) {
			if ( $index === $ts_index || '' === $header ) {
				continue;
			}
			$name   = $header;
			$suffix = 2;
			while ( isset( $channel_map[ $name ] ) ) {
				$name = $header . ' (' . $suffix . ')';
				++$suffix;
			}
			$explicit = '';
			$base     = $header;
			if ( preg_match( '/^(.*?)\s*\(([^)]+)\)\s*$/', $header, $matches ) ) {
				$base     = trim( $matches[1] );
				$explicit = trim( $matches[2] );
			}
			$channel_map[ $name ] = array(
				'header' => $base,
				'unit'   => WP_MCP_AI_Robotics_Training_Run_Metrics::infer_unit( $base, $explicit ),
				'values' => array(),
				'ts'     => array(),
			);
		}

		if ( empty( $channel_map ) ) {
			return new WP_Error(
				'robotics_invalid_run_data',
				__( 'The CSV payload has no data channels.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Map channel names to their column indexes once.
		$layer_positions = array();
		foreach ( $headers as $index => $header ) {
			if ( $index === $ts_index || '' === $header ) {
				continue;
			}
			$layer_positions[] = $index;
		}
		$channel_names = array_keys( $channel_map );

		$non_numeric = 0;
		$row_count   = 0;

		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			++$row_count;
			if ( $row_count > $this->max_rows ) {
				return new WP_Error(
					'robotics_run_too_large',
					/* translators: %d: row limit */
					sprintf( __( 'The run has more than %d rows.', 'mcp-ai-wpoos-pro' ), $this->max_rows )
				);
			}

			$cells = str_getcsv( $line, $delimiter, '"', '\\' );
			if ( count( $cells ) < count( $headers ) ) {
				$cells = array_pad( $cells, count( $headers ), '' );
			}

			$ts_value = null;
			if ( null !== $ts_index ) {
				$raw_ts = isset( $cells[ $ts_index ] ) ? trim( (string) $cells[ $ts_index ] ) : '';
				if ( '' === $raw_ts || ! is_numeric( $raw_ts ) ) {
					++$non_numeric;
					continue;
				}
				$ts_value = (float) $raw_ts / $ts_divisor;
			}

			foreach ( $channel_names as $slot => $name ) {
				$cell_index = isset( $layer_positions[ $slot ] ) ? $layer_positions[ $slot ] : null;
				if ( null === $cell_index ) {
					continue;
				}

				$raw = isset( $cells[ $cell_index ] ) ? trim( (string) $cells[ $cell_index ] ) : '';
				if ( '' === $raw || ! is_numeric( $raw ) ) {
					++$non_numeric;
					continue;
				}

				$value = (float) $raw;
				if ( ! is_finite( $value ) ) {
					++$non_numeric;
					continue;
				}

				$channel_map[ $name ]['values'][] = $value;
				if ( null !== $ts_value ) {
					$channel_map[ $name ]['ts'][] = $ts_value;
				}
			}
		}

		$channels = array();
		foreach ( $channel_map as $name => $channel ) {
			$channels[ $name ] = array(
				'unit'         => $channel['unit'],
				'values'       => $channel['values'],
				'timestamps_s' => $channel['ts'],
			);
		}

		$warnings = array();
		if ( $non_numeric > 0 ) {
			$warnings[] = 'non_numeric_samples: ' . $non_numeric;
		}

		return array(
			'format'   => 'advantagescope_csv',
			'channels' => $channels,
			'warnings' => $warnings,
		);
	}

	/**
	 * Detect the delimiter from the header line.
	 *
	 * @param string $line Header line.
	 * @return string
	 */
	private function detect_delimiter( $line ) {
		$counts = array(
			','  => substr_count( $line, ',' ),
			';'  => substr_count( $line, ';' ),
			"\t" => substr_count( $line, "\t" ),
		);

		arsort( $counts );
		$first = key( $counts );

		return $counts[ $first ] > 0 ? $first : ',';
	}
}
