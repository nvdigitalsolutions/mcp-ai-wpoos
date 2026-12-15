// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Policy rules engine (Phase 2 of Proposal 094).
 *
 * A deliberately small, declarative policy for the fleet gateway. Rules are
 * first-match-wins with a default of allow-all when no policy is configured
 * (back-compat) and deny-default once any rule set exists. The input shape
 * mirrors Rego conventions (`input.tool`, `input.site`, `input.key`,
 * `input.time`, `input.country`) so a future OPA/WASM migration is a
 * mechanical swap behind the same `evaluate(input)` seam.
 *
 * `rule.key` matches any identity the request carries: the raw key (legacy
 * rules keep working — a deny rule must never silently stop matching), its
 * `GATEWAY_KEY_LABELS` label, or the `k_<digest>` fingerprint.
 *
 * Grammar (GATEWAY_POLICY / POLICY_FILE):
 *
 *   {
 *     "rules": [
 *       {
 *         "id": "no-night-deletes",
 *         "effect": "deny" | "require_approval",
 *         "tool":  { "match": "delete_*" },
 *         "site":  [ "site-a" ],
 *         "key":   [ "key-id" ],
 *         "time":  { "window": { "tz": "Europe/London",
 *                                "days": [1,2,3,4,5],
 *                                "start": "09:00", "end": "17:00" } },
 *         "geo":    { "country": [ "GB", "US" ] },
 *         "claims": { "https://nvoos.example/tenant_id": [ "acme" ],
 *                     "https://nvoos.example/roles": [ "admin" ] },
 *         "scopes": [ "site:demo" ]
 *       }
 *     ]
 *   }
 *
 * All conditions in a rule must match (AND); omitted conditions are
 * unconditional. `days` is ISO weekday (1=Mon … 7=Sun); windows may cross
 * midnight (start > end wraps). `claims` requires every named claim to
 * match at least one listed value; a missing claim never matches. `scopes`
 * requires every listed scope to be present.
 */

import { compileToolPattern } from '../quota/config.js';
import { keyIdentifiers } from '../utils/key-labels.js';

/** Effects a rule can produce. */
export const EFFECTS = new Set( [ 'deny', 'require_approval' ] );

/** ISO weekday names indexed 1..7 (1=Monday). */
const WEEKDAYS = [ '', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];

/**
 * Parse a "HH:MM" token to a minute-of-day integer (0–1439).
 *
 * @param {string} token Time token.
 * @return {number|null} Minutes, or null when malformed.
 */
export function parseTimeToken( token ) {
	const match = /^([01]?\d|2[0-3]):([0-5]\d)$/.exec( String( token || '' ).trim() );
	if ( ! match ) {
		return null;
	}
	return Number( match[ 1 ] ) * 60 + Number( match[ 2 ] );
}

/**
 * Validate one rule object; returns a list of problems (empty = valid).
 *
 * @param {object} rule Raw rule.
 * @return {string[]} Problems.
 */
export function validateRule( rule ) {
	const problems = [];
	if ( ! rule || 'object' !== typeof rule ) {
		return [ 'each policy rule must be an object' ];
	}
	if ( 'string' !== typeof rule.id || ! rule.id ) {
		problems.push( 'rule "id" is required' );
	}
	if ( ! EFFECTS.has( rule.effect ) ) {
		problems.push( `rule "${ rule.id || '?' }" effect must be one of: deny, require_approval` );
	}
	if ( undefined !== rule.tool && ( 'object' !== typeof rule.tool || 'string' !== typeof rule.tool.match || ! rule.tool.match ) ) {
		problems.push( `rule "${ rule.id || '?' }" tool.match must be a glob string` );
	}
	for ( const key of [ 'site', 'key' ] ) {
		if ( undefined !== rule[ key ] && ( ! Array.isArray( rule[ key ] ) || rule[ key ].some( ( v ) => 'string' !== typeof v ) ) ) {
			problems.push( `rule "${ rule.id || '?' }" ${ key } must be an array of strings` );
		}
	}
	if ( undefined !== rule.time ) {
		const w = rule.time?.window;
		if ( ! w || 'string' !== typeof w.tz || ! w.tz ) {
			problems.push( `rule "${ rule.id || '?' }" time.window.tz is required` );
		}
		if ( null === parseTimeToken( w?.start ) || null === parseTimeToken( w?.end ) ) {
			problems.push( `rule "${ rule.id || '?' }" time.window start/end must be "HH:MM"` );
		}
		if ( ! Array.isArray( w?.days ) || w.days.length === 0 || w.days.some( ( d ) => ! Number.isInteger( d ) || d < 1 || d > 7 ) ) {
			problems.push( `rule "${ rule.id || '?' }" time.window.days must be ISO weekdays 1–7` );
		}
	}
	if ( undefined !== rule.geo && ( ! Array.isArray( rule.geo?.country ) || rule.geo.country.some( ( c ) => 'string' !== typeof c || ! /^[A-Z]{2}$/.test( c ) ) ) ) {
		problems.push( `rule "${ rule.id || '?' }" geo.country must be ISO 3166-1 alpha-2 codes` );
	}
	if ( undefined !== rule.claims ) {
		if ( ! rule.claims || 'object' !== typeof rule.claims || Array.isArray( rule.claims ) ) {
			problems.push( `rule "${ rule.id || '?' }" claims must be an object of claim name to string array` );
		} else {
			for ( const [ name, values ] of Object.entries( rule.claims ) ) {
				if ( ! name || ! Array.isArray( values ) || 0 === values.length || values.some( ( v ) => 'string' !== typeof v ) ) {
					problems.push( `rule "${ rule.id || '?' }" claim "${ name || '?' }" must be a non-empty array of strings` );
				}
			}
		}
	}
	if ( undefined !== rule.scopes && ( ! Array.isArray( rule.scopes ) || 0 === rule.scopes.length || rule.scopes.some( ( s ) => 'string' !== typeof s || ! s ) ) ) {
		problems.push( `rule "${ rule.id || '?' }" scopes must be a non-empty array of strings` );
	}
	return problems;
}

/**
 * Parse and compile a policy document. Returns null when unset; collects
 * every problem into the shared errors array (fail-closed at boot).
 *
 * @param {string}   raw    Policy JSON (string) or null/''.
 * @param {string[]} errors Shared error collector.
 * @return {object|null} `{ rules }` — compiled rules in order.
 */
export function parsePolicy( raw, errors = [] ) {
	if ( ! raw || ! String( raw ).trim() ) {
		return null;
	}
	let doc;
	try {
		doc = JSON.parse( String( raw ) );
	} catch ( err ) {
		errors.push( `Policy JSON is invalid: ${ err.message }` );
		return null;
	}
	if ( ! doc || 'object' !== typeof doc || ! Array.isArray( doc.rules ) ) {
		errors.push( 'Policy document must be an object with a "rules" array.' );
		return null;
	}

	const rules = [];
	for ( const rawRule of doc.rules ) {
		const problems = validateRule( rawRule );
		if ( problems.length ) {
			errors.push( ...problems );
			continue;
		}
		const rule = {
			id: rawRule.id,
			effect: rawRule.effect,
			tool: rawRule.tool ? compileToolPattern( rawRule.tool.match ) : null,
			site: rawRule.site ? new Set( rawRule.site ) : null,
			key: rawRule.key ? new Set( rawRule.key ) : null,
			time: rawRule.time
				? {
						tz: rawRule.time.window.tz,
						days: new Set( rawRule.time.window.days ),
						start: parseTimeToken( rawRule.time.window.start ),
						end: parseTimeToken( rawRule.time.window.end ),
				  }
				: null,
			geo: rawRule.geo ? new Set( rawRule.geo.country ) : null,
			claims: rawRule.claims
				? new Map( Object.entries( rawRule.claims ).map( ( [ name, values ] ) => [ name, new Set( values ) ] ) )
				: null,
			scopes: rawRule.scopes ? new Set( rawRule.scopes ) : null,
		};
		rules.push( rule );
	}
	if ( ! rules.length ) {
		return null;
	}
	return { rules };
}

/**
 * Resolve the local time for a zone into `{ weekday, minuteOfDay }` via
 * Intl (stdlib — no tz database dependency).
 *
 * @param {Date}   date Moment to resolve.
 * @param {string} tz   IANA timezone.
 * @return {{weekday: number, minuteOfDay: number}} ISO weekday (1–7) and
 *         minutes since midnight in the zone.
 */
export function localTime( date, tz ) {
	const parts = new Intl.DateTimeFormat( 'en-CA', {
		timeZone: tz,
		weekday: 'short',
		hour: '2-digit',
		minute: '2-digit',
		hour12: false,
	} ).formatToParts( date );

	const values = {};
	for ( const part of parts ) {
		if ( 'weekday' === part.type ) {
			values.weekday = WEEKDAYS.indexOf( part.value );
		} else if ( 'hour' === part.type ) {
			values.hour = Number( part.value );
		} else if ( 'minute' === part.type ) {
			values.minute = Number( part.value );
		}
	}
	return {
		weekday: values.weekday,
		minuteOfDay: values.hour * 60 + values.minute,
	};
}

/**
 * Test whether a minute-of-day falls inside a possibly-midnight-crossing
 * window.
 *
 * @param {number} minute Minute of day.
 * @param {number} start  Window start.
 * @param {number} end    Window end.
 * @return {boolean} Inside.
 */
export function inWindow( minute, start, end ) {
	if ( start <= end ) {
		return minute >= start && minute <= end;
	}
	return minute >= start || minute <= end;
}

/**
 * Whether every required claim matches at least one allowed value.
 *
 * A claim may be a scalar or an array in the token. A missing claim, or a
 * non-scalar value, never matches: claim conditions fail closed.
 *
 * @param {Map<string, Set<string>>} required Claim name to allowed values.
 * @param {object}                   actual   Token claims.
 * @return {boolean} All claims matched.
 */
function claimsMatch( required, actual ) {
	if ( ! actual || 'object' !== typeof actual ) {
		return false;
	}
	for ( const [ name, allowed ] of required ) {
		if ( ! Object.prototype.hasOwnProperty.call( actual, name ) ) {
			return false;
		}
		const value = actual[ name ];
		const values = Array.isArray( value ) ? value : [ value ];
		const matched = values.some( ( candidate ) => {
			const type = typeof candidate;
			return ( 'string' === type || 'number' === type || 'boolean' === type ) && allowed.has( String( candidate ) );
		} );
		if ( ! matched ) {
			return false;
		}
	}
	return true;
}

/**
 * Whether every required scope is present.
 *
 * @param {Set<string>} required Scopes the rule requires.
 * @param {string[]}    actual   Scopes granted to the token.
 * @return {boolean} All scopes present.
 */
function scopesMatch( required, actual ) {
	const have = new Set( ( Array.isArray( actual ) ? actual : [] ).filter( ( scope ) => 'string' === typeof scope ) );
	for ( const scope of required ) {
		if ( ! have.has( scope ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Evaluate a compiled policy against an input. First match wins; no match
 * yields `allow`.
 *
 * @param {object} policy Compiled policy from parsePolicy().
 * @param {object} input  `{ tool, site, key, keyId, keyLabel, time: Date,
 *                        country, claims, scopes }`.
 * @return {{effect: string, ruleId: string|null}} Decision.
 */
export function evaluatePolicy( policy, input ) {
	if ( ! policy?.rules?.length ) {
		return { effect: 'allow', ruleId: null };
	}
	for ( const rule of policy.rules ) {
		if ( rule.tool && ! rule.tool.test( String( input.tool ) ) ) {
			continue;
		}
		if ( rule.site && ! rule.site.has( String( input.site ) ) ) {
			continue;
		}
		if ( rule.key ) {
			const identifiers = keyIdentifiers( input );
			if ( ! identifiers.some( ( identifier ) => rule.key.has( identifier ) ) ) {
				continue;
			}
		}
		if ( rule.time ) {
			let local;
			try {
				local = localTime( input.time instanceof Date ? input.time : new Date( input.time ), rule.time.tz );
			} catch {
				continue; // Invalid tz never matches.
			}
			if ( ! rule.time.days.has( local.weekday ) || ! inWindow( local.minuteOfDay, rule.time.start, rule.time.end ) ) {
				continue;
			}
		}
		if ( rule.geo && ( ! input.country || ! rule.geo.has( String( input.country ).toUpperCase() ) ) ) {
			continue;
		}
		if ( rule.claims && ! claimsMatch( rule.claims, input.claims ) ) {
			continue;
		}
		if ( rule.scopes && ! scopesMatch( rule.scopes, input.scopes ) ) {
			continue;
		}
		return { effect: rule.effect, ruleId: rule.id };
	}
	return { effect: 'allow', ruleId: null };
}
