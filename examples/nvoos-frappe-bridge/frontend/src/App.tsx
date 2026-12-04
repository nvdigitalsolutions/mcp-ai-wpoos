// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview The bridge shell.
 *
 * Boots once, then renders the chat surface for everyone and the admin tabs
 * (Health, Audit) only for managers. Views are mounted on demand, so a chat
 * user never issues an admin request.
 */

import { useEffect, useRef, useState } from 'react';
import { assistants, boot, features } from './api';
import type { ApiError, Assistant, Boot, FeatureManifest } from './api';
import { Tabs } from './ui/Tabs';
import type { TabDefinition } from './ui/Tabs';
import { AuditView } from './views/AuditView';
import { ChatView } from './views/ChatView';
import { HealthView } from './views/HealthView';

const CHAT_TAB: TabDefinition = { id: 'chat', label: 'Chat' };
const ADMIN_TABS: TabDefinition[] = [
	{ id: 'health', label: 'Health' },
	{ id: 'audit', label: 'Audit' },
];

export default function App() {
	const [bootState, setBootState] = useState<Boot | null>(null);
	const [manifest, setManifest] = useState<FeatureManifest | null>(null);
	const [assistantsState, setAssistants] = useState<Assistant[]>([]);
	const [selected, setSelected] = useState('');
	const [tab, setTab] = useState('chat');
	const [error, setError] = useState<ApiError | null>(null);
	const [loading, setLoading] = useState(true);
	const booted = useRef(false);

	useEffect(() => {
		if (booted.current) {
			return;
		}
		booted.current = true;
		let active = true;

		(async () => {
			try {
				const current = await boot();
				if (!active) {
					return;
				}
				setBootState(current);

				if (current.enabled) {
					const [manifestResult, assistantsResult] = await Promise.allSettled([
						features(),
						assistants(),
					]);
					if (!active) {
						return;
					}
					if (manifestResult.status === 'fulfilled') {
						setManifest(manifestResult.value);
					}
					if (assistantsResult.status === 'fulfilled') {
						setAssistants(assistantsResult.value);
						if (assistantsResult.value.length === 1) {
							setSelected(assistantsResult.value[0].id);
						}
					}
					const failure = [manifestResult, assistantsResult].find(
						(result) => result.status === 'rejected'
					);
					if (failure && failure.status === 'rejected') {
						setError(failure.reason as ApiError);
					}
				}
			} catch (caught) {
				if (active) {
					setError(caught as ApiError);
				}
			} finally {
				if (active) {
					setLoading(false);
				}
			}
		})();

		return () => {
			active = false;
		};
	}, []);

	if (loading) {
		return (
			<div className="flex h-full items-center justify-center text-sm text-slate-500">
				Loading NV oOS…
			</div>
		);
	}

	if (!bootState) {
		return (
			<div className="mx-auto max-w-xl p-6">
				<h1 className="text-lg font-semibold">NV oOS</h1>
				<div
					role="alert"
					className="mt-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900"
				>
					<p className="font-medium">The bridge did not start.</p>
					<p className="mt-1">{error?.message ?? 'Unknown error.'}</p>
					<button
						type="button"
						className="mt-3 rounded border border-red-300 px-3 py-1 text-xs"
						onClick={() => window.location.reload()}
					>
						Reload
					</button>
				</div>
			</div>
		);
	}

	const tabs = bootState.manager ? [CHAT_TAB, ...ADMIN_TABS] : [CHAT_TAB];
	const activeTab = tabs.some((entry) => entry.id === tab) ? tab : 'chat';

	return (
		<div className="flex h-full flex-col bg-white text-slate-900">
			<header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-2.5">
				<div className="flex items-center gap-4">
					<div className="flex items-center gap-2">
						<h1 className="text-base font-semibold">NV oOS</h1>
						<span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] uppercase tracking-wide text-slate-600">
							{bootState.backend}
						</span>
					</div>
					<Tabs tabs={tabs} active={activeTab} onChange={setTab} />
				</div>
				<div className="flex items-center gap-3 text-xs text-slate-500">
					{bootState.manager ? (
						<a className="underline" href="/app/nvoos-bridge-settings">
							Settings
						</a>
					) : null}
					<span>{bootState.user}</span>
				</div>
			</header>

			<div
				role="tabpanel"
				id={`panel-${activeTab}`}
				aria-labelledby={`tab-${activeTab}`}
				className="min-h-0 flex-1"
			>
				{activeTab === 'chat' ? (
					<ChatView
						boot={bootState}
						manifest={manifest}
						assistants={assistantsState}
						selected={selected}
						onSelect={setSelected}
					/>
				) : null}
				{activeTab === 'health' ? <HealthView /> : null}
				{activeTab === 'audit' ? <AuditView /> : null}
			</div>

			{activeTab === 'chat' && error ? (
				<div
					role="alert"
					className="border-t border-red-200 bg-red-50 px-4 py-2 text-xs text-red-900"
				>
					{error.code}: {error.message}
				</div>
			) : null}
		</div>
	);
}
