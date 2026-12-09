<?php
/**
 * Shared base for Gemini interaction tools.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 * @since     2026.12
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-image-mask-validator.php';
require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-svg-sanitizer.php';

if ( ! class_exists( 'WP_MCP_AI_Tool_Gemini_Interaction_Base' ) ) {
	/**
	 * Base class for Nano Banana 3 interaction tools.
	 */
	abstract class WP_MCP_AI_Tool_Gemini_Interaction_Base implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Model_Requirements_Interface, WP_MCP_AI_Tool_Rules_Interface {

		/**
		 * Default model.
		 *
		 * @var string
		 */
		const MODEL = 'gemini-nano-banana-3';

		/**
		 * Required capability.
		 *
		 * @return string
		 */
		public function get_required_capability() {
			return 'upload_files';
		}

		/**
		 * Capability flags.
		 *
		 * @return array
		 */
		public function get_capability_flags() {
			return array(
				'requires-credentials',
				'requires-capability',
				'write',
				'async',
				'rate-limited',
				'requires-model',
				'consumes-tokens',
				'model-dependent',
				'external-api',
			);
		}

		/**
		 * Model requirements.
		 *
		 * @return array
		 */
		public function get_model_requirements() {
			return array( 'image-generation' );
		}

		/**
		 * Tool rules.
		 *
		 * @return array
		 */
		public function get_tool_rules() {
			return array(
				'model_requirements'    => array(
					'providers' => array( 'gemini' ),
					'models'    => array( self::MODEL ),
					'required'  => true,
				),
				'parameter_constraints' => array(
					'required_fields' => array( 'attachment_id' ),
				),
				'rate_limits'           => array(
					'requests_per_minute' => 10,
					'requests_per_hour'   => 60,
					'concurrent_requests' => 1,
				),
				'timeout_constraints'   => array(
					'recommended_timeout' => 300,
					'max_execution_time'  => 600,
				),
			);
		}

		/**
		 * Load a raster attachment for a Gemini input block.
		 *
		 * @param int $attachment_id Attachment id.
		 * @param int $user_id       Acting user id (0 for token auth).
		 * @return array|WP_Error
		 */
		protected function load_attachment( $attachment_id, $user_id = 0 ) {
			$attachment_id = absint( $attachment_id );

			if ( ! $attachment_id ) {
				return new WP_Error( 'wp_mcp_ai_missing_attachment', __( 'An attachment id is required.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			if ( $user_id && ! current_user_can( 'read_post', $attachment_id ) ) {
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to access this attachment.', 'mcp-ai-wpoos' ), array( 'status' => 403 ) );
			}

			$file_path = get_attached_file( $attachment_id );

			if ( ! $file_path || ! file_exists( $file_path ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_attachment', __( 'The specified attachment does not exist.', 'mcp-ai-wpoos' ), array( 'status' => 404 ) );
			}

			$mime_type = get_post_mime_type( $attachment_id );
			$allowed   = array( 'image/png', 'image/jpeg', 'image/webp' );

			if ( ! in_array( $mime_type, $allowed, true ) ) {
				return new WP_Error( 'wp_mcp_ai_unsupported_mime', __( 'The attachment must be a PNG, JPEG, or WebP image.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$data = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment read.

			if ( false === $data || '' === $data ) {
				return new WP_Error( 'wp_mcp_ai_read_error', __( 'Failed to read the attachment file.', 'mcp-ai-wpoos' ), array( 'status' => 500 ) );
			}

			$dimensions = WP_MCP_AI_Image_Mask_Validator::dimensions_from_string( $data, $mime_type );

			if ( is_wp_error( $dimensions ) ) {
				return $dimensions;
			}

			return array(
				'attachment_id' => $attachment_id,
				'data'          => $data,
				'mime_type'     => $mime_type,
				'width'         => (int) $dimensions['width'],
				'height'        => (int) $dimensions['height'],
			);
		}

		/**
		 * Send an interaction through the Gemini client.
		 *
		 * @param array $args Interaction arguments.
		 * @return array|WP_Error
		 */
		protected function create_interaction( array $args ) {
			$client = new WP_MCP_AI_Gemini_Client();

			if ( ! $client->is_interactions_enabled() ) {
				return new WP_Error(
					'wp_mcp_ai_gemini_interactions_disabled',
					__( 'The Gemini Interactions transport is disabled. Enable the wp_mcp_ai_gemini_interactions_enabled filter after verifying the endpoint.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			if ( empty( $args['model'] ) ) {
				$args['model'] = self::MODEL;
			}

			return $client->interaction_create( $args );
		}

		/**
		 * Store a base64 image response as a Media Library attachment.
		 *
		 * @param array  $image     Image payload with `image` (base64) and `mime_type`.
		 * @param string $file_name Optional base file name.
		 * @param string $prompt    Prompt used as the attachment title.
		 * @param int    $user_id   Acting user id.
		 * @return array|WP_Error
		 */
		protected function store_image_attachment( array $image, $file_name = '', $prompt = '', $user_id = 0 ) {
			$data = isset( $image['image'] ) ? $image['image'] : '';
			$mime = isset( $image['mime_type'] ) ? sanitize_text_field( $image['mime_type'] ) : '';

			if ( '' === $data || '' === $mime ) {
				return new WP_Error( 'wp_mcp_ai_image_storage_error', __( 'The image payload is incomplete.', 'mcp-ai-wpoos' ) );
			}

			$bytes = base64_decode( $data, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding an API image payload.

			if ( false === $bytes || '' === $bytes ) {
				return new WP_Error( 'wp_mcp_ai_image_storage_error', __( 'The image payload could not be decoded.', 'mcp-ai-wpoos' ) );
			}

			return $this->store_binary_attachment( $bytes, $mime, $file_name, $prompt, $user_id );
		}

		/**
		 * Store raw bytes as a Media Library attachment.
		 *
		 * @param string $bytes     Raw bytes.
		 * @param string $mime      MIME type.
		 * @param string $file_name Optional base file name.
		 * @param string $prompt    Prompt used as the attachment title.
		 * @param int    $user_id   Acting user id.
		 * @return array|WP_Error
		 */
		protected function store_binary_attachment( $bytes, $mime, $file_name = '', $prompt = '', $user_id = 0 ) {
			$extensions = array(
				'image/png'     => 'png',
				'image/jpeg'    => 'jpg',
				'image/webp'    => 'webp',
				'image/svg+xml' => 'svg',
			);

			if ( ! isset( $extensions[ $mime ] ) || '' === $bytes ) {
				return new WP_Error( 'wp_mcp_ai_image_storage_error', __( 'Unsupported image format for storage.', 'mcp-ai-wpoos' ) );
			}

			if ( ! function_exists( 'wp_upload_bits' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			$stem = sanitize_file_name( $file_name );
			$stem = preg_replace( '/\.(png|jpe?g|webp|svg)$/i', '', $stem );

			if ( '' === $stem ) {
				$stem = 'nvoos-canvas';
			}

			$filename = sprintf( '%s-%s.%s', $stem, gmdate( 'Ymd-His' ), $extensions[ $mime ] );

			if ( 'image/svg+xml' === $mime ) {
				$allow_svg = static function ( $mimes ) {
					if ( ! is_array( $mimes ) ) {
						$mimes = array();
					}
					$mimes['svg'] = 'image/svg+xml';
					return $mimes;
				};
				add_filter( 'upload_mimes', $allow_svg );
				$upload = wp_upload_bits( $filename, null, $bytes );
				remove_filter( 'upload_mimes', $allow_svg );
			} else {
				$upload = wp_upload_bits( $filename, null, $bytes );
			}

			if ( ! empty( $upload['error'] ) ) {
				return new WP_Error( 'wp_mcp_ai_image_upload_failed', __( 'Failed to save the generated file.', 'mcp-ai-wpoos' ), array( 'error' => $upload['error'] ) );
			}

			$file_path = isset( $upload['file'] ) ? $upload['file'] : '';

			if ( '' === $file_path || ! file_exists( $file_path ) ) {
				return new WP_Error( 'wp_mcp_ai_image_upload_failed', __( 'Failed to write the generated file to disk.', 'mcp-ai-wpoos' ) );
			}

			$title = $prompt ? wp_trim_words( wp_strip_all_tags( $prompt ), 8, '' ) : __( 'Canvas layer', 'mcp-ai-wpoos' );

			$attachment = array(
				'post_mime_type' => $mime,
				'post_title'     => $title,
				'post_content'   => '',
				'post_status'    => 'inherit',
			);

			if ( $user_id ) {
				$attachment['post_author'] = $user_id;
			}

			$attachment_id = wp_insert_attachment( $attachment, $file_path );

			if ( is_wp_error( $attachment_id ) ) {
				wp_delete_file( $file_path );
				return new WP_Error( 'wp_mcp_ai_attachment_error', __( 'Failed to register the generated file as an attachment.', 'mcp-ai-wpoos' ), array( 'error' => $attachment_id ) );
			}

			if ( 'image/svg+xml' !== $mime ) {
				if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
					require_once ABSPATH . 'wp-admin/includes/image.php';
				}

				$metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );

				if ( is_array( $metadata ) && ! empty( $metadata ) ) {
					wp_update_attachment_metadata( $attachment_id, $metadata );
				}
			}

			$url = wp_get_attachment_url( $attachment_id );

			return array(
				'attachment_id' => (int) $attachment_id,
				'file_name'     => wp_basename( $file_path ),
				'url'           => $url ? $url : '',
				'mime_type'     => $mime,
				'bytes'         => (int) filesize( $file_path ),
				'title'         => $title,
			);
		}

		/**
		 * Sanitise and store an SVG, plus an optional PNG preview.
		 *
		 * @param string      $svg           Raw SVG bytes.
		 * @param string|null $preview_image Base64 preview image, or null.
		 * @param string      $file_name     Optional base file name.
		 * @param string      $prompt        Prompt used as the title.
		 * @param int         $user_id       Acting user id.
		 * @return array|WP_Error
		 */
		protected function store_svg_attachment( $svg, $preview_image, $file_name = '', $prompt = '', $user_id = 0 ) {
			$sanitized = WP_MCP_AI_SVG_Sanitizer::sanitize( $svg );

			if ( is_wp_error( $sanitized ) ) {
				return $sanitized;
			}

			$svg_storage = $this->store_binary_attachment( $sanitized, 'image/svg+xml', $file_name, $prompt, $user_id );

			if ( is_wp_error( $svg_storage ) ) {
				return $svg_storage;
			}

			if ( is_string( $preview_image ) && '' !== $preview_image ) {
				$preview = $this->store_image_attachment(
					array(
						'image'     => $preview_image,
						'mime_type' => 'image/png',
					),
					$file_name . '-preview',
					$prompt,
					$user_id
				);

				if ( ! is_wp_error( $preview ) ) {
					$svg_storage['preview_attachment_id'] = $preview['attachment_id'];
					$svg_storage['preview_url']           = $preview['url'];
				}
			}

			return $svg_storage;
		}

		/**
		 * Estimate the USD cost of one image at a resolution tier.
		 *
		 * @param string $image_size 1K, 2K, 4K, or 8K.
		 * @return float|null
		 */
		protected function estimate_cost( $image_size ) {
			$costs = array(
				'1K' => 0.0336,
				'2K' => 0.0504,
				'4K' => 0.113,
				'8K' => 0.3402,
			);

			return isset( $costs[ $image_size ] ) ? $costs[ $image_size ] : null;
		}

		/**
		 * Normalise an image-size argument.
		 *
		 * @param mixed  $value    Raw argument.
		 * @param string $fallback Default tier.
		 * @return string
		 */
		protected function normalise_size( $value, $fallback = '2K' ) {
			$value = is_string( $value ) ? strtoupper( trim( $value ) ) : '';

			return in_array( $value, array( '1K', '2K', '4K', '8K' ), true ) ? $value : $fallback;
		}

		/**
		 * Normalise a thinking-level argument.
		 *
		 * @param mixed  $value    Raw argument.
		 * @param string $fallback Default level.
		 * @return string
		 */
		protected function normalise_thinking( $value, $fallback = 'high' ) {
			$value = is_string( $value ) ? sanitize_key( $value ) : '';

			return in_array( $value, array( 'minimal', 'medium', 'high' ), true ) ? $value : $fallback;
		}

		/**
		 * Pick the closest allowed aspect ratio for a source image.
		 *
		 * @param int $width  Width.
		 * @param int $height Height.
		 * @return string
		 */
		protected function aspect_from_dimensions( $width, $height ) {
			$width  = max( 1, absint( $width ) );
			$height = max( 1, absint( $height ) );
			$target = $width / $height;
			$best   = '1:1';
			$diff   = PHP_FLOAT_MAX;

			foreach ( array( '1:1', '1:4', '1:8', '2:3', '3:2', '3:4', '4:1', '4:3', '4:5', '5:4', '8:1', '9:16', '16:9', '21:9' ) as $ratio ) {
				list( $rw, $rh ) = array_map( 'intval', explode( ':', $ratio ) );
				$distance        = abs( $target - ( $rw / $rh ) );

				if ( $distance < $diff ) {
					$diff = $distance;
					$best = $ratio;
				}
			}

			return $best;
		}
	}
}
