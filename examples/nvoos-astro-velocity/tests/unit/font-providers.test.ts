// SPDX-License-Identifier: MIT
/**
 * @fileoverview Font-provider allowlist contract (Proposal 186 W1): the
 * provider/link split, case handling, and stable CSS variable names.
 */
import { describe, expect, it } from 'vitest';
import {
	fontCssVariable,
	isProviderFamily,
	linkFamilies,
	providerFonts,
} from '../../src/lib/font-providers';
import { webfontFamilies } from '../../src/lib/webfonts';

describe('isProviderFamily', () => {
	it('matches allowlisted families case-insensitively', () => {
		expect(isProviderFamily('Inter')).toBe(true);
		expect(isProviderFamily('  playfair display  ')).toBe(true);
		expect(isProviderFamily('IBM Plex Sans')).toBe(true);
	});

	it('rejects unknown faces so the build can never fail on them', () => {
		expect(isProviderFamily('Acme Client Face')).toBe(false);
		expect(isProviderFamily('system-ui')).toBe(false);
	});
});

describe('providerFonts / linkFamilies', () => {
	it('splits the harvested families into provider and link sources', () => {
		const families = ['Inter', 'Acme Client Face', 'Lora'];
		expect(providerFonts(families)).toEqual(['Inter']);
		expect(linkFamilies(families)).toEqual(['Acme Client Face', 'Lora']);
	});

	it('keeps only the provider families when every face is allowlisted', () => {
		const families = webfontFamilies(['Rubik']);
		expect(providerFonts(families)).toEqual(['Rubik']);
		expect(linkFamilies(families)).toEqual([]);
	});

	it('returns nothing to provider-own for the hermetic system stack', () => {
		const families = webfontFamilies(['system-ui, -apple-system, sans-serif']);
		expect(providerFonts(families)).toEqual([]);
		expect(linkFamilies(families)).toEqual([]);
	});

	it('never mutates the input list', () => {
		const families = ['Inter', 'Lora'];
		providerFonts(families);
		linkFamilies(families);
		expect(families).toEqual(['Inter', 'Lora']);
	});
});

describe('fontCssVariable', () => {
	it('builds a stable ident from the family name', () => {
		expect(fontCssVariable('Inter')).toBe('--nv-font-inter');
		expect(fontCssVariable('Playfair Display')).toBe('--nv-font-playfair-display');
		expect(fontCssVariable('IBM Plex Sans')).toBe('--nv-font-ibm-plex-sans');
	});

	it('collapses punctuation and trims separators', () => {
		expect(fontCssVariable('  Source Sans 3  ')).toBe('--nv-font-source-sans-3');
		expect(fontCssVariable('A/B  C')).toBe('--nv-font-a-b-c');
	});

	it('produces a valid custom-property name for every allowlisted family', () => {
		for (const family of ['DM Serif Display', 'Bricolage Grotesque', 'Noto Sans']) {
			expect(fontCssVariable(family)).toMatch(/^--nv-font-[a-z0-9-]+$/);
		}
	});
});
