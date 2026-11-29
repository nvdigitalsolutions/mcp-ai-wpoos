<?php

/**
 * The form-ingress conformance table — the single source of truth.
 *
 * One row per case the ladder must decide. Both bridges' suites assert against
 * these rows, so a behaviour change in one product without the other fails CI
 * instead of shipping (Proposal 171, §6.4 "the oracle").
 *
 * `tests/fixtures/verdicts.md` is generated from this file by
 * `bin/render-verdict-matrix.php`; never edit the Markdown by hand.
 *
 * Row schema:
 *
 *   gate    string  Which check the row exercises.
 *   name    string  Stable identifier. Never rename a row — add a new one, so
 *                   a failure always points at the case that changed.
 *   config  array   The IngressConfig fields the gate needs.
 *   request array   The RequestSnapshot fields the gate reads.
 *   expect  array   Verdict plus, for a rejection, its reason and HTTP status.
 *
 * Request fields use neutral names (`peer`, `forwarded_for`, `sec_fetch_site`,
 * …) so neither product's header spelling is baked into the contract.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

return array(

	// -----------------------------------------------------------------------
	// Origin allowlist (OWASP CSRF: Origin, falling back to Referer).
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'origin',
		'name'    => 'origin-allowlisted',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'https://store.example.com' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'origin',
		'name'    => 'origin-not-allowlisted',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'https://evil.example.com' ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_origin', 'status' => 403 ),
	),
	array(
		'gate'    => 'origin',
		'name'    => 'origin-null-is-never-allowed',
		// Sandboxed iframes and some redirect chains send `Origin: null`. It is
		// attacker-reachable, so it must never satisfy an allowlist entry.
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'null' ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_origin', 'status' => 403 ),
	),
	array(
		'gate'    => 'origin',
		'name'    => 'origin-absent-and-no-referer',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => '', 'referer' => '' ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_origin', 'status' => 403 ),
	),
	array(
		'gate'    => 'origin',
		'name'    => 'origin-absent-falls-back-to-referer',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => '', 'referer' => 'https://store.example.com/contact/' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),

	// -----------------------------------------------------------------------
	// Fetch Metadata (OWASP CSRF: a strengthening signal, never the only gate).
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'fetch-metadata',
		'name'    => 'fetch-cross-site-is-rejected',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'https://store.example.com', 'sec_fetch_site' => 'cross-site' ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_origin', 'status' => 403 ),
	),
	array(
		'gate'    => 'fetch-metadata',
		'name'    => 'fetch-same-origin-passes',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'https://store.example.com', 'sec_fetch_site' => 'same-origin' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'fetch-metadata',
		'name'    => 'fetch-same-site-passes',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'https://store.example.com', 'sec_fetch_site' => 'same-site' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'fetch-metadata',
		'name'    => 'fetch-none-falls-through',
		// `none` is a user-initiated navigation, not proof of abuse; the origin
		// allowlist still decides.
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'https://store.example.com', 'sec_fetch_site' => 'none' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'fetch-metadata',
		'name'    => 'fetch-absent-is-not-a-pass-by-itself',
		// Absent means old client or plain HTTP. The allowlist still runs, so an
		// absent header with a bad origin is still rejected.
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'origin' => 'https://evil.example.com', 'sec_fetch_site' => '' ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_origin', 'status' => 403 ),
	),

	// -----------------------------------------------------------------------
	// Trusted-proxy resolution (MDN: honour forwarding headers only from a
	// configured proxy; walk right-to-left, stop at the first untrusted hop).
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'proxy-trust',
		'name'    => 'proxy-untrusted-peer-ignores-forwarded-header',
		'config'  => array( 'trusted_proxies' => array() ),
		'request' => array( 'peer' => '198.51.100.9', 'client_ip_header' => '1.2.3.4' ),
		'expect'  => array( 'verdict' => 'allow', 'resolved_ip' => '198.51.100.9' ),
	),
	array(
		'gate'    => 'proxy-trust',
		'name'    => 'proxy-trusted-peer-honours-forwarded-header',
		'config'  => array( 'trusted_proxies' => array( '203.0.113.5' ) ),
		'request' => array( 'peer' => '203.0.113.5', 'client_ip_header' => '1.2.3.4' ),
		'expect'  => array( 'verdict' => 'allow', 'resolved_ip' => '1.2.3.4' ),
	),
	array(
		'gate'    => 'proxy-trust',
		'name'    => 'proxy-trusted-cidr-honours-forwarded-header',
		'config'  => array( 'trusted_proxies' => array( '10.0.0.0/8' ) ),
		'request' => array( 'peer' => '10.1.2.3', 'client_ip_header' => '1.2.3.4' ),
		'expect'  => array( 'verdict' => 'allow', 'resolved_ip' => '1.2.3.4' ),
	),
	array(
		'gate'    => 'proxy-trust',
		'name'    => 'proxy-multi-hop-stops-at-first-untrusted-hop',
		// A client-supplied left-hand prefix must never win.
		'config'  => array( 'trusted_proxies' => array( '203.0.113.5' ) ),
		'request' => array( 'peer' => '203.0.113.5', 'forwarded_for' => array( '9.9.9.9', '1.2.3.4', '203.0.113.5' ) ),
		'expect'  => array( 'verdict' => 'allow', 'resolved_ip' => '1.2.3.4' ),
	),
	array(
		'gate'    => 'proxy-trust',
		'name'    => 'proxy-malformed-hop-falls-back-to-peer',
		'config'  => array( 'trusted_proxies' => array( '203.0.113.5' ) ),
		'request' => array( 'peer' => '203.0.113.5', 'forwarded_for' => array( 'not-an-ip' ) ),
		'expect'  => array( 'verdict' => 'allow', 'resolved_ip' => '203.0.113.5' ),
	),
	array(
		'gate'    => 'proxy-trust',
		'name'    => 'proxy-missing-peer-is-one-shared-bucket',
		'config'  => array( 'trusted_proxies' => array( '203.0.113.5' ) ),
		'request' => array( 'peer' => '', 'forwarded_for' => array() ),
		'expect'  => array( 'verdict' => 'allow', 'resolved_ip' => 'unknown' ),
	),

	// -----------------------------------------------------------------------
	// Rate limit (per resolved IP, 5 per 600 s).
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'rate-limit',
		'name'    => 'rate-under-limit-proceeds',
		'config'  => array( 'rate_max' => 5, 'rate_window' => 600 ),
		'request' => array( 'resolved_ip' => '1.2.3.4', 'prior_state' => array( 'count' => 4 ) ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'rate-limit',
		'name'    => 'rate-at-limit-is-429-with-retry-after',
		'config'  => array( 'rate_max' => 5, 'rate_window' => 600 ),
		'request' => array( 'resolved_ip' => '1.2.3.4', 'prior_state' => array( 'count' => 5, 'reset_in' => 412 ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'rate_limited', 'status' => 429, 'retry_after' => 412 ),
	),
	array(
		'gate'    => 'rate-limit',
		'name'    => 'rate-is-per-resolved-ip',
		'config'  => array( 'rate_max' => 5, 'rate_window' => 600 ),
		'request' => array( 'resolved_ip' => '1.2.3.5', 'prior_state' => array( 'count' => 0 ) ),
		'expect'  => array( 'verdict' => 'allow' ),
	),

	// -----------------------------------------------------------------------
	// Honeypot — filled means bot; the answer is indistinguishable from success.
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'honeypot',
		'name'    => 'honeypot-empty-proceeds',
		'config'  => array(),
		'request' => array( 'honeypot' => '' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'honeypot',
		'name'    => 'honeypot-filled-discards',
		'config'  => array(),
		'request' => array( 'honeypot' => 'http://spam.example' ),
		'expect'  => array( 'verdict' => 'discard' ),
	),

	// -----------------------------------------------------------------------
	// Timestamp window (±2 h).
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'timestamp',
		'name'    => 'timestamp-fresh-proceeds',
		'config'  => array( 'timestamp_window_ms' => 7200000 ),
		'request' => array( 'timestamp_ms' => 1764500000000, 'now_ms' => 1764500060000, 'is_json' => true ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'timestamp',
		'name'    => 'timestamp-stale-discards',
		'config'  => array( 'timestamp_window_ms' => 7200000 ),
		'request' => array( 'timestamp_ms' => 1764488000000, 'now_ms' => 1764500000000, 'is_json' => true ),
		'expect'  => array( 'verdict' => 'discard' ),
	),
	array(
		'gate'    => 'timestamp',
		'name'    => 'timestamp-future-discards',
		'config'  => array( 'timestamp_window_ms' => 7200000 ),
		'request' => array( 'timestamp_ms' => 1764512000000, 'now_ms' => 1764500000000, 'is_json' => true ),
		'expect'  => array( 'verdict' => 'discard' ),
	),
	array(
		'gate'    => 'timestamp',
		'name'    => 'timestamp-absent-json-discards',
		'config'  => array( 'timestamp_window_ms' => 7200000 ),
		'request' => array( 'timestamp_ms' => null, 'now_ms' => 1764500000000, 'is_json' => true ),
		'expect'  => array( 'verdict' => 'discard' ),
	),
	array(
		'gate'    => 'timestamp',
		'name'    => 'timestamp-absent-form-encoded-proceeds',
		// The no-JS floor cannot run script, so it may omit the timestamp.
		'config'  => array( 'timestamp_window_ms' => 7200000 ),
		'request' => array( 'timestamp_ms' => null, 'now_ms' => 1764500000000, 'is_json' => false ),
		'expect'  => array( 'verdict' => 'allow' ),
	),

	// -----------------------------------------------------------------------
	// Captcha (Turnstile): token ≤ 2048 chars, 300 s validity, single use,
	// action + hostname pinned, fail closed on transport error.
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-disabled-proceeds',
		'config'  => array( 'captcha' => 'disabled' ),
		'request' => array( 'token' => '', 'origin' => 'https://store.example.com' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-valid-proceeds',
		'config'  => array( 'captcha' => 'turnstile', 'captcha_action' => 'nvoos_astro_form' ),
		'request' => array( 'token' => 'good', 'origin' => 'https://store.example.com', 'provider' => array( 'success' => true, 'action' => 'nvoos_astro_form', 'hostname' => 'store.example.com' ) ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-timeout-or-duplicate-is-rejected',
		'config'  => array( 'captcha' => 'turnstile', 'captcha_action' => 'nvoos_astro_form' ),
		'request' => array( 'token' => 'used', 'origin' => 'https://store.example.com', 'provider' => array( 'success' => false, 'error-codes' => array( 'timeout-or-duplicate' ) ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'captcha_failed', 'status' => 403 ),
	),
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-internal-error-fails-closed',
		'config'  => array( 'captcha' => 'turnstile', 'captcha_action' => 'nvoos_astro_form' ),
		'request' => array( 'token' => 'x', 'origin' => 'https://store.example.com', 'provider' => array( 'success' => false, 'error-codes' => array( 'internal-error' ) ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'captcha_failed', 'status' => 403 ),
	),
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-transport-error-fails-closed',
		'config'  => array( 'captcha' => 'turnstile', 'captcha_action' => 'nvoos_astro_form' ),
		'request' => array( 'token' => 'x', 'origin' => 'https://store.example.com', 'provider' => null ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'captcha_failed', 'status' => 403 ),
	),
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-action-mismatch-is-rejected',
		'config'  => array( 'captcha' => 'turnstile', 'captcha_action' => 'nvoos_astro_form' ),
		'request' => array( 'token' => 'x', 'origin' => 'https://store.example.com', 'provider' => array( 'success' => true, 'action' => 'some_other_form', 'hostname' => 'store.example.com' ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'captcha_failed', 'status' => 403 ),
	),
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-hostname-mismatch-is-rejected',
		'config'  => array( 'captcha' => 'turnstile', 'captcha_action' => 'nvoos_astro_form' ),
		'request' => array( 'token' => 'x', 'origin' => 'https://store.example.com', 'provider' => array( 'success' => true, 'action' => 'nvoos_astro_form', 'hostname' => 'evil.example.com' ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'captcha_failed', 'status' => 403 ),
	),
	array(
		'gate'    => 'captcha',
		'name'    => 'captcha-oversized-token-is-rejected-before-the-call',
		// The provider documents a 2048-character ceiling; sending more is a
		// free way to make the provider do work on our behalf.
		'config'  => array( 'captcha' => 'turnstile', 'captcha_action' => 'nvoos_astro_form' ),
		'request' => array( 'token' => str_repeat('a', 2049), 'origin' => 'https://store.example.com', 'provider' => array( 'success' => true ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'captcha_failed', 'status' => 403 ),
	),

	// -----------------------------------------------------------------------
	// Payload caps: 100 fields, 10 000 chars per value, 256 KB body.
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'payload-caps',
		'name'    => 'fields-at-cap-proceeds',
		'config'  => array( 'max_fields' => 100, 'max_field_length' => 10000, 'max_body_bytes' => 262144 ),
		'request' => array( 'field_count' => 100, 'largest_field' => 20, 'body_bytes' => 4096 ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'payload-caps',
		'name'    => 'fields-over-cap-is-400',
		'config'  => array( 'max_fields' => 100, 'max_field_length' => 10000, 'max_body_bytes' => 262144 ),
		'request' => array( 'field_count' => 101, 'largest_field' => 20, 'body_bytes' => 4096 ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'too_many_fields', 'status' => 400 ),
	),
	array(
		'gate'    => 'payload-caps',
		'name'    => 'field-over-length-is-truncated-not-rejected',
		'config'  => array( 'max_fields' => 100, 'max_field_length' => 10000, 'max_body_bytes' => 262144 ),
		'request' => array( 'field_count' => 3, 'largest_field' => 12000, 'body_bytes' => 20000 ),
		'expect'  => array( 'verdict' => 'allow', 'truncated_to' => 10000 ),
	),
	array(
		'gate'    => 'payload-caps',
		'name'    => 'body-at-cap-proceeds',
		'config'  => array( 'max_fields' => 100, 'max_field_length' => 10000, 'max_body_bytes' => 262144 ),
		'request' => array( 'field_count' => 3, 'largest_field' => 20, 'body_bytes' => 262144 ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'payload-caps',
		'name'    => 'body-over-cap-is-413',
		'config'  => array( 'max_fields' => 100, 'max_field_length' => 10000, 'max_body_bytes' => 262144 ),
		'request' => array( 'field_count' => 3, 'largest_field' => 20, 'body_bytes' => 262145 ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'too_large', 'status' => 413 ),
	),

	// -----------------------------------------------------------------------
	// Idempotency (IETF draft-09): fingerprint match replays, mismatch is 422,
	// in-flight is 409, malformed is 400.
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'idempotency',
		'name'    => 'idempotency-first-request-claims-the-key',
		'config'  => array( 'idempotency_ttl' => 600 ),
		'request' => array( 'idempotency_key' => '8e03978e-40d5-43e8-bc93-6894a57f9324', 'fingerprint' => 'aaa', 'prior_state' => null ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'idempotency',
		'name'    => 'idempotency-replay-same-payload-replays-outcome',
		'config'  => array( 'idempotency_ttl' => 600 ),
		'request' => array( 'idempotency_key' => 'k1', 'fingerprint' => 'aaa', 'prior_state' => array( 'state' => 'done', 'fingerprint' => 'aaa' ) ),
		'expect'  => array( 'verdict' => 'allow', 'replayed' => true ),
	),
	array(
		'gate'    => 'idempotency',
		'name'    => 'idempotency-mismatch-is-422',
		'config'  => array( 'idempotency_ttl' => 600 ),
		'request' => array( 'idempotency_key' => 'k1', 'fingerprint' => 'bbb', 'prior_state' => array( 'state' => 'done', 'fingerprint' => 'aaa' ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'idempotency_mismatch', 'status' => 422 ),
	),
	array(
		'gate'    => 'idempotency',
		'name'    => 'idempotency-in-flight-is-409',
		'config'  => array( 'idempotency_ttl' => 600 ),
		'request' => array( 'idempotency_key' => 'k1', 'fingerprint' => 'aaa', 'prior_state' => array( 'state' => 'pending', 'fingerprint' => 'aaa' ) ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'idempotency_in_flight', 'status' => 409 ),
	),
	array(
		'gate'    => 'idempotency',
		'name'    => 'idempotency-malformed-key-is-400',
		'config'  => array( 'idempotency_ttl' => 600 ),
		'request' => array( 'idempotency_key' => 'key with spaces', 'fingerprint' => 'aaa', 'prior_state' => null ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'idempotency_invalid', 'status' => 400 ),
	),
	array(
		'gate'    => 'idempotency',
		'name'    => 'idempotency-expired-window-claims-again',
		'config'  => array( 'idempotency_ttl' => 600 ),
		'request' => array( 'idempotency_key' => 'k1', 'fingerprint' => 'aaa', 'prior_state' => null ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
	array(
		'gate'    => 'idempotency',
		'name'    => 'idempotency-absent-key-proceeds-without-a-claim',
		'config'  => array( 'idempotency_ttl' => 600 ),
		'request' => array( 'idempotency_key' => '', 'fingerprint' => 'aaa', 'prior_state' => null ),
		'expect'  => array( 'verdict' => 'allow' ),
	),

	// -----------------------------------------------------------------------
	// No-JS redirect target (open-redirect guard).
	// -----------------------------------------------------------------------
	array(
		'gate'    => 'redirect',
		'name'    => 'redirect-same-origin-relative-path',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'redirect' => '/thanks/', 'origin' => 'https://store.example.com' ),
		'expect'  => array( 'verdict' => 'redirect', 'target' => 'https://store.example.com/thanks/' ),
	),
	array(
		'gate'    => 'redirect',
		'name'    => 'redirect-off-origin-absolute-is-rejected',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'redirect' => 'https://evil.example.com/x', 'origin' => 'https://store.example.com' ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_redirect', 'status' => 400 ),
	),
	array(
		'gate'    => 'redirect',
		'name'    => 'redirect-protocol-relative-is-rejected',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'redirect' => '//evil.example.com/x', 'origin' => 'https://store.example.com' ),
		'expect'  => array( 'verdict' => 'reject', 'reason' => 'bad_redirect', 'status' => 400 ),
	),
	array(
		'gate'    => 'redirect',
		'name'    => 'redirect-absent-is-not-a-redirect',
		'config'  => array( 'origins' => array( 'https://store.example.com' ) ),
		'request' => array( 'redirect' => '', 'origin' => 'https://store.example.com' ),
		'expect'  => array( 'verdict' => 'allow' ),
	),
);
