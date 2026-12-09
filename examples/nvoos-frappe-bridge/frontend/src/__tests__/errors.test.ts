// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Error-copy tests.
 *
 * The banner must never lead with a raw code, and a code the map does not know
 * must still render the server's sentence rather than a blank heading.
 */

import { describe, expect, it } from 'vitest';
import { errorCopy } from '../errors';

describe('errorCopy', () => {
	it('maps a known code to a sentence', () => {
		const copy = errorCopy({ code: 'credential_invalid', message: 'The NV oOS credential was rejected.' });
		expect(copy.title).toBe('NV oOS rejected the bridge credential.');
	});

	it('does not repeat the server sentence as supporting copy', () => {
		const copy = errorCopy({ code: 'timeout', message: 'NV oOS took too long to respond.' });
		expect(copy.title).toBe('NV oOS took too long to respond.');
		expect(copy.message).toBe('');
	});

	it('falls back to the server sentence for an unknown code', () => {
		const copy = errorCopy({ code: 'brand_new_code', message: 'Novel failure.' });
		expect(copy.title).toBe('Novel failure.');
		expect(copy.message).toBe('');
	});

	it('falls back to a generic sentence when both are missing', () => {
		const copy = errorCopy({ code: 'nothing', message: '' });
		expect(copy.title).toBe('Something went wrong.');
	});

	it('shows the server sentence as detail when it adds information', () => {
		const copy = errorCopy({
			code: 'rate_limited',
			message: 'Too many requests. Try again later.',
		});
		expect(copy.title).toBe('NV oOS is rate-limiting this bridge. Try again shortly.');
		expect(copy.message).toBe('Too many requests. Try again later.');
	});
});
