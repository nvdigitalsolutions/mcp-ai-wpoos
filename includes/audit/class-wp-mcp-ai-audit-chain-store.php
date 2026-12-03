<?php
/**
 * WordPress audit chain store — one tenant's durable HMAC chain.
 *
 * Implements `AuditChainStoreInterface` from `lib/core`. The port is deliberately
 * two methods: tail and append. Chain rules, hashing, and verification stay in
 * the core services, so this adapter only persists ordered envelopes.
 *
 * ## One store per tenant
 *
 * The port has no tenant parameter because a chain is per tenant and a store
 * instance is bound to one. `append()` refuses an envelope whose `tenant_id`
 * does not match, so a bug in a caller cannot splice one tenant's event into
 * another tenant's chain.
 *
 * ## Concurrency
 *
 * `AuditChainService::record()` is read-then-append. The recorder wraps that
 * call in a `GET_LOCK` per tenant (see `WP_MCP_AI_Audit_Recorder`), which is the
 * serialisation the port's contract requires. This store does not lock on its
 * own: a caller that bypasses the recorder must supply its own serialisation.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Contract\AuditChainStoreInterface;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are built from class constants plus the trusted $wpdb->prefix; every value uses a placeholder.

/**
 * Durable per-tenant chain store.
 */
final class WP_MCP_AI_Audit_Chain_Store implements AuditChainStoreInterface {

	/**
	 * Tenant this store is bound to.
	 *
	 * @var string
	 */
	private $tenant_id;

	/**
	 * Constructor.
	 *
	 * @param string $tenant_id Verified tenant id.
	 *
	 * @throws InvalidArgumentException When the tenant id is empty.
	 */
	public function __construct( $tenant_id ) {
		$tenant_id = trim( (string) $tenant_id );

		if ( '' === $tenant_id ) {
			throw new InvalidArgumentException( 'An audit chain store needs a tenant id.' );
		}

		$this->tenant_id = $tenant_id;
	}

	/**
	 * The tenant this store is bound to.
	 *
	 * @return string
	 */
	public function tenant_id() {
		return $this->tenant_id;
	}

	/**
	 * The last `$limit` events in ascending sequence order.
	 *
	 * Archived rows are included: retention marks age, it does not cut the
	 * chain, so verification must still see every link.
	 *
	 * @param int $limit Maximum events.
	 * @return list<array<string, mixed>>
	 */
	public function tail( int $limit ): array {
		if ( $limit < 1 ) {
			return array();
		}

		global $wpdb;

		$table = WP_MCP_AI_Audit_Chain_Schema::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table; the table name is built from a constant plus the trusted prefix.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT event_json FROM {$table} WHERE tenant_id = %s ORDER BY sequence DESC LIMIT %d",
				$this->tenant_id,
				$limit
			)
		);

		return $this->decode_rows( array_reverse( is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Persist one signed event.
	 *
	 * @param array<string, mixed> $event Signed envelope.
	 * @return void
	 *
	 * @throws InvalidArgumentException When the envelope belongs to another tenant.
	 * @throws RuntimeException         When the row cannot be written.
	 */
	public function append( array $event ): void {
		$tenant_id = isset( $event['tenant_id'] ) ? (string) $event['tenant_id'] : '';

		if ( $tenant_id !== $this->tenant_id ) {
			throw new InvalidArgumentException( 'An audit event must belong to the store tenant.' );
		}

		global $wpdb;

		$table    = WP_MCP_AI_Audit_Chain_Schema::table();
		$sequence = isset( $event['sequence'] ) ? (int) $event['sequence'] : 0;
		$event_id = isset( $event['event_id'] ) ? (string) $event['event_id'] : '';
		$occurred = isset( $event['occurred_at'] ) ? (string) $event['occurred_at'] : '';
		$entry    = isset( $event['entry_hash'] ) ? (string) $event['entry_hash'] : '';

		if ( $sequence < 1 || '' === $event_id || '' === $entry ) {
			throw new RuntimeException( 'The signed audit event is missing chain fields.' );
		}

		$occurred_at = $this->to_mysql_datetime( $occurred );

		$row = array(
			'tenant_id'   => $this->tenant_id,
			'sequence'    => $sequence,
			'event_id'    => $event_id,
			'occurred_at' => $occurred_at,
			'category'    => (string) ( $event['category'] ?? 'operational' ),
			'trace_id'    => (string) ( $event['trace_id'] ?? '' ),
			'action'      => (string) ( $event['action'] ?? '' ),
			'decision'    => (string) ( $event['decision'] ?? '' ),
			'risk'        => (string) ( $event['risk'] ?? '' ),
			'prev_hash'   => isset( $event['prev_hash'] ) && is_string( $event['prev_hash'] ) ? $event['prev_hash'] : null,
			'entry_hash'  => $entry,
			'event_json'  => (string) wp_json_encode( $event ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; the chain is append-only.
		$inserted = $wpdb->insert( $table, $row );

		if ( false === $inserted ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal runtime error surfaced to the recorder.
			throw new RuntimeException( 'The audit chain row could not be written: ' . $wpdb->last_error );
		}
	}

	/**
	 * Every stored event for the tenant, ascending.
	 *
	 * @param bool $include_archived Include rows retention has marked.
	 * @return list<array<string, mixed>>
	 */
	public function all( $include_archived = true ) {
		global $wpdb;

		$table = WP_MCP_AI_Audit_Chain_Schema::table();
		$sql   = "SELECT event_json FROM {$table} WHERE tenant_id = %s";

		if ( ! $include_archived ) {
			$sql .= ' AND archived_at IS NULL';
		}

		$sql .= ' ORDER BY sequence ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; the only interpolation is the table name, and the value uses a placeholder.
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, $this->tenant_id ) );

		return $this->decode_rows( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Events that share a trace id, ascending.
	 *
	 * The reader joins site-origin chain entries to the gateway's stream by
	 * `trace_id`; this is the site half of that join.
	 *
	 * @param string $trace_id Trace id.
	 * @param int    $limit    Maximum events.
	 * @return list<array<string, mixed>>
	 */
	public function find_by_trace( $trace_id, $limit = 100 ) {
		global $wpdb;

		$trace_id = trim( (string) $trace_id );

		if ( '' === $trace_id ) {
			return array();
		}

		$table = WP_MCP_AI_Audit_Chain_Schema::table();
		$limit = max( 1, min( 500, (int) $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table; the table name is built from a constant plus the trusted prefix.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT event_json FROM {$table} WHERE tenant_id = %s AND trace_id = %s ORDER BY sequence ASC LIMIT %d",
				$this->tenant_id,
				$trace_id,
				$limit
			)
		);

		return $this->decode_rows( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Number of stored events for the tenant.
	 *
	 * @param bool $include_archived Include archived rows.
	 * @return int
	 */
	public function count( $include_archived = true ) {
		global $wpdb;

		$table = WP_MCP_AI_Audit_Chain_Schema::table();
		$sql   = "SELECT COUNT(*) FROM {$table} WHERE tenant_id = %s";

		if ( ! $include_archived ) {
			$sql .= ' AND archived_at IS NULL';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom plugin table; the only interpolation is the table name, and the value uses a placeholder.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $this->tenant_id ) );
	}

	/**
	 * Distinct tenant ids that own at least one event.
	 *
	 * @return list<string>
	 */
	public static function tenant_ids() {
		global $wpdb;

		$table = WP_MCP_AI_Audit_Chain_Schema::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom plugin table; the table name is built from a constant plus the trusted prefix.
		$rows = $wpdb->get_col( "SELECT DISTINCT tenant_id FROM {$table} ORDER BY tenant_id ASC" );

		return is_array( $rows ) ? array_values( array_map( 'strval', $rows ) ) : array();
	}

	/**
	 * Decode stored JSON columns.
	 *
	 * @param array $rows JSON strings.
	 * @return list<array<string, mixed>>
	 */
	private function decode_rows( array $rows ) {
		$events = array();

		foreach ( $rows as $row ) {
			$decoded = json_decode( (string) $row, true );

			if ( is_array( $decoded ) ) {
				$events[] = $decoded;
			}
		}

		return $events;
	}

	/**
	 * Normalise an ISO-8601 timestamp for a DATETIME column.
	 *
	 * @param string $value Timestamp.
	 * @return string
	 */
	private function to_mysql_datetime( $value ) {
		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			$timestamp = time();
		}

		return gmdate( 'Y-m-d H:i:s', $timestamp );
	}
}
