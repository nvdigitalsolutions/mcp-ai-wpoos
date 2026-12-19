<?php
/**
 * NV oOS Docs Hub — WordPress privacy integration.
 *
 * Registers suggested privacy policy content, a personal-data exporter for
 * feedback rows matched by email, and an eraser that anonymises those rows.
 * Analytics events never contain personal identifiers.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy policy, exporter and eraser.
 *
 * @since 0.8.0
 */
class NV_oOS_Docs_Hub_Privacy {

	/**
	 * Register privacy hooks.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'add_eraser' ) );
	}

	/**
	 * Register the suggested privacy policy content.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function register_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'nvoos-docs-hub', wp_kses_post( self::policy_content() ) );
	}

	/**
	 * Build the privacy policy text (plain HTML).
	 *
	 * @since 0.8.0
	 *
	 * @return string
	 */
	public static function policy_content() {
		$settings  = NV_oOS_Docs_Hub_Plugin::get_settings();
		$retention = isset( $settings['analytics_retention_days'] ) ? max( 1, min( 365, (int) $settings['analytics_retention_days'] ) ) : 90;

		$html  = '<h2>' . esc_html__( 'Documentation analytics and feedback', 'nvoos-docs-hub' ) . '</h2>';
		$html .= '<p>' . esc_html__( 'This site publishes documentation with NV oOS Docs Hub. Both analytics and feedback are opt-in features that are disabled by default.', 'nvoos-docs-hub' ) . '</p>';
		$html .= '<p>' . esc_html__( 'When documentation analytics are enabled, the plugin stores privacy-friendly event records: the page slug or search query, the event type (view, search, click or agent read), a coarse traffic class (human, agent, crawler or unknown), and a timestamp. No IP addresses, user-agent strings, cookies or persistent visitor identifiers are stored.', 'nvoos-docs-hub' ) . '</p>';
		$html .= '<p>' . sprintf(
			/* translators: %d: retention period in days. */
			esc_html__( 'Analytics events and daily counters are kept for %d days and then deleted automatically.', 'nvoos-docs-hub' ),
			(int) $retention
		) . '</p>';
		$html .= '<p>' . esc_html__( 'When feedback is enabled, visitors may submit a rating and an optional comment for a documentation page, section or code block. If the site owner enables the feedback email option, an optional email address may also be stored with the feedback so the team can follow up. Feedback is stored in the site’s own WordPress database and is removed only when an administrator deletes it or uninstalls the plugin.', 'nvoos-docs-hub' ) . '</p>';
		$html .= '<p>' . esc_html__( 'When the Docs Editor is enabled, the plugin keeps an edit audit log of documentation changes (create, update, rename and restore). Each entry stores the WordPress user ID of the editor, the affected page slug, the action, an optional change summary and a timestamp. The log keeps the most recent 200 entries and never stores page content. Edit-log entries can be exported or anonymised through the WordPress privacy tools.', 'nvoos-docs-hub' ) . '</p>';
		$html .= '<p>' . esc_html__( 'You can ask the site owner for a copy of your feedback data or its erasure using the WordPress privacy tools. Analytics records contain no personal identifiers, so there is nothing to export or erase there.', 'nvoos-docs-hub' ) . '</p>';
		return $html;
	}

	/**
	 * Register the personal-data exporter.
	 *
	 * @since 0.8.0
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function add_exporter( $exporters ) {
		$exporters['nvoos-docs-hub'] = array(
			'exporter_friendly_name' => __( 'NV oOS Docs Hub', 'nvoos-docs-hub' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal-data eraser.
	 *
	 * @since 0.8.0
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function add_eraser( $erasers ) {
		$erasers['nvoos-docs-hub'] = array(
			'eraser_friendly_name' => __( 'NV oOS Docs Hub', 'nvoos-docs-hub' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Export feedback rows matching an email address (200 per page).
	 *
	 * @since 0.8.0
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number (1-based).
	 * @return array{data:array,done:bool}
	 */
	public static function export_personal_data( $email_address, $page = 1 ) {
		global $wpdb;
		$email = sanitize_email( (string) $email_address );
		if ( '' === $email || ! is_email( $email ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$page     = max( 1, (int) $page );
		$per_page = 200;
		$offset   = ( $page - 1 ) * $per_page;
		$table    = NV_oOS_Docs_Hub_Feedback::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, slug, kind, rating, comment, page_url, created_at FROM {$table} WHERE contact_email = %s ORDER BY id ASC LIMIT %d OFFSET %d", $email, $per_page, $offset ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		$data = array();
		foreach ( $rows as $row ) {
			$data[] = array(
				'item_id'     => 'docs-hub-feedback-' . (int) $row['id'],
				'group_id'    => 'nvoos-docs-hub-feedback',
				'group_label' => __( 'Docs Hub feedback', 'nvoos-docs-hub' ),
				'item_name'   => sprintf( /* translators: %d: feedback row id */ __( 'Feedback #%d', 'nvoos-docs-hub' ), (int) $row['id'] ),
				'data'        => array(
					array(
						'name'  => __( 'Page slug', 'nvoos-docs-hub' ),
						'value' => (string) $row['slug'],
					),
					array(
						'name'  => __( 'Kind', 'nvoos-docs-hub' ),
						'value' => (string) $row['kind'],
					),
					array(
						'name'  => __( 'Rating', 'nvoos-docs-hub' ),
						'value' => (int) $row['rating'] > 0 ? 'up' : ( (int) $row['rating'] < 0 ? 'down' : 'none' ),
					),
					array(
						'name'  => __( 'Comment', 'nvoos-docs-hub' ),
						'value' => (string) ( $row['comment'] ?? '' ),
					),
					array(
						'name'  => __( 'Page URL', 'nvoos-docs-hub' ),
						'value' => (string) $row['page_url'],
					),
					array(
						'name'  => __( 'Submitted', 'nvoos-docs-hub' ),
						'value' => (string) $row['created_at'],
					),
				),
			);
		}

		// Docs Editor audit-log entries (0.12.0): matched through the
		// WordPress user account that owns the exported email address.
		if ( 1 === $page && class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			$user = get_user_by( 'email', $email );
			if ( $user instanceof WP_User ) {
				$labels = array(
					'create'  => __( 'Created', 'nvoos-docs-hub' ),
					'update'  => __( 'Updated', 'nvoos-docs-hub' ),
					'rename'  => __( 'Renamed', 'nvoos-docs-hub' ),
					'restore' => __( 'Restored', 'nvoos-docs-hub' ),
					'propose' => __( 'Proposed change', 'nvoos-docs-hub' ),
				);
				foreach ( NV_oOS_Docs_Hub_Edit_Log::entries_for_user( (int) $user->ID ) as $index => $entry ) {
					$fields = array(
						array(
							'name'  => __( 'Page slug', 'nvoos-docs-hub' ),
							'value' => (string) $entry['slug'],
						),
						array(
							'name'  => __( 'Action', 'nvoos-docs-hub' ),
							'value' => isset( $labels[ $entry['action'] ] ) ? $labels[ $entry['action'] ] : (string) $entry['action'],
						),
						array(
							'name'  => __( 'Note', 'nvoos-docs-hub' ),
							'value' => isset( $entry['meta']['message'] ) ? (string) $entry['meta']['message'] : '',
						),
						array(
							'name'  => __( 'Date', 'nvoos-docs-hub' ),
							'value' => $entry['time'] > 0 ? gmdate( 'c', (int) $entry['time'] ) : '',
						),
					);
					if ( isset( $entry['meta']['new_slug'] ) && '' !== (string) $entry['meta']['new_slug'] ) {
						$fields[] = array(
							'name'  => __( 'New slug', 'nvoos-docs-hub' ),
							'value' => (string) $entry['meta']['new_slug'],
						);
					}
					if ( isset( $entry['meta']['revision'] ) && '' !== (string) $entry['meta']['revision'] ) {
						$fields[] = array(
							'name'  => __( 'Revision', 'nvoos-docs-hub' ),
							'value' => (string) $entry['meta']['revision'],
						);
					}
					if ( isset( $entry['meta']['branch'] ) && '' !== (string) $entry['meta']['branch'] ) {
						$fields[] = array(
							'name'  => __( 'Branch', 'nvoos-docs-hub' ),
							'value' => (string) $entry['meta']['branch'],
						);
					}
					if ( isset( $entry['meta']['pr_url'] ) && '' !== (string) $entry['meta']['pr_url'] ) {
						$fields[] = array(
							'name'  => __( 'Pull request', 'nvoos-docs-hub' ),
							'value' => (string) $entry['meta']['pr_url'],
						);
					}
					$data[] = array(
						'item_id'     => 'docs-hub-edit-' . (int) $user->ID . '-' . (int) $entry['time'] . '-' . (int) $index,
						'group_id'    => 'nvoos-docs-hub-edits',
						'group_label' => __( 'Docs Hub edit history', 'nvoos-docs-hub' ),
						/* translators: %s: documentation page slug. */
						'item_name'   => sprintf( __( 'Edit on %s', 'nvoos-docs-hub' ), (string) $entry['slug'] ),
						'data'        => $fields,
					);
				}
			}
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < $per_page,
		);
	}

	/**
	 * Anonymise feedback rows matching an email address.
	 *
	 * The comment and email are cleared so the row can remain in aggregate
	 * counts; analytics events contain no personal identifiers at all.
	 *
	 * @since 0.8.0
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page number (unused; batches remove from the front).
	 * @return array{items_removed:int,items_retained:int,messages:string[],done:bool}
	 */
	public static function erase_personal_data( $email_address, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Required by WordPress eraser callback signature.
		global $wpdb;
		$email = sanitize_email( (string) $email_address );
		if ( '' === $email || ! is_email( $email ) ) {
			return array(
				'items_removed'  => 0,
				'items_retained' => 0,
				'messages'       => array( __( 'No Docs Hub feedback matched this email address.', 'nvoos-docs-hub' ) ),
				'done'           => true,
			);
		}
		$per_page = 200;
		$table    = NV_oOS_Docs_Hub_Feedback::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table.
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM {$table} WHERE contact_email = %s ORDER BY id ASC LIMIT %d", $email, $per_page ), ARRAY_A );
		$rows    = is_array( $rows ) ? $rows : array();
		$removed = 0;
		foreach ( $rows as $row ) {
			$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct update of the anonymised feedback row.
				$table,
				array(
					'comment'       => '',
					'contact_email' => null,
					'meta'          => null,
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			if ( false !== $updated ) {
				++$removed;
			}
		}

		$messages     = array();
		$erased_edits = 0;
		$user         = get_user_by( 'email', $email );
		if ( $user instanceof WP_User && class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			$erased_edits = (int) NV_oOS_Docs_Hub_Edit_Log::anonymise_user( (int) $user->ID );
			$removed     += $erased_edits;
		}

		if ( 0 === $removed ) {
			$messages[] = __( 'No Docs Hub feedback matched this email address. Analytics records contain no personal identifiers and nothing needs to be erased.', 'nvoos-docs-hub' );
		} else {
			$messages[] = __( 'Docs Hub feedback comments and email addresses were erased. Analytics records contain no personal identifiers.', 'nvoos-docs-hub' );
		}
		if ( $erased_edits > 0 ) {
			$messages[] = __( 'Docs Hub edit-log entries were anonymised: the user link was removed while the page slug, action and timestamp remain.', 'nvoos-docs-hub' );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => 0,
			'messages'       => $messages,
			'done'           => count( $rows ) < $per_page,
		);
	}
}
