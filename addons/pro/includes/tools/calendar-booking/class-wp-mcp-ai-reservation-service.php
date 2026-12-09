<?php
/**
 * Reservation service — the F&B reservation-request MVP.
 *
 * Request-first by design: a public request is stored as a PENDING
 * appointment, so two simultaneous requests can never double-book a table
 * (the operator confirms in WP). Live slot holds + a custom ledger are the
 * P1 upgrade; this service is the seam that hides that change.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Calendar_Booking_Toolkit
 * @since 1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Reservation_DB' ) ) {
	require_once __DIR__ . '/class-wp-mcp-ai-reservation-db.php';
}

/**
 * Reservation validation, availability, creation and cancellation.
 *
 * Standards applied:
 * - schema.org FoodEstablishmentReservation field names (partySize,
 *   startTime, underName, reservationStatus) for the confirmation surface.
 * - Request-first intake (no "check then insert" race).
 * - Idempotency key + a natural duplicate guard for double-clicks.
 * - Per-slot covers capacity, filtered so a venue can tune it.
 * - HMAC, expiring, single-purpose cancellation tokens.
 */
class WP_MCP_AI_Reservation_Service {

	/** Appointment CPT that stores every reservation. */
	const POST_TYPE = 'mcp_appointment';

	const STATUS_PENDING   = 'pending';
	const STATUS_CONFIRMED = 'confirmed';
	const STATUS_CANCELLED = 'cancelled';

	const META_DATE        = '_reservation_date';
	const META_SLOT        = '_reservation_slot';
	const META_VENUE       = '_venue';
	const META_PARTY_SIZE  = '_party_size';
	const META_OCCASION    = '_occasion';
	const META_NOTES       = '_notes';
	const META_SOURCE      = '_reservation_source';
	const META_IDEMPOTENCY = '_idempotency_key';
	const META_CONSENT_AT  = '_consent_at';

	const MIN_PARTY        = 1;
	const MAX_PARTY        = 20;
	const MAX_DAYS_AHEAD   = 90;
	const DEFAULT_SLOT_MIN = 30;
	const DEFAULT_CAPACITY = 40;
	const DEFAULT_LEAD_MIN = 60;
	const DEFAULT_TTL_DAYS = 30;
	const MAX_NAME         = 120;
	const MAX_EMAIL        = 190;
	const MAX_PHONE        = 40;
	const MAX_NOTES        = 500;
	const MAX_OCCASION     = 60;
	const MAX_VENUE        = 80;
	const MAX_IDEMPOTENCY  = 64;
	const DEFAULT_VENUE    = 'dining-room';

	/**
	 * Serving windows (local venue time). A slot is generated at the start of
	 * each step inside [start, end); the end itself is not a seating time.
	 *
	 * @return array<int, array{start: string, end: string}>
	 */
	public static function service_windows() {
		/**
		 * Filter the venue's serving windows.
		 *
		 * @param array $windows List of {start, end} local times.
		 */
		return apply_filters(
			'wp_mcp_ai_reservation_service_windows',
			array(
				array(
					'start' => '12:00',
					'end'   => '14:30',
				),
				array(
					'start' => '18:00',
					'end'   => '21:30',
				),
			)
		);
	}

	/**
	 * Slot step in minutes.
	 *
	 * @return int
	 */
	public static function slot_minutes() {
		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		return max( 5, (int) apply_filters( 'wp_mcp_ai_reservation_slot_minutes', self::DEFAULT_SLOT_MIN ) );
	}

	/**
	 * Minimum lead time in minutes for a same-day booking.
	 *
	 * @return int
	 */
	public static function lead_minutes() {
		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		return max( 0, (int) apply_filters( 'wp_mcp_ai_reservation_lead_minutes', self::DEFAULT_LEAD_MIN ) );
	}

	/**
	 * Covers capacity per slot.
	 *
	 * @return int
	 */
	public static function slot_capacity() {
		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		return max( 1, (int) apply_filters( 'wp_mcp_ai_reservation_capacity', self::DEFAULT_CAPACITY ) );
	}

	/**
	 * Resolve the venue bucket label. An empty venue is the site default, so
	 * a form that names its room and an availability call that omits it share
	 * one capacity bucket instead of two.
	 *
	 * @param string $venue Venue label.
	 * @return string
	 */
	public static function venue_bucket( $venue ) {
		$venue = self::text( $venue, self::MAX_VENUE );
		if ( '' === $venue ) {
			/**
			 * Filter the default venue bucket.
			 *
			 * @param string $venue Default venue label.
			 */
			$venue = (string) apply_filters( 'wp_mcp_ai_reservation_default_venue', self::DEFAULT_VENUE );
		}
		return self::text( $venue, self::MAX_VENUE );
	}

	/**
	 * Venue timezone (explicit; never the browser's).
	 *
	 * @return DateTimeZone
	 */
	public static function timezone() {
		$name = (string) apply_filters( 'wp_mcp_ai_reservation_timezone', wp_timezone_string() );
		try {
			return new DateTimeZone( $name ? $name : 'UTC' );
		} catch ( Exception $e ) {
			return new DateTimeZone( 'UTC' );
		}
	}

	/**
	 * Generate the seatable times for a date.
	 *
	 * @param string $date Y-m-d in the venue timezone.
	 * @return array<int, string> H:i times.
	 */
	public static function slots_for_date( $date ) {
		$step  = self::slot_minutes();
		$slots = array();

		foreach ( self::service_windows() as $window ) {
			$start = isset( $window['start'] ) ? self::minutes( $window['start'] ) : null;
			$end   = isset( $window['end'] ) ? self::minutes( $window['end'] ) : null;
			if ( null === $start || null === $end || $end <= $start ) {
				continue;
			}
			for ( $minute = $start; $minute < $end; $minute += $step ) {
				$slots[] = self::hhmm( $minute );
			}
		}

		$slots = array_values( array_unique( $slots ) );
		sort( $slots );

		// Same-day: drop times inside the lead window.
		$now = new DateTimeImmutable( 'now', self::timezone() );
		if ( $date === $now->format( 'Y-m-d' ) ) {
			$earliest = ( (int) $now->format( 'H' ) ) * 60 + (int) $now->format( 'i' ) + self::lead_minutes();
			$slots    = array_values(
				array_filter(
					$slots,
					static function ( $slot ) use ( $earliest ) {
						return self::minutes( $slot ) >= $earliest;
					}
				)
			);
		}

		return $slots;
	}

	/**
	 * Availability for a date and party size.
	 *
	 * Returns only available times — never guest data or exact remaining
	 * covers (enumeration/abuse guard).
	 *
	 * @param string $date       Y-m-d.
	 * @param int    $party_size Party size (default 2).
	 * @param string $venue      Optional venue label.
	 * @return array|WP_Error
	 */
	public static function availability( $date, $party_size = 2, $venue = '' ) {
		$date = self::normalize_date( $date );
		if ( is_wp_error( $date ) ) {
			return $date;
		}
		$party_size = max( self::MIN_PARTY, min( self::MAX_PARTY, absint( $party_size ) ) );
		$venue      = self::venue_bucket( $venue );

		$times = array();
		foreach ( self::slots_for_date( $date ) as $slot ) {
			if ( WP_MCP_AI_Reservation_DB::covers( $venue, $date, $slot ) + $party_size <= self::slot_capacity() ) {
				$times[] = $slot;
			}
		}

		return array(
			'date'      => $date,
			'timezone'  => self::timezone()->getName(),
			'venue'     => $venue,
			'partySize' => $party_size,
			'slots'     => $times,
		);
	}

	/**
	 * Create a pending reservation request.
	 *
	 * @param array $input Raw input (already unslashed by the caller).
	 * @return array|WP_Error Reservation summary.
	 */
	public static function create( array $input ) {
		$date = self::normalize_date( isset( $input['date'] ) ? $input['date'] : '' );
		if ( is_wp_error( $date ) ) {
			return $date;
		}

		$slot = self::text( isset( $input['slot'] ) ? $input['slot'] : '', 5 );
		if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $slot ) || ! in_array( $slot, self::slots_for_date( $date ), true ) ) {
			return self::error( 'invalid_slot', __( 'That time is not a bookable seating for the selected date.', 'mcp-ai-wpoos-pro' ) );
		}

		$party_size = absint( isset( $input['party_size'] ) ? $input['party_size'] : 0 );
		if ( $party_size < self::MIN_PARTY || $party_size > self::max_party() ) {
			return self::error(
				'invalid_party_size',
				sprintf(
					/* translators: 1: minimum, 2: maximum */
					__( 'Party size must be between %1$d and %2$d.', 'mcp-ai-wpoos-pro' ),
					self::MIN_PARTY,
					self::max_party()
				)
			);
		}

		$name = self::text( isset( $input['name'] ) ? $input['name'] : '', self::MAX_NAME );
		if ( '' === $name ) {
			return self::error( 'invalid_name', __( 'A guest name is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$email = self::text( isset( $input['email'] ) ? $input['email'] : '', self::MAX_EMAIL );
		if ( '' === $email || ! is_email( $email ) ) {
			return self::error( 'invalid_email', __( 'A valid email address is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$phone = self::text( isset( $input['phone'] ) ? $input['phone'] : '', self::MAX_PHONE );

		if ( empty( $input['consent'] ) ) {
			return self::error( 'consent_required', __( 'Please accept the reservation and privacy terms.', 'mcp-ai-wpoos-pro' ) );
		}

		$venue = self::venue_bucket( isset( $input['venue'] ) ? $input['venue'] : '' );

		$idempotency = self::text( isset( $input['idempotency_key'] ) ? $input['idempotency_key'] : '', self::MAX_IDEMPOTENCY );
		if ( '' !== $idempotency ) {
			$existing = self::find_by_meta( self::META_IDEMPOTENCY, $idempotency );
			if ( $existing ) {
				return self::summary( $existing, true );
			}
		}

		// Natural duplicate guard (a double-click without an idempotency key).
		$existing = self::find_existing( $email, $date, $slot, $venue );
		if ( $existing ) {
			return self::summary( $existing, true );
		}

		// Covers are reserved in the ledger, atomically. A two-step form passes
		// its own hold; a single-step form gets one created here.
		$hold_key   = self::text( isset( $input['hold_key'] ) ? $input['hold_key'] : '', 64 );
		$hold_token = self::text( isset( $input['hold_token'] ) ? $input['hold_token'] : '', 128 );
		if ( '' !== $hold_key || '' !== $hold_token ) {
			if ( '' === $hold_key || '' === $hold_token ) {
				return self::error( 'invalid_hold', __( 'This reservation hold is not valid. Please start again.', 'mcp-ai-wpoos-pro' ), 403 );
			}
			$hold = WP_MCP_AI_Reservation_DB::get_active_hold( $hold_key, $hold_token );
			if ( is_wp_error( $hold ) ) {
				return $hold;
			}
			if ( $hold['reservation_date'] !== $date || $hold['slot'] !== $slot || (int) $hold['party_size'] !== $party_size || $hold['venue'] !== $venue ) {
				return self::error( 'hold_mismatch', __( 'The reservation details do not match the hold. Please start again.', 'mcp-ai-wpoos-pro' ), 409 );
			}
		} else {
			$hold = WP_MCP_AI_Reservation_DB::hold(
				array(
					'venue'           => $venue,
					'date'            => $date,
					'slot'            => $slot,
					'party_size'      => $party_size,
					'capacity'        => self::slot_capacity(),
					'ttl_minutes'     => self::hold_minutes(),
					'idempotency_key' => $idempotency,
					'ip_hash'         => isset( $input['ip_hash'] ) ? self::text( $input['ip_hash'], 64 ) : '',
				)
			);
			if ( is_wp_error( $hold ) ) {
				return $hold;
			}
			$hold_key   = $hold['hold_key'];
			$hold_token = $hold['hold_token'];
		}

		$notes    = self::text( isset( $input['notes'] ) ? $input['notes'] : '', self::MAX_NOTES );
		$occasion = self::text( isset( $input['occasion'] ) ? $input['occasion'] : '', self::MAX_OCCASION );
		$source   = self::text( isset( $input['source'] ) ? $input['source'] : 'web', 40 );

		$tz        = self::timezone();
		$start     = new DateTimeImmutable( $date . ' ' . $slot . ':00', $tz );
		$end       = $start->modify( '+' . self::duration_minutes() . ' minutes' );
		$local_fmt = 'Y-m-d H:i:s';

		$title = sprintf(
			/* translators: 1: guest name, 2: date, 3: time */
			__( 'Reservation — %1$s — %2$s %3$s', 'mcp-ai-wpoos-pro' ),
			$name,
			$date,
			$slot
		);

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			WP_MCP_AI_Reservation_DB::release( $hold_key );
			return $post_id;
		}

		// The hold becomes confirmed only once the record exists.
		$confirmed = WP_MCP_AI_Reservation_DB::confirm( $hold_key, $hold_token, $post_id );
		if ( is_wp_error( $confirmed ) ) {
			wp_delete_post( $post_id, true );
			WP_MCP_AI_Reservation_DB::release( $hold_key );
			return $confirmed;
		}

		update_post_meta( $post_id, '_client_name', $name );
		update_post_meta( $post_id, '_client_email', $email );
		update_post_meta( $post_id, '_client_phone', $phone );
		update_post_meta( $post_id, '_appointment_type', 'reservation' );
		update_post_meta( $post_id, '_start_time', $start->format( $local_fmt ) );
		update_post_meta( $post_id, '_end_time', $end->format( $local_fmt ) );
		update_post_meta( $post_id, '_location', $venue );
		update_post_meta( $post_id, '_status', self::STATUS_PENDING );
		update_post_meta( $post_id, self::META_DATE, $date );
		update_post_meta( $post_id, self::META_SLOT, $slot );
		update_post_meta( $post_id, self::META_VENUE, $venue );
		update_post_meta( $post_id, self::META_PARTY_SIZE, $party_size );
		update_post_meta( $post_id, self::META_OCCASION, $occasion );
		update_post_meta( $post_id, self::META_NOTES, $notes );
		update_post_meta( $post_id, self::META_SOURCE, $source );
		update_post_meta( $post_id, self::META_CONSENT_AT, gmdate( 'c' ) );
		if ( '' !== $idempotency ) {
			update_post_meta( $post_id, self::META_IDEMPOTENCY, $idempotency );
		}

		/**
		 * Fires after a pending reservation request is stored.
		 *
		 * @param int   $post_id Reservation post ID.
		 * @param array $input   Sanitized input.
		 */
		do_action( 'wp_mcp_ai_reservation_created', $post_id, $input );

		self::notify( $post_id, $start );

		return self::summary( $post_id, false );
	}

	/**
	 * Cancel a reservation with a signed token (public path).
	 *
	 * @param int    $id    Reservation ID.
	 * @param string $token Cancel token.
	 * @return array|WP_Error
	 */
	public static function cancel( $id, $token ) {
		$id = absint( $id );
		if ( ! $id || ! self::verify_cancel_token( $id, $token ) ) {
			return self::error( 'forbidden', __( 'This cancellation link is not valid or has expired.', 'mcp-ai-wpoos-pro' ), 403 );
		}
		if ( ! self::is_reservation( $id ) ) {
			return self::error( 'not_found', __( 'Reservation not found.', 'mcp-ai-wpoos-pro' ), 404 );
		}

		$status = get_post_meta( $id, '_status', true );
		if ( self::STATUS_CANCELLED !== $status ) {
			update_post_meta( $id, '_status', self::STATUS_CANCELLED );
			WP_MCP_AI_Reservation_DB::cancel_for_appointment( $id );

			/**
			 * Fires after a reservation is cancelled by the guest.
			 *
			 * @param int $id Reservation post ID.
			 */
			do_action( 'wp_mcp_ai_reservation_cancelled', $id );
		}

		return array(
			'id'     => $id,
			'status' => self::STATUS_CANCELLED,
		);
	}

	/**
	 * Read one reservation (full detail; capability-gated callers only).
	 *
	 * @param int $id Reservation ID.
	 * @return array|WP_Error
	 */
	public static function get( $id ) {
		$id = absint( $id );
		if ( ! self::is_reservation( $id ) ) {
			return self::error( 'not_found', __( 'Reservation not found.', 'mcp-ai-wpoos-pro' ), 404 );
		}
		return self::summary( $id, false );
	}

	/**
	 * Reservations for one date (operator view).
	 *
	 * @param string $date  Y-m-d.
	 * @param string $venue Optional venue label.
	 * @return array|WP_Error
	 */
	public static function list_for_date( $date, $venue = '' ) {
		$date = self::normalize_date( $date );
		if ( is_wp_error( $date ) ) {
			return $date;
		}
		$venue = self::text( $venue, self::MAX_VENUE );

		$query = new WP_Query(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- operator day view.
				'no_found_rows'  => true,
				'orderby'        => 'meta_value',
				'meta_key'       => self::META_SLOT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => self::META_DATE,
						'value' => $date,
					),
				),
			)
		);

		$rows = array();
		foreach ( $query->posts as $post ) {
			if ( '' !== $venue && get_post_meta( $post->ID, self::META_VENUE, true ) !== $venue ) {
				continue;
			}
			$rows[] = self::summary( $post->ID, false );
		}
		return $rows;
	}

	/**
	 * Signed, expiring cancellation token.
	 *
	 * @param int $id Reservation ID.
	 * @return string `exp.signature` (both hex-safe for a query string).
	 */
	public static function make_cancel_token( $id ) {
		$expire = time() + ( self::ttl_days() * DAY_IN_SECONDS );
		return $expire . '.' . self::sign( absint( $id ), $expire );
	}

	/**
	 * Verify a cancellation token in constant time.
	 *
	 * @param int    $id    Reservation ID.
	 * @param string $token Token.
	 * @return bool
	 */
	public static function verify_cancel_token( $id, $token ) {
		if ( ! is_string( $token ) || ! preg_match( '/^(\d{10})\.([a-f0-9]{64})$/', $token, $matches ) ) {
			return false;
		}
		$expire = (int) $matches[1];
		if ( $expire < time() ) {
			return false;
		}
		return hash_equals( self::sign( absint( $id ), $expire ), $matches[2] );
	}

	// -----------------------------------------------------------------------
	// Internals.
	// -----------------------------------------------------------------------

	/**
	 * HMAC over `id|expire`.
	 *
	 * @param int $id     Reservation ID.
	 * @param int $expire Unix expiry.
	 * @return string
	 */
	protected static function sign( $id, $expire ) {
		return hash_hmac( 'sha256', $id . '|' . $expire, wp_salt( 'auth' ) );
	}

	/**
	 * Token lifetime in days.
	 *
	 * @return int
	 */
	protected static function ttl_days() {
		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		return max( 1, (int) apply_filters( 'wp_mcp_ai_reservation_cancel_ttl_days', self::DEFAULT_TTL_DAYS ) );
	}

	/**
	 * Reservation duration (seating window) in minutes.
	 *
	 * @return int
	 */
	protected static function duration_minutes() {
		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		return max( 15, (int) apply_filters( 'wp_mcp_ai_reservation_duration_minutes', 90 ) );
	}

	/**
	 * Hold lifetime in minutes (how long the covers stay reserved).
	 *
	 * @return int
	 */
	public static function hold_minutes() {
		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		return max( 1, (int) apply_filters( 'wp_mcp_ai_reservation_hold_minutes', 10 ) );
	}

	/**
	 * Maximum party size.
	 *
	 * @return int
	 */
	protected static function max_party() {
		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		return max( self::MIN_PARTY, min( 100, (int) apply_filters( 'wp_mcp_ai_reservation_max_party', self::MAX_PARTY ) ) );
	}

	/**
	 * Validate a date string against the booking window.
	 *
	 * @param string $date Raw date.
	 * @return string|WP_Error
	 */
	protected static function normalize_date( $date ) {
		$date = is_string( $date ) ? trim( $date ) : '';
		$dt   = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, self::timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date ) {
			return self::error( 'invalid_date', __( 'Please choose a valid date.', 'mcp-ai-wpoos-pro' ) );
		}
		$today = new DateTimeImmutable( 'today', self::timezone() );
		$last  = $today->modify( '+' . self::MAX_DAYS_AHEAD . ' days' );
		if ( $dt < $today || $dt > $last ) {
			return self::error(
				'date_out_of_range',
				sprintf(
					/* translators: %d: number of days */
					__( 'Reservations are open for the next %d days.', 'mcp-ai-wpoos-pro' ),
					self::MAX_DAYS_AHEAD
				)
			);
		}
		return $date;
	}

	/**
	 * Find a reservation by an exact meta value.
	 *
	 * @param string $key   Meta key.
	 * @param string $value Meta value.
	 * @return int Post ID or 0.
	 */
	protected static function find_by_meta( $key, $value ) {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => $key,
						'value' => $value,
					),
				),
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Natural duplicate: same guest + date + slot + venue, not cancelled.
	 *
	 * @param string $email Guest email.
	 * @param string $date  Y-m-d.
	 * @param string $slot  H:i.
	 * @param string $venue Venue.
	 * @return int Post ID or 0.
	 */
	protected static function find_existing( $email, $date, $slot, $venue ) {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'   => '_client_email',
						'value' => $email,
					),
					array(
						'key'   => self::META_DATE,
						'value' => $date,
					),
					array(
						'key'   => self::META_SLOT,
						'value' => $slot,
					),
					array(
						'key'   => self::META_VENUE,
						'value' => $venue,
					),
					array(
						'key'     => '_status',
						'value'   => self::STATUS_CANCELLED,
						'compare' => '!=',
					),
				),
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Public-safe reservation summary.
	 *
	 * @param int  $id           Reservation ID.
	 * @param bool $is_duplicate Whether this answers a duplicate request.
	 * @return array
	 */
	protected static function summary( $id, $is_duplicate ) {
		return array(
			'id'          => (int) $id,
			'status'      => (string) get_post_meta( $id, '_status', true ),
			'date'        => (string) get_post_meta( $id, self::META_DATE, true ),
			'slot'        => (string) get_post_meta( $id, self::META_SLOT, true ),
			'partySize'   => (int) get_post_meta( $id, self::META_PARTY_SIZE, true ),
			'venue'       => (string) get_post_meta( $id, self::META_VENUE, true ),
			'timezone'    => self::timezone()->getName(),
			'cancelToken' => self::make_cancel_token( $id ),
			'duplicate'   => (bool) $is_duplicate,
		);
	}

	/**
	 * Whether the ID is a reservation (not a plain appointment).
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	protected static function is_reservation( $id ) {
		$post = get_post( $id );
		return $post && self::POST_TYPE === $post->post_type && 'reservation' === get_post_meta( $id, '_appointment_type', true );
	}

	/**
	 * Guest cancellation URL (filterable).
	 *
	 * @param int    $id    Reservation ID.
	 * @param string $token Cancel token; generated when omitted.
	 * @return string
	 */
	public static function cancel_url( $id, $token = '' ) {
		$id    = absint( $id );
		$token = '' !== $token ? $token : self::make_cancel_token( $id );

		/**
		 * Filter the guest cancellation URL. Point it at the site page that
		 * POSTs the token to `/nvoos-booking/v1/reservations/{id}/cancel`.
		 *
		 * @param string $url   Default cancel page URL.
		 * @param int    $id    Reservation ID.
		 * @param string $token Signed cancel token.
		 */
		return (string) apply_filters(
			'wp_mcp_ai_reservation_cancel_url',
			add_query_arg(
				array(
					'reservation' => $id,
					'token'       => rawurlencode( $token ),
				),
				home_url( '/reservation-cancel/' )
			),
			$id,
			$token
		);
	}

	/**
	 * Notify the venue and acknowledge the guest. Never fails the request.
	 *
	 * @param int               $id    Reservation ID.
	 * @param DateTimeImmutable $start Start.
	 */
	protected static function notify( $id, $start ) {
		$name  = (string) get_post_meta( $id, '_client_name', true );
		$email = (string) get_post_meta( $id, '_client_email', true );
		$phone = (string) get_post_meta( $id, '_client_phone', true );
		$party = (int) get_post_meta( $id, self::META_PARTY_SIZE, true );
		$notes = (string) get_post_meta( $id, self::META_NOTES, true );
		$slot  = $start->format( 'Y-m-d H:i' ) . ' ' . self::timezone()->getName();

		/** This filter is documented in class-wp-mcp-ai-reservation-service.php */
		$to = (string) apply_filters( 'wp_mcp_ai_reservation_admin_email', get_option( 'admin_email' ) );

		if ( $to ) {
			$lines = array(
				sprintf(
					/* translators: 1: guest, 2: party size */
					__( 'New reservation request from %1$s (party of %2$d).', 'mcp-ai-wpoos-pro' ),
					$name,
					$party
				),
				'',
				__( 'When: ', 'mcp-ai-wpoos-pro' ) . $slot,
				__( 'Email: ', 'mcp-ai-wpoos-pro' ) . $email,
			);
			if ( '' !== $phone ) {
				$lines[] = __( 'Phone: ', 'mcp-ai-wpoos-pro' ) . $phone;
			}
			if ( '' !== $notes ) {
				$lines[] = __( 'Notes: ', 'mcp-ai-wpoos-pro' ) . $notes;
			}
			$lines[] = '';
			$lines[] = sprintf(
				/* translators: %s: edit URL */
				__( 'Confirm or decline: %s', 'mcp-ai-wpoos-pro' ),
				admin_url( 'post.php?post=' . $id . '&action=edit' )
			);
			wp_mail(
				$to,
				sprintf(
					/* translators: %s: date and time */
					__( 'Reservation request — %s', 'mcp-ai-wpoos-pro' ),
					$slot
				),
				implode( "\n", $lines )
			);
		}

		if ( $email ) {
			$token      = self::make_cancel_token( $id );
			$cancel_url = self::cancel_url( $id, $token );
			$lines      = array(
				sprintf(
					/* translators: %s: guest name */
					__( 'Hello %s,', 'mcp-ai-wpoos-pro' ),
					$name
				),
				'',
				__( 'We received your reservation request:', 'mcp-ai-wpoos-pro' ),
				$slot . ' (' . self::timezone()->getName() . ')',
				sprintf(
					/* translators: %d: party size */
					__( 'Party of %d', 'mcp-ai-wpoos-pro' ),
					$party
				),
				'',
				__( 'The venue will confirm shortly. To cancel this request:', 'mcp-ai-wpoos-pro' ),
				$cancel_url,
			);
			wp_mail(
				$email,
				__( 'We received your reservation request', 'mcp-ai-wpoos-pro' ),
				implode( "\n", $lines )
			);
		}
	}

	/**
	 * Sanitize a short text field.
	 *
	 * @param mixed $value Raw.
	 * @param int   $max   Max length.
	 * @return string
	 */
	protected static function text( $value, $max ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = sanitize_text_field( wp_unslash( $value ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/**
	 * Build a WP_Error with a stable code and status.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	protected static function error( $code, $message, $status = 400 ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * `H:i` → minutes since midnight.
	 *
	 * @param string $hhmm Time.
	 * @return int|null
	 */
	protected static function minutes( $hhmm ) {
		if ( ! is_string( $hhmm ) || ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m ) ) {
			return null;
		}
		return ( (int) $m[1] ) * 60 + (int) $m[2];
	}

	/**
	 * Minutes since midnight → `H:i`.
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	protected static function hhmm( $minutes ) {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}
}
