<?php
/**
 * NV oOS Docs Hub — REST API Controller
 *
 * Provides REST endpoints for the documentation browser SPA.
 *
 * @package NV_oOS_Docs_Hub
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API controller for the Docs Hub addon.
 *
 * @since 1.0.0
 */
class NV_oOS_Docs_Hub_REST {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const NAMESPACE = 'nvoos-docs/v1';

	/**
	 * Register all REST routes.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/manifest',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_manifest' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages/(?P<slug>[a-z0-9_\-\/]{1,200})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_page' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
				'args'                => array(
					'slug' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( __CLASS__, 'validate_slug' ),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
				'args'                => array(
					'q'      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit'  => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'offset' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'source' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'tag'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'type'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rebuild',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rebuild' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
				'args'                => array(
					'sync' => array(
						'description' => __( 'Run synchronously instead of enqueueing chunks.', 'nvoos-docs-hub' ),
						'type'        => 'boolean',
						'default'     => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rebuild/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rebuild_status' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rebuild/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rebuild_cancel' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/rebuild/resume',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rebuild_resume' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/fix-links',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'fix_links' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
				'args'                => array(
					'fixes'   => array(
						'description' => __( 'Array of fix entries.', 'nvoos-docs-hub' ),
						'type'        => 'array',
						'required'    => true,
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'source'     => array(
									'type'     => 'string',
									'required' => true,
								),
								'slug'       => array(
									'description' => __( 'Slug of the source page (unambiguous; preferred over source path).', 'nvoos-docs-hub' ),
									'type'        => 'string',
								),
								'old_target' => array(
									'type'     => 'string',
									'required' => true,
								),
								'new_target' => array(
									'type'     => 'string',
									'required' => true,
								),
							),
						),
					),
					'dry_run' => array(
						'description' => __( 'Validate without writing changes.', 'nvoos-docs-hub' ),
						'type'        => 'boolean',
						'default'     => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/health',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'health' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/lint',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'lint' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/llms.txt',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'llms_txt' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/llms-full.txt',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'llms_full' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/skill.md',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'skill_md' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages/(?P<slug>[a-z0-9_\-\/]{1,200})\.md',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'markdown_page' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
				'args'                => array(
					'slug'        => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'frontmatter' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/markdown/(?P<slug>[a-z0-9_\-\/]{1,200})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'markdown_page' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
				'args'                => array(
					'slug'        => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'frontmatter' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/mcp',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'mcp' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/discovery/(?P<name>[a-z0-9.\-]{1,64})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'discovery' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
				'args'                => array(
					'name' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		if ( false === has_filter( 'rest_pre_serve_request', array( __CLASS__, 'maybe_serve_raw_request' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( __CLASS__, 'maybe_serve_raw_request' ), 10, 4 );
		}

		register_rest_route(
			self::NAMESPACE,
			'/events',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'events' ),
				'permission_callback' => array( __CLASS__, 'public_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/feedback',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'feedback_submit' ),
					'permission_callback' => array( __CLASS__, 'public_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'feedback_list' ),
					'permission_callback' => array( __CLASS__, 'insights_permission' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/feedback/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'feedback_dismiss' ),
				'permission_callback' => array( __CLASS__, 'insights_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/insights/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'insights_export' ),
				'permission_callback' => array( __CLASS__, 'insights_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/assistant/ask',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'ask_assistant' ),
				'permission_callback' => array( __CLASS__, 'assistant_public_permission' ),
				'args'                => array(
					'question'  => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
						'validate_callback' => array( __CLASS__, 'validate_assistant_question' ),
					),
					'page'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( __CLASS__, 'validate_assistant_page' ),
					),
					'selection' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
						'validate_callback' => array( __CLASS__, 'validate_assistant_selection' ),
					),
					'history'   => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/assistant/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'assistant_test' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/assistant/feedback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'assistant_feedback' ),
				'permission_callback' => array( __CLASS__, 'assistant_public_permission' ),
				'args'                => array(
					'rating' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'slug'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/remote/tree',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'remote_tree' ),
				'permission_callback' => array( __CLASS__, 'admin_permission' ),
				'args'                => array(
					'owner' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'repo'  => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'ref'   => array(
						'type'              => 'string',
						'default'           => 'HEAD',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'path'  => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'index' => array(
						'description'       => __( 'Index into the saved remote_repos array (so the persisted token can be reused without round-tripping it through the browser).', 'nvoos-docs-hub' ),
						'type'              => 'integer',
						'default'           => -1,
						'sanitize_callback' => static function ( $value ) {
							return (int) $value;
						},
					),
					'force' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Permission callback for public read endpoints.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public static function public_permission( $request ) {
		$slug = $request->get_param( 'slug' );

		// When public access is disabled, require the user to be logged in.
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( empty( $settings['public_access'] ) && ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'You must be logged in to view this documentation.', 'nvoos-docs-hub' ),
				array( 'status' => 401 )
			);
		}

		/**
		 * Filter whether the current user can read a documentation section.
		 *
		 * Return false to deny access to a specific slug.
		 *
		 * @since 1.0.0
		 *
		 * @param bool   $can_read Whether the current user can read.
		 * @param string $slug     The requested page slug (empty for manifest/search).
		 */
		$can_read = apply_filters( 'nvoos_docs_hub_can_read_section', true, (string) $slug );

		if ( ! $can_read ) {
			return new WP_Error(
				'forbidden',
				__( 'You do not have permission to view this documentation section.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Permission callback for public assistant endpoints.
	 *
	 * Mirrors public_permission() and additionally hides the endpoint when
	 * the assistant is disabled or not configured.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public static function assistant_public_permission( $request ) {
		$public = self::public_permission( $request );
		if ( is_wp_error( $public ) ) {
			return $public;
		}
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Assistant' ) || ! NV_oOS_Docs_Hub_Assistant::is_enabled() ) {
			return new WP_Error(
				'assistant_disabled',
				__( 'The documentation assistant is not enabled.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		return true;
	}

	/**
	 * Validate the assistant question argument (2–2000 characters).
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $value Raw value.
	 * @return true|WP_Error
	 */
	public static function validate_assistant_question( $value ) {
		$value  = trim( (string) $value );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		if ( $length < 2 || $length > 2000 ) {
			return new WP_Error(
				'invalid_question',
				__( 'The question must be between 2 and 2000 characters.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		return true;
	}

	/**
	 * Validate the optional page slug argument (empty or slug-like).
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $value Raw value.
	 * @return true|WP_Error
	 */
	public static function validate_assistant_page( $value ) {
		$value = trim( (string) $value, '/' );
		if ( '' === $value || preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $value ) ) {
			return true;
		}
		return new WP_Error( 'invalid_page', __( 'The page slug is not valid.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
	}

	/**
	 * Validate the optional selection argument (≤1500 characters).
	 *
	 * @since 0.11.0
	 *
	 * @param mixed $value Raw value.
	 * @return true|WP_Error
	 */
	public static function validate_assistant_selection( $value ) {
		$value  = trim( (string) $value );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		if ( $length > 1500 ) {
			return new WP_Error(
				'selection_too_long',
				__( 'The selected text is too long. Select a shorter passage and try again.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		return true;
	}

	/**
	 * Permission callback for admin-only endpoints.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public static function admin_permission( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by WordPress REST API.
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'forbidden',
				__( 'Administrator access required.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Capability required to view feedback / insights.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function insights_capability() {
		return (string) apply_filters( 'nvoos_docs_hub_insights_capability', 'manage_options' );
	}

	/**
	 * Permission callback for admin-only insights endpoints.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public static function insights_permission( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by WordPress REST API.
		if ( ! current_user_can( self::insights_capability() ) ) {
			return new WP_Error(
				'forbidden',
				__( 'You do not have permission to view documentation insights.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Verify the REST nonce for admin actions (header or _wpnonce param).
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	private static function verify_admin_rest_nonce( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce ) {
			$nonce = (string) $request->get_param( '_wpnonce' );
		}
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'invalid_nonce',
				__( 'Nonce verification failed.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * Validate a page slug parameter.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Slug to validate.
	 * @return bool
	 */
	public static function validate_slug( $slug ) {
		return (bool) preg_match( '/^[a-z0-9_\-\/]{1,200}$/', (string) $slug );
	}

	/**
	 * GET /manifest — returns the documentation manifest.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function get_manifest( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();

		// When the cache is empty, schedule an async rebuild instead of
		// running the full rebuild inline — a blocking sync rebuild inside
		// a REST request can exceed the PHP max_execution_time on large
		// repos and cause a critical error / white screen for the visitor.
		// The async path returns quickly; the visitor sees an empty index
		// while the background job populates it.
		if ( false === $manifest ) {
			// Only attempt auto-rebuild when an admin is logged in
			// (avoid triggering rebuilds for every anonymous visitor).
			if ( current_user_can( 'manage_options' ) ) {
				NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async();
			}
		}

		if ( ! is_array( $manifest ) ) {
			$manifest = array(
				'version'       => NVOOS_DOCS_HUB_VERSION,
				'built_at'      => 0,
				'cache_version' => '0',
				'tree'          => array(),
				'slug_map'      => array(),
				'total_pages'   => 0,
				'broken_links'  => array(),
			);
		}

		// Shared visibility filter: strips .context/ for non-admins, draft for
		// non-editors, audience-gated pages for unauthorized principals and
		// excludes hidden pages from the navigable manifest.
		self::ensure_visibility();
		$signature = NV_oOS_Docs_Hub_Visibility::signature();
		$manifest  = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );

		$response = rest_ensure_response( $manifest );
		$headers  = NV_oOS_Docs_Hub_Visibility::cache_headers(
			$signature,
			isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : ''
		);
		foreach ( $headers as $header_name => $header_value ) {
			$response->header( $header_name, $header_value );
		}
		return $response;
	}

	/**
	 * GET /pages/{slug} — returns a single page payload.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_page( $request ) {
		$slug = sanitize_text_field( $request->get_param( 'slug' ) );

		if ( ! preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $slug ) ) {
			return new WP_Error(
				'invalid_slug',
				__( 'Invalid page slug.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$cache   = new NV_oOS_Docs_Hub_Cache();
		$payload = $cache->get_page( $slug );

		if ( false === $payload ) {
			// When page cache is empty, schedule an async rebuild instead
			// of running the sync rebuild inline (same rationale as get_manifest).
			if ( current_user_can( 'manage_options' ) ) {
				NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async();
			}
		}

		if ( ! is_array( $payload ) ) {
			return new WP_Error(
				'not_found',
				__( 'Page not found.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}

		// Shared visibility check: .context admin-only, drafts require the
		// editor capability, audience groups must match. Guests get a 404 to
		// avoid leaking existence; logged-in principals get an explicit 403.
		self::ensure_visibility();
		if ( ! NV_oOS_Docs_Hub_Visibility::can_read( $slug, $payload ) ) {
			if ( is_user_logged_in() ) {
				return new WP_Error(
					'forbidden',
					__( 'You do not have permission to view this documentation section.', 'nvoos-docs-hub' ),
					array( 'status' => 403 )
				);
			}
			return new WP_Error(
				'not_found',
				__( 'Page not found.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}

		$payload   = NV_oOS_Docs_Hub_Visibility::filter_page_payload( $payload );
		$signature = NV_oOS_Docs_Hub_Visibility::signature();
		$response  = rest_ensure_response( $payload );
		$headers   = NV_oOS_Docs_Hub_Visibility::cache_headers(
			$signature,
			md5( $slug . '|' . (int) ( $payload['last_modified'] ?? 0 ) )
		);
		foreach ( $headers as $header_name => $header_value ) {
			$response->header( $header_name, $header_value );
		}
		return $response;
	}

	/**
	 * GET /search — full-text search over the documentation.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function search( $request ) {
		$q     = sanitize_text_field( (string) $request->get_param( 'q' ) );
		$limit = absint( $request->get_param( 'limit' ) );
		$log_q = substr( $q, 0, 100 );

		if ( '' === $q ) {
			return new WP_Error(
				'missing_query',
				__( 'Search query is required.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		// Enforce maximum lengths.
		$q = substr( $q, 0, 100 );
		if ( 0 === $limit ) {
			$settings = class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ? NV_oOS_Docs_Hub_Plugin::get_settings() : array();
			$limit    = isset( $settings['search_max_results'] ) ? (int) $settings['search_max_results'] : 20;
		}
		$limit = max( 1, min( 50, $limit ) );

		$offset = absint( $request->get_param( 'offset' ) );
		$source = substr( sanitize_text_field( (string) $request->get_param( 'source' ) ), 0, 64 );
		$tag    = substr( sanitize_text_field( (string) $request->get_param( 'tag' ) ), 0, 64 );
		$type   = strtolower( substr( sanitize_text_field( (string) $request->get_param( 'type' ) ), 0, 32 ) );

		if ( '' !== $type && ! in_array( $type, array( 'tutorial', 'how-to', 'reference', 'explanation' ), true ) ) {
			return new WP_Error(
				'invalid_type',
				__( 'Invalid search type filter.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Search' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-search.php';
		}

		self::ensure_visibility();
		$signature = NV_oOS_Docs_Hub_Visibility::signature();

		// The engine applies visibility filtering, explicit filters, field
		// weighting, boosts, snippets/highlights and graceful fallback when no
		// index has been built yet.
		$result = NV_oOS_Docs_Hub_Search::search(
			$q,
			array(
				'limit'  => $limit,
				'offset' => $offset,
				'source' => $source,
				'tag'    => $tag,
				'type'   => $type,
			)
		);

		if ( class_exists( 'NV_oOS_Docs_Hub_Events' ) ) {
			NV_oOS_Docs_Hub_Events::record_search( $log_q, $result['results'], '', 'rest' );
		}

		$payload = array(
			'results' => $result['results'],
			'total'   => (int) $result['total'],
			'query'   => $q,
			'limit'   => (int) $result['limit'],
			'offset'  => (int) $result['offset'],
		);
		if ( ! empty( $result['fallback'] ) ) {
			$payload['fallback'] = true;
		}

		$cache         = new NV_oOS_Docs_Hub_Cache();
		$manifest      = $cache->get_manifest();
		$cache_version = is_array( $manifest ) && isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '';
		$etag_token    = substr(
			md5( $cache_version . '|' . wp_json_encode( array( $q, $limit, $offset, $source, $tag, $type ) ) . '|' . $signature ),
			0,
			32
		);
		$headers       = NV_oOS_Docs_Hub_Visibility::cache_headers( $signature, $etag_token );

		if ( ! empty( $headers['ETag'] ) ) {
			$if_none_match = self::request_if_none_match( $request );
			if ( '' !== $if_none_match && NV_oOS_Docs_Hub_Llms::etag_matches( $if_none_match, $headers['ETag'] ) ) {
				$not_modified = new WP_REST_Response( null, 304 );
				foreach ( $headers as $header_name => $header_value ) {
					$not_modified->header( $header_name, $header_value );
				}
				return $not_modified;
			}
		}

		$response = rest_ensure_response( $payload );
		foreach ( $headers as $header_name => $header_value ) {
			$response->header( $header_name, $header_value );
		}
		return $response;
	}

	/**
	 * POST /rebuild — triggers a documentation rebuild.
	 *
	 * Async by default (returns 202-style queued response with the
	 * current job summary). Pass `?sync=1` to run inline — preserved
	 * for tests and CLI back-compat.
	 *
	 * @since 1.0.0
	 * @since 1.2.0 Async by default; sync via `?sync=1`.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rebuild( $request ) {
		// Verify nonce.
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'invalid_nonce',
				__( 'Nonce verification failed.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		$sync = filter_var( $request->get_param( 'sync' ), FILTER_VALIDATE_BOOLEAN );
		if ( $sync ) {
			$result = NV_oOS_Docs_Hub_Rebuild_Job::run();
			if ( ! $result['success'] ) {
				return new WP_Error(
					'rebuild_failed',
					! empty( $result['error'] ) ? (string) $result['error'] : __( 'Documentation rebuild failed.', 'nvoos-docs-hub' ),
					array( 'status' => 500 )
				);
			}
			return rest_ensure_response( $result );
		}

		$summary  = NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async();
		$response = rest_ensure_response(
			array_merge(
				$summary,
				array( 'status' => 'queued' )
			)
		);
		$response->set_status( 202 );
		return $response;
	}

	/**
	 * GET /rebuild/status — returns the current rebuild progress snapshot.
	 *
	 * @since 1.2.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function rebuild_status( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$response = rest_ensure_response( NV_oOS_Docs_Hub_Rebuild_State::to_summary() );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /rebuild/cancel — cancels an in-flight rebuild.
	 *
	 * @since 1.2.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rebuild_cancel( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		// Permission + wp_rest nonce already enforced by admin_permission()
		// + WordPress REST cookie-auth, identical to /rebuild.
		return rest_ensure_response( NV_oOS_Docs_Hub_Rebuild_Job::cancel_async() );
	}

	/**
	 * POST /rebuild/resume — resumes a stalled / failed rebuild.
	 *
	 * @since 1.2.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rebuild_resume( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		// Permission + wp_rest nonce already enforced by admin_permission()
		// + WordPress REST cookie-auth, identical to /rebuild.
		return rest_ensure_response( NV_oOS_Docs_Hub_Rebuild_Job::resume_async() );
	}

	/**
	 * POST /fix-links — apply broken-link fixes to source Markdown files.
	 *
	 * @since 1.3.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function fix_links( $request ) {
		// Verify nonce (WordPress REST cookie auth handles this via
		// admin_permission, but we double-check for belt-and-suspenders).
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'nvoos_dh_forbidden',
				__( 'You do not have permission to fix links.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		// Guard: don't allow link-fixing while a rebuild is in progress.
		$state = NV_oOS_Docs_Hub_Rebuild_State::get();
		if ( ! in_array( $state['phase'], array( 'idle', 'done' ), true ) ) {
			return new WP_Error(
				'nvoos_dh_rebuild_in_progress',
				__( 'A documentation rebuild is currently in progress. Please wait until it completes before fixing links.', 'nvoos-docs-hub' ),
				array( 'status' => 409 )
			);
		}

		$fixes   = $request->get_param( 'fixes' );
		$dry_run = (bool) $request->get_param( 'dry_run' );

		if ( ! is_array( $fixes ) || empty( $fixes ) ) {
			return new WP_Error(
				'nvoos_dh_missing_fixes',
				__( 'No fix entries provided.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		// Load the manifest to get the slug_map for absolute path resolution.
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		$slug_map = is_array( $manifest ) && isset( $manifest['slug_map'] )
			? (array) $manifest['slug_map']
			: array();

		$mode       = $dry_run ? 'dry_run' : 'apply';
		$link_fixer = new NV_oOS_Docs_Hub_Link_Fixer();
		$results    = $link_fixer->apply_fixes( $fixes, $slug_map, $mode );

		// If fixes were actually applied (non-dry-run), clear the cache so the
		// next page load picks up the corrected content.
		if ( ! $dry_run && $results['fixed'] > 0 ) {
			$cache->clear();
		}

		return rest_ensure_response(
			array(
				'success' => empty( $results['errors'] ),
				'results' => $results,
				'dry_run' => $dry_run,
			)
		);
	}

	/**
	 * GET /health — returns system health information.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function health( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();

		$total_pages  = is_array( $manifest ) ? ( $manifest['total_pages'] ?? 0 ) : 0;
		$broken_links = is_array( $manifest ) ? count( $manifest['broken_links'] ?? array() ) : 0;
		$last_built   = $cache->get_last_built();

		return rest_ensure_response(
			array(
				'total_pages'  => $total_pages,
				'broken_links' => $broken_links,
				'last_built'   => $last_built,
				'version'      => NVOOS_DOCS_HUB_VERSION,
				'rebuild'      => NV_oOS_Docs_Hub_Rebuild_State::to_summary(),
			)
		);
	}

	/**
	 * GET /remote/tree — list Markdown/txt files in a remote repo for the picker.
	 *
	 * Admin-only. When the optional `index` parameter points at a saved
	 * remote_repos entry, the persisted token is reused so the browser
	 * never has to round-trip a fresh PAT.
	 *
	 * @since 0.3.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function remote_tree( $request ) {
		try {
			$owner = (string) $request->get_param( 'owner' );
			$repo  = (string) $request->get_param( 'repo' );
			$ref   = (string) $request->get_param( 'ref' );
			$path  = (string) $request->get_param( 'path' );
			$index = (int) $request->get_param( 'index' );
			$force = (bool) $request->get_param( 'force' );

			// Reuse the persisted token (if any) instead of asking the browser to send it.
			$token    = '';
			$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
			$repos    = isset( $settings['remote_repos'] ) && is_array( $settings['remote_repos'] )
				? $settings['remote_repos']
				: array();

			// Remote import is opt-in: when the toggle is off, never contact
			// the GitHub hosts, even from this admin-only endpoint.
			if ( empty( $settings['enable_remote_repos'] ) ) {
				return new WP_Error(
					'nvoos_docs_hub_remote_disabled',
					__( 'Remote repositories are disabled. Enable them in Settings → NV oOS Docs Hub to use the file picker.', 'nvoos-docs-hub' ),
					array( 'status' => 403 )
				);
			}
			// Bounds-check the index against the saved repo list so a tampered request
			// can't reach into other array keys.
			if ( $index >= 0
				&& $index < count( $repos )
				&& isset( $repos[ $index ] )
				&& is_array( $repos[ $index ] )
				&& isset( $repos[ $index ]['token'] )
			) {
				$token = (string) $repos[ $index ]['token'];
			}

			$fetcher = new NV_oOS_Docs_Hub_Remote_Repo();
			$result  = $fetcher->fetch_tree_for_admin(
				array(
					'owner' => $owner,
					'repo'  => $repo,
					'ref'   => '' !== $ref ? $ref : 'HEAD',
					'path'  => $path,
					'token' => $token,
					'force' => $force,
				)
			);

			if ( is_wp_error( $result ) ) {
				$result->add_data( array( 'status' => 502 ) );
				return $result;
			}

			return rest_ensure_response( $result );
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional diagnostic
			error_log(
				sprintf(
					'[NV oOS Docs Hub] remote_tree fatal: %s in %s:%d',
					$e->getMessage(),
					$e->getFile(),
					$e->getLine()
				)
			);
			return new WP_Error(
				'nvoos_docs_hub_fetch_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * GET /lint — returns content lint items and counts (admin only).
	 *
	 * @since 0.6.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function lint( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Lint' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-lint.php';
		}

		$result   = NV_oOS_Docs_Hub_Lint::run();
		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Ensure the visibility service class is loaded.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	private static function ensure_visibility() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-visibility.php';
		}
	}

	/**
	 * Run a simple PHP-based search over the search index.
	 *
	 * @since 1.0.0
	 *
	 * @param string $q            Search query.
	 * @param int    $limit        Maximum results to return.
	 * @param array  $search_index Search index entries.
	 * @return array
	 */
	/**
	 * GET /llms.txt — llms.txt directory (REST fallback).
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function llms_txt( $request ) {
		return self::raw_response( NV_oOS_Docs_Hub_Llms::build_response( 'llms', self::request_if_none_match( $request ) ) );
	}

	/**
	 * GET /llms-full.txt — concatenated Markdown (REST fallback).
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function llms_full( $request ) {
		return self::raw_response( NV_oOS_Docs_Hub_Llms::build_response( 'full', self::request_if_none_match( $request ) ) );
	}

	/**
	 * GET /skill.md — capability summary (REST fallback).
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function skill_md( $request ) {
		return self::raw_response( NV_oOS_Docs_Hub_Skill::build_response( self::request_if_none_match( $request ) ) );
	}

	/**
	 * GET /pages/{slug}.md and /markdown/{slug} — Markdown export.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function markdown_page( $request ) {
		$slug    = sanitize_text_field( (string) $request->get_param( 'slug' ) );
		$include = ! empty( $request->get_param( 'frontmatter' ) );
		return self::raw_response( NV_oOS_Docs_Hub_Markdown::build_response( $slug, self::request_if_none_match( $request ), $include ) );
	}

	/**
	 * POST /mcp — Docs MCP JSON-RPC endpoint (REST fallback).
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function mcp( $request ) {
		return self::raw_response( NV_oOS_Docs_Hub_MCP::handle_request( (string) $request->get_body() ) );
	}

	/**
	 * GET /discovery/{name} — MCP discovery documents (REST fallback).
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function discovery( $request ) {
		$name = sanitize_text_field( (string) $request->get_param( 'name' ) );
		return self::raw_response( NV_oOS_Docs_Hub_Discovery::build_response( $name, self::request_if_none_match( $request ) ) );
	}

	/**
	 * Convert a raw response array into a WP_REST_Response.
	 *
	 * For JSON responses the body is decoded so REST clients get a real JSON
	 * payload; text/Markdown responses keep their string body and are emitted
	 * verbatim by maybe_serve_raw_request().
	 *
	 * @since 0.7.0
	 *
	 * @param array $response Response array (status, headers, body).
	 * @return WP_REST_Response
	 */
	private static function raw_response( $response ) {
		$status  = (int) ( $response['status'] ?? 200 );
		$headers = isset( $response['headers'] ) && is_array( $response['headers'] ) ? $response['headers'] : array();
		$body    = isset( $response['body'] ) ? (string) $response['body'] : '';

		$content_type = '';
		foreach ( $headers as $name => $value ) {
			if ( 'content-type' === strtolower( (string) $name ) ) {
				$content_type = strtolower( (string) $value );
				break;
			}
		}

		$data = $body;
		if ( 0 === strpos( $content_type, 'application/json' ) && '' !== $body ) {
			$decoded = json_decode( $body, true );
			if ( null !== $decoded || 'null' === strtolower( trim( $body ) ) ) {
				$data = $decoded;
			}
		}

		$rest = new WP_REST_Response( $data, $status );
		foreach ( $headers as $name => $value ) {
			$rest->header( $name, $value );
		}
		return $rest;
	}

	/**
	 * Emit text/Markdown REST responses verbatim instead of JSON-encoding them.
	 *
	 * @since 0.7.0
	 *
	 * @param bool             $served  Whether a response was already served.
	 * @param WP_REST_Response $result  REST response.
	 * @param WP_REST_Request  $request REST request.
	 * @param WP_REST_Server   $server  REST server.
	 * @return bool
	 */
	public static function maybe_serve_raw_request( $served, $result, $request, $server ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by filter signature.
		if ( $served || ! ( $result instanceof WP_REST_Response ) ) {
			return $served;
		}

		$headers      = $result->get_headers();
		$content_type = '';
		foreach ( $headers as $name => $value ) {
			if ( 'content-type' === strtolower( (string) $name ) ) {
				$content_type = strtolower( (string) $value );
				break;
			}
		}
		if ( 0 !== strpos( $content_type, 'text/' ) ) {
			return $served;
		}

		$data = $result->get_data();
		if ( ! is_string( $data ) ) {
			return $served;
		}

		foreach ( $headers as $name => $value ) {
			header( $name . ': ' . $value, true );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Server-built Markdown/text, not user-controlled HTML.
		echo $data;
		return true;
	}

	/**
	 * Read the If-None-Match header from a REST request.
	 *
	 * @since 0.7.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return string
	 */
	private static function request_if_none_match( $request ) {
		$value = $request->get_header( 'if_none_match' );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * POST /events — ingest batched client analytics events.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function events( $request ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Events' ) || ! NV_oOS_Docs_Hub_Events::is_enabled() ) {
			$response = new WP_REST_Response( null, 204 );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}

		if ( NV_oOS_Docs_Hub_Events::dnt_request() ) {
			$response = new WP_REST_Response( null, 204 );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}

		$limited = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'events' );
		if ( empty( $limited['allowed'] ) ) {
			$response = new WP_REST_Response(
				array(
					'code'    => 'rate_limited',
					'message' => __( 'Too many requests. Please try again later.', 'nvoos-docs-hub' ),
				),
				429
			);
			$response->header( 'Retry-After', (string) max( 1, (int) $limited['retry_after'] ) );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}

		if ( strlen( (string) $request->get_body() ) > 16384 ) {
			return new WP_Error( 'payload_too_large', __( 'Event payload is too large.', 'nvoos-docs-hub' ), array( 'status' => 413 ) );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) || ! isset( $params['events'] ) || ! is_array( $params['events'] ) ) {
			return new WP_Error( 'invalid_events', __( 'Request must include an events array.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}
		if ( count( $params['events'] ) > 25 ) {
			return new WP_Error( 'too_many_events', __( 'At most 25 events may be sent per request.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}

		$result   = NV_oOS_Docs_Hub_Events::ingest_events( $params['events'], NV_oOS_Docs_Hub_Events::current_source_class() );
		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /feedback — submit public feedback.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function feedback_submit( $request ) {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( empty( $settings['feedback_enabled'] ) ) {
			return new WP_Error( 'feedback_disabled', __( 'Feedback is not enabled.', 'nvoos-docs-hub' ), array( 'status' => 403 ) );
		}

		$limited = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'feedback' );
		if ( empty( $limited['allowed'] ) ) {
			$response = new WP_REST_Response(
				array(
					'code'    => 'rate_limited',
					'message' => __( 'Too many feedback submissions. Please try again later.', 'nvoos-docs-hub' ),
				),
				429
			);
			$response->header( 'Retry-After', (string) max( 1, (int) $limited['retry_after'] ) );
			return $response;
		}

		// Honeypot field: pretend success without storing anything.
		$hp = (string) $request->get_param( 'nvoos_docs_hp' );
		if ( '' !== trim( $hp ) ) {
			return rest_ensure_response(
				array(
					'recorded' => true,
					'id'       => 0,
				)
			);
		}

		/**
		 * Filter whether feedback submissions must match the site origin.
		 *
		 * @since 0.8.0
		 *
		 * @param bool $check Whether to check the Origin header when present.
		 */
		if ( apply_filters( 'nvoos_docs_hub_feedback_origin_check', true ) ) {
			$origin = (string) $request->get_header( 'origin' );
			if ( '' !== $origin ) {
				$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
				$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
				if ( is_string( $origin_host ) && is_string( $site_host ) && strtolower( $origin_host ) !== strtolower( $site_host ) ) {
					return new WP_Error( 'forbidden_origin', __( 'Feedback must be submitted from this site.', 'nvoos-docs-hub' ), array( 'status' => 403 ) );
				}
			}
		}

		$slug = isset( $settings['feedback_enabled'] ) ? NV_oOS_Docs_Hub_Feedback::normalize_target( (string) $request->get_param( 'slug' ) ) : '';
		if ( '' === $slug ) {
			return new WP_Error( 'invalid_slug', __( 'A valid page slug is required.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}

		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		$entry    = is_array( $manifest ) && isset( $manifest['slug_map'][ $slug ] ) && is_array( $manifest['slug_map'][ $slug ] ) ? $manifest['slug_map'][ $slug ] : null;
		if ( null === $entry ) {
			return new WP_Error( 'not_found', __( 'Page not found.', 'nvoos-docs-hub' ), array( 'status' => 404 ) );
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) && ! NV_oOS_Docs_Hub_Visibility::can_read( $slug, $entry ) ) {
			return new WP_Error( 'not_found', __( 'Page not found.', 'nvoos-docs-hub' ), array( 'status' => 404 ) );
		}

		$kind  = sanitize_key( (string) ( $request->get_param( 'kind' ) ? $request->get_param( 'kind' ) : 'page' ) );
		$types = isset( $settings['feedback_types'] ) && is_array( $settings['feedback_types'] ) ? $settings['feedback_types'] : array( 'page' );
		// 'ai' accepts assistant answer feedback (recorded when feedback is enabled).
		$allowed = array( 'page', 'suggestion', 'ai' );
		foreach ( array( 'section', 'code' ) as $optional_kind ) {
			if ( in_array( $optional_kind, $types, true ) ) {
				$allowed[] = $optional_kind;
			}
		}
		$allowed = (array) apply_filters( 'nvoos_docs_hub_feedback_kinds', $allowed, $settings );
		if ( ! in_array( $kind, $allowed, true ) ) {
			return new WP_Error( 'invalid_kind', __( 'This feedback type is not enabled.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}

		$raw_rating = $request->get_param( 'rating' );
		if ( 'up' === $raw_rating || 1 === $raw_rating || '1' === (string) $raw_rating ) {
			$rating = 1;
		} elseif ( 'down' === $raw_rating || -1 === $raw_rating || '-1' === (string) $raw_rating ) {
			$rating = -1;
		} elseif ( null === $raw_rating || '' === $raw_rating || 0 === $raw_rating || '0' === (string) $raw_rating ) {
			$rating = 0;
		} else {
			return new WP_Error( 'invalid_rating', __( 'Rating must be up, down or omitted.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}

		$email = '';
		if ( ! empty( $settings['feedback_collect_email'] ) ) {
			$candidate = sanitize_email( (string) $request->get_param( 'email' ) );
			if ( '' !== trim( (string) $request->get_param( 'email' ) ) ) {
				if ( ! is_email( $candidate ) ) {
					return new WP_Error( 'invalid_email', __( 'Please provide a valid email address.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
				}
				$email = $candidate;
			}
		}

		$id = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'           => $slug,
				'kind'           => $kind,
				'rating'         => $rating,
				'comment'        => (string) $request->get_param( 'comment' ),
				'section_anchor' => (string) $request->get_param( 'section_anchor' ),
				'code_hash'      => (string) $request->get_param( 'code_hash' ),
				'page_url'       => (string) $request->get_param( 'page_url' ),
				'contact_email'  => $email,
				'reason'         => (string) $request->get_param( 'reason' ),
				'source_class'   => NV_oOS_Docs_Hub_Events::current_source_class(),
			)
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( $id->get_error_code(), $id->get_error_message(), array( 'status' => 400 ) );
		}

		return rest_ensure_response(
			array(
				'recorded' => true,
				'id'       => (int) $id,
			)
		);
	}

	/**
	 * GET /feedback — admin feedback list with filters and pagination.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function feedback_list( $request ) {
		$result   = NV_oOS_Docs_Hub_Feedback::query(
			array(
				'since'        => (string) $request->get_param( 'since' ),
				'until'        => (string) $request->get_param( 'until' ),
				'kind'         => (string) $request->get_param( 'kind' ),
				'rating'       => $request->get_param( 'rating' ),
				'slug'         => (string) $request->get_param( 'slug' ),
				'source_class' => (string) $request->get_param( 'source_class' ),
				'dismissed'    => (string) $request->get_param( 'dismissed' ),
				'page'         => (int) $request->get_param( 'page' ),
				'per_page'     => (int) $request->get_param( 'per_page' ),
			)
		);
		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /feedback/dismiss — mark a feedback row dismissed.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function feedback_dismiss( $request ) {
		$nonce = self::verify_admin_rest_nonce( $request );
		if ( is_wp_error( $nonce ) ) {
			return $nonce;
		}
		$id = (int) $request->get_param( 'id' );
		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_id', __( 'A valid feedback id is required.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}
		if ( null === NV_oOS_Docs_Hub_Feedback::get( $id ) ) {
			return new WP_Error( 'not_found', __( 'Feedback item not found.', 'nvoos-docs-hub' ), array( 'status' => 404 ) );
		}
		$ok = NV_oOS_Docs_Hub_Feedback::dismiss( $id );
		if ( ! $ok ) {
			return new WP_Error( 'dismiss_failed', __( 'Could not dismiss feedback.', 'nvoos-docs-hub' ), array( 'status' => 500 ) );
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Analytics' ) ) {
			NV_oOS_Docs_Hub_Analytics::clear_cache();
		}
		return rest_ensure_response(
			array(
				'dismissed' => true,
				'id'        => $id,
			)
		);
	}

	/**
	 * GET /insights/export — CSV export (admin + nonce).
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function insights_export( $request ) {
		$nonce = self::verify_admin_rest_nonce( $request );
		if ( is_wp_error( $nonce ) ) {
			return $nonce;
		}
		$dataset = sanitize_key( (string) ( $request->get_param( 'dataset' ) ? $request->get_param( 'dataset' ) : 'events' ) );
		if ( ! in_array( $dataset, array( 'events', 'feedback', 'searches', 'assistant' ), true ) ) {
			return new WP_Error( 'invalid_dataset', __( 'Unknown export dataset.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}
		$csv = NV_oOS_Docs_Hub_Analytics::export_csv(
			$dataset,
			array(
				'from' => (string) $request->get_param( 'from' ),
				'to'   => (string) $request->get_param( 'to' ),
			)
		);
		return self::raw_response(
			array(
				'status'  => 200,
				'headers' => array(
					'Content-Type'           => 'text/csv; charset=utf-8',
					'Content-Disposition'    => 'attachment; filename="docs-hub-' . $dataset . '-' . gmdate( 'Ymd' ) . '.csv"',
					'Cache-Control'          => 'no-store',
					'X-Content-Type-Options' => 'nosniff',
				),
				'body'    => $csv,
			)
		);
	}

	/**
	 * POST /assistant/ask — grounded documentation Q&A.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ask_assistant( $request ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Assistant' ) ) {
			return new WP_Error( 'assistant_unavailable', __( 'The documentation assistant is not available.', 'nvoos-docs-hub' ), array( 'status' => 503 ) );
		}

		if ( strlen( (string) $request->get_body() ) > 32768 ) {
			return new WP_Error( 'payload_too_large', __( 'The assistant request is too large.', 'nvoos-docs-hub' ), array( 'status' => 413 ) );
		}

		$history = $request->get_param( 'history' );
		if ( is_string( $history ) ) {
			$history = json_decode( $history, true );
		}

		$result = NV_oOS_Docs_Hub_Assistant::ask(
			(string) $request->get_param( 'question' ),
			array(
				'page'      => (string) $request->get_param( 'page' ),
				'selection' => (string) $request->get_param( 'selection' ),
				'history'   => is_array( $history ) ? $history : array(),
			)
		);

		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 503;
			if ( 429 === $status ) {
				$retry    = is_array( $data ) && isset( $data['retry_after'] ) ? max( 1, (int) $data['retry_after'] ) : 60;
				$response = new WP_REST_Response(
					array(
						'code'    => $result->get_error_code(),
						'message' => $result->get_error_message(),
					),
					429
				);
				$response->header( 'Retry-After', (string) $retry );
				$response->header( 'Cache-Control', 'no-store' );
				return $response;
			}
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => $status ) );
		}

		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /assistant/test — admin-only provider connectivity check.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function assistant_test( $request ) {
		$nonce = self::verify_admin_rest_nonce( $request );
		if ( is_wp_error( $nonce ) ) {
			return $nonce;
		}
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Assistant' ) ) {
			return new WP_Error( 'assistant_unavailable', __( 'The documentation assistant is not available.', 'nvoos-docs-hub' ), array( 'status' => 503 ) );
		}
		$response = rest_ensure_response( NV_oOS_Docs_Hub_Assistant::test_connection() );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /assistant/feedback — thumbs up/down on an assistant answer.
	 *
	 * Records an `ai_feedback` analytics event when analytics are enabled and
	 * an `ai` feedback row when feedback is enabled.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function assistant_feedback( $request ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Assistant' ) ) {
			return new WP_Error( 'assistant_unavailable', __( 'The documentation assistant is not available.', 'nvoos-docs-hub' ), array( 'status' => 503 ) );
		}

		$limited = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'feedback' );
		if ( empty( $limited['allowed'] ) ) {
			$response = new WP_REST_Response(
				array(
					'code'    => 'rate_limited',
					'message' => __( 'Too many requests. Please try again later.', 'nvoos-docs-hub' ),
				),
				429
			);
			$response->header( 'Retry-After', (string) max( 1, (int) $limited['retry_after'] ) );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}

		$rating = sanitize_key( (string) $request->get_param( 'rating' ) );
		if ( ! in_array( $rating, array( 'up', 'down' ), true ) ) {
			return new WP_Error( 'invalid_rating', __( 'Rating must be up or down.', 'nvoos-docs-hub' ), array( 'status' => 400 ) );
		}

		$slug     = NV_oOS_Docs_Hub_Assistant::sanitize_slug( (string) $request->get_param( 'slug' ) );
		$result   = NV_oOS_Docs_Hub_Assistant::record_feedback( $rating, $slug );
		$response = rest_ensure_response( $result );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Run search.
	 *
	 * @param mixed $q Parameter.
	 * @param mixed $limit Parameter.
	 * @param mixed $search_index Parameter.
	 */
	public static function run_search( $q, $limit, $search_index ) {
		$q_lower = strtolower( $q );
		$results = array();

		foreach ( $search_index as $entry ) {
			$title   = strtolower( $entry['title'] ?? '' );
			$excerpt = strtolower( $entry['excerpt'] ?? '' );
			$slug    = $entry['slug'] ?? '';

			$score = 0;

			if ( false !== strpos( $title, $q_lower ) ) {
				$score += 10;
			}

			if ( false !== strpos( $excerpt, $q_lower ) ) {
				$score += 5;
			}

			if ( $score > 0 ) {
				// Build a snippet around the match.
				$match_pos = strpos( $excerpt, $q_lower );
				$snippet   = $excerpt;
				if ( false !== $match_pos ) {
					$start   = max( 0, $match_pos - 60 );
					$snippet = substr( $excerpt, $start, 200 );
				}

				$results[] = array(
					'slug'        => $slug,
					'title'       => $entry['title'],
					'excerpt'     => $snippet,
					'plugin_name' => $entry['plugin_name'] ?? '',
					'source'      => $entry['source'] ?? '',
					'score'       => $score,
				);
			}

			if ( count( $results ) >= $limit * 3 ) {
				break;
			}
		}

		// Sort by score descending.
		usort(
			$results,
			function ( $a, $b ) {
				return $b['score'] - $a['score'];
			}
		);

		return array_slice( $results, 0, $limit );
	}
}
