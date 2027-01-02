// SPDX-License-Identifier: MIT
/**
 * @fileoverview Cross-link tests: explicit evidence only — path mentions in
 * proposals and skills, `Proposal NNN` citations in an artifact's own files.
 * No fuzzy name matching; shared or container paths never link.
 */

import assert from 'node:assert/strict';
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { test } from 'node:test';

import {
  applyCrossLinks,
  collectCrossLinks,
  ownCitationFiles,
  pathMentionMatcher,
  pathVariants,
} from '../lib/cross-links.mjs';

test('pathVariants adds the folder spelling for SKILL.md and .agent.md files', () => {
  assert.deepEqual(pathVariants({ path: '.agents/skills/foo/SKILL.md' }), ['.agents/skills/foo/SKILL.md', '.agents/skills/foo']);
  assert.deepEqual(pathVariants({ path: '.github/agents/acp.agent.md' }), ['.github/agents/acp.agent.md', '.github/agents/acp']);
  assert.deepEqual(pathVariants({ path: 'examples/nvoos-dictate' }), ['examples/nvoos-dictate']);
  assert.deepEqual(pathVariants({}), []);
});

test('pathMentionMatcher is bounded at both ends', () => {
  const re = pathMentionMatcher('examples/demo');
  assert.ok(re.test('See `examples/demo` for the app.'), 'a bare mention links');
  assert.ok(re.test('See examples/demo/README.md.'), 'a file inside the folder names the node');
  assert.ok(!re.test('Uses my-examples/demo.'), 'a longer leading segment does not match');
  assert.ok(!re.test('Uses examples/demo-tools.'), 'a longer trailing slug does not match');
  assert.ok(!re.test('Uses addons/examples/demo.'), 'a path mid-path does not match');
});

test('ownCitationFiles reads entry files only, never a folder scan', () => {
  assert.deepEqual(ownCitationFiles({ type: 'skill', path: '.agents/skills/foo/SKILL.md' }), ['.agents/skills/foo/SKILL.md']);
  assert.ok(ownCitationFiles({ type: 'example', path: 'examples/demo' }).includes('examples/demo/README.md'));
  assert.ok(ownCitationFiles({ type: 'package', path: 'packages/demo' }).includes('packages/demo/package.json'));
  assert.deepEqual(ownCitationFiles({ type: 'proposal', path: 'docs/project/proposals/001-x.md' }), []);
});

test('applyCrossLinks sets direction and type by node kind and skips missing nodes', () => {
  const facts = {
    nodes: [
      { id: 'proposal:129', type: 'proposal', label: '129 · Demo' },
      { id: 'proposal:130', type: 'proposal', label: '130 · Other' },
      { id: 'skill:tester', type: 'skill', label: 'Tester' },
      { id: 'skill:peer', type: 'skill', label: 'Peer' },
      { id: 'example:demo', type: 'example', label: 'Demo' },
      { id: 'agent:acp', type: 'agent', label: 'ACP' },
      { id: 'toolkit:alpha', type: 'toolkit', label: 'Alpha' },
    ],
    edges: [],
  };
  applyCrossLinks(facts, {
    links: {
      mentions: new Map([
        ['proposal:129', new Set(['skill:tester', 'example:demo', 'agent:acp', 'example:ghost'])],
        ['skill:tester', new Set(['skill:peer', 'example:demo', 'toolkit:alpha'])],
      ]),
      citations: new Map([
        ['skill:tester', new Set(['130', '999'])],
        ['example:demo', new Set(['129'])],
      ]),
    },
  });
  const has = (source, target, type) => facts.edges.some((edge) => edge.source === source && edge.target === target && edge.type === type);

  assert.ok(has('skill:tester', 'proposal:129', 'documents'), 'a proposal naming a skill makes the skill document it');
  assert.ok(has('example:demo', 'proposal:129', 'implements'), 'a proposal naming an example makes the example implement it');
  assert.ok(has('agent:acp', 'proposal:129', 'implements'));
  assert.ok(has('skill:tester', 'proposal:130', 'documents'), 'a skill citation is documented');
  assert.ok(has('skill:tester', 'skill:peer', 'related_to'), 'two skills naming each other are related');
  assert.ok(has('skill:tester', 'example:demo', 'documents'), 'a skill naming an artifact documents it');
  assert.ok(has('skill:tester', 'toolkit:alpha', 'documents'));
  assert.ok(!facts.edges.some((edge) => edge.target === 'proposal:999'), 'missing proposals are never referenced');
  assert.ok(!facts.edges.some((edge) => edge.target === 'example:ghost'), 'missing nodes are never referenced');
});

test('collectCrossLinks reads proposal paths, skill paths and artifact citations', async (t) => {
  const root = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-cross-'));
  t.after(() => rm(root, { recursive: true, force: true }));

  const proposals = path.join(root, 'docs', 'project', 'proposals');
  await mkdir(proposals, { recursive: true });
  await writeFile(
    path.join(proposals, '129-demo-proposal.md'),
    [
      'Ships `examples/demo` and `.agents/skills/tester/SKILL.md`.',
      'The Pro folder `addons/pro/includes/tools/alpha` is generic; `addons/foo` is specific.',
      'Lookalikes: `my-examples/demo`, `examples/demo-tools`, `addons/foo-bar` must not link.',
    ].join('\n')
  );
  await writeFile(path.join(proposals, '130-other-proposal.md'), 'Nothing to see here.\n');

  const skillDir = path.join(root, '.agents', 'skills', 'tester');
  await mkdir(skillDir, { recursive: true });
  await writeFile(
    path.join(skillDir, 'SKILL.md'),
    'Derived from Proposal 129 and the alpha toolkit `addons/pro/includes/tools/alpha/`.\nSee `.agents/skills/peer/SKILL.md`.\n'
  );
  await mkdir(path.join(root, '.github', 'agents'), { recursive: true });
  await writeFile(path.join(root, '.github', 'agents', 'acp.agent.md'), 'Built from Proposal 130.\n');

  await mkdir(path.join(root, 'examples', 'demo'), { recursive: true });
  await writeFile(path.join(root, 'examples', 'demo', 'README.md'), 'Built from Proposal 130.\n');
  await mkdir(path.join(root, 'addons', 'foo'), { recursive: true });
  await writeFile(path.join(root, 'addons', 'foo', 'README.md'), 'No citations.\n');

  const nodes = [
    { id: 'proposal:129', type: 'proposal', path: 'docs/project/proposals/129-demo-proposal.md' },
    { id: 'proposal:130', type: 'proposal', path: 'docs/project/proposals/130-other-proposal.md' },
    { id: 'skill:tester', type: 'skill', path: '.agents/skills/tester/SKILL.md' },
    { id: 'skill:peer', type: 'skill', path: '.agents/skills/peer/SKILL.md' },
    { id: 'agent:acp', type: 'agent', path: '.github/agents/acp.agent.md' },
    { id: 'example:demo', type: 'example', path: 'examples/demo' },
    { id: 'addon:foo', type: 'addon', path: 'addons/foo' },
    { id: 'addon:pro', type: 'addon', path: 'addons/pro' },
    { id: 'listing:foo', type: 'listing', path: 'addons/foo' },
    { id: 'toolkit:alpha', type: 'toolkit', path: 'addons/pro/includes/tools/alpha' },
  ];

  const links = await collectCrossLinks(root, { nodes });
  const mentioned = (source) => [...(links.mentions.get(source) || [])].sort();

  assert.deepEqual(mentioned('proposal:129'), ['addon:foo', 'example:demo', 'skill:tester']);
  assert.equal(links.mentions.has('proposal:130'), false, 'a proposal with no path mentions links nothing');
  assert.deepEqual(mentioned('skill:tester'), ['skill:peer', 'toolkit:alpha']);
  assert.equal(links.mentions.has('skill:peer'), false, 'a skill file that does not exist is not a source');

  assert.deepEqual([...(links.citations.get('skill:tester') || [])].sort(), ['129']);
  assert.deepEqual([...(links.citations.get('example:demo') || [])].sort(), ['130']);
  assert.deepEqual([...(links.citations.get('agent:acp') || [])].sort(), ['130']);
  assert.equal(links.citations.has('addon:foo'), false);

  // Containers and duplicate paths are never mention targets.
  const allTargets = new Set([...links.mentions.values()].flatMap((set) => [...set]));
  assert.ok(!allTargets.has('addon:pro'), 'the Pro add-on container is never linked by path mention');
  assert.ok(!allTargets.has('listing:foo'), 'a listing sharing its addon folder path is skipped');
  assert.ok(!allTargets.has('proposal:129'), 'proposals are not path-mention targets');
});
