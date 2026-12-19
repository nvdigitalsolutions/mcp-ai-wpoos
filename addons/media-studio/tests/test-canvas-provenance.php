<?php
/**
 * Canvas composite provenance tests.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Canvas_Provenance extends WP_UnitTestCase {

	/**
	 * Captured signer request bodies.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__ ) . '/includes/ai/class-nvoos-media-studio-ai-service.php';
		require_once dirname( __DIR__ ) . '/includes/ai/class-nvoos-media-studio-xmp-writer.php';
		require_once dirname( __DIR__ ) . '/includes/ai/class-nvoos-media-studio-provenance.php';

		delete_option( NV_oOS_Media_Studio_AI_Service::OPTION_KEY );
		$this->requests = array();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Media_Studio_AI_Service::OPTION_KEY );
		remove_all_filters( 'pre_http_request' );
		parent::tearDown();
	}

	/**
	 * Create a small PNG attachment without requiring the GD extension.
	 *
	 * @return int
	 */
	private function create_png() {
		$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Fixed PNG test fixture.

		$upload = wp_upload_bits( 'canvas-prov-' . uniqid() . '.png', null, $bytes );

		return wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'Canvas export fixture',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
	}

	/**
	 * Build a minimal document.
	 *
	 * @param int $attachment_id Layer attachment.
	 * @return array
	 */
	private function document( $attachment_id ) {
		return array(
			'title'      => 'Provenance test',
			'canvas'     => array(
				'width'      => 32,
				'height'     => 32,
				'background' => 'opaque',
			),
			'layers'     => array(
				array(
					'id'     => 'lyr_1',
					'type'   => 'raster',
					'source' => array( 'attachment_id' => $attachment_id ),
				),
			),
			'references' => array(
				array( 'attachment_id' => $attachment_id ),
			),
			'graph'      => array(
				'nodes'   => array(
					array(
						'id'     => 'op_1',
						'type'   => 'precise-edit',
						'status' => 'completed',
						'result' => array( 'model' => 'gemini-nano-banana-3' ),
					),
				),
				'masters' => array(),
			),
		);
	}

	/**
	 * The manifest lists ingredients, hashes, actions, and the AI disclosure.
	 */
	public function test_manifest_shape_and_hashes() {
		$attachment_id = $this->create_png();
		$document      = $this->document( $attachment_id );
		$ledger        = array(
			array(
				'layer_id'      => 'lyr_1',
				'attachment_id' => $attachment_id,
				'operation_id'  => 'op_1',
			),
		);

		$manifest = NV_oOS_Media_Studio_Provenance::build_canvas_manifest( $document, $ledger );

		$this->assertSame( 'nvoos-canvas-c2pa/v1', $manifest['schema'] );
		$this->assertSame( hash_file( 'sha256', get_attached_file( $attachment_id ) ), $manifest['layers'][0]['sha256'] );
		$this->assertCount( 1, $manifest['references'] );
		$this->assertSame( 'c2pa.edited', $manifest['assertions'][0]['data']['actions'][0]['action'] );
		$this->assertSame( 'gemini-nano-banana-3', $manifest['assertions'][1]['data']['models'][0] );
	}

	/**
	 * Export provenance embeds IPTC, hashes the final bytes, then signs them.
	 */
	public function test_record_export_signs_exact_bytes() {
		update_option(
			NV_oOS_Media_Studio_AI_Service::OPTION_KEY,
			array( 'c2pa_sign_url' => 'https://sign.example/c2pa' )
		);

		add_filter(
			'pre_http_request',
			function ( $preempt, $args ) {
				$this->requests[] = json_decode( $args['body'], true );

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( array( 'signed' => true ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => '',
				);
			},
			10,
			2
		);

		$attachment_id = $this->create_png();
		$document      = $this->document( $attachment_id );
		$ledger        = array(
			array(
				'layer_id'      => 'lyr_1',
				'attachment_id' => $attachment_id,
				'operation_id'  => 'op_1',
			),
		);

		$result = NV_oOS_Media_Studio_Provenance::record_canvas_export( $attachment_id, $document, $ledger, get_current_user_id() );

		$this->assertTrue( $result['xmp_embedded'] );
		$this->assertTrue( $result['c2pa_signed'] );
		$this->assertNotEmpty( $result['sha256'] );
		$this->assertSame( hash_file( 'sha256', get_attached_file( $attachment_id ) ), $result['sha256'] );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'nvoos-canvas-c2pa/v1', $this->requests[0]['format'] );
		$this->assertSame( $result['sha256'], $this->requests[0]['sha256'] );
	}

	/**
	 * A manifest built for a user omits references the user cannot read.
	 */
	public function test_manifest_skips_unreadable_references_for_user() {
		$owner = self::factory()->user->create( array( 'role' => 'author' ) );
		$actor = self::factory()->user->create( array( 'role' => 'author' ) );

		$attachment_id = $this->create_png();
		wp_update_post(
			array(
				'ID'          => $attachment_id,
				'post_status' => 'private',
				'post_author' => $owner,
			)
		);

		$manifest = NV_oOS_Media_Studio_Provenance::build_canvas_manifest(
			$this->document( $attachment_id ),
			array(),
			array(),
			$actor
		);

		$this->assertSame( array(), $manifest['references'] );
	}

	/**
	 * Without a signer the export still records IPTC and the manifest.
	 */
	public function test_record_export_without_signer() {
		$attachment_id = $this->create_png();
		$result        = NV_oOS_Media_Studio_Provenance::record_canvas_export(
			$attachment_id,
			$this->document( $attachment_id ),
			array(
				array(
					'layer_id'      => 'lyr_1',
					'attachment_id' => $attachment_id,
				),
			)
		);

		$this->assertFalse( $result['c2pa_signed'] );
		$this->assertSame( 'not_configured', $result['c2pa_reason'] );
		$this->assertTrue( $result['xmp_embedded'] );
	}
}
