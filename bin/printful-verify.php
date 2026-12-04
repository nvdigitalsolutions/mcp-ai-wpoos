<?php
/**
 * Printful integration verification (read-only).
 *
 * Run with WP-CLI:
 *
 *   wp eval-file bin/printful-verify.php
 *   wp eval-file bin/printful-verify.php -- --connection=conn_abc123
 *
 * Prints one PASS / WARN / FAIL line per check and exits 1 when any check
 * fails. It never writes: no order is created, no webhook is registered and no
 * token is changed.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$printful_failures = 0;

/**
 * Print one result line.
 *
 * @param string $status PASS, WARN or FAIL.
 * @param string $label  Check label.
 * @param string $detail Optional detail.
 */
$printful_report = static function ( $status, $label, $detail = '' ) use ( &$printful_failures ) {
	if ( 'FAIL' === $status ) {
		++$printful_failures;
	}

	$line = sprintf( '%-4s  %s%s', $status, $label, '' !== $detail ? ' — ' . $detail : '' );

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::log( $line );
	} else {
		echo $line . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
};

$printful_report( 'INFO', 'Printful verification (read-only)' );

// -------------------------------------------------------------------------
// 1. Client availability.
// -------------------------------------------------------------------------
if ( ! class_exists( 'WP_MCP_AI_Printful_Client' ) ) {
	require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-printful-client.php';
}

$printful_report(
	class_exists( 'WP_MCP_AI_Printful_Client' ) ? 'PASS' : 'FAIL',
	'Printful client class is available'
);

if ( ! class_exists( 'WP_MCP_AI_Printful_Client' ) ) {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::halt( 1 );
	}
	exit( 1 );
}

if ( ! class_exists( 'WP_MCP_AI_Pro_Remote_Site_Manager' ) ) {
	$printful_report( 'FAIL', 'Remote Sites manager is available', 'activate NV oOS Pro' );

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::halt( 1 );
	}
	exit( 1 );
}

// -------------------------------------------------------------------------
// 2. The WooCommerce Printful integration plugin (local, no network).
// -------------------------------------------------------------------------
if ( function_exists( 'is_plugin_active' ) || file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$printful_plugin = 'printful-shipping-for-woocommerce/printful-shipping.php';
	$active          = is_plugin_active( $printful_plugin );
	$printful_report(
		$active ? 'PASS' : 'WARN',
		'WooCommerce Printful integration plugin',
		$active ? 'active' : 'not active — orders will not be imported to Printful'
	);
}

// -------------------------------------------------------------------------
// 3. Connections.
// -------------------------------------------------------------------------
$printful_connections = array();
foreach ( WP_MCP_AI_Pro_Remote_Site_Manager::get_all_connections() as $id => $connection ) {
	if ( isset( $connection['connection_type'] ) && 'printful' === $connection['connection_type'] ) {
		$printful_connections[ $id ] = $connection;
	}
}

$printful_report(
	! empty( $printful_connections ) ? 'PASS' : 'FAIL',
	'Printful connection exists in Remote Sites',
	sprintf( '%d found', count( $printful_connections ) )
);

if ( empty( $printful_connections ) ) {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::halt( 1 );
	}
	exit( 1 );
}

$printful_requested = '';
if ( isset( $args ) && is_array( $args ) ) {
	foreach ( $args as $printful_arg ) {
		if ( 0 === strpos( $printful_arg, '--connection=' ) ) {
			$printful_requested = sanitize_key( substr( $printful_arg, strlen( '--connection=' ) ) );
		}
	}
}

if ( '' !== $printful_requested && ! isset( $printful_connections[ $printful_requested ] ) ) {
	$printful_report( 'FAIL', 'Requested connection exists', $printful_requested );

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::halt( 1 );
	}
	exit( 1 );
}

$printful_connection_ids = '' !== $printful_requested
	? array( $printful_requested )
	: array_keys( $printful_connections );

$printful_checked = 0;

foreach ( $printful_connection_ids as $printful_connection_id ) {
	$printful_connection = $printful_connections[ $printful_connection_id ];
	$printful_label      = isset( $printful_connection['name'] ) ? $printful_connection['name'] : $printful_connection_id;

	$printful_report( 'INFO', sprintf( 'Checking connection: %s', $printful_label ) );

	$printful_client = new WP_MCP_AI_Printful_Client( $printful_connection_id );
	$printful_token  = $printful_client->get_token();

	$printful_report(
		'' !== $printful_token ? 'PASS' : 'FAIL',
		sprintf( '[%s] Token configured', $printful_label ),
		'' !== $printful_token ? 'redacted' : 'no token stored'
	);

	if ( '' === $printful_token ) {
		continue;
	}

	$printful_store_id = $printful_client->get_store_id();
	$printful_report(
		'PASS',
		sprintf( '[%s] Store context', $printful_label ),
		'' !== $printful_store_id ? $printful_store_id : 'store-level token (no X-PF-Store-Id)'
	);

	// ---------------------------------------------------------------------
	// 4. Live API: stores.
	// ---------------------------------------------------------------------
	$printful_stores = $printful_client->get_stores();

	if ( is_wp_error( $printful_stores ) ) {
		$printful_report(
			'FAIL',
			sprintf( '[%s] GET /stores', $printful_label ),
			$printful_stores->get_error_message()
		);
		continue;
	}

	$printful_store_rows = isset( $printful_stores['items'] ) && is_array( $printful_stores['items'] )
		? $printful_stores['items']
		: ( is_array( $printful_stores ) ? $printful_stores : array() );

	$printful_store_ids = array();
	foreach ( $printful_store_rows as $printful_store ) {
		if ( isset( $printful_store['id'] ) ) {
			$printful_store_ids[] = (string) absint( $printful_store['id'] );
		}
	}

	$printful_report(
		! empty( $printful_store_ids ) ? 'PASS' : 'FAIL',
		sprintf( '[%s] GET /stores', $printful_label ),
		! empty( $printful_store_ids ) ? implode( ', ', $printful_store_ids ) : 'no stores returned'
	);

	if ( '' !== $printful_store_id && ! empty( $printful_store_ids ) && ! in_array( $printful_store_id, $printful_store_ids, true ) ) {
		$printful_report(
			'WARN',
			sprintf( '[%s] Store id matches the token', $printful_label ),
			sprintf( 'configured %s, token sees %s', $printful_store_id, implode( ', ', $printful_store_ids ) )
		);
	}

	// ---------------------------------------------------------------------
	// 5. Live API: webhooks.
	// ---------------------------------------------------------------------
	$printful_hooks = $printful_client->get_webhooks();

	if ( is_wp_error( $printful_hooks ) ) {
		$printful_report(
			'WARN',
			sprintf( '[%s] GET /webhooks', $printful_label ),
			$printful_hooks->get_error_message()
		);
	} else {
		$printful_hook_url   = isset( $printful_hooks['url'] ) ? (string) $printful_hooks['url'] : '';
		$printful_hook_types = isset( $printful_hooks['types'] ) && is_array( $printful_hooks['types'] ) ? $printful_hooks['types'] : array();

		$printful_report(
			'' !== $printful_hook_url ? 'PASS' : 'WARN',
			sprintf( '[%s] Webhook configured', $printful_label ),
			'' !== $printful_hook_url
				? sprintf( '%s (%d types)', $printful_hook_url, count( $printful_hook_types ) )
				: 'none — shipment tracking will not reach the order'
		);
	}

	// ---------------------------------------------------------------------
	// 6. Live API: order + catalog scope.
	// ---------------------------------------------------------------------
	$printful_orders = $printful_client->get_orders( array( 'limit' => 1 ) );

	$printful_report(
		is_wp_error( $printful_orders ) ? 'FAIL' : 'PASS',
		sprintf( '[%s] GET /orders (order scope)', $printful_label ),
		is_wp_error( $printful_orders )
			? $printful_orders->get_error_message()
			: sprintf( 'total %s', isset( $printful_orders['paging']['total'] ) ? $printful_orders['paging']['total'] : '0' )
	);

	$printful_sync = $printful_client->get_sync_products(
		array(
			'limit'    => 1,
			'status'   => 'all',
			'platform' => 'ecommerce',
		)
	);

	if ( is_wp_error( $printful_sync ) ) {
		$printful_report(
			'WARN',
			sprintf( '[%s] GET /sync/products (catalog link)', $printful_label ),
			$printful_sync->get_error_message()
		);
	} else {
		$printful_sync_total = isset( $printful_sync['paging']['total'] ) ? absint( $printful_sync['paging']['total'] ) : 0;

		$printful_report(
			$printful_sync_total > 0 ? 'PASS' : 'WARN',
			sprintf( '[%s] GET /sync/products (catalog link)', $printful_label ),
			$printful_sync_total > 0
				? sprintf( '%d synced products', $printful_sync_total )
				: 'no sync products — the Woo catalog is not linked to Printful yet'
		);
	}

	++$printful_checked;
}

// -------------------------------------------------------------------------
// 7. Storefront readiness (local).
// -------------------------------------------------------------------------
if ( class_exists( 'WooCommerce' ) && class_exists( 'WC_Shipping_Zones' ) ) {
	$printful_zones = WC_Shipping_Zones::get_zones();

	$printful_report(
		! empty( $printful_zones ) ? 'PASS' : 'FAIL',
		'WooCommerce shipping zones defined',
		sprintf( '%d zone(s) — a zone with no method cannot quote shipping', count( $printful_zones ) )
	);
} else {
	$printful_report( 'WARN', 'WooCommerce shipping zones', 'WooCommerce is not active' );
}

global $wpdb;

$printful_duplicates = $wpdb->get_results(
	"SELECT pm.meta_value AS sku, COUNT(DISTINCT pm.post_id) AS total
	 FROM {$wpdb->postmeta} pm
	 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
	 WHERE pm.meta_key = '_sku'
	   AND pm.meta_value <> ''
	   AND p.post_type IN ( 'product', 'product_variation' )
	   AND p.post_status = 'publish'
	 GROUP BY pm.meta_value
	 HAVING total > 1
	 ORDER BY total DESC
	 LIMIT 10"
);

if ( is_array( $printful_duplicates ) ) {
	$printful_duplicate_detail = '';
	foreach ( $printful_duplicates as $printful_duplicate ) {
		$printful_duplicate_detail .= sprintf( '%s (%d) ', $printful_duplicate->sku, $printful_duplicate->total );
	}

	$printful_report(
		empty( $printful_duplicates ) ? 'PASS' : 'FAIL',
		'Product SKUs are unique',
		empty( $printful_duplicates ) ? 'no duplicates' : trim( $printful_duplicate_detail )
	);
}

$printful_sku_less = (int) $wpdb->get_var(
	"SELECT COUNT(*) FROM {$wpdb->posts} p
	 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
	 WHERE p.post_type = 'product_variation'
	   AND p.post_status = 'publish'
	   AND ( pm.meta_value IS NULL OR pm.meta_value = '' )"
);

$printful_report(
	0 === $printful_sku_less ? 'PASS' : 'WARN',
	'Every variation has a SKU',
	sprintf( '%d variation(s) without one — Printful sync matches on SKU', $printful_sku_less )
);

if ( class_exists( 'WP_MCP_AI_Printful_Webhook' ) ) {
	$printful_report(
		'INFO',
		'Webhook receiver route',
		rest_url( WP_MCP_AI_Printful_Webhook::REST_NAMESPACE . WP_MCP_AI_Printful_Webhook::ROUTE ) . '?token=<secret>'
	);
}

$printful_report(
	0 === $printful_failures ? 'PASS' : 'FAIL',
	'Summary',
	sprintf( '%d failure(s), %d connection(s) checked', $printful_failures, $printful_checked )
);

if ( $printful_failures > 0 ) {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		WP_CLI::halt( 1 );
	}
	exit( 1 );
}
