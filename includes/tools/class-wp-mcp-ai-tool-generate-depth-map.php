<?php
/**
 * Generate dense perception maps (depth, normals, instances) with Nano Banana 3.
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

if ( ! class_exists( 'WP_MCP_AI_Tool_Generate_Depth_Map' ) ) {
	/**
	 * Produces pixel-aligned depth, normal, or instance maps.
	 */
	class WP_MCP_AI_Tool_Generate_Depth_Map extends WP_MCP_AI_Tool_Gemini_Interaction_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'generate_depth_map';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Generate Depth Map', 'mcp-ai-wpoos' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Generates a pixel-aligned RGB map for monocular metric depth, camera-space surface normals, or dense instance segmentation. PNG output is used to avoid JPEG artefacts.', 'mcp-ai-wpoos' );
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
					'kind'           => array(
						'type'        => 'string',
						'enum'        => array( 'depth', 'normals', 'instances' ),
						'default'     => 'depth',
						'description' => __( 'Map type: metric depth, camera-space normals, or dense instance segmentation.', 'mcp-ai-wpoos' ),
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
						'description' => __( 'Reasoning depth.', 'mcp-ai-wpoos' ),
					),
					'file_name'      => array(
						'type'        => 'string',
						'description' => __( 'Optional base file name for the map.', 'mcp-ai-wpoos' ),
					),
					'timeout'        => array(
						'type'        => 'integer',
						'minimum'     => 60,
						'maximum'     => 600,
						'default'     => 300,
						'description' => __( 'Request timeout in seconds.', 'mcp-ai-wpoos' ),
					),
				),
				'required'             => array( 'attachment_id' ),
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
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You must be authenticated to generate perception maps.', 'mcp-ai-wpoos' ), array( 'status' => rest_authorization_required_code() ) );
			}

			$source = $this->load_attachment( isset( $arguments['attachment_id'] ) ? $arguments['attachment_id'] : 0, $user_id );

			if ( is_wp_error( $source ) ) {
				return $source;
			}

			$kind = isset( $arguments['kind'] ) ? sanitize_key( $arguments['kind'] ) : 'depth';
			if ( ! in_array( $kind, array( 'depth', 'normals', 'instances' ), true ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_kind', __( 'The kind must be depth, normals, or instances.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$image_size = $this->normalise_size( isset( $arguments['image_size'] ) ? $arguments['image_size'] : '2K', '2K' );
			$thinking   = $this->normalise_thinking( isset( $arguments['thinking_level'] ) ? $arguments['thinking_level'] : 'high', 'high' );
			$timeout    = isset( $arguments['timeout'] ) ? max( 60, min( 600, absint( $arguments['timeout'] ) ) ) : 300;
			$file_name  = isset( $arguments['file_name'] ) ? sanitize_file_name( $arguments['file_name'] ) : 'canvas-map';

			$prompts = array(
				'depth'     => 'Produce a metric depth map of this image using a continuous rainbow gradient: black at 0 m, dark red at 0.38 m, red at 0.80 m, orange at 1.28 m, yellow at 1.83 m, yellow-green at 2.47 m, green at 3.23 m, aquamarine at 4.14 m, cyan at 5.28 m, sky blue at 6.73 m, blue at 8.71 m, violet at 11.6 m, magenta at 16.5 m, pink at 27.4 m, pale pink at 50 m, and white at infinity. Blend depth smoothly without the original colours, textures, or shadows. For transparent surfaces, predict the depth of the scene behind them.',
				'normals'   => 'Generate a camera-space 3D surface normal map aligned 1:1 with every pixel of this image (+x right, +y up, +z toward viewer; R = (1 - nx)/2 * 255, G = (1 + ny)/2 * 255, B = (1 + nz)/2 * 255): camera-facing (+Z) is light blue (128, 128, 255), left-facing (-X) is pinkish red (255, 128, 128), right-facing (+X) is teal (0, 128, 128), upward-facing (+Y) is light green (128, 255, 128), downward-facing (-Y) is purple (128, 0, 128). Blend smoothly across curves while stripping away all lighting, shadows, and textures.',
				'instances' => 'Segment each distinct object in this image in a distinct solid colour; all other pixels are solid black. No gradients, no borders, just solid colours. Use one flat colour per instance.',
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
					'text' => $prompts[ $kind ],
				),
			);

			$response = $this->create_interaction(
				array(
					'model'             => self::MODEL,
					'input'             => $input,
					'response_format'   => array(
						'type'       => 'image',
						'mime_type'  => 'image/png',
						'image_size' => $image_size,
					),
					'generation_config' => array( 'thinking_level' => $thinking ),
					'timeout'           => $timeout,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			if ( empty( $response['images'][0] ) ) {
				return new WP_Error( 'wp_mcp_ai_map_empty', __( 'The model returned no perception map.', 'mcp-ai-wpoos' ), array( 'status' => 502 ) );
			}

			$image      = $response['images'][0];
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
				$file_name . '-' . $kind,
				/* translators: %s: map kind */
				sprintf( __( '%s map', 'mcp-ai-wpoos' ), $kind ),
				$user_id
			);

			if ( is_wp_error( $storage ) ) {
				return $storage;
			}

			$text = sprintf(
				/* translators: 1: map kind, 2: width, 3: height */
				__( 'Generated a %1$s map at %2$d×%3$d.', 'mcp-ai-wpoos' ),
				$kind,
				$dimensions['width'],
				$dimensions['height']
			);

			return array(
				'map_attachment_id' => $storage['attachment_id'],
				'map_url'           => $storage['url'],
				'kind'              => $kind,
				'width'             => (int) $dimensions['width'],
				'height'            => (int) $dimensions['height'],
				'interaction_id'    => isset( $response['id'] ) ? $response['id'] : '',
				'usage'             => isset( $response['usage'] ) ? $response['usage'] : array(),
				'cost_usd'          => $this->estimate_cost( $image_size ),
				'model'             => self::MODEL,
				'text'              => $text,
				'message'           => $text,
			);
		}
	}
}
