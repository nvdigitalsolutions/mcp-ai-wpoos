// SPDX-License-Identifier: MIT
/**
 * @fileoverview API integration tests: auth, tickets, portal, uploads and CSAT.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdtemp, rm } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { fileURLToPath } from 'node:url';
import { loadConfig } from '../src/server/config.mjs';
import { createStore } from '../src/server/store.mjs';
import { createApp } from '../src/server/app.mjs';

const ROOT = fileURLToPath(new URL('..', import.meta.url));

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

async function start() {
  const dir = await mkdtemp(join(tmpdir(), 'nvoos-hd-api-'));
  const config = loadConfig(
    {
      NODE_ENV: 'test',
      NVOOS_HELPDESK_DEMO: '0',
      NVOOS_HELPDESK_DATA_DIR: dir,
      NVOOS_HELPDESK_SECURE_COOKIES: '0',
    },
    { root: ROOT },
  );
  const store = await createStore({ config });
  const server = createServer(createApp({ config, store }));
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  const base = `http://127.0.0.1:${server.address().port}`;
  return {
    dir,
    store,
    base,
    async close() {
      await new Promise((resolve) => server.close(resolve));
      await store.close();
      await rm(dir, { recursive: true, force: true });
    },
  };
}

function client(base) {
  return async function call(method, path, { body, csrf, jar } = {}) {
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
      /* non-JSON (CSV) */
    }
    return { status: response.status, json, text, headers: response.headers };
  };
}

test('end-to-end helpdesk flow', async (t) => {
  const app = await start();
  t.after(() => app.close());
  const call = client(app.base);
  const adminJar = new Jar();

  let response = await call('GET', '/api/v1/bootstrap', { jar: adminJar });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.needsSetup, true);
  const setupCsrf = response.json.data.csrfToken;

  response = await call('POST', '/api/v1/setup', {
    jar: adminJar,
    csrf: setupCsrf,
    body: {
      name: 'Avery Morgan',
      email: 'admin@test.local',
      password: 'correct-horse-battery-9',
      workspaceName: 'Test Support',
    },
  });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.user.role, 'admin');
  const csrf = response.json.data.csrfToken;

  response = await call('GET', '/api/v1/meta', { jar: adminJar });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.user.email, 'admin@test.local');
  assert.equal(response.json.data.capabilities.admin, true);

  response = await call('POST', '/api/v1/settings/users', {
    jar: adminJar,
    csrf,
    body: {
      name: 'Jordan Lee',
      email: 'jordan@test.local',
      role: 'customer',
      password: 'customer-password-123',
    },
  });
  assert.equal(response.status, 201);

  response = await call('POST', '/api/v1/settings/users', {
    jar: adminJar,
    csrf,
    body: {
      name: 'Priya Nair',
      email: 'priya@test.local',
      role: 'customer',
      password: 'strong-customer-pass-2',
    },
  });
  assert.equal(response.status, 201);

  response = await call('POST', '/api/v1/tickets', {
    jar: adminJar,
    csrf,
    body: {
      subject: 'Cannot sign in after password reset',
      description: 'The reset email never arrives. I checked spam.',
      requesterEmail: 'jordan@test.local',
      priority: 'high',
      category: 'account',
    },
  });
  assert.equal(response.status, 201);
  const ticket = response.json.data;
  assert.match(ticket.ref, /^T-\d+$/);
  assert.equal(ticket.status, 'new');
  assert.ok(ticket.sla.response.dueAt);
  assert.ok(ticket.sla.resolution.dueAt);

  // A second ticket for a different requester must not leak to Jordan.
  response = await call('POST', '/api/v1/tickets', {
    jar: adminJar,
    csrf,
    body: {
      subject: 'Invoice copy for November',
      description: 'Please resend the November invoice.',
      requesterEmail: 'priya@test.local',
      priority: 'normal',
      category: 'billing',
    },
  });
  assert.equal(response.status, 201);

  // CSRF is mandatory on writes.
  response = await call('POST', '/api/v1/tickets', {
    jar: adminJar,
    body: {
      subject: 'No token',
      description: 'Should fail.',
      requesterEmail: 'jordan@test.local',
    },
  });
  assert.equal(response.status, 403);
  assert.equal(response.json.error.code, 'csrf_failed');

  // Anonymous access is rejected on protected reads.
  response = await call('GET', '/api/v1/tickets', { jar: new Jar() });
  assert.equal(response.status, 401);

  // Customer sign-in and scoping.
  const customerJar = new Jar();
  response = await call('GET', '/api/v1/bootstrap', { jar: customerJar });
  const customerPre = response.json.data.csrfToken;
  response = await call('POST', '/api/v1/login', {
    jar: customerJar,
    csrf: customerPre,
    body: { email: 'jordan@test.local', password: 'customer-password-123' },
  });
  assert.equal(response.status, 200);
  const customerCsrf = response.json.data.csrfToken;

  response = await call('GET', '/api/v1/tickets', { jar: customerJar });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.total, 1);
  assert.equal(response.json.data.tickets[0].requester.email, 'jordan@test.local');

  response = await call('GET', '/api/v1/settings/users', { jar: customerJar });
  assert.equal(response.status, 403);

  response = await call('PATCH', `/api/v1/tickets/${ticket.id}`, {
    jar: customerJar,
    csrf: customerCsrf,
    body: { priority: 'urgent' },
  });
  assert.equal(response.status, 403);

  // Customer reply.
  response = await call('POST', `/api/v1/tickets/${ticket.id}/messages`, {
    jar: customerJar,
    csrf: customerCsrf,
    body: { body: 'Still broken — I need this today.' },
  });
  assert.equal(response.status, 201);

  // Agent reply records the first response and meets the response SLA.
  response = await call('POST', `/api/v1/tickets/${ticket.id}/messages`, {
    jar: adminJar,
    csrf,
    body: { body: 'I can help. I have reset the invitation on our side.', visibility: 'public' },
  });
  assert.equal(response.status, 201);

  response = await call('GET', `/api/v1/tickets/${ticket.id}`, { jar: adminJar });
  assert.ok(response.json.data.firstResponseAt);
  assert.equal(response.json.data.sla.response.state, 'met');

  // Internal notes are staff-only.
  response = await call('POST', `/api/v1/tickets/${ticket.id}/messages`, {
    jar: adminJar,
    csrf,
    body: { body: 'Internal: mail filter rejected the reset email.', visibility: 'internal' },
  });
  assert.equal(response.status, 201);

  // Attachments on internal notes are not downloadable by the customer.
  response = await call('POST', '/api/v1/uploads', {
    jar: adminJar,
    csrf,
    body: {
      ticketId: ticket.id,
      filename: 'internal-secret.txt',
      contentType: 'text/plain',
      dataBase64: Buffer.from('internal secret bytes').toString('base64'),
    },
  });
  assert.equal(response.status, 201);
  const internalAttachment = response.json.data;
  response = await call('POST', `/api/v1/tickets/${ticket.id}/messages`, {
    jar: adminJar,
    csrf,
    body: { body: 'Note with attachment.', visibility: 'internal', attachments: [internalAttachment.id] },
  });
  assert.equal(response.status, 201);
  response = await call('GET', `/api/v1/uploads/${internalAttachment.id}`, { jar: customerJar });
  assert.equal(response.status, 404, 'customer downloaded an internal-note attachment');
  response = await call('GET', `/api/v1/uploads/${internalAttachment.id}`, { jar: adminJar });
  assert.equal(response.status, 200);
  assert.match(response.text, /internal secret bytes/);

  response = await call('GET', `/api/v1/tickets/${ticket.id}`, { jar: customerJar });
  assert.equal(response.json.data.messages.some((message) => message.visibility === 'internal'), false);
  assert.equal(response.json.data.timeline.length, 0);
  assert.equal(
    String(response.json.data.lastMessagePreview || '').includes('Internal:'),
    false,
    'internal note leaked through lastMessagePreview',
  );

  // Pending status pauses the SLA; a customer reply reopens and resumes it.
  response = await call('PATCH', `/api/v1/tickets/${ticket.id}`, {
    jar: adminJar,
    csrf,
    body: { status: 'pending_customer' },
  });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.sla.paused, true);

  response = await call('POST', `/api/v1/tickets/${ticket.id}/messages`, {
    jar: customerJar,
    csrf: customerCsrf,
    body: { body: 'That worked, but the link expired. Can you resend?' },
  });
  assert.equal(response.status, 201);
  response = await call('GET', `/api/v1/tickets/${ticket.id}`, { jar: adminJar });
  assert.equal(response.json.data.status, 'open');
  assert.equal(response.json.data.sla.paused, false);

  // Resolve and rate.
  response = await call('POST', `/api/v1/tickets/${ticket.id}/resolve`, {
    jar: adminJar,
    csrf,
    body: { resolutionType: 'solved', note: 'Invitation resent and confirmed.' },
  });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.status, 'resolved');
  assert.ok(response.json.data.resolvedAt);

  response = await call('GET', `/api/v1/tickets/${ticket.id}`, { jar: customerJar });
  assert.equal(response.json.data.status, 'resolved');
  assert.equal(response.json.data.resolution?.note, undefined, 'resolution note leaked to customer');

  response = await call('POST', `/api/v1/tickets/${ticket.id}/satisfaction`, {
    jar: customerJar,
    csrf: customerCsrf,
    body: { score: 5, comment: 'Fast and clear.' },
  });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.score, 5);

  // Reports reflect the flow.
  response = await call('GET', '/api/v1/reports/overview?range=30d', { jar: adminJar });
  assert.equal(response.status, 200);
  assert.ok(response.json.data.kpis.created >= 2);
  assert.equal(response.json.data.kpis.csatPercent, 100);
  assert.ok(Array.isArray(response.json.data.series));

  // Knowledge base: staff publishes, anonymous reads.
  response = await call('POST', '/api/v1/kb/articles', {
    jar: adminJar,
    csrf,
    body: {
      title: 'Reset your password',
      body: 'Open the sign-in page, choose Forgot password, and follow the emailed link within 60 minutes.',
      status: 'published',
      access: 'public',
    },
  });
  assert.equal(response.status, 201);
  const article = response.json.data.article;

  response = await call('GET', `/api/v1/kb/articles/${article.slug}`, { jar: new Jar() });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.article.title, 'Reset your password');

  response = await call('GET', '/api/v1/kb/suggest?q=password', { jar: new Jar() });
  assert.equal(response.status, 200);
  assert.ok(response.json.data.articles.length >= 1);

  // Saved replies render ticket variables.
  response = await call('POST', '/api/v1/saved-replies', {
    jar: adminJar,
    csrf,
    body: { title: 'Acknowledge', body: 'Hi {{requester.first_name}}, we are on {{ticket.ref}}.', shared: true },
  });
  assert.equal(response.status, 201);
  const reply = response.json.data.reply;
  response = await call('GET', `/api/v1/saved-replies/${reply.id}/render?ticket=${ticket.id}`, {
    jar: adminJar,
  });
  assert.equal(response.status, 200);
  assert.match(response.json.data.body, /Hi Jordan/);
  assert.match(response.json.data.body, new RegExp(ticket.ref));

  // CSV export is admin-only.
  response = await call('GET', '/api/v1/tickets/export.csv', { jar: adminJar });
  assert.equal(response.status, 200);
  assert.match(response.text, /ref,subject/);
  assert.match(response.text, /T-\d+/);

  response = await call('GET', '/api/v1/tickets/export.csv', { jar: customerJar });
  assert.equal(response.status, 403);

  // Views, SLA policy and assignment rules round-trip.
  response = await call('GET', '/api/v1/views', { jar: adminJar });
  assert.equal(response.status, 200);
  assert.ok(response.json.data.views.length >= 4);

  response = await call('GET', '/api/v1/settings/sla', { jar: adminJar });
  assert.equal(response.status, 200);
  assert.equal(response.json.data.policies[0].isDefault, true);

  response = await call('POST', '/api/v1/settings/assignment-rules', {
    jar: adminJar,
    csrf,
    body: { name: 'Billing keyword', match: { subjectContains: 'invoice' }, action: { setPriority: 'high' } },
  });
  assert.equal(response.status, 201);

  // Audit records the mutations.
  response = await call('GET', '/api/v1/settings/audit?action=ticket.created&limit=10', { jar: adminJar });
  assert.equal(response.status, 200);
  assert.ok(response.json.data.entries.some((entry) => entry.action === 'ticket.created'));

  // Logout invalidates the session.
  response = await call('POST', '/api/v1/logout', { jar: adminJar, csrf });
  assert.equal(response.status, 200);
  response = await call('GET', '/api/v1/meta', { jar: adminJar });
  assert.equal(response.status, 401);
});

test('login rate limiting returns 429', async (t) => {
  const app = await start();
  t.after(() => app.close());
  const call = client(app.base);
  const jar = new Jar();
  const response = await call('GET', '/api/v1/bootstrap', { jar });
  const csrf = response.json.data.csrfToken;
  let last;
  for (let attempt = 0; attempt < 9; attempt += 1) {
    last = await call('POST', '/api/v1/login', {
      jar,
      csrf,
      body: { email: 'nobody@test.local', password: 'wrong-password' },
    });
  }
  assert.equal(last.status, 429);
  assert.equal(last.json.error.code, 'rate_limited');
});
