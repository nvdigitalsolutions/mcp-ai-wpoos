<?php
/**
 * Tests for the WordPress privacy integration (policy content, exporter, eraser).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

/**
 * Tests for the WordPress privacy integration (policy content, exporter, eraser).
 */
class Test_Docs_Hub_Privacy extends WP_UnitTestCase {

	/**
	 * Whether rewrite rules were suspended during the test.
	 *
	 * @var bool
	 */
	private $rewrite_suspended = false;

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.8.0' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_PATH' ) ) {
			define( 'NVOOS_DOCS_HUB_PATH', dirname( __DIR__ ) . '/' );
		}
		$base = NVOOS_DOCS_HUB_PATH;
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-events-installer.php',
			'includes/class-nvoos-docs-hub-events.php',
			'includes/class-nvoos-docs-hub-edit-log.php',
			'includes/class-nvoos-docs-hub-privacy.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'route_base'               => 'docs',
					'analytics_enabled'        => false,
					'analytics_retention_days' => 45,
				)
			)
		);

		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::install();
		$this->clean_tables();
		$this->resume_query_rewrite();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_filter( 'wp_privacy_personal_data_exporters', array( 'NV_oOS_Docs_Hub_Privacy', 'add_exporter' ) );
		remove_filter( 'wp_privacy_personal_data_erasers', array( 'NV_oOS_Docs_Hub_Privacy', 'add_eraser' ) );
		remove_action( 'admin_init', array( 'NV_oOS_Docs_Hub_Privacy', 'register_policy_content' ) );
		$this->suspend_query_rewrite();
		$this->clean_tables();
		$this->resume_query_rewrite();
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		parent::tearDown();
	}

	/**
	 * Suspend query rewrite.
	 */
	private function suspend_query_rewrite() {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->rewrite_suspended = true;
	}

	/**
	 * Resume query rewrite.
	 */
	private function resume_query_rewrite() {
		if ( ! $this->rewrite_suspended ) {
			return;
		}
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->rewrite_suspended = false;
	}

	/**
	 * Clean tables.
	 */
	private function clean_tables() {
		global $wpdb;
		foreach ( NV_oOS_Docs_Hub_Events_Installer::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$table}" );
		}
	}

	/**
	 * Test that policy content explains data practices and retention.
	 */
	public function test_policy_content_explains_data_practices_and_retention() {
		$html = NV_oOS_Docs_Hub_Privacy::policy_content();

		$this->assertStringContainsString( 'disabled by default', $html );
		$this->assertStringContainsString( 'No IP addresses', $html );
		$this->assertStringContainsString( 'user-agent strings', $html );
		$this->assertStringContainsString( 'cookies', $html );
		$this->assertStringContainsString( '45 days', $html );
		$this->assertStringContainsString( 'feedback', $html );
		$this->assertStringContainsString( 'WordPress privacy tools', $html );
		$this->assertStringContainsString( 'no personal identifiers', $html );
	}

	/**
	 * Test that init registers privacy hooks.
	 */
	public function test_init_registers_privacy_hooks() {
		NV_oOS_Docs_Hub_Privacy::init();

		$this->assertNotFalse( has_action( 'admin_init', array( 'NV_oOS_Docs_Hub_Privacy', 'register_policy_content' ) ) );
		$this->assertNotFalse( has_filter( 'wp_privacy_personal_data_exporters', array( 'NV_oOS_Docs_Hub_Privacy', 'add_exporter' ) ) );
		$this->assertNotFalse( has_filter( 'wp_privacy_personal_data_erasers', array( 'NV_oOS_Docs_Hub_Privacy', 'add_eraser' ) ) );

		$exporters = NV_oOS_Docs_Hub_Privacy::add_exporter( array() );
		$this->assertArrayHasKey( 'nvoos-docs-hub', $exporters );
		$this->assertSame( array( 'NV_oOS_Docs_Hub_Privacy', 'export_personal_data' ), $exporters['nvoos-docs-hub']['callback'] );

		$erasers = NV_oOS_Docs_Hub_Privacy::add_eraser( array() );
		$this->assertArrayHasKey( 'nvoos-docs-hub', $erasers );
		$this->assertSame( array( 'NV_oOS_Docs_Hub_Privacy', 'erase_personal_data' ), $erasers['nvoos-docs-hub']['callback'] );
	}

	/**
	 * Test that exporter returns feedback rows for matching email.
	 */
	public function test_exporter_returns_feedback_rows_for_matching_email() {
		$id_one = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'          => 'home',
				'kind'          => 'page',
				'rating'        => 1,
				'comment'       => 'Helpful page',
				'page_url'      => 'https://example.org/docs/home',
				'contact_email' => 'alice@example.com',
			)
		);
		$id_two = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'          => 'guide',
				'kind'          => 'section',
				'rating'        => -1,
				'comment'       => 'Outdated step',
				'contact_email' => 'alice@example.com',
			)
		);
		NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'          => 'guide',
				'kind'          => 'page',
				'rating'        => 1,
				'comment'       => 'Bob feedback',
				'contact_email' => 'bob@example.com',
			)
		);

		$export = NV_oOS_Docs_Hub_Privacy::export_personal_data( 'alice@example.com', 1 );
		$this->assertTrue( $export['done'] );
		$this->assertCount( 2, $export['data'] );

		$first = $export['data'][0];
		$this->assertSame( 'docs-hub-feedback-' . $id_one, $first['item_id'] );
		$this->assertSame( 'nvoos-docs-hub-feedback', $first['group_id'] );
		$this->assertSame( 'Docs Hub feedback', $first['group_label'] );

		$values = array();
		foreach ( $first['data'] as $field ) {
			$values[ $field['name'] ] = $field['value'];
		}
		$this->assertSame( 'home', $values['Page slug'] );
		$this->assertSame( 'page', $values['Kind'] );
		$this->assertSame( 'up', $values['Rating'] );
		$this->assertSame( 'Helpful page', $values['Comment'] );
		$this->assertSame( 'https://example.org/docs/home', $values['Page URL'] );

		$this->assertSame( 'docs-hub-feedback-' . $id_two, $export['data'][1]['item_id'] );

		$none = NV_oOS_Docs_Hub_Privacy::export_personal_data( 'nobody@example.com', 1 );
		$this->assertSame( array(), $none['data'] );
		$this->assertTrue( $none['done'] );

		$invalid = NV_oOS_Docs_Hub_Privacy::export_personal_data( 'not-an-email', 1 );
		$this->assertSame( array(), $invalid['data'] );
		$this->assertTrue( $invalid['done'] );
	}

	/**
	 * Test that eraser anonymises matching feedback only.
	 */
	public function test_eraser_anonymises_matching_feedback_only() {
		global $wpdb;

		$alice_one = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'          => 'home',
				'kind'          => 'page',
				'rating'        => 1,
				'comment'       => 'Alice comment one',
				'contact_email' => 'alice@example.com',
				'meta'          => array( 'reason' => 'other' ),
			)
		);
		$alice_two = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'          => 'guide',
				'kind'          => 'page',
				'rating'        => -1,
				'comment'       => 'Alice comment two',
				'contact_email' => 'alice@example.com',
			)
		);
		$bob       = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'          => 'guide',
				'kind'          => 'page',
				'rating'        => 1,
				'comment'       => 'Bob comment',
				'contact_email' => 'bob@example.com',
			)
		);

		$erased = NV_oOS_Docs_Hub_Privacy::erase_personal_data( 'alice@example.com', 1 );
		$this->assertSame( 2, $erased['items_removed'] );
		$this->assertSame( 0, $erased['items_retained'] );
		$this->assertTrue( $erased['done'] );
		$this->assertStringContainsString( 'no personal identifiers', implode( ' ', $erased['messages'] ) );

		$row_one = NV_oOS_Docs_Hub_Feedback::get( $alice_one );
		$this->assertSame( '', $row_one['comment'] );
		$this->assertNull( $row_one['contact_email'] );
		$this->assertNull( $row_one['meta'] );

		$row_two = NV_oOS_Docs_Hub_Feedback::get( $alice_two );
		$this->assertSame( '', $row_two['comment'] );
		$this->assertNull( $row_two['contact_email'] );

		$row_bob = NV_oOS_Docs_Hub_Feedback::get( $bob );
		$this->assertSame( 'Bob comment', $row_bob['comment'] );
		$this->assertSame( 'bob@example.com', $row_bob['contact_email'] );

		// Second pass has nothing left to erase but still explains analytics.
		$again = NV_oOS_Docs_Hub_Privacy::erase_personal_data( 'alice@example.com', 1 );
		$this->assertSame( 0, $again['items_removed'] );
		$this->assertTrue( $again['done'] );
		$this->assertStringContainsString( 'no personal identifiers', implode( ' ', $again['messages'] ) );

		$none = NV_oOS_Docs_Hub_Privacy::erase_personal_data( 'nobody@example.com', 1 );
		$this->assertSame( 0, $none['items_removed'] );
		$this->assertTrue( $none['done'] );

		// Sanity: total rows remain intact (anonymised, not deleted).
		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->assertSame( 3, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );
	}

	/**
	 * Test that edit log export and erasure for matching user.
	 */
	public function test_edit_log_export_and_erasure_for_matching_user() {
		$user_id = self::factory()->user->create(
			array(
				'role'       => 'editor',
				'user_email' => 'editor@example.com',
			)
		);
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		NV_oOS_Docs_Hub_Edit_Log::record( 'update', 'guides/setup', $user_id, array( 'message' => 'Fix step' ) );
		NV_oOS_Docs_Hub_Edit_Log::record( 'rename', 'guides/old', $user_id, array( 'new_slug' => 'guides/new' ) );
		NV_oOS_Docs_Hub_Edit_Log::record( 'update', 'guides/other', 0, array( 'message' => 'Anonymous' ) );

		$policy = NV_oOS_Docs_Hub_Privacy::policy_content();
		$this->assertStringContainsString( 'edit audit log', $policy );

		$export     = NV_oOS_Docs_Hub_Privacy::export_personal_data( 'editor@example.com', 1 );
		$edit_items = array_values(
			array_filter(
				$export['data'],
				static function ( $item ) {
					return isset( $item['group_id'] ) && 'nvoos-docs-hub-edits' === $item['group_id'];
				}
			)
		);
		$this->assertCount( 2, $edit_items );
		$this->assertSame( 'docs-hub-edit-' . $user_id . '-', substr( $edit_items[0]['item_id'], 0, strlen( 'docs-hub-edit-' . $user_id . '-' ) ) );
		$fields = array();
		foreach ( $edit_items[0]['data'] as $field ) {
			$fields[ $field['name'] ] = $field['value'];
		}
		$this->assertSame( 'guides/old', $fields['Page slug'] );
		$this->assertSame( 'Renamed', $fields['Action'] );
		$this->assertSame( 'guides/new', $fields['New slug'] );

		$erased = NV_oOS_Docs_Hub_Privacy::erase_personal_data( 'editor@example.com', 1 );
		$this->assertSame( 2, $erased['items_removed'] );
		$this->assertTrue( $erased['done'] );
		$this->assertStringContainsString( 'edit-log entries were anonymised', implode( ' ', $erased['messages'] ) );

		$entries = NV_oOS_Docs_Hub_Edit_Log::all();
		$this->assertCount( 3, $entries );
		$this->assertSame( 0, (int) $entries[0]['user_id'] );
		$this->assertSame( 0, (int) $entries[2]['user_id'] );
		$this->assertSame( 'guides/setup', $entries[2]['slug'] );
		$this->assertSame( 0, count( NV_oOS_Docs_Hub_Edit_Log::entries_for_user( $user_id ) ) );

		$again = NV_oOS_Docs_Hub_Privacy::erase_personal_data( 'editor@example.com', 1 );
		$this->assertSame( 0, $again['items_removed'] );
		$this->assertTrue( $again['done'] );
	}

	/**
	 * Test that edit log export includes propose fields.
	 */
	public function test_edit_log_export_includes_propose_fields() {
		$user_id = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_email' => 'proposer@example.com',
			)
		);
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		NV_oOS_Docs_Hub_Edit_Log::record(
			'propose',
			'remote-guide',
			$user_id,
			array(
				'message' => 'Improve intro',
				'branch'  => 'nvoos-docs-remote-guide-20261218',
				'pr_url'  => 'https://github.com/acme/widgets/pull/7',
			)
		);

		$export     = NV_oOS_Docs_Hub_Privacy::export_personal_data( 'proposer@example.com', 1 );
		$edit_items = array_values(
			array_filter(
				$export['data'],
				static function ( $item ) {
					return isset( $item['group_id'] ) && 'nvoos-docs-hub-edits' === $item['group_id'];
				}
			)
		);
		$this->assertCount( 1, $edit_items );
		$fields = array();
		foreach ( $edit_items[0]['data'] as $field ) {
			$fields[ $field['name'] ] = $field['value'];
		}
		$this->assertSame( 'Proposed change', $fields['Action'] );
		$this->assertSame( 'nvoos-docs-remote-guide-20261218', $fields['Branch'] );
		$this->assertSame( 'https://github.com/acme/widgets/pull/7', $fields['Pull request'] );
	}
}
