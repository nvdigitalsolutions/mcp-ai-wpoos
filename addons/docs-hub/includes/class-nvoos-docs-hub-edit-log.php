<?php
/**
 * NV oOS Docs Hub — Editor audit log.
 *
 * Keeps a small, bounded ring buffer of content edits (create, update,
 * rename, restore) in a non-autoloaded option so administrators can review
 * who changed which page and when. Only the WordPress user ID, action, slug,
 * optional metadata and a timestamp are stored — never page content.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bounded option-backed edit log.
 *
 * @since 0.12.0
 */
class NV_oOS_Docs_Hub_Edit_Log {

	/**
	 * Option key the log is stored in (autoload disabled).
	 *
	 * @var string
	 */
	const OPTION_KEY = 'nvoos_docs_hub_edit_log';

	/**
	 * Maximum number of entries kept (newest first).
	 *
	 * @var int
	 */
	const MAX_ENTRIES = 200;

	/**
	 * Allowed action names.
	 *
	 * @var string[]
	 */
	const ACTIONS = array( 'create', 'update', 'rename', 'restore', 'propose' );

	/**
	 * Record an edit action.
	 *
	 * @since 0.12.0
	 *
	 * @param string $action  One of self::ACTIONS.
	 * @param string $slug    Page slug.
	 * @param int    $user_id WordPress user ID that performed the action.
	 * @param array  $meta    Optional metadata (`new_slug`, `revision`, `message`).
	 * @return bool True when the entry was stored.
	 */
	public static function record( $action, $slug, $user_id = 0, $meta = array() ) {
		$action = (string) $action;
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return false;
		}

		$slug = preg_replace( '/[^a-z0-9_\-\/]+/', '', strtolower( (string) $slug ) );
		$slug = trim( substr( (string) $slug, 0, 200 ), '/' );

		$entry_meta = array();
		if ( is_array( $meta ) ) {
			if ( isset( $meta['new_slug'] ) ) {
				$entry_meta['new_slug'] = trim( substr( (string) preg_replace( '/[^a-z0-9_\-\/]+/', '', strtolower( (string) $meta['new_slug'] ) ), 0, 200 ), '/' );
			}
			if ( isset( $meta['revision'] ) ) {
				$entry_meta['revision'] = substr( (string) preg_replace( '/[^A-Za-z0-9\-]+/', '', (string) $meta['revision'] ), 0, 64 );
			}
			if ( isset( $meta['message'] ) && '' !== trim( (string) $meta['message'] ) ) {
				$entry_meta['message'] = trim( substr( sanitize_text_field( (string) $meta['message'] ), 0, 200 ) );
			}
			if ( isset( $meta['branch'] ) ) {
				$branch = strtolower( trim( (string) preg_replace( '/[^a-z0-9\-\/]+/', '', strtolower( (string) $meta['branch'] ) ) ) );
				if ( '' !== $branch ) {
					$entry_meta['branch'] = substr( $branch, 0, 120 );
				}
			}
			if ( isset( $meta['pr_url'] ) ) {
				$pr_url = esc_url_raw( (string) $meta['pr_url'], array( 'https', 'http' ) );
				if ( '' !== $pr_url ) {
					$entry_meta['pr_url'] = substr( $pr_url, 0, 300 );
				}
			}
		}

		$entry = array(
			'time'    => time(),
			'user_id' => max( 0, (int) $user_id ),
			'slug'    => $slug,
			'action'  => $action,
		);
		if ( ! empty( $entry_meta ) ) {
			$entry['meta'] = $entry_meta;
		}

		$entries = self::all();
		array_unshift( $entries, $entry );
		if ( count( $entries ) > self::MAX_ENTRIES ) {
			$entries = array_slice( $entries, 0, self::MAX_ENTRIES );
		}

		update_option( self::OPTION_KEY, $entries, false );
		return true;
	}

	/**
	 * All stored entries, newest first.
	 *
	 * @since 0.12.0
	 *
	 * @return array<int,array>
	 */
	public static function all() {
		$entries = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $entries ) ) {
			return array();
		}
		$out = array();
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$out[] = array(
				'time'    => isset( $entry['time'] ) ? (int) $entry['time'] : 0,
				'user_id' => isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0,
				'slug'    => isset( $entry['slug'] ) ? (string) $entry['slug'] : '',
				'action'  => isset( $entry['action'] ) ? (string) $entry['action'] : '',
				'meta'    => isset( $entry['meta'] ) && is_array( $entry['meta'] ) ? $entry['meta'] : array(),
			);
		}
		return $out;
	}

	/**
	 * Most recent entries.
	 *
	 * @since 0.12.0
	 *
	 * @param int $limit Maximum entries (1–200).
	 * @return array<int,array>
	 */
	public static function recent( $limit = 50 ) {
		$limit = max( 1, min( self::MAX_ENTRIES, (int) $limit ) );
		return array_slice( self::all(), 0, $limit );
	}

	/**
	 * Entries recorded by a given user (for the WordPress privacy exporter).
	 *
	 * @since 0.12.0
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array<int,array>
	 */
	public static function entries_for_user( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return array();
		}
		$out = array();
		foreach ( self::all() as $entry ) {
			if ( (int) $entry['user_id'] === $user_id ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * Anonymise entries recorded by a given user (for the privacy eraser).
	 *
	 * The audit row is kept (slug, action, timestamp) so the edit history
	 * stays intact, but the user ID link is removed. Returns the number of
	 * rows anonymised.
	 *
	 * @since 0.12.0
	 *
	 * @param int $user_id WordPress user ID.
	 * @return int Number of entries anonymised.
	 */
	public static function anonymise_user( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$entries = self::all();
		$changed = 0;
		foreach ( $entries as $index => $entry ) {
			if ( (int) $entry['user_id'] === $user_id ) {
				$entries[ $index ]['user_id'] = 0;
				++$changed;
			}
		}
		if ( $changed > 0 ) {
			update_option( self::OPTION_KEY, $entries, false );
		}
		return $changed;
	}

	/**
	 * Delete the whole edit log.
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	public static function clear() {
		delete_option( self::OPTION_KEY );
	}
}
