<?php
/**
 * Audit export — a verifiable four-file bundle per tenant.
 *
 * Proposal 177 D8: `events.jsonl`, `MANIFEST.json`, `chain_proof.json`, and a
 * `SIGNATURE`. The bundle service in `lib/core` refuses to export a chain that
 * does not verify, so a shipped bundle is always a valid one at export time;
 * `verify()` re-checks it from disk.
 *
 * The `SIGNATURE` is HMAC-SHA256 over the exact `MANIFEST.json` bytes with the
 * local chain secret. It is deliberately separate from the manifest's own hash:
 * an operator can hand the manifest to a second party without the key and still
 * prove the files were produced by the same site that signed the chain.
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

use Nvoos\Core\Domain\Service\Audit\AuditExportBundle;

/**
 * Export and verify audit bundles.
 */
final class WP_MCP_AI_Audit_Export {

	/**
	 * Chain-proof schema.
	 */
	const PROOF_SCHEMA = 'nvoos.audit.proof.v1';

	/**
	 * Export a tenant's chain to a directory.
	 *
	 * @param string $tenant_id Tenant id.
	 * @param string $directory Destination directory; a timestamped path under
	 *                          uploads is used when empty.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function export( $tenant_id, $directory = '' ) {
		$tenant_id = trim( (string) $tenant_id );

		if ( '' === $tenant_id ) {
			return new WP_Error(
				'wp_mcp_ai_audit_export_tenant',
				__( 'An export needs a tenant id.', 'mcp-ai-wpoos' )
			);
		}

		if ( ! class_exists( AuditExportBundle::class ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_core_missing',
				__( 'The audit core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		$secret = WP_MCP_AI_Audit_Recorder::secret();
		$store  = new WP_MCP_AI_Audit_Chain_Store( $tenant_id );
		$bundle = ( new AuditExportBundle() )->export(
			$store,
			$secret,
			gmdate( 'Y-m-d\TH:i:s\Z' ),
			array( 'tenant_id' => $tenant_id )
		);

		$filesystem = self::filesystem();

		if ( is_wp_error( $filesystem ) ) {
			return $filesystem;
		}

		$directory = self::resolve_directory( $directory, $tenant_id );

		// Pass explicit modes: the FS_CHMOD_* constants are not defined in every
		// WordPress bootstrap (CLI and test runs included).
		$dir_mode  = defined( 'FS_CHMOD_DIR' ) ? FS_CHMOD_DIR : 0755;
		$file_mode = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;

		if ( ! $filesystem->is_dir( $directory ) && ! $filesystem->mkdir( $directory, $dir_mode ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_export_directory',
				__( 'The export directory could not be created.', 'mcp-ai-wpoos' )
			);
		}

		$events     = $bundle['events'];
		$manifest   = wp_json_encode( $bundle['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$manifest   = is_string( $manifest ) ? $manifest : '{}';
		$proof      = self::chain_proof( $tenant_id, $events, $bundle['manifest'] );
		$proof_json = wp_json_encode( $proof, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$proof_json = is_string( $proof_json ) ? $proof_json : '{}';

		$jsonl = '';

		foreach ( $events as $event ) {
			$line = wp_json_encode( $event );

			if ( is_string( $line ) ) {
				$jsonl .= $line . "\n";
			}
		}

		$written = array(
			'events.jsonl'     => $jsonl,
			'MANIFEST.json'    => $manifest,
			'chain_proof.json' => $proof_json,
			'SIGNATURE'        => 'sha256=' . hash_hmac( 'sha256', $manifest, $secret ) . "\n",
			'index.php'        => "<?php\n// Silence is golden.\n",
		);

		foreach ( $written as $name => $contents ) {
			if ( ! $filesystem->put_contents( trailingslashit( $directory ) . $name, $contents, $file_mode ) ) {
				return new WP_Error(
					'wp_mcp_ai_audit_export_write',
					sprintf(
						/* translators: %s: file name */
						__( 'The export file %s could not be written.', 'mcp-ai-wpoos' ),
						$name
					)
				);
			}
		}

		return array(
			'tenant_id'   => $tenant_id,
			'directory'   => $directory,
			'event_count' => count( $events ),
			'head_hash'   => $proof['head_hash'],
			'files'       => array_keys( $written ),
		);
	}

	/**
	 * Verify a bundle directory.
	 *
	 * @param string $directory Bundle directory.
	 * @param string $tenant_id Expected tenant id.
	 * @return Nvoos\Core\Domain\ValueObject\Audit\AuditVerificationResult|WP_Error
	 */
	public static function verify( $directory, $tenant_id = '' ) {
		if ( ! class_exists( AuditExportBundle::class ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_core_missing',
				__( 'The audit core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		$filesystem = self::filesystem();

		if ( is_wp_error( $filesystem ) ) {
			return $filesystem;
		}

		$directory    = trailingslashit( (string) $directory );
		$manifest_raw = $filesystem->get_contents( $directory . 'MANIFEST.json' );
		$events_raw   = $filesystem->get_contents( $directory . 'events.jsonl' );
		$signature    = trim( (string) $filesystem->get_contents( $directory . 'SIGNATURE' ) );

		if ( ! is_string( $manifest_raw ) || '' === $manifest_raw || ! is_string( $events_raw ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_export_missing',
				__( 'The export bundle is incomplete.', 'mcp-ai-wpoos' )
			);
		}

		$manifest = json_decode( $manifest_raw, true );

		if ( ! is_array( $manifest ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_export_manifest',
				__( 'The export manifest is not valid JSON.', 'mcp-ai-wpoos' )
			);
		}

		$secret   = WP_MCP_AI_Audit_Recorder::secret();
		$expected = 'sha256=' . hash_hmac( 'sha256', $manifest_raw, $secret );

		if ( ! hash_equals( $expected, $signature ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_export_signature',
				__( 'The export signature does not match the manifest.', 'mcp-ai-wpoos' )
			);
		}

		$tenant_id = trim( (string) $tenant_id );
		$declared  = isset( $manifest['metadata']['tenant_id'] ) ? (string) $manifest['metadata']['tenant_id'] : '';

		if ( '' !== $tenant_id && $declared !== $tenant_id ) {
			return new WP_Error(
				'wp_mcp_ai_audit_export_tenant',
				__( 'The export belongs to a different tenant.', 'mcp-ai-wpoos' )
			);
		}

		$events = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $events_raw ) as $line ) {
			$line = trim( (string) $line );

			if ( '' === $line ) {
				continue;
			}

			$decoded = json_decode( $line, true );

			if ( ! is_array( $decoded ) ) {
				return new WP_Error(
					'wp_mcp_ai_audit_export_events',
					__( 'An exported event is not valid JSON.', 'mcp-ai-wpoos' )
				);
			}

			$events[] = $decoded;
		}

		return ( new AuditExportBundle() )->verify(
			array(
				'schema'   => AuditExportBundle::SCHEMA,
				'manifest' => $manifest,
				'events'   => $events,
			),
			$secret
		);
	}

	/**
	 * Build the chain proof file.
	 *
	 * @param string                     $tenant_id Tenant id.
	 * @param list<array<string, mixed>> $events    Exported events.
	 * @param array<string, mixed>       $manifest  Signed manifest.
	 * @return array<string, mixed>
	 */
	private static function chain_proof( $tenant_id, array $events, array $manifest ) {
		$count = count( $events );
		$first = $count > 0 ? $events[0] : array();
		$last  = $count > 0 ? $events[ $count - 1 ] : array();

		return array(
			'schema'             => self::PROOF_SCHEMA,
			'tenant_id'          => $tenant_id,
			'event_count'        => $count,
			'first_sequence'     => isset( $first['sequence'] ) ? (int) $first['sequence'] : null,
			'last_sequence'      => isset( $last['sequence'] ) ? (int) $last['sequence'] : null,
			'prev_hash_of_first' => isset( $first['prev_hash'] ) ? $first['prev_hash'] : null,
			'head_hash'          => isset( $last['entry_hash'] ) ? (string) $last['entry_hash'] : null,
			'manifest_hash'      => isset( $manifest['manifest_hash'] ) ? (string) $manifest['manifest_hash'] : null,
			'verified_at'        => gmdate( 'Y-m-d\TH:i:s\Z' ),
		);
	}

	/**
	 * Resolve the destination directory.
	 *
	 * @param string $directory Requested directory.
	 * @param string $tenant_id Tenant id.
	 * @return string
	 */
	private static function resolve_directory( $directory, $tenant_id ) {
		$directory = trim( (string) $directory );

		if ( '' !== $directory ) {
			return rtrim( $directory, '/\\' );
		}

		$uploads = wp_upload_dir();

		return trailingslashit( $uploads['basedir'] )
			. 'mcp-ai-audit/'
			. sanitize_file_name( $tenant_id ) . '-' . gmdate( 'Ymd-His' );
	}

	/**
	 * Build a direct filesystem helper.
	 *
	 * @return WP_Filesystem_Direct|WP_Error
	 */
	private static function filesystem() {
		if ( ! defined( 'FS_CHMOD_DIR' ) || ! defined( 'FS_CHMOD_FILE' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}

		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_filesystem',
				__( 'The WordPress filesystem API is not available.', 'mcp-ai-wpoos' )
			);
		}

		return new WP_Filesystem_Direct( true );
	}
}
