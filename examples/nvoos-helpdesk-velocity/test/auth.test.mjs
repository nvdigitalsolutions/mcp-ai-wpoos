// SPDX-License-Identifier: MIT
/**
 * @fileoverview Authentication tests: scrypt hashing, sessions, CSRF and rate limits.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import {
  checkCsrf,
  createSession,
  hashPassword,
  passwordProblem,
  pruneSessions,
  readSession,
  verifyPassword,
} from '../src/server/auth.mjs';
import { emptyState } from '../src/server/store.mjs';
import { loadConfig } from '../src/server/config.mjs';
import { sha256 } from '../src/server/util.mjs';

const config = loadConfig(
  {
    NODE_ENV: 'test',
    NVOOS_HELPDESK_DEMO: '0',
    NVOOS_HELPDESK_SECURE_COOKIES: '0',
  },
  { root: process.cwd() },
);

test('scrypt password hash verifies and rejects wrong passwords', () => {
  const hash = hashPassword('correct horse battery staple');
  assert.equal(verifyPassword('correct horse battery staple', hash), true);
  assert.equal(verifyPassword('wrong password', hash), false);
  assert.equal(verifyPassword('', hash), false);
});

test('password policy blocks short, common and email-derived passwords', () => {
  assert.match(passwordProblem('short', 'a@example.com'), /at least 10/);
  assert.match(passwordProblem('password1234', 'a@example.com'), /too common/);
  assert.match(passwordProblem('avery-secret-1', 'avery@example.com'), /email name/);
  assert.equal(passwordProblem('long-enough-passphrase', 'avery@example.com'), null);
});

test('sessions resolve from the cookie and enforce CSRF', () => {
  const state = emptyState();
  const user = { id: 'usr_1', name: 'A', email: 'a@example.com', role: 'admin', active: true };
  state.users.push(user);
  const session = createSession(state, user, {
    config,
    ip: '127.0.0.1',
    userAgent: 'test',
    requestSecure: false,
  });
  const header = session.cookies[0].split(';')[0];
  const req = { headers: { cookie: header } };
  const resolved = readSession(state, req, config);
  assert.equal(resolved.user.id, 'usr_1');
  assert.equal(resolved.session.id, session.session.id);
  assert.equal(checkCsrf({ headers: { 'x-csrf-token': session.csrfToken } }, resolved.session), true);
  assert.equal(checkCsrf({ headers: { 'x-csrf-token': 'wrong' } }, resolved.session), false);
});

test('expired sessions are pruned', () => {
  const state = emptyState();
  const user = { id: 'usr_1', name: 'A', email: 'a@example.com', role: 'admin', active: true };
  state.users.push(user);
  const session = createSession(state, user, { config, requestSecure: false });
  session.session.lastSeenAt = new Date(Date.now() - config.session.idleMs - 60_000).toISOString();
  const removed = pruneSessions(state, config);
  assert.equal(removed, 1);
  assert.equal(state.sessions.length, 0);
});

test('session token is not stored in plaintext', () => {
  const state = emptyState();
  const user = { id: 'usr_1', name: 'A', email: 'a@example.com', role: 'admin', active: true };
  state.users.push(user);
  const session = createSession(state, user, { config, requestSecure: false });
  const token = session.cookies[0].split(';')[0].split('.').slice(1).join('.');
  assert.notEqual(session.session.tokenHash, token);
  assert.equal(session.session.tokenHash, sha256(token));
});
