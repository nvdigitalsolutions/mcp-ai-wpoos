<?php
/**
 * Generate Printful mockups for mastered drop designs.
 *
 * For each design with a passing print master and no mockups yet, this maps the
 * design's five curated garment colours to the nearest real catalogue colour
 * (by hex), creates one mockup task for the front placement, polls until it
 * completes, and downloads the mockups into the Media Library. Printful mockup
 * URLs expire after 72 hours, so the download happens in the same run.
 *
 * Usage:
 *   wp eval-file bin/dj-mockup-queue.php 2026-W50 [limit=1] [design=1]
 *     [dry=1] [connection=conn_xxx] [max_mockups=20] [poll=40] --user=1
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
	echo "usage: wp eval-file bin/dj-mockup-queue.php YYYY-Www [limit=1] [design=N] [dry=1] [connection=conn_xxx] [max_mockups=20] [poll=40] --user=1\n";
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

$limit         = isset( $options['limit'] ) ? max( 1, absint( $options['limit'] ) ) : 1;
$design_filter = isset( $options['design'] ) ? absint( $options['design'] ) : 0;
$dry           = isset( $options['dry'] ) && ! in_array( strtolower( $options['dry'] ), array( '', '0', 'false', 'no' ), true );
$connection    = isset( $options['connection'] ) ? sanitize_text_field( $options['connection'] ) : 'conn_iiiydliubarl';
$max_mockups   = isset( $options['max_mockups'] ) ? max( 1, min( 20, absint( $options['max_mockups'] ) ) ) : 20;
$poll          = isset( $options['poll'] ) ? max( 1, min( 120, absint( $options['poll'] ) ) ) : 40;
$task_override = isset( $options['task'] ) ? sanitize_text_field( $options['task'] ) : '';

if ( ! current_user_can( 'manage_options' ) ) {
	echo "ERROR: manage_options is required.\n";
	return;
}

$lock_key = 'dj_mockup_queue_lock';
if ( get_transient( $lock_key ) ) {
	echo "A mockup run is already in progress.\n";
	return;
}
set_transient( $lock_key, 1, 900 );

$concept_id = 'drops/' . $week;
$read_tool  = new WP_MCP_AI_Tool_OKF_Read_Concept();
$read       = $read_tool->execute(
	array(
		'bundle'     => 'site-knowledge',
		'concept_id' => $concept_id,
	)
);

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

$registry_path = defined( 'WP_MCP_AI_PRO_PATH' )
	? WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/data/pod-product-registry.json'
	: '';
$registry = $registry_path && is_readable( $registry_path )
	? json_decode( (string) file_get_contents( $registry_path ), true ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local addon data file.
	: null;

if ( ! is_array( $registry ) || empty( $registry['families'] ) ) {
	delete_transient( $lock_key );
	echo "ERROR: the POD product registry could not be read.\n";
	return;
}

$family_map = array();
foreach ( $registry['families'] as $row ) {
	if ( isset( $row['family'] ) ) {
		$family_map[ $row['family'] ] = $row;
	}
}

$printful = new WP_MCP_AI_Pro_Tool_Printful();
$built    = 0;

/**
 * Perceptual colour distance (redmean), lower is closer.
 *
 * @param string $hex_a First #RRGGBB.
 * @param string $hex_b Second #RRGGBB.
 * @return float
 */
function dj_colour_distance( $hex_a, $hex_b ) {
	$a = ltrim( (string) $hex_a, '#' );
	$b = ltrim( (string) $hex_b, '#' );

	if ( 6 !== strlen( $a ) || 6 !== strlen( $b ) ) {
		return PHP_INT_MAX;
	}

	$r1 = hexdec( substr( $a, 0, 2 ) );
	$g1 = hexdec( substr( $a, 2, 2 ) );
	$b1 = hexdec( substr( $a, 4, 2 ) );
	$r2 = hexdec( substr( $b, 0, 2 ) );
	$g2 = hexdec( substr( $b, 2, 2 ) );
	$b2 = hexdec( substr( $b, 4, 2 ) );

	$rmean = ( $r1 + $r2 ) / 2;
	$dr    = $r1 - $r2;
	$dg    = $g1 - $g2;
	$db    = $b1 - $b2;

	return ( ( 2 + $rmean / 256 ) * $dr * $dr ) + ( 4 * $dg * $dg ) + ( ( 2 + ( 255 - $rmean ) / 256 ) * $db * $db );
}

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

	$master_status = isset( $design['master_status'] ) ? (string) $design['master_status'] : '';
	$master_id     = isset( $design['master_attachment_id'] ) ? absint( $design['master_attachment_id'] ) : 0;

	if ( ! in_array( $master_status, array( 'master_ok', 'master_soft' ), true ) || $master_id <= 0 ) {
		continue;
	}

	if ( ! empty( $design['mockups'] ) && is_array( $design['mockups'] ) ) {
		continue;
	}

	if ( isset( $design['mockup_status'] ) && 'done' === $design['mockup_status'] ) {
		continue;
	}

	$catalog_id = 0;

	if ( ! empty( $design['product']['catalog_product_id'] ) ) {
		$catalog_id = absint( $design['product']['catalog_product_id'] );
	} elseif ( ! empty( $design['product']['family'] ) && isset( $family_map[ $design['product']['family'] ] ) ) {
		$catalog_id = absint( $family_map[ $design['product']['family'] ]['catalog_product_id'] );
	} elseif ( isset( $family_map['tee_adult'] ) ) {
		$catalog_id = absint( $family_map['tee_adult']['catalog_product_id'] );
	}

	if ( $catalog_id <= 0 ) {
		echo 'design ' . $index . ": no catalog product id - skipped\n";
		continue;
	}

	$master_url = wp_get_attachment_url( $master_id );

	if ( ! $master_url ) {
		echo 'design ' . $index . ": master attachment has no URL - skipped\n";
		continue;
	}

	$catalogue = $printful->execute(
		array(
			'action'        => 'get_catalog_product',
			'connection_id' => $connection,
			'product_id'    => $catalog_id,
		),
		array( 'user_id' => 1 )
	);

	if ( is_wp_error( $catalogue ) ) {
		echo 'design ' . $index . ': catalogue error: ' . $catalogue->get_error_message() . "\n";
		continue;
	}

	$variants = isset( $catalogue['variants'] ) && is_array( $catalogue['variants'] ) ? $catalogue['variants'] : array();

	if ( empty( $variants ) ) {
		echo 'design ' . $index . ": catalogue returned no variants - skipped\n";
		continue;
	}

	// One variant per real colour, preferring size M then L.
	$colour_map = array();

	foreach ( $variants as $variant ) {
		$variant_id = isset( $variant['id'] ) ? absint( $variant['id'] ) : 0;
		$hex        = isset( $variant['color_code'] ) ? (string) $variant['color_code'] : '';
		$size       = isset( $variant['size'] ) ? strtoupper( (string) $variant['size'] ) : '';
		$in_stock   = ! isset( $variant['in_stock'] ) || ! empty( $variant['in_stock'] );

		if ( $variant_id <= 0 || '' === $hex || ! $in_stock ) {
			continue;
		}

		$key = strtolower( $hex );

		if ( ! isset( $colour_map[ $key ] ) ) {
			$colour_map[ $key ] = array(
				'hex'   => $hex,
				'color' => isset( $variant['color'] ) ? (string) $variant['color'] : '',
				'M'     => 0,
				'L'     => 0,
				'any'   => 0,
			);
		}

		if ( 'M' === $size ) {
			$colour_map[ $key ]['M'] = $variant_id;
		} elseif ( 'L' === $size ) {
			$colour_map[ $key ]['L'] = $variant_id;
		} elseif ( 0 === $colour_map[ $key ]['any'] ) {
			$colour_map[ $key ]['any'] = $variant_id;
		}
	}

	$palette_colours = array();

	foreach ( array( 'product_colours', 'shirt_colours' ) as $field ) {
		if ( ! empty( $design[ $field ] ) && is_array( $design[ $field ] ) ) {
			$palette_colours = $design[ $field ];
			break;
		}
	}

	if ( empty( $palette_colours ) ) {
		echo 'design ' . $index . ": no garment colours - skipped\n";
		continue;
	}

	$picked  = array();
	$used    = array();

	foreach ( $palette_colours as $colour ) {
		$hex = isset( $colour['hex'] ) ? (string) $colour['hex'] : '';

		if ( '' === $hex ) {
			continue;
		}

		$best_key  = '';
		$best_dist = PHP_INT_MAX;

		foreach ( $colour_map as $key => $candidate ) {
			$distance = dj_colour_distance( $hex, $candidate['hex'] );

			if ( $distance < $best_dist ) {
				$best_dist = $distance;
				$best_key  = $key;
			}
		}

		if ( '' === $best_key || isset( $used[ $best_key ] ) ) {
			continue;
		}

		$candidate  = $colour_map[ $best_key ];
		$variant_id = $candidate['M'] ? $candidate['M'] : ( $candidate['L'] ? $candidate['L'] : $candidate['any'] );

		if ( ! $variant_id ) {
			continue;
		}

		$used[ $best_key ] = true;
		$picked[]          = array(
			'curated_name'   => isset( $colour['name'] ) ? (string) $colour['name'] : '',
			'curated_hex'    => $hex,
			'catalog_colour' => $candidate['color'],
			'catalog_hex'    => $candidate['hex'],
			'variant_id'     => $variant_id,
		);
	}

	if ( empty( $picked ) ) {
		echo 'design ' . $index . ": no catalogue colour matched - skipped\n";
		continue;
	}

	$variant_ids = array_values( array_unique( wp_list_pluck( $picked, 'variant_id' ) ) );

	echo "\n=== design " . $index . ': mockups for ' . $catalog_id . ', ' . count( $variant_ids ) . " variants ===\n";

	// Resolve the print area from Printful's own printfiles so the mockup
	// position matches the placement that will actually be printed.
	$client     = new WP_MCP_AI_Printful_Client( $connection );
	$printfiles = $client->get_printfiles( $catalog_id );
	$placement  = 'front_large';
	$area_w     = 0;
	$area_h     = 0;

	if ( ! is_wp_error( $printfiles ) ) {
		$by_id = array();
		foreach ( (array) ( $printfiles['printfiles'] ?? array() ) as $pf ) {
			$by_id[ (int) $pf['printfile_id'] ] = $pf;
		}

		$by_variant = array();
		foreach ( (array) ( $printfiles['variant_printfiles'] ?? array() ) as $row ) {
			$by_variant[ (int) $row['variant_id'] ] = $row;
		}

		foreach ( array( 'front_large', 'front' ) as $candidate ) {
			$counts = array();

			foreach ( $variant_ids as $vid ) {
				$pid = isset( $by_variant[ $vid ]['placements'][ $candidate ] ) ? (int) $by_variant[ $vid ]['placements'][ $candidate ] : 0;

				if ( $pid > 0 ) {
					$counts[ $pid ] = isset( $counts[ $pid ] ) ? $counts[ $pid ] + 1 : 1;
				}
			}

			if ( ! empty( $counts ) ) {
				arsort( $counts );
				$printfile_id = (int) key( $counts );

				if ( isset( $by_id[ $printfile_id ] ) ) {
					$placement = $candidate;
					$area_w    = (int) $by_id[ $printfile_id ]['width'];
					$area_h    = (int) $by_id[ $printfile_id ]['height'];
					break;
				}
			}
		}
	}

	$master_file = get_attached_file( $master_id );
	$master_size = $master_file && file_exists( $master_file ) ? getimagesize( $master_file ) : null;
	$position    = array();

	if ( $area_w > 0 && $area_h > 0 && $master_size ) {
		$mw    = (int) $master_size[0];
		$mh    = (int) $master_size[1];
		$scale = min( $area_w / $mw, $area_h / $mh );
		$w     = (int) round( $mw * $scale );
		$h     = (int) round( $mh * $scale );

		$position = array(
			'area_width'  => $area_w,
			'area_height' => $area_h,
			'width'       => $w,
			'height'      => $h,
			'top'         => (int) round( ( $area_h - $h ) / 2 ),
			'left'        => (int) round( ( $area_w - $w ) / 2 ),
		);
	}

	$file = array(
		'placement' => $placement,
		'image_url' => $master_url,
	);

	if ( ! empty( $position ) ) {
		$file['position'] = $position;
	}

	echo 'placement: ' . $placement . ' ' . $area_w . 'x' . $area_h . "\n";

	$task_key = '';

	if ( '' !== $task_override ) {
		$task_key = $task_override;
	} elseif ( ! empty( $design['mockup_task_key'] ) ) {
		$task_key = sanitize_text_field( $design['mockup_task_key'] );
	}

	if ( '' === $task_key ) {
		$task_args = array(
			'action'        => 'create_mockup_task',
			'connection_id' => $connection,
			'product_id'    => $catalog_id,
			'mockup_data'   => array(
				'variant_ids' => $variant_ids,
				'format'      => 'jpg',
				'files'       => array( $file ),
			),
		);

		$task = $printful->execute( $task_args, array( 'user_id' => 1 ) );

		if ( is_wp_error( $task ) ) {
			$design['mockup_status'] = 'failed';
			$design['mockup_error']  = $task->get_error_message();
			echo 'task error: ' . $task->get_error_message() . "\n";
			++$built;
			continue;
		}

		$task_key = isset( $task['task_key'] ) ? sanitize_text_field( $task['task_key'] ) : '';

		if ( '' === $task_key ) {
			$design['mockup_status'] = 'failed';
			$design['mockup_error']  = 'no task_key in the response';
			echo "task error: no task_key\n";
			++$built;
			continue;
		}

		$design['mockup_task_key'] = $task_key;
		$design['mockup_status']   = 'pending';
		echo "task created\n";
	} else {
		echo "resuming task\n";
	}

	echo 'task_key: ' . $task_key . "\n";

	$completed = false;
	$status    = 'pending';

	for ( $i = 0; $i < $poll; $i++ ) {
		sleep( 3 );

		$polled = $printful->execute(
			array(
				'action'        => 'get_mockup_task',
				'connection_id' => $connection,
				'task_key'      => $task_key,
			),
			array( 'user_id' => 1 )
		);

		if ( is_wp_error( $polled ) ) {
			$status = 'error';
			break;
		}

		$status = isset( $polled['status'] ) ? sanitize_key( $polled['status'] ) : 'pending';

		if ( 'completed' === $status ) {
			$completed = true;
			break;
		}

		if ( 'failed' === $status ) {
			break;
		}
	}

	echo 'task status: ' . $status . "\n";

	if ( ! $completed ) {
		if ( 'failed' === $status ) {
			$design['mockup_status'] = 'failed';
			$design['mockup_error']  = 'task ended with status failed';
			unset( $design['mockup_task_key'] );
		} else {
			$design['mockup_status'] = 'pending';
			$design['mockup_error']  = 'task still ' . $status;
		}

		++$built;
		continue;
	}

	$download = $printful->execute(
		array(
			'action'        => 'download_mockups',
			'connection_id' => $connection,
			'task_key'      => $task_key,
			'max_mockups'   => $max_mockups,
		),
		array( 'user_id' => 1 )
	);

	if ( is_wp_error( $download ) ) {
		$design['mockup_status'] = 'failed';
		$design['mockup_error']  = $download->get_error_message();
		echo 'download error: ' . $download->get_error_message() . "\n";
		++$built;
		continue;
	}

	$attachments = isset( $download['attachments'] ) && is_array( $download['attachments'] ) ? $download['attachments'] : array();
	$mockups     = array();

	foreach ( $attachments as $attachment ) {
		if ( ! empty( $attachment['attachment_id'] ) ) {
			$mockups[] = array(
				'attachment_id' => (int) $attachment['attachment_id'],
				'url'           => isset( $attachment['url'] ) ? $attachment['url'] : '',
				'placement'     => isset( $attachment['placement'] ) ? $attachment['placement'] : '',
			);
		}
	}

	$design['mockups']         = $mockups;
	$design['mockup_status']   = empty( $mockups ) ? 'failed' : 'done';
	$design['mockup_task_key'] = $task_key;
	$design['mockup_variants'] = $picked;
	$design['mockup_built_at'] = gmdate( 'c' );
	unset( $design['mockup_error'] );

	echo 'downloaded: ' . count( $mockups ) . "\n";

	++$built;
}

unset( $design );

if ( 0 === $built ) {
	delete_transient( $lock_key );
	echo "Nothing to mock up for " . $week . ".\n";
	return;
}

if ( $dry ) {
	delete_transient( $lock_key );
	echo "\nDRY RUN: manifest not written.\n";
	return;
}

$json = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

$new_body = preg_replace( '/```json\s*\{.*?\}\s*```/s', "```json\n" . $json . "\n```", $body, 1 );

if ( null === $new_body || $new_body === $body ) {
	delete_transient( $lock_key );
	echo "ERROR: could not replace the JSON block in the manifest body.\n";
	return;
}

$manager = new WP_MCP_AI_OKF_Bundle_Manager();
$writer  = new WP_MCP_AI_OKF_Writer( $manager->resolve_bundle_root( 'site-knowledge' ) );
$writer->write_concept( $concept_id, $frontmatter, $new_body );

delete_transient( $lock_key );

echo "\nmanifest updated: " . $concept_id . ' (' . $built . " design(s))\n";
