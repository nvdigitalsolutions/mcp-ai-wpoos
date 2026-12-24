<?php
/**
 * Robotics Mathematics Pro Toolkit — Deterministic SVG Plot Service.
 *
 * Renders a trajectory, coordinate frames or point cloud as SVG using only
 * numeric coordinates. No AI, no external service.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-standards.php';

/**
 * Deterministic SVG rendering for robotics maths results.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Plot_Service {

	/**
	 * Render a plot.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function plot( array $args ) {
		$kind = isset( $args['kind'] ) ? (string) $args['kind'] : 'trajectory';
		if ( ! in_array( $kind, WP_MCP_AI_Robotics_Math_Standards::PLOT_KINDS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown plot kind.', 'mcp-ai-wpoos-pro' ) );
		}
		$width  = isset( $args['width'] ) ? max( 64, absint( $args['width'] ) ) : 640;
		$height = isset( $args['height'] ) ? max( 64, absint( $args['height'] ) ) : 400;
		$width  = min( $width, 4096 );
		$height = min( $height, 4096 );

		$data = isset( $args['data'] ) && is_array( $args['data'] ) ? $args['data'] : array();

		if ( 'trajectory' === $kind ) {
			$svg = self::render_trajectory( $data, $width, $height );
		} elseif ( 'points' === $kind ) {
			$svg = self::render_points( $data, $width, $height );
		} else {
			$svg = self::render_frames( $data, $width, $height );
		}

		if ( is_wp_error( $svg ) ) {
			return $svg;
		}

		$out = array(
			'success'     => true,
			'svg'         => $svg,
			'mime'        => 'image/svg+xml',
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);

		if ( ! empty( $args['attach'] ) && function_exists( 'wp_upload_bits' ) && function_exists( 'wp_insert_attachment' ) ) {
			$upload = wp_upload_bits( 'robo-math-plot-' . wp_generate_password( 8, false ) . '.svg', null, $svg );
			if ( ! empty( $upload['file'] ) ) {
				$attachment_id = wp_insert_attachment(
					array(
						'post_mime_type' => 'image/svg+xml',
						'post_title'     => 'RoboMath plot',
						'post_status'    => 'inherit',
					),
					$upload['file']
				);
				if ( ! is_wp_error( $attachment_id ) ) {
					$out['attachment_id'] = (int) $attachment_id;
				}
			}
		}

		return $out;
	}

	/**
	 * Render a trajectory (pos vs t) as SVG.
	 *
	 * @param array $data   Trajectory data.
	 * @param int   $width  Width.
	 * @param int   $height Height.
	 * @return string|WP_Error
	 */
	private static function render_trajectory( array $data, $width, $height ) {
		$samples = isset( $data['samples'] ) && is_array( $data['samples'] ) ? $data['samples'] : array();
		if ( empty( $samples ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Trajectory data has no samples.', 'mcp-ai-wpoos-pro' ) );
		}
		// Extract first position component over time.
		$points = array();
		foreach ( $samples as $s ) {
			if ( ! isset( $s['t'], $s['pos'] ) || ! is_array( $s['pos'] ) ) {
				continue;
			}
			$points[] = array( (float) $s['t'], (float) $s['pos'][0] );
		}
		if ( empty( $points ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Trajectory samples lack t/pos.', 'mcp-ai-wpoos-pro' ) );
		}

		return self::line_svg( $points, $width, $height );
	}

	/**
	 * Render a scatter of points as SVG.
	 *
	 * @param array $data   Points data.
	 * @param int   $width  Width.
	 * @param int   $height Height.
	 * @return string|WP_Error
	 */
	private static function render_points( array $data, $width, $height ) {
		$raw    = isset( $data['points'] ) && is_array( $data['points'] ) ? $data['points'] : array();
		$points = array();
		foreach ( $raw as $p ) {
			if ( is_array( $p ) && count( $p ) >= 2 ) {
				$points[] = array( (float) $p[0], (float) $p[1] );
			}
		}
		if ( empty( $points ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'No points to plot.', 'mcp-ai-wpoos-pro' ) );
		}

		$bounds = self::bounds( $points );
		$pad    = 20;
		$sx     = ( $width - 2 * $pad ) / max( 1.0e-9, $bounds['max_x'] - $bounds['min_x'] );
		$sy     = ( $height - 2 * $pad ) / max( 1.0e-9, $bounds['max_y'] - $bounds['min_y'] );
		$out    = self::svg_open( $width, $height );
		foreach ( $points as $p ) {
			$x    = $pad + ( $p[0] - $bounds['min_x'] ) * $sx;
			$y    = $height - $pad - ( $p[1] - $bounds['min_y'] ) * $sy;
			$out .= '<circle cx="' . self::n( $x ) . '" cy="' . self::n( $y ) . '" r="3" fill="#2563eb" />';
		}
		$out .= '</svg>';

		return $out;
	}

	/**
	 * Render coordinate frames as SVG (origin + axis lines).
	 *
	 * @param array $data   Frames data.
	 * @param int   $width  Width.
	 * @param int   $height Height.
	 * @return string|WP_Error
	 */
	private static function render_frames( array $data, $width, $height ) {
		$frames = isset( $data['frames'] ) && is_array( $data['frames'] ) ? $data['frames'] : array();
		if ( empty( $frames ) ) {
			// Fall back to a single identity frame.
			$frames = array( array( 'origin' => array( 0, 0, 0 ) ) );
		}
		$out = self::svg_open( $width, $height );
		$cx  = $width / 2.0;
		$cy  = $height / 2.0;
		$len = min( $width, $height ) * 0.3;
		foreach ( $frames as $frame ) {
			$o    = isset( $frame['origin'] ) && is_array( $frame['origin'] ) ? $frame['origin'] : array( 0, 0, 0 );
			$ox   = $cx + (float) $o[0] * 50.0;
			$oy   = $cy - (float) ( isset( $o[1] ) ? $o[1] : 0.0 ) * 50.0;
			$out .= '<line x1="' . self::n( $ox ) . '" y1="' . self::n( $oy ) . '" x2="' . self::n( $ox + $len ) . '" y2="' . self::n( $oy ) . '" stroke="#dc2626" stroke-width="2" />';
			$out .= '<line x1="' . self::n( $ox ) . '" y1="' . self::n( $oy ) . '" x2="' . self::n( $ox ) . '" y2="' . self::n( $oy - $len ) . '" stroke="#16a34a" stroke-width="2" />';
			$out .= '<circle cx="' . self::n( $ox ) . '" cy="' . self::n( $oy ) . '" r="3" fill="#111827" />';
		}
		$out .= '</svg>';

		return $out;
	}

	/**
	 * Build a line-chart SVG from [x, y] points.
	 *
	 * @param array $points [x, y] pairs.
	 * @param int   $width  Width.
	 * @param int   $height Height.
	 * @return string
	 */
	private static function line_svg( array $points, $width, $height ) {
		$bounds = self::bounds( $points );
		$pad    = 20;
		$sx     = ( $width - 2 * $pad ) / max( 1.0e-9, $bounds['max_x'] - $bounds['min_x'] );
		$sy     = ( $height - 2 * $pad ) / max( 1.0e-9, $bounds['max_y'] - $bounds['min_y'] );
		$out    = self::svg_open( $width, $height );
		$coords = array();
		foreach ( $points as $p ) {
			$x        = $pad + ( $p[0] - $bounds['min_x'] ) * $sx;
			$y        = $height - $pad - ( $p[1] - $bounds['min_y'] ) * $sy;
			$coords[] = self::n( $x ) . ',' . self::n( $y );
		}
		$out .= '<polyline fill="none" stroke="#2563eb" stroke-width="2" points="' . implode( ' ', $coords ) . '" />';
		$out .= '</svg>';

		return $out;
	}

	/**
	 * Compute drawing bounds.
	 *
	 * @param array $points [x, y] pairs.
	 * @return array{min_x:float,max_x:float,min_y:float,max_y:float}
	 */
	private static function bounds( array $points ) {
		$min_x = INF;
		$max_x = -INF;
		$min_y = INF;
		$max_y = -INF;
		foreach ( $points as $p ) {
			$min_x = min( $min_x, $p[0] );
			$max_x = max( $max_x, $p[0] );
			$min_y = min( $min_y, $p[1] );
			$max_y = max( $max_y, $p[1] );
		}

		return array(
			'min_x' => $min_x,
			'max_x' => $max_x,
			'min_y' => $min_y,
			'max_y' => $max_y,
		);
	}

	/**
	 * SVG header.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string
	 */
	private static function svg_open( $width, $height ) {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . (int) $width . ' ' . (int) $height . '" width="' . (int) $width . '" height="' . (int) $height . '">';
	}

	/**
	 * Format a number for SVG.
	 *
	 * @param float $n Number.
	 * @return string
	 */
	private static function n( $n ) {
		return rtrim( rtrim( number_format( (float) $n, 2, '.', '' ), '0' ), '.' );
	}
}
