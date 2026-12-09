<?php
/**
 * Segment objects onto transparent cut-outs with Nano Banana 3.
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

if ( ! class_exists( 'WP_MCP_AI_Tool_Segment_Image_Objects' ) ) {
	/**
	 * Extracts one or more objects onto transparent RGBA PNGs.
	 */
	class WP_MCP_AI_Tool_Segment_Image_Objects extends WP_MCP_AI_Tool_Gemini_Interaction_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'segment_image_objects';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Segment Image Objects', 'mcp-ai-wpoos' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Extracts one or more objects onto transparent RGBA PNGs, with optional canvas-aligned or centered placement. Use high thinking for crowded scenes.', 'mcp-ai-wpoos' );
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
						'description' => __( 'Attachment id of the source image.', 'mcp-ai-wpoos' ),
					),
					'objects'        => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'minItems'    => 1,
						'maxItems'    => 10,
						'description' => __( 'Objects to extract, in output order.', 'mcp-ai-wpoos' ),
					),
					'placement'      => array(
						'type'        => 'string',
						'enum'        => array( 'canvas', 'centered' ),
						'default'     => 'canvas',
						'description' => __( 'Keep objects at their original canvas position, or center each cut-out with even margins.', 'mcp-ai-wpoos' ),
					),
					'image_size'     => array(
						'type'        => 'string',
						'enum'        => array( '1K', '2K', '4K' ),
						'default'     => '2K',
						'description' => __( 'Output resolution tier.', 'mcp-ai-wpoos' ),
					),
					'thinking_level' => array(
						'type'        => 'string',
						'enum'        => array( 'minimal', 'medium', 'high' ),
						'default'     => 'high',
						'description' => __( 'Reasoning depth. High is recommended for crowded scenes.', 'mcp-ai-wpoos' ),
					),
					'file_name'      => array(
						'type'        => 'string',
						'description' => __( 'Optional base file name for the cut-outs.', 'mcp-ai-wpoos' ),
					),
					'timeout'        => array(
						'type'        => 'integer',
						'minimum'     => 60,
						'maximum'     => 600,
						'default'     => 300,
						'description' => __( 'Request timeout in seconds.', 'mcp-ai-wpoos' ),
					),
				),
				'required'             => array( 'attachment_id', 'objects' ),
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
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You must be authenticated to segment images.', 'mcp-ai-wpoos' ), array( 'status' => rest_authorization_required_code() ) );
			}

			$source = $this->load_attachment( isset( $arguments['attachment_id'] ) ? $arguments['attachment_id'] : 0, $user_id );

			if ( is_wp_error( $source ) ) {
				return $source;
			}

			$objects = array();

			if ( isset( $arguments['objects'] ) && is_array( $arguments['objects'] ) ) {
				foreach ( $arguments['objects'] as $object ) {
					$object = sanitize_text_field( $object );

					if ( '' !== $object ) {
						$objects[] = $object;
					}
				}
			}

			if ( empty( $objects ) || count( $objects ) > 10 ) {
				return new WP_Error( 'wp_mcp_ai_invalid_objects', __( 'Provide between 1 and 10 object descriptions.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$placement  = isset( $arguments['placement'] ) && 'centered' === $arguments['placement'] ? 'centered' : 'canvas';
			$image_size = $this->normalise_size( isset( $arguments['image_size'] ) ? $arguments['image_size'] : '2K', '2K' );
			$thinking   = $this->normalise_thinking( isset( $arguments['thinking_level'] ) ? $arguments['thinking_level'] : 'high', 'high' );
			$timeout    = isset( $arguments['timeout'] ) ? max( 60, min( 600, absint( $arguments['timeout'] ) ) ) : 300;
			$file_name  = isset( $arguments['file_name'] ) ? sanitize_file_name( $arguments['file_name'] ) : 'canvas-object';

			$list = array();

			foreach ( $objects as $index => $object ) {
				$list[] = sprintf( '(%d) %s', $index + 1, $object );
			}

			$placement_instruction = 'canvas' === $placement
				? __( 'Keep each object at its original position and scale on a transparent background.', 'mcp-ai-wpoos' )
				: __( 'Center each isolated object on the canvas with even transparent margins and preserve all fine details.', 'mcp-ai-wpoos' );

			$prompt = sprintf(
				/* translators: 1: object count, 2: object list, 3: placement instruction */
				__( 'Extract %1$d separate full-canvas transparent cut-outs from this image, returning one image per object in order: %2$s. %3$s Remove all other objects, shadows on the surface, and background. Do not include any markup.', 'mcp-ai-wpoos' ),
				count( $objects ),
				implode( ', ', $list ),
				$placement_instruction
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
						'type'       => 'image',
						'mime_type'  => 'image/png',
						'background' => 'transparent',
						'image_size' => $image_size,
					),
					'generation_config' => array( 'thinking_level' => $thinking ),
					'timeout'           => $timeout,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$images = isset( $response['images'] ) && is_array( $response['images'] ) ? $response['images'] : array();

			if ( count( $images ) !== count( $objects ) ) {
				return new WP_Error(
					'wp_mcp_ai_segment_count_mismatch',
					/* translators: 1: returned count, 2: requested count */
					sprintf( __( 'The model returned %1$d cut-outs for %2$d objects. Retry with high thinking or a visual markup reference.', 'mcp-ai-wpoos' ), count( $images ), count( $objects ) ),
					array( 'status' => 502 )
				);
			}

			$stored = array();

			foreach ( $images as $index => $image ) {
				$dimensions = WP_MCP_AI_Image_Mask_Validator::dimensions_from_string(
					base64_decode( $image['data'], true ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding an API image payload.
					$image['mime_type']
				);

				if ( is_wp_error( $dimensions ) ) {
					return $dimensions;
				}

				$storage = $this->store_image_attachment(
					array(
						'image'     => $image['data'],
						'mime_type' => $image['mime_type'],
					),
					$file_name . '-' . ( $index + 1 ),
					$objects[ $index ],
					$user_id
				);

				if ( is_wp_error( $storage ) ) {
					return $storage;
				}

				$stored[] = array(
					'attachment_id' => $storage['attachment_id'],
					'url'           => $storage['url'],
					'name'          => $objects[ $index ],
					'mime_type'     => $storage['mime_type'],
					'width'         => (int) $dimensions['width'],
					'height'        => (int) $dimensions['height'],
				);
			}

			$text = sprintf(
				/* translators: %d: object count */
				__( 'Extracted %d transparent object cut-outs.', 'mcp-ai-wpoos' ),
				count( $stored )
			);

			return array(
				'objects'        => $stored,
				'object_count'   => count( $stored ),
				'placement'      => $placement,
				'interaction_id' => isset( $response['id'] ) ? $response['id'] : '',
				'usage'          => isset( $response['usage'] ) ? $response['usage'] : array(),
				'cost_usd'       => $this->estimate_cost( $image_size ),
				'model'          => self::MODEL,
				'text'           => $text,
				'message'        => $text,
			);
		}
	}
}
