#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Hermetic end-to-end smoke.
 *
 * 1. Fresh workspace: setup → create customer → create ticket → reply →
 *    resolve → satisfaction → report → knowledge base → CSV → static.
 * 2. Demo workspace: seeded login, ticket list, ticket detail and reports.
 *
 * Runs the real `server.js` entry on an ephemeral port with a temp data dir.
 */

import { spawn } from 'node:child_process';
import { mkdtemp, rm } from 'node:fs/promises';
import { createServer } from 'node:net';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('..', import.meta.url));

function freePort() {
  return new Promise((resolve, reject) => {
    const probe = createServer();
    probe.once('error', reject);
    probe.listen(0, '127.0.0.1', () => {
      const { port } = probe.address();
      probe.close(() => resolve(port));
    });
  });
}

class Jar {
  constructor() {
    this.cookies = new Map();
  }

  absorb(response) {
    const list =
      typeof response.headers.getSetCookie === 'function'
        ? response.headers.getSetCookie()
        : [response.headers.get('set-cookie')].filter(Boolean);
    for (const header of list) {
      const pair = String(header).split(';')[0];
      const index = pair.indexOf('=');
      if (index > 0) this.cookies.set(pair.slice(0, index), pair.slice(index + 1));
    }
  }

  header() {
    return [...this.cookies.entries()].map(([name, value]) => `${name}=${value}`).join('; ');
  }
}

async function waitFor(base, logs, timeoutMs = 20_000) {
  const started = Date.now();
  while (Date.now() - started < timeoutMs) {
    try {
      const response = await fetch(`${base}/api/health`);
      if (response.ok) return;
    } catch {
      /* not listening yet */
    }
    await new Promise((resolve) => setTimeout(resolve, 120));
  }
  throw new Error(`Server did not become healthy.\n${logs.join('').slice(-4000)}`);
}

async function bootServer({ demo }) {
  const port = await freePort();
  const dataDir = await mkdtemp(join(tmpdir(), 'nvoos-hd-smoke-'));
  const logs = [];
  const child = spawn(process.execPath, ['server.js'], {
    cwd: ROOT,
    env: {
      ...process.env,
      NODE_ENV: 'production',
      PORT: String(port),
      NVOOS_HELPDESK_DATA_DIR: dataDir,
      NVOOS_HELPDESK_DEMO: demo ? '1' : '0',
      NVOOS_HELPDESK_SECURE_COOKIES: '0',
      NVOOS_HELPDESK_WEBHOOK_URL: '',
      NVOOS_HELPDESK_AI_BASE_URL: '',
      NVOOS_HELPDESK_AI_API_KEY: '',
    },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  child.stdout.on('data', (chunk) => logs.push(String(chunk)));
  child.stderr.on('data', (chunk) => logs.push(String(chunk)));
  const base = `http://127.0.0.1:${port}`;
  try {
    await waitFor(base, logs);
  } catch (error) {
    child.kill('SIGKILL');
    throw error;
  }

  const call = async (method, path, { body, csrf, jar } = {}) => {
    const headers = {};
    if (body !== undefined) headers['content-type'] = 'application/json';
    if (jar) headers.cookie = jar.header();
    if (csrf) headers['x-csrf-token'] = csrf;
    const response = await fetch(base + path, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (jar) jar.absorb(response);
    const text = await response.text();
    let json = null;
    try {
      json = JSON.parse(text);
    } catch {
      /* CSV / HTML */
    }
    return { status: response.status, json, text, headers: response.headers };
  };

  return {
    base,
    call,
    logs,
    async close() {
      child.kill('SIGTERM');
      await new Promise((resolve) => {
        const timer = setTimeout(() => {
          child.kill('SIGKILL');
          resolve();
        }, 5000);
        child.once('exit', () => {
          clearTimeout(timer);
          resolve();
        });
      });
      await rm(dataDir, { recursive: true, force: true });
    },
  };
}

function assert(condition, message) {
  if (!condition) throw new Error(message);
}

async function freshWorkspace() {
  const app = await bootServer({ demo: false });
  try {
    const jar = new Jar();
    let response = await app.call('GET', '/', {});
    assert(response.status === 200 && response.text.includes('NV oOS Helpdesk'), 'static index did not load');

    response = await app.call('GET', '/api/v1/bootstrap', { jar });
    assert(response.status === 200 && response.json.data.needsSetup === true, 'bootstrap did not report first-run setup');
    const setupCsrf = response.json.data.csrfToken;

    response = await app.call('POST', '/api/v1/setup', {
      jar,
      csrf: setupCsrf,
      body: {
        workspaceName: 'Smoke Support',
        name: 'Smoke Admin',
        email: 'admin@smoke.local',
        password: 'smoke-passphrase-123',
      },
    });
    assert(response.status === 200, `setup failed: ${response.text}`);
    const csrf = response.json.data.csrfToken;

    response = await app.call('POST', '/api/v1/settings/users', {
      jar,
      csrf,
      body: {
        name: 'Smoke Customer',
        email: 'customer@smoke.local',
        role: 'customer',
        password: 'strong-passphrase-9',
      },
    });
    assert(response.status === 201, `customer create failed: ${response.text}`);

    response = await app.call('POST', '/api/v1/tickets', {
      jar,
      csrf,
      body: {
        subject: 'Smoke test request',
        description: 'Created by scripts/smoke.mjs to prove the full flow.',
        requesterEmail: 'customer@smoke.local',
        priority: 'high',
        category: 'question',
      },
    });
    assert(response.status === 201, `ticket create failed: ${response.text}`);
    const ticket = response.json.data;
    assert(/^T-\d+$/.test(ticket.ref), 'ticket ref missing');
    assert(Boolean(ticket.sla?.response?.dueAt), 'SLA response due date missing');

    response = await app.call('POST', `/api/v1/tickets/${ticket.id}/messages`, {
      jar,
      csrf,
      body: { body: 'Agent reply from smoke test.', visibility: 'public' },
    });
    assert(response.status === 201, `reply failed: ${response.text}`);

    response = await app.call('GET', `/api/v1/tickets/${ticket.id}`, { jar });
    assert(response.json.data.sla.response.state === 'met', 'first response SLA was not met');

    response = await app.call('POST', `/api/v1/tickets/${ticket.id}/resolve`, {
      jar,
      csrf,
      body: { resolutionType: 'solved', note: 'Smoke verified.' },
    });
    assert(response.status === 200 && response.json.data.status === 'resolved', 'resolve failed');

    response = await app.call('GET', '/api/v1/reports/overview?range=30d', { jar });
    assert(response.status === 200 && response.json.data.kpis.created >= 1, 'report missing created count');

    response = await app.call('POST', '/api/v1/kb/articles', {
      jar,
      csrf,
      body: {
        title: 'Smoke article',
        body: 'This article exists to prove publishing and anonymous reads work.',
        status: 'published',
        access: 'public',
      },
    });
    assert(response.status === 201, `article create failed: ${response.text}`);
    const article = response.json.data.article;

    response = await app.call('GET', `/api/v1/kb/articles/${article.slug}`, {});
    assert(response.status === 200 && response.json.data.article.slug === article.slug, 'anonymous article read failed');

    response = await app.call('GET', '/api/v1/tickets/export.csv', { jar });
    assert(response.status === 200 && response.text.includes(ticket.ref), 'CSV export missing ticket');

    const entry = await fetch(`${app.base}/`);
    assert(entry.status === 200, 'entry page failed');
    const etag = entry.headers.get('etag');
    const cached = await fetch(`${app.base}/`, { headers: { 'if-none-match': etag } });
    assert(cached.status === 304, 'ETag revalidation did not return 304');

    console.log('Smoke (fresh workspace): OK');
  } finally {
    await app.close();
  }
}

async function demoWorkspace() {
  const app = await bootServer({ demo: true });
  try {
    const jar = new Jar();
    let response = await app.call('GET', '/api/v1/bootstrap', { jar });
    assert(response.status === 200 && response.json.data.needsSetup === false, 'demo workspace was not seeded');
    assert(response.json.data.demoMode === true, 'demo mode was not reported');
    const csrf = response.json.data.csrfToken;

    response = await app.call('POST', '/api/v1/login', {
      jar,
      csrf,
      body: { email: 'admin@demo.nvoos.local', password: 'demo-admin-123' },
    });
    assert(response.status === 200, `demo login failed: ${response.text}`);
    const sessionCsrf = response.json.data.csrfToken;

    response = await app.call('GET', '/api/v1/tickets?limit=50', { jar });
    assert(response.json.data.total >= 20, `expected seeded tickets, got ${response.json.data.total}`);
    const first = response.json.data.tickets[0];

    response = await app.call('GET', `/api/v1/tickets/${first.ref}`, { jar });
    assert(response.status === 200 && response.json.data.messages.length > 0, 'seeded ticket detail missing messages');

    response = await app.call('GET', '/api/v1/reports/overview?range=30d', { jar });
    assert(response.status === 200 && response.json.data.kpis.open > 0, 'demo report has no open tickets');

    response = await app.call('GET', '/api/v1/settings/sla', { jar });
    assert(response.status === 200 && response.json.data.policies.length >= 1, 'demo SLA policy missing');

    response = await app.call('POST', '/api/v1/tickets', {
      jar,
      csrf: sessionCsrf,
      body: {
        subject: 'Demo smoke ticket',
        description: 'Created by the smoke script against the demo workspace.',
        requesterEmail: 'jordan@demo.nvoos.local',
        priority: 'normal',
        category: 'question',
      },
    });
    assert(response.status === 201, 'demo ticket create failed');

    console.log('Smoke (demo workspace): OK');
  } finally {
    await app.close();
  }
}

try {
  await freshWorkspace();
  await demoWorkspace();
  console.log('Smoke OK');
} catch (error) {
  console.error(`Smoke failed: ${error.message}`);
  process.exit(1);
}
