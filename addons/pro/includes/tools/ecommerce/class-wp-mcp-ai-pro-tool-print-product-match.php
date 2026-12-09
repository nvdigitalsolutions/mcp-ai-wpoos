<?php
/**
 * Tool: print_product_match — match a planned graphic to a printable product.
 *
 * Reads the POD product registry and returns ranked (product family, technique,
 * placement) candidates for a described graphic. This is the decision the
 * weekly drop loop makes at stage 1, before any artwork is authored: the
 * graphic is drawn to the technique's constraints rather than squeezed onto a
 * product afterwards.
 *
 * Deterministic: the scoring is arithmetic over the registry, never a model
 * judgement, so the same graphic description always returns the same ranking.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_MCP_AI_PATH . 'includes/interfaces/interface-wp-mcp-ai-tool.php';
require_once WP_MCP_AI_PATH . 'includes/tools/trait-wp-mcp-ai-tool-envelope.php';

if ( ! class_exists( 'WP_MCP_AI_Pro_Tool_Print_Product_Match' ) ) {

	/**
	 * Match a planned graphic to a product family, technique and placement.
	 *
	 * @since 1.2.30
	 */
	class WP_MCP_AI_Pro_Tool_Print_Product_Match implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

		use WP_MCP_AI_Tool_Envelope;

		/**
		 * Registry path, relative to the Pro addon root.
		 *
		 * @var string
		 */
		const REGISTRY_FILE = 'includes/tools/ecommerce/data/pod-product-registry.json';

		/**
		 * Default maximum number of candidates to return.
		 *
		 * @var int
		 */
		const DEFAULT_LIMIT = 5;

		/**
		 * Style ceiling for ink count on non-embroidery techniques.
		 *
		 * @var int
		 */
		const DEFAULT_COLOUR_CEILING = 5;

		/**
		 * Style ceiling for embroidery thread colours.
		 *
		 * @var int
		 */
		const EMBROIDERY_COLOUR_CEILING = 3;

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'print_product_match';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Print Product Match', 'mcp-ai-wpoos-pro' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Matches a planned graphic to a printable product family, technique and placement using the POD product registry. Describe the graphic (medium, ink count, minimum line weight, aspect ratio, whether it is a pattern, photographic, text-led or silhouette-only) and receive ranked candidates with reasons. Use this BEFORE authoring a print master so the artwork is drawn to the technique it will be printed by. Read-only and deterministic: the ranking is arithmetic over the registry, not a model judgement.', 'mcp-ai-wpoos-pro' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_usage_guidance() {
			return array(
				'when_to_use'     => __( 'Choosing which product a design goes on, or checking that a requested product and placement pair is valid for a graphic, before generation begins.', 'mcp-ai-wpoos-pro' ),
				'when_not_to_use' => __( 'Checking a finished image file; use print_master_preflight. Estimating whether a person photo works for try-on; use validate_image_for_product.', 'mcp-ai-wpoos-pro' ),
				'related_tools'   => array( 'print_master_preflight', 'printful', 'product_actualization' ),
				'notes'           => __( 'Placement sets are not symmetric across products, and front is deprecated for new DTG products in favour of front_large. The registry records which products actually expose which placements.', 'mcp-ai-wpoos-pro' ),
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'action'  => array(
						'type'        => 'string',
						'enum'        => array( 'match', 'list_families', 'get_family' ),
						'default'     => 'match',
						'description' => __( 'match ranks candidates for a graphic; list_families returns the product ladder; get_family returns one family with its placements.', 'mcp-ai-wpoos-pro' ),
					),
					'family'  => array(
						'type'        => 'string',
						'description' => __( 'Family slug for get_family, or an optional filter for match (e.g. tee_adult).', 'mcp-ai-wpoos-pro' ),
					),
					'graphic' => array(
						'type'        => 'object',
						'description' => __( 'The graphic being planned. Only fields that apply need to be supplied.', 'mcp-ai-wpoos-pro' ),
						'properties'  => array(
							'medium'       => array(
								'type'        => 'string',
								'description' => __( 'Short description, e.g. "flat spot illustration", "character row", "wrap-around pattern".', 'mcp-ai-wpoos-pro' ),
							),
							'ink_count'    => array(
								'type'        => 'integer',
								'minimum'     => 0,
								'maximum'     => 64,
								'description' => __( 'Number of inks or thread colours in the design.', 'mcp-ai-wpoos-pro' ),
							),
							'min_line_mm'  => array(
								'type'        => 'number',
								'description' => __( 'Thinnest line weight in the design, in millimetres at final print size.', 'mcp-ai-wpoos-pro' ),
							),
							'min_text_mm'  => array(
								'type'        => 'number',
								'description' => __( 'Smallest text height in the design, in millimetres. Omit when the design has no text.', 'mcp-ai-wpoos-pro' ),
							),
							'aspect'       => array(
								'type'        => 'string',
								'description' => __( 'Planned aspect ratio as width:height, e.g. "5:6".', 'mcp-ai-wpoos-pro' ),
							),
							'pattern'      => array(
								'type'        => 'boolean',
								'description' => __( 'True when the graphic is a repeating or all-over pattern.', 'mcp-ai-wpoos-pro' ),
							),
							'photographic' => array(
								'type'        => 'boolean',
								'description' => __( 'True when the graphic depends on continuous tone or photographic detail.', 'mcp-ai-wpoos-pro' ),
							),
							'text_led'     => array(
								'type'        => 'boolean',
								'description' => __( 'True when the graphic is primarily typographic.', 'mcp-ai-wpoos-pro' ),
							),
							'silhouette'   => array(
								'type'        => 'boolean',
								'description' => __( 'True when the graphic reads as a bold silhouette that could be die-cut.', 'mcp-ai-wpoos-pro' ),
							),
							'needs_alpha'  => array(
								'type'        => 'boolean',
								'description' => __( 'True when the artwork must print without a background plate.', 'mcp-ai-wpoos-pro' ),
							),
						),
					),
					'limit'   => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 20,
						'default'     => self::DEFAULT_LIMIT,
						'description' => __( 'Maximum number of candidates to return.', 'mcp-ai-wpoos-pro' ),
					),
				),
				'required'             => array(),
				'additionalProperties' => false,
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_required_capability() {
			return 'edit_posts';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_capability_flags() {
			return array(
				'pro',
				'read-only',
				'local-only',
				'cacheable',
				'idempotent',
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function requires_base_pro() {
			return true;
		}

		/**
		 * Execute the tool.
		 *
		 * @param array $arguments Tool arguments.
		 * @param array $context   Execution context.
		 * @return array|WP_Error
		 */
		public function execute( array $arguments = array(), array $context = array() ) {
			$registry = $this->load_registry();

			if ( is_wp_error( $registry ) ) {
				return $registry;
			}

			$action = isset( $arguments['action'] ) ? sanitize_key( $arguments['action'] ) : 'match';

			if ( 'list_families' === $action ) {
				return $this->list_families( $registry );
			}

			if ( 'get_family' === $action ) {
				$family = isset( $arguments['family'] ) ? sanitize_key( $arguments['family'] ) : '';

				if ( '' === $family ) {
					return new WP_Error( 'print_product_match_missing_family', __( 'A family slug is required for get_family.', 'mcp-ai-wpoos-pro' ) );
				}

				return $this->get_family( $registry, $family );
			}

			$graphic = isset( $arguments['graphic'] ) && is_array( $arguments['graphic'] ) ? $this->sanitize_graphic( $arguments['graphic'] ) : array();
			$filter  = isset( $arguments['family'] ) ? sanitize_key( $arguments['family'] ) : '';
			$limit   = isset( $arguments['limit'] ) ? max( 1, min( 20, absint( $arguments['limit'] ) ) ) : self::DEFAULT_LIMIT;

			return $this->match( $registry, $graphic, $filter, $limit );
		}

		/**
		 * Sanitize the graphic description.
		 *
		 * @param array $graphic Raw graphic argument.
		 * @return array Cleaned graphic description.
		 */
		private function sanitize_graphic( $graphic ) {
			$clean = array();

			if ( isset( $graphic['medium'] ) && is_scalar( $graphic['medium'] ) ) {
				$clean['medium'] = sanitize_text_field( (string) $graphic['medium'] );
			}

			if ( isset( $graphic['ink_count'] ) ) {
				$clean['ink_count'] = absint( $graphic['ink_count'] );
			}

			if ( isset( $graphic['min_line_mm'] ) ) {
				$clean['min_line_mm'] = (float) $graphic['min_line_mm'];
			}

			if ( isset( $graphic['min_text_mm'] ) ) {
				$clean['min_text_mm'] = (float) $graphic['min_text_mm'];
			}

			if ( isset( $graphic['aspect'] ) && is_scalar( $graphic['aspect'] ) ) {
				$clean['aspect'] = sanitize_text_field( (string) $graphic['aspect'] );
			}

			foreach ( array( 'pattern', 'photographic', 'text_led', 'silhouette', 'needs_alpha' ) as $flag ) {
				if ( isset( $graphic[ $flag ] ) ) {
					$clean[ $flag ] = (bool) $graphic[ $flag ];
				}
			}

			return $clean;
		}

		/**
		 * Load and decode the product registry.
		 *
		 * @return array|WP_Error Registry array or error.
		 */
		private function load_registry() {
			if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
				return new WP_Error( 'print_product_match_no_pro_path', __( 'The Pro addon path is not defined.', 'mcp-ai-wpoos-pro' ) );
			}

			$path = WP_MCP_AI_PRO_PATH . self::REGISTRY_FILE;

			/**
			 * Filter the POD product registry path.
			 *
			 * Lets a site override the shipped ladder without patching the addon.
			 *
			 * @since 1.2.30
			 *
			 * @param string $path Absolute path to the registry JSON.
			 */
			$path = (string) apply_filters( 'wp_mcp_ai_pod_product_registry_path', $path );

			if ( ! is_readable( $path ) ) {
				return new WP_Error(
					'print_product_match_registry_missing',
					sprintf(
						/* translators: %s: registry file path */
						__( 'The POD product registry could not be read: %s', 'mcp-ai-wpoos-pro' ),
						$path
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local addon data file.
			$raw     = file_get_contents( $path );
			$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;

			if ( ! is_array( $decoded ) || empty( $decoded['families'] ) ) {
				return new WP_Error( 'print_product_match_registry_invalid', __( 'The POD product registry is not valid JSON or has no families.', 'mcp-ai-wpoos-pro' ) );
			}

			return $decoded;
		}

		/**
		 * Return the product ladder.
		 *
		 * @param array $registry Registry array.
		 * @return array Canonical success envelope.
		 */
		private function list_families( $registry ) {
			$rows = array();

			foreach ( $registry['families'] as $family ) {
				$default_placement = $family['default_placement'];

				$rows[] = array(
					'family'             => $family['family'],
					'label'              => $family['label'],
					'catalog_product_id' => $family['catalog_product_id'],
					'default_placement'  => $default_placement,
					'default_technique'  => isset( $family['placements'][ $default_placement ]['technique'] ) ? $family['placements'][ $default_placement ]['technique'] : '',
					'placements'         => array_keys( $family['placements'] ),
					'best_for'           => isset( $family['best_for'] ) ? $family['best_for'] : array(),
					'avoid'              => isset( $family['avoid'] ) ? $family['avoid'] : array(),
				);
			}

			return $this->format_success_response(
				sprintf(
					/* translators: %d: number of product families */
					_n( '%d product family in the ladder.', '%d product families in the ladder.', count( $rows ), 'mcp-ai-wpoos-pro' ),
					count( $rows )
				),
				array(
					'registry_version' => isset( $registry['$schema_version'] ) ? $registry['$schema_version'] : '',
					'families'         => $rows,
				)
			);
		}

		/**
		 * Return one family and its placements.
		 *
		 * @param array  $registry Registry array.
		 * @param string $slug     Family slug.
		 * @return array|WP_Error Canonical success envelope or error.
		 */
		private function get_family( $registry, $slug ) {
			foreach ( $registry['families'] as $family ) {
				if ( $family['family'] === $slug ) {
					return $this->format_success_response(
						sprintf(
							/* translators: 1: family label, 2: family slug */
							__( '%1$s (%2$s).', 'mcp-ai-wpoos-pro' ),
							$family['label'],
							$family['family']
						),
						array( 'family' => $family )
					);
				}
			}

			return new WP_Error(
				'print_product_match_unknown_family',
				sprintf(
					/* translators: %s: family slug */
					__( 'Unknown product family: %s', 'mcp-ai-wpoos-pro' ),
					$slug
				)
			);
		}

		/**
		 * Rank family and placement candidates for a graphic.
		 *
		 * @param array  $registry Registry array.
		 * @param array  $graphic  Sanitized graphic description.
		 * @param string $filter   Optional family slug filter.
		 * @param int    $limit    Maximum candidates.
		 * @return array Canonical success envelope.
		 */
		private function match( $registry, $graphic, $filter, $limit ) {
			$techniques = isset( $registry['techniques'] ) ? $registry['techniques'] : array();
			$candidates = array();

			foreach ( $registry['families'] as $family ) {
				if ( '' !== $filter && $family['family'] !== $filter ) {
					continue;
				}

				foreach ( $family['placements'] as $placement_name => $placement ) {
					$technique = isset( $placement['technique'] ) ? $placement['technique'] : '';
					$rules     = isset( $techniques[ $technique ] ) ? $techniques[ $technique ] : array();

					$scored = $this->score_placement( $family, $placement_name, $placement, $rules, $graphic );

					if ( null === $scored ) {
						continue;
					}

					$candidates[] = $scored;
				}
			}

			if ( empty( $candidates ) ) {
				return $this->format_success_response(
					__( 'No placement satisfies the graphic as described. Relax a constraint or review the technique minimums.', 'mcp-ai-wpoos-pro' ),
					array(
						'candidates' => array(),
						'graphic'    => $graphic,
					)
				);
			}

			usort(
				$candidates,
				static function ( $a, $b ) {
					if ( $a['score'] === $b['score'] ) {
						return strcmp( $a['family'], $b['family'] );
					}

					return ( $a['score'] < $b['score'] ) ? 1 : -1;
				}
			);

			$candidates = array_slice( $candidates, 0, $limit );

			return $this->format_success_response(
				sprintf(
					/* translators: %d: number of candidates */
					_n( '%d matching placement.', '%d matching placements.', count( $candidates ), 'mcp-ai-wpoos-pro' ),
					count( $candidates )
				),
				array(
					'registry_version' => isset( $registry['$schema_version'] ) ? $registry['$schema_version'] : '',
					'graphic'          => $graphic,
					'candidates'       => $candidates,
				)
			);
		}

		/**
		 * Score one placement for a graphic.
		 *
		 * @param array  $family         Family definition.
		 * @param string $placement_name Placement key.
		 * @param array  $placement      Placement definition.
		 * @param array  $rules          Technique rules.
		 * @param array  $graphic        Sanitized graphic description.
		 * @return array|null Candidate array, or null when the placement is disqualified.
		 */
		private function score_placement( $family, $placement_name, $placement, $rules, $graphic ) {
			$technique = isset( $placement['technique'] ) ? $placement['technique'] : '';
			$reasons   = array();
			$warnings  = array();
			$score     = 0;

			// Hard disqualifiers.
			if ( ! empty( $graphic['photographic'] ) && 'embroidery' === $technique ) {
				return null;
			}

			if ( ! empty( $graphic['pattern'] ) && ! in_array( $technique, array( 'cut-sew', 'sublimation' ), true ) ) {
				return null;
			}

			if ( ! empty( $graphic['needs_alpha'] ) && isset( $rules['alpha_expected'] ) && false === $rules['alpha_expected'] ) {
				return null;
			}

			if ( isset( $graphic['ink_count'] ) ) {
				$ceiling = ( 'embroidery' === $technique ) ? self::EMBROIDERY_COLOUR_CEILING : self::DEFAULT_COLOUR_CEILING;

				if ( $graphic['ink_count'] > $ceiling ) {
					return null;
				}
			}

			if ( isset( $graphic['min_line_mm'], $rules['min_line_mm'] ) && $graphic['min_line_mm'] < (float) $rules['min_line_mm'] ) {
				return null;
			}

			if ( isset( $graphic['min_text_mm'], $rules['min_text_mm'] ) && $graphic['min_text_mm'] < (float) $rules['min_text_mm'] ) {
				return null;
			}

			// Soft scoring.
			if ( isset( $family['default_placement'] ) && $family['default_placement'] === $placement_name ) {
				$score    += 30;
				$reasons[] = __( 'default placement for this product', 'mcp-ai-wpoos-pro' );
			}

			if ( isset( $graphic['aspect'], $placement['aspect'] ) && $graphic['aspect'] === $placement['aspect'] ) {
				$score    += 20;
				$reasons[] = __( 'aspect ratio matches the print area', 'mcp-ai-wpoos-pro' );
			}

			if ( ! empty( $graphic['text_led'] ) && in_array( $technique, array( 'dtg', 'embroidery' ), true ) ) {
				$score    += 10;
				$reasons[] = __( 'text-led work suits this technique', 'mcp-ai-wpoos-pro' );
			}

			if ( ! empty( $graphic['silhouette'] ) && in_array( $technique, array( 'digital', 'embroidery' ), true ) ) {
				$score    += 8;
				$reasons[] = __( 'bold silhouette suits this technique', 'mcp-ai-wpoos-pro' );
			}

			$medium = isset( $graphic['medium'] ) ? strtolower( $graphic['medium'] ) : '';

			if ( '' !== $medium && ! empty( $family['best_for'] ) ) {
				foreach ( $family['best_for'] as $good ) {
					if ( false !== strpos( $medium, strtolower( $good ) ) ) {
						$score    += 10;
						$reasons[] = sprintf(
							/* translators: %s: graphic trait */
							__( 'listed as good for "%s"', 'mcp-ai-wpoos-pro' ),
							$good
						);
						break;
					}
				}
			}

			if ( '' !== $medium && ! empty( $family['avoid'] ) ) {
				foreach ( $family['avoid'] as $bad ) {
					if ( false !== strpos( $medium, strtolower( $bad ) ) ) {
						$score     -= 20;
						$warnings[] = sprintf(
							/* translators: %s: graphic trait */
							__( 'product notes advise avoiding "%s"', 'mcp-ai-wpoos-pro' ),
							$bad
						);
						break;
					}
				}
			}

			$area_source = isset( $placement['area_source'] ) ? $placement['area_source'] : 'verify';

			if ( in_array( $area_source, array( 'printful_standard_2025', 'legacy', 'secondary_verify' ), true ) ) {
				$score += 5;
			} else {
				$warnings[] = __( 'print area not yet confirmed from the product file guidelines', 'mcp-ai-wpoos-pro' );
			}

			if ( ! empty( $placement['legacy'] ) ) {
				$warnings[] = __( 'legacy placement: not available for new products since 2025-05-17', 'mcp-ai-wpoos-pro' );
			}

			return array(
				'family'             => $family['family'],
				'label'              => $family['label'],
				'catalog_product_id' => $family['catalog_product_id'],
				'technique'          => $technique,
				'placement'          => $placement_name,
				'print_area_in'      => isset( $placement['print_area_in'] ) ? $placement['print_area_in'] : null,
				'area_source'        => $area_source,
				'score'              => $score,
				'reasons'            => $reasons,
				'warnings'           => $warnings,
			);
		}
	}
}
