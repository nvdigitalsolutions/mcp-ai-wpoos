<?php
/**
 * Decompose a flat image into registered layers with Nano Banana 3.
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

if ( ! class_exists( 'WP_MCP_AI_Tool_Decompose_Image_Layers' ) ) {
	/**
	 * Splits a flat image into an inpainted background plus aligned transparent layers.
	 */
	class WP_MCP_AI_Tool_Decompose_Image_Layers extends WP_MCP_AI_Tool_Gemini_Interaction_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'decompose_image_layers';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Decompose Image Layers', 'mcp-ai-wpoos' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Splits an image into 3–6 full-canvas registered layers: an inpainted background plus transparent foreground layers at their original coordinates. Use high thinking for dense layouts.', 'mcp-ai-wpoos' );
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
						'description' => __( 'Attachment id of the image to decompose.', 'mcp-ai-wpoos' ),
					),
					'layers'         => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'minItems'    => 2,
						'maxItems'    => 5,
						'description' => __( 'Foreground layers to isolate, in z-order. The background is added automatically; 2–5 names produce 3–6 total layers.', 'mcp-ai-wpoos' ),
					),
					'image_size'     => array(
						'type'        => 'string',
						'enum'        => array( '2K', '4K' ),
						'default'     => '2K',
						'description' => __( 'Layer resolution tier. 2K is recommended for tight registration.', 'mcp-ai-wpoos' ),
					),
					'thinking_level' => array(
						'type'        => 'string',
						'enum'        => array( 'minimal', 'medium', 'high' ),
						'default'     => 'high',
						'description' => __( 'Reasoning depth. High is recommended for dense layouts.', 'mcp-ai-wpoos' ),
					),
					'aspect_ratio'   => array(
						'type'        => 'string',
						'description' => __( 'Optional output aspect ratio. Defaults to the closest allowed ratio to the source.', 'mcp-ai-wpoos' ),
					),
					'file_name'      => array(
						'type'        => 'string',
						'description' => __( 'Optional base file name for the stored layers.', 'mcp-ai-wpoos' ),
					),
					'timeout'        => array(
						'type'        => 'integer',
						'minimum'     => 60,
						'maximum'     => 600,
						'default'     => 300,
						'description' => __( 'Request timeout in seconds. Complex decompositions need at least 300.', 'mcp-ai-wpoos' ),
					),
				),
				'required'             => array( 'attachment_id', 'layers' ),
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
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You must be authenticated to decompose images.', 'mcp-ai-wpoos' ), array( 'status' => rest_authorization_required_code() ) );
			}

			$source = $this->load_attachment( isset( $arguments['attachment_id'] ) ? $arguments['attachment_id'] : 0, $user_id );

			if ( is_wp_error( $source ) ) {
				return $source;
			}

			$layers = array();

			if ( isset( $arguments['layers'] ) && is_array( $arguments['layers'] ) ) {
				foreach ( $arguments['layers'] as $name ) {
					$name = sanitize_text_field( $name );

					if ( '' !== $name ) {
						$layers[] = $name;
					}
				}
			}

			if ( count( $layers ) < 2 || count( $layers ) > 5 ) {
				return new WP_Error( 'wp_mcp_ai_invalid_layers', __( 'Provide between 2 and 5 foreground layer names.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$image_size = $this->normalise_size( isset( $arguments['image_size'] ) ? $arguments['image_size'] : '2K', '2K' );
			$image_size = in_array( $image_size, array( '2K', '4K' ), true ) ? $image_size : '2K';
			$thinking   = $this->normalise_thinking( isset( $arguments['thinking_level'] ) ? $arguments['thinking_level'] : 'high', 'high' );
			$aspect     = isset( $arguments['aspect_ratio'] ) && '' !== $arguments['aspect_ratio']
				? sanitize_text_field( $arguments['aspect_ratio'] )
				: $this->aspect_from_dimensions( $source['width'], $source['height'] );
			$timeout    = isset( $arguments['timeout'] ) ? max( 60, min( 600, absint( $arguments['timeout'] ) ) ) : 300;
			$file_name  = isset( $arguments['file_name'] ) ? sanitize_file_name( $arguments['file_name'] ) : 'canvas-layer';

			$foreground = array();

			foreach ( $layers as $index => $name ) {
				$foreground[] = sprintf( '(%d) %s isolated at its exact original position and size on a transparent background', $index + 2, $name );
			}

			$prompt = sprintf(
				/* translators: 1: total layer count, 2: comma-separated foreground layer list */
				__( 'Decompose this image into %1$d separate full-canvas registered layers, keeping every element at its EXACT original pixel coordinates and scale (do not re-center, enlarge, or crop any layer): (1) the clean, fully inpainted background with all foreground subjects and text removed, %2$s. Restore hidden areas behind foreground objects and keep the original aspect ratio.', 'mcp-ai-wpoos' ),
				count( $layers ) + 1,
				implode( ', ', $foreground )
			);

			$input = array(
				array(
					'type'      => 'image',
					'mime_type' => $source['mime_type'],
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding image bytes for the API.
					'data'      => base64_encode( $source['data'] ),
				),
				array(
					'type' => 'text',
					'text' => $prompt,
				),
			);

			$response = $this->create_interaction(
				array(
					'model'             => self::MODEL,
					'input'             => $input,
					'response_format'   => array(
						'type'         => 'image',
						'mime_type'    => 'image/png',
						'aspect_ratio' => $aspect,
						'image_size'   => $image_size,
					),
					'generation_config' => array( 'thinking_level' => $thinking ),
					'timeout'           => $timeout,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$images = isset( $response['images'] ) && is_array( $response['images'] ) ? $response['images'] : array();

			if ( count( $images ) !== count( $layers ) + 1 ) {
				return new WP_Error(
					'wp_mcp_ai_layer_count_mismatch',
					/* translators: 1: returned layer count, 2: expected layer count */
					sprintf( __( 'The model returned %1$d layers; expected %2$d (background plus the requested foreground layers). Retry with high thinking or fewer foreground layers.', 'mcp-ai-wpoos' ), count( $images ), count( $layers ) + 1 ),
					array( 'status' => 502 )
				);
			}

			$stored_layers = array();
			$background    = null;

			foreach ( $images as $index => $image ) {
				$raw = base64_decode( $image['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding an API image payload.

				if ( false === $raw ) {
					return new WP_Error( 'wp_mcp_ai_invalid_layer', __( 'A returned layer could not be decoded.', 'mcp-ai-wpoos' ) );
				}

				$dimensions = WP_MCP_AI_Image_Mask_Validator::dimensions_from_string( $raw, $image['mime_type'] );

				if ( is_wp_error( $dimensions ) ) {
					return $dimensions;
				}

				if ( (int) $dimensions['width'] !== (int) $source['width'] || (int) $dimensions['height'] !== (int) $source['height'] ) {
					return new WP_Error( 'wp_mcp_ai_layer_alignment_mismatch', __( 'A returned layer does not match the source canvas dimensions.', 'mcp-ai-wpoos' ), array( 'status' => 502 ) );
				}

				$name = 0 === $index ? __( 'Background', 'mcp-ai-wpoos' ) : $layers[ $index - 1 ];

				$storage = $this->store_image_attachment(
					array(
						'image'     => $image['data'],
						'mime_type' => $image['mime_type'],
					),
					$file_name . '-' . ( $index + 1 ),
					$prompt,
					$user_id
				);

				if ( is_wp_error( $storage ) ) {
					return $storage;
				}

				$row = array(
					'attachment_id' => $storage['attachment_id'],
					'url'           => $storage['url'],
					'name'          => $name,
					'mime_type'     => $storage['mime_type'],
					'width'         => (int) $dimensions['width'],
					'height'        => (int) $dimensions['height'],
				);

				if ( 0 === $index ) {
					$background = $row;
				} else {
					$stored_layers[] = $row;
				}
			}

			$text = sprintf(
				/* translators: 1: layer count, 2: background attachment id */
				__( 'Decomposed the image into %1$d layers (background attachment %2$d).', 'mcp-ai-wpoos' ),
				count( $images ),
				$background ? $background['attachment_id'] : 0
			);

			return array(
				'background'     => $background,
				'layers'         => $stored_layers,
				'layer_count'    => count( $images ),
				'interaction_id' => isset( $response['id'] ) ? $response['id'] : '',
				'usage'          => isset( $response['usage'] ) ? $response['usage'] : array(),
				'cost_usd'       => $this->estimate_cost( $image_size ),
				'model'          => self::MODEL,
				'aspect_ratio'   => $aspect,
				'text'           => $text,
				'message'        => $text,
			);
		}
	}
}
