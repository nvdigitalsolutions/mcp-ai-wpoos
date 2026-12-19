<?php
/**
 * Canvas composite export service.
 *
 * Shared by the REST export route and the `canvas_export` agent tool: renders
 * visible raster layers with GD, runs the Brand Lock contrast audit, writes the
 * composite manifest, embeds IPTC 2025.1 XMP, and signs the exact bytes it
 * stores in the Media Library.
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

if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Export' ) ) {
	/**
	 * Composite and provenance export pipeline.
	 */
	class NV_oOS_Media_Studio_Canvas_Export {

		/**
		 * Export a canvas document.
		 *
		 * @param int   $document_id Document id.
		 * @param int   $user_id     Acting user.
		 * @param array $args        Optional override_brand, override_reason, title.
		 * @return array|WP_Error
		 */
		public static function export( $document_id, $user_id, array $args = array() ) {
			if ( ! function_exists( 'imagecreatetruecolor' ) ) {
				return new WP_Error( 'nvoos_canvas_gd_missing', __( 'The GD extension is required for canvas export.', 'nvoos-media-studio' ), array( 'status' => 500 ) );
			}

			$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $document_id, $user_id );

			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}

			$document = $loaded['document'];
			$width    = isset( $document['canvas']['width'] ) ? absint( $document['canvas']['width'] ) : 0;
			$height   = isset( $document['canvas']['height'] ) ? absint( $document['canvas']['height'] ) : 0;

			if ( ! $width || ! $height ) {
				return new WP_Error( 'nvoos_canvas_invalid_canvas', __( 'The canvas has no dimensions.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			// Object-level check: every referenced raster layer and every reference
			// image must be readable by the acting user, or an uploader could
			// composite (and publish) another author's private media or fingerprint
			// it through the export manifest.
			if ( $user_id > 0 ) {
				$guarded = array();

				foreach ( (array) ( isset( $document['layers'] ) ? $document['layers'] : array() ) as $layer ) {
					if ( is_array( $layer ) && ! empty( $layer['source']['attachment_id'] ) ) {
						$guarded[] = absint( $layer['source']['attachment_id'] );
					}
				}

				foreach ( (array) ( isset( $document['references'] ) ? $document['references'] : array() ) as $reference ) {
					if ( is_array( $reference ) && ! empty( $reference['attachment_id'] ) ) {
						$guarded[] = absint( $reference['attachment_id'] );
					}
				}

				foreach ( array_unique( $guarded ) as $attachment_id ) {
					if ( $attachment_id > 0 && ! NV_oOS_Media_Studio_Access::can_read_attachment( $attachment_id, $user_id ) ) {
						return NV_oOS_Media_Studio_Access::attachment_forbidden( $attachment_id );
					}
				}
			}

			$memory_limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

			if ( $memory_limit > 0 && ( $width * $height * 5 ) > ( $memory_limit * 0.6 ) ) {
				return new WP_Error(
					'nvoos_canvas_export_memory',
					__( 'This canvas is too large for the available PHP memory. Raise memory_limit or export a smaller canvas.', 'nvoos-media-studio' ),
					array( 'status' => 500 )
				);
			}

			$brand_audit = NV_oOS_Media_Studio_Canvas_Brand::audit_document( $document );
			$override    = ! empty( $args['override_brand'] );
			$reason      = isset( $args['override_reason'] ) ? sanitize_textarea_field( (string) $args['override_reason'] ) : '';

			if ( ! empty( $brand_audit['failures'] ) && ! $override ) {
				return new WP_Error(
					'nvoos_canvas_contrast_failed',
					__( 'One or more text layers fail WCAG AA contrast. Adjust the colour or record an override reason.', 'nvoos-media-studio' ),
					array(
						'status' => 422,
						'audit'  => $brand_audit,
					)
				);
			}

			if ( ! empty( $brand_audit['failures'] ) && $override && '' === $reason ) {
				return new WP_Error( 'nvoos_canvas_override_reason_required', __( 'An override reason is required when exporting text that fails contrast.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			$render = self::render( $document );

			if ( is_wp_error( $render ) ) {
				return $render;
			}

			$title  = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : ( isset( $document['title'] ) ? sanitize_text_field( (string) $document['title'] ) : __( 'Canvas export', 'nvoos-media-studio' ) );
			$upload = wp_upload_bits( 'canvas-export-' . gmdate( 'Ymd-His' ) . '.png', null, $render['png'] );

			if ( ! empty( $upload['error'] ) ) {
				return new WP_Error( 'nvoos_canvas_export_failed', $upload['error'], array( 'status' => 500 ) );
			}

			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => 'image/png',
					'post_title'     => $title,
					'post_status'    => 'inherit',
					'post_author'    => absint( $user_id ),
				),
				$upload['file']
			);

			if ( is_wp_error( $attachment_id ) ) {
				wp_delete_file( $upload['file'] );
				return $attachment_id;
			}

			$provenance = NV_oOS_Media_Studio_Provenance::record_canvas_export(
				$attachment_id,
				$document,
				$render['ledger'],
				$user_id,
				array(
					'brand_audit' => $brand_audit,
					'override'    => $override ? array( 'reason' => $reason ) : null,
				)
			);

			$status = 'recorded';

			if ( ! empty( $provenance['c2pa_signed'] ) ) {
				$status = 'signed';
			} elseif ( ! empty( $provenance['xmp_embedded'] ) ) {
				$status = 'partial';
			}

			$document['provenance']['composite_manifest'] = $provenance['manifest'];
			$document['provenance']['brand_audit']        = $brand_audit;
			$document['provenance']['last_signed_export'] = array(
				'attachment_id'     => (int) $attachment_id,
				'url'               => wp_get_attachment_url( $attachment_id ),
				'sha256'            => $provenance['sha256'],
				'provenance_status' => $status,
				'c2pa_reason'       => $provenance['c2pa_reason'],
				'signed_at'         => gmdate( 'c' ),
			);

			$masters                      = isset( $document['graph']['masters'] ) && is_array( $document['graph']['masters'] ) ? $document['graph']['masters'] : array();
			$masters[]                    = array(
				'id'            => 'mst_' . wp_generate_uuid4(),
				'label'         => $title,
				'attachment_id' => (int) $attachment_id,
				'url'           => wp_get_attachment_url( $attachment_id ),
				'sha256'        => $provenance['sha256'],
				'created_at'    => gmdate( 'c' ),
			);
			$document['graph']['masters'] = array_slice( $masters, -10 );

			$saved    = NV_oOS_Media_Studio_Canvas_Document::save( $document_id, $document, $user_id, isset( $loaded['updated_at'] ) ? (string) $loaded['updated_at'] : '' );
			$warnings = $render['warnings'];

			if ( 'signed' !== $status ) {
				$warnings[] = 'service_declined' === $provenance['c2pa_reason']
					? __( 'The C2PA signer declined the export; IPTC disclosure was still written.', 'nvoos-media-studio' )
					: __( 'C2PA signing is not configured in this build; IPTC disclosure and the composite manifest were recorded.', 'nvoos-media-studio' );
			}

			if ( is_wp_error( $saved ) ) {
				$warnings[] = __( 'The export was stored but the canvas document could not be updated with its provenance.', 'nvoos-media-studio' );
			}

			return array(
				'attachment_id'     => (int) $attachment_id,
				'url'               => wp_get_attachment_url( $attachment_id ),
				'width'             => $width,
				'height'            => $height,
				'layers'            => $render['ledger'],
				'provenance_status' => $status,
				'manifest'          => $provenance['manifest'],
				'brand_audit'       => $brand_audit,
				'sha256'            => $provenance['sha256'],
				'warnings'          => $warnings,
			);
		}

		/**
		 * Render visible raster layers.
		 *
		 * @param array $document Canvas document.
		 * @return array|WP_Error
		 */
		protected static function render( array $document ) {
			$width  = absint( $document['canvas']['width'] );
			$height = absint( $document['canvas']['height'] );

			if ( $width < 1 || $height < 1 ) {
				return new WP_Error( 'nvoos_canvas_invalid_size', __( 'The canvas has no usable dimensions.', 'nvoos-media-studio' ), array( 'status' => 400 ) );
			}

			/**
			 * Filter the maximum number of pixels an export may allocate.
			 *
			 * Default 34 MP covers 8K (7680×4320 = 33.2 MP) with headroom.
			 *
			 * @param int $max_pixels Maximum width × height.
			 */
			$max_pixels = (int) apply_filters( 'nvoos_media_studio_max_pixels', 34000000 );

			if ( $max_pixels > 0 && ( $width * $height ) > $max_pixels ) {
				return new WP_Error(
					'nvoos_canvas_export_too_large',
					sprintf(
						/* translators: 1: width, 2: height, 3: maximum pixels */
						__( 'A %1$d×%2$d canvas exceeds the export limit of %3$s pixels. Reduce the canvas size or raise the limit with the nvoos_media_studio_max_pixels filter.', 'nvoos-media-studio' ),
						$width,
						$height,
						number_format_i18n( $max_pixels )
					),
					array( 'status' => 400 )
				);
			}

			$canvas = imagecreatetruecolor( $width, $height );

			if ( false === $canvas ) {
				return new WP_Error( 'nvoos_canvas_export_failed', __( 'The canvas could not be allocated.', 'nvoos-media-studio' ), array( 'status' => 500 ) );
			}

			imagealphablending( $canvas, true );
			imagesavealpha( $canvas, true );
			$transparent = imagecolorallocatealpha( $canvas, 0, 0, 0, 127 );
			imagefill( $canvas, 0, 0, $transparent );

			if ( isset( $document['canvas']['background'] ) && 'opaque' === $document['canvas']['background'] ) {
				$white = imagecolorallocate( $canvas, 255, 255, 255 );
				imagefill( $canvas, 0, 0, $white );
			}

			$ledger   = array();
			$warnings = array();

			foreach ( (array) $document['layers'] as $layer ) {
				if ( empty( $layer['visible'] ) || 'raster' !== $layer['type'] || empty( $layer['source']['attachment_id'] ) ) {
					continue;
				}

				$attachment_id = absint( $layer['source']['attachment_id'] );
				$mime          = (string) get_post_mime_type( $attachment_id );
				$file          = get_attached_file( $attachment_id );

				if ( 'image/svg+xml' === $mime ) {
					$warnings[] = sprintf(
						/* translators: %s: layer name */
						__( 'The SVG layer "%s" is skipped by the raster compositor; export the SVG separately for editable text.', 'nvoos-media-studio' ),
						isset( $layer['name'] ) ? sanitize_text_field( (string) $layer['name'] ) : ''
					);
					continue;
				}

				if ( ! $file || ! file_exists( $file ) ) {
					continue;
				}

				$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local attachment read.
				$image = false === $bytes ? false : @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort layer compositing.

				if ( false === $image ) {
					continue;
				}

				$transform = isset( $layer['transform'] ) && is_array( $layer['transform'] ) ? $layer['transform'] : array();
				$scale     = isset( $transform['scale'] ) ? max( 0.01, (float) $transform['scale'] ) : 1.0;
				$x         = isset( $transform['x'] ) ? (int) $transform['x'] : 0;
				$y         = isset( $transform['y'] ) ? (int) $transform['y'] : 0;
				$rotation  = isset( $transform['rotation'] ) ? (float) $transform['rotation'] : 0.0;
				$opacity   = isset( $layer['opacity'] ) ? max( 0, min( 1, (float) $layer['opacity'] ) ) : 1.0;

				$scaled = self::scale_image( $image, $scale );

				if ( false === $scaled ) {
					$scaled = $image;
				} elseif ( $scaled !== $image ) {
					imagedestroy( $image );
				}

				$image = $scaled;

				if ( 0.0 !== $rotation ) {
					$rotated = imagerotate( $image, -$rotation, $transparent );

					if ( false !== $rotated ) {
						imagedestroy( $image );
						$image = $rotated;
					}
				}

				$dest_w = imagesx( $image );
				$dest_h = imagesy( $image );
				$blend  = isset( $layer['blend'] ) ? sanitize_key( (string) $layer['blend'] ) : 'normal';

				if ( 'normal' !== $blend ) {
					$warnings[] = sprintf(
						/* translators: 1: blend mode, 2: layer name */
						__( 'Blend mode "%1$s" on layer "%2$s" is not supported by the GD compositor and was rendered normal.', 'nvoos-media-studio' ),
						$blend,
						isset( $layer['name'] ) ? sanitize_text_field( (string) $layer['name'] ) : ''
					);
				}

				if ( $opacity < 1 ) {
					imagecopymerge( $canvas, $image, $x, $y, 0, 0, $dest_w, $dest_h, (int) round( $opacity * 100 ) );
				} else {
					imagecopy( $canvas, $image, $x, $y, 0, 0, $dest_w, $dest_h );
				}

				imagedestroy( $image );

				$ledger[] = array(
					'layer_id'      => isset( $layer['id'] ) ? sanitize_text_field( (string) $layer['id'] ) : '',
					'attachment_id' => $attachment_id,
					'operation_id'  => isset( $layer['provenance']['operation_id'] ) ? sanitize_text_field( (string) $layer['provenance']['operation_id'] ) : '',
				);
			}

			ob_start();
			imagepng( $canvas );
			$png = ob_get_clean();
			imagedestroy( $canvas );

			if ( '' === $png ) {
				return new WP_Error( 'nvoos_canvas_export_failed', __( 'The canvas could not be rendered.', 'nvoos-media-studio' ), array( 'status' => 500 ) );
			}

			return array(
				'png'      => $png,
				'ledger'   => $ledger,
				'warnings' => $warnings,
			);
		}

		/**
		 * Rescale an image, preserving alpha.
		 *
		 * @param resource|\GdImage $image Source image.
		 * @param float             $scale Scale factor.
		 * @return resource|\GdImage|false
		 */
		protected static function scale_image( $image, $scale ) {
			if ( 1.0 === $scale ) {
				return $image;
			}

			$width  = max( 1, (int) round( imagesx( $image ) * $scale ) );
			$height = max( 1, (int) round( imagesy( $image ) * $scale ) );
			$scaled = imagecreatetruecolor( $width, $height );

			if ( false === $scaled ) {
				return false;
			}

			imagealphablending( $scaled, false );
			imagesavealpha( $scaled, true );
			$transparent = imagecolorallocatealpha( $scaled, 0, 0, 0, 127 );
			imagefill( $scaled, 0, 0, $transparent );
			imagecopyresampled( $scaled, $image, 0, 0, 0, 0, $width, $height, imagesx( $image ), imagesy( $image ) );
			imagealphablending( $scaled, true );

			return $scaled;
		}
	}
}
