<?php
/**
 * NV oOS Docs Hub — Privacy-first analytics events.
 *
 * Records page views, searches, clicks and internal events only when the
 * opt-in `analytics_enabled` setting is on. No cookies, localStorage
 * identifiers, IP addresses or user-agent strings are ever stored: rows carry
 * a coarse traffic class (`human`, `agent`, `crawler`, `unknown`) and daily
 * rollups keep the dashboard cheap.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Events ingestion and daily rollups.
 *
 * @since 0.8.0
 */
class NV_oOS_Docs_Hub_Events {

	/**
	 * Event types accepted from the public `POST /events` endpoint.
	 *
	 * @var string[]
	 */
	const CLIENT_TYPES = array( 'page_view', 'search', 'search_click' );

	/**
	 * Event types recorded server-side by plugin surfaces.
	 *
	 * @var string[]
	 */
	const INTERNAL_TYPES = array( 'page_view', 'page_read', 'search', 'search_click', 'feedback', 'ai_answer', 'ai_feedback' );

	/**
	 * Traffic classes.
	 *
	 * @var string[]
	 */
	const SOURCE_CLASSES = array( 'human', 'agent', 'crawler', 'unknown' );

	/**
	 * Daily metric names (documented contract for Analytics).
	 *
	 * @var string[]
	 */
	const METRICS = array(
		'page_view_human',
		'page_view_agent',
		'page_view_crawler',
		'page_view_unknown',
		'view',
		'search',
		'search_click',
		'zero_result',
		'feedback_up',
		'feedback_down',
		'ai_answer',
		'ai_refusal',
		'ai_tokens',
		'ai_cited',
		'ai_feedback_up',
		'ai_feedback_down',
	);

	/**
	 * Whether analytics recording is enabled.
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		return ! empty( $settings['analytics_enabled'] );
	}

	/**
	 * Retention window in days (1–365).
	 *
	 * @since 0.8.0
	 *
	 * @return int
	 */
	public static function retention_days() {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$days     = isset( $settings['analytics_retention_days'] ) ? (int) $settings['analytics_retention_days'] : 90;

		/**
		 * Filter the analytics retention window in days.
		 *
		 * @since 0.8.0
		 *
		 * @param int $days Retention days.
		 */
		$days = (int) apply_filters( 'nvoos_docs_hub_analytics_retention_days', $days );
		return max( 1, min( 365, $days ) );
	}

	/**
	 * Default user-agent regex lists for traffic classification.
	 *
	 * @since 0.8.0
	 *
	 * @return array{crawler:string[],agent:string[]}
	 */
	public static function default_user_agent_patterns() {
		$patterns = array(
			'crawler' => array(
				'/gptbot/i',
				'/oai-searchbot/i',
				'/claudebot/i',
				'/perplexitybot/i',
				'/google-extended/i',
				'/ccbot/i',
				'/bingbot/i',
				'/googlebot/i',
				'/yandexbot/i',
				'/duckduckbot/i',
				'/facebookexternalhit/i',
				'/twitterbot/i',
			),
			'agent'   => array(
				'/chatgpt-user/i',
				'/claude-user/i',
				'/claude-code/i',
				'/curl\//i',
				'/python-requests/i',
				'/python\//i',
				'/node\//i',
				'/undici/i',
				'/wget\//i',
				'/headlesschrome/i',
				'/playwright/i',
				'/puppeteer/i',
				'/axios\//i',
				'/go-http-client/i',
				'/okhttp/i',
				'/libwww-perl/i',
				'/postmanruntime/i',
			),
		);

		/**
		 * Filter the user-agent patterns used to classify traffic.
		 *
		 * @since 0.8.0
		 *
		 * @param array{crawler:string[],agent:string[]} $patterns Regex patterns.
		 */
		$filtered = apply_filters( 'nvoos_docs_hub_agent_user_agents', $patterns );
		return is_array( $filtered ) ? $filtered : $patterns;
	}

	/**
	 * Classify a request from its Accept header and user agent.
	 *
	 * @since 0.8.0
	 *
	 * @param string $accept     Accept header.
	 * @param string $user_agent User-Agent header.
	 * @return string human|agent|crawler|unknown
	 */
	public static function classify( $accept, $user_agent ) {
		$accept     = strtolower( (string) $accept );
		$user_agent = (string) $user_agent;
		if ( false !== strpos( $accept, 'text/markdown' ) ) {
			return 'agent';
		}

		$patterns = self::default_user_agent_patterns();
		foreach ( (array) ( $patterns['crawler'] ?? array() ) as $pattern ) {
			if ( '' !== (string) $pattern && @preg_match( (string) $pattern, $user_agent ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Ignore malformed filter-supplied regex patterns.
				return 'crawler';
			}
		}
		foreach ( (array) ( $patterns['agent'] ?? array() ) as $pattern ) {
			if ( '' !== (string) $pattern && @preg_match( (string) $pattern, $user_agent ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Ignore malformed filter-supplied regex patterns.
				return 'agent';
			}
		}
		if ( preg_match( '/mozilla\/\d|applewebkit|gecko\/|safari\/|edg\//i', $user_agent ) ) {
			return 'human';
		}
		return 'unknown';
	}

	/**
	 * Traffic class for the current HTTP request.
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function current_source_class() {
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_ACCEPT'] ) ) : '';
		$ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';

		if ( preg_match( '#/(llms(-full)?\.txt|skill\.md|mcp)(\?|$)#', $uri ) || preg_match( '#\.md(\?|$)#', $uri ) ) {
			return 'agent';
		}

		return self::classify( $accept, $ua );
	}

	/**
	 * Whether the current request asks to be tracked less (DNT / GPC).
	 *
	 * @since 0.8.0
	 *
	 * @return bool
	 */
	public static function dnt_request() {
		/**
		 * Filter whether DNT/GPC signals are respected (default true).
		 *
		 * @since 0.8.0
		 *
		 * @param bool $respect Respect DNT/GPC.
		 */
		if ( ! apply_filters( 'nvoos_docs_hub_respect_dnt', true ) ) {
			return false;
		}
		$gpc = isset( $_SERVER['HTTP_SEC_GPC'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_SEC_GPC'] ) ) : '';
		$dnt = isset( $_SERVER['HTTP_DNT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_DNT'] ) ) : '';
		return '1' === $gpc || '1' === $dnt;
	}

	/**
	 * Sanitize a short text value (control chars stripped, capped).
	 *
	 * @since 0.8.0
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Max characters.
	 * @return string
	 */
	public static function clean_text( $value, $max = 200 ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
		$value = sanitize_text_field( (string) $value );
		$value = trim( $value );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, (int) $max );
		}
		return substr( $value, 0, (int) $max );
	}

	/**
	 * Sanitize event meta through an allowlist (never IPs/UAs/emails).
	 *
	 * @since 0.8.0
	 *
	 * @param mixed $meta Raw meta map.
	 * @return array<string,mixed>
	 */
	public static function sanitize_meta( $meta ) {
		if ( ! is_array( $meta ) ) {
			return array();
		}
		$clean = array();
		foreach ( array( 'position', 'result_count', 'tokens' ) as $int_key ) {
			if ( isset( $meta[ $int_key ] ) && is_numeric( $meta[ $int_key ] ) ) {
				$clean[ $int_key ] = max( 0, (int) $meta[ $int_key ] );
			}
		}
		foreach ( array( 'surface', 'kind', 'reason', 'model', 'provider' ) as $string_key ) {
			if ( isset( $meta[ $string_key ] ) && is_scalar( $meta[ $string_key ] ) ) {
				$value = self::clean_text( $meta[ $string_key ], 40 );
				if ( '' !== $value ) {
					$clean[ $string_key ] = sanitize_key( $value );
				}
			}
		}
		if ( isset( $meta['refusal'] ) ) {
			$clean['refusal'] = ! empty( $meta['refusal'] );
		}
		if ( isset( $meta['cited'] ) && is_array( $meta['cited'] ) ) {
			$cited = array();
			foreach ( $meta['cited'] as $cited_slug ) {
				if ( ! is_scalar( $cited_slug ) ) {
					continue;
				}
				$cited_slug = strtolower( trim( (string) $cited_slug ) );
				if ( preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $cited_slug ) && ! in_array( $cited_slug, $cited, true ) ) {
					$cited[] = $cited_slug;
				}
				if ( count( $cited ) >= 8 ) {
					break;
				}
			}
			if ( ! empty( $cited ) ) {
				$clean['cited'] = $cited;
			}
		}
		if ( isset( $meta['question'] ) && is_scalar( $meta['question'] ) ) {
			$question = self::clean_text( $meta['question'], 200 );
			if ( '' !== $question ) {
				$clean['question'] = $question;
			}
		}
		return $clean;
	}

	/**
	 * Whether a slug exists in the manifest and is readable by the current user.
	 *
	 * @since 0.8.0
	 *
	 * @param string $slug Page slug.
	 * @return bool
	 */
	public static function is_visible_slug( $slug ) {
		$slug = self::clean_text( $slug, 200 );
		if ( '' === $slug ) {
			return false;
		}
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) || empty( $manifest['slug_map'] ) || ! is_array( $manifest['slug_map'] ) ) {
			return false;
		}
		$entry = isset( $manifest['slug_map'][ $slug ] ) && is_array( $manifest['slug_map'][ $slug ] ) ? $manifest['slug_map'][ $slug ] : null;
		if ( null === $entry ) {
			return false;
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			return NV_oOS_Docs_Hub_Visibility::can_read( $slug, $entry );
		}
		return true;
	}

	/**
	 * Record one event and update the daily rollups.
	 *
	 * @since 0.8.0
	 *
	 * @param string $type Event type.
	 * @param array  $args Optional: slug, query, result_slug, rating, source_class, meta.
	 * @return int|false Inserted event id or false when skipped.
	 */
	public static function record( $type, $args = array() ) {
		global $wpdb;

		if ( ! self::is_enabled() ) {
			return false;
		}
		$type = sanitize_key( (string) $type );
		if ( ! in_array( $type, self::INTERNAL_TYPES, true ) ) {
			return false;
		}
		if ( self::dnt_request() && ! in_array( $type, array( 'feedback' ), true ) ) {
			return false;
		}

		$args         = is_array( $args ) ? $args : array();
		$slug         = isset( $args['slug'] ) ? self::clean_text( $args['slug'], 200 ) : '';
		$query        = isset( $args['query'] ) ? self::clean_text( $args['query'], 200 ) : '';
		$result_slug  = isset( $args['result_slug'] ) ? self::clean_text( $args['result_slug'], 200 ) : '';
		$rating       = isset( $args['rating'] ) ? max( -1, min( 1, (int) $args['rating'] ) ) : 0;
		$source_class = isset( $args['source_class'] ) ? sanitize_key( (string) $args['source_class'] ) : '';
		if ( ! in_array( $source_class, self::SOURCE_CLASSES, true ) ) {
			$source_class = self::current_source_class();
		}
		$meta      = self::sanitize_meta( isset( $args['meta'] ) ? $args['meta'] : array() );
		$meta_json = empty( $meta ) ? null : wp_json_encode( $meta );
		$now       = gmdate( 'Y-m-d H:i:s' );
		$day       = gmdate( 'Y-m-d' );

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			NV_oOS_Docs_Hub_Events_Installer::events_table(),
			array(
				'type'         => $type,
				'source_class' => $source_class,
				'slug'         => $slug,
				'query'        => $query,
				'result_slug'  => $result_slug,
				'rating'       => $rating,
				'meta'         => $meta_json,
				'created_at'   => $now,
				'day'          => $day,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			return false;
		}
		$id = (int) $wpdb->insert_id;

		self::rollup_daily( $type, $source_class, $slug, $result_slug, $rating, $meta, $day );

		/**
		 * Fires after an analytics event is recorded.
		 *
		 * @since 0.8.0
		 *
		 * @param int    $id   Event id.
		 * @param string $type Event type.
		 * @param array  $args Clean event args.
		 */
		do_action( 'nvoos_docs_hub_event_recorded', $id, $type, $args );

		return $id;
	}

	/**
	 * Update daily counters for a recorded event.
	 *
	 * @since 0.8.0
	 *
	 * @param string $type         Event type.
	 * @param string $source_class Traffic class.
	 * @param string $slug         Page slug.
	 * @param string $result_slug  Result slug.
	 * @param int    $rating       Rating.
	 * @param array  $meta         Sanitized meta.
	 * @param string $day          Y-m-d day.
	 * @return void
	 */
	private static function rollup_daily( $type, $source_class, $slug, $result_slug, $rating, $meta, $day ) {
		if ( in_array( $type, array( 'page_view', 'page_read' ), true ) ) {
			self::bump_daily( 'page_view_' . $source_class, '', 1, $day );
			if ( '' !== $slug ) {
				self::bump_daily( 'view', $slug, 1, $day );
			}
			return;
		}
		if ( 'search' === $type ) {
			self::bump_daily( 'search', '', 1, $day );
			$count = isset( $meta['result_count'] ) ? (int) $meta['result_count'] : null;
			if ( 0 === $count || ( null === $count && '' === $result_slug ) ) {
				self::bump_daily( 'zero_result', '', 1, $day );
			}
			return;
		}
		if ( 'search_click' === $type ) {
			self::bump_daily( 'search_click', '', 1, $day );
			return;
		}
		if ( 'feedback' === $type ) {
			if ( $rating > 0 ) {
				self::bump_daily( 'feedback_up', '', 1, $day );
			} elseif ( $rating < 0 ) {
				self::bump_daily( 'feedback_down', '', 1, $day );
			}
			return;
		}
		if ( 'ai_answer' === $type ) {
			self::bump_daily( 'ai_answer', '', 1, $day );
			if ( ! empty( $meta['refusal'] ) ) {
				self::bump_daily( 'ai_refusal', '', 1, $day );
			}
			if ( ! empty( $meta['tokens'] ) && (int) $meta['tokens'] > 0 ) {
				self::bump_daily( 'ai_tokens', '', (int) $meta['tokens'], $day );
			}
			if ( ! empty( $meta['cited'] ) && is_array( $meta['cited'] ) ) {
				foreach ( $meta['cited'] as $cited_slug ) {
					if ( is_string( $cited_slug ) && '' !== $cited_slug ) {
						self::bump_daily( 'ai_cited', $cited_slug, 1, $day );
					}
				}
			}
			return;
		}
		if ( 'ai_feedback' === $type ) {
			if ( $rating > 0 ) {
				self::bump_daily( 'ai_feedback_up', '', 1, $day );
			} elseif ( $rating < 0 ) {
				self::bump_daily( 'ai_feedback_down', '', 1, $day );
			}
		}
	}

	/**
	 * Increment a daily counter.
	 *
	 * @since 0.8.0
	 *
	 * @param string $metric Metric name.
	 * @param string $slug   Optional slug.
	 * @param int    $value  Increment.
	 * @param string $day    Optional Y-m-d day (default UTC today).
	 * @return void
	 */
	public static function bump_daily( $metric, $slug = '', $value = 1, $day = '' ) {
		global $wpdb;
		$metric = substr( sanitize_key( (string) $metric ), 0, 40 );
		if ( '' === $metric ) {
			return;
		}
		$slug  = self::clean_text( $slug, 200 );
		$day   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $day ) ? (string) $day : gmdate( 'Y-m-d' );
		$value = max( 0, (int) $value );
		if ( 0 === $value ) {
			return;
		}
		$table = NV_oOS_Docs_Hub_Events_Installer::daily_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table name; all values are placeholders.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (day, metric, slug, value) VALUES (%s, %s, %s, %d) ON DUPLICATE KEY UPDATE value = value + %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table name; all values are placeholders.
				$day,
				$metric,
				$slug,
				$value,
				$value
			)
		);
	}

	/**
	 * Record a search event from a search surface.
	 *
	 * @since 0.8.0
	 *
	 * @param string $query        Search query.
	 * @param array  $results      Search results array.
	 * @param string $source_class Optional traffic class override.
	 * @param string $surface      Surface identifier (search|mcp).
	 * @return int|false
	 */
	public static function record_search( $query, $results, $source_class = '', $surface = 'search' ) {
		if ( ! self::is_enabled() ) {
			return false;
		}
		$query = self::clean_text( $query, 200 );
		if ( '' === $query ) {
			return false;
		}
		$results = is_array( $results ) ? $results : array();
		$top     = array();
		foreach ( $results as $result ) {
			if ( is_array( $result ) ) {
				$top = $result;
				break;
			}
		}
		$top_slug = isset( $top['slug'] ) ? (string) $top['slug'] : '';
		return self::record(
			'search',
			array(
				'query'        => $query,
				'result_slug'  => $top_slug,
				'source_class' => '' !== $source_class ? $source_class : '',
				'meta'         => array(
					'result_count' => count( $results ),
					'surface'      => $surface,
				),
			)
		);
	}

	/**
	 * Validate and ingest client events (POST /events).
	 *
	 * @since 0.8.0
	 *
	 * @param array  $events       Raw event list.
	 * @param string $source_class Traffic class for the request.
	 * @return array{accepted:int,skipped:int}
	 */
	public static function ingest_events( $events, $source_class = '' ) {
		$result = array(
			'accepted' => 0,
			'skipped'  => 0,
		);
		if ( ! self::is_enabled() || ! is_array( $events ) ) {
			return $result;
		}
		if ( '' === $source_class || ! in_array( $source_class, self::SOURCE_CLASSES, true ) ) {
			$source_class = self::current_source_class();
		}

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				++$result['skipped'];
				continue;
			}
			$type = isset( $event['type'] ) ? sanitize_key( (string) $event['type'] ) : '';
			if ( ! in_array( $type, self::CLIENT_TYPES, true ) ) {
				++$result['skipped'];
				continue;
			}
			$slug        = isset( $event['slug'] ) ? self::clean_text( $event['slug'], 200 ) : '';
			$query       = isset( $event['query'] ) ? self::clean_text( $event['query'], 200 ) : '';
			$result_slug = isset( $event['result_slug'] ) ? self::clean_text( $event['result_slug'], 200 ) : '';
			$meta        = self::sanitize_meta( isset( $event['meta'] ) ? $event['meta'] : array() );

			if ( 'page_view' === $type ) {
				if ( '' === $slug || ! self::is_visible_slug( $slug ) ) {
					++$result['skipped'];
					continue;
				}
			} elseif ( 'search' === $type ) {
				if ( '' === $query ) {
					++$result['skipped'];
					continue;
				}
				if ( '' !== $slug && ! self::is_visible_slug( $slug ) ) {
					++$result['skipped'];
					continue;
				}
				if ( '' !== $result_slug && ! self::is_visible_slug( $result_slug ) ) {
					$result_slug = '';
				}
			} elseif ( 'search_click' === $type ) {
				if ( '' === $result_slug && '' !== $slug ) {
					$result_slug = $slug;
				}
				if ( '' === $result_slug || ! self::is_visible_slug( $result_slug ) ) {
					++$result['skipped'];
					continue;
				}
				if ( '' !== $slug && ! self::is_visible_slug( $slug ) ) {
					$slug = '';
				}
			}

			$id = self::record(
				$type,
				array(
					'slug'         => $slug,
					'query'        => $query,
					'result_slug'  => $result_slug,
					'source_class' => $source_class,
					'meta'         => $meta,
				)
			);
			if ( false === $id ) {
				++$result['skipped'];
			} else {
				++$result['accepted'];
			}
		}

		return $result;
	}

	/**
	 * Prune events and daily rows older than the retention window.
	 *
	 * @since 0.8.0
	 *
	 * @return array{events:int,daily:int}
	 */
	public static function prune() {
		global $wpdb;
		$days   = self::retention_days();
		$cutoff = gmdate( 'Y-m-d', time() - ( $days * DAY_IN_SECONDS ) );
		$events = NV_oOS_Docs_Hub_Events_Installer::events_table();
		$daily  = NV_oOS_Docs_Hub_Events_Installer::daily_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table name.
		$deleted_events = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$events} WHERE day < %s", $cutoff ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table name.
		$deleted_daily = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$daily} WHERE day < %s", $cutoff ) );

		if ( class_exists( 'NV_oOS_Docs_Hub_Analytics' ) ) {
			NV_oOS_Docs_Hub_Analytics::clear_cache();
		}

		return array(
			'events' => $deleted_events,
			'daily'  => $deleted_daily,
		);
	}
}
