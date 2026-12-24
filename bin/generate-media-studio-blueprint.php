<?php
/**
 * Generate the WordPress Playground Live Preview blueprint for NV oOS
 * Media Studio.
 *
 * Reads addons/media-studio/blueprints/seed-content.php and emits
 * addons/media-studio/.wordpress-org/blueprints/blueprint.json, the file the
 * WordPress.org directory serves as the "Live Preview" button (mirrors the
 * SVN path assets/blueprints/blueprint.json).
 *
 * Unlike the Content Graph and Docs Hub preview blueprints, this one puts a
 * self-install step FIRST. The directory only appends an installPlugin
 * fallback when the blueprint omits a self-install step, and appends it
 * AFTER every other step — so seed steps would otherwise run before the
 * plugin exists. Put the installPlugin step first and the directory detects
 * it, forces activate: true, and appends nothing.
 *
 * Usage:
 *   php bin/generate-media-studio-blueprint.php
 *
 * The generated file is committed, so this script is optional tooling for
 * content updates — not a build dependency.
 *
 * @package NV_oOS_Media_Studio
 */

declare(strict_types=1);

$root       = dirname( __DIR__ );
$seedSrc    = $root . '/addons/media-studio/blueprints/seed-content.php';
$previewOut = $root . '/addons/media-studio/.wordpress-org/blueprints/blueprint.json';

if ( ! is_file( $seedSrc ) ) {
	fwrite( STDERR, "Missing seed file: {$seedSrc}\n" );
	exit( 1 );
}

$seedCode = file_get_contents( $seedSrc );
if ( false === $seedCode ) {
	fwrite( STDERR, "Could not read seed file: {$seedSrc}\n" );
	exit( 1 );
}

// Strip the opening <?php tag so the snippet can be embedded mid-file.
$seedCode = preg_replace( '/^<\?php\s*/', '', $seedCode, 1 );
if ( null === $seedCode ) {
	fwrite( STDERR, "Could not strip the opening PHP tag from the seed file.\n" );
	exit( 1 );
}
$seedCode = trim( $seedCode );

if ( '' === $seedCode ) {
	fwrite( STDERR, "Seed file is empty after stripping the PHP tag.\n" );
	exit( 1 );
}

// ─── runPHP step: seed the demo content ─────────────────────────
$seedStep = array(
	'step' => 'runPHP',
	'code' => "<?php require_once '/wordpress/wp-load.php';\n" . $seedCode,
);

// ─── Self-install step (must be first) ──────────────────────────
$installStep = array(
	'step'       => 'installPlugin',
	'pluginData' => array(
		'resource' => 'wordpress.org/plugins',
		'slug'     => 'nvoos-media-studio',
	),
	'options'    => array(
		'activate' => true,
	),
);

// ─── Login + site options ───────────────────────────────────────
$loginStep = array(
	'step'     => 'login',
	'username' => 'admin',
	'password' => 'password',
);

$optionsStep = array(
	'step'    => 'setSiteOptions',
	'options' => array(
		'blogname'        => 'NV oOS Media Studio — Playground Demo',
		'blogdescription' => 'A layered canvas with Brand Lock and provenance-stamped export, running on your own server.',
	),
);

// ─── Blueprint metadata ─────────────────────────────────────────
$blueprint = array(
	'$schema'             => 'https://playground.wordpress.net/blueprint-schema.json',
	'landingPage'         => '/',
	'preferredVersions'   => array(
		'php' => '8.3',
		'wp'  => 'latest',
	),
	'phpExtensionBundles' => array( 'kitchen-sink' ),
	'features'            => array(
		'networking' => true,
	),
	'steps'               => array(
		$loginStep,
		$installStep,
		$optionsStep,
		$seedStep,
	),
);

// ─── Write + validate ───────────────────────────────────────────
$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

$json = json_encode( $blueprint, $flags );
if ( false === $json ) {
	fwrite( STDERR, "JSON encoding failed: " . json_last_error_msg() . "\n" );
	exit( 1 );
}

$dir = dirname( $previewOut );
if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
	fwrite( STDERR, "Could not create directory: {$dir}\n" );
	exit( 1 );
}

if ( false === file_put_contents( $previewOut, $json . "\n" ) ) {
	fwrite( STDERR, "Could not write: {$previewOut}\n" );
	exit( 1 );
}

printf( "Wrote %s (%d steps)\n", $previewOut, count( $blueprint['steps'] ) );
