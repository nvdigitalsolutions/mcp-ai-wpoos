<?php
/**
 * Brand ↔ listing similarity. Pure: no database, no post objects.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scores a brand against a listing so a human can confirm or reject it.
 *
 * Entity-resolution practice, applied to company names:
 *
 *  - **Normalise before comparing.** Case, accents, punctuation and the legal
 *    suffix (`LLC`, `Inc`, `Ltd`, …) are noise. The suffix is removed from the
 *    matching key but never from the display name.
 *  - **Compare order-insensitively.** Tokens are sorted and de-duplicated in the
 *    comparison copy only, so "Kaya Herb House" and "Herb House Kaya" match.
 *  - **Prefer a hard identifier over a name.** Two records on the same
 *    registrable domain are the same business far more often than two records
 *    with similar names are.
 *  - **Never auto-merge.** Above the threshold a pair becomes a *candidate* in a
 *    review queue. There is no score at which this class writes a confirmation.
 *
 * The threshold is deliberately low because the cost of a wrong candidate is one
 * click in a review queue, while the cost of a missed franchise link is an
 * invisible listing. Precision is the reviewer's job; recall is this class's.
 */
class Brand_Matcher {

	/** Legal forms, longest first so `incorporated` is removed before `inc`. */
	const LEGAL_SUFFIXES = array(
		'incorporated',
		'corporation',
		'limited',
		'company',
		'holdings',
		'gmbh',
		'llc',
		'llp',
		'lp',
		'plc',
		'pty',
		'inc',
		'corp',
		'ltd',
		'co',
		'sa',
		'ag',
		'bv',
		'nv',
		'srl',
	);

	/**
	 * Hosts that say "we use the same vendor", not "we are the same business".
	 *
	 * Without this list every dispensary on Dutchie would score against every
	 * brand on Dutchie, which is the fastest way to make a review queue useless.
	 */
	const SHARED_HOSTS = array(
		'dutchie.com',
		'iheartjane.com',
		'jane.com',
		'leafly.com',
		'weedmaps.com',
		'doordash.com',
		'instagram.com',
		'facebook.com',
		'linktr.ee',
		'wixsite.com',
		'squarespace.com',
		'godaddysites.com',
		'business.site',
	);

	/** Second-level suffixes that keep three labels. */
	const MULTI_LABEL_SUFFIXES = array( 'co.uk', 'com.au', 'co.nz', 'co.za', 'com.br', 'co.jp', 'com.mx' );

	/** Candidates at or above this score enter the queue. */
	const THRESHOLD = 45;

	/** A brand never queues more than this many pairs at once. */
	const MAX_PER_BRAND = 25;

	/**
	 * Lowercase, accent-free, punctuation-free, legal-suffix-free key.
	 *
	 * @param string $name Display name.
	 * @return string
	 */
	public static function normalise( string $name ): string {
		$text = function_exists( 'remove_accents' ) ? remove_accents( $name ) : $name;
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( '&', ' and ', $text );
		$text = (string) preg_replace( '/[^a-z0-9]+/', ' ', $text );

		$tokens = array_values( array_filter( explode( ' ', $text ), 'strlen' ) );

		// Longest first: `incorporated` must go before `inc`, or the text keeps
		// a stray `orated`.
		foreach ( self::LEGAL_SUFFIXES as $suffix ) {
			while ( $tokens && end( $tokens ) === $suffix ) {
				array_pop( $tokens );
			}
		}

		return implode( ' ', $tokens );
	}

	/**
	 * Order-insensitive token set of the normalised name.
	 *
	 * @param string $name Display name.
	 * @return string[]
	 */
	public static function tokens( string $name ): array {
		$normal = self::normalise( $name );
		$parts  = array_values( array_unique( array_filter( explode( ' ', $normal ), 'strlen' ) ) );
		sort( $parts );

		return $parts;
	}

	/**
	 * Registrable domain, or an empty string when it identifies nobody.
	 *
	 * @param string $url Website URL.
	 * @return string
	 */
	public static function domain( string $url ): string {
		$host = wp_parse_url( trim( $url ), PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}

		$host = strtolower( $host );

		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		foreach ( self::SHARED_HOSTS as $shared ) {
			if ( $host === $shared || substr( $host, -1 - strlen( $shared ) ) === '.' . $shared ) {
				return '';
			}
		}

		$labels = explode( '.', $host );

		if ( count( $labels ) < 2 ) {
			return '';
		}

		$last_two = implode( '.', array_slice( $labels, -2 ) );

		if ( in_array( $last_two, self::MULTI_LABEL_SUFFIXES, true ) && count( $labels ) >= 3 ) {
			return implode( '.', array_slice( $labels, -3 ) );
		}

		return $last_two;
	}

	/**
	 * Dice coefficient over two token sets.
	 *
	 * @param string[] $a Tokens.
	 * @param string[] $b Tokens.
	 * @return float 0–1.
	 */
	public static function dice( array $a, array $b ): float {
		if ( ! $a || ! $b ) {
			return 0.0;
		}

		$shared = count( array_intersect( $a, $b ) );

		return ( 2 * $shared ) / ( count( $a ) + count( $b ) );
	}

	/**
	 * Score one pair.
	 *
	 * @param array{brand_name:string,brand_slug:string,brand_website:string}       $brand   Brand.
	 * @param array{listing_name:string,listing_slug:string,listing_website:string} $listing Listing.
	 * @return array{score:int,reasons:string}
	 */
	public static function compare( array $brand, array $listing ): array {
		$score   = 0;
		$reasons = array();

		$brand_name   = (string) ( $brand['brand_name'] ?? '' );
		$listing_name = (string) ( $listing['listing_name'] ?? '' );
		$brand_slug   = sanitize_title( (string) ( $brand['brand_slug'] ?? '' ) );
		$listing_slug = sanitize_title( (string) ( $listing['listing_slug'] ?? '' ) );

		$brand_domain   = self::domain( (string) ( $brand['brand_website'] ?? '' ) );
		$listing_domain = self::domain( (string) ( $listing['listing_website'] ?? '' ) );

		if ( '' !== $brand_domain && $brand_domain === $listing_domain ) {
			$score    += 60;
			$reasons[] = 'same-domain';
		}

		$na = self::normalise( $brand_name );
		$nb = self::normalise( $listing_name );
		$ta = self::tokens( $brand_name );
		$tb = self::tokens( $listing_name );

		if ( '' !== $na && $na === $nb ) {
			$score    += 55;
			$reasons[] = 'exact-name';
		} else {
			if ( '' !== $brand_slug && $brand_slug === $listing_slug ) {
				$score    += 20;
				$reasons[] = 'same-slug';
			}

			$dice = self::dice( $ta, $tb );

			if ( $dice >= 0.6 ) {
				$score    += (int) round( $dice * 45 );
				$reasons[] = 'tokens ' . implode( '/', array( count( array_intersect( $ta, $tb ) ), max( count( $ta ), count( $tb ) ) ) );
			} elseif ( $ta && $tb && count( $ta ) !== count( $tb ) ) {
				// Whole-word containment: the shorter name appears as a contiguous
				// run inside the longer one ("Plant Science" in "Plant Science Co").
				$short = count( $ta ) < count( $tb ) ? $na : $nb;
				$long  = count( $ta ) < count( $tb ) ? $nb : $na;

				if ( '' !== $short && false !== strpos( ' ' . $long . ' ', ' ' . $short . ' ' ) ) {
					$score    += 25;
					$reasons[] = 'name-contained';
				}
			}
		}

		$score = min( 100, $score );

		return array(
			'score'   => $score,
			'reasons' => substr( implode( ', ', array_unique( $reasons ) ), 0, 191 ),
		);
	}
}
