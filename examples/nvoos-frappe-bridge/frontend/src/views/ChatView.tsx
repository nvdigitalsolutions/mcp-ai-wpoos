// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview The bridge chat surface.
 *
 * Sends turns through the same-origin `chat` method, keeps the transcript in
 * `sessionStorage` for the life of the tab, and renders tool badges, latency
 * and copy/clear affordances. It calls only what the feature manifest allows.
 */

import { useEffect, useRef, useState } from 'react';
import { chat } from '../api';
import type { ApiError, Assistant, Boot, FeatureManifest } from '../api';
import { Button } from '../ui/Button';

interface Message {
	role: 'user' | 'assistant';
	text: string;
	toolCalls?: string[];
	latencyMs?: number;
}

interface ChatViewProps {
	boot: Boot;
	manifest: FeatureManifest | null;
	assistants: Assistant[];
	selected: string;
	onSelect: (id: string) => void;
}

const STORAGE_KEY = 'nvoos_bridge.transcript.v1';
const MAX_STORED = 50;

function loadTranscript(): Message[] {
	try {
		const raw = window.sessionStorage.getItem(STORAGE_KEY);
		if (!raw) {
			return [];
		}
		const parsed: unknown = JSON.parse(raw);
		if (!Array.isArray(parsed)) {
			return [];
		}
		return parsed
			.filter(
				(entry): entry is Message =>
					!!entry &&
					typeof entry === 'object' &&
					typeof (entry as Message).text === 'string' &&
					((entry as Message).role === 'user' ||
						(entry as Message).role === 'assistant')
			)
			.slice(-MAX_STORED);
	} catch {
		return [];
	}
}

function saveTranscript(messages: Message[]): void {
	try {
		window.sessionStorage.setItem(
			STORAGE_KEY,
			JSON.stringify(messages.slice(-MAX_STORED))
		);
	} catch {
		// Storage is best-effort; a blocked quota must not break chat.
	}
}

export function ChatView({ boot, manifest, assistants, selected, onSelect }: ChatViewProps) {
	const [messages, setMessages] = useState<Message[]>(loadTranscript);
	const [draft, setDraft] = useState('');
	const [pending, setPending] = useState(false);
	const [error, setError] = useState<ApiError | null>(null);
	const [lastSent, setLastSent] = useState('');
	const [copied, setCopied] = useState<number | null>(null);
	const endRef = useRef<HTMLDivElement>(null);

	useEffect(() => {
		saveTranscript(messages);
	}, [messages]);

	useEffect(() => {
		endRef.current?.scrollIntoView?.({ behavior: 'smooth', block: 'end' });
	}, [messages, pending]);

	const chatEnabled = manifest?.endpoints.chat !== false;
	const canSend = !!boot.enabled && chatEnabled && draft.trim().length > 0 && !pending;
	const limit = boot.max_message_chars || 8000;
	const nearLimit = draft.length > limit * 0.8;

	async function send(text: string) {
		const trimmed = text.trim();
		if (!trimmed || pending || !chatEnabled) {
			return;
		}

		const assistantId =
			selected || (assistants.length === 1 ? assistants[0].id : undefined);

		setDraft('');
		setLastSent(trimmed);
		setError(null);
		setMessages((previous) => [...previous, { role: 'user', text: trimmed }]);
		setPending(true);

		try {
			const result = await chat(trimmed, assistantId);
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

	async function copy(index: number, text: string) {
		try {
			await navigator.clipboard?.writeText(text);
			setCopied(index);
			window.setTimeout(() => setCopied(null), 1500);
		} catch {
			// Clipboard may be blocked; the message stays selectable.
		}
	}

	function clear() {
		setMessages([]);
		setError(null);
		setLastSent('');
	}

	return (
		<div className="flex h-full flex-col">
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
						<label className="mb-4 flex items-center gap-2 text-xs text-slate-600">
							Assistant
							<select
								className="rounded border border-slate-300 bg-white px-2 py-1 text-sm"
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
						<p className="mb-4 text-xs text-slate-500">
							Assistant: {assistants[0].label}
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
							<div className="mt-3 flex gap-2">
								{lastSent ? (
									<button
										type="button"
										className="rounded border border-red-300 px-3 py-1 text-xs"
										onClick={() => void send(lastSent)}
									>
										Retry
									</button>
								) : null}
								<button
									type="button"
									className="rounded border border-red-300 px-3 py-1 text-xs"
									onClick={() => setError(null)}
								>
									Dismiss
								</button>
							</div>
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
						<>
							<div className="mb-2 flex justify-end">
								<button
									type="button"
									onClick={clear}
									className="text-[11px] text-slate-500 underline hover:text-slate-700"
								>
									Clear conversation
								</button>
							</div>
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
										{message.role === 'assistant' ? (
											<div className="mt-2 flex items-center gap-3 text-[11px] text-slate-500">
												{message.latencyMs ? <span>{message.latencyMs} ms</span> : null}
												<button
													type="button"
													onClick={() => void copy(index, message.text)}
													className="underline hover:text-slate-700"
												>
													{copied === index ? 'Copied' : 'Copy'}
												</button>
											</div>
										) : null}
									</li>
								))}
								{pending ? (
									<li className="mr-auto max-w-[85%] rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-500">
										Assistant is responding…
									</li>
								) : null}
							</ul>
						</>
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
					<div className="mt-1 flex justify-between text-[11px] text-slate-400">
						<span>Enter sends; Shift+Enter adds a line.</span>
						{nearLimit ? (
							<span>
								{draft.length} / {limit}
							</span>
						) : null}
					</div>
				</div>
			</div>
		</div>
	);
}
