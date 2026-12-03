<?php
/**
 * Local-mode run manifest validation (Proposal 177, E2-8).
 *
 * A local eval run is reproducible only if the manifest records what produced
 * it: hardware, backend and its version, model revision, quantization,
 * decoding, batch size, and repeat count. The manifest is the contract; the
 * backend (vLLM, Ollama, llama.cpp) is interchangeable as long as the fields
 * are the same.
 *
 * Local mode makes no paid calls. A manifest that reports otherwise is not a
 * local manifest and is refused rather than silently recorded.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @license GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates the `nvoos.eval.run-manifest.v1` document.
 */
final class WP_MCP_AI_Eval_Run_Manifest {

	/**
	 * Manifest schema identifier.
	 */
	const SCHEMA = 'nvoos.eval.run-manifest.v1';

	/**
	 * Content-hash shape used by dataset and image digests.
	 */
	const HASH_PATTERN = '/^sha256:[a-f0-9]{64}$/';

	/**
	 * Validate a manifest.
	 *
	 * @param array $manifest Manifest.
	 * @return true|WP_Error True, or an error whose `fields` data lists every invalid path.
	 */
	public static function validate( array $manifest ) {
		$errors = array();

		if ( self::SCHEMA !== self::text( isset( $manifest['schema'] ) ? $manifest['schema'] : null ) ) {
			$errors[] = 'schema';
		}

		if ( '' === self::text( isset( $manifest['run_id'] ) ? $manifest['run_id'] : null ) ) {
			$errors[] = 'run_id';
		}

		$dataset = self::section( $manifest, 'dataset' );
		if ( '' === self::text( isset( $dataset['tag'] ) ? $dataset['tag'] : null ) ) {
			$errors[] = 'dataset.tag';
		}
		$hash = self::text( isset( $dataset['hash'] ) ? $dataset['hash'] : null );
		if ( ! preg_match( self::HASH_PATTERN, $hash ) ) {
			$errors[] = 'dataset.hash';
		}

		$hardware = self::section( $manifest, 'hardware' );
		foreach ( array( 'cpu', 'gpu', 'driver', 'os' ) as $field ) {
			if ( '' === self::text( isset( $hardware[ $field ] ) ? $hardware[ $field ] : null ) ) {
				$errors[] = 'hardware.' . $field;
			}
		}
		if ( ! self::at_least( isset( $hardware['ram_gb'] ) ? $hardware['ram_gb'] : null, 0.0, false ) ) {
			$errors[] = 'hardware.ram_gb';
		}
		if ( ! self::at_least( isset( $hardware['vram_gb'] ) ? $hardware['vram_gb'] : null, 0.0, true ) ) {
			$errors[] = 'hardware.vram_gb';
		}

		$runtime = self::section( $manifest, 'runtime' );
		foreach ( array( 'backend', 'version', 'image_digest' ) as $field ) {
			if ( '' === self::text( isset( $runtime[ $field ] ) ? $runtime[ $field ] : null ) ) {
				$errors[] = 'runtime.' . $field;
			}
		}

		$model = self::section( $manifest, 'model' );
		foreach ( array( 'repo', 'revision', 'quantization' ) as $field ) {
			if ( '' === self::text( isset( $model[ $field ] ) ? $model[ $field ] : null ) ) {
				$errors[] = 'model.' . $field;
			}
		}
		if ( ! self::at_least( isset( $model['context_length'] ) ? $model['context_length'] : null, 0.0, false ) ) {
			$errors[] = 'model.context_length';
		}

		$decoding = self::section( $manifest, 'decoding' );
		if ( ! self::at_least( isset( $decoding['temperature'] ) ? $decoding['temperature'] : null, 0.0, true ) ) {
			$errors[] = 'decoding.temperature';
		}
		if ( ! self::between( isset( $decoding['top_p'] ) ? $decoding['top_p'] : null, 0.0, 1.0 ) ) {
			$errors[] = 'decoding.top_p';
		}
		if ( ! self::is_integer( isset( $decoding['seed'] ) ? $decoding['seed'] : null ) ) {
			$errors[] = 'decoding.seed';
		}
		if ( ! self::is_integer( isset( $decoding['max_tokens'] ) ? $decoding['max_tokens'] : null, 1 ) ) {
			$errors[] = 'decoding.max_tokens';
		}

		$execution = self::section( $manifest, 'execution' );
		foreach ( array( 'batch_size', 'parallelism', 'repeats' ) as $field ) {
			if ( ! self::is_integer( isset( $execution[ $field ] ) ? $execution[ $field ] : null, 1 ) ) {
				$errors[] = 'execution.' . $field;
			}
		}

		if ( ! isset( $manifest['paid_calls'] ) || 0 !== (int) $manifest['paid_calls'] ) {
			$errors[] = 'paid_calls';
		}

		if ( isset( $manifest['smoke'] ) ) {
			if ( ! is_array( $manifest['smoke'] ) ) {
				$errors[] = 'smoke';
			} else {
				self::validate_smoke( $manifest['smoke'], $errors );
			}
		}

		return $errors ? self::invalid( $errors ) : true;
	}

	/**
	 * Return a copy of the manifest with the smoke block attached.
	 *
	 * @param array $manifest Valid manifest.
	 * @param array $smoke    Smoke result block.
	 * @return array|WP_Error Filled manifest, or an error.
	 */
	public static function with_smoke( array $manifest, array $smoke ) {
		$valid = self::validate( $manifest );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$errors = array();
		self::validate_smoke( $smoke, $errors );
		if ( $errors ) {
			return self::invalid( $errors );
		}

		$manifest['smoke']                = $smoke;
		$manifest['execution']['repeats'] = (int) $smoke['repeats'];

		return $manifest;
	}

	/**
	 * Validate the smoke block.
	 *
	 * `variance_pp` is the population variance in percentage points squared;
	 * `stddev_pp` and `range_pp` are the standard deviation and max-min spread
	 * in percentage points. All three are reported so a reader never has to
	 * guess which one "variance" meant.
	 *
	 * @param array $smoke  Smoke block.
	 * @param array $errors Error collector.
	 */
	private static function validate_smoke( array $smoke, array &$errors ) {
		if ( ! self::is_integer( isset( $smoke['items'] ) ? $smoke['items'] : null, 1 ) ) {
			$errors[] = 'smoke.items';
		}

		$repeats = isset( $smoke['repeats'] ) ? $smoke['repeats'] : null;
		if ( ! self::is_integer( $repeats, 1 ) ) {
			$errors[] = 'smoke.repeats';
		}

		$rates = isset( $smoke['pass_rates'] ) && is_array( $smoke['pass_rates'] ) ? $smoke['pass_rates'] : null;
		if ( null === $rates ) {
			$errors[] = 'smoke.pass_rates';
		} else {
			foreach ( $rates as $index => $rate ) {
				if ( ! self::between( $rate, 0.0, 1.0 ) ) {
					$errors[] = 'smoke.pass_rates.' . (int) $index;
				}
			}
			if ( self::is_integer( $repeats, 1 ) && count( $rates ) !== (int) $repeats ) {
				$errors[] = 'smoke.pass_rates';
			}
		}

		if ( ! self::between( isset( $smoke['mean_pass_rate'] ) ? $smoke['mean_pass_rate'] : null, 0.0, 1.0 ) ) {
			$errors[] = 'smoke.mean_pass_rate';
		}

		foreach ( array( 'variance_pp', 'stddev_pp', 'range_pp', 'flaky_cases', 'stable_passes', 'stable_failures' ) as $field ) {
			if ( ! self::at_least( isset( $smoke[ $field ] ) ? $smoke[ $field ] : null, 0.0, true ) ) {
				$errors[] = 'smoke.' . $field;
			}
		}
	}

	/**
	 * Read a section, defaulting to an empty array.
	 *
	 * @param array  $manifest Manifest.
	 * @param string $name     Section name.
	 * @return array
	 */
	private static function section( array $manifest, $name ) {
		return isset( $manifest[ $name ] ) && is_array( $manifest[ $name ] ) ? $manifest[ $name ] : array();
	}

	/**
	 * Coerce a scalar to a trimmed string; non-strings become ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ) {
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Whether a value is numeric and at least a bound.
	 *
	 * @param mixed $value Value.
	 * @param float $min   Minimum.
	 * @param bool  $equal Whether equality is allowed.
	 * @return bool
	 */
	private static function at_least( $value, $min, $equal ) {
		if ( ! is_numeric( $value ) ) {
			return false;
		}
		$number = (float) $value;
		return $equal ? $number >= $min : $number > $min;
	}

	/**
	 * Whether a value is numeric and inside an inclusive range.
	 *
	 * @param mixed $value Value.
	 * @param float $min   Minimum.
	 * @param float $max   Maximum.
	 * @return bool
	 */
	private static function between( $value, $min, $max ) {
		if ( ! is_numeric( $value ) ) {
			return false;
		}
		$number = (float) $value;
		return $number >= $min && $number <= $max;
	}

	/**
	 * Whether a value is an integer (or an all-digit string) at least a bound.
	 *
	 * @param mixed    $value Value.
	 * @param int|null $min   Minimum, or null for any integer.
	 * @return bool
	 */
	private static function is_integer( $value, $min = null ) {
		if ( is_int( $value ) ) {
			$number = $value;
		} elseif ( is_string( $value ) && ctype_digit( $value ) ) {
			$number = (int) $value;
		} else {
			return false;
		}

		return null === $min || $number >= $min;
	}

	/**
	 * Build the validation error.
	 *
	 * @param array $fields Invalid paths.
	 * @return WP_Error
	 */
	private static function invalid( array $fields ) {
		return new WP_Error(
			'wp_mcp_ai_run_manifest_invalid',
			__( 'The local run manifest is incomplete or malformed.', 'mcp-ai-wpoos' ),
			array( 'fields' => array_values( array_unique( $fields ) ) )
		);
	}
}
