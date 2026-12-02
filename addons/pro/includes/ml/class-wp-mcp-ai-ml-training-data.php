<?php
/**
 * ML training-data provider registry.
 *
 * Maps a tool-facing `source` key to a read-only provider that returns rows and
 * a fitted `FeatureSpec`. Providers never write to their source and never
 * expose raw identity columns (email, phone, name).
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

use Nvoos\Core\Domain\Contract\TrainingDataProviderInterface;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

require_once WP_MCP_AI_PRO_PATH . 'includes/ml/providers/class-wp-mcp-ai-ml-woocommerce-orders-provider.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/ml/providers/class-wp-mcp-ai-ml-woocommerce-products-provider.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/ml/providers/class-wp-mcp-ai-ml-metrics-provider.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/ml/providers/class-wp-mcp-ai-ml-crm-provider.php';

/**
 * Training-data provider registry.
 */
class WP_MCP_AI_ML_Training_Data {

	/**
	 * Provider instances keyed by source.
	 *
	 * @var array<string,TrainingDataProviderInterface>
	 */
	private $providers = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->providers = array(
			'woocommerce_orders'   => new WP_MCP_AI_ML_WooCommerce_Orders_Provider(),
			'woocommerce_products' => new WP_MCP_AI_ML_WooCommerce_Products_Provider(),
			'inventory'            => new WP_MCP_AI_ML_WooCommerce_Products_Provider(),
			'metric_events'        => new WP_MCP_AI_ML_Metrics_Provider(),
			'crm_deals'            => new WP_MCP_AI_ML_CRM_Provider(),
		);

		/**
		 * Filter the registered ML training-data providers.
		 *
		 * @param array<string,TrainingDataProviderInterface> $providers Source to provider.
		 */
		$filtered = apply_filters( 'wp_mcp_ai_ml_training_sources', $this->providers );
		if ( is_array( $filtered ) ) {
			$this->providers = $filtered;
		}
	}

	/**
	 * Resolve a provider by source key.
	 *
	 * @param string $source Source key.
	 * @return TrainingDataProviderInterface|null
	 */
	public function get( $source ) {
		$source = sanitize_key( (string) $source );

		$provider = $this->providers[ $source ] ?? null;

		return $provider instanceof TrainingDataProviderInterface ? $provider : null;
	}

	/**
	 * Registered source keys.
	 *
	 * @return list<string>
	 */
	public function sources() {
		return array_values( array_map( 'strval', array_keys( $this->providers ) ) );
	}

	/**
	 * Load rows and the matching feature spec for a source.
	 *
	 * @param string $source Source key.
	 * @param int    $limit  Row limit.
	 * @return array{rows:list<array<string,mixed>>,spec:FeatureSpec}|WP_Error
	 */
	public function dataset( $source, $limit = 2000 ) {
		$provider = $this->get( $source );
		if ( null === $provider ) {
			return new WP_Error(
				'wp_mcp_ai_ml_unknown_source',
				/* translators: %s: source key */
				sprintf( __( 'Unknown training-data source: %s', 'mcp-ai-wpoos-pro' ), sanitize_key( (string) $source ) )
			);
		}

		$limit = max( 1, min( 5000, (int) $limit ) );
		$rows  = $provider->getRows( $limit );

		if ( ! is_array( $rows ) || array() === $rows ) {
			return new WP_Error(
				'wp_mcp_ai_ml_no_rows',
				__( 'The selected training-data source returned no rows.', 'mcp-ai-wpoos-pro' )
			);
		}

		return array(
			'rows' => $rows,
			'spec' => $provider->getFeatureSpec(),
		);
	}
}
