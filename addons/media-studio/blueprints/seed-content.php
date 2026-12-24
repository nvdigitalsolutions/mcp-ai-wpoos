<?php
/**
 * Media Studio Playground demo — seed content for the NV oOS Media Studio
 * WordPress Playground blueprint.
 *
 * This file is EMBEDDED into the blueprint's runPHP step by
 * bin/generate-media-studio-blueprint.php, which strips the opening <?php
 * tag. It must therefore stay a self-contained snippet:
 *
 *   - No namespace, no Composer dependencies, no closing ?> tag.
 *   - WordPress functions only (it runs right after wp-load).
 *   - Idempotent: guarded by the nvoos_ms_demo_seeded option.
 *
 * The demo is local-first and honest: one canvas document (1800x1200), one
 * raster layer rendered from a small flat-colour PNG written into the
 * uploads folder, one text layer, and a published page that embeds ONLY the
 * [nvoos_media_studio_app] shortcode in canvas-studio mode. No AI provider,
 * no API key, no remote call — exactly the plugin's zero-setup workflow.
 *
 * @package NV_oOS_Media_Studio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ensure the plugin is loaded and active before the demo code runs.
 *
 * Over-complete on purpose: the wp.org Live Preview may install the plugin
 * without activating it, and a standalone demo could skip the install step.
 *
 * @return bool True when the canvas document class is available.
 */
function nvoos_ms_demo_ensure_plugin_active(): bool {
	if ( class_exists( 'NV_oOS_Media_Studio_Canvas_Document' ) ) {
		return true;
	}

	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$plugin_slug = 'nvoos-media-studio/nvoos-media-studio.php';

	if ( ! is_plugin_active( $plugin_slug ) ) {
		$activated = activate_plugin( $plugin_slug );
		unset( $activated );
	}

	if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Document' ) ) {
		$plugin_file = WP_PLUGIN_DIR . '/' . $plugin_slug;
		if ( file_exists( $plugin_file ) ) {
			include_once $plugin_file;
		}
	}

	return class_exists( 'NV_oOS_Media_Studio_Canvas_Document' );
}

/**
 * Write a small flat-colour PNG into the uploads folder and attach it.
 *
 * Flat colour only (no GD text/shape calls) so the demo renders identically
 * on every Playground build. Returns 0 when no image library is available.
 *
 * @param string $filename Desired file name.
 * @param int    $r        Red channel 0-255.
 * @param int    $g        Green channel 0-255.
 * @param int    $b        Blue channel 0-255.
 * @param int    $width    Pixel width.
 * @param int    $height   Pixel height.
 * @return int Attachment ID, or 0 on failure.
 */
function nvoos_ms_demo_create_image( string $filename, int $r, int $g, int $b, int $width, int $height ): int {
	$upload = wp_upload_bits( $filename, null, '' );

	if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
		return 0;
	}

	$created = false;

	if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) ) {
		$im     = imagecreatetruecolor( $width, $height );
		$colour = imagecolorallocate( $im, $r, $g, $b );
		imagefilledrectangle( $im, 0, 0, $width - 1, $height - 1, $colour );
		$created = (bool) imagepng( $im, $upload['file'] );
		imagedestroy( $im );
	}

	if ( ! $created ) {
		wp_delete_file( $upload['file'] );
		return 0;
	}

	$attachment_id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => 'Media Studio demo backdrop',
			'post_status'    => 'inherit',
			'post_author'    => 1,
		),
		$upload['file']
	);

	if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
		return 0;
	}

	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	wp_update_attachment_metadata(
		$attachment_id,
		wp_generate_attachment_metadata( $attachment_id, $upload['file'] )
	);

	return (int) $attachment_id;
}

/**
 * Seed the demo content once.
 *
 * @return void
 */
function nvoos_ms_demo_seed(): void {
	if ( get_option( 'nvoos_ms_demo_seeded' ) ) {
		return;
	}

	if ( ! nvoos_ms_demo_ensure_plugin_active() ) {
		update_option( 'nvoos_ms_demo_result', array( 'seeded' => false, 'reason' => 'plugin-unavailable' ) );
		return;
	}

	$attachment_id = nvoos_ms_demo_create_image( 'nvoos-media-studio-demo-backdrop.png', 226, 240, 238, 1800, 1200 );

	$args = array(
		'title'      => 'Media Studio demo canvas',
		'width'      => 1800,
		'height'     => 1200,
		'background' => 'opaque',
	);

	$created = NV_oOS_Media_Studio_Canvas_Document::create( $args, 1 );

	if ( is_wp_error( $created ) ) {
		update_option( 'nvoos_ms_demo_result', array( 'seeded' => false, 'reason' => $created->get_error_code() ) );
		return;
	}

	$document_id = (int) $created['id'];
	$document    = $created['document'];

	// A raster layer plus a headline layer so the canvas is not empty.
	if ( $attachment_id > 0 ) {
		$url = wp_get_attachment_url( $attachment_id );

		$document['layers'][] = array(
			'id'        => 'layer_demo_backdrop',
			'type'      => 'raster',
			'name'      => 'Backdrop',
			'source'    => array(
				'attachment_id' => $attachment_id,
				'url'           => $url ? $url : '',
				'mime'          => 'image/png',
				'width'         => 1800,
				'height'        => 1200,
			),
			'transform' => array(
				'x'        => 0,
				'y'        => 0,
				'scale'    => 1,
				'rotation' => 0,
			),
			'opacity'   => 1,
			'blend'     => 'normal',
			'visible'   => true,
			'locked'    => false,
		);

		$document['references'][] = array(
			'attachment_id' => $attachment_id,
			'url'           => $url ? $url : '',
			'title'         => 'Demo backdrop',
		);
	}

	$document['layers'][] = array(
		'id'        => 'layer_demo_headline',
		'type'      => 'text',
		'name'      => 'Headline',
		'text'      => array(
			'content' => 'In your own world.',
			'font'    => 'Georgia',
			'size'    => 96,
			'color'   => '#0f172a',
			'align'   => 'left',
		),
		'transform' => array(
			'x'        => 120,
			'y'        => 140,
			'scale'    => 1,
			'rotation' => 0,
		),
		'opacity'   => 1,
		'blend'     => 'normal',
		'visible'   => true,
		'locked'    => false,
	);

	update_post_meta( $document_id, NV_oOS_Media_Studio_Canvas_Document::META_KEY, $document );

	// A published page that embeds ONLY the shortcode, then set it as the front page.
	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Media Studio Demo',
			'post_content' => '[nvoos_media_studio_app mode="canvas-studio" document_id="' . $document_id . '"]',
			'post_author'  => 1,
		)
	);

	if ( ! is_wp_error( $page_id ) && $page_id ) {
		update_option( 'nvoos_media_studio_embed_page', (int) $page_id, false );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', (int) $page_id );
	}

	update_option( 'nvoos_ms_demo_seeded', 1 );
	update_option(
		'nvoos_ms_demo_result',
		array(
			'seeded'      => true,
			'document_id' => $document_id,
			'attachment'  => $attachment_id,
			'page_id'     => is_wp_error( $page_id ) ? 0 : (int) $page_id,
		)
	);
}

nvoos_ms_demo_seed();
