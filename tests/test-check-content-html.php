<?php
/**
 * CI guard for malformed HTML / broken block comments in content.
 *
 * Runs `php bin/check-content-html.php <file>` against small fixtures and
 * asserts the detector flags known corruption (and stays quiet on clean,
 * valid nested-emphasis HTML).
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Malformed content HTML detector tests.
 */
class Test_Check_Content_HTML extends WP_UnitTestCase {

	/**
	 * Run the detector against a content string, returning [exit, output].
	 *
	 * @param string $content Content to test.
	 * @return array{0:int,1:string} Exit code and combined output.
	 */
	protected function run_detector( $content ) {
		$plugin_root = dirname( __DIR__ );
		$script      = $plugin_root . '/bin/check-content-html.php';
		$tmp         = wp_tempnam( 'content-html-' );
		file_put_contents( $tmp, $content );

		$output    = array();
		$exit_code = 0;
		$cmd       = escapeshellcmd( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' ' . escapeshellarg( $tmp ) . ' 2>&1';
		exec( $cmd, $output, $exit_code );
		wp_delete_file( $tmp );

		return array( $exit_code, implode( "\n", $output ) );
	}

	/**
	 * The detector flags the malformed signatures and unbalanced pairs.
	 */
	public function test_flags_malformed_content() {
		$broken = '<!-- wp:paragraph --><p>One <strong>x</strong></</p>p>' . "\n"
			. '<!-- wp:list --><ul class="wp-block-list</strong>"><li>item</li></ul>' . "\n"
			. '<!-- wp:</em>paragraph --><p>Two</p>';

		list( $exit, $out ) = $this->run_detector( $broken );

		$this->assertSame( 1, $exit, "Detector should exit 1 on malformed content.\n$out" );
		$this->assertStringContainsString( '</</p>p>', $out );
		$this->assertStringContainsString( 'wp-block-list</strong>', $out );
		$this->assertStringContainsString( '<!-- wp:</em>paragraph -->', $out );
	}

	/**
	 * The detector stays quiet on clean Gutenberg content, including valid
	 * nested emphasis that produces `</em></em>` legitimately.
	 */
	public function test_clean_on_valid_nested_emphasis() {
		$clean = '<!-- wp:paragraph --><p><em><em>Our thought</em></em> — fine.</p><!-- /wp:paragraph -->' . "\n"
			. '<!-- wp:list --><ul class="wp-block-list"><li>One</li><li>Two</li></ul><!-- /wp:list -->';

		list( $exit, $out ) = $this->run_detector( $clean );

		$this->assertSame( 0, $exit, "Detector should exit 0 on clean content.\n$out" );
	}
}
