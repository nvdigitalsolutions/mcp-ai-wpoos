// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Chat surface tests.
 *
 * Covers the contracts that are easy to break in a refactor: the transcript is a
 * named live log, a turn lands in the active conversation, New chat starts a
 * separate one, the error banner leads with a sentence, and Retry re-sends
 * without duplicating the user message.
 */

import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import * as api from '../api';
import type { Boot, FeatureManifest } from '../api';
import { ChatView } from '../views/ChatView';

vi.mock('../api', () => ({
	chat: vi.fn(),
	setCsrfToken: vi.fn(),
}));

const mocked = vi.mocked(api);

const BOOT: Boot = {
	user: 'fixture@example.test',
	csrf_token: 'mock',
	backend: 'laravel',
	enabled: true,
	manager: false,
	roles: ['Nvoos Bridge User'],
	max_message_chars: 8000,
};

const MANIFEST: FeatureManifest = {
	backend: 'laravel',
	contract: 'mcp-ai/v1',
	endpoints: { chat: true, assistants: true },
	endpoint_gaps: [],
};

const ASSISTANTS = [{ id: '1', label: 'Fixture Assistant', provider: 'openai', model: 'gpt-4o' }];

function renderChat(): ReturnType<typeof render> {
	return render(
		<ChatView
			boot={BOOT}
			manifest={MANIFEST}
			assistants={ASSISTANTS}
			selected="1"
			onSelect={() => undefined}
		/>,
	);
}

describe('ChatView', () => {
	beforeEach(() => {
		vi.resetAllMocks();
		window.localStorage.clear();
		window.sessionStorage.clear();
		mocked.chat.mockResolvedValue({
			reply: 'Harness reply',
			tool_calls: ['web_search'],
			latency_ms: 12,
		});
	});

	it('renders the transcript as a named live log', () => {
		renderChat();
		const log = screen.getByRole('log', { name: 'Conversation' });
		expect(log).toBeInTheDocument();
		expect(log).toHaveAttribute('aria-live', 'polite');
	});

	it('sends a turn into the active conversation and renders badges', async () => {
		const user = userEvent.setup();
		renderChat();

		await user.type(screen.getByLabelText('Message'), 'hi');
		await user.click(screen.getByRole('button', { name: 'Send' }));

		expect(await screen.findByText('Harness reply')).toBeInTheDocument();
		expect(screen.getByText('web_search')).toBeInTheDocument();
		expect(mocked.chat).toHaveBeenCalledWith('hi', '1');
	});

	it('starts a separate conversation from New chat', async () => {
		const user = userEvent.setup();
		renderChat();

		await user.type(screen.getByLabelText('Message'), 'first');
		await user.click(screen.getByRole('button', { name: 'Send' }));
		await screen.findByText('Harness reply');

		await user.click(screen.getByRole('button', { name: 'New chat' }));
		const log = screen.getByRole('log', { name: 'Conversation' });
		expect(within(log).queryByText('first')).toBeNull();

		await user.type(screen.getByLabelText('Message'), 'second');
		await user.click(screen.getByRole('button', { name: 'Send' }));
		await screen.findAllByText('Harness reply');

		// The rail lists both; selecting the first restores its transcript only.
		await user.click(screen.getByRole('button', { name: /^first/ }));
		expect(within(log).getByText('first')).toBeInTheDocument();
		expect(within(log).queryByText('second')).toBeNull();
	});

	it('leads with a sentence and keeps the code as detail', async () => {
		const user = userEvent.setup();
		mocked.chat.mockRejectedValue({
			code: 'credential_invalid',
			message: 'The NV oOS credential was rejected.',
			status: 401,
		});
		renderChat();

		await user.type(screen.getByLabelText('Message'), 'hi');
		await user.click(screen.getByRole('button', { name: 'Send' }));

		const alert = await screen.findByRole('alert');
		expect(alert).toHaveTextContent('NV oOS rejected the bridge credential.');
		expect(alert).toHaveTextContent('Code: credential_invalid');
		expect(alert).toHaveTextContent('HTTP 401');
	});

	it('re-sends on Retry without duplicating the user message', async () => {
		const user = userEvent.setup();
		mocked.chat.mockRejectedValueOnce({ code: 'timeout', message: 'Timed out.' });
		renderChat();

		await user.type(screen.getByLabelText('Message'), 'hi');
		await user.click(screen.getByRole('button', { name: 'Send' }));
		await screen.findByRole('alert');

		mocked.chat.mockResolvedValue({ reply: 'Recovered', tool_calls: [], latency_ms: 5 });
		await user.click(screen.getByRole('button', { name: 'Retry' }));

		expect(await screen.findByText('Recovered')).toBeInTheDocument();
		expect(mocked.chat).toHaveBeenCalledTimes(2);
		const log = screen.getByRole('log', { name: 'Conversation' });
		expect(within(log).getAllByText('hi')).toHaveLength(1);
	});

	it('shows the assistant provider and model when present', () => {
		renderChat();
		expect(screen.getByText('openai · gpt-4o')).toBeInTheDocument();
	});
});
