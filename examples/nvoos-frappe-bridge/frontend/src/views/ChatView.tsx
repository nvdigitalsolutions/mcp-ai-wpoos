// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview The bridge chat surface.
 *
 * Sends turns through the same-origin `chat` method and keeps conversations in
 * `localStorage` (see `sessions.ts`). The transcript is a `role="log"` live
 * region — new items are appended at the end and announced politely — while the
 * waiting state is a short-lived `role="status"` and errors are `role="alert"`
 * (WCAG 2.2 SC 4.1.3, ARIA22/ARIA23).
 *
 * Focus deliberately stays in the composer: a live log already announces the
 * reply, and moving focus on every turn would interrupt anyone typing the next
 * message.
 */

import { useEffect, useRef, useState } from 'react';
import { chat } from '../api';
import type { ApiError, Assistant, Boot, FeatureManifest } from '../api';
import { errorCopy } from '../errors';
import {
	MAX_SESSIONS,
	clearMessages,
	loadSessions,
	newSession,
	relativeTime,
	saveSessions,
	upsertSession,
	withMessage,
} from '../sessions';
import type { Session } from '../sessions';
import { Button } from '../ui/Button';

interface ChatViewProps {
	boot: Boot;
	manifest: FeatureManifest | null;
	assistants: Assistant[];
	selected: string;
	onSelect: (id: string) => void;
}

function assistantReadout(assistant: Assistant | undefined): string {
	if (!assistant) {
		return '';
	}
	const parts = [assistant.provider, assistant.model].filter(Boolean);
	return parts.join(' · ');
}

export function ChatView({ boot, manifest, assistants, selected, onSelect }: ChatViewProps) {
	const [sessions, setSessions] = useState<Session[]>(loadSessions);
	const [activeId, setActiveId] = useState<string>(() => sessions[0]?.id ?? '');
	const [draft, setDraft] = useState('');
	const [pending, setPending] = useState(false);
	const [error, setError] = useState<ApiError | null>(null);
	const [lastSent, setLastSent] = useState('');
	const [copied, setCopied] = useState<number | null>(null);
	const endRef = useRef<HTMLDivElement>(null);
	const composerRef = useRef<HTMLTextAreaElement>(null);

	const active = sessions.find((session) => session.id === activeId) ?? sessions[0];
	const messages = active?.messages ?? [];
	const activeAssistant =
		assistants.find((assistant) => assistant.id === selected) ??
		(assistants.length === 1 ? assistants[0] : undefined);
	const readout = assistantReadout(activeAssistant);

	useEffect(() => {
		saveSessions(sessions);
	}, [sessions]);

	useEffect(() => {
		endRef.current?.scrollIntoView?.({ behavior: 'smooth', block: 'end' });
	}, [messages, pending]);

	const chatEnabled = manifest?.endpoints.chat !== false;
	const canSend = !!boot.enabled && chatEnabled && draft.trim().length > 0 && !pending;
	const limit = boot.max_message_chars || 8000;
	const nearLimit = draft.length > limit * 0.8;

	function updateActive(updater: (session: Session) => Session): void {
		setSessions((current) => {
			const target = current.find((session) => session.id === activeId) ?? current[0];
			if (!target) {
				return current;
			}
			return upsertSession(current, updater(target));
		});
	}

	async function send(text: string, options: { appendUser?: boolean } = {}): Promise<void> {
		const trimmed = text.trim();
		if (!trimmed || pending || !chatEnabled || !active) {
			return;
		}

		const assistantId =
			selected || (assistants.length === 1 ? assistants[0].id : undefined);

		setDraft('');
		setLastSent(trimmed);
		setError(null);
		if (options.appendUser !== false) {
			updateActive((session) => withMessage(session, { role: 'user', text: trimmed }));
		}
		setPending(true);

		try {
			const result = await chat(trimmed, assistantId);
			updateActive((session) =>
				withMessage(session, {
					role: 'assistant',
					text: result.reply,
					toolCalls: result.tool_calls,
					latencyMs: result.latency_ms,
				}),
			);
		} catch (caught) {
			setError(caught as ApiError);
		} finally {
			setPending(false);
		}
	}

	function retry(): void {
		// The failed turn is already in the transcript, so re-send without
		// appending a duplicate user message.
		void send(lastSent, { appendUser: false });
	}

	function startSession(): void {
		const session = newSession();
		setSessions((current) => [session, ...current].slice(0, MAX_SESSIONS));
		setActiveId(session.id);
		setError(null);
		setDraft('');
		composerRef.current?.focus();
	}

	function selectSession(id: string): void {
		setActiveId(id);
		setError(null);
	}

	function deleteSession(id: string): void {
		const remaining = sessions.filter((session) => session.id !== id);
		const next = remaining.length > 0 ? remaining : [newSession()];
		setSessions(next);
		if (id === active?.id) {
			setActiveId(next[0].id);
		}
	}

	function clearConversation(): void {
		updateActive((session) => clearMessages(session));
		setError(null);
		setLastSent('');
	}

	async function copy(index: number, text: string): Promise<void> {
		try {
			await navigator.clipboard?.writeText(text);
			setCopied(index);
			window.setTimeout(() => setCopied(null), 1500);
		} catch {
			// Clipboard may be blocked; the message stays selectable.
		}
	}

	const copy_ = error ? errorCopy(error) : null;

	return (
		<div className="flex h-full">
			{/* Conversation rail — desktop */}
			<aside
				aria-label="Conversations"
				className="hidden w-56 shrink-0 flex-col border-r border-slate-200 bg-slate-50/60 md:flex"
			>
				<div className="p-2">
					<button
						type="button"
						onClick={startSession}
						className="min-h-[32px] w-full rounded-md border border-slate-300 bg-white px-2 text-xs font-medium text-slate-700 hover:bg-slate-100"
					>
						New chat
					</button>
				</div>
				<ul className="flex-1 space-y-1 overflow-y-auto px-2 pb-2">
					{sessions.map((session) => {
						const isActive = session.id === active?.id;
						return (
							<li key={session.id}>
								<div
									className={`flex items-center gap-1 rounded-md ${
										isActive ? 'bg-white ring-1 ring-slate-200' : ''
									}`}
								>
									<button
										type="button"
										onClick={() => selectSession(session.id)}
										aria-current={isActive ? 'true' : undefined}
										className="min-h-[32px] min-w-0 flex-1 px-2 py-1 text-left"
									>
										<span className="block truncate text-xs font-medium text-slate-800">
											{session.title}
										</span>
										<span className="block text-[11px] text-slate-500">
											{relativeTime(session.updatedAt)}
										</span>
									</button>
									<button
										type="button"
										onClick={() => deleteSession(session.id)}
										aria-label={`Delete ${session.title}`}
										className="min-h-[24px] min-w-[24px] rounded px-1 text-xs text-slate-500 hover:bg-slate-200 hover:text-slate-800"
									>
										×
									</button>
								</div>
							</li>
						);
					})}
				</ul>
			</aside>

			<div className="flex min-w-0 flex-1 flex-col">
				{/* Conversation switcher — mobile */}
				<div className="flex items-center gap-2 border-b border-slate-200 px-4 py-2 md:hidden">
					<select
						aria-label="Conversation"
						value={active?.id ?? ''}
						onChange={(event) => selectSession(event.target.value)}
						className="min-h-[32px] min-w-0 flex-1 rounded border border-slate-300 bg-white px-2 text-sm"
					>
						{sessions.map((session) => (
							<option key={session.id} value={session.id}>
								{session.title}
							</option>
						))}
					</select>
					<button
						type="button"
						onClick={startSession}
						className="min-h-[32px] rounded border border-slate-300 px-2 text-xs text-slate-700"
					>
						New
					</button>
				</div>

				<main className="flex-1 overflow-y-auto px-4 py-6">
					<div className="mx-auto max-w-3xl">
						{!boot.enabled ? (
							<div className="rounded-lg border border-slate-200 bg-slate-50 p-5 text-sm text-slate-700">
								<p className="font-medium">This bridge is not configured yet.</p>
								<p className="mt-1">
									A manager must set the backend, base URL, assistant and credential
									in Nvoos Bridge Settings.
								</p>
							</div>
						) : null}

						{assistants.length > 1 && manifest?.endpoints.assistants !== false ? (
							<label className="mb-1 flex items-center gap-2 text-xs text-slate-600">
								Assistant
								<select
									className="min-h-[32px] rounded border border-slate-300 bg-white px-2 py-1 text-sm"
									value={selected}
									onChange={(event) => onSelect(event.target.value)}
								>
									{assistants.map((assistant) => (
										<option key={assistant.id} value={assistant.id}>
											{assistant.label}
										</option>
									))}
								</select>
							</label>
						) : assistants.length === 1 ? (
							<p className="mb-1 text-xs text-slate-700">
								Assistant: {assistants[0].label}
							</p>
						) : null}

						{readout ? <p className="mb-4 text-[11px] text-slate-500">{readout}</p> : null}

						{copy_ ? (
							<div
								role="alert"
								className="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900"
							>
								<p className="font-medium">{copy_.title}</p>
								{copy_.message ? <p className="mt-1">{copy_.message}</p> : null}
								{typeof error?.retry_after === 'number' ? (
									<p className="mt-1 text-xs">Try again in {error.retry_after} seconds.</p>
								) : null}
								<div className="mt-3 flex gap-2">
									{lastSent ? (
										<button
											type="button"
											className="min-h-[24px] rounded border border-red-300 px-3 text-xs"
											onClick={retry}
										>
											Retry
										</button>
									) : null}
									<button
										type="button"
										className="min-h-[24px] rounded border border-red-300 px-3 text-xs"
										onClick={() => setError(null)}
									>
										Dismiss
									</button>
								</div>
								<p className="mt-2 text-[11px] text-red-800/80">
									Code: {error?.code}
									{error?.status ? ` · HTTP ${error.status}` : ''}
								</p>
							</div>
						) : null}

						{messages.length > 0 ? (
							<div className="mb-2 flex justify-end">
								<button
									type="button"
									onClick={clearConversation}
									className="min-h-[24px] px-1 text-[11px] text-slate-600 underline hover:text-slate-800"
								>
									Clear conversation
								</button>
							</div>
						) : null}

						{/*
						  * The live region is always mounted, even while empty: a region
						  * inserted at the same time as its first message is not
						  * reliably announced.
						  */}
						<div
							role="log"
							aria-label="Conversation"
							aria-live="polite"
							aria-relevant="additions"
						>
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
								<ol className="space-y-4">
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
											{message.role === 'assistant' ? (
												<div className="mt-2 flex items-center gap-3 text-[11px] text-slate-500">
													{message.latencyMs ? <span>{message.latencyMs} ms</span> : null}
													<button
														type="button"
														onClick={() => void copy(index, message.text)}
														className="min-h-[24px] px-1 underline hover:text-slate-700"
													>
														{copied === index ? 'Copied' : 'Copy'}
													</button>
												</div>
											) : null}
										</li>
									))}
								</ol>
							)}
						</div>
						{pending ? (
							<p
								role="status"
								className="mt-4 mr-auto max-w-[85%] rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600"
							>
								Assistant is responding…
							</p>
						) : null}
						<div ref={endRef} />
					</div>
				</main>

				<div className="border-t border-slate-200 px-4 py-3">
					<div className="mx-auto max-w-3xl">
						<div className="flex items-end gap-2">
							<textarea
								ref={composerRef}
								aria-label="Message"
								aria-describedby={nearLimit ? 'nvoos-bridge-counter' : undefined}
								className="min-h-[44px] flex-1 resize-y rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
								rows={2}
								placeholder={
									chatEnabled
										? 'Ask the assistant…'
										: 'Chat is not served by this target.'
								}
								maxLength={limit}
								disabled={!chatEnabled}
								value={draft}
								onChange={(event) => setDraft(event.target.value)}
								onKeyDown={(event) => {
									if (event.key === 'Enter' && !event.shiftKey) {
										event.preventDefault();
										void send(draft);
									}
								}}
							/>
							<Button
								label={pending ? 'Sending…' : 'Send'}
								onClick={() => void send(draft)}
								disabled={!canSend}
							/>
						</div>
						<div className="mt-1 flex justify-between text-[11px] text-slate-600">
							<span>Enter sends; Shift+Enter adds a line.</span>
							{nearLimit ? (
								<span id="nvoos-bridge-counter">
									{draft.length} / {limit}
								</span>
							) : null}
						</div>
					</div>
				</div>
			</div>
		</div>
	);
}
