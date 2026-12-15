<?php
/**
 * Workspace snapshot tests (Proposal 194, P2-A).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * The WordPress store and the two tool wrappers.
 */
class Test_CRM_Workspace_Snapshot extends WP_UnitTestCase {

	/**
	 * User allowed to export and import.
	 *
	 * @var int
	 */
	private $admin;

	/**
	 * User without the required capability.
	 *
	 * @var int
	 */
	private $subscriber;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/snapshot/class-wp-mcp-ai-crm-workspace-snapshot-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/snapshot/class-wp-mcp-ai-tool-export-workspace-snapshot.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/snapshot/class-wp-mcp-ai-tool-import-workspace-snapshot.php';

		if ( ! class_exists( '\Nvoos\Core\Domain\Crm\WorkspaceSnapshot' ) ) {
			$this->markTestSkipped( 'lib/core is not autoloaded in this environment.' );
		}

		if ( ! class_exists( '\Nvoos\WordPress\Adapter\ErrorFactory' ) ) {
			$this->markTestSkipped( 'The WordPress error factory adapter is not loaded.' );
		}

		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => true ), false );
		delete_option( WP_MCP_AI_CRM_Workspace_Snapshot_Store::OPTION );

		$this->admin      = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Workspace_Snapshot_Store::OPTION );
		delete_option( 'wp_mcp_ai_settings' );
		parent::tearDown();
	}

	/**
	 * A bundle with one tag record.
	 *
	 * @param string $updated_at Record timestamp.
	 * @return array
	 */
	private function bundle( $updated_at = '2020-01-01 00:00:00' ) {
		$snapshot = \Nvoos\Core\Domain\Crm\WorkspaceSnapshot::export(
			array(
				'tags' => array(
					array(
						'id'         => 'vip',
						'slug'       => 'vip',
						'label'      => 'VIP',
						'updated_at' => $updated_at,
					),
				),
			)
		);

		return $snapshot->toArray();
	}

	/**
	 * The store round-trips sections and keeps unknown sections separately.
	 */
	public function test_store_round_trips_and_preserves_unknown() {
		$store = new WP_MCP_AI_CRM_Workspace_Snapshot_Store();

		$this->assertSame( array(), $store->sections( 'Estate A' ) );

		$sections = array( 'tags' => array( 'vip' => array( 'slug' => 'vip' ) ) );

		$store->persist( 'Estate A', $sections, array( 'future' => array( 'x' => 1 ) ) );

		// The id is normalised to a stable key.
		$this->assertSame( $sections, $store->sections( 'estate-a' ) );
		$this->assertSame( $sections, $store->sections( 'ESTATE A' ) );

		$all = WP_MCP_AI_CRM_Workspace_Snapshot_Store::all();

		$this->assertArrayHasKey( 'estate-a', $all['workspaces'] );
		$this->assertSame( array( 'future' => array( 'x' => 1 ) ), $all['workspaces']['estate-a']['unknown'] );
	}

	/**
	 * A second persist replaces the section map rather than merging it.
	 */
	public function test_persist_replaces_the_map() {
		$store = new WP_MCP_AI_CRM_Workspace_Snapshot_Store();

		$store->persist( 'estate-a', array( 'tags' => array( 'vip' => array() ) ), array() );
		$store->persist( 'estate-a', array( 'tags' => array( 'priority' => array() ) ), array() );

		$this->assertSame( array( 'tags' => array( 'priority' => array() ) ), $store->sections( 'estate-a' ) );
	}

	/**
	 * A corrupt option reads as an empty store, never a fatal.
	 */
	public function test_a_corrupt_option_reads_as_empty() {
		update_option( WP_MCP_AI_CRM_Workspace_Snapshot_Store::OPTION, 'nonsense', false );

		$store = new WP_MCP_AI_CRM_Workspace_Snapshot_Store();

		$this->assertSame( array(), $store->sections( 'estate-a' ) );
	}

	/**
	 * An empty workspace id cannot be persisted under a key.
	 */
	public function test_an_empty_workspace_id_is_refused() {
		$store = new WP_MCP_AI_CRM_Workspace_Snapshot_Store();

		$this->expectException( InvalidArgumentException::class );

		$store->persist( '   ', array(), array() );
	}

	/**
	 * Export keeps only allowlisted sections and redacts secrets.
	 */
	public function test_export_filters_sections_and_redacts_secrets() {
		$tool = new WP_MCP_AI_Tool_Export_Workspace_Snapshot();

		$result = $tool->execute(
			array(
				'workspace_id' => 'estate-a',
				'sections'     => array(
					'settings'    => array(
						'from_name' => 'Sales',
						'smtp'      => array( 'password' => 'hunter2' ),
					),
					'credentials' => array( array( 'login' => 'x' ) ),
				),
			),
			array( 'user_id' => $this->admin )
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'estate-a', $result['data']['workspace_id'] );
		$this->assertSame( array( 'settings' ), array_keys( $result['data']['sections'] ) );
		$this->assertSame( '[redacted]', $result['data']['sections']['settings']['smtp']['password'] );
		$this->assertSame( 'Sales', $result['data']['sections']['settings']['from_name'] );
	}

	/**
	 * A user without edit_posts is refused before the tool runs.
	 */
	public function test_export_refuses_a_user_without_the_capability() {
		$tool = new WP_MCP_AI_Tool_Export_Workspace_Snapshot();

		$result = $tool->execute(
			array(
				'workspace_id' => 'estate-a',
				'sections'     => array(),
			),
			array( 'user_id' => $this->subscriber )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'forbidden', $result->get_error_code() );
	}

	/**
	 * Import previews by default and writes only when asked.
	 */
	public function test_import_defaults_to_dry_run_and_persists_on_apply() {
		$tool = new WP_MCP_AI_Tool_Import_Workspace_Snapshot();

		$preview = $tool->execute(
			array(
				'workspace_id' => 'estate-a',
				'bundle'       => $this->bundle(),
			),
			array( 'user_id' => $this->admin )
		);

		$this->assertIsArray( $preview );
		$this->assertTrue( $preview['success'] );
		$this->assertFalse( $preview['data']['writes'] );
		$this->assertSame( 1, $preview['data']['counts']['create'] );
		$this->assertFalse( get_option( WP_MCP_AI_CRM_Workspace_Snapshot_Store::OPTION, false ) );

		$applied = $tool->execute(
			array(
				'workspace_id' => 'estate-a',
				'bundle'       => $this->bundle(),
				'dry_run'      => false,
			),
			array( 'user_id' => $this->admin )
		);

		$this->assertIsArray( $applied );
		$this->assertTrue( $applied['success'] );
		$this->assertTrue( $applied['data']['writes'] );

		$store = new WP_MCP_AI_CRM_Workspace_Snapshot_Store();

		$this->assertArrayHasKey( 'vip', $store->sections( 'estate-a' )['tags'] );
	}

	/**
	 * Merge keeps a newer local record and reports the conflict.
	 */
	public function test_merge_keeps_a_newer_local_record() {
		$store = new WP_MCP_AI_CRM_Workspace_Snapshot_Store();

		$store->persist(
			'estate-a',
			array(
				'tags' => array(
					'vip' => array(
						'id'         => 'vip',
						'slug'       => 'vip',
						'label'      => 'Local VIP',
						'updated_at' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
					),
				),
			),
			array()
		);

		$tool = new WP_MCP_AI_Tool_Import_Workspace_Snapshot();

		$result = $tool->execute(
			array(
				'workspace_id' => 'estate-a',
				'bundle'       => $this->bundle( '2020-01-01 00:00:00' ),
				'policy'       => 'merge',
				'dry_run'      => false,
			),
			array( 'user_id' => $this->admin )
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertContains( 'tags.vip', $result['data']['conflicts'] );
		$this->assertSame( 'Local VIP', $store->sections( 'estate-a' )['tags']['vip']['label'] );
	}

	/**
	 * A bundle of another kind is a typed validation error.
	 */
	public function test_an_unknown_bundle_kind_is_refused() {
		$tool = new WP_MCP_AI_Tool_Import_Workspace_Snapshot();

		$result = $tool->execute(
			array(
				'workspace_id' => 'estate-a',
				'bundle'       => array(
					'kind'           => 'other',
					'schema_version' => 1,
					'sections'       => array(),
				),
			),
			array( 'user_id' => $this->admin )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'validation_failed', $result->get_error_code() );
		$this->assertArrayHasKey( 'bundle', $result->get_error_data()['errors'] );
	}
}
