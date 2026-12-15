<?php
/**
 * Read-only ML model management screen.
 *
 * Lists stored models with their algorithm, version, metrics, and aliases.
 * The screen never trains, promotes, or deletes; those stay in the tools.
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

if ( ! class_exists( 'WP_MCP_AI_ML_Service' ) ) {
	require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-service.php';
}

/**
 * ML models admin page.
 */
class WP_MCP_AI_ML_Models_Page {

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'nvoos-ml-models';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ), 30 );
	}

	/**
	 * Register the submenu page.
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page(
			'nvoos-pro-dashboard',
			__( 'ML Models', 'mcp-ai-wpoos-pro' ),
			__( 'ML Models', 'mcp-ai-wpoos-pro' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the model list.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view ML models.', 'mcp-ai-wpoos-pro' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter; no state change.
		$algorithm = isset( $_GET['algorithm'] ) ? sanitize_key( wp_unslash( (string) $_GET['algorithm'] ) ) : '';
		$service   = new WP_MCP_AI_ML_Service();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'ML Models', 'mcp-ai-wpoos-pro' ) . '</h1>';

		if ( ! $service->is_available() ) {
			echo '<div class="notice notice-warning"><p>' .
				esc_html__( 'The ML service is unavailable. Enable the Advanced Analytics toolkit and PHP 8.2+, and ensure nvoos/core is loaded.', 'mcp-ai-wpoos-pro' ) .
				'</p></div></div>';

			return;
		}

		$this->render_filter( $algorithm );

		$models  = $service->list_models( $algorithm, 100 );
		$aliases = $service->aliases();

		if ( array() === $models ) {
			echo '<p>' . esc_html__( 'No models have been trained yet.', 'mcp-ai-wpoos-pro' ) . '</p></div>';

			return;
		}

		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		foreach ( array( 'ID', 'Algorithm', 'Version', 'Created', 'Seed', 'Metrics', 'Trust signals', 'Aliases' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $models as $model ) {
			$model_id = (string) ( $model['id'] ?? '' );
			$assigned = array();
			foreach ( $aliases as $alias => $alias_id ) {
				if ( (string) $alias_id === $model_id ) {
					$assigned[] = (string) $alias;
				}
			}

			echo '<tr>';
			echo '<td><code>' . esc_html( $model_id ) . '</code></td>';
			echo '<td>' . esc_html( (string) ( $model['algorithm'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $model['version'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $model['created_at'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( (string) ( $model['seed'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( $this->format_metrics( $model['metrics'] ?? array() ) ) . '</td>';
			$signals = $this->trust_signals( $model );
			echo '<td>' . ( array() === $signals ? esc_html( '—' ) : wp_kses_post( implode( '<br />', array_map( 'esc_html', $signals ) ) ) ) . '</td>';
			echo '<td>' . esc_html( array() === $assigned ? '—' : implode( ', ', $assigned ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';
	}

	/**
	 * Render the algorithm filter.
	 *
	 * @param string $selected Selected algorithm.
	 * @return void
	 */
	private function render_filter( $selected ) {
		$algorithms = array(
			'linear_regression',
			'logistic_regression',
			'decision_tree',
			'random_forest',
			'k_nearest_neighbors',
			'support_vector_machine',
			'k_means',
			'naive_bayes',
		);

		echo '<form method="get" style="margin:12px 0;">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE_SLUG ) . '" />';
		echo '<label for="ml-algorithm" class="screen-reader-text">' . esc_html__( 'Filter by algorithm', 'mcp-ai-wpoos-pro' ) . '</label>';
		echo '<select id="ml-algorithm" name="algorithm">';
		echo '<option value="">' . esc_html__( 'All algorithms', 'mcp-ai-wpoos-pro' ) . '</option>';
		foreach ( $algorithms as $algorithm ) {
			printf(
				'<option value="%1$s"%2$s>%1$s</option>',
				esc_attr( $algorithm ),
				selected( $selected, $algorithm, false )
			);
		}
		echo '</select> ';
		submit_button( __( 'Filter', 'mcp-ai-wpoos-pro' ), 'secondary', '', false );
		echo '</form>';
	}

	/**
	 * Build the trust signals an operator needs before promoting.
	 *
	 * Mirrors the admission gate: the simple-model baseline gain, the worst
	 * robustness condition, and the measured runtime. Absent values are omitted
	 * rather than rendered as zero, because `0 ms` and `no measurement` mean
	 * opposite things to the runtime gate.
	 *
	 * @param array $model Model summary from `list_models()`.
	 * @return list<string> Plain-text lines.
	 */
	private function trust_signals( $model ) {
		$card = isset( $model['model_card'] ) && is_array( $model['model_card'] ) ? $model['model_card'] : array();
		$data = isset( $card['evaluation_data'] ) && is_array( $card['evaluation_data'] ) ? $card['evaluation_data'] : array();

		$lines = array();

		$baseline = isset( $data['model_baseline'] ) && is_array( $data['model_baseline'] ) ? $data['model_baseline'] : array();
		if ( isset( $baseline['gain'] ) && is_numeric( $baseline['gain'] ) ) {
			$lines[] = sprintf(
				/* translators: %s: signed metric gain. */
				__( 'Baseline gain: %s', 'mcp-ai-wpoos-pro' ),
				$this->format_signed( (float) $baseline['gain'] )
			);
		} elseif ( isset( $baseline['error'] ) ) {
			$lines[] = __( 'Baseline: unavailable', 'mcp-ai-wpoos-pro' );
		}

		$degradation = isset( $data['degradation'] ) && is_array( $data['degradation'] ) ? $data['degradation'] : array();
		if ( isset( $degradation['worst_case'] ) && is_string( $degradation['worst_case'] ) ) {
			$delta   = isset( $degradation['worst_delta'] ) && is_numeric( $degradation['worst_delta'] )
				? $this->format_signed( (float) $degradation['worst_delta'] )
				: '—';
			$lines[] = sprintf(
				/* translators: 1: condition name, 2: signed adverse delta. */
				__( 'Worst case: %1$s (%2$s)', 'mcp-ai-wpoos-pro' ),
				$degradation['worst_case'],
				$delta
			);
		}

		if ( isset( $data['runtime_ms'] ) && is_numeric( $data['runtime_ms'] ) ) {
			$lines[] = sprintf(
				/* translators: %s: formatted duration in milliseconds. */
				__( 'Runtime: %s', 'mcp-ai-wpoos-pro' ),
				sprintf(
					/* translators: %s: formatted number. */
					__( '%s ms', 'mcp-ai-wpoos-pro' ),
					number_format_i18n( (float) $data['runtime_ms'], 0 )
				)
			);
		}

		if ( array() === $lines ) {
			return array();
		}

		return $lines;
	}

	/**
	 * Format a signed metric value.
	 *
	 * @param float $value Value.
	 * @return string
	 */
	private function format_signed( $value ) {
		// Round before choosing the sign so a value that displays as zero never
		// renders as `-0.000`.
		$rounded = round( $value, 3 );

		return ( $rounded < 0 ? '-' : '+' ) . number_format_i18n( abs( $rounded ), 3 );
	}

	/**
	 * Format a metrics map for display.
	 *
	 * @param array $metrics Metrics.
	 * @return string
	 */
	private function format_metrics( $metrics ) {
		if ( ! is_array( $metrics ) || array() === $metrics ) {
			return '—';
		}

		$parts = array();
		foreach ( $metrics as $name => $value ) {
			if ( ! is_numeric( $value ) ) {
				continue;
			}
			$parts[] = $name . '=' . number_format_i18n( (float) $value, 3 );
		}

		return array() === $parts ? '—' : implode( ', ', $parts );
	}
}
