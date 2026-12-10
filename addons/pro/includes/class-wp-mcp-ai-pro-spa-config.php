<?php
/**
 * Pro SPA v2 Config — Shared runtime-config builder for the admin SPA page
 * and the [nvoos_pro_spa] front-end shortcode.
 *
 * Single source of truth for the `NVOOS_PRO_SPA` runtime shape consumed by
 * `addons/pro/assets/spa-v2/src/api/config.ts` (readProSpaConfig). The admin
 * loader and the shortcode both call `build()` so the two surfaces can never
 * drift apart.
 *
 * @package NV_oOS_Pro
 * @since   2.1.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WP_MCP_AI_Pro_SPA_Config
 *
 * @since 2.1.0
 */
class WP_MCP_AI_Pro_SPA_Config {

	/**
	 * Script handle for the esbuild IIFE bundle.
	 *
	 * @since 2.1.0
	 * @var string
	 */
	const SCRIPT_HANDLE = 'wp-mcp-ai-pro-spa-v2';

	/**
	 * Style handle for the extracted stylesheet.
	 *
	 * @since 2.1.0
	 * @var string
	 */
	const STYLE_HANDLE = 'wp-mcp-ai-pro-spa-v2';

	/**
	 * JS global name used by wp_localize_script.
	 *
	 * @since 2.1.0
	 * @var string
	 */
	const CONFIG_GLOBAL = 'NVOOS_PRO_SPA';

	/**
	 * Per-instance mode values accepted by the SPA.
	 *
	 * @since 2.1.0
	 * @var array
	 */
	const ALLOWED_MODES = array( 'admin', 'embedded' );

	/**
	 * Per-instance theme values accepted by the SPA.
	 *
	 * @since 2.1.0
	 * @var array
	 */
	const ALLOWED_THEMES = array( 'auto', 'light', 'dark' );

	/**
	 * Build the full NVOOS_PRO_SPA runtime array.
	 *
	 * @since 2.1.0
	 *
	 * @param array $per_instance {
	 *     Optional. Per-instance (shortcode) overrides.
	 *
	 *     @type int    $assistant_id          Assistant post ID (0 = server default).
	 *     @type string $mode                  'admin' or 'embedded'.
	 *     @type string $theme                 'auto', 'light', or 'dark'.
	 *     @type string $height                Optional CSS height for embedded instances.
	 *     @type bool   $guest                 Whether to enable guest access.
	 *     @type bool   $allow_sensitive_tools Whether sensitive tools are permitted.
	 *     @type bool   $show_sidebar          Whether embedded mode renders the transcripts sidebar.
	 *     @type bool   $assistant_selector    Whether embedded mode renders the assistant
	 *                                          switcher for logged-in users. Defaults to
	 *                                          true for the admin surface and false for
	 *                                          shortcode instances (opt-in per shortcode).
	 *     @type bool   $cron_monitor          Whether the SPA connects to the cron-status job
	 *                                         stream on mount. Defaults to true. Set to false
	 *                                         for embedded surfaces on constrained hosts
	 *                                         (e.g. WordPress Playground), where the blocking
	 *                                         SSE stream plus its REST poll fallback exhausts
	 *                                         the worker's request budget.
	 *     @type array  $routes                Route allowlist for the instance.
	 * }
	 * @return array Runtime array for wp_localize_script.
	 */
	public static function build( array $per_instance = array() ) {
		$user     = wp_get_current_user();
		$user_id  = get_current_user_id();
		$is_admin = current_user_can( 'manage_options' );

		$assistant_id = isset( $per_instance['assistant_id'] ) ? absint( $per_instance['assistant_id'] ) : 0;

		// Fall back to the site-wide default assistant when none requested.
		// Historically this delegated to a WP_MCP_AI_Assistant_Manager class
		// that never shipped, so the fallback silently did nothing and the
		// SPA mounted with no assistant selected.
		if ( 0 === $assistant_id && function_exists( 'wp_mcp_ai_pro_get_default_assistant_id' ) ) {
			$assistant_id = absint( wp_mcp_ai_pro_get_default_assistant_id() );
		}

		// ---- guest access -------------------------------------------------
		$guest       = ! empty( $per_instance['guest'] );
		$guest_token = '';
		if ( $guest ) {
			$guest_token = self::mint_guest_token( $assistant_id );
			if ( '' === $guest_token ) {
				// Guest mode requested but unavailable — degrade to the
				// authenticated surface (guests will simply see no token).
				$guest = false;
			}
		}

		// ---- theme / mode clamps -------------------------------------------
		$theme = isset( $per_instance['theme'] ) ? sanitize_key( (string) $per_instance['theme'] ) : 'auto';
		if ( ! in_array( $theme, self::ALLOWED_THEMES, true ) ) {
			$theme = 'auto';
		}

		$mode = isset( $per_instance['mode'] ) ? sanitize_key( (string) $per_instance['mode'] ) : 'admin';
		// Keep the requested mode for the assistant-selector default below; the
		// effective mode is clamped afterwards.
		$requested_mode = $mode;
		if ( ! in_array( $mode, self::ALLOWED_MODES, true ) ) {
			$mode = 'embedded';
		}
		// The full admin surface (settings/tools/assistants/workflows) is
		// admin tooling — never expose it to non-admins, even on the front end.
		if ( 'admin' === $mode && ! $is_admin ) {
			$mode = 'embedded';
		}

		$routes = isset( $per_instance['routes'] ) && is_array( $per_instance['routes'] )
			? array_values( array_filter( array_map( 'sanitize_key', $per_instance['routes'] ) ) )
			: array( 'chat' );
		$routes = array_values( array_unique( $routes ) );

		// ---- assistant switcher (embedded mode) -----------------------------
		// Logged-in users may switch between assistants they are allowed to use.
		// Enabled by default on the admin surface (even when the mode is clamped
		// to embedded for non-admins); opt-in per shortcode instance.
		$assistant_selector = ! $guest && is_user_logged_in() && (
			array_key_exists( 'assistant_selector', $per_instance )
				? ! empty( $per_instance['assistant_selector'] )
				: 'admin' === $requested_mode
		);

		// ---- vector store pre-load (mirrors legacy chat.js) --------------------
		// Exposed so useBootstrap can surface the optional vector-store preload
		// notice; empty when the assistant has no vector store configured.
		$vector_store_id = '';
		if ( $assistant_id > 0 && class_exists( 'WP_MCP_AI_Assistant_CPT' ) ) {
			$assistant_config = WP_MCP_AI_Assistant_CPT::get_assistant_configuration( $assistant_id );
			if ( ! empty( $assistant_config['vector_store_id'] ) ) {
				$vector_store_id = (string) $assistant_config['vector_store_id'];
			}
		}

		// ---- per-instance SPA config ----------------------------------------
		$config = array(
			'assistantId'         => $assistant_id,
			'vectorStoreId'       => $vector_store_id,
			'theme'               => $theme,
			'allowSensitiveTools' => ! empty( $per_instance['allow_sensitive_tools'] ),
			'mode'                => $mode,
			'height'              => isset( $per_instance['height'] ) ? sanitize_text_field( $per_instance['height'] ) : '',
			'showSidebar'         => ! isset( $per_instance['show_sidebar'] ) || ! empty( $per_instance['show_sidebar'] ),
			'assistantSelector'   => $assistant_selector,
			// True when the shortcode explicitly pins a single assistant. Pinned
			// surfaces must always mount on that assistant and never honour a
			// remembered selection (which might belong to another surface).
			'pinnedAssistant'     => ! empty( $per_instance['assistant_id'] ),
			'cronMonitor'         => ! isset( $per_instance['cron_monitor'] ) || ! empty( $per_instance['cron_monitor'] ),
			'routes'              => $routes,
		);

		if ( $guest ) {
			$config['guest']      = true;
			$config['guestToken'] = $guest_token;
		}

		// ---- assistants pre-load (skip for guests — no auth surface) -------
		$assistants = array();
		if ( ! $guest && post_type_exists( 'mcp_ai_assistant' ) && class_exists( 'WP_MCP_AI_Assistant_CPT' ) ) {
			$query = new WP_Query(
				array(
					'post_type'      => 'mcp_ai_assistant',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);

			foreach ( $query->posts as $post ) {
				$assistant_cfg = WP_MCP_AI_Assistant_CPT::get_assistant_configuration( $post->ID );

				// Non-admin users only see assistants whose effective chat
				// capability they hold (empty / 'public' = everyone) — mirrors
				// the directory filter in the base REST controller.
				if ( ! $is_admin ) {
					$required = function_exists( 'wp_mcp_ai_get_effective_chat_capability' )
						? wp_mcp_ai_get_effective_chat_capability( $post->ID, 'rest' )
						: ( function_exists( 'wp_mcp_ai_get_required_chat_capability' )
							? wp_mcp_ai_get_required_chat_capability( $post->ID, 'rest' )
							: '' );
					if ( is_string( $required ) && '' !== $required && 'public' !== $required && ! current_user_can( $required ) ) {
						continue;
					}
				}

				$provider = isset( $assistant_cfg['provider'] ) ? sanitize_key( $assistant_cfg['provider'] ) : '';
				$model    = isset( $assistant_cfg['model'] ) ? (string) $assistant_cfg['model'] : '';

				$assistants[] = array(
					'id'       => $post->ID,
					'title'    => get_the_title( $post ),
					'provider' => $provider,
					'model'    => $model,
				);
			}
		}

		// When the resolved default assistant is not visible to this visitor
		// (e.g. it requires a capability they lack, or is unpublished), fall
		// back to the first accessible assistant so the UI never mounts on an
		// assistant the visitor cannot actually use.
		if ( ! $guest && $assistant_id && ! empty( $assistants ) ) {
			$visible_ids = wp_list_pluck( $assistants, 'id' );
			if ( ! in_array( $assistant_id, $visible_ids, true ) ) {
				$assistant_id = absint( $visible_ids[0] );
			}
		}

		// ---- chat profiles (2.2.0) -------------------------------------------
		// The catalogue is localized for the SPA selector; enforcement is
		// server-side (see WP_MCP_AI_Chat_Profile_Manager). The selector only
		// renders on the admin surface for logged-in users.
		$chat_profiles    = array();
		$current_profile  = WP_MCP_AI_Chat_Profile::PROFILE_WRITE;
		$profile_selector = false;
		if ( ! $guest && is_user_logged_in()
			&& class_exists( 'WP_MCP_AI_Chat_Profile_Manager' )
			&& WP_MCP_AI_Chat_Profile_Manager::is_enabled() ) {
			$current_profile  = WP_MCP_AI_Chat_Profile_Manager::resolve_slug( $user_id, null );
			$profile_selector = 'admin' === $requested_mode;
			foreach ( WP_MCP_AI_Chat_Profile_Registry::get_profiles() as $profile ) {
				$chat_profiles[] = $profile->to_array(
					WP_MCP_AI_Chat_Profile_Registry::can_user_select( $user_id, $profile->get_slug() )
				);
			}
		}
		$config['profile']         = $current_profile;
		$config['profileSelector'] = $profile_selector;

		// ---- runtime --------------------------------------------------------
		$runtime = array(
			'apiUrl'       => esc_url_raw( rest_url( 'mcp-ai/v1' ) ),
			'proApi'       => esc_url_raw( rest_url( 'mcp-ai-pro/v1' ) ),
			'nonce'        => $guest ? '' : wp_create_nonce( 'wp_rest' ),
			'config'       => $config,
			'endpoints'    => array(
				// Core chat endpoints (mcp-ai/v1).
				'chat'                => esc_url_raw( rest_url( 'mcp-ai/v1/chat' ) ),
				'chatClient'          => esc_url_raw( rest_url( 'mcp-ai/v1/chat-client' ) ),
				'transcripts'         => $guest ? '' : esc_url_raw( rest_url( 'mcp-ai/v1/chat-transcripts' ) ),
				'memory'              => $guest ? '' : esc_url_raw( rest_url( 'mcp-ai/v1/chat-memory' ) ),
				'tools'               => esc_url_raw( rest_url( 'mcp-ai/v1/tools' ) ),
				'assistants'          => $guest ? '' : esc_url_raw( rest_url( 'mcp-ai/v1/assistants' ) ),
				'settings'            => $guest ? '' : esc_url_raw( rest_url( 'mcp-ai/v1/settings' ) ),

				// WordPress media upload endpoint (matches legacy chat-spa).
				'upload'              => esc_url_raw( rest_url( 'wp/v2/media' ) ),

				// Pro endpoints (mcp-ai-pro/v1).
				'cost'                => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/cost' ) )
					: '',
				'crm'                 => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/crm' ) )
					: '',
				'approvals'           => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/approvals' ) )
					: '',
				'triggers'            => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/orchestration/triggers' ) )
					: '',
				'teams'               => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/teams' ) )
					: '',
				// Profession catalogue (090-p W1) — the assistant editor's selector.
				'professions'         => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/professions' ) )
					: '',
				// Org teams (users with roles) — 090-p W7.
				'orgTeams'            => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/org/teams' ) )
					: '',
				'portability'         => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/assistants' ) )
					: '',
				'security'            => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/security' ) )
					: '',
				'operations'          => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/operations' ) )
					: '',
				'diagnostics'         => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/diagnostics' ) )
					: '',
				'paperStore'          => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/paper-store' ) )
					: '',
				'tokenManager'        => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/token-manager' ) )
					: '',
				'orchestrationStats'  => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/orchestration/stats' ) )
					: '',
				'proOps'              => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/ops' ) )
					: '',
				'scheduleManager'     => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1' ) )
					: '',
				'workflowBuilder'     => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/orchestration/workflows' ) )
					: '',
				'workflowPresets'     => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/workflow-presets' ) )
					: '',
				'workflowNodes'       => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/workflow-builder' ) )
					: '',
				'workflowRuns'        => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/orchestration/runs' ) )
					: '',
				'wpBase'              => esc_url_raw( rest_url( 'wp/v2' ) ),
				'recordsSchema'       => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/records/schema' ) )
					: '',
				// Manifest-driven toolkit engine (Proposal 090-B §8). The generic
				// screens are shared with the Laravel runtime; the manifests live
				// in includes/toolkits/manifests/. Base is /toolkit-manifests, not
				// /toolkits, which the schedule-anything controller owns.
				'toolkits'            => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/toolkit-manifests' ) )
					: '',
				'dashboardsSchema'    => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/dashboards/schema' ) )
					: '',
				// Scoped database toolkit console (Proposal 167 P3). Admin-gated like
				// every other console write surface: the routes require
				// manage_options, so a non-admin session gets the empty string and
				// the screen is not mounted.
				'database'            => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/database' ) )
					: '',
				'chatChannels'        => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/chat-channels' ) )
					: '',
				'remoteSites'         => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/remote-sites' ) )
					: '',
				'skills'              => $is_admin && ! $guest
					? esc_url_raw( rest_url( 'mcp-ai/v1/skills' ) )
					: '',
				'mcpApps'             => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai/v1/mcp-apps' ) )
					: '',
				'mediaCc'             => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/media-cc' ) )
					: '',
				'blueprints'          => ! $guest && defined( 'WP_MCP_AI_PRO_FILE' ) && current_user_can( 'edit_posts' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/blueprints' ) )
					: '',
				'commandCenter'       => $is_admin && ! $guest && defined( 'WP_MCP_AI_PRO_FILE' )
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/command-center' ) )
					: '',
				'shortcuts'           => esc_url_raw( rest_url( 'mcp-ai-pro/v1/tool-shortcuts' ) ),
				'slashCommands'       => esc_url_raw( rest_url( 'mcp-ai-pro/v1/slash-commands' ) ),
				'okf'                 => WP_MCP_AI_Feature_Flags::okf()
					? esc_url_raw( rest_url( 'mcp-ai-pro/v1/okf' ) )
					: '',

				// NV oOS Content Graph (standalone plugin) — the knowledge-graph
				// page renders an unavailable state when it's not installed.
				'contentGraph'        => ( $is_admin && ! $guest && WP_MCP_AI_Feature_Flags::knowledge_graph() )
					? esc_url_raw( rest_url( 'nvoos-content-graph/v1' ) )
					: '',

				// NV oOS Docs Hub (standalone plugin) — the #/docs page mounts the
				// vendored Docs Hub island against this local REST base and renders
				// an unavailable state when the plugin is not installed. The filter
				// overrides the REST base (it now takes a wp-json REST base, not a
				// front-end URL — see Proposal 087).
				'docsHub'             => ( $is_admin && ! $guest && class_exists( 'NV_oOS_Docs_Hub_Plugin' ) )
					? (string) apply_filters(
						'wp_mcp_ai_pro_spa_docs_url',
						esc_url_raw( rest_url( 'nvoos-docs/v1' ) )
					)
					: '',

				// NV oOS Media Studio — the #/media page mounts the lazily-loaded
				// island against the local REST base; the asset URLs feed the page's
				// script/style loader. Empty when the addon is inactive — the page
				// then renders its unavailable state. The filter overrides the REST
				// base (it now takes a wp-json REST base, not a page URL — Proposal 087).
				'mediaStudio'         => ( $is_admin && ! $guest && WP_MCP_AI_Feature_Flags::media_studio() )
					? (string) apply_filters( 'wp_mcp_ai_pro_spa_media_studio_url', esc_url_raw( rest_url( 'nvoos-media-studio/v1' ) ) )
					: '',
				'mediaStudioAsset'    => ( $is_admin && ! $guest && WP_MCP_AI_Feature_Flags::media_studio() )
					? esc_url_raw( plugins_url( 'assets/dist/media-studio.js', 'nvoos-media-studio/nvoos-media-studio.php' ) )
					: '',
				'mediaStudioCss'      => ( $is_admin && ! $guest && WP_MCP_AI_Feature_Flags::media_studio() )
					? esc_url_raw( plugins_url( 'assets/dist/media-studio.css', 'nvoos-media-studio/nvoos-media-studio.php' ) )
					: '',

				// NV oOS Document Editor — same island contract as Media Studio.
				'documentEditor'      => ( $is_admin && ! $guest && WP_MCP_AI_Feature_Flags::document_editor() )
					? (string) apply_filters( 'wp_mcp_ai_pro_spa_document_editor_url', esc_url_raw( rest_url( 'nvoos-document-editor/v1' ) ) )
					: '',
				'documentEditorAsset' => ( $is_admin && ! $guest && WP_MCP_AI_Feature_Flags::document_editor() )
					? esc_url_raw( plugins_url( 'assets/dist/document-editor.js', 'nvoos-document-editor/nvoos-document-editor.php' ) )
					: '',
				'documentEditorCss'   => ( $is_admin && ! $guest && WP_MCP_AI_Feature_Flags::document_editor() )
					? esc_url_raw( plugins_url( 'assets/dist/document-editor.css', 'nvoos-document-editor/nvoos-document-editor.php' ) )
					: '',
			),
			'user'         => array(
				'id'           => $guest ? 0 : $user_id,
				'login'        => $guest ? '' : $user->user_login,
				'displayName'  => $guest ? '' : $user->display_name,
				'capabilities' => $guest ? array() : array_keys( $user->allcaps ),
				'assistant_id' => $assistant_id,
			),
			'mentionTypes' => array(),
			'assistants'   => $assistants,
			'profiles'     => $chat_profiles,
			// Server-side feature availability (Proposal 084 Phase 0) — the
			// map gate-driving surfaces consume instead of guessing from URLs.
			'features'     => WP_MCP_AI_Feature_Flags::all(),
			// WordPress site title (blogname) — branding surfaces render its
			// first few words and fall back to the product name client-side.
			'siteName'     => get_bloginfo( 'name' ),
		);

		// Populate mention types if the resolver is available.
		if ( class_exists( 'WP_MCP_AI_Context_Mention_Resolver' ) ) {
			$resolver                = new WP_MCP_AI_Context_Mention_Resolver();
			$types                   = $resolver->get_registered_types();
			$runtime['mentionTypes'] = is_array( $types ) ? $types : array();
		}

		/**
		 * Filter the runtime config before it is localized.
		 *
		 * @since 2.1.0
		 *
		 * @param array $runtime      Runtime array for the NVOOS_PRO_SPA global.
		 * @param array $per_instance Per-instance overrides passed to build().
		 */
		return apply_filters( 'wp_mcp_ai_pro_spa_runtime', $runtime, $per_instance );
	}

	/**
	 * Register the SPA v2 assets. Shared by the admin loader and the shortcode.
	 *
	 * @since 2.1.0
	 *
	 * @return bool True when the JS bundle exists and assets were registered.
	 */
	public static function register_assets() {
		$dist_dir = WP_MCP_AI_PRO_PATH . 'assets/spa-v2/assets/dist/';
		$dist_url = WP_MCP_AI_PRO_URL . 'assets/spa-v2/assets/dist/';

		$js_path  = $dist_dir . 'pro-spa.js';
		$css_path = $dist_dir . 'pro-spa.css';

		if ( ! file_exists( $js_path ) ) {
			if ( is_admin() ) {
				add_action(
					'admin_notices',
					function () {
						printf(
							'<div class="notice notice-warning"><p>%s</p></div>',
							esc_html__( 'NV oOS Pro SPA v2 assets not found. Run `npm run build` in addons/pro/assets/spa-v2/.', 'mcp-ai-wpoos' )
						);
					}
				);
			}
			return false;
		}

		// Use file modification time for cache-busting so browsers pick up
		// new builds immediately, even on sites where WP_MCP_AI_PRO_VERSION
		// hasn't been bumped.
		$version = defined( 'WP_MCP_AI_PRO_VERSION' ) ? WP_MCP_AI_PRO_VERSION : '2.0.0';
		$js_ver  = filemtime( $js_path ) ? filemtime( $js_path ) : $version;
		$css_ver = file_exists( $css_path ) ? filemtime( $css_path ) : $version;

		wp_register_script(
			self::SCRIPT_HANDLE,
			$dist_url . 'pro-spa.js',
			array( 'wp-i18n' ),
			$js_ver,
			true
		);

		wp_register_style(
			self::STYLE_HANDLE,
			$dist_url . 'pro-spa.css',
			array(),
			$css_ver
		);

		return true;
	}

	/**
	 * Enqueue the SPA assets and localize the runtime config.
	 *
	 * @since 2.1.0
	 *
	 * @param array $runtime Runtime array from build().
	 * @return void
	 */
	public static function enqueue( array $runtime ) {
		wp_set_script_translations(
			self::SCRIPT_HANDLE,
			'nvoos-pro-spa',
			WP_MCP_AI_PRO_PATH . 'languages'
		);

		wp_enqueue_script( self::SCRIPT_HANDLE );
		wp_enqueue_style( self::STYLE_HANDLE );

		wp_localize_script(
			self::SCRIPT_HANDLE,
			self::CONFIG_GLOBAL,
			$runtime
		);
	}

	/**
	 * Mint a guest access token for the given assistant, respecting the
	 * global guest-access security setting.
	 *
	 * @since 2.1.0
	 *
	 * @param int $assistant_id Assistant post ID.
	 * @return string Guest token or empty string when unavailable/disabled.
	 */
	public static function mint_guest_token( $assistant_id ) {
		$assistant_id = absint( $assistant_id );
		if ( ! $assistant_id ) {
			return '';
		}

		$settings = get_option( 'wp_mcp_ai_settings', array() );
		// The security section defaults this to true; treat a missing key as
		// enabled so pre-existing installs behave the same as before.
		if ( isset( $settings['allow_guest_access'] ) && empty( $settings['allow_guest_access'] ) ) {
			return '';
		}

		if ( ! class_exists( 'WP_MCP_AI_Shortcode' ) ) {
			return '';
		}

		$token = WP_MCP_AI_Shortcode::generate_guest_token( $assistant_id );

		return is_string( $token ) ? $token : '';
	}
}
