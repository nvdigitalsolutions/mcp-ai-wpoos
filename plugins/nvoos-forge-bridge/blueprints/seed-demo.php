<?php
/**
 * Forge Bridge Playground demo — seed snippet.
 *
 * This file is EMBEDDED into the blueprint's runPHP step by
 * bin/generate-forge-bridge-blueprint.php, which strips the opening <?php
 * tag. It must therefore stay a self-contained snippet:
 *
 *   - No namespace, no Composer dependencies, no closing ?> tag.
 *   - WordPress functions only (it runs right after wp-load).
 *   - Idempotent: guarded by the nvoos_forge_bridge_demo_seeded option.
 *
 * The demo is local-first and honest. It pre-fills the settings page in a
 * realistic configured state, seeds demo content, and installs a demo
 * mu-plugin (written by the blueprint's writeFile step) that:
 *
 *   1. intercepts the two outbound demo URLs — the GitHub dispatches POST and
 *      the managed-frontend revalidate POST — so the preview never contacts
 *      an external service, and records each captured call for display;
 *   2. renders the [nvoos_forge_console] front-end page, which exercises the
 *      public REST surface live (health, gate, redirects, preview tokens,
 *      the signed inbound rebuild trigger, and the forms origin gate).
 *
 * Ordering matters: every watched option (blogname/blogdescription) and every
 * seeded post is written BEFORE the rebuild switch is enabled, so seeding
 * itself never queues a dispatch. The debounce transient is cleared last.
 *
 * @package NvoosForgeBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Demo GitHub dispatches URL.
 *
 * Matched exactly by the demo mu-plugin's pre_http_request interceptor.
 */
const NVOOS_FORGE_DEMO_REBUILD_URL = 'https://api.github.com/repos/nvdigitalsolutions/forge-demo-site/dispatches';

/**
 * Demo managed-frontend revalidate URL.
 *
 * Matched exactly by the demo mu-plugin's pre_http_request interceptor.
 */
const NVOOS_FORGE_DEMO_REVALIDATE_URL = 'https://demo.example.com/api/revalidate';

/**
 * Ensure the plugin is loaded and active before the demo code runs.
 *
 * The wp.org Live Preview installs the plugin WITHOUT activating it, so the
 * seed must activate it itself — otherwise the first reference to a plugin
 * class fatals with "Class not found". The standalone demo installs with
 * activate=true, making this a no-op there. When activation is unavailable,
 * the plugin file is loaded directly as a fallback.
 *
 * @return void
 */
function nvoos_forge_bridge_demo_ensure_active(): void {
	if ( class_exists( 'NvoosForgeBridge\\Settings' ) ) {
		return;
	}
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$basename = 'nvoos-forge-bridge/nvoos-forge-bridge.php';
	if ( ! is_plugin_active( $basename ) ) {
		$activated = activate_plugin( $basename );
		if ( is_wp_error( $activated ) && ! class_exists( 'NvoosForgeBridge\\Settings' ) ) {
			$plugin_file = WP_PLUGIN_DIR . '/' . $basename;
			if ( file_exists( $plugin_file ) ) {
				include_once $plugin_file;
			}
		}
	}
}

/**
 * Switch the site to pretty permalinks so /bridge-console/ resolves.
 *
 * Fresh Playground installs use plain permalinks; a seeded page slug 404s
 * on its pretty URL until the rewrite rules are flushed.
 *
 * @return void
 */
function nvoos_forge_bridge_demo_set_permalinks(): void {
	// Demo sites should read like the forged frontends they describe.
	if ( '/%postname%/' !== (string) get_option( 'permalink_structure', '' ) ) {
		update_option( 'permalink_structure', '/%postname%/' );
	}
	flush_rewrite_rules();
}

/**
 * Create the demo posts.
 *
 * Three ordinary posts so a visitor can edit one and watch a debounced,
 * HMAC-signed dispatch fire (captured by the demo interceptor, never sent).
 *
 * @return void
 */
function nvoos_forge_bridge_demo_create_posts(): void {
	$posts = array(
		'spring-drop-lands-friday' => array(
			'title'   => 'Spring drop lands Friday',
			'content' => '<p>The new collection goes live on Friday at 09:00. Publishing this post is the entire workflow: the bridge debounces the save, signs one repository_dispatch, and the forged frontend rebuilds itself.</p>',
		),
		'inside-the-forge'         => array(
			'title'   => 'Inside the forge: previews before publish',
			'content' => '<p>Preview tokens are single-use and expire in fifteen minutes. The build pipeline exchanges one for a preview cookie, renders the unpublished entry, and the token is spent — a leaked URL stops working on the second request.</p>',
		),
		'url-hygiene-on-cutover'   => array(
			'title'   => 'URL hygiene on cutover day',
			'content' => '<p>Every legacy URL was mapped before DNS moved. The redirect export normalizes the rules already stored by Redirection into the static host\'s _redirects file, so old links keep landing on the right page.</p>',
		),
	);

	foreach ( $posts as $slug => $post ) {
		if ( get_page_by_path( $slug, OBJECT, 'post' ) ) {
			continue;
		}
		wp_insert_post(
			array(
				'post_title'   => $post['title'],
				'post_name'    => $slug,
				'post_content' => $post['content'],
				'post_status'  => 'publish',
				'post_type'    => 'post',
			)
		);
	}
}

/**
 * Create the live API console page.
 *
 * The page content is ONLY the shortcode: a literal shortcode inside <code>
 * tags still executes, and any extra prose would confuse the embed.
 *
 * @return int Page ID (0 when creation failed).
 */
function nvoos_forge_bridge_demo_create_console_page(): int {
	$existing = get_page_by_path( 'bridge-console', OBJECT, 'page' );
	if ( $existing ) {
		return (int) $existing->ID;
	}

	$page_id = (int) wp_insert_post(
		array(
			'post_title'   => 'Forge Bridge — Live console',
			'post_name'    => 'bridge-console',
			'post_content' => '[nvoos_forge_console]',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		)
	);

	// Twenty Twenty-Five ships a title-less page template; use it when present
	// so the console can own the page header.
	if ( $page_id > 0 && is_file( get_stylesheet_directory() . '/templates/page-no-title.html' ) ) {
		update_post_meta( $page_id, '_wp_page_template', 'page-no-title.html' );
	}

	return $page_id;
}

/**
 * Ensure Redirection's own tables exist before seeding rules.
 *
 * The install step activates Redirection, but its schema is created by the
 * plugin's upgrade routine on an admin request - not on activation. Calling
 * the shipped installer directly (idempotent: CREATE TABLE IF NOT EXISTS)
 * gives the demo its rules on the first front-end request. Every symbol is
 * guarded: on a future Redirection release this becomes a no-op and the
 * export simply returns an empty list.
 *
 * @return void
 */
function nvoos_forge_bridge_demo_prepare_redirection(): void {
	if ( ! class_exists( '\\Redirection\\Database\\Schema\\Latest' ) ) {
		return;
	}
	try {
		$schema = new \Redirection\Database\Schema\Latest();
		$schema->install();
	} catch ( \Throwable $e ) {
		// Demo-only convenience; the export degrades to an empty list.
		unset( $e );
	}
}

/**
 * Seed a few Redirection rules so the export has something to return.
 *
 * Defensive by design: the demo installs Redirection from wp.org, but its
 * table shape is third-party and may drift. Columns are detected first; if
 * the table or the required columns are missing, the seed skips quietly and
 * the export simply returns an empty (but valid) list.
 *
 * @return void
 */
function nvoos_forge_bridge_demo_seed_redirects(): void {
	global $wpdb;

	$items  = $wpdb->prefix . 'redirection_items';
	$groups = $wpdb->prefix . 'redirection_groups';

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- third-party table names from $wpdb->prefix + a fixed suffix; this is a one-shot seed.
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $items ) );
	if ( ! $exists ) {
		return;
	}

	$columns = $wpdb->get_col( "DESCRIBE {$items}", 0 );
	if ( ! is_array( $columns ) ) {
		return;
	}

	$required = array( 'url', 'status', 'action_type', 'action_code', 'action_data' );
	foreach ( $required as $column ) {
		if ( ! in_array( $column, $columns, true ) ) {
			return;
		}
	}

	$group_id = 1;
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $groups ) ) ) {
		$found = $wpdb->get_var( "SELECT id FROM {$groups} WHERE status = 'enabled' ORDER BY id ASC LIMIT 1" );
		if ( null !== $found && '' !== $found ) {
			$group_id = (int) $found;
		}
	}

	$rules = array(
		array( '/old-blog/', 'https://forge-demo-site.example.com/blog/', 301 ),
		array( '/spring-lookbook/', 'https://forge-demo-site.example.com/lookbook/spring/', 301 ),
		array( '/pricing-old/', 'https://forge-demo-site.example.com/pricing/', 302 ),
		array( '/legacy/(.*)', 'https://forge-demo-site.example.com/archive/', 301 ),
	);

	foreach ( $rules as $rule ) {
		list( $source, $target, $code ) = $rule;

		$seen = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$items} WHERE url = %s LIMIT 1", $source ) );
		if ( null !== $seen && '' !== $seen ) {
			continue;
		}

		$row = array(
			'url'         => $source,
			'status'      => 'enabled',
			'action_type' => 'url',
			'action_code' => $code,
			'action_data' => wp_json_encode( array( 'url' => $target ) ),
			'group_id'    => $group_id,
		);

		if ( in_array( 'regex', $columns, true ) ) {
			$row['regex'] = 0 === strpos( $source, '/legacy/(.*)' ) ? 1 : 0;
		}
		if ( in_array( 'match_type', $columns, true ) ) {
			$row['match_type'] = 'url';
		}
		if ( in_array( 'position', $columns, true ) ) {
			$row['position'] = 0;
		}
		if ( in_array( 'last_count', $columns, true ) ) {
			$row['last_count'] = 0;
		}
		if ( in_array( 'last_access', $columns, true ) ) {
			$row['last_access'] = gmdate( 'Y-m-d H:i:s' );
		}
		if ( in_array( 'title', $columns, true ) ) {
			$row['title'] = '';
		}

		$wpdb->insert( $items, $row );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Pre-fill the plugin settings in a realistic configured state.
 *
 * The rebuild switch is set LAST so nothing above queues a dispatch, and the
 * debounce transient is cleared so the visitor's first save fires immediately.
 *
 * @return void
 */
function nvoos_forge_bridge_demo_configure(): void {
	if ( ! class_exists( 'NvoosForgeBridge\\Settings' ) ) {
		return;
	}

	$settings = 'NvoosForgeBridge\\Settings';

	update_option( $settings::OPTION_REVALIDATE_URL, NVOOS_FORGE_DEMO_REVALIDATE_URL );
	update_option( $settings::OPTION_REVALIDATE_TOKEN, 'demo-revalidate-bearer-not-a-real-credential' );

	update_option( $settings::OPTION_FORMS_ENABLED, '1' );
	update_option( $settings::OPTION_FORMS_ORIGINS, "https://forge-demo-site.example.com\nhttps://www.forge-demo-site.example.com" );
	update_option( $settings::OPTION_FORMS_CAPTCHA_PROVIDER, '' );

	update_option( $settings::OPTION_REDIRECTS_ENABLED, '1' );
	update_option( $settings::OPTION_REDIRECTS_TOKEN, '' );

	update_option( $settings::OPTION_REBUILD_URL, NVOOS_FORGE_DEMO_REBUILD_URL );
	update_option( $settings::OPTION_REBUILD_TOKEN, 'ghp_demo0000000000000000000000000000000000' );
	update_option( $settings::OPTION_REBUILD_SECRET, 'demo-hmac-secret-4f9c2a7d1e8b' );
	update_option( $settings::OPTION_REBUILD_EVENT, $settings::DEFAULT_EVENT );

	// Enable LAST, and only when the demo mu-plugin is loaded: without the
	// pre_http_request interceptor an enabled webhook could send the demo
	// token to api.github.com. With it, both outbound paths are inert.
	$inert = function_exists( 'nvoos_forge_demo_intercept' );
	update_option( $settings::OPTION_REBUILD_ENABLED, $inert ? '1' : '0' );

	delete_transient( 'nvoos_forge_bridge_webhook_sent' );
}

/**
 * Seed the demo.
 *
 * @return void
 */
function nvoos_forge_bridge_demo_seed(): void {
	if ( get_option( 'nvoos_forge_bridge_demo_seeded' ) ) {
		return;
	}

	nvoos_forge_bridge_demo_ensure_active();
	nvoos_forge_bridge_demo_create_posts();
	nvoos_forge_bridge_demo_create_console_page();
	nvoos_forge_bridge_demo_prepare_redirection();
	nvoos_forge_bridge_demo_seed_redirects();
	nvoos_forge_bridge_demo_configure();
	nvoos_forge_bridge_demo_set_permalinks();

	// Seed one captured dispatch so the console has something to show before
	// the visitor edits a post. Only send when the interceptor is loaded.
	delete_option( 'nvoos_forge_bridge_demo_captures' );
	if ( class_exists( 'NvoosForgeBridge\\Rebuild_Webhook' ) && function_exists( 'nvoos_forge_demo_intercept' ) ) {
		\NvoosForgeBridge\Rebuild_Webhook::send( 'content' );
	}

	update_option( 'nvoos_forge_bridge_demo_seeded', '1' );
}
