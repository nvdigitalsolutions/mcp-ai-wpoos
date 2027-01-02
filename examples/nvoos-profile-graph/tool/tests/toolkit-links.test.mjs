// SPDX-License-Identifier: MIT
/**
 * @fileoverview Toolkit link tests: explicit evidence only — the folder's own
 * container (addon/repo) and proposal references (path mention or `Proposal
 * NNN` citation). No fuzzy name matching.
 */

import assert from 'node:assert/strict';
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';

import { applyToolkitLinks, collectToolkitLinks, proposalNumbersInText, toolkitSlugsInText } from '../lib/toolkit-links.mjs';

test('toolkitSlugsInText reads Pro folder paths and ignores lookalikes', () => {
  const text = [
    'Tools live in `addons/pro/includes/tools/crm/` and `addons/pro/includes/tools/document-generation/class-*.php`.',
    'The base plugin is `includes/tools/` — not a Pro toolkit.',
  ].join('\n');
  assert.deepEqual([...toolkitSlugsInText(text)].sort(), ['crm', 'document-generation']);
  assert.equal(toolkitSlugsInText('addons/pro/includes/tools/').size, 0, 'a bare prefix links nothing');
});

test('proposalNumbersInText reads explicit citations only', () => {
  const text = 'Built from Proposal 129 and Proposal 194.\nSee also proposals.md and Proposal 42.';
  assert.deepEqual([...proposalNumbersInText(text)].sort(), ['129', '194']);
});

test('applyToolkitLinks wires toolkits to their container and cited proposals', () => {
  const nodes = [
    { id: 'addon:pro', type: 'addon', label: 'NV oOS - Pro Add-on' },
    { id: 'repo:mcp-ai-wpoos', type: 'repo', label: 'mcp-ai-wpoos' },
    { id: 'toolkit:crm', type: 'toolkit', label: 'Crm', path: 'addons/pro/includes/tools/crm' },
    { id: 'toolkit:base', type: 'toolkit', label: 'Base tools', path: 'includes/tools' },
    { id: 'proposal:129', type: 'proposal', label: '129 · CRM' },
    { id: 'proposal:194', type: 'proposal', label: '194 · CRM timeline' },
  ];
  const facts = { nodes, edges: [] };
  applyToolkitLinks(facts, { links: new Map([['crm', new Set(['129', '999'])]]) });
  const has = (source, target, type) => facts.edges.some((edge) => edge.source === source && edge.target === target && edge.type === type);

  assert.ok(has('toolkit:crm', 'addon:pro', 'belongs_to'), 'a Pro toolkit belongs to the Pro add-on');
  assert.ok(has('toolkit:base', 'repo:mcp-ai-wpoos', 'belongs_to'), 'the base toolkit belongs to the monorepo');
  assert.ok(has('toolkit:crm', 'proposal:129', 'implements'), 'an explicit proposal citation links');
  assert.ok(!facts.edges.some((edge) => edge.target === 'proposal:999'), 'missing proposals are never referenced');
  assert.equal(facts.edges.length, 3);
});

test('applyToolkitLinks skips missing containers and is deterministic', () => {
  const nodes = [
    { id: 'toolkit:crm', type: 'toolkit', label: 'Crm', path: 'addons/pro/includes/tools/crm' },
    { id: 'proposal:129', type: 'proposal', label: '129 · CRM' },
  ];
  const facts = applyToolkitLinks({ nodes, edges: [] });
  assert.equal(facts.edges.length, 0, 'no addon/repo node means no dangling edge');

  const withLinks = { nodes, edges: [] };
  applyToolkitLinks(withLinks, { links: new Map([['crm', new Set(['129'])]]), addonId: 'addon:missing' });
  assert.deepEqual(withLinks.edges, [{ source: 'toolkit:crm', target: 'proposal:129', type: 'implements' }]);
});

test('collectToolkitLinks reads proposal paths and toolkit citations', async (t) => {
  const root = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-links-'));
  t.after(() => rm(root, { recursive: true, force: true }));

  const proposals = path.join(root, 'docs', 'project', 'proposals');
  await mkdir(proposals, { recursive: true });
  await writeFile(path.join(proposals, '129-crm-proposal.md'), 'Toolkit: addons/pro/includes/tools/crm and addons/pro/includes/tools/ghost.\n');
  await writeFile(path.join(proposals, '194-crm-timeline-proposal.md'), 'No toolkit path here, only Proposal 129.\n');
  await writeFile(path.join(proposals, 'README.md'), 'addons/pro/includes/tools/crm — not a proposal, ignored.\n');

  const crm = path.join(root, 'addons', 'pro', 'includes', 'tools', 'crm');
  await mkdir(path.join(crm, 'nested'), { recursive: true });
  await writeFile(path.join(crm, 'README.md'), 'Timeline built from Proposal 194.\n');
  await writeFile(path.join(crm, 'nested', 'class-tool.php'), "<?php\n// Proposal 777 and Proposal 194 phase P1.\n");

  const links = await collectToolkitLinks(root, { toolkitSlugs: ['crm'], proposalNumbers: ['129', '194'] });
  assert.deepEqual([...links.get('crm')].sort(), ['129', '194'], 'both evidence directions merge; unknown proposal numbers are dropped');
  assert.equal(links.has('ghost'), false, 'toolkits outside the build are ignored');
});
