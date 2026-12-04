<?php
/**
 * Printful Print-on-Demand AI Tool.
 *
 * Enables AI assistants to browse the Printful catalog, manage sync products,
 * create and track orders, generate mockups, and retrieve store statistics.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Pro_Tool_Printful' ) ) {

	/**
	 * Printful Print-on-Demand AI Tool.
	 *
	 * @since 1.0.0
	 */
	class WP_MCP_AI_Pro_Tool_Printful implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

		/**
		 * Event types Printful accepts in a webhook configuration.
		 *
		 * Documented at https://developers.printful.com/docs/#tag/Webhook-API.
		 *
		 * @var string[]
		 */
		const WEBHOOK_EVENT_TYPES = array(
			'package_shipped',
			'package_returned',
			'order_created',
			'order_updated',
			'order_failed',
			'order_canceled',
			'order_refunded',
			'order_put_hold',
			'order_put_hold_approval',
			'order_remove_hold',
			'product_synced',
			'product_updated',
			'product_deleted',
			'stock_updated',
		);

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'printful';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Printful (Print-on-Demand)', 'mcp-ai-wpoos-pro' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Access and manage Printful print-on-demand services. Browse the product catalog, manage store products and variants, create and track orders, generate mockups, calculate shipping rates, and view store statistics. IMPORTANT: Always call with action="list_connections" FIRST to discover available Printful connection IDs, then use those IDs in subsequent calls. WORFKLOW: Use get_catalog_products and get_catalog_variant to browse available products, create_sync_product to add products to your store, then create_order to place orders with those products.', 'mcp-ai-wpoos-pro' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_usage_guidance() {
			return array(
				'when_to_use'     => __( 'Managing Printful print-on-demand work: catalog browsing, sync products, orders, mockups (including downloading finished mockups before the 72-hour URL expiry), size guides, webhooks, shipping rates, and store stats.', 'mcp-ai-wpoos-pro' ),
				'when_not_to_use' => __( 'Managing WooCommerce or Shopify stores; use woo_products, woo_orders, or the shopify_* tools instead.', 'mcp-ai-wpoos-pro' ),
				'related_tools'   => array( 'woo_products', 'woo_orders', 'shopify_products' ),
				'notes'           => __( 'Always call with action=list_connections first to discover Printful connection IDs; create_order needs recipient and items. Use sync_source=ecommerce for a store connected to WooCommerce/Shopify and sync_source=store only for a native/manual store. The official WooCommerce plugin owns order import — do not create a second Printful order for a Woo order it already synced.', 'mcp-ai-wpoos-pro' ),
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'action'            => array(
						'type'        => 'string',
						'description' => __( 'The action to perform. IMPORTANT: Always call with "list_connections" FIRST to discover available connection IDs.', 'mcp-ai-wpoos-pro' ),
						'enum'        => array(
							'list_connections',
							'get_catalog_products',
							'get_catalog_product',
							'get_catalog_variant',
							'get_size_guide',
							'get_categories',
							'get_countries',
							'get_sync_products',
							'create_sync_product',
							'get_sync_product',
							'update_sync_product',
							'delete_sync_product',
							'get_orders',
							'create_order',
							'get_order',
							'update_order',
							'cancel_order',
							'confirm_order',
							'estimate_costs',
							'get_shipping_rates',
							'get_stores',
							'get_webhooks',
							'register_webhook',
							'unregister_webhook',
							'get_statistics',
							'get_warehouse_products',
							'create_mockup_task',
							'get_mockup_task',
							'download_mockups',
						),
						'default'     => 'list_connections',
					),
					'connection_id'     => array(
						'type'        => 'string',
						'description' => __( 'REQUIRED (except for list_connections action). The Printful connection ID obtained from calling list_connections first.', 'mcp-ai-wpoos-pro' ),
					),
					// Catalog filters.
					'category_id'       => array(
						'type'        => 'integer',
						'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
						'description' => __( 'Filter products by Printful category ID. Use get_categories to discover available category IDs.', 'mcp-ai-wpoos-pro' ),
					),
					'product_id'        => array(
						'type'        => 'integer',
						'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
						'description' => __( 'Printful product ID for catalog lookups.', 'mcp-ai-wpoos-pro' ),
					),
					'variant_id'        => array(
						'type'        => 'integer',
						'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
						'description' => __( 'Printful variant ID for variant lookups.', 'mcp-ai-wpoos-pro' ),
					),
					'unit'              => array(
						'type'        => 'string',
						'enum'        => array( 'inches', 'cm' ),
						'description' => __( 'Measurement unit for get_size_guide. Omit for the Printful store default.', 'mcp-ai-wpoos-pro' ),
					),
					'sync_product_id'   => array(
						'type'        => array( 'string', 'integer' ),
						'description' => __( 'Sync product ID (numeric) or external ID (prefixed with @).', 'mcp-ai-wpoos-pro' ),
					),
					'sync_variant_id'   => array(
						'type'        => array( 'string', 'integer' ),
						'description' => __( 'Sync variant ID (numeric) or external ID (prefixed with @).', 'mcp-ai-wpoos-pro' ),
					),
					'order_id'          => array(
						'type'        => array( 'string', 'integer' ),
						'description' => __( 'Order ID (numeric) or external ID (prefixed with @).', 'mcp-ai-wpoos-pro' ),
					),
					'status'            => array(
						'type'        => 'string',
						'description' => __( 'Filter orders by status (draft, pending, failed, canceled, inprocess, onhold, partial, fulfilled).', 'mcp-ai-wpoos-pro' ),
					),
					'product_status'    => array(
						'type'        => 'string',
						'description' => __( 'Filter sync products by status (all, synced, unsynced, ignored, imported, discontinued, out_of_stock).', 'mcp-ai-wpoos-pro' ),
					),
					'sync_source'       => array(
						'type'        => 'string',
						'enum'        => array( 'store', 'ecommerce' ),
						'default'     => 'store',
						'description' => __( 'Which Printful product resource to read. Use "ecommerce" for a store connected to WooCommerce or another platform; "store" for a native/manual store. The wrong one returns an API error for the store type.', 'mcp-ai-wpoos-pro' ),
					),
					'offset'            => array(
						'type'        => 'integer',
						'description' => __( 'Pagination offset (default: 0).', 'mcp-ai-wpoos-pro' ),
						'default'     => 0,
					),
					'limit'             => array(
						'type'        => 'integer',
						'description' => __( 'Number of items per page (default: 10, max: 100).', 'mcp-ai-wpoos-pro' ),
						'default'     => 10,
						'minimum'     => 1,
						'maximum'     => 100,
					),
					// Order creation / data payloads.
					'order_data'        => array(
						'type'        => 'object',
						'description' => __( 'Order data for create_order, update_order, or estimate_costs. Must include recipient and items. See Printful API docs for full field reference.', 'mcp-ai-wpoos-pro' ),
					),
					'sync_product_data' => array(
						'type'        => 'object',
						'description' => __( 'Product data for create_sync_product or update_sync_product. Must include sync_product and sync_variants. See Printful API docs.', 'mcp-ai-wpoos-pro' ),
					),
					'shipping_data'     => array(
						'type'        => 'object',
						'description' => __( 'Shipping rate calculation data. Must include recipient (with country_code) and items.', 'mcp-ai-wpoos-pro' ),
					),
					'mockup_data'       => array(
						'type'        => 'object',
						'description' => __( 'Mockup generation data. Must include variant_ids and files.', 'mcp-ai-wpoos-pro' ),
					),
					'task_key'          => array(
						'type'        => 'string',
						'description' => __( 'Mockup generation task key returned by create_mockup_task.', 'mcp-ai-wpoos-pro' ),
					),
					'max_mockups'       => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 20,
						'default'     => 10,
						'description' => __( 'Maximum mockups to download for download_mockups (default 10, max 20). Printful mockup URLs expire after 72 hours.', 'mcp-ai-wpoos-pro' ),
					),
					'attach_to_product' => array(
						'type'        => 'integer',
						'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
						'description' => __( 'WooCommerce product ID to attach downloaded mockups to (optional).', 'mcp-ai-wpoos-pro' ),
					),
					'set_featured'      => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'When true, set the first downloaded mockup as the product image if the product has none.', 'mcp-ai-wpoos-pro' ),
					),
					'webhook_url'       => array(
						'type'        => 'string',
						'description' => __( 'Receiver URL for register_webhook. Defaults to this site\'s built-in Printful webhook endpoint.', 'mcp-ai-wpoos-pro' ),
					),
					'webhook_types'     => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => __( 'Event types for register_webhook. Default: package_shipped, package_returned, order_failed, order_canceled, order_refunded, product_updated, product_deleted.', 'mcp-ai-wpoos-pro' ),
					),
					'webhook_params'    => array(
						'type'        => 'object',
						'description' => __( 'Extra webhook params, e.g. { "stock_updated": { "product_ids": [9001] } }. Required by Printful for stock_updated.', 'mcp-ai-wpoos-pro' ),
					),
					// Order flags.
					'confirm'           => array(
						'type'        => 'boolean',
						'description' => __( 'When true, auto-confirms the order for fulfillment instead of creating a draft. Default: false.', 'mcp-ai-wpoos-pro' ),
						'default'     => false,
					),
					// Statistics.
					'date_from'         => array(
						'type'        => 'string',
						'description' => __( 'Start date for statistics in Y-m-d format (e.g. 2024-01-01).', 'mcp-ai-wpoos-pro' ),
					),
					'date_to'           => array(
						'type'        => 'string',
						'description' => __( 'End date for statistics in Y-m-d format (e.g. 2024-01-31). Max 6 months range.', 'mcp-ai-wpoos-pro' ),
					),
					'report_types'      => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => __( 'Report types for statistics (e.g. ["sales_and_costs", "profit"]). Available: sales_and_costs, sales_and_costs_summary, printful_costs, profit, total_paid_orders, costs_by_amount, costs_by_product, costs_by_variant, average_fulfillment_time.', 'mcp-ai-wpoos-pro' ),
					),
					'currency'          => array(
						'type'        => 'string',
						'description' => __( '3-letter currency code for statistics (e.g. USD, EUR).', 'mcp-ai-wpoos-pro' ),
					),
				),
				'required'             => array( 'action' ),
				'additionalProperties' => false,
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_required_capability() {
			return 'edit_posts';
		}

		/**
		 * Execute the tool.
		 *
		 * @param array $arguments Tool arguments.
		 * @param array $context   Execution context including user_id.
		 * @return array|WP_Error Tool results or error.
		 */
		public function execute( array $arguments = array(), array $context = array() ) {
			$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
			$action  = isset( $arguments['action'] ) ? sanitize_key( $arguments['action'] ) : 'list_connections';

			// Check user permissions.
			if ( ! $user_id || ! user_can( $user_id, 'edit_posts' ) ) {
				return new WP_Error(
					'wp_mcp_ai_forbidden',
					__( 'You do not have permission to access Printful services.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 403 )
				);
			}

			if ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
				return new WP_Error(
					'wp_mcp_ai_wrong_site',
					__( 'You do not have access to this site.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 403 )
				);
			}

			// Handle listing connections (no connection_id needed).
			if ( 'list_connections' === $action ) {
				return $this->list_connections( $context );
			}

			// Get connection.
			$connection_id = isset( $arguments['connection_id'] ) ? sanitize_key( $arguments['connection_id'] ) : '';

			if ( empty( $connection_id ) ) {
				return new WP_Error(
					'wp_mcp_ai_pro_missing_connection',
					sprintf(
						/* translators: %s: action name */
						__( 'Connection ID is required for action "%s". Call list_connections first to discover available Printful connections.', 'mcp-ai-wpoos-pro' ),
						$action
					),
					array( 'status' => 400 )
				);
			}

			$connection = WP_MCP_AI_Pro_Remote_Site_Manager::get_connection( $connection_id );

			if ( null === $connection ) {
				return new WP_Error(
					'wp_mcp_ai_pro_invalid_connection',
					sprintf(
						/* translators: %s: connection ID */
						__( 'Invalid connection ID "%s". Use list_connections to discover available connections.', 'mcp-ai-wpoos-pro' ),
						$connection_id
					),
					array( 'status' => 404 )
				);
			}

			if ( empty( $connection['enabled'] ) ) {
				return new WP_Error(
					'wp_mcp_ai_pro_disabled_connection',
					sprintf(
						/* translators: %s: connection name */
						__( 'Connection "%s" is disabled. Please enable it in the WordPress admin under NV oOS → Remote Sites.', 'mcp-ai-wpoos-pro' ),
						isset( $connection['name'] ) ? $connection['name'] : $connection_id
					),
					array( 'status' => 403 )
				);
			}

			// Check if this connection is enabled for the current assistant.
			if ( ! $this->is_connection_enabled_for_assistant( $connection_id, $context ) ) {
				return new WP_Error(
					'wp_mcp_ai_pro_connection_not_enabled',
					sprintf(
						/* translators: %s: connection name */
						__( 'Connection "%s" is not enabled for this assistant. Please enable it in the assistant editor under Remote Site Connections.', 'mcp-ai-wpoos-pro' ),
						isset( $connection['name'] ) ? $connection['name'] : $connection_id
					),
					array( 'status' => 403 )
				);
			}

			// Ensure the client is loaded.
			if ( ! class_exists( 'WP_MCP_AI_Printful_Client' ) ) {
				require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-printful-client.php';
			}

			$client = new WP_MCP_AI_Printful_Client( $connection_id );

			// Rate limiting is per Printful account (connection), inside the
			// client — Printful meters the token, not the WordPress user.
			if ( ! $client->check_rate_limit() ) {
				return new WP_Error(
					'wp_mcp_ai_pro_rate_limited',
					__( 'Rate limit exceeded for Printful API requests. Please wait before making more requests.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 429 )
				);
			}

			// Route to appropriate handler.
			switch ( $action ) {
				case 'get_catalog_products':
					return $client->get_catalog_products( $this->build_catalog_options( $arguments ) );

				case 'get_catalog_product':
					return $client->get_catalog_product( absint( $arguments['product_id'] ?? 0 ) );

				case 'get_catalog_variant':
					return $client->get_catalog_variant( absint( $arguments['variant_id'] ?? 0 ) );

				case 'get_size_guide':
					return $client->get_product_size_guide(
						absint( $arguments['product_id'] ?? 0 ),
						isset( $arguments['unit'] ) ? sanitize_key( $arguments['unit'] ) : ''
					);

				case 'get_categories':
					return $client->get_categories();

				case 'get_countries':
					return $client->get_countries();

				case 'get_sync_products':
					$options             = $this->build_pagination_options( $arguments, 'product_status', 'status' );
					$options['platform'] = isset( $arguments['sync_source'] ) ? sanitize_key( $arguments['sync_source'] ) : 'store';
					return $client->get_sync_products( $options );

				case 'create_sync_product':
					return $client->create_sync_product( $arguments['sync_product_data'] ?? array() );

				case 'get_sync_product':
					return $client->get_sync_product(
						$arguments['sync_product_id'] ?? '',
						isset( $arguments['sync_source'] ) ? sanitize_key( $arguments['sync_source'] ) : 'store'
					);

				case 'update_sync_product':
					return $client->update_sync_product(
						$arguments['sync_product_id'] ?? '',
						$arguments['sync_product_data'] ?? array()
					);

				case 'delete_sync_product':
					return $client->delete_sync_product( $arguments['sync_product_id'] ?? '' );

				case 'get_orders':
					return $client->get_orders( $this->build_pagination_options( $arguments, 'status', 'status' ) );

				case 'create_order':
					return $client->create_order(
						$arguments['order_data'] ?? array(),
						! empty( $arguments['confirm'] )
					);

				case 'get_order':
					return $client->get_order( $arguments['order_id'] ?? '' );

				case 'update_order':
					return $client->update_order(
						$arguments['order_id'] ?? '',
						$arguments['order_data'] ?? array(),
						! empty( $arguments['confirm'] )
					);

				case 'cancel_order':
					return $client->cancel_order( $arguments['order_id'] ?? '' );

				case 'confirm_order':
					return $client->confirm_order( $arguments['order_id'] ?? '' );

				case 'estimate_costs':
					return $client->estimate_costs( $arguments['order_data'] ?? array() );

				case 'get_shipping_rates':
					return $client->get_shipping_rates( $arguments['shipping_data'] ?? array() );

				case 'get_stores':
					return $client->get_stores();

				case 'get_webhooks':
					return $client->get_webhooks();

				case 'register_webhook':
					return $this->register_webhook( $client, $arguments );

				case 'unregister_webhook':
					return $client->delete_webhooks();

				case 'get_statistics':
					return $client->get_statistics(
						array(
							'date_from'    => $arguments['date_from'] ?? '',
							'date_to'      => $arguments['date_to'] ?? '',
							'currency'     => $arguments['currency'] ?? '',
							'report_types' => $arguments['report_types'] ?? array(),
						)
					);

				case 'get_warehouse_products':
					return $client->get_warehouse_products( $this->build_pagination_options( $arguments ) );

				case 'create_mockup_task':
					return $client->create_mockup_task(
						absint( $arguments['product_id'] ?? 0 ),
						$arguments['mockup_data'] ?? array()
					);

				case 'get_mockup_task':
					return $client->get_mockup_task( $arguments['task_key'] ?? '' );

				case 'download_mockups':
					return $this->download_mockups( $client, $arguments );

				default:
					return new WP_Error(
						'wp_mcp_ai_pro_invalid_action',
						sprintf(
							/* translators: %s: action name */
							__( 'Unknown action "%s" for Printful tool.', 'mcp-ai-wpoos-pro' ),
							$action
						),
						array( 'status' => 400 )
					);
			}
		}

		/**
		 * List available Printful connections.
		 *
		 * @param array $context Execution context.
		 * @return array Connection list.
		 */
		protected function list_connections( $context ) {
			$all_connections = WP_MCP_AI_Pro_Remote_Site_Manager::get_all_connections();

			$connections = array();
			foreach ( $all_connections as $conn_id => $conn ) {
				if (
					isset( $conn['connection_type'] )
					&& 'printful' === $conn['connection_type']
					&& ! empty( $conn['enabled'] )
				) {
					// Check assistant access.
					if ( ! $this->is_connection_enabled_for_assistant( $conn_id, $context ) ) {
						continue;
					}

					$connections[] = array(
						'id'       => $conn_id,
						'name'     => isset( $conn['name'] ) ? $conn['name'] : $conn_id,
						'url'      => isset( $conn['url'] ) ? $conn['url'] : 'https://api.printful.com',
						'store_id' => isset( $conn['store_id'] ) ? $conn['store_id'] : '',
					);
				}
			}

			return array( 'connections' => $connections );
		}

		/**
		 * Check if the connection is enabled for the current assistant.
		 *
		 * @param string $connection_id Connection ID.
		 * @param array  $context       Execution context.
		 * @return bool
		 */
		protected function is_connection_enabled_for_assistant( $connection_id, $context ) {
			if ( empty( $context['assistant_id'] ) ) {
				return true; // No assistant context — allow (direct tool call).
			}

			$assistant_id        = absint( $context['assistant_id'] );
			$enabled_connections = get_post_meta( $assistant_id, '_wp_mcp_ai_pro_remote_connections', true );

			if ( ! is_array( $enabled_connections ) ) {
				return true; // No restrictions configured.
			}

			return in_array( $connection_id, $enabled_connections, true );
		}

		/**
		 * Configure the store webhook.
		 *
		 * Printful allows one URL per store, so this replaces any existing
		 * configuration. With no `webhook_url`, the plugin's own verified receiver
		 * is used.
		 *
		 * @param WP_MCP_AI_Printful_Client $client    Client.
		 * @param array                     $arguments Tool arguments.
		 * @return array|WP_Error
		 */
		protected function register_webhook( $client, $arguments ) {
			$url = isset( $arguments['webhook_url'] ) ? esc_url_raw( $arguments['webhook_url'] ) : '';

			if ( '' === $url && class_exists( 'WP_MCP_AI_Printful_Webhook' ) ) {
				$url = WP_MCP_AI_Printful_Webhook::get_endpoint_url();
			}

			if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
				return new WP_Error(
					'wp_mcp_ai_pro_printful_webhook_url',
					__( 'A webhook URL is required and must use https.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 400 )
				);
			}

			$default_types = array(
				'package_shipped',
				'package_returned',
				'order_failed',
				'order_canceled',
				'order_refunded',
				'product_updated',
				'product_deleted',
			);

			$types = $default_types;
			if ( isset( $arguments['webhook_types'] ) && is_array( $arguments['webhook_types'] ) ) {
				$requested = array_map( 'sanitize_key', $arguments['webhook_types'] );
				$types     = array_values( array_intersect( $requested, self::WEBHOOK_EVENT_TYPES ) );
			}

			if ( empty( $types ) ) {
				return new WP_Error(
					'wp_mcp_ai_pro_printful_webhook_types',
					__( 'At least one valid Printful webhook event type is required.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 400 )
				);
			}

			$payload = array(
				'url'   => $url,
				'types' => $types,
			);

			// Printful requires product ids for stock_updated; pass only that
			// shape through rather than an arbitrary object.
			if ( isset( $arguments['webhook_params']['stock_updated']['product_ids'] ) && is_array( $arguments['webhook_params']['stock_updated']['product_ids'] ) ) {
				$payload['params'] = array(
					'stock_updated' => array(
						'product_ids' => array_values( array_filter( array_map( 'absint', $arguments['webhook_params']['stock_updated']['product_ids'] ) ) ),
					),
				);
			}

			return $client->set_webhooks( $payload );
		}

		/**
		 * Download finished mockups and attach them to a product.
		 *
		 * Printful mockup URLs expire after 72 hours, so a task result is not a
		 * durable asset. This copies the files into the media library.
		 *
		 * @param WP_MCP_AI_Printful_Client $client    Client.
		 * @param array                     $arguments Tool arguments.
		 * @return array|WP_Error
		 */
		protected function download_mockups( $client, $arguments ) {
			$task_key = isset( $arguments['task_key'] ) ? sanitize_text_field( $arguments['task_key'] ) : '';

			if ( '' === $task_key ) {
				return new WP_Error(
					'wp_mcp_ai_pro_printful_missing_task',
					__( 'A mockup task key is required.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 400 )
				);
			}

			$task = $client->get_mockup_task( $task_key );
			if ( is_wp_error( $task ) ) {
				return $task;
			}

			$status = isset( $task['status'] ) ? sanitize_key( $task['status'] ) : '';
			if ( 'completed' !== $status ) {
				return new WP_Error(
					'wp_mcp_ai_pro_printful_mockup_not_ready',
					__( 'The mockup task has not completed yet. Poll get_mockup_task and retry.', 'mcp-ai-wpoos-pro' ),
					array(
						'status'      => 409,
						'task_status' => $status,
					)
				);
			}

			$mockups = isset( $task['mockups'] ) && is_array( $task['mockups'] ) ? $task['mockups'] : array();
			$max     = max( 1, min( 20, absint( $arguments['max_mockups'] ?? 10 ) ) );
			$product = absint( $arguments['attach_to_product'] ?? 0 );
			$feature = ! empty( $arguments['set_featured'] );
			$saved   = array();
			$skipped = array();

			foreach ( array_slice( $mockups, 0, $max ) as $mockup ) {
				$url = isset( $mockup['mockup_url'] ) ? esc_url_raw( $mockup['mockup_url'] ) : '';
				if ( '' === $url || ! $this->is_printful_asset_url( $url ) ) {
					$skipped[] = $url ? $url : 'missing-url';
					continue;
				}

				$attachment_id = $this->sideload_mockup( $url, $product, $task_key );
				if ( is_wp_error( $attachment_id ) ) {
					$skipped[] = $url;
					continue;
				}

				$saved[] = array(
					'attachment_id' => $attachment_id,
					'url'           => $url,
					'placement'     => isset( $mockup['placement'] ) ? sanitize_text_field( $mockup['placement'] ) : '',
				);
			}

			if ( $product && $feature && ! empty( $saved ) && ! get_post_thumbnail_id( $product ) ) {
				set_post_thumbnail( $product, $saved[0]['attachment_id'] );
			}

			return array(
				'task_key'     => $task_key,
				'downloaded'   => count( $saved ),
				'skipped'      => count( $skipped ),
				'attachments'  => $saved,
				'skipped_urls' => $skipped,
			);
		}

		/**
		 * Allow only Printful-hosted mockup assets (SSRF guard).
		 *
		 * @param string $url URL.
		 * @return bool
		 */
		protected function is_printful_asset_url( $url ) {
			$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
			$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

			if ( 'https' !== $scheme || '' === $host ) {
				return false;
			}

			$exact = array(
				'files.cdn.printful.com',
				'printful-upload.s3-accelerate.amazonaws.com',
				'printful-mockups-dev.s3.amazonaws.com',
			);

			if ( in_array( $host, $exact, true ) ) {
				return true;
			}

			return 1 === preg_match( '/\.printful\.(?:com|dev)$/', $host );
		}

		/**
		 * Copy one remote mockup into the media library.
		 *
		 * @param string $url        Source URL.
		 * @param int    $product_id Optional parent product.
		 * @param string $task_key   Mockup task key.
		 * @return int|WP_Error Attachment ID.
		 */
		protected function sideload_mockup( $url, $product_id, $task_key ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';

			$tmp = download_url( $url, 30 );
			if ( is_wp_error( $tmp ) ) {
				return $tmp;
			}

			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$name = sanitize_file_name( wp_basename( $path ) );
			if ( '' === $name || 1 !== preg_match( '/\.(?:png|jpe?g|webp)$/i', $name ) ) {
				$name = 'printful-mockup-' . substr( md5( $url ), 0, 12 ) . '.png';
			}

			$file = array(
				'name'     => $name,
				'tmp_name' => $tmp,
			);

			$attachment_id = media_handle_sideload( $file, $product_id, __( 'Printful mockup', 'mcp-ai-wpoos-pro' ) );

			if ( is_wp_error( $attachment_id ) ) {
				if ( file_exists( $tmp ) ) {
					wp_delete_file( $tmp );
				}
				return $attachment_id;
			}

			update_post_meta( $attachment_id, '_printful_mockup', 1 );
			update_post_meta( $attachment_id, '_printful_mockup_task', sanitize_text_field( $task_key ) );

			return (int) $attachment_id;
		}

		/**
		 * Build catalog query options from arguments.
		 *
		 * @param array $arguments Tool arguments.
		 * @return array
		 */
		protected function build_catalog_options( $arguments ) {
			$options = array();
			if ( ! empty( $arguments['category_id'] ) ) {
				$options['category_id'] = absint( $arguments['category_id'] );
			}
			return $options;
		}

		/**
		 * Build pagination options from arguments.
		 *
		 * @param array  $arguments   Tool arguments.
		 * @param string $status_key  Key for status in arguments.
		 * @param string $status_out  Key for status in options output.
		 * @return array
		 */
		protected function build_pagination_options( $arguments, $status_key = '', $status_out = 'status' ) {
			$options = array();

			if ( $status_key && ! empty( $arguments[ $status_key ] ) ) {
				$options[ $status_out ] = sanitize_key( $arguments[ $status_key ] );
			}
			if ( isset( $arguments['offset'] ) ) {
				$options['offset'] = absint( $arguments['offset'] );
			}
			if ( isset( $arguments['limit'] ) ) {
				$options['limit'] = max( 1, min( 100, absint( $arguments['limit'] ) ) );
			}

			return $options;
		}
	}
}
