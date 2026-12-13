<?php
/**
 * Canvas document storage and validation tests.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Canvas_Document extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-document.php';

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );
	}

	/**
	 * A document round-trips through create/get/save.
	 */
	public function test_document_round_trip() {
		$created = NV_oOS_Media_Studio_Canvas_Document::create(
			array(
				'title'  => 'Autumn',
				'width'  => 1024,
				'height' => 768,
			),
			get_current_user_id()
		);

		$this->assertIsArray( $created );
		$this->assertSame( 'nvoos-canvas-doc/v1', $created['document']['schema'] );
		$this->assertSame( 1024, $created['document']['canvas']['width'] );
		$this->assertSame( array(), $created['document']['references'] );

		$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $created['id'], get_current_user_id() );
		$this->assertSame( 'Autumn', $loaded['document']['title'] );

		$loaded['document']['title'] = 'Autumn v2';
		$saved                       = NV_oOS_Media_Studio_Canvas_Document::save( $created['id'], $loaded['document'], get_current_user_id() );
		$this->assertIsArray( $saved );
		$this->assertSame( 1, $saved['revision'] );
	}

	/**
	 * A stale expected timestamp produces a 409 conflict.
	 */
	public function test_conflict_detection() {
		$created = NV_oOS_Media_Studio_Canvas_Document::create( array( 'title' => 'Conflict' ), get_current_user_id() );
		$result  = NV_oOS_Media_Studio_Canvas_Document::save( $created['id'], $created['document'], get_current_user_id(), '1999-01-01T00:00:00+00:00' );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_canvas_conflict', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
	}

	/**
	 * Invalid schemas and oversized reference sets are rejected.
	 */
	public function test_validation_rejects_bad_documents() {
		$document           = NV_oOS_Media_Studio_Canvas_Document::default_document( 'Invalid' );
		$document['schema'] = 'nvoos-canvas-doc/v0';
		$invalid            = NV_oOS_Media_Studio_Canvas_Document::validate( $document );
		$this->assertWPError( $invalid );
		$this->assertSame( 'nvoos_canvas_invalid_schema', $invalid->get_error_code() );

		$document               = NV_oOS_Media_Studio_Canvas_Document::default_document( 'References' );
		$document['references'] = array_fill( 0, 15, array( 'attachment_id' => 1 ) );
		$too_many               = NV_oOS_Media_Studio_Canvas_Document::validate( $document );
		$this->assertWPError( $too_many );
		$this->assertSame( 'nvoos_canvas_too_many_references', $too_many->get_error_code() );
	}

	/**
	 * Older documents gain references/masters/brand-audit keys on load.
	 */
	public function test_hydrates_legacy_documents() {
		$legacy = array(
			'schema' => NV_oOS_Media_Studio_Canvas_Document::SCHEMA,
			'title'  => 'Legacy',
			'canvas' => array(
				'width'      => 512,
				'height'     => 512,
				'background' => 'transparent',
			),
			'layers' => array(),
			'graph'  => array( 'nodes' => array() ),
		);

		$hydrated = NV_oOS_Media_Studio_Canvas_Document::hydrate( $legacy, 'Legacy' );

		$this->assertSame( array(), $hydrated['references'] );
		$this->assertSame( array(), $hydrated['graph']['masters'] );
		$this->assertNull( $hydrated['provenance']['brand_audit'] );
	}

	/**
	 * Listing without an acting user never returns private documents.
	 */
	public function test_list_documents_requires_user() {
		$created = NV_oOS_Media_Studio_Canvas_Document::create( array( 'title' => 'Private' ), get_current_user_id() );

		$this->assertIsArray( $created );
		$this->assertSame( array(), NV_oOS_Media_Studio_Canvas_Document::list_documents( 0 ) );
		$this->assertNotEmpty( NV_oOS_Media_Studio_Canvas_Document::list_documents( get_current_user_id() ) );
	}

	/**
	 * A locked raster layer still validates (lock enforcement is a tool rule).
	 */
	public function test_locked_layer_validates() {
		$attachment_id = self::factory()->attachment->create_object(
			'fixture.png',
			0,
			array( 'post_mime_type' => 'image/png' )
		);

		$document             = NV_oOS_Media_Studio_Canvas_Document::default_document( 'Locked' );
		$document['layers'][] = array(
			'id'     => 'lyr_1',
			'type'   => 'raster',
			'name'   => 'Base',
			'source' => array( 'attachment_id' => $attachment_id ),
			'locked' => true,
		);

		$this->assertTrue( NV_oOS_Media_Studio_Canvas_Document::validate( $document ) );
	}
}
