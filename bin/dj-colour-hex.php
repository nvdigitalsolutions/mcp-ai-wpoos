<?php
/**
 * Write catalogue colour hexes onto the `pa_color` terms.
 *
 * The drop manifest already carries the blank's hex for every colourway
 * (`mockup_variants[].catalog_colour` + `catalog_hex`). This copies that value
 * to `color_hex` term meta, which the forge bridge publishes at
 * `/wp-json/nvoos-forge/v1/colors` and a forged storefront snapshots at build
 * time. Without it the storefront has to mirror the catalogue in a constant,
 * and every new blank colour renders a neutral grey swatch.
 *
 * Idempotent: a term that already carries the value is skipped.
 *
 * Usage:
 *   wp eval-file bin/dj-colour-hex.php YYYY-Www [dry=1] --user=1
 *
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$week = isset( $args[0] ) ? sanitize_text_field( (string) $args[0] ) : '';

if ( '' === $week ) {
	$week = gmdate( 'o-\WW' );
}

if ( ! preg_match( '/^\d{4}-W\d{2}$/', $week ) ) {
	echo "usage: wp eval-file bin/dj-colour-hex.php YYYY-Www [dry=1] --user=1\n";
	return;
}

$dry = false;

foreach ( array_slice( $args, 1 ) as $extra ) {
	if ( 0 === strpos( (string) $extra, 'dry=' ) ) {
		$dry = ! in_array( strtolower( substr( (string) $extra, 4 ) ), array( '', '0', 'false', 'no' ), true );
	}
}

if ( ! current_user_can( 'manage_options' ) ) {
	echo "ERROR: manage_options is required.\n";
	return;
}

$bm   = new WP_MCP_AI_OKF_Bundle_Manager();
$root = $bm->resolve_bundle_root( 'site-knowledge' );

if ( is_wp_error( $root ) ) {
	echo 'ERROR: ' . $root->get_error_message() . "\n";
	return;
}

$reader = new WP_MCP_AI_OKF_Reader( $root );
$concept = $reader->get_concept( 'drops/' . $week );

if ( is_wp_error( $concept ) ) {
	echo 'ERROR reading drops/' . $week . ': ' . $concept->get_error_message() . "\n";
	return;
}

if ( ! preg_match( '/```json\s*(\{.*?\})\s*```/s', (string) $concept['body'], $m ) ) {
	echo "ERROR: no fenced JSON manifest.\n";
	return;
}

$manifest = json_decode( $m[1], true );

if ( ! is_array( $manifest ) || empty( $manifest['designs'] ) ) {
	echo "ERROR: the manifest has no designs.\n";
	return;
}

$pairs = array();

foreach ( $manifest['designs'] as $design ) {
	foreach ( (array) ( $design['mockup_variants'] ?? array() ) as $variant ) {
		$name = isset( $variant['catalog_colour'] ) ? (string) $variant['catalog_colour'] : '';
		$hex  = isset( $variant['catalog_hex'] ) ? strtoupper( trim( (string) $variant['catalog_hex'] ) ) : '';

		if ( '' === $name || ! preg_match( '/^#[0-9A-F]{6}$/', $hex ) ) {
			continue;
		}

		$pairs[ $name ] = $hex;
	}
}

if ( empty( $pairs ) ) {
	echo "No catalogue colour hexes recorded in {$week}.\n";
	return;
}

$written = 0;
$skipped = 0;
$missing = array();

foreach ( $pairs as $name => $hex ) {
	$term = get_term_by( 'name', $name, 'pa_color' );

	if ( ! $term instanceof WP_Term ) {
		$missing[] = $name;
		continue;
	}

	$current = strtoupper( (string) get_term_meta( $term->term_id, 'color_hex', true ) );

	if ( $current === $hex ) {
		++$skipped;
		continue;
	}

	if ( ! $dry ) {
		update_term_meta( $term->term_id, 'color_hex', $hex );
	}

	printf( "%-22s %s%s\n", $name, $hex, $current ? ' (was ' . $current . ')' : '' );
	++$written;
}

printf( "\nwritten: %d | unchanged: %d | no term: %d\n", $written, $skipped, count( $missing ) );

if ( $missing ) {
	echo 'terms not found: ' . implode( ', ', $missing ) . "\n";
}

if ( ! $dry && $written ) {
	delete_transient( 'nvoos_forge_bridge_colour_hexes' );
	echo "bridge colour cache flushed.\n";
}

if ( $dry ) {
	echo "dry run, nothing written\n";
}
