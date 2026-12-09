<?php
/**
 * Tool: print_master_preflight — deterministic print-file check.
 *
 * Verifies a finished print master against the requirements for a specific
 * product family and placement: format, pixel dimensions at the target DPI,
 * aspect ratio, alpha channel, safe-margin bounding box, and distinct-colour
 * count.
 *
 * This is a file check, not a model judgement. It deliberately does not use
 * validate_image_for_product, which validates a person's photo for virtual
 * try-on and cannot inspect DPI, alpha or print area.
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

if ( ! class_exists( 'WP_MCP_AI_Pro_Tool_Print_Master_Preflight' ) ) {

	/**
	 * Deterministic preflight for a print master.
	 *
	 * @since 1.2.30
	 */
	class WP_MCP_AI_Pro_Tool_Print_Master_Preflight implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

		use WP_MCP_AI_Tool_Envelope;

		/**
		 * Registry path, relative to the Pro addon root.
		 *
		 * @var string
		 */
		const REGISTRY_FILE = 'includes/tools/ecommerce/data/pod-product-registry.json';

		/**
		 * Longest edge used for pixel sampling, in pixels.
		 *
		 * @var int
		 */
		const SAMPLE_EDGE = 800;

		/**
		 * Alpha values above this are treated as transparent (0 opaque, 127 clear).
		 *
		 * @var int
		 */
		const ALPHA_THRESHOLD = 100;

		/**
		 * Minimum share of sampled pixels for a colour band to count as an ink.
		 *
		 * @var float
		 */
		const COLOUR_SHARE_THRESHOLD = 0.005;

		/**
		 * {@inheritdoc}
		 */
		public function get_slug() {
			return 'print_master_preflight';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_name() {
			return __( 'Print Master Preflight', 'mcp-ai-wpoos-pro' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_description() {
			return __( 'Deterministically checks a finished print master against a product placement: file format, pixel dimensions at the target DPI, aspect ratio, alpha channel, non-transparent bounding box against the safe margin, and the number of distinct colour bands. Band counting is skipped for JPEG, where lossy compression makes an exact ink count meaningless. Returns per-check pass, fail or skip plus the measured values. Use this after generating a print master and before uploading it to Printful. It does not use a vision model and does not modify the file.', 'mcp-ai-wpoos-pro' );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_usage_guidance() {
			return array(
				'when_to_use'     => __( 'Validating a generated print master before it is accepted into a drop or uploaded to Printful.', 'mcp-ai-wpoos-pro' ),
				'when_not_to_use' => __( 'Choosing which product a design belongs on; use print_product_match. Validating a person photo for try-on; use validate_image_for_product.', 'mcp-ai-wpoos-pro' ),
				'related_tools'   => array( 'print_product_match', 'printful', 'optimize_image_smart' ),
				'notes'           => __( 'Ink count is approximated by quantised colour bands above a share threshold, so antialiasing does not inflate the count. A skipped check means the registry does not yet record that placement dimension; confirm it from the product file guidelines.', 'mcp-ai-wpoos-pro' ),
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_parameters_schema() {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'attachment_id'    => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 9007199254740991,
						'description' => __( 'WordPress attachment ID of the print master.', 'mcp-ai-wpoos-pro' ),
					),
					'family'           => array(
						'type'        => 'string',
						'description' => __( 'Product family slug from the registry, e.g. tee_adult. Required to check dimensions, aspect and alpha.', 'mcp-ai-wpoos-pro' ),
					),
					'placement'        => array(
						'type'        => 'string',
						'description' => __( 'Placement key, e.g. front_large. Defaults to the family default placement.', 'mcp-ai-wpoos-pro' ),
					),
					'dpi'              => array(
						'type'        => 'integer',
						'minimum'     => 72,
						'maximum'     => 600,
						'default'     => 300,
						'description' => __( 'Target print DPI used to compute required pixel dimensions.', 'mcp-ai-wpoos-pro' ),
					),
					'safe_margin_in'   => array(
						'type'        => 'number',
						'minimum'     => 0,
						'maximum'     => 3,
						'default'     => 1.5,
						'description' => __( 'Required clear margin inside the print area, in inches.', 'mcp-ai-wpoos-pro' ),
					),
					'max_colours'      => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 16,
						'default'     => 5,
						'description' => __( 'Maximum number of distinct colour bands allowed.', 'mcp-ai-wpoos-pro' ),
					),
					'aspect_tolerance' => array(
						'type'        => 'number',
						'minimum'     => 0,
						'maximum'     => 0.2,
						'default'     => 0.02,
						'description' => __( 'Relative tolerance when comparing the file aspect to the placement aspect. 0.02 is two percent.', 'mcp-ai-wpoos-pro' ),
					),
					'max_file_mb'      => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 500,
						'default'     => 200,
						'description' => __( 'Maximum accepted file size in megabytes. Printful caps print files at 200 MB.', 'mcp-ai-wpoos-pro' ),
					),
					'min_bbox_px'      => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 500,
						'default'     => 10,
						'description' => __( 'Smallest acceptable width and height of the printable area. Printful treats a design smaller than 10 px as a blank product that never fulfils.', 'mcp-ai-wpoos-pro' ),
					),
					'min_source_dpi'   => array(
						'type'        => 'integer',
						'minimum'     => 72,
						'maximum'     => 600,
						'default'     => 150,
						'description' => __( 'Minimum effective source DPI recorded on the master. Printful asks for at least 150 DPI at print size for apparel. Applies only when the master carries a recorded source resolution.', 'mcp-ai-wpoos-pro' ),
					),
				),
				'required'             => array( 'attachment_id' ),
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
			$attachment_id = isset( $arguments['attachment_id'] ) ? absint( $arguments['attachment_id'] ) : 0;

			if ( ! $attachment_id ) {
				return new WP_Error( 'print_master_preflight_missing_id', __( 'An attachment_id is required.', 'mcp-ai-wpoos-pro' ) );
			}

			$file = get_attached_file( $attachment_id );

			if ( ! $file || ! is_readable( $file ) ) {
				return new WP_Error( 'print_master_preflight_unreadable', __( 'The attachment file could not be read.', 'mcp-ai-wpoos-pro' ) );
			}

			$dpi              = isset( $arguments['dpi'] ) ? max( 72, min( 600, absint( $arguments['dpi'] ) ) ) : 300;
			$safe_margin      = isset( $arguments['safe_margin_in'] ) ? max( 0.0, min( 3.0, (float) $arguments['safe_margin_in'] ) ) : 1.5;
			$max_colours      = isset( $arguments['max_colours'] ) ? max( 1, min( 16, absint( $arguments['max_colours'] ) ) ) : 5;
			$aspect_tolerance = isset( $arguments['aspect_tolerance'] ) ? max( 0.0, min( 0.2, (float) $arguments['aspect_tolerance'] ) ) : 0.02;
			$max_file_mb      = isset( $arguments['max_file_mb'] ) ? max( 1, min( 500, absint( $arguments['max_file_mb'] ) ) ) : 200;
			$min_bbox_px      = isset( $arguments['min_bbox_px'] ) ? max( 1, min( 500, absint( $arguments['min_bbox_px'] ) ) ) : 10;
			$min_source_dpi   = isset( $arguments['min_source_dpi'] ) ? max( 72, min( 600, absint( $arguments['min_source_dpi'] ) ) ) : 150;

			$resolution = $this->resolve_placement( $arguments );
			$placement  = $resolution['placement'];
			$checks     = array();

			$size = getimagesize( $file );

			if ( ! is_array( $size ) ) {
				return new WP_Error( 'print_master_preflight_not_image', __( 'The attachment is not a readable image.', 'mcp-ai-wpoos-pro' ) );
			}

			$width  = (int) $size[0];
			$height = (int) $size[1];
			$mime   = isset( $size['mime'] ) ? (string) $size['mime'] : '';
			$aspect = ( $height > 0 ) ? ( $width / $height ) : 0.0;

			$checks[] = $this->make_check(
				'format',
				__( 'File format', 'mcp-ai-wpoos-pro' ),
				in_array( $mime, array( 'image/png', 'image/jpeg' ), true ) ? 'pass' : 'fail',
				sprintf(
					/* translators: %s: detected MIME type */
					__( 'Detected %s. Printful accepts PNG and JPEG.', 'mcp-ai-wpoos-pro' ),
					$mime
				)
			);

			$has_alpha = $this->detect_alpha( $file, $mime );

			if ( $placement && isset( $placement['alpha_required'] ) ) {
				if ( true === $placement['alpha_required'] ) {
					$checks[] = $this->make_check(
						'alpha',
						__( 'Alpha channel', 'mcp-ai-wpoos-pro' ),
						$has_alpha ? 'pass' : 'fail',
						$has_alpha
							? __( 'Transparent channel present.', 'mcp-ai-wpoos-pro' )
							: __( 'This technique expects a transparent background, and the file has no alpha.', 'mcp-ai-wpoos-pro' )
					);
				} else {
					$checks[] = $this->make_check(
						'alpha',
						__( 'Alpha channel', 'mcp-ai-wpoos-pro' ),
						'skip',
						__( 'This technique does not use transparency.', 'mcp-ai-wpoos-pro' )
					);
				}
			} else {
				$checks[] = $this->make_check(
					'alpha',
					__( 'Alpha channel', 'mcp-ai-wpoos-pro' ),
					'skip',
					__( 'No placement resolved, so transparency was not checked.', 'mcp-ai-wpoos-pro' )
				);
			}

			$required_px = null;

			if ( $placement && is_array( $placement['print_area_in'] ) && 2 === count( $placement['print_area_in'] ) ) {
				$required_px = array(
					(int) ceil( (float) $placement['print_area_in'][0] * $dpi ),
					(int) ceil( (float) $placement['print_area_in'][1] * $dpi ),
				);

				$ok = ( $width >= $required_px[0] ) && ( $height >= $required_px[1] );

				$checks[] = $this->make_check(
					'dimensions',
					__( 'Pixel dimensions', 'mcp-ai-wpoos-pro' ),
					$ok ? 'pass' : 'fail',
					sprintf(
						/* translators: 1: actual width, 2: actual height, 3: required width, 4: required height, 5: dpi */
						__( 'File is %1$d x %2$d px; the placement needs at least %3$d x %4$d px at %5$d DPI.', 'mcp-ai-wpoos-pro' ),
						$width,
						$height,
						$required_px[0],
						$required_px[1],
						$dpi
					)
				);
			} else {
				$checks[] = $this->make_check(
					'dimensions',
					__( 'Pixel dimensions', 'mcp-ai-wpoos-pro' ),
					'skip',
					__( 'The registry does not record this placement dimension. Confirm it from the product file guidelines.', 'mcp-ai-wpoos-pro' )
				);
			}

			if ( $placement && ! empty( $placement['aspect'] ) ) {
				$expected = $this->ratio_to_float( $placement['aspect'] );
				$delta    = ( $expected > 0 ) ? abs( $aspect - $expected ) / $expected : 0.0;
				$ok       = $delta <= $aspect_tolerance;

				$checks[] = $this->make_check(
					'aspect',
					__( 'Aspect ratio', 'mcp-ai-wpoos-pro' ),
					$ok ? 'pass' : 'fail',
					sprintf(
						/* translators: 1: actual ratio, 2: expected ratio label, 3: delta percent */
						__( 'File ratio %1$.4f against %2$s (off by %3$.2f%%).', 'mcp-ai-wpoos-pro' ),
						$aspect,
						$placement['aspect'],
						$delta * 100
					)
				);
			} else {
				$checks[] = $this->make_check(
					'aspect',
					__( 'Aspect ratio', 'mcp-ai-wpoos-pro' ),
					'skip',
					__( 'The registry does not record an aspect for this placement.', 'mcp-ai-wpoos-pro' )
				);
			}

			$pixels = $this->analyse_pixels( $file, $mime, $has_alpha );

			if ( $has_alpha && is_array( $pixels ) && null !== $pixels['bbox'] ) {
				$bbox = $pixels['bbox'];

				$left          = $bbox['x'];
				$top           = $bbox['y'];
				$right         = $width - ( $bbox['x'] + $bbox['w'] );
				$bottom        = $height - ( $bbox['y'] + $bbox['h'] );
				$smallest_edge = min( $left, $top, $right, $bottom );

				$margin_px = 0;

				if ( $placement && is_array( $placement['print_area_in'] ) ) {
					$margin_px = (int) ceil( $safe_margin * $dpi );
				}

				$ok = ( $margin_px > 0 ) ? ( $smallest_edge >= $margin_px ) : ( $smallest_edge > 0 );

				$checks[] = $this->make_check(
					'safe_margin',
					__( 'Safe margin', 'mcp-ai-wpoos-pro' ),
					$ok ? 'pass' : 'fail',
					sprintf(
						/* translators: 1: smallest edge in px, 2: required px */
						__( 'Smallest clear edge is %1$d px; %2$d px required.', 'mcp-ai-wpoos-pro' ),
						$smallest_edge,
						$margin_px
					)
				);
			} elseif ( ! $has_alpha ) {
				$checks[] = $this->make_check(
					'safe_margin',
					__( 'Safe margin', 'mcp-ai-wpoos-pro' ),
					'skip',
					__( 'Margin can only be measured on an image with transparency.', 'mcp-ai-wpoos-pro' )
				);
			} else {
				$checks[] = $this->make_check(
					'safe_margin',
					__( 'Safe margin', 'mcp-ai-wpoos-pro' ),
					'skip',
					$this->pixel_skip_reason()
				);
			}

			if ( is_array( $pixels ) && 'image/jpeg' === $mime ) {
				$checks[] = $this->make_check(
					'colour_count',
					__( 'Colour bands', 'mcp-ai-wpoos-pro' ),
					'skip',
					sprintf(
						/* translators: 1: detected bands, 2: ceiling that applies to a lossless file */
						__( 'JPEG compression is lossy, so the %1$d sampled bands are not an exact ink count. Check the inks on the source or vector against the %2$d-colour ceiling.', 'mcp-ai-wpoos-pro' ),
						$pixels['colour_count'],
						$max_colours
					)
				);
			} elseif ( is_array( $pixels ) ) {
				$ok = ( $pixels['colour_count'] <= $max_colours );

				$checks[] = $this->make_check(
					'colour_count',
					__( 'Colour bands', 'mcp-ai-wpoos-pro' ),
					$ok ? 'pass' : 'fail',
					sprintf(
						/* translators: 1: detected bands, 2: maximum allowed */
						__( '%1$d distinct colour bands detected; the ceiling is %2$d.', 'mcp-ai-wpoos-pro' ),
						$pixels['colour_count'],
						$max_colours
					)
				);
			} else {
				$checks[] = $this->make_check(
					'colour_count',
					__( 'Colour bands', 'mcp-ai-wpoos-pro' ),
					'skip',
					$this->pixel_skip_reason()
				);
			}

			$file_bytes = file_exists( $file ) ? (int) filesize( $file ) : 0;
			$size_limit = $max_file_mb * MB_IN_BYTES;

			$checks[] = $this->make_check(
				'file_size',
				__( 'File size', 'mcp-ai-wpoos-pro' ),
				( $file_bytes > 0 && $file_bytes <= $size_limit ) ? 'pass' : 'fail',
				sprintf(
					/* translators: 1: actual megabytes, 2: limit in megabytes */
					__( 'File is %1$.1f MB; the limit is %2$d MB.', 'mcp-ai-wpoos-pro' ),
					$file_bytes / MB_IN_BYTES,
					$max_file_mb
				)
			);

			if ( is_array( $pixels ) && $has_alpha ) {
				$bbox  = $pixels['bbox'];
				$blank = ( null === $bbox || $bbox['w'] < $min_bbox_px || $bbox['h'] < $min_bbox_px || 0.0 === (float) $pixels['coverage'] );

				$checks[] = $this->make_check(
					'not_blank',
					__( 'Not a blank product', 'mcp-ai-wpoos-pro' ),
					$blank ? 'fail' : 'pass',
					$blank
						? sprintf(
							/* translators: %d: minimum pixels */
							__( 'The printable area is empty or smaller than %d px, which Printful treats as a blank product that never fulfils.', 'mcp-ai-wpoos-pro' ),
							$min_bbox_px
						)
						: sprintf(
							/* translators: 1: width, 2: height */
							__( 'Printable area is %1$d x %2$d px.', 'mcp-ai-wpoos-pro' ),
							$bbox['w'],
							$bbox['h']
						)
				);
			} elseif ( ! $has_alpha ) {
				$checks[] = $this->make_check(
					'not_blank',
					__( 'Not a blank product', 'mcp-ai-wpoos-pro' ),
					'skip',
					__( 'The blank-product rule needs transparency to measure the printable area.', 'mcp-ai-wpoos-pro' )
				);
			} else {
				$checks[] = $this->make_check(
					'not_blank',
					__( 'Not a blank product', 'mcp-ai-wpoos-pro' ),
					'skip',
					$this->pixel_skip_reason()
				);
			}

			$recorded_source_dpi = get_post_meta( $attachment_id, '_wp_mcp_ai_effective_dpi', true );
			$recorded_allow_soft = (bool) get_post_meta( $attachment_id, '_wp_mcp_ai_allow_soft', true );

			if ( '' === $recorded_source_dpi || ! is_numeric( $recorded_source_dpi ) ) {
				$checks[] = $this->make_check(
					'source_resolution',
					__( 'Source resolution', 'mcp-ai-wpoos-pro' ),
					'skip',
					__( 'No effective source DPI is recorded on this attachment. Build the master with dj-print-master.php to measure it.', 'mcp-ai-wpoos-pro' )
				);
			} else {
				$recorded_source_dpi = (float) $recorded_source_dpi;

				if ( $recorded_source_dpi >= $min_source_dpi ) {
					$status = 'pass';
					$detail = sprintf(
						/* translators: 1: effective DPI, 2: minimum DPI */
						__( 'Source yields %1$.1f DPI at print size; the floor is %2$d DPI.', 'mcp-ai-wpoos-pro' ),
						$recorded_source_dpi,
						$min_source_dpi
					);
				} elseif ( $recorded_allow_soft ) {
					$status = 'skip';
					$detail = sprintf(
						/* translators: 1: effective DPI, 2: minimum DPI */
						__( 'Built with allow_soft at %1$.1f DPI, below the %2$d DPI floor.', 'mcp-ai-wpoos-pro' ),
						$recorded_source_dpi,
						$min_source_dpi
					);
				} else {
					$status = 'fail';
					$detail = sprintf(
						/* translators: 1: effective DPI, 2: minimum DPI */
						__( 'Source yields only %1$.1f DPI at print size; the floor is %2$d DPI.', 'mcp-ai-wpoos-pro' ),
						$recorded_source_dpi,
						$min_source_dpi
					);
				}

				$checks[] = $this->make_check(
					'source_resolution',
					__( 'Source resolution', 'mcp-ai-wpoos-pro' ),
					$status,
					$detail
				);
			}

			$passed = true;
			foreach ( $checks as $check ) {
				if ( 'fail' === $check['status'] ) {
					$passed = false;
					break;
				}
			}

			return $this->format_success_response(
				$passed
					? __( 'Print master passed preflight.', 'mcp-ai-wpoos-pro' )
					: __( 'Print master failed preflight.', 'mcp-ai-wpoos-pro' ),
				array(
					'passed'        => $passed,
					'attachment_id' => $attachment_id,
					'family'        => $resolution['family'],
					'placement'     => $resolution['placement_key'],
					'checks'        => $checks,
					'measurements'  => array(
						'width'                => $width,
						'height'               => $height,
						'mime'                 => $mime,
						'aspect'               => round( $aspect, 4 ),
						'has_alpha'            => $has_alpha,
						'required_px'          => $required_px,
						'target_dpi'           => $dpi,
						'colour_count'         => is_array( $pixels ) ? $pixels['colour_count'] : null,
						'opaque_coverage'      => is_array( $pixels ) ? $pixels['coverage'] : null,
						'bbox'                 => is_array( $pixels ) ? $pixels['bbox'] : null,
						'effective_source_dpi' => ( '' !== $recorded_source_dpi && is_numeric( $recorded_source_dpi ) ) ? (float) $recorded_source_dpi : null,
					),
				)
			);
		}

		/**
		 * Resolve the registry family and placement for the arguments.
		 *
		 * @param array $arguments Tool arguments.
		 * @return array{family: string, placement_key: string, placement: array|null}
		 */
		private function resolve_placement( $arguments ) {
			$empty = array(
				'family'        => '',
				'placement_key' => '',
				'placement'     => null,
			);

			$family_slug = isset( $arguments['family'] ) ? sanitize_key( $arguments['family'] ) : '';

			if ( '' === $family_slug || ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
				return $empty;
			}

			$path = WP_MCP_AI_PRO_PATH . self::REGISTRY_FILE;

			/** This filter is documented in includes/tools/ecommerce/class-wp-mcp-ai-pro-tool-print-product-match.php */
			$path = (string) apply_filters( 'wp_mcp_ai_pod_product_registry_path', $path );

			if ( ! is_readable( $path ) ) {
				return $empty;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local addon data file.
			$raw     = file_get_contents( $path );
			$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;

			if ( ! is_array( $decoded ) || empty( $decoded['families'] ) ) {
				return $empty;
			}

			$techniques = isset( $decoded['techniques'] ) ? $decoded['techniques'] : array();

			foreach ( $decoded['families'] as $family ) {
				if ( $family['family'] !== $family_slug ) {
					continue;
				}

				$placement_key = isset( $arguments['placement'] ) ? sanitize_key( $arguments['placement'] ) : $family['default_placement'];

				if ( ! isset( $family['placements'][ $placement_key ] ) ) {
					return $empty;
				}

				$placement = $family['placements'][ $placement_key ];
				$technique = isset( $placement['technique'] ) ? $placement['technique'] : '';
				$rules     = isset( $techniques[ $technique ] ) ? $techniques[ $technique ] : array();

				$placement['technique']      = $technique;
				$placement['alpha_required'] = isset( $rules['alpha_expected'] ) ? (bool) $rules['alpha_expected'] : false;

				return array(
					'family'        => $family['family'],
					'placement_key' => $placement_key,
					'placement'     => $placement,
				);
			}

			return $empty;
		}

		/**
		 * Detect whether the file carries an alpha channel.
		 *
		 * @param string $file Absolute file path.
		 * @param string $mime Detected MIME type.
		 * @return bool True when an alpha channel is present.
		 */
		private function detect_alpha( $file, $mime ) {
			if ( 'image/png' !== $mime ) {
				return false;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads only the IHDR header.
			$header = file_get_contents( $file, false, null, 0, 33 );

			if ( ! is_string( $header ) || strlen( $header ) < 26 ) {
				return false;
			}

			$colour_type = ord( $header[25] );

			// 4 = greyscale + alpha, 6 = truecolour + alpha, 3 = palette (may carry tRNS).
			return in_array( $colour_type, array( 4, 6, 3 ), true );
		}

		/**
		 * Explain why pixel analysis was unavailable.
		 *
		 * Distinguishes a missing GD extension from a file that GD could not
		 * decode, so a diagnostic never claims transparency is absent when the
		 * real cause is the image itself.
		 *
		 * @return string Human-readable reason.
		 */
		private function pixel_skip_reason() {
			if ( ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagecreatetruecolor' ) ) {
				return __( 'Pixel analysis requires the GD extension.', 'mcp-ai-wpoos-pro' );
			}

			return __( 'The image could not be decoded for pixel analysis.', 'mcp-ai-wpoos-pro' );
		}

		/**
		 * Sample the image for colour bands, opaque coverage and alpha bounding box.
		 *
		 * @param string $file      Absolute file path.
		 * @param string $mime      Detected MIME type.
		 * @param bool   $has_alpha Whether the file carries alpha.
		 * @return array|null Analysis array, or null when GD is unavailable.
		 */
		private function analyse_pixels( $file, $mime, $has_alpha ) {
			if ( ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagecreatetruecolor' ) ) {
				return null;
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A corrupt upload must fall through to the null return, not emit a warning.
			$image = ( 'image/png' === $mime ) ? @imagecreatefrompng( $file ) : @imagecreatefromjpeg( $file );

			if ( ! $image ) {
				return null;
			}

			$width  = imagesx( $image );
			$height = imagesy( $image );

			if ( $width < 1 || $height < 1 ) {
				imagedestroy( $image );
				return null;
			}

			$scale    = min( 1.0, self::SAMPLE_EDGE / max( $width, $height ) );
			$sample_w = max( 1, (int) round( $width * $scale ) );
			$sample_h = max( 1, (int) round( $height * $scale ) );

			/*
			 * Point-sample the source directly instead of copying into an
			 * intermediate truecolor canvas. imagecopyresized() is not
			 * alpha-aware in GD: it writes every sampled pixel as opaque, so a
			 * transparent master measured as a full-canvas bbox and its
			 * background counted as an extra ink. Reading the source at scaled
			 * coordinates keeps the alpha exact and skips a full copy.
			 */
			$step_x = $width / $sample_w;
			$step_y = $height / $sample_h;

			$bands = array();
			$total = 0;
			$drawn = 0;

			$min_x = $sample_w;
			$min_y = $sample_h;
			$max_x = -1;
			$max_y = -1;

			for ( $y = 0; $y < $sample_h; $y++ ) {
				$source_y = (int) floor( $y * $step_y );

				for ( $x = 0; $x < $sample_w; $x++ ) {
					++$total;

					$source_x = (int) floor( $x * $step_x );
					$rgba     = imagecolorat( $image, $source_x, $source_y );

					$alpha = ( $rgba >> 24 ) & 0x7F;

					if ( $has_alpha && $alpha > self::ALPHA_THRESHOLD ) {
						continue;
					}

					++$drawn;

					if ( $x < $min_x ) {
						$min_x = $x;
					}
					if ( $y < $min_y ) {
						$min_y = $y;
					}
					if ( $x > $max_x ) {
						$max_x = $x;
					}
					if ( $y > $max_y ) {
						$max_y = $y;
					}

					// Quantise to 4 bits per channel so antialiasing does not inflate the count.
					$key = ( ( $rgba >> 20 ) & 0x0F ) . ':' . ( ( $rgba >> 12 ) & 0x0F ) . ':' . ( ( $rgba >> 4 ) & 0x0F );

					$bands[ $key ] = isset( $bands[ $key ] ) ? ( $bands[ $key ] + 1 ) : 1;
				}
			}

			imagedestroy( $image );

			$colour_count = 0;

			if ( $drawn > 0 ) {
				$floor = (int) ceil( $drawn * self::COLOUR_SHARE_THRESHOLD );

				foreach ( $bands as $count ) {
					if ( $count >= $floor ) {
						++$colour_count;
					}
				}
			}

			$bbox = null;

			if ( $max_x >= 0 && $scale > 0 ) {
				$bbox = array(
					'x' => (int) round( $min_x / $scale ),
					'y' => (int) round( $min_y / $scale ),
					'w' => (int) round( ( $max_x - $min_x + 1 ) / $scale ),
					'h' => (int) round( ( $max_y - $min_y + 1 ) / $scale ),
				);
			}

			return array(
				'colour_count' => $colour_count,
				'coverage'     => ( $total > 0 ) ? round( $drawn / $total, 4 ) : 0.0,
				'bbox'         => $bbox,
			);
		}

		/**
		 * Convert a ratio label such as "5:6" to a float.
		 *
		 * @param string $ratio Ratio label.
		 * @return float Ratio, or 0.0 when unparseable.
		 */
		private function ratio_to_float( $ratio ) {
			$parts = explode( ':', (string) $ratio );

			if ( 2 !== count( $parts ) ) {
				return 0.0;
			}

			$width  = (float) $parts[0];
			$height = (float) $parts[1];

			if ( $height <= 0 ) {
				return 0.0;
			}

			return $width / $height;
		}

		/**
		 * Build a check row.
		 *
		 * @param string $id      Check id.
		 * @param string $label   Human label.
		 * @param string $status  pass, fail or skip.
		 * @param string $detail  Human explanation.
		 * @return array Check row.
		 */
		private function make_check( $id, $label, $status, $detail ) {
			return array(
				'id'     => $id,
				'label'  => $label,
				'status' => $status,
				'detail' => $detail,
			);
		}
	}
}
