<?php
/**
 * Local mask validation for the Canvas Studio surface.
 *
 * Used when the NV oOS base plugin — and therefore its image mask validator —
 * is not present, so a standalone Media Studio install never accepts an empty
 * or mis-sized mask.
 *
 * @package NV_oOS_Media_Studio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Structural PNG mask validation.
 *
 * @since 0.8.1
 */
class NV_oOS_Media_Studio_Mask_Validator {

	/**
	 * Whether pixel sampling is possible on this host.
	 *
	 * When GD is unavailable the validator still enforces the structural rules
	 * (PNG, dimensions, aspect ratio) but cannot measure coverage.
	 *
	 * @return bool
	 */
	public static function can_sample_pixels() {
		return function_exists( 'imagecreatefromstring' ) && function_exists( 'imagecolorat' );
	}

	/**
	 * Validate a mask PNG against an optional base image.
	 *
	 * Rules:
	 *  - readable PNG;
	 *  - dimensions identical to the base image when a base is supplied;
	 *  - patch aspect ratio no worse than 8:1;
	 *  - at least one non-transparent pixel (a fully opaque mask is allowed —
	 *    "edit the whole image" is a valid operation).
	 *
	 * @param string $file    Absolute mask path.
	 * @param string $bytes   Raw PNG bytes.
	 * @param int    $base_id Base image attachment ID (0 when unknown).
	 * @return array|WP_Error Array{validator:string,coverage:float|null} on success.
	 */
	public static function validate( $file, $bytes, $base_id = 0 ) {
		$base_id = absint( $base_id );

		$size = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort metadata read.

		if ( ! is_array( $size ) || ! isset( $size[0], $size[1], $size[2] ) || IMAGETYPE_PNG !== (int) $size[2] ) {
			return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask is not a readable PNG.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		$width  = (int) $size[0];
		$height = (int) $size[1];

		if ( $width < 1 || $height < 1 ) {
			return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask has no usable dimensions.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		$long_edge  = max( $width, $height );
		$short_edge = max( 1, min( $width, $height ) );

		if ( ( $long_edge / $short_edge ) > 8 ) {
			return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask is too narrow to be a useful edit region.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		if ( $base_id > 0 ) {
			$base_file = get_attached_file( $base_id );
			$base_size = $base_file && file_exists( $base_file ) ? @getimagesize( $base_file ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort metadata read.

			if ( ! is_array( $base_size ) || ! isset( $base_size[0], $base_size[1] ) ) {
				return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The base image could not be read for mask validation.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			if ( (int) $base_size[0] !== $width || (int) $base_size[1] !== $height ) {
				return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask dimensions must match the base image.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}
		}

		if ( ! self::can_sample_pixels() ) {
			// Structural checks only — the host has no GD to sample pixels.
			return array(
				'validator' => 'structural',
				'coverage'  => null,
			);
		}

		$image = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Rejects invalid PNG payloads.

		if ( false === $image ) {
			return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask could not be decoded.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		if ( function_exists( 'imageistruecolor' ) && function_exists( 'imagepalettetotruecolor' ) && ! imageistruecolor( $image ) ) {
			imagepalettetotruecolor( $image );
		}

		$step_x  = max( 1, (int) ceil( $width / 64 ) );
		$step_y  = max( 1, (int) ceil( $height / 64 ) );
		$masked  = 0;
		$sampled = 0;

		for ( $y = 0; $y < $height; $y += $step_y ) {
			for ( $x = 0; $x < $width; $x += $step_x ) {
				$rgba  = imagecolorat( $image, $x, $y );
				$alpha = ( $rgba >> 24 ) & 0x7F;
				++$sampled;

				if ( $alpha < 127 ) {
					++$masked;
				}
			}
		}

		imagedestroy( $image );

		if ( 0 === $masked ) {
			return new WP_Error( 'nvoos_canvas_invalid_mask', __( 'The mask is empty — draw at least one edit region before saving.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
		}

		return array(
			'validator' => 'local',
			'coverage'  => $sampled > 0 ? ( $masked / $sampled ) : null,
		);
	}
}
