<?php
/**
 * NV oOS Docs Hub — Docs Editor REST controller.
 *
 * Admin-only endpoints backing the Docs Editor screen: page listing, reading,
 * saving (create/update), preview + lint, revisions (list/diff/restore),
 * rename and media upload. Every route requires the feature to be enabled
 * (`editor_enabled`), the `nvoos_docs_edit` capability (mapped to
 * `manage_options` by default) and a valid `wp_rest` nonce.
 *
 * All responses carry `Cache-Control: no-store` so draft content and edit
 * metadata are never cached by a proxy or the browser.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Docs Editor REST controller.
 *
 * @since 0.12.0
 */
class NV_oOS_Docs_Hub_Editor_REST {

	/**
	 * REST namespace (shared with the public Docs Hub endpoints).
	 *
	 * @var string
	 */
	const NAMESPACE = 'nvoos-docs/v1';

	/**
	 * Maximum nesting depth accepted for submitted frontmatter.
	 *
	 * @var int
	 */
	const MAX_FRONTMATTER_DEPTH = 4;

	/**
	 * Register the editor routes.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	public static function register_routes() {
		$permission = array( __CLASS__, 'editor_permission' );

		$routes = array(
			'/editor/pages'     => array( 'GET', 'get_pages', array() ),
			'/editor/page'      => array(
				'GET',
				'get_page',
				array(
					'slug' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			),
			'/editor/save'      => array( 'POST', 'save', array() ),
			'/editor/preview'   => array( 'POST', 'preview', array() ),
			'/editor/revisions' => array(
				'GET',
				'revisions',
				array(
					'slug' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			),
			'/editor/diff'      => array(
				'GET',
				'diff',
				array(
					'slug' => array(
						'type'     => 'string',
						'required' => true,
					),
					'from' => array(
						'type'     => 'string',
						'required' => true,
					),
					'to'   => array(
						'type'    => 'string',
						'default' => 'current',
					),
				),
			),
			'/editor/restore'   => array( 'POST', 'restore', array() ),
			'/editor/rename'    => array( 'POST', 'rename', array() ),
			'/editor/media'     => array( 'POST', 'media_upload', array() ),
			'/editor/propose'   => array( 'POST', 'propose', array() ),
		);

		foreach ( $routes as $route => $config ) {
			$args = array(
				'methods'             => 'GET' === $config[0] ? WP_REST_Server::READABLE : WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, $config[1] ),
				'permission_callback' => $permission,
			);
			if ( ! empty( $config[2] ) ) {
				$args['args'] = $config[2];
			}
			register_rest_route( self::NAMESPACE, $route, $args );
		}
	}

	/**
	 * Permission callback: editor enabled + capability + REST nonce.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 */
	public static function editor_permission( $request ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Writer' ) || ! NV_oOS_Docs_Hub_Writer::is_enabled() ) {
			return new WP_Error(
				'editor_disabled',
				__( 'The Docs Editor is disabled. Enable it in Settings → NV oOS Docs Hub.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		if ( ! current_user_can( NV_oOS_Docs_Hub_Writer::CAPABILITY ) ) {
			return new WP_Error(
				'forbidden',
				__( 'You do not have permission to edit documentation.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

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
	 * GET /editor/pages — list editable pages and editor metadata.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function get_pages( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by REST callback signature.
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-frontmatter.php';
		}

		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$pages    = NV_oOS_Docs_Hub_Writer::list_pages( $settings );
		foreach ( $pages as &$page_row ) {
			if ( is_array( $page_row ) ) {
				$page_row['editable'] = true;
				$page_row['propose']  = false;
			}
		}
		unset( $page_row );

		$github_pr = array(
			'enabled'   => class_exists( 'NV_oOS_Docs_Hub_GitHub_PR' ) && NV_oOS_Docs_Hub_GitHub_PR::is_enabled( $settings ),
			'available' => class_exists( 'NV_oOS_Docs_Hub_GitHub_PR' ) && NV_oOS_Docs_Hub_GitHub_PR::is_available( $settings ),
		);
		if ( $github_pr['available'] ) {
			$remote_pages = NV_oOS_Docs_Hub_GitHub_PR::list_pages();
			if ( ! empty( $remote_pages ) ) {
				$pages = array_merge( $pages, $remote_pages );
			}
		}

		return self::respond(
			array(
				'enabled'               => NV_oOS_Docs_Hub_Writer::is_enabled( $settings ),
				'can_edit'              => NV_oOS_Docs_Hub_Writer::can_edit(),
				'editable_sources'      => NV_oOS_Docs_Hub_Writer::editable_sources( $settings ),
				'revisions_max'         => class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ? NV_oOS_Docs_Hub_Revisions::max_revisions( $settings ) : 20,
				'types'                 => NV_oOS_Docs_Hub_Frontmatter::TYPES,
				'statuses'              => NV_oOS_Docs_Hub_Frontmatter::STATUSES,
				'verification_statuses' => NV_oOS_Docs_Hub_Frontmatter::VERIFICATION_STATUSES,
				'github_pr'             => $github_pr,
				'pages'                 => $pages,
			)
		);
	}

	/**
	 * GET /editor/page — read a page for editing (body + frontmatter + lint).
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_page( $request ) {
		$slug = (string) $request->get_param( 'slug' );
		$page = NV_oOS_Docs_Hub_Writer::read_for_edit( $slug );
		if ( is_wp_error( $page ) ) {
			// Remote pages cannot be written locally, but they can be proposed as
			// pull requests when GitHub PR authoring is available (0.13.0).
			if ( 'not_editable' === $page->get_error_code() && class_exists( 'NV_oOS_Docs_Hub_GitHub_PR' ) && NV_oOS_Docs_Hub_GitHub_PR::is_available() ) {
				$remote = NV_oOS_Docs_Hub_GitHub_PR::read_for_edit( $slug );
				if ( ! is_wp_error( $remote ) ) {
					$remote['lint']      = self::lint_page_content( $remote['slug'], $remote['relative_path'], $remote['content'], $remote['frontmatter'] );
					$remote['revisions'] = array();
					return self::respond( $remote );
				}
			}
			return $page;
		}

		$page['editable']  = true;
		$page['propose']   = false;
		$page['lint']      = self::lint_page_content( $page['slug'], $page['relative_path'], $page['content'], $page['frontmatter'] );
		$page['revisions'] = class_exists( 'NV_oOS_Docs_Hub_Revisions' )
			? NV_oOS_Docs_Hub_Revisions::list_for( $page['slug'] )
			: array();

		return self::respond( $page );
	}

	/**
	 * POST /editor/save — create or update a page.
	 *
	 * Accepts `slug` (update an existing editable page) or `new_path` (create
	 * a new page), the Markdown body in `content`, the full frontmatter map,
	 * an optional `status` shortcut (`publish`/`draft`/`deprecated`) and an
	 * optional change `message`.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( $request ) {
		$slug        = trim( (string) $request->get_param( 'slug' ) );
		$new_path    = trim( (string) $request->get_param( 'new_path' ) );
		$content     = (string) $request->get_param( 'content' );
		$message     = sanitize_text_field( (string) $request->get_param( 'message' ) );
		$frontmatter = self::prepare_frontmatter( $request );
		if ( is_wp_error( $frontmatter ) ) {
			return $frontmatter;
		}

		$args = array(
			'user_id' => get_current_user_id(),
			'message' => $message,
		);

		if ( '' !== $slug ) {
			$result = NV_oOS_Docs_Hub_Writer::update( $slug, $content, $frontmatter, $args );
		} elseif ( '' !== $new_path ) {
			$result = NV_oOS_Docs_Hub_Writer::create( $new_path, $content, $frontmatter, $args );
		} else {
			return new WP_Error(
				'invalid_path',
				__( 'Provide either a page slug to update or a new file path to create.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['lint']     = self::lint_page_content( $result['slug'], $result['relative_path'], $content, $frontmatter );
		$result['status']   = isset( $frontmatter['status'] ) ? (string) $frontmatter['status'] : 'published';
		$result['saved_at'] = time();
		$result['rebuild']  = null;

		if ( empty( $result['unchanged'] ) ) {
			$rebuild = self::enqueue_rebuild();
			if ( is_wp_error( $rebuild ) ) {
				return $rebuild;
			}
			$result['rebuild'] = $rebuild;
		}

		return self::respond( $result );
	}

	/**
	 * POST /editor/preview — render sanitized HTML and lint items for submitted content.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function preview( $request ) {
		$content     = (string) $request->get_param( 'content' );
		$frontmatter = self::sanitize_frontmatter( $request->get_param( 'frontmatter' ) );
		if ( ! is_array( $frontmatter ) ) {
			$frontmatter = array();
		}

		$slug     = trim( (string) $request->get_param( 'slug' ) );
		$relative = trim( (string) $request->get_param( 'relative_path' ) );
		if ( '' === $relative ) {
			$safe_slug = NV_oOS_Docs_Hub_Writer::sanitize_slug( $slug );
			$relative  = is_wp_error( $safe_slug ) ? 'preview.md' : $safe_slug . '.md';
		}
		if ( '' === $slug ) {
			$slug = 'preview';
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Renderer' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-renderer.php';
		}

		$html = NV_oOS_Docs_Hub_Renderer::render(
			$content,
			array(
				'mode'               => 'plain',
				'page_relative_path' => $relative,
				'asset_base_url'     => class_exists( 'NV_oOS_Docs_Hub_Media' ) ? NV_oOS_Docs_Hub_Media::asset_base_url() : '',
			)
		);

		return self::respond(
			array(
				'html'          => $html,
				'relative_path' => $relative,
				'lint'          => self::lint_page_content( $slug, $relative, $content, $frontmatter ),
			)
		);
	}

	/**
	 * GET /editor/revisions — list revisions for a page (newest first).
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function revisions( $request ) {
		$slug = NV_oOS_Docs_Hub_Writer::sanitize_slug( (string) $request->get_param( 'slug' ) );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		return self::respond(
			array(
				'slug'      => $slug,
				'revisions' => class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ? NV_oOS_Docs_Hub_Revisions::list_for( $slug ) : array(),
				'max'       => class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ? NV_oOS_Docs_Hub_Revisions::max_revisions() : 20,
			)
		);
	}

	/**
	 * GET /editor/diff — line-based diff between two revisions or a revision
	 * and the current file.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function diff( $request ) {
		$slug = (string) $request->get_param( 'slug' );
		$from = (string) $request->get_param( 'from' );
		$to   = (string) $request->get_param( 'to' );
		if ( '' === $to ) {
			$to = 'current';
		}
		if ( '' === $from ) {
			return new WP_Error(
				'invalid_argument',
				__( 'Provide a revision ID to compare from.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ) {
			return new WP_Error(
				'revisions_unavailable',
				__( 'Revisions are not available.', 'nvoos-docs-hub' ),
				array( 'status' => 501 )
			);
		}

		$result = NV_oOS_Docs_Hub_Revisions::diff( $slug, $from, $to );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::respond( $result );
	}

	/**
	 * POST /editor/restore — restore a revision, snapshotting the current
	 * content first.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function restore( $request ) {
		$slug = (string) $request->get_param( 'slug' );
		$id   = (string) $request->get_param( 'id' );
		if ( '' === $id ) {
			return new WP_Error(
				'invalid_argument',
				__( 'Provide the revision ID to restore.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ) {
			return new WP_Error(
				'revisions_unavailable',
				__( 'Revisions are not available.', 'nvoos-docs-hub' ),
				array( 'status' => 501 )
			);
		}

		$result = NV_oOS_Docs_Hub_Revisions::restore(
			$slug,
			$id,
			array(
				'user_id' => get_current_user_id(),
				'message' => sanitize_text_field( (string) $request->get_param( 'message' ) ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$page = NV_oOS_Docs_Hub_Writer::read_for_edit( $result['slug'] );
		if ( ! is_wp_error( $page ) ) {
			$result['lint']        = self::lint_page_content( $page['slug'], $page['relative_path'], $page['content'], $page['frontmatter'] );
			$result['content']     = $page['content'];
			$result['frontmatter'] = $page['frontmatter'];
		}

		$rebuild = self::enqueue_rebuild();
		if ( is_wp_error( $rebuild ) ) {
			return $rebuild;
		}
		$result['rebuild'] = $rebuild;

		return self::respond( $result );
	}

	/**
	 * POST /editor/rename — rename a page and record the old slug as an alias.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rename( $request ) {
		$slug     = (string) $request->get_param( 'slug' );
		$new_slug = trim( (string) $request->get_param( 'new_slug' ) );
		if ( '' === $new_slug ) {
			return new WP_Error(
				'invalid_slug',
				__( 'Provide the new page slug.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$result = NV_oOS_Docs_Hub_Writer::rename(
			$slug,
			$new_slug,
			array(
				'user_id' => get_current_user_id(),
				'message' => sanitize_text_field( (string) $request->get_param( 'message' ) ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$rebuild = self::enqueue_rebuild();
		if ( is_wp_error( $rebuild ) ) {
			return $rebuild;
		}
		$result['rebuild'] = $rebuild;

		return self::respond( $result );
	}

	/**
	 * POST /editor/propose — propose a change to a remote page as a GitHub pull request.
	 *
	 * Requires GitHub PR authoring to be enabled with a saved write token and
	 * an explicit `confirm` flag (the editor shows a confirmation dialog
	 * first). Never merges the pull request.
	 *
	 * @since 0.13.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function propose( $request ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_GitHub_PR' ) ) {
			return new WP_Error(
				'pr_unavailable',
				__( 'GitHub PR authoring is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 501 )
			);
		}

		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( ! NV_oOS_Docs_Hub_GitHub_PR::is_enabled( $settings ) ) {
			return new WP_Error(
				'pr_disabled',
				__( 'GitHub PR authoring is disabled. Enable it in Settings → NV oOS Docs Hub.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}
		if ( ! NV_oOS_Docs_Hub_GitHub_PR::has_token() ) {
			return new WP_Error(
				'pr_token_missing',
				__( 'No GitHub write token is configured. Add one under Settings → NV oOS Docs Hub → GitHub PR Authoring.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}
		if ( ! rest_sanitize_boolean( $request->get_param( 'confirm' ) ) ) {
			return new WP_Error(
				'confirmation_required',
				__( 'Confirm the pull request before submitting it to GitHub.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$slug = trim( (string) $request->get_param( 'slug' ) );
		if ( '' === $slug ) {
			return new WP_Error(
				'invalid_slug',
				__( 'The page slug is not valid.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$content     = (string) $request->get_param( 'content' );
		$message     = sanitize_text_field( (string) $request->get_param( 'message' ) );
		$frontmatter = self::prepare_frontmatter( $request );
		if ( is_wp_error( $frontmatter ) ) {
			return $frontmatter;
		}

		$result = NV_oOS_Docs_Hub_GitHub_PR::propose(
			$slug,
			$content,
			$frontmatter,
			array(
				'user_id' => get_current_user_id(),
				'message' => $message,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			NV_oOS_Docs_Hub_Edit_Log::record(
				'propose',
				$result['slug'],
				get_current_user_id(),
				array(
					'message' => $message,
					'branch'  => $result['branch'],
					'pr_url'  => $result['pr_url'],
				)
			);
		}

		$entry                   = NV_oOS_Docs_Hub_GitHub_PR::get_remote_entry( $result['slug'] );
		$relative                = isset( $entry['relative_path'] ) && '' !== (string) $entry['relative_path'] ? (string) $entry['relative_path'] : $result['slug'] . '.md';
		$result['relative_path'] = $relative;
		$result['lint']          = self::lint_page_content( $result['slug'], $relative, $content, $frontmatter );

		return self::respond( $result );
	}

	/**
	 * POST /editor/media — upload an image into the docs content folder.
	 *
	 * Delegates to NV_oOS_Docs_Hub_Media (allowlist png/jpg/jpeg/webp/gif/avif,
	 * no SVG, 5 MB cap) and requires the additional `upload_files` capability.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function media_upload( $request ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Media' ) ) {
			return new WP_Error(
				'media_unavailable',
				__( 'Media uploads are not available.', 'nvoos-docs-hub' ),
				array( 'status' => 501 )
			);
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error(
				'forbidden',
				__( 'You do not have permission to upload media.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		$result = NV_oOS_Docs_Hub_Media::handle_rest_upload( $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::respond( $result );
	}

	/**
	 * Prepare submitted frontmatter for a save or propose request.
	 *
	 * Recursively sanitizes the map, validates the known enum keys and applies
	 * the optional shortcode-like `status` shortcut (`publish`/`draft`/
	 * `deprecated`). Shared by `save()` and `propose()`.
	 *
	 * @since 0.13.0
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return array|WP_Error
	 */
	private static function prepare_frontmatter( $request ) {
		$status      = strtolower( trim( (string) $request->get_param( 'status' ) ) );
		$frontmatter = self::sanitize_frontmatter( $request->get_param( 'frontmatter' ) );
		if ( ! is_array( $frontmatter ) ) {
			$frontmatter = array();
		}

		$validated = self::validate_frontmatter_enums( $frontmatter );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		$frontmatter = $validated;

		if ( '' !== $status ) {
			if ( 'publish' === $status || 'published' === $status ) {
				$frontmatter['status'] = 'published';
			} elseif ( 'draft' === $status || 'deprecated' === $status ) {
				$frontmatter['status'] = $status;
			} else {
				return new WP_Error(
					'invalid_status',
					__( 'Status must be publish, draft or deprecated.', 'nvoos-docs-hub' ),
					array( 'status' => 400 )
				);
			}
		}

		return $frontmatter;
	}

	/**
	 * Recursively sanitize submitted frontmatter (arrays, scalars, nested maps).
	 *
	 * Objects, resources and nested arrays deeper than MAX_FRONTMATTER_DEPTH are
	 * dropped. Map keys are limited to `[A-Za-z0-9_-]` and truncated to 64
	 * characters (the YAML dumper also rejects unsafe keys as a second gate).
	 *
	 * @since 0.12.0
	 *
	 * @param mixed $value Raw submitted value.
	 * @param int   $depth Current nesting depth.
	 * @return mixed
	 */
	private static function sanitize_frontmatter( $value, $depth = 0 ) {
		if ( $depth > self::MAX_FRONTMATTER_DEPTH ) {
			return '';
		}
		if ( is_object( $value ) ) {
			return '';
		}
		if ( is_array( $value ) ) {
			if ( empty( $value ) ) {
				return array();
			}
			$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			$out     = array();
			if ( $is_list ) {
				foreach ( $value as $item ) {
					if ( is_array( $item ) || is_object( $item ) ) {
						continue;
					}
					$out[] = self::sanitize_frontmatter( $item, $depth + 1 );
				}
				return $out;
			}
			foreach ( $value as $key => $item ) {
				$key = is_string( $key ) ? (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $key ) : '';
				$key = substr( $key, 0, 64 );
				if ( '' === $key ) {
					continue;
				}
				$out[ $key ] = self::sanitize_frontmatter( $item, $depth + 1 );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return function_exists( 'wp_check_invalid_utf8' ) ? wp_check_invalid_utf8( $value, true ) : $value;
		}
		return '';
	}

	/**
	 * Validate enum frontmatter keys (status, type, verification.status).
	 *
	 * Unknown keys pass through untouched; empty values are removed.
	 *
	 * @since 0.12.0
	 *
	 * @param array $frontmatter Sanitized frontmatter.
	 * @return array|WP_Error
	 */
	private static function validate_frontmatter_enums( $frontmatter ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-frontmatter.php';
		}

		if ( array_key_exists( 'status', $frontmatter ) ) {
			$status = is_scalar( $frontmatter['status'] ) ? strtolower( trim( (string) $frontmatter['status'] ) ) : '';
			if ( '' === $status ) {
				unset( $frontmatter['status'] );
			} elseif ( ! in_array( $status, NV_oOS_Docs_Hub_Frontmatter::STATUSES, true ) ) {
				return new WP_Error(
					'invalid_status',
					/* translators: %s: submitted status value. */
					sprintf( __( 'Unknown status "%s" (allowed: published, draft, deprecated).', 'nvoos-docs-hub' ), $status ),
					array( 'status' => 400 )
				);
			} else {
				$frontmatter['status'] = $status;
			}
		}

		if ( array_key_exists( 'type', $frontmatter ) ) {
			$type = is_scalar( $frontmatter['type'] ) ? strtolower( trim( (string) $frontmatter['type'] ) ) : '';
			if ( '' === $type ) {
				unset( $frontmatter['type'] );
			} elseif ( ! in_array( $type, NV_oOS_Docs_Hub_Frontmatter::TYPES, true ) ) {
				return new WP_Error(
					'invalid_type',
					/* translators: %s: submitted type value. */
					sprintf( __( 'Unknown content type "%s" (allowed: tutorial, how-to, reference, explanation).', 'nvoos-docs-hub' ), $type ),
					array( 'status' => 400 )
				);
			} else {
				$frontmatter['type'] = $type;
			}
		}

		if ( isset( $frontmatter['verification'] ) && is_array( $frontmatter['verification'] ) ) {
			$verification = $frontmatter['verification'];
			if ( array_key_exists( 'status', $verification ) ) {
				$vstatus = is_scalar( $verification['status'] ) ? strtolower( trim( (string) $verification['status'] ) ) : '';
				if ( '' === $vstatus ) {
					unset( $verification['status'] );
				} elseif ( ! in_array( $vstatus, NV_oOS_Docs_Hub_Frontmatter::VERIFICATION_STATUSES, true ) ) {
					return new WP_Error(
						'invalid_verification_status',
						/* translators: %s: submitted verification status value. */
						sprintf( __( 'Unknown verification status "%s" (allowed: verified, outdated, expired, not_verified).', 'nvoos-docs-hub' ), $vstatus ),
						array( 'status' => 400 )
					);
				} else {
					$verification['status'] = $vstatus;
				}
			}
			$frontmatter['verification'] = $verification;
		}

		return $frontmatter;
	}

	/**
	 * Lint a page from its body + frontmatter (composes the full document).
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug          Page slug.
	 * @param string $relative_path Relative path.
	 * @param string $content       Markdown body.
	 * @param array  $frontmatter   Frontmatter data.
	 * @return array
	 */
	private static function lint_page_content( $slug, $relative_path, $content, $frontmatter ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Lint' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-lint.php';
		}

		$full = NV_oOS_Docs_Hub_Writer::compose( $content, is_array( $frontmatter ) ? $frontmatter : array() );
		return NV_oOS_Docs_Hub_Lint::lint_one( $slug, $relative_path, $full );
	}

	/**
	 * Enqueue an async documentation rebuild after a successful write.
	 *
	 * @since 0.12.0
	 *
	 * @return array|WP_Error Job summary, or error when the rebuild could not be queued.
	 */
	private static function enqueue_rebuild() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Rebuild_Job' ) ) {
			return new WP_Error(
				'rebuild_unavailable',
				__( 'The documentation rebuild service is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		return NV_oOS_Docs_Hub_Rebuild_Job::enqueue_async();
	}

	/**
	 * Build a REST response with `Cache-Control: no-store`.
	 *
	 * @since 0.12.0
	 *
	 * @param mixed $data   Response payload.
	 * @param int   $status HTTP status code.
	 * @return WP_REST_Response
	 */
	private static function respond( $data, $status = 200 ) {
		$response = rest_ensure_response( $data );
		$response->set_status( $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
