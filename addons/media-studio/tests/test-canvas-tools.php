<?php
/**
 * Canvas Studio agent tool contract tests.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Canvas_Tools extends WP_UnitTestCase {

	/**
	 * Tool classes.
	 *
	 * @var array
	 */
	private $tools = array(
		'NV_oOS_Media_Studio_Tool_Canvas_Get_State'    => 'class-nvoos-media-studio-tool-canvas-get-state.php',
		'NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe' => 'class-nvoos-media-studio-tool-canvas-apply-recipe.php',
		'NV_oOS_Media_Studio_Tool_Canvas_Create_Mask'  => 'class-nvoos-media-studio-tool-canvas-create-mask.php',
		'NV_oOS_Media_Studio_Tool_Canvas_Decompose'    => 'class-nvoos-media-studio-tool-canvas-decompose.php',
		'NV_oOS_Media_Studio_Tool_Canvas_Export'       => 'class-nvoos-media-studio-tool-canvas-export.php',
	);

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! interface_exists( 'WP_MCP_AI_Tool_Interface' ) ) {
			$this->markTestSkipped( 'The NV oOS tool contracts are not loaded in this environment.' );
		}

		require_once dirname( __DIR__ ) . '/includes/class-nvoos-media-studio-access.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-document.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-recipes.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-brand.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-operations.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-jobs.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-export.php';

		foreach ( $this->tools as $file_name ) {
			$file = dirname( __DIR__ ) . '/includes/tools/' . $file_name;

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );
	}

	/**
	 * Tools expose the expected slugs and schemas.
	 */
	public function test_tool_contracts() {
		$slugs = array(
			'NV_oOS_Media_Studio_Tool_Canvas_Get_State'    => 'canvas_get_state',
			'NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe' => 'canvas_apply_recipe',
			'NV_oOS_Media_Studio_Tool_Canvas_Create_Mask'  => 'canvas_create_mask',
			'NV_oOS_Media_Studio_Tool_Canvas_Decompose'    => 'canvas_decompose',
			'NV_oOS_Media_Studio_Tool_Canvas_Export'       => 'canvas_export',
		);

		foreach ( $slugs as $class => $slug ) {
			$this->assertTrue( class_exists( $class ), $class . ' should exist.' );

			$tool = new $class();

			$this->assertSame( $slug, $tool->get_slug() );
			$this->assertSame( 'object', $tool->get_parameters_schema()['type'] );
			$this->assertNotEmpty( $tool->get_capability_flags() );
		}
	}

	/**
	 * A proposal does not mutate the document graph.
	 */
	public function test_proposal_does_not_mutate() {
		if ( ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe' ) ) {
			$this->markTestSkipped( 'The canvas tool did not load.' );
		}

		$created = NV_oOS_Media_Studio_Canvas_Document::create( array( 'title' => 'Proposal' ), get_current_user_id() );
		$tool    = new NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe();

		$attachment_id        = self::factory()->attachment->create_object( 'fixture.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$document             = $created['document'];
		$document['layers'][] = array(
			'id'     => 'lyr_1',
			'type'   => 'raster',
			'name'   => 'Base',
			'source' => array( 'attachment_id' => $attachment_id ),
		);
		NV_oOS_Media_Studio_Canvas_Document::save( $created['id'], $document, get_current_user_id() );

		$result = $tool->execute(
			array(
				'document_id' => $created['id'],
				'recipe'      => 'precise-edit',
				'layer_id'    => 'lyr_1',
				'params'      => array( 'change' => 'Make it dusk' ),
				'execute'     => false,
			),
			array( 'user_id' => get_current_user_id() )
		);

		$this->assertIsArray( $result );
		$this->assertFalse( $result['applied'] );
		$this->assertSame( 'lyr_1', $result['proposal']['node']['input']['layer_id'] );

		$loaded = NV_oOS_Media_Studio_Canvas_Document::get( $created['id'], get_current_user_id() );
		$this->assertCount( 0, $loaded['document']['graph']['nodes'] );
	}

	/**
	 * A locked layer is rejected before any node is created.
	 */
	public function test_locked_layer_rejected() {
		if ( ! class_exists( 'NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe' ) ) {
			$this->markTestSkipped( 'The canvas tool did not load.' );
		}

		$created              = NV_oOS_Media_Studio_Canvas_Document::create( array( 'title' => 'Locked' ), get_current_user_id() );
		$attachment_id        = self::factory()->attachment->create_object( 'fixture.png', 0, array( 'post_mime_type' => 'image/png' ) );
		$document             = $created['document'];
		$document['layers'][] = array(
			'id'     => 'lyr_locked',
			'type'   => 'raster',
			'name'   => 'Locked',
			'source' => array( 'attachment_id' => $attachment_id ),
			'locked' => true,
		);
		NV_oOS_Media_Studio_Canvas_Document::save( $created['id'], $document, get_current_user_id() );

		$tool   = new NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe();
		$result = $tool->execute(
			array(
				'document_id' => $created['id'],
				'recipe'      => 'precise-edit',
				'layer_id'    => 'lyr_locked',
				'params'      => array( 'change' => 'Make it dusk' ),
				'execute'     => true,
			),
			array( 'user_id' => get_current_user_id() )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_canvas_layer_locked', $result->get_error_code() );
	}

	/**
	 * Export refuses a composite whose layer attachment the user cannot read.
	 */
	public function test_export_forbids_unreadable_layer_attachment() {
		if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Export' ) ) {
			$this->markTestSkipped( 'The canvas export service did not load.' );
		}

		$owner = self::factory()->user->create( array( 'role' => 'author' ) );
		$actor = self::factory()->user->create( array( 'role' => 'author' ) );

		// The document belongs to the actor (so they can read and write it) while
		// the private layer belongs to someone else (so they cannot read it).
		$created = NV_oOS_Media_Studio_Canvas_Document::create( array( 'title' => 'Export' ), $actor );

		$attachment_id = self::factory()->attachment->create_object(
			'private-layer.png',
			0,
			array(
				'post_mime_type' => 'image/png',
				'post_status'    => 'private',
				'post_author'    => $owner,
			)
		);

		$document             = $created['document'];
		$document['layers'][] = array(
			'id'        => 'lyr_private',
			'type'      => 'raster',
			'name'      => 'Private',
			'source'    => array( 'attachment_id' => $attachment_id ),
			'transform' => array(
				'x'        => 0,
				'y'        => 0,
				'scale'    => 1,
				'rotation' => 0,
			),
			'opacity'   => 1,
			'visible'   => true,
			'locked'    => false,
		);
		$saved = NV_oOS_Media_Studio_Canvas_Document::save( $created['id'], $document, $actor );
		$this->assertIsArray( $saved );

		$result = NV_oOS_Media_Studio_Canvas_Export::export( $created['id'], $actor );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_ms_attachment_forbidden', $result->get_error_code() );
	}

	/**
	 * Export refuses a composite whose reference attachment the user cannot
	 * read, so the manifest cannot hash private files.
	 */
	public function test_export_forbids_unreadable_reference_attachment() {
		if ( ! class_exists( 'NV_oOS_Media_Studio_Canvas_Export' ) ) {
			$this->markTestSkipped( 'The canvas export service did not load.' );
		}

		$owner = self::factory()->user->create( array( 'role' => 'author' ) );
		$actor = self::factory()->user->create( array( 'role' => 'author' ) );

		$created = NV_oOS_Media_Studio_Canvas_Document::create( array( 'title' => 'Export reference' ), $actor );

		$private_reference = self::factory()->attachment->create_object(
			'private-reference.png',
			0,
			array(
				'post_mime_type' => 'image/png',
				'post_status'    => 'private',
				'post_author'    => $owner,
			)
		);

		$document               = $created['document'];
		$document['references'] = array(
			array( 'attachment_id' => $private_reference ),
		);
		$saved                  = NV_oOS_Media_Studio_Canvas_Document::save( $created['id'], $document, $actor );
		$this->assertIsArray( $saved );

		$result = NV_oOS_Media_Studio_Canvas_Export::export( $created['id'], $actor );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_ms_attachment_forbidden', $result->get_error_code() );
	}
}
