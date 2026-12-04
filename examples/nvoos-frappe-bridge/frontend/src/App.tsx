// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview The bridge chat surface.
 *
 * Boots from `api.boot`, fetches the feature manifest and the assistant list,
 * then renders the turn list and composer. It calls only the methods the
 * manifest marks available and never receives a target URL or a credential.
 */

import { useEffect, useRef, useState } from 'react';
import { assistants, boot, chat, features } from './api';
import type {
	ApiError,
	Assistant,
	Boot,
	FeatureManifest,
} from './api';
import { Button } from './ui/Button';

interface Message {
	role: 'user' | 'assistant';
	text: string;
	toolCalls?: string[];
	latencyMs?: number;
}

export default function App() {
	const [bootState, setBootState] = useState<Boot | null>(null);
	const [manifest, setManifest] = useState<FeatureManifest | null>(null);
	const [assistantsState, setAssistants] = useState<Assistant[]>([]);
	const [selected, setSelected] = useState('');
	const [messages, setMessages] = useState<Message[]>([]);
	const [draft, setDraft] = useState('');
	const [pending, setPending] = useState(false);
	const [error, setError] = useState<ApiError | null>(null);
	const [loading, setLoading] = useState(true);
	const endRef = useRef<HTMLDivElement>(null);

	useEffect(() => {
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

	useEffect(() => {
		endRef.current?.scrollIntoView?.({ behavior: 'smooth', block: 'end' });
	}, [messages, pending]);

	const chatEnabled = manifest?.endpoints.chat !== false;
	const canSend =
		!!bootState?.enabled &&
		chatEnabled &&
		draft.trim().length > 0 &&
		!pending;

	async function send() {
		const text = draft.trim();
		if (!text || pending || !chatEnabled) {
			return;
		}

		const assistantId =
			selected || (assistantsState.length === 1 ? assistantsState[0].id : undefined);

		setDraft('');
		setError(null);
		setMessages((previous) => [...previous, { role: 'user', text }]);
		setPending(true);

		try {
			const result = await chat(text, assistantId);
			setMessages((previous) => [
				...previous,
				{
					role: 'assistant',
					text: result.reply,
					toolCalls: result.tool_calls,
					latencyMs: result.latency_ms,
				},
			]);
		} catch (caught) {
			setError(caught as ApiError);
		} finally {
			setPending(false);
		}
	}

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
				<div role="alert" className="mt-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900">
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

	return (
		<div className="flex h-full flex-col bg-white text-slate-900">
			<header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
				<div className="flex items-center gap-3">
					<h1 className="text-base font-semibold">NV oOS</h1>
					<span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] uppercase tracking-wide text-slate-600">
						{bootState.backend}
					</span>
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

			<main className="flex-1 overflow-y-auto px-4 py-6">
				<div className="mx-auto max-w-3xl">
					{!bootState.enabled ? (
						<div className="rounded-lg border border-slate-200 bg-slate-50 p-5 text-sm text-slate-700">
							<p className="font-medium">This bridge is not configured yet.</p>
							<p className="mt-1">
								A manager must set the backend, base URL, assistant and credential
								in Nvoos Bridge Settings.
							</p>
						</div>
					) : null}

					{assistantsState.length > 1 && manifest?.endpoints.assistants !== false ? (
						<label className="mb-4 flex items-center gap-2 text-xs text-slate-600">
							Assistant
							<select
								className="rounded border border-slate-300 bg-white px-2 py-1 text-sm"
								value={selected}
								onChange={(event) => setSelected(event.target.value)}
							>
								{assistantsState.map((assistant) => (
									<option key={assistant.id} value={assistant.id}>
										{assistant.label}
									</option>
								))}
							</select>
						</label>
					) : assistantsState.length === 1 ? (
						<p className="mb-4 text-xs text-slate-500">
							Assistant: {assistantsState[0].label}
						</p>
					) : null}

					{error ? (
						<div
							role="alert"
							className="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900"
						>
							<p className="font-medium">{error.code}</p>
							<p className="mt-1">{error.message}</p>
							{typeof error.retry_after === 'number' ? (
								<p className="mt-1 text-xs">Try again in {error.retry_after} seconds.</p>
							) : null}
							<button
								type="button"
								className="mt-3 rounded border border-red-300 px-3 py-1 text-xs"
								onClick={() => setError(null)}
							>
								Dismiss
							</button>
						</div>
					) : null}

					{messages.length === 0 ? (
						<div className="rounded-xl border border-dashed border-slate-300 p-8 text-center">
							<p className="text-sm font-medium text-slate-700">
								Ask the assistant about your NV oOS estate.
							</p>
							<p className="mt-1 text-xs text-slate-500">
								Tool calls appear as badges on the reply.
							</p>
						</div>
					) : (
						<ul className="space-y-4">
							{messages.map((message, index) => (
								<li
									key={`${message.role}-${index}`}
									className={
										message.role === 'user'
											? 'ml-auto max-w-[85%] rounded-2xl bg-slate-900 px-4 py-3 text-sm text-white'
											: 'mr-auto max-w-[85%] rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm'
									}
								>
									<p className="whitespace-pre-wrap">{message.text}</p>
									{message.toolCalls?.length ? (
										<div className="mt-2 flex flex-wrap gap-1">
											{message.toolCalls.map((tool) => (
												<span
													key={tool}
													className="rounded-full bg-white px-2 py-0.5 text-[11px] text-slate-600 ring-1 ring-slate-200"
												>
													{tool}
												</span>
											))}
										</div>
									) : null}
									{message.role === 'assistant' && message.latencyMs ? (
										<p className="mt-2 text-[11px] text-slate-500">
											{message.latencyMs} ms
										</p>
									) : null}
								</li>
							))}
							{pending ? (
								<li className="mr-auto max-w-[85%] rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-500">
									Assistant is responding…
								</li>
							) : null}
						</ul>
					)}
					<div ref={endRef} />
				</div>
			</main>

			<div className="border-t border-slate-200 px-4 py-3">
				<div className="mx-auto max-w-3xl">
					<p aria-live="polite" className="sr-only">
						{pending ? 'Assistant is responding' : error ? 'Error' : 'Ready'}
					</p>
					<div className="flex items-end gap-2">
						<textarea
							aria-label="Message"
							className="min-h-[44px] flex-1 resize-y rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
							rows={2}
							placeholder={
								chatEnabled
									? 'Ask the assistant…'
									: 'Chat is not served by this target.'
							}
							maxLength={bootState.max_message_chars}
							disabled={!chatEnabled}
							value={draft}
							onChange={(event) => setDraft(event.target.value)}
							onKeyDown={(event) => {
								if (event.key === 'Enter' && !event.shiftKey) {
									event.preventDefault();
									void send();
								}
							}}
						/>
						<Button label={pending ? 'Sending…' : 'Send'} onClick={() => void send()} disabled={!canSend} />
					</div>
					<p className="mt-1 text-[11px] text-slate-400">
						Enter sends; Shift+Enter adds a line.
					</p>
				</div>
			</div>
		</div>
	);
}
