<?php
/**
 * Per-key counters for claim entry points.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A small fixed-window counter.
 *
 * The Forms controller owns its own ladder for submissions; this one covers the
 * claim surface so a code request or a transfer cannot be used as a mail bomb.
 * Transients are not atomic on every object-cache backend, so the counter is
 * deliberately conservative: a racing pair can only lose a hit, never gain one.
 */
class Throttle {

	const MAX    = 8;
	const WINDOW = 600;

	/**
	 * Record a hit. Returns 0 when allowed, or the seconds to wait.
	 *
	 * @param string $key      Stable bucket key (already namespaced by caller).
	 * @param int    $max      Hits allowed per window.
	 * @param int    $window   Window length in seconds.
	 * @return int Seconds to wait, 0 when allowed.
	 */
	public static function hit( string $key, int $max = self::MAX, int $window = self::WINDOW ): int {
		$bucket = 'nvoos_claim_thr_' . md5( $key );
		$state  = get_transient( $bucket );

		if ( ! is_array( $state ) || empty( $state['reset'] ) ) {
			set_transient(
				$bucket,
				array(
					'count' => 1,
					'reset' => time() + $window,
				),
				$window
			);
			return 0;
		}

		$reset = (int) $state['reset'];
		$count = (int) $state['count'] + 1;

		if ( $count > $max ) {
			// Re-arm so the advertised delay always matches when the window clears.
			set_transient(
				$bucket,
				array(
					'count' => $count,
					'reset' => $reset,
				),
				max( 1, $reset - time() )
			);
			return max( 1, $reset - time() );
		}

		set_transient(
			$bucket,
			array(
				'count' => $count,
				'reset' => $reset,
			),
			max( 1, $reset - time() )
		);

		return 0;
	}

	/**
	 * Clear a bucket (successful exchange, so retries of one email are not
	 * penalised by earlier typos).
	 *
	 * @param string $key Bucket key.
	 * @return void
	 */
	public static function clear( string $key ): void {
		delete_transient( 'nvoos_claim_thr_' . md5( $key ) );
	}
}
