<?php
// phpcs:ignoreFile -- These are third-party WooCommerce API stubs, not plugin code: the class names, method names and file layout must mirror WooCommerce, so the WordPress coding standards do not apply.
/**
 * Lightweight WooCommerce stubs for the design-system test suite.
 *
 * Only defined when WooCommerce is not present in the environment, so the
 * integration's hook wiring can be exercised without a full WooCommerce
 * install.
 *
 * @package NV_oOS_Design_System
 */

if ( ! class_exists( 'WooCommerce' ) ) {
	/**
	 * Marker used by the test suite to distinguish these stubs from a real
	 * WooCommerce install (the stub defines the same class names).
	 */
	define( 'NDS_TEST_WC_STUBS', true );

	/**
	 * WooCommerce facade stub.
	 */
	class WooCommerce {
		/**
		 * Mailer accessor.
		 *
		 * @return WC_Emails
		 */
		public function mailer() {
			return $GLOBALS['nds_test_mailer'];
		}
	}
}

if ( ! class_exists( 'WC_Email' ) ) {
	/**
	 * WC_Email stub.
	 */
	class WC_Email {}
}

if ( ! class_exists( 'WC_Emails' ) ) {
	/**
	 * WC_Emails stub with the default header/footer handlers.
	 */
	class WC_Emails {
		/**
		 * Default header handler.
		 *
		 * @param string   $heading Heading.
		 * @param WC_Email $email   Email object.
		 * @return void
		 */
		public function email_header( $heading, $email ) {
			echo 'DEFAULT-HEADER';
		}

		/**
		 * Default footer handler.
		 *
		 * @param WC_Email $email Email object.
		 * @return void
		 */
		public function email_footer( $email ) {
			echo 'DEFAULT-FOOTER';
		}
	}
}

if ( ! function_exists( 'WC' ) ) {
	/**
	 * WooCommerce facade accessor.
	 *
	 * @return WooCommerce
	 */
	function WC() {
		return $GLOBALS['nds_test_wc'];
	}
}

if ( ! class_exists( 'NDS_Test_WC_Emails_Spy' ) ) {
	/**
	 * WC_Emails subclass that records delegation without running the real
	 * constructor (which would boot WooCommerce's email registry).
	 */
	class NDS_Test_WC_Emails_Spy extends WC_Emails {

		/**
		 * Recorded header calls.
		 *
		 * @var array<int, array{0: string, 1: mixed}>
		 */
		public $header_calls = array();

		/**
		 * Recorded footer calls.
		 *
		 * @var array<int, mixed>
		 */
		public $footer_calls = array();

		/**
		 * Skip the real constructor side effects.
		 */
		public function __construct() {}

		/**
		 * Record and answer a header call.
		 *
		 * @param string $heading Heading.
		 * @param mixed  $email   Email object.
		 * @return void
		 */
		public function email_header( $heading, $email = null ) {
			$this->header_calls[] = array( $heading, $email );
			echo 'DELEGATED-HEADER';
		}

		/**
		 * Record and answer a footer call.
		 *
		 * @param mixed $email Email object.
		 * @return void
		 */
		public function email_footer( $email = null ) {
			$this->footer_calls[] = $email;
			echo 'DELEGATED-FOOTER';
		}
	}
}
