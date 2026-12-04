<?php
/**
 * Booking adapter (ecosystem port — Wave F2, calendar jet-sync batch).
 *
 * Ported from the base Pro addon's `addons/pro/includes/adapters/class-wp-mcp-ai-jetappointment-adapter.php` for the standalone
 * `nvoos-content-graph-pro` addon. Kept byte-identical. The base Pro
 * addon owns the class in monolith installs — the addon's autoloader
 * skips its copy when `NVOOS_CONTENT_GRAPH_PRO_PATH` is defined (see the plugin
 * entry).
 *
 * Documented deviations: `declare(strict_types=1)` added; text domain
 * `nvoos-content-graph-pro`; no path constants — no path swaps.
 *
 * @package NvoosContentGraphPro
 * @since 1.1.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WP_MCP_AI_JetAppointment_Adapter
 *
 * @since 1.5.0
 */
class WP_MCP_AI_JetAppointment_Adapter implements WP_MCP_AI_Booking_Adapter_Interface {

	/**
	 * Adapter slug.
	 *
	 * @var string
	 */
	const SLUG = 'jetappointment';

	/**
	 * Transient key prefix for caching provider/service lists.
	 *
	 * @var string
	 */
	const CACHE_PREFIX = 'wp_mcp_ai_ja_cache_';

	/**
	 * Cache TTL in seconds (5 minutes).
	 *
	 * @var int
	 */
	const CACHE_TTL = 300;

	/**
	 * JetAppointment settings, supporting both the current option name
	 * (`jet-apb-settings`) and the legacy/alternate name.
	 *
	 * @return array
	 */
	private static function get_plugin_settings() {
		$settings = get_option( 'jet-apb-settings' );
		if ( is_array( $settings ) && ! empty( $settings ) ) {
			return $settings;
		}

		$legacy = get_option( 'jet_appointment_settings' );
		return is_array( $legacy ) ? $legacy : array();
	}

	/**
	 * Resolve the configured provider/service CPT slug.
	 *
	 * @param array  $settings Plugin settings.
	 * @param string $role     `providers` or `services`.
	 * @return string Sanitized CPT slug, or ''.
	 */
	private static function get_cpt_slug( array $settings, $role ) {
		$keys = 'providers' === $role
			? array( 'providers_cpt', 'provider_post_type' )
			: array( 'services_cpt', 'service_post_type' );

		foreach ( $keys as $key ) {
			if ( ! empty( $settings[ $key ] ) ) {
				return sanitize_key( $settings[ $key ] );
			}
		}

		return '';
	}

	/**
	 * The appointments table. JetAppointment 2.x uses the plural name; older
	 * builds used the singular one. Prefer whichever exists.
	 *
	 * @return string
	 */
	private static function get_appointments_table() {
		global $wpdb;

		$plural = $wpdb->prefix . 'jet_appointments';
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $plural ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		return $exists ? $plural : $wpdb->prefix . 'jet_appointment';
	}

	/**
	 * Convert an `H:i` (or `H:i:s`) clock value to minutes since midnight.
	 *
	 * @param mixed $value Clock value.
	 * @return int|null
	 */
	private static function parse_hhmm( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{1,2}):(\d{2})/', trim( $value ), $matches ) ) {
			return null;
		}

		$hours   = min( 23, absint( $matches[1] ) );
		$minutes = min( 59, absint( $matches[2] ) );

		return ( $hours * 60 ) + $minutes;
	}

	/**
	 * Whether a JetAppointment excluded-date entry covers the given date.
	 *
	 * The refresh endpoint returns DAY timestamps, often with `start === end`
	 * and `is_full: true` (a day off / fully booked). A zero-length range never
	 * overlaps, so the old check silently ignored all 6,463 exclusions on the
	 * Ayuwanna site.
	 *
	 * @param string       $date     Local `Y-m-d`.
	 * @param int          $start_ts Candidate start timestamp.
	 * @param int          $end_ts   Candidate end timestamp.
	 * @param array        $excluded Raw excluded-date rows.
	 * @param DateTimeZone $timezone Site timezone.
	 * @return bool
	 */
	private static function is_excluded( $date, $start_ts, $end_ts, array $excluded, DateTimeZone $timezone ) {
		foreach ( $excluded as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$ex_start = isset( $entry['start'] ) ? absint( $entry['start'] ) : 0;
			$ex_end   = isset( $entry['end'] ) ? absint( $entry['end'] ) : 0;

			if ( ! $ex_start ) {
				continue;
			}

			if ( $ex_start === $ex_end ) {
				if ( wp_date( 'Y-m-d', $ex_start, $timezone ) === $date ) {
					return true;
				}
				continue;
			}

			if ( $start_ts < $ex_end && $end_ts > $ex_start ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * {@inheritdoc}
	 */
	public static function is_available() {
		global $wpdb;

		// 1. JetEngine must be active (JetAppointment depends on it).
		if ( ! function_exists( 'jet_engine' ) ) {
			return false;
		}

		// 2. The appointments table must exist (plural in 2.x, singular legacy).
		$table  = self::get_appointments_table();
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! $exists ) {
			return false;
		}

		// 3. JetAppointment must be configured (current or legacy option name).
		if ( empty( self::get_plugin_settings() ) ) {
			return false;
		}

		// 4. Integration must not be explicitly disabled in NV oOS settings.
		$nv_settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( isset( $nv_settings['enable_jetappointment_integration'] )
			&& empty( $nv_settings['enable_jetappointment_integration'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public static function get_unavailable_reason() {
		if ( ! function_exists( 'jet_engine' ) ) {
			return __( 'JetEngine plugin is not active. JetAppointment requires JetEngine.', 'nvoos-content-graph-pro' );
		}

		global $wpdb;
		$table  = self::get_appointments_table();
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( ! $exists ) {
			return __( 'JetAppointment database table not found. Ensure the JetAppointment plugin is installed and activated.', 'nvoos-content-graph-pro' );
		}

		if ( empty( self::get_plugin_settings() ) ) {
			return __( 'JetAppointment is not configured. Set up provider and service CPTs in JetAppointment settings.', 'nvoos-content-graph-pro' );
		}

		return __( 'JetAppointment integration is disabled in NV oOS settings.', 'nvoos-content-graph-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return self::SLUG;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label() {
		return __( 'JetAppointment', 'nvoos-content-graph-pro' );
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $filters Filter criteria.
	 * @param int   $limit   Max results.
	 * @param int   $offset  Pagination offset.
	 */
	public function get_bookings( array $filters = array(), $limit = 50, $offset = 0 ) {
		$query_args = array(
			'per_page' => min( absint( $limit ), 100 ),
			'page'     => max( 1, floor( absint( $offset ) / max( 1, absint( $limit ) ) ) + 1 ),
		);

		if ( ! empty( $filters['date_from'] ) ) {
			$query_args['date_from'] = sanitize_text_field( $filters['date_from'] );
		}
		if ( ! empty( $filters['date_to'] ) ) {
			$query_args['date_to'] = sanitize_text_field( $filters['date_to'] );
		}
		if ( ! empty( $filters['status'] ) ) {
			$query_args['status'] = sanitize_key( $filters['status'] );
		}
		if ( ! empty( $filters['provider_id'] ) ) {
			$query_args['provider'] = absint( $filters['provider_id'] );
		}
		if ( ! empty( $filters['service_id'] ) ) {
			$query_args['service'] = absint( $filters['service_id'] );
		}

		$response = $this->api_request( 'appointments-list', 'GET', $query_args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$items = array();
		$raw   = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

		foreach ( $raw as $item ) {
			$items[] = $this->map_appointment_to_canonical( $item );
		}

		return array(
			'success' => true,
			'items'   => $items,
			'total'   => isset( $response['total'] ) ? absint( $response['total'] ) : count( $items ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param int|string $booking_id External booking ID.
	 */
	public function get_booking( $booking_id ) {
		$response = $this->api_request( 'get-appointment/' . absint( $booking_id ), 'GET' );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = isset( $response['data'] ) ? $response['data'] : $response;

		return array(
			'success' => true,
			'booking' => $this->map_appointment_to_canonical( $data ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $data Booking data.
	 */
	public function create_booking( array $data ) {
		$payload = array(
			array(
				'service'            => absint( $data['service'] ?? 0 ),
				'provider'           => absint( $data['provider'] ?? 0 ),
				'date'               => sanitize_text_field( $data['date'] ?? '' ),
				'date_timestamp'     => absint( $data['date_timestamp'] ?? 0 ),
				'slot'               => sanitize_text_field( $data['slot'] ?? '' ),
				'slot_end'           => sanitize_text_field( $data['slot_end'] ?? '' ),
				'slot_timestamp'     => absint( $data['slot_timestamp'] ?? 0 ),
				'slot_end_timestamp' => absint( $data['slot_end_timestamp'] ?? 0 ),
				'status'             => sanitize_key( $data['status'] ?? 'pending' ),
				'user_email'         => sanitize_email( $data['user_email'] ?? '' ),
			),
		);

		$response = $this->api_request( 'appointment-add-appointment', 'POST', $payload );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$created = isset( $response['data'][0] ) ? $response['data'][0] : array();

		return array(
			'success'    => true,
			'booking_id' => isset( $created['ID'] ) ? absint( $created['ID'] ) : 0,
			'booking'    => $this->map_appointment_to_canonical( $created ),
			'message'    => __( 'Appointment created successfully in JetAppointment.', 'nvoos-content-graph-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param int|string $booking_id External booking ID.
	 * @param array      $data       Fields to update.
	 */
	public function update_booking( $booking_id, array $data ) {
		// The route carries the ID in the path; keep it out of the body.
		unset( $data['id'] );

		$response = $this->api_request( 'update-appointment/' . absint( $booking_id ), 'POST', $data );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$updated = isset( $response['data'] ) ? $response['data'] : $response;

		return array(
			'success' => true,
			'booking' => $this->map_appointment_to_canonical( $updated ),
			'message' => __( 'Appointment updated in JetAppointment.', 'nvoos-content-graph-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param int|string $booking_id External booking ID.
	 * @param string     $reason     Cancellation reason.
	 */
	public function cancel_booking( $booking_id, $reason = '' ) {
		// JetAppointment deletes by a list of IDs (POST), not a DELETE ?id=.
		$response = $this->api_request( 'delete-appointment', 'POST', array( 'items' => array( absint( $booking_id ) ) ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'success' => true,
			'message' => __( 'Appointment cancelled in JetAppointment.', 'nvoos-content-graph-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $start_time Start datetime.
	 * @param string $end_time   End datetime.
	 * @param array  $context    Optional context.
	 */
	public function check_availability( $start_time, $end_time, array $context = array() ) {
		$service_id  = isset( $context['service_id'] ) ? absint( $context['service_id'] ) : 0;
		$provider_id = isset( $context['provider_id'] ) ? absint( $context['provider_id'] ) : 0;
		$timezone    = wp_timezone();
		$start       = self::parse_local_datetime( $start_time, $timezone );
		$end         = self::parse_local_datetime( $end_time, $timezone );

		if ( ! $start || ! $end || $end <= $start ) {
			return new WP_Error(
				'ja_invalid_range',
				__( 'A valid start_time and end_time are required (site-local Y-m-d H:i:s).', 'nvoos-content-graph-pro' )
			);
		}

		$response = $this->api_request(
			'appointment-refresh-date',
			'GET',
			array(
				'service'  => $service_id,
				'provider' => $provider_id,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data            = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();
		$settings        = self::get_plugin_settings();
		$available_days  = isset( $data['availableWeekDays'] ) ? array_map( 'strtolower', (array) $data['availableWeekDays'] ) : array();
		$excluded        = isset( $data['excludedDates'] ) ? (array) $data['excludedDates'] : array();
		$weekday         = strtolower( $start->format( 'l' ) );
		$date            = $start->format( 'Y-m-d' );
		$conflicts       = array();

		if ( $available_days && ! in_array( $weekday, $available_days, true ) ) {
			$conflicts[] = array(
				'start'   => $start->format( 'Y-m-d H:i:s' ),
				'end'     => $end->format( 'Y-m-d H:i:s' ),
				'reason'  => 'day_not_available',
				'source'  => 'jetappointment',
			);
		} elseif ( self::is_excluded( $date, $start->getTimestamp(), $end->getTimestamp(), $excluded, $timezone ) ) {
			$conflicts[] = array(
				'start'   => $start->format( 'Y-m-d H:i:s' ),
				'end'     => $end->format( 'Y-m-d H:i:s' ),
				'reason'  => 'day_off',
				'source'  => 'jetappointment',
			);
		} else {
			$ranges = isset( $settings['working_hours'][ $weekday ] ) ? (array) $settings['working_hours'][ $weekday ] : array();
			$fits   = false;

			for ( $cursor = $start; $cursor < $end; $cursor = $cursor->modify( '+1 day' ) ) {
				$day_start = $cursor->setTime( 0, 0 );
				$day_end   = $day_start;
				$range_ok  = false;

				foreach ( $ranges as $range ) {
					$from = self::parse_hhmm( isset( $range['from'] ) ? $range['from'] : '' );
					$to   = self::parse_hhmm( isset( $range['to'] ) ? $range['to'] : '' );

					if ( null === $from || null === $to || $to <= $from ) {
						continue;
					}

					$day_end = $day_start->setTime( intdiv( $to, 60 ), $to % 60 );
					$range_ok = $range_ok || ( $start >= $day_start->setTime( intdiv( $from, 60 ), $from % 60 ) && $end <= $day_end );
				}

				if ( $range_ok ) {
					$fits = true;
					break;
				}
			}

			if ( ! $fits ) {
				$conflicts[] = array(
					'start'  => $start->format( 'Y-m-d H:i:s' ),
					'end'    => $end->format( 'Y-m-d H:i:s' ),
					'reason' => 'outside_working_hours',
					'source' => 'jetappointment',
				);
			}
		}

		$available = empty( $conflicts );
		$reasons   = array();

		if ( ! $available ) {
			$reasons[] = sprintf(
				/* translators: %d: number of conflicting slots in JetAppointment */
				_n(
					'%d conflicting time slot found in JetAppointment.',
					'%d conflicting time slots found in JetAppointment.',
					count( $conflicts ),
					'nvoos-content-graph-pro'
				),
				count( $conflicts )
			);
		}

		return array(
			'success'   => true,
			'available' => $available,
			'conflicts' => $conflicts,
			'reasons'   => $reasons,
		);
	}

	/**
	 * Parse a site-local datetime in the formats the tools accept.
	 *
	 * @param mixed        $value    Date/time string.
	 * @param DateTimeZone $timezone Site timezone.
	 * @return DateTimeImmutable|null
	 */
	private static function parse_local_datetime( $value, DateTimeZone $timezone ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d' ) as $format ) {
			$parsed = DateTimeImmutable::createFromFormat( '!' . $format, $value, $timezone );
			if ( false !== $parsed ) {
				return $parsed;
			}
		}

		return null;
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $date             Date to query.
	 * @param int    $duration_minutes Slot duration.
	 * @param array  $context          Optional context.
	 */
	public function get_available_slots( $date, $duration_minutes = 60, array $context = array() ) {
		$service_id  = isset( $context['service_id'] ) ? absint( $context['service_id'] ) : 0;
		$provider_id = isset( $context['provider_id'] ) ? absint( $context['provider_id'] ) : 0;
		$timezone    = wp_timezone();
		$day         = self::parse_local_datetime( $date, $timezone );

		if ( ! $day ) {
			return new WP_Error( 'ja_invalid_date', __( 'A valid date (Y-m-d) is required.', 'nvoos-content-graph-pro' ) );
		}

		$response = $this->api_request(
			'appointment-refresh-date',
			'GET',
			array(
				'service'  => $service_id,
				'provider' => $provider_id,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data           = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();
		$settings       = self::get_plugin_settings();
		$available_days = isset( $data['availableWeekDays'] ) ? array_map( 'strtolower', (array) $data['availableWeekDays'] ) : array();
		$excluded       = isset( $data['excludedDates'] ) ? (array) $data['excludedDates'] : array();
		$weekday        = strtolower( $day->format( 'l' ) );
		$date_string    = $day->format( 'Y-m-d' );

		if ( $available_days && ! in_array( $weekday, $available_days, true ) ) {
			return array(
				'success' => true,
				'date'    => $date_string,
				'slots'   => array(),
				'total'   => 0,
				'message' => __( 'This day is not available for appointments.', 'nvoos-content-graph-pro' ),
			);
		}

		$default_minutes = max( 5, (int) round( absint( isset( $settings['default_slot'] ) ? $settings['default_slot'] : 1800 ) / 60 ) );
		$maximum_minutes = isset( $settings['max_duration'] ) ? absint( $settings['max_duration'] ) / 60 : 0;
		$duration        = absint( $duration_minutes ) ? absint( $duration_minutes ) : $default_minutes;
		if ( $maximum_minutes > 0 ) {
			$duration = min( $duration, (int) $maximum_minutes );
		}
		$duration       = max( 5, $duration );
		$step           = max( 1, (int) round( absint( isset( $settings['step_duration'] ) ? $settings['step_duration'] : 300 ) / 60 ) );
		$buffer_before  = max( 0, absint( isset( $settings['buffer_before'] ) ? $settings['buffer_before'] : 0 ) );
		$buffer_after   = max( 0, absint( isset( $settings['buffer_after'] ) ? $settings['buffer_after'] : 0 ) );
		$ranges         = isset( $settings['working_hours'][ $weekday ] ) ? (array) $settings['working_hours'][ $weekday ] : array();
		$slots          = array();

		if ( self::is_excluded( $date_string, $day->getTimestamp(), $day->getTimestamp() + 86399, $excluded, $timezone ) ) {
			return array(
				'success' => true,
				'date'    => $date_string,
				'slots'   => array(),
				'total'   => 0,
				'message' => __( 'This day is closed or fully booked in JetAppointment.', 'nvoos-content-graph-pro' ),
			);
		}

		foreach ( $ranges as $range ) {
			$from = self::parse_hhmm( isset( $range['from'] ) ? $range['from'] : '' );
			$to   = self::parse_hhmm( isset( $range['to'] ) ? $range['to'] : '' );

			if ( null === $from || null === $to || $to <= $from ) {
				continue;
			}

			$range_start = $day->setTime( intdiv( $from, 60 ), $from % 60 );
			$range_end   = $day->setTime( intdiv( $to, 60 ), $to % 60 );

			for ( $cursor = $range_start; $cursor->getTimestamp() + ( $duration * 60 ) <= $range_end->getTimestamp(); $cursor = $cursor->modify( '+' . $step . ' minutes' ) ) {
				$start_ts = $cursor->getTimestamp() - ( $buffer_before * 60 );
				$end_ts   = $cursor->getTimestamp() + ( $duration * 60 ) + ( $buffer_after * 60 );

				if ( self::is_excluded( $date_string, $start_ts, $end_ts, $excluded, $timezone ) ) {
					continue;
				}

				$end_dt = ( new DateTimeImmutable( '@' . ( $cursor->getTimestamp() + ( $duration * 60 ) ) ) )->setTimezone( $timezone );

				$slots[] = array(
					'start_time'       => $cursor->format( 'Y-m-d H:i:s' ),
					'end_time'         => $end_dt->format( 'Y-m-d H:i:s' ),
					'available'        => true,
					'source'           => 'jetappointment',
					'service_id'       => $service_id,
					'provider_id'      => $provider_id,
					'duration_minutes' => $duration,
				);
			}
		}

		return array(
			'success' => true,
			'date'    => $date_string,
			'slots'   => $slots,
			'total'   => count( $slots ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $filters Optional filters.
	 */
	public function get_providers( array $filters = array() ) {
		$ja_settings = self::get_plugin_settings();
		$cpt_slug    = self::get_cpt_slug( $ja_settings, 'providers' );

		if ( empty( $cpt_slug ) ) {
			return new WP_Error(
				'no_provider_cpt',
				__( 'No provider post type configured in JetAppointment settings.', 'nvoos-content-graph-pro' )
			);
		}

		// Check cache.
		$cache_key = self::CACHE_PREFIX . 'providers_' . md5( wp_json_encode( array( $filters, $cpt_slug ) ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$query_args = array(
			'post_type'      => $cpt_slug,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( ! empty( $filters['search'] ) ) {
			$query_args['s'] = sanitize_text_field( $filters['search'] );
		}

		$query     = new WP_Query( $query_args );
		$providers = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$providers[] = array(
					'id'          => get_the_ID(),
					'name'        => get_the_title(),
					'description' => wp_strip_all_tags( get_the_content() ),
					'post_type'   => $cpt_slug,
					'source'      => 'jetappointment',
				);
			}
			wp_reset_postdata();
		}

		$result = array(
			'success'   => true,
			'providers' => $providers,
			'total'     => count( $providers ),
		);

		set_transient( $cache_key, $result, self::CACHE_TTL );

		return $result;
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $filters Optional filters.
	 */
	public function get_services( array $filters = array() ) {
		$ja_settings = self::get_plugin_settings();
		$cpt_slug    = self::get_cpt_slug( $ja_settings, 'services' );

		if ( empty( $cpt_slug ) ) {
			return new WP_Error(
				'no_service_cpt',
				__( 'No service post type configured in JetAppointment settings.', 'nvoos-content-graph-pro' )
			);
		}

		// Check cache.
		$cache_key = self::CACHE_PREFIX . 'services_' . md5( wp_json_encode( array( $filters, $cpt_slug ) ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$query_args = array(
			'post_type'      => $cpt_slug,
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( ! empty( $filters['search'] ) ) {
			$query_args['s'] = sanitize_text_field( $filters['search'] );
		}

		$query    = new WP_Query( $query_args );
		$services = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$duration = absint( get_post_meta( get_the_ID(), '_service_duration', true ) );
				if ( ! $duration ) {
					$duration = absint( get_post_meta( get_the_ID(), '_app_duration', true ) );
				}
				if ( ! $duration ) {
					$duration = max( 5, (int) round( absint( isset( $ja_settings['default_slot'] ) ? $ja_settings['default_slot'] : 1800 ) / 60 ) );
				}

				$price_raw = get_post_meta( get_the_ID(), '_service_price', true );
				if ( '' === $price_raw ) {
					$price_raw = get_post_meta( get_the_ID(), '_app_price', true );
				}

				$services[] = array(
					'id'               => get_the_ID(),
					'name'             => get_the_title(),
					'description'      => wp_strip_all_tags( get_the_content() ),
					'post_type'        => $cpt_slug,
					'source'           => 'jetappointment',
					'duration_minutes' => $duration,
					'price'            => is_numeric( $price_raw ) ? floatval( $price_raw ) : null,
				);
			}
			wp_reset_postdata();
		}

		$result = array(
			'success'  => true,
			'services' => $services,
			'total'    => count( $services ),
		);

		set_transient( $cache_key, $result, self::CACHE_TTL );

		return $result;
	}

	/**
	 * {@inheritdoc}
	 */
	public function health_check() {
		$checks = array();

		// Check 1: JetEngine active.
		$checks['jetengine_active'] = function_exists( 'jet_engine' );

		// Check 2: Database table exists.
		global $wpdb;
		$table                  = $wpdb->prefix . 'jet_appointment';
		$checks['table_exists'] = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		// Check 3: REST API reachable.
		$api_response     = $this->api_request( 'appointments-list', 'GET', array( 'per_page' => 1 ) );
		$checks['api_ok'] = ! is_wp_error( $api_response );

		// Check 4: Configuration present.
		$ja_settings             = get_option( 'jet_appointment_settings', array() );
		$checks['is_configured'] = ! empty( $ja_settings );

		$all_healthy = $checks['jetengine_active'] && $checks['table_exists'] && $checks['api_ok'] && $checks['is_configured'];

		$message = $all_healthy
			? __( 'JetAppointment adapter is healthy.', 'nvoos-content-graph-pro' )
			: __( 'JetAppointment adapter has issues.', 'nvoos-content-graph-pro' );

		if ( ! $checks['api_ok'] && is_wp_error( $api_response ) ) {
			$message .= ' ' . $api_response->get_error_message();
		}

		return array(
			'success' => true,
			'healthy' => $all_healthy,
			'checks'  => $checks,
			'message' => $message,
		);
	}

	// -------------------------------------------------------------------------
	// Private Helpers
	// -------------------------------------------------------------------------

	/**
	 * Make an authenticated request to the JetAppointment REST API.
	 *
	 * @since 1.5.0
	 * @param string $endpoint Relative endpoint path (e.g. 'add-appointment').
	 * @param string $method   HTTP method (GET, POST, DELETE).
	 * @param array  $params   Query params for GET, body for POST.
	 * @return array|WP_Error  Decoded JSON response or error.
	 */
	private function api_request( $endpoint, $method = 'GET', array $params = array() ) {
		$url = rest_url( 'jet-engine/v2/' . ltrim( $endpoint, '/' ) );

		$credentials = $this->get_api_credentials();
		if ( empty( $credentials ) ) {
			return new WP_Error(
				'ja_no_credentials',
				__( 'JetAppointment API credentials are not configured. Add credentials in NV oOS → Settings → Calendar Booking.', 'nvoos-content-graph-pro' )
			);
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $credentials ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Application Password auth requires Base64 encoding per RFC 7617.
				'Content-Type'  => 'application/json',
			),
			'timeout' => 30,
		);

		if ( 'GET' === strtoupper( $method ) && ! empty( $params ) ) {
			$url = add_query_arg( array_map( 'strval', $params ), $url );
		} elseif ( ! empty( $params ) ) {
			$args['body'] = wp_json_encode( $params );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( $code >= 400 ) {
			return new WP_Error(
				'ja_api_error',
				sprintf(
					/* translators: 1: HTTP status code, 2: API error message */
					__( 'JetAppointment API returned %1$d: %2$s', 'nvoos-content-graph-pro' ),
					$code,
					isset( $data['message'] ) ? sanitize_text_field( $data['message'] ) : __( 'Unknown error', 'nvoos-content-graph-pro' )
				)
			);
		}

		return $data;
	}

	/**
	 * Get API credentials from Password Vault or legacy option.
	 *
	 * @since 1.5.0
	 * @return string "username:application_password" for Basic Auth.
	 */
	private function get_api_credentials() {
		// Try Password Vault first.
		if ( function_exists( 'wp_mcp_ai_get_secret' ) ) {
			$secret = wp_mcp_ai_get_secret( 'jetappointment_api' );
			if ( ! empty( $secret ) ) {
				return $secret;
			}
		}

		// Fallback: legacy option.
		$legacy = get_option( 'wp_mcp_ai_jetappointment_api_credentials', '' );
		return is_string( $legacy ) ? $legacy : '';
	}

	/**
	 * Map a raw JetAppointment record to the canonical booking envelope.
	 *
	 * @since 1.5.0
	 * @param array $raw Raw appointment data from REST API.
	 * @return array Canonical booking array.
	 */
	private function map_appointment_to_canonical( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		$date     = isset( $raw['date'] ) ? sanitize_text_field( $raw['date'] ) : '';
		$slot     = isset( $raw['slot'] ) ? sanitize_text_field( $raw['slot'] ) : '';
		$slot_end = isset( $raw['slot_end'] ) ? sanitize_text_field( $raw['slot_end'] ) : '';
		$date_ts  = isset( $raw['date_timestamp'] ) ? absint( $raw['date_timestamp'] ) : 0;

		// Build ISO datetime strings.
		$date_obj   = $date_ts ? gmdate( 'Y-m-d', $date_ts ) : $date;
		$start_time = $date_obj && $slot ? $date_obj . ' ' . $slot : '';
		$end_time   = $date_obj && $slot_end ? $date_obj . ' ' . $slot_end : '';

		return array(
			'id'                 => isset( $raw['ID'] ) ? absint( $raw['ID'] ) : 0,
			'service_id'         => isset( $raw['service'] ) ? absint( $raw['service'] ) : 0,
			'provider_id'        => isset( $raw['provider'] ) ? absint( $raw['provider'] ) : 0,
			'date'               => $date_obj,
			'start_time'         => $start_time,
			'end_time'           => $end_time,
			'status'             => isset( $raw['status'] ) ? sanitize_key( $raw['status'] ) : 'pending',
			'user_email'         => isset( $raw['user_email'] ) ? sanitize_email( $raw['user_email'] ) : '',
			'date_timestamp'     => $date_ts,
			'slot_timestamp'     => isset( $raw['slot_timestamp'] ) ? absint( $raw['slot_timestamp'] ) : 0,
			'slot_end_timestamp' => isset( $raw['slot_end_timestamp'] ) ? absint( $raw['slot_end_timestamp'] ) : 0,
			'source'             => 'jetappointment',
		);
	}
}
