<?php
/**
 * NV oOS Docs Hub — Rate limiter.
 *
 * Transient-backed fixed-window limiter keyed by a salted IP hash and a
 * per-site bucket. No raw IP addresses or user agents are ever stored: the
 * key is an HMAC of the client IP with the WordPress nonce salt.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate limiter for Docs Hub route, MCP, feedback and event endpoints.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_Rate_Limiter {

	/**
	 * Transient key prefix.
	 *
	 * @var string
	 */
	const PREFIX = 'nvoos_dh_rl_';

	/**
	 * Default limits per bucket: ip/site requests per window (seconds).
	 *
	 * @since 0.7.0
	 *
	 * @return array<string, array{ip:int, site:int, window:int}>
	 */
	public static function get_limits() {
		$defaults = array(
			'mcp'       => array(
				'ip'     => 60,
				'site'   => 600,
				'window' => 60,
			),
			'feedback'  => array(
				'ip'     => 20,
				'site'   => 300,
				'window' => 60,
			),
			'events'    => array(
				'ip'     => 60,
				'site'   => 600,
				'window' => 60,
			),
			'routes'    => array(
				'ip'     => 120,
				'site'   => 2000,
				'window' => 60,
			),
			// AI assistant (0.11.0): per-IP 20/min, per-site 120/min.
			'assistant' => array(
				'ip'     => 20,
				'site'   => 120,
				'window' => 60,
			),
		);

		/**
		 * Filter the rate-limit configuration.
		 *
		 * @since 0.7.0
		 *
		 * @param array<string, array{ip:int, site:int, window:int}> $defaults Limits per bucket.
		 */
		return apply_filters( 'nvoos_docs_hub_rate_limits', $defaults );
	}

	/**
	 * Salted client identifier (never the raw IP).
	 *
	 * @since 0.7.0
	 *
	 * @return string 24-char HMAC digest.
	 */
	public static function client_hash() {
		$ip = '0.0.0.0';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) );
		}

		/**
		 * Filter the client IP used for rate limiting.
		 *
		 * Proxies/CDNs may want to resolve the real client IP here.
		 *
		 * @since 0.7.0
		 *
		 * @param string $ip Client IP address.
		 */
		$ip   = (string) apply_filters( 'nvoos_docs_hub_rate_limit_ip', $ip );
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : 'nvoos-docs-hub';
		return substr( hash_hmac( 'sha256', $ip, (string) $salt ), 0, 24 );
	}

	/**
	 * Consume one request from a bucket and report whether it is allowed.
	 *
	 * Both the per-client and per-site counters are incremented so one client
	 * cannot exhaust the whole site's budget unnoticed.
	 *
	 * @since 0.7.0
	 *
	 * @param string $bucket Bucket name (mcp, feedback, events, routes, …).
	 * @return array{allowed:bool, retry_after:int, limit:int, remaining:int}
	 */
	public static function hit( $bucket ) {
		$bucket  = sanitize_key( (string) $bucket );
		$limits  = self::get_limits();
		$default = array(
			'ip'     => 60,
			'site'   => 600,
			'window' => 60,
		);
		$config  = isset( $limits[ $bucket ] ) && is_array( $limits[ $bucket ] )
			? array_merge( $default, $limits[ $bucket ] )
			: $default;

		$window = max( 1, (int) $config['window'] );
		$ip     = self::bump( self::PREFIX . $bucket . '_ip_' . self::client_hash(), $window );
		$site   = self::bump( self::PREFIX . $bucket . '_site', $window );

		$allowed = $ip['count'] <= (int) $config['ip'] && $site['count'] <= (int) $config['site'];
		$retry   = 0;
		if ( ! $allowed ) {
			$retry = max( 1, (int) $ip['reset'] - time() );
			if ( $site['count'] > (int) $config['site'] ) {
				$retry = max( $retry, (int) $site['reset'] - time() );
			}
		}

		return array(
			'allowed'     => $allowed,
			'retry_after' => $retry,
			'limit'       => (int) $config['ip'],
			'remaining'   => max( 0, (int) $config['ip'] - (int) $ip['count'] ),
		);
	}

	/**
	 * Increment a fixed-window counter.
	 *
	 * @since 0.7.0
	 *
	 * @param string $key    Transient key.
	 * @param int    $window Window length in seconds.
	 * @return array{count:int, reset:int}
	 */
	private static function bump( $key, $window ) {
		$now  = time();
		$data = get_transient( $key );
		if ( ! is_array( $data ) || empty( $data['reset'] ) || (int) $data['reset'] <= $now ) {
			$data = array(
				'count' => 0,
				'reset' => $now + $window,
			);
		}
		$data['count'] = (int) $data['count'] + 1;
		set_transient( $key, $data, max( 1, (int) $data['reset'] - $now ) );
		return $data;
	}

	/**
	 * Clear every limiter transient (used by tests and cache clears).
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function reset_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed options table lookup by transient prefix.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . self::PREFIX ) . '%'
			)
		);
		foreach ( is_array( $names ) ? $names : array() as $name ) {
			$name = (string) $name;
			if ( 0 !== strpos( $name, '_transient_' ) ) {
				continue;
			}
			// delete_transient() clears the object cache too.
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
		}

		// Also clear the known buckets through the API so persistent object
		// caches (where transients never reach the options table) are reset too.
		$hash = self::client_hash();
		foreach ( array_keys( self::get_limits() ) as $bucket ) {
			$bucket = sanitize_key( (string) $bucket );
			if ( '' === $bucket ) {
				continue;
			}
			delete_transient( self::PREFIX . $bucket . '_site' );
			delete_transient( self::PREFIX . $bucket . '_ip_' . $hash );
		}
	}
}
