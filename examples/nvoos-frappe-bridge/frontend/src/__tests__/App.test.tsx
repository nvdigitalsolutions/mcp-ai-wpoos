// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Render test for the bridge chat surface.
 *
 * Stubs the four bridge methods, mounts the app, and asserts the boot state,
 * a sent turn and the rendered reply.
 */

import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import App from '../App';
import * as api from '../api';

vi.mock('../api', () => ({
	boot: vi.fn(),
	features: vi.fn(),
	assistants: vi.fn(),
	chat: vi.fn(),
	setCsrfToken: vi.fn(),
}));

const mocked = vi.mocked(api);

describe('App', () => {
	beforeEach(() => {
		vi.resetAllMocks();
		mocked.boot.mockResolvedValue({
			user: 'fixture@example.test',
			csrf_token: 'mock',
			backend: 'laravel',
			enabled: true,
			manager: false,
			roles: ['Nvoos Bridge User'],
			max_message_chars: 8000,
		});
		mocked.features.mockResolvedValue({
			backend: 'laravel',
			contract: 'mcp-ai/v1',
			endpoints: { chat: true, assistants: true },
			endpoint_gaps: [],
		});
		mocked.assistants.mockResolvedValue([
			{ id: '1', label: 'Fixture Assistant' },
		]);
		mocked.chat.mockResolvedValue({
			reply: 'Hello',
			tool_calls: ['web_search'],
			latency_ms: 10,
		});
	});

	it('boots, sends a turn, and renders the reply and tool badge', async () => {
		const user = userEvent.setup();
		render(<App />);

		expect(await screen.findByText(/Fixture Assistant/)).toBeInTheDocument();

		await user.type(screen.getByLabelText('Message'), 'hi');
		await user.click(screen.getByRole('button', { name: 'Send' }));

		expect(await screen.findByText('Hello')).toBeInTheDocument();
		expect(screen.getByText('web_search')).toBeInTheDocument();
		expect(mocked.chat).toHaveBeenCalledWith('hi', '1');
	});

	it('renders the unconfigured state without a composer error', async () => {
		mocked.boot.mockResolvedValue({
			user: 'fixture@example.test',
			csrf_token: 'mock',
			backend: 'wordpress',
			enabled: false,
			manager: true,
			roles: ['Nvoos Bridge Manager'],
			max_message_chars: 8000,
		});
		render(<App />);

		expect(await screen.findByText(/not configured yet/)).toBeInTheDocument();
		expect(screen.getByText('Settings')).toBeInTheDocument();
	});
});
