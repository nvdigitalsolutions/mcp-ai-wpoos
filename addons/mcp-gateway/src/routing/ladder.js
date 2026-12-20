// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Route ladder configuration and candidate resolution (Proposal 215).
 *
 * Compact env form, mirroring TOOL_QUOTAS so operators already know it:
 *
 *   GATEWAY_ROUTE_LADDER=deep_research:site-a>site-b,get_environment_status:site-a>site-b
 *   GATEWAY_ROUTE_LADDER=delete_*:site-a>site-b?401
 *
 *   `<pattern>:<slug>><slug>[?401]`
 *     pattern   bare upstream tool slug with optional `*` glob
 *               (most-specific pattern wins — same rule as TOOL_QUOTAS)
 *     `>`       ordered candidates, first healthy wins
 *     `?401`    opt-in: allow failover on an upstream 401 (a stale
 *               credential fault on that site) — default OFF (RFC 9110 §15.5.2)
 *
 * Resolution is pure: no fetch, no timers, so it is unit-testable without
 * a network. The caller injects the policy check and the key binding.
 */

import { compileToolPattern, patternSpecificity } from '../quota/config.js';

/**
 * Parse the compact GATEWAY_ROUTE_LADDER form.
 *
 * @param {string}   raw    Raw env value.
 * @param {string[]} errors Shared error collector.
 * @return {Array|null} Sorted rules (most-specific first), or null when unset.
 */
export function parseRouteLadder( raw, errors = [] ) {
	if ( ! raw || ! String( raw ).trim() ) {
		return null;
	}

	const rules = [];
	for ( const entry of String( raw ).split( ',' ) ) {
		const trimmed = entry.trim();
		if ( ! trimmed ) {
			continue;
		}
		const colon = trimmed.indexOf( ':' );
		if ( -1 === colon ) {
			errors.push(
				`GATEWAY_ROUTE_LADDER entry "${ trimmed }" must be <pattern>:<slug>><slug>.`
			);
			continue;
		}
		const pattern = trimmed.slice( 0, colon ).trim();
		let candidateRaw = trimmed.slice( colon + 1 ).trim();
		if ( ! pattern || ! candidateRaw ) {
			errors.push(
				`GATEWAY_ROUTE_LADDER entry "${ trimmed }" must be <pattern>:<slug>><slug>.`
			);
			continue;
		}

		// `?401` opt-in marker (allow failover on a stale-credential 401).
		let allow401 = false;
		const optMarker = '?401';
		if ( candidateRaw.endsWith( optMarker ) ) {
			allow401 = true;
			candidateRaw = candidateRaw.slice( 0, -optMarker.length ).trim();
		}

		const candidates = candidateRaw
			.split( '>' )
			.map( ( slug ) => slug.trim() )
			.filter( Boolean );

		if ( ! candidates.length ) {
			errors.push(
				`GATEWAY_ROUTE_LADDER entry "${ trimmed }" lists no candidate sites.`
			);
			continue;
		}

		rules.push( {
			pattern,
			matcher: compileToolPattern( pattern ),
			candidates,
			allow401,
			specificity: patternSpecificity( pattern ),
		} );
	}

	if ( ! rules.length ) {
		return null;
	}
	rules.sort( ( a, b ) => b.specificity - a.specificity );
	return rules;
}

/**
 * Resolve the ladder rule for a bare (unprefixed) tool name.
 *
 * @param {Array}  rules Parsed rules from parseRouteLadder().
 * @param {string} tool  Bare upstream tool name.
 * @return {object|null} Rule, or null when no rule matches.
 */
export function resolveLadder( rules, tool ) {
	if ( ! rules ) {
		return null;
	}
	for ( const rule of rules ) {
		if ( rule.matcher.test( String( tool ) ) ) {
			return rule;
		}
	}
	return null;
}

/**
 * Build the ordered candidate list for a tools/call.
 *
 * Ordering: `closed` candidates first, `half_open` next, `open` last. An
 * `open` candidate is not skipped outright when every candidate is open —
 * the ladder admits it as an implicit probe (the breaker has a cooldown and
 * a skipped site would otherwise never recover).
 *
 * @param {object}   opts                  Options.
 * @param {Array}    opts.rules            Parsed ladder rules.
 * @param {string}   opts.tool             Bare tool name.
 * @param {string}   opts.primary          The slug originally resolved from the name.
 * @param {string[]} opts.boundSites       Sites the key is bound to.
 * @param {Function} opts.policyAllows     `(slug) => boolean` (policy for this key).
 * @param {Function} [opts.breakerState]   `(slug) => 'closed'|'half_open'|'open'`.
 * @return {{ candidates: string[], allow401: boolean, requested: string }}
 *         Filtered, ordered candidates; `requested` is the rule's pattern (or '').
 */
export function buildCandidates( {
	rules,
	tool,
	primary,
	boundSites,
	policyAllows,
	breakerState,
} ) {
	const rule = resolveLadder( rules, tool );
	const allow401 = Boolean( rule?.allow401 );

	// No rule → current behavior: the single slug resolved from the name.
	if ( ! rule ) {
		return { candidates: primary ? [ primary ] : [], allow401, requested: '' };
	}

	const bound = new Set( boundSites || [] );
	const seen = new Set();
	const candidates = [];

	for ( const slug of rule.candidates ) {
		if ( seen.has( slug ) || ! bound.has( slug ) ) {
			continue;
		}
		if ( policyAllows && ! policyAllows( slug ) ) {
			continue;
		}
		seen.add( slug );
		candidates.push( slug );
	}

	// The primary (name-derived) slug is always a candidate when the key is
	// bound to it, even if the rule forgot it — the rule is additive.
	if ( primary && bound.has( primary ) && ! seen.has( primary ) ) {
		if ( ! policyAllows || policyAllows( primary ) ) {
			candidates.push( primary );
		}
	}

	// Health ordering: closed → half_open → open.
	const rank = ( slug ) => {
		const s = breakerState ? breakerState( slug ) : 'closed';
		return 'closed' === s ? 0 : 'half_open' === s ? 1 : 2;
	};
	const ordered = candidates
		.map( ( slug, i ) => ( { slug, rank: rank( slug ), i } ) )
		.sort( ( a, b ) => a.rank - b.rank || a.i - b.i )
		.map( ( c ) => c.slug );

	return { candidates: ordered, allow401, requested: rule.pattern };
}

/**
 * Trim a candidate list to the attempt budget.
 *
 * @param {string[]} candidates Ordered candidates.
 * @param {number}   maxAttempts Max candidates to try (>= 1).
 * @return {string[]} Candidates to attempt.
 */
export function capAttempts( candidates, maxAttempts ) {
	const max = Number.isFinite( maxAttempts ) && maxAttempts > 0 ? maxAttempts : 3;
	return candidates.slice( 0, max );
}
