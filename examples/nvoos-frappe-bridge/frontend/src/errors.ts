// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview User-facing copy for bridge error codes.
 *
 * The `code` is a support detail, not a heading. Every code the bridge can
 * return maps to one sentence; an unknown code still renders the server's
 * sentence, so a new error never shows a blank banner.
 */

import type { ApiError } from './api';

const COPY: Record<string, string> = {
	assistant_missing: 'The configured assistant is no longer available in NV oOS.',
	bad_request: 'NV oOS could not use that request.',
	bad_upstream_response: 'NV oOS returned a response the bridge could not read.',
	configuration: 'This bridge is not fully configured yet.',
	credential_invalid: 'NV oOS rejected the bridge credential.',
	credential_missing: 'No NV oOS credential is stored for this bridge.',
	disabled: 'This bridge is disabled.',
	empty_message: 'Type a message first.',
	forbidden: "NV oOS refused the request. Check the credential's permissions.",
	message_too_long: 'That message is longer than this bridge allows.',
	not_found: 'NV oOS could not find what the bridge asked for.',
	rate_limited: 'NV oOS is rate-limiting this bridge. Try again shortly.',
	response_too_large: 'NV oOS returned more data than the bridge accepts.',
	tenant_required: 'NV oOS needs a tenant selected in the bridge settings.',
	timeout: 'NV oOS took too long to respond.',
	unreachable: 'NV oOS could not be reached.',
	upstream_error: 'NV oOS returned an error.',
	upstream_timeout: 'NV oOS timed out.',
	upstream_unavailable: 'NV oOS is unavailable right now.',
};

export interface ErrorCopy {
	/** The sentence to show as the banner heading. */
	title: string;
	/** A second sentence, only when it adds information. */
	message: string;
}

/** Map an `ApiError` to a heading and an optional supporting sentence. */
export function errorCopy(error: ApiError): ErrorCopy {
	const fallback = (error.message || '').trim();
	const title = COPY[error.code] || fallback || 'Something went wrong.';
	const message = fallback && fallback !== title ? fallback : '';
	return { title, message };
}
