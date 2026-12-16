<?php
/**
 * Robotics Training — Session Service.
 *
 * UTC storage, IANA timezone validation, dual-timezone rendering and a
 * deterministic local ICS export (no network calls).
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-settings.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-standards.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-session-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-curriculum-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-progress-service.php';

/**
 * Session scheduling and rendering.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Session_Service {

	/**
	 * Maximum session duration in seconds (8 hours).
	 *
	 * @var int
	 */
	const MAX_DURATION_SECONDS = 28800;

	/**
	 * Parse a datetime string into a DateTimeImmutable.
	 *
	 * A naive datetime string (no offset / Z) is interpreted in `$timezone`;
	 * when both are missing it is rejected.
	 *
	 * @param string $value    Datetime string.
	 * @param string $timezone Optional IANA timezone.
	 * @return DateTimeImmutable|WP_Error
	 */
	public static function parse_datetime( $value, $timezone = '' ) {
		$value    = trim( (string) $value );
		$timezone = trim( (string) $timezone );

		if ( '' === $value ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A start and end datetime are required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$tz_object = null;
		if ( '' !== $timezone ) {
			if ( ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $timezone ) ) {
				return new WP_Error(
					'robotics_invalid_timezone',
					/* translators: %s: timezone string */
					sprintf( __( 'The timezone "%s" is not a valid IANA identifier.', 'mcp-ai-wpoos-pro' ), $timezone ),
					array( 'timezone' => $timezone )
				);
			}
			try {
				$tz_object = new DateTimeZone( $timezone );
			} catch ( Exception $e ) {
				return new WP_Error(
					'robotics_invalid_timezone',
					__( 'The supplied timezone is invalid.', 'mcp-ai-wpoos-pro' ),
					array( 'timezone' => $timezone )
				);
			}
		}

		$has_offset = (bool) preg_match( '/(Z|[+-]\d{2}:?\d{2})$/i', $value );
		if ( ! $has_offset && null === $tz_object ) {
			return new WP_Error(
				'robotics_invalid_timezone',
				__( 'A datetime without an offset requires a timezone argument.', 'mcp-ai-wpoos-pro' )
			);
		}

		try {
			if ( null !== $tz_object ) {
				$date = new DateTimeImmutable( $value, $tz_object );
			} else {
				$date = new DateTimeImmutable( $value );
			}
		} catch ( Exception $e ) {
			return new WP_Error(
				'robotics_invalid_argument',
				/* translators: %s: datetime string */
				sprintf( __( 'Could not parse "%s" as a datetime.', 'mcp-ai-wpoos-pro' ), $value )
			);
		}

		return $date;
	}

	/**
	 * Validate a start/end range (order and 8-hour cap).
	 *
	 * @param DateTimeImmutable $start Start.
	 * @param DateTimeImmutable $end   End.
	 * @return true|WP_Error
	 */
	public static function validate_range( DateTimeImmutable $start, DateTimeImmutable $end ) {
		if ( $end <= $start ) {
			return new WP_Error(
				'robotics_invalid_time_range',
				__( 'The session end must be after the start.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( ( $end->getTimestamp() - $start->getTimestamp() ) > self::MAX_DURATION_SECONDS ) {
			return new WP_Error(
				'robotics_invalid_time_range',
				__( 'A session may not exceed 8 hours.', 'mcp-ai-wpoos-pro' )
			);
		}

		return true;
	}

	/**
	 * Create or update a session.
	 *
	 * @param array $args Session arguments.
	 * @return array|WP_Error `{ session, ics }`
	 */
	public static function create_or_update( array $args ) {
		$session_id = isset( $args['session_id'] ) ? absint( $args['session_id'] ) : 0;
		$program_id = isset( $args['program_id'] ) ? absint( $args['program_id'] ) : 0;
		$lesson_id  = isset( $args['lesson_id'] ) ? absint( $args['lesson_id'] ) : 0;
		$timezone   = isset( $args['timezone'] ) ? trim( (string) $args['timezone'] ) : '';

		if ( $session_id > 0 ) {
			$existing = get_post( $session_id );
			if ( ! ( $existing instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Session_CPT::POST_TYPE !== $existing->post_type ) {
				return new WP_Error(
					'robotics_session_not_found',
					__( 'The requested training session was not found.', 'mcp-ai-wpoos-pro' ),
					array( 'session_id' => $session_id )
				);
			}
		}

		$start = self::parse_datetime( isset( $args['start'] ) ? $args['start'] : '', $timezone );
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		$end = self::parse_datetime( isset( $args['end'] ) ? $args['end'] : '', $timezone );
		if ( is_wp_error( $end ) ) {
			return $end;
		}

		$range = self::validate_range( $start, $end );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		// Resolve the stored IANA timezone.
		if ( '' !== $timezone && WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $timezone ) ) {
			$stored_tz = $timezone;
		} else {
			$program_tz = $program_id > 0 ? (string) get_post_meta( $program_id, '_rt_program_timezone', true ) : '';
			if ( '' !== $program_tz && WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $program_tz ) ) {
				$stored_tz = $program_tz;
			} else {
				$stored_tz = WP_MCP_AI_Robotics_Training_Settings::resolve_timezone();
			}
		}

		$utc_start = $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
		$utc_end   = $end->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );

		$mode = isset( $args['mode'] ) ? sanitize_key( (string) $args['mode'] ) : 'online';
		if ( ! in_array( $mode, WP_MCP_AI_Robotics_Training_Standards::session_mode(), true ) ) {
			$mode = 'online';
		}

		$title = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		if ( '' === $title ) {
			$base_title = '';
			if ( $lesson_id > 0 ) {
				$lesson     = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson( $lesson_id );
				$base_title = null !== $lesson ? $lesson['title'] : '';
			}
			if ( '' === $base_title ) {
				$base_title = __( 'Office hours', 'mcp-ai-wpoos-pro' );
			}
			$local_title = $start->setTimezone( new DateTimeZone( $stored_tz ) )->format( 'Y-m-d H:i' );
			$title       = sprintf( '%1$s — %2$s', $base_title, $local_title );
		}

		$mentor_ids = array();
		if ( isset( $args['mentor_ids'] ) && is_array( $args['mentor_ids'] ) ) {
			foreach ( $args['mentor_ids'] as $mentor_id ) {
				$mentor_ids[] = absint( $mentor_id );
			}
			$mentor_ids = array_values( array_unique( array_filter( $mentor_ids ) ) );
		}

		$meta = array(
			'_rt_session_program_id'  => $program_id,
			'_rt_session_lesson_id'   => $lesson_id,
			'_rt_session_start_utc'   => $utc_start,
			'_rt_session_end_utc'     => $utc_end,
			'_rt_session_timezone'    => $stored_tz,
			'_rt_session_mode'        => $mode,
			'_rt_session_location'    => isset( $args['location'] ) ? sanitize_text_field( (string) $args['location'] ) : '',
			'_rt_session_meeting_url' => isset( $args['meeting_url'] ) ? esc_url_raw( (string) $args['meeting_url'] ) : '',
			'_rt_session_mentors'     => $mentor_ids,
		);

		if ( $session_id > 0 ) {
			$updated = wp_update_post(
				array(
					'ID'         => $session_id,
					'post_title' => $title,
				),
				true
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
			foreach ( $meta as $key => $value ) {
				update_post_meta( $session_id, $key, $value );
			}
		} else {
			$session_id = wp_insert_post(
				array(
					'post_type'   => WP_MCP_AI_Robotics_Training_Session_CPT::POST_TYPE,
					'post_title'  => $title,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $session_id ) || 0 === (int) $session_id ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'Could not create the training session.', 'mcp-ai-wpoos-pro' )
				);
			}
			$session_id = (int) $session_id;
			foreach ( $meta as $key => $value ) {
				update_post_meta( $session_id, $key, $value );
			}
			update_post_meta( $session_id, '_rt_session_status', 'scheduled' );
			update_post_meta( $session_id, '_rt_session_recording_url', '' );
			update_post_meta( $session_id, '_rt_session_attendance', array() );
			update_post_meta( $session_id, '_rt_session_external_event_id', '' );
		}

		$session = self::format_session( $session_id, $stored_tz );
		if ( null === $session ) {
			return new WP_Error(
				'robotics_session_not_found',
				__( 'The training session could not be loaded after saving.', 'mcp-ai-wpoos-pro' )
			);
		}

		return array(
			'session' => $session,
			'ics'     => self::build_ics( $session ),
		);
	}

	/**
	 * Format a session post.
	 *
	 * @param int    $session_id Session post ID.
	 * @param string $display_tz Optional display timezone (IANA).
	 * @return array<string,mixed>|null
	 */
	public static function format_session( $session_id, $display_tz = '' ) {
		$session_id = absint( $session_id );
		$post       = get_post( $session_id );
		if ( ! ( $post instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Session_CPT::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$start_utc = (string) get_post_meta( $session_id, '_rt_session_start_utc', true );
		$end_utc   = (string) get_post_meta( $session_id, '_rt_session_end_utc', true );
		$stored_tz = (string) get_post_meta( $session_id, '_rt_session_timezone', true );

		$tz = $stored_tz;
		if ( '' !== $display_tz && WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $display_tz ) ) {
			$tz = $display_tz;
		}
		if ( ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $tz ) ) {
			$tz = 'UTC';
		}

		$start_local = self::utc_to_local( $start_utc, $tz );
		$end_local   = self::utc_to_local( $end_utc, $tz );

		$mentors    = get_post_meta( $session_id, '_rt_session_mentors', true );
		$attendance = get_post_meta( $session_id, '_rt_session_attendance', true );

		return array(
			'id'               => $session_id,
			'title'            => (string) $post->post_title,
			'program_id'       => absint( get_post_meta( $session_id, '_rt_session_program_id', true ) ),
			'lesson_id'        => absint( get_post_meta( $session_id, '_rt_session_lesson_id', true ) ),
			'start_utc'        => $start_utc,
			'end_utc'          => $end_utc,
			'session_timezone' => $stored_tz,
			'display_timezone' => $tz,
			'start_local'      => $start_local,
			'end_local'        => $end_local,
			'mode'             => (string) get_post_meta( $session_id, '_rt_session_mode', true ),
			'location'         => (string) get_post_meta( $session_id, '_rt_session_location', true ),
			'meeting_url'      => (string) get_post_meta( $session_id, '_rt_session_meeting_url', true ),
			'mentor_ids'       => is_array( $mentors ) ? array_map( 'intval', $mentors ) : array(),
			'status'           => (string) get_post_meta( $session_id, '_rt_session_status', true ),
			'recording_url'    => (string) get_post_meta( $session_id, '_rt_session_recording_url', true ),
			'attendance'       => WP_MCP_AI_Robotics_Training_Progress_Service::normalize_attendance( $attendance ),
		);
	}

	/**
	 * Convert a stored UTC datetime string to a local ISO 8601 string.
	 *
	 * @param string $utc UTC datetime string.
	 * @param string $tz  IANA timezone.
	 * @return string
	 */
	public static function utc_to_local( $utc, $tz ) {
		if ( '' === $utc ) {
			return '';
		}
		try {
			$date = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
			$date = $date->setTimezone( new DateTimeZone( $tz ) );
			return $date->format( 'c' );
		} catch ( Exception $e ) {
			return '';
		}
	}

	/**
	 * Build a deterministic local ICS calendar export for one session.
	 *
	 * @param array  $session   Formatted session array.
	 * @param string $dtstamp   Optional deterministic DTSTAMP (UTC ISO string or `Ymd\THis\Z`).
	 * @return string
	 */
	public static function build_ics( array $session, $dtstamp = '' ) {
		$stamp = self::ics_stamp( $dtstamp, '' );

		$uid   = sprintf( 'rt-session-%d@robotics-training', isset( $session['id'] ) ? (int) $session['id'] : 0 );
		$start = self::ics_stamp( isset( $session['start_utc'] ) ? $session['start_utc'] : '', $stamp );
		$end   = self::ics_stamp( isset( $session['end_utc'] ) ? $session['end_utc'] : '', $stamp );

		$summary     = self::escape_ics_text( isset( $session['title'] ) ? (string) $session['title'] : '' );
		$description = self::escape_ics_text( isset( $session['meeting_url'] ) ? (string) $session['meeting_url'] : '' );
		$location    = self::escape_ics_text( isset( $session['location'] ) ? (string) $session['location'] : '' );

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//NV oOS//Robotics Training//EN',
			'CALSCALE:GREGORIAN',
			'BEGIN:VEVENT',
			'UID:' . $uid,
			'DTSTAMP:' . $stamp,
			'DTSTART:' . $start,
			'DTEND:' . $end,
			'SUMMARY:' . $summary,
		);

		if ( '' !== $description ) {
			$lines[] = 'DESCRIPTION:' . $description;
		}
		if ( '' !== $location ) {
			$lines[] = 'LOCATION:' . $location;
		}

		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Convert an ISO timestamp into an ICS UTC stamp (`Ymd\THis\Z`).
	 *
	 * @param string $value   ISO timestamp or already-formatted ICS stamp.
	 * @param string $fallback Fallback stamp.
	 * @return string
	 */
	private static function ics_stamp( $value, $fallback = '' ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^\d{8}T\d{6}Z$/', $value ) ) {
			return $value;
		}
		if ( '' === $value ) {
			return '' !== $fallback ? $fallback : gmdate( 'Ymd\THis\Z' );
		}
		try {
			$date = new DateTimeImmutable( $value );
			return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
		} catch ( Exception $e ) {
			return '' !== $fallback ? $fallback : gmdate( 'Ymd\THis\Z' );
		}
	}

	/**
	 * Escape text for an ICS property value.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function escape_ics_text( $text ) {
		$text = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $text );

		return $text;
	}

	/**
	 * List sessions rendered in a display timezone.
	 *
	 * @param array $args Filter arguments.
	 * @return array<string,mixed>
	 */
	public static function list_sessions( array $args ) {
		$display_tz = isset( $args['timezone'] ) ? trim( (string) $args['timezone'] ) : '';
		if ( '' !== $display_tz && ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $display_tz ) ) {
			return array(
				'error' => new WP_Error(
					'robotics_invalid_timezone',
					/* translators: %s: timezone string */
					sprintf( __( 'The timezone "%s" is not a valid IANA identifier.', 'mcp-ai-wpoos-pro' ), $display_tz ),
					array( 'timezone' => $display_tz )
				),
			);
		}
		if ( '' === $display_tz ) {
			$display_tz = WP_MCP_AI_Robotics_Training_Settings::resolve_timezone();
		}

		$from_utc = '';
		$to_utc   = '';
		if ( ! empty( $args['from'] ) ) {
			$from = self::parse_datetime( (string) $args['from'], $display_tz );
			if ( is_wp_error( $from ) ) {
				return array( 'error' => new WP_Error( 'robotics_invalid_time_range', $from->get_error_message() ) );
			}
			$from_utc = $from->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
		}
		if ( ! empty( $args['to'] ) ) {
			$to = self::parse_datetime( (string) $args['to'], $display_tz );
			if ( is_wp_error( $to ) ) {
				return array( 'error' => new WP_Error( 'robotics_invalid_time_range', $to->get_error_message() ) );
			}
			$to_utc = $to->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
		}

		$program_id = isset( $args['program_id'] ) ? absint( $args['program_id'] ) : 0;
		$status     = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'any';
		$allowed    = array_merge( WP_MCP_AI_Robotics_Training_Standards::session_status(), array( 'any' ) );
		if ( ! in_array( $status, $allowed, true ) ) {
			$status = 'any';
		}

		$meta_query = array();
		if ( $program_id > 0 ) {
			$meta_query[] = array(
				'key'     => '_rt_session_program_id',
				'value'   => $program_id,
				'compare' => '=',
				'type'    => 'NUMERIC',
			);
		}

		$query = array(
			'post_type'      => WP_MCP_AI_Robotics_Training_Session_CPT::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);
		if ( ! empty( $meta_query ) ) {
			$query['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by program.
		}

		$ids      = get_posts( $query );
		$sessions = array();

		foreach ( $ids as $id ) {
			$formatted = self::format_session( (int) $id, $display_tz );
			if ( null === $formatted ) {
				continue;
			}
			if ( 'any' !== $status && $formatted['status'] !== $status ) {
				continue;
			}
			if ( '' !== $from_utc && $formatted['start_utc'] < $from_utc ) {
				continue;
			}
			if ( '' !== $to_utc && $formatted['start_utc'] > $to_utc ) {
				continue;
			}
			$sessions[] = $formatted;
		}

		usort(
			$sessions,
			function ( $a, $b ) {
				if ( $a['start_utc'] === $b['start_utc'] ) {
					return $a['id'] <=> $b['id'];
				}
				return $a['start_utc'] <=> $b['start_utc'];
			}
		);

		if ( ! empty( $args['limit'] ) ) {
			$sessions = array_slice( $sessions, 0, absint( $args['limit'] ) );
		}

		return array(
			'sessions' => $sessions,
			'timezone' => $display_tz,
		);
	}

	/**
	 * Daily retention prune: clear recording URLs and attendance notes on
	 * completed sessions older than `retention_days` (0 keeps everything).
	 *
	 * @return int Number of sessions pruned.
	 */
	public static function prune_retention() {
		$days = absint( WP_MCP_AI_Robotics_Training_Settings::get( 'retention_days', 0 ) );
		if ( $days <= 0 ) {
			return 0;
		}

		$cutoff = gmdate( 'c', time() - ( $days * DAY_IN_SECONDS ) );
		$ids    = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Session_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Retention sweep.
					array(
						'key'   => '_rt_session_status',
						'value' => 'completed',
					),
				),
			)
		);

		$pruned = 0;
		foreach ( $ids as $id ) {
			$end_utc = (string) get_post_meta( $id, '_rt_session_end_utc', true );
			if ( '' === $end_utc || $end_utc >= $cutoff ) {
				continue;
			}

			$changed = false;
			if ( '' !== (string) get_post_meta( $id, '_rt_session_recording_url', true ) ) {
				update_post_meta( $id, '_rt_session_recording_url', '' );
				$changed = true;
			}

			$attendance = get_post_meta( $id, '_rt_session_attendance', true );
			if ( is_array( $attendance ) ) {
				$clean = array();
				foreach ( $attendance as $row ) {
					if ( is_array( $row ) ) {
						$row['note'] = '';
					}
					$clean[] = $row;
				}
				update_post_meta( $id, '_rt_session_attendance', $clean );
				$changed = true;
			}

			if ( $changed ) {
				++$pruned;
			}
		}

		return $pruned;
	}
}
