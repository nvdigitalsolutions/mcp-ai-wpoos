<?php
/**
 * Generate an editable layered SVG with Nano Banana 3.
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

if ( ! class_exists( 'WP_MCP_AI_Tool_Vectorize_Image_Layers' ) ) {
	/**
	 * Produces a self-contained layered SVG plus a flattened PNG preview.
	 */
	class WP_MCP_AI_Tool_Vectorize_Image_Layers extends WP_MCP_AI_Tool_Gemini_Interaction_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'vectorize_image_layers';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Vectorize Image Layers', 'mcp-ai-wpoos' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Generates a self-contained layered SVG with live <text> elements and named groups, plus a flattened PNG preview. SVG layering is single-turn and does not accept tools.', 'mcp-ai-wpoos' );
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
					'instructions'   => array(
						'type'        => 'string',
						'description' => __( 'Optional art direction for the SVG (palette, typography, layer names).', 'mcp-ai-wpoos' ),
					),
					'aspect_ratio'   => array(
						'type'        => 'string',
						'description' => __( 'Optional output aspect ratio. Defaults to the closest allowed ratio to the source.', 'mcp-ai-wpoos' ),
					),
					'image_size'     => array(
						'type'        => 'string',
						'enum'        => array( '1K', '2K', '4K' ),
						'default'     => '2K',
						'description' => __( 'Raster preview resolution tier.', 'mcp-ai-wpoos' ),
					),
					'thinking_level' => array(
						'type'        => 'string',
						'enum'        => array( 'minimal', 'medium', 'high' ),
						'default'     => 'medium',
						'description' => __( 'Reasoning depth for the SVG layer plan.', 'mcp-ai-wpoos' ),
					),
					'file_name'      => array(
						'type'        => 'string',
						'description' => __( 'Optional base file name for the SVG and preview.', 'mcp-ai-wpoos' ),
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
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You must be authenticated to vectorize images.', 'mcp-ai-wpoos' ), array( 'status' => rest_authorization_required_code() ) );
			}

			$source = $this->load_attachment( isset( $arguments['attachment_id'] ) ? $arguments['attachment_id'] : 0, $user_id );

			if ( is_wp_error( $source ) ) {
				return $source;
			}

			$image_size = $this->normalise_size( isset( $arguments['image_size'] ) ? $arguments['image_size'] : '2K', '2K' );
			if ( ! in_array( $image_size, array( '1K', '2K', '4K' ), true ) ) {
				$image_size = '2K';
			}

			$thinking = $this->normalise_thinking( isset( $arguments['thinking_level'] ) ? $arguments['thinking_level'] : 'medium', 'medium' );
			$aspect   = isset( $arguments['aspect_ratio'] ) && '' !== $arguments['aspect_ratio']
				? sanitize_text_field( $arguments['aspect_ratio'] )
				: $this->aspect_from_dimensions( $source['width'], $source['height'] );
			$timeout  = isset( $arguments['timeout'] ) ? max( 60, min( 600, absint( $arguments['timeout'] ) ) ) : 300;
			$file     = isset( $arguments['file_name'] ) ? sanitize_file_name( $arguments['file_name'] ) : 'canvas-svg';

			$instructions = isset( $arguments['instructions'] ) ? sanitize_textarea_field( $arguments['instructions'] ) : '';

			$prompt = 'Create a self-contained, editable layered SVG of this image. Use live <text> elements for all typography, named <g> groups for each visual layer, and preserve the original composition and palette. Do not rasterise text.';

			if ( '' !== $instructions ) {
				$prompt .= ' ' . $instructions;
			}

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
					'model'               => self::MODEL,
					'input'               => $input,
					'response_format'     => array(
						'type'         => 'image',
						'aspect_ratio' => $aspect,
						'image_size'   => $image_size,
					),
					'generation_config'   => array(
						'image_config'   => array( 'task' => 'svg_layering' ),
						'thinking_level' => $thinking,
					),
					'response_modalities' => array( 'text', 'image' ),
					'timeout'             => $timeout,
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$images  = isset( $response['images'] ) && is_array( $response['images'] ) ? $response['images'] : array();
			$svg     = '';
			$preview = '';

			foreach ( $images as $image ) {
				$mime = isset( $image['mime_type'] ) ? $image['mime_type'] : '';

				if ( false !== strpos( $mime, 'svg' ) ) {
					$decoded = base64_decode( $image['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding an API SVG payload.

					if ( false !== $decoded ) {
						$svg = $decoded;
					}
				} elseif ( '' === $preview ) {
					$preview = $image['data'];
				}
			}

			if ( '' === $svg ) {
				return new WP_Error( 'wp_mcp_ai_svg_missing', __( 'The model did not return an SVG layer.', 'mcp-ai-wpoos' ), array( 'status' => 502 ) );
			}

			$storage = $this->store_svg_attachment( $svg, $preview, $file, $prompt, $user_id );

			if ( is_wp_error( $storage ) ) {
				if ( 'empty_svg' === $storage->get_error_code() ) {
					return new WP_Error( 'wp_mcp_ai_svg_unsafe', __( 'The returned SVG was empty or unsafe.', 'mcp-ai-wpoos' ), array( 'status' => 422 ) );
				}

				return $storage;
			}

			$text = __( 'Created a layered SVG and preview.', 'mcp-ai-wpoos' );

			return array(
				'svg_attachment_id'     => $storage['attachment_id'],
				'svg_url'               => $storage['url'],
				'preview_attachment_id' => isset( $storage['preview_attachment_id'] ) ? $storage['preview_attachment_id'] : null,
				'preview_url'           => isset( $storage['preview_url'] ) ? $storage['preview_url'] : '',
				'sanitized'             => true,
				'interaction_id'        => isset( $response['id'] ) ? $response['id'] : '',
				'usage'                 => isset( $response['usage'] ) ? $response['usage'] : array(),
				'cost_usd'              => $this->estimate_cost( $image_size ),
				'model'                 => self::MODEL,
				'aspect_ratio'          => $aspect,
				'warnings'              => array(),
				'text'                  => $text,
				'message'               => $text,
			);
		}
	}
}
