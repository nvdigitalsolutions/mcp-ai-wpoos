<?php
/**
 * Composite audit façade — local ring, external shipping, chain, and export.
 *
 * One object an operator surface can hold: `append()` writes the bounded
 * WordPress ring and ships to the external sink; `tail_by_trace()` joins the
 * local ring to the durable chain by `trace_id`; `verify()` and `export()`
 * delegate to the chain services.
 *
 * ## Why this does not declare the database interfaces
 *
 * `AuditSinkInterface` / `AuditReaderInterface` live in the Pro database
 * kernel, which loads lazily and is absent on a base install. Declaring them
 * here would make the audit bootstrap fatal on a site that never enables the
 * database toolkit. The executor keeps its typed sink
 * ({@see WP_MCP_AI_Db_Audit_Log}); this façade serves the audit surface and
 * exposes the same method names so it can be swapped in where the kernel is
 * loaded.
 *
 * @package WP_MCP_AI
 * @since   1.2.30
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Service\Audit\AuditChainService;

/**
 * Composite audit surface.
 */
final class WP_MCP_AI_Audit_Composite_Sink {

	/**
	 * Local ring option; shared with `WP_MCP_AI_Db_Audit_Log`.
	 */
	const OPTION_RING = 'wp_mcp_ai_database_audit';

	/**
	 * Local ring ceiling.
	 */
	const MAX_RECORDS = 500;

	/**
	 * Local ring buffer, when the database toolkit is unavailable.
	 *
	 * @var WP_MCP_AI_Db_Audit_Log|null
	 */
	private $local;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_Db_Audit_Log|null $local Local ring; created on first use.
	 */
	public function __construct( $local = null ) {
		$this->local = $local;
	}

	/**
	 * A fresh audit id.
	 *
	 * @return string
	 */
	public function next_id() {
		$local = $this->local();

		return null !== $local ? $local->next_id() : 'aud_' . base_convert( (string) time(), 10, 36 ) . '_' . bin2hex( random_bytes( 6 ) );
	}

	/**
	 * Append a database-call record.
	 *
	 * @param array<string, mixed> $record Record fields.
	 * @return string Record id.
	 */
	public function append( array $record ) {
		$local = $this->local();
		$id    = null !== $local ? $local->append( $record ) : $this->append_ring( $record );

		$tenant_id = isset( $record['tenant_id'] ) ? (string) $record['tenant_id'] : '';

		if ( class_exists( 'WP_MCP_AI_Audit_External_Writer' ) ) {
			WP_MCP_AI_Audit_External_Writer::ship(
				array(
					'schema'      => 'nvoos.audit.db_call.v1',
					'event_id'    => $id,
					'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'tenant_id'   => $tenant_id,
					'trace_id'    => (string) ( $record['trace_id'] ?? '' ),
					'record'      => $record,
				),
				$tenant_id
			);
		}

		return $id;
	}

	/**
	 * Most recent local records, newest first.
	 *
	 * @param int                  $limit   Maximum records.
	 * @param array<string, mixed> $filters Optional filters.
	 * @return list<array<string, mixed>>
	 */
	public function tail( $limit = 50, array $filters = array() ) {
		$local = $this->local();

		if ( null !== $local ) {
			return $local->tail( $limit, $filters );
		}

		$limit   = max( 1, min( self::MAX_RECORDS, (int) $limit ) );
		$matched = array();

		foreach ( array_reverse( $this->ring() ) as $record ) {
			if ( ! is_array( $record ) || ! $this->matches( $record, $filters ) ) {
				continue;
			}

			$matched[] = $record;

			if ( count( $matched ) >= $limit ) {
				break;
			}
		}

		return $matched;
	}

	/**
	 * Aggregate local counts.
	 *
	 * @param int $window_seconds Lookback window.
	 * @return array<string, int>
	 */
	public function summary( $window_seconds = 3600 ) {
		$local = $this->local();

		if ( null !== $local ) {
			return $local->summary( $window_seconds );
		}

		$since  = time() - max( 1, (int) $window_seconds );
		$counts = array( 'total' => 0 );

		foreach ( $this->ring() as $record ) {
			if ( ! is_array( $record ) || (int) ( $record['ts'] ?? 0 ) < $since ) {
				continue;
			}

			++$counts['total'];

			$code = $record['refusal_code'] ?? null;

			if ( is_string( $code ) && '' !== $code ) {
				$counts[ $code ] = ( $counts[ $code ] ?? 0 ) + 1;
			}
		}

		return $counts;
	}

	/**
	 * Local ring ceiling.
	 *
	 * @return int
	 */
	public function retained() {
		return self::MAX_RECORDS;
	}

	/**
	 * Join the local ring to the durable chain by trace id.
	 *
	 * @param string $trace_id  Trace id.
	 * @param string $tenant_id Tenant id.
	 * @param int    $limit     Maximum records per side.
	 * @return array{trace_id: string, chain: list<array<string, mixed>>, local: list<array<string, mixed>>}
	 */
	public function tail_by_trace( $trace_id, $tenant_id, $limit = 100 ) {
		$trace_id = trim( (string) $trace_id );
		$limit    = max( 1, min( 500, (int) $limit ) );

		$chain = array();

		if ( '' !== $trace_id && '' !== trim( (string) $tenant_id ) && class_exists( 'WP_MCP_AI_Audit_Chain_Store' ) ) {
			$store = new WP_MCP_AI_Audit_Chain_Store( $tenant_id );
			$chain = $store->find_by_trace( $trace_id, $limit );
		}

		$local = array();

		if ( '' !== $trace_id ) {
			foreach ( $this->tail( 500 ) as $record ) {
				if ( is_array( $record ) && (string) ( $record['trace_id'] ?? '' ) === $trace_id ) {
					$local[] = $record;
				}

				if ( count( $local ) >= $limit ) {
					break;
				}
			}
		}

		return array(
			'trace_id' => $trace_id,
			'chain'    => $chain,
			'local'    => $local,
		);
	}

	/**
	 * Verify one tenant's chain.
	 *
	 * @param string $tenant_id Tenant id.
	 * @return Nvoos\Core\Domain\ValueObject\Audit\AuditVerificationResult|WP_Error
	 */
	public function verify( $tenant_id ) {
		if ( ! class_exists( AuditChainService::class ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_core_missing',
				__( 'The audit core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		try {
			$store   = new WP_MCP_AI_Audit_Chain_Store( $tenant_id );
			$service = new AuditChainService( $store );

			return $service->verify( WP_MCP_AI_Audit_Recorder::secret() );
		} catch ( Throwable $error ) {
			return new WP_Error(
				'wp_mcp_ai_audit_verify_failed',
				$error->getMessage()
			);
		}
	}

	/**
	 * Export one tenant's chain.
	 *
	 * @param string $tenant_id Tenant id.
	 * @param string $directory Destination directory.
	 * @return array<string, mixed>|WP_Error
	 */
	public function export( $tenant_id, $directory ) {
		if ( ! class_exists( 'WP_MCP_AI_Audit_Export' ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_export_missing',
				__( 'The audit export service is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		return WP_MCP_AI_Audit_Export::export( $tenant_id, $directory );
	}

	/**
	 * The local ring, loaded on demand.
	 *
	 * @return WP_MCP_AI_Db_Audit_Log|null
	 */
	private function local() {
		if ( null !== $this->local ) {
			return $this->local;
		}

		// The classmap autoloader would load the database audit log, whose class
		// declaration requires the Pro kernel interface. Probe without autoload
		// and only load the file once the interface is resolvable.
		$has_interface = interface_exists( 'Nvoos\\Database\\Domain\\Contract\\Database\\AuditSinkInterface' );

		if ( ! $has_interface && class_exists( 'WP_MCP_AI_Db_Runtime' ) ) {
			WP_MCP_AI_Db_Runtime::load();
			$has_interface = interface_exists( 'Nvoos\\Database\\Domain\\Contract\\Database\\AuditSinkInterface' );
		}

		if ( $has_interface && ! class_exists( 'WP_MCP_AI_Db_Audit_Log', false ) ) {
			$file = WP_MCP_AI_PATH . 'includes/database/class-wp-mcp-ai-db-audit-log.php';

			if ( is_file( $file ) ) {
				require_once $file;
			}
		}

		return class_exists( 'WP_MCP_AI_Db_Audit_Log', false ) ? new WP_MCP_AI_Db_Audit_Log() : null;
	}

	/**
	 * Append to the fallback ring, mirroring the database log's shape.
	 *
	 * @param array<string, mixed> $record Record fields.
	 * @return string
	 */
	private function append_ring( array $record ) {
		$entry = array_merge(
			array(
				'id'            => 'aud_' . base_convert( (string) time(), 10, 36 ) . '_' . bin2hex( random_bytes( 6 ) ),
				'ts'            => time(),
				'connection'    => '',
				'scope'         => '',
				'scope_version' => 0,
				'principal'     => '',
				'action'        => '',
				'tool'          => '',
				'relation'      => '',
				'refusal_code'  => null,
				'sql_template'  => '',
				'fingerprint'   => '',
				'row_count'     => 0,
				'elapsed_ms'    => 0,
				'truncated'     => '',
				'detail'        => '',
			),
			$record
		);

		$ring   = $this->ring();
		$ring[] = $entry;

		if ( count( $ring ) > self::MAX_RECORDS ) {
			$ring = array_slice( $ring, -self::MAX_RECORDS );
		}

		update_option( self::OPTION_RING, array_values( $ring ), false );

		/**
		 * Fires after an audit record is appended.
		 *
		 * @since 3.1.0
		 *
		 * @param array<string, mixed> $entry Audit record.
		 */
		do_action( 'wp_mcp_ai_database_audit_recorded', $entry );

		return (string) $entry['id'];
	}

	/**
	 * Read the fallback ring.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function ring() {
		$stored = get_option( self::OPTION_RING, array() );

		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Whether a record matches the filters.
	 *
	 * @param array<string, mixed> $record  Record.
	 * @param array<string, mixed> $filters Filters.
	 * @return bool
	 */
	private function matches( array $record, array $filters ) {
		foreach ( array( 'connection', 'scope', 'action', 'tool' ) as $key ) {
			if ( ! isset( $filters[ $key ] ) || '' === (string) $filters[ $key ] ) {
				continue;
			}

			if ( (string) ( $record[ $key ] ?? '' ) !== (string) $filters[ $key ] ) {
				return false;
			}
		}

		return true;
	}
}
