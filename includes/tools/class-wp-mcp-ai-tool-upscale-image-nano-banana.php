<?php
/**
 * Direct image upscaling with Nano Banana 3.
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

require_once __DIR__ . '/class-wp-mcp-ai-tool-gemini-interaction-base.php';

if ( ! class_exists( 'WP_MCP_AI_Tool_Upscale_Image_Nano_Banana' ) ) {
	/**
	 * Upscales 2K/4K/8K with the direct upsampling task.
	 */
	class WP_MCP_AI_Tool_Upscale_Image_Nano_Banana extends WP_MCP_AI_Tool_Gemini_Interaction_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'upscale_image_nano_banana';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Upscale Image (Nano Banana 3)', 'mcp-ai-wpoos' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Upscales an image to 2K, 4K, or 8K with Nano Banana 3 direct upsampling. Input must be image-only; 8K requires a 2K-tier source, so 1K sources are routed through 2K automatically.', 'mcp-ai-wpoos' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'attachment_id'  => array(
						'type'        => 'integer',
						'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
						'description' => __( 'Attachment id of the image to upscale.', 'mcp-ai-wpoos' ),
					),
					'target'         => array(
						'type'        => 'string',
						'enum'        => array( '2K', '4K', '8K' ),
						'default'     => '4K',
						'description' => __( 'Target resolution tier.', 'mcp-ai-wpoos' ),
					),
					'delivery'       => array(
						'type'        => 'string',
						'enum'        => array( 'inline', 'media_worker', 'gcs' ),
						'default'     => 'inline',
						'description' => __( 'Delivery path. This build supports inline only; media_worker and gcs return a typed error until the sidecar is wired.', 'mcp-ai-wpoos' ),
					),
					'print_width_mm' => array(
						'type'        => 'number',
						'minimum'     => 10,
						'maximum'     => 2000,
						'default'     => 300,
						'description' => __( 'Print width used to report effective DPI.', 'mcp-ai-wpoos' ),
					),
					'file_name'      => array(
						'type'        => 'string',
						'description' => __( 'Optional base file name for the upscaled image.', 'mcp-ai-wpoos' ),
					),
					'timeout'        => array(
						'type'        => 'integer',
						'minimum'     => 60,
						'maximum'     => 600,
						'default'     => 300,
						'description' => __( 'Request timeout in seconds.', 'mcp-ai-wpoos' ),
					),
				),
				'required'             => array( 'attachment_id', 'target' ),
				'additionalProperties' => false,
			);
		}

		/**
		 * {@inheritdoc}
		 *
		 * @param array $arguments Tool arguments.
		 * @param array $context   Execution context.
		 * @return array|WP_Error
		 */
		public function execute( array $arguments = array(), array $context = array() ) {
			$user_id   = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0;
			$has_token = ! empty( $context['token_authenticated'] );

			if ( ! $user_id && ! $has_token ) {
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You must be authenticated to upscale images.', 'mcp-ai-wpoos' ), array( 'status' => rest_authorization_required_code() ) );
			}

			$source = $this->load_attachment( isset( $arguments['attachment_id'] ) ? $arguments['attachment_id'] : 0, $user_id );

			if ( is_wp_error( $source ) ) {
				return $source;
			}

			$target = isset( $arguments['target'] ) ? strtoupper( sanitize_text_field( $arguments['target'] ) ) : '4K';
			if ( ! in_array( $target, array( '2K', '4K', '8K' ), true ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_target', __( 'The target must be 2K, 4K, or 8K.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$delivery = isset( $arguments['delivery'] ) ? sanitize_key( $arguments['delivery'] ) : 'inline';
			if ( ! in_array( $delivery, array( 'inline', 'media_worker', 'gcs' ), true ) ) {
				$delivery = 'inline';
			}

			if ( 'inline' !== $delivery ) {
				return new WP_Error(
					'wp_mcp_ai_delivery_unavailable',
					__( 'The requested delivery path is not wired in this build. Use inline or configure the media worker/GCS sidecar first.', 'mcp-ai-wpoos' ),
					array( 'status' => 501 )
				);
			}

			$width  = (int) $source['width'];
			$height = (int) $source['height'];
			$area   = $width * $height;

			if ( $width < 16 || $height < 16 || $width > 16384 || $height > 16384 || $area > 8192 * 8192 ) {
				return new WP_Error( 'wp_mcp_ai_upscale_input_invalid', __( 'Each side must be 16–16,384 px and the total area must not exceed 8192×8192.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$long_side  = max( $width, $height );
			$short_side = min( $width, $height );

			if ( $short_side > 0 && ( $long_side / $short_side ) > 8 ) {
				return new WP_Error( 'wp_mcp_ai_upscale_input_invalid', __( 'The source aspect ratio must be between 1:8 and 8:1.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$is_2k_tier = $area > 2097152 || $long_side >= 4096;

			if ( '8K' === $target && $this->memory_limit_bytes() < 268435456 ) {
				return new WP_Error( 'wp_mcp_ai_upscale_memory', __( '8K upscaling needs at least 256 MB of PHP memory. Increase the limit or route 8K through the media worker.', 'mcp-ai-wpoos' ), array( 'status' => 500 ) );
			}

			if ( '8K' === $target && ! $is_2k_tier ) {
				$intermediate = $this->call_upscale( $source['data'], $source['mime_type'], '2K', 300 );

				if ( is_wp_error( $intermediate ) ) {
					return $intermediate;
				}

				$intermediate_image = $this->first_image( $intermediate );

				if ( is_wp_error( $intermediate_image ) ) {
					return $intermediate_image;
				}

				$source['data']      = $intermediate_image['raw'];
				$source['mime_type'] = $intermediate_image['mime_type'];
				$steps               = array(
					array(
						'target'      => '2K',
						'billed_tier' => $intermediate_image['tier'],
					),
				);
			} else {
				$steps = array();
			}

			$timeout = isset( $arguments['timeout'] ) ? max( 60, min( 600, absint( $arguments['timeout'] ) ) ) : 300;
			$result  = $this->call_upscale( $source['data'], $source['mime_type'], $target, $timeout );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$image = $this->first_image( $result );

			if ( is_wp_error( $image ) ) {
				return $image;
			}

			$file_name = isset( $arguments['file_name'] ) ? sanitize_file_name( $arguments['file_name'] ) : 'canvas-upscale';
			$storage   = $this->store_image_attachment(
				array(
					'image'     => $image['base64'],
					'mime_type' => $image['mime_type'],
				),
				$file_name . '-' . strtolower( $target ),
				__( 'AI upscale', 'mcp-ai-wpoos' ),
				$user_id
			);

			if ( is_wp_error( $storage ) ) {
				return $storage;
			}

			$print_width_mm = isset( $arguments['print_width_mm'] ) ? (float) $arguments['print_width_mm'] : 300.0;
			$print_width_mm = max( 10, min( 2000, $print_width_mm ) );
			$effective_dpi  = (int) round( $image['width'] / ( $print_width_mm / 25.4 ) );
			$megapixels     = round( ( $image['width'] * $image['height'] ) / 1000000, 2 );
			$cost           = $this->estimate_cost( $target );

			foreach ( $steps as $step ) {
				$cost += (float) $this->estimate_cost( $step['target'] );
			}

			$steps[] = array(
				'target'      => $target,
				'billed_tier' => $image['tier'],
				'width'       => $image['width'],
				'height'      => $image['height'],
			);

			$text = sprintf(
				/* translators: 1: width, 2: height, 3: effective DPI */
				__( 'Upscaled to %1$d×%2$d (%3$d DPI at the requested print width).', 'mcp-ai-wpoos' ),
				$image['width'],
				$image['height'],
				$effective_dpi
			);

			return array(
				'attachment_id'  => $storage['attachment_id'],
				'url'            => $storage['url'],
				'width'          => $image['width'],
				'height'         => $image['height'],
				'bytes'          => $storage['bytes'],
				'megapixels'     => $megapixels,
				'effective_dpi'  => $effective_dpi,
				'print_width_mm' => $print_width_mm,
				'target'         => $target,
				'billed_tier'    => $image['tier'],
				'steps'          => $steps,
				'cost_usd'       => $cost,
				'interaction_id' => isset( $result['id'] ) ? $result['id'] : '',
				'usage'          => isset( $result['usage'] ) ? $result['usage'] : array(),
				'model'          => self::MODEL,
				'delivery'       => 'inline',
				'text'           => $text,
				'message'        => $text,
			);
		}

		/**
		 * Call the upscale task for one image.
		 *
		 * @param string $data    Raw image bytes.
		 * @param string $mime    MIME type.
		 * @param string $target  2K|4K|8K.
		 * @param int    $timeout Timeout.
		 * @return array|WP_Error
		 */
		protected function call_upscale( $data, $mime, $target, $timeout ) {
			return $this->create_interaction(
				array(
					'model'             => self::MODEL,
					'input'             => array(
						array(
							'type'      => 'image',
							'mime_type' => $mime,
							// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding image bytes for the API.
							'data'      => base64_encode( $data ),
						),
					),
					'response_format'   => array(
						'type'       => 'image',
						'mime_type'  => 'image/png',
						'image_size' => $target,
					),
					'generation_config' => array(
						'image_config' => array( 'task' => 'upscale' ),
					),
					'timeout'           => $timeout,
				)
			);
		}

		/**
		 * Extract and measure the first returned image.
		 *
		 * @param array $response Interaction result.
		 * @return array|WP_Error
		 */
		protected function first_image( array $response ) {
			if ( empty( $response['images'][0] ) ) {
				return new WP_Error( 'wp_mcp_ai_upscale_empty', __( 'The model returned no upscaled image.', 'mcp-ai-wpoos' ), array( 'status' => 502 ) );
			}

			$image = $response['images'][0];
			$raw   = base64_decode( $image['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding an API image payload.

			if ( false === $raw ) {
				return new WP_Error( 'wp_mcp_ai_upscale_empty', __( 'The upscaled image could not be decoded.', 'mcp-ai-wpoos' ) );
			}

			$dimensions = WP_MCP_AI_Image_Mask_Validator::dimensions_from_string( $raw, $image['mime_type'] );

			if ( is_wp_error( $dimensions ) ) {
				return $dimensions;
			}

			$area = (int) $dimensions['width'] * (int) $dimensions['height'];
			$tier = '1K';

			if ( $area > 20000000 ) {
				$tier = '8K';
			} elseif ( $area > 5000000 ) {
				$tier = '4K';
			} elseif ( $area > 1500000 ) {
				$tier = '2K';
			}

			return array(
				'base64'    => $image['data'],
				'raw'       => $raw,
				'mime_type' => $image['mime_type'],
				'width'     => (int) $dimensions['width'],
				'height'    => (int) $dimensions['height'],
				'tier'      => $tier,
			);
		}

		/**
		 * Current PHP memory limit in bytes.
		 *
		 * @return int
		 */
		protected function memory_limit_bytes() {
			$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

			return $limit > 0 ? $limit : 0;
		}
	}
}
