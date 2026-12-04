// SPDX-License-Identifier: MIT
/**
 * @fileoverview The SmartImage responsive-layout selector (Proposal 186 W2).
 * The default must stay the legacy width ladder; `layout` is opt-in so the
 * band geometry pixel gates do not move.
 */

import { describe, expect, it } from 'vitest';

import {
	DEFAULT_WIDTHS,
	imageLoadingProps,
	imageSizeProps,
} from '../templates/blog/src/lib/image-layout.ts';

describe('imageSizeProps', () => {
	it('defaults to the legacy three-step width ladder', () => {
		expect(imageSizeProps()).toEqual({ widths: [480, 768, 1200] });
		expect(DEFAULT_WIDTHS).toEqual([480, 768, 1200]);
	});

	it('copies the ladder so a caller cannot mutate the shared constant', () => {
		const props = imageSizeProps();
		if ('widths' in props) {
			props.widths.push(1920);
		}
		expect(DEFAULT_WIDTHS).toEqual([480, 768, 1200]);
		expect(imageSizeProps()).toEqual({ widths: [480, 768, 1200] });
	});

	it('honours a caller-supplied ladder', () => {
		expect(imageSizeProps({ widths: [320, 640] })).toEqual({ widths: [320, 640] });
	});

	it('lets an explicit layout win and drops the ladder', () => {
		expect(imageSizeProps({ layout: 'constrained' })).toEqual({ layout: 'constrained' });
		expect(imageSizeProps({ layout: 'full-width', widths: [320] })).toEqual({
			layout: 'full-width',
		});
	});
});

describe('imageLoadingProps', () => {
	it('stays lazy by default (the responsive-image contract)', () => {
		expect(imageLoadingProps()).toEqual({ loading: 'lazy', fetchpriority: 'auto' });
	});

	it('marks eager media urgent', () => {
		expect(imageLoadingProps(true)).toEqual({ loading: 'eager', fetchpriority: 'high' });
	});

	it('marks priority media urgent without eager', () => {
		expect(imageLoadingProps(false, true)).toEqual({ loading: 'eager', fetchpriority: 'high' });
	});

	it('does not downgrade an eager image when priority is false', () => {
		expect(imageLoadingProps(true, false)).toEqual({ loading: 'eager', fetchpriority: 'high' });
	});
});
