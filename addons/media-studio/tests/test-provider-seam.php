<?php
/**
 * Operation-backend seam and core AI extraction tests (Proposal 196).
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Provider_Seam extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/nvoos-media-studio.php';

		NV_oOS_Media_Studio_Canvas_Operations::reset_backends_cache();
	}

	/**
	 * Reset filters and the backend cache.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_media_studio_operation_backends' );
		remove_all_filters( 'nvoos_media_studio_core_ai_mask_edit' );
		NV_oOS_Media_Studio_Canvas_Operations::reset_backends_cache();
		parent::tearDown();
	}

	/**
	 * Build a noise PNG large enough to exercise the serialized-payload path.
	 *
	 * @param int $size Edge length.
	 * @return string Raw PNG bytes.
	 */
	private function noisy_png( $size = 64 ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required for image fixtures.' );
		}

		$image = imagecreatetruecolor( $size, $size );

		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				imagesetpixel( $image, $x, $y, wp_rand( 0, 0xFFFFFF ) );
			}
		}

		ob_start();
		imagepng( $image );
		$bytes = ob_get_clean();
		imagedestroy( $image );

		return $bytes;
	}

	/**
	 * NV oOS supplies the advanced backends when the base plugin is loaded.
	 */
	public function test_nv_oos_tools_supply_backends_when_present() {
		if ( ! class_exists( 'WP_MCP_AI_Tool_Registry' ) ) {
			$this->markTestSkipped( 'The NV oOS base plugin is not loaded.' );
		}

		$backends = NV_oOS_Media_Studio_Canvas_Operations::get_backends();

		$this->assertArrayHasKey( 'decompose', $backends );
		$this->assertSame( 'nv-oos', $backends['decompose']['source'] );
	}

	/**
	 * A host can add its own backend.
	 */
	public function test_filter_can_add_a_backend() {
		add_filter(
			'nvoos_media_studio_operation_backends',
			static function ( $backends ) {
				$backends['custom'] = array(
					'handler' => '__return_empty_array',
					'source'  => 'test',
				);

				return $backends;
			}
		);

		NV_oOS_Media_Studio_Canvas_Operations::reset_backends_cache();

		$backends = NV_oOS_Media_Studio_Canvas_Operations::get_backends();

		$this->assertArrayHasKey( 'custom', $backends );
	}

	/**
	 * With every backend removed, recipes report unavailable.
	 */
	public function test_filter_can_remove_all_backends() {
		add_filter( 'nvoos_media_studio_operation_backends', '__return_empty_array' );

		NV_oOS_Media_Studio_Canvas_Operations::reset_backends_cache();

		$this->assertFalse( NV_oOS_Media_Studio_Canvas_Operations::is_available( 'precise-edit' ) );
		$this->assertFalse( NV_oOS_Media_Studio_Canvas_Operations::is_available( 'decompose' ) );
	}

	/**
	 * A tool-shaped descriptor resolves to an available backend.
	 */
	public function test_is_available_matches_the_descriptor_map() {
		$backends = NV_oOS_Media_Studio_Canvas_Operations::get_backends();
		$expected = isset( $backends['precise-edit'] );

		$this->assertSame( $expected, NV_oOS_Media_Studio_Canvas_Operations::is_available( 'precise-edit' ) );
	}

	/**
	 * Extraction reads bytes from a file DTO.
	 */
	public function test_extract_image_from_a_file_dto() {
		$bytes = $this->noisy_png();
		$file  = new class( $bytes ) {
			/**
			 * Raw bytes.
			 *
			 * @var string
			 */
			private $bytes;

			/**
			 * Constructor.
			 *
			 * @param string $bytes Bytes.
			 */
			public function __construct( $bytes ) {
				$this->bytes = $bytes;
			}

			/**
			 * Bytes accessor.
			 *
			 * @return string
			 */
			public function getBytes() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the AI Client DTO API.
				return $this->bytes;
			}

			/**
			 * MIME accessor.
			 *
			 * @return string
			 */
			public function getMimeType() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the AI Client DTO API.
				return 'image/png';
			}
		};

		$result = new class( $file ) {
			/**
			 * File DTO.
			 *
			 * @var object
			 */
			private $file;

			/**
			 * Constructor.
			 *
			 * @param object $file File.
			 */
			public function __construct( $file ) {
				$this->file = $file;
			}

			/**
			 * Files accessor.
			 *
			 * @return array
			 */
			public function getFiles() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the AI Client result API.
				return array( $this->file );
			}
		};

		$image = NV_oOS_Media_Studio_Core_AI_Provider::extract_image( $result );

		$this->assertIsArray( $image );
		$this->assertSame( 'image/png', $image['mime'] );
		$this->assertSame( $bytes, $image['bytes'] );
	}

	/**
	 * Extraction finds base64 image data in a serialized payload.
	 */
	public function test_extract_image_from_a_serialized_payload() {
		$bytes = $this->noisy_png();
		$data  = array(
			'model'      => 'test-model',
			'candidates' => array(
				array(
					'inlineData' => array(
						'data'     => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture.
						'mimeType' => 'image/png',
					),
				),
			),
		);

		$result = new class( $data ) implements JsonSerializable {
			/**
			 * Payload.
			 *
			 * @var array
			 */
			private $data;

			/**
			 * Constructor.
			 *
			 * @param array $data Payload.
			 */
			public function __construct( array $data ) {
				$this->data = $data;
			}

			/**
			 * Serialize.
			 *
			 * @return array
			 */
			public function jsonSerialize(): mixed {
				return $this->data;
			}
		};

		$image = NV_oOS_Media_Studio_Core_AI_Provider::extract_image( $result );

		$this->assertIsArray( $image );
		$this->assertSame( 'image/png', $image['mime'] );
		$this->assertSame( $bytes, $image['bytes'] );
		$this->assertSame( 'test-model', $image['model'] );
	}

	/**
	 * Extraction rejects a payload with no usable image.
	 */
	public function test_extract_image_rejects_a_payload_without_an_image() {
		$result = new class() implements JsonSerializable {
			/**
			 * Serialize.
			 *
			 * @return array
			 */
			public function jsonSerialize(): mixed {
				return array(
					'text' => 'No image here.',
				);
			}
		};

		$image = NV_oOS_Media_Studio_Core_AI_Provider::extract_image( $result );

		$this->assertWPError( $image );
		$this->assertSame( 'nvoos_ms_generation_failed', $image->get_error_code() );
	}

	/**
	 * Mask editing is opt-in until R7-1 is verified.
	 */
	public function test_mask_edit_is_off_by_default() {
		$this->assertFalse( NV_oOS_Media_Studio_Core_AI_Provider::supports_mask_edit() );

		add_filter( 'nvoos_media_studio_core_ai_mask_edit', '__return_true' );

		$this->assertTrue( NV_oOS_Media_Studio_Core_AI_Provider::supports_mask_edit() );
	}
}
