<?php
/**
 * Canvas operation dispatcher.
 *
 * Maps recipes to Nano Banana 3 tools, runs short operations inline, and
 * hands long operations to the async queue.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Access' ) ) {
	require_once dirname( __DIR__ ) . '/class-nvoos-media-studio-access.php';
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Operations' ) ) {
	/**
	 * Dispatches canvas recipes and records results on the document graph.
	 */
	class NV_oOS_Media_Studio_Canvas_Operations {

		/**
		 * Cached backend map for the current request.
		 *
		 * @var array|null
		 */
		protected static $backends_cache = null;

		/**
		 * Available operation backends.
		 *
		 * Core AI Client backends handle single-output edits; the NV oOS tool
		 * classes take precedence when the base plugin is active.
		 *
		 * @return array Backend descriptors keyed by backend slug.
		 */
		public static function get_backends() {
			if ( null !== self::$backends_cache ) {
				return self::$backends_cache;
			}

			$backends = array();

			if ( class_exists( 'NV_oOS_Media_Studio_Core_AI_Provider' ) && NV_oOS_Media_Studio_Core_AI_Provider::is_available() ) {
				$handler = array( 'NV_oOS_Media_Studio_Core_AI_Provider', 'execute' );
				$single  = array( 'precise-edit', 'cutout', 'recolor' );

				if ( NV_oOS_Media_Studio_Core_AI_Provider::supports_mask_edit() ) {
					$single[] = 'remove-object';
				}

				foreach ( $single as $backend ) {
					$backends[ $backend ] = array(
						'handler' => $handler,
						'source'  => 'core-ai',
					);
				}
			}

			if ( class_exists( 'WP_MCP_AI_Tool_Registry' ) ) {
				$nv_oos = array(
					'precise-edit'  => 'WP_MCP_AI_Tool_Edit_Gemini_Image',
					'cutout'        => 'WP_MCP_AI_Tool_Edit_Gemini_Image',
					'recolor'       => 'WP_MCP_AI_Tool_Edit_Gemini_Image',
					'remove-object' => 'WP_MCP_AI_Tool_Edit_Gemini_Image',
					'decompose'     => 'WP_MCP_AI_Tool_Decompose_Image_Layers',
					'vectorize'     => 'WP_MCP_AI_Tool_Vectorize_Image_Layers',
					'upscale'       => 'WP_MCP_AI_Tool_Upscale_Image_Nano_Banana',
					'segment'       => 'WP_MCP_AI_Tool_Segment_Image_Objects',
					'depth'         => 'WP_MCP_AI_Tool_Generate_Depth_Map',
				);

				foreach ( $nv_oos as $backend => $class ) {
					$backends[ $backend ] = array(
						'class'  => $class,
						'source' => 'nv-oos',
					);
				}
			}

			/**
			 * Filter the canvas operation backends.
			 *
			 * Descriptors use either `handler` (callable) or `class` (tool class
			 * implementing execute()).
			 *
			 * @param array $backends Backend descriptors keyed by backend slug.
			 */
			self::$backends_cache = apply_filters( 'nvoos_media_studio_operation_backends', $backends );

			return self::$backends_cache;
		}

		/**
		 * Reset the backend cache (tests, late filters).
		 *
		 * @return void
		 */
		public static function reset_backends_cache() {
			self::$backends_cache = null;
		}

		/**
		 * Whether a recipe has an available backend.
		 *
		 * @param string $recipe Recipe id.
		 * @return bool
		 */
		public static function is_available( $recipe ) {
			$backend = NV_oOS_Media_Studio_Canvas_Recipes::backend_for( $recipe );

			if ( '' === $backend ) {
				return false;
			}

			$backends = self::get_backends();

			return isset( $backends[ $backend ] );
		}

		/**
		 * Estimate the cost of an operation.
		 *
		 * @param string $recipe Recipe.
		 * @param array  $args   Operation args.
		 * @return float|null
		 */
		public static function estimate( $recipe, array $args ) {
			return NV_oOS_Media_Studio_Canvas_Recipes::estimate( $recipe, $args );
		}

		/**
		 * Submit a graph node for execution.
		 *
		 * @param int    $document_id Document id.
		 * @param int    $user_id     Acting user.
		 * @param string $node_id     Graph node id.
		 * @return array|WP_Error
		 */
		public static function submit( $document_id, $user_id, $node_id ) {
			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $document_id, $user_id );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$index    = self::find_node_index( $document, $node_id );

			if ( $index < 0 ) {
				return new WP_Error( 'nvoos_canvas_op_not_found', __( 'Operation not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			$node   = $document['graph']['nodes'][ $index ];
			$recipe = isset( $node['type'] ) ? sanitize_key( (string) $node['type'] ) : '';
			$params = isset( $node['params'] ) && is_array( $node['params'] ) ? $node['params'] : array();

			if ( null === NV_oOS_Media_Studio_Canvas_Recipes::get( $recipe ) ) {
				return new WP_Error( 'nvoos_canvas_unknown_recipe', __( 'Unknown canvas recipe.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			if ( NV_oOS_Media_Studio_Canvas_Jobs::should_queue( $recipe, $params ) ) {
				$document['graph']['nodes'][ $index ]['status']    = 'queued';
				$document['graph']['nodes'][ $index ]['queued_at'] = gmdate( 'c' );

				NV_oOS_Media_Studio_Canvas_Document::save( $document_id, $document, $user_id, (string) $loaded['updated_at'] );

				if ( NV_oOS_Media_Studio_Canvas_Jobs::enqueue( $document_id, $user_id, $node_id ) ) {
					return $document['graph']['nodes'][ $index ];
				}

				// Queue unavailable: fall back to an inline run.
				$document['graph']['nodes'][ $index ]['status'] = 'pending';
				NV_oOS_Media_Studio_Canvas_Document::save( $document_id, $document, $user_id );
			}

			return self::run_node( $document_id, $user_id, $node_id );
		}

		/**
		 * Run one node by id.
		 *
		 * @param int    $document_id Document id.
		 * @param int    $user_id     Acting user.
		 * @param string $node_id     Graph node id.
		 * @return array|WP_Error
		 */
		public static function run_node( $document_id, $user_id, $node_id ) {
			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $document_id, $user_id );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$index    = self::find_node_index( $document, $node_id );

			if ( $index < 0 ) {
				return new WP_Error( 'nvoos_canvas_op_not_found', __( 'Operation not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			$node    = $document['graph']['nodes'][ $index ];
			$recipe  = isset( $node['type'] ) ? sanitize_key( (string) $node['type'] ) : '';
			$backend = NV_oOS_Media_Studio_Canvas_Recipes::backend_for( $recipe );

			$backends = self::get_backends();

			if ( '' === $backend || ! isset( $backends[ $backend ] ) ) {
				return new WP_Error(
					'nvoos_canvas_backend_unavailable',
					__( 'This operation needs an AI provider. Configure one under Settings → Connectors, or connect the NV oOS plugin for advanced recipes.', 'nvoos-media-studio' ),
					array( 'status' => 501 )
				);
			}

			$descriptor = $backends[ $backend ];

			$document['graph']['nodes'][ $index ]['status']     = 'running';
			$document['graph']['nodes'][ $index ]['started_at'] = gmdate( 'c' );
			NV_oOS_Media_Studio_Canvas_Document::save( $document_id, $document, $user_id, (string) $loaded['updated_at'] );

			$args = self::build_tool_args( $recipe, $node, $document, $user_id );

			if ( is_wp_error( $args ) ) {
				return self::fail_node( $document_id, $user_id, $node_id, $args );
			}

			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort for long model calls.
			}

			$context = array( 'user_id' => $user_id );

			if ( isset( $descriptor['handler'] ) && is_callable( $descriptor['handler'] ) ) {
				$result = call_user_func( $descriptor['handler'], $args, $context );
			} elseif ( isset( $descriptor['class'] ) && class_exists( $descriptor['class'] ) ) {
				$tool   = new $descriptor['class']();
				$result = $tool->execute( $args, $context );
			} else {
				return self::fail_node(
					$document_id,
					$user_id,
					$node_id,
					new WP_Error( 'nvoos_canvas_tool_missing', __( 'The required AI backend is not available.', 'nvoos-media-studio' ), array( 'status' => 501 ) )
				);
			}

			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $document_id, $user_id );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$index    = self::find_node_index( $document, $node_id );

			if ( $index < 0 ) {
				return new WP_Error( 'nvoos_canvas_op_not_found', __( 'Operation not found after execution.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			if ( is_wp_error( $result ) ) {
				return self::fail_node( $document_id, $user_id, $node_id, $result );
			}

			$document['graph']['nodes'][ $index ]['status']       = 'completed';
			$document['graph']['nodes'][ $index ]['result']       = $result;
			$document['graph']['nodes'][ $index ]['cost_usd']     = isset( $result['cost_usd'] ) ? (float) $result['cost_usd'] : self::estimate( $recipe, $args );
			$document['graph']['nodes'][ $index ]['completed_at'] = gmdate( 'c' );
			$document = self::add_result_layers( $document, $document['graph']['nodes'][ $index ], $result );

			NV_oOS_Media_Studio_Canvas_Document::save( $document_id, $document, $user_id, (string) $loaded['updated_at'] );

			return $document['graph']['nodes'][ $index ];
		}

		/**
		 * Mark a node failed and persist the error.
		 *
		 * @param int    $document_id Document id.
		 * @param int    $user_id     Acting user.
		 * @param string $node_id     Node id.
		 * @param mixed  $error       WP_Error.
		 * @return array|WP_Error
		 */
		protected static function fail_node( $document_id, $user_id, $node_id, $error ) {
			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $document_id, $user_id );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$index    = self::find_node_index( $document, $node_id );

			if ( $index >= 0 ) {
				$document['graph']['nodes'][ $index ]['status']       = 'failed';
				$document['graph']['nodes'][ $index ]['error']        = array(
					'code'    => $error instanceof WP_Error ? $error->get_error_code() : 'nvoos_canvas_operation_failed',
					'message' => $error instanceof WP_Error ? $error->get_error_message() : __( 'The operation failed.', 'nvoos-media-studio' ),
				);
				$document['graph']['nodes'][ $index ]['completed_at'] = gmdate( 'c' );

				NV_oOS_Media_Studio_Canvas_Document::save( $document_id, $document, $user_id, (string) $loaded['updated_at'] );
			}

			return $error;
		}

		/**
		 * Run a node by its graph index (legacy entry point).
		 *
		 * @param int $document_id Document id.
		 * @param int $user_id     Acting user.
		 * @param int $node_index  Node index.
		 * @return array|WP_Error
		 */
		public static function run( $document_id, $user_id, $node_index ) {
			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $document_id, $user_id );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$nodes = isset( $loaded['document']['graph']['nodes'] ) ? $loaded['document']['graph']['nodes'] : array();

			if ( ! isset( $nodes[ $node_index ]['id'] ) ) {
				return new WP_Error( 'nvoos_canvas_op_not_found', __( 'Operation not found.', 'nvoos-media-studio' ), array( 'status' => 404 ) );
			}

			return self::run_node( $document_id, $user_id, $nodes[ $node_index ]['id'] );
		}

		/**
		 * Build tool arguments for a node.
		 *
		 * @param string $recipe   Recipe id.
		 * @param array  $node     Node.
		 * @param array  $document Document.
		 * @param int    $user_id  Acting user (0 for a system context).
		 * @return array|WP_Error
		 */
		protected static function build_tool_args( $recipe, array $node, array $document, $user_id = 0 ) {
			$input        = isset( $node['input'] ) && is_array( $node['input'] ) ? $node['input'] : array();
			$params       = isset( $node['params'] ) && is_array( $node['params'] ) ? $node['params'] : array();
			$attachment   = isset( $input['attachment_id'] ) ? absint( $input['attachment_id'] ) : 0;
			$recipe_meta  = NV_oOS_Media_Studio_Canvas_Recipes::get( $recipe );
			$image_size   = isset( $params['image_size'] ) ? (string) $params['image_size'] : ( $recipe_meta ? $recipe_meta['default_size'] : '1K' );
			$thinking     = isset( $params['thinking_level'] ) ? (string) $params['thinking_level'] : 'medium';
			$aspect_ratio = isset( $params['aspect_ratio'] ) ? (string) $params['aspect_ratio'] : '';

			if ( ! $attachment && ! empty( $input['layer_id'] ) ) {
				$attachment = self::layer_attachment( $document, $input['layer_id'] );
			}

			if ( ! $attachment ) {
				return new WP_Error( 'nvoos_canvas_missing_attachment', __( 'The operation needs an attachment or a raster layer.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			// Object-level check: never send another author's media to a provider.
			$user_id = absint( $user_id );

			if ( $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $attachment, $user_id ) ) {
				return NV_oOS_Media_Studio_Access::attachment_forbidden( $attachment );
			}

			$valid = NV_oOS_Media_Studio_Canvas_Recipes::validate_params( $recipe, $params );

			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			$backend = NV_oOS_Media_Studio_Canvas_Recipes::backend_for( $recipe );

			switch ( $backend ) {
				case 'precise-edit':
				case 'cutout':
				case 'recolor':
				case 'remove-object':
					$args = array(
						'attachment_id'  => $attachment,
						'prompt'         => NV_oOS_Media_Studio_Canvas_Recipes::build_prompt( $recipe, $params ),
						'model'          => 'gemini-nano-banana-3',
						'image_size'     => self::size( $image_size, '1K' ),
						'thinking_level' => self::thinking( $thinking ),
					);

					if ( ! empty( $params['mask_attachment_id'] ) ) {
						$mask_id = absint( $params['mask_attachment_id'] );

						if ( $mask_id > 0 && $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $mask_id, $user_id ) ) {
							return NV_oOS_Media_Studio_Access::attachment_forbidden( $mask_id );
						}

						$args['mask_attachment_id'] = $mask_id;
					}

					if ( 'remove-object' === $recipe && empty( $args['mask_attachment_id'] ) ) {
						return new WP_Error( 'nvoos_canvas_mask_required', __( 'Remove-object needs a mask of the area to reconstruct.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
					}

					if ( '' !== $aspect_ratio ) {
						$args['aspect_ratio'] = $aspect_ratio;
					}

					if ( ! empty( $params['background'] ) ) {
						$args['background'] = sanitize_key( (string) $params['background'] );
					} elseif ( 'cutout' === $recipe || 'sticker' === $recipe ) {
						$args['background'] = 'transparent';
					}

					$reference_ids = array();

					foreach ( (array) ( isset( $document['references'] ) ? $document['references'] : array() ) as $reference ) {
						if ( ! empty( $reference['attachment_id'] ) && absint( $reference['attachment_id'] ) !== $attachment ) {
							$reference_id = absint( $reference['attachment_id'] );

							if ( $user_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $reference_id, $user_id ) ) {
								return NV_oOS_Media_Studio_Access::attachment_forbidden( $reference_id );
							}

							$reference_ids[] = $reference_id;
						}
					}

					if ( ! empty( $reference_ids ) ) {
						$args['reference_attachment_ids'] = array_values( array_unique( $reference_ids ) );
					}

					return $args;

				case 'decompose':
					return array(
						'attachment_id'  => $attachment,
						'layers'         => isset( $params['layers'] ) && is_array( $params['layers'] ) ? array_values( array_map( 'sanitize_text_field', $params['layers'] ) ) : array(),
						'image_size'     => self::size( $image_size, '2K' ),
						'thinking_level' => self::thinking( $thinking, 'high' ),
						'aspect_ratio'   => $aspect_ratio,
					);

				case 'vectorize':
					return array(
						'attachment_id'  => $attachment,
						'instructions'   => isset( $params['instructions'] ) ? sanitize_textarea_field( (string) $params['instructions'] ) : '',
						'image_size'     => self::size( $image_size, '2K' ),
						'thinking_level' => self::thinking( $thinking, 'medium' ),
						'aspect_ratio'   => $aspect_ratio,
					);

				case 'upscale':
					return array(
						'attachment_id'  => $attachment,
						'target'         => isset( $params['target'] ) ? strtoupper( sanitize_text_field( (string) $params['target'] ) ) : '4K',
						'print_width_mm' => isset( $params['print_width_mm'] ) ? (float) $params['print_width_mm'] : 300,
					);

				case 'segment':
					return array(
						'attachment_id'  => $attachment,
						'objects'        => isset( $params['objects'] ) && is_array( $params['objects'] ) ? array_values( array_map( 'sanitize_text_field', $params['objects'] ) ) : array(),
						'placement'      => isset( $params['placement'] ) ? sanitize_key( (string) $params['placement'] ) : 'canvas',
						'image_size'     => self::size( $image_size, '2K' ),
						'thinking_level' => self::thinking( $thinking, 'high' ),
					);

				case 'depth':
					return array(
						'attachment_id'  => $attachment,
						'kind'           => isset( $params['kind'] ) ? sanitize_key( (string) $params['kind'] ) : 'depth',
						'image_size'     => self::size( $image_size, '2K' ),
						'thinking_level' => self::thinking( $thinking, 'high' ),
					);
			}

			return new WP_Error( 'nvoos_canvas_unknown_recipe', __( 'Unknown canvas recipe.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		/**
		 * Add result attachments as layers.
		 *
		 * @param array $document Document.
		 * @param array $node     Node.
		 * @param array $result   Tool result.
		 * @return array
		 */
		protected static function add_result_layers( array $document, array $node, array $result ) {
			$candidates = array();

			if ( ! empty( $result['attachment_id'] ) ) {
				$candidates[] = array(
					'attachment_id' => absint( $result['attachment_id'] ),
					'name'          => isset( $result['title'] ) ? $result['title'] : __( 'Edit', 'nvoos-media-studio' ),
				);
			}

			if ( ! empty( $result['layers'] ) && is_array( $result['layers'] ) ) {
				foreach ( $result['layers'] as $layer ) {
					$candidates[] = $layer;
				}
			}

			if ( ! empty( $result['objects'] ) && is_array( $result['objects'] ) ) {
				foreach ( $result['objects'] as $object ) {
					$candidates[] = $object;
				}
			}

			if ( ! empty( $result['map_attachment_id'] ) ) {
				$candidates[] = array(
					'attachment_id' => absint( $result['map_attachment_id'] ),
					'name'          => __( 'Perception map', 'nvoos-media-studio' ),
				);
			}

			if ( ! empty( $result['svg_attachment_id'] ) ) {
				$candidates[] = array(
					'attachment_id' => absint( $result['svg_attachment_id'] ),
					'name'          => __( 'Editable SVG', 'nvoos-media-studio' ),
				);
			}

			if ( ! empty( $result['preview_attachment_id'] ) ) {
				$candidates[] = array(
					'attachment_id' => absint( $result['preview_attachment_id'] ),
					'name'          => __( 'SVG preview', 'nvoos-media-studio' ),
				);
			}

			foreach ( $candidates as $candidate ) {
				$attachment_id = isset( $candidate['attachment_id'] ) ? absint( $candidate['attachment_id'] ) : 0;

				if ( ! $attachment_id ) {
					continue;
				}

				$meta                 = wp_get_attachment_metadata( $attachment_id );
				$document['layers'][] = array(
					'id'         => 'lyr_' . wp_generate_uuid4(),
					'type'       => 'raster',
					'name'       => isset( $candidate['name'] ) ? sanitize_text_field( $candidate['name'] ) : __( 'Layer', 'nvoos-media-studio' ),
					'source'     => array(
						'attachment_id' => $attachment_id,
						'url'           => wp_get_attachment_url( $attachment_id ) ? wp_get_attachment_url( $attachment_id ) : '',
						'mime'          => get_post_mime_type( $attachment_id ),
						'width'         => isset( $meta['width'] ) ? (int) $meta['width'] : 0,
						'height'        => isset( $meta['height'] ) ? (int) $meta['height'] : 0,
					),
					'transform'  => array(
						'x'        => 0,
						'y'        => 0,
						'scale'    => 1,
						'rotation' => 0,
					),
					'opacity'    => 1,
					'blend'      => 'normal',
					'visible'    => true,
					'locked'     => false,
					'provenance' => array( 'operation_id' => isset( $node['id'] ) ? $node['id'] : '' ),
				);
			}

			return $document;
		}

		/**
		 * Resolve a layer's attachment id.
		 *
		 * @param array  $document Document.
		 * @param string $layer_id Layer id.
		 * @return int
		 */
		protected static function layer_attachment( array $document, $layer_id ) {
			foreach ( (array) $document['layers'] as $layer ) {
				if ( isset( $layer['id'] ) && $layer['id'] === $layer_id && isset( $layer['source']['attachment_id'] ) ) {
					return absint( $layer['source']['attachment_id'] );
				}
			}

			return 0;
		}

		/**
		 * Find a node index by id.
		 *
		 * @param array  $document Document.
		 * @param string $node_id  Node id.
		 * @return int
		 */
		protected static function find_node_index( array $document, $node_id ) {
			$nodes = isset( $document['graph']['nodes'] ) ? (array) $document['graph']['nodes'] : array();

			foreach ( $nodes as $index => $node ) {
				if ( isset( $node['id'] ) && (string) $node['id'] === (string) $node_id ) {
					return (int) $index;
				}
			}

			return -1;
		}

		/**
		 * Normalise an image size.
		 *
		 * @param string $value    Raw.
		 * @param string $fallback Fallback.
		 * @return string
		 */
		protected static function size( $value, $fallback ) {
			$value = strtoupper( sanitize_text_field( (string) $value ) );

			return in_array( $value, array( '1K', '2K', '4K', '8K' ), true ) ? $value : $fallback;
		}

		/**
		 * Normalise a thinking level.
		 *
		 * @param string $value    Raw.
		 * @param string $fallback Fallback.
		 * @return string
		 */
		protected static function thinking( $value, $fallback = 'medium' ) {
			$value = sanitize_key( (string) $value );

			return in_array( $value, array( 'minimal', 'medium', 'high' ), true ) ? $value : $fallback;
		}
	}
}
