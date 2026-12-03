// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview In-process circuit breaker for the render backend (Proposal 178, Phase 2).
 *
 * Only transport/connection failures count. A page that returns a 404 is a
 * successful render and must never open the breaker.
 */

const state = {
	failures: 0,
	openUntil: 0,
};

/**
 * Read a positive integer environment value.
 *
 * @param {Object} env     Environment.
 * @param {string} name    Variable name.
 * @param {number} fallback Fallback.
 * @return {number} Value.
 */
function positiveInt(env, name, fallback) {
	const value = Number(env && env[name]);
	return Number.isFinite(value) && value > 0 ? value : fallback;
}

/**
 * Breaker accessor.
 *
 * @param {Object} [env] Environment (injectable for tests).
 * @return {Object} Breaker operations.
 */
export function getBreaker(env = process.env) {
	const threshold = positiveInt(env, 'RENDER_BREAKER_THRESHOLD', 3);
	const cooldown = positiveInt(env, 'RENDER_BREAKER_COOLDOWN_MS', 60000);

	return {
		/**
		 * Whether the breaker is currently open.
		 *
		 * @return {boolean} Open state.
		 */
		isOpen() {
			return Date.now() < state.openUntil;
		},

		/**
		 * Record a transport failure.
		 *
		 * @return {void}
		 */
		fail() {
			state.failures += 1;
			if (state.failures >= threshold) {
				state.openUntil = Date.now() + cooldown;
				state.failures = 0;
			}
		},

		/**
		 * Record a successful connection.
		 *
		 * @return {void}
		 */
		success() {
			state.failures = 0;
		},

		/**
		 * Reset the breaker (tests and manual recovery).
		 *
		 * @return {void}
		 */
		reset() {
			state.failures = 0;
			state.openUntil = 0;
		},

		/**
		 * Snapshot for the health endpoint.
		 *
		 * @return {Object} Breaker state.
		 */
		status() {
			return {
				failures: state.failures,
				open_until: state.openUntil,
				open: Date.now() < state.openUntil,
				threshold,
				cooldown_ms: cooldown,
			};
		},
	};
}
