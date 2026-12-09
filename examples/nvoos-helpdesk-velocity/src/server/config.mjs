// SPDX-License-Identifier: MIT
/**
 * @fileoverview Runtime configuration. Every knob is environment-driven so the same tree
 * runs locally, in CI, and on Cloudways Velocity.
 */

import { existsSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const APP_ROOT = fileURLToPath(new URL('../..', import.meta.url));

/** Parse a boolean env value with a default. */
export function bool(value, fallback = false) {
  if (value === undefined || value === null || value === '') return fallback;
  return ['1', 'true', 'yes', 'on'].includes(String(value).trim().toLowerCase());
}

function int(value, fallback) {
  const parsed = Number.parseInt(String(value ?? ''), 10);
  return Number.isFinite(parsed) ? parsed : fallback;
}

/** Resolve the client directory: built `dist/` wins, source tree is the dev fallback. */
export function resolveClientDir(root = APP_ROOT) {
  const dist = join(root, 'dist');
  if (existsSync(join(dist, 'index.html'))) return dist;
  return join(root, 'src', 'client');
}

/**
 * Load configuration.
 *
 * @param {Record<string, string|undefined>} env
 * @param {{ root?: string }} [options]
 */
export function loadConfig(env = process.env, options = {}) {
  const root = options.root || APP_ROOT;
  const mode = env.NODE_ENV || 'development';
  const production = mode === 'production';

  const aiBaseUrl = (env.NVOOS_HELPDESK_AI_BASE_URL || '').replace(/\/+$/, '');
  const aiApiKey = env.NVOOS_HELPDESK_AI_API_KEY || '';

  return {
    root,
    mode,
    production,
    version: '0.1.0',
    port: int(env.PORT, 4190),
    host: env.HOST || '0.0.0.0',
    dataDir: resolve(env.NVOOS_HELPDESK_DATA_DIR || join(root, 'data')),
    clientDir: resolveClientDir(root),
    // Demo mode seeds a workspace on first boot. Never default it on in
    // production: demo accounts share well-known credentials.
    demo: bool(env.NVOOS_HELPDESK_DEMO, !production),
    baseUrl: (env.NVOOS_HELPDESK_BASE_URL || '').replace(/\/+$/, ''),
    trustProxy: bool(env.NVOOS_HELPDESK_TRUST_PROXY, false),
    secureCookies: bool(env.NVOOS_HELPDESK_SECURE_COOKIES, production),
    session: {
      cookie: 'nvoos_hd_session',
      csrfCookie: 'nvoos_hd_csrf',
      absoluteMs: 7 * 24 * 60 * 60 * 1000,
      idleMs: 12 * 60 * 60 * 1000,
    },
    limits: {
      jsonBytes: 1 * 1024 * 1024,
      uploadBytes: 5 * 1024 * 1024,
      messageChars: 20_000,
      descriptionChars: 20_000,
      subjectChars: 200,
    },
    retentionDays: int(env.NVOOS_HELPDESK_RETENTION_DAYS, 730),
    webhook: {
      url: env.NVOOS_HELPDESK_WEBHOOK_URL || '',
      secret: env.NVOOS_HELPDESK_WEBHOOK_SECRET || '',
      timeoutMs: int(env.NVOOS_HELPDESK_WEBHOOK_TIMEOUT_MS, 5000),
    },
    ai: {
      enabled: Boolean(aiBaseUrl && aiApiKey),
      baseUrl: aiBaseUrl,
      apiKey: aiApiKey,
      model: env.NVOOS_HELPDESK_AI_MODEL || 'gpt-4o-mini',
      timeoutMs: int(env.NVOOS_HELPDESK_AI_TIMEOUT_MS, 20_000),
    },
    /** Built-in demo accounts; documented in README. */
    demoAccounts: {
      admin: { email: 'admin@demo.nvoos.local', password: 'demo-admin-123' },
      agent: { email: 'maya@demo.nvoos.local', password: 'demo-agent-123' },
      customer: { email: 'jordan@demo.nvoos.local', password: 'demo-customer-123' },
    },
  };
}
