// SPDX-License-Identifier: MIT
/**
 * @fileoverview The parity loop's EDITOR step (Proposal 230 §3.2) — the
 * advisory CSS-edit proposer. Deterministic by default, a model only adds a
 * rationale, and nothing here can ever fail a run.
 */
import { describe, expect, it, vi } from 'vitest';

import { buildEditorProposal, formatEdit, proposeEdits, refineWithModel } from '../lib/parity-editor.ts';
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

const jsonResponse = (content: string, status = 200): Response =>
	new Response(JSON.stringify({ choices: [{ message: { content } }] }), {
		status,
		headers: { 'content-type': 'application/json' },
	});

describe('proposeEdits', () => {
	it('derives the edit from the finding: selector, property, current → source', () => {
		const edits = proposeEdits([finding({ delta: 32, source: '0px', built: '32px' })]);
		expect(edits).toHaveLength(1);
		expect(edits[0]).toMatchObject({
			rank: 1,
			selector: 'cover band padding',
			property: 'padding-top',
			current: '32px',
			suggested: '0px',
			kind: 'css',
			advisory: true,
		});
	});

	it('is deterministic and rank-ordered (biggest fail first)', () => {
		const edits = proposeEdits([
			finding({ delta: 2, target: 'topic pill', property: 'border-radius', source: '12px', built: '10px' }),
			finding({ delta: 32, target: 'cover band padding' }),
			finding({ severity: 'warn', code: 'parity.off-scale', delta: undefined, target: 'wire band padding', built: '43px', source: undefined }),
		]);
		expect(edits.map((e) => e.selector)).toEqual(['cover band padding', 'topic pill', 'wire band padding']);
		expect(edits.map((e) => e.rank)).toEqual([1, 2, 3]);
	});

	it('an off-scale warning never invents a value (suggested stays the measured value)', () => {
		const edits = proposeEdits([
			finding({ severity: 'warn', code: 'parity.off-scale', delta: undefined, built: '43px', source: undefined, property: 'padding-top' }),
		]);
		expect(edits[0].current).toBe('43px');
		expect(edits[0].suggested).toBe('43px');
	});

	it('a missing element is a markup edit naming the selector, not a CSS declaration', () => {
		const edits = proposeEdits([
			finding({ code: 'parity.missing', target: 'newsletter band', property: '.newsletter-band', delta: undefined, source: undefined, built: undefined }),
		]);
		expect(edits[0].kind).toBe('markup');
		expect(edits[0].selector).toBe('.newsletter-band');
		expect(formatEdit(edits[0])).toContain('render');
	});

	it('every edit is advisory and nothing is auto-applied', () => {
		const edits = proposeEdits([finding({}), finding({ code: 'parity.missing', property: '.x', target: 'x', delta: undefined })]);
		expect(edits.every((e) => e.advisory === true)).toBe(true);
	});
});

describe('formatEdit', () => {
	it('renders a CSS edit as "[rank] `selector` { property: current → suggested }"', () => {
		const [edit] = proposeEdits([finding({ delta: 32, source: '0px', built: '32px' })]);
		const line = formatEdit(edit);
		expect(line).toContain('[1]');
		expect(line).toContain('`cover band padding`');
		expect(line).toContain('padding-top: 32px → 0px');
	});

	it('renders a single value when current equals suggested', () => {
		const [edit] = proposeEdits([
			finding({ severity: 'warn', code: 'parity.off-scale', delta: undefined, built: '43px', source: undefined }),
		]);
		expect(formatEdit(edit)).toContain('padding-top: 43px');
	});
});

describe('refineWithModel', () => {
	it('returns the rationale string from a JSON reply', async () => {
		const original = globalThis.fetch;
		globalThis.fetch = vi.fn(async () => jsonResponse('{"rationale":"The cover band padding is the biggest drift."}')) as unknown as typeof fetch;
		try {
			const [edit] = proposeEdits([finding({ delta: 32 })]);
			const rationale = await refineWithModel([edit], { base: 'http://127.0.0.1:11434', model: 'llama3' });
			expect(rationale).toBe('The cover band padding is the biggest drift.');
		} finally {
			globalThis.fetch = original;
		}
	});

	it('accepts a fenced JSON reply', async () => {
		const original = globalThis.fetch;
		globalThis.fetch = vi.fn(async () => jsonResponse('```json\n{"rationale":"fenced ok"}\n```')) as unknown as typeof fetch;
		try {
			const [edit] = proposeEdits([finding({ delta: 32 })]);
			expect(await refineWithModel([edit], { base: 'http://x', model: 'm' })).toBe('fenced ok');
		} finally {
			globalThis.fetch = original;
		}
	});

	it('returns undefined on a network error (never throws)', async () => {
		const original = globalThis.fetch;
		globalThis.fetch = vi.fn(async () => {
			throw new Error('ECONNREFUSED');
		}) as unknown as typeof fetch;
		try {
			const [edit] = proposeEdits([finding({ delta: 32 })]);
			expect(await refineWithModel([edit], { base: 'http://127.0.0.1:11434', model: 'llama3' })).toBeUndefined();
		} finally {
			globalThis.fetch = original;
		}
	});

	it('returns undefined on a malformed or non-string rationale', async () => {
		const original = globalThis.fetch;
		globalThis.fetch = vi.fn(async () => jsonResponse('not json at all')) as unknown as typeof fetch;
		try {
			const [edit] = proposeEdits([finding({ delta: 32 })]);
			expect(await refineWithModel([edit], { base: 'http://x', model: 'm' })).toBeUndefined();
		} finally {
			globalThis.fetch = original;
		}
	});

	it('returns undefined on a non-2xx response', async () => {
		const original = globalThis.fetch;
		globalThis.fetch = vi.fn(async () => new Response('boom', { status: 500 })) as unknown as typeof fetch;
		try {
			const [edit] = proposeEdits([finding({ delta: 32 })]);
			expect(await refineWithModel([edit], { base: 'http://x', model: 'm' })).toBeUndefined();
		} finally {
			globalThis.fetch = original;
		}
	});

	it('returns undefined with no edits (no model call)', async () => {
		expect(await refineWithModel([], { base: 'http://x', model: 'm' })).toBeUndefined();
	});
});

describe('buildEditorProposal', () => {
	it('returns no next edit when nothing failed', async () => {
		const proposal = await buildEditorProposal([]);
		expect(proposal.findings).toEqual([]);
		expect(proposal.edits).toEqual([]);
		expect(proposal.next).toBeUndefined();
	});

	it('offers the #1 edit as next without a model', async () => {
		const proposal = await buildEditorProposal([
			finding({ delta: 32 }),
			finding({ delta: 2, target: 'topic pill', property: 'border-radius', source: '12px', built: '10px' }),
		]);
		expect(proposal.edits).toHaveLength(2);
		expect(proposal.next).toContain('cover band padding');
		expect(proposal.rationale).toBeUndefined();
	});

	it('a dead model is a silent skip — the deterministic edits still come back', async () => {
		const original = globalThis.fetch;
		globalThis.fetch = vi.fn(async () => {
			throw new Error('offline');
		}) as unknown as typeof fetch;
		try {
			const proposal = await buildEditorProposal([finding({ delta: 32 })], { base: 'http://127.0.0.1:1', model: 'm' });
			expect(proposal.edits).toHaveLength(1);
			expect(proposal.next).toContain('cover band padding');
			expect(proposal.rationale).toBeUndefined();
		} finally {
			globalThis.fetch = original;
		}
	});
});
