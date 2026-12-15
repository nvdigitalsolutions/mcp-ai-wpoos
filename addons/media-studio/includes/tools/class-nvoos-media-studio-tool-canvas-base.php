<?php
/**
 * Shared base for Canvas Studio agent tools.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Access' ) ) {
	require_once dirname( __DIR__ ) . '/class-nvoos-media-studio-access.php';
}

if ( ! interface_exists( 'WP_MCP_AI_Tool_Interface' ) ) {
	return;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Base' ) ) {
	/**
	 * Canvas tool base: document access and argument helpers.
	 */
	abstract class NV_oOS_Media_Studio_Tool_Canvas_Base implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface {

		/**
		 * Required capability for read-only canvas inspection.
		 *
		 * @return string
		 */
		public function get_required_capability() {
			return 'edit_posts';
		}

		/**
		 * Capability flags.
		 *
		 * @return array
		 */
		public function get_capability_flags() {
			return array( 'pro', 'read-only', 'requires-capability' );
		}

		/**
		 * Acting user id.
		 *
		 * @param array $context Execution context.
		 * @return int
		 */
		protected function user_id( array $context ) {
			return isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		}

		/**
		 * Load a document for the acting user.
		 *
		 * @param array $arguments Tool arguments.
		 * @param array $context   Execution context.
		 * @return array|WP_Error
		 */
		protected function load_document( array $arguments, array $context ) {
			$document_id = isset( $arguments['document_id'] ) ? absint( $arguments['document_id'] ) : 0;

			if ( ! $document_id ) {
				return new WP_Error( 'nvoos_canvas_missing_document', __( 'A document_id is required.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			return NV_oOS_Media_Studio_Canvas_Document::get( $document_id, $this->user_id( $context ) );
		}

		/**
		 * Find a layer by id.
		 *
		 * @param array  $document Document.
		 * @param string $layer_id Layer id.
		 * @return array|null
		 */
		protected function find_layer( array $document, $layer_id ) {
			foreach ( (array) ( isset( $document['layers'] ) ? $document['layers'] : array() ) as $layer ) {
				if ( isset( $layer['id'] ) && (string) $layer['id'] === (string) $layer_id ) {
					return $layer;
				}
			}

			return null;
		}

		/**
		 * Resolve the raster attachment for a layer or explicit id.
		 *
		 * @param array  $document      Document.
		 * @param string $layer_id      Optional layer id.
		 * @param int    $attachment_id Optional attachment id.
		 * @param int    $user_id       Acting user (0 for a system context).
		 * @return int|WP_Error
		 */
		protected function resolve_attachment( array $document, $layer_id = '', $attachment_id = 0, $user_id = 0 ) {
			$attachment_id = absint( $attachment_id );
			$user_id       = absint( $user_id );

			if ( $attachment_id ) {
				if ( $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $attachment_id, $user_id ) ) {
					return NV_oOS_Media_Studio_Access::attachment_forbidden( $attachment_id );
				}

				return $attachment_id;
			}

			if ( '' !== (string) $layer_id ) {
				$layer = $this->find_layer( $document, $layer_id );

				if ( null === $layer ) {
					return new WP_Error( 'nvoos_canvas_layer_not_found', __( 'Layer not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
				}

				if ( ! empty( $layer['locked'] ) ) {
					return new WP_Error( 'nvoos_canvas_layer_locked', __( 'The layer is locked. Unlock it in the canvas before editing.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
				}

				if ( isset( $layer['source']['attachment_id'] ) ) {
					$resolved = absint( $layer['source']['attachment_id'] );

					if ( $resolved > 0 && $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $resolved, $user_id ) ) {
						return NV_oOS_Media_Studio_Access::attachment_forbidden( $resolved );
					}

					return $resolved;
				}
			}

			return new WP_Error( 'nvoos_canvas_missing_attachment', __( 'Select a raster layer or pass an attachment_id.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		/**
		 * Sanitise a nested parameter map without accepting objects.
		 *
		 * @param mixed $value Raw value.
		 * @return mixed
		 */
		protected function sanitize_value( $value ) {
			if ( is_array( $value ) ) {
				$clean = array();

				foreach ( $value as $key => $item ) {
					$clean[ sanitize_key( (string) $key ) ] = $this->sanitize_value( $item );
				}

				return $clean;
			}

			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				return $value;
			}

			if ( is_string( $value ) ) {
				return sanitize_textarea_field( $value );
			}

			return '';
		}
	}
}
