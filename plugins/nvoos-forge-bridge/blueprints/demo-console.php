<?php
/**
 * Playground-only demo mu-plugin for the NV oOS Forge Bridge live preview.
 *
 * The blueprint writes this file to wp-content/mu-plugins/ so it never ships
 * with the plugin and is never scanned by Plugin Check. It does three things:
 *
 *   1. Intercepts the two outbound demo URLs (the GitHub dispatches POST and
 *      the managed-frontend revalidate POST) via pre_http_request, returns a
 *      synthetic success, and records the captured call. The preview never
 *      contacts an external service, yet every code path stays real.
 *   2. Registers [nvoos_forge_console] — a front-end page that exercises the
 *      public REST surface (health, gate, redirects, preview tokens, the
 *      signed inbound rebuild trigger, and the forms origin gate).
 *   3. Adds a small info notice on Settings -> Forge Bridge pointing at the
 *      console.
 *
 * Rendering rules (learned the hard way in the other Playground demos):
 * the shortcode outputs MARKUP ONLY. CSS and JS are enqueued through
 * wp_enqueue_scripts / wp_add_inline_* so wptexturize and the entity pass
 * can never rewrite the script. The inline JS is pure ASCII.
 *
 * @package NvoosForgeBridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Demo GitHub dispatches URL — matched exactly by the interceptor. */
const NVOOS_FORGE_DEMO_DISPATCH_URL = 'https://api.github.com/repos/nvdigitalsolutions/forge-demo-site/dispatches';

/** Demo revalidate URL — matched exactly by the interceptor. */
const NVOOS_FORGE_DEMO_REVALIDATE_URL = 'https://demo.example.com/api/revalidate';

/**
 * Captured outbound calls, newest first.
 *
 * @return array<int,array<string,mixed>>
 */
function nvoos_forge_demo_captures(): array {
	$captures = get_option( 'nvoos_forge_bridge_demo_captures', array() );
	return is_array( $captures ) ? $captures : array();
}

/**
 * Case-insensitive header lookup.
 *
 * @param array  $headers Header map.
 * @param string $name    Header name.
 * @return string
 */
function nvoos_forge_demo_header( array $headers, string $name ): string {
	foreach ( $headers as $key => $value ) {
		if ( 0 === strcasecmp( (string) $key, $name ) ) {
			return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
	}
	return '';
}

/**
 * Record a captured outbound call.
 *
 * @param string $kind Dispatch kind (dispatch|revalidate).
 * @param string $url  Target URL.
 * @param array  $args Request args.
 * @return void
 */
function nvoos_forge_demo_record_capture( string $kind, string $url, array $args ): void {
	$body    = isset( $args['body'] ) && is_string( $args['body'] ) ? $args['body'] : '';
	$headers = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();

	$payload = null;
	if ( '' !== $body ) {
		$decoded = json_decode( $body, true );
		if ( is_array( $decoded ) ) {
			$payload = $decoded;
		}
	}

	$entry = array(
		'kind'      => $kind,
		'time'      => gmdate( 'c' ),
		'host'      => (string) wp_parse_url( $url, PHP_URL_HOST ),
		'method'    => isset( $args['method'] ) ? (string) $args['method'] : 'POST',
		'signature' => nvoos_forge_demo_header( $headers, 'X-Forge-Signature' ),
		'payload'   => $payload,
		'raw'       => '' !== $body && null === $payload ? $body : '',
	);

	$captures = nvoos_forge_demo_captures();
	array_unshift( $captures, $entry );
	update_option( 'nvoos_forge_bridge_demo_captures', array_slice( $captures, 0, 5 ), false );
}

/**
 * Intercept the two demo URLs and never let them leave the browser.
 *
 * @param mixed  $preempt Whether to preempt the request.
 * @param array  $args    Request args.
 * @param string $url     Request URL.
 * @return mixed
 */
function nvoos_forge_demo_intercept( $preempt, $args, $url ) {
	if ( false !== $preempt ) {
		return $preempt;
	}

	if ( ! is_string( $url ) ) {
		return $preempt;
	}

	$kind = '';
	if ( NVOOS_FORGE_DEMO_DISPATCH_URL === $url ) {
		$kind = 'dispatch';
	} elseif ( NVOOS_FORGE_DEMO_REVALIDATE_URL === $url ) {
		$kind = 'revalidate';
	}

	if ( '' === $kind ) {
		return $preempt;
	}

	nvoos_forge_demo_record_capture( $kind, $url, is_array( $args ) ? $args : array() );

	return array(
		'headers'  => array(),
		'body'     => 'dispatch' === $kind ? '{"ok":true,"demo":"intercepted"}' : '',
		'response' => array(
			'code'    => 'dispatch' === $kind ? 204 : 200,
			'message' => 'OK',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}
add_filter( 'pre_http_request', 'nvoos_forge_demo_intercept', 10, 3 );

/**
 * Demo REST permission callback — administrators only.
 *
 * @return bool
 */
function nvoos_forge_demo_can(): bool {
	return current_user_can( 'manage_options' );
}

/**
 * Register the demo-only REST helpers (captures + debounce reset).
 *
 * @return void
 */
function nvoos_forge_demo_register_rest(): void {
	register_rest_route(
		'nvoos-forge-demo/v1',
		'/captures',
		array(
			'methods'             => 'GET',
			'callback'            => static function () {
				return new WP_REST_Response( nvoos_forge_demo_captures(), 200 );
			},
			'permission_callback' => 'nvoos_forge_demo_can',
		)
	);

	register_rest_route(
		'nvoos-forge-demo/v1',
		'/reset-debounce',
		array(
			'methods'             => 'POST',
			'callback'            => static function () {
				delete_transient( 'nvoos_forge_bridge_webhook_sent' );
				return new WP_REST_Response( array( 'reset' => true ), 200 );
			},
			'permission_callback' => 'nvoos_forge_demo_can',
		)
	);
}
add_action( 'rest_api_init', 'nvoos_forge_demo_register_rest' );

/**
 * Render the console markup.
 *
 * Markup only — CSS and JS are enqueued separately.
 *
 * @return string
 */
function nvoos_forge_demo_console_shortcode(): string {
	$captures = nvoos_forge_demo_captures();
	$initial  = empty( $captures )
		? 'Nothing captured yet. Run the signed rebuild check or save a post.'
		: (string) wp_json_encode( $captures, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

	$settings_url = admin_url( 'options-general.php?page=nvoos-forge-bridge' );
	$home_url     = home_url( '/' );

	$cards = array(
		'health'    => array(
			'number' => '1',
			'title'  => 'Health',
			'body'   => 'The redacted status the forge reads before a build. Public by design: versions, booleans, and the webhook host only.',
			'label'  => 'GET /health',
		),
		'gate'      => array(
			'number' => '2',
			'title'  => 'Front-end gate state',
			'body'   => 'Tells the forge whether the front end is behind maintenance or a coming-soon page, so it never mistakes a cached holding page for real HTML.',
			'label'  => 'GET /gate',
		),
		'redirects' => array(
			'number' => '3',
			'title'  => 'Stored redirects export',
			'body'   => 'Normalized Redirection rules for the static _redirects file. Regex and query-scoped rules are counted as skipped, never silently widened.',
			'label'  => 'GET /redirects',
		),
		'preview'   => array(
			'number' => '4',
			'title'  => 'Preview token: mint, consume, replay',
			'body'   => 'Mints a single-use token, verifies it, then verifies the same token again. The replay is expected to fail - that is the point.',
			'label'  => 'POST /preview-tokens + /verify',
		),
		'rebuild'   => array(
			'number' => '5',
			'title'  => 'Signed inbound rebuild trigger',
			'body'   => 'Signs a payload with the demo HMAC secret in the browser, then POSTs it with X-Forge-Signature. The dispatch itself is intercepted before it can leave.',
			'label'  => 'POST /rebuild (HMAC)',
		),
		'forms'     => array(
			'number' => '6',
			'title'  => 'Forms origin gate',
			'body'   => 'Submits from this page, whose origin is not allowlisted. The bridge should refuse with a typed 403 - failing closed is the feature.',
			'label'  => 'POST /forms/submit',
		),
	);

	$html  = '<div class="nvoos-forge-console">';
	$html .= '<header class="nvoos-forge-console__header">';
	$html .= '<p class="nvoos-forge-console__kicker">NV oOS Forge Bridge - Playground live preview</p>';
	$html .= '<h1>Bridge console</h1>';
	$html .= '<p class="nvoos-forge-console__lede">Every test below runs against this WordPress instance, live. The two outbound demo URLs are intercepted by a demo mu-plugin, so no request leaves the preview and no real credential is involved.</p>';
	$html .= '<p class="nvoos-forge-console__links"><a href="' . esc_url( $home_url ) . '">Site home</a> <span aria-hidden="true">/</span> <a href="' . esc_url( $settings_url ) . '">Settings - Forge Bridge</a></p>';
	$html .= '</header>';

	$html .= '<div class="nvoos-forge-console__grid">';
	foreach ( $cards as $action => $card ) {
		$html .= '<article class="nvoos-forge-console__card">';
		$html .= '<p class="nvoos-forge-console__step">' . esc_html( $card['number'] ) . '</p>';
		$html .= '<h2>' . esc_html( $card['title'] ) . '</h2>';
		$html .= '<p>' . esc_html( $card['body'] ) . '</p>';
		$html .= '<button type="button" data-action="' . esc_attr( $action ) . '">' . esc_html( $card['label'] ) . '</button>';
		$html .= '<pre data-output="' . esc_attr( $action ) . '">Not run yet.</pre>';
		$html .= '</article>';
	}
	$html .= '</div>';

	$html .= '<section class="nvoos-forge-console__captures">';
	$html .= '<h2>Captured outbound calls</h2>';
	$html .= '<p>Each content save (and the signed test above) produces one debounced dispatch and, when cache tags apply, one revalidate POST. The interceptor records them here instead of sending them.</p>';
	$html .= '<pre data-output="captures">' . esc_html( $initial ) . '</pre>';
	$html .= '</section>';
	$html .= '</div>';

	return $html;
}
add_shortcode( 'nvoos_forge_console', 'nvoos_forge_demo_console_shortcode' );

/**
 * Enqueue the console CSS and JS on its page only.
 *
 * @return void
 */
function nvoos_forge_demo_enqueue(): void {
	if ( ! is_page( 'bridge-console' ) ) {
		return;
	}

	$css = <<<'CSS'
.nvoos-forge-console{max-width:1120px;margin:0 auto;padding:48px 24px 72px;color:#1a1a1a;font-family:system-ui,-apple-system,"Segoe UI",sans-serif}
.nvoos-forge-console__header{max-width:780px;margin-bottom:40px}
.nvoos-forge-console__kicker{margin:0 0 8px;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#0f6b4f;font-weight:700}
.nvoos-forge-console h1{margin:0 0 16px;font-size:clamp(2rem,4vw,3rem);line-height:1.08;letter-spacing:-.02em}
.nvoos-forge-console__lede{margin:0 0 16px;font-size:1.05rem;line-height:1.6;color:#3c434a}
.nvoos-forge-console__links{margin:0;font-size:.95rem;color:#3c434a}
.nvoos-forge-console__links a{color:#0f6b4f}
.nvoos-forge-console__grid{display:grid;gap:20px;grid-template-columns:repeat(auto-fit,minmax(300px,1fr))}
.nvoos-forge-console__card{border:1px solid #dcdcde;border-radius:12px;padding:22px;background:#fff;display:flex;flex-direction:column;gap:12px}
.nvoos-forge-console__step{margin:0;font-size:12px;font-weight:700;color:#0f6b4f;letter-spacing:.08em}
.nvoos-forge-console__card h2{margin:0;font-size:1.15rem;line-height:1.25}
.nvoos-forge-console__card p{margin:0;font-size:.93rem;line-height:1.55;color:#50575e}
.nvoos-forge-console__card button{align-self:flex-start;border:0;border-radius:8px;padding:10px 14px;background:#0f6b4f;color:#fff;font:inherit;font-weight:600;cursor:pointer}
.nvoos-forge-console__card button:hover{background:#0b523d}
.nvoos-forge-console__card button:disabled{opacity:.55;cursor:wait}
.nvoos-forge-console pre{margin:0;padding:14px;border-radius:8px;background:#14181c;color:#d8e2ea;font-size:.8rem;line-height:1.5;overflow:auto;max-height:340px;white-space:pre-wrap;word-break:break-word}
.nvoos-forge-console__captures{margin-top:40px;border-top:1px solid #dcdcde;padding-top:28px}
.nvoos-forge-console__captures h2{margin:0 0 10px;font-size:1.35rem}
.nvoos-forge-console__captures p{margin:0 0 16px;max-width:780px;color:#50575e;line-height:1.55}
@media (prefers-color-scheme:dark){.nvoos-forge-console{color:#eef2f5}.nvoos-forge-console__lede,.nvoos-forge-console__card p,.nvoos-forge-console__captures p{color:#b8c2ca}.nvoos-forge-console__card{background:#1b2025;border-color:#333a41}.nvoos-forge-console__captures{border-color:#333a41}}
CSS;

	$js = <<<'JS'
(function () {
	'use strict';

	var cfg = window.NVOOS_FORGE_DEMO || {};

	function output(name) {
		return document.querySelector('[data-output="' + name + '"]');
	}

	function show(name, data) {
		var node = output(name);
		if (!node) {
			return;
		}
		node.textContent = typeof data === 'string' ? data : JSON.stringify(data, null, 2);
	}

	async function call(path, options) {
		var opts = options || {};
		var res = await fetch(cfg.restRoot + path, opts);
		var text = await res.text();
		var body = text;
		try {
			body = JSON.parse(text);
		} catch (err) {
			body = text;
		}
		return { status: res.status, body: body };
	}

	async function hmacHex(secret, text) {
		var enc = new TextEncoder();
		var key = await crypto.subtle.importKey(
			'raw',
			enc.encode(secret),
			{ name: 'HMAC', hash: 'SHA-256' },
			false,
			['sign']
		);
		var sig = await crypto.subtle.sign('HMAC', key, enc.encode(text));
		var bytes = new Uint8Array(sig);
		var hex = '';
		for (var i = 0; i < bytes.length; i++) {
			var part = bytes[i].toString(16);
			if (part.length === 1) {
				part = '0' + part;
			}
			hex += part;
		}
		return hex;
	}

	async function refreshCaptures() {
		if (!cfg.nonce) {
			return;
		}
		var res = await call('nvoos-forge-demo/v1/captures', {
			headers: { 'X-WP-Nonce': cfg.nonce }
		});
		if (res.status === 200) {
			show('captures', res.body);
		}
	}

	var actions = {
		health: async function () {
			show('health', 'Requesting...');
			var res = await call('nvoos-forge/v1/health');
			show('health', 'HTTP ' + res.status + '\n\n' + JSON.stringify(res.body, null, 2));
		},
		gate: async function () {
			show('gate', 'Requesting...');
			var res = await call('nvoos-forge/v1/gate');
			show('gate', 'HTTP ' + res.status + '\n\n' + JSON.stringify(res.body, null, 2));
		},
		redirects: async function () {
			show('redirects', 'Requesting...');
			var res = await call('nvoos-forge/v1/redirects');
			show('redirects', 'HTTP ' + res.status + '\n\n' + JSON.stringify(res.body, null, 2));
		},
		preview: async function () {
			show('preview', 'Minting a token...');
			if (!cfg.nonce) {
				show('preview', 'Log in as an administrator to run this check.');
				return;
			}
			var mint = await call('nvoos-forge/v1/preview-tokens', {
				method: 'POST',
				headers: { 'X-WP-Nonce': cfg.nonce }
			});
			var token = mint.body && mint.body.token ? mint.body.token : '';
			if (!token) {
				show('preview', { mint: mint, note: 'No token returned - is the session still logged in?' });
				return;
			}
			var first = await call('nvoos-forge/v1/preview-tokens/verify', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ token: token })
			});
			var replay = await call('nvoos-forge/v1/preview-tokens/verify', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ token: token })
			});
			show('preview', {
				mint: { status: mint.status, body: mint.body },
				firstVerify: { status: first.status, body: first.body },
				replayVerify: { status: replay.status, body: replay.body },
				note: 'The replay is expected to fail: a token is single-use.'
			});
		},
		rebuild: async function () {
			if (!cfg.secret) {
				show('rebuild', 'Log in as an administrator to run this check.');
				return;
			}
			show('rebuild', 'Signing the payload...');
			await call('nvoos-forge-demo/v1/reset-debounce', {
				method: 'POST',
				headers: { 'X-WP-Nonce': cfg.nonce }
			});
			var payload = JSON.stringify({
				site: cfg.site,
				reason: 'playground-console',
				time: Math.floor(Date.now() / 1000)
			});
			var signature = 'sha256=' + await hmacHex(cfg.secret, payload);
			var res = await call('nvoos-forge/v1/rebuild', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-Forge-Signature': signature
				},
				body: payload
			});
			show('rebuild', {
				payload: JSON.parse(payload),
				signature: signature,
				response: { status: res.status, body: res.body }
			});
			setTimeout(refreshCaptures, 900);
		},
		forms: async function () {
			show('forms', 'Submitting from a non-allowlisted origin...');
			var res = await call('nvoos-forge/v1/forms/submit', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({})
			});
			show('forms', 'HTTP ' + res.status + '\n\n' + JSON.stringify(res.body, null, 2));
		}
	};

	var root = document.querySelector('.nvoos-forge-console');
	if (!root) {
		return;
	}

	root.addEventListener('click', function (event) {
		var button = event.target.closest('button[data-action]');
		if (!button) {
			return;
		}
		var action = button.getAttribute('data-action');
		if (!actions[action]) {
			return;
		}
		button.disabled = true;
		var done = function () {
			button.disabled = false;
		};
		actions[action]().then(done).catch(function (err) {
			show(action, 'Request failed: ' + String(err && err.message ? err.message : err));
			done();
		});
	});

	if (cfg.nonce) {
		refreshCaptures();
	}
})();
JS;

	wp_register_style( 'nvoos-forge-demo', false, array(), '1.0.0' );
	wp_enqueue_style( 'nvoos-forge-demo' );
	wp_add_inline_style( 'nvoos-forge-demo', $css );

	wp_register_script( 'nvoos-forge-demo', false, array(), '1.0.0', true );
	wp_enqueue_script( 'nvoos-forge-demo' );

	$secret = class_exists( 'NvoosForgeBridge\\Settings' ) && current_user_can( 'manage_options' )
		? \NvoosForgeBridge\Settings::rebuild_secret()
		: '';

	wp_localize_script(
		'nvoos-forge-demo',
		'NVOOS_FORGE_DEMO',
		array(
			'restRoot' => esc_url_raw( rest_url() ),
			'nonce'    => current_user_can( 'manage_options' ) ? wp_create_nonce( 'wp_rest' ) : '',
			'secret'   => $secret,
			'site'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		)
	);

	wp_add_inline_script( 'nvoos-forge-demo', $js );
}
add_action( 'wp_enqueue_scripts', 'nvoos_forge_demo_enqueue' );

/**
 * Point the settings-page visitor at the console.
 *
 * @return void
 */
function nvoos_forge_demo_admin_notice(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'settings_page_nvoos-forge-bridge' !== $screen->id ) {
		return;
	}
	echo '<div class="notice notice-info"><p><strong>Playground demo.</strong> This site is pre-configured and its outbound demo URLs are intercepted, so nothing leaves the preview. ';
	echo '<a href="' . esc_url( home_url( '/bridge-console/' ) ) . '">Open the live API console</a> to run each endpoint yourself.</p></div>';
}
add_action( 'admin_notices', 'nvoos_forge_demo_admin_notice' );
