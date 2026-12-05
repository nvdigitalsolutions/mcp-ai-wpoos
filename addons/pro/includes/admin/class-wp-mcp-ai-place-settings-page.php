<?php
/**
 * Place Settings Page
 *
 * Provides settings page for configuring AI provider, model, and assistant
 * for Place Research & Add functionality.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load base class.
require_once WP_MCP_AI_PRO_PATH . 'includes/admin/class-wp-mcp-ai-cpt-settings-page-base.php';

/**
 * Place Settings Page
 */
class WP_MCP_AI_Place_Settings_Page extends WP_MCP_AI_CPT_Settings_Page_Base {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->option_name = 'wp_mcp_ai_place_settings';
		$this->post_type   = 'mcp_ai_place';
		$this->page_title  = __( 'Place Settings', 'mcp-ai-wpoos-pro' );
		$this->menu_title  = __( 'Settings', 'mcp-ai-wpoos-pro' );
		$this->page_slug   = 'place-settings';

		// Call parent constructor to set up hooks.
		parent::__construct();
	}

	/**
	 * Render overview tab.
	 *
	 * @since 1.2.0
	 */
	protected function render_overview_tab() {
		?>
		<h2><?php esc_html_e( 'Place Toolkit Overview', 'mcp-ai-wpoos-pro' ); ?></h2>
		
		<p><?php esc_html_e( 'Location and place management system with AI-powered research, geocoding, and structured data for businesses, landmarks, and points of interest.', 'mcp-ai-wpoos-pro' ); ?></p>

		<h3><?php esc_html_e( 'Key Features', 'mcp-ai-wpoos-pro' ); ?></h3>
		<ul>
			<li><?php esc_html_e( 'Place Management: Create and manage locations with full address details', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'AI Research: Discover and research places automatically', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'Geocoding: Convert addresses to coordinates and reverse geocoding', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'Search & Save: Search for places and save them to your database', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'Structured Data: Store addresses, phone numbers, opening hours, ratings', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'Categories: Organize places by type (restaurants, hotels, landmarks, etc.)', 'mcp-ai-wpoos-pro' ); ?></li>
		</ul>

		<h3><?php esc_html_e( 'Use Cases', 'mcp-ai-wpoos-pro' ); ?></h3>
		<ul>
			<li><?php esc_html_e( 'Business directories and local search websites', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'Travel guides and tourism platforms', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'Real estate and property listings', 'mcp-ai-wpoos-pro' ); ?></li>
			<li><?php esc_html_e( 'Event venues and location databases', 'mcp-ai-wpoos-pro' ); ?></li>
		</ul>
		<?php
	}

	/**
	 * Get tools list.
	 *
	 * @since 1.2.0
	 * @return array Tools list with slugs and names.
	 */
	protected function get_tools_list() {
		return array(
			'create_place'            => __( 'Create Place', 'mcp-ai-wpoos-pro' ),
			'list_places'             => __( 'List Places', 'mcp-ai-wpoos-pro' ),
			'get_place'               => __( 'Get Place', 'mcp-ai-wpoos-pro' ),
			'update_place'            => __( 'Update Place', 'mcp-ai-wpoos-pro' ),
			'delete_place'            => __( 'Delete Place', 'mcp-ai-wpoos-pro' ),
			'research_place'          => __( 'Research Place', 'mcp-ai-wpoos-pro' ),
			'search_and_save_places'  => __( 'Search and Save Places', 'mcp-ai-wpoos-pro' ),
			'import_places'           => __( 'Import Places (Bulk)', 'mcp-ai-wpoos-pro' ),
			'import_places_from_html' => __( 'Import Places from HTML', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		// Call parent to register base fields (assistant).
		parent::register_settings();

		// Add place-specific settings.
		add_settings_field(
			'enable_research',
			__( 'Enable Research & Add', 'mcp-ai-wpoos-pro' ),
			array( $this, 'render_enable_research_field' ),
			$this->option_name,
			$this->option_name . '_section'
		);

		add_settings_field(
			'enable_providers',
			__( 'Partner integrations', 'mcp-ai-wpoos-pro' ),
			array( $this, 'render_enable_providers_field' ),
			$this->option_name,
			$this->option_name . '_section'
		);

		add_settings_field(
			'tripadvisor_settings',
			__( 'Tripadvisor', 'mcp-ai-wpoos-pro' ),
			array( $this, 'render_tripadvisor_fields' ),
			$this->option_name,
			$this->option_name . '_section'
		);

		add_settings_field(
			'booking_settings',
			__( 'Booking.com', 'mcp-ai-wpoos-pro' ),
			array( $this, 'render_booking_fields' ),
			$this->option_name,
			$this->option_name . '_section'
		);

		add_settings_field(
			'ubereats_settings',
			__( 'Uber Eats', 'mcp-ai-wpoos-pro' ),
			array( $this, 'render_ubereats_fields' ),
			$this->option_name,
			$this->option_name . '_section'
		);
	}

	/**
	 * Render the partner master switch.
	 *
	 * @return void
	 */
	public function render_enable_providers_field() {
		$options = get_option( $this->option_name, array() );
		$value   = isset( $options['enable_providers'] ) ? (bool) $options['enable_providers'] : true;
		?>
		<label>
			<input
				type="checkbox"
				name="<?php echo esc_attr( $this->option_name ); ?>[enable_providers]"
				value="1"
				<?php checked( $value, true ); ?>
			/>
			<?php esc_html_e( 'Show partner links (Tripadvisor, Booking.com, Uber Eats) on place records', 'mcp-ai-wpoos-pro' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'Identifiers and outbound links only. Tripadvisor licensed content is never stored or rendered by the toolkit; it remains a runtime, non-indexable surface behind an explicit opt-in.', 'mcp-ai-wpoos-pro' ); ?>
		</p>
		<?php
	}

	/**
	 * Render a text input for a settings key.
	 *
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $description Description.
	 * @param string $type        Input type.
	 * @return void
	 */
	private function render_text_field( $key, $label, $description = '', $type = 'text' ) {
		$options = get_option( $this->option_name, array() );
		$value   = isset( $options[ $key ] ) ? (string) $options[ $key ] : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><br />
			<input
				type="<?php echo esc_attr( $type ); ?>"
				class="regular-text"
				name="<?php echo esc_attr( $this->option_name ); ?>[<?php echo esc_attr( $key ); ?>]"
				id="<?php echo esc_attr( $key ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				autocomplete="off"
			/>
		</p>
		<?php if ( $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render Tripadvisor provider settings.
	 *
	 * @return void
	 */
	public function render_tripadvisor_fields() {
		$options = get_option( $this->option_name, array() );
		$mode    = isset( $options['tripadvisor_display_mode'] ) ? (string) $options['tripadvisor_display_mode'] : 'link_only';
		$this->render_text_field( 'tripadvisor_api_key', __( 'Content API key', 'mcp-ai-wpoos-pro' ), __( 'Self-serve key. 5,000 calls/month free, then usage-based. Leave empty for link-only integration.', 'mcp-ai-wpoos-pro' ), 'password' );
		$this->render_text_field( 'tripadvisor_partner_id', __( 'Affiliate / partner id', 'mcp-ai-wpoos-pro' ), __( 'Appended to outbound Tripadvisor links as m=<id>.', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'tripadvisor_tracking_url', __( 'Network deeplink URL', 'mcp-ai-wpoos-pro' ), __( 'Optional. The tracking link your affiliate network issued (Impact or a Tripadvisor network partner). The listing URL is appended as u=. Preferred over the bare partner id when you have one.', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'tripadvisor_language', __( 'Language', 'mcp-ai-wpoos-pro' ), __( 'ISO language for API responses (default en).', 'mcp-ai-wpoos-pro' ) );
		?>
		<p>
			<label for="tripadvisor_display_mode"><?php esc_html_e( 'Display mode', 'mcp-ai-wpoos-pro' ); ?></label><br />
			<select id="tripadvisor_display_mode" name="<?php echo esc_attr( $this->option_name ); ?>[tripadvisor_display_mode]">
				<option value="link_only" <?php selected( $mode, 'link_only' ); ?>><?php esc_html_e( 'Link only (recommended)', 'mcp-ai-wpoos-pro' ); ?></option>
				<option value="runtime" <?php selected( $mode, 'runtime' ); ?>><?php esc_html_e( 'Runtime content (managed/SSR, non-indexable)', 'mcp-ai-wpoos-pro' ); ?></option>
			</select>
		</p>
		<p class="description">
			<?php esc_html_e( 'Tripadvisor requires attribution, a 24-hour maximum cache, and non-indexable displays, and forbids placing its content beside a third-party booking function. A static site must stay link-only.', 'mcp-ai-wpoos-pro' ); ?>
		</p>
		<?php
	}

	/**
	 * Render Booking.com provider settings.
	 *
	 * @return void
	 */
	public function render_booking_fields() {
		$this->render_text_field( 'booking_affiliate_id', __( 'Affiliate id (aid)', 'mcp-ai-wpoos-pro' ), __( 'Appended to every Booking.com deep link. No API key is needed for affiliate links.', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'booking_label', __( 'Label prefix', 'mcp-ai-wpoos-pro' ), __( 'Prefixes the per-placement label so clicks are attributable (e.g. jamaicasbest).', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'booking_currency', __( 'Currency', 'mcp-ai-wpoos-pro' ), __( 'ISO 4217 code appended as selected_currency (optional).', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'booking_language', __( 'Language', 'mcp-ai-wpoos-pro' ), __( 'Language code appended as lang (optional).', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'booking_demand_api_key', __( 'Demand API credential', 'mcp-ai-wpoos-pro' ), __( 'Approved partners only. Leave empty to use affiliate deep links; the toolkit never scrapes availability.', 'mcp-ai-wpoos-pro' ), 'password' );
	}

	/**
	 * Render Uber Eats provider settings.
	 *
	 * @return void
	 */
	public function render_ubereats_fields() {
		$this->render_text_field( 'ubereats_tracking_url', __( 'Network deeplink URL', 'mcp-ai-wpoos-pro' ), __( 'Optional. The Impact (or other network) tracking link issued for your account. The store URL is appended as u=. This is the supported attribution path; a bare tracking id alone is analytics-only.', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'ubereats_affiliate_id', __( 'Tracking id', 'mcp-ai-wpoos-pro' ), __( 'Only when your market issues a direct query parameter. Appends the id when a parameter is named below.', 'mcp-ai-wpoos-pro' ) );
		$this->render_text_field( 'ubereats_affiliate_param', __( 'Tracking parameter', 'mcp-ai-wpoos-pro' ), __( 'Query parameter for the tracking id (market-dependent; leave empty to disable). Ignored when a network deeplink is set.', 'mcp-ai-wpoos-pro' ) );
		?>
		<p class="description">
			<?php esc_html_e( 'Uber Eats developer access is merchant-side (stores, menus, orders). The toolkit stores the store URL/UUID and generates web and app deep links; it never places consumer orders.', 'mcp-ai-wpoos-pro' ); ?>
		</p>
		<?php
	}

	/**
	 * Render enable research field.
	 */
	public function render_enable_research_field() {
		$options = get_option( $this->option_name, array() );
		$value   = isset( $options['enable_research'] ) ? (bool) $options['enable_research'] : true;

		?>
		<label>
			<input
				type="checkbox"
				name="<?php echo esc_attr( $this->option_name ); ?>[enable_research]"
				id="enable_research"
				value="1"
				<?php checked( $value, true ); ?>
			/>
			<?php esc_html_e( 'Enable the Research & Add page for place research', 'mcp-ai-wpoos-pro' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'When enabled, users can access the Research & Add page to create places using AI assistance.', 'mcp-ai-wpoos-pro' ); ?>
		</p>
		<?php
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $input Settings input.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		// Call parent sanitization for base fields.
		$sanitized = parent::sanitize_settings( $input );

		// Add place-specific sanitization.
		if ( isset( $input['enable_research'] ) ) {
			$sanitized['enable_research'] = (bool) $input['enable_research'];
		} else {
			$sanitized['enable_research'] = false;
		}

		$sanitized['enable_providers'] = ! empty( $input['enable_providers'] );

		$text_keys = array(
			'tripadvisor_partner_id',
			'tripadvisor_tracking_url',
			'tripadvisor_language',
			'booking_affiliate_id',
			'booking_label',
			'booking_language',
			'ubereats_tracking_url',
			'ubereats_affiliate_id',
			'ubereats_affiliate_param',
		);
		foreach ( $text_keys as $key ) {
			$sanitized[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
		}

		$secret_keys = array( 'tripadvisor_api_key', 'booking_demand_api_key' );
		foreach ( $secret_keys as $key ) {
			$sanitized[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
		}

		$sanitized['booking_currency'] = isset( $input['booking_currency'] ) ? strtoupper( sanitize_text_field( (string) $input['booking_currency'] ) ) : '';
		if ( $sanitized['booking_currency'] && ! preg_match( '/^[A-Z]{3}$/', $sanitized['booking_currency'] ) ) {
			$sanitized['booking_currency'] = '';
		}

		$mode                                  = isset( $input['tripadvisor_display_mode'] ) ? sanitize_key( $input['tripadvisor_display_mode'] ) : 'link_only';
		$sanitized['tripadvisor_display_mode'] = in_array( $mode, array( 'link_only', 'runtime' ), true ) ? $mode : 'link_only';

		return $sanitized;
	}
}

// Initialize.
new WP_MCP_AI_Place_Settings_Page();
