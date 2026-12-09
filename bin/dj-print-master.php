<?php
/**
 * Build a true print master from a concept render.
 *
 * Pipeline (industry pattern for flat spot-colour artwork):
 *
 *   1. PALETTE-SNAP  — reduce every pixel to one of the design's inks, or to
 *                      white. This kills JPEG compression noise and
 *                      antialiasing before any tracing happens, which is what
 *                      makes a hard colour cap actually hold.
 *   2. VECTORISE     — trace the flattened raster with vectorize_image
 *                      (VTracer, cutout hierarchy, speckle filtered).
 *   3. RASTERISE     — render the SVG at the placement's exact pixel size.
 *   4. RE-QUANTISE   — remap the render back onto the exact ink palette with
 *                      no dithering, pad/crop to the exact box, then key white
 *                      to alpha.
 *
 * Why the background stays white until step 4: VTracer traces a transparent
 * region as a *filled* path, producing an opaque background layer. Keeping the
 * background opaque through the trace and keying it at the raster stage is the
 * only reliable way to end up with real transparency.
 *
 * Printful accepts only PNG/JPEG, so the vector is an authoring intermediate,
 * not the deliverable. ImageMagick's SVG coder is commonly disabled by security
 * policy, so rasterisation goes through @resvg/resvg-js in bin/render-svg.js.
 *
 * Two output branches, chosen by technique:
 *
 *   - Placed graphic (dtg, dtfilm, digital, embroidery): the artwork is inset
 *     by the 1.5 in safe margin, white is keyed to transparency, and the
 *     master is a PNG with an alpha channel.
 *   - Panel / all-over (sublimation, cut-sew): the whole substrate is printed,
 *     so the artwork covers the full area edge to edge, there is no implicit
 *     white and no keying, and the master is a JPEG. The palette must
 *     therefore include the intended background colour; it is ordered
 *     background first so the extent padding matches.
 *
 * Usage:
 *   wp eval-file dj-print-master.php <attachment_id> <width> <height> <hex,hex,hex> \
 *     [svg_attachment_id] [family=tee_adult] [placement=front_large] \
 *     [technique=dtg] [background=#RRGGBB] [quality=95] [slug=name] [max_colours=5] --user=1
 *
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

$source_id = isset( $args[0] ) ? absint( $args[0] ) : 0;
$out_w     = isset( $args[1] ) ? absint( $args[1] ) : 4500;
$out_h     = isset( $args[2] ) ? absint( $args[2] ) : 5400;
$hex_list  = isset( $args[3] ) ? (string) $args[3] : '';
$svg_arg   = 0;
$options   = array();

// The fifth positional value is still the SVG attachment id. Anything of the
// form key=value after it is an option, so old invocations keep working.
foreach ( array_slice( $args, 4 ) as $extra ) {
	$extra = (string) $extra;

	if ( false !== strpos( $extra, '=' ) ) {
		list( $opt_key, $opt_value ) = explode( '=', $extra, 2 );

		$options[ sanitize_key( $opt_key ) ] = trim( $opt_value );
		continue;
	}

	if ( ! $svg_arg ) {
		$svg_arg = absint( $extra );
	}
}

if ( ! $source_id ) {
	echo "usage: wp eval-file dj-print-master.php <attachment_id> <width> <height> <hex,hex,hex> [svg_attachment_id] [family=tee_adult] [placement=front_large] [technique=dtg] [background=#RRGGBB] [quality=95] [slug=name] [max_colours=5] [min_source_dpi=150] [art_width_in=12] [allow_soft=1]\n";
	return;
}

if ( ! function_exists( 'dj_register_file' ) ) {
function dj_register_file( $path, $filename, $mime ) {
	if ( ! file_exists( $path ) ) {
		return new WP_Error( 'dj_missing_file', 'File not found: ' . $path );
	}

	$contents = file_get_contents( $path );

	if ( false === $contents ) {
		return new WP_Error( 'dj_unreadable_file', 'File unreadable: ' . $path );
	}

	$upload = wp_upload_bits( $filename, null, $contents );

	if ( ! empty( $upload['error'] ) ) {
		return new WP_Error( 'dj_upload_failed', $upload['error'] );
	}

	$attachment_id = wp_insert_attachment(
		array(
			'post_mime_type' => $mime,
			'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
			'post_status'    => 'inherit',
		),
		$upload['file']
	);

	if ( is_wp_error( $attachment_id ) ) {
		return $attachment_id;
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';

	wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );

	return (int) $attachment_id;
}
}

require_once __DIR__ . '/../addons/pro/includes/tools/ecommerce/class-wp-mcp-ai-pod-resolution.php';

$family         = isset( $options['family'] ) ? sanitize_key( $options['family'] ) : 'tee_adult';
$placement      = isset( $options['placement'] ) ? sanitize_key( $options['placement'] ) : '';
$technique      = isset( $options['technique'] ) ? sanitize_key( $options['technique'] ) : '';
$quality        = isset( $options['quality'] ) ? max( 70, min( 100, absint( $options['quality'] ) ) ) : 95;
$slug           = isset( $options['slug'] ) ? sanitize_title( $options['slug'] ) : 'print-master';
$max_colours    = isset( $options['max_colours'] ) ? max( 1, min( 16, absint( $options['max_colours'] ) ) ) : 5;
$min_source_dpi = isset( $options['min_source_dpi'] ) ? max( 72, min( 600, absint( $options['min_source_dpi'] ) ) ) : WP_MCP_AI_POD_Resolution::MIN_DPI;
$art_width_in   = isset( $options['art_width_in'] ) ? max( 0.5, min( 20.0, (float) $options['art_width_in'] ) ) : 0.0;
$allow_soft     = isset( $options['allow_soft'] ) && ! in_array( strtolower( trim( (string) $options['allow_soft'] ) ), array( '', '0', 'false', 'no' ), true );

// Resolve the placement and technique from the same registry the preflight
// gate uses, so the two can never disagree about what a placement prints.
$registry_path   = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/data/pod-product-registry.json' : '';
$placement_rules = array();

if ( '' !== $registry_path && is_readable( $registry_path ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local addon data file.
	$registry_raw = file_get_contents( $registry_path );
	$registry_doc = is_string( $registry_raw ) ? json_decode( $registry_raw, true ) : null;

	if ( is_array( $registry_doc ) && ! empty( $registry_doc['families'] ) ) {
		foreach ( $registry_doc['families'] as $family_row ) {
			if ( ! isset( $family_row['family'] ) || $family_row['family'] !== $family ) {
				continue;
			}

			if ( '' === $placement && ! empty( $family_row['default_placement'] ) ) {
				$placement = sanitize_key( $family_row['default_placement'] );
			}

			if ( '' !== $placement && isset( $family_row['placements'][ $placement ] ) ) {
				$placement_rules = $family_row['placements'][ $placement ];
			}

			break;
		}
	}
}

if ( '' === $technique && isset( $placement_rules['technique'] ) ) {
	$technique = sanitize_key( $placement_rules['technique'] );
}

if ( '' === $technique ) {
	$technique = 'dtg';
}

// Panel techniques print the whole substrate: no transparent background and
// no clear margin to protect.
$fill_panel = in_array( $technique, array( 'sublimation', 'cut-sew', 'direct-to-fabric' ), true );

echo 'family:     ' . $family . ' / ' . ( '' !== $placement ? $placement : 'default' ) . "\n";
echo 'technique:  ' . $technique . ' (' . ( $fill_panel ? 'panel fill, JPEG' : 'keyed alpha, PNG' ) . ")\n";

// WordPress downscales any upload wider than this threshold, which would
// silently destroy a print master. Disable it for the whole run.
add_filter( 'big_image_size_threshold', '__return_false' );

$registry = WP_MCP_AI_Tool_Registry::get_instance();
$svg      = '';
$source_w = 0;
$source_h = 0;

if ( $svg_arg ) {
	$svg = (string) get_attached_file( $svg_arg );

	echo "=== resume from SVG ===\n";
	echo 'svg_attachment: ' . $svg_arg . "\n";

	if ( ! $svg || ! file_exists( $svg ) ) {
		echo "ERROR: SVG file not found.\n";
		return;
	}

	// A resumed SVG declares the source size. If it was authored at print
	// size this is the real resolution; if it is a trace, it is the traced
	// raster size and the gate below treats it accordingly.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local SVG header read.
	$svg_head = (string) file_get_contents( $svg, false, null, 0, 800 );

	if ( preg_match( '/width="([0-9.]+)"/', $svg_head, $mw ) ) {
		$source_w = (int) round( (float) $mw[1] );
	}
	if ( preg_match( '/height="([0-9.]+)"/', $svg_head, $mh ) ) {
		$source_h = (int) round( (float) $mh[1] );
	}
}

$palette = array();

if ( '' !== $hex_list ) {
	foreach ( explode( ',', $hex_list ) as $hex ) {
		$hex = ltrim( trim( $hex ), '#' );

		if ( 6 !== strlen( $hex ) ) {
			continue;
		}

		$palette[] = array(
			'r' => hexdec( substr( $hex, 0, 2 ) ),
			'g' => hexdec( substr( $hex, 2, 2 ) ),
			'b' => hexdec( substr( $hex, 4, 2 ) ),
		);
	}
}

if ( empty( $palette ) ) {
	echo "ERROR: at least one palette hex is required.\n";
	return;
}

// Build the exact-palette reference image used by `convert -remap` later.
// A panel gets no implicit white: white is only a colour if the caller put it
// in the palette, because on a panel the background is printed.
$pal_path = trailingslashit( get_temp_dir() ) . 'dj-palette-' . wp_generate_password( 8, false ) . '.png';
$pal_img  = imagecreatetruecolor( count( $palette ) + ( $fill_panel ? 0 : 1 ), 1 );

foreach ( $palette as $idx => $ink ) {
	imagesetpixel( $pal_img, $idx, 0, imagecolorallocate( $pal_img, $ink['r'], $ink['g'], $ink['b'] ) );
}

if ( ! $fill_panel ) {
	imagesetpixel( $pal_img, count( $palette ), 0, imagecolorallocate( $pal_img, 255, 255, 255 ) );
}

imagepng( $pal_img, $pal_path );
imagedestroy( $pal_img );

// Panel fill for the extent padding. Defaults to the first palette entry, so
// callers order the palette background first.
$background = isset( $options['background'] ) ? ltrim( trim( $options['background'] ), '#' ) : '';

if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $background ) ) {
	$background = sprintf( '%02x%02x%02x', $palette[0]['r'], $palette[0]['g'], $palette[0]['b'] );
}

echo 'palette: ' . count( $palette ) . ' inks' . ( $fill_panel ? ', no implicit background' : ' + white reference' ) . "\n";
echo 'background: ' . ( $fill_panel ? '#' . strtolower( $background ) . " (panel fill)\n" : "white (extent pad, keyed to alpha)\n" );

if ( '' === $svg ) {
	$source_file = get_attached_file( $source_id );

	if ( ! $source_file || ! file_exists( $source_file ) ) {
		echo "ERROR: source file not found for attachment {$source_id}\n";
		return;
	}

	$source_size = getimagesize( $source_file );

	if ( $source_size ) {
		$source_w = (int) $source_size[0];
		$source_h = (int) $source_size[1];
	}

	// ----------------------------------------------------------- 1. SNAP.
	$image = imagecreatefromstring( (string) file_get_contents( $source_file ) );

	if ( ! $image ) {
		echo "ERROR: source is not a readable image.\n";
		return;
	}

	$width  = imagesx( $image );
	$height = imagesy( $image );

	$flat = imagecreatetruecolor( $width, $height );
	imagealphablending( $flat, false );
	imagesavealpha( $flat, true );

	$white = imagecolorallocatealpha( $flat, 255, 255, 255, 0 );

	$ink_colours = array();

	foreach ( $palette as $idx => $ink ) {
		$ink_colours[ $idx ] = imagecolorallocatealpha( $flat, $ink['r'], $ink['g'], $ink['b'], 0 );
	}

	$snapped = 0;
	$bg      = 0;

	for ( $y = 0; $y < $height; $y++ ) {
		for ( $x = 0; $x < $width; $x++ ) {
			$rgba = imagecolorat( $image, $x, $y );

			$r = ( $rgba >> 16 ) & 0xFF;
			$g = ( $rgba >> 8 ) & 0xFF;
			$b = $rgba & 0xFF;

			$white_dist = ( 255 - $r ) * ( 255 - $r ) + ( 255 - $g ) * ( 255 - $g ) + ( 255 - $b ) * ( 255 - $b );

			$best      = -1;
			$best_dist = PHP_INT_MAX;

			foreach ( $palette as $idx => $ink ) {
				$dr = $r - $ink['r'];
				$dg = $g - $ink['g'];
				$db = $b - $ink['b'];

				$dist = $dr * $dr + $dg * $dg + $db * $db;

				if ( $dist < $best_dist ) {
					$best_dist = $dist;
					$best      = $idx;
				}
			}

			if ( ! $fill_panel && $white_dist <= $best_dist ) {
				imagesetpixel( $flat, $x, $y, $white );
				$bg++;
			} else {
				imagesetpixel( $flat, $x, $y, $ink_colours[ $best ] );
				$snapped++;
			}
		}
	}

	imagedestroy( $image );

	$flat_path = trailingslashit( get_temp_dir() ) . 'dj-snap-' . $source_id . '-' . wp_generate_password( 8, false ) . '.png';
	imagepng( $flat, $flat_path );
	imagedestroy( $flat );

	echo 'snap: ' . $snapped . ' ink pixels, ' . $bg . " white pixels\n";

	$flat_id = dj_register_file( $flat_path, 'dj-snap-' . $source_id . '.png', 'image/png' );

	if ( is_wp_error( $flat_id ) ) {
		echo 'ERROR registering flattened image: ' . $flat_id->get_error_message() . "\n";
		return;
	}

	// ------------------------------------------------------- 2. VECTORISE.
	$vector = $registry->execute_tool(
		'vectorize_image',
		array(
			'attachment_id'   => $flat_id,
			'color_mode'      => 'color',
			'color_precision' => 8,
			'filter_speckle'  => 4,
			'mode'            => 'spline',
			'hierarchical'    => 'cutout',
		),
		array( 'user_id' => 1 )
	);

	if ( is_wp_error( $vector ) ) {
		echo 'ERROR vectorising: ' . $vector->get_error_message() . "\n";
		return;
	}

	$svg_id = isset( $vector['attachment_id'] ) ? (int) $vector['attachment_id'] : 0;
	$svg    = $svg_id ? get_attached_file( $svg_id ) : '';

	echo "\n=== vectorise ===\n";
	echo 'svg_attachment: ' . $svg_id . "\n";
	echo 'svg_bytes:      ' . ( $svg && file_exists( $svg ) ? filesize( $svg ) : 0 ) . "\n";

	if ( ! $svg || ! file_exists( $svg ) ) {
		echo "ERROR: SVG file not found.\n";
		return;
	}
}

// ------------------------------------------------------------ 3. RASTERISE.
$render_js = defined( 'WP_MCP_AI_PATH' ) ? WP_MCP_AI_PATH . 'bin/render-svg.js' : '';

if ( ! $render_js || ! file_exists( $render_js ) ) {
	echo "ERROR: render-svg.js not found at {$render_js}\n";
	return;
}

$render_path = trailingslashit( get_temp_dir() ) . 'dj-render-' . $source_id . '-' . wp_generate_password( 8, false ) . '.png';

// A placed graphic leaves the safe margin clear: the print area includes the
// margin, so the artwork is rendered into an inset box and centred later,
// never stretched to the full area. A panel technique is the opposite - it
// must cover the whole substrate, so it renders edge to edge.
$margin_px = $fill_panel ? 0 : (int) round( 1.5 * 300 );
$art_w     = max( 1, $out_w - 2 * $margin_px );
$art_h     = max( 1, $out_h - 2 * $margin_px );

// An optional smaller print area: the canvas stays the full placement so the
// master still fits the product, but the artwork occupies fewer inches and
// therefore carries more effective DPI. Panel techniques always bleed.
if ( ! $fill_panel && $art_width_in > 0 ) {
	$art_w = min( $art_w, max( 1, (int) round( $art_width_in * 300 ) ) );
}

// Fall back to the SVG header when a resumed file did not declare a size.
if ( $source_w < 1 && '' !== $svg ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local SVG header read.
	$svg_head = (string) file_get_contents( $svg, false, null, 0, 800 );

	if ( preg_match( '/width="([0-9.]+)"/', $svg_head, $mw ) ) {
		$source_w = (int) round( (float) $mw[1] );
	}
	if ( preg_match( '/height="([0-9.]+)"/', $svg_head, $mh ) ) {
		$source_h = (int) round( (float) $mh[1] );
	}
}

$svg_w = $source_w > 0 ? (float) $source_w : 1.0;
$svg_h = $source_h > 0 ? (float) $source_h : 1.0;

$scale    = $fill_panel
	? max( $art_w / $svg_w, $art_h / $svg_h )
	: min( $art_w / $svg_w, $art_h / $svg_h );
$render_w = max( 1, (int) floor( $svg_w * $scale ) );
$render_h = max( 1, (int) floor( $svg_h * $scale ) );

echo 'art box:    ' . $art_w . ' x ' . $art_h . ' (margin ' . $margin_px . " px)\n";
echo 'fit:        ' . ( $fill_panel ? 'cover' : 'contain' ) . "\n";
echo 'render at:  ' . $render_w . ' x ' . $render_h . "\n";

// ------------------------------------------------------- 2b. RESOLUTION GATE.
// Printful asks for at least 150 DPI at print size for apparel. A trace cannot
// add detail, so the ceiling is the source width over the printed width.
$resolution = WP_MCP_AI_POD_Resolution::assess( $source_w, $render_w, 300, $min_source_dpi );

echo "\n=== resolution ===\n";
echo 'source:      ' . $source_w . ' x ' . $source_h . " px\n";
echo 'art width:   ' . $resolution['art_in'] . " in\n";
echo 'effective:   ' . $resolution['effective_dpi'] . ' DPI (minimum ' . $min_source_dpi . ")\n";
echo 'upscale:     ' . $resolution['upscale'] . "x\n";
echo 'status:      ' . strtoupper( $resolution['status'] ) . "\n";

if ( ! $resolution['passes'] && ! $allow_soft ) {
	echo "\nERROR: the source is below the resolution floor.\n";
	echo 'At ' . $min_source_dpi . ' DPI this source can print at most ' . $resolution['max_art_in'] . " in wide.\n";
	echo "Fix one of:\n";
	$min_source_px   = (int) ceil( $resolution['art_in'] * $min_source_dpi );
	$ideal_source_px = (int) ceil( $resolution['art_in'] * WP_MCP_AI_POD_Resolution::IDEAL_DPI );
	echo '  - regenerate the artwork larger: source width >= ' . $min_source_px . ' px for ' . $resolution['art_in'] . ' in at ' . $min_source_dpi . ' DPI (' . $ideal_source_px . " px for 300 DPI)\n";
	echo '  - pass art_width_in=' . $resolution['max_art_in'] . " (or smaller)\n";
	echo "  - author the artwork as SVG at print size and resume from it\n";
	echo "  - pass allow_soft=1 to accept a deliberately soft master\n";
	return;
}

if ( ! $resolution['passes'] ) {
	echo "WARNING: allow_soft=1 - building below the resolution floor.\n";
}

exec( 'node ' . escapeshellarg( $render_js ) . ' ' . escapeshellarg( $svg ) . ' ' . escapeshellarg( $render_path ) . ' ' . (int) $render_w . ' ' . (int) $render_h . ' 2>&1', $render_out, $render_code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Local Node renderer, escaped arguments.

echo "\n=== rasterise ===\n";
echo 'node_exit: ' . $render_code . "\n";
echo 'node_out:  ' . implode( "\n", $render_out ) . "\n";

if ( 0 !== $render_code || ! file_exists( $render_path ) ) {
	echo "ERROR: rasterisation failed.\n";
	return;
}

// --------------------------------------------------------- 4. RE-QUANTISE.
$extension  = $fill_panel ? 'jpg' : 'png';
$final_path = trailingslashit( get_temp_dir() ) . 'dj-master-' . $source_id . '-' . wp_generate_password( 8, false ) . '.' . $extension;

$convert_cmd = 'convert ' . escapeshellarg( $render_path )
	. ' -dither None -remap ' . escapeshellarg( $pal_path )
	. ' -background ' . escapeshellarg( $fill_panel ? '#' . $background : 'white' )
	. ' -gravity center -extent ' . (int) $out_w . 'x' . (int) $out_h;

if ( $fill_panel ) {
	// JPEG at print quality. 4:4:4 leaves the colour channels unreduced, so a
	// flat spot-colour edge does not pick up chroma bleed that would read as an
	// extra ink at the preflight band count.
	$convert_cmd .= ' -strip -sampling-factor 4:4:4 -quality ' . (int) $quality;
} else {
	$convert_cmd .= ' -transparent white -define png:color-type=6';
}

$convert_cmd .= ' ' . escapeshellarg( $final_path ) . ' 2>&1';

exec( $convert_cmd, $convert_out, $convert_code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Local ImageMagick step, escaped arguments.

echo "\n=== requantise ===\n";
echo 'convert_exit: ' . $convert_code . "\n";
echo 'convert_out:  ' . implode( "\n", $convert_out ) . "\n";

if ( 0 !== $convert_code || ! file_exists( $final_path ) ) {
	echo "ERROR: requantise failed.\n";
	return;
}

$size = getimagesize( $final_path );

echo 'dimensions: ' . ( $size ? $size[0] . ' x ' . $size[1] : 'unknown' ) . "\n";
echo 'bytes:      ' . filesize( $final_path ) . "\n";

$master_id = dj_register_file(
	$final_path,
	$slug . '-' . $out_w . 'x' . $out_h . '.' . $extension,
	$fill_panel ? 'image/jpeg' : 'image/png'
);

if ( is_wp_error( $master_id ) ) {
	echo 'ERROR registering master: ' . $master_id->get_error_message() . "\n";
	return;
}

// Record the resolution budget on the attachment so the preflight can report
// it later without knowing the source. `allow_soft` is recorded explicitly so
// a deliberately soft master is reported, not silently failed.
update_post_meta( $master_id, '_wp_mcp_ai_effective_dpi', $resolution['effective_dpi'] );
update_post_meta( $master_id, '_wp_mcp_ai_source_px', $source_w . 'x' . $source_h );
update_post_meta( $master_id, '_wp_mcp_ai_upscale', $resolution['upscale'] );

if ( ! $resolution['passes'] ) {
	update_post_meta( $master_id, '_wp_mcp_ai_allow_soft', 1 );
}

echo 'master_attachment: ' . $master_id . "\n";
echo 'master_url:        ' . wp_get_attachment_url( $master_id ) . "\n";
echo 'effective_dpi:     ' . $resolution['effective_dpi'] . "\n";

// ------------------------------------------------------------ 5. PREFLIGHT.
$pre_args = array(
	'attachment_id'  => $master_id,
	'family'         => $family,
	'dpi'            => 300,
	'max_colours'    => $max_colours,
	'min_source_dpi' => $min_source_dpi,
);

if ( '' !== $placement ) {
	$pre_args['placement'] = $placement;
}

$pre = $registry->execute_tool( 'print_master_preflight', $pre_args, array( 'user_id' => 1 ) );

echo "\n=== preflight ===\n";

if ( is_wp_error( $pre ) ) {
	echo 'ERROR: ' . $pre->get_error_message() . "\n";
	return;
}

echo 'passed: ' . ( $pre['passed'] ? 'yes' : 'NO' ) . "\n";

foreach ( $pre['checks'] as $c ) {
	echo sprintf( "  %-14s %-5s %s\n", $c['id'], strtoupper( $c['status'] ), $c['detail'] );
}

echo "\nMASTER_ATTACHMENT=" . $master_id . "\n";
echo 'MASTER_URL=' . wp_get_attachment_url( $master_id ) . "\n";
echo 'EFFECTIVE_DPI=' . $resolution['effective_dpi'] . "\n";

/**
 * Register a local file as a media attachment.
 *
 * @param string $path     Absolute path to the file.
 * @param string $filename Desired filename.
 * @param string $mime     MIME type.
 * @return int|WP_Error Attachment ID or error.
 */
