<?php
/**
 * Onboarding Wizard V2.
 *
 * The outcome-first onboarding flow: Site Brief, recommendation, connection,
 * configure and consent, verification, and first win.
 *
 * @package WP_MCP_AI
 * @since   1.2.34
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Wizard_V2' ) ) {

	/**
	 * Six-step onboarding controller.
	 */
	class WP_MCP_AI_Onboarding_Wizard_V2 {

		/**
		 * State option.
		 */
		const STATE_OPTION = 'wp_mcp_ai_onboarding_state';

		/**
		 * Seeded assistants option.
		 */
		const SEEDED_OPTION = 'wp_mcp_ai_onboarding_seeded';

		/**
		 * Snapshot option for rollback.
		 */
		const SNAPSHOT_OPTION = 'wp_mcp_ai_onboarding_snapshot';

		/**
		 * First-win option.
		 */
		const FIRST_WIN_OPTION = 'wp_mcp_ai_onboarding_first_win';

		/**
		 * AJAX nonce action.
		 */
		const NONCE = 'wp_mcp_ai_onboarding_v2';

		/**
		 * Number of v2 steps.
		 */
		const STEPS = 6;

		/**
		 * Parent wizard controller.
		 *
		 * @var WP_MCP_AI_Onboarding_Wizard
		 */
		private $wizard;

		/**
		 * Constructor.
		 *
		 * @param WP_MCP_AI_Onboarding_Wizard|null $wizard Parent wizard.
		 */
		public function __construct( $wizard = null ) {
			$this->wizard = $wizard;

			add_action( 'wp_ajax_wp_mcp_ai_onboarding_profile', array( $this, 'ajax_build_profile' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_select_blueprint', array( $this, 'ajax_select_blueprint' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_cloud_start', array( $this, 'ajax_cloud_start' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_cloud_poll', array( $this, 'ajax_cloud_poll' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_cloud_key', array( $this, 'ajax_cloud_key' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_cloud_disconnect', array( $this, 'ajax_cloud_disconnect' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_probe', array( $this, 'ajax_probe' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_apply', array( $this, 'ajax_apply' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_verify', array( $this, 'ajax_verify' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_first_win', array( $this, 'ajax_first_win' ) );
			add_action( 'wp_ajax_wp_mcp_ai_onboarding_rollback', array( $this, 'ajax_rollback' ) );

			add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
			add_action( 'wp_mcp_ai_onboarding_cost_alert_check', array( 'WP_MCP_AI_Onboarding_Pricing', 'check_alerts' ) );
			add_filter( 'wp_mcp_ai_cost_tracker_monthly_cap', array( 'WP_MCP_AI_Onboarding_Pricing', 'filter_monthly_cap' ) );

			WP_MCP_AI_Onboarding_Pricing::schedule_alerts();
		}

		/**
		 * Render the v2 wizard page.
		 *
		 * @return void
		 */
		public function render_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'mcp-ai-wpoos' ) );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only step navigation.
			$step = isset( $_GET['step'] ) ? absint( wp_unslash( $_GET['step'] ) ) : 1;
			$step = max( 1, min( self::STEPS, $step ) );

			$state = $this->get_state();
			if ( $step > 1 && empty( $state['profile_built'] ) ) {
				$step = 1;
			}

			?>
			<div class="wrap wp-mcp-ai-wizard-wrap wp-mcp-ai-wizard-v2">
				<?php $this->render_header( $step ); ?>
				<div class="wp-mcp-ai-v2-body">
					<?php
					switch ( $step ) {
						case 1:
							$this->render_step_brief();
							break;
						case 2:
							$this->render_step_recommendation();
							break;
						case 3:
							$this->render_step_connection();
							break;
						case 4:
							$this->render_step_configure();
							break;
						case 5:
							$this->render_step_verify();
							break;
						case 6:
							$this->render_step_launch();
							break;
					}
					?>
				</div>
				<?php $this->render_footer( $step ); ?>
			</div>
			<?php
		}

		/**
		 * Render the v2 header.
		 *
		 * @param int $current_step Current step.
		 * @return void
		 */
		private function render_header( $current_step ) {
			$steps = array(
				1 => __( 'Brief', 'mcp-ai-wpoos' ),
				2 => __( 'Setup', 'mcp-ai-wpoos' ),
				3 => __( 'Connect', 'mcp-ai-wpoos' ),
				4 => __( 'Review', 'mcp-ai-wpoos' ),
				5 => __( 'Verify', 'mcp-ai-wpoos' ),
				6 => __( 'Launch', 'mcp-ai-wpoos' ),
			);

			$dashboard_url = admin_url( 'admin.php?page=wp-mcp-ai-dashboard' );
			?>
			<div class="wp-mcp-ai-v2-header">
				<div class="wp-mcp-ai-wizard-logo">
					<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
					<span class="wp-mcp-ai-wizard-brand"><?php esc_html_e( 'NV oOS Setup', 'mcp-ai-wpoos' ); ?></span>
				</div>

				<nav class="wp-mcp-ai-wizard-steps" aria-label="<?php esc_attr_e( 'Setup progress', 'mcp-ai-wpoos' ); ?>">
					<ol class="wp-mcp-ai-wizard-steps-list">
						<?php foreach ( $steps as $num => $label ) : ?>
							<li class="wp-mcp-ai-wizard-step <?php echo esc_attr( $num < $current_step ? 'is-complete' : ( $num === $current_step ? 'is-active' : 'is-pending' ) ); ?>"
								<?php echo $num === $current_step ? 'aria-current="step"' : ''; ?>>
								<span class="wp-mcp-ai-wizard-step-indicator" aria-hidden="true">
									<?php if ( $num < $current_step ) : ?>
										<span class="dashicons dashicons-yes"></span>
									<?php else : ?>
										<?php echo esc_html( $num ); ?>
									<?php endif; ?>
								</span>
								<span class="wp-mcp-ai-wizard-step-label"><?php echo esc_html( $label ); ?></span>
							</li>
						<?php endforeach; ?>
					</ol>
				</nav>

				<div class="wp-mcp-ai-v2-header-actions">
					<span class="wp-mcp-ai-v2-time"><?php esc_html_e( 'About 3 minutes left', 'mcp-ai-wpoos' ); ?></span>
					<a href="<?php echo esc_url( $dashboard_url ); ?>" class="wp-mcp-ai-wizard-skip">
						<?php esc_html_e( 'Save & exit', 'mcp-ai-wpoos' ); ?>
					</a>
				</div>
			</div>
			<?php
		}

		/**
		 * Render the v2 footer.
		 *
		 * @param int $current_step Current step.
		 * @return void
		 */
		private function render_footer( $current_step ) {
			$back_url = $current_step > 1 ? $this->wizard_url( $current_step - 1 ) : '';
			?>
			<div class="wp-mcp-ai-v2-footer">
				<?php if ( $back_url ) : ?>
					<a href="<?php echo esc_url( $back_url ); ?>" class="button button-secondary">
						&larr; <?php esc_html_e( 'Back', 'mcp-ai-wpoos' ); ?>
					</a>
				<?php else : ?>
					<span></span>
				<?php endif; ?>

				<?php if ( $current_step > 4 ) : ?>
					<button type="button" class="button button-link-delete wp-mcp-ai-v2-start-over" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
						<?php esc_html_e( 'Start over', 'mcp-ai-wpoos' ); ?>
					</button>
				<?php endif; ?>
			</div>
			<?php
		}

		/**
		 * Step 1: Site Brief.
		 *
		 * @return void
		 */
		private function render_step_brief() {
			$profile = $this->get_profile();
			$brief   = isset( $profile['brief'] ) ? (array) $profile['brief'] : WP_MCP_AI_Onboarding_Site_Profiler::sanitize_brief( array() );
			$goals   = isset( $brief['goals'] ) ? (array) $brief['goals'] : array();
			$nonce   = wp_create_nonce( self::NONCE );

			$goal_options = array(
				'content'  => array( '✍️', __( 'Write content', 'mcp-ai-wpoos' ) ),
				'sell'     => array( '🛒', __( 'Sell products', 'mcp-ai-wpoos' ) ),
				'support'  => array( '🎧', __( 'Support customers', 'mcp-ai-wpoos' ) ),
				'research' => array( '🧠', __( 'Research and knowledge', 'mcp-ai-wpoos' ) ),
				'protect'  => array( '🛡️', __( 'Run and protect the site', 'mcp-ai-wpoos' ) ),
				'visuals'  => array( '🎨', __( 'Create visuals', 'mcp-ai-wpoos' ) ),
			);
			?>
			<div class="wp-mcp-ai-v2-step">
				<header class="wp-mcp-ai-v2-step-header">
					<span class="wp-mcp-ai-v2-eyebrow"><?php esc_html_e( 'Step 1 of 6', 'mcp-ai-wpoos' ); ?></span>
					<h1><?php esc_html_e( 'Let’s set up your AI team', 'mcp-ai-wpoos' ); ?></h1>
					<p><?php esc_html_e( 'Tell us about your site. We will recommend a working setup and check every piece.', 'mcp-ai-wpoos' ); ?></p>
				</header>

				<form id="wp-mcp-ai-v2-brief-form" class="wp-mcp-ai-v2-form" novalidate>
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">

					<div class="wp-mcp-ai-v2-field">
						<label for="wp-mcp-ai-v2-site-url"><?php esc_html_e( 'Site URL', 'mcp-ai-wpoos' ); ?></label>
						<div class="wp-mcp-ai-v2-input-row">
							<span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
							<input type="url" id="wp-mcp-ai-v2-site-url" name="site_url" value="<?php echo esc_attr( isset( $brief['url'] ) ? $brief['url'] : home_url( '/' ) ); ?>" required>
							<span class="wp-mcp-ai-v2-badge"><?php esc_html_e( 'This site', 'mcp-ai-wpoos' ); ?></span>
						</div>
						<p class="description"><?php esc_html_e( 'We only read your site’s title, content types, and active plugins.', 'mcp-ai-wpoos' ); ?></p>
						<label class="wp-mcp-ai-v2-inline-check">
							<input type="checkbox" name="external_consent" value="1" <?php checked( ! empty( $brief['external_consent'] ) ); ?>>
							<?php esc_html_e( 'If this is a different site, allow fetching a short public summary.', 'mcp-ai-wpoos' ); ?>
						</label>
					</div>

					<fieldset class="wp-mcp-ai-v2-field">
						<legend><?php esc_html_e( 'What do you want to do first?', 'mcp-ai-wpoos' ); ?></legend>
						<p class="description"><?php esc_html_e( 'Choose up to two. You can change this later.', 'mcp-ai-wpoos' ); ?></p>
						<div class="wp-mcp-ai-v2-goals">
							<?php foreach ( $goal_options as $key => $goal ) : ?>
								<label class="wp-mcp-ai-v2-goal <?php echo in_array( $key, $goals, true ) ? 'is-selected' : ''; ?>">
									<input type="checkbox" name="goals[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $goals, true ) ); ?>>
									<span class="wp-mcp-ai-v2-goal-icon" aria-hidden="true"><?php echo esc_html( $goal[0] ); ?></span>
									<span><?php echo esc_html( $goal[1] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<div class="wp-mcp-ai-v2-field">
						<label for="wp-mcp-ai-v2-description"><?php esc_html_e( 'Optional: one sentence about what you want', 'mcp-ai-wpoos' ); ?></label>
						<textarea id="wp-mcp-ai-v2-description" name="description" rows="2" maxlength="500"><?php echo esc_textarea( isset( $brief['description'] ) ? $brief['description'] : '' ); ?></textarea>
					</div>

					<div class="wp-mcp-ai-v2-field">
						<label for="wp-mcp-ai-v2-brand-voice"><?php esc_html_e( 'Brand voice', 'mcp-ai-wpoos' ); ?></label>
						<select id="wp-mcp-ai-v2-brand-voice" name="brand_voice">
							<option value="professional" <?php selected( isset( $brief['brand_voice'] ) ? $brief['brand_voice'] : 'professional', 'professional' ); ?>><?php esc_html_e( 'Professional', 'mcp-ai-wpoos' ); ?></option>
							<option value="friendly" <?php selected( isset( $brief['brand_voice'] ) ? $brief['brand_voice'] : '', 'friendly' ); ?>><?php esc_html_e( 'Friendly', 'mcp-ai-wpoos' ); ?></option>
							<option value="bold" <?php selected( isset( $brief['brand_voice'] ) ? $brief['brand_voice'] : '', 'bold' ); ?>><?php esc_html_e( 'Bold', 'mcp-ai-wpoos' ); ?></option>
						</select>
					</div>

					<div class="wp-mcp-ai-v2-actions">
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Analyze my site', 'mcp-ai-wpoos' ); ?></button>
						<a href="<?php echo esc_url( $this->wizard_url( 2 ) ); ?>" class="button button-link"><?php esc_html_e( 'I already know what I want', 'mcp-ai-wpoos' ); ?></a>
					</div>

					<p class="description"><?php esc_html_e( 'No provider is contacted until you connect one.', 'mcp-ai-wpoos' ); ?></p>
					<div class="wp-mcp-ai-v2-status" data-role="status" aria-live="polite"></div>
				</form>
			</div>
			<?php
		}

		/**
		 * Step 2: Recommendation.
		 *
		 * @return void
		 */
		private function render_step_recommendation() {
			$profile        = $this->get_profile();
			$recommendation = WP_MCP_AI_Onboarding_Recommender::get_saved();
			if ( empty( $recommendation['recommended'] ) ) {
				$recommendation = WP_MCP_AI_Onboarding_Recommender::recommend( $profile );
			}

			$blueprints  = WP_MCP_AI_Onboarding_Blueprints::get_blueprints();
			$selected_id = WP_MCP_AI_Onboarding_Blueprints::get_selected();
			$selected_id = $selected_id ? $selected_id : $recommendation['recommended'];
			$presets     = $this->wizard ? $this->wizard->get_presets() : array();
			$saved       = get_option( 'wp_mcp_ai_onboarding_presets', array() );
			$saved       = is_array( $saved ) && ! empty( $saved ) ? $saved : WP_MCP_AI_Onboarding_Blueprints::get_required_preset_keys( $selected_id );

			$recommended = isset( $blueprints[ $recommendation['recommended'] ] ) ? $blueprints[ $recommendation['recommended'] ] : $blueprints['content_seo'];
			$estimate    = WP_MCP_AI_Onboarding_Pricing::estimate( $recommended['id'] );
			$reason      = isset( $recommendation['primary_reason'] ) ? $recommendation['primary_reason'] : '';

			$nonce = wp_create_nonce( self::NONCE );
			?>
			<div class="wp-mcp-ai-v2-step">
				<header class="wp-mcp-ai-v2-step-header">
					<span class="wp-mcp-ai-v2-eyebrow"><?php esc_html_e( 'Step 2 of 6', 'mcp-ai-wpoos' ); ?></span>
					<h1><?php esc_html_e( 'We recommend this setup', 'mcp-ai-wpoos' ); ?></h1>
					<p><?php esc_html_e( 'You can use it as-is or choose a different starting point.', 'mcp-ai-wpoos' ); ?></p>
				</header>

				<form id="wp-mcp-ai-v2-blueprint-form">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">

					<div class="wp-mcp-ai-v2-recommended-card">
						<div class="wp-mcp-ai-v2-recommended-top">
							<span class="wp-mcp-ai-v2-recommended-icon" aria-hidden="true"><?php echo esc_html( $recommended['icon'] ); ?></span>
							<div>
								<span class="wp-mcp-ai-v2-badge"><?php esc_html_e( 'Recommended for your site', 'mcp-ai-wpoos' ); ?></span>
								<h2><?php echo esc_html( $recommended['label'] ); ?></h2>
								<p><?php echo esc_html( $recommended['outcome'] ); ?></p>
							</div>
						</div>
						<p class="wp-mcp-ai-v2-reason"><?php echo esc_html( $reason ); ?></p>
						<div class="wp-mcp-ai-v2-chip-row">
							<span class="wp-mcp-ai-v2-chip"><?php echo esc_html( sprintf( /* translators: %d: assistant count */ __( '%d assistants', 'mcp-ai-wpoos' ), count( $recommended['presets'] ) ) ); ?></span>
							<span class="wp-mcp-ai-v2-chip"><?php esc_html_e( 'Knowledge pack', 'mcp-ai-wpoos' ); ?></span>
							<span class="wp-mcp-ai-v2-chip"><?php esc_html_e( 'Cost cap', 'mcp-ai-wpoos' ); ?></span>
							<span class="wp-mcp-ai-v2-chip"><?php echo esc_html( sprintf( /* translators: 1: low, 2: high, 3: currency */ __( '%1$s–%2$s %3$s / month', 'mcp-ai-wpoos' ), number_format_i18n( $estimate['low'], 0 ), number_format_i18n( $estimate['high'], 0 ), $estimate['currency'] ) ); ?></span>
						</div>
					</div>

					<h2 class="wp-mcp-ai-v2-subheading"><?php esc_html_e( 'Other setups', 'mcp-ai-wpoos' ); ?></h2>
					<div class="wp-mcp-ai-v2-blueprint-grid">
						<?php foreach ( $blueprints as $id => $blueprint ) : ?>
							<label class="wp-mcp-ai-v2-blueprint <?php echo $id === $selected_id ? 'is-selected' : ''; ?>">
								<input type="radio" name="blueprint" value="<?php echo esc_attr( $id ); ?>" <?php checked( $id, $selected_id ); ?>>
								<span class="wp-mcp-ai-v2-blueprint-icon" aria-hidden="true"><?php echo esc_html( $blueprint['icon'] ); ?></span>
								<span class="wp-mcp-ai-v2-blueprint-body">
									<strong><?php echo esc_html( $blueprint['label'] ); ?></strong>
									<span><?php echo esc_html( $blueprint['outcome'] ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>

					<details class="wp-mcp-ai-v2-details">
						<summary><?php esc_html_e( 'Customize assistants', 'mcp-ai-wpoos' ); ?></summary>
						<p class="description"><?php esc_html_e( 'The selected setup pre-checks the assistants it needs. You can add or remove any preset.', 'mcp-ai-wpoos' ); ?></p>
						<div class="wp-mcp-ai-v2-preset-grid">
							<?php foreach ( $presets as $key => $preset ) : ?>
								<label class="wp-mcp-ai-v2-preset">
									<input type="checkbox" name="presets[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $saved, true ) ); ?>>
									<span class="wp-mcp-ai-v2-preset-icon" aria-hidden="true"><?php echo esc_html( $preset['icon'] ); ?></span>
									<span><strong><?php echo esc_html( $preset['label'] ); ?></strong><br><span class="description"><?php echo esc_html( $preset['description'] ); ?></span></span>
								</label>
							<?php endforeach; ?>
						</div>
					</details>

					<div class="wp-mcp-ai-v2-actions">
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Use this setup', 'mcp-ai-wpoos' ); ?></button>
					</div>
					<div class="wp-mcp-ai-v2-status" data-role="status" aria-live="polite"></div>
				</form>
			</div>
			<?php
		}

		/**
		 * Step 3: Connection.
		 *
		 * @return void
		 */
		private function render_step_connection() {
			$state    = $this->get_state();
			$settings = get_option( 'wp_mcp_ai_settings', array() );
			$cloud    = WP_MCP_AI_Onboarding_Cloud_Client::get_connection();
			$mode     = isset( $state['mode'] ) ? $state['mode'] : '';
			$tier     = isset( $state['tier'] ) && 'complete' === $state['tier'] ? 'complete' : 'pro';
			$provider = isset( $state['provider'] ) ? $state['provider'] : ( ! empty( $settings['default_provider'] ) ? $settings['default_provider'] : 'openai' );
			$nonce    = wp_create_nonce( self::NONCE );

			$providers = array(
				'openai'      => 'OpenAI',
				'anthropic'   => 'Anthropic',
				'gemini'      => 'Google Gemini',
				'huggingface' => 'Hugging Face',
				'nvidia'      => 'NVIDIA NIM',
				'ollama'      => 'Ollama (local)',
				'lm_studio'   => 'LM Studio (local)',
				'cloudflare'  => 'Cloudflare',
			);
			?>
			<div class="wp-mcp-ai-v2-step">
				<header class="wp-mcp-ai-v2-step-header">
					<span class="wp-mcp-ai-v2-eyebrow"><?php esc_html_e( 'Step 3 of 6', 'mcp-ai-wpoos' ); ?></span>
					<h1><?php esc_html_e( 'Connect your AI', 'mcp-ai-wpoos' ); ?></h1>
					<p><?php esc_html_e( 'Use NV oOS Cloud for one connection, or bring your own provider key.', 'mcp-ai-wpoos' ); ?></p>
				</header>

				<div class="wp-mcp-ai-v2-connection-grid">
					<section class="wp-mcp-ai-v2-choice-card <?php echo 'cloud' === $mode ? 'is-selected' : ''; ?>" data-mode-card="cloud">
						<label class="wp-mcp-ai-v2-choice-head">
							<input type="radio" name="connection_mode" value="cloud" <?php checked( 'cloud', $mode ); ?>>
							<span>
								<strong><?php esc_html_e( 'NV oOS Cloud', 'mcp-ai-wpoos' ); ?></strong>
								<span class="description"><?php esc_html_e( 'Pro or Complete. Managed inference, one connection, usage billed by NV oOS Cloud.', 'mcp-ai-wpoos' ); ?></span>
							</span>
						</label>
						<div class="wp-mcp-ai-v2-choice-body">
							<label for="wp-mcp-ai-v2-cloud-tier"><?php esc_html_e( 'Plan', 'mcp-ai-wpoos' ); ?></label>
							<select id="wp-mcp-ai-v2-cloud-tier">
								<option value="pro" <?php selected( $tier, 'pro' ); ?>><?php esc_html_e( 'Cloud Pro', 'mcp-ai-wpoos' ); ?></option>
								<option value="complete" <?php selected( $tier, 'complete' ); ?>><?php esc_html_e( 'Cloud Complete', 'mcp-ai-wpoos' ); ?></option>
							</select>
							<button type="button" class="button button-primary wp-mcp-ai-v2-cloud-start" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Connect NV oOS Cloud', 'mcp-ai-wpoos' ); ?></button>
							<div class="wp-mcp-ai-v2-device-panel" data-role="device-panel" hidden>
								<p><?php esc_html_e( 'Enter this code in the verification page:', 'mcp-ai-wpoos' ); ?></p>
								<code class="wp-mcp-ai-v2-device-code" data-role="device-code"></code>
								<a href="#" class="button button-secondary" data-role="device-link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open verification page', 'mcp-ai-wpoos' ); ?></a>
								<p class="description" data-role="device-status" aria-live="polite"><?php esc_html_e( 'Waiting for approval…', 'mcp-ai-wpoos' ); ?></p>
							</div>
							<details class="wp-mcp-ai-v2-details">
								<summary><?php esc_html_e( 'Paste a cloud key instead', 'mcp-ai-wpoos' ); ?></summary>
								<div class="wp-mcp-ai-v2-input-row">
									<input type="password" id="wp-mcp-ai-v2-cloud-key" placeholder="nvoos_cloud_…" autocomplete="new-password">
									<button type="button" class="button wp-mcp-ai-v2-cloud-key-connect" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Connect', 'mcp-ai-wpoos' ); ?></button>
								</div>
							</details>
							<?php if ( ! empty( $cloud['connected'] ) ) : ?>
								<p class="wp-mcp-ai-v2-success"><?php esc_html_e( 'Cloud is connected.', 'mcp-ai-wpoos' ); ?></p>
							<?php endif; ?>
						</div>
					</section>

					<section class="wp-mcp-ai-v2-choice-card <?php echo in_array( $mode, array( 'byok', 'local' ), true ) ? 'is-selected' : ''; ?>" data-mode-card="byok">
						<label class="wp-mcp-ai-v2-choice-head">
							<input type="radio" name="connection_mode" value="byok" <?php checked( in_array( $mode, array( 'byok', 'local' ), true ) ); ?>>
							<span>
								<strong><?php esc_html_e( 'Use my own provider key', 'mcp-ai-wpoos' ); ?></strong>
								<span class="description"><?php esc_html_e( 'You pay the provider directly. We test the capabilities your setup needs.', 'mcp-ai-wpoos' ); ?></span>
							</span>
						</label>
						<div class="wp-mcp-ai-v2-choice-body">
							<label for="wp-mcp-ai-v2-provider"><?php esc_html_e( 'Provider', 'mcp-ai-wpoos' ); ?></label>
							<select id="wp-mcp-ai-v2-provider">
								<?php foreach ( $providers as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $provider, $key ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<div class="wp-mcp-ai-v2-field" data-role="key-field">
								<label for="wp-mcp-ai-v2-provider-key"><?php esc_html_e( 'API key', 'mcp-ai-wpoos' ); ?></label>
								<input type="password" id="wp-mcp-ai-v2-provider-key" autocomplete="new-password" placeholder="<?php esc_attr_e( 'Paste your key', 'mcp-ai-wpoos' ); ?>">
							</div>
							<div class="wp-mcp-ai-v2-field" data-role="endpoint-field" hidden>
								<label for="wp-mcp-ai-v2-provider-endpoint"><?php esc_html_e( 'Endpoint URL', 'mcp-ai-wpoos' ); ?></label>
								<input type="url" id="wp-mcp-ai-v2-provider-endpoint" placeholder="http://localhost:11434">
							</div>
							<div class="wp-mcp-ai-v2-field" data-role="account-field" hidden>
								<label for="wp-mcp-ai-v2-cloudflare-account"><?php esc_html_e( 'Cloudflare account ID', 'mcp-ai-wpoos' ); ?></label>
								<input type="text" id="wp-mcp-ai-v2-cloudflare-account" autocomplete="off">
							</div>
							<button type="button" class="button button-primary wp-mcp-ai-v2-probe" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Connect and check capabilities', 'mcp-ai-wpoos' ); ?></button>
							<div class="wp-mcp-ai-v2-capabilities" data-role="capabilities" aria-live="polite"></div>
						</div>
					</section>
				</div>

				<div class="wp-mcp-ai-v2-status" data-role="status" aria-live="polite"></div>
				<div class="wp-mcp-ai-v2-actions">
					<button type="button" class="button button-primary button-hero wp-mcp-ai-v2-connection-continue" disabled><?php esc_html_e( 'Continue to review', 'mcp-ai-wpoos' ); ?></button>
				</div>
			</div>
			<?php
		}

		/**
		 * Step 4: Configure and consent.
		 *
		 * @return void
		 */
		private function render_step_configure() {
			$state = $this->get_state();

			if ( empty( $state['mode'] ) ) {
				printf(
					'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
					esc_html__( 'Connect a provider or NV oOS Cloud before reviewing the setup.', 'mcp-ai-wpoos' ),
					esc_url( $this->wizard_url( 3 ) ),
					esc_html__( 'Go to connection', 'mcp-ai-wpoos' )
				);
				return;
			}

			$blueprint   = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $state['blueprint'] ? $state['blueprint'] : WP_MCP_AI_Onboarding_Blueprints::get_selected() );
			$settings    = get_option( 'wp_mcp_ai_settings', array() );
			$provider    = isset( $state['provider'] ) ? $state['provider'] : ( ! empty( $settings['default_provider'] ) ? $settings['default_provider'] : 'openai' );
			$mode        = isset( $state['mode'] ) ? $state['mode'] : 'byok';
			$tier        = isset( $state['tier'] ) ? $state['tier'] : 'pro';
			$estimate    = WP_MCP_AI_Onboarding_Pricing::estimate( $blueprint ? $blueprint['id'] : 'content_seo', $mode, $provider, $tier );
			$presets     = $this->wizard ? $this->wizard->get_presets() : array();
			$selection   = $this->get_selected_presets();
			$nonce       = wp_create_nonce( self::NONCE );
			$cap_default = max( 1, (int) ceil( $estimate['high'] ) );

			$billing = 'cloud' === $mode ? __( 'NV oOS Cloud bills the plan plus metered usage.', 'mcp-ai-wpoos' ) : __( 'Your provider bills usage directly. NV oOS does not add a markup.', 'mcp-ai-wpoos' );
			?>
			<div class="wp-mcp-ai-v2-step">
				<header class="wp-mcp-ai-v2-step-header">
					<span class="wp-mcp-ai-v2-eyebrow"><?php esc_html_e( 'Step 4 of 6', 'mcp-ai-wpoos' ); ?></span>
					<h1><?php esc_html_e( 'Review your setup', 'mcp-ai-wpoos' ); ?></h1>
					<p><?php esc_html_e( 'These defaults are ready. Review the estimated cost and accept it before we apply everything.', 'mcp-ai-wpoos' ); ?></p>
				</header>

				<form id="wp-mcp-ai-v2-apply-form">
					<input type="hidden" name="nonce" value="<?php echo esc_attr( $nonce ); ?>">
					<input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>">
					<input type="hidden" name="mode" value="<?php echo esc_attr( $mode ); ?>">

					<div class="wp-mcp-ai-v2-config-grid">
						<article class="wp-mcp-ai-v2-card">
							<h2><?php esc_html_e( 'Your setup', 'mcp-ai-wpoos' ); ?></h2>
							<dl class="wp-mcp-ai-v2-summary-list">
								<div><dt><?php esc_html_e( 'Assistants', 'mcp-ai-wpoos' ); ?></dt><dd><?php echo esc_html( $this->format_preset_labels( $selection, $presets ) ); ?></dd></div>
								<div><dt><?php esc_html_e( 'Models', 'mcp-ai-wpoos' ); ?></dt><dd><?php echo esc_html( sprintf( /* translators: 1: provider, 2: model */ __( '%1$s · %2$s', 'mcp-ai-wpoos' ), $provider, ! empty( $settings['default_model'] ) ? $settings['default_model'] : __( 'default model', 'mcp-ai-wpoos' ) ) ); ?></dd></div>
								<div><dt><?php esc_html_e( 'Memory and knowledge', 'mcp-ai-wpoos' ); ?></dt><dd><?php esc_html_e( 'OKF knowledge pack + retrieval', 'mcp-ai-wpoos' ); ?></dd></div>
								<div><dt><?php esc_html_e( 'Security profile', 'mcp-ai-wpoos' ); ?></dt><dd><?php echo esc_html( $blueprint ? $blueprint['security_profile'] : 'standard' ); ?></dd></div>
								<div><dt><?php esc_html_e( 'First win', 'mcp-ai-wpoos' ); ?></dt><dd><?php echo esc_html( $blueprint ? $blueprint['first_win']['label'] : '' ); ?></dd></div>
							</dl>
						</article>

						<aside class="wp-mcp-ai-v2-cost-panel">
							<h2><?php esc_html_e( 'Estimated monthly cost', 'mcp-ai-wpoos' ); ?></h2>
							<p class="wp-mcp-ai-v2-billing"><?php echo esc_html( $billing ); ?></p>
							<div class="wp-mcp-ai-v2-range">
								<span><?php echo esc_html( $estimate['low'] . ' ' . $estimate['currency'] ); ?></span>
								<strong><?php echo esc_html( $estimate['typical'] . ' ' . $estimate['currency'] ); ?></strong>
								<span><?php echo esc_html( $estimate['high'] . ' ' . $estimate['currency'] ); ?></span>
							</div>
							<p class="description"><?php esc_html_e( 'Typical usage. Actual cost depends on messages, images, research runs, and provider rates.', 'mcp-ai-wpoos' ); ?></p>

							<label for="wp-mcp-ai-v2-cap"><?php esc_html_e( 'Monthly cap', 'mcp-ai-wpoos' ); ?></label>
							<input type="number" id="wp-mcp-ai-v2-cap" name="cap_monthly" min="1" step="1" value="<?php echo esc_attr( $cap_default ); ?>">
							<p class="description"><?php esc_html_e( 'Billable calls stop at this cap. You can change it later.', 'mcp-ai-wpoos' ); ?></p>

							<label class="wp-mcp-ai-v2-consent">
								<input type="checkbox" name="consent" value="1">
								<?php esc_html_e( 'I understand usage varies with my activity and accept the estimated range and cap.', 'mcp-ai-wpoos' ); ?>
							</label>

							<input type="hidden" name="estimate_low" value="<?php echo esc_attr( $estimate['low'] ); ?>">
							<input type="hidden" name="estimate_typical" value="<?php echo esc_attr( $estimate['typical'] ); ?>">
							<input type="hidden" name="estimate_high" value="<?php echo esc_attr( $estimate['high'] ); ?>">
							<input type="hidden" name="currency" value="<?php echo esc_attr( $estimate['currency'] ); ?>">
						</aside>
					</div>

					<div class="wp-mcp-ai-v2-status" data-role="status" aria-live="polite"></div>
					<div class="wp-mcp-ai-v2-actions">
						<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Apply setup and verify', 'mcp-ai-wpoos' ); ?></button>
					</div>
				</form>
			</div>
			<?php
		}

		/**
		 * Step 5: Verify.
		 *
		 * @return void
		 */
		private function render_step_verify() {
			$results = WP_MCP_AI_Onboarding_Verifier::get_results();
			$labels  = array(
				'connection'  => __( 'Connection and entitlement', 'mcp-ai-wpoos' ),
				'models'      => __( 'Model capabilities', 'mcp-ai-wpoos' ),
				'assistants'  => __( 'Assistants and prompts', 'mcp-ai-wpoos' ),
				'memory'      => __( 'Memory and knowledge', 'mcp-ai-wpoos' ),
				'tools'       => __( 'Tools and integrations', 'mcp-ai-wpoos' ),
				'security'    => __( 'Security and guardrails', 'mcp-ai-wpoos' ),
				'cost'        => __( 'Cost and operations', 'mcp-ai-wpoos' ),
				'first_value' => __( 'First value', 'mcp-ai-wpoos' ),
			);
			$nonce   = wp_create_nonce( self::NONCE );
			?>
			<div class="wp-mcp-ai-v2-step">
				<header class="wp-mcp-ai-v2-step-header">
					<span class="wp-mcp-ai-v2-eyebrow"><?php esc_html_e( 'Step 5 of 6', 'mcp-ai-wpoos' ); ?></span>
					<h1><?php esc_html_e( 'Checking your setup', 'mcp-ai-wpoos' ); ?></h1>
					<p><?php esc_html_e( 'Usually 20–60 seconds. We only run safe, bounded checks.', 'mcp-ai-wpoos' ); ?></p>
				</header>

				<div class="wp-mcp-ai-v2-verify-list" data-role="verify-list">
					<?php foreach ( $labels as $pillar => $label ) : ?>
						<?php $status = isset( $results['pillars'][ $pillar ]['status'] ) ? $results['pillars'][ $pillar ]['status'] : 'pending'; ?>
						<div class="wp-mcp-ai-v2-pillar" data-pillar="<?php echo esc_attr( $pillar ); ?>" data-status="<?php echo esc_attr( $status ); ?>">
							<span class="wp-mcp-ai-v2-pillar-icon dashicons <?php echo esc_attr( 'verified' === $status ? 'dashicons-yes-alt' : ( 'failed' === $status ? 'dashicons-warning' : 'dashicons-marker' ) ); ?>" aria-hidden="true"></span>
							<span class="wp-mcp-ai-v2-pillar-body">
								<strong><?php echo esc_html( $label ); ?></strong>
								<span data-role="pillar-message"><?php echo esc_html( isset( $results['pillars'][ $pillar ]['message'] ) ? $results['pillars'][ $pillar ]['message'] : __( 'Not checked yet.', 'mcp-ai-wpoos' ) ); ?></span>
							</span>
							<span class="wp-mcp-ai-v2-status-chip" data-role="pillar-status"><?php echo esc_html( $status ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>

				<label class="wp-mcp-ai-v2-inline-check">
					<input type="checkbox" id="wp-mcp-ai-v2-override">
					<?php esc_html_e( 'Continue with warnings I have reviewed.', 'mcp-ai-wpoos' ); ?>
				</label>

				<div class="wp-mcp-ai-v2-status" data-role="status" aria-live="polite"></div>
				<div class="wp-mcp-ai-v2-actions">
					<button type="button" class="button button-primary wp-mcp-ai-v2-run-checks" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Run checks', 'mcp-ai-wpoos' ); ?></button>
					<a href="<?php echo esc_url( $this->wizard_url( 6 ) ); ?>" class="button button-hero wp-mcp-ai-v2-continue-launch" style="display:none;"><?php esc_html_e( 'Continue to first win', 'mcp-ai-wpoos' ); ?></a>
				</div>
			</div>
			<?php
		}

		/**
		 * Step 6: Launch.
		 *
		 * @return void
		 */
		private function render_step_launch() {
			$state     = $this->get_state();
			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $state['blueprint'] ? $state['blueprint'] : WP_MCP_AI_Onboarding_Blueprints::get_selected() );
			$seeded    = $this->get_seeded();
			$assistant = ! empty( $seeded['assistants'] ) ? reset( $seeded['assistants'] ) : 0;
			$edit_url  = $assistant ? get_edit_post_link( absint( $assistant ), 'raw' ) : '';
			$prompt    = $blueprint ? $blueprint['first_win']['prompt'] : '';
			$nonce     = wp_create_nonce( self::NONCE );
			?>
			<div class="wp-mcp-ai-v2-step">
				<header class="wp-mcp-ai-v2-step-header">
					<span class="wp-mcp-ai-v2-eyebrow"><?php esc_html_e( 'Step 6 of 6', 'mcp-ai-wpoos' ); ?></span>
					<h1><?php esc_html_e( 'You’re ready', 'mcp-ai-wpoos' ); ?></h1>
					<p><?php esc_html_e( 'Your setup is applied and verified. Start with one real action.', 'mcp-ai-wpoos' ); ?></p>
				</header>

				<article class="wp-mcp-ai-v2-first-win">
					<span class="wp-mcp-ai-v2-first-win-icon" aria-hidden="true"><?php echo esc_html( $blueprint ? $blueprint['icon'] : '🚀' ); ?></span>
					<div>
						<h2><?php echo esc_html( $blueprint ? $blueprint['first_win']['label'] : __( 'First win', 'mcp-ai-wpoos' ) ); ?></h2>
						<p><?php echo esc_html( $prompt ); ?></p>
						<?php if ( $blueprint && ! empty( $blueprint['first_win']['billable'] ) ) : ?>
							<p class="description"><?php esc_html_e( 'This action can generate billable usage and will ask for confirmation.', 'mcp-ai-wpoos' ); ?></p>
						<?php endif; ?>
						<div class="wp-mcp-ai-v2-actions">
							<?php if ( $edit_url ) : ?>
								<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-primary button-hero"><?php esc_html_e( 'Open assistant', 'mcp-ai-wpoos' ); ?></a>
							<?php endif; ?>
							<button type="button" class="button button-secondary wp-mcp-ai-v2-first-win-complete" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Mark first win complete', 'mcp-ai-wpoos' ); ?></button>
						</div>
					</div>
				</article>

				<details class="wp-mcp-ai-v2-details">
					<summary><?php esc_html_e( 'Starter prompt', 'mcp-ai-wpoos' ); ?></summary>
					<textarea rows="4" readonly><?php echo esc_textarea( $prompt ); ?></textarea>
				</details>

				<div class="wp-mcp-ai-v2-status" data-role="status" aria-live="polite"></div>

				<div class="wp-mcp-ai-v2-next-steps">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>" class="button"><?php esc_html_e( 'Go to dashboard', 'mcp-ai-wpoos' ); ?></a>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=mcp_ai_assistant' ) ); ?>" class="button"><?php esc_html_e( 'Manage assistants', 'mcp-ai-wpoos' ); ?></a>
				</div>
			</div>
			<?php
		}

		// ---------------------------------------------------------------------
		// AJAX handlers
		// ---------------------------------------------------------------------

		/**
		 * Build the Site Brief and recommendation.
		 *
		 * @return void
		 */
		public function ajax_build_profile() {
			$this->verify_request();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
			$site_url = isset( $_POST['site_url'] ) ? esc_url_raw( wp_unslash( $_POST['site_url'] ) ) : home_url( '/' );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; values sanitized in the profiler.
			$goals = isset( $_POST['goals'] ) ? (array) wp_unslash( $_POST['goals'] ) : array();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; value sanitized in the profiler.
			$description = isset( $_POST['description'] ) ? wp_unslash( $_POST['description'] ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$brand_voice = isset( $_POST['brand_voice'] ) ? sanitize_key( wp_unslash( $_POST['brand_voice'] ) ) : 'professional';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$external_consent = ! empty( $_POST['external_consent'] );

			$brief = array(
				'url'              => $site_url,
				'goals'            => $goals,
				'description'      => $description,
				'brand_voice'      => $brand_voice,
				'external_consent' => $external_consent,
			);

			$profile        = WP_MCP_AI_Onboarding_Site_Profiler::build_profile( $brief );
			$recommendation = WP_MCP_AI_Onboarding_Recommender::recommend( $profile );

			$this->update_state(
				array(
					'profile_built' => true,
					'step'          => 2,
					'started_at'    => $this->get_state()['started_at'] ? $this->get_state()['started_at'] : gmdate( 'c' ),
				)
			);

			wp_send_json_success(
				array(
					'profile'        => $profile,
					'recommendation' => $recommendation,
					'next_url'       => $this->wizard_url( 2 ),
				)
			);
		}

		/**
		 * Save the selected blueprint and assistants.
		 *
		 * @return void
		 */
		public function ajax_select_blueprint() {
			$this->verify_request();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$blueprint_id = isset( $_POST['blueprint'] ) ? sanitize_key( wp_unslash( $_POST['blueprint'] ) ) : '';
			$blueprint    = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $blueprint_id );

			if ( ! $blueprint ) {
				wp_send_json_error( array( 'message' => __( 'Choose a setup to continue.', 'mcp-ai-wpoos' ) ) );
			}

			$presets  = $this->wizard ? $this->wizard->get_presets() : array();
			$selected = array();
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; slugs sanitized below.
			$raw = isset( $_POST['presets'] ) ? (array) wp_unslash( $_POST['presets'] ) : array();
			foreach ( $raw as $preset_key ) {
				$preset_key = sanitize_key( $preset_key );
				if ( isset( $presets[ $preset_key ] ) ) {
					$selected[] = $preset_key;
				}
			}

			$selected = array_values( array_unique( array_merge( $selected, WP_MCP_AI_Onboarding_Blueprints::get_required_preset_keys( $blueprint_id ) ) ) );
			if ( empty( $selected ) ) {
				$selected = WP_MCP_AI_Onboarding_Blueprints::get_preset_keys( $blueprint_id );
			}

			WP_MCP_AI_Onboarding_Blueprints::set_selected( $blueprint_id );
			update_option( 'wp_mcp_ai_onboarding_presets', $selected, false );
			$this->update_state(
				array(
					'blueprint' => $blueprint_id,
					'step'      => 3,
				)
			);

			wp_send_json_success( array( 'next_url' => $this->wizard_url( 3 ) ) );
		}

		/**
		 * Start cloud device authorization.
		 *
		 * @return void
		 */
		public function ajax_cloud_start() {
			$this->verify_request();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$tier   = isset( $_POST['tier'] ) && 'complete' === $_POST['tier'] ? 'complete' : 'pro';
			$result = WP_MCP_AI_Onboarding_Cloud_Client::start_device_authorization( array( 'tier' => $tier ) );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			$this->update_state(
				array(
					'mode' => 'cloud',
					'tier' => $tier,
				)
			);

			wp_send_json_success( $result );
		}

		/**
		 * Poll cloud device authorization.
		 *
		 * @return void
		 */
		public function ajax_cloud_poll() {
			$this->verify_request();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$poll_id = isset( $_POST['poll_id'] ) ? sanitize_text_field( wp_unslash( $_POST['poll_id'] ) ) : '';
			$result  = WP_MCP_AI_Onboarding_Cloud_Client::poll_device_token( $poll_id );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			if ( isset( $result['status'] ) && 'pending' === $result['status'] ) {
				wp_send_json_success( $result );
			}

			$this->update_state(
				array(
					'mode' => 'cloud',
					'step' => 4,
				)
			);

			$result['next_url'] = $this->wizard_url( 4 );
			wp_send_json_success( $result );
		}

		/**
		 * Connect with a pasted cloud key.
		 *
		 * @return void
		 */
		public function ajax_cloud_key() {
			$this->verify_request();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$key    = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
			$result = WP_MCP_AI_Onboarding_Cloud_Client::connect_with_key( $key );

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			$this->update_state(
				array(
					'mode' => 'cloud',
					'step' => 4,
				)
			);

			$result['next_url'] = $this->wizard_url( 4 );
			wp_send_json_success( $result );
		}

		/**
		 * Disconnect the cloud session.
		 *
		 * @return void
		 */
		public function ajax_cloud_disconnect() {
			$this->verify_request();
			WP_MCP_AI_Onboarding_Cloud_Client::disconnect();
			$this->update_state( array( 'mode' => '' ) );
			wp_send_json_success();
		}

		/**
		 * Probe a BYOK provider.
		 *
		 * @return void
		 */
		public function ajax_probe() {
			$this->verify_request();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
			if ( '' === $provider ) {
				wp_send_json_error( array( 'message' => __( 'Choose a provider.', 'mcp-ai-wpoos' ) ) );
			}

			$result = WP_MCP_AI_Onboarding_Provider_Probe::probe( $provider, true );

			$settings                     = get_option( 'wp_mcp_ai_settings', array() );
			$settings['default_provider'] = $provider;
			update_option( 'wp_mcp_ai_settings', $settings );

			$mode = in_array( $provider, array( 'ollama', 'lm_studio' ), true ) ? 'local' : 'byok';
			$this->update_state(
				array(
					'mode'     => $mode,
					'provider' => $provider,
					'step'     => in_array( $result['status'], array( 'verified', 'warning' ), true ) ? 4 : 3,
				)
			);

			$result['next_url'] = $this->wizard_url( 4 );
			wp_send_json_success( $result );
		}

		/**
		 * Apply the setup and seed the knowledge pack.
		 *
		 * @return void
		 */
		public function ajax_apply() {
			$this->verify_request();

			$state = $this->get_state();
			if ( empty( $state['mode'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Connect a provider or NV oOS Cloud first.', 'mcp-ai-wpoos' ) ) );
			}

			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $state['blueprint'] ? $state['blueprint'] : WP_MCP_AI_Onboarding_Blueprints::get_selected() );
			if ( ! $blueprint ) {
				wp_send_json_error( array( 'message' => __( 'Choose a setup before applying it.', 'mcp-ai-wpoos' ) ) );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$cap = isset( $_POST['cap_monthly'] ) ? floatval( sanitize_text_field( wp_unslash( $_POST['cap_monthly'] ) ) ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$accepted = ! empty( $_POST['consent'] );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : ( ! empty( $state['provider'] ) ? $state['provider'] : 'openai' );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$mode     = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : ( ! empty( $state['mode'] ) ? $state['mode'] : 'byok' );
			$estimate = WP_MCP_AI_Onboarding_Pricing::estimate( $blueprint['id'], $mode, $provider, isset( $state['tier'] ) ? $state['tier'] : 'pro' );

			if ( 'cloud' === $mode && empty( WP_MCP_AI_Onboarding_Cloud_Client::get_connection()['connected'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Connect NV oOS Cloud before applying the setup.', 'mcp-ai-wpoos' ) ) );
			}

			$consent = WP_MCP_AI_Onboarding_Pricing::save_consent(
				array(
					'mode'             => $mode,
					'provider'         => 'cloud' === $mode ? 'nv-oos-cloud' : $provider,
					'blueprint'        => $blueprint['id'],
					'tier'             => isset( $state['tier'] ) ? $state['tier'] : '',
					'currency'         => $estimate['currency'],
					'estimate_low'     => $estimate['low'],
					'estimate_typical' => $estimate['typical'],
					'estimate_high'    => $estimate['high'],
					'cap_monthly'      => $cap,
					'accepted'         => $accepted,
					'catalog_version'  => $estimate['catalog_version'],
				)
			);

			if ( is_wp_error( $consent ) ) {
				wp_send_json_error( array( 'message' => $consent->get_error_message() ) );
			}

			// Snapshot before applying. Secrets are redacted: the snapshot is
			// only for non-sensitive rollback and must never duplicate API keys.
			update_option(
				self::SNAPSHOT_OPTION,
				array(
					'settings'   => $this->redact_settings( get_option( 'wp_mcp_ai_settings', array() ) ),
					'presets'    => get_option( 'wp_mcp_ai_onboarding_presets', array() ),
					'blueprint'  => WP_MCP_AI_Onboarding_Blueprints::get_selected(),
					'created_at' => gmdate( 'c' ),
				),
				false
			);

			$presets  = $this->get_selected_presets();
			$settings = get_option( 'wp_mcp_ai_settings', array() );
			update_option( 'wp_mcp_ai_onboarding_presets', $presets, false );
			$created = $this->wizard ? $this->wizard->seed_preset_assistants(
				$presets,
				array(
					'blueprint'        => $blueprint['id'],
					'provider'         => $provider,
					'model'            => ! empty( $settings['default_model'] ) ? $settings['default_model'] : '',
					'okf_bundle'       => WP_MCP_AI_Onboarding_OKF_Seeder::get_bundle_name(),
					'security_profile' => $blueprint['security_profile'],
				)
			) : array();

			$created = array_filter( $created, 'is_int' );
			$hourly  = WP_MCP_AI_Onboarding_Pricing::cap_to_hourly_budget( $cap );
			foreach ( $created as $assistant_id ) {
				update_post_meta( absint( $assistant_id ), 'wp_mcp_ai_hourly_budget', $hourly );
			}

			update_option(
				self::SEEDED_OPTION,
				array(
					'blueprint'  => $blueprint['id'],
					'assistants' => $created,
					'created_at' => gmdate( 'c' ),
				),
				false
			);

			$profile = $this->get_profile();
			$okf     = WP_MCP_AI_Onboarding_OKF_Seeder::seed(
				$profile,
				$blueprint['id'],
				$created,
				array(
					'presets'  => $this->wizard ? $this->wizard->get_presets() : array(),
					'tools'    => WP_MCP_AI_Onboarding_Blueprints::get_required_tools( $blueprint['id'], $this->wizard ? $this->wizard->get_presets() : array() ),
					'estimate' => $estimate,
				)
			);
			if ( ! is_wp_error( $okf ) ) {
				WP_MCP_AI_Onboarding_OKF_Seeder::wire_assistants( array_values( $created ), $okf['bundle'] );
			}

			$this->update_state(
				array(
					'step'      => 5,
					'blueprint' => $blueprint['id'],
					'mode'      => $mode,
					'provider'  => $provider,
					'consent'   => true,
				)
			);

			wp_send_json_success(
				array(
					'assistants' => $created,
					'okf'        => is_wp_error( $okf ) ? array( 'error' => $okf->get_error_message() ) : array(
						'bundle'  => $okf['bundle'],
						'written' => count( $okf['written'] ),
						'errors'  => $okf['errors'],
					),
					'next_url'   => $this->wizard_url( 5 ),
				)
			);
		}

		/**
		 * Verify one pillar or all pillars.
		 *
		 * @return void
		 */
		public function ajax_verify() {
			$this->verify_request();

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$pillar  = isset( $_POST['pillar'] ) ? sanitize_key( wp_unslash( $_POST['pillar'] ) ) : '';
			$context = array(
				'presets' => $this->wizard ? $this->wizard->get_presets() : array(),
			);

			if ( '' === $pillar || 'all' === $pillar ) {
				$results = WP_MCP_AI_Onboarding_Verifier::verify_all( $context );
			} else {
				$result  = WP_MCP_AI_Onboarding_Verifier::verify_pillar( $pillar, $context );
				$results = WP_MCP_AI_Onboarding_Verifier::get_results();
				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
				}
			}

			$blocking = WP_MCP_AI_Onboarding_Verifier::get_blocking_pillars();
			$score    = WP_MCP_AI_Onboarding_Verifier::get_score();

			wp_send_json_success(
				array(
					'results'  => $results,
					'blocking' => array_keys( $blocking ),
					'score'    => $score,
					'next_url' => empty( $blocking ) ? $this->wizard_url( 6 ) : '',
				)
			);
		}

		/**
		 * Mark the first win complete.
		 *
		 * @return void
		 */
		public function ajax_first_win() {
			$this->verify_request();

			update_option(
				self::FIRST_WIN_OPTION,
				array(
					'status' => 'done',
					'at'     => gmdate( 'c' ),
					'user'   => get_current_user_id(),
				),
				false
			);

			WP_MCP_AI_Onboarding_Verifier::mark_first_value();
			$this->update_state(
				array(
					'step'         => 6,
					'completed_at' => gmdate( 'c' ),
				)
			);
			if ( $this->wizard ) {
				$this->wizard->mark_complete();
			}

			wp_send_json_success( array( 'message' => __( 'First win recorded.', 'mcp-ai-wpoos' ) ) );
		}

		/**
		 * Remove credential-like keys from a settings array before snapshotting.
		 *
		 * @param array $settings Settings array.
		 * @return array
		 */
		private function redact_settings( $settings ) {
			if ( ! is_array( $settings ) ) {
				return array();
			}

			foreach ( array_keys( $settings ) as $key ) {
				if ( preg_match( '/(api_key|api_token|access_token|secret|password|credential)/i', (string) $key ) ) {
					unset( $settings[ $key ] );
				}
			}

			return $settings;
		}

		/**
		 * Start over: roll back the seeded setup.
		 *
		 * @return void
		 */
		public function ajax_rollback() {
			$this->verify_request();

			$seeded = $this->get_seeded();
			foreach ( (array) $seeded['assistants'] as $assistant_id ) {
				$assistant_id = absint( $assistant_id );
				$post         = $assistant_id ? get_post( $assistant_id ) : null;
				if ( $post && 'mcp_ai_assistant' === $post->post_type && 0 === strpos( $post->post_name, 'onboarding-' ) ) {
					wp_trash_post( $assistant_id );
				}
			}

			$snapshot = get_option( self::SNAPSHOT_OPTION, array() );
			if ( is_array( $snapshot ) ) {
				if ( isset( $snapshot['settings'] ) && is_array( $snapshot['settings'] ) ) {
					// Merge instead of replace so redacted credentials are kept from
					// the current settings rather than being erased by the rollback.
					$current = get_option( 'wp_mcp_ai_settings', array() );
					$current = is_array( $current ) ? $current : array();
					update_option( 'wp_mcp_ai_settings', array_merge( $current, $snapshot['settings'] ) );
				}
				if ( isset( $snapshot['presets'] ) ) {
					update_option( 'wp_mcp_ai_onboarding_presets', $snapshot['presets'], false );
				}
			}

			foreach ( array(
				self::STATE_OPTION,
				self::SEEDED_OPTION,
				self::SNAPSHOT_OPTION,
				self::FIRST_WIN_OPTION,
				'wp_mcp_ai_onboarding_complete',
				'wp_mcp_ai_onboarding_verification',
				'wp_mcp_ai_onboarding_consent',
				'wp_mcp_ai_onboarding_cost_cap',
				'wp_mcp_ai_onboarding_blueprint',
				'wp_mcp_ai_onboarding_recommendation',
			) as $option ) {
				delete_option( $option );
			}

			wp_send_json_success( array( 'next_url' => $this->wizard_url( 1 ) ) );
		}

		// ---------------------------------------------------------------------
		// State and helpers
		// ---------------------------------------------------------------------

		/**
		 * Verify nonce and capability.
		 *
		 * @return void
		 */
		private function verify_request() {
			check_ajax_referer( self::NONCE, 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'mcp-ai-wpoos' ) ) );
			}
		}

		/**
		 * Return onboarding state.
		 *
		 * @return array
		 */
		private function get_state() {
			$state = get_option( self::STATE_OPTION, array() );
			$state = is_array( $state ) ? $state : array();

			return wp_parse_args(
				$state,
				array(
					'version'       => 1,
					'step'          => 1,
					'mode'          => '',
					'tier'          => '',
					'provider'      => '',
					'blueprint'     => '',
					'profile_built' => false,
					'consent'       => false,
					'started_at'    => '',
					'updated_at'    => '',
					'completed_at'  => '',
				)
			);
		}

		/**
		 * Merge state.
		 *
		 * @param array $patch State patch.
		 * @return array
		 */
		private function update_state( $patch ) {
			$state               = array_merge( $this->get_state(), (array) $patch );
			$state['updated_at'] = gmdate( 'c' );
			update_option( self::STATE_OPTION, $state, false );
			return $state;
		}

		/**
		 * Return the site profile.
		 *
		 * @return array
		 */
		private function get_profile() {
			return WP_MCP_AI_Onboarding_Site_Profiler::get_profile();
		}

		/**
		 * Return selected preset keys.
		 *
		 * @return string[]
		 */
		private function get_selected_presets() {
			$state    = $this->get_state();
			$selected = get_option( 'wp_mcp_ai_onboarding_presets', array() );
			$selected = is_array( $selected ) ? $selected : array();

			if ( empty( $selected ) && ! empty( $state['blueprint'] ) ) {
				$selected = WP_MCP_AI_Onboarding_Blueprints::get_required_preset_keys( $state['blueprint'] );
			}

			return array_values( array_unique( array_map( 'sanitize_key', $selected ) ) );
		}

		/**
		 * Return seeded assistant data.
		 *
		 * @return array
		 */
		private function get_seeded() {
			$seeded = get_option( self::SEEDED_OPTION, array() );
			$seeded = is_array( $seeded ) ? $seeded : array();

			return wp_parse_args(
				$seeded,
				array(
					'blueprint'  => '',
					'assistants' => array(),
					'created_at' => '',
				)
			);
		}

		/**
		 * Return a wizard step URL.
		 *
		 * @param int $step Step.
		 * @return string
		 */
		private function wizard_url( $step ) {
			return add_query_arg(
				array(
					'page' => WP_MCP_AI_Onboarding_Wizard::PAGE_SLUG,
					'step' => absint( $step ),
				),
				admin_url( 'admin.php' )
			);
		}

		/**
		 * Format preset labels.
		 *
		 * @param array $keys    Preset keys.
		 * @param array $presets Preset gallery.
		 * @return string
		 */
		private function format_preset_labels( $keys, $presets ) {
			$labels = array();
			foreach ( (array) $keys as $key ) {
				$labels[] = isset( $presets[ $key ]['label'] ) ? $presets[ $key ]['label'] : $key;
			}

			return $labels ? implode( ', ', $labels ) : __( 'No assistants selected', 'mcp-ai-wpoos' );
		}

		/**
		 * Register the Setup Health dashboard widget.
		 *
		 * @return void
		 */
		public function register_dashboard_widget() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			wp_add_dashboard_widget(
				'wp_mcp_ai_setup_health',
				__( 'NV oOS Setup Health', 'mcp-ai-wpoos' ),
				array( $this, 'render_dashboard_widget' )
			);
		}

		/**
		 * Render the Setup Health widget.
		 *
		 * @return void
		 */
		public function render_dashboard_widget() {
			$score  = WP_MCP_AI_Onboarding_Verifier::get_score();
			$issue  = WP_MCP_AI_Onboarding_Verifier::get_next_issue();
			$setup  = $this->wizard_url( 1 );
			$verify = $this->wizard_url( 5 );

			echo '<div class="wp-mcp-ai-v2-health">';
			printf(
				'<p><strong>%s</strong></p>',
				esc_html(
					sprintf(
						/* translators: 1: verified, 2: applicable */
						__( '%1$d of %2$d checks healthy', 'mcp-ai-wpoos' ),
						(int) $score['verified'],
						(int) $score['applicable']
					)
				)
			);

			if ( $issue ) {
				printf(
					'<p>%s <strong>%s</strong> — %s</p>',
					esc_html__( 'Next:', 'mcp-ai-wpoos' ),
					esc_html( ucfirst( str_replace( '_', ' ', $issue['pillar'] ) ) ),
					esc_html( $issue['message'] )
				);
			} else {
				echo '<p>' . esc_html__( 'Everything is healthy.', 'mcp-ai-wpoos' ) . '</p>';
			}

			printf(
				'<p><a href="%1$s" class="button button-primary">%2$s</a> <a href="%3$s" class="button">%4$s</a></p>',
				esc_url( $verify ),
				esc_html__( 'Re-check', 'mcp-ai-wpoos' ),
				esc_url( $setup ),
				esc_html__( 'Open setup', 'mcp-ai-wpoos' )
			);
			echo '</div>';
		}
	}
}
