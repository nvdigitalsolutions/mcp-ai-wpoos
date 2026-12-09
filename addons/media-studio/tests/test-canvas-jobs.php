<?php
/**
 * Canvas async queue tests.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Canvas_Jobs extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-document.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-recipes.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-jobs.php';
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-operations.php';

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );
	}

	/**
	 * Tear down scheduled events.
	 */
	public function tearDown(): void {
		$timestamp = wp_next_scheduled( NV_oOS_Media_Studio_Canvas_Jobs::HOOK );

		while ( $timestamp ) {
			wp_unschedule_event( $timestamp, NV_oOS_Media_Studio_Canvas_Jobs::HOOK );
			$timestamp = wp_next_scheduled( NV_oOS_Media_Studio_Canvas_Jobs::HOOK );
		}

		parent::tearDown();
	}

	/**
	 * Queue decisions follow the recipe and resolution.
	 */
	public function test_should_queue() {
		add_filter( 'nvoos_canvas_async_enabled', '__return_true' );

		$this->assertTrue( NV_oOS_Media_Studio_Canvas_Jobs::should_queue( 'decompose', array() ) );
		$this->assertTrue( NV_oOS_Media_Studio_Canvas_Jobs::should_queue( 'vectorize', array() ) );
		$this->assertFalse( NV_oOS_Media_Studio_Canvas_Jobs::should_queue( 'precise-edit', array( 'image_size' => '1K' ) ) );
		$this->assertTrue( NV_oOS_Media_Studio_Canvas_Jobs::should_queue( 'precise-edit', array( 'image_size' => '8K' ) ) );

		add_filter( 'nvoos_canvas_async_enabled', '__return_false' );
		$this->assertFalse( NV_oOS_Media_Studio_Canvas_Jobs::should_queue( 'decompose', array() ) );
		remove_all_filters( 'nvoos_canvas_async_enabled' );
	}

	/**
	 * Submitting a long operation marks it queued and schedules the worker.
	 */
	public function test_submit_queues_long_operation() {
		add_filter( 'nvoos_canvas_async_enabled', '__return_true' );

		$created = NV_oOS_Media_Studio_Canvas_Document::create( array( 'title' => 'Async' ), get_current_user_id() );
		$node    = array(
			'id'     => 'op_test_1',
			'type'   => 'decompose',
			'input'  => array( 'attachment_id' => 1 ),
			'params' => array(
				'layers'     => array( 'a', 'b' ),
				'image_size' => '2K',
			),
			'status' => 'pending',
		);

		$document                     = $created['document'];
		$document['graph']['nodes'][] = $node;
		NV_oOS_Media_Studio_Canvas_Document::save( $created['id'], $document, get_current_user_id() );

		$result = NV_oOS_Media_Studio_Canvas_Operations::submit( $created['id'], get_current_user_id(), 'op_test_1' );

		$this->assertIsArray( $result );
		$this->assertSame( 'queued', $result['status'] );
	}
}
