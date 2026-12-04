// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Conversation store for the bridge chat.
 *
 * Pure functions over a plain array, persisted to `localStorage`, so the
 * behaviour can be tested without React or a DOM (jsdom is enough for the
 * storage). A conversation is browser-local on purpose: NV oOS keeps its own
 * transcript store and the bridge is not a mirror.
 *
 * Every storage access is guarded — a blocked quota or corrupt JSON must never
 * break chat; the worst case is an in-memory conversation that does not
 * survive a reload.
 */

export interface ChatMessage {
	role: 'user' | 'assistant';
	text: string;
	toolCalls?: string[];
	latencyMs?: number;
}

export interface Session {
	id: string;
	title: string;
	createdAt: number;
	updatedAt: number;
	messages: ChatMessage[];
}

export const STORAGE_KEY = 'nvoos_bridge.sessions.v2';
export const LEGACY_KEY = 'nvoos_bridge.transcript.v1';
export const MAX_SESSIONS = 20;
export const MAX_MESSAGES = 50;
export const DEFAULT_TITLE = 'New conversation';

function newId(): string {
	if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
		return crypto.randomUUID();
	}
	return `s-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
}

/** A fresh, empty conversation. */
export function newSession(now: number = Date.now()): Session {
	return { id: newId(), title: DEFAULT_TITLE, createdAt: now, updatedAt: now, messages: [] };
}

/**
 * A conversation title from the first user message.
 *
 * Collapses whitespace, truncates at 60 characters on a word boundary and
 * appends an ellipsis when it had to cut.
 */
export function titleFrom(text: string): string {
	const collapsed = text.replace(/\s+/g, ' ').trim();
	if (!collapsed) {
		return DEFAULT_TITLE;
	}
	if (collapsed.length <= 60) {
		return collapsed;
	}
	const cut = collapsed.slice(0, 60);
	const lastSpace = cut.lastIndexOf(' ');
	return `${(lastSpace > 20 ? cut.slice(0, lastSpace) : cut).trimEnd()}…`;
}

/** `just now`, `5 min ago`, `3 h ago`, `2 d ago` — for the conversation rail. */
export function relativeTime(timestamp: number, now: number = Date.now()): string {
	const seconds = Math.max(0, Math.floor((now - timestamp) / 1000));
	if (seconds < 60) {
		return 'just now';
	}
	const minutes = Math.floor(seconds / 60);
	if (minutes < 60) {
		return `${minutes} min ago`;
	}
	const hours = Math.floor(minutes / 60);
	if (hours < 24) {
		return `${hours} h ago`;
	}
	return `${Math.floor(hours / 24)} d ago`;
}

function isMessage(value: unknown): value is ChatMessage {
	if (!value || typeof value !== 'object') {
		return false;
	}
	const message = value as Partial<ChatMessage>;
	return (
		(message.role === 'user' || message.role === 'assistant') &&
		typeof message.text === 'string' &&
		(message.toolCalls === undefined || Array.isArray(message.toolCalls)) &&
		(message.latencyMs === undefined || typeof message.latencyMs === 'number')
	);
}

function isSession(value: unknown): value is Session {
	if (!value || typeof value !== 'object') {
		return false;
	}
	const session = value as Partial<Session>;
	return (
		typeof session.id === 'string' &&
		session.id !== '' &&
		typeof session.title === 'string' &&
		typeof session.createdAt === 'number' &&
		typeof session.updatedAt === 'number' &&
		Array.isArray(session.messages) &&
		session.messages.every(isMessage)
	);
}

function localStore(): Storage | null {
	try {
		return typeof window === 'undefined' ? null : window.localStorage;
	} catch {
		return null;
	}
}

function sessionStore(): Storage | null {
	try {
		return typeof window === 'undefined' ? null : window.sessionStorage;
	} catch {
		return null;
	}
}

/** Seed one session from the pre-multi-conversation transcript, if present. */
function migrateLegacy(): Session[] {
	const raw = sessionStore()?.getItem(LEGACY_KEY);
	if (!raw) {
		return [];
	}
	try {
		const parsed: unknown = JSON.parse(raw);
		if (!Array.isArray(parsed)) {
			return [];
		}
		const messages = parsed.filter(isMessage).slice(-MAX_MESSAGES);
		if (messages.length === 0) {
			return [];
		}
		const firstUser = messages.find((message) => message.role === 'user');
		const now = Date.now();
		return [
			{
				id: newId(),
				title: titleFrom(firstUser?.text ?? ''),
				createdAt: now,
				updatedAt: now,
				messages,
			},
		];
	} catch {
		return [];
	}
}

/**
 * Load the conversations, newest first.
 *
 * Corrupt or absent storage yields a single empty conversation, so the UI never
 * has to render a "no conversation" state it cannot recover from.
 */
export function loadSessions(): Session[] {
	const raw = localStore()?.getItem(STORAGE_KEY);
	if (raw) {
		try {
			const parsed: unknown = JSON.parse(raw);
			if (Array.isArray(parsed)) {
				const sessions = parsed
					.filter(isSession)
					.map((session) => ({
						...session,
						messages: session.messages.slice(-MAX_MESSAGES),
					}))
					.slice(0, MAX_SESSIONS);
				if (sessions.length > 0) {
					return sessions;
				}
			}
		} catch {
			// Fall through to migration / a fresh session.
		}
	}

	const migrated = migrateLegacy();
	return migrated.length > 0 ? migrated : [newSession()];
}

/** Persist the conversations. A blocked quota is not an error worth showing. */
export function saveSessions(sessions: Session[]): void {
	try {
		localStore()?.setItem(STORAGE_KEY, JSON.stringify(sessions.slice(0, MAX_SESSIONS)));
	} catch {
		// Best effort — the conversation stays in memory.
	}
}

/**
 * Insert or replace a session **in place**, so sending a message does not
 * reorder the rail under the user's cursor.
 */
export function upsertSession(sessions: Session[], session: Session): Session[] {
	const index = sessions.findIndex((candidate) => candidate.id === session.id);
	if (index === -1) {
		return [session, ...sessions].slice(0, MAX_SESSIONS);
	}
	const next = [...sessions];
	next[index] = session;
	return next;
}

/** Append a message, cap the transcript, and title the session on first use. */
export function withMessage(session: Session, message: ChatMessage, now: number = Date.now()): Session {
	const hadUserMessage = session.messages.some((entry) => entry.role === 'user');
	const messages = [...session.messages, message].slice(-MAX_MESSAGES);
	return {
		...session,
		title:
			!hadUserMessage && message.role === 'user' ? titleFrom(message.text) : session.title,
		messages,
		updatedAt: now,
	};
}

/** Empty a conversation but keep it in the rail. */
export function clearMessages(session: Session, now: number = Date.now()): Session {
	return { ...session, title: DEFAULT_TITLE, messages: [], updatedAt: now };
}

/** Remove a conversation. The caller is responsible for keeping at least one. */
export function removeSession(sessions: Session[], id: string): Session[] {
	return sessions.filter((session) => session.id !== id);
}
