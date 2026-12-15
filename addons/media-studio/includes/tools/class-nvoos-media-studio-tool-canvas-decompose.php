<?php
/**
 * Canvas Studio tool: decompose an image into layers.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-nvoos-media-studio-tool-canvas-base.php';

if ( class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Base' ) && ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Decompose' ) ) {
	/**
	 * Queues a Nano Banana 3 layer decomposition for a canvas.
	 */
	class NV_oOS_Media_Studio_Tool_Canvas_Decompose extends NV_oOS_Media_Studio_Tool_Canvas_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'canvas_decompose';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Decompose Canvas Image', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Decompose a canvas raster layer into 3–6 registered layers (an inpainted background plus 2–5 named foreground layers) with Nano Banana 3. The operation is queued and returns an operation id to poll. Layer count must be 2–5; the model returns one background layer in addition.', 'nvoos-media-studio' );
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
			return array( 'pro', 'write', 'state-changing', 'requires-capability', 'consumes-tokens', 'external-api', 'model-dependent', 'async', 'requires-polling' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'document_id'    => array(
						'type'        => 'integer',
						'description' => __( 'Canvas document id.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'layer_id'       => array(
						'type'        => 'string',
						'description' => __( 'Raster layer to decompose.', 'nvoos-media-studio' ),
					),
					'attachment_id'  => array(
						'type'        => 'integer',
						'description' => __( 'Alternative explicit attachment id.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'layers'         => array(
						'type'        => 'array',
						'description' => __( 'Two to five foreground layer names, bottom to top (for example "torii gate", "the cat", "KYOTO lettering").', 'nvoos-media-studio' ),
						'items'       => array( 'type' => 'string' ),
						'minItems'    => 2,
						'maxItems'    => 5,
					),
					'image_size'     => array(
						'type'        => 'string',
						'description' => __( 'Output tier: 2K (recommended) or 4K.', 'nvoos-media-studio' ),
						'enum'        => array( '2K', '4K' ),
						'default'     => '2K',
					),
					'thinking_level' => array(
						'type'    => 'string',
						'enum'    => array( 'medium', 'high' ),
						'default' => 'high',
					),
				),
				'required'             => array( 'document_id', 'layers' ),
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
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'Decomposing a canvas requires the upload_files capability.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

			$loaded = $this->load_document( $arguments, $context );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$layers   = isset( $arguments['layers'] ) && is_array( $arguments['layers'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $arguments['layers'] ) ) ) : array();

			if ( count( $layers ) < 2 || count( $layers ) > 5 ) {
				return new WP_Error( 'nvoos_canvas_layer_count', __( 'Provide between 2 and 5 foreground layers.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$attachment = $this->resolve_attachment(
				$document,
				isset( $arguments['layer_id'] ) ? sanitize_text_field( (string) $arguments['layer_id'] ) : '',
				isset( $arguments['attachment_id'] ) ? absint( $arguments['attachment_id'] ) : 0,
				$this->user_id( $context )
			);

			if ( is_wp_error( $attachment ) ) {
				return $attachment;
			}

			$size     = isset( $arguments['image_size'] ) ? strtoupper( sanitize_text_field( (string) $arguments['image_size'] ) ) : '2K';
			$thinking = isset( $arguments['thinking_level'] ) ? sanitize_key( (string) $arguments['thinking_level'] ) : 'high';
			$params   = array(
				'layers'         => $layers,
				'image_size'     => in_array( $size, array( '2K', '4K' ), true ) ? $size : '2K',
				'thinking_level' => in_array( $thinking, array( 'medium', 'high' ), true ) ? $thinking : 'high',
			);

			$user_id = $this->user_id( $context );
			$node    = array(
				'id'            => 'op_' . wp_generate_uuid4(),
				'type'          => 'decompose',
				'backend'       => 'decompose',
				'input'         => array(
					'attachment_id' => $attachment,
					'layer_id'      => isset( $arguments['layer_id'] ) ? sanitize_text_field( (string) $arguments['layer_id'] ) : '',
				),
				'params'        => $params,
				'status'        => 'pending',
				'estimate_usd'  => NV_oOS_Media_Studio_Canvas_Recipes::estimate( 'decompose', $params ),
				'cost_usd'      => null,
				'actor_user_id' => $user_id,
				'created_at'    => gmdate( 'c' ),
			);

			$document['graph']['nodes'][] = $node;
			$saved                        = NV_oOS_Media_Studio_Canvas_Document::save( (int) $loaded['id'], $document, $user_id, (string) $loaded['updated_at'] );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}

			$operation = NV_oOS_Media_Studio_Canvas_Operations::submit( (int) $loaded['id'], $user_id, $node['id'] );

			if ( is_wp_error( $operation ) ) {
				return $operation;
			}

			return array(
				'success'       => true,
				'operation'     => $operation,
				'queued'        => isset( $operation['status'] ) && in_array( $operation['status'], array( 'queued', 'running', 'pending' ), true ),
				'poll_after_ms' => 1500,
				'prompt'        => NV_oOS_Media_Studio_Canvas_Recipes::build_prompt( 'decompose', $params ),
			);
		}
	}
}
