<?php
/**
 * Canvas REST routes.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Access' ) ) {
	require_once dirname( __DIR__ ) . '/class-nvoos-media-studio-access.php';
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_REST' ) ) {
	/**
	 * Registers `/nvoos-media-studio/v1/canvas/*`.
	 */
	class NV_oOS_Media_Studio_Canvas_REST {

		const REST_NAMESPACE = 'nvoos-media-studio/v1';

		/**
		 * Register routes.
		 *
		 * @return void
		 */
		public static function register_routes() {
			if ( ! NV_oOS_Media_Studio_Canvas_Document::is_enabled() ) {
				return;
			}

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/documents',
				array(
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( __CLASS__, 'create_document' ),
						'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'upload_permission' ),
					),
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( __CLASS__, 'list_documents' ),
						'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'edit_posts_permission' ),
					),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/documents/(?P<id>\d+)',
				array(
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( __CLASS__, 'get_document' ),
						'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'edit_posts_permission' ),
					),
					array(
						'methods'             => WP_REST_Server::EDITABLE,
						'callback'            => array( __CLASS__, 'save_document' ),
						'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'upload_permission' ),
					),
					array(
						'methods'             => WP_REST_Server::DELETABLE,
						'callback'            => array( __CLASS__, 'delete_document' ),
						'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'upload_permission' ),
					),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/documents/(?P<id>\d+)/ops',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_operation' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'upload_permission' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/documents/(?P<id>\d+)/ops/(?P<op>[a-zA-Z0-9_-]+)',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_operation' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'edit_posts_permission' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/masks',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'upload_mask' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'upload_permission' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/documents/(?P<id>\d+)/export',
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'export_document' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'upload_permission' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/documents/(?P<id>\d+)/provenance',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_provenance' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'edit_posts_permission' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/svg/(?P<attachment>\d+)',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_svg' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'edit_posts_permission' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/brand',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_brand' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'edit_posts_permission' ),
				)
			);

			register_rest_route(
				self::REST_NAMESPACE,
				'/canvas/recipes',
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_recipes' ),
					'permission_callback' => array( 'NV_oOS_Media_Studio_REST', 'edit_posts_permission' ),
				)
			);
		}

		/**
		 * Create a document.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function create_document( WP_REST_Request $request ) {
			$result = NV_oOS_Media_Studio_Canvas_Document::create(
				array(
					'title'      => $request->get_param( 'title' ),
					'width'      => $request->get_param( 'width' ),
					'height'     => $request->get_param( 'height' ),
					'background' => $request->get_param( 'background' ),
				),
				get_current_user_id()
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return rest_ensure_response( $result );
		}

		/**
		 * List documents.
		 *
		 * @return WP_REST_Response
		 */
		public static function list_documents() {
			return rest_ensure_response(
				array(
					'documents' => NV_oOS_Media_Studio_Canvas_Document::list_documents( get_current_user_id() ),
				)
			);
		}

		/**
		 * Get a document.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function get_document( WP_REST_Request $request ) {
			$result = NV_oOS_Media_Studio_Canvas_Document::get( (int) $request['id'], get_current_user_id() );

			return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
		}

		/**
		 * Save a document.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function save_document( WP_REST_Request $request ) {
			$document = $request->get_param( 'document' );

			if ( ! is_array( $document ) ) {
				return new WP_Error( 'nvoos_canvas_invalid_document', __( 'A document object is required.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$result = NV_oOS_Media_Studio_Canvas_Document::save(
				(int) $request['id'],
				$document,
				get_current_user_id(),
				(string) $request->get_param( 'updated_at' )
			);

			return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
		}

		/**
		 * Delete a document.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function delete_document( WP_REST_Request $request ) {
			$result = NV_oOS_Media_Studio_Canvas_Document::delete( (int) $request['id'], get_current_user_id() );

			return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'deleted' => true ) );
		}

		/**
		 * Create and run an operation.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function create_operation( WP_REST_Request $request ) {
			$user_id = get_current_user_id();
			$loaded  = NV_oOS_Media_Studio_Canvas_Document::get( (int) $request['id'], $user_id );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$recipe = sanitize_key( (string) $request->get_param( 'recipe' ) );
			$meta   = NV_oOS_Media_Studio_Canvas_Recipes::get( $recipe );

			if ( null === $meta ) {
				return new WP_Error( 'nvoos_canvas_unknown_recipe', __( 'Unknown canvas recipe.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$input  = $request->get_param( 'input' );
			$params = $request->get_param( 'params' );
			$input  = is_array( $input ) ? $input : array();
			$params = is_array( $params ) ? $params : array();

			$valid = NV_oOS_Media_Studio_Canvas_Recipes::validate_params( $recipe, $params );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			$document = $loaded['document'];
			$nodes    = isset( $document['graph']['nodes'] ) ? $document['graph']['nodes'] : array();

			if ( count( $nodes ) >= 200 ) {
				return new WP_Error( 'nvoos_canvas_too_many_operations', __( 'A canvas may contain at most 200 operations.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$node = array(
				'id'            => 'op_' . wp_generate_uuid4(),
				'type'          => $recipe,
				'backend'       => $meta['backend'],
				'input'         => $input,
				'params'        => $params,
				'status'        => 'pending',
				'estimate_usd'  => NV_oOS_Media_Studio_Canvas_Operations::estimate( $recipe, $params ),
				'cost_usd'      => null,
				'actor_user_id' => $user_id,
				'parent'        => isset( $input['parent'] ) ? sanitize_text_field( (string) $input['parent'] ) : null,
				'created_at'    => gmdate( 'c' ),
			);

			$nodes[]                    = $node;
			$document['graph']['nodes'] = $nodes;

			$saved = NV_oOS_Media_Studio_Canvas_Document::save( (int) $request['id'], $document, $user_id, (string) $loaded['updated_at'] );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}

			$result  = NV_oOS_Media_Studio_Canvas_Operations::submit( (int) $request['id'], $user_id, $node['id'] );
			$current = NV_oOS_Media_Studio_Canvas_Document::get( (int) $request['id'], $user_id );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return rest_ensure_response(
				array(
					'operation'     => $result,
					'updated_at'    => is_wp_error( $current ) ? ( isset( $saved['updated_at'] ) ? $saved['updated_at'] : '' ) : $current['updated_at'],
					'queued'        => isset( $result['status'] ) && in_array( $result['status'], array( 'queued', 'running', 'pending' ), true ),
					'poll_after_ms' => isset( $result['status'] ) && in_array( $result['status'], array( 'queued', 'running', 'pending' ), true ) ? 1500 : 0,
				)
			);
		}

		/**
		 * Get an operation.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function get_operation( WP_REST_Request $request ) {
			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( (int) $request['id'], get_current_user_id() );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$nodes = isset( $loaded['document']['graph']['nodes'] ) ? $loaded['document']['graph']['nodes'] : array();

			foreach ( $nodes as $node ) {
				if ( isset( $node['id'] ) && $node['id'] === $request['op'] ) {
					$polling = isset( $node['status'] ) && in_array( $node['status'], array( 'queued', 'running', 'pending' ), true );

					return rest_ensure_response(
						array_merge(
							$node,
							array( 'poll_after_ms' => $polling ? 1500 : 0 )
						)
					);
				}
			}

			return new WP_Error( 'nvoos_canvas_op_not_found', __( 'Operation not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
		}

		/**
		 * Store a data-URL mask as an attachment.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function upload_mask( WP_REST_Request $request ) {
			$data_url           = (string) $request->get_param( 'data_url' );
			$base_attachment_id = absint( $request->get_param( 'base_attachment_id' ) );

			if ( ! preg_match( '#^data:image/png;base64,#', $data_url ) ) {
				return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask must be a PNG data URL.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$bytes = base64_decode( substr( $data_url, strlen( 'data:image/png;base64,' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding a user-supplied PNG data URL.

			if ( false === $bytes || "\x89PNG\r\n\x1a\n" !== substr( $bytes, 0, 8 ) ) {
				return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask data is not a valid PNG.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			if ( strlen( $bytes ) > 10485760 ) {
				return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask file is too large.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			if ( $base_attachment_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $base_attachment_id, get_current_user_id() ) ) {
				return NV_oOS_Media_Studio_Access::attachment_forbidden( $base_attachment_id );
			}

			$upload = wp_upload_bits( 'canvas-mask-' . gmdate( 'Ymd-His' ) . '.png', null, $bytes );

			if ( ! empty( $upload['error'] ) ) {
				return new WP_Error( 'nvoos_canvas_mask_upload_failed', $upload['error'], array( 'status' => 500 ) );
			}

			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => 'image/png',
					'post_title'     => __( 'Canvas mask', 'nvoos-media-studio' ),
					'post_status'    => 'inherit',
					'post_author'    => get_current_user_id(),
				),
				$upload['file']
			);

			if ( is_wp_error( $attachment_id ) ) {
				wp_delete_file( $upload['file'] );
				return $attachment_id;
			}

			$validated = self::validate_mask( (int) $attachment_id, $upload['file'], $bytes, $base_attachment_id );

			if ( is_wp_error( $validated ) ) {
				wp_delete_attachment( (int) $attachment_id, true );
				return $validated;
			}

			$size = @getimagesize( $upload['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort metadata read.

			return rest_ensure_response(
				array(
					'attachment_id' => (int) $attachment_id,
					'url'           => wp_get_attachment_url( $attachment_id ),
					'hash'          => hash( 'sha256', $bytes ),
					'bytes'         => strlen( $bytes ),
					'width'         => is_array( $size ) ? (int) $size[0] : 0,
					'height'        => is_array( $size ) ? (int) $size[1] : 0,
					'validated'     => true,
					'validator'     => isset( $validated['validator'] ) ? sanitize_key( (string) $validated['validator'] ) : 'local',
					'coverage'      => isset( $validated['coverage'] ) ? (float) $validated['coverage'] : null,
				)
			);
		}

		/**
		 * Validate an uploaded mask before it is linked to a document.
		 *
		 * Resolution order:
		 *  1. `nvoos_media_studio_mask_validator` — return WP_Error to reject, an
		 *     array (or true) to accept, null to fall through.
		 *  2. The NV oOS validator when both the base image and the class exist.
		 *  3. A local structural check that never accepts an empty mask.
		 *
		 * @param int    $attachment_id Mask attachment ID.
		 * @param string $file          Absolute path to the stored mask.
		 * @param string $bytes         Raw PNG bytes.
		 * @param int    $base_id       Base image attachment ID (0 when unknown).
		 * @return array|WP_Error Array{validator:string,coverage?:float|null} on success.
		 */
		protected static function validate_mask( $attachment_id, $file, $bytes, $base_id ) {
			$base_id = absint( $base_id );

			/**
			 * Filter the mask validation result.
			 *
			 * @param array|true|WP_Error|null $result        Validation result. Null falls through to the built-in checks.
			 * @param int                      $attachment_id Mask attachment ID.
			 * @param string                   $file          Absolute mask path.
			 * @param int                      $base_id       Base image attachment ID.
			 */
			$result = apply_filters( 'nvoos_media_studio_mask_validator', null, (int) $attachment_id, $file, $base_id );

			if ( $result instanceof WP_Error ) {
				return $result;
			}

			if ( true === $result ) {
				return array( 'validator' => 'filter' );
			}

			if ( is_array( $result ) ) {
				return array_merge( array( 'validator' => 'filter' ), $result );
			}

			if ( $base_id > 0 && class_exists( 'WP_MCP_AI_Image_Mask_Validator' ) ) {
				$base_file = get_attached_file( $base_id );
				$base_data = $base_file && file_exists( $base_file ) ? file_get_contents( $base_file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment read.

				if ( false === $base_data || '' === $base_data ) {
					return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The base image could not be read for mask validation.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}

				$nv_oos_validated = WP_MCP_AI_Image_Mask_Validator::validate_attachment( (int) $attachment_id, $base_data, get_current_user_id() );

				if ( is_wp_error( $nv_oos_validated ) ) {
					return $nv_oos_validated;
				}

				return array( 'validator' => 'nv-oos' );
			}

			return self::validate_mask_locally( $file, $bytes, $base_id );
		}

		/**
		 * Structural mask validation used when the NV oOS validator is absent.
		 *
		 * @param string $file    Absolute mask path.
		 * @param string $bytes   Raw PNG bytes.
		 * @param int    $base_id Base image attachment ID (0 when unknown).
		 * @return array|WP_Error
		 */
		protected static function validate_mask_locally( $file, $bytes, $base_id ) {
			return NV_oOS_Media_Studio_Mask_Validator::validate( $file, $bytes, $base_id );
		}

		/**
		 * Resolve the SVG sanitiser class, if one is available.
		 *
		 * @return string|null
		 */
		protected static function get_svg_sanitizer() {
			foreach ( array( 'WP_MCP_AI_SVG_Sanitizer', 'NV_oOS_Media_Studio_SVG_Sanitizer' ) as $class ) {
				if ( class_exists( $class ) && method_exists( $class, 'sanitize' ) ) {
					return $class;
				}
			}

			return null;
		}

		/**
		 * Composite raster layers and store the export.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function export_document( WP_REST_Request $request ) {
			$result = NV_oOS_Media_Studio_Canvas_Export::export(
				(int) $request['id'],
				get_current_user_id(),
				array(
					'override_brand'  => (bool) $request->get_param( 'override_brand' ),
					'override_reason' => (string) $request->get_param( 'override_reason' ),
					'title'           => (string) $request->get_param( 'title' ),
				)
			);

			return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
		}

		/**
		 * Provenance and proof-view payload for a document.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function get_provenance( WP_REST_Request $request ) {
			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( (int) $request['id'], get_current_user_id() );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$nodes    = isset( $document['graph']['nodes'] ) ? (array) $document['graph']['nodes'] : array();
			$summary  = array();

			foreach ( $nodes as $node ) {
				$summary[] = array(
					'id'           => isset( $node['id'] ) ? sanitize_text_field( (string) $node['id'] ) : '',
					'type'         => isset( $node['type'] ) ? sanitize_key( (string) $node['type'] ) : '',
					'status'       => isset( $node['status'] ) ? sanitize_key( (string) $node['status'] ) : '',
					'estimate_usd' => isset( $node['estimate_usd'] ) ? (float) $node['estimate_usd'] : null,
					'cost_usd'     => isset( $node['cost_usd'] ) ? (float) $node['cost_usd'] : null,
					'created_at'   => isset( $node['created_at'] ) ? sanitize_text_field( (string) $node['created_at'] ) : '',
				);
			}

			return rest_ensure_response(
				array(
					'document_id' => (int) $request['id'],
					'provenance'  => isset( $document['provenance'] ) ? $document['provenance'] : array(),
					'operations'  => $summary,
					'brand_audit' => NV_oOS_Media_Studio_Canvas_Brand::audit_document( $document ),
					'masters'     => isset( $document['graph']['masters'] ) ? $document['graph']['masters'] : array(),
				)
			);
		}

		/**
		 * Brand tokens and contrast helper payload.
		 *
		 * @return WP_REST_Response
		 */
		public static function get_brand() {
			return rest_ensure_response( NV_oOS_Media_Studio_Canvas_Brand::get_payload() );
		}

		/**
		 * The server-side recipe mirror.
		 *
		 * @return WP_REST_Response
		 */
		public static function get_recipes() {
			$recipes = NV_oOS_Media_Studio_Canvas_Recipes::all();

			foreach ( $recipes as $id => $row ) {
				$recipes[ $id ]['available'] = NV_oOS_Media_Studio_Canvas_Operations::is_available( $id );
			}

			return rest_ensure_response( array( 'recipes' => $recipes ) );
		}

		/**
		 * Serve a sanitised SVG attachment.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return void|WP_Error
		 */
		public static function get_svg( WP_REST_Request $request ) {
			$attachment_id = absint( $request['attachment'] );

			if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
				return new WP_Error( 'nvoos_canvas_svg_not_found', __( 'SVG attachment not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			if ( ! current_user_can( 'read_post', $attachment_id ) ) {
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'You do not have permission to read this file.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

			if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
				return new WP_Error( 'nvoos_canvas_svg_invalid_mime', __( 'This attachment is not an SVG.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$sanitizer = self::get_svg_sanitizer();

			if ( null === $sanitizer ) {
				return new WP_Error(
					'nvoos_canvas_svg_unsupported',
					__( 'SVG layers are not available on this site because no SVG sanitiser is installed.', 'nvoos-media-studio' ),
					array( 'status' => 415 )
				);
			}

			$file = get_attached_file( $attachment_id );
			$svg  = $file && file_exists( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment read.

			if ( false === $svg || '' === $svg ) {
				return new WP_Error( 'nvoos_canvas_svg_not_found', __( 'The SVG file could not be read.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			$sanitized = $sanitizer::sanitize( $svg );

			if ( is_wp_error( $sanitized ) ) {
				return $sanitized;
			}

			header( 'Content-Type: image/svg+xml; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox" );
			header( 'Cache-Control: private, max-age=300' );
			echo $sanitized; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitised SVG document.
			exit;
		}
	}
}
