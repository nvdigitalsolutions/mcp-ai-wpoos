// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Circuit breaker for the route ladder (Proposal 215).
 *
 * State machine (resilience4j/Hystrix shape):
 *
 *   CLOSED --(eligible failures >= threshold)--> OPEN
 *   OPEN   --(now >= openedAt + cooldown)------> HALF_OPEN
 *   HALF_OPEN --(probe ok)---------------------> CLOSED
 *   HALF_OPEN --(probe fails)------------------> OPEN
 *
 * Only ELIGIBLE failures count: a 403 (policy refusal) or a 401 (stale
 * credential) must never open a breaker. State is in-memory and
 * per-process — the gateway is stateless and resets on restart.
 */

/** Breaker states. */
export const BREAKER_STATES = Object.freeze( {
	CLOSED: 'closed',
	OPEN: 'open',
	HALF_OPEN: 'half_open',
} );

/** Defaults — override with GATEWAY_BREAKER_THRESHOLD / GATEWAY_BREAKER_COOLDOWN_MS. */
export const DEFAULT_THRESHOLD = 5;
export const DEFAULT_COOLDOWN_MS = 30000;

/**
 * Create a breaker store.
 *
 * @param {object}   [opts]               Options.
 * @param {number}   [opts.threshold]     Consecutive eligible failures to open.
 * @param {number}   [opts.cooldownMs]    Open → half-open cooldown.
 * @param {Function} [opts.now]           Injectable clock (ms) for tests.
 * @return {object} Store: state(slug), isOpen(slug), record(slug, ok, eligible),
 *                  snapshot(), reset().
 */
export function createBreakerStore( opts = {} ) {
	const threshold = Number.isFinite( opts.threshold ) && opts.threshold > 0
		? opts.threshold
		: DEFAULT_THRESHOLD;
	const cooldownMs = Number.isFinite( opts.cooldownMs ) && opts.cooldownMs >= 0
		? opts.cooldownMs
		: DEFAULT_COOLDOWN_MS;
	const now = opts.now || Date.now;

	/** @type {Map<string, {state: string, failures: number, openedAt: number, lastProbeAt: number}>} */
	const entries = new Map();

	/**
	 * Lazily create the entry for a slug.
	 *
	 * @param {string} slug Site slug.
	 * @return {object} Entry.
	 */
	const entryFor = ( slug ) => {
		let entry = entries.get( slug );
		if ( ! entry ) {
			entry = { state: BREAKER_STATES.CLOSED, failures: 0, openedAt: 0, lastProbeAt: 0 };
			entries.set( slug, entry );
		}
		return entry;
	};

	/**
	 * Current effective state (applies the cooldown transition).
	 *
	 * @param {string} slug Site slug.
	 * @return {string} `closed` | `open` | `half_open`.
	 */
	const state = ( slug ) => {
		const entry = entryFor( slug );
		if ( BREAKER_STATES.OPEN === entry.state && now() >= entry.openedAt + cooldownMs ) {
			entry.state = BREAKER_STATES.HALF_OPEN;
		}
		return entry.state;
	};

	/**
	 * Whether the site should be skipped by the ladder.
	 *
	 * @param {string} slug Site slug.
	 * @return {boolean} True when the breaker is open (cooldown not elapsed).
	 */
	const isOpen = ( slug ) => BREAKER_STATES.OPEN === state( slug );

	/**
	 * Record an outcome for a site.
	 *
	 * @param {string}  slug      Site slug.
	 * @param {boolean} ok        Whether the upstream call succeeded.
	 * @param {boolean} [eligible] Whether the failure is eligible for failover.
	 *                             Only eligible failures count toward the threshold.
	 * @return {void}
	 */
	const record = ( slug, ok, eligible = true ) => {
		const entry = entryFor( slug );
		// Resolve the effective state first so a half-open window is honoured
		// before the outcome is classified.
		const effective = state( slug );
		if ( ok ) {
			entry.state = BREAKER_STATES.CLOSED;
			entry.failures = 0;
			entry.openedAt = 0;
			entry.lastProbeAt = now();
			return;
		}
		if ( ! eligible ) {
			// A terminal (policy/caller) failure never opens the breaker.
			return;
		}
		entry.lastProbeAt = now();
		if ( BREAKER_STATES.HALF_OPEN === effective ) {
			entry.state = BREAKER_STATES.OPEN;
			entry.openedAt = now();
			entry.failures = 0;
			return;
		}
		entry.failures += 1;
		if ( entry.failures >= threshold ) {
			entry.state = BREAKER_STATES.OPEN;
			entry.openedAt = now();
			entry.failures = 0;
		}
	};

	/**
	 * Read-only snapshot for /health and /admin.
	 *
	 * @return {object} Map of slug → breaker view.
	 */
	const snapshot = () => {
		const out = {};
		for ( const [ slug ] of entries ) {
			const entry = entryFor( slug );
			const effective = state( slug );
			out[ slug ] = {
				state: effective,
				failures: entry.failures,
				openedAt: entry.openedAt ? new Date( entry.openedAt ).toISOString() : null,
				cooldownMs,
				threshold,
			};
		}
		return out;
	};

	/** @return {void} Clear all state (used by tests). */
	const reset = () => {
		entries.clear();
	};

	return { state, isOpen, record, snapshot, reset };
}
