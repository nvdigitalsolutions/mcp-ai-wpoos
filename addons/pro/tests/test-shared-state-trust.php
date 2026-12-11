<?php
/**
 * Shared-state trust tests (Proposal 198 WS5).
 *
 * Covers the Pro stores (trust labels and quarantine records), the adapters that
 * label memory captures and mesh peers, and the registry + guard working over
 * the real Pro store. The core runtime behaviour is pinned in
 * `lib/core/tests/Unit/Application/{Security,Tool}`.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   security
 * @group   ml
 */

use Nvoos\Core\Application\Security\QuarantineRegistry;
use Nvoos\Core\Domain\ValueObject\ContentTrust;
use Nvoos\Core\Domain\ValueObject\QuarantineRecord;

/**
 * Pro shared-state trust tests.
 */
class WP_MCP_AI_Pro_Shared_State_Trust_Test extends WP_UnitTestCase {

	/**
	 * Load the Pro trust surfaces.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$base = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH
			: dirname( __DIR__ ) . '/';

		$files = array(
			$base . 'includes/class-wp-mcp-ai-pro-trust-store.php',
			$base . 'includes/class-wp-mcp-ai-pro-quarantine.php',
			$base . 'includes/class-wp-mcp-ai-pro-trust-adapters.php',
		);

		foreach ( $files as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	}

	/**
	 * Reset options and filters.
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( WP_MCP_AI_Pro_Trust_Store::OPTION );
		delete_option( WP_MCP_AI_Pro_Quarantine::OPTION );
		remove_all_filters( 'wp_mcp_ai_shared_state_trust_enabled' );
	}

	/**
	 * Reset options and filters.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Pro_Trust_Store::OPTION );
		delete_option( WP_MCP_AI_Pro_Quarantine::OPTION );
		remove_all_filters( 'wp_mcp_ai_shared_state_trust_enabled' );

		parent::tearDown();
	}

	/**
	 * A label round-trips through the option.
	 */
	public function test_a_trust_label_round_trips(): void {
		$store = new WP_MCP_AI_Pro_Trust_Store();
		$trust = ContentTrust::peer( 'https://peer.example.test', 'mesh_peer' );

		$store->write( 'peer:https://peer.example.test', $trust );

		$read = $store->read( 'peer:https://peer.example.test' );

		$this->assertInstanceOf( ContentTrust::class, $read );
		$this->assertSame( ContentTrust::SOURCE_PEER, $read->source );
		$this->assertTrue( $read->isTainted() );
		$this->assertSame( $trust->toArray(), $read->toArray() );
	}

	/**
	 * Unknown keys read as null, never as a default label.
	 */
	public function test_an_unknown_key_reads_as_null(): void {
		$this->assertNull( ( new WP_MCP_AI_Pro_Trust_Store() )->read( 'missing' ) );
	}

	/**
	 * A malformed stored label reads as null.
	 */
	public function test_a_malformed_label_reads_as_null(): void {
		update_option(
			WP_MCP_AI_Pro_Trust_Store::OPTION,
			array(
				'broken' => array(
					'trust'     => array( 'source' => 'not-a-source' ),
					'stored_at' => time(),
				),
			)
		);

		$this->assertNull( ( new WP_MCP_AI_Pro_Trust_Store() )->read( 'broken' ) );
	}

	/**
	 * Forget removes exactly one label.
	 */
	public function test_forget_removes_one_label(): void {
		$store = new WP_MCP_AI_Pro_Trust_Store();

		$store->write( 'a', ContentTrust::tool( 'a' ) );
		$store->write( 'b', ContentTrust::tool( 'b' ) );
		$store->forget( 'a' );

		$this->assertNull( $store->read( 'a' ) );
		$this->assertNotNull( $store->read( 'b' ) );
	}

	/**
	 * The label map is bounded.
	 */
	public function test_the_label_map_is_bounded(): void {
		$store = new WP_MCP_AI_Pro_Trust_Store();

		for ( $index = 0; $index < WP_MCP_AI_Pro_Trust_Store::MAX_ENTRIES + 5; ++$index ) {
			$store->write( 'k' . $index, ContentTrust::tool( 'k' . $index ) );
		}

		$this->assertSame( WP_MCP_AI_Pro_Trust_Store::MAX_ENTRIES, $store->count() );
		$this->assertNull( $store->read( 'k0' ) );
		$this->assertNotNull( $store->read( 'k' . ( WP_MCP_AI_Pro_Trust_Store::MAX_ENTRIES + 4 ) ) );
	}

	/**
	 * A quarantine record round-trips through the option.
	 */
	public function test_a_quarantine_record_round_trips(): void {
		$store  = new WP_MCP_AI_Pro_Quarantine();
		$record = new QuarantineRecord(
			'assistant-42',
			QuarantineRecord::STATE_QUARANTINED,
			'poisoned record',
			time() + 3600,
			time(),
			7
		);

		$store->save( $record );

		$read = $store->find( 'assistant-42' );

		$this->assertInstanceOf( QuarantineRecord::class, $read );
		$this->assertSame( 'poisoned record', $read->reason );
		$this->assertSame( 7, $read->created_by );
		$this->assertCount( 1, $store->all() );

		$store->delete( 'assistant-42' );

		$this->assertNull( $store->find( 'assistant-42' ) );
	}

	/**
	 * The registry enforces expiry over the Pro store.
	 */
	public function test_the_registry_applies_expiry_over_the_pro_store(): void {
		$clock    = 1000;
		$registry = new QuarantineRegistry(
			new WP_MCP_AI_Pro_Quarantine(),
			QuarantineRegistry::DEFAULT_TTL,
			static function () use ( &$clock ): int {
				return $clock;
			}
		);

		$registry->quarantine( 'assistant-42', 'test', 60 );
		$this->assertSame( QuarantineRecord::STATE_QUARANTINED, $registry->state( 'assistant-42' ) );

		$clock = 1061;

		$this->assertSame( QuarantineRecord::STATE_ACTIVE, $registry->state( 'assistant-42' ) );
		$this->assertCount( 1, $registry->all() );
		$this->assertSame( array(), $registry->active() );
	}

	/**
	 * A memory capture is labelled only when the workstream is enabled.
	 */
	public function test_memory_annotation_is_inert_until_enabled(): void {
		$record = array(
			'context_id' => 'ctx_abc',
			'source'     => 'peer',
			'wing'       => 'research',
		);

		WP_MCP_AI_Pro_Trust_Adapters::annotate_memory( $record );

		$this->assertNull( ( new WP_MCP_AI_Pro_Trust_Store() )->read( 'memory:ctx_abc' ) );

		add_filter( 'wp_mcp_ai_shared_state_trust_enabled', '__return_true' );

		WP_MCP_AI_Pro_Trust_Adapters::annotate_memory( $record );

		$trust = ( new WP_MCP_AI_Pro_Trust_Store() )->read( 'memory:ctx_abc' );

		$this->assertInstanceOf( ContentTrust::class, $trust );
		$this->assertSame( ContentTrust::SOURCE_TOOL, $trust->source );
		$this->assertTrue( $trust->isTainted() );
		$this->assertSame( 'research', $trust->namespace );
	}

	/**
	 * A user-sourced capture keeps the user label.
	 */
	public function test_a_user_memory_capture_is_trusted(): void {
		add_filter( 'wp_mcp_ai_shared_state_trust_enabled', '__return_true' );

		WP_MCP_AI_Pro_Trust_Adapters::annotate_memory(
			array(
				'context_id' => 'ctx_user',
				'source'     => 'user',
				'wing'       => 'personal',
			)
		);

		$trust = ( new WP_MCP_AI_Pro_Trust_Store() )->read( 'memory:ctx_user' );

		$this->assertInstanceOf( ContentTrust::class, $trust );
		$this->assertFalse( $trust->isTainted() );
	}

	/**
	 * Only mesh peers are annotated as peers.
	 */
	public function test_peer_annotation_only_covers_mesh_peers(): void {
		add_filter( 'wp_mcp_ai_shared_state_trust_enabled', '__return_true' );

		WP_MCP_AI_Pro_Trust_Adapters::annotate_peer(
			'conn_1',
			array(
				'connection_type' => 'wordpress',
				'url'             => 'https://plain.example.test',
			)
		);

		$this->assertNull( ( new WP_MCP_AI_Pro_Trust_Store() )->read( 'peer:https://plain.example.test' ) );

		WP_MCP_AI_Pro_Trust_Adapters::annotate_peer(
			'conn_2',
			array(
				'connection_type' => 'mesh_peer',
				'url'             => 'https://peer.example.test',
			)
		);

		$trust = ( new WP_MCP_AI_Pro_Trust_Store() )->read( 'peer:https://peer.example.test' );

		$this->assertInstanceOf( ContentTrust::class, $trust );
		$this->assertSame( ContentTrust::SOURCE_PEER, $trust->source );
	}
}
