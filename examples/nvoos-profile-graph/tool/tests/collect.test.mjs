// SPDX-License-Identifier: MIT
/**
 * @fileoverview Collector tests for Proposal 236 against the fixture tree in
 * tests/fixtures/mini-repo, plus git-history reads against a throwaway repo.
 */

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdir, mkdtemp, readdir, rm, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { test } from 'node:test';

import {
  birthForPath,
  collectAddons,
  collectAgents,
  collectBirthDates,
  collectDocAreas,
  collectExamples,
  collectGitHistory,
  collectListings,
  collectPackages,
  collectProposals,
  collectProviders,
  collectSkills,
  collectToolkits,
  humanize,
  moduleTitle,
  normalizeStatus,
  parseFrontmatter,
  parseProposalDate,
  parseProposalMonth,
  parseToolFile,
  proposalMetadata,
  readmeLead,
  relatedProposalNumbers,
  statsForPath,
  truncate,
  walk,
} from '../lib/collect.mjs';

const FIXTURE = path.join(path.dirname(fileURLToPath(import.meta.url)), 'fixtures', 'mini-repo');

function runGit(cwd, args, env = {}) {
  return execFileSync(
    'git',
    ['-C', cwd, '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.com', '-c', 'commit.gpgsign=false', ...args],
    { stdio: 'pipe', env: { ...process.env, ...env } }
  );
}

test('parseFrontmatter reads folded blocks, quotes and plain bodies', () => {
  const folded = parseFrontmatter(
    '---\nname: demo\ndescription: >\n  line one\n  line two\n---\n\nbody here\n'
  );
  assert.equal(folded.data.name, 'demo');
  assert.equal(folded.data.description, 'line one line two');
  assert.equal(folded.body.trim(), 'body here');

  const quoted = parseFrontmatter('---\nname: "He said \\"hi\\""\nother: \'single\'\n---\nbody');
  assert.equal(quoted.data.name, 'He said "hi"');
  assert.equal(quoted.data.other, 'single');
  assert.equal(quoted.body, 'body');

  const plain = parseFrontmatter('# Title\n\ntext');
  assert.deepEqual(plain.data, {});
  assert.equal(plain.body, '# Title\n\ntext');

  const unterminated = parseFrontmatter('---\nname: x\n');
  assert.deepEqual(unterminated.data, {});
});

test('parseToolFile extracts slug and name, and rejects non-tools', () => {
  const one = [
    "class WP_MCP_AI_Tool_Demo_One {",
    "\tpublic function get_slug() { return 'demo_one'; }",
    "\tpublic function get_name() { return __( 'Demo One', 'wp-mcp-ai' ); }",
    '}',
  ].join('\n');
  assert.deepEqual(parseToolFile(one, 'one.php'), { slug: 'demo_one', name: 'Demo One' });

  const slugOnly = "function get_slug() {\n\treturn 'demo-two';\n}";
  assert.deepEqual(parseToolFile(slugOnly, 'two.php'), { slug: 'demo-two', name: 'Demo Two' });

  assert.equal(parseToolFile('<?php class Not_A_Tool {}', 'helper.php'), null);
});

test('normalizeStatus maps proposal status lines to the five keys', () => {
  const cases = [
    ['Implemented (2026-12-01)', 'shipped'],
    ['Shipped', 'shipped'],
    ['Merged', 'shipped'],
    ['Partially implemented', 'partial'],
    ['In progress', 'in-progress'],
    ['Implementing', 'in-progress'],
    ['shipping in clusters', 'in-progress'],
    ['Proposed', 'proposed'],
    ['Awaiting review', 'proposed'],
    ['Research', 'proposed'],
    ['Proposed 2026-11-13. Not implemented.', 'proposed'],
    ['Draft', 'proposed'],
    ['', 'unknown'],
    ['Deferred (2026)', 'unknown'],
  ];
  for (const [raw, expected] of cases) {
    assert.equal(normalizeStatus(raw), expected, `normalizeStatus(${JSON.stringify(raw)})`);
  }
});

test('parseProposalDate reads ISO and named dates, rejecting invalid ones', () => {
  const cases = [
    ['**Date:** 2026-11-20', '2026-11-20'],
    ['September 24, 2026', '2026-09-24'],
    ['24 September 2026', '2026-09-24'],
    ['2026-13-40', ''],
    ['Drafted August 2026', ''],
    ['no date here', ''],
    ['', ''],
  ];
  for (const [raw, expected] of cases) {
    assert.equal(parseProposalDate(raw), expected, `parseProposalDate(${JSON.stringify(raw)})`);
  }
  assert.equal(parseProposalMonth('Drafted August 2026'), '2026-08');
  assert.equal(parseProposalMonth('2026-08'), '');
});

test('proposalMetadata reads bold, blockquote and table declarations', () => {
  const bold = proposalMetadata('# T\n\n- **Status:** Implemented\n- **Date:** 2026-11-20\n');
  assert.deepEqual(bold, { status: 'Implemented', date: '2026-11-20', month: '' });

  const quote = proposalMetadata('# T\n\n> **Status:** Partially implemented\n> **Created:** 2026-12-20\n');
  assert.deepEqual(quote, { status: 'Partially implemented', date: '2026-12-20', month: '' });

  const table = proposalMetadata('# T\n\n| Field | Value |\n| --- | --- |\n| **Status** | Proposed |\n| **Introduced** | Drafted August 2026 |\n');
  assert.deepEqual(table, { status: 'Proposed', date: '', month: '2026-08' });

  const inline = proposalMetadata('# T\n\n> Status: **Implemented** · Date: 2026-10-07\n');
  assert.equal(inline.status, 'Implemented · Date: 2026-10-07');
  assert.equal(inline.date, '2026-10-07');
});

test('relatedProposalNumbers reads only explicit declarations and honours the cap', () => {
  const known = new Set(['001', '002', '003', '004', '010', '011', '999']);
  const bodyOnly = '# T\n\nSee [proposal 002](./002-second-proposal-proposal.md) for detail.\n';
  assert.deepEqual(relatedProposalNumbers(bodyOnly, known), [], 'body links are not relations');

  const declared = [
    '# T',
    '',
    '**Related:** `010-queue.md`, [Proposal 011](./011-other.md)',
    '> See also: Proposal 001 (first), 003 (third), 004',
  ].join('\n');
  assert.deepEqual(relatedProposalNumbers(declared, known), ['010', '011', '001', '003', '004']);
  assert.deepEqual(relatedProposalNumbers(declared, known, 2), ['010', '011'], 'limit caps the list');

  const unknown = '**Related:** Proposal 777, 002';
  assert.deepEqual(relatedProposalNumbers(unknown, known), ['002'], 'unknown numbers are ignored');
});

test('humanize and truncate keep labels readable', () => {
  assert.equal(humanize('wp-plugin-bootstrap'), 'Wp Plugin Bootstrap');
  assert.equal(humanize(''), '');
  const long = truncate('word '.repeat(100), 40);
  assert.ok(long.length <= 40);
  assert.ok(long.endsWith('word…'));
  assert.equal(truncate('  short   text  '), 'short text');
});

test('collectSkills and collectAgents read frontmatter and paths', async () => {
  const skills = await collectSkills(FIXTURE);
  assert.equal(skills.length, 1);
  assert.deepEqual(skills[0], {
    id: 'skill:demo-skill',
    type: 'skill',
    label: 'Demo Skill',
    summary: 'A fixture skill that exercises folded frontmatter and keeps the em dash — intact.',
    path: '.agents/skills/demo-skill/SKILL.md',
  });

  const agents = await collectAgents(FIXTURE);
  assert.equal(agents.length, 1);
  assert.equal(agents[0].id, 'agent:demo-agent');
  assert.equal(agents[0].label, 'Demo Agent');
  assert.equal(agents[0].summary, 'Fixture agent with a quoted description.');
  assert.equal(agents[0].path, '.github/agents/demo-agent.agent.md');
});

test('collectPackages builds package nodes and only known depends_on edges', async () => {
  const { nodes, edges } = await collectPackages(FIXTURE);
  assert.deepEqual(nodes.map((node) => node.id), ['package:pkg-a', 'package:pkg-b']);
  assert.equal(nodes[0].label, 'pkg-a');
  assert.equal(nodes[0].metrics.package, '@nvdigitalsolutions/pkg-a');
  assert.equal(nodes[0].metrics.version, '1.2.3');
  assert.equal(nodes[0].path, 'packages/pkg-a');
  assert.deepEqual(edges, [{ source: 'package:pkg-a', target: 'package:pkg-b', type: 'depends_on' }]);
});

test('collectToolkits walks recursively and adds the base-tools group', async () => {
  const { nodes, groups, total } = await collectToolkits(FIXTURE);
  assert.equal(total, 5);
  assert.deepEqual(nodes.map((node) => node.id), ['toolkit:base', 'toolkit:demo-tools']);

  const base = nodes.find((node) => node.id === 'toolkit:base');
  assert.equal(base.label, 'Base tools');
  assert.equal(base.metrics.tools, 2);
  assert.deepEqual(groups['toolkit:base'].tools.map((tool) => tool.slug).sort(), ['base_one', 'base_two']);

  const demo = nodes.find((node) => node.id === 'toolkit:demo-tools');
  assert.equal(demo.label, 'Demo Tools');
  assert.equal(demo.metrics.tools, 3, 'nested tool counts, the helper class does not');
  assert.deepEqual(
    groups['toolkit:demo-tools'].tools.map((tool) => tool.slug).sort(),
    ['demo_three', 'demo_one', 'demo-two'].sort()
  );
  assert.equal(
    groups['toolkit:demo-tools'].tools.find((tool) => tool.slug === 'demo-two').name,
    'Demo Two'
  );
});

test('collectProviders unions client classes and model-catalog providers', async () => {
  const nodes = await collectProviders(FIXTURE);
  assert.deepEqual(nodes.map((node) => node.id), ['provider:acme', 'provider:custombox', 'provider:openai']);

  const [acme, custombox, openai] = nodes;
  assert.equal(acme.label, 'Acme', 'slug fallback humanizes catalog-only providers');
  assert.equal(acme.path, 'includes/data/model-catalog.json');
  assert.equal(acme.summary, '1 catalog model');
  assert.deepEqual(acme.metrics, { models: 1 });

  assert.equal(custombox.label, 'Custombox');
  assert.equal(custombox.summary, 'Model provider client');
  assert.equal(custombox.metrics, undefined, 'no catalog entry = no model count');

  assert.equal(openai.label, 'OpenAI');
  assert.equal(openai.summary, 'Model provider client · 2 catalog models');
  assert.equal(openai.path, 'includes/infrastructure/providers/class-wp-mcp-ai-openai-provider-client.php');
  assert.deepEqual(openai.metrics, { models: 2 });
});

test('collectProviders merges the lm-studio class with the lm_studio catalog slug', async (t) => {
  const dir = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-providers-'));
  t.after(() => rm(dir, { recursive: true, force: true }));
  await mkdir(path.join(dir, 'includes', 'infrastructure', 'providers'), { recursive: true });
  await mkdir(path.join(dir, 'includes', 'data'), { recursive: true });
  await writeFile(
    path.join(dir, 'includes', 'infrastructure', 'providers', 'class-wp-mcp-ai-lm-studio-provider-client.php'),
    '<?php\n'
  );
  await writeFile(
    path.join(dir, 'includes', 'data', 'model-catalog.json'),
    JSON.stringify({ models: [{ model_name: 'local-1', provider: 'lm_studio' }, { model_name: 'local-2', provider: 'lm_studio' }] })
  );

  const nodes = await collectProviders(dir);
  assert.deepEqual(nodes.map((node) => node.id), ['provider:lm-studio'], 'one node, not two');
  assert.equal(nodes[0].label, 'LM Studio');
  assert.equal(nodes[0].summary, 'Model provider client · 2 catalog models');
  assert.equal(nodes[0].path, 'includes/infrastructure/providers/class-wp-mcp-ai-lm-studio-provider-client.php');
});

test('collectDocAreas counts markdown files per docs folder', async () => {
  const areas = await collectDocAreas(FIXTURE);
  assert.deepEqual(areas.map((node) => `${node.id}:${node.metrics.files}`), [
    'doc-area:guides:2',
    'doc-area:project:5',
    'doc-area:reference:1',
  ]);
  const files = await walk(path.join(FIXTURE, 'docs'), (name) => name.endsWith('.md'));
  assert.equal(files.length, 8);
});

test('collectProposals groups companion files and links only declared relations once', async () => {
  const { nodes, edges } = await collectProposals(FIXTURE);
  assert.deepEqual(nodes.map((node) => node.id), ['proposal:001', 'proposal:002', 'proposal:003']);

  const first = nodes[0];
  assert.equal(first.label, '001 · First fixture proposal');
  assert.equal(first.status, 'shipped');
  assert.equal(first.created_at, '2026-11-20');
  assert.equal(first.path, 'docs/project/proposals/001-first-proposal-proposal.md');
  assert.equal(first.metrics.files, 2);

  const second = nodes[1];
  assert.equal(second.label, '002 · Second fixture proposal');
  assert.equal(second.status, 'partial');
  assert.equal(second.created_at, '2026-12-20', 'blockquote Created: line is read');
  assert.equal(second.metrics.files, 1);

  const third = nodes[2];
  assert.equal(third.status, 'proposed', 'table Status row is read');
  assert.equal(third.created_at, undefined, 'month-precision dates never invent a day');
  assert.equal(third.metrics.introduced, '2026-08');

  assert.deepEqual(
    edges.map((edge) => `${edge.source}→${edge.target}:${edge.type}`),
    ['proposal:001→proposal:003:related_to', 'proposal:003→proposal:002:related_to'],
    'the body link between 001 and 002 adds no edge'
  );
});

test('collectAddons and collectExamples read README titles and manifest summaries', async () => {
  const addons = await collectAddons(FIXTURE);
  assert.deepEqual(addons, [
    {
      id: 'addon:demo-addon',
      type: 'addon',
      label: 'Demo Addon',
      summary: 'Fixture addon described by its manifest.',
      path: 'addons/demo-addon',
      metrics: { version: '0.4.0' },
    },
    {
      id: 'addon:pro',
      type: 'addon',
      label: 'NV oOS - Pro Add-on',
      summary: 'Fixture Pro addon whose toolkits live under includes/tools.',
      path: 'addons/pro',
    },
  ]);

  const examples = await collectExamples(FIXTURE);
  assert.deepEqual(examples, [
    {
      id: 'example:demo-example',
      type: 'example',
      label: 'examples/demo-example/ — Fixture example',
      summary: 'A copy-ready fixture example whose summary comes from its README lead.',
      path: 'examples/demo-example',
      metrics: { version: '1.0.0' },
    },
  ]);
});

test('moduleTitle and readmeLead clean markdown and skip junk folders', async (t) => {
  assert.equal(moduleTitle('# NV oOS Blender Worker (Proposal 233 — Track A)\n', 'blender'), 'NV oOS Blender Worker');
  assert.equal(moduleTitle('# Schedule Anything — Tenant Router (Cloudflare Worker) and more\n', 'x'), 'Schedule Anything — Tenant Router');
  assert.equal(moduleTitle('', 'my-cool-addon'), 'My Cool Addon');
  assert.equal(readmeLead('# T\n\n![badge](x)\n\n> quote\n\nA lead paragraph that is long enough to count.\n'), 'A lead paragraph that is long enough to count.');

  const dir = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-modules-'));
  t.after(() => rm(dir, { recursive: true, force: true }));
  await mkdir(path.join(dir, 'addons', 'good-addon'), { recursive: true });
  await mkdir(path.join(dir, 'addons', 'broken-addon;C'), { recursive: true });
  await writeFile(path.join(dir, 'addons', 'good-addon', 'README.md'), '# Good Addon\n');
  await writeFile(path.join(dir, 'addons', 'broken-addon;C', 'README.md'), '# Junk\n');
  const addons = await collectAddons(dir);
  assert.deepEqual(addons.map((node) => node.id), ['addon:good-addon'], 'checkout artifacts are skipped');
});

test('collectListings reads plugin readmes and addons with a wp.org assets folder', async () => {
  const listings = await collectListings(FIXTURE);
  assert.deepEqual(listings.map((node) => node.id), ['listing:demo-plugin', 'listing:nvoos-demo-addon']);

  const plugin = listings[0];
  assert.equal(plugin.label, 'Demo Plugin');
  assert.equal(plugin.metrics.version, '1.2.3');
  assert.equal(plugin.path, 'plugins/demo-plugin');

  const addon = listings[1];
  assert.equal(addon.label, 'NV oOS Demo Addon');
  assert.equal(addon.metrics.version, '2.3.4');
  assert.equal(addon.path, 'addons/demo-addon', 'slug comes from the plugin Text Domain, path from the folder');
});

test('collectListings skips addons with a readme but no .wordpress-org mirror', async (t) => {
  const dir = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-listings-'));
  t.after(() => rm(dir, { recursive: true, force: true }));

  await mkdir(path.join(dir, 'addons', 'listed-addon', '.wordpress-org'), { recursive: true });
  await writeFile(path.join(dir, 'addons', 'listed-addon', 'readme.txt'), '=== Listed Addon ===\nStable tag: 1.0.0\n');
  await writeFile(path.join(dir, 'addons', 'listed-addon', '.wordpress-org', 'README.md'), '# Assets\n');

  await mkdir(path.join(dir, 'addons', 'unlisted-addon'), { recursive: true });
  await writeFile(path.join(dir, 'addons', 'unlisted-addon', 'readme.txt'), '=== Unlisted Addon ===\nStable tag: 0.1.0\n');

  await mkdir(path.join(dir, 'addons', 'no-domain-addon', '.wordpress-org'), { recursive: true });
  await writeFile(path.join(dir, 'addons', 'no-domain-addon', 'readme.txt'), '=== No Domain ===\nStable tag: 0.2.0\n');
  await writeFile(path.join(dir, 'addons', 'no-domain-addon', 'main.php'), '<?php\n/** Plugin Name: No Domain */\n');
  await writeFile(path.join(dir, 'addons', 'no-domain-addon', '.wordpress-org', 'README.md'), '# Assets\n');

  await mkdir(path.join(dir, 'addons', 'junk-addon;C'), { recursive: true });
  await writeFile(path.join(dir, 'addons', 'junk-addon;C', 'readme.txt'), '=== Junk ===\nStable tag: 9.9.9\n');

  await mkdir(path.join(dir, 'plugins', 'no-readme'), { recursive: true });

  const listings = await collectListings(dir);
  assert.deepEqual(
    listings.map((node) => `${node.id}:${node.metrics.version}:${node.path}`),
    [
      'listing:listed-addon:1.0.0:addons/listed-addon',
      'listing:no-domain-addon:0.2.0:addons/no-domain-addon',
    ],
    'no .wordpress-org mirror and checkout artifacts are skipped; missing Text Domain falls back to the folder'
  );
});

test('collectors tolerate a tree that is missing those folders', async () => {
  const missing = path.join(FIXTURE, 'does-not-exist');
  assert.deepEqual(await collectSkills(missing), []);
  assert.deepEqual(await collectAgents(missing), []);
  assert.deepEqual(await collectProviders(missing), []);
  assert.deepEqual(await collectDocAreas(missing), []);
  assert.deepEqual(await collectListings(missing), []);
  assert.deepEqual(await collectAddons(missing), []);
  assert.deepEqual(await collectExamples(missing), []);
  assert.deepEqual(await collectProposals(missing), { nodes: [], edges: [] });
  assert.deepEqual(await collectPackages(missing), { nodes: [], edges: [] });
  const toolkits = await collectToolkits(missing);
  assert.equal(toolkits.total, 0);
  assert.equal(toolkits.nodes.length, 1, 'base tools node still exists');
});

test('statsForPath prefers a file hit and falls back to its directory', () => {
  const history = {
    files: new Map([['docs/note.md', { first: 1, last: 3, heat: 2 }]]),
    dirs: new Map([['docs', { first: 1, last: 3, heat: 2 }]]),
  };
  assert.deepEqual(statsForPath(history, 'docs/note.md'), { first: 1, last: 3, heat: 2 });
  assert.deepEqual(statsForPath(history, 'docs/'), { first: 1, last: 3, heat: 2 }, 'a trailing slash still hits the directory');
  assert.equal(statsForPath(history, 'docs/nested/'), null);
  assert.equal(statsForPath(history, 'docs/missing.md'), null);
  assert.equal(statsForPath(history, ''), null);
});

test('collectGitHistory fails soft outside a git repository', async (t) => {
  const dir = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-nogit-'));
  t.after(() => rm(dir, { recursive: true, force: true }));

  let inRepo = false;
  try {
    inRepo = runGit(dir, ['rev-parse', '--is-inside-work-tree']).toString().trim() === 'true';
  } catch {
    inRepo = false;
  }
  if (inRepo) {
    t.skip('os.tmpdir() is inside a git repository on this machine');
    return;
  }

  const history = await collectGitHistory(dir, { sinceDays: 90 });
  assert.equal(history.files.size, 0);
  assert.equal(history.dirs.size, 0);
  assert.equal(history.window.commits, 0);
  assert.equal(history.window.from, null);
});

test('collectGitHistory reads first, last and heat from a real repository', async (t) => {
  const dir = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-git-'));
  t.after(() => rm(dir, { recursive: true, force: true }));

  try {
    runGit(dir, ['init', '--quiet', '-b', 'main']);
  } catch {
    t.skip('git is not available');
    return;
  }
  await mkdir(path.join(dir, 'docs'), { recursive: true });
  await writeFile(path.join(dir, 'docs', 'note.md'), '# one\n');
  runGit(dir, ['add', 'docs/note.md']);
  runGit(dir, ['commit', '--quiet', '-m', 'first']);

  const history = await collectGitHistory(dir, { sinceDays: 90, now: Date.now() });
  assert.equal(history.window.commits, 1);
  assert.ok(history.window.from && history.window.to);

  const file = statsForPath(history, 'docs/note.md');
  assert.ok(file, 'the changed file is recorded');
  assert.equal(file.heat, 1, 'a commit today counts as heat');
  assert.equal(file.first, file.last);

  const dirStats = statsForPath(history, 'docs');
  assert.ok(dirStats, 'ancestor directories are aggregated');
  assert.equal(dirStats.heat, 1);
  assert.equal(statsForPath(history, 'docs/missing.md'), null);
});

// The CI checkout is a blob:none partial clone. Rename detection in `git log`
// reads blob content and turns every missing blob into a lazy promisor fetch,
// which hung the daily workflow; `--no-renames` keeps the read tree-only.
test('collectGitHistory reads a partial clone without lazy blob fetches', async (t) => {
  const root = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-partial-'));
  t.after(() => rm(root, { recursive: true, force: true }));
  const origin = path.join(root, 'origin');
  const bare = path.join(root, 'server.git');
  const partial = path.join(root, 'partial');

  try {
    await mkdir(origin, { recursive: true });
    runGit(origin, ['init', '--quiet', '-b', 'main']);
    await writeFile(path.join(origin, 'a.txt'), 'line one\nline two\nline three\n');
    await writeFile(path.join(origin, 'b.txt'), 'other\n');
    runGit(origin, ['add', '-A']);
    runGit(origin, ['commit', '--quiet', '-m', 'one']);
    runGit(origin, ['mv', 'a.txt', 'renamed.txt']);
    await writeFile(path.join(origin, 'renamed.txt'), 'line one\nline two changed\nline three\n');
    runGit(origin, ['add', '-A']);
    runGit(origin, ['commit', '--quiet', '-m', 'two']);

    runGit(root, ['clone', '--quiet', '--bare', origin, bare]);
    runGit(bare, ['config', 'uploadpack.allowFilter', 'true']);
    execFileSync(
      'git',
      ['clone', '--quiet', '--filter=blob:none', '--no-checkout', '--single-branch', pathToFileURL(bare).href, partial],
      { stdio: 'pipe' }
    );
  } catch (error) {
    t.skip(`partial-clone fixture unavailable: ${String(error?.message || error).split('\n')[0]}`);
    return;
  }

  const promisor = execFileSync('git', ['-C', partial, 'config', '--get', 'remote.origin.promisor'], {
    stdio: 'pipe',
  })
    .toString()
    .trim();
  assert.equal(promisor, 'true', 'fixture really is a partial clone');

  const packsBefore = (await readdir(path.join(partial, '.git', 'objects', 'pack'))).sort();
  const history = await collectGitHistory(partial, { sinceDays: 90, now: Date.now() });
  const packsAfter = (await readdir(path.join(partial, '.git', 'objects', 'pack'))).sort();

  assert.deepEqual(packsAfter, packsBefore, 'no promisor fetch created a pack file');
  assert.equal(history.window.commits, 2);
  assert.ok(history.files.has('renamed.txt'), 'the new path is recorded');
  assert.ok(history.files.has('a.txt'), 'a rename counts against the old path too');
});

test('collectBirthDates reads first adds per file and directory from full history', async (t) => {
  const root = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-birth-'));
  t.after(() => rm(root, { recursive: true, force: true }));
  const repo = path.join(root, 'repo');
  await mkdir(repo, { recursive: true });
  try {
    runGit(repo, ['init', '--quiet', '-b', 'main']);
  } catch {
    t.skip('git is not available');
    return;
  }
  const ts = (date) => Date.parse(date) / 1000;
  const commit = async (file, date, message) => {
    await mkdir(path.dirname(path.join(repo, file)), { recursive: true });
    await writeFile(path.join(repo, file), `# ${message}\n`);
    runGit(repo, ['add', file]);
    const stamp = `${date} 12:00:00 +0000`;
    runGit(repo, ['commit', '--quiet', '-m', message], { GIT_AUTHOR_DATE: stamp, GIT_COMMITTER_DATE: stamp });
  };
  await commit('docs/one.md', '2026-01-02', 'one');
  await commit('docs/sub/two.md', '2026-02-03', 'two');
  await commit('docs/three.md', '2026-03-04', 'three');

  const births = await collectBirthDates(repo);
  assert.equal(births.shallow, false);
  assert.equal(births.root, ts('2026-01-02T12:00:00Z'), 'the root commit date is the repository birth');
  assert.equal(births.files.get('docs/one.md'), ts('2026-01-02T12:00:00Z'));
  assert.equal(births.files.get('docs/three.md'), ts('2026-03-04T12:00:00Z'));
  assert.equal(births.dirs.get('docs'), ts('2026-01-02T12:00:00Z'), 'earliest add in the directory wins');
  assert.equal(births.dirs.get('docs/sub'), ts('2026-02-03T12:00:00Z'));
  assert.equal(birthForPath(births, 'docs/three.md'), ts('2026-03-04T12:00:00Z'));
  assert.equal(birthForPath(births, 'docs/sub/'), ts('2026-02-03T12:00:00Z'), 'a trailing slash still hits the directory');
  assert.equal(birthForPath(births, 'docs/missing.md'), null, 'an unknown path has no birth');
  assert.equal(birthForPath(births, 'addons/absent'), null);
  assert.equal(birthForPath(births, ''), null);
});

test('collectBirthDates excludes a shallow clone boundary instead of guessing', async (t) => {
  const root = await mkdtemp(path.join(os.tmpdir(), 'nvoos-profile-graph-birth-shallow-'));
  t.after(() => rm(root, { recursive: true, force: true }));
  const repo = path.join(root, 'repo');
  await mkdir(repo, { recursive: true });
  try {
    runGit(repo, ['init', '--quiet', '-b', 'main']);
  } catch {
    t.skip('git is not available');
    return;
  }
  const ts = (date) => Date.parse(date) / 1000;
  const commit = async (file, date, message) => {
    await mkdir(path.dirname(path.join(repo, file)), { recursive: true });
    await writeFile(path.join(repo, file), `# ${message}\n`);
    runGit(repo, ['add', file]);
    const stamp = `${date} 12:00:00 +0000`;
    runGit(repo, ['commit', '--quiet', '-m', message], { GIT_AUTHOR_DATE: stamp, GIT_COMMITTER_DATE: stamp });
  };
  await commit('docs/one.md', '2026-01-02', 'one');
  await commit('docs/sub/two.md', '2026-02-03', 'two');
  await commit('docs/three.md', '2026-03-04', 'three');

  const shallow = path.join(root, 'shallow');
  try {
    execFileSync('git', ['clone', '--quiet', '--depth', '2', pathToFileURL(repo).href, shallow], { stdio: 'pipe' });
  } catch (error) {
    t.skip(`shallow clone fixture unavailable: ${String(error?.message || error).split('\n')[0]}`);
    return;
  }

  const births = await collectBirthDates(shallow);
  assert.equal(births.shallow, true);
  assert.equal(births.root, null, 'a shallow clone has no trustworthy repository birth');
  assert.equal(births.files.get('docs/three.md'), ts('2026-03-04T12:00:00Z'), 'adds after the boundary keep their date');
  assert.equal(births.files.has('docs/sub/two.md'), false, 'boundary additions are excluded, not dated on the boundary');
  assert.equal(births.dirs.get('docs'), ts('2026-03-04T12:00:00Z'), 'directory birth ignores the boundary file');
});
