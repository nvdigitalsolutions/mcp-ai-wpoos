<?php
/**
 * NV oOS Docs Hub — Analytics aggregation and CSV export.
 *
 * Reads the daily rollup table plus the detailed events/feedback tables to
 * build date-ranged summaries for the Insights screen and streams filtered
 * CSV exports (with spreadsheet formula-injection escaping).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Analytics queries and CSV export.
 *
 * @since 0.8.0
 */
class NV_oOS_Docs_Hub_Analytics {

	/**
	 * Transient cache prefix.
	 *
	 * @var string
	 */
	const CACHE_PREFIX = 'nvoos_dh_analytics_';

	/**
	 * Normalize a date range (Y-m-d), defaulting to the last 30 days.
	 *
	 * @since 0.8.0
	 *
	 * @param string $from Start date.
	 * @param string $to   End date.
	 * @return array{from:string,to:string,days:int}
	 */
	public static function normalize_range( $from = '', $to = '' ) {
		$today = gmdate( 'Y-m-d' );
		$to    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $to ) ? (string) $to : $today;
		$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $from ) ? (string) $from : gmdate( 'Y-m-d', time() - ( 29 * DAY_IN_SECONDS ) );
		if ( $from > $to ) {
			$tmp  = $from;
			$from = $to;
			$to   = $tmp;
		}
		$days = (int) floor( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS ) + 1;
		return array(
			'from' => $from,
			'to'   => $to,
			'days' => max( 1, $days ),
		);
	}

	/**
	 * Build the date-ranged analytics summary.
	 *
	 * @since 0.8.0
	 *
	 * @param string $from Start date (Y-m-d).
	 * @param string $to   End date (Y-m-d).
	 * @return array
	 */
	public static function summary( $from = '', $to = '' ) {
		global $wpdb;

		$range = self::normalize_range( $from, $to );
		$key   = self::CACHE_PREFIX . md5( $range['from'] . '|' . $range['to'] );
		$ttl   = (int) apply_filters( 'nvoos_docs_hub_analytics_cache_ttl', 5 * MINUTE_IN_SECONDS );
		$cache = get_transient( $key );
		if ( is_array( $cache ) ) {
			return $cache;
		}

		$daily  = NV_oOS_Docs_Hub_Events_Installer::daily_table();
		$events = NV_oOS_Docs_Hub_Events_Installer::events_table();
		$fb     = NV_oOS_Docs_Hub_Feedback::table_name();

		$metrics = array_fill_keys( NV_oOS_Docs_Hub_Events::METRICS, 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT metric, SUM(value) AS total FROM {$daily} WHERE day BETWEEN %s AND %s GROUP BY metric", $range['from'], $range['to'] ), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$metric = (string) $row['metric'];
			if ( array_key_exists( $metric, $metrics ) ) {
				$metrics[ $metric ] = (int) $row['total'];
			}
		}

		$human   = $metrics['page_view_human'];
		$agent   = $metrics['page_view_agent'];
		$crawler = $metrics['page_view_crawler'];
		$unknown = $metrics['page_view_unknown'];
		$views   = $human + $agent + $crawler + $unknown;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$top_page_rows = $wpdb->get_results( $wpdb->prepare( "SELECT slug, SUM(value) AS total FROM {$daily} WHERE metric = %s AND day BETWEEN %s AND %s AND slug <> '' GROUP BY slug ORDER BY total DESC, slug ASC LIMIT 10", 'view', $range['from'], $range['to'] ), ARRAY_A );
		$top_pages     = array();
		foreach ( is_array( $top_page_rows ) ? $top_page_rows : array() as $row ) {
			$top_pages[] = array(
				'slug'  => (string) $row['slug'],
				'views' => (int) $row['total'],
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$pages_viewed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT slug) FROM {$daily} WHERE metric = %s AND day BETWEEN %s AND %s AND slug <> '' AND value > 0", 'view', $range['from'], $range['to'] ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$top_search_rows = $wpdb->get_results( $wpdb->prepare( "SELECT `query`, COUNT(*) AS total FROM {$events} WHERE type = %s AND day BETWEEN %s AND %s AND `query` <> '' GROUP BY `query` ORDER BY total DESC, `query` ASC LIMIT 10", 'search', $range['from'], $range['to'] ), ARRAY_A );
		$top_searches    = array();
		foreach ( is_array( $top_search_rows ) ? $top_search_rows : array() as $row ) {
			$top_searches[] = array(
				'query' => (string) $row['query'],
				'count' => (int) $row['total'],
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$zero_rows     = $wpdb->get_results( $wpdb->prepare( "SELECT `query`, COUNT(*) AS total FROM {$events} WHERE type = %s AND result_slug = '' AND day BETWEEN %s AND %s AND `query` <> '' GROUP BY `query` ORDER BY total DESC, `query` ASC LIMIT 10", 'search', $range['from'], $range['to'] ), ARRAY_A );
		$zero_searches = array();
		foreach ( is_array( $zero_rows ) ? $zero_rows : array() as $row ) {
			$zero_searches[] = array(
				'query' => (string) $row['query'],
				'count' => (int) $row['total'],
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$click_rows = $wpdb->get_results( $wpdb->prepare( "SELECT result_slug, COUNT(*) AS total FROM {$events} WHERE type = %s AND day BETWEEN %s AND %s AND result_slug <> '' GROUP BY result_slug ORDER BY total DESC, result_slug ASC LIMIT 10", 'search_click', $range['from'], $range['to'] ), ARRAY_A );
		$top_clicks = array();
		foreach ( is_array( $click_rows ) ? $click_rows : array() as $row ) {
			$top_clicks[] = array(
				'slug'  => (string) $row['result_slug'],
				'count' => (int) $row['total'],
			);
		}

		$fb_stats = array(
			'total' => 0,
			'up'    => 0,
			'down'  => 0,
			'open'  => 0,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$fb_row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(CASE WHEN rating > 0 THEN 1 ELSE 0 END) AS up_count, SUM(CASE WHEN rating < 0 THEN 1 ELSE 0 END) AS down_count, SUM(CASE WHEN dismissed_at IS NULL THEN 1 ELSE 0 END) AS open_count FROM {$fb} WHERE day BETWEEN %s AND %s", $range['from'], $range['to'] ), ARRAY_A );
		if ( is_array( $fb_row ) ) {
			$fb_stats['total'] = (int) ( $fb_row['total'] ?? 0 );
			$fb_stats['up']    = (int) ( $fb_row['up_count'] ?? 0 );
			$fb_stats['down']  = (int) ( $fb_row['down_count'] ?? 0 );
			$fb_stats['open']  = (int) ( $fb_row['open_count'] ?? 0 );
		}

		$searches = $metrics['search'];
		$clicks   = $metrics['search_click'];
		$ctr      = $searches > 0 ? round( ( $clicks / $searches ) * 100, 1 ) : 0.0;

		// Assistant metrics (0.11.0): aggregate counts + top cited pages.
		$ai_answers  = isset( $metrics['ai_answer'] ) ? (int) $metrics['ai_answer'] : 0;
		$ai_refusals = isset( $metrics['ai_refusal'] ) ? (int) $metrics['ai_refusal'] : 0;
		$ai_tokens   = isset( $metrics['ai_tokens'] ) ? (int) $metrics['ai_tokens'] : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$cited_rows = $wpdb->get_results( $wpdb->prepare( "SELECT slug, SUM(value) AS total FROM {$daily} WHERE metric = %s AND day BETWEEN %s AND %s AND slug <> '' GROUP BY slug ORDER BY total DESC, slug ASC LIMIT 10", 'ai_cited', $range['from'], $range['to'] ), ARRAY_A );
		$top_cited  = array();
		foreach ( is_array( $cited_rows ) ? $cited_rows : array() as $row ) {
			$top_cited[] = array(
				'slug'  => (string) $row['slug'],
				'count' => (int) $row['total'],
			);
		}
		$ai_feedback_up    = isset( $metrics['ai_feedback_up'] ) ? (int) $metrics['ai_feedback_up'] : 0;
		$ai_feedback_down  = isset( $metrics['ai_feedback_down'] ) ? (int) $metrics['ai_feedback_down'] : 0;
		$ai_feedback_total = $ai_feedback_up + $ai_feedback_down;
		$ai_satisfaction   = $ai_feedback_total > 0 ? round( ( $ai_feedback_up / $ai_feedback_total ) * 100, 1 ) : null;

		$health = array();
		if ( class_exists( 'NV_oOS_Docs_Hub_Audit' ) ) {
			$health = NV_oOS_Docs_Hub_Audit::get_summary();
		}

		$summary = array(
			'range'          => $range,
			'views'          => array(
				'total'   => $views,
				'human'   => $human,
				'agent'   => $agent,
				'crawler' => $crawler,
				'unknown' => $unknown,
			),
			'pages_viewed'   => $pages_viewed,
			'top_pages'      => $top_pages,
			'search'         => array(
				'total'        => $searches,
				'clicks'       => $clicks,
				'zero_results' => $metrics['zero_result'],
				'ctr'          => $ctr,
				'top_queries'  => $top_searches,
				'zero_queries' => $zero_searches,
				'top_clicks'   => $top_clicks,
			),
			'feedback'       => array(
				'total' => $fb_stats['total'],
				'up'    => $fb_stats['up'],
				'down'  => $fb_stats['down'],
				'open'  => $fb_stats['open'],
			),
			'assistant'      => array(
				'answers'       => $ai_answers,
				'refusals'      => $ai_refusals,
				'tokens'        => $ai_tokens,
				'feedback_up'   => $ai_feedback_up,
				'feedback_down' => $ai_feedback_down,
				'satisfaction'  => $ai_satisfaction,
				'top_cited'     => $top_cited,
			),
			'content_health' => $health,
		);

		/**
		 * Filter the analytics summary before caching.
		 *
		 * @since 0.8.0
		 *
		 * @param array $summary Summary payload.
		 * @param array $range   Normalized date range.
		 */
		$summary = apply_filters( 'nvoos_docs_hub_analytics_summary', $summary, $range );
		set_transient( $key, $summary, max( 0, $ttl ) );

		return $summary;
	}

	/**
	 * Clear cached analytics summaries.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function clear_cache() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed options table lookup by transient prefix.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . self::CACHE_PREFIX ) . '%'
			)
		);
		foreach ( is_array( $names ) ? $names : array() as $name ) {
			$name = (string) $name;
			if ( 0 !== strpos( $name, '_transient_' ) ) {
				continue;
			}
			// delete_transient() also clears the object cache so a persistent
			// cache never serves a stale summary after dismissal/pruning.
			delete_transient( substr( $name, strlen( '_transient_' ) ) );
		}
	}

	/**
	 * Escape a CSV cell against spreadsheet formula injection.
	 *
	 * @since 0.8.0
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Build a CSV export for a dataset.
	 *
	 * @since 0.8.0
	 *
	 * @param string $dataset events|feedback|searches.
	 * @param array  $args    Optional: from, to.
	 * @return string CSV text.
	 */
	public static function export_csv( $dataset, $args = array() ) {
		global $wpdb;

		$dataset = sanitize_key( (string) $dataset );
		if ( ! in_array( $dataset, array( 'events', 'feedback', 'searches', 'assistant' ), true ) ) {
			$dataset = 'events';
		}
		$args  = is_array( $args ) ? $args : array();
		$range = self::normalize_range( isset( $args['from'] ) ? $args['from'] : '', isset( $args['to'] ) ? $args['to'] : '' );

		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://temp in-memory stream for CSV assembly.
		if ( false === $handle ) {
			return '';
		}

		$write = static function ( $row ) use ( $handle ) {
			fputcsv( $handle, array_map( array( __CLASS__, 'csv_safe' ), (array) $row ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Writing to php://temp stream.
		};

		if ( 'feedback' === $dataset ) {
			$table = NV_oOS_Docs_Hub_Feedback::table_name();
			$write( array( 'id', 'slug', 'kind', 'rating', 'comment', 'section_anchor', 'code_hash', 'source_class', 'page_url', 'contact_email', 'status', 'dismissed_at', 'created_at', 'day' ) );
			$last = 0;
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
				$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT id, slug, kind, rating, comment, section_anchor, code_hash, source_class, page_url, contact_email, status, dismissed_at, created_at, day FROM {$table} WHERE day BETWEEN %s AND %s AND id > %d ORDER BY id ASC LIMIT 500", $range['from'], $range['to'], $last ), ARRAY_A );
				$row_count = 0;
				foreach ( is_array( $rows ) ? $rows : array() as $row ) {
					$last = (int) $row['id'];
					$write( array_values( $row ) );
					++$row_count;
				}
			} while ( 500 === $row_count );
		} elseif ( 'assistant' === $dataset ) {
			$daily = NV_oOS_Docs_Hub_Events_Installer::daily_table();
			$write( array( 'metric', 'slug', 'total' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT metric, slug, SUM(value) AS total FROM {$daily} WHERE metric IN (%s, %s, %s, %s, %s, %s) AND day BETWEEN %s AND %s GROUP BY metric, slug ORDER BY metric ASC, total DESC, slug ASC", 'ai_answer', 'ai_refusal', 'ai_tokens', 'ai_cited', 'ai_feedback_up', 'ai_feedback_down', $range['from'], $range['to'] ), ARRAY_A );
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$write( array( $row['metric'], $row['slug'], $row['total'] ) );
			}
		} elseif ( 'searches' === $dataset ) {
			$events = NV_oOS_Docs_Hub_Events_Installer::events_table();
			$write( array( 'query', 'total', 'zero_results' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT `query`, COUNT(*) AS total, SUM(CASE WHEN result_slug = '' THEN 1 ELSE 0 END) AS zero_results FROM {$events} WHERE type = %s AND day BETWEEN %s AND %s AND `query` <> '' GROUP BY `query` ORDER BY total DESC, `query` ASC", 'search', $range['from'], $range['to'] ), ARRAY_A );
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				$write( array( $row['query'], $row['total'], $row['zero_results'] ) );
			}
		} else {
			$events = NV_oOS_Docs_Hub_Events_Installer::events_table();
			$write( array( 'id', 'type', 'source_class', 'slug', 'query', 'result_slug', 'rating', 'day', 'created_at' ) );
			$last = 0;
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
				$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT id, type, source_class, slug, `query`, result_slug, rating, day, created_at FROM {$events} WHERE day BETWEEN %s AND %s AND id > %d ORDER BY id ASC LIMIT 500", $range['from'], $range['to'], $last ), ARRAY_A );
				$row_count = 0;
				foreach ( is_array( $rows ) ? $rows : array() as $row ) {
					$last = (int) $row['id'];
					$write( array_values( $row ) );
					++$row_count;
				}
			} while ( 500 === $row_count );
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://temp stream.
		return $csv;
	}
}
