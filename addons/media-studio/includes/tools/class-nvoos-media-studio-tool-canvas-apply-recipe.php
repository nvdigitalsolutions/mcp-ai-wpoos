<?php
/**
 * Canvas Studio tool: propose or apply a recipe.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-nvoos-media-studio-tool-canvas-base.php';

if ( class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Base' ) && ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe' ) ) {
	/**
	 * Proposes a recipe without mutating the canvas, or executes it on approval.
	 */
	class NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe extends NV_oOS_Media_Studio_Tool_Canvas_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'canvas_apply_recipe';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Apply Canvas Recipe', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Propose a Canvas Studio recipe for a layer. With execute=false (default) it returns the prompt, parameters, and cost estimate without changing the document. With execute=true it appends the operation node and runs it (queued when long-running). Locked layers are rejected; the normal tool cost and model gates still apply.', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_capability_flags() {
			return array( 'pro', 'write', 'state-changing', 'requires-capability', 'consumes-tokens', 'external-api', 'model-dependent' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'document_id'   => array(
						'type'        => 'integer',
						'description' => __( 'Canvas document id.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'recipe'        => array(
						'type'        => 'string',
						'description' => __( 'Recipe id from canvas_get_recipes (for example precise-edit, cutout, decompose, vectorize, upscale, relight, localize).', 'nvoos-media-studio' ),
					),
					'layer_id'      => array(
						'type'        => 'string',
						'description' => __( 'Layer id to edit. Required unless attachment_id is supplied.', 'nvoos-media-studio' ),
					),
					'attachment_id' => array(
						'type'        => 'integer',
						'description' => __( 'Alternative explicit source attachment id.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'params'        => array(
						'type'        => 'object',
						'description' => __( 'Recipe parameters (change, keep, layers, objects, target, image_size, thinking_level, mask_attachment_id, …).', 'nvoos-media-studio' ),
					),
					'execute'       => array(
						'type'        => 'boolean',
						'description' => __( 'When false (default) the operation is only proposed. When true it is appended and executed.', 'nvoos-media-studio' ),
						'default'     => false,
					),
				),
				'required'             => array( 'document_id', 'recipe' ),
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
			$loaded = $this->load_document( $arguments, $context );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$recipe = isset( $arguments['recipe'] ) ? sanitize_key( (string) $arguments['recipe'] ) : '';
			$meta   = NV_oOS_Media_Studio_Canvas_Recipes::get( $recipe );

			if ( null === $meta ) {
				return new WP_Error( 'nvoos_canvas_unknown_recipe', __( 'Unknown canvas recipe.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$document = $loaded['document'];
			$layer_id = isset( $arguments['layer_id'] ) ? sanitize_text_field( (string) $arguments['layer_id'] ) : '';
			$params   = isset( $arguments['params'] ) && is_array( $arguments['params'] ) ? $this->sanitize_value( $arguments['params'] ) : array();
			$params   = is_array( $params ) ? $params : array();
			$valid    = NV_oOS_Media_Studio_Canvas_Recipes::validate_params( $recipe, $params );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			$attachment = $this->resolve_attachment(
				$document,
				$layer_id,
				isset( $arguments['attachment_id'] ) ? absint( $arguments['attachment_id'] ) : 0,
				$this->user_id( $context )
			);

			if ( is_wp_error( $attachment ) ) {
				return $attachment;
			}

			$nodes = isset( $document['graph']['nodes'] ) ? (array) $document['graph']['nodes'] : array();

			if ( count( $nodes ) >= 200 ) {
				return new WP_Error( 'nvoos_canvas_too_many_operations', __( 'A canvas may contain at most 200 operations.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$user_id = $this->user_id( $context );
			$node    = array(
				'id'            => 'op_' . wp_generate_uuid4(),
				'type'          => $recipe,
				'backend'       => $meta['backend'],
				'input'         => array(
					'attachment_id' => $attachment,
					'layer_id'      => $layer_id,
				),
				'params'        => $params,
				'status'        => 'pending',
				'estimate_usd'  => NV_oOS_Media_Studio_Canvas_Recipes::estimate( $recipe, $params ),
				'cost_usd'      => null,
				'actor_user_id' => $user_id,
				'created_at'    => gmdate( 'c' ),
			);

			$proposal = array(
				'node'         => $node,
				'prompt'       => NV_oOS_Media_Studio_Canvas_Recipes::build_prompt( $recipe, $params ),
				'long_running' => (bool) $meta['long_running'],
			);

			$execute = isset( $arguments['execute'] ) ? (bool) $arguments['execute'] : false;

			if ( ! $execute ) {
				return array(
					'success'  => true,
					'applied'  => false,
					'proposal' => $proposal,
					'note'     => __( 'The proposal did not change the canvas. Call again with execute=true to apply it.', 'nvoos-media-studio' ),
				);
			}

			if ( ! current_user_can( 'upload_files' ) ) {
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'Applying a recipe requires the upload_files capability.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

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
				'applied'       => true,
				'operation'     => $operation,
				'queued'        => isset( $operation['status'] ) && in_array( $operation['status'], array( 'queued', 'running', 'pending' ), true ),
				'poll_after_ms' => 1500,
				'proposal'      => $proposal,
			);
		}
	}
}
