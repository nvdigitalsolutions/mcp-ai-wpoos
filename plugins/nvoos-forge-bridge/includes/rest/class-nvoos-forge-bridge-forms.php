<?php
/**
 * REST — the form submission bridge (Proposal 114 §3.9).
 *
 * One public route: POST /nvoos-forge/v1/forms/submit. The forged static
 * site rebuilds source forms as design components and posts JSON here; this
 * controller runs the origin/rate/spam gates, then dispatches the payload to
 * the NATIVE handler — JetFormBuilder's form processor or Elementor Pro's
 * form ajax handler — so validation, storage, mail, and post-submit actions
 * behave exactly like a WordPress-rendered submission. No handler → typed
 * 501; unknown form → 404; a caught bot → silent 200 discard. The no-JS
 * floor is an ordinary form-encoded POST that redirects back to the static
 * origin with ?form=ok|error.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Rest;

use NvoosForgeBridge\Settings;

/**
 * Forms route.
 */
class Forms extends \WP_REST_Controller {

	/**
	 * Namespace.
	 */
	private const NS = 'nvoos-forge/v1';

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
	 * Raw request-body cap. Checked against the declared Content-Length before
	 * anything is read, then again on the bytes actually read — a client can
	 * lie about the length, so the pre-check is an optimisation, not the gate.
	 */
	private const MAX_BODY_BYTES = 262144; // 256 KB.

	/**
	 * How long a completed idempotency key keeps replaying its first outcome.
	 * Matches the rate window; documented in readme.txt.
	 */
	private const IDEMPOTENCY_TTL = 600;

	/**
	 * How long an in-flight key blocks a concurrent retry (the draft's 409).
	 */
	private const IDEMPOTENCY_PENDING_TTL = 60;

	/**
	 * Accepted idempotency-key syntax: 1–128 chars, leading alphanumeric.
	 *
	 * Deliberately strict. The IETF draft's security section warns that an
	 * unvalidated key used directly in a cache lookup enables injection, and
	 * that low-entropy keys let a caller fetch another client's cached result.
	 */
	private const IDEMPOTENCY_KEY_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/';

	/**
	 * Reserved payload keys — routing + anti-spam, never form fields.
	 */
	private const RESERVED_KEYS = array( 'form', 'post_id', 'fields', 'honeypot', 'timestamp', 'page', 'token', '_redirect', 'idempotency_key' );

	/**
	 * Cloudflare Turnstile siteverify endpoint (filterable — the provider's
	 * documented verification API; the plugin offloads none of its own
	 * content, this is a server-to-server captcha check).
	 */
	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Server-to-server captcha verification against the provider's documented API; no plugin content or scripts are offloaded.
	private const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/forms/submit',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_submit' ),

				/*
				 * Public by design: anonymous visitors submit forms from the forged
				 * static site, so no WordPress capability applies. Authorization is
				 * enforced inside handle_submit()/dispatch() instead — the origin
				 * allowlist, per-IP rate limit, honeypot + timestamp ladder, optional
				 * captcha, and a server-side visibility check that only ever
				 * dispatches to a PUBLISHED, non-password-protected form. The Origin
				 * header is a CSRF-style gate (it keeps other sites from posting
				 * through a visitor's browser), not an identity claim, so it is never
				 * treated as authorization on its own.
				 */
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle a submission — gates first, native dispatch second.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_submit( \WP_REST_Request $request ): \WP_REST_Response {
		// 0. Feature gate — disabled means the surface does not exist.
		if ( ! Settings::forms_enabled() ) {
			return $this->error_response( 'nvoos_forge_forms_disabled', __( 'Form submissions are disabled on this site.', 'nvoos-forge-bridge' ), 404 );
		}

		// 1. Origin gate (fail closed — browsers send Origin on every
		// cross-origin POST; anything else falls back to the Referer's origin).
		// Fetch Metadata is checked first: `Sec-Fetch-Site` is browser-set and
		// page script cannot forge it, so `cross-site` is decisive. A missing
		// value is not a pass — the allowlist below still runs.
		if ( $this->cross_site_initiator( $request ) ) {
			return $this->error_response( 'nvoos_forge_bad_origin', __( 'The request origin is not allowed.', 'nvoos-forge-bridge' ), 403 );
		}

		// The allowlist decision belongs to the shared core. It re-checks Fetch
		// Metadata too, so a cross-site request cannot reach this branch.
		if ( \Nvoos\FormsCore\Http\Verdict::ALLOW !== ( new \Nvoos\FormsCore\Gate\OriginGate() )->evaluate( $this->ingress_snapshot( $request ), $this->ingress_config() )->kind() ) {
			return $this->error_response( 'nvoos_forge_bad_origin', __( 'The request origin is not allowed.', 'nvoos-forge-bridge' ), 403 );
		}

		$origin = $this->request_origin( $request );

		// 2. Rate gate — per-IP (the endpoint has a single route, so this
		// covers the per-endpoint cap as well). A rejection reports the retry
		// delay so a client can pace itself instead of guessing.
		$retry_after = $this->rate_limit_retry_after( $request );
		if ( $retry_after > 0 ) {
			return $this->rate_limited_response( $retry_after );
		}

		// 3. Parse the body (JSON for the enhanced path, form-encoded for no-JS).
		$is_json = $this->is_json_request( $request );
		$payload = $this->parse_payload( $request, $is_json );
		if ( is_wp_error( $payload ) ) {
			return $this->error_from_wp_error( $payload );
		}

		// 4. Spam ladder — silent discard (200, zero side effects, no audit
		// line: no enumeration signal).
		if ( '' !== trim( (string) $payload['honeypot'] ) ) {
			return $this->discarded_response();
		}
		if ( $is_json ) {
			// The enhanced path always carries the client timestamp.
			if ( ! is_numeric( $payload['timestamp'] ) || $this->stale_timestamp( (int) $payload['timestamp'] ) ) {
				return $this->discarded_response();
			}
		} elseif ( is_numeric( $payload['timestamp'] ) && $this->stale_timestamp( (int) $payload['timestamp'] ) ) {
			// The no-JS floor may omit the timestamp; when present it must be fresh.
			return $this->discarded_response();
		}

		// 5. Optional captcha (Turnstile — action + hostname pinned to the
		// allowlisted origin, the 3zero rule).
		if ( Settings::forms_captcha_enabled() ) {
			$verified = $this->verify_turnstile( (string) $payload['token'], $origin, $this->client_ip( $request ) );
			if ( ! $verified ) {
				return $this->error_response( 'nvoos_forge_forms_captcha_failed', __( 'Captcha verification failed.', 'nvoos-forge-bridge' ), 403 );
			}
		}

		// 6. Server-side sanitization of every field.
		$fields = $this->sanitize_fields( $payload['fields'] );
		if ( is_wp_error( $fields ) ) {
			return $this->error_from_wp_error( $fields );
		}

		// 6b. Idempotency — a retried request must not dispatch twice. The
		// claim is taken before dispatch so a concurrent retry sees 409 rather
		// than racing into a second native submission.
		$claim = $this->begin_idempotency( $request, $payload, $fields );
		if ( is_wp_error( $claim ) ) {
			return $this->error_from_wp_error( $claim );
		}
		if ( isset( $claim['replay'] ) ) {
			$this->fire_audit( 'accepted', $payload, $origin, $request, array( 'idempotent_replay' => true ) );
			return $this->success_response( $payload, $is_json, $origin, (array) $claim['replay'] );
		}

		// 7. Native dispatch — JetFormBuilder first when the identifier
		// resolves to a JFB form, then Elementor Pro, then typed errors.
		$result = $this->dispatch( (string) $payload['form'], (int) $payload['post_id'], $fields, (string) $payload['page'], $origin );
		if ( is_wp_error( $result ) ) {
			// Nothing was created, so release the key and let the client retry.
			$this->release_idempotency( $claim );
			return $this->error_from_wp_error( $result );
		}

		$this->complete_idempotency( $claim, $result );

		// 8. Audit seam — fires once per processed submission (silent discards
		// are excluded by design). Wire a logger here if you keep one.
		$this->fire_audit( $result['ok'] ? 'accepted' : 'rejected', $payload, $origin, $request );

		// 9. Success (JSON) or the no-JS redirect with ?form=ok|error.
		return $this->success_response( $payload, $is_json, $origin, $result );
	}

	/**
	 * Build a typed error response (the REST error envelope shape the server
	 * would produce for a returned WP_Error — but built explicitly, because
	 * this handler's return type is WP_REST_Response).
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return \WP_REST_Response
	 */
	private function error_response( string $code, string $message, int $status ): \WP_REST_Response {
		return $this->error_from_wp_error(
			new \WP_Error( $code, $message, array( 'status' => $status ) )
		);
	}

	/**
	 * Convert a WP_Error into the REST error envelope (code/message/data.status
	 * with the error's HTTP status).
	 *
	 * @param \WP_Error $error Error.
	 * @return \WP_REST_Response
	 */
	private function error_from_wp_error( \WP_Error $error ): \WP_REST_Response {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
		return new \WP_REST_Response(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
				'data'    => array( 'status' => $status ),
			),
			$status
		);
	}

	/**
	 * The silent-discard response — indistinguishable from success.
	 *
	 * @return \WP_REST_Response
	 */
	private function discarded_response(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'message' => __( 'Accepted.', 'nvoos-forge-bridge' ),
			)
		);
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
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private function cross_site_initiator( \WP_REST_Request $request ): bool {
		$site = strtolower( trim( (string) $request->get_header( 'sec-fetch-site' ) ) );
		return 'cross-site' === $site;
	}

	/**
	 * The success response — JSON for the enhanced path, a 302 for the no-JS
	 * floor. Shared with the idempotent replay so both render identically.
	 *
	 * @param array  $payload Parsed payload.
	 * @param bool   $is_json JSON body.
	 * @param string $origin  Allowlisted origin.
	 * @param array  $result  Dispatch result (`ok`, `message`, `errors`).
	 * @return \WP_REST_Response
	 */
	private function success_response( array $payload, bool $is_json, string $origin, array $result ): \WP_REST_Response {
		if ( ! $is_json && '' !== (string) $payload['_redirect'] ) {
			$target = $this->redirect_target( (string) $payload['_redirect'], $origin );
			$target = add_query_arg( 'form', ! empty( $result['ok'] ) ? 'ok' : 'error', $target );
			return new \WP_REST_Response( null, 302, array( 'Location' => $target ) );
		}

		return new \WP_REST_Response(
			array(
				'ok'      => (bool) $result['ok'],
				'message' => (string) $result['message'],
				'errors'  => isset( $result['errors'] ) ? $result['errors'] : array(),
			)
		);
	}

	/**
	 * Fire the unified audit hook and the product-specific legacy alias.
	 *
	 * The legacy action keeps its original signature so existing integrations
	 * keep working; the unified one adds the request context (Proposal 171
	 * D-11). A captcha *failure* never reaches this seam — it returns before
	 * dispatch — so `captcha` is `pass` or `disabled`.
	 *
	 * @param string           $status  'accepted' | 'rejected'.
	 * @param array            $payload Parsed payload.
	 * @param string           $origin  Allowlisted origin.
	 * @param \WP_REST_Request $request Request.
	 * @param array            $extra   Context overrides.
	 * @return void
	 */
	private function fire_audit( string $status, array $payload, string $origin, \WP_REST_Request $request, array $extra = array() ): void {
		$ip = $this->client_ip( $request );

		$context = array_merge(
			array(
				'product'           => 'forge',
				'form'              => (string) $payload['form'],
				'post_id'           => (int) $payload['post_id'],
				'submission_id'     => 0,
				'captcha'           => Settings::forms_captcha_enabled() ? 'pass' : 'disabled',
				'idempotent_replay' => false,
			),
			$extra
		);

		/**
		 * Unified audit seam across both bridges (Proposal 171 D-11).
		 *
		 * @param string $status  'accepted' | 'rejected'.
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
		 * @param string $status 'accepted' | 'rejected'.
		 * @param string $form   The form identifier.
		 * @param string $origin The allowlisted origin.
		 * @param string $ip     The client IP.
		 */
		do_action( 'nvoos_forge_bridge_form_submission', $status, (string) $payload['form'], $origin, $ip );
	}

	/**
	 * The idempotency key from the `Idempotency-Key` header or the body field.
	 *
	 * The header wins; when both are present and disagree the request is
	 * rejected rather than guessing. The draft defines the header as a
	 * structured-field String, so surrounding quotes are stripped — clients in
	 * the wild (Stripe, Adyen) also send it unquoted.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param array            $payload Parsed payload.
	 * @return string|\WP_Error '' when absent.
	 */
	private function idempotency_key( \WP_REST_Request $request, array $payload ) {
		$header = trim( (string) $request->get_header( 'idempotency-key' ) );
		$header = trim( $header, "\"' \t" );
		$field  = isset( $payload['idempotency_key'] ) ? trim( (string) $payload['idempotency_key'] ) : '';

		if ( '' !== $header && '' !== $field && $header !== $field ) {
			return new \WP_Error(
				'nvoos_forge_forms_idempotency_conflict',
				__( 'The Idempotency-Key header and the idempotency_key field disagree.', 'nvoos-forge-bridge' ),
				array( 'status' => 400 )
			);
		}

		$key = '' !== $header ? $header : $field;
		if ( '' === $key ) {
			return '';
		}

		if ( ! preg_match( self::IDEMPOTENCY_KEY_PATTERN, $key ) ) {
			return new \WP_Error(
				'nvoos_forge_forms_idempotency_invalid',
				__( 'The idempotency key must be 1–128 characters: letters, digits, dot, underscore, colon or hyphen.', 'nvoos-forge-bridge' ),
				array( 'status' => 400 )
			);
		}

		return $key;
	}

	/**
	 * A stable fingerprint of the operation the key is protecting.
	 *
	 * Computed over the *sanitized* fields so two payloads that normalise to
	 * the same submission are treated as the same request.
	 *
	 * @param string $form    Form identifier.
	 * @param int    $post_id Source post id.
	 * @param array  $fields  Sanitized fields.
	 * @return string
	 */
	private function payload_fingerprint( string $form, int $post_id, array $fields ): string {
		$pairs = array();
		foreach ( $fields as $name => $value ) {
			$pairs[] = (string) $name . '=' . ( is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) );
		}
		sort( $pairs, SORT_STRING );

		return hash( 'sha256', $form . '|' . $post_id . '|' . implode( "\n", $pairs ) );
	}

	/**
	 * The transient name for one key on one form.
	 *
	 * Composite, per the draft's security guidance: a key reused on a different
	 * form is a different operation, so one form cannot replay another's
	 * outcome.
	 *
	 * @param string $form Form identifier.
	 * @param string $key  Idempotency key.
	 * @return string
	 */
	private function idempotency_bucket( string $form, string $key ): string {
		return 'nvoos_forge_bridge_idem_' . md5( $form . '|' . $key );
	}

	/**
	 * Claim (or resolve) the idempotency key for this request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param array            $payload Parsed payload.
	 * @param array            $fields  Sanitized fields.
	 * @return array|\WP_Error Empty when no key; `['replay' => result]` for a
	 *                         completed duplicate; `['bucket','fingerprint']`
	 *                         when this request owns the key. A WP_Error is a
	 *                         malformed key (400), a reused key with a
	 *                         different payload (422) or a concurrent request
	 *                         still in flight (409).
	 */
	private function begin_idempotency( \WP_REST_Request $request, array $payload, array $fields ) {
		$key = $this->idempotency_key( $request, $payload );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		if ( '' === $key ) {
			return array();
		}

		$fingerprint = $this->payload_fingerprint( (string) $payload['form'], (int) $payload['post_id'], $fields );
		$bucket      = $this->idempotency_bucket( (string) $payload['form'], (string) $key );
		$stored      = get_transient( $bucket );

		if ( is_array( $stored ) && isset( $stored['fingerprint'], $stored['state'] ) ) {
			if ( ! hash_equals( (string) $stored['fingerprint'], $fingerprint ) ) {
				return new \WP_Error(
					'nvoos_forge_forms_idempotency_mismatch',
					__( 'This idempotency key was already used with a different payload.', 'nvoos-forge-bridge' ),
					array( 'status' => 422 )
				);
			}

			if ( 'pending' === $stored['state'] ) {
				return new \WP_Error(
					'nvoos_forge_forms_idempotency_in_flight',
					__( 'A request with this idempotency key is still being processed.', 'nvoos-forge-bridge' ),
					array( 'status' => 409 )
				);
			}

			return array(
				'replay' => isset( $stored['result'] ) && is_array( $stored['result'] ) ? $stored['result'] : array(),
			);
		}

		set_transient(
			$bucket,
			array(
				'fingerprint' => $fingerprint,
				'state'       => 'pending',
			),
			self::IDEMPOTENCY_PENDING_TTL
		);

		return array(
			'bucket'      => $bucket,
			'fingerprint' => $fingerprint,
		);
	}

	/**
	 * Drop the claim after a failed dispatch, so the client may retry.
	 *
	 * @param array $claim Claim array.
	 * @return void
	 */
	private function release_idempotency( array $claim ): void {
		if ( isset( $claim['bucket'] ) ) {
			delete_transient( (string) $claim['bucket'] );
		}
	}

	/**
	 * Store the outcome so a retry within the window replays it.
	 *
	 * @param array $claim  Claim array.
	 * @param array $result Dispatch result.
	 * @return void
	 */
	private function complete_idempotency( array $claim, array $result ): void {
		if ( ! isset( $claim['bucket'] ) ) {
			return;
		}

		set_transient(
			(string) $claim['bucket'],
			array(
				'fingerprint' => (string) $claim['fingerprint'],
				'state'       => 'done',
				'result'      => array(
					'ok'      => (bool) $result['ok'],
					'message' => (string) $result['message'],
					'errors'  => isset( $result['errors'] ) ? $result['errors'] : array(),
				),
			),
			self::IDEMPOTENCY_TTL
		);
	}

	/**
	 * Whether the request body is JSON.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private function is_json_request( \WP_REST_Request $request ): bool {
		$content_type = $request->get_content_type();
		return isset( $content_type['value'] ) && 'application/json' === $content_type['value'];
	}

	/**
	 * The request origin (Origin header, Referer fallback), normalized.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string
	 */
	private function request_origin( \WP_REST_Request $request ): string {
		return \Nvoos\FormsCore\Gate\OriginGate::requestOrigin(
			$this->ingress_snapshot( $request ),
			$this->ingress_config()
		);
	}

	/**
	 * The client IP, for rate limiting and captcha only.
	 *
	 * `REMOTE_ADDR` is the only value a client cannot forge, so it is the
	 * default. A forwarding header is honored ONLY when the direct peer is a
	 * configured trusted proxy (the `nvoos_forge_bridge_trusted_proxies`
	 * filter); the chain is then walked from the right, skipping trusted
	 * hops, so a client-supplied prefix cannot spoof the result.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string
	 */
	private function client_ip( \WP_REST_Request $request ): string {
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$remote = $this->normalize_ip( $remote );
		if ( '' === $remote ) {
			return 'unknown';
		}

		/**
		 * Trusted reverse-proxy addresses (exact IPs or CIDR ranges). Empty by
		 * default: a forwarding header is ignored unless the direct peer is
		 * listed here, which prevents clients from spoofing their IP.
		 *
		 * @param string[] $proxies Trusted proxy IPs / CIDRs.
		 */
		$trusted = apply_filters( 'nvoos_forge_bridge_trusted_proxies', array() );
		if ( ! is_array( $trusted ) || array() === $trusted || ! $this->ip_in_list( $remote, $trusted ) ) {
			return $remote;
		}

		$forwarded = (string) $request->get_header( 'x_forwarded_for' );
		if ( '' === $forwarded ) {
			return $remote;
		}

		$client = $remote;
		foreach ( array_reverse( explode( ',', $forwarded ) ) as $hop ) {
			$hop = $this->normalize_ip( $hop );
			if ( '' === $hop ) {
				break;
			}
			$client = $hop;
			if ( ! $this->ip_in_list( $hop, $trusted ) ) {
				break;
			}
		}
		return $client;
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
	 * Whether an IP is in a list of exact IPs / CIDR ranges.
	 *
	 * @param string   $ip      IP.
	 * @param string[] $entries Trusted entries.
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
			if ( $ip === $this->normalize_ip( $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an IP falls inside a CIDR range.
	 *
	 * @param string $ip   IP.
	 * @param string $cidr Range (e.g. 10.0.0.0/8 or 2001:db8::/32).
	 * @return bool
	 */
	private function ip_in_cidr( string $ip, string $cidr ): bool {
		$parts = explode( '/', $cidr, 2 );
		if ( ! isset( $parts[1] ) || ! is_numeric( $parts[1] ) ) {
			return false;
		}
		$subnet = $this->normalize_ip( $parts[0] );
		if ( '' === $subnet ) {
			return false;
		}
		$bits    = (int) $parts[1];
		$ip_bin  = inet_pton( $ip );
		$sub_bin = inet_pton( $subnet );
		if ( false === $ip_bin || false === $sub_bin || strlen( $ip_bin ) !== strlen( $sub_bin ) ) {
			return false;
		}
		$max = strlen( $ip_bin ) * 8;
		if ( $bits < 0 || $bits > $max ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		$rem   = $bits % 8;
		if ( $bytes > 0 && substr( $ip_bin, 0, $bytes ) !== substr( $sub_bin, 0, $bytes ) ) {
			return false;
		}
		if ( 0 === $rem ) {
			return true;
		}
		$mask = ( 0xff << ( 8 - $rem ) ) & 0xff;
		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $sub_bin[ $bytes ] ) & $mask );
	}

	/**
	 * Count this attempt and report the retry delay when the cap is exceeded.
	 *
	 * The stored state is `['count' => int, 'reset' => unix]`; a bare integer
	 * from an earlier version is still understood, so an upgrade mid-window
	 * does not silently disable the control.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return int Seconds to wait, or 0 when the request may proceed.
	 */
	private function rate_limit_retry_after( \WP_REST_Request $request ): int {
		$key   = 'nvoos_forge_bridge_forms_rate_' . md5( $this->client_ip( $request ) );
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
	 * @return \WP_REST_Response
	 */
	private function rate_limited_response( int $retry_after ): \WP_REST_Response {
		$remaining = max( 1, min( $retry_after, self::RATE_WINDOW_SECONDS ) );

		$response = $this->error_response(
			'nvoos_forge_forms_rate_limited',
			__( 'Too many submissions — try again later.', 'nvoos-forge-bridge' ),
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
	 * Parse + shape the payload from a JSON or form-encoded body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param bool             $is_json JSON body.
	 * @return array|\WP_Error
	 */
	private function parse_payload( \WP_REST_Request $request, bool $is_json ) {
		// Reject on the declared length before reading anything — a 50 MB body
		// would otherwise be parsed before any cap applied.
		$declared = (int) $request->get_header( 'content-length' );
		if ( $declared > self::MAX_BODY_BYTES ) {
			return new \WP_Error( 'nvoos_forge_forms_too_large', __( 'The submission is too large.', 'nvoos-forge-bridge' ), array( 'status' => 413 ) );
		}

		$raw = (string) $request->get_body();
		if ( strlen( $raw ) > self::MAX_BODY_BYTES ) {
			// Content-Length can lie (or be absent on a chunked request), so the
			// bytes actually read are checked too.
			return new \WP_Error( 'nvoos_forge_forms_too_large', __( 'The submission is too large.', 'nvoos-forge-bridge' ), array( 'status' => 413 ) );
		}

		if ( $is_json ) {
			$body = json_decode( $raw, true );
			if ( ! is_array( $body ) ) {
				return new \WP_Error( 'nvoos_forge_forms_bad_request', __( 'Invalid JSON body.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
			}
		} else {
			$body = $request->get_body_params();
		}

		$form = isset( $body['form'] ) && is_scalar( $body['form'] ) ? sanitize_text_field( wp_unslash( (string) $body['form'] ) ) : '';
		if ( '' === $form ) {
			return new \WP_Error( 'nvoos_forge_forms_bad_request', __( 'The form identifier is required.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$fields = array();
		if ( $is_json ) {
			$fields = isset( $body['fields'] ) && is_array( $body['fields'] ) ? $body['fields'] : array();
		} else {
			foreach ( $body as $key => $value ) {
				if ( in_array( (string) $key, self::RESERVED_KEYS, true ) ) {
					continue;
				}
				$fields[ (string) $key ] = $value;
			}
		}
		if ( empty( $fields ) ) {
			return new \WP_Error( 'nvoos_forge_forms_bad_request', __( 'No form fields were submitted.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		return array(
			'form'            => $form,
			'post_id'         => isset( $body['post_id'] ) && is_scalar( $body['post_id'] ) ? absint( $body['post_id'] ) : 0,
			'fields'          => $fields,
			'honeypot'        => isset( $body['honeypot'] ) && is_scalar( $body['honeypot'] ) ? wp_unslash( (string) $body['honeypot'] ) : 'bot',
			'timestamp'       => isset( $body['timestamp'] ) && is_scalar( $body['timestamp'] ) ? $body['timestamp'] : null,
			'page'            => isset( $body['page'] ) && is_scalar( $body['page'] ) ? esc_url_raw( wp_unslash( (string) $body['page'] ) ) : '',
			'token'           => isset( $body['token'] ) && is_scalar( $body['token'] ) ? sanitize_text_field( wp_unslash( (string) $body['token'] ) ) : '',
			'_redirect'       => isset( $body['_redirect'] ) && is_scalar( $body['_redirect'] ) ? sanitize_text_field( wp_unslash( (string) $body['_redirect'] ) ) : '',
			'idempotency_key' => isset( $body['idempotency_key'] ) && is_scalar( $body['idempotency_key'] ) ? trim( (string) wp_unslash( $body['idempotency_key'] ) ) : '',
		);
	}

	/**
	 * The shared core's configuration for this installation.
	 *
	 * @return \Nvoos\FormsCore\Config\IngressConfig
	 */
	private function ingress_config() {
		return \Nvoos\FormsCore\Config\IngressConfig::fromArray(
			array(
				'origins'          => Settings::forms_origins(),
				'origin_headers'   => array( 'origin' ),
				'referer_headers'  => array( 'referer' ),
				'max_fields'       => self::MAX_FIELDS,
				'max_field_length' => self::MAX_FIELD_LENGTH,
				'max_body_bytes'   => self::MAX_BODY_BYTES,
			)
		);
	}

	/**
	 * The request as the shared ladder sees it.
	 *
	 * WordPress reports headers as name => list; the core wants one value per
	 * name, which is what every server does for a repeated field.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \Nvoos\FormsCore\Http\RequestSnapshot
	 */
	private function ingress_snapshot( \WP_REST_Request $request ) {
		$headers = array();
		foreach ( $request->get_headers() as $name => $values ) {
			$headers[ strtolower( (string) $name ) ] = is_array( $values ) ? (string) reset( $values ) : (string) $values;
		}

		return \Nvoos\FormsCore\Http\RequestSnapshot::fromArray(
			array(
				'method'  => (string) $request->get_method(),
				'headers' => $headers,
				'body'    => (string) $request->get_body(),
				'peer'    => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			)
		);
	}
	/**
	 * Server-side sanitization of every submitted field.
	 *
	 * @param mixed $fields Fields.
	 * @return array|\WP_Error
	 */
	private function sanitize_fields( $fields ) {
		if ( ! is_array( $fields ) || count( $fields ) > self::MAX_FIELDS ) {
			return new \WP_Error( 'nvoos_forge_forms_too_many_fields', __( 'Too many form fields.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}
		// Structure (reserved carriers, empty names, truncation, non-scalar
		// leaves) is the shared core's job. WordPress sanitisation is injected
		// as a closure so the core stays host-free.
		$normalizer = new \Nvoos\FormsCore\Payload\FieldNormalizer(
			function ( $value ) {
				return $this->sanitize_value( $value );
			},
			static function ( $name ) {
				return sanitize_text_field( wp_unslash( $name ) );
			}
		);

		return $normalizer->normalize( $fields, $this->ingress_config() );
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
	 * Dispatch to the native handler, in the proposal's ladder order.
	 *
	 * @param string $form    The WP-side form identifier.
	 * @param int    $post_id The source WP post id (Elementor carriers).
	 * @param array  $fields  Sanitized fields.
	 * @param string $page    The static page URL (referrer metadata).
	 * @param string $origin  The allowlisted origin.
	 * @return array|\WP_Error
	 */
	private function dispatch( string $form, int $post_id, array $fields, string $page, string $origin ) {
		if ( self::jfb_available() ) {
			$jfb_form_id = self::resolve_jfb_form_id( $form );
			if ( $jfb_form_id > 0 ) {
				return $this->dispatch_jfb( $jfb_form_id, $fields, '' !== $page ? $page : $origin );
			}
		}
		if ( self::elementor_available() ) {
			if ( ! self::elementor_has_form( $form, $post_id ) ) {
				return new \WP_Error( 'nvoos_forge_form_not_found', __( 'The form does not exist on this site.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
			}
			if ( $post_id <= 0 ) {
				// Elementor resolves the widget INSIDE the carrier document, so a
				// submission without the post id always makes the handler answer
				// "Your submission failed because the form is invalid." — say why
				// instead of forwarding a guaranteed rejection. The existence check
				// above searches every post, which is why the render is found even
				// when the carrier is missing.
				return new \WP_Error( 'nvoos_forge_form_post_id_required', __( 'The Elementor form needs the post_id of the page that carries it.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
			}
			return $this->dispatch_elementor( $form, $post_id, $fields );
		}
		if ( self::jfb_available() ) {
			// A handler exists, but the identifier resolves to no known form.
			return new \WP_Error( 'nvoos_forge_form_not_found', __( 'The form does not exist on this site.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}
		return new \WP_Error( 'nvoos_forge_no_form_handler', __( 'No form handler (JetFormBuilder or Elementor Pro) is active on this site.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
	}

	/**
	 * Whether JetFormBuilder is active (filterable — the version-drift seam).
	 *
	 * @return bool
	 */
	public static function jfb_available(): bool {
		return apply_filters( 'nvoos_forge_bridge_forms_jfb_available', function_exists( 'jet_fb_handler' ) );
	}

	/**
	 * Whether Elementor Pro's form handler is active (filterable seam).
	 *
	 * @return bool
	 */
	public static function elementor_available(): bool {
		return apply_filters( 'nvoos_forge_bridge_forms_elementor_available', class_exists( 'ElementorPro\\Modules\\Forms\\Classes\\Ajax_Handler' ) );
	}

	/**
	 * Resolve a form id/name to a JetFormBuilder form post ID.
	 *
	 * Only a PUBLISHED, non-password-protected form resolves; a draft,
	 * pending, private, trashed, or password-protected form is treated as
	 * unknown so the public route can never dispatch into non-public content.
	 *
	 * @param string $form Identifier.
	 * @return int 0 when unresolved.
	 */
	public static function resolve_jfb_form_id( string $form ): int {
		$id = absint( $form );
		if ( $id > 0 ) {
			$post = get_post( $id );
			if ( ! $post || 'jet-form-builder' !== $post->post_type || ! self::is_public_post( $post ) ) {
				return 0;
			}
			return $id;
		}
		return self::jfb_form_by_title( $form );
	}

	/**
	 * Whether a post is publicly viewable (published, no password).
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function is_public_post( \WP_Post $post ): bool {
		return 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/**
	 * Resolve a form NAME to a JetFormBuilder form post (the identifier may
	 * be a name instead of an ID).
	 *
	 * @param string $form Form name.
	 * @return int Form post ID, or 0.
	 */
	private static function jfb_form_by_title( string $form ): int {
		$query = new \WP_Query(
			array(
				'post_type'      => 'jet-form-builder',
				'post_status'    => 'publish',
				'has_password'   => false,
				'title'          => $form,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return $query->have_posts() ? (int) $query->posts[0] : 0;
	}

	/**
	 * Whether an Elementor Pro form widget with this id exists on a PUBLIC post.
	 *
	 * The lookup joins `wp_posts` so a form embedded in a draft, pending,
	 * private, trashed, or password-protected post is never found — the public
	 * submission route must not dispatch into non-public content.
	 *
	 * The table/column names are constants (never user input); the LIKE term
	 * is esc_like()d and every placeholder is bound by prepare().
	 *
	 * @param string $form    The widget form id.
	 * @param int    $post_id The carrying post (0 = search all).
	 * @return bool
	 */
	public static function elementor_has_form( string $form, int $post_id ): bool {
		global $wpdb;
		$term = '%' . $wpdb->esc_like( $form ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One bounded existence check against Elementor's own meta; caching the lookup adds staleness for no win.
		if ( $post_id > 0 ) {
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are constant wpdb properties; the term + id are bound below.
					"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND pm.meta_value LIKE %s AND pm.post_id = %d AND p.post_status = 'publish' AND p.post_password = '' LIMIT 1",
					$term,
					$post_id
				)
			);
		} else {
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are constant wpdb properties; the term is bound below.
					"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_elementor_data' AND pm.meta_value LIKE %s AND p.post_status = 'publish' AND p.post_password = '' LIMIT 1",
					$term
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return ! empty( $rows );
	}

	/**
	 * Dispatch through JetFormBuilder's own form processor.
	 *
	 * The public pipeline: the form id + refer carriers go into the request,
	 * `process_form()` runs validation, spam checks, actions, and mail, and the
	 * JSON response is captured by capture_json() — the handler's `wp_send_json`
	 * exits the process in a REST request, so the dispatch is run under an
	 * ajax-equivalent environment and its echoed payload is buffered.
	 *
	 * @param int    $form_id JFB form post ID.
	 * @param array  $fields  Fields.
	 * @param string $page    Referrer.
	 * @return array|\WP_Error
	 */
	private function dispatch_jfb( int $form_id, array $fields, string $page ) {
		/**
		 * Version-drift seam — return an array (['ok' => bool, 'message' =>
		 * string, 'errors' => array|null]) or a WP_Error to pin this handler's
		 * contract against a specific JetFormBuilder release; null runs the
		 * native dispatch below.
		 *
		 * @param mixed  $override Null by default.
		 * @param int    $form_id  JFB form post ID.
		 * @param array  $fields   Sanitized fields.
		 * @param string $page     Referrer.
		 */
		$override = apply_filters( 'nvoos_forge_bridge_forms_jfb_dispatch', null, $form_id, $fields, $page );
		if ( null !== $override ) {
			return $this->normalize_result( $override );
		}

		if ( ! function_exists( 'jet_fb_handler' ) || ! method_exists( jet_fb_handler(), 'process_form' ) ) {
			return new \WP_Error( 'nvoos_forge_no_form_handler', __( 'The JetFormBuilder handler is not available.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
		}

		$handler   = jet_fb_handler();
		$form_key  = isset( $handler->form_key ) ? (string) $handler->form_key : '_jet_engine_booking_form_id';
		$refer_key = isset( $handler->refer_key ) ? (string) $handler->refer_key : '_jet_engine_refer';

		// A submitted field must never re-target the dispatch: the identifier
		// resolved above is the one whose visibility was checked, so drop any
		// field that collides with the handler's routing carriers.
		$fields = self::without_reserved_carriers( $fields, array( $form_key, $refer_key ) );

		// Feed the handler the request exactly the way its rendered form does.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- this IS the submission surface (JFB's own forms are nonce-free).
		foreach ( $fields as $name => $value ) {
			$_POST[ $name ] = $value;
		}
		// PHP's own POST parsing turns `form_fields[name]` into a nested map, and
		// JetFormBuilder's request reads `$_POST['form_fields']`. Our payload
		// arrives flat (JSON body or urlencoded), so mirror the native shape —
		// the flat keys stay for jet_fb_context()->update_request() below.
		$nested = self::bracket_fields( $fields );
		if ( ! empty( $nested ) ) {
			$_POST['form_fields'] = $nested;
		}
		// Carriers last, so nothing above can overwrite them (defense in depth).
		$_POST[ $form_key ]  = $form_id;
		$_POST[ $refer_key ] = '' !== $page ? $page : home_url( '/' );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( function_exists( 'jet_fb_context' ) ) {
			foreach ( $fields as $name => $value ) {
				jet_fb_context()->update_request( $value, $name );
				jet_fb_context()->set_field_type( 'text-field', $name );
			}
			jet_fb_context()->update_request( $form_id, $form_key );
		}

		$redirect_hosts = $this->allow_public_redirect_hosts();
		try {
			$captured = $this->capture_json(
				function () use ( $handler ) {
					$handler->is_ajax = true; // JSON response, not a reload redirect.
					$handler->process_form();
				}
			);
		} finally {
			remove_filter( 'allowed_redirect_hosts', $redirect_hosts );
		}
		if ( null === $captured ) {
			return new \WP_Error( 'nvoos_forge_no_form_handler', __( 'The JetFormBuilder handler did not produce a response.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
		}
		return $this->map_handler_json( $captured );
	}

	/**
	 * Let the handler accept a submitted page that is not on the CMS's host.
	 *
	 * JetFormBuilder records the referring page through
	 * `wp_validate_redirect()`, which drops every host that is not the
	 * installation's own (or one a plugin has allowlisted). A forged site is
	 * served from a different origin by design, so without this the handler
	 * stores an empty referrer and answers "there was an error trying to
	 * submit form" before a single action runs — the form looks broken while
	 * the bridge's own gates all pass.
	 *
	 * Only the operator's own allowlist is widened, and only for the duration
	 * of the dispatch, so this never loosens redirects for the rest of the
	 * request or for any host the operator has not nominated.
	 *
	 * @return callable The installed filter, for removal.
	 */
	private function allow_public_redirect_hosts(): callable {
		$hosts = array();
		foreach ( Settings::forms_origins() as $origin ) {
			$host = wp_parse_url( (string) $origin, PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host ) {
				$hosts[] = strtolower( $host );
			}
		}
		$hosts = array_values( array_unique( $hosts ) );

		$filter = static function ( $allowed ) use ( $hosts ) {
			$allowed = is_array( $allowed ) ? $allowed : array();
			foreach ( $hosts as $host ) {
				if ( ! in_array( $host, $allowed, true ) ) {
					$allowed[] = $host;
				}
			}
			return $allowed;
		};

		add_filter( 'allowed_redirect_hosts', $filter );

		return $filter;
	}

	/**
	 * Remove field names that collide with the handler's routing carriers.
	 *
	 * @param array    $fields   Sanitized fields.
	 * @param string[] $carriers Reserved POST keys.
	 * @return array
	 */
	protected static function without_reserved_carriers( array $fields, array $carriers ): array {
		foreach ( $carriers as $carrier ) {
			unset( $fields[ (string) $carrier ] );
		}
		return $fields;
	}

	/**
	 * Flatten `form_fields[name]` wire keys into a `name => value` map.
	 *
	 * Only bracket keys are returned; a plain key belongs to no field group.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	protected static function bracket_fields( array $fields ): array {
		$out = array();
		foreach ( $fields as $name => $value ) {
			if ( preg_match( '/^form_fields\[(.+)\]$/', (string) $name, $matches ) ) {
				$out[ $matches[1] ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The ajax request Elementor Pro's form handler expects.
	 *
	 * `Ajax_Handler::is_form_submitted()` gates every dispatch on
	 * `wp_doing_ajax()` **and** `$_POST['action']` being the action the handler
	 * is registered under — `wp_ajax_elementor_pro_forms_send_form`. The nonce
	 * action (`elementor_pro_forms`) is a different string, and the handler
	 * never verifies a nonce, so sending it makes every submission answer
	 * "Your submission failed because the form is invalid" while recording
	 * nothing.
	 *
	 * @param string $form_id     Elementor form id.
	 * @param int    $post_id     Source post id.
	 * @param array  $form_fields The form_fields map.
	 * @return array
	 */
	public static function elementor_request( string $form_id, int $post_id, array $form_fields ): array {
		return array(
			'action'      => 'elementor_pro_forms_send_form',
			'form_id'     => $form_id,
			'post_id'     => $post_id,
			'queried_id'  => $post_id,
			'form_fields' => $form_fields,
			'_nonce'      => wp_create_nonce( 'elementor_pro_forms' ),
		);
	}

	/**
	 * Dispatch through Elementor Pro's form ajax handler.
	 *
	 * The admin-ajax contract is emulated in-process (action, form id, post
	 * id, a fresh nonce for the handler's own verification action, and the
	 * form_fields map), so validation, honeypot, actions, mail, and
	 * submission storage run exactly as for a rendered form.
	 *
	 * @param string $form_id Elementor form id.
	 * @param int    $post_id Source post id.
	 * @param array  $fields  Fields.
	 * @return array|\WP_Error
	 */
	private function dispatch_elementor( string $form_id, int $post_id, array $fields ) {
		/**
		 * Version-drift seam — receives the EXACT form_fields map the native
		 * handler gets (bracket keys already flattened). Return an array
		 * (['ok' => bool, 'message' => string, 'errors' => array|null]) or a
		 * WP_Error to pin this handler's contract against a specific Elementor
		 * release; null runs the native dispatch below.
		 *
		 * @param mixed  $override Null by default.
		 * @param string $form_id  Elementor form id.
		 * @param int    $post_id  Source post id.
		 * @param array  $form_fields The form_fields map.
		 */
		$form_fields = $this->elementor_fields( $fields );
		$override    = apply_filters( 'nvoos_forge_bridge_forms_elementor_dispatch', null, $form_id, $post_id, $form_fields );
		if ( null !== $override ) {
			return $this->normalize_result( $override );
		}

		$class = 'ElementorPro\\Modules\\Forms\\Classes\\Ajax_Handler';
		if ( ! class_exists( $class ) || ! method_exists( $class, 'ajax_send_form' ) ) {
			return new \WP_Error( 'nvoos_forge_no_form_handler', __( 'The Elementor Pro form handler is not available.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
		}

		$request  = self::elementor_request( $form_id, $post_id, $form_fields );
		$captured = $this->capture_json(
			function () use ( $class, $request ) {
				// phpcs:disable WordPress.Security.NonceVerification.Missing -- this IS the submission surface.
				foreach ( $request as $key => $value ) {
					$_POST[ $key ] = $value;
				}
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				( new $class() )->ajax_send_form();
			}
		);
		if ( null === $captured ) {
			return new \WP_Error( 'nvoos_forge_no_form_handler', __( 'The Elementor Pro handler did not produce a response.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
		}
		return $this->map_handler_json( $captured );
	}

	/**
	 * Shape the submitted fields into Elementor's form_fields map (both the
	 * nested array and the `form_fields[name]` flat-key wire forms).
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	private function elementor_fields( array $fields ): array {
		if ( isset( $fields['form_fields'] ) && is_array( $fields['form_fields'] ) ) {
			return $fields['form_fields'];
		}
		$out = array();
		foreach ( $fields as $name => $value ) {
			if ( preg_match( '/^form_fields\[(.+)\]$/', (string) $name, $matches ) ) {
				$out[ $matches[1] ] = $value;
			} else {
				$out[ (string) $name ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Normalize a seam override into the bridge envelope.
	 *
	 * @param mixed $result Seam result.
	 * @return array|\WP_Error
	 */
	private function normalize_result( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( is_array( $result ) && array_key_exists( 'ok', $result ) ) {
			return array(
				'ok'      => (bool) $result['ok'],
				'message' => isset( $result['message'] ) ? (string) $result['message'] : '',
				'errors'  => isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : null,
			);
		}
		return new \WP_Error( 'nvoos_forge_no_form_handler', __( 'The form handler returned an unrecognized response.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
	}

	/**
	 * Map a native handler's JSON response into the envelope (both the
	 * `{status, message, errors}` (JFB) and `{success, data}` (wp_send_json)
	 * shapes are recognized).
	 *
	 * @param array $json Captured response data.
	 * @return array|\WP_Error
	 */
	private function map_handler_json( array $json ) {
		if ( array_key_exists( 'status', $json ) ) {
			$ok = 'success' === $json['status'];
			return array(
				'ok'      => $ok,
				'message' => isset( $json['message'] ) ? (string) $json['message'] : '',
				'errors'  => isset( $json['errors'] ) && is_array( $json['errors'] ) ? $json['errors'] : null,
			);
		}
		if ( array_key_exists( 'success', $json ) ) {
			$ok   = (bool) $json['success'];
			$data = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array();
			return array(
				'ok'      => $ok,
				'message' => isset( $data['message'] ) ? (string) $data['message'] : '',
				'errors'  => isset( $data['errors'] ) && is_array( $data['errors'] ) ? $data['errors'] : null,
			);
		}
		return new \WP_Error( 'nvoos_forge_no_form_handler', __( 'The form handler returned an unrecognized response.', 'nvoos-forge-bridge' ), array( 'status' => 501 ) );
	}

	/**
	 * Run a dispatch that ends in `wp_send_json*` (or `wp_die()`) and capture
	 * the payload it would have emitted, without letting it terminate the REST
	 * request.
	 *
	 * In a REST request `wp_send_json()` echoes the payload and then calls
	 * `die` directly, so the `wp_die_*_handler` filters never run and the
	 * native response would cut our request short. This method therefore:
	 *
	 *  1. makes `wp_doing_ajax()` true for the duration of the dispatch — the
	 *     ajax contract the native handlers are written for — so
	 *     `wp_send_json()` routes through `wp_die()` instead of `die`;
	 *  2. swaps the die handler for one that throws a capture sentinel; and
	 *  3. buffers the echoed JSON so it can be decoded.
	 *
	 * Every filter is removed and every buffer is closed, including on error,
	 * so nothing leaks into the rest of the request.
	 *
	 * @param callable $dispatch Dispatch.
	 * @return array|null The captured response data, or null when the handler
	 *                    never emitted JSON.
	 * @throws \Throwable Anything the dispatch throws other than the sentinel.
	 */
	protected function capture_json( callable $dispatch ) {
		$level   = ob_get_level();
		$failure = null;

		// `wp_send_json()` only calls `wp_die()` when `wp_doing_ajax()` is
		// true; otherwise it calls `die` directly and nothing can intercept it.
		$doing_ajax = static function () {
			return true;
		};
		// `apply_filters( 'wp_die_*_handler', … )` filters the CALLBACK, so
		// return a callback that aborts with the sentinel instead of exiting.
		$die_handler = static function () {
			return static function () {
				throw new \RuntimeException( 'nvoos_forge_bridge_json_captured' );
			};
		};
		// The native handlers answer with `wp_send_json*()`. WordPress suggests
		// a REST response in that context, but we deliberately run the ajax
		// contract and return the envelope ourselves, so its debug notice is
		// noise for the site owner.
		$suppress_notice = static function ( $trigger, $function_name ) {
			return 0 === strpos( (string) $function_name, 'wp_send_json' ) ? false : $trigger;
		};

		add_filter( 'wp_doing_ajax', $doing_ajax );
		add_filter( 'wp_die_ajax_handler', $die_handler );
		add_filter( 'wp_die_json_handler', $die_handler );
		add_filter( 'doing_it_wrong_trigger_error', $suppress_notice, 10, 2 );

		ob_start();
		try {
			$dispatch();
		} catch ( \Throwable $exception ) {
			if ( 'nvoos_forge_bridge_json_captured' !== $exception->getMessage() ) {
				$failure = $exception;
			}
		} finally {
			remove_filter( 'wp_doing_ajax', $doing_ajax );
			remove_filter( 'wp_die_ajax_handler', $die_handler );
			remove_filter( 'wp_die_json_handler', $die_handler );
			remove_filter( 'doing_it_wrong_trigger_error', $suppress_notice, 10 );

			$output = '';
			while ( ob_get_level() > $level ) {
				$output = (string) ob_get_clean() . $output;
			}
		}

		if ( null !== $failure ) {
			throw $failure;
		}

		$decoded = json_decode( trim( $output ), true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Verify a Cloudflare Turnstile token — action and hostname pinned to the
	 * allowlisted origin (the 3zero rule: a score without those checks is
	 * trust theater). Network failures fail closed.
	 *
	 * @param string $token Token.
	 * @param string $origin Origin.
	 * @param string $ip Client IP.
	 * @return bool
	 */
	private function verify_turnstile( string $token, string $origin, string $ip ): bool {
		if ( '' === $token ) {
			return false;
		}
		$response = wp_remote_post(
			apply_filters( 'nvoos_forge_bridge_forms_turnstile_endpoint', self::TURNSTILE_VERIFY_URL ),
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => Settings::forms_captcha_secret(),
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
		if ( ! empty( $body['action'] ) && 'nvoos_forge_form' !== $body['action'] ) {
			return false;
		}
		$host = wp_parse_url( $origin, PHP_URL_HOST );
		if ( ! empty( $body['hostname'] ) && $host && strtolower( (string) $body['hostname'] ) !== strtolower( (string) $host ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Validate the no-JS redirect target against the origin allowlist (the
	 * open-redirect guard), falling back to the origin root.
	 *
	 * @param string $path   The `_redirect` value.
	 * @param string $origin The allowlisted origin.
	 * @return string
	 */
	private function redirect_target( string $path, string $origin ): string {
		$base = untrailingslashit( $origin );
		if ( preg_match( '#^https?://#i', $path ) ) {
			if ( ! Settings::forms_origin_allowed( $path ) ) {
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
