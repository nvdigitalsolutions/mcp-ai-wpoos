<?php
/**
 * Build a probe variant of a Forge Bridge Playground blueprint.
 *
 * The Playground CLI runs runPHP steps without printing their stdout, so
 * validation has to go through a report file written to a mounted directory.
 * This script appends one runPHP probe step that renders the console page,
 * exercises the REST contracts, and writes /verify-out/report.json.
 *
 * Usage:
 *   php bin/make-forge-bridge-probe.php [--shape=demo|preview] [--out=<path>]
 *
 * --shape=preview  also prepends an installPlugin step with activate=false,
 *                  emulating the wp.org Live Preview loader (the plugin is
 *                  installed but NOT activated before the blueprint runs).
 *
 * Then:
 *   MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@3.1.54 run-blueprint \
 *     --blueprint=plugins/nvoos-forge-bridge/blueprints/demo.probe.json \
 *     --mount-dir-before-install "F:/path/to/verify-out" "/verify-out"
 *
 * @package NvoosForgeBridge
 */

declare(strict_types=1);

$root = dirname( __DIR__ );
$argv = $argv ?? array();

$shape = 'demo';
$out   = '';
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( 0 === strpos( $arg, '--shape=' ) ) {
		$shape = substr( $arg, strlen( '--shape=' ) );
	}
	if ( 0 === strpos( $arg, '--out=' ) ) {
		$out = substr( $arg, strlen( '--out=' ) );
	}
}

$source = 'preview' === $shape
	? $root . '/plugins/nvoos-forge-bridge/.wordpress-org/blueprints/blueprint.json'
	: $root . '/plugins/nvoos-forge-bridge/blueprints/demo.json';

if ( ! is_file( $source ) ) {
	fwrite( STDERR, "Missing blueprint: {$source}\n" );
	exit( 1 );
}

$blueprint = json_decode( (string) file_get_contents( $source ), true, 512, JSON_THROW_ON_ERROR );

$probe = <<<'PHP'
<?php require_once '/wordpress/wp-load.php';

$out = '/verify-out';
if ( ! is_dir( $out ) ) {
	@mkdir( $out, 0777, true );
}

$report = array();

if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

$report['plugin_active'] = is_plugin_active( 'nvoos-forge-bridge/nvoos-forge-bridge.php' );
$report['plugin_version'] = defined( 'NVOOS_FORGE_BRIDGE_VERSION' ) ? NVOOS_FORGE_BRIDGE_VERSION : null;
$report['settings_class'] = class_exists( 'NvoosForgeBridge\\Settings' );

if ( class_exists( 'NvoosForgeBridge\\Settings' ) ) {
	$report['settings'] = array(
		'rebuild_enabled'       => \NvoosForgeBridge\Settings::rebuild_enabled(),
		'rebuild_configured'    => \NvoosForgeBridge\Settings::rebuild_configured(),
		'rebuild_url'           => \NvoosForgeBridge\Settings::rebuild_url(),
		'token_present'         => '' !== \NvoosForgeBridge\Settings::rebuild_token(),
		'secret_present'        => '' !== \NvoosForgeBridge\Settings::rebuild_secret(),
		'revalidate_configured' => \NvoosForgeBridge\Settings::revalidate_configured(),
		'forms_enabled'         => \NvoosForgeBridge\Settings::forms_enabled(),
		'forms_configured'      => \NvoosForgeBridge\Settings::forms_configured(),
		'forms_origins'         => \NvoosForgeBridge\Settings::forms_origins(),
		'redirects_enabled'     => \NvoosForgeBridge\Settings::redirects_enabled(),
	);
}

$page = get_page_by_path( 'bridge-console', OBJECT, 'page' );
$report['console_page'] = $page ? array(
	'id'       => (int) $page->ID,
	'slug'     => $page->post_name,
	'template' => get_post_meta( $page->ID, '_wp_page_template', true ),
) : null;

$report['shortcode_registered'] = shortcode_exists( 'nvoos_forge_console' );
$report['mu_plugin_file']       = file_exists( WPMU_PLUGIN_DIR . '/nvoos-forge-demo.php' );
$report['permalink_structure']  = get_option( 'permalink_structure', '' );

$captures = get_option( 'nvoos_forge_bridge_demo_captures', array() );
$report['captures'] = array(
	'count' => is_array( $captures ) ? count( $captures ) : -1,
	'kinds' => is_array( $captures ) ? array_values( array_unique( array_column( $captures, 'kind' ) ) ) : array(),
);

// Redirect-provider diagnostics (third-party schema; the seed is defensive).
global $wpdb;
$items_table  = $wpdb->prefix . 'redirection_items';
$groups_table = $wpdb->prefix . 'redirection_groups';
$report['redirect_debug'] = array(
	'items_table'  => $items_table,
	'items_exists' => (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $items_table ) ),
	'items_rows'   => $wpdb->get_results( "SELECT * FROM {$items_table} LIMIT 10", ARRAY_A ),
	'groups_rows'  => $wpdb->get_results( "SELECT * FROM {$groups_table} LIMIT 10", ARRAY_A ),
);

if ( $page ) {
	$html = do_shortcode( '[nvoos_forge_console]' );
	$report['console_html_len']      = strlen( $html );
	$report['console_has_actions']   = false !== strpos( $html, 'data-action="health"' );
	$report['console_has_captures']  = false !== strpos( $html, 'data-output="captures"' );
}

// REST contracts (in-process; no HTTP layer involved).
wp_set_current_user( 1 );

$report['rest'] = array();

foreach ( array( '/nvoos-forge/v1/health', '/nvoos-forge/v1/gate', '/nvoos-forge/v1/redirects' ) as $route ) {
	$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
	$report['rest'][ $route ] = array(
		'status' => $response->get_status(),
		'body'   => $response->get_data(),
	);
}

// Preview token: mint, verify, replay.
$mint = rest_do_request( new WP_REST_Request( 'POST', '/nvoos-forge/v1/preview-tokens' ) );
$mint_data = $mint->get_data();
$token = is_array( $mint_data ) && isset( $mint_data['token'] ) ? (string) $mint_data['token'] : '';

$verify_request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/preview-tokens/verify' );
$verify_request->set_body( (string) json_encode( array( 'token' => $token ) ) );
$verify_request->set_header( 'content-type', 'application/json' );
$first = rest_do_request( $verify_request );

$replay_request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/preview-tokens/verify' );
$replay_request->set_body( (string) json_encode( array( 'token' => $token ) ) );
$replay_request->set_header( 'content-type', 'application/json' );
$replay = rest_do_request( $replay_request );

$report['preview_token'] = array(
	'mint_status'   => $mint->get_status(),
	'token_present' => '' !== $token,
	'first_status'  => $first->get_status(),
	'replay_status' => $replay->get_status(),
);

// Signed inbound rebuild.
$body = (string) json_encode( array( 'site' => wp_parse_url( home_url(), PHP_URL_HOST ), 'reason' => 'probe' ) );
$signature = class_exists( 'NvoosForgeBridge\\Rebuild_Webhook' )
	? \NvoosForgeBridge\Rebuild_Webhook::sign( $body )
	: '';
$rebuild_request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/rebuild' );
$rebuild_request->set_body( $body );
$rebuild_request->set_header( 'content-type', 'application/json' );
$rebuild_request->set_header( 'x-forge-signature', $signature );
$rebuild = rest_do_request( $rebuild_request );

$bad_request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/rebuild' );
$bad_request->set_body( $body );
$bad_request->set_header( 'content-type', 'application/json' );
$bad_request->set_header( 'x-forge-signature', 'sha256=deadbeef' );
$bad = rest_do_request( $bad_request );

$report['inbound_rebuild'] = array(
	'signed_status'   => $rebuild->get_status(),
	'unsigned_status' => $bad->get_status(),
);

// Forms origin gate: a same-origin request from a non-allowlisted origin.
$form_request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/forms/submit' );
$form_request->set_body( '{}' );
$form_request->set_header( 'content-type', 'application/json' );
$form_request->set_header( 'origin', 'https://playground.wordpress.net' );
$form_request->set_header( 'sec-fetch-site', 'same-origin' );
$form = rest_do_request( $form_request );
$report['forms_gate'] = array(
	'status' => $form->get_status(),
	'body'   => $form->get_data(),
);

// Demo-only REST helpers (captures + debounce reset).
$captures_response = rest_do_request( new WP_REST_Request( 'GET', '/nvoos-forge-demo/v1/captures' ) );
$reset_response    = rest_do_request( new WP_REST_Request( 'POST', '/nvoos-forge-demo/v1/reset-debounce' ) );
$report['demo_rest'] = array(
	'captures_status' => $captures_response->get_status(),
	'captures_count'  => is_array( $captures_response->get_data() ) ? count( $captures_response->get_data() ) : -1,
	'reset_status'    => $reset_response->get_status(),
);

// The settings page must render in its configured state, with no warning.
if ( class_exists( 'NvoosForgeBridge\\Settings' ) ) {
	// render_page() ends with submit_button(), which wp-admin loads normally.
	if ( ! function_exists( 'submit_button' ) ) {
		require_once ABSPATH . 'wp-admin/includes/template.php';
	}
	ob_start();
	\NvoosForgeBridge\Settings::render_page();
	$settings_html = (string) ob_get_clean();
	$report['settings_page'] = array(
		'len'               => strlen( $settings_html ),
		'warning_notices'   => substr_count( $settings_html, 'notice-warning' ),
		'has_rebuild_url'   => false !== strpos( $settings_html, 'forge-demo-site/dispatches' ),
		'has_masked_inputs' => false !== strpos( $settings_html, "\xE2\x80\xA2" ),
	);
}

file_put_contents( $out . '/report.json', (string) json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
PHP;

$probe_step = array(
	'step' => 'runPHP',
	'code' => $probe,
);

$steps = $blueprint['steps'];

if ( 'preview' === $shape ) {
	// Emulate the preview loader: install WITHOUT activating.
	array_unshift(
		$steps,
		array(
			'step'       => 'installPlugin',
			'pluginData' => array(
				'resource' => 'wordpress.org/plugins',
				'slug'     => 'nvoos-forge-bridge',
			),
			'options'    => array(
				'activate' => false,
			),
		)
	);
}

$steps[] = $probe_step;
$blueprint['steps'] = $steps;

if ( '' === $out ) {
	$out = dirname( $source ) . '/' . ( 'preview' === $shape ? 'preview' : 'demo' ) . '.probe.json';
}

$dir = dirname( $out );
if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
	fwrite( STDERR, "Could not create directory: {$dir}\n" );
	exit( 1 );
}

file_put_contents( $out, (string) json_encode( $blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

printf( "Generated %s (%s shape, %d steps)\n", $out, $shape, count( $blueprint['steps'] ) );
