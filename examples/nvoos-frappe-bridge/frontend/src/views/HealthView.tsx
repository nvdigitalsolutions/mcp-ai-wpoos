// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Manager-only connection and configuration panel.
 *
 * Reads the Health snapshot and the Settings summary, then exposes the two
 * manager actions (Test connection, Clear cache). The credential itself is
 * never returned by either method.
 */

import { useCallback, useEffect, useState } from 'react';
import { clearCache, health, settingsSummary, testConnection } from '../api';
import type { ApiError, SettingsSummary } from '../api';

interface HealthData {
	status: string;
	last_checked_at: string;
	latency_ms: number;
	backend: string;
	contract: string;
	endpoint_contract_version: number;
	endpoint_true: number;
	endpoint_false: number;
	gaps: string;
	assistants_count: number;
	last_error: string;
	credential_expires_on: string;
}

const EMPTY_HEALTH: HealthData = {
	status: 'unknown',
	last_checked_at: '',
	latency_ms: 0,
	backend: '',
	contract: '',
	endpoint_contract_version: 0,
	endpoint_true: 0,
	endpoint_false: 0,
	gaps: '[]',
	assistants_count: 0,
	last_error: '',
	credential_expires_on: '',
};

function statusClasses(status: string): string {
	switch (status) {
		case 'ok':
			return 'bg-emerald-100 text-emerald-800';
		case 'degraded':
			return 'bg-amber-100 text-amber-900';
		case 'down':
			return 'bg-red-100 text-red-900';
		default:
			return 'bg-slate-100 text-slate-600';
	}
}

function Row({ label, value }: { label: string; value: string }) {
	return (
		<div className="flex items-baseline justify-between gap-4 border-b border-slate-100 py-1.5 last:border-0">
			<dt className="text-xs text-slate-500">{label}</dt>
			<dd className="text-right text-xs font-medium text-slate-800">{value}</dd>
		</div>
	);
}

function gapList(raw: string): string[] {
	try {
		const parsed: unknown = JSON.parse(raw || '[]');
		return Array.isArray(parsed) ? parsed.map(String) : [];
	} catch {
		return [];
	}
}

export function HealthView() {
	const [data, setData] = useState<HealthData>(EMPTY_HEALTH);
	const [summary, setSummary] = useState<SettingsSummary | null>(null);
	const [loading, setLoading] = useState(true);
	const [busy, setBusy] = useState('');
	const [error, setError] = useState<ApiError | null>(null);
	const [notice, setNotice] = useState('');

	const refresh = useCallback(async () => {
		setError(null);
		const [healthResult, summaryResult] = await Promise.allSettled([
			health(),
			settingsSummary(),
		]);
		if (healthResult.status === 'fulfilled') {
			setData({ ...EMPTY_HEALTH, ...(healthResult.value as Partial<HealthData>) });
		} else {
			setError(healthResult.reason as ApiError);
		}
		if (summaryResult.status === 'fulfilled') {
			setSummary(summaryResult.value);
		} else if (healthResult.status === 'fulfilled') {
			setError(summaryResult.reason as ApiError);
		}
		setLoading(false);
	}, []);

	useEffect(() => {
		void refresh();
	}, [refresh]);

	async function run(action: 'test' | 'cache') {
		setBusy(action);
		setError(null);
		setNotice('');
		try {
			if (action === 'test') {
				const result = await testConnection();
				setNotice(`Connection test: ${String(result.status ?? 'ok')}`);
			} else {
				await clearCache();
				setNotice('Cache cleared.');
			}
			await refresh();
		} catch (caught) {
			setError(caught as ApiError);
		} finally {
			setBusy('');
		}
	}

	const gaps = gapList(data.gaps);

	return (
		<main className="flex-1 overflow-y-auto px-4 py-6">
			<div className="mx-auto grid max-w-5xl gap-4 lg:grid-cols-2">
				<section className="rounded-xl border border-slate-200 p-5">
					<div className="mb-3 flex items-center justify-between">
						<h2 className="text-sm font-semibold">Connection</h2>
						<span
							className={`rounded-full px-2 py-0.5 text-[11px] font-medium uppercase tracking-wide ${statusClasses(data.status)}`}
						>
							{data.status}
						</span>
					</div>

					{loading ? (
						<p className="text-xs text-slate-500">Loading…</p>
					) : (
						<dl>
							<Row label="Last checked" value={data.last_checked_at || 'never'} />
							<Row label="Latency" value={`${data.latency_ms} ms`} />
							<Row label="Backend" value={data.backend || '—'} />
							<Row label="Contract" value={data.contract || '—'} />
							<Row
								label="Endpoints"
								value={`${data.endpoint_true} available / ${data.endpoint_false} unavailable`}
							/>
							<Row label="Assistants" value={String(data.assistants_count)} />
							<Row
								label="Credential expires"
								value={data.credential_expires_on || 'not set'}
							/>
						</dl>
					)}

					{gaps.length ? (
						<div className="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
							<p className="font-medium">Gaps</p>
							<ul className="mt-1 list-disc pl-4">
								{gaps.map((gap) => (
									<li key={gap}>{gap}</li>
								))}
							</ul>
						</div>
					) : null}

					{data.last_error ? (
						<p className="mt-3 rounded-lg bg-red-50 p-3 text-xs text-red-900">
							{data.last_error}
						</p>
					) : null}

					<div className="mt-4 flex flex-wrap gap-2">
						<button
							type="button"
							onClick={() => void run('test')}
							disabled={!!busy}
							className="rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50"
						>
							{busy === 'test' ? 'Testing…' : 'Test connection'}
						</button>
						<button
							type="button"
							onClick={() => void run('cache')}
							disabled={!!busy}
							className="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 disabled:opacity-50"
						>
							{busy === 'cache' ? 'Clearing…' : 'Clear cache'}
						</button>
						<button
							type="button"
							onClick={() => void refresh()}
							disabled={!!busy}
							className="rounded-md px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100 disabled:opacity-50"
						>
							Refresh
						</button>
					</div>
				</section>

				<section className="rounded-xl border border-slate-200 p-5">
					<h2 className="mb-3 text-sm font-semibold">Configuration</h2>
					{summary ? (
						<dl>
							<Row label="Configured" value={summary.enabled ? 'yes' : 'no'} />
							<Row label="Backend" value={summary.backend || '—'} />
							<Row label="Base URL" value={summary.base_url || '—'} />
							<Row label="Assistant" value={summary.assistant_id || '—'} />
							<Row label="Tenant" value={summary.tenant_id || '—'} />
							<Row label="Credential" value={summary.credential_set ? 'stored' : 'missing'} />
							<Row label="Verify TLS" value={summary.verify_tls ? 'on' : 'off'} />
							<Row label="Request timeout" value={`${summary.request_timeout} s`} />
							<Row label="Features TTL" value={`${summary.features_ttl} s`} />
							<Row label="Max message" value={`${summary.max_message_chars} chars`} />
							<Row label="Rate limit" value={`${summary.rate_limit_per_hour}/h`} />
							<Row label="Audit" value={summary.audit_enabled ? 'on' : 'off'} />
						</dl>
					) : (
						<p className="text-xs text-slate-500">Loading…</p>
					)}
					<p className="mt-3 text-[11px] text-slate-400">
						Edit these in Nvoos Bridge Settings.
					</p>
				</section>

				{notice ? (
					<p
						role="status"
						className="rounded-lg bg-emerald-50 p-3 text-xs text-emerald-900 lg:col-span-2"
					>
						{notice}
					</p>
				) : null}

				{error ? (
					<div
						role="alert"
						className="rounded-lg bg-red-50 p-3 text-xs text-red-900 lg:col-span-2"
					>
						<p className="font-medium">{error.code}</p>
						<p className="mt-0.5">{error.message}</p>
					</div>
				) : null}
			</div>
		</main>
	);
}
