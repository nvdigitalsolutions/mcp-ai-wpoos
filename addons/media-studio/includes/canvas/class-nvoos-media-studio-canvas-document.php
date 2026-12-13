<?php
/**
 * Canvas document storage and validation.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Document' ) ) {
	/**
	 * Stores `nvoos-canvas-doc/v1` JSON on a private custom post.
	 */
	class NV_oOS_Media_Studio_Canvas_Document {

		const POST_TYPE   = 'nvoos_canvas';
		const META_KEY    = '_nvoos_canvas_doc';
		const UPDATED_KEY = '_nvoos_canvas_updated_at';
		const SCHEMA      = 'nvoos-canvas-doc/v1';

		/**
		 * Whether Canvas Studio is enabled.
		 *
		 * The shortcode/block remain opt-in; this filter lets an operator hide the
		 * mode and its REST routes without removing the addon.
		 *
		 * @return bool
		 */
		public static function is_enabled() {
			/**
			 * Filter whether Canvas Studio is available.
			 *
			 * @param bool $enabled Default true.
			 */
			return (bool) apply_filters( 'nvoos_media_studio_canvas_enabled', true );
		}

		/**
		 * Register the private post type.
		 *
		 * @return void
		 */
		public static function register_post_type() {
			if ( ! self::is_enabled() ) {
				return;
			}

			register_post_type(
				self::POST_TYPE,
				array(
					'labels'          => array(
						'name'          => __( 'Canvas Documents', 'nvoos-media-studio' ),
						'singular_name' => __( 'Canvas Document', 'nvoos-media-studio' ),
					),
					'public'          => false,
					'show_ui'         => false,
					'show_in_rest'    => false,
					'supports'        => array( 'title', 'author', 'revisions' ),
					'capability_type' => 'post',
					'map_meta_cap'    => true,
				)
			);
		}

		/**
		 * Create a document.
		 *
		 * @param array $args    Title, width, height, background.
		 * @param int   $user_id Acting user.
		 * @return array|WP_Error
		 */
		public static function create( array $args, $user_id ) {
			$title = isset( $args['title'] ) ? sanitize_text_field( $args['title'] ) : '';

			if ( '' === $title ) {
				$title = __( 'Untitled canvas', 'nvoos-media-studio' );
			}

			$document = self::default_document( $title, $args );

			$post_id = wp_insert_post(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'private',
					'post_title'  => $title,
					'post_author' => absint( $user_id ),
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}

			$document['id'] = 'cnv_' . $post_id;
			$updated        = gmdate( 'c' );

			update_post_meta( $post_id, self::META_KEY, $document );
			update_post_meta( $post_id, self::UPDATED_KEY, $updated );

			return array(
				'id'         => (int) $post_id,
				'document'   => $document,
				'updated_at' => $updated,
			);
		}

		/**
		 * Load a document.
		 *
		 * @param int $document_id Document id.
		 * @param int $user_id     Acting user.
		 * @return array|WP_Error
		 */
		public static function get( $document_id, $user_id ) {
			$document_id = absint( $document_id );

			if ( ! $document_id || self::POST_TYPE !== get_post_type( $document_id ) ) {
				return new WP_Error( 'nvoos_canvas_not_found', __( 'Canvas document not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			if ( ! self::can_read( $document_id, $user_id ) ) {
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'You do not have permission to read this canvas.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

			$document = get_post_meta( $document_id, self::META_KEY, true );

			if ( ! is_array( $document ) || empty( $document['schema'] ) ) {
				$document       = self::default_document( get_the_title( $document_id ), array() );
				$document['id'] = 'cnv_' . $document_id;
			}

			$document = self::hydrate( $document, get_the_title( $document_id ) );

			return array(
				'id'         => $document_id,
				'title'      => get_the_title( $document_id ),
				'document'   => $document,
				'updated_at' => (string) get_post_meta( $document_id, self::UPDATED_KEY, true ),
				'revision'   => (int) get_post_meta( $document_id, '_nvoos_canvas_revision', true ),
			);
		}

		/**
		 * Save a document.
		 *
		 * @param int    $document_id Document id.
		 * @param array  $document    Document payload.
		 * @param int    $user_id     Acting user.
		 * @param string $expected    Expected updated-at value for conflict detection.
		 * @return array|WP_Error
		 */
		public static function save( $document_id, array $document, $user_id, $expected = '' ) {
			$document_id = absint( $document_id );

			if ( ! $document_id || self::POST_TYPE !== get_post_type( $document_id ) ) {
				return new WP_Error( 'nvoos_canvas_not_found', __( 'Canvas document not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			if ( ! self::can_write( $document_id, $user_id ) ) {
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'You do not have permission to save this canvas.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

			$current = (string) get_post_meta( $document_id, self::UPDATED_KEY, true );

			if ( '' !== $expected && '' !== $current && $expected !== $current ) {
				return new WP_Error( 'nvoos_canvas_conflict', __( 'This canvas was updated elsewhere. Reload before saving.', 'nvoos-media-studio' ), array( 'status' => 409 ) );
			}

			$valid = self::validate( $document );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			$document = self::hydrate( $document, isset( $document['title'] ) ? (string) $document['title'] : '' );

			$document['id'] = 'cnv_' . $document_id;
			$updated        = gmdate( 'c' );
			$revision       = (int) get_post_meta( $document_id, '_nvoos_canvas_revision', true ) + 1;

			update_post_meta( $document_id, self::META_KEY, $document );
			update_post_meta( $document_id, self::UPDATED_KEY, $updated );
			update_post_meta( $document_id, '_nvoos_canvas_revision', $revision );

			if ( ! empty( $document['title'] ) ) {
				wp_update_post(
					array(
						'ID'         => $document_id,
						'post_title' => sanitize_text_field( $document['title'] ),
					)
				);
			}

			return array(
				'id'         => $document_id,
				'document'   => $document,
				'updated_at' => $updated,
				'revision'   => $revision,
			);
		}

		/**
		 * Delete a document.
		 *
		 * @param int $document_id Document id.
		 * @param int $user_id     Acting user.
		 * @return true|WP_Error
		 */
		public static function delete( $document_id, $user_id ) {
			$document_id = absint( $document_id );

			if ( ! $document_id || self::POST_TYPE !== get_post_type( $document_id ) ) {
				return new WP_Error( 'nvoos_canvas_not_found', __( 'Canvas document not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			if ( ! self::can_write( $document_id, $user_id ) ) {
				return new WP_Error( 'nvoos_canvas_forbidden', __( 'You do not have permission to delete this canvas.', 'nvoos-media-studio' ), array( 'status' => 403 ) );
			}

			$deleted = wp_delete_post( $document_id, true );

			return $deleted ? true : new WP_Error( 'nvoos_canvas_delete_failed', __( 'The canvas could not be deleted.', 'nvoos-media-studio' ), array( 'status' => 500 ) );
		}

		/**
		 * List documents visible to a user.
		 *
		 * @param int $user_id Acting user.
		 * @return array
		 */
		public static function list_documents( $user_id ) {
			$user_id = absint( $user_id );

			// A validated credential sets the current user before this runs.
			// Without an acting user there is nothing to authorize, and
			// `author => 0` is ignored by WP_Query, which would list every
			// private canvas on the site.
			if ( ! $user_id ) {
				return array();
			}

			$args = array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'posts_per_page' => 50,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			);

			if ( ! user_can( $user_id, 'edit_others_posts' ) ) {
				$args['author'] = $user_id;
			}

			$rows = array();

			foreach ( get_posts( $args ) as $post ) {
				$document = get_post_meta( $post->ID, self::META_KEY, true );
				$rows[]   = array(
					'id'          => (int) $post->ID,
					'title'       => $post->post_title,
					'layer_count' => is_array( $document ) && isset( $document['layers'] ) ? count( $document['layers'] ) : 0,
					'updated_at'  => (string) get_post_meta( $post->ID, self::UPDATED_KEY, true ),
				);
			}

			return $rows;
		}

		/**
		 * Validate a document payload.
		 *
		 * @param array $document Document.
		 * @return true|WP_Error
		 */
		public static function validate( array $document ) {
			if ( ! isset( $document['schema'] ) || self::SCHEMA !== $document['schema'] ) {
				return new WP_Error( 'nvoos_canvas_invalid_schema', __( 'The document schema must be nvoos-canvas-doc/v1.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$canvas = isset( $document['canvas'] ) && is_array( $document['canvas'] ) ? $document['canvas'] : array();
			$width  = isset( $canvas['width'] ) ? absint( $canvas['width'] ) : 0;
			$height = isset( $canvas['height'] ) ? absint( $canvas['height'] ) : 0;

			if ( $width < 64 || $height < 64 || $width > 8192 || $height > 8192 ) {
				return new WP_Error( 'nvoos_canvas_invalid_canvas', __( 'Canvas dimensions must be between 64 and 8192 px.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$layers = isset( $document['layers'] ) && is_array( $document['layers'] ) ? $document['layers'] : array();

			if ( count( $layers ) > 60 ) {
				return new WP_Error( 'nvoos_canvas_too_many_layers', __( 'A canvas may contain at most 60 layers.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			foreach ( $layers as $layer ) {
				$valid = self::validate_layer( $layer );

				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
			}

			$references = isset( $document['references'] ) && is_array( $document['references'] ) ? $document['references'] : array();

			if ( count( $references ) > 14 ) {
				return new WP_Error( 'nvoos_canvas_too_many_references', __( 'A canvas may reference at most 14 images.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			foreach ( $references as $reference ) {
				$attachment_id = is_array( $reference ) && isset( $reference['attachment_id'] ) ? absint( $reference['attachment_id'] ) : 0;

				if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
					return new WP_Error( 'nvoos_canvas_invalid_reference', __( 'Every reference needs a valid attachment_id.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}
			}

			$graph = isset( $document['graph'] ) && is_array( $document['graph'] ) ? $document['graph'] : array();
			$nodes = isset( $graph['nodes'] ) && is_array( $graph['nodes'] ) ? $graph['nodes'] : array();

			if ( count( $nodes ) > 200 ) {
				return new WP_Error( 'nvoos_canvas_too_many_operations', __( 'A canvas may contain at most 200 operations.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) || empty( $node['id'] ) || empty( $node['type'] ) ) {
					return new WP_Error( 'nvoos_canvas_invalid_operation', __( 'Every operation needs an id and a type.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}
			}

			return true;
		}

		/**
		 * Validate one layer.
		 *
		 * @param mixed $layer Layer.
		 * @return true|WP_Error
		 */
		protected static function validate_layer( $layer ) {
			if ( ! is_array( $layer ) || empty( $layer['id'] ) ) {
				return new WP_Error( 'nvoos_canvas_invalid_layer', __( 'Every layer needs an id.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$type = isset( $layer['type'] ) ? $layer['type'] : '';

			if ( ! in_array( $type, array( 'raster', 'text', 'group' ), true ) ) {
				return new WP_Error( 'nvoos_canvas_invalid_layer', __( 'Layer type must be raster, text, or group.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			if ( 'raster' === $type ) {
				$source = isset( $layer['source'] ) && is_array( $layer['source'] ) ? $layer['source'] : array();
				$id     = isset( $source['attachment_id'] ) ? absint( $source['attachment_id'] ) : 0;

				if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
					return new WP_Error( 'nvoos_canvas_invalid_layer', __( 'A raster layer needs a valid attachment_id.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}

				if ( ! empty( $source['src'] ) ) {
					return new WP_Error( 'nvoos_canvas_external_src', __( 'Layers must reference attachments, not external URLs.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}
			}

			if ( 'text' === $type ) {
				$text = isset( $layer['text'] ) && is_array( $layer['text'] ) ? $layer['text'] : array();
				$body = isset( $text['content'] ) ? (string) $text['content'] : '';

				if ( strlen( $body ) > 5000 ) {
					return new WP_Error( 'nvoos_canvas_text_too_long', __( 'A text layer may contain at most 5000 characters.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}

				if ( isset( $text['color'] ) && '' !== (string) $text['color'] && ! preg_match( '/^#[0-9a-fA-F]{3,8}$/', (string) $text['color'] ) ) {
					return new WP_Error( 'nvoos_canvas_invalid_color', __( 'Text colours must be hex values.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}

				if ( isset( $text['background'] ) && '' !== (string) $text['background'] && ! preg_match( '/^#[0-9a-fA-F]{3,8}$/', (string) $text['background'] ) ) {
					return new WP_Error( 'nvoos_canvas_invalid_color', __( 'Text backgrounds must be hex values.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
				}
			}

			if ( isset( $layer['opacity'] ) && ( (float) $layer['opacity'] < 0 || (float) $layer['opacity'] > 1 ) ) {
				return new WP_Error( 'nvoos_canvas_invalid_opacity', __( 'Layer opacity must be between 0 and 1.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			return true;
		}

		/**
		 * Default document.
		 *
		 * @param string $title Title.
		 * @param array  $args  Optional width/height/background.
		 * @return array
		 */
		public static function default_document( $title, array $args = array() ) {
			$width  = isset( $args['width'] ) ? max( 64, min( 8192, absint( $args['width'] ) ) ) : 2048;
			$height = isset( $args['height'] ) ? max( 64, min( 8192, absint( $args['height'] ) ) ) : 2048;
			$bg     = isset( $args['background'] ) ? sanitize_text_field( $args['background'] ) : 'transparent';

			return array(
				'schema'     => self::SCHEMA,
				'id'         => '',
				'title'      => $title,
				'canvas'     => array(
					'width'      => $width,
					'height'     => $height,
					'background' => in_array( $bg, array( 'transparent', 'opaque' ), true ) ? $bg : 'transparent',
				),
				'brand'      => array(
					'kit_id'  => 0,
					'palette' => array(),
					'fonts'   => array(),
				),
				'references' => array(),
				'layers'     => array(),
				'graph'      => array(
					'nodes'   => array(),
					'edges'   => array(),
					'masters' => array(),
				),
				'provenance' => array(
					'composite_manifest' => null,
					'brand_audit'        => null,
					'synthid'            => 'provider-applied',
					'last_signed_export' => null,
				),
			);
		}

		/**
		 * Fill in keys added after a document was first saved.
		 *
		 * @param array  $document Document.
		 * @param string $title    Fallback title.
		 * @return array
		 */
		public static function hydrate( array $document, $title = '' ) {
			if ( ! isset( $document['references'] ) || ! is_array( $document['references'] ) ) {
				$document['references'] = array();
			}

			if ( ! isset( $document['graph'] ) || ! is_array( $document['graph'] ) ) {
				$document['graph'] = array();
			}

			if ( ! isset( $document['graph']['nodes'] ) || ! is_array( $document['graph']['nodes'] ) ) {
				$document['graph']['nodes'] = array();
			}

			if ( ! isset( $document['graph']['edges'] ) || ! is_array( $document['graph']['edges'] ) ) {
				$document['graph']['edges'] = array();
			}

			if ( ! isset( $document['graph']['masters'] ) || ! is_array( $document['graph']['masters'] ) ) {
				$document['graph']['masters'] = array();
			}

			if ( ! isset( $document['provenance'] ) || ! is_array( $document['provenance'] ) ) {
				$document['provenance'] = array();
			}

			if ( ! array_key_exists( 'brand_audit', $document['provenance'] ) ) {
				$document['provenance']['brand_audit'] = null;
			}

			if ( ! array_key_exists( 'composite_manifest', $document['provenance'] ) ) {
				$document['provenance']['composite_manifest'] = null;
			}

			if ( ! array_key_exists( 'last_signed_export', $document['provenance'] ) ) {
				$document['provenance']['last_signed_export'] = null;
			}

			if ( ! isset( $document['provenance']['synthid'] ) ) {
				$document['provenance']['synthid'] = 'provider-applied';
			}

			if ( ! isset( $document['brand'] ) || ! is_array( $document['brand'] ) ) {
				$document['brand'] = array(
					'kit_id'  => 0,
					'palette' => array(),
					'fonts'   => array(),
				);
			}

			if ( '' === ( isset( $document['title'] ) ? (string) $document['title'] : '' ) && '' !== $title ) {
				$document['title'] = $title;
			}

			return $document;
		}

		/**
		 * Whether a user can read a document.
		 *
		 * @param int $document_id Document id.
		 * @param int $user_id     Acting user.
		 * @return bool
		 */
		public static function can_read( $document_id, $user_id ) {
			if ( $user_id && (int) get_post_field( 'post_author', $document_id ) === (int) $user_id ) {
				return true;
			}

			return $user_id && user_can( $user_id, 'edit_others_posts' );
		}

		/**
		 * Whether a user can write a document.
		 *
		 * @param int $document_id Document id.
		 * @param int $user_id     Acting user.
		 * @return bool
		 */
		public static function can_write( $document_id, $user_id ) {
			return self::can_read( $document_id, $user_id ) && $user_id && user_can( $user_id, 'upload_files' );
		}
	}
}
