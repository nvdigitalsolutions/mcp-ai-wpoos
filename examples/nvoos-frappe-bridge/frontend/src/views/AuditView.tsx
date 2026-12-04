// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Manager-only audit browser.
 *
 * Pages through `audit_log` newest-first. Detail is already redacted at write
 * time; this view only formats it, and never renders a credential.
 */

import { useCallback, useEffect, useState } from 'react';
import { auditLog } from '../api';
import type { ApiError, AuditRow } from '../api';

const PAGE_SIZE = 25;

function outcomeClasses(outcome: string): string {
	return outcome === 'ok'
		? 'bg-emerald-100 text-emerald-800'
		: 'bg-red-100 text-red-900';
}

export function AuditView() {
	const [rows, setRows] = useState<AuditRow[]>([]);
	const [total, setTotal] = useState(0);
	const [start, setStart] = useState(0);
	const [loading, setLoading] = useState(true);
	const [error, setError] = useState<ApiError | null>(null);

	const load = useCallback(async (offset: number) => {
		setLoading(true);
		setError(null);
		try {
			const page = await auditLog(PAGE_SIZE, offset);
			setRows(page.rows);
			setTotal(page.total);
			setStart(page.start);
		} catch (caught) {
			setError(caught as ApiError);
		} finally {
			setLoading(false);
		}
	}, []);

	useEffect(() => {
		void load(0);
	}, [load]);

	const from = total === 0 ? 0 : start + 1;
	const to = Math.min(start + rows.length, total);

	return (
		<main className="flex-1 overflow-y-auto px-4 py-6">
			<div className="mx-auto max-w-5xl">
				<div className="mb-3 flex items-center justify-between">
					<h2 className="text-sm font-semibold">Audit</h2>
					<div className="flex items-center gap-2 text-xs text-slate-500">
						<span>
							{from}–{to} of {total}
						</span>
						<button
							type="button"
							onClick={() => void load(Math.max(0, start - PAGE_SIZE))}
							disabled={start === 0 || loading}
							className="rounded border border-slate-300 px-2 py-1 disabled:opacity-40"
						>
							Previous
						</button>
						<button
							type="button"
							onClick={() => void load(start + PAGE_SIZE)}
							disabled={start + PAGE_SIZE >= total || loading}
							className="rounded border border-slate-300 px-2 py-1 disabled:opacity-40"
						>
							Next
						</button>
						<button
							type="button"
							onClick={() => void load(start)}
							disabled={loading}
							className="rounded px-2 py-1 hover:bg-slate-100 disabled:opacity-40"
						>
							Refresh
						</button>
					</div>
				</div>

				{error ? (
					<div role="alert" className="mb-3 rounded-lg bg-red-50 p-3 text-xs text-red-900">
						<p className="font-medium">{error.code}</p>
						<p className="mt-0.5">{error.message}</p>
					</div>
				) : null}

				{loading ? (
					<p className="text-xs text-slate-500">Loading…</p>
				) : rows.length === 0 ? (
					<div className="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-600">
						No audit rows yet. Run a turn or test the connection.
					</div>
				) : (
					<div className="overflow-x-auto rounded-xl border border-slate-200">
						<table className="min-w-full divide-y divide-slate-200 text-xs">
							<thead className="bg-slate-50 text-left text-[11px] uppercase tracking-wide text-slate-500">
								<tr>
									<th className="px-3 py-2">When</th>
									<th className="px-3 py-2">User</th>
									<th className="px-3 py-2">Action</th>
									<th className="px-3 py-2">Outcome</th>
									<th className="px-3 py-2">Status</th>
									<th className="px-3 py-2">ms</th>
									<th className="px-3 py-2">Tools</th>
								</tr>
							</thead>
							<tbody className="divide-y divide-slate-100">
								{rows.map((row) => (
									<tr key={row.name} className="align-top">
										<td className="whitespace-nowrap px-3 py-2 text-slate-600">
											{row.timestamp || '—'}
										</td>
										<td className="whitespace-nowrap px-3 py-2 text-slate-700">
											{row.user || '—'}
										</td>
										<td className="whitespace-nowrap px-3 py-2 font-medium text-slate-800">
											{row.action}
										</td>
										<td className="px-3 py-2">
											<span
												className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${outcomeClasses(row.outcome)}`}
											>
												{row.outcome}
											</span>
										</td>
										<td className="px-3 py-2 text-slate-600">
											{row.http_status ? row.http_status : '—'}
										</td>
										<td className="px-3 py-2 text-slate-600">
											{row.duration_ms ? row.duration_ms : '—'}
										</td>
										<td className="px-3 py-2 text-slate-600">
											{row.tool_names?.length ? row.tool_names.join(', ') : '—'}
										</td>
									</tr>
								))}
							</tbody>
						</table>
					</div>
				)}

				<p className="mt-2 text-[11px] text-slate-400">
					Append-only. Rows are written by the bridge with the credential redacted.
				</p>
			</div>
		</main>
	);
}
