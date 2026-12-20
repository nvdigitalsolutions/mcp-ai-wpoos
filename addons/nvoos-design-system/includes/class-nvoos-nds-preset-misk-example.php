<?php
/**
 * NV oOS Design System — Misk Example Preset
 *
 * @package NV_oOS_Design_System
 * @since   1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Worked-example token set from the misk-menu palette (Proposal 216 P3).
 *
 * A reference palette (espresso / walnut / gold / ivory), not a shipped
 * default. Every gated pair passes the NDS contrast auditor: the donor accent
 * gold is kept here because NDS gates `text` on `accent` (dark ink on gold =
 * 6.64:1), while the focus ring uses the darker terracotta so it clears 3:1
 * on the ivory surface. The secondaries are contrast-corrected from the
 * donor's raw values (muted was darkened so it passes on both surfaces).
 *
 * The storefront ADS equivalent is `src/tokens/themes/misk-example.json`;
 * the two share one corrected value table (proposal 216 §5.4).
 *
 * @since 1.0.3
 */
class NV_oOS_Design_System_Preset_Misk_Example extends NV_oOS_Design_System_Preset_Ecommerce {

	/**
	 * Preset name.
	 *
	 * @return string
	 */
	public function name() {
		return __( 'Misk Example (Reference)', 'nvoos-design-system' );
	}

	/**
	 * Preset description.
	 *
	 * @return string
	 */
	public function description() {
		return __(
			'Worked-example brand palette (espresso / gold / ivory). Reference only — not a default; contrast-corrected.',
			'nvoos-design-system'
		);
	}

	/**
	 * Override token values for the misk-menu worked example.
	 *
	 * @return array<string, string>
	 */
	public function token_values() {
		return array(
			'color_surface'        => '#F6F0E6',
			'color_surface_hover'  => '#EDE3D4',
			'color_text_primary'   => '#241B15',
			'color_text_secondary' => '#6e5f52',
			'color_accent'         => '#C99A58',
			'color_accent_hover'   => '#8C493A',
			'color_border'         => '#DFD0BC',
			'color_border_strong'  => '#8a7a66',
			'color_focus_ring'     => '#8C493A',
			'radius_sm'            => '6px',
			'radius_md'            => '12px',
			'radius_lg'            => '20px',
			'shadow_card'          => '0 1px 3px rgba(33, 24, 17, 0.10)',
			'shadow_card_hover'    => '0 4px 12px rgba(33, 24, 17, 0.16)',

			// Email palette — warm ivory to match the brand.
			'email_page_bg'        => '#F6F0E6',
			'email_card_bg'        => '#FFFFFF',
			'email_header_bg'      => '#392719',
			'email_accent'         => '#8C493A',
			'email_accent_2'       => '#C99A58',
			'email_body_text'      => '#241B15',
			'email_divider'        => '#DFD0BC',
			'email_muted'          => '#6e5f52',
		);
	}
}
