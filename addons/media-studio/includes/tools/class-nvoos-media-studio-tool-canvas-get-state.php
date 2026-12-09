<?php
/**
 * Canvas Studio tool: read state.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-nvoos-media-studio-tool-canvas-base.php';

if ( class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Base' ) && ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Get_State' ) ) {
	/**
	 * Reads a canvas document, its operation graph, and provenance summary.
	 */
	class NV_oOS_Media_Studio_Tool_Canvas_Get_State extends NV_oOS_Media_Studio_Tool_Canvas_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'canvas_get_state';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Get Canvas State', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Read a Canvas Studio document: canvas dimensions, layers, the edit graph, masters, provenance, and the Brand Lock contrast audit. Use this before proposing an edit so layer ids, lock state, and the latest master are known. Read-only.', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'document_id' => array(
						'type'        => 'integer',
						'description' => __( 'Canvas document id (the nvoos_canvas post id).', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
				),
				'required'             => array( 'document_id' ),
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
			$document_id = isset( $arguments['document_id'] ) ? absint( $arguments['document_id'] ) : 0;
			$loaded      = $this->load_document( $arguments, $context );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$layers   = array();

			foreach ( (array) ( $document['layers'] ?? array() ) as $layer ) {
				$layers[] = array(
					'id'            => $layer['id'] ?? '',
					'name'          => $layer['name'] ?? '',
					'type'          => $layer['type'] ?? '',
					'visible'       => ! empty( $layer['visible'] ),
					'locked'        => ! empty( $layer['locked'] ),
					'attachment_id' => isset( $layer['source']['attachment_id'] ) ? absint( $layer['source']['attachment_id'] ) : 0,
				);
			}

			$operations = array();

			foreach ( (array) ( $document['graph']['nodes'] ?? array() ) as $node ) {
				$operations[] = array(
					'id'           => $node['id'] ?? '',
					'type'         => $node['type'] ?? '',
					'status'       => $node['status'] ?? '',
					'cost_usd'     => isset( $node['cost_usd'] ) ? (float) $node['cost_usd'] : null,
					'estimate_usd' => isset( $node['estimate_usd'] ) ? (float) $node['estimate_usd'] : null,
					'created_at'   => $node['created_at'] ?? '',
				);
			}

			return array(
				'success'    => true,
				'document'   => $document,
				'summary'    => array(
					'id'          => $document_id,
					'title'       => $document['title'] ?? '',
					'width'       => absint( $document['canvas']['width'] ?? 0 ),
					'height'      => absint( $document['canvas']['height'] ?? 0 ),
					'layer_count' => count( $layers ),
					'op_count'    => count( $operations ),
				),
				'layers'     => $layers,
				'operations' => $operations,
				'masters'    => $document['graph']['masters'] ?? array(),
				'provenance' => $document['provenance'] ?? array(),
				'brand'      => NV_oOS_Media_Studio_Canvas_Brand::audit_document( $document ),
				'revision'   => isset( $loaded['revision'] ) ? (int) $loaded['revision'] : 0,
			);
		}
	}
}
