// SPDX-License-Identifier: MIT
/**
 * @fileoverview Builds graph.json, meta.json, visual.json, tools.json, history.json
 * and the OKF bundle from the NV oOS working tree plus live public metrics.
 *
 * Invariant: deterministic output for the same inputs; validation failures exit
 * non-zero; live fetches fail soft to null. Never writes to the NVOOS repo —
 * only to `--out`.
 */
import { execFile } from 'node:child_process';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import { zipSync, strToU8 } from 'fflate';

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
  statsForPath,
} from './lib/collect.mjs';
import { applyCrossLinks, collectCrossLinks } from './lib/cross-links.mjs';
import { mergeHistory } from './lib/history.mjs';
import { fetchAccount, fetchCommitActivity, fetchContributors, fetchNpmWeekly, fetchReleases, fetchRepo, fetchRepos, fetchWpPlugin } from './lib/live.mjs';
import { layoutGraph, wingFloors } from './lib/layout.mjs';
import { buildOkfBundle } from './lib/okf.mjs';
import { PRODUCTS, STUDIO, applyProductEdges, productNodes } from './lib/products.mjs';
import { applyToolkitLinks, collectToolkitLinks } from './lib/toolkit-links.mjs';
import { GRAPH_SCHEMA, META_SCHEMA, TOOLS_SCHEMA, finalizeGraph, nodeId, validateGraph } from './lib/schema.mjs';
import { buildVisualConfig } from './lib/visual.mjs';
import { assignWings } from './lib/wings.mjs';

const execFileAsync = promisify(execFile);
const TOOL_DIR = path.dirname(fileURLToPath(import.meta.url));
const GENERATOR = 'nvoos-profile-graph 0.1.0';
const HISTORY_DAYS = 90;

function parseArgs(argv) {
  const args = {};
  for (let i = 0; i < argv.length; i++) {
    const token = argv[i];
    if (!token.startsWith('--')) continue;
    const key = token.slice(2);
    const next = argv[i + 1];
    if (next === undefined || next.startsWith('--')) {
      args[key] = true;
    } else {
      args[key] = next;
      i++;
    }
  }
  return args;
}

async function readJsonSafe(file) {
  try {
    return JSON.parse(await readFile(file, 'utf8'));
  } catch {
    return null;
  }
}

async function git(repoDir, args) {
  try {
    const { stdout } = await execFileAsync('git', ['-C', repoDir, ...args], { maxBuffer: 8 * 1024 * 1024 });
    return stdout.trim();
  } catch {
    return '';
  }
}

function isoDate(value) {
  if (!value) return undefined;
  return /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : String(value);
}

function iso(value) {
  if (!value) return undefined;
  return String(value).slice(0, 10);
}

async function main() {
  const args = parseArgs(process.argv.slice(2));
  const repoDir = path.resolve(args.repo || path.resolve(TOOL_DIR, '../../..'));
  const outDir = path.resolve(args.out || path.resolve(TOOL_DIR, '../site/public/data'));
  const live = !args['no-live'];
  const token = process.env.GITHUB_TOKEN || process.env.GH_TOKEN || '';
  const owner = args.owner || 'nvdigitalsolutions';
  const repoName = args['repo-name'] || 'mcp-ai-wpoos';
  const startedAt = new Date();

  console.log(`building profile graph from ${repoDir} → ${outDir} (live=${live ? 'on' : 'off'})`);

  // ── Repo facts ──────────────────────────────────────────────────────────
  const [skills, agents, packages, toolkits, providers, docAreas, proposals, listings, addons, examples, gitHistory, births] =
    await Promise.all([
      collectSkills(repoDir),
      collectAgents(repoDir),
      collectPackages(repoDir),
      collectToolkits(repoDir),
      collectProviders(repoDir),
      collectDocAreas(repoDir),
      collectProposals(repoDir),
      collectListings(repoDir),
      collectAddons(repoDir),
      collectExamples(repoDir),
      collectGitHistory(repoDir, { sinceDays: HISTORY_DAYS, now: startedAt.getTime() }),
      collectBirthDates(repoDir),
    ]);

  const nodes = [
    STUDIO,
    ...productNodes(),
    ...skills,
    ...agents,
    ...packages.nodes,
    ...toolkits.nodes,
    ...providers,
    ...docAreas,
    ...proposals.nodes,
    ...listings,
    ...addons,
    ...examples,
  ];
  const edges = [...packages.edges, ...proposals.edges];
  const toolkitLinks = await collectToolkitLinks(repoDir, {
    toolkitSlugs: toolkits.nodes
      .filter((node) => String(node.path || '').startsWith('addons/pro/includes/tools/'))
      .map((node) => String(node.id).replace(/^toolkit:/, '')),
    proposalNumbers: proposals.nodes
      .filter((node) => node.type === 'proposal')
      .map((node) => String(node.id).replace(/^proposal:/, '')),
  });

  // ── Live metrics ────────────────────────────────────────────────────────
  const liveData = {
    account: null,
    repos: null,
    repo: null,
    releases: null,
    contributors: null,
    commit_activity: null,
    npm: {},
    wp: {},
  };

  if (live) {
    const pkgNames = nodes.filter((n) => n.type === 'package').map((n) => String(n.metrics?.package || n.label));
    const listingSlugs = nodes
      .filter((n) => n.type === 'listing')
      .map((n) => n.id.split(':')[1]);

    const [account, repos, repo, releases, contributors, commitActivity, npm, wpArr] = await Promise.all([
      fetchAccount(owner, token),
      fetchRepos(owner, token),
      fetchRepo(`${owner}/${repoName}`, token),
      fetchReleases(`${owner}/${repoName}`, token),
      fetchContributors(`${owner}/${repoName}`, token),
      fetchCommitActivity(`${owner}/${repoName}`, token),
      fetchNpmWeekly(pkgNames),
      Promise.all(listingSlugs.map((slug) => fetchWpPlugin(slug))),
    ]);

    liveData.account = account;
    liveData.repos = repos;
    liveData.repo = repo;
    liveData.releases = releases;
    liveData.contributors = contributors;
    liveData.commit_activity = commitActivity;
    liveData.npm = npm || {};
    for (const plugin of wpArr) {
      if (plugin) liveData.wp[plugin.slug] = plugin;
    }

    if (Array.isArray(repos)) {
      for (const repoInfo of repos) {
        const id = nodeId('repo', repoInfo.name);
        if (nodes.some((n) => n.id === id)) continue;
        nodes.push({
          id,
          type: 'repo',
          label: repoInfo.name,
          summary: repoInfo.description || '',
          url: repoInfo.url,
          created_at: iso(repoInfo.created_at),
          updated_at: iso(repoInfo.pushed_at),
          metrics: {
            stars: repoInfo.stars,
            forks: repoInfo.forks,
            language: repoInfo.language,
            pushed_at: repoInfo.pushed_at,
          },
        });
      }
    }
    const myRepo = nodes.find((n) => n.id === nodeId('repo', repoName));
    if (myRepo && repo) {
      myRepo.url = repo.url;
      myRepo.summary = 'NV oOS — AI assistant and MCP server for WordPress and Laravel.';
      myRepo.created_at = iso(repo.created_at);
      myRepo.updated_at = iso(repo.pushed_at);
      myRepo.metrics = {
        ...(myRepo.metrics || {}),
        stars: repo.stars,
        forks: repo.forks,
        open_issues: repo.open_issues,
        topics: repo.topics,
      };
    }
  }

  // ── Enrich from git history (recency, heat, birth) ───────────────────────
  // The monorepo is a repo fact, not a live-API fact: when the GitHub repo list
  // is skipped (--no-live) or its fetch fails soft to null, this node is what
  // keeps the `belongs_to repo:mcp-ai-wpoos` edges (skills, agents, addons,
  // examples, doc-areas) and the studio/product → repo edges alive. Without
  // it those edges were dropped and the skills and agents floated as an
  // unconnected ring. In a live build the node already came from the repo list
  // and is enriched below — this only fills the gap.
  const mainRepoId = nodeId('repo', repoName);
  if (!nodes.some((node) => node.id === mainRepoId)) {
    nodes.push({
      id: mainRepoId,
      type: 'repo',
      label: repoName,
      summary: 'NV oOS — AI assistant and MCP server for WordPress and Laravel.',
      url: `https://github.com/${owner}/${repoName}`,
    });
  }
  // `created_at` prefers the document's own date (proposal Date: line, repo
  // API date); otherwise the full-history birth map decides. The 90-day
  // window is only a fallback for shallow clones, where its earliest commit
  // is a boundary rather than a birth — hence the `+ 120s` guard.
  const windowFromTs = gitHistory.window.from ? Date.parse(gitHistory.window.from) / 1000 : null;
  for (const node of nodes) {
    if (node.type === 'repo') continue;
    const stats = statsForPath(gitHistory, node.path);
    if (stats) {
      node.updated_at = new Date(stats.last * 1000).toISOString();
      node.heat = stats.heat;
    } else if (node.heat === undefined) {
      node.heat = 0;
    }
    if (!node.created_at) {
      const birth = birthForPath(births, node.path);
      if (birth) {
        node.created_at = new Date(birth * 1000).toISOString();
      } else if (typeof node.metrics?.introduced === 'string') {
        node.created_at = `${node.metrics.introduced}-01`;
      } else if (stats && windowFromTs !== null && stats.first > windowFromTs + 120) {
        node.created_at = new Date(stats.first * 1000).toISOString();
      }
    }
  }
  for (const node of nodes) {
    if (node.type !== 'repo') continue;
    if (node.heat === undefined) node.heat = 0;
    if (!node.created_at && node.id === mainRepoId && births.root) {
      // Repo birth: the GitHub repo list supplies it live; offline (or when the
      // API soft-fails) the first commit of the full history is the same fact.
      node.created_at = new Date(births.root * 1000).toISOString();
    }
    if (!node.updated_at) {
      if (node.metrics?.pushed_at) node.updated_at = iso(node.metrics.pushed_at);
      else if (node.id === mainRepoId && gitHistory.window.to) node.updated_at = gitHistory.window.to;
    }
  }

  // ── Curated edges, then drop edges that reference missing nodes ─────────
  const crossLinks = await collectCrossLinks(repoDir, { nodes });
  applyProductEdges({ nodes, edges });
  applyToolkitLinks({ nodes, edges }, { links: toolkitLinks, addonId: nodeId('addon', 'pro'), mainRepoId });
  applyCrossLinks({ nodes, edges }, { links: crossLinks });
  assignWings({ nodes, edges });
  const nodeIds = new Set(nodes.map((n) => n.id));
  const cleanEdges = edges.filter((e) => nodeIds.has(e.source) && nodeIds.has(e.target) && e.source !== e.target);
  const uniqueEdges = [];
  const seenEdge = new Set();
  for (const edge of cleanEdges) {
    const key = `${edge.source}|${edge.target}|${edge.type}`;
    if (seenEdge.has(key)) continue;
    seenEdge.add(key);
    uniqueEdges.push(edge);
  }

  // ── Deduplicate nodes by id (first wins) ────────────────────────────────
  const byId = new Map();
  for (const node of nodes) {
    if (!byId.has(node.id)) byId.set(node.id, node);
  }
  const dedupedNodes = [...byId.values()];

  // ── Layout + finalise ───────────────────────────────────────────────────
  console.log(`laying out ${dedupedNodes.length} nodes / ${uniqueEdges.length} edges…`);
  const positions = layoutGraph(dedupedNodes, uniqueEdges, { idealEdgeLength: 120 });
  for (const node of dedupedNodes) {
    const pos = positions.get(node.id) || { x: 0, y: 0 };
    node.x = pos.x;
    node.y = pos.y;
  }
  const floors = wingFloors(dedupedNodes);
  for (const node of dedupedNodes) {
    node.z = floors.get(node.id) || 0;
  }
  const graph = finalizeGraph({
    schema: GRAPH_SCHEMA,
    generated_at: startedAt.toISOString(),
    nodes: dedupedNodes,
    edges: uniqueEdges,
  });

  const errors = validateGraph(graph);
  if (errors.length) {
    console.error(`graph validation failed (${errors.length}):`);
    for (const error of errors.slice(0, 40)) console.error(`  - ${error}`);
    process.exitCode = 1;
    return;
  }

  // ── Counts ──────────────────────────────────────────────────────────────
  const baseTools = toolkits.groups['toolkit:base']?.count || 0;
  const proTools = toolkits.total - baseTools;
  if (proTools === 0) {
    // Not fatal (a base-only checkout is a legitimate build), but in CI this
    // means a sparse checkout lost addons/pro/includes/tools — the workflow
    // asserts the counts before committing.
    console.warn('warning: no Pro toolkits found — is addons/pro/includes/tools present in this checkout?');
  }
  const counts = {
    tools: toolkits.total,
    tools_base: baseTools,
    tools_pro: proTools,
    toolkits: Math.max(0, toolkits.nodes.length - 1),
    skills: skills.length,
    agents: agents.length,
    packages: packages.nodes.length,
    proposals: proposals.nodes.filter((n) => n.type === 'proposal').length,
    providers: providers.length,
    docs: docAreas.reduce((sum, n) => sum + (n.metrics?.files || 0), 0),
    doc_areas: docAreas.length,
    listings: listings.length,
    repos: graph.nodes.filter((n) => n.type === 'repo').length,
    addons: addons.length,
    examples: examples.length,
    edges: graph.edges.length,
  };

  const sha = await git(repoDir, ['rev-parse', 'HEAD']);
  // The source checkout's own branch wins over the runner's GITHUB_REF_NAME:
  // in CI the workflow runs from the profile repository, whose ref says nothing
  // about the NV oOS commit being described. A detached HEAD reports "HEAD".
  const branch = await git(repoDir, ['rev-parse', '--abbrev-ref', 'HEAD']);
  const ref = (branch && branch !== 'HEAD' ? branch : '') || process.env.GITHUB_REF_NAME || 'main';

  const live_flat = {
    stars: liveData.repo?.stars ?? null,
    forks: liveData.repo?.forks ?? null,
    open_issues: liveData.repo?.open_issues ?? null,
    followers: liveData.account?.followers ?? null,
    public_repos: liveData.account?.public_repos ?? null,
    latest_release: liveData.releases?.[0] || null,
    releases: liveData.releases || null,
    contributors: liveData.contributors || null,
    commit_activity: liveData.commit_activity || null,
    npm: liveData.npm,
    npm_weekly_total: Object.values(liveData.npm || {}).reduce((sum, value) => sum + Number(value || 0), 0),
    wp: liveData.wp,
  };

  const recent = await git(repoDir, ['log', '-n', '14', '--format=%H|%cI|%s']);
  const activity = recent
    ? recent
        .split('\n')
        .map((line) => {
          const [commitSha, date, ...subject] = line.split('|');
          return {
            sha: commitSha,
            date,
            subject: subject.join('|'),
            url: `https://github.com/${owner}/${repoName}/commit/${commitSha}`,
          };
        })
        .filter((item) => item.sha)
    : [];

  const meta = {
    schema: META_SCHEMA,
    generated_at: startedAt.toISOString(),
    generator: GENERATOR,
    source: {
      repo: `${owner}/${repoName}`,
      ref,
      sha: sha || null,
      url: `https://github.com/${owner}/${repoName}`,
    },
    counts,
    history_window: gitHistory.window,
    live: { ...live_flat, activity },
    next_rebuild_utc: '06:00',
  };

  // ── History ─────────────────────────────────────────────────────────────
  const previousHistory = await readJsonSafe(path.join(outDir, 'history.json'));
  const snapshot = {
    date: startedAt.toISOString().slice(0, 10),
    stars: live_flat.stars,
    forks: live_flat.forks,
    open_issues: live_flat.open_issues,
    commits_week: Array.isArray(liveData.commit_activity) ? liveData.commit_activity.at(-1) ?? null : null,
    proposals: counts.proposals,
    skills: counts.skills,
    packages: counts.packages,
    toolkits: counts.toolkits,
    tools: counts.tools,
    npm_weekly: live_flat.npm_weekly_total || null,
    wp_installs: liveData.wp['nvoos-content-graph']?.active_installs ?? null,
    wp_downloads: liveData.wp['nvoos-content-graph']?.downloaded ?? null,
  };
  const history = mergeHistory(previousHistory, snapshot, { cap: 180 });

  // ── Tools catalogue (lazy, not in graph.json) ───────────────────────────
  const tools = {
    schema: TOOLS_SCHEMA,
    generated_at: startedAt.toISOString(),
    total: toolkits.total,
    groups: toolkits.groups,
  };

  // ── OKF bundle (zipped) ─────────────────────────────────────────────────
  const okfFiles = buildOkfBundle({ graph, meta });
  const zipInput = {};
  for (const [file, content] of okfFiles) zipInput[file] = strToU8(content);
  const okfZip = zipSync(zipInput, { level: 6 });

  // ── Write ───────────────────────────────────────────────────────────────
  await mkdir(outDir, { recursive: true });
  const writeJson = async (name, value) =>
    writeFile(path.join(outDir, name), `${JSON.stringify(value, null, 2)}\n`, 'utf8');

  await writeJson('graph.json', graph);
  await writeJson('meta.json', meta);
  await writeJson('visual.json', buildVisualConfig());
  await writeJson('tools.json', tools);
  await writeJson('history.json', history);
  await writeFile(path.join(outDir, 'nvoos-okf.zip'), okfZip);

  console.log(
    `wrote ${graph.nodes.length} nodes / ${graph.edges.length} edges · ` +
      `tools ${counts.tools} · skills ${counts.skills} · proposals ${counts.proposals} · ` +
      `packages ${counts.packages} · toolkits ${counts.toolkits} · addons ${counts.addons} · ` +
      `examples ${counts.examples} · okf ${okfFiles.size} concepts`
  );
  if (live) {
    console.log(
      `live: stars ${live_flat.stars ?? 'n/a'} · repos ${counts.repos} · npm weekly ${live_flat.npm_weekly_total || 0} · ` +
        `wp ${Object.keys(liveData.wp).join(',') || 'n/a'}`
    );
  }
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
