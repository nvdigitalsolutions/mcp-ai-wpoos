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
	 * GET /crm/deals — list deals.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_deals( $request ) {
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
	public function get_pipeline( $request ) {
		$stages = class_exists( 'WP_MCP_AI_CRM_Pipeline_Stages' )
			? array_keys( WP_MCP_AI_CRM_Pipeline_Stages::get_stages() )
			: array(
				'prospecting',
				'qualification',
				'needs_analysis',
				'value_proposition',
				'decision_makers',
				'perception_analysis',
				'proposal',
				'negotiation',
				'closed_won',
				'closed_lost',
			);

		$result = array();

		foreach ( $stages as $stage ) {
			$posts = get_posts(
				array(
					'post_type'      => 'mcp_ai_deal',
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Deals write both meta key families; either may carry the stage.
					'meta_query'     => array(
						'relation' => 'OR',
						array(
							'key'   => 'deal_stage',
							'value' => $stage,
						),
						array(
							'key'   => '_deal_stage',
							'value' => $stage,
						),
					),
				)
			);

			$total_value = 0;
			foreach ( $posts as $post_id ) {
				$total_value += (float) $this->first_meta( get_post_meta( $post_id ), array( 'deal_amount', '_deal_amount' ), 0 );
			}

			$result[] = array(
				'stage' => $stage,
				'count' => count( $posts ),
				'value' => $total_value,
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * GET /crm/kpis — key performance indicators.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_kpis( $request ) {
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
			$probability = (float) $this->first_meta( $meta, array( 'deal_probability', '_deal_probability' ), 0 );
			$stage       = (string) $this->first_meta( $meta, array( 'deal_stage', '_deal_stage' ), '' );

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
	 * The board's only write. It updates both meta keys, recalculates the
	 * stage probability, appends stage history and fires an action, so the UI
	 * path and the tool path agree.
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

		$from = (string) get_post_meta( $post->ID, 'deal_stage', true );
		if ( '' === $from ) {
			$from = (string) get_post_meta( $post->ID, '_deal_stage', true );
		}

		if ( $from === $stage ) {
			return rest_ensure_response( $this->hydrate_deal( $post, true ) );
		}

		update_post_meta( $post->ID, 'deal_stage', $stage );
		update_post_meta( $post->ID, '_deal_stage', $stage );

		$probability = WP_MCP_AI_CRM_Pipeline_Stages::probability( $stage );
		update_post_meta( $post->ID, 'deal_probability', $probability );
		update_post_meta( $post->ID, '_deal_probability', $probability );

		if ( class_exists( 'WP_MCP_AI_CRM_Stage_History' ) ) {
			WP_MCP_AI_CRM_Stage_History::record( $post->ID, $from, $stage, 'manual' );
		}

		/**
		 * Fires after a deal changes stage through the console.
		 *
		 * @since 3.5.0
		 *
		 * @param int    $deal_id Deal post ID.
		 * @param string $from    Previous stage.
		 * @param string $to      New stage.
		 * @param string $source  Transition source.
		 */
		do_action( 'wp_mcp_ai_deal_stage_changed', $post->ID, $from, $stage, 'manual' );

		return rest_ensure_response( $this->hydrate_deal( $post, true ) );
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

		$row = array(
			'id'          => $post->ID,
			'title'       => $post->post_title,
			'amount'      => (float) $this->first_meta( $meta, array( 'deal_amount', '_deal_amount' ), 0 ),
			'currency'    => (string) $this->first_meta( $meta, array( 'deal_currency', '_deal_currency' ), 'USD' ),
			'stage'       => (string) $this->first_meta( $meta, array( 'deal_stage', '_deal_stage' ), 'prospecting' ),
			'probability' => (float) $this->first_meta( $meta, array( 'deal_probability', '_deal_probability' ), 0 ),
			'lead_id'     => $lead_id,
			'contact_id'  => $lead_id,
			'owner_id'    => (int) $this->first_meta( $meta, array( 'owner_id', '_deal_owner' ), 0 ),
			'close_date'  => (string) $this->first_meta( $meta, array( 'close_date', '_deal_close_date' ), '' ),
			'lost_reason' => (string) $this->first_meta( $meta, array( 'lost_reason', '_deal_lost_reason' ), '' ),
			'notes'       => (string) $post->post_content,
			'created_at'  => $post->post_date_gmt,
			'updated_at'  => $post->post_modified_gmt,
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
