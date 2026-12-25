// SPDX-License-Identifier: MIT
/**
 * @fileoverview The parity loop's TRIAGE step (Proposal 230 §3.2) — the
 * deterministic half: rank order, templated next-fix, and the proposal.
 * No model, no browser.
 */
import { describe, expect, it } from 'vitest';

import { buildTriage, nextFix, rankFindings, suggestFix } from '../lib/parity-triage.ts';
import type { ParityFinding } from '../lib/parity-contract.ts';

const finding = (over: Partial<ParityFinding>): ParityFinding => ({
	code: 'parity.delta',
	severity: 'fail',
	target: 'cover band padding',
	viewport: 'desktop',
	property: 'padding-top',
	source: '0px',
	built: '32px',
	delta: 32,
	note: 'cover band padding padding-top: source 0px, built 32px (Δ32px > 1px).',
	...over,
});

describe('rankFindings', () => {
	it('puts fail before warn and the largest delta first', () => {
		const ranked = rankFindings([
			finding({ severity: 'warn', code: 'parity.off-scale', delta: undefined, target: 'wire band padding' }),
			finding({ delta: 2, target: 'topic pill' }),
			finding({ delta: 32, target: 'cover band padding' }),
		]);
		expect(ranked[0].target).toBe('cover band padding');
		expect(ranked[1].target).toBe('topic pill');
		expect(ranked[2].severity).toBe('warn');
		expect(ranked.map((f) => f.rank)).toEqual([1, 2, 3]);
	});

	it('is deterministic on ties (by target then property)', () => {
		const a = finding({ delta: 4, target: 'alpha' });
		const b = finding({ delta: 4, target: 'beta' });
		const r1 = rankFindings([b, a]).map((f) => f.target);
		const r2 = rankFindings([a, b]).map((f) => f.target);
		expect(r1).toEqual(r2);
		expect(r1).toEqual(['alpha', 'beta']);
	});
});

describe('suggestFix', () => {
	it('a delta names the direction and the source value', () => {
		const fix = suggestFix(finding({ delta: 32, source: '0px', built: '32px' }));
		expect(fix).toContain('decrease');
		expect(fix).toContain('0px');
	});

	it('a missing element points at the selector', () => {
		const fix = suggestFix(finding({ code: 'parity.missing', property: '.shop-band', delta: undefined }));
		expect(fix).toContain('absent');
		expect(fix).toContain('.shop-band');
	});

	it('an off-scale warning mentions the 4px step and stays advisory', () => {
		const fix = suggestFix(finding({ code: 'parity.off-scale', severity: 'warn', delta: undefined, property: 'padding-top', built: '43px' }));
		expect(fix).toContain('advisory');
		expect(fix).toContain('4px');
	});
});

describe('nextFix + buildTriage', () => {
	it('returns the #1 ranked fix as the next edit', () => {
		const next = nextFix([finding({ delta: 32 }), finding({ delta: 2, target: 'topic pill' })]);
		expect(next).toContain('cover band padding');
	});

	it('buildTriage returns undefined next when nothing failed', async () => {
		const proposal = await buildTriage([]);
		expect(proposal.findings).toEqual([]);
		expect(proposal.next).toBeUndefined();
	});

	it('buildTriage ranks and offers the next edit', async () => {
		const proposal = await buildTriage([finding({ delta: 32 }), finding({ delta: 2, target: 'topic pill' })]);
		expect(proposal.findings).toHaveLength(2);
		expect(proposal.next).toContain('cover band padding');
	});
});
