// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Eligible-error classification for the route ladder (Proposal 215).
 *
 * Failover is allowed ONLY when the request is safe to re-dispatch to a
 * different candidate. That is the load-bearing rule of the design:
 *
 *   - RFC 9110 §9.2.2 (idempotency): "A client SHOULD NOT automatically
 *     retry a request with a non-idempotent method." MCP `tools/call` is
 *     non-idempotent in general, so a failure AFTER the upstream started
 *     executing must NEVER be replayed elsewhere.
 *   - RFC 9110 §15.5.2 (401) is a credential fault — not transient.
 *   - RFC 9110 §15.5.4 (403) is a refusal — retrying is a security anti-pattern.
 *   - RFC 9110 §15.5.9 (408), §15.6.3–§15.6.5 (502–504) are transient.
 *   - RFC 9110 §10.2.3 (Retry-After) bounds any retry.
 *
 * These are the named constants so the matrix can be read in one place.
 */

/** Transport/transient statuses that are safe to fail over from. */
export const TRANSIENT_STATUSES = new Set( [ 408, 502, 503, 504 ] );

/**
 * Statuses that are always terminal for the call — a caller/policy fault
 * or an answer that a second site would give the same way.
 *
 * 400 bad request, 401 unauthorized (opt-in only), 403 forbidden,
 * 404 not found, 405 method not allowed, 409 conflict, 413 too large,
 * 415 unsupported media, 422 unprocessable, 429 rate-limited (handled
 * separately: it IS eligible when no body began, because a 429 is a
 * transient capacity signal, not a caller fault).
 */
export const TERMINAL_STATUSES = new Set( [ 400, 401, 403, 404, 405, 409, 413, 415, 422 ] );

/**
 * JSON-RPC policy effects. A deny/approval is final for the call — a
 * ladder must never try another site to escape our own policy.
 */
export const TERMINAL_RPC_CODES = new Set( [ -32001, -32002, -32600, -32601, -32602 ] );

/**
 * True when an upstream outcome is eligible for failover.
 *
 * Rules, in order:
 *   1. A transport failure (status 0) is eligible — nothing was received,
 *      so nothing could have executed.
 *   2. A JSON-RPC policy deny/approval or a malformed-request code is
 *      terminal regardless of HTTP status.
 *   3. If the upstream already returned a successful result (`started`), the
 *      call may have executed: terminal (RFC 9110 §9.2.2) — UNLESS the tool is
 *      on the operator's `GATEWAY_RETRY_SAFE_TOOLS` allowlist (`safe: true`),
 *      where a replayed read is known idempotent and failover is allowed.
 *   4. 429 / 408 / 502 / 503 / 504 → eligible.
 *   5. 401 → eligible only when the rule opted in (`allow401`); a 401 is a
 *      stale-credential fault, not a transient one.
 *   6. Everything else → terminal.
 *
 * @param {object} outcome `{ ok, status, started, error, rpcCode }`.
 * @param {object} [rule]  Ladder rule (`{ allow401?: boolean, safe?: boolean }`).
 * @return {boolean} Whether the ladder may try the next candidate.
 */
export function isEligible( outcome, rule = {} ) {
	if ( outcome.ok ) {
		return false;
	}

	// Policy effects are terminal even if the HTTP status looked transient.
	if ( outcome.rpcCode && TERMINAL_RPC_CODES.has( outcome.rpcCode ) ) {
		return false;
	}

	// A result was already surfaced: the upstream executed something. Replaying
	// a non-idempotent tools/call elsewhere would double-execute it — unless the
	// tool is on the operator's retry-safe allowlist (a replayed read is safe).
	if ( outcome.started && ! ( rule && rule.safe ) ) {
		return false;
	}

	// A retry-safe tool may fail over on any non-policy failure (a replay of an
	// idempotent read is safe). Policy effects were already excluded above.
	if ( rule && rule.safe ) {
		return true;
	}

	const status = Number( outcome.status ) || 0;

	// Transport failure — nothing was received.
	if ( 0 === status ) {
		return true;
	}

	if ( 429 === status || TRANSIENT_STATUSES.has( status ) ) {
		return true;
	}

	// 401 is opt-in: a stale operator token is a credential fault on that site.
	if ( 401 === status ) {
		return Boolean( rule && rule.allow401 );
	}

	return false;
}

/**
 * True when a JSON-RPC error envelope is a gateway policy effect.
 *
 * @param {object} envelope JSON-RPC error envelope (or null).
 * @return {boolean} Whether the envelope is a policy deny/approval.
 */
export function isPolicyError( envelope ) {
	const code = envelope?.error?.code;
	return 'number' === typeof code && TERMINAL_RPC_CODES.has( code );
}
