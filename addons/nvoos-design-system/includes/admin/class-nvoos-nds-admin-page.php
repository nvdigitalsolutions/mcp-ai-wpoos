<?php
/**
 * NV oOS Design System — Admin Settings Page
 *
 * @package NV_oOS_Design_System
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the admin settings page for the NV oOS Design System.
 *
 * The page lives under Settings → Design System and provides two tabs:
 *   - Tokens: visual token editor (colour pickers, range sliders), preset
 *     selector, @property toggle, legacy-alias toggle, DTCG export, preview.
 *   - Emails: template picker, per-template settings, AI generation,
 *     test send, import/export surfaces.
 *
 * @since 0.2.0
 */
class NV_oOS_Design_System_Admin_Page {

	/**
	 * Token registry instance.
	 *
	 * @var NV_oOS_Design_System_Token_Registry
	 */
	private $registry;

	/**
	 * Registered presets for the preset selector.
	 *
	 * @var array<string, string>
	 */
	private $presets;

	/**
	 * Human-readable group labels.
	 *
	 * @var array<string, string>
	 */
	private $group_labels;

	/**
	 * Constructor.
	 *
	 * @param NV_oOS_Design_System_Token_Registry $registry Token registry.
	 */
	public function __construct( $registry ) {
		$this->registry = $registry;

		$this->presets = array(
			'NV_oOS_Design_System_Preset_Minimal'      => __( 'Minimal (Default)', 'nvoos-design-system' ),
			'NV_oOS_Design_System_Preset_Ecommerce'    => __( 'Ecommerce', 'nvoos-design-system' ),
			'NV_oOS_Design_System_Preset_Directory'    => __( 'Directory', 'nvoos-design-system' ),
			'NV_oOS_Design_System_Preset_Misk_Example' => __( 'Misk Example (Reference)', 'nvoos-design-system' ),
		);

		$this->group_labels = array(
			'colors'      => __( 'Colors', 'nvoos-design-system' ),
			'typography'  => __( 'Typography', 'nvoos-design-system' ),
			'spacing'     => __( 'Spacing', 'nvoos-design-system' ),
			'borders'     => __( 'Borders', 'nvoos-design-system' ),
			'shadows'     => __( 'Shadows', 'nvoos-design-system' ),
			'sizing'      => __( 'Sizing', 'nvoos-design-system' ),
			'transitions' => __( 'Transitions', 'nvoos-design-system' ),
			'emails'      => __( 'Email', 'nvoos-design-system' ),
		);
	}

	/**
	 * Register the admin menu page.
	 *
	 * @return void
	 */
	public function register() {
		add_options_page(
			__( 'NV oOS Design System', 'nvoos-design-system' ),
			__( 'Design System', 'nvoos-design-system' ),
			'manage_options',
			'nvoos-nds-settings',
			array( $this, 'render' )
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render() {
		// Process form submissions before any output.
		$this->maybe_handle_post();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab selection is a read-only UI state.
		$tab = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'tokens';
		if ( ! in_array( $tab, array( 'tokens', 'emails', 'brand' ), true ) ) {
			$tab = 'tokens';
		}

		?>
		<div class="wrap nvoos-nds-wrap">
			<h1><?php echo esc_html__( 'NV oOS Design System', 'nvoos-design-system' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'One source of truth for your brand tokens — CSS, Global Styles and email templates. Optional styling integrations for JetEngine, JetSmartFilters, JetFormBuilder, and Elementor.', 'nvoos-design-system' ); ?>
			</p>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=nvoos-nds-settings&tab=tokens' ) ); ?>"
					class="nav-tab <?php echo 'tokens' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Tokens', 'nvoos-design-system' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=nvoos-nds-settings&tab=emails' ) ); ?>"
					class="nav-tab <?php echo 'emails' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Emails', 'nvoos-design-system' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=nvoos-nds-settings&tab=brand' ) ); ?>"
					class="nav-tab <?php echo 'brand' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Brand', 'nvoos-design-system' ); ?>
				</a>
			</nav>

			<hr class="wp-header-end">

			<?php $this->render_notices(); ?>

			<?php if ( 'emails' === $tab ) : ?>
				<?php
				$email_admin = new NV_oOS_Design_System_Email_Admin();
				$email_admin->render();
				?>
			<?php elseif ( 'brand' === $tab ) : ?>
				<?php $this->render_brand_tab(); ?>
			<?php else : ?>
				<?php $this->render_tokens_tab(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the Tokens tab.
	 *
	 * @return void
	 */
	private function render_tokens_tab() {
		$grouped  = $this->registry->get_grouped();
		$css_vars = $this->get_css_preview();
		?>
		<div class="nvoos-nds-layout">
			<div class="nvoos-nds-main">
				<form method="post" action="" id="nvoos-nds-form">
					<?php wp_nonce_field( 'nvoos_nds_save', 'nvoos_nds_nonce' ); ?>

					<?php $this->render_preset_selector(); ?>

					<?php $this->render_settings_bar(); ?>

					<?php
					foreach ( $this->group_labels as $group_key => $group_label ) {
						if ( isset( $grouped[ $group_key ] ) ) {
							$this->render_group_section( $group_key, $group_label, $grouped[ $group_key ] );
						}
					}
					?>

					<?php submit_button( __( 'Save Changes', 'nvoos-design-system' ) ); ?>
				</form>
			</div>

			<div class="nvoos-nds-sidebar">
				<?php $this->render_preview_pane( $css_vars ); ?>
				<?php $this->render_contrast_section(); ?>
				<?php $this->render_export_section(); ?>
				<?php $this->render_import_section(); ?>
			</div>
		</div>
		<?php $this->render_checkout_upsell(); ?>
		<?php
	}

	/**
	 * Render the NV oOS Complete upsell card.
	 *
	 * Shown only while the Complete bundle is not active, pointing users at
	 * the AI features they can unlock. The "Get NV oOS Complete" button opens
	 * the checkout modal (assets/admin/nvoos-nds-checkout.js) which talks to
	 * the vendor checkout API — no Stripe keys live in this plugin.
	 *
	 * @since 1.0.3
	 *
	 * @return void
	 */
	private function render_checkout_upsell() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! class_exists( 'NV_oOS_Design_System_Checkout_Installer' ) ) {
			return;
		}
		if ( NV_oOS_Design_System_Checkout_Installer::is_bundle_active() ) {
			return;
		}
		?>
		<div class="nvoos-nds-upsell-card" style="background:#f0f6fc;border:1px solid #c5d9ed;border-left:4px solid #0073aa;padding:12px 16px;margin-top:16px;max-width:700px;">
			<p style="margin:0 0 8px;">
				<strong><?php esc_html_e( 'Unlock AI-powered features', 'nvoos-design-system' ); ?></strong>
			</p>
			<p style="margin:0 0 8px;">
				<?php esc_html_e( 'Install the NV oOS Complete bundle to enable semantic extraction, AI chat, embeddings, and agent memory for your design tokens and email templates. Supports 13 AI providers with a single API key.', 'nvoos-design-system' ); ?>
			</p>
			<p style="margin:0;">
				<button type="button" class="button button-primary nvoos-design-system-buy-complete">
					<?php esc_html_e( 'Get NV oOS Complete', 'nvoos-design-system' ); ?>
				</button>
				<a href="https://github.com/nvdigitalsolutions/mcp-ai-wpoos" class="button button-link" target="_blank" rel="noopener">
					<?php esc_html_e( 'Learn more', 'nvoos-design-system' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	// -----------------------------------------------------------------------
	// Section renderers.
	// -----------------------------------------------------------------------

	/**
	 * Render the preset selector dropdown.
	 *
	 * @return void
	 */
	private function render_preset_selector() {
		?>
		<div class="nvoos-nds-preset-bar">
			<label for="nvoos-nds-preset">
				<?php esc_html_e( 'Apply Preset:', 'nvoos-design-system' ); ?>
			</label>
			<select name="nvoos_nds_preset" id="nvoos-nds-preset">
				<option value=""><?php esc_html_e( '— Select a preset —', 'nvoos-design-system' ); ?></option>
				<?php foreach ( $this->presets as $class => $label ) : ?>
					<option value="<?php echo esc_attr( $class ); ?>">
						<?php echo esc_html( $label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<button type="submit" name="nvoos_nds_action" value="apply_preset" class="button">
				<?php esc_html_e( 'Apply', 'nvoos-design-system' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Render the settings bar (@property toggle, legacy aliases, DTCG export).
	 *
	 * @return void
	 */
	private function render_settings_bar() {
		$typed_enabled  = NV_oOS_Design_System_Plugin::is_typed_properties_enabled();
		$global_styles  = (bool) get_option( NV_oOS_Design_System_Global_Styles::OPTION_KEY, false );
		$dtcg_url       = wp_nonce_url(
			admin_url( 'admin-post.php?action=nvoos_nds_export_dtcg' ),
			'nvoos_nds_dtcg_export',
			'nvoos_nds_dtcg_nonce'
		);
		$theme_json_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=nvoos_nds_export_theme_json' ),
			'nvoos_nds_export_theme_json',
			'nvoos_nds_theme_json_nonce'
		);
		?>
		<div class="nvoos-nds-settings-bar">
			<div class="nvoos-nds-settings-row">
				<label for="nvoos-nds-typed-props">
					<input
						type="checkbox"
						name="nvoos_nds_use_typed_properties"
						id="nvoos-nds-typed-props"
						value="1"
						<?php checked( $typed_enabled ); ?>
					>
					<?php esc_html_e( 'Generate typed CSS custom properties (@property)', 'nvoos-design-system' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Enables browser type-checking, DevTools colour pickers, and animatable tokens. Requires modern browser support (Chrome 85+, Firefox 128+, Safari 16.4+).', 'nvoos-design-system' ); ?>
				</p>
			</div>

			<div class="nvoos-nds-settings-row">
				<label for="nvoos-nds-global-styles">
					<input
						type="checkbox"
						name="nvoos_nds_global_styles"
						id="nvoos-nds-global-styles"
						value="1"
						<?php checked( $global_styles ); ?>
					>
					<?php esc_html_e( 'Publish tokens to Global Styles (theme.json)', 'nvoos-design-system' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Adds the palette, font sizes, font families, spacing and shadows to the block editor’s Global Styles. The bridge runs in memory and never writes theme files. Requires WordPress 6.1+; schema v3 on 6.6+.', 'nvoos-design-system' ); ?>
				</p>
			</div>

			<div class="nvoos-nds-settings-row">
				<a href="<?php echo esc_url( $dtcg_url ); ?>" class="button">
					<?php esc_html_e( 'Export as DTCG (Design Tokens JSON)', 'nvoos-design-system' ); ?>
				</a>
				<a href="<?php echo esc_url( $theme_json_url ); ?>" class="button">
					<?php esc_html_e( 'Download theme.json partial', 'nvoos-design-system' ); ?>
				</a>
				<p class="description">
					<?php esc_html_e( 'DTCG 2025.10 is compatible with Tokens Studio for Figma, Style Dictionary, and Terrazzo.', 'nvoos-design-system' ); ?>
				</p>
			</div>

			<div class="nvoos-nds-settings-row">
				<label for="nvoos-nds-mcp-enabled">
					<input
						type="checkbox"
						name="nvoos_nds_mcp_enabled"
						id="nvoos-nds-mcp-enabled"
						value="1"
						<?php checked( $this->mcp_enabled() ); ?>
					>
					<?php esc_html_e( 'Publish the read-only MCP endpoint (/mcp)', 'nvoos-design-system' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Exposes a standalone MCP endpoint at /mcp plus discovery documents at /.well-known/mcp. External MCP clients can list tokens and run the contrast audit. Read-only by default.', 'nvoos-design-system' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a token group section with input fields.
	 *
	 * @param string                                         $group_key   Group identifier.
	 * @param string                                         $group_label Human-readable label.
	 * @param array<string, NV_oOS_Design_System_Data_Token> $tokens      Tokens in this group.
	 * @return void
	 */
	private function render_group_section( $group_key, $group_label, $tokens ) {
		?>
		<div class="nvoos-nds-group" data-group="<?php echo esc_attr( $group_key ); ?>">
			<h2 class="nvoos-nds-group-title">
				<?php echo esc_html( $group_label ); ?>
			</h2>
			<table class="form-table nvoos-nds-tokens-table">
				<tbody>
					<?php foreach ( $tokens as $token ) : ?>
						<tr class="nvoos-nds-token-row" data-token-id="<?php echo esc_attr( $token->id ); ?>">
							<th scope="row">
								<label for="nvoos-nds-<?php echo esc_attr( $token->id ); ?>">
									<?php echo esc_html( $token->label ); ?>
								</label>
								<?php if ( $token->description ) : ?>
									<p class="description">
										<?php echo esc_html( $token->description ); ?>
									</p>
								<?php endif; ?>
							</th>
							<td>
								<?php $this->render_token_input( $token ); ?>
								<code class="nvoos-nds-css-var">
									<?php echo esc_html( $token->css_var() ); ?>
								</code>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render the appropriate input for a token's type.
	 *
	 * @param NV_oOS_Design_System_Data_Token $token Token definition.
	 * @return void
	 */
	private function render_token_input( $token ) {
		$name  = 'nvoos_nds_tokens[' . esc_attr( $token->id ) . ']';
		$value = esc_attr( $token->value );
		$id    = 'nvoos-nds-' . esc_attr( $token->id );

		switch ( $token->type ) {
			case 'color':
				printf(
					'<input type="color" name="%s" id="%s" value="%s" class="nvoos-nds-color-picker" data-default="%s">',
					esc_attr( $name ),
					esc_attr( $id ),
					esc_attr( $value ),
					esc_attr( $token->default )
				);
				break;

			case 'size':
			case 'font':
			case 'shadow':
			case 'transition':
			default:
				printf(
					'<input type="text" name="%s" id="%s" value="%s" class="regular-text nvoos-nds-text-input" data-default="%s">',
					esc_attr( $name ),
					esc_attr( $id ),
					esc_attr( $value ),
					esc_attr( $token->default )
				);
				break;
		}

		// Reset to default link.
		if ( $token->is_modified() ) {
			printf(
				' <button type="button" class="button button-small nvoos-nds-reset-token" data-target="%s" data-default="%s">%s</button>',
				esc_attr( $id ),
				esc_attr( $token->default ),
				esc_html__( 'Reset', 'nvoos-design-system' )
			);
		}
	}

	/**
	 * Render the live preview pane.
	 *
	 * @param string $css_vars The compiled CSS block (for display).
	 * @return void
	 */
	private function render_preview_pane( $css_vars ) {
		?>
		<div class="nvoos-nds-preview-pane postbox">
			<div class="postbox-header">
				<h2><?php esc_html_e( 'Live Preview', 'nvoos-design-system' ); ?></h2>
			</div>
			<div class="inside">
				<div class="nvoos-nds-preview-sample">
					<div class="nds-preview-card">
						<div class="nds-preview-card-image"></div>
						<div class="nds-preview-card-body">
							<span class="nds-preview-card-category">Category</span>
							<h3 class="nds-preview-card-title">Sample Product</h3>
							<div class="nds-preview-card-meta">Location • In Stock</div>
							<div class="nds-preview-card-price">$99.00</div>
						</div>
					</div>

					<div class="nds-preview-filter-bar">
						<span class="nds-preview-filter-pill active">All</span>
						<span class="nds-preview-filter-pill">Option A</span>
						<span class="nds-preview-filter-pill">Option B</span>
					</div>
				</div>

				<h3><?php esc_html_e( 'Generated CSS', 'nvoos-design-system' ); ?></h3>
				<pre class="nvoos-nds-css-output"><code><?php echo esc_html( $css_vars ); ?></code></pre>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the WCAG contrast audit for the current token set.
	 *
	 * @return void
	 */
	private function render_contrast_section() {
		$tokens = $this->registry->get_all();
		$pairs  = NV_oOS_Design_System_Contrast_Auditor::audit_pairs(
			NV_oOS_Design_System_Contrast_Auditor::derive_pairs( $tokens )
		);
		?>
		<div class="nvoos-nds-contrast postbox">
			<div class="postbox-header">
				<h2><?php esc_html_e( 'Contrast Audit (WCAG 2.2)', 'nvoos-design-system' ); ?></h2>
			</div>
			<div class="inside">
				<p class="description">
					<?php esc_html_e( 'Text pairs need 4.5:1; large text, borders and focus rings need 3:1. Custom-property values are reported as unresolved rather than guessed.', 'nvoos-design-system' ); ?>
				</p>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Pair', 'nvoos-design-system' ); ?></th>
							<th><?php esc_html_e( 'Ratio', 'nvoos-design-system' ); ?></th>
							<th><?php esc_html_e( 'Required', 'nvoos-design-system' ); ?></th>
							<th><?php esc_html_e( 'Result', 'nvoos-design-system' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $pairs as $pair ) : ?>
							<tr>
								<td><?php echo esc_html( $pair['label'] ); ?></td>
								<td><?php echo null === $pair['ratio'] ? '—' : esc_html( number_format_i18n( (float) $pair['ratio'], 2 ) . ':1' ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (float) $pair['required'], 1 ) . ':1' ); ?></td>
								<td>
									<?php if ( null === $pair['ratio'] ) : ?>
										<span class="description"><?php esc_html_e( 'Unresolved', 'nvoos-design-system' ); ?></span>
									<?php elseif ( $pair['pass'] ) : ?>
										<strong style="color:#0a7f3f"><?php esc_html_e( 'Pass', 'nvoos-design-system' ); ?></strong>
									<?php else : ?>
										<strong style="color:#b32d2e"><?php esc_html_e( 'Fail', 'nvoos-design-system' ); ?></strong>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Brand tab.
	 *
	 * @return void
	 */
	private function render_brand_tab() {
		$brand     = NV_oOS_Design_System_Brand_Kit::get();
		$brand_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=nvoos_nds_export_brand' ),
			'nvoos_nds_export_brand',
			'nvoos_nds_brand_nonce'
		);
		$guide_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=nvoos_nds_export_guide' ),
			'nvoos_nds_export_guide',
			'nvoos_nds_brand_nonce'
		);
		?>
		<div class="nvoos-nds-brand-tab">
			<?php if ( isset( $_GET['nds_brand_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Brand kit saved.', 'nvoos-design-system' ); ?></p></div>
			<?php endif; ?>

			<div class="nvoos-nds-layout">
				<div class="nvoos-nds-main">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="nvoos_nds_brand">
						<?php wp_nonce_field( 'nvoos_nds_brand', 'nvoos_nds_brand_nonce' ); ?>

						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="nds-brand-name"><?php esc_html_e( 'Brand name', 'nvoos-design-system' ); ?></label></th>
								<td><input type="text" class="regular-text" id="nds-brand-name" name="nvoos_nds_brand[name]" value="<?php echo esc_attr( $brand['name'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-tagline"><?php esc_html_e( 'Tagline', 'nvoos-design-system' ); ?></label></th>
								<td><input type="text" class="regular-text" id="nds-brand-tagline" name="nvoos_nds_brand[tagline]" value="<?php echo esc_attr( $brand['tagline'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-sub"><?php esc_html_e( 'Sub-brand', 'nvoos-design-system' ); ?></label></th>
								<td><input type="text" class="regular-text" id="nds-brand-sub" name="nvoos_nds_brand[sub_brand]" value="<?php echo esc_attr( $brand['sub_brand'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-email"><?php esc_html_e( 'Contact email', 'nvoos-design-system' ); ?></label></th>
								<td><input type="email" class="regular-text" id="nds-brand-email" name="nvoos_nds_brand[contact_email]" value="<?php echo esc_attr( $brand['contact_email'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-logo"><?php esc_html_e( 'Logo URL (light)', 'nvoos-design-system' ); ?></label></th>
								<td><input type="url" class="regular-text" id="nds-brand-logo" name="nvoos_nds_brand[logo_url]" value="<?php echo esc_attr( $brand['logo_url'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-logo-dark"><?php esc_html_e( 'Logo URL (dark)', 'nvoos-design-system' ); ?></label></th>
								<td><input type="url" class="regular-text" id="nds-brand-logo-dark" name="nvoos_nds_brand[logo_dark_url]" value="<?php echo esc_attr( $brand['logo_dark_url'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-icon"><?php esc_html_e( 'Icon URL', 'nvoos-design-system' ); ?></label></th>
								<td><input type="url" class="regular-text" id="nds-brand-icon" name="nvoos_nds_brand[icon_url]" value="<?php echo esc_attr( $brand['icon_url'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-favicon"><?php esc_html_e( 'Favicon URL', 'nvoos-design-system' ); ?></label></th>
								<td><input type="url" class="regular-text" id="nds-brand-favicon" name="nvoos_nds_brand[favicon_url]" value="<?php echo esc_attr( $brand['favicon_url'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-voice"><?php esc_html_e( 'Brand voice', 'nvoos-design-system' ); ?></label></th>
								<td><textarea class="large-text" rows="4" id="nds-brand-voice" name="nvoos_nds_brand[voice]"><?php echo esc_textarea( $brand['voice'] ); ?></textarea></td>
							</tr>
							<tr>
								<th scope="row"><label for="nds-brand-social"><?php esc_html_e( 'Social links', 'nvoos-design-system' ); ?></label></th>
								<td><textarea class="large-text" rows="4" id="nds-brand-social" name="nvoos_nds_brand[social]"><?php echo esc_textarea( implode( "\n", (array) $brand['social'] ) ); ?></textarea><p class="description"><?php esc_html_e( 'One URL per line.', 'nvoos-design-system' ); ?></p></td>
							</tr>
						</table>

						<?php submit_button( __( 'Save Brand Kit', 'nvoos-design-system' ) ); ?>
					</form>
				</div>

				<div class="nvoos-nds-sidebar">
					<div class="postbox">
						<div class="postbox-header"><h2><?php esc_html_e( 'Export', 'nvoos-design-system' ); ?></h2></div>
						<div class="inside">
							<p class="description"><?php esc_html_e( 'The brand kit bundles identity, tokens, the theme.json partial and the active email template.', 'nvoos-design-system' ); ?></p>
							<p><a class="button" href="<?php echo esc_url( $brand_url ); ?>"><?php esc_html_e( 'Download brand kit (JSON)', 'nvoos-design-system' ); ?></a></p>
							<p><a class="button" href="<?php echo esc_url( $guide_url ); ?>"><?php esc_html_e( 'Download brand guide (HTML)', 'nvoos-design-system' ); ?></a></p>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the export section (JSON + DTCG download).
	 *
	 * @return void
	 */
	private function render_export_section() {
		$export_json = wp_json_encode( $this->registry->get_values_map(), JSON_PRETTY_PRINT );
		$dtcg_url    = wp_nonce_url(
			admin_url( 'admin-post.php?action=nvoos_nds_export_dtcg' ),
			'nvoos_nds_dtcg_export',
			'nvoos_nds_dtcg_nonce'
		);
		?>
		<div class="nvoos-nds-export postbox">
			<div class="postbox-header">
				<h2><?php esc_html_e( 'Export Tokens', 'nvoos-design-system' ); ?></h2>
			</div>
			<div class="inside">
				<p class="description">
					<?php esc_html_e( 'Copy the JSON below to back up your configuration, or download in DTCG format for use with Figma and Style Dictionary.', 'nvoos-design-system' ); ?>
				</p>
				<textarea readonly rows="8" class="large-text code" id="nvoos-nds-export-json"><?php echo esc_textarea( $export_json ); ?></textarea>
				<p>
					<button type="button" class="button" id="nvoos-nds-copy-export">
						<?php esc_html_e( 'Copy to Clipboard', 'nvoos-design-system' ); ?>
					</button>
					<a href="<?php echo esc_url( $dtcg_url ); ?>" class="button">
						<?php esc_html_e( 'Download DTCG', 'nvoos-design-system' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the DTCG import section.
	 *
	 * Shows the paste form plus the report left behind by
	 * NV_oOS_Design_System_Plugin::handle_dtcg_import() (imported count,
	 * skipped tokens, and errors).
	 *
	 * @return void
	 */
	private function render_import_section() {
		$import_url = admin_url( 'admin-post.php?action=nvoos_nds_import_dtcg' );
		$report     = NV_oOS_Design_System_Plugin::consume_import_report();
		?>
		<div class="nvoos-nds-import postbox">
			<div class="postbox-header">
				<h2><?php esc_html_e( 'Import Tokens (DTCG)', 'nvoos-design-system' ); ?></h2>
			</div>
			<div class="inside">
				<p class="description">
					<?php esc_html_e( 'Paste a DTCG JSON document (from the exporter above or the ADS nds_export tool) to restore token values. The import is all-or-nothing: if any token fails validation, no token is changed.', 'nvoos-design-system' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( $import_url ); ?>">
					<?php wp_nonce_field( 'nvoos_nds_dtcg_import', 'nvoos_nds_dtcg_nonce' ); ?>
					<textarea name="nds_dtcg_json" rows="8" class="large-text code"
						placeholder="<?php esc_attr_e( '{"colors":{"color_accent":{"$type":"color","$value":"#8b9f48"}}}', 'nvoos-design-system' ); ?>"></textarea>
					<p>
						<?php submit_button( __( 'Import DTCG', 'nvoos-design-system' ), 'secondary', 'nvoos_nds_import_submit', false ); ?>
					</p>
				</form>
				<?php
				if ( null !== $report ) {
					$this->render_import_report( $report );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a DTCG import report.
	 *
	 * @param array $report Report produced by NV_oOS_Design_System_DTCG_Importer.
	 * @return void
	 */
	private function render_import_report( $report ) {
		$imported = isset( $report['imported'] ) && is_array( $report['imported'] ) ? $report['imported'] : array();
		$skipped  = isset( $report['skipped'] ) && is_array( $report['skipped'] ) ? $report['skipped'] : array();
		$errors   = isset( $report['errors'] ) && is_array( $report['errors'] ) ? $report['errors'] : array();
		?>
		<div class="nvoos-nds-import-report">
			<?php if ( ! empty( $errors ) ) : ?>
				<div class="notice notice-error inline">
					<p><?php esc_html_e( 'Import failed — no tokens were applied.', 'nvoos-design-system' ); ?></p>
					<ul>
						<?php foreach ( $errors as $error ) : ?>
							<li><?php echo esc_html( $error ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php elseif ( ! empty( $imported ) ) : ?>
				<div class="notice notice-success inline">
					<p>
						<?php
						printf(
							/* translators: %d: number of imported tokens */
							esc_html( _n( 'Imported %d token.', 'Imported %d tokens.', count( $imported ), 'nvoos-design-system' ) ),
							(int) count( $imported )
						);
						?>
					</p>
				</div>
			<?php else : ?>
				<div class="notice notice-info inline">
					<p><?php esc_html_e( 'No tokens were imported.', 'nvoos-design-system' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $skipped ) ) : ?>
				<p class="description"><?php esc_html_e( 'Skipped (unknown tokens):', 'nvoos-design-system' ); ?></p>
				<ul>
					<?php foreach ( $skipped as $skip ) : ?>
						<li><?php echo esc_html( isset( $skip['id'] ) ? $skip['id'] : '' ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	// -----------------------------------------------------------------------
	// Form handling.
	// -----------------------------------------------------------------------

	/**
	 * Process form submissions.
	 *
	 * @return void
	 */
	private function maybe_handle_post() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		if ( ! isset( $_POST['nvoos_nds_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nvoos_nds_nonce'] ) ), 'nvoos_nds_save' ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'nvoos-design-system' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nvoos-design-system' ) );
		}

		// Always process the toggles (checkbox state).
		$this->handle_settings_save();

		$action = isset( $_POST['nvoos_nds_action'] ) ? sanitize_text_field( wp_unslash( $_POST['nvoos_nds_action'] ) ) : '';

		switch ( $action ) {
			case 'apply_preset':
				$this->handle_apply_preset();
				break;

			default:
				$this->handle_save_tokens();
				break;
		}
	}

	/**
	 * Handle the @property toggle and other non-token settings.
	 *
	 * @return void
	 */
	private function handle_settings_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in maybe_handle_post.
		$typed = isset( $_POST['nvoos_nds_use_typed_properties'] ) ? 1 : 0;
		update_option( NV_oOS_Design_System_Plugin::TYPED_PROPERTY_KEY, $typed, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in maybe_handle_post.
		$global_styles = isset( $_POST['nvoos_nds_global_styles'] ) ? 1 : 0;
		update_option( NV_oOS_Design_System_Global_Styles::OPTION_KEY, $global_styles, false );

		// MCP endpoint toggle (stored in the main settings option).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in maybe_handle_post.
		$mcp                     = isset( $_POST['nvoos_nds_mcp_enabled'] ) ? 1 : 0;
		$settings                = get_option( NV_oOS_Design_System_Plugin::OPTION_KEY, array() );
		$settings                = is_array( $settings ) ? $settings : array();
		$settings['mcp_enabled'] = $mcp;
		update_option( NV_oOS_Design_System_Plugin::OPTION_KEY, $settings, false );

		NV_oOS_Design_System_Plugin::reset_css_generator();
		delete_transient( NV_oOS_Design_System_Plugin::CSS_CACHE_KEY );
	}

	/**
	 * Whether the MCP endpoint is enabled (default on when never toggled).
	 *
	 * @return bool
	 */
	private function mcp_enabled() {
		$settings = get_option( NV_oOS_Design_System_Plugin::OPTION_KEY, array() );
		return ! isset( $settings['mcp_enabled'] ) || ! empty( $settings['mcp_enabled'] );
	}

	/**
	 * Handle preset application.
	 *
	 * @return void
	 */
	private function handle_apply_preset() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in maybe_handle_post.
		$class = isset( $_POST['nvoos_nds_preset'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- same as above.
			? sanitize_text_field( wp_unslash( $_POST['nvoos_nds_preset'] ) )
			: '';

		if ( ! isset( $this->presets[ $class ] ) ) {
			add_settings_error(
				'nvoos_nds',
				'invalid_preset',
				__( 'Invalid preset selected.', 'nvoos-design-system' ),
				'error'
			);
			return;
		}

		$this->registry->apply_preset( $class );
		$this->registry->save();

		add_settings_error(
			'nvoos_nds',
			'preset_applied',
			sprintf(
				/* translators: %s: preset name */
				__( 'Preset "%s" applied successfully.', 'nvoos-design-system' ),
				$this->presets[ $class ]
			),
			'success'
		);
	}

	/**
	 * Handle token value save.
	 *
	 * @return void
	 */
	private function handle_save_tokens() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in maybe_handle_post.
		if ( ! isset( $_POST['nvoos_nds_tokens'] ) || ! is_array( $_POST['nvoos_nds_tokens'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- values sanitised per-token in Token_Registry.
		$raw     = wp_unslash( $_POST['nvoos_nds_tokens'] );
		$updated = $this->registry->set_all( $raw );
		$this->registry->save();

		if ( $updated > 0 ) {
			add_settings_error(
				'nvoos_nds',
				'tokens_saved',
				sprintf(
					/* translators: %d: number of tokens updated */
					_n(
						'%d token updated.',
						'%d tokens updated.',
						$updated,
						'nvoos-design-system'
					),
					$updated
				),
				'success'
			);
		}
	}

	// -----------------------------------------------------------------------
	// Utility.
	// -----------------------------------------------------------------------

	/**
	 * Render any queued admin notices.
	 *
	 * @return void
	 */
	private function render_notices() {
		// Same-request notices (form posts handled on this page load).
		settings_errors();

		// Notices carried across an admin-post.php redirect.
		foreach ( NV_oOS_Design_System_Plugin::consume_admin_notices() as $notice ) {
			$type    = isset( $notice['type'] ) ? (string) $notice['type'] : 'info';
			$type    = in_array( $type, array( 'error', 'success', 'warning', 'info', 'updated' ), true ) ? $type : 'info';
			$type    = 'updated' === $type ? 'success' : $type;
			$message = isset( $notice['message'] ) ? (string) $notice['message'] : '';

			if ( '' === $message ) {
				continue;
			}

			if ( function_exists( 'wp_admin_notice' ) ) {
				wp_admin_notice(
					$message,
					array(
						'type'        => $type,
						'dismissible' => true,
					)
				);
				continue;
			}

			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $type ),
				esc_html( $message )
			);
		}
	}

	/**
	 * Get a compact CSS string for the preview pane.
	 *
	 * @return string
	 */
	private function get_css_preview() {
		$generator = NV_oOS_Design_System_Plugin::css_generator();
		$css       = $generator->generate();

		// Pretty-print for the code view.
		$css = str_replace( ';', ";\n  ", $css );
		$css = str_replace( '{', "{\n  ", $css );
		$css = str_replace( '}', "}\n", $css );

		return $css;
	}
}
