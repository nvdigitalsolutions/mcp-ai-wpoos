<?php
/**
 * CRM typed-association registry (WordPress).
 *
 * Edges live in a dedicated table because the console reads both directions
 * (`related records` on a contact is an incoming-edge query). A meta list on
 * each record would make reverse lookups a full scan.
 *
 * The table is created once through dbDelta and versioned in an option; the
 * registry never runs DDL per request.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The contract only exists in the complete build (lib/core, PHP 8.2+). On a
// base+pro install, declare nothing so the CRM loader can require this file
// without fataling the whole plugin.
if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\AssociationRegistryInterface' ) ) {
	return;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- AssociationType is a shared MIT value object with camelCase properties.

/**
 * Association registry.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_Association_Registry implements \Nvoos\Core\Domain\Contract\AssociationRegistryInterface {

	/**
	 * Schema version option.
	 *
	 * @var string
	 */
	const DB_OPTION = 'wp_mcp_ai_crm_associations_db';

	/**
	 * Schema version.
	 *
	 * @var string
	 */
	const DB_VERSION = '1';

	/**
	 * Whether the shared classes are loadable.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( '\\Nvoos\\Core\\Domain\\Crm\\AssociationType' )
			&& class_exists( '\\Nvoos\\Core\\Domain\\Contract\\AssociationRegistryInterface' );
	}

	/**
	 * The edge table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'mcp_ai_crm_associations';
	}

	/**
	 * Install or upgrade the table once.
	 *
	 * @return void
	 */
	public static function install() {
		if ( self::DB_VERSION === get_option( self::DB_OPTION ) ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- DDL cannot be prepared; the name is internal.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			from_type varchar(32) NOT NULL,
			from_id bigint(20) unsigned NOT NULL,
			to_type varchar(32) NOT NULL,
			to_id bigint(20) unsigned NOT NULL,
			relation varchar(64) NOT NULL,
			meta longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY edge (from_type,from_id,to_type,to_id,relation),
			KEY source (from_type,from_id,relation),
			KEY target (to_type,to_id,relation)
		) {$charset};";

		dbDelta( $sql );
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * The registered types.
	 *
	 * @return array
	 */
	public function types(): array {
		return \Nvoos\Core\Domain\Crm\AssociationType::defaults();
	}

	/**
	 * Find a type by its triple.
	 *
	 * @param string $from_type Source type.
	 * @param string $to_type   Target type.
	 * @param string $relation  Relation slug.
	 * @return \Nvoos\Core\Domain\Crm\AssociationType|null
	 */
	public function findType( string $from_type, string $to_type, string $relation ): ?\Nvoos\Core\Domain\Crm\AssociationType {
		foreach ( $this->types() as $type ) {
			if ( $type->fromType === $from_type && $type->toType === $to_type && $type->relation === $relation ) {
				return $type;
			}
		}

		return null;
	}

	/**
	 * Create or return the edge.
	 *
	 * @param \Nvoos\Core\Domain\Crm\AssociationType $type    Type.
	 * @param int                                    $from_id Source id.
	 * @param int                                    $to_id   Target id.
	 * @param array                                  $meta    Metadata.
	 * @return array
	 */
	public function link( \Nvoos\Core\Domain\Crm\AssociationType $type, int $from_id, int $to_id, array $meta = array() ): array {
		$existing = $this->findEdge( $type->fromType, $from_id, $type->toType, $to_id, $type->relation );

		if ( null !== $existing ) {
			return $existing;
		}

		global $wpdb;

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Association edge write to a custom table.
			self::table(),
			array(
				'from_type'  => $type->fromType,
				'from_id'    => $from_id,
				'to_type'    => $type->toType,
				'to_id'      => $to_id,
				'relation'   => $type->relation,
				'meta'       => wp_json_encode( array() === $meta ? new \stdClass() : $meta ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%d', '%s', '%d', '%s', '%s', '%s' )
		);

		// A concurrent insert hits the unique key; read the winner back.
		if ( false === $inserted ) {
			return $this->findEdge( $type->fromType, $from_id, $type->toType, $to_id, $type->relation ) ?? array();
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record(
				'association_linked',
				$type->fromType,
				$from_id,
				array(
					'to_type'  => $type->toType,
					'to_id'    => $to_id,
					'relation' => $type->relation,
				)
			);
		}

		return $this->findEdge( $type->fromType, $from_id, $type->toType, $to_id, $type->relation ) ?? array();
	}

	/**
	 * Remove one edge.
	 *
	 * @param \Nvoos\Core\Domain\Crm\AssociationType $type    Type.
	 * @param int                                    $from_id Source id.
	 * @param int                                    $to_id   Target id.
	 * @return bool
	 */
	public function unlink( \Nvoos\Core\Domain\Crm\AssociationType $type, int $from_id, int $to_id ): bool {
		global $wpdb;

		$deleted = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Edge delete; the tool is the cache boundary.
			self::table(),
			array(
				'from_type' => $type->fromType,
				'from_id'   => $from_id,
				'to_type'   => $type->toType,
				'to_id'     => $to_id,
				'relation'  => $type->relation,
			),
			array( '%s', '%d', '%s', '%d', '%s' )
		);

		if ( $deleted > 0 && class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record(
				'association_unlinked',
				$type->fromType,
				$from_id,
				array(
					'to_type'  => $type->toType,
					'to_id'    => $to_id,
					'relation' => $type->relation,
				)
			);
		}

		return $deleted > 0;
	}

	/**
	 * Outgoing edges.
	 *
	 * @param string      $type     Record type.
	 * @param int         $id       Record id.
	 * @param string|null $relation Optional relation filter.
	 * @return array
	 */
	public function edges( string $type, int $id, ?string $relation = null ): array {
		return $this->query( 'from_type', 'from_id', $type, $id, $relation );
	}

	/**
	 * Incoming edges.
	 *
	 * @param string      $type     Record type.
	 * @param int         $id       Record id.
	 * @param string|null $relation Optional relation filter.
	 * @return array
	 */
	public function incoming( string $type, int $id, ?string $relation = null ): array {
		return $this->query( 'to_type', 'to_id', $type, $id, $relation );
	}

	/**
	 * One edge, or null.
	 *
	 * @param string $from_type Source type.
	 * @param int    $from_id   Source id.
	 * @param string $to_type   Target type.
	 * @param int    $to_id     Target id.
	 * @param string $relation  Relation.
	 * @return array|null
	 */
	public function findEdge( string $from_type, int $from_id, string $to_type, int $to_id, string $relation ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Edge lookup; freshness matters after link/unlink.
			$wpdb->prepare(
				'SELECT * FROM %i WHERE from_type = %s AND from_id = %d AND to_type = %s AND to_id = %d AND relation = %s LIMIT 1',
				self::table(),
				$from_type,
				$from_id,
				$to_type,
				$to_id,
				$relation
			),
			ARRAY_A
		);

		return is_array( $row ) ? $this->row( $row ) : null;
	}

	/**
	 * Shared edge query.
	 *
	 * @param string      $type_column from_type|to_type.
	 * @param string      $id_column   from_id|to_id.
	 * @param string      $type        Record type.
	 * @param int         $id          Record id.
	 * @param string|null $relation    Relation filter.
	 * @return array
	 */
	private function query( string $type_column, string $id_column, string $type, int $id, ?string $relation ): array {
		global $wpdb;

		$sql    = 'SELECT * FROM %i WHERE ' . $type_column . ' = %s AND ' . $id_column . ' = %d';
		$params = array( self::table(), $type, $id );

		if ( null !== $relation && '' !== $relation ) {
			$sql     .= ' AND relation = %s';
			$params[] = $relation;
		}

		$sql .= ' ORDER BY id DESC';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the shape is fixed by two internal column names and freshness matters after link/unlink.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return is_array( $rows ) ? array_map( array( $this, 'row' ), $rows ) : array();
	}

	/**
	 * Normalise a row.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	private function row( array $row ): array {
		$meta = json_decode( (string) ( $row['meta'] ?? '' ), true );

		return array(
			'id'         => (int) ( $row['id'] ?? 0 ),
			'from_type'  => (string) ( $row['from_type'] ?? '' ),
			'from_id'    => (int) ( $row['from_id'] ?? 0 ),
			'to_type'    => (string) ( $row['to_type'] ?? '' ),
			'to_id'      => (int) ( $row['to_id'] ?? 0 ),
			'relation'   => (string) ( $row['relation'] ?? '' ),
			'meta'       => is_array( $meta ) ? $meta : array(),
			'created_at' => (string) ( $row['created_at'] ?? '' ),
		);
	}
}

// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
