// SPDX-License-Identifier: MIT
/**
 * @fileoverview Opt-in end-to-end check against a running WordPress host.
 *
 * Enable with:
 *   NVOOS_ACP_E2E_WP_URL=http://localhost:8000
 *   NVOOS_ACP_E2E_WP_TOKEN=cred_…            (assistant credential)
 *   NVOOS_ACP_E2E_WP_ASSISTANT=123           (optional assistant id)
 *   NVOOS_ACP_E2E_PROMPT=…                   (optional prompt override)
 *
 * The credential is read from the environment only and is never printed.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';

import { NvOosBridgeClient } from '../../dist/bridge/client.js';

const siteUrl = process.env.NVOOS_ACP_E2E_WP_URL ?? '';
const token = process.env.NVOOS_ACP_E2E_WP_TOKEN ?? '';
const assistantId = process.env.NVOOS_ACP_E2E_WP_ASSISTANT ? Number(process.env.NVOOS_ACP_E2E_WP_ASSISTANT) : undefined;
const enabled = siteUrl !== '' && token !== '';
const skip = enabled ? false : 'Set NVOOS_ACP_E2E_WP_URL and NVOOS_ACP_E2E_WP_TOKEN to run WordPress e2e';

test('WordPress host: initialize → session/new → prompt → delete', { skip }, async () => {
	const client = new NvOosBridgeClient({ siteUrl, token, backend: 'wp', timeoutMs: 60000 });

	const init = await client.initialize({
		protocolVersion: 1,
		clientCapabilities: {},
		clientInfo: { name: 'nvoos-acp-e2e', version: '0.1.3' },
	});
	assert.equal(init._meta?.nvoos?.bridgeVersion, 1);

	const newParams = { cwd: process.cwd() || '/', mcpServers: [] };
	if (assistantId !== undefined && Number.isInteger(assistantId) && assistantId > 0) {
		newParams._meta = { nvoos: { assistant_id: assistantId } };
	}

	const session = await client.unary('session/new', newParams);
	assert.equal(typeof session?.sessionId, 'string');
	const sessionId = session.sessionId;
	assert.ok(sessionId.length > 0);

	try {
		const updates = [];
		const result = await client.promptStream(
			{
				sessionId,
				prompt: [
					{
						type: 'text',
						text: process.env.NVOOS_ACP_E2E_PROMPT ?? 'Reply with the single word OK.',
					},
				],
			},
			{
				onUpdate: (update) => updates.push(update),
			},
		);
		assert.equal(typeof result.stopReason, 'string');
		assert.ok(result.stopReason.length > 0);
		assert.ok(Array.isArray(updates));
	} finally {
		try {
			await client.unary('session/delete', { sessionId });
		} catch {
			// Best-effort cleanup.
		}
	}
});
