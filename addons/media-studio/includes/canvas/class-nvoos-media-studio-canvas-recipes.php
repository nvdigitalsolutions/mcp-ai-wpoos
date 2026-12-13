<?php
/**
 * Canvas recipe registry.
 *
 * The TS registry in `src/canvas/recipes.ts` and this PHP mirror describe the
 * same recipes so the SPA, the assistant, and the REST layer agree on ids,
 * backends, prompt rules, and cost estimates.
 *
 * @package NV_oOS_Media_Studio
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Recipes' ) ) {
	/**
	 * Shared canvas recipe definitions.
	 */
	class NV_oOS_Media_Studio_Canvas_Recipes {

		/**
		 * Resolution prices in USD.
		 *
		 * @var array
		 */
		const COSTS = array(
			'1K' => 0.0336,
			'2K' => 0.0504,
			'4K' => 0.113,
			'8K' => 0.3402,
		);

		/**
		 * Recipe metadata.
		 *
		 * `backend` maps to the operation dispatcher; `long_running` routes the
		 * operation through the async queue; `required` lists the fields the
		 * server insists on before dispatching.
		 *
		 * @var array
		 */
		const RECIPES = array(
			'precise-edit'     => array(
				'label'        => 'Precise edit',
				'backend'      => 'precise-edit',
				'default'      => '1K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'cutout'           => array(
				'label'        => 'Cut-out',
				'backend'      => 'cutout',
				'default'      => '1K',
				'required'     => array(),
				'long_running' => false,
			),
			'recolor'          => array(
				'label'        => 'Recolour',
				'backend'      => 'recolor',
				'default'      => '1K',
				'required'     => array( 'hex' ),
				'long_running' => false,
			),
			'remove-object'    => array(
				'label'        => 'Remove object',
				'backend'      => 'remove-object',
				'default'      => '1K',
				'required'     => array( 'object' ),
				'long_running' => false,
			),
			'decompose'        => array(
				'label'        => 'Decompose layers',
				'backend'      => 'decompose',
				'default'      => '2K',
				'required'     => array( 'layers' ),
				'long_running' => true,
			),
			'vectorize'        => array(
				'label'        => 'Layered SVG',
				'backend'      => 'vectorize',
				'default'      => '2K',
				'required'     => array(),
				'long_running' => true,
			),
			'upscale'          => array(
				'label'        => 'Upscale master',
				'backend'      => 'upscale',
				'default'      => '4K',
				'required'     => array(),
				'long_running' => true,
			),
			'segment'          => array(
				'label'        => 'Segment objects',
				'backend'      => 'segment',
				'default'      => '2K',
				'required'     => array( 'objects' ),
				'long_running' => true,
			),
			'depth'            => array(
				'label'        => 'Depth / normals',
				'backend'      => 'depth',
				'default'      => '2K',
				'required'     => array(),
				'long_running' => true,
			),
			'quality-upscale'  => array(
				'label'        => 'Improved visual quality',
				'backend'      => 'upscale',
				'default'      => '4K',
				'required'     => array(),
				'long_running' => true,
			),
			'svg-layering'     => array(
				'label'        => 'Live text (SVG)',
				'backend'      => 'vectorize',
				'default'      => '2K',
				'required'     => array(),
				'long_running' => true,
			),
			'relight'          => array(
				'label'        => 'Adaptive lighting',
				'backend'      => 'precise-edit',
				'default'      => '1K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'scene-effects'    => array(
				'label'        => 'Reflections & refraction',
				'backend'      => 'precise-edit',
				'default'      => '1K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'wrap-label'       => array(
				'label'        => 'Wrapping graphics',
				'backend'      => 'precise-edit',
				'default'      => '1K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'shadow'           => array(
				'label'        => 'Adaptive shadows',
				'backend'      => 'precise-edit',
				'default'      => '1K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'consistency'      => array(
				'label'        => 'Subject consistency',
				'backend'      => 'precise-edit',
				'default'      => '1K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'text-render'      => array(
				'label'        => 'Text rendering',
				'backend'      => 'precise-edit',
				'default'      => '2K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'localize'         => array(
				'label'        => 'Translate & localise',
				'backend'      => 'precise-edit',
				'default'      => '2K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'arch-preview'     => array(
				'label'        => 'Architectural preview',
				'backend'      => 'precise-edit',
				'default'      => '2K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
			'game-kit'         => array(
				'label'        => 'Game kit',
				'backend'      => 'decompose',
				'default'      => '2K',
				'required'     => array( 'layers' ),
				'long_running' => true,
			),
			'map-to-3d'        => array(
				'label'        => 'Painted map to 3D',
				'backend'      => 'decompose',
				'default'      => '2K',
				'required'     => array( 'layers' ),
				'long_running' => true,
			),
			'sticker'          => array(
				'label'        => 'Custom sticker',
				'backend'      => 'cutout',
				'default'      => '1K',
				'required'     => array(),
				'long_running' => false,
			),
			'sketch-to-render' => array(
				'label'        => 'Sketch to render',
				'backend'      => 'precise-edit',
				'default'      => '2K',
				'required'     => array( 'change' ),
				'long_running' => false,
			),
		);

		/**
		 * All recipes with translated labels.
		 *
		 * @return array
		 */
		public static function all() {
			$rows = array();

			foreach ( self::RECIPES as $id => $recipe ) {
				$rows[ $id ] = self::get( $id );
			}

			return $rows;
		}

		/**
		 * Translated recipe labels.
		 *
		 * Kept as literal gettext calls (never `__()` on a variable) so the
		 * translation parser can see every string.
		 *
		 * @return array<string,string>
		 */
		protected static function labels() {
			return array(
				'precise-edit'     => __( 'Precise edit', 'nvoos-media-studio' ),
				'cutout'           => __( 'Cut-out', 'nvoos-media-studio' ),
				'recolor'          => __( 'Recolour', 'nvoos-media-studio' ),
				'remove-object'    => __( 'Remove object', 'nvoos-media-studio' ),
				'decompose'        => __( 'Decompose layers', 'nvoos-media-studio' ),
				'vectorize'        => __( 'Layered SVG', 'nvoos-media-studio' ),
				'upscale'          => __( 'Upscale master', 'nvoos-media-studio' ),
				'segment'          => __( 'Segment objects', 'nvoos-media-studio' ),
				'depth'            => __( 'Depth / normals', 'nvoos-media-studio' ),
				'quality-upscale'  => __( 'Improved visual quality', 'nvoos-media-studio' ),
				'svg-layering'     => __( 'Live text (SVG)', 'nvoos-media-studio' ),
				'relight'          => __( 'Adaptive lighting', 'nvoos-media-studio' ),
				'scene-effects'    => __( 'Reflections & refraction', 'nvoos-media-studio' ),
				'wrap-label'       => __( 'Wrapping graphics', 'nvoos-media-studio' ),
				'shadow'           => __( 'Adaptive shadows', 'nvoos-media-studio' ),
				'consistency'      => __( 'Subject consistency', 'nvoos-media-studio' ),
				'text-render'      => __( 'Text rendering', 'nvoos-media-studio' ),
				'localize'         => __( 'Translate & localise', 'nvoos-media-studio' ),
				'arch-preview'     => __( 'Architectural preview', 'nvoos-media-studio' ),
				'game-kit'         => __( 'Game kit', 'nvoos-media-studio' ),
				'map-to-3d'        => __( 'Painted map to 3D', 'nvoos-media-studio' ),
				'sticker'          => __( 'Custom sticker', 'nvoos-media-studio' ),
				'sketch-to-render' => __( 'Sketch to render', 'nvoos-media-studio' ),
			);
		}

		/**
		 * One recipe.
		 *
		 * @param string $id Recipe id.
		 * @return array|null
		 */
		public static function get( $id ) {
			$id = sanitize_key( (string) $id );

			if ( ! isset( self::RECIPES[ $id ] ) ) {
				return null;
			}

			$recipe = self::RECIPES[ $id ];
			$labels = self::labels();

			return array(
				'id'           => $id,
				'label'        => isset( $labels[ $id ] ) ? $labels[ $id ] : $recipe['label'],
				'backend'      => $recipe['backend'],
				'default_size' => $recipe['default'],
				'required'     => $recipe['required'],
				'long_running' => (bool) $recipe['long_running'],
				'has_backend'  => (bool) self::backend_for( $id ),
			);
		}

		/**
		 * The operation backend for a recipe.
		 *
		 * @param string $id Recipe id.
		 * @return string
		 */
		public static function backend_for( $id ) {
			$id = sanitize_key( (string) $id );

			return isset( self::RECIPES[ $id ] ) ? self::RECIPES[ $id ]['backend'] : '';
		}

		/**
		 * Whether a recipe should be queued.
		 *
		 * Long model calls and 4K/8K work go through Action Scheduler (or the
		 * single-event cron fallback) so the request does not hold a PHP worker.
		 *
		 * @param string $id     Recipe id.
		 * @param array  $params Recipe parameters.
		 * @return bool
		 */
		public static function is_long_running( $id, array $params = array() ) {
			$recipe = self::get( $id );

			if ( null === $recipe ) {
				return false;
			}

			if ( $recipe['long_running'] ) {
				return true;
			}

			$size   = isset( $params['image_size'] ) ? strtoupper( sanitize_text_field( (string) $params['image_size'] ) ) : '';
			$target = isset( $params['target'] ) ? strtoupper( sanitize_text_field( (string) $params['target'] ) ) : '';

			return in_array( $size, array( '4K', '8K' ), true ) || in_array( $target, array( '4K', '8K' ), true );
		}

		/**
		 * Estimate an operation's cost.
		 *
		 * @param string $id     Recipe id.
		 * @param array  $params Recipe parameters.
		 * @return float|null
		 */
		public static function estimate( $id, array $params = array() ) {
			$recipe = self::get( $id );

			if ( null === $recipe ) {
				return null;
			}

			$size = isset( $params['target'] ) ? $params['target'] : ( isset( $params['image_size'] ) ? $params['image_size'] : $recipe['default_size'] );
			$size = strtoupper( sanitize_text_field( (string) $size ) );

			return isset( self::COSTS[ $size ] ) ? self::COSTS[ $size ] : null;
		}

		/**
		 * Validate the required fields for a recipe.
		 *
		 * @param string $id     Recipe id.
		 * @param array  $params Recipe parameters.
		 * @return true|WP_Error
		 */
		public static function validate_params( $id, array $params ) {
			$recipe = self::get( $id );

			if ( null === $recipe ) {
				return new WP_Error( 'nvoos_canvas_unknown_recipe', __( 'Unknown canvas recipe.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			foreach ( $recipe['required'] as $field ) {
				$value = isset( $params[ $field ] ) ? $params[ $field ] : null;

				if ( is_array( $value ) ) {
					$value = array_values( array_filter( array_map( 'sanitize_text_field', $value ) ) );
				} elseif ( is_string( $value ) ) {
					$value = trim( sanitize_textarea_field( $value ) );
				}

				if ( null === $value || '' === $value || array() === $value ) {
					return new WP_Error(
						'nvoos_canvas_missing_parameter',
						sprintf(
							/* translators: %s: field name */
							__( 'The "%s" field is required for this recipe.', 'nvoos-media-studio' ),
							$field
						),
						array( 'status' => 400 )
					);
				}
			}

			return true;
		}

		/**
		 * Build the prompt for a recipe.
		 *
		 * Every prompt carries a keep clause and asks for one change. Dense
		 * text, layers, and packaging use an explicit legibility sentence.
		 *
		 * @param string $id     Recipe id.
		 * @param array  $params Recipe parameters.
		 * @return string
		 */
		public static function build_prompt( $id, array $params ) {
			$id     = sanitize_key( (string) $id );
			$change = isset( $params['change'] ) ? sanitize_textarea_field( (string) $params['change'] ) : '';
			$keep   = isset( $params['keep'] ) ? sanitize_text_field( (string) $params['keep'] ) : 'everything else unchanged';

			if ( '' === $keep ) {
				$keep = 'everything else unchanged';
			}

			switch ( $id ) {
				case 'cutout':
				case 'sticker':
					$subject = isset( $params['subject'] ) ? sanitize_text_field( (string) $params['subject'] ) : 'the main subject';
					$shadow  = isset( $params['shadow'] ) ? sanitize_text_field( (string) $params['shadow'] ) : 'no cast shadow';

					if ( 'sticker' === $id ) {
						return sprintf( 'Create a die-cut sticker of %1$s with a clean silhouette and transparent background, %2$s.', $subject, $shadow ) . ' Keep the subject design and colours unchanged.';
					}

					return sprintf( 'Extract %1$s onto a transparent background, crisp edges, %2$s.', $subject, $shadow ) . ' Keep the subject silhouette and details unchanged.';

				case 'recolor':
					$target = isset( $params['target'] ) ? sanitize_text_field( (string) $params['target'] ) : 'the target';
					$hex    = isset( $params['hex'] ) ? sanitize_hex_color( (string) $params['hex'] ) : '#000000';

					return sprintf( 'Recolor %1$s to %2$s. Keep everything else identical.', $target, $hex ? $hex : '#000000' );

				case 'remove-object':
					$object = isset( $params['object'] ) ? sanitize_text_field( (string) $params['object'] ) : 'the object';

					return sprintf( 'Remove %s and reconstruct the background. Keep everything else identical.', $object );

				case 'decompose':
				case 'game-kit':
				case 'map-to-3d':
					$layers = isset( $params['layers'] ) && is_array( $params['layers'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $params['layers'] ) ) ) : array();

					if ( 'map-to-3d' === $id ) {
						return sprintf(
							'Decompose this painted map into %1$d full-canvas registered depth-ordered layers: %2$s. Keep exact positions and size. Reconstruct hidden areas behind each layer.',
							count( $layers ) + 1,
							implode( ', ', $layers )
						);
					}

					if ( 'game-kit' === $id ) {
						return sprintf(
							'Decompose this key art into %1$d full-canvas registered parallax layers: %2$s. Keep exact positions and size. Restore hidden parts.',
							count( $layers ) + 1,
							implode( ', ', $layers )
						);
					}

					return sprintf(
						'Decompose into %1$d full-canvas registered layers: %2$s. Keep exact positions and size. Restore hidden parts.',
						count( $layers ) + 1,
						implode( ', ', $layers )
					);

				case 'segment':
					$objects = isset( $params['objects'] ) && is_array( $params['objects'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $params['objects'] ) ) ) : array();

					return sprintf(
						'Extract %1$d separate full-canvas transparent cut-outs, one per object in order: %2$s. Keep each object silhouette exact.',
						count( $objects ),
						implode( ', ', $objects )
					);

				case 'vectorize':
				case 'svg-layering':
					$instructions = isset( $params['instructions'] ) ? sanitize_textarea_field( (string) $params['instructions'] ) : '';

					return trim( 'Create a single self-contained layered SVG with live vector <text> elements and a PNG preview. Named layers, no external references. ' . $instructions );

				case 'depth':
					$kind = isset( $params['kind'] ) ? sanitize_key( (string) $params['kind'] ) : 'depth';
					$kind = in_array( $kind, array( 'depth', 'normals', 'instances' ), true ) ? $kind : 'depth';

					return sprintf( 'Produce a pixel-aligned %s map of the image, aligned 1:1 with the source. Keep the geometry and framing unchanged.', $kind );

				case 'text-render':
					return sprintf( 'Render the requested text crisply and legibly: %1$s. Keep %2$s. Change nothing else. Quote every string exactly as written.', $change, $keep );

				case 'localize':
					return sprintf( 'Translate the on-image copy while preserving the layout and typography: %1$s. Keep %2$s. Change nothing else.', $change, $keep );

				case 'upscale':
				case 'quality-upscale':
					$target = isset( $params['target'] ) ? strtoupper( sanitize_text_field( (string) $params['target'] ) ) : '4K';

					return sprintf( 'Direct upscale to %s with no content change. Image input only.', $target );
			}

			if ( '' === $change ) {
				$change = 'Apply the requested edit.';
			}

			return sprintf( '%1$s Keep %2$s. Change nothing else.', $change, $keep );
		}
	}
}
