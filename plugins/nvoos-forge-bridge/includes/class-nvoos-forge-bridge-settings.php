<?php
/**
 * Settings — options, sanitization, and the admin page.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge;

/**
 * Option access + the Settings → Forge Bridge page.
 */
final class Settings {

	/**
	 * GitHub dispatches URL (empty = webhook disabled).
	 */
	public const OPTION_REBUILD_URL = 'nvoos_forge_bridge_rebuild_url';

	/**
	 * GitHub token for the dispatch POST (never echoed back).
	 */
	public const OPTION_REBUILD_TOKEN = 'nvoos_forge_bridge_rebuild_token';

	/**
	 * Managed-frontend revalidate endpoint (Proposal 135) — the forged site's
	 * `POST /api/revalidate`. Empty disables the direct-invalidation hop.
	 */
	public const OPTION_REVALIDATE_URL = 'nvoos_forge_bridge_revalidate_url';

	/**
	 * Bearer token for the revalidate endpoint (never echoed back).
	 */
	public const OPTION_REVALIDATE_TOKEN = 'nvoos_forge_bridge_revalidate_token';

	/**
	 * Shared HMAC secret (never echoed back; verifies inbound triggers and
	 * signs outbound dispatch payloads).
	 */
	public const OPTION_REBUILD_SECRET = 'nvoos_forge_bridge_rebuild_secret';

	/**
	 * Event type sent in the dispatch payload.
	 */
	public const OPTION_REBUILD_EVENT = 'nvoos_forge_bridge_rebuild_event';

	/**
	 * Master enable flag (1/0).
	 */
	public const OPTION_REBUILD_ENABLED = 'nvoos_forge_bridge_rebuild_enabled';

	/**
	 * Forms: master enable flag (1/0). Disabled = the submit route 404s.
	 */
	public const OPTION_FORMS_ENABLED = 'nvoos_forge_bridge_forms_enabled';

	/**
	 * Forms: CORS allowlist — one static origin per line.
	 */
	public const OPTION_FORMS_ORIGINS = 'nvoos_forge_bridge_forms_origins';

	/**
	 * Forms: optional captcha provider ('' or 'turnstile').
	 */
	public const OPTION_FORMS_CAPTCHA_PROVIDER = 'nvoos_forge_bridge_forms_captcha_provider';

	/**
	 * Forms: captcha secret (write-only, never echoed).
	 */
	public const OPTION_FORMS_CAPTCHA_SECRET = 'nvoos_forge_bridge_forms_captcha_secret';

	/**
	 * Forms: captcha site key (public; copied into the static site's config).
	 */
	public const OPTION_FORMS_CAPTCHA_SITE_KEY = 'nvoos_forge_bridge_forms_captcha_site_key';

	/**
	 * Redirects: export the redirect plugins' stored rules (1/0). Off by
	 * default — an opt-in, read-only build input.
	 */
	public const OPTION_REDIRECTS_ENABLED = 'nvoos_forge_bridge_redirects_enabled';

	/**
	 * Redirects: optional shared token. Empty = public (the operator opted in);
	 * non-empty = the caller must send X-Forge-Redirects-Token or a Bearer token.
	 */
	public const OPTION_REDIRECTS_TOKEN = 'nvoos_forge_bridge_redirects_token';

	/**
	 * Media inventory: publish the attachment list for forged frontends (1/0).
	 * On by default — it exposes only metadata WordPress already publishes
	 * beside every rendered image, and the forge cannot curate a library
	 * without it.
	 */
	public const OPTION_MEDIA_ENABLED = 'nvoos_forge_bridge_media_enabled';

	/**
	 * Media inventory: optional shared token. Empty = public (the operator
	 * opted in); non-empty = the caller must send X-Forge-Media-Token or a
	 * Bearer token.
	 */
	public const OPTION_MEDIA_TOKEN = 'nvoos_forge_bridge_media_token';

	/**
	 * The public frontend origin the CMS front end redirects to. Empty = off.
	 */
	public const OPTION_PUBLIC_ORIGIN = 'nvoos_forge_bridge_public_origin';

	/**
	 * Whether front-end requests redirect to the public origin (1/0).
	 */
	public const OPTION_FRONTEND_REDIRECT_ENABLED = 'nvoos_forge_bridge_frontend_redirect_enabled';

	/**
	 * Whether signed-in editors may browse the CMS front end (1/0). On by
	 * default so previews and theme checks keep working.
	 */
	public const OPTION_FRONTEND_REDIRECT_ALLOW_EDITORS = 'nvoos_forge_bridge_frontend_redirect_allow_editors';

	/**
	 * Default event type.
	 */
	public const DEFAULT_EVENT = 'nvoos-forge-content-changed';

	/**
	 * All option keys (used by uninstall.php).
	 *
	 * @return string[]
	 */
	public static function option_keys(): array {
		return array(
			self::OPTION_REBUILD_URL,
			self::OPTION_REBUILD_TOKEN,
			self::OPTION_REBUILD_SECRET,
			self::OPTION_REBUILD_EVENT,
			self::OPTION_REBUILD_ENABLED,
			self::OPTION_REVALIDATE_URL,
			self::OPTION_REVALIDATE_TOKEN,
			self::OPTION_FORMS_ENABLED,
			self::OPTION_FORMS_ORIGINS,
			self::OPTION_FORMS_CAPTCHA_PROVIDER,
			self::OPTION_FORMS_CAPTCHA_SECRET,
			self::OPTION_FORMS_CAPTCHA_SITE_KEY,
			self::OPTION_REDIRECTS_ENABLED,
			self::OPTION_REDIRECTS_TOKEN,
			self::OPTION_MEDIA_ENABLED,
			self::OPTION_MEDIA_TOKEN,
			self::OPTION_PUBLIC_ORIGIN,
			self::OPTION_FRONTEND_REDIRECT_ENABLED,
			self::OPTION_FRONTEND_REDIRECT_ALLOW_EDITORS,
		);
	}

	/**
	 * The dispatch URL (trailing slashes trimmed) or '' when unset.
	 *
	 * @return string
	 */
	public static function rebuild_url(): string {
		return untrailingslashit( (string) get_option( self::OPTION_REBUILD_URL, '' ) );
	}

	/**
	 * The GitHub token or ''.
	 *
	 * @return string
	 */
	public static function rebuild_token(): string {
		return (string) get_option( self::OPTION_REBUILD_TOKEN, '' );
	}

	/**
	 * The managed frontend's revalidate endpoint (trailing slashes trimmed)
	 * or '' when unset.
	 *
	 * @return string
	 */
	public static function revalidate_url(): string {
		return untrailingslashit( (string) get_option( self::OPTION_REVALIDATE_URL, '' ) );
	}

	/**
	 * The revalidate bearer token ('' when unset).
	 *
	 * @return string
	 */
	public static function revalidate_token(): string {
		return (string) get_option( self::OPTION_REVALIDATE_TOKEN, '' );
	}

	/**
	 * Whether the direct-invalidation hop can fire (URL + token present).
	 *
	 * @return bool
	 */
	public static function revalidate_configured(): bool {
		return '' !== self::revalidate_url() && '' !== self::revalidate_token();
	}

	/**
	 * The shared HMAC secret or ''.
	 *
	 * @return string
	 */
	public static function rebuild_secret(): string {
		return (string) get_option( self::OPTION_REBUILD_SECRET, '' );
	}

	/**
	 * The event type (sanitized to a slug).
	 *
	 * @return string
	 */
	public static function rebuild_event(): string {
		$event = (string) get_option( self::OPTION_REBUILD_EVENT, self::DEFAULT_EVENT );
		return '' === $event ? self::DEFAULT_EVENT : $event;
	}

	/**
	 * Whether the webhook is enabled AND configured.
	 *
	 * @return bool
	 */
	public static function rebuild_enabled(): bool {
		return '1' === (string) get_option( self::OPTION_REBUILD_ENABLED, '0' );
	}

	/**
	 * Whether the form bridge is enabled.
	 *
	 * @return bool
	 */
	public static function forms_enabled(): bool {
		return '1' === (string) get_option( self::OPTION_FORMS_ENABLED, '0' );
	}

	/**
	 * Normalize an origin to the comparable shape (scheme://host[:port],
	 * lowercase, no trailing slash).
	 *
	 * @param string $origin Origin.
	 * @return string
	 */
	public static function normalize_origin( $origin ) {
		$origin = untrailingslashit( strtolower( trim( (string) $origin ) ) );
		if ( '' === $origin ) {
			return '';
		}
		$parsed = wp_parse_url( $origin );
		if ( empty( $parsed['host'] ) ) {
			return $origin;
		}
		$scheme = isset( $parsed['scheme'] ) ? $parsed['scheme'] : 'https';
		$port   = isset( $parsed['port'] ) ? ':' . $parsed['port'] : '';
		return $scheme . '://' . $parsed['host'] . $port;
	}

	/**
	 * The configured static origins (normalized), one per entry.
	 *
	 * @return string[]
	 */
	public static function forms_origins(): array {
		$raw     = (string) get_option( self::OPTION_FORMS_ORIGINS, '' );
		$origins = array();
		foreach ( preg_split( '/[\r\n]+/', $raw ) as $line ) {
			$normalized = self::normalize_origin( $line );
			if ( '' !== $normalized ) {
				$origins[] = $normalized;
			}
		}
		return array_values( array_unique( $origins ) );
	}

	/**
	 * Whether an origin is allowlisted.
	 *
	 * @param string $origin Origin.
	 * @return bool
	 */
	public static function forms_origin_allowed( $origin ): bool {
		$normalized = self::normalize_origin( $origin );
		return '' !== $normalized && in_array( $normalized, self::forms_origins(), true );
	}

	/**
	 * The captcha provider ('' or 'turnstile').
	 *
	 * @return string
	 */
	public static function forms_captcha_provider(): string {
		$provider = (string) get_option( self::OPTION_FORMS_CAPTCHA_PROVIDER, '' );
		return 'turnstile' === $provider ? $provider : '';
	}

	/**
	 * The captcha secret (write-only in the UI).
	 *
	 * @return string
	 */
	public static function forms_captcha_secret(): string {
		return (string) get_option( self::OPTION_FORMS_CAPTCHA_SECRET, '' );
	}

	/**
	 * The captcha site key.
	 *
	 * @return string
	 */
	public static function forms_captcha_site_key(): string {
		return sanitize_text_field( (string) get_option( self::OPTION_FORMS_CAPTCHA_SITE_KEY, '' ) );
	}

	/**
	 * Whether captcha verification is active (provider + secret set).
	 *
	 * @return bool
	 */
	public static function forms_captcha_enabled(): bool {
		return 'turnstile' === self::forms_captcha_provider() && '' !== self::forms_captcha_secret();
	}

	/**
	 * Whether the stored-redirects export is enabled.
	 *
	 * @return bool
	 */
	public static function redirects_enabled(): bool {
		return '1' === (string) get_option( self::OPTION_REDIRECTS_ENABLED, '0' );
	}

	/**
	 * The optional shared token for the redirects export ('' = public).
	 *
	 * @return string
	 */
	public static function redirects_token(): string {
		return (string) get_option( self::OPTION_REDIRECTS_TOKEN, '' );
	}

	/**
	 * Whether the media inventory route is enabled.
	 *
	 * @return bool
	 */
	public static function media_enabled(): bool {
		return '1' === (string) get_option( self::OPTION_MEDIA_ENABLED, '1' );
	}

	/**
	 * The optional shared token for the media inventory ('' = public).
	 *
	 * @return string
	 */
	public static function media_token(): string {
		return (string) get_option( self::OPTION_MEDIA_TOKEN, '' );
	}

	/**
	 * The public frontend origin (no trailing slash). A `NVOOS_FORGE_PUBLIC_ORIGIN`
	 * constant in wp-config wins, so a fleet can pin it without database state.
	 *
	 * @return string
	 */
	public static function public_origin(): string {
		$origin = defined( 'NVOOS_FORGE_PUBLIC_ORIGIN' )
			? (string) NVOOS_FORGE_PUBLIC_ORIGIN
			: (string) get_option( self::OPTION_PUBLIC_ORIGIN, '' );
		return untrailingslashit( trim( $origin ) );
	}

	/**
	 * Whether front-end requests redirect to the public origin.
	 *
	 * @return bool
	 */
	public static function frontend_redirect_enabled(): bool {
		return '1' === (string) get_option( self::OPTION_FRONTEND_REDIRECT_ENABLED, '0' );
	}

	/**
	 * Whether signed-in editors may browse the CMS front end.
	 *
	 * @return bool
	 */
	public static function frontend_redirect_allow_editors(): bool {
		return '1' === (string) get_option( self::OPTION_FRONTEND_REDIRECT_ALLOW_EDITORS, '1' );
	}

	/**
	 * Whether the forms bridge is enabled AND has an origin allowlist.
	 *
	 * @return bool
	 */
	public static function forms_configured(): bool {
		return self::forms_enabled() && count( self::forms_origins() ) > 0;
	}

	/**
	 * Whether the webhook can fire (enabled + URL + token + secret present).
	 *
	 * @return bool
	 */
	public static function rebuild_configured(): bool {
		return self::rebuild_enabled()
			&& '' !== self::rebuild_url()
			&& '' !== self::rebuild_token()
			&& '' !== self::rebuild_secret();
	}

	/**
	 * Nonce action for the settings form.
	 *
	 * @return string
	 */
	public static function nonce_action(): string {
		return 'nvoos_forge_bridge_save_settings';
	}

	/**
	 * Handle the settings POST. Fires on admin_post_ so the nonce gate and
	 * capability check live in one auditable place.
	 *
	 * @return void
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'nvoos-forge-bridge' ) );
		}
		check_admin_referer( self::nonce_action() );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$url = isset( $_POST['rebuild_url'] ) ? sanitize_text_field( wp_unslash( $_POST['rebuild_url'] ) ) : '';
		if ( '' !== $url && ! wp_http_validate_url( $url ) ) {
			$url = '';
		}
		update_option( self::OPTION_REBUILD_URL, $url );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$token = isset( $_POST['rebuild_token'] ) ? sanitize_text_field( wp_unslash( $_POST['rebuild_token'] ) ) : '';
		if ( '' !== $token ) {
			update_option( self::OPTION_REBUILD_TOKEN, $token );
		}

		// The secret is write-only: an empty field keeps the stored value.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$secret = isset( $_POST['rebuild_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['rebuild_secret'] ) ) : '';
		if ( '' !== $secret ) {
			update_option( self::OPTION_REBUILD_SECRET, $secret );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$event = isset( $_POST['rebuild_event'] ) ? sanitize_title( wp_unslash( $_POST['rebuild_event'] ) ) : '';
		update_option( self::OPTION_REBUILD_EVENT, '' === $event ? self::DEFAULT_EVENT : $event );

		// Direct invalidation (Proposal 135) — the managed frontend's
		// /api/revalidate; independent of the GitHub dispatch.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$revalidate_url = isset( $_POST['revalidate_url'] ) ? sanitize_text_field( wp_unslash( $_POST['revalidate_url'] ) ) : '';
		if ( '' !== $revalidate_url && ! wp_http_validate_url( $revalidate_url ) ) {
			$revalidate_url = '';
		}
		update_option( self::OPTION_REVALIDATE_URL, $revalidate_url );

		// The revalidate token is write-only: an empty field keeps the stored value.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$revalidate_token = isset( $_POST['revalidate_token'] ) ? sanitize_text_field( wp_unslash( $_POST['revalidate_token'] ) ) : '';
		if ( '' !== $revalidate_token ) {
			update_option( self::OPTION_REVALIDATE_TOKEN, $revalidate_token );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$enabled = isset( $_POST['rebuild_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['rebuild_enabled'] ) ) ? '1' : '0';
		update_option( self::OPTION_REBUILD_ENABLED, $enabled );

		// Forms: master switch, origin allowlist (absolute origins only),
		// and the optional captcha.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$forms_enabled = isset( $_POST['forms_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['forms_enabled'] ) ) ? '1' : '0';
		update_option( self::OPTION_FORMS_ENABLED, $forms_enabled );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$origins_raw = isset( $_POST['forms_origins'] ) ? sanitize_textarea_field( wp_unslash( $_POST['forms_origins'] ) ) : '';
		$origins     = array();
		foreach ( preg_split( '/[\r\n]+/', $origins_raw ) as $line ) {
			$origin = trim( (string) $line );
			if ( '' === $origin || 1 !== preg_match( '#^https?://#i', $origin ) ) {
				continue;
			}
			$normalized = self::normalize_origin( $origin );
			if ( '' !== $normalized ) {
				$origins[] = $normalized;
			}
		}
		update_option( self::OPTION_FORMS_ORIGINS, implode( "\n", array_unique( $origins ) ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$provider = isset( $_POST['forms_captcha_provider'] ) ? sanitize_key( wp_unslash( $_POST['forms_captcha_provider'] ) ) : '';
		update_option( self::OPTION_FORMS_CAPTCHA_PROVIDER, in_array( $provider, array( '', 'turnstile' ), true ) ? $provider : '' );

		// The captcha secret is write-only: an empty field keeps the stored value.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$captcha_secret = isset( $_POST['forms_captcha_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['forms_captcha_secret'] ) ) : '';
		if ( '' !== $captcha_secret ) {
			update_option( self::OPTION_FORMS_CAPTCHA_SECRET, $captcha_secret );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$captcha_site_key = isset( $_POST['forms_captcha_site_key'] ) ? sanitize_text_field( wp_unslash( $_POST['forms_captcha_site_key'] ) ) : '';
		update_option( self::OPTION_FORMS_CAPTCHA_SITE_KEY, $captcha_site_key );

		// Redirects export: opt-in switch + optional write-only token.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$redirects_enabled = isset( $_POST['redirects_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['redirects_enabled'] ) ) ? '1' : '0';
		update_option( self::OPTION_REDIRECTS_ENABLED, $redirects_enabled );

		// The token is write-only: an empty field keeps the stored value.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$redirects_token = isset( $_POST['redirects_token'] ) ? sanitize_text_field( wp_unslash( $_POST['redirects_token'] ) ) : '';
		if ( '' !== $redirects_token ) {
			update_option( self::OPTION_REDIRECTS_TOKEN, $redirects_token );
		}

		// Media inventory: on by default; the checkbox posts only when checked.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$media_enabled = isset( $_POST['media_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['media_enabled'] ) ) ? '1' : '0';
		update_option( self::OPTION_MEDIA_ENABLED, $media_enabled );

		// The token is write-only: an empty field keeps the stored value.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$media_token = isset( $_POST['media_token'] ) ? sanitize_text_field( wp_unslash( $_POST['media_token'] ) ) : '';
		if ( '' !== $media_token ) {
			update_option( self::OPTION_MEDIA_TOKEN, $media_token );
		}

		// Front-end redirect: the CMS is a content store, not a public site.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$public_origin = isset( $_POST['public_origin'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_POST['public_origin'] ) ), array( 'http', 'https' ) ) : '';
		update_option( self::OPTION_PUBLIC_ORIGIN, untrailingslashit( $public_origin ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$frontend_redirect = isset( $_POST['frontend_redirect_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['frontend_redirect_enabled'] ) ) ? '1' : '0';
		update_option( self::OPTION_FRONTEND_REDIRECT_ENABLED, $frontend_redirect );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer above.
		$allow_editors = isset( $_POST['frontend_redirect_allow_editors'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['frontend_redirect_allow_editors'] ) ) ? '1' : '0';
		update_option( self::OPTION_FRONTEND_REDIRECT_ALLOW_EDITORS, $allow_editors );

		$fallback = admin_url( 'options-general.php?page=nvoos-forge-bridge' );
		wp_safe_redirect( add_query_arg( 'updated', '1', wp_get_referer() ? wp_get_referer() : $fallback ) );
		exit;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$configured         = self::rebuild_configured();
		$forms_configured   = self::forms_configured();
		$redirect_providers = \NvoosForgeBridge\Rest\Redirects::active_providers();
		$cms_origin         = self::normalize_origin( home_url() );
		$revalidate_host    = strtolower( (string) wp_parse_url( self::revalidate_url(), PHP_URL_HOST ) );
		$cms_host           = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$revalidate_on_cms  = '' !== self::revalidate_url() && '' !== $revalidate_host && $revalidate_host === $cms_host;
		$origins            = self::forms_origins();
		$origins_only_cms   = array() !== $origins && array() === array_diff( $origins, array( $cms_origin ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Forge Bridge', 'nvoos-forge-bridge' ); ?></h1>
			<p>
				<?php esc_html_e( 'Fires a signed GitHub repository_dispatch when content changes, so the Astro Forge rebuilds the generated frontend. Configure the target repository, a token with dispatch rights, and a shared HMAC secret.', 'nvoos-forge-bridge' ); ?>
			</p>
			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- notice only. ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'nvoos-forge-bridge' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $configured ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'The rebuild webhook is not fully configured — content changes will not trigger rebuilds yet.', 'nvoos-forge-bridge' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $forms_configured ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Form submissions are not enabled — enable the bridge and allowlist your static origin before the forged forms go live.', 'nvoos-forge-bridge' ); ?></p></div>
			<?php endif; ?>
			<?php if ( self::redirects_enabled() && array() === $redirect_providers ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Redirect export is enabled but no supported redirect plugin (Redirection or Rank Math) was detected — the endpoint will return an empty list.', 'nvoos-forge-bridge' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $revalidate_on_cms ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'The revalidate endpoint points at this WordPress host. The /api/revalidate route lives on the public Astro frontend; a CMS URL answers 404.', 'nvoos-forge-bridge' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $origins_only_cms ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'The forms allowlist contains only this WordPress host. The managed frontend submits its own Origin; add the public frontend origin or every submission is rejected.', 'nvoos-forge-bridge' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nvoos_forge_bridge_save" />
				<?php wp_nonce_field( self::nonce_action() ); ?>
				<h2 class="title"><?php esc_html_e( 'Rebuild webhook', 'nvoos-forge-bridge' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="rebuild_enabled"><?php esc_html_e( 'Enable rebuild webhook', 'nvoos-forge-bridge' ); ?></label></th>
						<td><input type="checkbox" id="rebuild_enabled" name="rebuild_enabled" value="1" <?php checked( self::rebuild_enabled() ); ?> /></td>
					</tr>
					<tr>
						<th scope="row"><label for="rebuild_url"><?php esc_html_e( 'GitHub dispatches URL', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="rebuild_url" name="rebuild_url" value="<?php echo esc_attr( self::rebuild_url() ); ?>" placeholder="https://api.github.com/repos/OWNER/REPO/dispatches" />
							<p class="description"><?php esc_html_e( 'Empty disables the webhook.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rebuild_token"><?php esc_html_e( 'GitHub token', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="rebuild_token" name="rebuild_token" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $configured ? '••••••••' : '' ); ?>" />
							<p class="description"><?php esc_html_e( 'A repo-scoped token with dispatch rights. Leave blank to keep the stored value.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rebuild_secret"><?php esc_html_e( 'HMAC secret', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="rebuild_secret" name="rebuild_secret" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $configured ? '••••••••' : '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Signs outbound dispatch payloads and verifies inbound rebuild triggers. Leave blank to keep the stored value.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rebuild_event"><?php esc_html_e( 'Dispatch event type', 'nvoos-forge-bridge' ); ?></label></th>
						<td><input type="text" class="regular-text" id="rebuild_event" name="rebuild_event" value="<?php echo esc_attr( self::rebuild_event() ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="revalidate_url"><?php esc_html_e( 'Revalidate endpoint (managed sites)', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="revalidate_url" name="revalidate_url" value="<?php echo esc_attr( self::revalidate_url() ); ?>" placeholder="https://www.example.com/api/revalidate" />
							<p class="description"><?php esc_html_e( 'Purges the managed frontend cache by tag in seconds. Set this to the site\'s /api/revalidate URL and the shared NVOOS_REVALIDATE_TOKEN. Empty disables the hop; the GitHub dispatch still rebuilds.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="revalidate_token"><?php esc_html_e( 'Revalidate token', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="revalidate_token" name="revalidate_token" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( self::revalidate_configured() ? '••••••••' : '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Must equal the site\'s NVOOS_REVALIDATE_TOKEN. Leave blank to keep the stored value.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Forms (forged frontend submissions)', 'nvoos-forge-bridge' ); ?></h2>
				<p>
					<?php esc_html_e( 'The forged static site rebuilds your JetFormBuilder / Elementor Pro forms and posts submissions to this plugin, which dispatches them to the native handler — validation, storage, mail, and post-submit actions run exactly as on WordPress. The static origin must be allowlisted below (one per line).', 'nvoos-forge-bridge' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="forms_enabled"><?php esc_html_e( 'Enable form submissions', 'nvoos-forge-bridge' ); ?></label></th>
						<td><input type="checkbox" id="forms_enabled" name="forms_enabled" value="1" <?php checked( self::forms_enabled() ); ?> /></td>
					</tr>
					<tr>
						<th scope="row"><label for="forms_origins"><?php esc_html_e( 'Static origins (allowlist)', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<textarea class="large-text code" id="forms_origins" name="forms_origins" rows="3" placeholder="https://www.example.com"><?php echo esc_textarea( implode( "\n", self::forms_origins() ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'The static site origin(s) allowed to submit — one full origin per line. Requests from any other origin are rejected.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="forms_captcha_provider"><?php esc_html_e( 'Captcha (optional)', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<select id="forms_captcha_provider" name="forms_captcha_provider">
								<option value="" <?php selected( '', self::forms_captcha_provider() ); ?>><?php esc_html_e( 'None', 'nvoos-forge-bridge' ); ?></option>
								<option value="turnstile" <?php selected( 'turnstile', self::forms_captcha_provider() ); ?>><?php esc_html_e( 'Cloudflare Turnstile', 'nvoos-forge-bridge' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'When set, every submission must carry a fresh Turnstile token (action and hostname are pinned to your allowlisted origin).', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="forms_captcha_site_key"><?php esc_html_e( 'Turnstile site key', 'nvoos-forge-bridge' ); ?></label></th>
						<td><input type="text" class="regular-text" id="forms_captcha_site_key" name="forms_captcha_site_key" value="<?php echo esc_attr( self::forms_captcha_site_key() ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="forms_captcha_secret"><?php esc_html_e( 'Turnstile secret', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="forms_captcha_secret" name="forms_captcha_secret" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( self::forms_captcha_enabled() ? '••••••••' : '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Leave blank to keep the stored value.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
				</table>
				<h2 class="title"><?php esc_html_e( 'Stored redirects (static site export)', 'nvoos-forge-bridge' ); ?></h2>
				<p>
					<?php esc_html_e( 'Exports the redirect rules your redirect plugin already stores — Redirection (redirection_items) and Rank Math (rank_math_redirections) — so the forged static site keeps every legacy URL alive on cutover day. Only enabled, exact URL matches are exported: regex, query-scoped, and non-URL match types cannot be expressed portably in a static _redirects file and are reported as skipped counts, never silently widened.', 'nvoos-forge-bridge' ); ?>
					<?php if ( array() !== $redirect_providers ) : ?>
						<?php echo esc_html( sprintf( /* translators: %s: comma-separated provider names. */ __( 'Detected: %s.', 'nvoos-forge-bridge' ), implode( ', ', $redirect_providers ) ) ); ?>
					<?php else : ?>
						<?php esc_html_e( 'No supported redirect plugin detected.', 'nvoos-forge-bridge' ); ?>
					<?php endif; ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="redirects_enabled"><?php esc_html_e( 'Enable redirect export', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="checkbox" id="redirects_enabled" name="redirects_enabled" value="1" <?php checked( self::redirects_enabled() ); ?> />
							<p class="description"><?php esc_html_e( 'Publishes GET /wp-json/nvoos-forge/v1/redirects — read-only, bounded to 500 rules, and safe to leave off when you are not building a static frontend.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="redirects_token"><?php esc_html_e( 'Export token (optional)', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="redirects_token" name="redirects_token" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== self::redirects_token() ? '••••••••' : '' ); ?>" />
							<p class="description"><?php esc_html_e( 'When set, callers must send the same value in the X-Forge-Redirects-Token header (or as a Bearer token). Leave blank to keep the stored value; set it to protect your URL structure from public discovery.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
				</table>
				<h2 class="title"><?php esc_html_e( 'Media inventory (forged frontends)', 'nvoos-forge-bridge' ); ?></h2>
				<p>
					<?php esc_html_e( 'Publishes GET /wp-json/nvoos-forge/v1/media — a bounded, cacheable inventory of the image library with dimensions, alt text and the product each image belongs to. A forged site uses it to build its media manifest, so editorial and lifestyle photography can be curated without WP-CLI access. Requesting ?attached=none lists the unattached shots that are usually the editorial set.', 'nvoos-forge-bridge' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="media_enabled"><?php esc_html_e( 'Enable media inventory', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="checkbox" id="media_enabled" name="media_enabled" value="1" <?php checked( self::media_enabled() ); ?> />
							<p class="description"><?php esc_html_e( 'Read-only and bounded to 2,000 images. Safe to leave on: attachment URLs, titles and alt text are already public wherever the image renders.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="media_token"><?php esc_html_e( 'Inventory token (optional)', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="media_token" name="media_token" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== self::media_token() ? '••••••••' : '' ); ?>" />
							<p class="description"><?php esc_html_e( 'When set, callers must send the same value in the X-Forge-Media-Token header (or as a Bearer token). Leave blank to keep the stored value.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
				</table>
				<h2 class="title"><?php esc_html_e( 'Public site (CMS front-end redirect)', 'nvoos-forge-bridge' ); ?></h2>
				<p>
					<?php esc_html_e( 'When a forged frontend owns the public domain, the CMS is a content store. Enable this to send front-end visitors to the public site while leaving /wp-admin, the REST API, cron, AJAX and previews on the CMS.', 'nvoos-forge-bridge' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="frontend_redirect_enabled"><?php esc_html_e( 'Redirect the CMS front end', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="checkbox" id="frontend_redirect_enabled" name="frontend_redirect_enabled" value="1" <?php checked( self::frontend_redirect_enabled() ); ?> />
							<p class="description"><?php esc_html_e( '301s every front-end request to the public origin, preserving the path and query string.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="public_origin"><?php esc_html_e( 'Public origin', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="public_origin" name="public_origin" value="<?php echo esc_attr( self::public_origin() ); ?>" placeholder="https://www.example.com" />
							<p class="description"><?php esc_html_e( 'The forged frontend origin, e.g. https://www.example.com. Empty disables the redirect. A NVOOS_FORGE_PUBLIC_ORIGIN constant in wp-config overrides this.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="frontend_redirect_allow_editors"><?php esc_html_e( 'Let editors through', 'nvoos-forge-bridge' ); ?></label></th>
						<td>
							<input type="checkbox" id="frontend_redirect_allow_editors" name="frontend_redirect_allow_editors" value="1" <?php checked( self::frontend_redirect_allow_editors() ); ?> />
							<p class="description"><?php esc_html_e( 'Signed-in users who can edit posts keep browsing the CMS front end, so the admin-bar "Visit Site" link and post previews still work.', 'nvoos-forge-bridge' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php self::render_checkout_upsell(); ?>
		</div>
		<?php
	}

	/**
	 * Render the NV oOS Complete upsell card after the settings form.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	private static function render_checkout_upsell(): void {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'NV_oOS_Forge_Bridge_Checkout_Installer' ) ) {
			return;
		}
		if ( \NV_oOS_Forge_Bridge_Checkout_Installer::is_bundle_active() ) {
			return;
		}
		?>
		<div class="nvoos-forge-bridge-upsell-card" style="background:#f0f6fc;border:1px solid #c5d9ed;border-left:4px solid #0073aa;padding:12px 16px;margin-top:16px;max-width:700px;">
			<p style="margin:0 0 8px;"><strong><?php esc_html_e( 'Unlock AI-powered features', 'nvoos-forge-bridge' ); ?></strong></p>
			<p style="margin:0 0 8px;">
				<?php esc_html_e( 'Install the NV oOS Complete bundle to enable semantic extraction, AI chat, embeddings, and agent memory alongside your Astro Forge rebuilds, form bridge and redirect export.', 'nvoos-forge-bridge' ); ?>
			</p>
			<p style="margin:0;">
				<button type="button" class="button button-primary nvoos-forge-bridge-buy-complete"><?php esc_html_e( 'Get NV oOS Complete', 'nvoos-forge-bridge' ); ?></button>
				<a href="https://github.com/nvdigitalsolutions/mcp-ai-wpoos" class="button button-link" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'nvoos-forge-bridge' ); ?></a>
			</p>
		</div>
		<?php
	}
}
