<?php
/**
 * Canvas Studio tool: export a composite.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-nvoos-media-studio-tool-canvas-base.php';

if ( class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Base' ) && ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Export' ) ) {
	/**
	 * Composites the canvas and records provenance.
	 */
	class NV_oOS_Media_Studio_Tool_Canvas_Export extends NV_oOS_Media_Studio_Tool_Canvas_Base {

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'canvas_export';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Export Canvas', 'nvoos-media-studio' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Composite the visible raster layers of a Canvas Studio document into a PNG, store it in the Media Library, write IPTC 2025.1 AI disclosure, build the composite manifest, and sign the exact exported bytes when a C2PA signer is configured. Text layers that fail WCAG AA contrast block export unless an override reason is supplied.', 'nvoos-media-studio' );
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
					'document_id'     => array(
						'type'        => 'integer',
						'description' => __( 'Canvas document id.', 'nvoos-media-studio' ),
						'minimum'     => 1,
					),
					'title'           => array(
						'type'        => 'string',
						'description' => __( 'Optional export title.', 'nvoos-media-studio' ),
					),
					'override_brand'  => array(
						'type'        => 'boolean',
						'description' => __( 'Override WCAG contrast failures. Requires override_reason.', 'nvoos-media-studio' ),
						'default'     => false,
					),
					'override_reason' => array(
						'type'        => 'string',
						'description' => __( 'Reason recorded on the operation when contrast is overridden.', 'nvoos-media-studio' ),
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
			$loaded = $this->load_document( $arguments, $context );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			if ( ! current_user_can( 'upload_files' ) ) {
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'Exporting a canvas requires the upload_files capability.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

			$result = NV_oOS_Media_Studio_Canvas_Export::export(
				(int) $loaded['id'],
				$this->user_id( $context ),
				array(
					'override_brand'  => ! empty( $arguments['override_brand'] ),
					'override_reason' => isset( $arguments['override_reason'] ) ? sanitize_textarea_field( (string) $arguments['override_reason'] ) : '',
					'title'           => isset( $arguments['title'] ) ? sanitize_text_field( (string) $arguments['title'] ) : '',
				)
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			return array_merge( array( 'success' => true ), $result );
		}
	}
}
