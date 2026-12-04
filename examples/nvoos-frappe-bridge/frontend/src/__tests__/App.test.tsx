// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Render tests for the bridge shell.
 *
 * Covers the chat turn path, the unconfigured state, and the manager-only
 * tab gating. Each test starts from an empty transcript.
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
	health: vi.fn(),
	testConnection: vi.fn(),
	clearCache: vi.fn(),
	settingsSummary: vi.fn(),
	auditLog: vi.fn(),
	setCsrfToken: vi.fn(),
}));

const mocked = vi.mocked(api);

const USER_BOOT = {
	user: 'fixture@example.test',
	csrf_token: 'mock',
	backend: 'laravel' as const,
	enabled: true,
	manager: false,
	roles: ['Nvoos Bridge User'],
	max_message_chars: 8000,
};

describe('App', () => {
	beforeEach(() => {
		vi.resetAllMocks();
		window.sessionStorage.clear();
		window.localStorage.clear();
		mocked.boot.mockResolvedValue(USER_BOOT);
		mocked.features.mockResolvedValue({
			backend: 'laravel',
			contract: 'mcp-ai/v1',
			endpoints: { chat: true, assistants: true },
			endpoint_gaps: [],
		});
		mocked.assistants.mockResolvedValue([{ id: '1', label: 'Fixture Assistant' }]);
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
			...USER_BOOT,
			backend: 'wordpress' as const,
			enabled: false,
			manager: true,
			roles: ['Nvoos Bridge Manager'],
		});
		render(<App />);

		expect(await screen.findByText(/not configured yet/)).toBeInTheDocument();
		expect(screen.getByText('Settings')).toBeInTheDocument();
	});

	it('hides the admin tabs from a chat-only user', async () => {
		render(<App />);

		expect(await screen.findByRole('tab', { name: 'Chat' })).toBeInTheDocument();
		expect(screen.queryByRole('tab', { name: 'Health' })).toBeNull();
		expect(screen.queryByRole('tab', { name: 'Audit' })).toBeNull();
	});

	it('shows the admin tabs to a manager', async () => {
		mocked.boot.mockResolvedValue({
			...USER_BOOT,
			manager: true,
			roles: ['Nvoos Bridge Manager'],
		});
		render(<App />);

		expect(await screen.findByRole('tab', { name: 'Health' })).toBeInTheDocument();
		expect(screen.getByRole('tab', { name: 'Audit' })).toBeInTheDocument();
	});
});
