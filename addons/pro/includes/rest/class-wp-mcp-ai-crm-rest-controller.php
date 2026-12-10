<?php
/**
 * CRM REST Controller
 *
 * Exposes CRM contacts, deals, and pipeline data via REST API for
 * the Toolkit Shell SPA (table/kanban views) and external integrations.
 *
 * Routes:
 *   GET  /mcp-ai-pro/v1/crm/contacts
 *   GET  /mcp-ai-pro/v1/crm/contacts/{id}
 *   GET  /mcp-ai-pro/v1/crm/deals
 *   GET  /mcp-ai-pro/v1/crm/deals/{id}
 *   GET  /mcp-ai-pro/v1/crm/pipeline  (aggregated pipeline stats)
 *   GET  /mcp-ai-pro/v1/crm/kpis      (key performance indicators)
 *
 * @package WP_MCP_AI_Pro
 * @since 1.1.24
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRM REST Controller.
 */
class WP_MCP_AI_CRM_REST_Controller {

	/**
	 * REST namespace — matches toolkit-spa manifest.
	 */
	const REST_NAMESPACE = 'mcp-ai-pro/v1';

	/**
	 * Singleton.
	 *
	 * @var WP_MCP_AI_CRM_REST_Controller|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return WP_MCP_AI_CRM_REST_Controller
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook setup.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		// Contacts — collection & single.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/contacts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_contacts' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->get_collection_args(),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/contacts/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_contact' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// Contact 360 — merged timeline, attribution and the contact's deals.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/contacts/(?P<id>\d+)/timeline',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_contact_timeline' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id'        => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
						'types'     => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'channels'  => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'direction' => array(
							'default'           => 'all',
							'sanitize_callback' => 'sanitize_key',
						),
						'date_from' => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'date_to'   => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'cursor'    => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'limit'     => array(
							'default'           => 50,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/contacts/(?P<id>\d+)/attribution',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_contact_attribution' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/contacts/(?P<id>\d+)/deals',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_contact_deals' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// Inbox — grouped conversations, threads, gated replies and seen state.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/conversations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_conversations' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'search'   => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'channel'  => array( 'sanitize_callback' => 'sanitize_key' ),
						'page'     => array(
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'default'           => 50,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/conversations/(?P<id>\d+)/messages',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_conversation_messages' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id'      => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
						'channel' => array( 'sanitize_callback' => 'sanitize_key' ),
						'limit'   => array(
							'default'           => 50,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/conversations/(?P<id>\d+)/reply',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'reply_to_conversation' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id'             => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
						'channel'        => array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => function ( $param ) {
								return is_string( $param ) && '' !== $param;
							},
						),
						'message'        => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_string( $param ) && '' !== trim( $param );
							},
						),
						'subject'        => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'allow_template' => array( 'sanitize_callback' => 'rest_sanitize_boolean' ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/conversations/(?P<id>\d+)/seen',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'mark_conversation_seen' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id'      => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
						'channel' => array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => function ( $param ) {
								return is_string( $param ) && '' !== $param;
							},
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/inbox/unread',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_inbox_unread' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// Segments and campaigns — thin wrappers over the 194 tools.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/segments',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_segments' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'limit'  => array(
							'default'           => 50,
							'sanitize_callback' => 'absint',
						),
						'offset' => array(
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_segment' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/segments/(?P<id>[A-Za-z0-9_\-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_segment' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/segments/(?P<id>[A-Za-z0-9_\-]+)/preview',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'preview_segment' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'limit'    => array(
							'default'           => 10,
							'sanitize_callback' => 'absint',
						),
						'max_scan' => array(
							'default'           => 2000,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// The static capabilities route must register before the id route.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/campaigns/capabilities',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_campaign_capabilities' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/campaigns',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_campaigns' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'limit'  => array(
							'default'           => 50,
							'sanitize_callback' => 'absint',
						),
						'offset' => array(
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_campaign' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/campaigns/(?P<id>[A-Za-z0-9_\-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_campaign' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/campaigns/(?P<id>[A-Za-z0-9_\-]+)/transition',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'transition_campaign' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'to' => array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/campaigns/(?P<id>[A-Za-z0-9_\-]+)/performance',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_campaign_performance' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'include_snapshot' => array( 'sanitize_callback' => 'rest_sanitize_boolean' ),
					),
				),
			)
		);

		// Deals — collection & single.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/deals',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_deals' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->get_collection_args(),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/deals/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_deal' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// Companies — collection & single.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/companies',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_companies' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => $this->get_collection_args(),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/companies/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_company' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// Deal stage transition — the pipeline board's one write.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/deals/(?P<id>\d+)/stage',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_deal_stage' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'id'    => array(
							'required'          => true,
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ) && (int) $param > 0;
							},
							'sanitize_callback' => 'absint',
						),
						'stage' => array(
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => function ( $param ) {
								return is_string( $param ) && '' !== $param;
							},
						),
					),
				),
			)
		);

		// Home cockpit — one request backs the CRM workspace landing page.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/overview',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_overview' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'stale_days'  => array( 'sanitize_callback' => 'absint' ),
						'window_days' => array( 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);

		// Pipeline — aggregated view.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/pipeline',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_pipeline' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		// KPIs — high-level metrics.
		register_rest_route(
			self::REST_NAMESPACE,
			'/crm/kpis',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_kpis' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * Permission check: require edit_posts capability.
	 *
	 * @return bool|WP_Error
	 */
	public function check_permission() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to access CRM data.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}
		return true;
	}

	/**
	 * Get collection query args shared by contacts and deals.
	 *
	 * @return array
	 */
	private function get_collection_args() {
		return array(
			'page'     => array(
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'default'           => 20,
				'sanitize_callback' => 'absint',
			),
			'search'   => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby'  => array(
				'default'           => 'date',
				'sanitize_callback' => 'sanitize_key',
				'validate_callback' => array( $this, 'validate_orderby' ),
			),
			'order'    => array(
				'default'           => 'desc',
				'sanitize_callback' => 'sanitize_key',
				'validate_callback' => array( $this, 'validate_order' ),
			),
		);
	}

	/**
	 * Validate an orderby value against the supported allowlist.
	 *
	 * WP_Query would ignore an unknown value and fall back to the default, but
	 * silently discarding a client's sort request hides the contract. Reject
	 * unsupported values explicitly so callers get a 400 instead.
	 *
	 * @param mixed $value Requested orderby value.
	 * @return bool
	 */
	public function validate_orderby( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}

		return array_key_exists(
			strtolower( $value ),
			array(
				'date'     => true,
				'id'       => true,
				'title'    => true,
				'modified' => true,
			)
		);
	}

	/**
	 * Validate an order value.
	 *
	 * @param mixed $value Requested order value.
	 * @return bool
	 */
	public function validate_order( $value ) {
		return is_string( $value ) && in_array( strtolower( $value ), array( 'asc', 'desc' ), true );
	}

	/**
	 * GET /crm/contacts — list contacts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_contacts( $request ) {
		$args = array(
			'post_type'      => array( 'mcp_ai_lead' ),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => $request->get_param( 'per_page' ),
			'paged'          => $request->get_param( 'page' ),
			'orderby'        => $request->get_param( 'orderby' ),
			'order'          => $request->get_param( 'order' ),
		);

		if ( $request->get_param( 'search' ) ) {
			$args['s'] = $request->get_param( 'search' );
		}

		$query    = new WP_Query( $args );
		$items    = array();
		$post_ids = wp_list_pluck( $query->posts, 'ID' );

		// Batch-load all post meta to avoid N+1 queries.
		$meta_cache = array();
		foreach ( $post_ids as $pid ) {
			$meta_cache[ $pid ] = get_post_meta( $pid );
		}

		foreach ( $query->posts as $post ) {
			$meta    = $meta_cache[ $post->ID ] ?? array();
			$items[] = $this->hydrate_contact( $post, $meta );
		}

		$response = rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $query->found_posts,
				'page'     => (int) $args['paged'],
				'per_page' => (int) $args['posts_per_page'],
			)
		);
		$response->header( 'X-WP-Total', (int) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (int) $query->max_num_pages );

		return $response;
	}

	/**
	 * GET /crm/contacts/{id} — single contact.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_contact( $request ) {
		$post = get_post( $request->get_param( 'id' ) );

		if ( ! $post || 'mcp_ai_lead' !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Contact not found.', 'mcp-ai-wpoos-pro' ), array( 'status' => 404 ) );
		}

		$meta = get_post_meta( $post->ID );

		return rest_ensure_response( $this->hydrate_contact( $post, $meta ) );
	}

	/**
	 * GET /crm/contacts/{id}/timeline — merged, paginated contact history.
	 *
	 * Delegates to the canonical Get Contact Timeline tool, which supplies the
	 * WordPress sources to the shared lib/core aggregator. A failing source is
	 * reported in `source_errors`, not thrown.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_contact_timeline( $request ) {
		$contact = $this->resolve_contact( $request );

		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		if ( ! class_exists( 'WP_MCP_AI_Tool_Get_Contact_Timeline' ) ) {
			return new WP_Error(
				'tool_unavailable',
				__( 'The contact timeline engine is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		$direction = sanitize_key( (string) $request->get_param( 'direction' ) );

		$tool   = new WP_MCP_AI_Tool_Get_Contact_Timeline();
		$result = $tool->execute(
			array(
				'contact_id' => $contact->ID,
				'types'      => $this->csv_list( $request->get_param( 'types' ) ),
				'channels'   => $this->csv_list( $request->get_param( 'channels' ) ),
				'direction'  => '' !== $direction ? $direction : 'all',
				'date_from'  => (string) $request->get_param( 'date_from' ),
				'date_to'    => (string) $request->get_param( 'date_to' ),
				'cursor'     => (string) $request->get_param( 'cursor' ),
				'limit'      => absint( $request->get_param( 'limit' ) ),
			),
			array( 'user_id' => get_current_user_id() )
		);

		if ( is_wp_error( $result ) ) {
			return $this->tool_error( $result );
		}

		return rest_ensure_response( $result['data'] ?? array() );
	}

	/**
	 * GET /crm/contacts/{id}/attribution — first and last touch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_contact_attribution( $request ) {
		$contact = $this->resolve_contact( $request );

		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		if ( ! class_exists( 'WP_MCP_AI_Tool_Get_Crm_Attribution' ) ) {
			return new WP_Error(
				'tool_unavailable',
				__( 'The CRM attribution engine is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		$tool   = new WP_MCP_AI_Tool_Get_Crm_Attribution();
		$result = $tool->execute(
			array( 'contact_id' => $contact->ID ),
			array( 'user_id' => get_current_user_id() )
		);

		if ( is_wp_error( $result ) ) {
			return $this->tool_error( $result );
		}

		return rest_ensure_response( $result['data'] ?? array() );
	}

	/**
	 * GET /crm/contacts/{id}/deals — deals linked to one contact.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_contact_deals( $request ) {
		$contact = $this->resolve_contact( $request );

		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		$deal_ids = get_posts(
			array(
				'post_type'      => 'mcp_ai_deal',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Deals link through three key families; any may carry the contact.
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'   => 'lead_id',
						'value' => $contact->ID,
						'type'  => 'NUMERIC',
					),
					array(
						'key'   => '_lead_id',
						'value' => $contact->ID,
						'type'  => 'NUMERIC',
					),
					array(
						'key'   => 'contact_id',
						'value' => $contact->ID,
						'type'  => 'NUMERIC',
					),
				),
			)
		);

		$items = array();
		foreach ( $deal_ids as $deal_id ) {
			$deal = get_post( $deal_id );
			if ( $deal ) {
				$items[] = $this->hydrate_deal( $deal, false );
			}
		}

		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => count( $items ),
			)
		);
	}

	/**
	 * Resolve the `id` parameter to a contact post or a 404.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Post|WP_Error
	 */
	private function resolve_contact( $request ) {
		$post = get_post( absint( $request->get_param( 'id' ) ) );

		if ( ! $post || 'mcp_ai_lead' !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Contact not found.', 'mcp-ai-wpoos-pro' ), array( 'status' => 404 ) );
		}

		return $post;
	}

	/**
	 * Normalise a comma-separated or array query argument to a slug list.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	private function csv_list( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$list = array();
		foreach ( $value as $item ) {
			if ( is_scalar( $item ) ) {
				$clean = sanitize_key( (string) $item );
				if ( '' !== $clean ) {
					$list[] = $clean;
				}
			}
		}

		return array_values( array_unique( $list ) );
	}

	/**
	 * Map a tool WP_Error onto an HTTP status.
	 *
	 * @param WP_Error $error Tool error.
	 * @return WP_Error
	 */
	private function tool_error( $error ) {
		$code = $error->get_error_code();

		if ( 'forbidden' === $code ) {
			$status = 403;
		} elseif ( 'item_not_found' === $code || 'not_found' === $code ) {
			$status = 404;
		} elseif ( 'unavailable' === $code || 'timeline_unavailable' === $code ) {
			$status = 503;
		} else {
			$status = 422;
		}

		// Keep the tool's field-level payload (validation errors, gate codes)
		// so the console can render them instead of a generic failure.
		$data            = $error->get_error_data();
		$extra           = is_array( $data ) ? $data : array();
		$extra['status'] = $status;

		return new WP_Error( $code, $error->get_error_message(), $extra );
	}

	/**
	 * GET /crm/conversations — grouped inbox list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_conversations( $request ) {
		if ( ! class_exists( 'WP_MCP_AI_CRM_Inbox' ) ) {
			return new WP_Error(
				'inbox_unavailable',
				__( 'The inbox read model is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		return rest_ensure_response(
			WP_MCP_AI_CRM_Inbox::conversations(
				array(
					'search'   => (string) $request->get_param( 'search' ),
					'channel'  => (string) $request->get_param( 'channel' ),
					'page'     => absint( $request->get_param( 'page' ) ),
					'per_page' => absint( $request->get_param( 'per_page' ) ),
				)
			)
		);
	}

	/**
	 * GET /crm/conversations/{id}/messages — one thread, oldest first.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_conversation_messages( $request ) {
		$contact = $this->resolve_contact( $request );

		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		if ( ! class_exists( 'WP_MCP_AI_CRM_Inbox' ) ) {
			return new WP_Error(
				'inbox_unavailable',
				__( 'The inbox read model is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		$rows = WP_MCP_AI_CRM_Inbox::messages(
			$contact->ID,
			(string) $request->get_param( 'channel' ),
			absint( $request->get_param( 'limit' ) )
		);

		return rest_ensure_response(
			array(
				'contact_id' => $contact->ID,
				'items'      => $rows,
				'total'      => count( $rows ),
			)
		);
	}

	/**
	 * POST /crm/conversations/{id}/reply — reply through the gated send path.
	 *
	 * The endpoint never constructs a transport: it delegates to the channel's
	 * send tool, so consent, DNC, the pre-send gate, the WhatsApp window and
	 * deliverability caps all apply exactly as they do to an agent send. A
	 * blocked send returns the gate's codes and, for a closed WhatsApp window,
	 * advertises the template path.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reply_to_conversation( $request ) {
		$contact = $this->resolve_contact( $request );

		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		$channel = sanitize_key( (string) $request->get_param( 'channel' ) );

		$tools = array(
			'email'    => 'WP_MCP_AI_Tool_Send_Lead_Email',
			'sms'      => 'WP_MCP_AI_Tool_Send_Lead_SMS',
			'whatsapp' => 'WP_MCP_AI_Tool_Send_Lead_Whatsapp',
		);

		if ( ! isset( $tools[ $channel ] ) ) {
			return new WP_Error(
				'unsupported_channel',
				__( 'This conversation channel cannot be replied to from the inbox.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 422 )
			);
		}

		if ( ! class_exists( $tools[ $channel ] ) ) {
			return new WP_Error(
				'tool_unavailable',
				__( 'The selected channel tool is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		$raw_message = (string) $request->get_param( 'message' );
		$args        = array( 'lead_id' => $contact->ID );

		if ( 'email' === $channel ) {
			$subject = sanitize_text_field( (string) $request->get_param( 'subject' ) );

			if ( '' === $subject ) {
				return new WP_Error(
					'subject_required',
					__( 'An email reply needs a subject.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 422 )
				);
			}

			$args['subject'] = $subject;
			$args['body']    = wp_kses_post( $raw_message );
		} else {
			$args['message'] = sanitize_textarea_field( $raw_message );

			if ( 'whatsapp' === $channel ) {
				$args['allow_template_message'] = rest_sanitize_boolean( $request->get_param( 'allow_template' ) );
			}
		}

		$tool_class = $tools[ $channel ];
		$tool       = new $tool_class();
		$result     = $tool->execute(
			$args,
			array(
				'user_id' => get_current_user_id(),
				'source'  => 'inbox',
			)
		);

		if ( is_wp_error( $result ) ) {
			return $this->reply_error( $result, $channel );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'channel' => $channel,
				'data'    => isset( $result['data'] ) ? $result['data'] : array(),
			)
		);
	}

	/**
	 * POST /crm/conversations/{id}/seen — clear a conversation for this user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function mark_conversation_seen( $request ) {
		$contact = $this->resolve_contact( $request );

		if ( is_wp_error( $contact ) ) {
			return $contact;
		}

		if ( ! class_exists( 'WP_MCP_AI_CRM_Inbox' ) ) {
			return new WP_Error(
				'inbox_unavailable',
				__( 'The inbox read model is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		$channel = sanitize_key( (string) $request->get_param( 'channel' ) );

		if ( '' === $channel ) {
			return new WP_Error( 'missing_channel', __( 'A channel is required.', 'mcp-ai-wpoos-pro' ), array( 'status' => 422 ) );
		}

		WP_MCP_AI_CRM_Inbox::mark_seen( $contact->ID, $channel );

		return rest_ensure_response(
			array(
				'success' => true,
				'unread'  => WP_MCP_AI_CRM_Inbox::unread_total(),
			)
		);
	}

	/**
	 * GET /crm/inbox/unread — unread conversation count for the current user.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_inbox_unread() {
		if ( ! class_exists( 'WP_MCP_AI_CRM_Inbox' ) ) {
			return new WP_Error(
				'inbox_unavailable',
				__( 'The inbox read model is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		return rest_ensure_response( array( 'unread' => WP_MCP_AI_CRM_Inbox::unread_total() ) );
	}

	/**
	 * Map a send-tool failure onto an HTTP status plus the gate payload.
	 *
	 * @param WP_Error $error   Tool error.
	 * @param string   $channel Channel slug.
	 * @return WP_Error
	 */
	private function reply_error( $error, $channel ) {
		$code  = $error->get_error_code();
		$data  = $error->get_error_data();
		$codes = is_array( $data ) && isset( $data['codes'] ) ? array_values( array_map( 'strval', (array) $data['codes'] ) ) : array();

		if ( 'forbidden' === $code ) {
			$status = 403;
		} elseif ( 'not_found' === $code || 'item_not_found' === $code ) {
			$status = 404;
		} elseif ( 'unavailable' === $code || 'whatsapp_not_configured' === $code ) {
			$status = 503;
		} elseif ( 'consent_required' === $code || 'dnc_blocked' === $code || 'wp_mcp_ai_crm_gate_blocked' === $code ) {
			$status = 409;
		} else {
			$status = 422;
		}

		return new WP_Error(
			$code,
			$error->get_error_message(),
			array(
				'status'  => $status,
				'channel' => $channel,
				'gate'    => array(
					'code'               => $code,
					'codes'              => $codes,
					'reasons'            => is_array( $data ) && isset( $data['reasons'] ) ? $data['reasons'] : array(),
					'template_available' => 'whatsapp' === $channel && in_array( 'whatsapp_window_closed', $codes, true ),
				),
			)
		);
	}

	/**
	 * GET /crm/segments — list saved segments.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_segments( $request ) {
		return $this->run_tool(
			'WP_MCP_AI_Tool_Manage_Crm_Segment',
			array(
				'action' => 'list',
				'limit'  => absint( $request->get_param( 'limit' ) ),
				'offset' => absint( $request->get_param( 'offset' ) ),
			)
		);
	}

	/**
	 * GET /crm/segments/{id} — one segment.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_segment( $request ) {
		return $this->run_tool(
			'WP_MCP_AI_Tool_Manage_Crm_Segment',
			array(
				'action' => 'get',
				'id'     => sanitize_text_field( (string) $request->get_param( 'id' ) ),
			)
		);
	}

	/**
	 * GET /crm/segments/{id}/preview — bounded audience preview.
	 *
	 * The preview always reports `scanned` and `truncated` so a capped scan is
	 * never presented as a complete audience.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview_segment( $request ) {
		return $this->run_tool(
			'WP_MCP_AI_Tool_Manage_Crm_Segment',
			array(
				'action'   => 'preview',
				'id'       => sanitize_text_field( (string) $request->get_param( 'id' ) ),
				'limit'    => absint( $request->get_param( 'limit' ) ),
				'max_scan' => absint( $request->get_param( 'max_scan' ) ),
			)
		);
	}

	/**
	 * POST /crm/segments — save a segment.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_segment( $request ) {
		$args = array( 'action' => 'save' );

		foreach ( array( 'id', 'name', 'description', 'match', 'status' ) as $field ) {
			$value = $request->get_param( $field );

			if ( null !== $value && '' !== $value ) {
				$args[ $field ] = sanitize_text_field( (string) $value );
			}
		}

		foreach ( array( 'groups', 'conditions' ) as $field ) {
			$value = $request->get_param( $field );

			if ( null !== $value ) {
				$args[ $field ] = $this->sanitize_deep( $value );
			}
		}

		$args['dry_run'] = rest_sanitize_boolean( $request->get_param( 'dry_run' ) );

		return $this->run_tool( 'WP_MCP_AI_Tool_Manage_Crm_Segment', $args );
	}

	/**
	 * GET /crm/campaigns — list campaigns.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_campaigns( $request ) {
		return $this->run_tool(
			'WP_MCP_AI_Tool_Manage_Crm_Campaign',
			array(
				'action' => 'list',
				'limit'  => absint( $request->get_param( 'limit' ) ),
				'offset' => absint( $request->get_param( 'offset' ) ),
			)
		);
	}

	/**
	 * GET /crm/campaigns/{id} — one campaign.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_campaign( $request ) {
		return $this->run_tool(
			'WP_MCP_AI_Tool_Manage_Crm_Campaign',
			array(
				'action' => 'get',
				'id'     => sanitize_text_field( (string) $request->get_param( 'id' ) ),
			)
		);
	}

	/**
	 * POST /crm/campaigns — save a campaign.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_campaign( $request ) {
		$args = array( 'action' => 'save' );

		foreach ( array( 'id', 'name', 'segment_id', 'subject', 'scheduled_at' ) as $field ) {
			$value = $request->get_param( $field );

			if ( null !== $value && '' !== $value ) {
				$args[ $field ] = sanitize_text_field( (string) $value );
			}
		}

		$body = $request->get_param( 'body' );
		if ( null !== $body && '' !== $body ) {
			$args['body'] = wp_kses_post( (string) $body );
		}

		$channels = $request->get_param( 'channels' );
		if ( is_array( $channels ) ) {
			$args['channels'] = array_values( array_filter( array_map( 'sanitize_key', $channels ) ) );
		}

		$args['dry_run'] = rest_sanitize_boolean( $request->get_param( 'dry_run' ) );

		return $this->run_tool( 'WP_MCP_AI_Tool_Manage_Crm_Campaign', $args );
	}

	/**
	 * POST /crm/campaigns/{id}/transition — move a campaign state.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function transition_campaign( $request ) {
		return $this->run_tool(
			'WP_MCP_AI_Tool_Manage_Crm_Campaign',
			array(
				'action' => 'transition',
				'id'     => sanitize_text_field( (string) $request->get_param( 'id' ) ),
				'to'     => sanitize_key( (string) $request->get_param( 'to' ) ),
			)
		);
	}

	/**
	 * GET /crm/campaigns/{id}/performance — campaign results.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_campaign_performance( $request ) {
		return $this->run_tool(
			'WP_MCP_AI_Tool_Get_Crm_Campaign_Performance',
			array(
				'campaign_id'      => sanitize_text_field( (string) $request->get_param( 'id' ) ),
				'include_snapshot' => rest_sanitize_boolean( $request->get_param( 'include_snapshot' ) ),
			)
		);
	}

	/**
	 * GET /crm/campaigns/capabilities — what the site can do.
	 *
	 * Scheduling is disabled (with a reason) when the campaign runner is not
	 * loaded, because a scheduled campaign would never execute.
	 *
	 * @return WP_REST_Response
	 */
	public function get_campaign_capabilities() {
		$runner = class_exists( 'WP_MCP_AI_CRM_Campaign_Runner' );

		return rest_ensure_response(
			array(
				'runner'     => $runner,
				'scheduling' => $runner,
				'reason'     => $runner
					? ''
					: __( 'Campaign scheduling needs the campaign runner, which is not available on this site.', 'mcp-ai-wpoos-pro' ),
			)
		);
	}

	/**
	 * Execute a CRM tool and normalise its envelope or error.
	 *
	 * @param string $tool_class Tool class name.
	 * @param array  $args  Tool arguments.
	 * @return WP_REST_Response|WP_Error
	 */
	private function run_tool( $tool_class, $args ) {
		if ( ! class_exists( $tool_class ) ) {
			return new WP_Error(
				'tool_unavailable',
				__( 'The requested CRM tool is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		$tool   = new $tool_class();
		$result = $tool->execute(
			$args,
			array(
				'user_id' => get_current_user_id(),
				'source'  => 'rest',
			)
		);

		if ( is_wp_error( $result ) ) {
			return $this->tool_error( $result );
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Recursively sanitize a nested request value (segment rules).
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private function sanitize_deep( $value ) {
		if ( is_array( $value ) ) {
			$clean = array();

			foreach ( $value as $key => $item ) {
				$clean[ is_string( $key ) ? sanitize_key( $key ) : $key ] = $this->sanitize_deep( $item );
			}

			return $clean;
		}

		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * GET /crm/deals — list deals.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_deals( $request ) {
		$view = sanitize_key( (string) $request->get_param( 'view' ) );

		if ( in_array( $view, array( 'open', 'stale' ), true ) ) {
			return $this->get_deals_view( $request, $view );
		}

		$args = array(
			'post_type'      => 'mcp_ai_deal',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => $request->get_param( 'per_page' ),
			'paged'          => $request->get_param( 'page' ),
			'orderby'        => $request->get_param( 'orderby' ),
			'order'          => $request->get_param( 'order' ),
		);

		if ( $request->get_param( 'search' ) ) {
			$args['s'] = $request->get_param( 'search' );
		}

		$query    = new WP_Query( $args );
		$items    = array();
		$post_ids = wp_list_pluck( $query->posts, 'ID' );

		$meta_cache = array();
		foreach ( $post_ids as $pid ) {
			$meta_cache[ $pid ] = get_post_meta( $pid );
		}

		foreach ( $query->posts as $post ) {
			$meta    = $meta_cache[ $post->ID ] ?? array();
			$items[] = $this->hydrate_deal( $post, false, $meta );
		}

		$response = rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $query->found_posts,
				'page'     => (int) $args['paged'],
				'per_page' => (int) $args['posts_per_page'],
			)
		);
		$response->header( 'X-WP-Total', (int) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (int) $query->max_num_pages );

		return $response;
	}

	/**
	 * A filtered deal view (`view=open|stale`).
	 *
	 * The two home cards need a list whose `total` matches the card's number,
	 * so the filter runs before pagination over a bounded scan. The predicates
	 * are the overview's own — `is_closed_stage()` and
	 * `deal_unchanged_days()` — so the card and the list cannot disagree.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $view    open|stale.
	 * @return WP_REST_Response
	 */
	private function get_deals_view( $request, $view ) {
		$per_page   = min( 100, max( 1, absint( $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : 25 ) ) );
		$page       = max( 1, absint( $request->get_param( 'page' ) ? $request->get_param( 'page' ) : 1 ) );
		$search     = trim( (string) $request->get_param( 'search' ) );
		$stale_days = $this->stale_days( $request->get_param( 'stale_days' ) );
		$now        = time();

		$args = array(
			'post_type'        => 'mcp_ai_deal',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded scan: the filtered view evaluates at most 500 deals, then paginates in memory.
			'fields'           => 'ids',
			'orderby'          => 'date',
			'order'            => 'DESC',
			'no_found_rows'    => true,
			'suppress_filters' => true,
		);

		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$items = array();

		foreach ( get_posts( $args ) as $deal_id ) {
			$post = get_post( $deal_id );

			if ( ! $post ) {
				continue;
			}

			$deal = $this->hydrate_deal( $post, false, get_post_meta( $deal_id ) );

			if ( $this->is_closed_stage( (string) ( $deal['stage'] ?? '' ) ) ) {
				continue;
			}

			if ( 'stale' === $view ) {
				$days = $this->deal_unchanged_days( $deal, $now );

				if ( null === $days || $days < $stale_days ) {
					continue;
				}

				$deal['unchanged_for_days'] = $days;
			}

			$items[] = $deal;
		}

		$total = count( $items );

		return rest_ensure_response(
			array(
				'items'    => array_slice( $items, ( $page - 1 ) * $per_page, $per_page ),
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
	}

	/**
	 * GET /crm/deals/{id} — single deal.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_deal( $request ) {
		$post = get_post( $request->get_param( 'id' ) );

		if ( ! $post || 'mcp_ai_deal' !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Deal not found.', 'mcp-ai-wpoos-pro' ), array( 'status' => 404 ) );
		}

		$meta = get_post_meta( $post->ID );

		return rest_ensure_response( $this->hydrate_deal( $post, true, $meta ) );
	}

	/**
	 * GET /crm/pipeline — aggregated pipeline view by stage.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_pipeline( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback contract; the aggregate reads the shared stale_deal_days setting.
		$metrics = $this->deal_metrics( $this->stale_days( null ), time() );

		return rest_ensure_response( $this->pipeline_rows( $metrics['stages'] ) );
	}

	/**
	 * GET /crm/overview — the CRM home aggregate.
	 *
	 * One request backs the cockpit: unread conversations, tasks due, deal
	 * value and stalled deals, campaign attention, the stage breakdown and a
	 * short activity feed. Every card deep-links to the list that produced its
	 * number, so the aggregate has to reconcile with those endpoints — the
	 * stage rows and the `view=open|stale` deal filters share this method's
	 * predicates rather than re-deriving them.
	 *
	 * Definitions follow `get_pipeline_digest`: a deal is open when its stage
	 * is neither won nor lost, and stalled when its stage anchor
	 * (`stage_changed_at`, falling back to the modified date) is at least
	 * `stale_deal_days` old. Tasks are CRM activities with `activity_type=task`
	 * that are not completed; a task due today is not overdue until the day
	 * ends.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_overview( $request ) {
		$now         = time();
		$stale_days  = $this->stale_days( $request->get_param( 'stale_days' ) );
		$window_days = min( 30, max( 1, absint( $request->get_param( 'window_days' ) ? $request->get_param( 'window_days' ) : 7 ) ) );

		$deals     = $this->deal_metrics( $stale_days, $now );
		$tasks     = $this->task_metrics( $window_days, $now );
		$campaigns = $this->campaign_metrics();

		$unread = 0;

		if ( class_exists( 'WP_MCP_AI_CRM_Inbox' ) ) {
			$inbox  = WP_MCP_AI_CRM_Inbox::conversations( array( 'per_page' => 1 ) );
			$unread = (int) ( $inbox['unread'] ?? 0 );
		}

		return rest_ensure_response(
			array(
				'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'stale_days'   => $stale_days,
				'window_days'  => $window_days,
				'unread'       => $unread,
				'tasks'        => $tasks,
				'deals'        => array(
					'open'           => $deals['open'],
					'pipeline_value' => $deals['pipeline_value'],
					'weighted_value' => $deals['weighted_value'],
					'stale'          => $deals['stale_count'],
					'stale_items'    => $deals['stale'],
				),
				'campaigns'    => $campaigns,
				'pipeline'     => $this->pipeline_rows( $deals['stages'] ),
				'recent'       => $this->recent_feed( 8 ),
			)
		);
	}

	/**
	 * Aggregate deal metrics over a bounded scan.
	 *
	 * @param int $stale_days Stalled threshold in days.
	 * @param int $now        Current UTC timestamp.
	 * @return array<string, mixed>
	 */
	private function deal_metrics( $stale_days, $now ) {
		$ids = $this->bounded_ids( 'mcp_ai_deal', 500 );

		$stages         = array();
		$open           = 0;
		$pipeline_value = 0.0;
		$weighted_value = 0.0;
		$stale          = array();
		$stale_count    = 0;

		foreach ( $ids as $deal_id ) {
			$post = get_post( $deal_id );

			if ( ! $post ) {
				continue;
			}

			$deal  = $this->hydrate_deal( $post, false, get_post_meta( $deal_id ) );
			$stage = (string) ( $deal['stage'] ?? 'prospecting' );

			if ( ! isset( $stages[ $stage ] ) ) {
				$stages[ $stage ] = array(
					'count'    => 0,
					'value'    => 0.0,
					'weighted' => 0.0,
				);
			}

			$amount = (float) ( $deal['amount'] ?? 0 );
			$odds   = max( 0, min( 1, (float) ( $deal['probability'] ?? 0 ) ) );

			++$stages[ $stage ]['count'];
			$stages[ $stage ]['value']    += $amount;
			$stages[ $stage ]['weighted'] += $amount * $odds;

			if ( $this->is_closed_stage( $stage ) ) {
				continue;
			}

			++$open;
			$pipeline_value += $amount;
			$weighted_value += $amount * $odds;

			$days = $this->deal_unchanged_days( $deal, $now );

			if ( null !== $days && $days >= $stale_days ) {
				++$stale_count;
				$stale[] = array(
					'id'                 => (int) $deal_id,
					'title'              => (string) ( $deal['title'] ?? '' ),
					'stage'              => $stage,
					'amount'             => $amount,
					'unchanged_for_days' => $days,
				);
			}
		}

		usort(
			$stale,
			static function ( $a, $b ) {
				return $b['unchanged_for_days'] <=> $a['unchanged_for_days'];
			}
		);

		return array(
			'stages'         => $stages,
			'open'           => $open,
			'pipeline_value' => $pipeline_value,
			'weighted_value' => $weighted_value,
			'stale'          => array_slice( $stale, 0, 5 ),
			'stale_count'    => $stale_count,
		);
	}

	/**
	 * Stage rows in pipeline order, including unknown stages.
	 *
	 * @param array<string, array<string, float|int>> $stages Stage totals.
	 * @return array<int, array<string, float|int|string>>
	 */
	private function pipeline_rows( array $stages ) {
		$order = class_exists( 'WP_MCP_AI_CRM_Pipeline_Stages' )
			? array_keys( WP_MCP_AI_CRM_Pipeline_Stages::get_stages() )
			: array( 'prospecting', 'qualification', 'needs_analysis', 'value_prop', 'id_decision_makers', 'perception_analysis', 'proposal', 'negotiation', 'closed_won', 'closed_lost' );

		if ( array() === $order ) {
			$order = array( 'prospecting', 'qualification', 'needs_analysis', 'value_prop', 'id_decision_makers', 'perception_analysis', 'proposal', 'negotiation', 'closed_won', 'closed_lost' );
		}

		$rows = array();

		foreach ( $order as $stage ) {
			$totals = $stages[ $stage ] ?? array(
				'count'    => 0,
				'value'    => 0.0,
				'weighted' => 0.0,
			);

			$rows[] = array(
				'stage'    => $stage,
				'count'    => (int) $totals['count'],
				'value'    => (float) $totals['value'],
				'weighted' => (float) $totals['weighted'],
			);

			unset( $stages[ $stage ] );
		}

		foreach ( $stages as $stage => $totals ) {
			$rows[] = array(
				'stage'    => (string) $stage,
				'count'    => (int) $totals['count'],
				'value'    => (float) $totals['value'],
				'weighted' => (float) $totals['weighted'],
			);
		}

		return $rows;
	}

	/**
	 * Tasks due within the window, overdue first.
	 *
	 * @param int $window_days Look-ahead window in days.
	 * @param int $now         Current UTC timestamp.
	 * @return array<string, mixed>
	 */
	private function task_metrics( $window_days, $now ) {
		$ids = $this->bounded_ids( 'mcp_ai_crm_activity', 500 );

		$overdue  = 0;
		$upcoming = 0;
		$items    = array();

		foreach ( $ids as $task_id ) {
			if ( 'task' !== get_post_meta( $task_id, 'activity_type', true ) ) {
				continue;
			}

			if ( '' !== (string) get_post_meta( $task_id, 'completed', true ) ) {
				continue;
			}

			$due = (string) get_post_meta( $task_id, 'due_date', true );

			if ( '' === $due ) {
				continue;
			}

			$start = $this->overview_timestamp( $due );

			if ( false === $start ) {
				continue;
			}

			// A date-only due value means the whole day: it is overdue after
			// the day ends, not at midnight that starts it.
			$end = 10 === strlen( $due ) ? $start + 86399 : $start;

			if ( $end < $now ) {
				++$overdue;
			} elseif ( $start <= $now + $window_days * DAY_IN_SECONDS ) {
				++$upcoming;
			} else {
				continue;
			}

			$items[] = array(
				'id'         => (int) $task_id,
				'title'      => get_the_title( $task_id ),
				'due'        => $due,
				'overdue'    => $end < $now,
				'contact_id' => $this->activity_contact_id( $task_id ),
			);
		}

		usort(
			$items,
			static function ( $a, $b ) {
				return strcmp( (string) $a['due'], (string) $b['due'] );
			}
		);

		return array(
			'due'      => $overdue + $upcoming,
			'overdue'  => $overdue,
			'due_soon' => $upcoming,
			'items'    => array_slice( $items, 0, 5 ),
		);
	}

	/**
	 * Campaign attention counts.
	 *
	 * The 194 state machine has no approval state, so "awaiting approval" is
	 * reported as "ready to run" (draft, scheduled, paused) plus the per-
	 * campaign failed-send totals, which is the actionable subset.
	 *
	 * @return array<string, mixed>
	 */
	private function campaign_metrics() {
		$ids = $this->bounded_ids( 'mcp_ai_crm_campaign', 200 );

		$counts    = array_fill_keys( array( 'draft', 'scheduled', 'running', 'paused', 'completed', 'cancelled' ), 0 );
		$failed    = 0;
		$attention = array();

		foreach ( $ids as $campaign_id ) {
			$status = sanitize_key( (string) get_post_meta( $campaign_id, '_crm_campaign_status', true ) );
			$status = '' === $status ? 'draft' : $status;

			if ( isset( $counts[ $status ] ) ) {
				++$counts[ $status ];
			}

			$counters        = get_post_meta( $campaign_id, '_crm_campaign_counters', true );
			$counters        = is_array( $counters ) ? $counters : array();
			$campaign_failed = (int) ( $counters['failed'] ?? 0 );

			$failed += $campaign_failed;

			if ( $campaign_failed > 0 ) {
				$attention[] = array(
					'id'     => (string) get_post_field( 'post_name', $campaign_id ),
					'name'   => get_the_title( $campaign_id ),
					'status' => $status,
					'failed' => $campaign_failed,
				);
			}
		}

		usort(
			$attention,
			static function ( $a, $b ) {
				return $b['failed'] <=> $a['failed'];
			}
		);

		return array(
			'draft'           => $counts['draft'],
			'scheduled'       => $counts['scheduled'],
			'running'         => $counts['running'],
			'paused'          => $counts['paused'],
			'completed'       => $counts['completed'],
			'cancelled'       => $counts['cancelled'],
			'failed_sends'    => $failed,
			'attention'       => array_slice( $attention, 0, 5 ),
			'attention_count' => count( $attention ),
		);
	}

	/**
	 * The newest CRM activity and message rows.
	 *
	 * @param int $limit Maximum entries.
	 * @return array<int, array<string, mixed>>
	 */
	private function recent_feed( $limit ) {
		$entries = array();

		foreach ( $this->bounded_ids( 'mcp_ai_crm_activity', 20 ) as $activity_id ) {
			$post = get_post( $activity_id );

			if ( ! $post ) {
				continue;
			}

			$contact_id = $this->activity_contact_id( $activity_id );
			$type       = sanitize_key( (string) get_post_meta( $activity_id, 'activity_type', true ) );

			$entries[] = array(
				'id'           => 'activity:' . (int) $activity_id,
				'type'         => '' === $type ? 'note' : $type,
				'contact_id'   => $contact_id,
				'contact_name' => $contact_id > 0 ? get_the_title( $contact_id ) : '',
				'summary'      => (string) $post->post_title,
				'channel'      => '',
				'occurred_at'  => (string) $post->post_date_gmt,
			);
		}

		if ( post_type_exists( 'mcp_crm_message' ) ) {
			foreach ( $this->bounded_ids( 'mcp_crm_message', 20 ) as $message_id ) {
				$post = get_post( $message_id );

				if ( ! $post ) {
					continue;
				}

				$channel    = sanitize_key( (string) get_post_meta( $message_id, '_channel', true ) );
				$contact_id = absint( get_post_meta( $message_id, '_contact_id', true ) );
				$occurred   = (string) get_post_meta( $message_id, '_logged_at', true );
				$subject    = (string) get_post_meta( $message_id, '_subject', true );

				$entries[] = array(
					'id'           => 'message:' . (int) $message_id,
					'type'         => '' === $channel ? 'note' : $channel,
					'contact_id'   => $contact_id,
					'contact_name' => $contact_id > 0 ? get_the_title( $contact_id ) : '',
					'summary'      => '' !== $subject ? $subject : (string) $post->post_title,
					'channel'      => $channel,
					'occurred_at'  => '' === $occurred ? (string) $post->post_date_gmt : $occurred,
				);
			}
		}

		usort(
			$entries,
			static function ( $a, $b ) {
				return strcmp( (string) $b['occurred_at'], (string) $a['occurred_at'] );
			}
		);

		return array_slice( $entries, 0, $limit );
	}

	/**
	 * Bounded ids for a dashboard scan.
	 *
	 * @param string $post_type Post type.
	 * @param int    $limit     Scan bound.
	 * @return array<int, int>
	 */
	private function bounded_ids( $post_type, $limit ) {
		$ids = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'   => $limit,
				'fields'           => 'ids',
				'orderby'          => 'date',
				'order'            => 'DESC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		return array_map( 'absint', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Resolve the contact id an activity is attached to.
	 *
	 * @param int $activity_id Activity id.
	 * @return int Zero when unattached.
	 */
	private function activity_contact_id( $activity_id ) {
		$contact_id = absint( get_post_meta( $activity_id, '_activity_contact_id', true ) );

		if ( $contact_id <= 0 ) {
			$contact_id = absint( get_post_meta( $activity_id, 'contact_id', true ) );
		}

		if ( $contact_id <= 0 ) {
			$related_type = sanitize_key( (string) get_post_meta( $activity_id, 'related_type', true ) );

			if ( in_array( $related_type, array( 'lead', 'contact' ), true ) ) {
				$contact_id = absint( get_post_meta( $activity_id, 'related_id', true ) );
			}
		}

		return $contact_id;
	}

	/**
	 * Whether a stage is won or lost.
	 *
	 * @param string $stage Stage slug.
	 * @return bool
	 */
	private function is_closed_stage( $stage ) {
		if ( class_exists( 'WP_MCP_AI_CRM_Pipeline_Stages' ) ) {
			return WP_MCP_AI_CRM_Pipeline_Stages::is_won( $stage ) || WP_MCP_AI_CRM_Pipeline_Stages::is_lost( $stage );
		}

		return in_array( $stage, array( 'closed_won', 'closed_lost' ), true );
	}

	/**
	 * Days a deal has held its current stage.
	 *
	 * @param array $deal Hydrated deal.
	 * @param int   $now  Current UTC timestamp.
	 * @return int|null Null when no anchor parses.
	 */
	private function deal_unchanged_days( array $deal, $now ) {
		$anchor = (string) ( ! empty( $deal['stage_changed_at'] ) ? $deal['stage_changed_at'] : ( $deal['updated_at'] ?? '' ) );
		$ts     = $this->overview_timestamp( $anchor );

		if ( false === $ts ) {
			return null;
		}

		return (int) floor( ( $now - $ts ) / DAY_IN_SECONDS );
	}

	/**
	 * Parse a stored timestamp, treating a bare value as UTC.
	 *
	 * `post_modified_gmt` and the stage anchor are both UTC; `strtotime()`
	 * would otherwise read a bare value in the site timezone.
	 *
	 * @param string $value Timestamp.
	 * @return int|false
	 */
	private function overview_timestamp( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return false;
		}

		if ( preg_match( '/Z$|[+-]\d{2}:\d{2}$/', $value ) ) {
			return strtotime( $value );
		}

		return strtotime( $value . ' UTC' );
	}

	/**
	 * Stalled-deal threshold in days.
	 *
	 * @param mixed $requested Caller override.
	 * @return int
	 */
	private function stale_days( $requested ) {
		if ( null !== $requested && '' !== $requested ) {
			return min( 365, max( 1, absint( $requested ) ) );
		}

		$settings = class_exists( 'WP_MCP_AI_CRM_Engine' ) ? WP_MCP_AI_CRM_Engine::get_toolkit_settings() : array();

		return isset( $settings['stale_deal_days'] ) ? min( 365, max( 1, (int) $settings['stale_deal_days'] ) ) : 14;
	}

	/**
	 * GET /crm/kpis — key performance indicators.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_kpis( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Byte-identical REST handler signature; the parameter is reserved for the REST callback contract.
		$lead_count    = wp_count_posts( 'mcp_ai_lead' )->publish ?? 0;
		$deal_count    = wp_count_posts( 'mcp_ai_deal' )->publish ?? 0;
		$company_count = wp_count_posts( 'mcp_ai_company' )->publish ?? 0;

		// Weighted pipeline value.
		$deals = get_posts(
			array(
				'post_type'      => 'mcp_ai_deal',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$pipeline_total = 0;
		$weighted_total = 0;
		$won_total      = 0;

		foreach ( $deals as $deal_id ) {
			$meta        = get_post_meta( $deal_id );
			$amount      = (float) $this->first_meta( $meta, array( 'deal_amount', '_deal_amount' ), 0 );
			$probability = (float) $this->first_meta( $meta, array( 'deal_probability', '_deal_probability', 'win_probability' ), 0 );
			$stage       = (string) $this->first_meta( $meta, array( 'deal_stage', '_deal_stage', 'pipeline_stage' ), '' );

			$pipeline_total += $amount;
			$weighted_total += $amount * max( 0, min( 1, $probability ) );

			if ( 'closed_won' === $stage ) {
				$won_total += $amount;
			}
		}

		// Conversion rate.
		$conversion_rate = $deal_count > 0 ? round( ( $won_total > 0 ? 1 : 0 ) * 100 ) : 0;

		// Activity count (last 30 days).
		$recent_activities = get_posts(
			array(
				'post_type'      => 'mcp_ai_crm_activity',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'date_query'     => array(
					array( 'after' => '30 days ago' ),
				),
			)
		);

		return rest_ensure_response(
			array(
				'total_leads'       => (int) $lead_count,
				'total_deals'       => (int) $deal_count,
				'total_companies'   => (int) $company_count,
				'pipeline_value'    => $pipeline_total,
				'weighted_value'    => $weighted_total,
				'won_value'         => $won_total,
				'conversion_rate'   => $conversion_rate,
				'recent_activities' => count( $recent_activities ),
			)
		);
	}

	/**
	 * GET /crm/companies — list companies.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_companies( $request ) {
		$args = array(
			'post_type'      => 'mcp_ai_company',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => $request->get_param( 'per_page' ),
			'paged'          => $request->get_param( 'page' ),
			'orderby'        => $request->get_param( 'orderby' ),
			'order'          => $request->get_param( 'order' ),
		);

		if ( $request->get_param( 'search' ) ) {
			$args['s'] = $request->get_param( 'search' );
		}

		$query    = new WP_Query( $args );
		$items    = array();
		$post_ids = wp_list_pluck( $query->posts, 'ID' );

		$meta_cache = array();
		foreach ( $post_ids as $pid ) {
			$meta_cache[ $pid ] = get_post_meta( $pid );
		}

		foreach ( $query->posts as $post ) {
			$items[] = $this->hydrate_company( $post, $meta_cache[ $post->ID ] ?? array() );
		}

		$response = rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $query->found_posts,
				'page'     => (int) $args['paged'],
				'per_page' => (int) $args['posts_per_page'],
			)
		);
		$response->header( 'X-WP-Total', (int) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (int) $query->max_num_pages );

		return $response;
	}

	/**
	 * GET /crm/companies/{id} — single company.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_company( $request ) {
		$post = get_post( absint( $request->get_param( 'id' ) ) );

		if ( ! $post || 'mcp_ai_company' !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Company not found.', 'mcp-ai-wpoos-pro' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( $this->hydrate_company( $post, get_post_meta( $post->ID ) ) );
	}

	/**
	 * POST /crm/deals/{id}/stage — move one deal between pipeline stages.
	 *
	 * The board's only write. It delegates to the canonical Move Deal Stage
	 * tool so validation, probability, stage history, the closed-won upgrade,
	 * the before/after hooks and the audit log all keep one code path, then
	 * mirrors the row onto the legacy meta keys the wp-admin pages read so the
	 * console and wp-admin never disagree about a deal's stage.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_deal_stage( $request ) {
		$post = get_post( absint( $request->get_param( 'id' ) ) );

		if ( ! $post || 'mcp_ai_deal' !== $post->post_type ) {
			return new WP_Error( 'not_found', __( 'Deal not found.', 'mcp-ai-wpoos-pro' ), array( 'status' => 404 ) );
		}

		$stage = sanitize_key( (string) $request->get_param( 'stage' ) );

		if ( ! class_exists( 'WP_MCP_AI_CRM_Pipeline_Stages' ) || ! WP_MCP_AI_CRM_Pipeline_Stages::is_valid( $stage ) ) {
			return new WP_Error(
				'invalid_stage',
				__( 'Unknown pipeline stage.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 422 )
			);
		}

		if ( ! class_exists( 'WP_MCP_AI_Tool_Move_Deal_Stage' ) ) {
			return new WP_Error(
				'tool_unavailable',
				__( 'The Move Deal Stage tool is not available.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => 503 )
			);
		}

		$this->backfill_stage_meta( $post->ID );

		$tool   = new WP_MCP_AI_Tool_Move_Deal_Stage();
		$result = $tool->execute(
			array(
				'deal_id'   => $post->ID,
				'new_stage' => $stage,
				'source'    => 'manual',
			),
			array(
				'user_id' => get_current_user_id(),
				'source'  => 'rest',
			)
		);

		if ( is_wp_error( $result ) ) {
			// Idempotent move: the board may re-send the current stage after a
			// dropped response. Treat it as success, never as a conflict.
			if ( 'already_at_stage' === $result->get_error_code() ) {
				return rest_ensure_response( $this->hydrate_deal( get_post( $post->ID ), true ) );
			}

			$status = 'item_not_found' === $result->get_error_code() ? 404 : 422;

			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array( 'status' => $status )
			);
		}

		// The tool writes pipeline_stage/win_probability; mirror onto the
		// legacy families so wp-admin lists show the same stage.
		$probability = WP_MCP_AI_CRM_Pipeline_Stages::probability( $stage );
		update_post_meta( $post->ID, 'deal_stage', $stage );
		update_post_meta( $post->ID, '_deal_stage', $stage );
		update_post_meta( $post->ID, 'deal_probability', $probability );
		update_post_meta( $post->ID, '_deal_probability', $probability );

		return rest_ensure_response( $this->hydrate_deal( get_post( $post->ID ), true ) );
	}

	/**
	 * Seed the canonical pipeline_stage key from a legacy family before a move.
	 *
	 * Deals created in wp-admin carry deal_stage/_deal_stage, while the toolkit
	 * tools read pipeline_stage. Without the seed the tool would record an
	 * empty "from" stage and keep its own key out of sync.
	 *
	 * @param int $deal_id Deal post ID.
	 * @return void
	 */
	private function backfill_stage_meta( $deal_id ) {
		$current = (string) get_post_meta( $deal_id, 'pipeline_stage', true );

		if ( '' !== $current || ! class_exists( 'WP_MCP_AI_CRM_Pipeline_Stages' ) ) {
			return;
		}

		$legacy = (string) $this->first_meta( get_post_meta( $deal_id ), array( 'deal_stage', '_deal_stage' ), '' );

		if ( '' === $legacy ) {
			return;
		}

		update_post_meta( $deal_id, 'pipeline_stage', $legacy );
		update_post_meta( $deal_id, 'win_probability', WP_MCP_AI_CRM_Pipeline_Stages::probability( $legacy ) );
	}

	/**
	 * Shape a contact for the console.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $meta Batch-loaded meta.
	 * @return array
	 */
	private function hydrate_contact( $post, $meta ) {
		$owner = (int) $this->first_meta( $meta, array( 'contact_owner', 'owner_id' ), 0 );

		return array(
			'id'              => $post->ID,
			'full_name'       => $post->post_title,
			'email'           => (string) $this->meta_val( $meta, 'email' ),
			'phone'           => (string) $this->meta_val( $meta, 'phone' ),
			'company'         => (string) $this->meta_val( $meta, 'company' ),
			'stage'           => (string) $this->meta_val( $meta, 'lead_status', 'new' ),
			'lifecycle_stage' => (string) $this->meta_val( $meta, 'lifecycle_stage', 'lead' ),
			'lead_score'      => (float) $this->meta_val( $meta, 'lead_score', 0 ),
			'owner_id'        => $owner,
			'tags'            => $this->tags( $meta ),
			'created_at'      => $post->post_date_gmt,
			'updated_at'      => $post->post_modified_gmt,
		);
	}

	/**
	 * Shape a deal for the console.
	 *
	 * @param WP_Post    $post         Post.
	 * @param bool       $with_history Include stage history.
	 * @param array|null $meta         Batch-loaded meta, or null to fetch.
	 * @return array
	 */
	private function hydrate_deal( $post, $with_history = false, $meta = null ) {
		$meta = is_array( $meta ) ? $meta : get_post_meta( $post->ID );

		$lead_id = (int) $this->first_meta( $meta, array( 'lead_id', '_lead_id', 'contact_id' ), 0 );

		$stage = (string) $this->first_meta( $meta, array( 'deal_stage', '_deal_stage', 'pipeline_stage' ), 'prospecting' );

		$probability = $this->first_meta( $meta, array( 'deal_probability', '_deal_probability', 'win_probability' ), null );
		if ( null === $probability && class_exists( 'WP_MCP_AI_CRM_Pipeline_Stages' ) ) {
			$probability = WP_MCP_AI_CRM_Pipeline_Stages::probability( $stage );
		}

		$row = array(
			'id'               => $post->ID,
			'title'            => $post->post_title,
			'amount'           => (float) $this->first_meta( $meta, array( 'deal_amount', '_deal_amount', 'amount' ), 0 ),
			'currency'         => (string) $this->first_meta( $meta, array( 'deal_currency', '_deal_currency' ), 'USD' ),
			'stage'            => $stage,
			'probability'      => (float) $probability,
			'lead_id'          => $lead_id,
			'contact_id'       => $lead_id,
			'owner_id'         => (int) $this->first_meta( $meta, array( 'owner_id', '_deal_owner' ), 0 ),
			'close_date'       => (string) $this->first_meta( $meta, array( 'close_date', '_deal_close_date' ), '' ),
			'lost_reason'      => (string) $this->first_meta( $meta, array( 'lost_reason', '_deal_lost_reason' ), '' ),
			'notes'            => (string) $post->post_content,
			'stage_changed_at' => (string) $this->first_meta( $meta, array( 'stage_changed_at' ), '' ),
			'created_at'       => $post->post_date_gmt,
			'updated_at'       => $post->post_modified_gmt,
		);

		if ( $with_history && class_exists( 'WP_MCP_AI_CRM_Stage_History' ) ) {
			$row['stage_history'] = WP_MCP_AI_CRM_Stage_History::get_history( $post->ID );
		}

		return $row;
	}

	/**
	 * Shape a company for the console.
	 *
	 * @param WP_Post $post Post.
	 * @param array   $meta Batch-loaded meta.
	 * @return array
	 */
	private function hydrate_company( $post, $meta ) {
		$contacts = $this->first_meta( $meta, array( '_company_contacts' ), array() );

		return array(
			'id'            => $post->ID,
			'name'          => $post->post_title,
			'website'       => (string) $this->first_meta( $meta, array( '_company_website', 'website' ), '' ),
			'phone'         => (string) $this->first_meta( $meta, array( '_company_phone', 'phone' ), '' ),
			'industry'      => (string) $this->first_meta( $meta, array( '_company_industry', 'industry' ), '' ),
			'size'          => (string) $this->first_meta( $meta, array( '_company_size', 'company_size' ), '' ),
			'city'          => (string) $this->first_meta( $meta, array( '_company_city' ), '' ),
			'state'         => (string) $this->first_meta( $meta, array( '_company_state' ), '' ),
			'country'       => (string) $this->first_meta( $meta, array( '_company_country' ), '' ),
			'target_status' => (string) $this->first_meta( $meta, array( '_company_target_status' ), '' ),
			'contact_count' => is_array( $contacts ) ? count( $contacts ) : 0,
			'created_at'    => $post->post_date_gmt,
			'updated_at'    => $post->post_modified_gmt,
		);
	}

	/**
	 * Read the first non-empty value from a list of meta keys.
	 *
	 * @param array              $meta    Batch-loaded meta.
	 * @param array<int, string> $keys    Candidate keys.
	 * @param mixed              $fallback Fallback.
	 * @return mixed
	 */
	private function first_meta( $meta, $keys, $fallback = '' ) {
		foreach ( (array) $keys as $key ) {
			if ( isset( $meta[ $key ][0] ) && '' !== $meta[ $key ][0] && null !== $meta[ $key ][0] ) {
				// The all-meta get_post_meta() path skips maybe_unserialize().
				return maybe_unserialize( $meta[ $key ][0] );
			}
		}

		return $fallback;
	}

	/**
	 * Normalise a contact's tags to a list of strings.
	 *
	 * @param array $meta Batch-loaded meta.
	 * @return array<int, string>
	 */
	private function tags( $meta ) {
		$tags = $this->meta_val( $meta, 'tags', array() );

		if ( is_string( $tags ) ) {
			$tags = array_filter( array_map( 'trim', explode( ',', $tags ) ) );
		}

		if ( ! is_array( $tags ) ) {
			$tags = array();
		}

		return array_values( array_map( 'strval', $tags ) );
	}

	/**
	 * Safely extract a meta value from the batch-loaded meta array.
	 *
	 * @param array  $meta    Raw get_post_meta() result.
	 * @param string $key     Meta key.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	private function meta_val( $meta, $key, $fallback = '' ) {
		if ( isset( $meta[ $key ][0] ) ) {
			// The all-meta get_post_meta() path skips maybe_unserialize().
			return maybe_unserialize( $meta[ $key ][0] );
		}
		return $fallback;
	}
}
