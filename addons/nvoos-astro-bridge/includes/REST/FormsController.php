<?php
/**
 * REST — the public form submission endpoint (Proposal 138 bridge mode).
 *
 * One route: POST /nvoos-commerce/v1/forms/submit (and the funiq/v1 alias).
 * The storefront's contact form posts JSON here; the bridge runs the origin,
 * rate and spam gates, sanitizes every field, stores one private
 * `nvoos_submission` entry and optionally emails the site. The no-JS
 * floor is an ordinary form-encoded POST that redirects back with
 * `?sent=1` / `?error=1`.
 *
 * The route is public by design: anonymous visitors submit the form, so no
 * WordPress capability applies. Authorization is enforced inside
 * handle_submit() instead — the origin allowlist, the per-IP rate limit, the
 * honeypot + timestamp ladder and the optional captcha. The Origin header is
 * a CSRF-style gate (it keeps other sites from posting through a visitor's
 * browser), not an identity claim, so it is never treated as authorization.
 *
 * The Forge Bridge dispatches to JetFormBuilder / Elementor Pro because its
 * forms originate there. The Astro storefront's forms are its own markup, so
 * this controller is the store: one CPT, one document shape, one audit hook.
 *
 * @package NvoosAstroBridge\REST
 */

namespace NvoosAstroBridge\REST;

use NvoosAstroBridge\Schema;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Handles POST /forms/submit.
 */
class FormsController extends BaseController {

	/**
	 * Timestamp window for JSON submissions (± milliseconds).
	 */
	private const TIMESTAMP_WINDOW_MS = 7200000; // 2 hours.

	/**
	 * Per-IP submission cap per window.
	 */
	private const RATE_MAX_PER_IP = 5;

	/**
	 * Rate window (seconds).
	 */
	private const RATE_WINDOW_SECONDS = 600; // 10 minutes.

	/**
	 * Field-count and per-value length caps (oversized payloads are 400s).
	 */
	private const MAX_FIELDS       = 100;
	private const MAX_FIELD_LENGTH = 10000;

	/**
	 * Raw body cap — the storefront caps at 64 KB; this is the backstop.
	 */
	private const MAX_BODY_BYTES = 262144; // 256 KB.

	/**
	 * Reserved payload keys — routing + anti-spam, never form fields.
	 */
	private const RESERVED_KEYS = array( 'form', 'post_id', 'fields', 'honeypot', 'timestamp', 'page', 'token', '_redirect', 'idempotency_key' );

	/**
	 * Cloudflare Turnstile siteverify endpoint (filterable — the provider's
	 * documented verification API; nothing is offloaded).
	 */
	private const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'funiq/v1';

	/**
	 * REST base path.
	 *
	 * @var string
	 */
	protected $rest_base = 'forms';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/submit',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle_submit' ),
					// Public by design — see the file docblock. The gates live
					// inside handle_submit(), never in a capability.
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Handle a submission — gates first, storage second.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_submit( WP_REST_Request $request ) {
		// 0. Feature gate — disabled means the surface does not exist.
		if ( ! Schema::forms_enabled() ) {
			return new WP_Error(
				'nvoos_bridge_forms_disabled',
				__( 'Form submissions are disabled on this site.', 'nvoos-astro-bridge' ),
				array( 'status' => 404 )
			);
		}

		// 1. Origin gate (fail closed — browsers send Origin on every
		// cross-origin POST; the managed storefront's server-side proxy sends
		// its public origin explicitly). Fetch Metadata is checked first:
		// `Sec-Fetch-Site` is browser-set and page script cannot forge it, so
		// `cross-site` is decisive; a missing value is not a pass.
		if ( $this->cross_site_initiator( $request ) ) {
			return new WP_Error(
				'nvoos_bridge_forms_bad_origin',
				__( 'The request origin is not allowed.', 'nvoos-astro-bridge' ),
				array( 'status' => 403 )
			);
		}

		$origin = $this->request_origin( $request );
		if ( '' === $origin || ! Schema::forms_origin_allowed( $origin ) ) {
			return new WP_Error(
				'nvoos_bridge_forms_bad_origin',
				__( 'The request origin is not allowed.', 'nvoos-astro-bridge' ),
				array( 'status' => 403 )
			);
		}

		// 2. Rate gate — per client IP. A rejection reports the retry delay so
		// a client can pace itself instead of guessing.
		$ip          = $this->client_ip( $request );
		$retry_after = $this->rate_limit_retry_after( $ip );
		if ( $retry_after > 0 ) {
			return $this->rate_limited_response( $retry_after );
		}

		// 3. Parse the body (JSON for the enhanced path, form-encoded for no-JS).
		$is_json = $this->is_json_request( $request );
		$payload = $this->parse_payload( $request, $is_json, $ip );
		if ( is_wp_error( $payload ) ) {
			return $this->respond_parse_error( $payload, $request, $is_json, $origin );
		}
		$payload['user_agent'] = $this->user_agent( $request );

		// 4. Spam ladder — silent discard (200, zero side effects, no audit
		// line: no enumeration signal).
		if ( '' !== trim( (string) $payload['honeypot'] ) ) {
			return $this->success_response( $payload, $is_json, $origin, 0 );
		}
		if ( $this->timestamp_rejected( $payload, $is_json ) ) {
			return $this->success_response( $payload, $is_json, $origin, 0 );
		}

		// 5. Optional captcha (Turnstile — action + hostname pinned to the
		// allowlisted origin; a score without those checks is trust theater).
		if ( Schema::forms_captcha_enabled() ) {
			$verified = $this->verify_turnstile( (string) $payload['token'], $origin, $ip );
			if ( ! $verified ) {
				return $this->respond_error(
					new WP_Error(
						'nvoos_bridge_forms_captcha_failed',
						__( 'Captcha verification failed.', 'nvoos-astro-bridge' ),
						array( 'status' => 403 )
					),
					$payload,
					$is_json,
					$origin
				);
			}
		}

		// 6. Server-side sanitization of every field.
		$fields = $this->sanitize_fields( $payload['fields'] );
		if ( is_wp_error( $fields ) ) {
			return $this->respond_error( $fields, $payload, $is_json, $origin );
		}

		// 7. Idempotency — a retried request must not duplicate the entry.
		if ( '' !== $payload['idempotency_key'] ) {
			$existing = $this->find_by_idempotency( $payload['idempotency_key'] );
			if ( $existing > 0 ) {
				return $this->success_response( $payload, $is_json, $origin, $existing );
			}
		}

		// 8. Store the submission.
		$post_id = $this->store( $payload, $fields, $origin );
		if ( is_wp_error( $post_id ) ) {
			return $this->respond_error( $post_id, $payload, $is_json, $origin );
		}

		// 9. Audit seam — the unified hook plus the legacy alias.
		$this->fire_audit( 'accepted', $payload, $origin, $ip, $post_id );

		return $this->success_response( $payload, $is_json, $origin, $post_id );
	}

	/**
	 * The request origin (Origin header, explicit proxy header, Referer
	 * fallback), normalized.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private function request_origin( WP_REST_Request $request ): string {
		$origin = trim( (string) $request->get_header( 'origin' ) );

		if ( '' === $origin ) {
			// The managed storefront proxies server-side, where Node's fetch
			// has no browser Origin. It states its public origin explicitly.
			$origin = trim( (string) $request->get_header( 'x-nvoos-form-origin' ) );
		}

		if ( '' === $origin ) {
			$referer = trim( (string) $request->get_header( 'referer' ) );
			if ( '' !== $referer ) {
				$parts = wp_parse_url( $referer );
				if ( is_array( $parts ) && ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
					$origin = $parts['scheme'] . '://' . $parts['host'];
					if ( ! empty( $parts['port'] ) ) {
						$origin .= ':' . $parts['port'];
					}
				}
			}
		}

		return Schema::normalize_origin( $origin );
	}

	/**
	 * The client IP, for rate limiting only.
	 *
	 * `REMOTE_ADDR` is the only value a client cannot forge, so forwarding
	 * headers are honoured **only** when the direct peer is a configured trusted
	 * proxy (`Schema::forms_trusted_proxies()`). Without that gate a caller
	 * rotates `X-Forwarded-For` per request and defeats the per-IP limit
	 * entirely — or pins the limit onto somebody else's address.
	 *
	 * When the peer is trusted: `X-Nvoos-Client-IP` wins (the managed
	 * storefront's server-side proxy sets it, and must overwrite any inbound
	 * value), then the rightmost hop that is not itself a trusted proxy, then
	 * the peer. A malformed hop means the chain was tampered with, so it falls
	 * back to the peer rather than trusting anything earlier.
	 *
	 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/X-Forwarded-For
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private function client_ip( WP_REST_Request $request ): string {
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$remote = $this->normalize_ip( $remote );
		if ( '' === $remote ) {
			return 'unknown';
		}

		$trusted = Schema::forms_trusted_proxies();
		if ( array() === $trusted || ! $this->ip_in_list( $remote, $trusted ) ) {
			// Not behind a configured proxy: any forwarding header was written
			// by the client, so it cannot key a security control.
			return $remote;
		}

		$declared = $this->normalize_ip( (string) $request->get_header( 'x-nvoos-client-ip' ) );
		if ( '' !== $declared ) {
			return $declared;
		}

		foreach ( array_reverse( $this->forwarded_chain( $request ) ) as $hop ) {
			$hop = $this->normalize_ip( $hop );
			if ( '' === $hop ) {
				return $remote;
			}
			if ( ! $this->ip_in_list( $hop, $trusted ) ) {
				return $hop;
			}
		}

		return $remote;
	}

	/**
	 * Every `X-Forwarded-For` value as one ordered hop list.
	 *
	 * Multiple headers are legal and must be treated as a single list, which is
	 * why this reads the header array instead of one joined string.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string[]
	 */
	private function forwarded_chain( WP_REST_Request $request ): array {
		$headers = $request->get_headers();
		$values  = isset( $headers['x_forwarded_for'] ) ? (array) $headers['x_forwarded_for'] : array();
		$hops    = array();

		foreach ( $values as $value ) {
			foreach ( explode( ',', (string) $value ) as $hop ) {
				$hop = trim( $hop );
				if ( '' !== $hop ) {
					$hops[] = $hop;
				}
			}
		}

		return $hops;
	}

	/**
	 * Whether an IP matches any entry (exact address or CIDR range).
	 *
	 * @param string   $ip      Candidate address.
	 * @param string[] $entries Exact IPs and CIDR ranges.
	 * @return bool
	 */
	private function ip_in_list( string $ip, array $entries ): bool {
		foreach ( $entries as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}

			if ( false !== strpos( $entry, '/' ) ) {
				if ( $this->ip_in_cidr( $ip, $entry ) ) {
					return true;
				}
				continue;
			}

			if ( $entry === $ip ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether an IP falls inside a CIDR range (IPv4 or IPv6).
	 *
	 * Both sides are compared as packed binary, so a `10.0.0.0/8` entry never
	 * matches an IPv6 address and vice versa.
	 *
	 * @param string $ip   Candidate address.
	 * @param string $cidr Range such as `10.0.0.0/8` or `2001:db8::/32`.
	 * @return bool
	 */
	private function ip_in_cidr( string $ip, string $cidr ): bool {
		$parts = explode( '/', $cidr, 2 );
		if ( 2 !== count( $parts ) ) {
			return false;
		}

		$subnet = $this->normalize_ip( $parts[0] );
		$bits   = trim( $parts[1] );
		if ( '' === $subnet || '' === $bits || ! ctype_digit( $bits ) ) {
			return false;
		}

		$ip_bin     = inet_pton( $ip );
		$subnet_bin = inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin ) {
			return false;
		}
		if ( strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$bits  = (int) $bits;
		$width = strlen( $ip_bin ) * 8;
		if ( $bits > $width ) {
			return false;
		}
		if ( 0 === $bits ) {
			return true;
		}

		$whole = intdiv( $bits, 8 );
		$rest  = $bits % 8;

		if ( $whole > 0 && substr( $ip_bin, 0, $whole ) !== substr( $subnet_bin, 0, $whole ) ) {
			return false;
		}
		if ( 0 === $rest ) {
			return true;
		}

		$mask = chr( ( 0xFF << ( 8 - $rest ) ) & 0xFF );

		return ( $ip_bin[ $whole ] & $mask ) === ( $subnet_bin[ $whole ] & $mask );
	}

	/**
	 * Validate + trim an IP address ('' when invalid).
	 *
	 * @param string $ip Candidate IP.
	 * @return string
	 */
	private function normalize_ip( string $ip ): string {
		$ip = trim( $ip );
		return '' !== $ip && false !== rest_is_ip_address( $ip ) ? $ip : '';
	}

	/**
	 * Whether Fetch Metadata says the request came from another site.
	 *
	 * `Sec-Fetch-Site` is a forbidden request header — page script cannot set
	 * it — and browsers only send it to potentially-trustworthy URLs. A
	 * missing value is therefore not a pass: the Origin/Referer allowlist
	 * still runs. `same-origin`, `same-site` and `none` all fall through.
	 *
	 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Sec-Fetch-Site
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function cross_site_initiator( WP_REST_Request $request ): bool {
		$site = strtolower( trim( (string) $request->get_header( 'sec-fetch-site' ) ) );
		return 'cross-site' === $site;
	}

	/**
	 * Fire the unified audit hook and the product-specific legacy alias.
	 *
	 * The legacy action keeps its original signature (its fourth argument is
	 * the submission id, not the IP) so existing integrations keep working;
	 * the unified one adds the IP and the request context (Proposal 171 D-11).
	 *
	 * @param string $status  'accepted'.
	 * @param array  $payload Parsed payload.
	 * @param string $origin  Allowlisted origin.
	 * @param string $ip      Client IP.
	 * @param int    $post_id Stored submission ID.
	 * @return void
	 */
	private function fire_audit( string $status, array $payload, string $origin, string $ip, int $post_id ): void {
		$context = array(
			'product'           => 'astro',
			'form'              => (string) $payload['form'],
			'post_id'           => 0,
			'submission_id'     => $post_id,
			'captcha'           => Schema::forms_captcha_enabled() ? 'pass' : 'disabled',
			'idempotent_replay' => false,
		);

		/**
		 * Unified audit seam across both bridges (Proposal 171 D-11).
		 *
		 * @param string $status  'accepted'.
		 * @param string $form    The form identifier.
		 * @param string $origin  The allowlisted origin.
		 * @param string $ip      The client IP.
		 * @param array  $context Product, ids, captcha state, replay flag.
		 */
		do_action( 'nvoos_bridge_form_submission', $status, (string) $payload['form'], $origin, $ip, $context );

		/**
		 * Legacy audit seam — original signature, kept for existing integrations.
		 *
		 * @deprecated Use `nvoos_bridge_form_submission` instead.
		 *
		 * @param string $status  'accepted'.
		 * @param string $form    The form identifier.
		 * @param string $origin  The allowlisted origin.
		 * @param int    $post_id The stored submission ID.
		 */
		do_action( 'nvoos_astro_bridge_form_submission', $status, (string) $payload['form'], $origin, $post_id );
	}

	/**
	 * Count this attempt and report the retry delay when the cap is exceeded.
	 *
	 * The stored state is `['count' => int, 'reset' => unix]`; a bare integer
	 * from an earlier version is still understood, so an upgrade mid-window
	 * does not silently disable the control.
	 *
	 * @param string $ip Client IP.
	 * @return int Seconds to wait, or 0 when the request may proceed.
	 */
	private function rate_limit_retry_after( string $ip ): int {
		$key   = 'nvoos_bridge_forms_rate_' . md5( $ip );
		$state = get_transient( $key );
		$count = is_array( $state ) ? (int) ( isset( $state['count'] ) ? $state['count'] : 0 ) : (int) $state;
		$reset = is_array( $state ) && isset( $state['reset'] ) ? (int) $state['reset'] : 0;

		if ( $count >= self::RATE_MAX_PER_IP ) {
			$remaining = $reset > 0 ? $reset - time() : self::RATE_WINDOW_SECONDS;
			return max( 1, $remaining );
		}

		// Sliding window: the TTL and the stored reset move together, so the
		// advertised Retry-After always matches when the bucket actually clears.
		set_transient(
			$key,
			array(
				'count' => $count + 1,
				'reset' => time() + self::RATE_WINDOW_SECONDS,
			),
			self::RATE_WINDOW_SECONDS
		);

		return 0;
	}

	/**
	 * The 429 response, with the retry delay and the IETF RateLimit fields.
	 *
	 * `Retry-After` (delay-seconds) is the interoperable minimum; the
	 * `RateLimit` / `RateLimit-Policy` pair (draft-12) lets a client pace
	 * itself. Retry-After takes precedence for simple clients, per the draft.
	 *
	 * @param int $retry_after Seconds until the window clears.
	 * @return WP_REST_Response
	 */
	private function rate_limited_response( int $retry_after ): WP_REST_Response {
		$remaining = max( 1, min( $retry_after, self::RATE_WINDOW_SECONDS ) );

		$response = new WP_REST_Response(
			array(
				'code'    => 'nvoos_bridge_forms_rate_limited',
				'message' => __( 'Too many submissions — try again later.', 'nvoos-astro-bridge' ),
				'data'    => array( 'status' => 429 ),
			),
			429
		);

		$response->header( 'Retry-After', (string) $remaining );
		$response->header( 'RateLimit', '"forms";a=0;w=' . $remaining );
		$response->header( 'RateLimit-Policy', '"forms";q=' . self::RATE_MAX_PER_IP . ';w=' . self::RATE_WINDOW_SECONDS );

		return $response;
	}

	/**
	 * Whether a timestamp (ms) falls outside the ±2h window.
	 *
	 * @param int $timestamp Timestamp in milliseconds.
	 * @return bool
	 */
	private function stale_timestamp( int $timestamp ): bool {
		return abs( (int) round( microtime( true ) * 1000 ) - $timestamp ) > self::TIMESTAMP_WINDOW_MS;
	}

	/**
	 * Whether the spam ladder should discard this request.
	 *
	 * The JSON path must carry a fresh timestamp (the enhanced form always
	 * does); the no-JS form-encoded floor may omit it, but when present it
	 * must be fresh.
	 *
	 * @param array<string, mixed> $payload Parsed payload.
	 * @param bool                 $is_json JSON body.
	 * @return bool
	 */
	private function timestamp_rejected( array $payload, bool $is_json ): bool {
		if ( ! is_numeric( $payload['timestamp'] ) ) {
			return $is_json;
		}
		return $this->stale_timestamp( (int) $payload['timestamp'] );
	}

	/**
	 * The request's user agent, capped for storage.
	 *
	 * The managed storefront proxies server-side, so it forwards the visitor's
	 * agent (`X-Nvoos-User-Agent`); otherwise the request's own header is used.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private function user_agent( WP_REST_Request $request ): string {
		$agent = sanitize_text_field( (string) $request->get_header( 'x-nvoos-user-agent' ) );
		if ( '' === $agent ) {
			$agent = sanitize_text_field( (string) $request->get_header( 'user_agent' ) );
		}
		return strlen( $agent ) > 300 ? substr( $agent, 0, 300 ) : $agent;
	}

	/**
	 * Whether the request body is JSON.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function is_json_request( WP_REST_Request $request ): bool {
		$content_type = $request->get_content_type();
		return isset( $content_type['value'] ) && 'application/json' === $content_type['value'];
	}

	/**
	 * Parse + shape the payload from a JSON or form-encoded body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool            $is_json JSON body.
	 * @param string          $ip      Client IP (stored as a hash).
	 * @return array<string, mixed>|WP_Error
	 */
	private function parse_payload( WP_REST_Request $request, bool $is_json, string $ip ) {
		$raw = (string) $request->get_body();
		if ( strlen( $raw ) > self::MAX_BODY_BYTES ) {
			return new WP_Error(
				'nvoos_bridge_forms_too_large',
				__( 'The submission is too large.', 'nvoos-astro-bridge' ),
				array( 'status' => 413 )
			);
		}

		if ( $is_json ) {
			$body = json_decode( $raw, true );
			if ( ! is_array( $body ) ) {
				return new WP_Error(
					'nvoos_bridge_forms_bad_request',
					__( 'Invalid JSON body.', 'nvoos-astro-bridge' ),
					array( 'status' => 400 )
				);
			}
		} else {
			$body = $request->get_body_params();
			if ( ! is_array( $body ) ) {
				$body = array();
			}
		}

		$form = isset( $body['form'] ) && is_scalar( $body['form'] ) ? sanitize_text_field( wp_unslash( (string) $body['form'] ) ) : '';
		if ( '' === $form ) {
			// The storefront's single public form is the default; explicit
			// identifiers let a managed site add more without a new route.
			$form = 'contact';
		}
		if ( strlen( $form ) > 120 ) {
			$form = substr( $form, 0, 120 );
		}

		$fields = array();
		if ( isset( $body['fields'] ) && is_array( $body['fields'] ) ) {
			$fields = $body['fields'];
		} else {
			foreach ( $body as $key => $value ) {
				if ( in_array( (string) $key, self::RESERVED_KEYS, true ) ) {
					continue;
				}
				$fields[ (string) $key ] = $value;
			}
		}
		if ( empty( $fields ) ) {
			return new WP_Error(
				'nvoos_bridge_forms_no_fields',
				__( 'No form fields were submitted.', 'nvoos-astro-bridge' ),
				array( 'status' => 400 )
			);
		}

		$idempotency = isset( $body['idempotency_key'] ) && is_scalar( $body['idempotency_key'] )
			? substr( sanitize_key( wp_unslash( (string) $body['idempotency_key'] ) ), 0, 64 )
			: '';

		return array(
			'form'            => $form,
			'fields'          => $fields,
			'honeypot'        => isset( $body['honeypot'] ) && is_scalar( $body['honeypot'] ) ? wp_unslash( (string) $body['honeypot'] ) : 'bot',
			'timestamp'       => isset( $body['timestamp'] ) && is_scalar( $body['timestamp'] ) ? $body['timestamp'] : null,
			'page'            => isset( $body['page'] ) && is_scalar( $body['page'] ) ? esc_url_raw( wp_unslash( (string) $body['page'] ) ) : '',
			'token'           => isset( $body['token'] ) && is_scalar( $body['token'] ) ? sanitize_text_field( wp_unslash( (string) $body['token'] ) ) : '',
			'_redirect'       => isset( $body['_redirect'] ) && is_scalar( $body['_redirect'] ) ? sanitize_text_field( wp_unslash( (string) $body['_redirect'] ) ) : '',
			'idempotency_key' => $idempotency,
			'ip'              => $ip,
			'user_agent'      => '',
		);
	}

	/**
	 * Server-side sanitization of every submitted field.
	 *
	 * @param mixed $fields Fields.
	 * @return array<string, mixed>|WP_Error
	 */
	private function sanitize_fields( $fields ) {
		if ( ! is_array( $fields ) || count( $fields ) > self::MAX_FIELDS ) {
			return new WP_Error(
				'nvoos_bridge_forms_too_many_fields',
				__( 'Too many form fields.', 'nvoos-astro-bridge' ),
				array( 'status' => 400 )
			);
		}

		$out = array();
		foreach ( $fields as $name => $value ) {
			$name = sanitize_text_field( wp_unslash( (string) $name ) );
			if ( '' === $name || in_array( $name, self::RESERVED_KEYS, true ) ) {
				continue;
			}
			$out[ $name ] = $this->sanitize_value( $value );
		}

		if ( array() === $out ) {
			return new WP_Error(
				'nvoos_bridge_forms_no_fields',
				__( 'No form fields were submitted.', 'nvoos-astro-bridge' ),
				array( 'status' => 400 )
			);
		}

		return $out;
	}

	/**
	 * Sanitize one field value (scalar or array).
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private function sanitize_value( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( $this, 'sanitize_value' ), $value );
		}
		$value = wp_unslash( (string) $value );
		if ( strlen( $value ) > self::MAX_FIELD_LENGTH ) {
			$value = substr( $value, 0, self::MAX_FIELD_LENGTH );
		}
		return sanitize_textarea_field( $value );
	}

	/**
	 * Store one submission as a private CPT entry.
	 *
	 * @param array<string, mixed> $payload Parsed payload.
	 * @param array<string, mixed> $fields  Sanitized fields.
	 * @param string               $origin  Allowlisted origin.
	 * @return int|WP_Error
	 */
	private function store( array $payload, array $fields, string $origin ) {
		$email = $this->extract_email( $fields );

		$post_id = wp_insert_post(
			array(
				'post_type'    => Schema::CPT_FORM_SUBMISSION,
				'post_status'  => 'private',
				'post_title'   => $this->build_title( (string) $payload['form'], $fields, $email ),
				'post_content' => $this->build_text( $fields ),
				'meta_input'   => array(
					Schema::META_FORM_NAME        => (string) $payload['form'],
					Schema::META_FORM_FIELDS      => $fields,
					Schema::META_FORM_EMAIL       => $email,
					Schema::META_FORM_PAGE        => (string) $payload['page'],
					Schema::META_FORM_ORIGIN      => $origin,
					Schema::META_FORM_IP_HASH     => $this->hash_ip( (string) $payload['ip'] ),
					Schema::META_FORM_USER_AGENT  => (string) $payload['user_agent'],
					Schema::META_FORM_IDEMPOTENCY => (string) $payload['idempotency_key'],
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return new WP_Error(
				'nvoos_bridge_forms_store_failed',
				__( 'The submission could not be stored.', 'nvoos-astro-bridge' ),
				array( 'status' => 500 )
			);
		}

		$this->notify_admin( $post_id, $payload, $fields, $email );

		return $post_id;
	}

	/**
	 * Find an existing submission by idempotency key.
	 *
	 * Scoped to the retry window: an identical enquiry sent again later is a
	 * new record, while a double-click or a retried proxy request resolves to
	 * the one already stored.
	 *
	 * @param string $key Idempotency key.
	 * @return int Post ID, or 0.
	 */
	private function find_by_idempotency( string $key ): int {
		$query = new \WP_Query(
			array(
				'post_type'      => Schema::CPT_FORM_SUBMISSION,
				'post_status'    => 'private',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'date_query'     => array(
					array(
						'after'     => '10 minutes ago',
						'inclusive' => true,
					),
				),
				'meta_key'       => Schema::META_FORM_IDEMPOTENCY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded single-row lookup on an indexed key.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The key is a client-generated hash, never SQL.
			)
		);

		return $query->have_posts() ? (int) $query->posts[0] : 0;
	}

	/**
	 * Build the submission title (`Contact — Name — email — Subject`).
	 *
	 * @param string               $form   Form identifier.
	 * @param array<string, mixed> $fields Sanitized fields.
	 * @param string               $email  Extracted reply-to email.
	 * @return string
	 */
	private function build_title( string $form, array $fields, string $email ): string {
		$bits = array( $this->form_label( $form ) );

		$name = $this->first_field( $fields, array( 'name', 'full_name', 'full-name', 'your-name', 'first_name' ) );
		if ( '' !== $name ) {
			$bits[] = $name;
		}

		if ( '' !== $email ) {
			$bits[] = $email;
		}

		$subject = $this->first_field( $fields, array( 'subject', 'topic', 'enquiry_type', 'enquiry-type' ) );
		if ( '' !== $subject ) {
			$bits[] = $subject;
		}

		return wp_html_excerpt( implode( ' — ', $bits ), 200, '…' );
	}

	/**
	 * The plain-text body stored with the submission (and emailed).
	 *
	 * @param array<string, mixed> $fields Sanitized fields.
	 * @return string
	 */
	private function build_text( array $fields ): string {
		$rows = array();
		foreach ( $fields as $name => $value ) {
			if ( is_array( $value ) ) {
				$value = wp_json_encode( $value );
			}
			$rows[] = $name . ': ' . (string) $value;
		}
		return implode( "\n", $rows );
	}

	/**
	 * The human label for a form identifier.
	 *
	 * @param string $form Form identifier.
	 * @return string
	 */
	private function form_label( string $form ): string {
		$label = sanitize_text_field( ucwords( str_replace( array( '-', '_' ), ' ', $form ) ) );
		return '' !== $label ? $label : __( 'Website form', 'nvoos-astro-bridge' );
	}

	/**
	 * The first non-empty scalar field from a list of candidate names.
	 *
	 * @param array<string, mixed> $fields Sanitized fields.
	 * @param string[]             $keys   Candidate names.
	 * @return string
	 */
	private function first_field( array $fields, array $keys ): string {
		foreach ( $keys as $key ) {
			if ( ! isset( $fields[ $key ] ) ) {
				continue;
			}
			$value = $fields[ $key ];
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'strval', $value ) );
			}
			$value = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Extract a usable reply-to email from the fields.
	 *
	 * @param array<string, mixed> $fields Sanitized fields.
	 * @return string
	 */
	private function extract_email( array $fields ): string {
		$candidates = array( 'email', 'e-mail', 'your-email', 'contact_email', 'mail' );

		foreach ( $candidates as $key ) {
			if ( isset( $fields[ $key ] ) && is_string( $fields[ $key ] ) && is_email( $fields[ $key ] ) ) {
				return $fields[ $key ];
			}
		}

		foreach ( $fields as $value ) {
			if ( is_string( $value ) && is_email( $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * A salted, truncated hash of the client IP (abuse correlation without
	 * storing the address itself).
	 *
	 * @param string $ip Client IP.
	 * @return string
	 */
	private function hash_ip( string $ip ): string {
		if ( '' === $ip || 'unknown' === $ip ) {
			return '';
		}
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Email the site's notification address, when configured.
	 *
	 * @param int                  $post_id Stored submission ID.
	 * @param array<string, mixed> $payload Parsed payload.
	 * @param array<string, mixed> $fields  Sanitized fields.
	 * @param string               $email   Reply-to email.
	 * @return void
	 */
	private function notify_admin( int $post_id, array $payload, array $fields, string $email ): void {
		$to = Schema::forms_notify_email();
		if ( '' === $to ) {
			return;
		}

		/**
		 * Whether to email the site about an accepted submission.
		 *
		 * @param bool                 $notify  True by default.
		 * @param int                  $post_id Stored submission ID.
		 * @param string               $form    Form identifier.
		 * @param array<string, mixed> $fields  Sanitized fields.
		 */
		if ( ! apply_filters( 'nvoos_astro_bridge_form_notify', true, $post_id, (string) $payload['form'], $fields ) ) {
			return;
		}

		$site_name = sanitize_text_field( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );

		$subject = sprintf(
			/* translators: 1: site name, 2: form label. */
			__( '[%1$s] New form submission: %2$s', 'nvoos-astro-bridge' ),
			$site_name,
			$this->form_label( (string) $payload['form'] )
		);

		$body = $this->build_text( $fields );
		if ( '' !== $payload['page'] ) {
			$body .= "\n\n" . __( 'Submitted from:', 'nvoos-astro-bridge' ) . ' ' . (string) $payload['page'];
		}

		$headers = array();
		if ( '' !== $email ) {
			$headers[] = 'Reply-To: ' . $email;
		}

		wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * Verify a Cloudflare Turnstile token — action and hostname pinned to the
	 * allowlisted origin. Network failures fail closed.
	 *
	 * @param string $token  Token.
	 * @param string $origin Allowlisted origin.
	 * @param string $ip     Client IP.
	 * @return bool
	 */
	private function verify_turnstile( string $token, string $origin, string $ip ): bool {
		if ( '' === $token ) {
			return false;
		}

		$endpoint = apply_filters( 'nvoos_astro_bridge_form_turnstile_endpoint', self::TURNSTILE_VERIFY_URL );
		if ( ! is_string( $endpoint ) || '' === $endpoint ) {
			$endpoint = self::TURNSTILE_VERIFY_URL;
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => Schema::forms_captcha_secret(),
					'response' => $token,
					'remoteip' => $ip,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false; // Fail closed.
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['success'] ) ) {
			return false;
		}
		if ( ! empty( $body['action'] ) && 'nvoos_astro_form' !== $body['action'] ) {
			return false;
		}

		$host = wp_parse_url( $origin, PHP_URL_HOST );
		if ( ! empty( $body['hostname'] ) && is_string( $host ) && strtolower( (string) $body['hostname'] ) !== strtolower( $host ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Successful outcome — a silent discard (id 0) or a stored submission.
	 *
	 * @param array<string, mixed> $payload Parsed payload.
	 * @param bool                 $is_json JSON body.
	 * @param string               $origin  Allowlisted origin.
	 * @param int                  $post_id Stored submission ID (0 = discard).
	 * @return WP_REST_Response
	 */
	private function success_response( array $payload, bool $is_json, string $origin, int $post_id ): WP_REST_Response {
		if ( ! $is_json && '' !== $payload['_redirect'] ) {
			return $this->redirect_response( $payload, $origin, true );
		}

		$data = array(
			'ok'      => true,
			'message' => __( 'Thank you — your message has been received.', 'nvoos-astro-bridge' ),
		);
		if ( $post_id > 0 ) {
			$data['id'] = $post_id;
		}

		return new WP_REST_Response( $data );
	}

	/**
	 * Error outcome — a typed WP_Error, or a no-JS redirect with ?error=1.
	 *
	 * @param WP_Error             $error   Error.
	 * @param array<string, mixed> $payload Parsed payload.
	 * @param bool                 $is_json JSON body.
	 * @param string               $origin  Allowlisted origin.
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond_error( WP_Error $error, array $payload, bool $is_json, string $origin ) {
		if ( ! $is_json && '' !== $payload['_redirect'] ) {
			return $this->redirect_response( $payload, $origin, false );
		}
		return $error;
	}

	/**
	 * A parse error still honors the no-JS redirect contract.
	 *
	 * The payload never materialized, so the `_redirect` value is read
	 * directly from the form-encoded body. JSON callers always get the typed
	 * error.
	 *
	 * @param WP_Error        $error   Parse error.
	 * @param WP_REST_Request $request Request.
	 * @param bool            $is_json JSON body.
	 * @param string          $origin  Allowlisted origin.
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond_parse_error( WP_Error $error, WP_REST_Request $request, bool $is_json, string $origin ) {
		if ( ! $is_json ) {
			$params   = $request->get_body_params();
			$redirect = isset( $params['_redirect'] ) && is_scalar( $params['_redirect'] )
				? sanitize_text_field( wp_unslash( (string) $params['_redirect'] ) )
				: '';

			if ( '' !== $redirect ) {
				return $this->redirect_response( array( '_redirect' => $redirect ), $origin, false );
			}
		}

		return $error;
	}

	/**
	 * The no-JS redirect — validated against the origin allowlist (the
	 * open-redirect guard), falling back to the origin root.
	 *
	 * @param array<string, mixed> $payload Parsed payload.
	 * @param string               $origin  Allowlisted origin.
	 * @param bool                 $ok      Success outcome.
	 * @return WP_REST_Response
	 */
	private function redirect_response( array $payload, string $origin, bool $ok ): WP_REST_Response {
		$target = $this->redirect_target( (string) $payload['_redirect'], $origin );
		$target = add_query_arg( $ok ? 'sent' : 'error', '1', $target );

		return new WP_REST_Response( null, 302, array( 'Location' => $target ) );
	}

	/**
	 * Resolve the redirect target against the allowlisted origin.
	 *
	 * @param string $path   The `_redirect` value.
	 * @param string $origin The allowlisted origin.
	 * @return string
	 */
	private function redirect_target( string $path, string $origin ): string {
		$base = untrailingslashit( $origin );

		if ( preg_match( '#^https?://#i', $path ) ) {
			if ( ! Schema::forms_origin_allowed( $path ) ) {
				return $base . '/';
			}
			return untrailingslashit( $path );
		}

		if ( 0 === strpos( $path, '/' ) ) {
			return $base . $path;
		}

		return $base . '/' . $path;
	}
}
