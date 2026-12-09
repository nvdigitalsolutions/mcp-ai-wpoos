// SPDX-License-Identifier: MIT
/**
 * @fileoverview Store tests: atomic persistence, corruption handling and numbering.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { createStore, emptyState, nextTicketNumber } from '../src/server/store.mjs';
import { loadConfig } from '../src/server/config.mjs';

async function tempConfig() {
  const dir = await mkdtemp(join(tmpdir(), 'nvoos-hd-store-'));
  const config = loadConfig(
    {
      NODE_ENV: 'test',
      NVOOS_HELPDESK_DEMO: '0',
      NVOOS_HELPDESK_DATA_DIR: dir,
    },
    { root: process.cwd() },
  );
  return { dir, config };
}

test('empty state contains a default SLA policy and built-in views', () => {
  const state = emptyState();
  assert.equal(state.users.length, 0);
  assert.equal(state.slaPolicies.length, 1);
  assert.equal(state.slaPolicies[0].isDefault, true);
  assert.ok(state.views.length >= 4);
});

test('store persists mutations atomically and reloads', async () => {
  const { dir, config } = await tempConfig();
  try {
    const store = await createStore({ config });
    store.mutate((state) => {
      state.meta.workspaceName = 'Persisted';
      state.users.push({ id: 'usr_1', name: 'A', email: 'a@example.com', role: 'admin' });
    });
    await store.flush();
    await store.close();

    const text = await readFile(join(dir, 'store.json'), 'utf8');
    assert.match(text, /Persisted/);

    const reloaded = await createStore({ config });
    assert.equal(reloaded.state.meta.workspaceName, 'Persisted');
    assert.equal(reloaded.state.users.length, 1);
    await reloaded.close();
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});

test('ticket numbering increments monotonically', async () => {
  const { dir, config } = await tempConfig();
  try {
    const store = await createStore({ config });
    const first = store.mutate((state) => nextTicketNumber(state));
    const second = store.mutate((state) => nextTicketNumber(state));
    assert.equal(second, first + 1);
    await store.close();
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});

test('a corrupt store fails closed instead of silently resetting', async () => {
  const { dir, config } = await tempConfig();
  try {
    await writeFile(join(dir, 'store.json'), '{not json', 'utf8');
    await assert.rejects(() => createStore({ config }), /Cannot read helpdesk data/);
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});
