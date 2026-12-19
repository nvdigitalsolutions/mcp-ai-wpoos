<?php
/**
 * Robotics Training — JSON Run Parser.
 *
 * Accepts `{ columns: [...], rows: [...] }` or `{ channels: {...} }`.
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
 * Parses JSON telemetry exports.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Run_Parser_JSON implements WP_MCP_AI_Robotics_Training_Run_Parser {

	/**
	 * Output format label.
	 *
	 * @var string
	 */
	private $format;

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
	 * @param string $format   Output format label.
	 * @param int    $max_rows Maximum row count.
	 */
	public function __construct( $format = 'generic_json', $max_rows = 50000 ) {
		$this->format   = (string) $format;
		$this->max_rows = max( 100, absint( $max_rows ) );
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array|string $payload Raw JSON text or decoded array.
	 * @return array|WP_Error
	 */
	public function parse( $payload ) {
		if ( is_string( $payload ) ) {
			if ( strlen( $payload ) > self::MAX_BYTES ) {
				return new WP_Error(
					'robotics_run_too_large',
					__( 'The run payload exceeds the 1 MB limit.', 'mcp-ai-wpoos-pro' )
				);
			}
			$decoded = json_decode( $payload, true );
			if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
				return new WP_Error(
					'robotics_invalid_run_data',
					__( 'The JSON run payload could not be decoded.', 'mcp-ai-wpoos-pro' )
				);
			}
			$payload = $decoded;
		}

		if ( ! is_array( $payload ) ) {
			return new WP_Error(
				'robotics_unsupported_format',
				__( 'The JSON run payload must be an object.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( isset( $payload['columns'] ) && isset( $payload['rows'] ) ) {
			return $this->parse_columns_rows( $payload['columns'], $payload['rows'] );
		}

		if ( isset( $payload['channels'] ) ) {
			return $this->parse_channels( $payload['channels'] );
		}

		return new WP_Error(
			'robotics_unsupported_format',
			__( 'Unsupported JSON run shape: expected columns/rows or channels.', 'mcp-ai-wpoos-pro' )
		);
	}

	/**
	 * Parse a `columns` / `rows` table shape.
	 *
	 * @param mixed $columns Column headers.
	 * @param mixed $rows    Row arrays.
	 * @return array|WP_Error
	 */
	private function parse_columns_rows( $columns, $rows ) {
		if ( ! is_array( $columns ) || ! is_array( $rows ) || empty( $columns ) ) {
			return new WP_Error(
				'robotics_unsupported_format',
				__( 'The columns/rows shape is invalid.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( count( $rows ) > $this->max_rows ) {
			return new WP_Error(
				'robotics_run_too_large',
				/* translators: %d: row limit */
				sprintf( __( 'The run has more than %d rows.', 'mcp-ai-wpoos-pro' ), $this->max_rows )
			);
		}

		$headers = array_map(
			static function ( $header ) {
				return trim( (string) $header );
			},
			$columns
		);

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

		$channels  = array();
		$index_map = array();
		foreach ( $headers as $index => $header ) {
			if ( $index === $ts_index || '' === $header ) {
				continue;
			}
			$explicit = '';
			$base     = $header;
			if ( preg_match( '/^(.*?)\s*\(([^)]+)\)\s*$/', $header, $matches ) ) {
				$base     = trim( $matches[1] );
				$explicit = trim( $matches[2] );
			}
			$channels[ $header ] = array(
				'unit'         => WP_MCP_AI_Robotics_Training_Run_Metrics::infer_unit( $base, $explicit ),
				'values'       => array(),
				'timestamps_s' => array(),
			);
			$index_map[ $index ] = $header;
		}

		if ( empty( $channels ) ) {
			return new WP_Error(
				'robotics_invalid_run_data',
				__( 'The JSON run payload has no data channels.', 'mcp-ai-wpoos-pro' )
			);
		}

		$non_numeric = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				++$non_numeric;
				continue;
			}

			$ts_value = null;
			if ( null !== $ts_index ) {
				$raw_ts = isset( $row[ $ts_index ] ) ? $row[ $ts_index ] : null;
				if ( ! is_numeric( $raw_ts ) || ! is_finite( (float) $raw_ts ) ) {
					++$non_numeric;
					continue;
				}
				$ts_value = (float) $raw_ts / $ts_divisor;
			}

			foreach ( $index_map as $index => $name ) {
				$raw = isset( $row[ $index ] ) ? $row[ $index ] : null;
				if ( ! is_numeric( $raw ) ) {
					++$non_numeric;
					continue;
				}
				$value = (float) $raw;
				if ( ! is_finite( $value ) ) {
					++$non_numeric;
					continue;
				}
				$channels[ $name ]['values'][] = $value;
				if ( null !== $ts_value ) {
					$channels[ $name ]['timestamps_s'][] = $ts_value;
				}
			}
		}

		$warnings = array();
		if ( $non_numeric > 0 ) {
			$warnings[] = 'non_numeric_samples: ' . $non_numeric;
		}

		return array(
			'format'   => $this->format,
			'channels' => $channels,
			'warnings' => $warnings,
		);
	}

	/**
	 * Parse a `channels` map shape.
	 *
	 * @param mixed $raw_channels Channel definitions.
	 * @return array|WP_Error
	 */
	private function parse_channels( $raw_channels ) {
		if ( ! is_array( $raw_channels ) || empty( $raw_channels ) ) {
			return new WP_Error(
				'robotics_unsupported_format',
				__( 'The channels shape is invalid.', 'mcp-ai-wpoos-pro' )
			);
		}

		$channels    = array();
		$warnings    = array();
		$skipped     = 0;
		$row_warning = 0;

		foreach ( $raw_channels as $name => $spec ) {
			$name = trim( (string) $name );
			if ( '' === $name ) {
				continue;
			}

			$values     = array();
			$timestamps = array();
			$explicit   = '';

			if ( is_array( $spec ) && array_keys( $spec ) === range( 0, count( $spec ) - 1 ) ) {
				$raw_values = $spec;
			} elseif ( is_array( $spec ) && isset( $spec['values'] ) && is_array( $spec['values'] ) ) {
				$raw_values = $spec['values'];
				$explicit   = isset( $spec['unit'] ) ? (string) $spec['unit'] : '';
				if ( isset( $spec['timestamps_s'] ) && is_array( $spec['timestamps_s'] ) ) {
					$timestamps = $spec['timestamps_s'];
				} elseif ( isset( $spec['timestamps'] ) && is_array( $spec['timestamps'] ) ) {
					$timestamps = $spec['timestamps'];
				}
			} else {
				return new WP_Error(
					'robotics_unsupported_format',
					/* translators: %s: channel name */
					sprintf( __( 'Channel "%s" has an unsupported shape.', 'mcp-ai-wpoos-pro' ), $name )
				);
			}

			if ( count( $raw_values ) > $this->max_rows ) {
				return new WP_Error(
					'robotics_run_too_large',
					/* translators: %d: row limit */
					sprintf( __( 'The run has more than %d rows.', 'mcp-ai-wpoos-pro' ), $this->max_rows )
				);
			}

			foreach ( $raw_values as $raw ) {
				if ( ! is_numeric( $raw ) || ! is_finite( (float) $raw ) ) {
					++$skipped;
					continue;
				}
				$values[] = (float) $raw;
			}

			$clean_ts = array();
			foreach ( $timestamps as $stamp ) {
				if ( is_numeric( $stamp ) && is_finite( (float) $stamp ) ) {
					$clean_ts[] = (float) $stamp;
				}
			}
			if ( count( $clean_ts ) !== count( $values ) ) {
				if ( ! empty( $clean_ts ) ) {
					++$row_warning;
				}
				$clean_ts = array();
			}

			$channels[ $name ] = array(
				'unit'         => WP_MCP_AI_Robotics_Training_Run_Metrics::infer_unit( $name, $explicit ),
				'values'       => $values,
				'timestamps_s' => $clean_ts,
			);
		}

		if ( empty( $channels ) ) {
			return new WP_Error(
				'robotics_invalid_run_data',
				__( 'The JSON run payload has no usable channels.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( $skipped > 0 ) {
			$warnings[] = 'non_numeric_samples: ' . $skipped;
		}
		if ( $row_warning > 0 ) {
			$warnings[] = 'timestamp_length_mismatch: ' . $row_warning;
		}

		return array(
			'format'   => $this->format,
			'channels' => $channels,
			'warnings' => $warnings,
		);
	}
}
