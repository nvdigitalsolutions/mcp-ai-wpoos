<?php
/**
 * Canvas Brand Lock tests.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Canvas_Brand extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-brand.php';
	}

	/**
	 * The local WCAG fallback computes the canonical extremes.
	 */
	public function test_contrast_extremes() {
		$this->assertEqualsWithDelta( 21.0, NV_oOS_Media_Studio_Canvas_Brand::contrast_ratio( '#000000', '#ffffff' ), 0.01 );
		$this->assertEqualsWithDelta( 1.0, NV_oOS_Media_Studio_Canvas_Brand::contrast_ratio( '#ffffff', '#ffffff' ), 0.001 );
		$this->assertNull( NV_oOS_Media_Studio_Canvas_Brand::contrast_ratio( 'var(--fg)', '#ffffff' ) );
	}

	/**
	 * A low-contrast text layer fails; a declared backdrop can rescue it.
	 */
	public function test_document_audit() {
		$document = array(
			'canvas' => array(
				'width'      => 800,
				'height'     => 800,
				'background' => 'opaque',
			),
			'layers' => array(
				array(
					'id'   => 'lyr_1',
					'type' => 'text',
					'name' => 'Headline',
					'text' => array(
						'content'    => 'Hello',
						'color'      => '#fefefe',
						'background' => '',
						'size'       => 16,
					),
				),
				array(
					'id'   => 'lyr_2',
					'type' => 'text',
					'name' => 'Caption',
					'text' => array(
						'content'    => 'Hello',
						'color'      => '#ffffff',
						'background' => '#111111',
						'size'       => 32,
					),
				),
			),
		);

		$audit = NV_oOS_Media_Studio_Canvas_Brand::audit_document( $document );

		$this->assertSame( 2, $audit['checked'] );
		$this->assertSame( 1, $audit['failures'] );
		$this->assertSame( 'fail', $audit['results'][0]['status'] );
		$this->assertSame( 'pass', $audit['results'][1]['status'] );
	}

	/**
	 * Without the Design System addon the payload degrades gracefully.
	 */
	public function test_graceful_degradation() {
		$payload = NV_oOS_Media_Studio_Canvas_Brand::get_payload();

		$this->assertArrayHasKey( 'available', $payload );
		$this->assertIsArray( $payload['palette'] );
		$this->assertIsArray( $payload['fonts'] );
	}
}
