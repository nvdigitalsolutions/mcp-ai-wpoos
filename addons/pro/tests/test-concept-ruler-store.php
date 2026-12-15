<?php
/**
 * Concept ruler store tests (Proposal 198 WS7).
 *
 * The store is the persistence half of the semantic ruler: it must round-trip
 * a ruler exactly, replace an older ruler for the same concept, and refuse to
 * hand back a malformed record as if it were usable. The core arithmetic is
 * pinned in `lib/core/tests/Unit/Application/Ml`.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

use Nvoos\Core\Application\Ml\ConceptRulerBuilder;
use Nvoos\Core\Domain\Ml\ValueObject\ConceptRuler;

/**
 * Pro concept ruler store tests.
 */
class WP_MCP_AI_Pro_Concept_Ruler_Store_Test extends WP_UnitTestCase {

	/**
	 * Load the Pro ruler store.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$base = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH
			: dirname( __DIR__ ) . '/';

		$file = $base . 'includes/class-wp-mcp-ai-concept-ruler-store.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * Reset the option.
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( WP_MCP_AI_Concept_Ruler_Store::OPTION );
	}

	/**
	 * Reset the option.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Concept_Ruler_Store::OPTION );

		parent::tearDown();
	}

	/**
	 * A ruler round-trips through the option exactly.
	 */
	public function test_a_ruler_round_trips(): void {
		$store = new WP_MCP_AI_Concept_Ruler_Store();
		$ruler = $this->axis_ruler( 'urgency' );

		$store->save( $ruler );

		$read = $store->find( 'urgency' );

		$this->assertInstanceOf( ConceptRuler::class, $read );
		$this->assertSame( $ruler->toArray(), $read->toArray() );
	}

	/**
	 * An unknown concept reads as null, never as a default ruler.
	 */
	public function test_an_unknown_concept_reads_as_null(): void {
		$this->assertNull( ( new WP_MCP_AI_Concept_Ruler_Store() )->find( 'missing' ) );
	}

	/**
	 * A malformed stored ruler reads as null.
	 */
	public function test_a_malformed_ruler_reads_as_null(): void {
		update_option(
			WP_MCP_AI_Concept_Ruler_Store::OPTION,
			array(
				'broken' => array(
					'ruler'     => array( 'concept' => 'broken' ),
					'stored_at' => time(),
				),
			)
		);

		$store = new WP_MCP_AI_Concept_Ruler_Store();

		$this->assertNull( $store->find( 'broken' ) );
		$this->assertSame( array(), $store->all() );
	}

	/**
	 * Saving a newer ruler replaces the previous one for the concept.
	 */
	public function test_saving_replaces_the_previous_ruler(): void {
		$store = new WP_MCP_AI_Concept_Ruler_Store();

		$first = $this->axis_ruler( 'urgency', 1 );
		$next  = ( new ConceptRulerBuilder() )->build(
			'urgency',
			array(
				array(
					'positive' => array( array( 1.0, 1.0 ) ),
					'negative' => array( array( -1.0, -1.0 ) ),
				),
			),
			'm',
			'v1',
			2
		);

		$store->save( $first );
		$store->save( $next );

		$read = $store->find( 'urgency' );

		$this->assertInstanceOf( ConceptRuler::class, $read );
		$this->assertSame( 2, $read->version() );
		$this->assertSame( $next->toArray(), $read->toArray() );
		$this->assertSame( 1, $store->count() );
	}

	/**
	 * Delete removes exactly one concept.
	 */
	public function test_delete_removes_one_concept(): void {
		$store = new WP_MCP_AI_Concept_Ruler_Store();

		$store->save( $this->axis_ruler( 'urgency' ) );
		$store->save( $this->axis_ruler( 'momentum' ) );

		$store->delete( 'urgency' );

		$this->assertNull( $store->find( 'urgency' ) );
		$this->assertInstanceOf( ConceptRuler::class, $store->find( 'momentum' ) );
		$this->assertCount( 1, $store->all() );
	}

	/**
	 * All skips malformed entries rather than failing the whole read.
	 */
	public function test_all_skips_malformed_entries(): void {
		$store = new WP_MCP_AI_Concept_Ruler_Store();

		$store->save( $this->axis_ruler( 'urgency' ) );
		$store->save( $this->axis_ruler( 'momentum' ) );

		$map           = get_option( WP_MCP_AI_Concept_Ruler_Store::OPTION, array() );
		$map['broken'] = array(
			'ruler'     => array( 'concept' => 'broken' ),
			'stored_at' => time(),
		);
		update_option( WP_MCP_AI_Concept_Ruler_Store::OPTION, $map );

		$rulers = $store->all();

		$this->assertCount( 2, $rulers );
		$this->assertSame( array( 'urgency', 'momentum' ), array_map( static fn ( ConceptRuler $ruler ) => $ruler->concept(), $rulers ) );
	}

	/**
	 * A simple +x/−x ruler.
	 *
	 * @param string $concept Concept.
	 * @param int    $version Ruler version.
	 */
	private function axis_ruler( string $concept, int $version = 1 ): ConceptRuler {
		return ( new ConceptRulerBuilder() )->build(
			$concept,
			array(
				array(
					'positive' => array( array( 1.0, 0.0 ) ),
					'negative' => array( array( -1.0, 0.0 ) ),
				),
				array(
					'positive' => array( array( 1.0, 0.0 ) ),
					'negative' => array( array( -1.0, 0.0 ) ),
				),
				array(
					'positive' => array( array( 1.0, 0.0 ) ),
					'negative' => array( array( -1.0, 0.0 ) ),
				),
			),
			'm',
			'v1',
			$version
		);
	}
}
