<?php
/**
 * Resolution budget for a print master.
 *
 * A master can be 300 DPI by pixel count and still be soft: the information
 * ceiling is the source resolution divided by the printed width in inches.
 * Printful's file guidelines ask for at least 150 DPI at the print size for
 * apparel (300 for paper and fine detail) and warn against enlarging a small
 * image. Vectorising does not change that — VTracer traces the edges it is
 * given, so a traced 896 px render is still a 896 px render.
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

if ( ! class_exists( 'WP_MCP_AI_POD_Resolution' ) ) {
	/**
	 * Measures the effective resolution of a source at a target print size.
	 */
	class WP_MCP_AI_POD_Resolution {

		/**
		 * Minimum effective DPI for apparel print.
		 */
		const MIN_DPI = 150;

		/**
		 * Ideal effective DPI for apparel and paper.
		 */
		const IDEAL_DPI = 300;

		/**
		 * Enlargement beyond which the loss becomes visible on fabric.
		 */
		const MAX_UPSCALE = 2.0;

		/**
		 * Assess a source against the target render box.
		 *
		 * @param int $source_px Source width in pixels.
		 * @param int $target_px Rendered artwork width in pixels.
		 * @param int $dpi       DPI the target box is authored at.
		 * @param int $min_dpi   Minimum acceptable effective DPI.
		 * @return array Assessment with effective_dpi, upscale, status and passes.
		 */
		public static function assess( $source_px, $target_px, $dpi = self::IDEAL_DPI, $min_dpi = self::MIN_DPI ) {
			$source_px = max( 0, (int) $source_px );
			$target_px = max( 0, (int) $target_px );
			$dpi       = max( 1, (int) $dpi );
			$min_dpi   = max( 1, (int) $min_dpi );

			$art_in        = ( $target_px > 0 ) ? ( $target_px / $dpi ) : 0.0;
			$effective_dpi = ( $art_in > 0 ) ? ( $source_px / $art_in ) : 0.0;
			$upscale       = ( $source_px > 0 ) ? ( $target_px / $source_px ) : 0.0;
			$max_art_in    = ( $source_px > 0 ) ? ( $source_px / $min_dpi ) : 0.0;

			if ( $effective_dpi >= self::IDEAL_DPI ) {
				$status = 'pass';
			} elseif ( $effective_dpi >= $min_dpi ) {
				$status = 'warn';
			} else {
				$status = 'fail';
			}

			return array(
				'source_px'     => $source_px,
				'target_px'     => $target_px,
				'dpi'           => $dpi,
				'art_in'        => round( $art_in, 2 ),
				'effective_dpi' => round( $effective_dpi, 1 ),
				'upscale'       => round( $upscale, 2 ),
				'max_art_in'    => round( $max_art_in, 2 ),
				'min_dpi'       => $min_dpi,
				'status'        => $status,
				'passes'        => ( $effective_dpi >= $min_dpi ),
			);
		}

		/**
		 * The widest this source can print at a given effective DPI.
		 *
		 * @param int $source_px Source width in pixels.
		 * @param int $dpi       Target DPI.
		 * @return float Width in inches, or 0 when the source is unusable.
		 */
		public static function max_art_inches( $source_px, $dpi = self::MIN_DPI ) {
			$source_px = max( 0, (int) $source_px );
			$dpi       = max( 1, (int) $dpi );

			return $source_px > 0 ? round( $source_px / $dpi, 2 ) : 0.0;
		}
	}
}
