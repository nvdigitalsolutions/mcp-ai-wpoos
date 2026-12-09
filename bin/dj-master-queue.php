<?php
/**
 * Build print masters for pending drop designs.
 *
 * Reads the weekly manifest from the site-knowledge bundle, finds designs that
 * have a concept render but no master yet, and runs the deterministic builder
 * (bin/dj-print-master.php) for each one. The art width is capped to the
 * largest size that still clears the DPI floor, so a small render produces a
 * sharp, smaller master instead of a soft full-size one.
 *
 * Usage:
 *   wp eval-file bin/dj-master-queue.php 2026-W50 [limit=1] [design=1]
 *     [source=123] [dry=1] [allow_soft=1] [min_dpi=150]
 *     [family=tee_adult] [placement=front_large] [technique=dtg] --user=1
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

if ( '' === $week || ! preg_match( '/^\d{4}-W\d{2}$/', $week ) ) {
	echo "usage: wp eval-file bin/dj-master-queue.php YYYY-Www [limit=1] [design=N] [source=ID] [dry=1] [allow_soft=1] [min_dpi=150] --user=1\n";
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

$limit           = isset( $options['limit'] ) ? max( 1, absint( $options['limit'] ) ) : 1;
$design_filter   = isset( $options['design'] ) ? absint( $options['design'] ) : 0;
$source_override = isset( $options['source'] ) ? absint( $options['source'] ) : 0;
$dry             = isset( $options['dry'] ) && ! in_array( strtolower( $options['dry'] ), array( '', '0', 'false', 'no' ), true );
$allow_soft      = isset( $options['allow_soft'] ) && ! in_array( strtolower( $options['allow_soft'] ), array( '', '0', 'false', 'no' ), true );
$min_dpi         = isset( $options['min_dpi'] ) ? max( 72, min( 600, absint( $options['min_dpi'] ) ) ) : 150;
$option_family    = isset( $options['family'] ) ? sanitize_key( $options['family'] ) : '';
$option_placement = isset( $options['placement'] ) ? sanitize_key( $options['placement'] ) : '';
$option_technique = isset( $options['technique'] ) ? sanitize_key( $options['technique'] ) : '';

if ( ! current_user_can( 'manage_options' ) ) {
	echo "ERROR: manage_options is required.\n";
	return;
}

$concept_id = 'drops/' . $week;
$read_tool  = new WP_MCP_AI_Tool_OKF_Read_Concept();
$read       = $read_tool->execute(
	array(
		'bundle'     => 'site-knowledge',
		'concept_id' => $concept_id,
	)
);

if ( is_wp_error( $read ) ) {
	echo 'ERROR reading ' . $concept_id . ': ' . $read->get_error_message() . "\n";
	return;
}

$body        = isset( $read['body'] ) ? (string) $read['body'] : '';
$frontmatter = isset( $read['frontmatter'] ) && is_array( $read['frontmatter'] ) ? $read['frontmatter'] : array();

if ( ! preg_match( '/```json\s*(\{.*?\})\s*```/s', $body, $match ) ) {
	echo 'ERROR: no fenced JSON manifest in ' . $concept_id . "\n";
	return;
}

$manifest = json_decode( $match[1], true );

if ( ! is_array( $manifest ) || empty( $manifest['designs'] ) || ! is_array( $manifest['designs'] ) ) {
	echo "ERROR: the manifest JSON has no designs.\n";
	return;
}

$registry_path = defined( 'WP_MCP_AI_PRO_PATH' )
	? WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/data/pod-product-registry.json'
	: '';
$registry = $registry_path && is_readable( $registry_path )
	? json_decode( (string) file_get_contents( $registry_path ), true ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local addon data file.
	: null;

if ( ! is_array( $registry ) || empty( $registry['families'] ) ) {
	echo "ERROR: the POD product registry could not be read.\n";
	return;
}

$family_map = array();
foreach ( $registry['families'] as $row ) {
	if ( isset( $row['family'] ) ) {
		$family_map[ $row['family'] ] = $row;
	}
}

$built = 0;

foreach ( $manifest['designs'] as $offset => &$design ) {
	if ( $built >= $limit ) {
		break;
	}

	if ( ! is_array( $design ) ) {
		continue;
	}

	$index = isset( $design['index'] ) ? (int) $design['index'] : ( $offset + 1 );

	if ( $design_filter > 0 && $design_filter !== $index ) {
		continue;
	}

	if ( ! empty( $design['master_status'] ) && in_array( $design['master_status'], array( 'master_ok', 'master_soft' ), true ) ) {
		continue;
	}

	$design_master = isset( $design['design_master'] ) && is_array( $design['design_master'] ) ? $design['design_master'] : array();
	$source_id     = $source_override > 0 ? $source_override : ( isset( $design_master['attachment_id'] ) ? absint( $design_master['attachment_id'] ) : 0 );

	if ( $source_id <= 0 ) {
		echo 'design ' . $index . ": no design_master.attachment_id - skipped\n";
		continue;
	}

	// A one-off proof render also becomes the design's recorded render, so the
	// design stage does not regenerate a design that is already mastered.
	if ( $source_override > 0 && empty( $design['design_master'] ) ) {
		$design['design_master'] = array(
			'status'        => 'render',
			'attachment_id' => $source_id,
			'model'         => 'proof',
			'aspect'        => '3:4',
			'generated_at'  => gmdate( 'c' ),
		);
	}

	$family    = isset( $design['product']['family'] ) ? sanitize_key( $design['product']['family'] ) : '';
	$placement = isset( $design['product']['placement'] ) ? sanitize_key( $design['product']['placement'] ) : '';
	$technique = isset( $design['product']['technique'] ) ? sanitize_key( $design['product']['technique'] ) : '';

	// Older manifests have no product block; route them with explicit options
	// or the tee/front_large default so a render can still become a master.
	if ( '' === $family ) {
		$family = '' !== $option_family ? $option_family : 'tee_adult';
	}
	if ( '' === $placement ) {
		$placement = '' !== $option_placement ? $option_placement : 'front_large';
	}
	if ( '' === $technique ) {
		$technique = '' !== $option_technique ? $option_technique : 'dtg';
	}

	if ( ! isset( $family_map[ $family ] ) ) {
		echo 'design ' . $index . ': unknown product family "' . $family . "\" - skipped\n";
		continue;
	}

	$family_rules = $family_map[ $family ];

	if ( '' === $placement && ! empty( $family_rules['default_placement'] ) ) {
		$placement = sanitize_key( $family_rules['default_placement'] );
	}

	if ( ! isset( $family_rules['placements'][ $placement ] ) ) {
		echo 'design ' . $index . ': placement "' . $placement . '" is not in ' . $family . " - skipped\n";
		continue;
	}

	$rules = $family_rules['placements'][ $placement ];

	if ( '' === $technique && ! empty( $rules['technique'] ) ) {
		$technique = sanitize_key( $rules['technique'] );
	}

	$area = isset( $rules['print_area_in'] ) && is_array( $rules['print_area_in'] ) ? $rules['print_area_in'] : null;

	if ( ! $area || count( $area ) < 2 ) {
		echo 'design ' . $index . ': no verified print area for ' . $family . '/' . $placement . " - skipped\n";
		continue;
	}

	$out_w = (int) round( (float) $area[0] * 300 );
	$out_h = (int) round( (float) $area[1] * 300 );

	$palette = array();
	if ( ! empty( $design['palette'] ) && is_array( $design['palette'] ) ) {
		foreach ( $design['palette'] as $ink ) {
			if ( ! empty( $ink['hex'] ) ) {
				$palette[] = ltrim( (string) $ink['hex'], '#' );
			}
		}
	}

	if ( empty( $palette ) ) {
		echo 'design ' . $index . ": no palette - skipped\n";
		continue;
	}

	$source_file = get_attached_file( $source_id );
	$size        = $source_file && file_exists( $source_file ) ? getimagesize( $source_file ) : null;

	if ( ! $size ) {
		echo 'design ' . $index . ': source attachment ' . $source_id . " is unreadable - skipped\n";
		continue;
	}

	$source_w = (int) $size[0];

	// Largest art width that still clears the DPI floor, rounded down to 0.1 in.
	$art_width_in = round( floor( ( $source_w / $min_dpi ) * 10 ) / 10, 1 );

	if ( $art_width_in < 1 ) {
		echo 'design ' . $index . ": source is too small to print - skipped\n";
		continue;
	}

	$max_colours = isset( $design['graphic_plan']['ink_count'] ) ? (int) $design['graphic_plan']['ink_count'] : count( $palette );
	$slug        = sanitize_title( isset( $design['title'] ) ? $design['title'] : 'print-master' );

	echo "\n=== design " . $index . ': ' . $slug . ' (' . $family . '/' . $placement . '/' . $technique . ') source ' . $source_id . ' (' . $source_w . 'px), art ' . $art_width_in . " in ===\n";

	$build_args = array(
		(string) $source_id,
		(string) $out_w,
		(string) $out_h,
		implode( ',', $palette ),
		'0',
		'family=' . $family,
		'placement=' . $placement,
		'technique=' . $technique,
		'art_width_in=' . $art_width_in,
		'slug=' . $slug,
		'max_colours=' . max( 1, $max_colours ),
		'min_source_dpi=' . $min_dpi,
	);

	if ( $allow_soft ) {
		$build_args[] = 'allow_soft=1';
	}

	// The builder is a script: it reads $args and returns from the include.
	ob_start();
	$args = $build_args;
	include WP_MCP_AI_PATH . 'bin/dj-print-master.php';
	$output = ob_get_clean();

	echo $output;

	$master_id     = 0;
	$effective_dpi = '';

	if ( preg_match( '/MASTER_ATTACHMENT=(\d+)/', $output, $mm ) ) {
		$master_id = (int) $mm[1];
	}

	if ( preg_match( '/EFFECTIVE_DPI=([0-9.]+)/', $output, $mm ) ) {
		$effective_dpi = $mm[1];
	}

	if ( $master_id <= 0 ) {
		$design['master_status'] = 'master_failed';
		$design['master_error']  = 'the builder did not produce an attachment';
		++$built;
		continue;
	}

	$preflight = array();
	if ( preg_match_all( '/^\s{2}([a-z_]+)\s+(PASS|FAIL|WARN)\s+(.+)$/m', $output, $checks, PREG_SET_ORDER ) ) {
		foreach ( $checks as $check ) {
			$preflight[] = array(
				'id'     => $check[1],
				'status' => strtolower( $check[2] ),
				'detail' => trim( $check[3] ),
			);
		}
	}

	$passed = false !== strpos( $output, 'passed: yes' );

	$design['master_attachment_id'] = $master_id;
	$design['master_url']           = wp_get_attachment_url( $master_id );
	$design['master_effective_dpi'] = $effective_dpi;
	$design['master_art_in']        = $art_width_in;
	$design['master_status']        = $passed ? ( $allow_soft ? 'master_soft' : 'master_ok' ) : 'master_failed';
	$design['master_preflight']     = $preflight;
	$design['master_built_at']      = gmdate( 'c' );

	++$built;
}

unset( $design );

if ( 0 === $built ) {
	echo "Nothing to build for " . $week . ".\n";
	return;
}

if ( $dry ) {
	echo "\nDRY RUN: manifest not written.\n";
	return;
}

$json = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

$new_body = preg_replace( '/```json\s*\{.*?\}\s*```/s', "```json\n" . $json . "\n```", $body, 1 );

if ( null === $new_body || $new_body === $body ) {
	echo "ERROR: could not replace the JSON block in the manifest body.\n";
	return;
}

$manager = new WP_MCP_AI_OKF_Bundle_Manager();
$writer  = new WP_MCP_AI_OKF_Writer( $manager->resolve_bundle_root( 'site-knowledge' ) );
$writer->write_concept( $concept_id, $frontmatter, $new_body );

echo "\nmanifest updated: " . $concept_id . ' (' . $built . " design(s))\n";
