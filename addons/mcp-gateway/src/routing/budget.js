// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Request deadline helper for the route ladder (Proposal 215).
 *
 * The ladder must never multiply the upstream budget by its chain length.
 * One deadline is created at request entry and every attempt is bounded by
 * `remaining()`; this mirrors Go `context.Context` deadlines and Node's
 * `AbortSignal.timeout`. RFC 9110 §10.2.3 (`Retry-After`) is checked
 * against the same deadline: never sleep past the client's expectation.
 */

/**
 * Create a deadline anchored at `Date.now()`.
 *
 * @param {number} ms Total budget in milliseconds (must be > 0).
 * @param {Function} [now] Injectable clock for deterministic tests.
 * @return {{remaining: Function, expired: Function, total: number}}
 */
export function createDeadline( ms, now = Date.now ) {
	const total = Number.isFinite( ms ) && ms > 0 ? ms : 20000;
	const expiresAt = now() + total;
	return {
		total,
		/** @return {number} Milliseconds left, never negative. */
		remaining() {
			return Math.max( 0, expiresAt - now() );
		},
		/** @return {boolean} True once the deadline has passed. */
		expired() {
			return now() >= expiresAt;
		},
	};
}

/**
 * True when a `Retry-After` delay can be honoured inside the remaining
 * budget. Used to decide whether to wait (never past the deadline) or to
 * stop the ladder and surface the error with `retry_after_seconds`.
 *
 * @param {number} retryAfterSeconds `Retry-After` seconds from an upstream.
 * @param {object} deadline          Deadline from createDeadline().
 * @return {boolean} Whether waiting is affordable.
 */
export function canHonourRetryAfter( retryAfterSeconds, deadline ) {
	if ( ! retryAfterSeconds || ! deadline ) {
		return false;
	}
	return retryAfterSeconds * 1000 < deadline.remaining();
}
