<?php
/**
 * WooCommerce product/inventory training-data provider.
 *
 * Features are catalogue and sell-through aggregates; the label marks products
 * below a filterable sales threshold (slow movers).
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

/**
 * WooCommerce product/inventory provider.
 */
class WP_MCP_AI_ML_WooCommerce_Products_Provider implements TrainingDataProviderInterface {

	/**
	 * Feature specification.
	 *
	 * @return FeatureSpec
	 */
	public function getFeatureSpec(): FeatureSpec {
		$features = array( 'price', 'stock_quantity', 'total_sales', 'average_rating', 'weight' );

		return new FeatureSpec(
			$features,
			array_fill_keys( $features, 'numeric' ),
			array(),
			null,
			null,
			'is_slow_mover'
		);
	}

	/**
	 * Load product rows.
	 *
	 * @param int         $limit Row limit.
	 * @param string|null $since Optional date lower bound (unused; products have no event time).
	 * @return list<array<string,mixed>>
	 */
	public function getRows( int $limit = 10000, ?string $since = null ): array {
		unset( $since );

		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$args = array(
			'limit'   => max( 1, min( 5000, $limit ) ),
			'status'  => 'publish',
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => array( 'simple', 'variable' ),
		);

		/**
		 * Filter the WooCommerce product query used for ML training.
		 *
		 * @param array<string,mixed> $args Query arguments.
		 */
		$args = apply_filters( 'wp_mcp_ai_ml_woocommerce_product_query', $args );

		$threshold = (int) apply_filters( 'wp_mcp_ai_ml_slow_mover_threshold', 5 );
		$products  = wc_get_products( $args );
		$rows      = array();

		foreach ( $products as $product ) {
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$sales = (int) $product->get_total_sales();

			$rows[] = array(
				'price'          => (float) $product->get_price(),
				'stock_quantity' => (float) ( $product->get_stock_quantity() ?? 0 ),
				'total_sales'    => (float) $sales,
				'average_rating' => (float) $product->get_average_rating(),
				'weight'         => (float) $product->get_weight(),
				'is_slow_mover'  => $sales < $threshold ? 1 : 0,
			);
		}

		return $rows;
	}
}
