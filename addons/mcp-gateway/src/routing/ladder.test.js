// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Route ladder parsing and candidate-resolution tests (Proposal 215).
 *
 * Resolution is pure (no network), so these prove: the compact grammar,
 * pattern specificity, the binding/policy constraints, and the health
 * ordering (closed → half_open → open).
 */

import { test } from 'node:test';
import assert from 'node:assert';
import {
	parseRouteLadder,
	resolveLadder,
	buildCandidates,
	capAttempts,
} from './ladder.js';

test( 'parseRouteLadder parses the compact form', () => {
	const errors = [];
	const rules = parseRouteLadder(
		'deep_research:site-a>site-b,get_environment_status:site-a>site-c',
		errors
	);
	assert.strictEqual( errors.length, 0 );
	assert.strictEqual( rules.length, 2 );
	const rule = resolveLadder( rules, 'deep_research' );
	assert.deepStrictEqual( rule.candidates, [ 'site-a', 'site-b' ] );
	assert.strictEqual( rule.allow401, false );
} );

test( 'parseRouteLadder supports the ?401 opt-in marker', () => {
	const rules = parseRouteLadder( 'delete_*:site-a>site-b?401', [] );
	const rule = resolveLadder( rules, 'delete_post' );
	assert.strictEqual( rule.allow401, true );
	assert.deepStrictEqual( rule.candidates, [ 'site-a', 'site-b' ] );
} );

test( 'most-specific pattern wins (mirrors TOOL_QUOTAS)', () => {
	const rules = parseRouteLadder( '*:site-c,delete_*:site-a>site-b', [] );
	assert.strictEqual( resolveLadder( rules, 'delete_post' ).candidates[ 0 ], 'site-a' );
	assert.strictEqual( resolveLadder( rules, 'get_post' ).candidates[ 0 ], 'site-c' );
} );

test( 'malformed entries are reported as errors', () => {
	const errors = [];
	const rules = parseRouteLadder( 'no-colon-here,pattern:,ok:site-a>site-b', errors );
	assert.strictEqual( errors.length, 2 );
	assert.strictEqual( rules.length, 1 );
} );

test( 'unset ladder returns null', () => {
	assert.strictEqual( parseRouteLadder( '', [] ), null );
	assert.strictEqual( parseRouteLadder( '   ', [] ), null );
} );

test( 'buildCandidates returns the primary slug with no rule (unchanged behaviour)', () => {
	const out = buildCandidates( {
		rules: null,
		tool: 'get_post',
		primary: 'site-a',
		boundSites: [ 'site-a' ],
	} );
	assert.deepStrictEqual( out.candidates, [ 'site-a' ] );
} );

test( 'buildCandidates filters to key-bound sites (never widens reach)', () => {
	const rules = parseRouteLadder( 'get_post:site-a>site-b>site-c', [] );
	const out = buildCandidates( {
		rules,
		tool: 'get_post',
		primary: 'site-a',
		boundSites: [ 'site-a', 'site-b' ], // site-c not bound to this key
	} );
	assert.deepStrictEqual( out.candidates, [ 'site-a', 'site-b' ] );
	assert.ok( ! out.candidates.includes( 'site-c' ), 'unbound site must never be tried' );
} );

test( 'buildCandidates filters out policy-denied candidates', () => {
	const rules = parseRouteLadder( 'get_post:site-a>site-b', [] );
	const out = buildCandidates( {
		rules,
		tool: 'get_post',
		primary: 'site-a',
		boundSites: [ 'site-a', 'site-b' ],
		policyAllows: ( slug ) => 'site-b' !== slug,
	} );
	assert.deepStrictEqual( out.candidates, [ 'site-a' ] );
} );

test( 'buildCandidates orders closed → half_open → open', () => {
	const rules = parseRouteLadder( 'get_post:site-a>site-b>site-c', [] );
	const states = { 'site-a': 'open', 'site-b': 'closed', 'site-c': 'half_open' };
	const out = buildCandidates( {
		rules,
		tool: 'get_post',
		primary: 'site-a',
		boundSites: [ 'site-a', 'site-b', 'site-c' ],
		breakerState: ( slug ) => states[ slug ],
	} );
	assert.deepStrictEqual( out.candidates, [ 'site-b', 'site-c', 'site-a' ] );
} );

test( 'buildCandidates keeps the primary slug when the rule forgets it', () => {
	const rules = parseRouteLadder( 'get_post:site-b>site-c', [] );
	const out = buildCandidates( {
		rules,
		tool: 'get_post',
		primary: 'site-a',
		boundSites: [ 'site-a', 'site-b', 'site-c' ],
	} );
	assert.ok( out.candidates.includes( 'site-a' ) );
} );

test( 'capAttempts honours the attempt budget', () => {
	assert.deepStrictEqual( capAttempts( [ 'a', 'b', 'c', 'd' ], 3 ), [ 'a', 'b', 'c' ] );
	assert.deepStrictEqual( capAttempts( [ 'a', 'b' ], 3 ), [ 'a', 'b' ] );
	assert.deepStrictEqual( capAttempts( [ 'a', 'b', 'c' ], 0 ), [ 'a', 'b', 'c' ] );
} );
