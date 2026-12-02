<?php

/**
 * WordPress adapter: large model-payload storage.
 *
 * The CPT keeps small artifacts inline in `post_content`. Artifacts between
 * 256 KB and 8 MB spill to a dedicated table so the post row stays small;
 * anything above 8 MB is rejected with the `ml_model_too_large` code.
 *
 * The table is created with dbDelta on first use and versioned through an
 * option so upgrades are deterministic.
 *
 * @package Nvoos\WordPress
 * @since   3.1.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Nvoos\WordPress\Adapter;

use Nvoos\Core\Domain\Ml\Exception\ModelSchemaException;

class MlPayloadStore
{
	public const TABLE_SUFFIX = 'wp_mcp_ai_ml_payloads';

	public const SCHEMA_OPTION = 'wp_mcp_ai_ml_payload_schema';

	public const SCHEMA_VERSION = '1';

	/** Largest payload that stays inside the post row. */
	public const MAX_INLINE_BYTES = 262144;

	/** Hard ceiling for a spilled payload. */
	public const MAX_PAYLOAD_BYTES = 8388608;

	public const ERROR_TOO_LARGE = 'ml_model_too_large';

	/**
	 * Create the table when the stored schema version is stale.
	 */
	public function maybeInstall(): void
	{
		if (self::SCHEMA_VERSION === (string) \get_option(self::SCHEMA_OPTION, '')) {
			return;
		}

		$this->install();
	}

	/**
	 * Create or upgrade the payload table.
	 */
	public function install(): void
	{
		global $wpdb;

		if (! $wpdb instanceof \wpdb) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = $this->tableName();
		$collate = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			model_id bigint(20) unsigned NOT NULL,
			payload longtext NOT NULL,
			payload_bytes int(10) unsigned NOT NULL,
			checksum char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY model_id (model_id)
		) {$collate};";

		\dbDelta($sql);
		\update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
	}

	public function tableName(): string
	{
		global $wpdb;

		$prefix = $wpdb instanceof \wpdb ? $wpdb->prefix : 'wp_';

		return $prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Persist a payload for a model post.
	 *
	 * @throws ModelSchemaException When the payload exceeds the hard ceiling.
	 */
	public function save(int $model_id, string $payload): void
	{
		$bytes = strlen($payload);
		if ($bytes > self::MAX_PAYLOAD_BYTES) {
			throw new ModelSchemaException(
				self::ERROR_TOO_LARGE . ': model payload exceeds the 8 MB ceiling.'
			);
		}

		$this->maybeInstall();

		global $wpdb;
		if (! $wpdb instanceof \wpdb) {
			throw new ModelSchemaException('The WordPress database is not available for payload storage.');
		}

		$table = $this->tableName();
		$wpdb->replace(
			$table,
			array(
				'model_id'      => $model_id,
				'payload'       => $payload,
				'payload_bytes' => $bytes,
				'checksum'      => hash('sha256', $payload),
				'created_at'    => \gmdate('Y-m-d H:i:s'),
			),
			array('%d', '%s', '%d', '%s', '%s')
		);
	}

	/**
	 * Load a spilled payload and verify its checksum.
	 *
	 * @throws ModelSchemaException When the row is missing or has been tampered with.
	 */
	public function load(int $model_id): string
	{
		global $wpdb;
		if (! $wpdb instanceof \wpdb) {
			throw new ModelSchemaException('The WordPress database is not available for payload storage.');
		}

		$table = $this->tableName();
		$row   = $wpdb->get_row(
			$wpdb->prepare("SELECT payload, checksum FROM {$table} WHERE model_id = %d", $model_id),
			ARRAY_A
		);

		if (! is_array($row) || ! isset($row['payload'])) {
			throw new ModelSchemaException('Spilled model payload is missing.');
		}

		$payload = (string) $row['payload'];
		if (! hash_equals((string) $row['checksum'], hash('sha256', $payload))) {
			throw new ModelSchemaException('Spilled model payload failed its checksum.');
		}

		return $payload;
	}

	public function delete(int $model_id): void
	{
		global $wpdb;
		if (! $wpdb instanceof \wpdb) {
			return;
		}

		$table = $this->tableName();
		$wpdb->delete($table, array('model_id' => $model_id), array('%d'));
	}

	public function exists(int $model_id): bool
	{
		global $wpdb;
		if (! $wpdb instanceof \wpdb) {
			return false;
		}

		$table = $this->tableName();

		return null !== $wpdb->get_var(
			$wpdb->prepare("SELECT id FROM {$table} WHERE model_id = %d", $model_id)
		);
	}
}
