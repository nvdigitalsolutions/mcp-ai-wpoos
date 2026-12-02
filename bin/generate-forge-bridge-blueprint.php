<?php
/**
 * Generate the WordPress Playground blueprints for the NV oOS Forge Bridge
 * live preview.
 *
 * Reads plugins/nvoos-forge-bridge/blueprints/seed-demo.php and
 * blueprints/demo-console.php and emits:
 *
 *   1. plugins/nvoos-forge-bridge/.wordpress-org/blueprints/blueprint.json
 *      The wp.org Live Preview blueprint. It installs Forge Bridge itself,
 *      from wordpress.org, BEFORE the seed runs: the directory only appends
 *      a fallback install step when the blueprint omits one, and appends it
 *      at the END (after the seed). Mirrors the SVN path
 *      assets/blueprints/blueprint.json.
 *
 *   2. plugins/nvoos-forge-bridge/blueprints/demo.json
 *      The standalone demo blueprint for shareable links. Installs Forge
 *      Bridge from the newest build ZIP when one exists (override with
 *      --plugin-url=), otherwise from wordpress.org.
 *
 * Both blueprints install Redirection from wordpress.org so the stored
 * redirect export has a detected provider and real rules to normalize.
 *
 * Usage:
 *   php bin/generate-forge-bridge-blueprint.php
 *   php bin/generate-forge-bridge-blueprint.php --plugin-url=<url>
 *
 * The generated files are committed, so this script is optional tooling for
 * content updates - not a build dependency.
 *
 * @package NvoosForgeBridge
 */

declare(strict_types=1);

/**
 * Resolve the pluginData block for the standalone demo's installPlugin step.
 *
 * Prefers the newest build/nvoos-forge-bridge-v*.zip (served through
 * raw.githubusercontent.com, which is CORS-enabled) so the demo can track an
 * unreleased build. Falls back to the wordpress.org resource when no build
 * ZIP is present, which is the normal state for this plugin today.
 *
 * @param string   $root Repo root directory.
 * @param string[] $argv CLI arguments (supports --plugin-url=<url>).
 * @return array<string,string>
 */
function nvoos_fb_resolve_plugin_data( string $root, array $argv ): array {
	foreach ( $argv as $arg ) {
		if ( 0 === strpos( $arg, '--plugin-url=' ) ) {
			return array(
				'resource' => 'url',
				'url'      => substr( $arg, strlen( '--plugin-url=' ) ),
			);
		}
	}

	$prefix = 'nvoos-forge-bridge-v';
	$latest = null;

	foreach ( glob( $root . '/build/' . $prefix . '*.zip' ) ?: array() as $file ) {
		$version = substr( basename( $file ), strlen( $prefix ), -4 );
		if ( null === $latest || version_compare( $version, $latest, '>' ) ) {
			$latest = $version;
		}
	}

	if ( null !== $latest ) {
		printf( "Resolved plugin version: %s\n", $latest );
		return array(
			'resource' => 'url',
			'url'      => 'https://raw.githubusercontent.com/nvdigitalsolutions/mcp-ai-wpoos/alpha-working/build/'
				. $prefix . $latest . '.zip',
		);
	}

	echo "No build/nvoos-forge-bridge-v*.zip found - installing from wordpress.org.\n";

	return array(
		'resource' => 'wordpress.org/plugins',
		'slug'     => 'nvoos-forge-bridge',
	);
}

$root      = dirname( __DIR__ );
$seedSrc   = $root . '/plugins/nvoos-forge-bridge/blueprints/seed-demo.php';
$console   = $root . '/plugins/nvoos-forge-bridge/blueprints/demo-console.php';
$previewOut = $root . '/plugins/nvoos-forge-bridge/.wordpress-org/blueprints/blueprint.json';
$demoOut    = $root . '/plugins/nvoos-forge-bridge/blueprints/demo.json';

foreach ( array( $seedSrc, $console ) as $required ) {
	if ( ! is_file( $required ) ) {
		fwrite( STDERR, "Missing blueprint source: {$required}\n" );
		exit( 1 );
	}
}

$seedCode = file_get_contents( $seedSrc );
$consoleCode = file_get_contents( $console );
if ( false === $seedCode || false === $consoleCode ) {
	fwrite( STDERR, "Could not read the blueprint sources.\n" );
	exit( 1 );
}

// Strip the opening <?php tag so the seed can be embedded mid-file. The
// demo-console source is written verbatim (it needs its opening tag).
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

// ─── Shared steps ───────────────────────────────────────────────
$loginStep = array(
	'step'     => 'login',
	'username' => 'admin',
	'password' => 'password',
);

$optionsStep = array(
	'step'    => 'setSiteOptions',
	'options' => array(
		'blogname'        => 'NV oOS Forge Bridge - Playground Demo',
		'blogdescription' => 'A headless CMS-to-CI rebuild loop, pre-configured and running in your browser.',
	),
);

// Redirection provides the stored rules the export normalizes. It is a free
// wordpress.org plugin; installing it keeps the preview self-contained.
$redirectionStep = array(
	'step'       => 'installPlugin',
	'pluginData' => array(
		'resource' => 'wordpress.org/plugins',
		'slug'     => 'redirection',
	),
	'options'    => array(
		'activate' => true,
	),
);

$consoleStep = array(
	'step' => 'writeFile',
	'path' => '/wordpress/wp-content/mu-plugins/nvoos-forge-demo.php',
	'data' => $consoleCode,
);

$seedStep = array(
	'step' => 'runPHP',
	'code' => "<?php require_once '/wordpress/wp-load.php';\n" . $seedCode . "\nnvoos_forge_bridge_demo_seed();",
);

$pluginData = nvoos_fb_resolve_plugin_data( $root, $argv );

$installStep = array(
	'step'       => 'installPlugin',
	'pluginData' => $pluginData,
	'options'    => array(
		'activate' => true,
	),
);

// The preview blueprint must install Forge Bridge ITSELF. WordPress.org only
// appends a fallback install step when the blueprint omits one - and it
// appends it AFTER every other step, so a blueprint with seed steps would
// run them before the plugin exists. A self-install step is detected, its
// `activate` flag is forced to true, and no second step is appended.
// The preview always installs the published wordpress.org build, never a
// repo ZIP, because that is what the listing previews.
$previewInstallStep = array(
	'step'       => 'installPlugin',
	'pluginData' => array(
		'resource' => 'wordpress.org/plugins',
		'slug'     => 'nvoos-forge-bridge',
	),
	'options'    => array(
		'activate' => true,
	),
);

// ─── Blueprint metadata ─────────────────────────────────────────
$meta = array(
	'$schema'             => 'https://playground.wordpress.net/blueprint-schema.json',
	'landingPage'         => '/wp-admin/options-general.php?page=nvoos-forge-bridge',
	'preferredVersions'   => array(
		'php' => '8.3',
		'wp'  => 'latest',
	),
	'phpExtensionBundles' => array( 'kitchen-sink' ),
	'features'            => array(
		'networking' => true,
	),
);

// wp.org Live Preview: include the self-install step up front so the seed
// runs against an active plugin. Without it, the directory appends its own
// install step at the END and the seed runs before the plugin exists.
$previewBlueprint = array_merge(
	$meta,
	array(
		'steps' => array( $loginStep, $previewInstallStep, $redirectionStep, $consoleStep, $optionsStep, $seedStep ),
	)
);

$demoBlueprint = array_merge(
	$meta,
	array(
		'steps' => array( $loginStep, $installStep, $redirectionStep, $consoleStep, $optionsStep, $seedStep ),
	)
);

// ─── Write + validate ───────────────────────────────────────────
$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

$targets = array(
	$previewOut => $previewBlueprint,
	$demoOut    => $demoBlueprint,
);

foreach ( $targets as $path => $blueprint ) {
	$dir = dirname( $path );
	if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
		fwrite( STDERR, "Could not create directory: {$dir}\n" );
		exit( 1 );
	}

	$json = json_encode( $blueprint, $flags );
	if ( false === $json ) {
		fwrite( STDERR, 'json_encode failed: ' . json_last_error_msg() . "\n" );
		exit( 1 );
	}

	file_put_contents( $path, $json . "\n" );

	// Round-trip validation.
	$decoded = json_decode( (string) file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
	if ( ! is_array( $decoded ) || ! isset( $decoded['steps'] ) ) {
		fwrite( STDERR, "Validation failed for generated file: {$path}\n" );
		exit( 1 );
	}

	printf(
		"Generated %s (%d steps, %.1f KB)\n",
		$path,
		count( $decoded['steps'] ),
		strlen( $json ) / 1024
	);
}

echo "Done.\n";
