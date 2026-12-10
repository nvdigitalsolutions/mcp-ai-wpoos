<?php
/**
 * Spike harness — Proposal 196, questions R7-1 and R7-2.
 *
 * Answers, against the AI provider this site has configured in
 * Settings → Connectors:
 *
 *   R7-1  Can `with_file()` carry a source image *and* a mask, so a brush or
 *         lasso selection can drive a true mask-based edit?
 *   R7-2  Does `generate_image_result()` ever return more than one image,
 *         which would decide whether layer decomposition can be paid-only?
 *
 * Usage:
 *   NVOOS_SPIKE_CONFIRM=1 wp eval-file bin/spike-media-studio-ai-client.php <attachment-id>
 *
 * Cost: up to three paid image requests. Nothing is written to the Media
 * Library; the report only inspects response shapes and redacts payloads.
 * The attachment supplies the source image for the edit probes.
 *
 * @package NV_oOS_Media_Studio
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	fwrite( STDERR, "Run this with: NVOOS_SPIKE_CONFIRM=1 wp eval-file bin/spike-media-studio-ai-client.php <attachment-id>\n" );
	exit( 1 );
}

if ( '1' !== getenv( 'NVOOS_SPIKE_CONFIRM' ) ) {
	WP_CLI::error( 'This harness makes paid AI calls. Re-run with NVOOS_SPIKE_CONFIRM=1.' );
}

/**
 * Replace long strings (base64 payloads) with a length marker.
 *
 * @param mixed $value Value to redact.
 * @return mixed
 */
function nvoos_spike_redact( $value ) {
	if ( is_array( $value ) ) {
		$out = array();
		foreach ( $value as $key => $item ) {
			$out[ $key ] = nvoos_spike_redact( $item );
		}

		return $out;
	}

	if ( is_string( $value ) && strlen( $value ) > 120 ) {
		return '<string ' . strlen( $value ) . ' bytes>';
	}

	return $value;
}

/**
 * Describe a GenerativeAiResult (or error) without dumping payloads.
 *
 * @param mixed $result Result.
 * @return array
 */
function nvoos_spike_describe( $result ) {
	if ( is_wp_error( $result ) ) {
		return array(
			'type'    => 'WP_Error',
			'code'    => $result->get_error_code(),
			'message' => $result->get_error_message(),
		);
	}

	$out = array(
		'type'    => is_object( $result ) ? get_class( $result ) : gettype( $result ),
		'methods' => is_object( $result ) ? get_class_methods( $result ) : array(),
	);

	if ( ! is_object( $result ) ) {
		return $out;
	}

	$out['public_properties'] = array_keys( get_object_vars( $result ) );

	foreach ( array( 'getCandidates', 'getImages', 'getFiles', 'getResults', 'toArray' ) as $method ) {
		if ( ! method_exists( $result, $method ) ) {
			continue;
		}

		try {
			$value                      = $result->$method();
			$out[ 'count_' . $method ] = is_array( $value ) ? count( $value ) : gettype( $value );
		} catch ( \Throwable $e ) {
			$out[ 'count_' . $method ] = 'threw: ' . $e->getMessage();
		}
	}

	if ( $result instanceof \JsonSerializable ) {
		$json = wp_json_encode( $result->jsonSerialize() );

		if ( is_string( $json ) ) {
			$out['serialized_bytes'] = strlen( $json );
			$out['serialized']       = nvoos_spike_redact( json_decode( $json, true ) );
		}
	}

	return $out;
}

/**
 * Resolve the inline file-type enum without hard-failing on older installs.
 *
 * @return string|null
 */
function nvoos_spike_inline_file_type() {
	$class = '\WordPress\AiClient\Files\Enums\FileTypeEnum';

	if ( ! class_exists( $class ) || ! method_exists( $class, 'inline' ) ) {
		return null;
	}

	return $class::inline();
}

$report = array(
	'generated_at' => gmdate( 'c' ),
	'wp_version'   => get_bloginfo( 'version' ),
	'php_version'  => PHP_VERSION,
	'checks'       => array(),
);

$report['checks']['wp_ai_client_prompt'] = function_exists( 'wp_ai_client_prompt' );
$report['checks']['wp_supports_ai']      = function_exists( 'wp_supports_ai' ) ? (bool) wp_supports_ai() : null;
$report['checks']['inline_file_type']    = null !== nvoos_spike_inline_file_type();

if ( ! $report['checks']['wp_ai_client_prompt'] ) {
	WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	WP_CLI::error( 'The AI Client (WordPress 7.0+) is not available on this site.' );
}

try {
	$report['checks']['image_generation_supported'] = (bool) wp_ai_client_prompt()
		->with_text( 'test' )
		->is_supported_for_image_generation();
} catch ( \Throwable $e ) {
	$report['checks']['image_generation_supported'] = 'threw: ' . $e->getMessage();
}

$attachment_id = isset( $args[0] ) ? absint( $args[0] ) : 0;
$image_path    = $attachment_id ? get_attached_file( $attachment_id ) : '';
$image_mime    = $attachment_id ? (string) get_post_mime_type( $attachment_id ) : '';
$has_image     = $image_path && file_exists( $image_path );

$report['source'] = array(
	'attachment_id' => $attachment_id,
	'filename'      => $image_path ? basename( $image_path ) : '',
	'mime'          => $image_mime,
	'readable'      => (bool) $has_image,
);

$file_type = nvoos_spike_inline_file_type();

// 1. Generate one image.
try {
	$builder = wp_ai_client_prompt()
		->with_text( 'A flat two-colour test swatch, no text, no faces.' );

	if ( $file_type ) {
		$builder = $builder->as_output_file_type( $file_type );
	}

	$report['generate'] = nvoos_spike_describe( $builder->generate_image_result() );
} catch ( \Throwable $e ) {
	$report['generate'] = array(
		'type'    => 'throwable',
		'message' => $e->getMessage(),
	);
}

if ( $has_image ) {
	// 2. Edit with one file.
	try {
		$builder = wp_ai_client_prompt()
			->with_text( 'Make the image slightly warmer while keeping the composition.' )
			->with_file( $image_path, $image_mime );

		if ( $file_type ) {
			$builder = $builder->as_output_file_type( $file_type );
		}

		$report['edit_one_file'] = nvoos_spike_describe( $builder->generate_image_result() );
	} catch ( \Throwable $e ) {
		$report['edit_one_file'] = array(
			'type'    => 'throwable',
			'message' => $e->getMessage(),
		);
	}

	// 3. Edit with two files (source + mask) — R7-1.
	if ( function_exists( 'imagecreatetruecolor' ) ) {
		$mask_path = wp_tempnam( 'nvoos-spike-mask' );
		$image     = imagecreatetruecolor( 256, 256 );

		imagealphablending( $image, false );
		imagesavealpha( $image, true );

		$transparent = imagecolorallocatealpha( $image, 0, 0, 0, 127 );
		imagefilledrectangle( $image, 0, 0, 255, 255, $transparent );

		$opaque = imagecolorallocatealpha( $image, 255, 255, 255, 0 );
		imagefilledrectangle( $image, 128, 0, 255, 255, $opaque );

		imagepng( $image, $mask_path );
		imagedestroy( $image );

		try {
			$builder = wp_ai_client_prompt()
				->with_text( 'Within the masked region only, change the colour to deep teal.' )
				->with_file( $image_path, $image_mime )
				->with_file( $mask_path, 'image/png' );

			if ( $file_type ) {
				$builder = $builder->as_output_file_type( $file_type );
			}

			$report['edit_source_plus_mask'] = nvoos_spike_describe( $builder->generate_image_result() );
		} catch ( \Throwable $e ) {
			$report['edit_source_plus_mask'] = array(
				'type'    => 'throwable',
				'message' => $e->getMessage(),
			);
		}

		wp_delete_file( $mask_path );
	} else {
		$report['edit_source_plus_mask'] = 'skipped: GD unavailable, cannot build a mask';
	}
}

WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
