<?php
/**
 * Image mask validation for Nano Banana hard-mask edits.
 *
 * Gemini Nano Banana 3 accepts a binary PNG mask tagged as the `mask`
 * reference. The API requires the mask to be lossless PNG, match the base
 * image's EXIF-oriented dimensions, and contain at least one editable (white)
 * pixel. The base itself must be opaque, at least 512 px on its shortest side,
 * within the 2K area budget, and no wider than 8:1.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 * @since     2026.12
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Image_Mask_Validator' ) ) {
	/**
	 * Validates a binary PNG mask against a base image before dispatch.
	 */
	class WP_MCP_AI_Image_Mask_Validator {

		/**
		 * Minimum base/mask side in pixels.
		 *
		 * @var int
		 */
		const MIN_SIDE = 512;

		/**
		 * Maximum base area in pixels (2048 x 2048, the 2K tier).
		 *
		 * @var int
		 */
		const MAX_AREA = 4194304;

		/**
		 * Maximum base aspect ratio (long side / short side).
		 *
		 * @var int
		 */
		const MAX_ASPECT = 8;

		/**
		 * Maximum mask file size in bytes.
		 *
		 * @var int
		 */
		const MAX_MASK_BYTES = 10485760;

		/**
		 * Validate a mask attachment against a base image.
		 *
		 * @param int    $mask_attachment_id Mask attachment id.
		 * @param string $base_data          Raw base image bytes.
		 * @param int    $user_id            Acting user id (0 for token auth).
		 * @return array|WP_Error {
		 *     @type int    $attachment_id Mask attachment id.
		 *     @type string $data          Raw PNG bytes.
		 *     @type string $mime_type     Always image/png.
		 *     @type int    $width         Mask width.
		 *     @type int    $height        Mask height.
		 *     @type string $hash          SHA-256 of the mask bytes.
		 * }
		 */
		public static function validate_attachment( $mask_attachment_id, $base_data, $user_id = 0 ) {
			$mask_attachment_id = absint( $mask_attachment_id );

			if ( ! $mask_attachment_id ) {
				return new WP_Error( 'wp_mcp_ai_invalid_mask', __( 'A mask attachment id is required.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			if ( $user_id && ! current_user_can( 'read_post', $mask_attachment_id ) ) {
				return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to access this mask.', 'mcp-ai-wpoos' ), array( 'status' => 403 ) );
			}

			$file_path = get_attached_file( $mask_attachment_id );

			if ( ! $file_path || ! file_exists( $file_path ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_mask', __( 'The mask attachment file does not exist.', 'mcp-ai-wpoos' ), array( 'status' => 404 ) );
			}

			$mime_type = get_post_mime_type( $mask_attachment_id );

			if ( 'image/png' !== $mime_type ) {
				return new WP_Error( 'wp_mcp_ai_invalid_mask', __( 'The mask must be a lossless PNG image.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$mask_data = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment read; WP_Filesystem is unavailable here.

			if ( false === $mask_data || '' === $mask_data ) {
				return new WP_Error( 'wp_mcp_ai_invalid_mask', __( 'The mask file could not be read.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			if ( strlen( $mask_data ) > self::MAX_MASK_BYTES ) {
				return new WP_Error( 'wp_mcp_ai_invalid_mask', __( 'The mask file is too large.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$base_dimensions = self::dimensions_from_string( $base_data, '' );

			if ( is_wp_error( $base_dimensions ) ) {
				return $base_dimensions;
			}

			$base_check = self::validate_base_dimensions( $base_dimensions['width'], $base_dimensions['height'] );

			if ( is_wp_error( $base_check ) ) {
				return $base_check;
			}

			if ( ! self::is_opaque( $base_data ) ) {
				return new WP_Error( 'wp_mcp_ai_base_transparent', __( 'The base image must be opaque for a hard-mask edit.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$mask_dimensions = self::dimensions_from_string( $mask_data, 'image/png' );

			if ( is_wp_error( $mask_dimensions ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_mask', __( 'The mask is not a readable PNG image.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			if ( (int) $mask_dimensions['width'] !== (int) $base_dimensions['width'] || (int) $mask_dimensions['height'] !== (int) $base_dimensions['height'] ) {
				return new WP_Error(
					'wp_mcp_ai_mask_dimension_mismatch',
					sprintf(
						/* translators: 1: mask width, 2: mask height, 3: base width, 4: base height */
						__( 'The mask is %1$dx%2$d but the base image is %3$dx%4$d. The mask must match the base dimensions exactly.', 'mcp-ai-wpoos' ),
						$mask_dimensions['width'],
						$mask_dimensions['height'],
						$base_dimensions['width'],
						$base_dimensions['height']
					),
					array( 'status' => 400 )
				);
			}

			if ( ! self::has_white_pixel( $mask_data ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_mask', __( 'The mask must contain at least one white (editable) pixel.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			return array(
				'attachment_id' => $mask_attachment_id,
				'data'          => $mask_data,
				'mime_type'     => 'image/png',
				'width'         => (int) $mask_dimensions['width'],
				'height'        => (int) $mask_dimensions['height'],
				'hash'          => hash( 'sha256', $mask_data ),
			);
		}

		/**
		 * Validate base image dimensions against the hard-mask budget.
		 *
		 * @param int $width  Width.
		 * @param int $height Height.
		 * @return true|WP_Error
		 */
		public static function validate_base_dimensions( $width, $height ) {
			$width  = absint( $width );
			$height = absint( $height );

			if ( $width < self::MIN_SIDE || $height < self::MIN_SIDE ) {
				return new WP_Error(
					'wp_mcp_ai_base_too_small',
					sprintf(
						/* translators: 1: minimum side, 2: width, 3: height */
						__( 'The base image must be at least %1$d px on its shortest side (received %2$dx%3$d).', 'mcp-ai-wpoos' ),
						self::MIN_SIDE,
						$width,
						$height
					),
					array( 'status' => 400 )
				);
			}

			if ( ( $width * $height ) > self::MAX_AREA ) {
				return new WP_Error( 'wp_mcp_ai_base_too_large', __( 'The base image exceeds the 2K hard-mask budget. Resize it to 2K or below before masking.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$short = min( $width, $height );
			$long  = max( $width, $height );

			if ( $short > 0 && ( $long / $short ) > self::MAX_ASPECT ) {
				return new WP_Error( 'wp_mcp_ai_base_aspect_too_wide', __( 'The base image aspect ratio exceeds 8:1.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			return true;
		}

		/**
		 * Read the EXIF-oriented dimensions of an image string.
		 *
		 * @param string $data Raw image bytes.
		 * @param string $mime MIME type hint.
		 * @return array|WP_Error {
		 *     @type int $width  Oriented width.
		 *     @type int $height Oriented height.
		 * }
		 */
		public static function dimensions_from_string( $data, $mime = '' ) {
			$size = @getimagesizefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesizefromstring warns on invalid data; callers return a typed error.

			if ( false === $size || empty( $size[0] ) || empty( $size[1] ) ) {
				return new WP_Error( 'wp_mcp_ai_invalid_image', __( 'The image data could not be decoded.', 'mcp-ai-wpoos' ), array( 'status' => 400 ) );
			}

			$width  = (int) $size[0];
			$height = (int) $size[1];
			$mime   = '' !== $mime ? $mime : ( isset( $size['mime'] ) ? $size['mime'] : '' );

			if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
				$orientation = self::read_jpeg_orientation( $data );

				if ( $orientation >= 5 && $orientation <= 8 ) {
					$temp   = $width;
					$width  = $height;
					$height = $temp;
				}
			}

			return array(
				'width'  => $width,
				'height' => $height,
			);
		}

		/**
		 * Read the EXIF orientation tag from JPEG bytes.
		 *
		 * @param string $data Raw JPEG bytes.
		 * @return int Orientation 1-8, or 1 when unavailable.
		 */
		protected static function read_jpeg_orientation( $data ) {
			$temp = wp_tempnam( 'nvoos-mask-base' );

			if ( ! $temp ) {
				return 1;
			}

			file_put_contents( $temp, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary file used only for EXIF parsing.

			$exif = @exif_read_data( $temp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- EXIF is optional.

			wp_delete_file( $temp );

			if ( ! is_array( $exif ) || empty( $exif['Orientation'] ) ) {
				return 1;
			}

			return (int) $exif['Orientation'];
		}

		/**
		 * Whether the image is fully opaque (sampled).
		 *
		 * @param string $data Raw image bytes.
		 * @return bool
		 */
		public static function is_opaque( $data ) {
			if ( ! function_exists( 'imagecreatefromstring' ) ) {
				return false;
			}

			$image = @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid data is handled by the false return.

			if ( false === $image ) {
				return false;
			}

			$width  = imagesx( $image );
			$height = imagesy( $image );
			$opaque = true;

			for ( $x = 0; $x < 16 && $opaque; $x++ ) {
				for ( $y = 0; $y < 16; $y++ ) {
					$px   = (int) ( ( $x + 0.5 ) * $width / 16 );
					$py   = (int) ( ( $y + 0.5 ) * $height / 16 );
					$px   = max( 0, min( $width - 1, $px ) );
					$py   = max( 0, min( $height - 1, $py ) );
					$rgba = imagecolorsforindex( $image, imagecolorat( $image, $px, $py ) );

					// GD's 7-bit alpha runs 0 (opaque) to 127 (fully transparent).
					// Only a pixel with any transparency makes the base unusable.
					if ( isset( $rgba['alpha'] ) && $rgba['alpha'] > 0 ) {
						$opaque = false;
						break;
					}
				}
			}

			imagedestroy( $image );

			return $opaque;
		}

		/**
		 * Whether the mask contains at least one white (editable) pixel.
		 *
		 * Sampled at a 64x64 grid plus the centre; a mask with a single
		 * sub-pixel edit is not a realistic use case.
		 *
		 * @param string $data Raw PNG bytes.
		 * @return bool
		 */
		public static function has_white_pixel( $data ) {
			if ( ! function_exists( 'imagecreatefromstring' ) ) {
				return false;
			}

			$image = @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid data is handled by the false return.

			if ( false === $image ) {
				return false;
			}

			$width  = imagesx( $image );
			$height = imagesy( $image );
			$found  = false;

			for ( $x = 0; $x < 64 && ! $found; $x++ ) {
				for ( $y = 0; $y < 64; $y++ ) {
					$px   = (int) ( ( $x + 0.5 ) * $width / 64 );
					$py   = (int) ( ( $y + 0.5 ) * $height / 64 );
					$px   = max( 0, min( $width - 1, $px ) );
					$py   = max( 0, min( $height - 1, $py ) );
					$rgba = imagecolorsforindex( $image, imagecolorat( $image, $px, $py ) );

					if ( isset( $rgba['red'] ) && $rgba['red'] > 127 ) {
						$found = true;
						break;
					}
				}
			}

			imagedestroy( $image );

			return $found;
		}
	}
}
