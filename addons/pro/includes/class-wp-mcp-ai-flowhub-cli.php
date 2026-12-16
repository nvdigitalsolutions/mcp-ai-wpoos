<?php
/**
 * FlowHub WP-CLI Commands.
 *
 * Registers WP-CLI commands for managing the FlowHub Inventory Sync Pro Toolkit.
 * Provides status checks, manual sync triggers, cache management,
 * connection testing, and compliance reporting.
 *
 * Usage:
 *   wp flowhub status
 *   wp flowhub trigger
 *   wp flowhub clear-cache [--force]
 *   wp flowhub test-connection
 *   wp flowhub compliance-report [--days=7]
 *   wp flowhub low-stock-report
 *
 * @package WP_MCP_AI_Pro
 * @since 1.4.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * FlowHub WP-CLI Commands.
 *
 * @since 1.4.0
 */
class WP_MCP_AI_FlowHub_CLI {

	/**
	 * Require the manage_options capability for mutating verbs.
	 *
	 * @return void
	 */
	private static function require_capability() {
		if ( ! current_user_can( 'manage_options' ) ) {
			WP_CLI::error(
				sprintf(
					/* translators: %s: WordPress capability name */
					__( 'Sorry, you are not allowed to perform this action. Required capability: %s', 'mcp-ai-wpoos-pro' ),
					'manage_options'
				)
			);
		}
	}

	/**
	 * Assert the toolkit toggle is on, or exit with a clear error.
	 *
	 * @param string $setting_key Settings key for the toolkit toggle.
	 * @param string $label       Human-readable toolkit name.
	 * @return void
	 */
	private static function assert_toolkit_enabled( $setting_key, $label ) {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings[ $setting_key ] ) ) {
			WP_CLI::error(
				sprintf(
					/* translators: 1: toolkit label, 2: settings key */
					__( 'The %1$s toolkit is not enabled. Enable it in NV oOS → Settings (%2$s).', 'mcp-ai-wpoos-pro' ),
					$label,
					$setting_key
				)
			);
		}
	}

	/**
	 * Show FlowHub sync status.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flowhub status
	 *     wp flowhub status --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function status( $args, $assoc_args ) {
		self::assert_toolkit_enabled( 'enable_flowhub_toolkit', 'FlowHub' );

		if ( ! class_exists( 'WP_MCP_AI_FlowHub_CCT_Manager' ) ) {
			WP_CLI::error( 'FlowHub CCT Manager is not available.' );
			return;
		}

		$cct_manager = new WP_MCP_AI_FlowHub_CCT_Manager();
		$last_sync   = $cct_manager->get_last_sync_time();
		$row_count   = $cct_manager->get_row_count();
		$is_fresh    = $cct_manager->is_fresh();
		$last_error  = get_option( 'wp_mcp_ai_flowhub_last_sync_error', '' );
		$cct_slug    = $cct_manager->get_cct_slug();

		// Get next scheduled sync.
		$next_sync = '';
		if ( function_exists( 'as_next_scheduled_action' ) && class_exists( 'WP_MCP_AI_FlowHub_Sync_Engine' ) ) {
			$timestamp = as_next_scheduled_action(
				WP_MCP_AI_FlowHub_Sync_Engine::HOOK_FULL_SYNC,
				array(),
				WP_MCP_AI_FlowHub_Sync_Engine::GROUP
			);
			$next_sync = $timestamp ? gmdate( 'Y-m-d H:i:s', $timestamp ) : __( 'Not scheduled', 'mcp-ai-wpoos-pro' );
		}

		// API usage stats.
		$requests_today     = absint( get_option( 'wp_mcp_ai_flowhub_api_requests_today', 0 ) );
		$rate_limit_hits    = absint( get_option( 'wp_mcp_ai_flowhub_api_rate_limit_hits', 0 ) );
		$last_sync_duration = get_option( 'wp_mcp_ai_flowhub_last_sync_duration', '' );

		$rows = array(
			array(
				'Metric' => 'CCT Slug',
				'Value'  => $cct_slug,
			),
			array(
				'Metric' => 'Last Sync',
				'Value'  => ! empty( $last_sync ) ? $last_sync : 'Never',
			),
			array(
				'Metric' => 'Next Sync',
				'Value'  => $next_sync,
			),
			array(
				'Metric' => 'CCT Rows',
				'Value'  => (string) $row_count,
			),
			array(
				'Metric' => 'Fresh',
				'Value'  => $is_fresh ? 'Yes' : 'No',
			),
			array(
				'Metric' => 'API Requests Today',
				'Value'  => (string) $requests_today,
			),
			array(
				'Metric' => 'Rate Limit Hits',
				'Value'  => (string) $rate_limit_hits,
			),
			array(
				'Metric' => 'Last Sync Duration',
				'Value'  => ! empty( $last_sync_duration ) ? $last_sync_duration . 's' : 'N/A',
			),
			array(
				'Metric' => 'Last Error',
				'Value'  => ! empty( $last_error ) ? $last_error : 'None',
			),
		);

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		WP_CLI\Utils\format_items( $format, $rows, array( 'Metric', 'Value' ) );
	}

	/**
	 * Trigger a full sync from FlowHub API.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flowhub trigger
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments (reserved for future options).
	 */
	public function trigger( $args, $assoc_args ) {
		unset( $assoc_args ); // Reserved for future options.
		self::require_capability();
		self::assert_toolkit_enabled( 'enable_flowhub_toolkit', 'FlowHub' );

		if ( ! class_exists( 'WP_MCP_AI_FlowHub_CCT_Manager' ) ) {
			WP_CLI::error( 'FlowHub CCT Manager is not available.' );
			return;
		}

		WP_CLI::log( 'Starting full sync from FlowHub API...' );

		$cct_manager = new WP_MCP_AI_FlowHub_CCT_Manager();
		$result      = $cct_manager->sync_from_api(
			true,
			function ( $page, $total_pages, $item_count ) {
				$pct = $total_pages > 0 ? round( ( $page / $total_pages ) * 100, 1 ) : 0;
				WP_CLI::log( sprintf( '  Page %d/%d (%s%%) — %d items', $page, $total_pages, $pct, $item_count ) );
			}
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}

		WP_CLI::success(
			sprintf(
				'Sync completed: %d items across %d locations (took %ss). %d errors.',
				isset( $result['item_count'] ) ? $result['item_count'] : 0,
				isset( $result['location_count'] ) ? $result['location_count'] : 0,
				isset( $result['duration'] ) ? $result['duration'] : 0,
				isset( $result['error_count'] ) ? $result['error_count'] : 0
			)
		);
	}

	/**
	 * Clear the CCT cache.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Required to confirm cache clearing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flowhub clear-cache --force
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments (reserved for future options).
	 */
	public function clear_cache( $args, $assoc_args ) {
		unset( $args );
		self::require_capability();
		self::assert_toolkit_enabled( 'enable_flowhub_toolkit', 'FlowHub' );

		if ( ! isset( $assoc_args['force'] ) ) {
			WP_CLI::confirm( 'Are you sure you want to clear the FlowHub CCT cache? This will delete all cached inventory data.' );
		}

		if ( ! class_exists( 'WP_MCP_AI_FlowHub_CCT_Manager' ) ) {
			WP_CLI::error( 'FlowHub CCT Manager is not available.' );
			return;
		}

		$cct_manager = new WP_MCP_AI_FlowHub_CCT_Manager();
		$result      = $cct_manager->truncate();

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}

		delete_option( 'wp_mcp_ai_flowhub_last_sync' );
		WP_CLI::success( 'CCT cache cleared. Run `wp flowhub trigger` to repopulate.' );
	}

	/**
	 * Test the FlowHub API connection.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flowhub test-connection
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments (reserved for future options).
	 */
	public function test_connection( $args, $assoc_args ) {
		unset( $assoc_args );
		self::assert_toolkit_enabled( 'enable_flowhub_toolkit', 'FlowHub' );

		if ( ! class_exists( 'WP_MCP_AI_FlowHub_Client' ) ) {
			WP_CLI::error( 'FlowHub Client is not available.' );
			return;
		}

		WP_CLI::log( 'Testing FlowHub API connection...' );

		$client = WP_MCP_AI_FlowHub_Client::from_settings();

		if ( is_wp_error( $client ) ) {
			WP_CLI::error( $client->get_error_message() );
			return;
		}

		$result = $client->check_connection();

		if ( is_wp_error( $result ) ) {
			$code = $client->get_last_response_code();
			WP_CLI::error( sprintf( 'Connection failed (HTTP %s): %s', ! empty( $code ) ? $code : 'N/A', $result->get_error_message() ) );
			return;
		}

		if ( is_array( $result ) ) {
			if ( empty( $result['ok'] ) ) {
				WP_CLI::error( sprintf( 'Connection check failed: %s', isset( $result['message'] ) ? $result['message'] : 'unknown' ) );
				return;
			}
			WP_CLI::success( 'FlowHub API connection is healthy. ' . ( isset( $result['message'] ) ? $result['message'] : '' ) );
			return;
		}

		WP_CLI::success( 'FlowHub API connection is healthy.' );
	}

	/**
	 * Show a compliance audit report.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<number>]
	 * : Number of days of history. Default: 7.
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flowhub compliance-report
	 *     wp flowhub compliance-report --days=30 --format=csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function compliance_report( $args, $assoc_args ) {
		self::assert_toolkit_enabled( 'enable_flowhub_toolkit', 'FlowHub' );

		if ( ! class_exists( 'WP_MCP_AI_FlowHub_CCT_Manager' ) ) {
			WP_CLI::error( 'FlowHub CCT Manager is not available.' );
			return;
		}

		$cct_manager = new WP_MCP_AI_FlowHub_CCT_Manager();
		$items       = $cct_manager->get_cached_items(
			array(
				'per_page' => 100,
				'orderby'  => 'last_updated',
			)
		);

		if ( empty( $items ) ) {
			WP_CLI::log( 'No inventory data in cache. Run a sync first.' );
			return;
		}

		$settings      = get_option( 'wp_mcp_ai_flowhub_toolkit_settings', array() );
		$low_threshold = isset( $settings['low_stock_threshold'] ) ? absint( $settings['low_stock_threshold'] ) : 5;

		$in_stock     = 0;
		$low_stock    = 0;
		$out_of_stock = 0;
		$total_value  = 0.0;
		$locations    = array();

		foreach ( $items as $item ) {
			$qty          = absint( isset( $item['quantity'] ) ? $item['quantity'] : 0 );
			$price        = floatval( isset( $item['price'] ) ? $item['price'] : 0.0 );
			$total_value += $qty * $price;

			if ( $qty >= $low_threshold ) {
				++$in_stock;
			} elseif ( $qty > 0 ) {
				++$low_stock;
			} else {
				++$out_of_stock;
			}

			$loc = isset( $item['location_name'] ) ? $item['location_name'] : 'Unknown';
			if ( ! isset( $locations[ $loc ] ) ) {
				$locations[ $loc ] = 0;
			}
			++$locations[ $loc ];
		}

		$rows = array(
			array(
				'Metric' => 'Total Items',
				'Value'  => (string) count( $items ),
			),
			array(
				'Metric' => 'Total Value',
				'Value'  => '$' . number_format( $total_value, 2 ),
			),
			array(
				'Metric' => 'In Stock',
				'Value'  => (string) $in_stock,
			),
			array(
				'Metric' => 'Low Stock (below ' . $low_threshold . ')',
				'Value'  => (string) $low_stock,
			),
			array(
				'Metric' => 'Out of Stock',
				'Value'  => (string) $out_of_stock,
			),
			array(
				'Metric' => 'Locations',
				'Value'  => (string) count( $locations ),
			),
			array(
				'Metric' => 'Last Sync',
				'Value'  => $cct_manager->get_last_sync_time() ? $cct_manager->get_last_sync_time() : 'Never',
			),
		);

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		WP_CLI\Utils\format_items( $format, $rows, array( 'Metric', 'Value' ) );

		if ( 'table' === $format ) {
			WP_CLI::log( '' );
			WP_CLI::log( 'Location Breakdown:' );
			$loc_rows = array();
			foreach ( $locations as $name => $count ) {
				$loc_rows[] = array(
					'Location' => $name,
					'Items'    => (string) $count,
				);
			}
			WP_CLI\Utils\format_items( 'table', $loc_rows, array( 'Location', 'Items' ) );
		}
	}

	/**
	 * Show low-stock items report.
	 *
	 * ## OPTIONS
	 *
	 * [--threshold=<number>]
	 * : Override the low-stock threshold. Uses configured threshold if omitted.
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flowhub low-stock-report
	 *     wp flowhub low-stock-report --threshold=10
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function low_stock_report( $args, $assoc_args ) {
		self::assert_toolkit_enabled( 'enable_flowhub_toolkit', 'FlowHub' );

		if ( ! class_exists( 'WP_MCP_AI_FlowHub_CCT_Manager' ) ) {
			WP_CLI::error( 'FlowHub CCT Manager is not available.' );
			return;
		}

		$settings      = get_option( 'wp_mcp_ai_flowhub_toolkit_settings', array() );
		$low_threshold = isset( $assoc_args['threshold'] ) ? absint( $assoc_args['threshold'] ) : absint( isset( $settings['low_stock_threshold'] ) ? $settings['low_stock_threshold'] : 5 );

		$cct_manager = new WP_MCP_AI_FlowHub_CCT_Manager();
		$items       = $cct_manager->get_cached_items( array( 'per_page' => 100 ) );

		$low_items = array();
		$out_items = array();

		foreach ( $items as $item ) {
			$qty = absint( isset( $item['quantity'] ) ? $item['quantity'] : 0 );

			if ( $qty <= 0 ) {
				$out_items[] = array(
					'SKU'      => isset( $item['sku'] ) ? $item['sku'] : '',
					'Product'  => isset( $item['product_name'] ) ? $item['product_name'] : '',
					'Location' => isset( $item['location_name'] ) ? $item['location_name'] : '',
					'Qty'      => '0 (OUT)',
					'Category' => isset( $item['category'] ) ? $item['category'] : '',
				);
			} elseif ( $qty < $low_threshold ) {
				$low_items[] = array(
					'SKU'      => isset( $item['sku'] ) ? $item['sku'] : '',
					'Product'  => isset( $item['product_name'] ) ? $item['product_name'] : '',
					'Location' => isset( $item['location_name'] ) ? $item['location_name'] : '',
					'Qty'      => (string) $qty,
					'Category' => isset( $item['category'] ) ? $item['category'] : '',
				);
			}
		}

		if ( empty( $low_items ) && empty( $out_items ) ) {
			WP_CLI::success( sprintf( 'No items below threshold %d.', $low_threshold ) );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';

		if ( ! empty( $out_items ) ) {
			WP_CLI::log( sprintf( '=== OUT OF STOCK (%d items) ===', count( $out_items ) ) );
			WP_CLI\Utils\format_items( $format, $out_items, array( 'SKU', 'Product', 'Location', 'Qty', 'Category' ) );
			WP_CLI::log( '' );
		}

		if ( ! empty( $low_items ) ) {
			WP_CLI::log( sprintf( '=== LOW STOCK (below %d, %d items) ===', $low_threshold, count( $low_items ) ) );
			WP_CLI\Utils\format_items( $format, $low_items, array( 'SKU', 'Product', 'Location', 'Qty', 'Category' ) );
		}

		WP_CLI::log( sprintf( 'Total: %d out of stock, %d low stock, %d total items analyzed.', count( $out_items ), count( $low_items ), count( $items ) ) );
	}

	/**
	 * Display recent sync runs from the Sync Log Manager.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : Number of runs to show. Default: 10.
	 *
	 * [--format=<format>]
	 * : Output format: table, json, csv. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flowhub sync-log
	 *     wp flowhub sync-log --limit=5 --format=json
	 *
	 * @subcommand sync-log
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function sync_log( $args, $assoc_args ) {
		self::assert_toolkit_enabled( 'enable_flowhub_toolkit', 'FlowHub' );

		$limit  = isset( $assoc_args['limit'] ) ? absint( $assoc_args['limit'] ) : 10;
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';

		if ( ! class_exists( 'WP_MCP_AI_Sync_Log_Manager' ) ) {
			WP_CLI::error( 'Sync Log Manager is not available.' );
			return;
		}

		// Merge runs from both flowhub and flowhub_wc.
		$runs    = WP_MCP_AI_Sync_Log_Manager::get_runs( 'flowhub', $limit );
		$wc_runs = WP_MCP_AI_Sync_Log_Manager::get_runs( 'flowhub_wc', $limit );
		$runs    = array_merge( $runs, $wc_runs );

		// Sort by started_at descending.
		usort(
			$runs,
			function ( $a, $b ) {
				return strcmp(
					isset( $b['started_at'] ) ? $b['started_at'] : '',
					isset( $a['started_at'] ) ? $a['started_at'] : ''
				);
			}
		);
		$runs = array_slice( $runs, 0, $limit );

		if ( empty( $runs ) ) {
			WP_CLI::success( 'No sync runs recorded yet.' );
			return;
		}

		$items = array();
		foreach ( $runs as $run ) {
			$items[] = array(
				'Run ID'   => isset( $run['run_id'] ) ? $run['run_id'] : '',
				'Started'  => isset( $run['started_at'] ) ? $run['started_at'] : '',
				'Status'   => isset( $run['status'] ) ? $run['status'] : '',
				'Duration' => isset( $run['duration_secs'] ) ? $run['duration_secs'] . 's' : '',
				'Items'    => isset( $run['items_total'] ) ? $run['items_total'] : 0,
				'Inserted' => isset( $run['items_inserted'] ) ? $run['items_inserted'] : 0,
				'Updated'  => isset( $run['items_updated'] ) ? $run['items_updated'] : 0,
				'Skipped'  => isset( $run['items_skipped'] ) ? $run['items_skipped'] : 0,
				'Errors'   => isset( $run['items_errored'] ) ? $run['items_errored'] : 0,
				'Dry Run'  => ! empty( $run['dry_run'] ) ? 'Yes' : 'No',
			);
		}

		\WP_CLI\Utils\format_items( $format, $items, array( 'Run ID', 'Started', 'Status', 'Duration', 'Items', 'Inserted', 'Updated', 'Skipped', 'Errors', 'Dry Run' ) );
	}

	/**
	 * Load Order Ahead classes.
	 *
	 * @return void
	 */
	private static function load_order_classes() {
		$dir = WP_MCP_AI_PRO_PATH . 'includes/';
		foreach ( array(
			'class-wp-mcp-ai-flowhub-order-settings.php',
			'class-wp-mcp-ai-flowhub-oauth.php',
			'class-wp-mcp-ai-flowhub-order-payload.php',
			'class-wp-mcp-ai-flowhub-orders-store.php',
			'class-wp-mcp-ai-flowhub-order-scheduler.php',
			'class-wp-mcp-ai-flowhub-order-service.php',
		) as $file ) {
			if ( file_exists( $dir . $file ) ) {
				require_once $dir . $file;
			}
		}
	}

	/**
	 * Test Flowhub OAuth, Orders v1, legacy and proxy connectivity.
	 *
	 * ## OPTIONS
	 *
	 * [--oauth]
	 * : Only test OAuth token acquisition and Orders v1.
	 *
	 * [--proxy]
	 * : Informational flag; reports whether a proxy is configured.
	 *
	 * [--format=<format>]
	 * : Output format: text or json. Default: text.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp-ai flowhub auth test
	 *     wp mcp-ai flowhub auth test --format=json
	 *
	 * @subcommand auth test
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function auth_test( $args, $assoc_args ) {
		self::require_capability();
		self::load_order_classes();

		$client = WP_MCP_AI_FlowHub_Order_Service::make_client();
		if ( is_wp_error( $client ) ) {
			WP_CLI::error( $client->get_error_message() );
			return;
		}

		$result = $client->check_connection();
		$format = isset( $assoc_args['format'] ) ? sanitize_key( $assoc_args['format'] ) : 'text';

		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}

		if ( is_array( $result ) ) {
			$ok = ! empty( $result['ok'] );
			if ( $ok ) {
				WP_CLI::success( 'FlowHub Order Ahead connectivity: ' . ( isset( $result['message'] ) ? $result['message'] : 'ok' ) );
			} else {
				WP_CLI::error( 'FlowHub connectivity failed: ' . ( isset( $result['message'] ) ? $result['message'] : 'unknown' ) );
			}
			return;
		}

		WP_CLI::success( 'FlowHub API connection is healthy.' );
	}

	/**
	 * Validate (and optionally queue) an Order Ahead order from a JSON file.
	 *
	 * ## OPTIONS
	 *
	 * --file=<json>
	 * : Path to a JSON file containing the order (snake_case input).
	 *
	 * [--dry-run]
	 * : Force preview mode even if --confirm is passed.
	 *
	 * [--confirm]
	 * : Required to enqueue the order for submission.
	 *
	 * [--location=<id>]
	 * : Optional location/import ID override.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp-ai flowhub order create --file=order.json
	 *     wp mcp-ai flowhub order create --file=order.json --confirm
	 *
	 * @subcommand order create
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function order_create( $args, $assoc_args ) {
		unset( $args );
		self::require_capability();
		self::load_order_classes();

		if ( empty( $assoc_args['file'] ) ) {
			WP_CLI::error( 'Provide --file=<json>.' );
			return;
		}
		$file = (string) $assoc_args['file'];
		if ( ! file_exists( $file ) ) {
			WP_CLI::error( 'File not found.' );
			return;
		}
		$data = wp_json_file_decode( $file, array( 'associative' => true ) );
		if ( ! is_array( $data ) ) {
			WP_CLI::error( 'File does not contain a valid JSON object.' );
			return;
		}

		$external_ref  = isset( $data['external_ref'] ) ? sanitize_text_field( (string) $data['external_ref'] ) : '';
		$location_ref  = isset( $data['location_ref'] ) ? sanitize_text_field( (string) $data['location_ref'] ) : ( isset( $assoc_args['location'] ) ? sanitize_text_field( (string) $assoc_args['location'] ) : '' );
		$connection_id = isset( $data['connection_id'] ) ? sanitize_text_field( (string) $data['connection_id'] ) : '';
		$total         = isset( $data['total_minor_units'] ) ? absint( $data['total_minor_units'] ) : null;
		unset( $data['location_ref'], $data['connection_id'], $data['total_minor_units'] );

		$payload = WP_MCP_AI_FlowHub_Order_Payload::from_input( $data );
		if ( is_wp_error( $payload ) ) {
			WP_CLI::error( $payload->get_error_message() );
			return;
		}
		$hash = WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $payload );

		if ( '' !== $external_ref && WP_MCP_AI_FlowHub_Orders_Store::get_by_ref( $external_ref, $connection_id ) ) {
			WP_CLI::error( 'An order with this external_ref already exists.' );
			return;
		}

		$dry_run = isset( $assoc_args['dry-run'] ) || ! isset( $assoc_args['confirm'] );
		if ( $dry_run ) {
			WP_CLI::line(
				wp_json_encode(
					array(
						'dry_run'      => true,
						'payload_hash' => $hash,
						'payload'      => $payload,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				)
			);
			WP_CLI::success( 'Dry run only. Re-run with --confirm to enqueue.' );
			return;
		}

		$id = WP_MCP_AI_FlowHub_Order_Service::enqueue(
			array(
				'external_ref'      => $external_ref,
				'payload'           => $payload,
				'order_type'        => isset( $payload['orderType'] ) ? $payload['orderType'] : 'pickup',
				'location_ref'      => $location_ref,
				'total_minor_units' => $total,
				'connection_id'     => $connection_id,
			),
			array(
				'connection_id' => $connection_id,
				'actor_id'      => get_current_user_id(),
			)
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
			return;
		}

		WP_CLI::success( sprintf( 'Order queued (row ID %d).', (int) $id ) );
	}

	/**
	 * Show an order's local status (optionally refreshed live).
	 *
	 * ## OPTIONS
	 *
	 * <id-or-ref>
	 * : Local row ID, Flowhub order ID, or external reference.
	 *
	 * [--live]
	 * : Refresh the status from Flowhub.
	 *
	 * [--format=<format>]
	 * : Output format: text or json. Default: text.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp-ai flowhub order status 12
	 *     wp mcp-ai flowhub order status KP-261216-AB12 --live --format=json
	 *
	 * @subcommand order status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function order_status( $args, $assoc_args ) {
		self::require_capability();
		self::load_order_classes();

		if ( empty( $args[0] ) ) {
			WP_CLI::error( 'Provide an order ID or external_ref.' );
			return;
		}
		$identifier = sanitize_text_field( (string) $args[0] );
		$row        = null;
		if ( ctype_digit( $identifier ) ) {
			$row = WP_MCP_AI_FlowHub_Orders_Store::get( absint( $identifier ) );
		}
		if ( ! $row ) {
			$row = WP_MCP_AI_FlowHub_Orders_Store::get_by_flowhub_id( $identifier );
		}
		if ( ! $row ) {
			$row = WP_MCP_AI_FlowHub_Orders_Store::get_by_ref( $identifier );
		}
		if ( ! $row ) {
			WP_CLI::error( 'Order not found.' );
			return;
		}

		if ( isset( $assoc_args['live'] ) ) {
			$live = WP_MCP_AI_FlowHub_Order_Service::refresh_status( (int) $row['id'], 'cli' );
			if ( is_wp_error( $live ) ) {
				WP_CLI::error( $live->get_error_message() );
				return;
			}
			$row = WP_MCP_AI_FlowHub_Orders_Store::get( (int) $row['id'] );
		}

		$events = WP_MCP_AI_FlowHub_Orders_Store::get_events( (int) $row['id'], 20 );
		$format = isset( $assoc_args['format'] ) ? sanitize_key( $assoc_args['format'] ) : 'text';
		if ( 'json' === $format ) {
			WP_CLI::line(
				wp_json_encode(
					array(
						'order'  => $row,
						'events' => $events,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				)
			);
			return;
		}

		WP_CLI::log( sprintf( 'ID: %d', (int) $row['id'] ) );
		WP_CLI::log( 'External ref: ' . (string) $row['external_ref'] );
		WP_CLI::log( 'Sync status: ' . (string) $row['sync_status'] );
		WP_CLI::log( 'Status: ' . (string) $row['status'] );
		WP_CLI::log( 'Flowhub order ID: ' . (string) ( $row['flowhub_order_id'] ?? '' ) );
		if ( ! empty( $row['last_error'] ) ) {
			WP_CLI::log( 'Last error: ' . (string) $row['last_error'] );
		}
		WP_CLI::log( 'Events: ' . count( $events ) );
	}

	/**
	 * List local Order Ahead rows.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Filter by status.
	 *
	 * [--sync-status=<sync_status>]
	 * : Filter by sync status.
	 *
	 * [--limit=<number>]
	 * : Max rows (default 20, max 200).
	 *
	 * [--format=<format>]
	 * : Output format: table, json, csv. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp-ai flowhub order list --sync-status=needs_review
	 *
	 * @subcommand order list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function order_list( $args, $assoc_args ) {
		unset( $args );
		self::require_capability();
		self::load_order_classes();

		$filters = array(
			'limit' => isset( $assoc_args['limit'] ) ? min( 200, max( 1, absint( $assoc_args['limit'] ) ) ) : 20,
		);
		if ( ! empty( $assoc_args['status'] ) ) {
			$filters['status'] = sanitize_text_field( (string) $assoc_args['status'] );
		}
		if ( ! empty( $assoc_args['sync-status'] ) ) {
			$filters['sync_status'] = sanitize_key( (string) $assoc_args['sync-status'] );
		}

		$rows   = WP_MCP_AI_FlowHub_Orders_Store::list_rows( $filters );
		$format = isset( $assoc_args['format'] ) ? sanitize_key( $assoc_args['format'] ) : 'table';
		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		if ( empty( $rows ) ) {
			WP_CLI::success( 'No orders found.' );
			return;
		}

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'ID'            => (int) $row['id'],
				'External ref'  => (string) $row['external_ref'],
				'Sync status'   => (string) $row['sync_status'],
				'Status'        => (string) $row['status'],
				'Flowhub ID'    => (string) ( $row['flowhub_order_id'] ?? '' ),
				'Attempts'      => (int) $row['attempts'],
				'Created (UTC)' => (string) $row['created_at'],
			);
		}
		\WP_CLI\Utils\format_items( $format, $items, array( 'ID', 'External ref', 'Sync status', 'Status', 'Flowhub ID', 'Attempts', 'Created (UTC)' ) );
	}

	/**
	 * Refresh one order's status from Flowhub.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Local row ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp-ai flowhub order sync 12
	 *
	 * @subcommand order sync
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function order_sync( $args, $assoc_args ) {
		unset( $assoc_args );
		self::require_capability();
		self::load_order_classes();

		if ( empty( $args[0] ) ) {
			WP_CLI::error( 'Provide a local order row ID.' );
			return;
		}
		$result = WP_MCP_AI_FlowHub_Order_Service::refresh_status( absint( $args[0] ), 'cli' );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		WP_CLI::success( sprintf( 'Status: %s (changed: %s)', $result['status'], $result['changed'] ? 'yes' : 'no' ) );
	}

	/**
	 * Reconcile local rows against Flowhub orders for a location.
	 *
	 * ## OPTIONS
	 *
	 * [--location=<id>]
	 * : Location/import ID (defaults to settings).
	 *
	 * [--since=<datetime>]
	 * : Optional UTC lower bound.
	 *
	 * [--dry-run]
	 * : Preview only (default unless --confirm is passed).
	 *
	 * [--confirm]
	 * : Required for a live reconcile write.
	 *
	 * [--format=<format>]
	 * : Output format: text or json. Default: text.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp-ai flowhub order reconcile --dry-run
	 *     wp mcp-ai flowhub order reconcile --confirm
	 *
	 * @subcommand order reconcile
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function order_reconcile( $args, $assoc_args ) {
		unset( $args );
		self::require_capability();
		self::load_order_classes();

		$location = isset( $assoc_args['location'] ) ? sanitize_text_field( (string) $assoc_args['location'] ) : '';
		$since    = isset( $assoc_args['since'] ) ? sanitize_text_field( (string) $assoc_args['since'] ) : '';
		$dry_run  = isset( $assoc_args['dry-run'] ) || ! isset( $assoc_args['confirm'] );

		$result = WP_MCP_AI_FlowHub_Order_Service::reconcile( $location, $since, $dry_run );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		$format = isset( $assoc_args['format'] ) ? sanitize_key( $assoc_args['format'] ) : 'text';
		if ( 'json' === $format ) {
			WP_CLI::line( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		WP_CLI::success(
			sprintf(
				'%s reconcile: fetched=%d matched=%d external=%d flagged=%d errors=%d',
				$dry_run ? 'Dry-run' : 'Live',
				(int) $result['fetched'],
				(int) $result['matched'],
				(int) $result['imported_external'],
				(int) $result['flagged_missing'],
				(int) $result['errors']
			)
		);
	}

	/**
	 * Operator-confirmed retry of a failed or needs_review order.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Local row ID.
	 *
	 * --confirm
	 * : Required. Confirms the operator has checked Flowhub.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mcp-ai flowhub order retry 12 --confirm
	 *
	 * @subcommand order retry
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function order_retry( $args, $assoc_args ) {
		self::require_capability();
		self::load_order_classes();

		if ( empty( $args[0] ) ) {
			WP_CLI::error( 'Provide a local order row ID.' );
			return;
		}
		if ( empty( $assoc_args['confirm'] ) ) {
			WP_CLI::error( 'Re-run with --confirm after checking Flowhub.' );
			return;
		}
		$result = WP_MCP_AI_FlowHub_Order_Service::retry_now( absint( $args[0] ), 'cli' );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		WP_CLI::success( 'Order re-queued for submission.' );
	}
}

// Register commands under the canonical mcp-ai tree (class registration —
// exposes class-level help and subcommand discovery), keeping the legacy
// top-level `flowhub` names working per verb (Proposal 050 namespace
// unification).
if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_command( 'mcp-ai flowhub', 'WP_MCP_AI_FlowHub_CLI' );

	$flowhub_verbs = array(
		'status'            => 'status',
		'trigger'           => 'trigger',
		'clear-cache'       => 'clear_cache',
		'test-connection'   => 'test_connection',
		'compliance-report' => 'compliance_report',
		'low-stock-report'  => 'low_stock_report',
		'sync-log'          => 'sync_log',
	);

	foreach ( $flowhub_verbs as $flowhub_verb => $flowhub_method ) {
		WP_CLI::add_command( 'flowhub ' . $flowhub_verb, array( 'WP_MCP_AI_FlowHub_CLI', $flowhub_method ) );
	}

	// Nested Order Ahead verbs (auth test, order create/status/list/sync/reconcile/retry).
	$flowhub_nested_verbs = array(
		'auth test'       => 'auth_test',
		'order create'    => 'order_create',
		'order status'    => 'order_status',
		'order list'      => 'order_list',
		'order sync'      => 'order_sync',
		'order reconcile' => 'order_reconcile',
		'order retry'     => 'order_retry',
	);
	foreach ( $flowhub_nested_verbs as $flowhub_nested_verb => $flowhub_nested_method ) {
		WP_CLI::add_command( 'mcp-ai flowhub ' . $flowhub_nested_verb, array( 'WP_MCP_AI_FlowHub_CLI', $flowhub_nested_method ) );
	}
}
