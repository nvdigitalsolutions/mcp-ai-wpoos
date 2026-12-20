<?php
/**
 * Test: Misk Example preset — contrast audit (Proposal 216 P3).
 *
 * @package NV_oOS_Design_System
 */

use PHPUnit\Framework\TestCase;

/**
 * The worked-example preset is reference data, but it still has to clear the
 * NDS contrast gate if it is offered in the admin preset picker.
 *
 * @covers NV_oOS_Design_System_Preset_Misk_Example
 * @covers NV_oOS_Design_System_Contrast_Auditor
 */
class Test_Preset_Misk_Example extends TestCase {

	/**
	 * Build the token map a preset produces (defaults overlaid with token_values).
	 *
	 * @return array<string, NV_oOS_Design_System_Data_Token>
	 */
	private function preset_tokens() {
		$preset    = new NV_oOS_Design_System_Preset_Misk_Example();
		$overrides = $preset->token_values();
		$tokens    = array();
		foreach ( $preset->definitions() as $def ) {
			$value           = isset( $overrides[ $def['id'] ] ) ? $overrides[ $def['id'] ] : $def['default'];
			$tokens[ $def['id'] ] = new NV_oOS_Design_System_Data_Token(
				$def['id'],
				$def['label'],
				$def['group'],
				$def['type'],
				$value
			);
		}
		return $tokens;
	}

	/**
	 * The preset names itself and extends the Ecommerce base.
	 *
	 * @return void
	 */
	public function test_preset_identity() {
		$preset = new NV_oOS_Design_System_Preset_Misk_Example();
		$this->assertStringContainsString( 'Misk', $preset->name() );
		$this->assertStringContainsString( 'Reference', $preset->name() );
		$this->assertInstanceOf( NV_oOS_Design_System_Preset_Ecommerce::class, $preset );
	}

	/**
	 * Every gated pair derived from the preset clears its WCAG 2.2 threshold.
	 *
	 * @return void
	 */
	public function test_preset_passes_contrast_audit() {
		$tokens = $this->preset_tokens();
		$pairs  = NV_oOS_Design_System_Contrast_Auditor::derive_pairs( $tokens );
		$this->assertGreaterThanOrEqual( 6, count( $pairs ) );

		$results = NV_oOS_Design_System_Contrast_Auditor::audit_pairs( $pairs );
		foreach ( $results as $result ) {
			$this->assertTrue(
				$result['pass'],
				sprintf(
					'%s failed: %s on %s = %s:1',
					$result['label'],
					$result['fg'],
					$result['bg'],
					isset( $result['ratio'] ) && null !== $result['ratio'] ? $result['ratio'] : '?'
				)
			);
		}
	}

	/**
	 * The corrected accent is gold, and the focus ring is the darker terracotta.
	 *
	 * @return void
	 */
	public function test_corrected_tokens_present() {
		$values = ( new NV_oOS_Design_System_Preset_Misk_Example() )->token_values();
		$this->assertSame( '#C99A58', $values['color_accent'] );
		$this->assertSame( '#8C493A', $values['color_focus_ring'] );
		$this->assertSame( '#6e5f52', $values['color_text_secondary'] );
	}
}
