// SPDX-License-Identifier: MIT
/**
 * @fileoverview The parity loop's orchestration (Proposal 230 §3.3–§3.4).
 *
 * The measure step is injected, so the loop's narrowing, caps, convergence and
 * no-delta stop are tested deterministically with no browser.
 */

import { describe, expect, it } from 'vitest';

import { passScore, runParityLoop, scoreBandCrops, type BandParityScore, type PassOutcome } from '../lib/parity-loop.ts';

const band = ( name: string, ssim: number ): BandParityScore => ( { name, viewport: 'desktop', ssim, pass: ssim >= 0.85 } );

describe('runParityLoop', () => {
	it('converges in one pass when everything matches', async () => {
		const result = await runParityLoop({
			measure: async (): Promise<PassOutcome> => ({
				contractFailures: 0,
				bands: [band('cover', 0.99), band('wire', 0.97)],
				failing: [],
				score: 0.98,
			}),
		});
		expect(result.converged).toBe(true);
		expect(result.stop).toBe('converged');
		expect(result.passes).toHaveLength(1);
	});

	it('narrows to the failing bands on the next pass', async () => {
		const measured: Array<string[] | undefined> = [];
		const result = await runParityLoop({
			measure: async (bands): Promise<PassOutcome> => {
				measured.push(bands);
				if (bands === undefined) {
					return { contractFailures: 1, bands: [band('cover', 0.95), band('wire', 0.4)], failing: ['wire'], score: 0.5 };
				}
				return { contractFailures: 0, bands: [band('wire', 0.92)], failing: [], score: 0.9 };
			},
		});
		expect(measured[0]).toBeUndefined();
		expect(measured[1]).toEqual(['wire']);
		expect(result.converged).toBe(true);
		expect(result.passes).toHaveLength(2);
	});

	it('stops at the pass cap', async () => {
		const result = await runParityLoop({
			maxPasses: 3,
			measure: async (bands, pass): Promise<PassOutcome> => ({
				contractFailures: 1,
				bands: [band('wire', 0.4 + pass * 0.1)],
				failing: ['wire'],
				score: 0.4 + pass * 0.1,
			}),
		});
		expect(result.stop).toBe('max-passes');
		expect(result.passes).toHaveLength(3);
		expect(result.converged).toBe(false);
	});

	it('stops with no-delta when a pass cannot improve the score', async () => {
		const result = await runParityLoop({
			measure: async (): Promise<PassOutcome> => ({
				contractFailures: 1,
				bands: [band('wire', 0.5)],
				failing: ['wire'],
				score: 0.5,
			}),
		});
		expect(result.stop).toBe('no-delta');
		expect(result.passes).toHaveLength(2);
	});

	it('calls the triage callback after a failing pass (advisory)', async () => {
		let triaged = 0;
		await runParityLoop({
			maxPasses: 2,
			measure: async (): Promise<PassOutcome> => ({
				contractFailures: 1,
				bands: [band('wire', 0.5)],
				failing: ['wire'],
				score: 0.5,
			}),
			onTriage: () => {
				triaged += 1;
			},
		});
		expect(triaged).toBeGreaterThanOrEqual(1);
	});
});

describe('scoreBandCrops', () => {
	it('marks a missing crop as not passing', () => {
		const score = scoreBandCrops('wire', 'desktop', undefined, undefined);
		expect(score.pass).toBe(false);
		expect(score.ssim).toBeUndefined();
	});
});

describe('passScore', () => {
	it('is 0.6·SSIM + 0.4·contract rate', () => {
		// mean SSIM 0.9, contract 1 failure of 2 → 0.6*0.9 + 0.4*0.5 = 0.74
		expect(passScore([band('a', 0.8), band('b', 1.0)], 1, 2)).toBeCloseTo(0.74, 5);
	});

	it('is 1 when everything passes', () => {
		expect(passScore([band('a', 1.0)], 0, 3)).toBe(1);
	});
});
