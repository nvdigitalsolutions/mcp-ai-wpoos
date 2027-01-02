// SPDX-License-Identifier: MIT
/**
 * @fileoverview README-block tests for Proposal 236: the fenced block is the
 * only text `sync-profile.mjs` may touch, and applying it twice is a no-op.
 */

import assert from 'node:assert/strict';
import { mkdir, mkdtemp, readFile, rm, stat, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { test } from 'node:test';

import { applyBlock, applyFlowBlock, buildBlock, buildFlowBlock, copySources } from '../sync-profile.mjs';

const START = '<!-- nvoos-graph:start -->';
const END = '<!-- nvoos-graph:end -->';
const FLOW_START = '<!-- nvoos-flow:start -->';
const FLOW_END = '<!-- nvoos-flow:end -->';

const meta = {
  generated_at: '2027-01-01T06:05:00.000Z',
  source: { repo: 'nvdigitalsolutions/mcp-ai-wpoos', sha: '0123456789abcdef' },
  counts: { tools: 1632, skills: 103, proposals: 224, packages: 30, toolkits: 58, addons: 37, examples: 20, docs: 2529 },
};

function readme() {
  return [
    '# Hi, I am NV Digital Solutions',
    '',
    '## How we work',
    '',
    'Some text.',
    '',
    '## A strange portfolio',
    '',
    'Old portfolio text.',
    '',
  ].join('\n');
}

test('buildBlock points at the date-versioned SVG and the Pages explorer', () => {
  const block = buildBlock(meta, '2027-01-01');
  assert.ok(block.startsWith(START));
  assert.ok(block.endsWith(END));
  assert.ok(block.includes('![NV oOS living graph — 1,632 tools, 103 skills, 224 proposals, 30 packages, 58 toolkits, 37 addons, 20 examples, 2,529 docs](assets/graph/2027-01-01/ecosystem.svg)'));
  assert.ok(block.includes('](assets/graph/2027-01-01/ecosystem.svg)](https://nvdigitalsolutions.github.io/nvdigitalsolutions/ "Tip: middle-click or Ctrl/⌘-click to open in a new tab")'));
  assert.ok(block.includes('(https://nvdigitalsolutions.github.io/nvdigitalsolutions/ "Tip: middle-click or Ctrl/⌘-click to open in a new tab")'));
  assert.ok(block.includes('Rebuilt 2027-01-01 06:05 UTC'));
  assert.ok(block.includes('<code>nvdigitalsolutions/mcp-ai-wpoos@0123456</code>'));
});

test('buildBlock falls back to the ref when there is no commit sha', () => {
  const block = buildBlock({ ...meta, source: { repo: 'nvdigitalsolutions/mcp-ai-wpoos', ref: 'main' } }, '2027-01-01');
  assert.ok(block.includes('<code>nvdigitalsolutions/mcp-ai-wpoos@main</code>'));
});

test('applyBlock inserts the block before the portfolio heading', () => {
  const block = buildBlock(meta, '2027-01-01');
  const original = readme();
  const next = applyBlock(original, block);

  assert.ok(next.includes(block));
  assert.ok(next.indexOf(START) < next.indexOf('## A strange portfolio'));
  assert.ok(next.indexOf('## How we work') < next.indexOf(START));
  assert.ok(next.includes('Old portfolio text.'));
  assert.equal(next.split(START).length, 2, 'exactly one start marker');
  assert.equal(next.split(END).length, 2, 'exactly one end marker');
});

test('applyBlock is idempotent and replaces an existing block in place', () => {
  const first = buildBlock(meta, '2027-01-01');
  const once = applyBlock(readme(), first);
  assert.equal(applyBlock(once, first), once, 'second run changes nothing');

  const nextDay = buildBlock({ ...meta, generated_at: '2027-01-02T06:05:00.000Z' }, '2027-01-02');
  const twice = applyBlock(once, nextDay);
  assert.ok(twice.includes(nextDay));
  assert.ok(!twice.includes('2027-01-01/ecosystem.svg'));
  assert.equal(twice.split(START).length, 2);
  assert.equal(twice.split(END).length, 2);
  assert.ok(twice.indexOf(START) < twice.indexOf('## A strange portfolio'));
});

test('applyBlock honours a custom heading and appends when no heading matches', () => {
  const block = buildBlock(meta, '2027-01-01');
  const custom = applyBlock(readme(), block, '## How we work');
  assert.ok(custom.indexOf(START) < custom.indexOf('## How we work'));

  const headless = '# Just a title\n\nSome text.   \n\n';
  const appended = applyBlock(headless, block, '## Missing heading');
  assert.ok(appended.endsWith(`${block}\n`));
  assert.ok(appended.startsWith('# Just a title\n\nSome text.\n\n'));
});

const flowMeta = {
  ...meta,
  counts: { ...meta.counts, providers: 19 },
};

function flowReadme() {
  return [
    '# NV Digital Solutions',
    '',
    '## What we build',
    '',
    'It is built for people who run a business with no DevOps team.',
    '',
    '```mermaid',
    'flowchart LR',
    '    U[You] --> S[WordPress or Laravel]',
    '    S --> C[Chat + ACP + MCP endpoint]',
    '```',
    '',
    '**The stack, honestly:** PHP 8.1+ · Laravel 12.',
    '',
  ].join('\n');
}

test('buildFlowBlock points at the date-versioned flow SVG and the measured counts', () => {
  const block = buildFlowBlock(flowMeta, '2027-01-01');
  assert.ok(block.startsWith(FLOW_START));
  assert.ok(block.endsWith(FLOW_END));
  assert.ok(block.includes('](assets/graph/2027-01-01/flow.svg)'));
  assert.ok(
    block.includes('[![NV oOS request flow — '),
    'the flow panel is an image, not a link'
  );
  assert.ok(
    block.includes(
      '](assets/graph/2027-01-01/flow.svg)](https://github.com/nvdigitalsolutions/mcp-ai-wpoos "Tip: middle-click or Ctrl/⌘-click to open in a new tab")'
    ),
    'the flow image links to the NV oOS repository'
  );
  assert.ok(block.includes('19 model providers'));
  assert.ok(block.includes('1,632 tools'));
  assert.ok(block.includes('Rebuilt 2027-01-01 06:05 UTC'));
  assert.ok(block.includes('every number measured from the repository'));
});

test('applyFlowBlock replaces the Mermaid sketch in place and keeps its neighbours', () => {
  const block = buildFlowBlock(flowMeta, '2027-01-01');
  const original = flowReadme();
  const next = applyFlowBlock(original, block);

  assert.ok(next.includes(block));
  assert.ok(!next.includes('```mermaid'), 'the Mermaid sketch is replaced');
  assert.ok(next.includes('It is built for people who run a business with no DevOps team.'));
  assert.ok(next.includes('**The stack, honestly:** PHP 8.1+ · Laravel 12.'));
  assert.ok(next.indexOf(FLOW_START) < next.indexOf('**The stack, honestly:**'));
  assert.equal(next.split(FLOW_START).length, 2, 'exactly one start marker');
  assert.equal(next.split(FLOW_END).length, 2, 'exactly one end marker');
});

test('applyFlowBlock is idempotent and replaces an existing block in place', () => {
  const first = buildFlowBlock(flowMeta, '2027-01-01');
  const once = applyFlowBlock(flowReadme(), first);
  assert.equal(applyFlowBlock(once, first), once, 'second run changes nothing');

  const nextDay = buildFlowBlock({ ...flowMeta, generated_at: '2027-01-02T06:05:00.000Z' }, '2027-01-02');
  const twice = applyFlowBlock(once, nextDay);
  assert.ok(twice.includes(nextDay));
  assert.ok(!twice.includes('2027-01-01/flow.svg'));
  assert.equal(twice.split(FLOW_START).length, 2);
  assert.equal(twice.split(FLOW_END).length, 2);
});

test('applyFlowBlock inserts before the stack line when no Mermaid sketch exists', () => {
  const block = buildFlowBlock(flowMeta, '2027-01-01');
  const withoutMermaid = flowReadme().replace(/```mermaid[\s\S]*?```\n\n/, '');
  const next = applyFlowBlock(withoutMermaid, block);

  assert.ok(next.includes(block));
  assert.ok(next.indexOf(FLOW_START) < next.indexOf('**The stack, honestly:**'));
  assert.ok(next.includes('It is built for people who run a business with no DevOps team.'));

  const headless = '# Just a title\n\nSome text.\n';
  assert.equal(applyFlowBlock(headless, block), headless, 'no anchor, no change');
});

async function makeSyncFixture() {
  const root = await mkdtemp(path.join(tmpdir(), 'nvoos-profile-sync-'));
  const example = path.join(root, 'example');
  const files = {
    LICENSE: 'MIT License\n\nCopyright (c) 2027 NV Digital Solutions\n',
    'package.json': '{"name":"fixture"}\n',
    'package-lock.json': '{"lockfileVersion":3}\n',
    'tool/run.mjs': '// tool\n',
    'tool/node_modules/ignored/index.js': '// ignored\n',
    'site/index.html': '<!doctype html>\n',
    'site/package-lock.json': '{"lockfileVersion":3}\n',
    'site/node_modules/ignored/index.js': '// ignored\n',
    'site/dist/app.js': '// ignored\n',
    'site/public/data/graph.json': '{}\n',
    'profile/profile-graph.gitignore': 'node_modules/\n',
    'profile/.github/workflows/graph.yml': 'name: fixture\n',
  };
  for (const [relative, body] of Object.entries(files)) {
    const target = path.join(example, relative);
    await mkdir(path.dirname(target), { recursive: true });
    await writeFile(target, body, 'utf8');
  }
  return { root, example, profile: path.join(root, 'profile-repo') };
}

test('copySources installs the MIT LICENSE at the profile-repo root and inside profile-graph/', async () => {
  const { root, example, profile } = await makeSyncFixture();
  try {
    await copySources(profile, { exampleDir: example, toolDir: path.join(example, 'tool') });
    const licence = await readFile(path.join(example, 'LICENSE'), 'utf8');

    assert.equal(await readFile(path.join(profile, 'LICENSE'), 'utf8'), licence, 'root LICENSE');
    assert.equal(await readFile(path.join(profile, 'profile-graph', 'LICENSE'), 'utf8'), licence, 'mirrored package LICENSE');

    for (const relative of [
      'profile-graph/package.json',
      'profile-graph/package-lock.json',
      'profile-graph/tool/run.mjs',
      'profile-graph/site/index.html',
      'profile-graph/site/package-lock.json',
      'profile-graph/.gitignore',
      '.github/workflows/graph.yml',
    ]) {
      assert.ok((await stat(path.join(profile, relative))).isFile(), `${relative} copied`);
    }

    for (const excluded of [
      'profile-graph/tool/node_modules',
      'profile-graph/site/node_modules',
      'profile-graph/site/dist',
      'profile-graph/site/public',
    ]) {
      await assert.rejects(stat(path.join(profile, excluded)), `${excluded} not copied`);
    }
  } finally {
    await rm(root, { recursive: true, force: true });
  }
});
