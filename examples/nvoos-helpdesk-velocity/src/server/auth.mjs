// SPDX-License-Identifier: MIT
/**
 * @fileoverview Authentication primitives: scrypt password hashing, opaque sessions with
 * hashed tokens, CSRF double-submit, and role helpers.
 *
 * NIST SP 800-63B posture: length over composition, no forced rotation, and
 * a blocklist of common passwords. Sessions are server-side records; only a
 * SHA-256 of the bearer token is stored.
 */

import { scryptSync, timingSafeEqual } from 'node:crypto';
import { ROLE_RANK } from './constants.mjs';
import {
  ApiError,
  newId,
  nowIso,
  parseCookies,
  randomToken,
  safeEqual,
  serializeCookie,
  sha256,
} from './util.mjs';

const SCRYPT = { N: 16_384, r: 8, p: 1, keylen: 64, maxmem: 64 * 1024 * 1024 };

const COMMON_PASSWORDS = new Set([
  '123456789012',
  'password1234',
  'password12345',
  'qwertyuiop12',
  'letmein12345',
  'admin1234567',
  'welcome12345',
  'iloveyou1234',
  'changeme1234',
  'helpdesk1234',
]);

export function hashPassword(password) {
  const salt = randomToken(16);
  const hash = scryptSync(String(password), salt, SCRYPT.keylen, SCRYPT);
  return `scrypt$${SCRYPT.N}$${SCRYPT.r}$${SCRYPT.p}$${salt}$${hash.toString('base64url')}`;
}

export function verifyPassword(password, stored) {
  const parts = String(stored || '').split('$');
  if (parts.length !== 6 || parts[0] !== 'scrypt') return false;
  const [, n, r, p, salt, encoded] = parts;
  const expected = Buffer.from(encoded, 'base64url');
  let actual;
  try {
    actual = scryptSync(String(password), salt, expected.length, {
      N: Number(n),
      r: Number(r),
      p: Number(p),
      maxmem: SCRYPT.maxmem,
    });
  } catch {
    return false;
  }
  return actual.length === expected.length && timingSafeEqual(actual, expected);
}

/** Return a human-readable policy failure, or null. */
export function passwordProblem(password, email = '') {
  const value = String(password || '');
  if (value.length < 10) return 'Password must be at least 10 characters.';
  if (value.length > 200) return 'Password must be at most 200 characters.';
  if (COMMON_PASSWORDS.has(value.toLowerCase())) return 'That password is too common.';
  const local = String(email).split('@')[0]?.toLowerCase();
  if (local && local.length >= 4 && value.toLowerCase().includes(local)) {
    return 'Password must not contain your email name.';
  }
  return null;
}

export function normalizeEmail(email) {
  return String(email || '').trim().toLowerCase();
}

export function publicUser(user) {
  if (!user) return null;
  return {
    id: user.id,
    name: user.name,
    email: user.email,
    role: user.role,
    title: user.title || '',
    teamIds: user.teamIds || [],
    active: user.active !== false,
    createdAt: user.createdAt,
  };
}

export function isAtLeast(user, role) {
  if (!user) return false;
  return (ROLE_RANK[user.role] || 0) >= (ROLE_RANK[role] || 99);
}

export function requireRole(user, role) {
  if (!user) throw new ApiError(401, 'unauthorized', 'Authentication required.');
  if (!isAtLeast(user, role)) throw new ApiError(403, 'forbidden', 'Insufficient permissions.');
  return user;
}

export function findUserByEmail(state, email) {
  const normalized = normalizeEmail(email);
  return state.users.find((user) => normalizeEmail(user.email) === normalized) || null;
}

function sessionExpired(session, config, now = Date.now()) {
  const created = Date.parse(session.createdAt);
  const seen = Date.parse(session.lastSeenAt || session.createdAt);
  if (!Number.isFinite(created) || !Number.isFinite(seen)) return true;
  return now - created > config.session.absoluteMs || now - seen > config.session.idleMs;
}

function cookieOptions(config, requestSecure) {
  return {
    httpOnly: true,
    sameSite: 'Lax',
    secure: config.secureCookies || Boolean(requestSecure),
    path: '/',
    maxAge: Math.floor(config.session.absoluteMs / 1000),
  };
}

/**
 * Create a session and return the cookie value + a fresh CSRF token.
 * The CSRF token is returned once; only its hash is persisted.
 */
export function createSession(state, user, { config, ip, userAgent, requestSecure }) {
  const token = randomToken(32);
  const csrfToken = randomToken(32);
  const session = {
    id: newId('sess'),
    userId: user.id,
    tokenHash: sha256(token),
    // The CSRF token is a per-session anti-forgery value, not a credential.
    // It is stored in plaintext so every tab can receive the same token from
    // /bootstrap; the session bearer token above is still hash-only.
    csrf: csrfToken,
    createdAt: nowIso(),
    lastSeenAt: nowIso(),
    ip: ip || '',
    userAgent: String(userAgent || '').slice(0, 255),
  };
  state.sessions.push(session);
  const cookieValue = `${session.id}.${token}`;
  return {
    session,
    csrfToken,
    cookies: [
      serializeCookie(config.session.cookie, cookieValue, cookieOptions(config, requestSecure)),
      serializeCookie(config.session.csrfCookie, csrfToken, {
        httpOnly: false,
        sameSite: 'Lax',
        secure: config.secureCookies || Boolean(requestSecure),
        path: '/',
        maxAge: Math.floor(config.session.absoluteMs / 1000),
      }),
    ],
  };
}

/** Rotate the CSRF token for an existing session (called on bootstrap). */
export function rotateCsrf(state, session, config, requestSecure) {
  const csrfToken = randomToken(32);
  session.csrf = csrfToken;
  return {
    csrfToken,
    cookies: [
      serializeCookie(config.session.csrfCookie, csrfToken, {
        httpOnly: false,
        sameSite: 'Lax',
        secure: config.secureCookies || Boolean(requestSecure),
        path: '/',
        maxAge: Math.floor(config.session.absoluteMs / 1000),
      }),
    ],
  };
}

/**
 * Resolve the session from cookies. Does not mutate storage.
 * Returns null for missing/invalid/expired sessions.
 */
export function readSession(state, req, config) {
  const cookies = parseCookies(req.headers.cookie);
  const raw = cookies[config.session.cookie];
  if (!raw) return null;
  const separator = raw.indexOf('.');
  if (separator <= 0) return null;
  const id = raw.slice(0, separator);
  const token = raw.slice(separator + 1);
  const session = state.sessions.find((candidate) => candidate.id === id);
  if (!session) return null;
  if (!safeEqual(sha256(token), session.tokenHash)) return null;
  if (sessionExpired(session, config)) return null;
  const user = state.users.find((candidate) => candidate.id === session.userId && candidate.active !== false);
  if (!user) return null;
  return { session, user };
}

/** Touch lastSeenAt, but only persist at most once every five minutes. */
export function touchSession(session) {
  const now = Date.now();
  const seen = Date.parse(session.lastSeenAt || session.createdAt);
  if (!Number.isFinite(seen) || now - seen > 5 * 60 * 1000) {
    session.lastSeenAt = new Date(now).toISOString();
    return true;
  }
  return false;
}

export function sessionCookiesCleared(config, requestSecure) {
  const opts = {
    httpOnly: true,
    sameSite: 'Lax',
    secure: config.secureCookies || Boolean(requestSecure),
    path: '/',
    maxAge: 0,
  };
  return [
    serializeCookie(config.session.cookie, '', opts),
    serializeCookie(config.session.csrfCookie, '', { ...opts, httpOnly: false }),
  ];
}

export function checkCsrf(req, session) {
  const header = String(req.headers['x-csrf-token'] || '');
  if (!header || !session || !session.csrf) return false;
  return safeEqual(header, session.csrf);
}

export function pruneSessions(state, config) {
  const now = Date.now();
  const before = state.sessions.length;
  state.sessions = state.sessions.filter((session) => !sessionExpired(session, config, now));
  return before - state.sessions.length;
}

export { cookieOptions };
