<?php
/**
 * Canvas Studio tool: create a binary mask.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-nvoos-media-studio-tool-canvas-base.php';

if ( class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Base' ) && ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Create_Mask' ) ) {
	/**
	 * Creates a black/white PNG mask from a rectangle.
	 */
	class NV_oOS_Media_Studio_Tool_Canvas_Create_Mask extends NV_oOS_Media_Studio_Tool_Canvas_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'canvas_create_mask';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Create Canvas Mask', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Create a binary PNG mask for a Canvas Studio document from a rectangle. White pixels are editable; black pixels are preserved. When base_attachment_id is supplied the mask is generated at the base image EXIF-oriented dimensions and validated against the Nano Banana mask rules.', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_required_capability() {
			return 'upload_files';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_capability_flags() {
			return array( 'pro', 'write', 'state-changing', 'requires-capability', 'local-only' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'document_id'        => array(
						'type'        => 'integer',
						'description' => __( 'Canvas document id.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'x'                  => array(
						'type'        => 'integer',
						'description' => __( 'Rectangle left edge in pixels.', 'nvoos-media-studio' ),
						'minimum'     => 0,
					),
					'y'                  => array(
						'type'        => 'integer',
						'description' => __( 'Rectangle top edge in pixels.', 'nvoos-media-studio' ),
						'minimum'     => 0,
					),
					'width'              => array(
						'type'        => 'integer',
						'description' => __( 'Rectangle width in pixels.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'height'             => array(
						'type'        => 'integer',
						'description' => __( 'Rectangle height in pixels.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'base_attachment_id' => array(
						'type'        => 'integer',
						'description' => __( 'Optional base image attachment. When supplied the mask matches its EXIF-oriented dimensions and is validated.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'invert'             => array(
						'type'        => 'boolean',
						'description' => __( 'When true, the rectangle is preserved and the rest of the canvas is editable.', 'nvoos-media-studio' ),
						'default'     => false,
					),
				),
				'required'             => array( 'document_id', 'x', 'y', 'width', 'height' ),
				'additionalProperties' => false,
			);
		}

		/**
		 * {@inheritdoc}
		 *
		 * @param array $arguments Tool arguments.
		 * @param array $context   Execution context.
		 */
		public function execute( array $arguments = array(), array $context = array() ) {
			if ( ! current_user_can( 'upload_files' ) ) {
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'Creating a mask requires the upload_files capability.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

			if ( ! function_exists( 'imagecreatetruecolor' ) ) {
				return new WP_Error( 'nvoos_canvas_gd_missing', __( 'The GD extension is required to create a mask.', 'nvoos-media-studio' ), array( 'status' => 500 ) );
			}

			$loaded = $this->load_document( $arguments, $context );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$width    = max( 1, absint( $document['canvas']['width'] ?? 0 ) );
			$height   = max( 1, absint( $document['canvas']['height'] ?? 0 ) );
			$base_id  = isset( $arguments['base_attachment_id'] ) ? absint( $arguments['base_attachment_id'] ) : 0;
			$user_id  = $this->user_id( $context );

			if ( $base_id > 0 && $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $base_id, $user_id ) ) {
				return NV_oOS_Media_Studio_Access::attachment_forbidden( $base_id );
			}

			if ( $base_id ) {
				$base_file = get_attached_file( $base_id );
				$base_data = $base_file && file_exists( $base_file ) ? file_get_contents( $base_file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment read.

				if ( false === $base_data || '' === $base_data ) {
					return new WP_Error( 'nvoos_canvas_missing_attachment', __( 'The base image could not be read.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}

				if ( class_exists( 'WP_MCP_AI_Image_Mask_Validator' ) ) {
					$dimensions = WP_MCP_AI_Image_Mask_Validator::dimensions_from_string( $base_data, (string) get_post_mime_type( $base_id ) );

					if ( is_wp_error( $dimensions ) ) {
						return $dimensions;
					}

					$width  = (int) $dimensions['width'];
					$height = (int) $dimensions['height'];
				}
			}

			$x      = max( 0, min( $width - 1, absint( $arguments['x'] ?? 0 ) ) );
			$y      = max( 0, min( $height - 1, absint( $arguments['y'] ?? 0 ) ) );
			$rect_w = max( 1, min( $width - $x, absint( $arguments['width'] ?? 1 ) ) );
			$rect_h = max( 1, min( $height - $y, absint( $arguments['height'] ?? 1 ) ) );
			$invert = ! empty( $arguments['invert'] );

			$canvas = imagecreatetruecolor( $width, $height );

			if ( false === $canvas ) {
				return new WP_Error( 'nvoos_canvas_mask_failed', __( 'The mask canvas could not be allocated.', 'nvoos-media-studio' ), array( 'status' => 500 ) );
			}

			$black = imagecolorallocate( $canvas, 0, 0, 0 );
			$white = imagecolorallocate( $canvas, 255, 255, 255 );
			imagefill( $canvas, 0, 0, $invert ? $white : $black );
			imagefilledrectangle( $canvas, $x, $y, $x + $rect_w - 1, $y + $rect_h - 1, $invert ? $black : $white );

			ob_start();
			imagepng( $canvas );
			$png = ob_get_clean();
			imagedestroy( $canvas );

			if ( '' === $png ) {
				return new WP_Error( 'nvoos_canvas_mask_failed', __( 'The mask could not be encoded.', 'nvoos-media-studio' ), array( 'status' => 500 ) );
			}

			$upload = wp_upload_bits( 'canvas-mask-' . gmdate( 'Ymd-His' ) . '.png', null, $png );

			if ( ! empty( $upload['error'] ) ) {
				return new WP_Error( 'nvoos_canvas_mask_failed', $upload['error'], array( 'status' => 500 ) );
			}

			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => 'image/png',
					'post_title'     => __( 'Canvas mask', 'nvoos-media-studio' ),
					'post_status'    => 'inherit',
					'post_author'    => $user_id,
				),
				$upload['file']
			);

			if ( is_wp_error( $attachment_id ) ) {
				wp_delete_file( $upload['file'] );
				return $attachment_id;
			}

			if ( $base_id && class_exists( 'WP_MCP_AI_Image_Mask_Validator' ) ) {
				$validated = WP_MCP_AI_Image_Mask_Validator::validate_attachment( (int) $attachment_id, $base_data, $user_id );

				if ( is_wp_error( $validated ) ) {
					wp_delete_attachment( (int) $attachment_id, true );
					return $validated;
				}
			}

			return array(
				'success'       => true,
				'attachment_id' => (int) $attachment_id,
				'url'           => wp_get_attachment_url( $attachment_id ),
				'hash'          => hash( 'sha256', $png ),
				'width'         => $width,
				'height'        => $height,
				'rect'          => array(
					'x'      => $x,
					'y'      => $y,
					'width'  => $rect_w,
					'height' => $rect_h,
				),
				'invert'        => $invert,
			);
		}
	}
}
