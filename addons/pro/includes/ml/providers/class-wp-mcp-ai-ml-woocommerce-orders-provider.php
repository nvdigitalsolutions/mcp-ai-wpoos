<?php
/**
 * WooCommerce order training-data provider.
 *
 * Features are order-level aggregates only; no customer identity is returned.
 * The label marks orders at or above a filterable value threshold.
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
 * WooCommerce order provider.
 */
class WP_MCP_AI_ML_WooCommerce_Orders_Provider implements TrainingDataProviderInterface {

	/**
	 * Feature specification.
	 *
	 * @return FeatureSpec
	 */
	public function getFeatureSpec(): FeatureSpec {
		$features = array( 'order_total', 'item_count', 'shipping_total', 'discount_total' );

		return new FeatureSpec(
			$features,
			array_fill_keys( $features, 'numeric' ),
			array(),
			null,
			null,
			'is_high_value'
		);
	}

	/**
	 * Load order rows.
	 *
	 * @param int         $limit Row limit.
	 * @param string|null $since Optional ISO date lower bound.
	 * @return list<array<string,mixed>>
	 */
	public function getRows( int $limit = 10000, ?string $since = null ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$args = array(
			'limit'   => max( 1, min( 5000, $limit ) ),
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
		);

		if ( null !== $since && '' !== $since ) {
			$args['date_created'] = '>=' . $since;
		}

		/**
		 * Filter the WooCommerce order query used for ML training.
		 *
		 * @param array<string,mixed> $args Query arguments.
		 */
		$args = apply_filters( 'wp_mcp_ai_ml_woocommerce_order_query', $args );

		$threshold = (float) apply_filters( 'wp_mcp_ai_ml_high_value_threshold', 500.0 );
		$orders    = wc_get_orders( $args );
		$rows      = array();

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}

			$total = (float) $order->get_total();

			$rows[] = array(
				'order_total'    => $total,
				'item_count'     => (float) count( $order->get_items() ),
				'shipping_total' => (float) $order->get_shipping_total(),
				'discount_total' => (float) $order->get_discount_total(),
				'is_high_value'  => $total >= $threshold ? 1 : 0,
			);
		}

		return $rows;
	}
}
