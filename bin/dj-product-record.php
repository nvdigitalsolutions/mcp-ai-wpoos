<?php
/**
 * Record draft-product linkage back into the drop manifest.
 *
 * The product schedule creates one WooCommerce draft per run, but the manifest
 * is a single ~46 KB concept that does not survive a round-trip through a tool
 * result: the body truncates, so an agent that rewrites it deletes the designs
 * it did not see. This script does the write-back deterministically instead:
 * it reads the manifest from disk, reads the products from WooCommerce, and
 * merges the linkage by title.
 *
 * Idempotent: a design that already carries woo_product_id is left alone.
 *
 * Usage:
 *   wp eval-file bin/dj-product-record.php 2026-W50 [dry=1] --user=1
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
	echo "usage: wp eval-file bin/dj-product-record.php YYYY-Www [dry=1] --user=1\n";
	return;
}

$options = array();
foreach ( array_slice( $args, 1 ) as $extra ) {
	$extra = (string) $extra;
	if ( false !== strpos( $extra, '=' ) ) {
		list( $key, $value ) = explode( '=', $extra, 2 );
		$options[ sanitize_key( $key ) ] = trim( $value );
	}
}

$dry = isset( $options['dry'] ) && ! in_array( strtolower( $options['dry'] ), array( '', '0', 'false', 'no' ), true );

if ( ! current_user_can( 'manage_options' ) ) {
	echo "ERROR: manage_options is required.\n";
	return;
}

if ( ! function_exists( 'wc_get_products' ) ) {
	echo "ERROR: WooCommerce is not active.\n";
	return;
}

$lock_key = 'dj_product_record_lock_' . md5( $week );
if ( get_transient( $lock_key ) ) {
	echo "Another product-record run holds the lock for {$week}.\n";
	return;
}
set_transient( $lock_key, 1, 5 * MINUTE_IN_SECONDS );

$concept_id = 'drops/' . $week;
$manager    = new WP_MCP_AI_OKF_Bundle_Manager();
$root       = $manager->resolve_bundle_root( 'site-knowledge' );

if ( is_wp_error( $root ) ) {
	delete_transient( $lock_key );
	echo 'ERROR resolving bundle: ' . $root->get_error_message() . "\n";
	return;
}

$reader = new WP_MCP_AI_OKF_Reader( $root );
$read   = $reader->get_concept( $concept_id );

if ( is_wp_error( $read ) ) {
	delete_transient( $lock_key );
	echo 'ERROR reading ' . $concept_id . ': ' . $read->get_error_message() . "\n";
	return;
}

$body        = isset( $read['body'] ) ? (string) $read['body'] : '';
$frontmatter = isset( $read['frontmatter'] ) && is_array( $read['frontmatter'] ) ? $read['frontmatter'] : array();

if ( ! preg_match( '/```json\s*(\{.*?\})\s*```/s', $body, $match ) ) {
	delete_transient( $lock_key );
	echo 'ERROR: no fenced JSON manifest in ' . $concept_id . "\n";
	return;
}

$manifest = json_decode( $match[1], true );

if ( ! is_array( $manifest ) || empty( $manifest['designs'] ) ) {
	delete_transient( $lock_key );
	echo "ERROR: the manifest JSON has no designs.\n";
	return;
}

/**
 * Normalise a product or design title for comparison.
 *
 * @param string $title Raw title.
 * @return string Lowercase alphanumeric-only title.
 */
function dj_product_record_norm( $title ) {
	$title = strtolower( remove_accents( (string) $title ) );
	return preg_replace( '/[^a-z0-9]+/', '', $title );
}

$products = wc_get_products(
	array(
		'limit'      => -1,
		'status'     => array( 'draft', 'pending', 'private', 'publish' ),
		'return'     => 'objects',
		'meta_key'   => '_dapper_drop_week', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded by the drop week.
		'meta_value' => $week, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded by the drop week.
	)
);

if ( empty( $products ) ) {
	delete_transient( $lock_key );
	echo "No Woo products carry _dapper_drop_week = {$week} yet.\n";
	return;
}

$by_title = array();
foreach ( $products as $product ) {
	$by_title[ dj_product_record_norm( $product->get_name() ) ] = $product;
}

$recorded = 0;

foreach ( $manifest['designs'] as &$design ) {
	if ( ! empty( $design['woo_product_id'] ) ) {
		continue;
	}

	$key = dj_product_record_norm( $design['title'] ?? '' );
	if ( '' === $key || ! isset( $by_title[ $key ] ) ) {
		continue;
	}

	$product = $by_title[ $key ];

	$design['woo_product_id']         = $product->get_id();
	$design['product_status']         = $product->get_status();
	$design['product_variant_count']  = $product->is_type( 'variable' ) ? count( $product->get_children() ) : 0;

	$created = $product->get_date_created();
	if ( $created instanceof WC_DateTime ) {
		$created->setTimezone( new DateTimeZone( 'UTC' ) );
		$design['created_at'] = $created->format( 'Y-m-d\TH:i:s\Z' );
	}

	$design['_recorded_by'] = 'bin/dj-product-record.php';
	$design['_recorded_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );

	printf(
		"design %d \"%s\" -> product #%d (%s, %d variations)\n",
		(int) ( $design['index'] ?? 0 ),
		(string) ( $design['title'] ?? '' ),
		$product->get_id(),
		$product->get_status(),
		(int) $design['product_variant_count']
	);

	++$recorded;
}
unset( $design );

if ( 0 === $recorded ) {
	delete_transient( $lock_key );
	echo "Nothing to record for {$week}.\n";
	return;
}

$json = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

$new_body = preg_replace( '/```json\s*\{.*?\}\s*```/s', "```json\n" . $json . "\n```", $body, 1 );

if ( null === $new_body || $new_body === $body ) {
	delete_transient( $lock_key );
	echo "ERROR: could not replace the JSON block in the manifest body.\n";
	return;
}

if ( $dry ) {
	delete_transient( $lock_key );
	echo "\nDRY RUN: manifest not written ({$recorded} design(s) would be recorded).\n";
	return;
}

$writer = new WP_MCP_AI_OKF_Writer( $root );
$writer->write_concept( $concept_id, $frontmatter, $new_body );

delete_transient( $lock_key );

echo "\nmanifest updated: {$concept_id} ({$recorded} design(s) recorded)\n";
