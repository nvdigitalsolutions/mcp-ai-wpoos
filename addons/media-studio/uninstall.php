<?php
/**
 * Uninstall handler.
 *
 * @package NV_oOS_Media_Studio
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'nvoos_media_studio_settings' );
delete_option( 'nvoos_media_studio_embed_page' );

// Remove Canvas Studio documents and queued operations.
$nvoos_media_studio_canvas_ids = get_posts(
	array(
		'post_type'      => 'nvoos_canvas',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	)
);

foreach ( $nvoos_media_studio_canvas_ids as $nvoos_media_studio_canvas_id ) {
	wp_delete_post( (int) $nvoos_media_studio_canvas_id, true );
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'nvoos-canvas' );
}
