<?php
/**
 * Flowhub Order Ahead orders store and event ledger.
 *
 * Owns the two toolkit tables (orders outbox + append-only hash-chained
 * events), row claiming for submission, and transactional outcome recording.
 * No HTTP calls happen here.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The toolkit outbox and ledger are custom tables read and written directly;
// row-locked transactional access makes object caching unsafe here.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Orders_Store' ) ) {

	/**
	 * Repository for Order Ahead rows and ledger events.
	 */
	class WP_MCP_AI_FlowHub_Orders_Store {

		/**
		 * Schema version.
		 *
		 * @var string
		 */
		const DB_VERSION = '1.0.0';

		/**
		 * Schema version option.
		 *
		 * @var string
		 */
		const DB_VERSION_OPTION = 'wp_mcp_ai_flowhub_orders_db_version';

		/**
		 * Claim lease in seconds.
		 *
		 * @var int
		 */
		const LEASE_SECONDS = 300;

		/**
		 * Valid sync statuses.
		 *
		 * @var string[]
		 */
		const SYNC_STATUSES = array( 'queued', 'submitting', 'created', 'failed', 'needs_review', 'reconciled' );

		/**
		 * Terminal Flowhub statuses (never regressed).
		 *
		 * @var string[]
		 */
		const TERMINAL_STATUSES = array( 'sold', 'deleted', 'unableToComplete', 'unableToVerify' );

		/**
		 * Non-terminal Flowhub statuses polled for updates.
		 *
		 * @var string[]
		 */
		const OPEN_STATUSES = array( 'new', 'started', 'ready', 'inQueue', 'inTransit' );

		/**
		 * Valid event sources.
		 *
		 * @var string[]
		 */
		const SOURCES = array( 'api', 'postback', 'poll', 'reconcile', 'cli', 'tool', 'worker', 'operator' );

		/**
		 * Orders table name.
		 *
		 * @return string
		 */
		public static function orders_table() {
			global $wpdb;
			return $wpdb->prefix . 'mcp_ai_flowhub_orders';
		}

		/**
		 * Events table name.
		 *
		 * @return string
		 */
		public static function events_table() {
			global $wpdb;
			return $wpdb->prefix . 'mcp_ai_flowhub_order_events';
		}

		/**
		 * Current UTC datetime.
		 *
		 * @return string
		 */
		public static function now() {
			return gmdate( 'Y-m-d H:i:s' );
		}

		/**
		 * Install/upgrade tables via dbDelta.
		 *
		 * @return void
		 */
		public static function install() {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$charset_collate = $wpdb->get_charset_collate();
			$orders          = self::orders_table();
			$events          = self::events_table();

			$sql_orders = "CREATE TABLE {$orders} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				external_ref varchar(64) NOT NULL,
				connection_id varchar(64) NOT NULL DEFAULT '',
				flowhub_order_id varchar(64) NULL,
				status varchar(24) NOT NULL DEFAULT 'queued',
				sync_status varchar(16) NOT NULL DEFAULT 'queued',
				order_type varchar(12) NOT NULL DEFAULT 'pickup',
				customer_external_id varchar(64) NULL,
				flowhub_customer_id varchar(64) NULL,
				location_ref varchar(64) NULL,
				total_minor_units bigint(20) NULL,
				currency char(3) NOT NULL DEFAULT 'JMD',
				payload_hash char(64) NOT NULL,
				request_hash char(64) NULL,
				payload longtext NULL,
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				last_error text NULL,
				next_attempt_at datetime NULL,
				reconcile_state varchar(24) NULL,
				last_reconciled_at datetime NULL,
				lock_token char(36) NULL,
				locked_until datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				synced_at datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY connection_external_ref (connection_id,external_ref),
				KEY external_ref (external_ref),
				KEY flowhub_order_id (flowhub_order_id),
				KEY status_sync (status,sync_status),
				KEY next_attempt_at (next_attempt_at),
				KEY claim_idx (sync_status,next_attempt_at,locked_until)
			) {$charset_collate};";

			$sql_events = "CREATE TABLE {$events} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				order_row_id bigint(20) unsigned NOT NULL,
				flowhub_order_id varchar(64) NULL,
				event_name varchar(48) NOT NULL,
				status varchar(24) NULL,
				source varchar(16) NOT NULL,
				actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
				data longtext NULL,
				data_hash char(64) NOT NULL,
				prev_hash char(64) NULL,
				hash char(64) NOT NULL,
				occurred_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY order_row_id (order_row_id),
				UNIQUE KEY dedupe (order_row_id,event_name,status,hash),
				KEY occurred_at (occurred_at)
			) {$charset_collate};";

			dbDelta( $sql_orders );
			dbDelta( $sql_events );

			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
		}

		/**
		 * Run install() only when the stored schema version is behind.
		 *
		 * @return void
		 */
		public static function maybe_upgrade() {
			if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
				self::install();
			}
		}

		/**
		 * Normalize a DB row for callers.
		 *
		 * @param array|null $row Raw row.
		 * @return array|null
		 */
		protected static function normalize_row( $row ) {
			if ( ! is_array( $row ) ) {
				return null;
			}
			$row['id']                = (int) $row['id'];
			$row['attempts']          = (int) $row['attempts'];
			$row['total_minor_units'] = null === $row['total_minor_units'] ? null : (int) $row['total_minor_units'];
			if ( isset( $row['payload'] ) && is_string( $row['payload'] ) && '' !== $row['payload'] ) {
				$decoded        = json_decode( $row['payload'], true );
				$row['payload'] = is_array( $decoded ) ? $decoded : null;
			} elseif ( isset( $row['payload'] ) ) {
				$row['payload'] = null;
			}
			return $row;
		}

		/**
		 * Normalize an event row.
		 *
		 * @param array $row Raw event row.
		 * @return array
		 */
		protected static function normalize_event( $row ) {
			$row['id']           = (int) $row['id'];
			$row['order_row_id'] = (int) $row['order_row_id'];
			$row['actor_id']     = (int) $row['actor_id'];
			if ( isset( $row['data'] ) && is_string( $row['data'] ) && '' !== $row['data'] ) {
				$decoded = json_decode( $row['data'], true );
				if ( JSON_ERROR_NONE === json_last_error() ) {
					$row['data'] = $decoded;
				}
			}
			return $row;
		}

		/**
		 * Create a row or return the existing row for the same reference.
		 *
		 * @param string $external_ref  External reference (e.g. KP-261216-AB12).
		 * @param array  $row           Row fields (payload, payload_hash, order_type,
		 *                              location_ref, customer_external_id, total_minor_units,
		 *                              currency, status, next_attempt_at, connection_id).
		 * @param string $connection_id Optional connection scope.
		 * @return array{created:bool,id:int}|WP_Error
		 */
		public static function create_or_get( $external_ref, array $row, $connection_id = '' ) {
			global $wpdb;

			$external_ref  = substr( sanitize_text_field( (string) $external_ref ), 0, 64 );
			$connection_id = substr( sanitize_text_field( (string) $connection_id ), 0, 64 );

			if ( '' === $external_ref ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_ref', __( 'external_ref is required.', 'mcp-ai-wpoos-pro' ) );
			}

			$payload = isset( $row['payload'] ) && is_array( $row['payload'] ) ? $row['payload'] : null;
			$hash    = isset( $row['payload_hash'] ) && is_string( $row['payload_hash'] ) && '' !== $row['payload_hash']
				? $row['payload_hash']
				: ( null !== $payload ? WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $payload ) : '' );

			if ( '' === $hash ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_payload', __( 'A payload or payload_hash is required.', 'mcp-ai-wpoos-pro' ) );
			}

			$existing = self::get_by_ref( $external_ref, $connection_id );
			if ( $existing ) {
				if ( ! hash_equals( (string) $existing['payload_hash'], $hash ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_ref_conflict',
						__( 'An order with this external reference already exists with a different payload.', 'mcp-ai-wpoos-pro' )
					);
				}
				return array(
					'created' => false,
					'id'      => (int) $existing['id'],
				);
			}

			$now        = self::now();
			$order_type = isset( $row['order_type'] ) && in_array( $row['order_type'], array( 'pickup', 'delivery', 'kiosk' ), true ) ? $row['order_type'] : 'pickup';
			$currency   = isset( $row['currency'] ) ? substr( preg_replace( '/[^A-Z]/', '', strtoupper( (string) $row['currency'] ) ), 0, 3 ) : 'JMD';
			if ( 3 !== strlen( $currency ) ) {
				$currency = 'JMD';
			}

			$initial_sync = isset( $row['sync_status'] ) && in_array( $row['sync_status'], self::SYNC_STATUSES, true ) ? $row['sync_status'] : 'queued';

			$insert = array(
				'external_ref'         => $external_ref,
				'connection_id'        => $connection_id,
				'flowhub_order_id'     => isset( $row['flowhub_order_id'] ) ? substr( sanitize_text_field( (string) $row['flowhub_order_id'] ), 0, 64 ) : null,
				'status'               => isset( $row['status'] ) ? substr( sanitize_text_field( (string) $row['status'] ), 0, 24 ) : 'queued',
				'sync_status'          => $initial_sync,
				'order_type'           => $order_type,
				'customer_external_id' => isset( $row['customer_external_id'] ) ? substr( sanitize_text_field( (string) $row['customer_external_id'] ), 0, 64 ) : null,
				'flowhub_customer_id'  => isset( $row['flowhub_customer_id'] ) ? substr( sanitize_text_field( (string) $row['flowhub_customer_id'] ), 0, 64 ) : null,
				'location_ref'         => isset( $row['location_ref'] ) ? substr( sanitize_text_field( (string) $row['location_ref'] ), 0, 64 ) : null,
				'total_minor_units'    => isset( $row['total_minor_units'] ) && null !== $row['total_minor_units'] ? (int) $row['total_minor_units'] : null,
				'currency'             => $currency,
				'payload_hash'         => $hash,
				'request_hash'         => $hash,
				'payload'              => null !== $payload ? WP_MCP_AI_FlowHub_Order_Payload::canonical_json( $payload ) : null,
				'attempts'             => 0,
				'last_error'           => null,
				'next_attempt_at'      => isset( $row['next_attempt_at'] ) ? $row['next_attempt_at'] : null,
				'reconcile_state'      => null,
				'last_reconciled_at'   => null,
				'lock_token'           => null,
				'locked_until'         => null,
				'created_at'           => $now,
				'updated_at'           => $now,
				'synced_at'            => null,
			);

			$inserted = $wpdb->insert( self::orders_table(), $insert );
			if ( false === $inserted ) {
				// Race: another worker inserted the same reference first.
				$existing = self::get_by_ref( $external_ref, $connection_id );
				if ( $existing ) {
					if ( ! hash_equals( (string) $existing['payload_hash'], $hash ) ) {
						return new WP_Error(
							'wp_mcp_ai_flowhub_ref_conflict',
							__( 'An order with this external reference already exists with a different payload.', 'mcp-ai-wpoos-pro' )
						);
					}
					return array(
						'created' => false,
						'id'      => (int) $existing['id'],
					);
				}
				return new WP_Error( 'wp_mcp_ai_flowhub_db_error', __( 'Could not create the order row.', 'mcp-ai-wpoos-pro' ) );
			}

			return array(
				'created' => true,
				'id'      => (int) $wpdb->insert_id,
			);
		}

		/**
		 * Get a row by local ID.
		 *
		 * @param int $id Row ID.
		 * @return array|null
		 */
		public static function get( $id ) {
			global $wpdb;
			$id = absint( $id );
			if ( ! $id ) {
				return null;
			}
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::orders_table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from trusted helper.
			return self::normalize_row( $row );
		}

		/**
		 * Get a row by external reference.
		 *
		 * @param string      $external_ref  External ref.
		 * @param string|null $connection_id Connection scope; null searches any.
		 * @return array|null
		 */
		public static function get_by_ref( $external_ref, $connection_id = null ) {
			global $wpdb;
			$external_ref = (string) $external_ref;
			$table        = self::orders_table();
			if ( null === $connection_id ) {
				$row = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$table} WHERE external_ref = %s ORDER BY id ASC LIMIT 1", $external_ref ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					ARRAY_A
				);
			} else {
				$row = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$table} WHERE connection_id = %s AND external_ref = %s LIMIT 1", (string) $connection_id, $external_ref ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					ARRAY_A
				);
			}
			return self::normalize_row( $row );
		}

		/**
		 * Get a row by Flowhub order ID.
		 *
		 * @param string $flowhub_order_id Flowhub order ID.
		 * @return array|null
		 */
		public static function get_by_flowhub_id( $flowhub_order_id ) {
			global $wpdb;
			$flowhub_order_id = trim( (string) $flowhub_order_id );
			if ( '' === $flowhub_order_id ) {
				return null;
			}
			$table = self::orders_table();
			$row   = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE flowhub_order_id = %s ORDER BY id DESC LIMIT 1", $flowhub_order_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			return self::normalize_row( $row );
		}

		/**
		 * List rows with filters and pagination.
		 *
		 * @param array $args Filters.
		 * @return array
		 */
		public static function list_rows( array $args = array() ) {
			global $wpdb;

			$table = self::orders_table();
			$where = array( '1=1' );
			$vals  = array();

			if ( ! empty( $args['status'] ) ) {
				if ( is_array( $args['status'] ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $args['status'] ), '%s' ) );
					$where[]      = "status IN ({$placeholders})";
					$vals         = array_merge( $vals, array_map( 'sanitize_text_field', $args['status'] ) );
				} else {
					$where[] = 'status = %s';
					$vals[]  = sanitize_text_field( (string) $args['status'] );
				}
			}
			if ( ! empty( $args['sync_status'] ) ) {
				$where[] = 'sync_status = %s';
				$vals[]  = sanitize_text_field( (string) $args['sync_status'] );
			}
			if ( ! empty( $args['location_ref'] ) || ! empty( $args['location'] ) ) {
				$where[] = 'location_ref = %s';
				$vals[]  = sanitize_text_field( (string) ( $args['location_ref'] ?? $args['location'] ) );
			}
			if ( ! empty( $args['external_ref'] ) || ! empty( $args['ref'] ) ) {
				$where[] = 'external_ref = %s';
				$vals[]  = sanitize_text_field( (string) ( $args['external_ref'] ?? $args['ref'] ) );
			}
			if ( ! empty( $args['connection_id'] ) ) {
				$where[] = 'connection_id = %s';
				$vals[]  = sanitize_text_field( (string) $args['connection_id'] );
			}
			if ( ! empty( $args['flowhub_order_id'] ) ) {
				$where[] = 'flowhub_order_id = %s';
				$vals[]  = sanitize_text_field( (string) $args['flowhub_order_id'] );
			}
			if ( ! empty( $args['since'] ) ) {
				$where[] = 'created_at >= %s';
				$vals[]  = sanitize_text_field( (string) $args['since'] );
			}
			if ( ! empty( $args['until'] ) ) {
				$where[] = 'created_at <= %s';
				$vals[]  = sanitize_text_field( (string) $args['until'] );
			}

			$orderby = isset( $args['orderby'] ) && in_array( $args['orderby'], array( 'id', 'created_at', 'updated_at', 'status', 'sync_status' ), true ) ? $args['orderby'] : 'id';
			$order   = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
			$limit   = isset( $args['limit'] ) ? max( 1, min( 200, absint( $args['limit'] ) ) ) : 50;
			$offset  = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;

			$sql    = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . " ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
			$vals[] = $limit;
			$vals[] = $offset;

			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $vals ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders built above.
			if ( ! is_array( $rows ) ) {
				return array();
			}
			return array_map( array( __CLASS__, 'normalize_row' ), $rows );
		}

		/**
		 * Claim a row for submission (atomic single-winner UPDATE).
		 *
		 * @param int    $id    Row ID.
		 * @param string $token Unique lock token.
		 * @return bool
		 */
		public static function claim_for_submission( $id, $token ) {
			global $wpdb;
			$id     = absint( $id );
			$token  = substr( (string) $token, 0, 36 );
			$now    = self::now();
			$until  = gmdate( 'Y-m-d H:i:s', time() + (int) apply_filters( 'wp_mcp_ai_flowhub_order_lease_seconds', self::LEASE_SECONDS ) );
			$table  = self::orders_table();
			$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE {$table} SET sync_status = 'submitting', lock_token = %s, locked_until = %s, attempts = attempts + 1, updated_at = %s WHERE id = %d AND ( ( sync_status IN ('queued','failed') AND ( locked_until IS NULL OR locked_until < %s ) ) OR ( sync_status = 'submitting' AND locked_until IS NOT NULL AND locked_until < %s ) ) AND ( next_attempt_at IS NULL OR next_attempt_at <= %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$token,
					$until,
					$now,
					$id,
					$now,
					$now,
					$now
				)
			);
			return 1 === (int) $result;
		}

		/**
		 * Release a claim owned by the token.
		 *
		 * @param int    $id    Row ID.
		 * @param string $token Lock token.
		 * @return bool
		 */
		public static function release_claim( $id, $token ) {
			global $wpdb;
			$id     = absint( $id );
			$table  = self::orders_table();
			$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE {$table} SET sync_status = CASE WHEN sync_status = 'submitting' THEN 'queued' ELSE sync_status END, lock_token = NULL, locked_until = NULL, updated_at = %s WHERE id = %d AND lock_token = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					self::now(),
					$id,
					(string) $token
				)
			);
			return 1 === (int) $result;
		}

		/**
		 * Compute an event chain hash.
		 *
		 * @param string      $prev_hash   Previous hash ('' for the first event).
		 * @param string      $occurred_at UTC datetime.
		 * @param string      $event_name  Event name.
		 * @param string|null $status      Status.
		 * @param string      $data_hash   SHA-256 of the exact data bytes.
		 * @return string
		 */
		public static function event_hash( $prev_hash, $occurred_at, $event_name, $status, $data_hash ) {
			return hash( 'sha256', (string) $prev_hash . '|' . $occurred_at . '|' . $event_name . '|' . (string) $status . '|' . $data_hash );
		}

		/**
		 * Whether the last DB error is a deadlock/lock-wait failure.
		 *
		 * @return bool
		 */
		protected static function is_deadlock() {
			global $wpdb;
			$error = (string) $wpdb->last_error;
			return false !== strpos( $error, '1213' ) || false !== stripos( $error, 'deadlock' );
		}

		/**
		 * Record the outcome of a submission attempt atomically.
		 *
		 * Executes inside a transaction under a row lock and appends the
		 * matching ledger event in the same transaction.
		 *
		 * @param int   $id     Row ID.
		 * @param array $result Outcome fields.
		 * @return array|WP_Error
		 */
		public static function record_attempt_result( $id, array $result ) {
			global $wpdb;
			$id          = absint( $id );
			$sync_status = isset( $result['sync_status'] ) ? sanitize_key( (string) $result['sync_status'] ) : '';
			if ( ! in_array( $sync_status, self::SYNC_STATUSES, true ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_sync_status', __( 'Invalid sync status.', 'mcp-ai-wpoos-pro' ) );
			}

			$orders = self::orders_table();
			$tries  = 0;
			while ( $tries < 2 ) {
				++$tries;
				$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$orders} WHERE id = %d FOR UPDATE", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( null === $exists ) {
					$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order row not found.', 'mcp-ai-wpoos-pro' ) );
				}

				$fields = array(
					'sync_status'        => $sync_status,
					'lock_token'         => null,
					'locked_until'       => null,
					'updated_at'         => self::now(),
					'last_reconciled_at' => isset( $result['last_reconciled_at'] ) && $result['last_reconciled_at'] ? sanitize_text_field( (string) $result['last_reconciled_at'] ) : null,
				);

				if ( isset( $result['status'] ) && '' !== $result['status'] ) {
					$fields['status'] = substr( sanitize_text_field( (string) $result['status'] ), 0, 24 );
				}
				foreach ( array( 'flowhub_order_id', 'flowhub_customer_id', 'reconcile_state' ) as $key ) {
					if ( isset( $result[ $key ] ) && '' !== $result[ $key ] ) {
						$fields[ $key ] = substr( sanitize_text_field( (string) $result[ $key ] ), 0, 64 );
					}
				}
				if ( array_key_exists( 'last_error', $result ) ) {
					$fields['last_error'] = null === $result['last_error'] ? null : substr( wp_strip_all_tags( (string) $result['last_error'] ), 0, 500 );
				}
				if ( array_key_exists( 'next_attempt_at', $result ) ) {
					$fields['next_attempt_at'] = $result['next_attempt_at'] ? sanitize_text_field( (string) $result['next_attempt_at'] ) : null;
				}
				if ( array_key_exists( 'synced_at', $result ) ) {
					$fields['synced_at'] = $result['synced_at'] ? sanitize_text_field( (string) $result['synced_at'] ) : null;
				}

				$updated = $wpdb->update( $orders, $fields, array( 'id' => $id ) );
				if ( false === $updated ) {
					$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( $tries < 2 && self::is_deadlock() ) {
						continue;
					}
					return new WP_Error( 'wp_mcp_ai_flowhub_db_error', __( 'Could not record the order outcome.', 'mcp-ai-wpoos-pro' ) );
				}

				$event = null;
				if ( ! empty( $result['event_name'] ) ) {
					$event_fields = array(
						'status'   => isset( $fields['status'] ) ? $fields['status'] : null,
						'source'   => isset( $result['source'] ) ? (string) $result['source'] : 'worker',
						'actor_id' => isset( $result['actor_id'] ) ? absint( $result['actor_id'] ) : 0,
						'data'     => isset( $result['event_data'] ) && is_array( $result['event_data'] ) ? $result['event_data'] : array(),
					);
					if ( isset( $result['event_status'] ) ) {
						$event_fields['status'] = $result['event_status'];
					}
					$event = self::insert_event_locked( $id, (string) $result['event_name'], $event_fields );
					if ( is_wp_error( $event ) ) {
						$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						if ( $tries < 2 && self::is_deadlock() ) {
							continue;
						}
						return $event;
					}
				}

				$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return array(
					'id'          => $id,
					'sync_status' => $sync_status,
					'event'       => $event,
				);
			}

			return new WP_Error( 'wp_mcp_ai_flowhub_db_error', __( 'Could not record the order outcome.', 'mcp-ai-wpoos-pro' ) );
		}

		/**
		 * Append an event to the hash chain (own transaction).
		 *
		 * @param int    $order_row_id Order row ID.
		 * @param string $event_name   Event name.
		 * @param array  $fields       status, source, actor_id, data, occurred_at, flowhub_order_id.
		 * @return array|WP_Error
		 */
		public static function append_event( $order_row_id, $event_name, array $fields = array() ) {
			global $wpdb;
			$order_row_id = absint( $order_row_id );
			$event_name   = substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $event_name ) ), 0, 48 );
			if ( ! $order_row_id || '' === $event_name ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_event', __( 'Invalid order event.', 'mcp-ai-wpoos-pro' ) );
			}

			$orders = self::orders_table();
			$tries  = 0;
			while ( $tries < 2 ) {
				++$tries;
				$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$orders} WHERE id = %d FOR UPDATE", $order_row_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( null === $exists ) {
					$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order row not found.', 'mcp-ai-wpoos-pro' ) );
				}

				$event = self::insert_event_locked( $order_row_id, $event_name, $fields );
				if ( is_wp_error( $event ) ) {
					$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( $tries < 2 && self::is_deadlock() ) {
						continue;
					}
					return $event;
				}

				$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return $event;
			}

			return new WP_Error( 'wp_mcp_ai_flowhub_db_error', __( 'Could not append the order event.', 'mcp-ai-wpoos-pro' ) );
		}

		/**
		 * Insert an event while the caller holds a transaction + row lock.
		 *
		 * @param int    $order_row_id Order row ID.
		 * @param string $event_name   Event name.
		 * @param array  $fields       Event fields.
		 * @return array|WP_Error
		 */
		protected static function insert_event_locked( $order_row_id, $event_name, array $fields ) {
			global $wpdb;

			$orders = self::orders_table();
			$events = self::events_table();
			$order  = $wpdb->get_row( $wpdb->prepare( "SELECT flowhub_order_id FROM {$orders} WHERE id = %d", $order_row_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$status = null;
			if ( isset( $fields['status'] ) && null !== $fields['status'] && '' !== $fields['status'] ) {
				$status = substr( sanitize_text_field( (string) $fields['status'] ), 0, 24 );
			}
			$source   = isset( $fields['source'] ) && in_array( $fields['source'], self::SOURCES, true ) ? $fields['source'] : 'api';
			$actor_id = isset( $fields['actor_id'] ) ? absint( $fields['actor_id'] ) : 0;

			$flowhub_order_id = isset( $fields['flowhub_order_id'] ) && '' !== $fields['flowhub_order_id']
				? substr( sanitize_text_field( (string) $fields['flowhub_order_id'] ), 0, 64 )
				: ( ! empty( $order['flowhub_order_id'] ) ? (string) $order['flowhub_order_id'] : null );

			$data      = isset( $fields['data'] ) && is_array( $fields['data'] ) ? $fields['data'] : array();
			$data_json = WP_MCP_AI_FlowHub_Order_Payload::canonical_json( $data );
			$data_hash = hash( 'sha256', $data_json );

			$occurred_at = isset( $fields['occurred_at'] ) && '' !== $fields['occurred_at']
				? sanitize_text_field( (string) $fields['occurred_at'] )
				: self::now();

			$prev      = $wpdb->get_row( $wpdb->prepare( "SELECT hash FROM {$events} WHERE order_row_id = %d ORDER BY id DESC LIMIT 1", $order_row_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$prev_hash = $prev && ! empty( $prev['hash'] ) ? (string) $prev['hash'] : '';
			$hash      = self::event_hash( $prev_hash, $occurred_at, $event_name, $status, $data_hash );

			$insert = array(
				'order_row_id'     => (int) $order_row_id,
				'flowhub_order_id' => $flowhub_order_id,
				'event_name'       => $event_name,
				'status'           => $status,
				'source'           => $source,
				'actor_id'         => $actor_id,
				'data'             => $data_json,
				'data_hash'        => $data_hash,
				'prev_hash'        => '' !== $prev_hash ? $prev_hash : null,
				'hash'             => $hash,
				'occurred_at'      => $occurred_at,
			);

			$ok = $wpdb->insert( $events, $insert );
			if ( false === $ok ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_event_insert_failed', __( 'Could not append the order event.', 'mcp-ai-wpoos-pro' ) );
			}

			$insert['id'] = (int) $wpdb->insert_id;
			return self::normalize_event( $insert );
		}

		/**
		 * Get recent events for an order.
		 *
		 * @param int    $order_row_id Order row ID.
		 * @param int    $limit        Max events.
		 * @param string $order        ASC or DESC.
		 * @return array
		 */
		public static function get_events( $order_row_id, $limit = 20, $order = 'DESC' ) {
			global $wpdb;
			$events = self::events_table();
			$limit  = max( 1, min( 200, absint( $limit ) ) );
			$order  = 'ASC' === strtoupper( (string) $order ) ? 'ASC' : 'DESC';
			$rows   = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$events} WHERE order_row_id = %d ORDER BY id {$order} LIMIT %d", absint( $order_row_id ), $limit ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			if ( ! is_array( $rows ) ) {
				return array();
			}
			return array_map( array( __CLASS__, 'normalize_event' ), $rows );
		}

		/**
		 * Verify the event hash chain for an order.
		 *
		 * Re-hashes the stored data bytes rather than re-serialising parsed JSON.
		 *
		 * @param int $order_row_id Order row ID.
		 * @return true|WP_Error
		 */
		public static function verify_chain( $order_row_id ) {
			global $wpdb;
			$events = self::events_table();
			$rows   = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$events} WHERE order_row_id = %d ORDER BY id ASC", absint( $order_row_id ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			$prev   = '';
			foreach ( (array) $rows as $row ) {
				$data_bytes = isset( $row['data'] ) ? (string) $row['data'] : '';
				$data_hash  = hash( 'sha256', $data_bytes );
				if ( ! hash_equals( $data_hash, (string) $row['data_hash'] ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_chain_invalid', __( 'Order event data hash mismatch.', 'mcp-ai-wpoos-pro' ), array( 'event_id' => (int) $row['id'] ) );
				}
				$hash = self::event_hash( $prev, (string) $row['occurred_at'], (string) $row['event_name'], null === $row['status'] ? '' : (string) $row['status'], (string) $row['data_hash'] );
				if ( ! hash_equals( $hash, (string) $row['hash'] ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_chain_invalid', __( 'Order event chain hash mismatch.', 'mcp-ai-wpoos-pro' ), array( 'event_id' => (int) $row['id'] ) );
				}
				$prev = (string) $row['hash'];
			}
			return true;
		}

		/**
		 * Apply a Flowhub status update without regressing terminal states.
		 *
		 * @param int    $id             Row ID.
		 * @param string $flowhub_status Status from Flowhub.
		 * @param string $source         Event source.
		 * @return array|WP_Error
		 */
		public static function update_status_from_flowhub( $id, $flowhub_status, $source = 'poll' ) {
			global $wpdb;
			$id  = absint( $id );
			$row = self::get( $id );
			if ( ! $row ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order row not found.', 'mcp-ai-wpoos-pro' ) );
			}

			$new = substr( sanitize_text_field( (string) $flowhub_status ), 0, 24 );
			if ( '' === $new ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_status', __( 'Flowhub status is empty.', 'mcp-ai-wpoos-pro' ) );
			}

			$old = (string) $row['status'];
			if ( $new === $old ) {
				return array(
					'old'     => $old,
					'new'     => $new,
					'changed' => false,
				);
			}
			if ( in_array( $old, self::TERMINAL_STATUSES, true ) ) {
				return array(
					'old'      => $old,
					'new'      => $old,
					'changed'  => false,
					'ignored'  => $new,
					'terminal' => true,
				);
			}

			$orders  = self::orders_table();
			$updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE {$orders} SET status = %s, updated_at = %s WHERE id = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$new,
					self::now(),
					$id,
					$old
				)
			);
			if ( 1 !== (int) $updated ) {
				$fresh = self::get( $id );
				return array(
					'old'     => $old,
					'new'     => $fresh ? (string) $fresh['status'] : $old,
					'changed' => false,
				);
			}

			self::append_event(
				$id,
				'status',
				array(
					'status' => $new,
					'source' => $source,
					'data'   => array(
						'from' => $old,
						'to'   => $new,
					),
				)
			);

			return array(
				'old'     => $old,
				'new'     => $new,
				'changed' => true,
			);
		}

		/**
		 * Update whitelisted non-ledger columns.
		 *
		 * @param int   $id     Row ID.
		 * @param array $fields Column values.
		 * @return true|WP_Error
		 */
		public static function update_row( $id, array $fields ) {
			global $wpdb;
			$id = absint( $id );
			if ( ! $id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order row not found.', 'mcp-ai-wpoos-pro' ) );
			}

			$allowed = array( 'status', 'sync_status', 'flowhub_order_id', 'flowhub_customer_id', 'location_ref', 'customer_external_id', 'total_minor_units', 'last_error', 'next_attempt_at', 'reconcile_state', 'last_reconciled_at', 'payload_hash', 'request_hash', 'payload', 'synced_at' );
			$update  = array();
			foreach ( $fields as $key => $value ) {
				if ( ! in_array( $key, $allowed, true ) ) {
					continue;
				}
				if ( 'payload' === $key && is_array( $value ) ) {
					$update[ $key ] = WP_MCP_AI_FlowHub_Order_Payload::canonical_json( $value );
				} elseif ( 'total_minor_units' === $key ) {
					$update[ $key ] = null === $value ? null : (int) $value;
				} elseif ( null === $value ) {
					$update[ $key ] = null;
				} else {
					$update[ $key ] = sanitize_text_field( (string) $value );
				}
			}
			if ( empty( $update ) ) {
				return true;
			}
			$update['updated_at'] = self::now();
			$updated              = $wpdb->update( self::orders_table(), $update, array( 'id' => $id ) );
			if ( false === $updated ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_db_error', __( 'Could not update the order row.', 'mcp-ai-wpoos-pro' ) );
			}
			return true;
		}

		/**
		 * Summary counts for settings/overview widgets.
		 *
		 * @return array
		 */
		public static function summary_counts() {
			global $wpdb;
			$orders = self::orders_table();
			$sync   = array_fill_keys( self::SYNC_STATUSES, 0 );
			$rows   = $wpdb->get_results( "SELECT sync_status, COUNT(*) AS c FROM {$orders} GROUP BY sync_status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $rows as $row ) {
				$sync[ (string) $row['sync_status'] ] = (int) $row['c'];
			}
			$status_rows = $wpdb->get_results( "SELECT status, COUNT(*) AS c FROM {$orders} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$statuses    = array();
			foreach ( (array) $status_rows as $row ) {
				$statuses[ (string) $row['status'] ] = (int) $row['c'];
			}
			$total = array_sum( $sync );

			return array(
				'total'          => (int) $total,
				'by_sync'        => $sync,
				'by_status'      => $statuses,
				'queued'         => (int) $sync['queued'],
				'failed'         => (int) $sync['failed'],
				'needs_review'   => (int) $sync['needs_review'],
				'reconciled'     => (int) $sync['reconciled'],
				'last_reconcile' => get_option( 'wp_mcp_ai_flowhub_last_reconcile_at', '' ),
			);
		}
	}
}
