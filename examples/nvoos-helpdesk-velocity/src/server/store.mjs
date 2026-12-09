// SPDX-License-Identifier: MIT
/**
 * @fileoverview JSON-file persistence with atomic writes and write coalescing.
 *
 * Scale posture: this is intentionally a single-process, in-memory store for
 * a reference-quality self-hosted helpdesk (thousands of tickets). The API is
 * mutation-oriented so it can be swapped for SQLite/Postgres without touching
 * route code. Run exactly one Node process per data directory.
 */

import { mkdir, open, readFile, rename, unlink } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { defaultPolicy } from './sla.mjs';
import { nowIso } from './util.mjs';

export const SCHEMA_VERSION = 1;

function builtinViews() {
  return [
    {
      id: 'view_unassigned',
      name: 'Unassigned',
      ownerId: null,
      shared: true,
      builtin: true,
      filters: { assignee: 'unassigned', status: ['new', 'open', 'pending_customer', 'pending_third_party'] },
      order: 10,
      createdAt: nowIso(),
    },
    {
      id: 'view_urgent',
      name: 'Urgent & high',
      ownerId: null,
      shared: true,
      builtin: true,
      filters: { priority: ['urgent', 'high'], status: ['new', 'open', 'pending_customer', 'pending_third_party'] },
      order: 20,
      createdAt: nowIso(),
    },
    {
      id: 'view_sla_risk',
      name: 'SLA at risk',
      ownerId: null,
      shared: true,
      builtin: true,
      filters: { sla: ['at_risk', 'breached'] },
      order: 30,
      createdAt: nowIso(),
    },
    {
      id: 'view_waiting',
      name: 'Waiting on customer',
      ownerId: null,
      shared: true,
      builtin: true,
      filters: { status: ['pending_customer'] },
      order: 40,
      createdAt: nowIso(),
    },
  ];
}

export function emptyState() {
  return {
    meta: {
      schemaVersion: SCHEMA_VERSION,
      createdAt: nowIso(),
      bootstrapped: false,
      lastTicketNumber: 1000,
      workspaceName: 'NV oOS Helpdesk',
    },
    users: [],
    sessions: [],
    teams: [],
    tickets: [],
    messages: [],
    attachments: [],
    categories: [],
    articles: [],
    savedReplies: [],
    assignmentRules: [],
    slaPolicies: [defaultPolicy()],
    views: builtinViews(),
    audit: [],
    events: [],
    counters: { audit: 0, event: 0 },
  };
}

const ARRAY_KEYS = [
  'users',
  'sessions',
  'teams',
  'tickets',
  'messages',
  'attachments',
  'categories',
  'articles',
  'savedReplies',
  'assignmentRules',
  'slaPolicies',
  'views',
  'audit',
  'events',
];

function normalizeState(raw) {
  if (!raw || typeof raw !== 'object') throw new Error('Store file is not a JSON object.');
  for (const key of ARRAY_KEYS) {
    if (!Array.isArray(raw[key])) raw[key] = [];
  }
  if (!raw.meta || typeof raw.meta !== 'object') raw.meta = emptyState().meta;
  raw.meta.schemaVersion = SCHEMA_VERSION;
  if (!raw.meta.lastTicketNumber) raw.meta.lastTicketNumber = 1000;
  if (!raw.counters) raw.counters = { audit: 0, event: 0 };
  if (!raw.slaPolicies.length) raw.slaPolicies.push(defaultPolicy());
  return raw;
}

/**
 * @param {object} options
 * @param {object} options.config
 * @param {(state: object) => void} [options.seed] demo seeder
 */
export async function createStore({ config, seed }) {
  const dataDir = config.dataDir;
  const file = join(dataDir, 'store.json');
  const uploadsDir = join(dataDir, 'uploads');
  await mkdir(dataDir, { recursive: true, mode: 0o700 });
  await mkdir(uploadsDir, { recursive: true, mode: 0o700 });

  let state;
  try {
    const text = await readFile(file, 'utf8');
    state = normalizeState(JSON.parse(text));
  } catch (error) {
    if (error && error.code !== 'ENOENT') {
      // Fail closed: silently replacing a corrupt helpdesk database would
      // destroy customer history. Operators can move the file aside to
      // bootstrap a fresh workspace.
      throw new Error(
        `Cannot read helpdesk data at ${file}: ${error.message}. ` +
          'Move or restore the file before starting the app.',
      );
    }
    state = emptyState();
    if (config.demo && typeof seed === 'function') {
      seed(state, config);
    }
    state.meta.bootstrapped = true;
  }

  let dirtyVersion = 0;
  let writtenVersion = 0;
  let writing = false;
  let timer = null;
  let closed = false;
  let writeCounter = 0;

  const store = {
    file,
    dataDir,
    uploadsDir,
    get state() {
      return state;
    },
    mutate(fn) {
      const result = fn(state);
      dirtyVersion += 1;
      schedule();
      return result;
    },
    stats() {
      return {
        tickets: state.tickets.length,
        users: state.users.length,
        messages: state.messages.length,
        articles: state.articles.length,
        dirty: dirtyVersion !== writtenVersion,
        schemaVersion: state.meta.schemaVersion,
      };
    },
    async flush() {
      if (timer) {
        clearTimeout(timer);
        timer = null;
      }
      await persist();
    },
    async close() {
      closed = true;
      if (timer) {
        clearTimeout(timer);
        timer = null;
      }
      await persist();
    },
  };

  function schedule() {
    if (closed || timer) return;
    timer = setTimeout(() => {
      timer = null;
      // Persistence failures are logged inside persist(); swallow the
      // rejected promise here so a transient disk error does not surface as
      // an unhandled rejection. The store stays dirty and retries.
      void persist().catch(() => {});
    }, 120);
    if (typeof timer.unref === 'function') timer.unref();
  }

  async function persist() {
    if (writing) {
      schedule();
      return;
    }
    if (writtenVersion === dirtyVersion) return;
    writing = true;
    const version = dirtyVersion;
    const temporary = `${file}.${process.pid}.${writeCounter++}.tmp`;
    try {
      const payload = `${JSON.stringify(state)}\n`;
      const handle = await open(temporary, 'w', 0o600);
      try {
        await handle.writeFile(payload, 'utf8');
        await handle.sync();
      } finally {
        await handle.close();
      }
      await rename(temporary, file);
      writtenVersion = version;
    } catch (error) {
      try {
        await unlink(temporary);
      } catch {
        /* best effort */
      }
      // Surface persistence failures: a helpdesk that cannot save is down.
      console.error(
        JSON.stringify({
          level: 'error',
          event: 'store.persist_failed',
          file,
          message: error instanceof Error ? error.message : String(error),
        }),
      );
      throw error;
    } finally {
      writing = false;
      if (!closed && dirtyVersion !== writtenVersion) schedule();
    }
  }

  return store;
}

/** Next display number for a ticket (atomic within the single process). */
export function nextTicketNumber(state) {
  state.meta.lastTicketNumber = Number(state.meta.lastTicketNumber || 1000) + 1;
  return state.meta.lastTicketNumber;
}
