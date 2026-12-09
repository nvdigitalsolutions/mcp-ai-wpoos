// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Conversation store tests.
 *
 * The store is pure and storage-backed; these tests cover the branches that
 * would otherwise only surface as a lost conversation in production: corrupt
 * JSON, blocked capacity, the legacy-transcript migration, caps and titles.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
	DEFAULT_TITLE,
	LEGACY_KEY,
	MAX_SESSIONS,
	STORAGE_KEY,
	clearMessages,
	loadSessions,
	newSession,
	relativeTime,
	removeSession,
	saveSessions,
	titleFrom,
	upsertSession,
	withMessage,
} from '../sessions';
import type { Session } from '../sessions';

function sessionAt(id: string, now = 1_000): Session {
	return { id, title: 'T', createdAt: now, updatedAt: now, messages: [] };
}

describe('titleFrom', () => {
	it('collapses whitespace and keeps short text', () => {
		expect(titleFrom('  hello   world  ')).toBe('hello world');
	});

	it('falls back to the default for empty text', () => {
		expect(titleFrom('   ')).toBe(DEFAULT_TITLE);
	});

	it('truncates on a word boundary with an ellipsis', () => {
		const title = titleFrom('a'.repeat(30) + ' ' + 'b'.repeat(60));
		expect(title.endsWith('…')).toBe(true);
		expect(title.length).toBeLessThanOrEqual(61);
		expect(title).not.toContain('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb');
	});
});

describe('relativeTime', () => {
	const now = 10_000_000;

	it('reports just now under a minute', () => {
		expect(relativeTime(now - 30_000, now)).toBe('just now');
	});

	it('reports minutes, hours and days', () => {
		expect(relativeTime(now - 5 * 60_000, now)).toBe('5 min ago');
		expect(relativeTime(now - 3 * 3_600_000, now)).toBe('3 h ago');
		expect(relativeTime(now - 2 * 86_400_000, now)).toBe('2 d ago');
	});
});

describe('loadSessions', () => {
	beforeEach(() => {
		window.localStorage.clear();
		window.sessionStorage.clear();
	});

	it('returns one empty conversation when nothing is stored', () => {
		const sessions = loadSessions();
		expect(sessions).toHaveLength(1);
		expect(sessions[0].messages).toEqual([]);
		expect(sessions[0].title).toBe(DEFAULT_TITLE);
	});

	it('survives corrupt JSON', () => {
		window.localStorage.setItem(STORAGE_KEY, 'not json');
		expect(loadSessions()).toHaveLength(1);
	});

	it('drops sessions that do not match the shape', () => {
		window.localStorage.setItem(
			STORAGE_KEY,
			JSON.stringify([{ nope: true }, sessionAt('ok')]),
		);
		const sessions = loadSessions();
		expect(sessions.map((session) => session.id)).toEqual(['ok']);
	});

	it('migrates the legacy single transcript into one conversation', () => {
		window.sessionStorage.setItem(
			LEGACY_KEY,
			JSON.stringify([
				{ role: 'user', text: 'what is my estate' },
				{ role: 'assistant', text: 'yours' },
			]),
		);
		const sessions = loadSessions();
		expect(sessions).toHaveLength(1);
		expect(sessions[0].title).toBe('what is my estate');
		expect(sessions[0].messages).toHaveLength(2);
	});
});

describe('saveSessions / loadSessions round trip', () => {
	beforeEach(() => {
		window.localStorage.clear();
	});

	it('persists and reloads conversations', () => {
		const session = withMessage(sessionAt('a'), { role: 'user', text: 'hi' });
		saveSessions([session]);
		const loaded = loadSessions();
		expect(loaded).toHaveLength(1);
		expect(loaded[0].messages[0].text).toBe('hi');
	});

	it('degrades silently when storage throws', () => {
		const setItem = vi
			.spyOn(window.localStorage, 'setItem')
			.mockImplementation(() => {
				throw new Error('quota');
			});
		expect(() => saveSessions([sessionAt('a')])).not.toThrow();
		setItem.mockRestore();
	});
});

describe('withMessage', () => {
	it('titles the conversation from the first user message', () => {
		const session = withMessage(newSession(1), { role: 'user', text: 'first turn' });
		expect(session.title).toBe('first turn');
	});

	it('does not retitle on later messages', () => {
		let session = withMessage(newSession(1), { role: 'user', text: 'first turn' });
		session = withMessage(session, { role: 'assistant', text: 'reply' });
		expect(session.title).toBe('first turn');
	});

	it('caps the transcript', () => {
		let session = newSession(1);
		for (let index = 0; index < 80; index += 1) {
			session = withMessage(session, { role: 'user', text: `m${index}` });
		}
		expect(session.messages).toHaveLength(50);
		expect(session.messages[49].text).toBe('m79');
	});
});

describe('upsertSession', () => {
	it('prepends a new conversation and caps the list', () => {
		const sessions = Array.from({ length: MAX_SESSIONS }, (_, index) => sessionAt(`s${index}`));
		const next = upsertSession(sessions, sessionAt('new'));
		expect(next).toHaveLength(MAX_SESSIONS);
		expect(next[0].id).toBe('new');
	});

	it('replaces in place so the rail does not jump', () => {
		const sessions = [sessionAt('a'), sessionAt('b'), sessionAt('c')];
		const next = upsertSession(sessions, { ...sessionAt('b'), title: 'changed' });
		expect(next.map((session) => session.id)).toEqual(['a', 'b', 'c']);
		expect(next[1].title).toBe('changed');
	});
});

describe('clearMessages / removeSession', () => {
	it('empties a conversation but keeps it', () => {
		const session = withMessage(sessionAt('a'), { role: 'user', text: 'hi' });
		const cleared = clearMessages(session);
		expect(cleared.id).toBe('a');
		expect(cleared.messages).toEqual([]);
		expect(cleared.title).toBe(DEFAULT_TITLE);
	});

	it('removes by id', () => {
		expect(removeSession([sessionAt('a'), sessionAt('b')], 'a').map((s) => s.id)).toEqual(['b']);
	});
});
