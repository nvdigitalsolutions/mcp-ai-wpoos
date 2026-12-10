<?php
/**
 * CI gate — the WordPress.org artifact must not be trialware.
 *
 * Why this exists: `plugins/nvoos-forge-bridge` ships on WordPress.org and is
 * GPLv3 in full. Guideline 5 ("Trialware is not permitted") is the one the
 * directory reviewers enforce hardest:
 *
 *   "Plugins may not contain functionality that is restricted or locked, only
 *    to be made available by payment or upgrade. Functionality may not be
 *    disabled after a trial period or quota is met."
 *
 *   — https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
 *
 * A commercial sibling exists (`addons/nvoos-astro-bridge`, proprietary, sold
 * off-wp.org). That split is lawful precisely because the free half never
 * *checks* anything at runtime. The moment a licence branch lands in the free
 * artifact it becomes trialware in the reviewer's sense, and the listing is at
 * risk. PHPCS and Plugin Check do not detect this class of defect, so it needs
 * its own gate.
 *
 * Two rule classes, because the two failure modes are not the same thing:
 *
 *   A. LICENCE MACHINERY (whole artifact). Identifiers that imply a runtime
 *      capability check, an expiry, a quota, or a self-hosted update channel.
 *      Always a violation: the paid code does not live here, so a check for it
 *      can only ever deny the user something.
 *
 *   B. UPSELL COPY (rendered UI only). "Upgrade to Pro", "Unlock", "Buy now".
 *      Guideline 5 explicitly permits upselling "provided it falls within
 *      bounds of guideline 11 (hijacking the admin experience)", so these are
 *      judged only where they are actually *rendered* — a string literal in a
 *      file that registers an admin page. The same words in readme.txt,
 *      docblocks or changelog prose are documentation, not a control path.
 *
 * A line carrying the marker `wporg-ok:` is skipped. That is the pragmatic
 * allowlist the implementation plan asks for: it keeps the justification next
 * to the code instead of in a separate file that drifts.
 *
 * Usage: php .github/scripts/check-wporg-compliance.php [artifact-path]
 * Exit 0 = artifact is compliant; exit 1 = violation.
 *
 * @package WP_MCP_AI
 */

declare( strict_types=1 );

$root     = dirname( __DIR__, 2 );
$artifact = isset( $argv[1] ) ? (string) $argv[1] : $root . '/plugins/nvoos-forge-bridge';

if ( ! is_dir( $artifact ) ) {
	fwrite( STDERR, "wporg-compliance: artifact not found at {$artifact}\n" );
	exit( 1 );
}

$artifact = realpath( $artifact ) ?: $artifact;

/**
 * Rule class A — capability-gating machinery. Scanned across the whole artifact.
 *
 * Deliberately identifier-shaped rather than English-word-shaped. A GPL plugin
 * legitimately contains `License: GPLv3` headers and docblocks that mention an
 * "upgrade" between plugin versions; matching bare /license/ or /upgrade/ would
 * fail on both and teach the team to ignore the gate.
 *
 * @var array<string,string> pattern => human label.
 */
$rule_class_a = array(
	'/(?<![a-z0-9])is_licensed\s*\(/i'              => 'runtime licence check (is_licensed)',
	'/(?<![a-z0-9])licen[cs]e_key(?![a-z0-9])/i'    => 'licence key handling',
	'/(?<![a-z0-9])licen[cs]e_status(?![a-z0-9])/i' => 'licence status handling',
	'/(?<![a-z0-9])update_check(?![a-z0-9])/i'      => 'custom update check (bypasses wp.org updates)',
	'/(?<![a-z0-9])premium_(?:feature|features|tool|tools|gate|gated|only)s?(?![a-z0-9])/i' => 'premium feature gate',
	'/(?<![a-z0-9])(?:requires_pro|pro_only|pro_features?)(?![a-z0-9])/i' => 'pro-only gate',
	'/nvoos[-_]forge[-_]pro/i'                      => 'reference to the paid sibling in the free artifact',
	'/freemius/i'                                   => 'Freemius SDK (licensing SDK, not permitted in a wp.org artifact)',
	'/edd_sl_/i'                                    => 'EDD Software Licensing SDK',
);

/**
 * Rule class B — upsell copy, matched only inside rendered UI strings.
 *
 * These are matched against decoded string literals and inline HTML, not raw
 * file text, so a docblock that says "an upgrade mid-window" does not fire.
 *
 * @var array<string,string> pattern => human label.
 */
$rule_class_b = array(
	'/\bupgrade\s+to\s+(?:pro|premium)\b/i'        => 'upgrade-to-paid CTA',
	'/\bgo\s+pro\b/i'                              => 'go-pro CTA',
	'/\bstart\s+(?:your\s+)?(?:free\s+)?trial\b/i' => 'trial CTA',
	'/\bbuy\s+now\b/i'                             => 'buy-now CTA',
	'/\bunlock\b/i'                                => 'unlock CTA',
	'/\bpro\s+version\b/i'                         => 'pro-version CTA',
);

/**
 * Directories that never ship (mirrors `.distignore`) plus build output.
 *
 * @var string[]
 */
$skip_dirs = array( 'vendor', 'node_modules', 'tests', '.wordpress-org', 'build', 'dist', '.git' );

/**
 * Does this file register admin UI? Only these files can "render" anything.
 *
 * @param string $src File contents.
 * @return bool
 */
function wporg_renders_admin_ui( string $src ): bool {
	return (bool) preg_match(
		'/\b(?:add_settings_field|add_menu_page|add_submenu_page|add_options_page|add_management_page|register_setting)\s*\(/',
		$src
	);
}

/**
 * Decode a PHP single- or double-quoted literal. Only used for display, so
 * best-effort is sufficient.
 *
 * @param string $literal Quoted literal as tokenized.
 * @return string
 */
function wporg_unquote( string $literal ): string {
	if ( strlen( $literal ) < 2 ) {
		return $literal;
	}
	$body = substr( $literal, 1, -1 );
	if ( '"' === $literal[0] ) {
		$body = str_replace( array( '\\n', '\\t', '\\"' ), array( "\n", "\t", '"' ), $body );
	}
	return $body;
}

$violations = array();
$scanned    = 0;

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $artifact, FilesystemIterator::SKIP_DOTS )
);

foreach ( $iterator as $file ) {
	if ( ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}

	$path = $file->getPathname();
	$rel  = ltrim( str_replace( $artifact, '', $path ), '/\\' );

	$skip = false;
	foreach ( $skip_dirs as $dir ) {
		if ( preg_match( '#(^|[\\\\/])' . preg_quote( $dir, '#' ) . '[\\\\/]#', $rel ) ) {
			$skip = true;
			break;
		}
	}
	if ( $skip ) {
		continue;
	}

	$src = (string) file_get_contents( $path );
	if ( '' === $src ) {
		continue;
	}
	++$scanned;

	$lines   = preg_split( '/\R/', $src );
	$renders = wporg_renders_admin_ui( $src );

	// --- Class A: whole-file scan, line by line so the marker works. --------
	foreach ( $lines as $index => $line ) {
		if ( false !== strpos( $line, 'wporg-ok:' ) ) {
			continue;
		}
		foreach ( $rule_class_a as $pattern => $label ) {
			if ( preg_match( $pattern, $line ) ) {
				$violations[] = sprintf(
					"A  %s:%d  %s\n       %s",
					$rel,
					$index + 1,
					$label,
					trim( $line )
				);
				break;
			}
		}
	}

	// --- Class B: rendered files only, string literals + inline HTML. -------
	if ( ! $renders ) {
		continue;
	}

	foreach ( token_get_all( $src ) as $token ) {
		if ( ! is_array( $token ) ) {
			continue;
		}
		if ( T_CONSTANT_ENCAPSED_STRING !== $token[0] && T_INLINE_HTML !== $token[0] ) {
			continue;
		}

		$text = T_INLINE_HTML === $token[0] ? $token[1] : wporg_unquote( $token[1] );
		$line = (int) $token[2];

		// A marker may sit on the same line as the string.
		if ( isset( $lines[ $line - 1 ] ) && false !== strpos( $lines[ $line - 1 ], 'wporg-ok:' ) ) {
			continue;
		}

		foreach ( $rule_class_b as $pattern => $label ) {
			if ( preg_match( $pattern, $text ) ) {
				$violations[] = sprintf(
					"B  %s:%d  %s\n       %s",
					$rel,
					$line,
					$label,
					trim( preg_replace( '/\s+/', ' ', $text ) )
				);
				break;
			}
		}
	}
}

printf( "wp.org compliance — %s\n", isset( $argv[1] ) ? (string) $argv[1] : 'plugins/nvoos-forge-bridge' );
echo str_repeat( '=', 48 ) . "\n";
printf( "  Artifact files scanned: %d\n", $scanned );
printf( "  Rule class A (licence machinery, whole artifact)\n" );
printf( "  Rule class B (upsell copy, rendered UI files only)\n" );
echo "\n";

if ( array() === $violations ) {
	echo "✅ No trialware signals found.\n";
	exit( 0 );
}

echo "❌ Trialware signals found (Guideline 5 / Guideline 11):\n\n";
foreach ( $violations as $violation ) {
	echo '  ✗ ' . $violation . "\n\n";
}
printf( "%d violation(s).\n", count( $violations ) );
echo "If a hit is legitimate, annotate the line with `// wporg-ok: <reason>`, or\n";
echo "move the paid capability out of this artifact entirely.\n";
exit( 1 );
