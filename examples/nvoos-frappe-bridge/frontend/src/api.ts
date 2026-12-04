// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Typed wrapper around the bridge's same-origin Frappe methods.
 *
 * Every call goes to `/api/method/nvoos_bridge.api.*` with the session cookie
 * and the CSRF token returned by `boot`. Failures are normalised into
 * `ApiError`, so the UI never parses a Frappe response envelope.
 */

export type Backend = 'wordpress' | 'laravel';

export interface Boot {
	user: string;
	csrf_token: string;
	backend: Backend;
	enabled: boolean;
	manager: boolean;
	roles: string[];
	max_message_chars: number;
}

export interface FeatureManifest {
	backend: string;
	contract: string;
	endpoints: Record<string, boolean>;
	endpoint_reasons?: Record<string, string>;
	endpoint_gaps: string[];
	endpoint_contract_version?: number;
	features?: Record<string, unknown>;
}

export interface Assistant {
	id: string;
	label: string;
}

export interface ChatResult {
	reply: string;
	tool_calls: string[];
	iterations?: number;
	latency_ms?: number;
	cost?: unknown;
}

export interface ApiError {
	code: string;
	message: string;
	status?: number;
	retry_after?: number;
}

const MOCK = import.meta.env.VITE_MOCK_API === '1';
let csrfToken = '';

export function setCsrfToken(token: string): void {
	csrfToken = token;
}

function normalizeError(error: unknown, status?: number): ApiError {
	const value = (error ?? {}) as Record<string, unknown>;
	return {
		code: String(value.code ?? 'bridge_error'),
		message: String(value.message ?? 'The bridge returned an error.'),
		status,
		retry_after:
			typeof value.retry_after === 'number' ? value.retry_after : undefined,
	};
}

async function request<T>(
	method: string,
	args: Record<string, unknown> = {},
	post = false
): Promise<T> {
	if (MOCK) {
		return mockRequest<T>(method, args);
	}

	const response = await fetch(`/api/method/nvoos_bridge.api.${method}`, {
		method: post ? 'POST' : 'GET',
		credentials: 'same-origin',
		headers: post
			? {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-Frappe-CSRF-Token': csrfToken,
				}
			: { Accept: 'application/json' },
		body: post ? JSON.stringify(args) : undefined,
	});

	const json = await response.json().catch(() => ({}));
	const payload = (
		json && typeof json === 'object' && 'message' in json ? json.message : json
	) as Record<string, unknown> | null;

	if (!response.ok) {
		throw normalizeError(payload?.error, response.status);
	}
	if (!payload || payload.success === false) {
		throw normalizeError(
			payload?.error ?? {
				code: 'bridge_error',
				message: 'The bridge returned an unexpected response.',
			}
		);
	}
	return payload.data as T;
}

export async function boot(): Promise<Boot> {
	const data = await request<Boot>('boot');
	setCsrfToken(data.csrf_token);
	return data;
}

export function features(): Promise<FeatureManifest> {
	return request<FeatureManifest>('features');
}

export function assistants(): Promise<Assistant[]> {
	return request<Assistant[]>('assistants');
}

export function chat(message: string, assistantId?: string): Promise<ChatResult> {
	return request<ChatResult>(
		'chat',
		assistantId ? { message, assistant_id: assistantId } : { message },
		true
	);
}

export function health(): Promise<Record<string, unknown>> {
	return request<Record<string, unknown>>('health');
}

export function testConnection(): Promise<Record<string, unknown>> {
	return request<Record<string, unknown>>('test_connection', {}, true);
}

export function clearCache(): Promise<Record<string, unknown>> {
	return request<Record<string, unknown>>('clear_cache', {}, true);
}

// ---------------------------------------------------------------------------
// Development-only mock. `VITE_MOCK_API=1 npm run dev` renders the UI without
// a Frappe site. It is never used by the built bridge.
// ---------------------------------------------------------------------------
function mockRequest<T>(method: string, args: Record<string, unknown>): Promise<T> {
	const fixtures: Record<string, unknown> = {
		boot: {
			user: 'fixture@example.test',
			csrf_token: 'mock',
			backend: 'laravel',
			enabled: true,
			manager: false,
			roles: ['Nvoos Bridge User'],
			max_message_chars: 8000,
		},
		features: {
			backend: 'laravel',
			contract: 'mcp-ai/v1',
			endpoints: { chat: true, assistants: true, media: false },
			endpoint_gaps: [],
			endpoint_contract_version: 2,
		},
		assistants: [{ id: '1', label: 'Fixture Assistant' }],
		chat: {
			reply: `Mock reply to “${String(args.message ?? '')}”.`,
			tool_calls: ['web_search'],
			iterations: 1,
			latency_ms: 12,
		},
		health: {
			status: 'ok',
			latency_ms: 12,
			endpoint_true: 2,
			endpoint_false: 1,
			gaps: '[]',
		},
		test_connection: { status: 'ok', latency_ms: 12, assistants_count: 1 },
		clear_cache: { cleared: true },
	};
	return Promise.resolve(fixtures[method] as T);
}
