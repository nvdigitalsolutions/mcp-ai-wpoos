<?php
/**
 * Shared helpers for the ML tool surface.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.1.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WP_MCP_AI_ML_Tool_Trait {

	/**
	 * Whether the ML engine and analytics toolkit are available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( PHP_VERSION_ID < 80200 ) {
			return false;
		}

		if ( ! class_exists( 'Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' ) ) {
			return false;
		}

		if ( ! apply_filters( 'wp_mcp_ai_ml_enabled', true ) ) {
			return false;
		}

		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_advanced_analytics_toolkit'] )
			|| ! empty( $settings['enable_analytics_toolkit'] );
	}

	/**
	 * Reason the tool is unavailable.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		if ( PHP_VERSION_ID < 80200 ) {
			return __( 'The ML engine requires PHP 8.2 or newer.', 'mcp-ai-wpoos-pro' );
		}

		if ( ! class_exists( 'Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' ) ) {
			return __( 'The ML engine is not loaded. Install the complete build with lib/core.', 'mcp-ai-wpoos-pro' );
		}

		if ( ! apply_filters( 'wp_mcp_ai_ml_enabled', true ) ) {
			return __( 'The ML engine is disabled by the wp_mcp_ai_ml_enabled filter.', 'mcp-ai-wpoos-pro' );
		}

		return __( 'Advanced Analytics toolkit is not enabled. Please enable it in plugin settings.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Toolkit metadata consumed by the toolkit registry.
	 *
	 * @return array
	 */
	public function get_definition() {
		return array(
			'name'                  => $this->get_name(),
			'description'           => $this->get_description(),
			'toolkit'               => 'data_analytics',
			'pattern_compatibility' => array( 'orchestrator', 'sequential' ),
			'profession_tags'       => array( 'data_scientist', 'machine_learning_engineer', 'analyst' ),
			'risk_level'            => 'standard',
		);
	}

	/**
	 * Capability flags shared by the ML tools.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return $this->base_capability_flags();
	}

	/**
	 * Base flags for tools that need to add their own.
	 *
	 * @return array
	 */
	protected function base_capability_flags() {
		return array(
			'pro'        => true,
			'analytics'  => true,
			'predictive' => true,
			'local-only' => true,
		);
	}

	/**
	 * Service instance.
	 *
	 * @return WP_MCP_AI_ML_Service
	 */
	protected function service() {
		return new WP_MCP_AI_ML_Service();
	}

	/**
	 * Sanitise a row set.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array
	 */
	protected function sanitize_rows( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$clean_row = array();
			foreach ( $row as $key => $value ) {
				$name = sanitize_text_field( (string) $key );
				if ( '' === $name ) {
					continue;
				}

				if ( is_numeric( $value ) ) {
					$clean_row[ $name ] = (float) $value;
				} elseif ( is_string( $value ) ) {
					$clean_row[ $name ] = sanitize_text_field( $value );
				}
			}

			if ( array() !== $clean_row ) {
				$clean[] = $clean_row;
			}
		}

		return $clean;
	}

	/**
	 * Clamp a row set to the safe engine ceiling.
	 *
	 * @param array $rows Rows.
	 * @param int   $limit Maximum.
	 * @return array
	 */
	protected function clamp_rows( array $rows, $limit = 5000 ) {
		return array_slice( $rows, 0, max( 1, (int) $limit ) );
	}

	/**
	 * Sanitise hyperparameters.
	 *
	 * @param mixed $params Raw params.
	 * @return array
	 */
	protected function sanitize_params( $params ) {
		if ( ! is_array( $params ) ) {
			return array();
		}

		$clean = array();
		foreach ( $params as $key => $value ) {
			$name = sanitize_key( (string) $key );
			if ( '' === $name ) {
				continue;
			}

			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$clean[ $name ] = $value;
			} elseif ( is_string( $value ) ) {
				$clean[ $name ] = sanitize_text_field( $value );
			}
		}

		return $clean;
	}
}
