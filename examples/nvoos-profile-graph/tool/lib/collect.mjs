// SPDX-License-Identifier: MIT
/**
 * @fileoverview Reads the NV oOS working tree into raw profile-graph facts.
 *
 * Invariant: every collector is read-only and tolerant — a missing directory
 * yields an empty result, never a throw, so a partial checkout still builds.
 * Parses static source text only; never executes PHP or a config file.
 */

import { execFile } from 'node:child_process';
import { readdir, readFile, stat } from 'node:fs/promises';
import path from 'node:path';
import { promisify } from 'node:util';
import { nodeId, slugify } from './schema.mjs';

const execFileAsync = promisify(execFile);

/** Hard ceiling for the history read, so a pathological clone fails soft. */
const GIT_HISTORY_TIMEOUT_MS = 240000;

/** Folder names that are safe slugs — skips Windows `name;C` checkout artifacts. */
const SAFE_SLUG_RE = /^[a-z0-9][a-z0-9-]*$/;

async function pathExists(target) {
  try {
    await stat(target);
    return true;
  } catch {
    return false;
  }
}

async function readDirSafe(dir) {
  try {
    return await readdir(dir, { withFileTypes: true });
  } catch {
    return [];
  }
}

async function readFileSafe(file) {
  try {
    return await readFile(file, 'utf8');
  } catch {
    return '';
  }
}

/** Recursively list files under `dir` matching `filter(name)` (depth-limited). */
export async function walk(dir, filter = () => true, maxDepth = 8, depth = 0) {
  if (depth > maxDepth) return [];
  const out = [];
  for (const entry of await readDirSafe(dir)) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      out.push(...(await walk(full, filter, maxDepth, depth + 1)));
    } else if (entry.isFile() && filter(entry.name, full)) {
      out.push(full);
    }
  }
  return out;
}

/** Minimal YAML-subset frontmatter reader (single-level keys + folded blocks). */
export function parseFrontmatter(text) {
  const source = String(text ?? '');
  if (!source.startsWith('---')) return { data: {}, body: source };
  const end = source.indexOf('\n---', 3);
  if (end === -1) return { data: {}, body: source };
  const block = source.slice(3, end).replace(/\r/g, '');
  const body = source.slice(end + 4).replace(/^\r?\n/, '');
  const data = {};
  const lines = block.split('\n');
  for (let i = 0; i < lines.length; i++) {
    const match = /^([A-Za-z0-9_-]+):(?:\s+(.*))?$/.exec(lines[i]);
    if (!match) continue;
    const key = match[1];
    let value = (match[2] ?? '').trim();
    if (value === '>' || value === '|' || value.startsWith('>') || value.startsWith('|')) {
      const folded = [];
      while (i + 1 < lines.length && (/^\s+/.test(lines[i + 1]) || lines[i + 1] === '')) {
        folded.push(lines[i + 1].trim());
        i++;
      }
      value = folded.join(' ').trim();
    } else if (
      (value.startsWith('"') && value.endsWith('"')) ||
      (value.startsWith("'") && value.endsWith("'"))
    ) {
      value = value.slice(1, -1).replace(/\\"/g, '"');
    }
    data[key] = value;
  }
  return { data, body };
}

/** 180-char summary that never cuts mid-word. */
export function truncate(value, max = 280) {
  const text = String(value ?? '').replace(/\s+/g, ' ').trim();
  if (text.length <= max) return text;
  const cut = text.slice(0, max - 1);
  const space = cut.lastIndexOf(' ');
  return `${cut.slice(0, space > max * 0.6 ? space : max - 1)}…`;
}

/** Title-case a slug (`wp-plugin-bootstrap` → `Wp Plugin Bootstrap`). */
export function humanize(slug) {
  return String(slug ?? '')
    .split(/[-_]+/)
    .filter(Boolean)
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join(' ');
}

/** Normalise a proposal status declaration to one of the five status keys. */
export function normalizeStatus(raw) {
  const text = String(raw ?? '')
    .toLowerCase()
    // "Proposed … Not implemented" is not shipped — neutralise the negation first.
    .replace(/\b(?:not|never|yet to be)\s+(?:yet\s+)?implemented\b/g, ' planned ')
    .replace(/\bunimplemented\b/g, ' planned ');
  if (!text.trim()) return 'unknown';
  if (/partial|partially|in part/.test(text)) return 'partial';
  if (/implementing|shipping|in progress|in[- ]progress|in[- ]flight|wip|ongoing|\bactive\b|underway/.test(text)) return 'in-progress';
  if (/implement|shipped|deploy|complete|done|validated|landed|adopted|merged|guide followed/.test(text)) return 'shipped';
  if (/propos|draft|pending|awaiting|idea|research|ready for|plan/.test(text)) return 'proposed';
  return 'unknown';
}

const MONTHS = {
  jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6,
  jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12,
};

function isoFromParts(year, month, day) {
  const y = Number(year);
  const m = Number(month);
  const d = Number(day);
  if (!Number.isInteger(y) || y < 2000 || y > 2100) return '';
  if (!Number.isInteger(m) || m < 1 || m > 12) return '';
  if (!Number.isInteger(d) || d < 1 || d > 31) return '';
  return `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

/**
 * First full date in `text` as `YYYY-MM-DD` — ISO or `September 24, 2026` /
 * `24 September 2026`. Returns '' when there is none; never invents a day.
 */
export function parseProposalDate(text) {
  const source = String(text ?? '');
  const iso = /\b(\d{4})-(\d{2})-(\d{2})\b/.exec(source);
  if (iso) {
    const date = isoFromParts(iso[1], iso[2], iso[3]);
    if (date) return date;
  }
  const named = /\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})\b/i.exec(source);
  if (named) {
    const date = isoFromParts(named[3], MONTHS[named[1].toLowerCase()], named[2]);
    if (date) return date;
  }
  const reversed = /\b(\d{1,2})\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?,?\s+(\d{4})\b/i.exec(source);
  if (reversed) return isoFromParts(reversed[3], MONTHS[reversed[2].toLowerCase()], reversed[1]);
  return '';
}

/** Month precision (`Drafted August 2026`) as `YYYY-MM`, or ''. */
export function parseProposalMonth(text) {
  const named = /\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s+(\d{4})\b/i.exec(String(text ?? ''));
  if (!named) return '';
  const month = MONTHS[named[1].toLowerCase()];
  const year = Number(named[2]);
  if (!month || year < 2000 || year > 2100) return '';
  return `${year}-${String(month).padStart(2, '0')}`;
}

export async function collectSkills(repoDir) {
  const root = path.join(repoDir, '.agents', 'skills');
  const nodes = [];
  for (const entry of await readDirSafe(root)) {
    if (!entry.isDirectory()) continue;
    const slug = entry.name;
    const file = path.join(root, slug, 'SKILL.md');
    if (!(await pathExists(file))) continue;
    const { data } = parseFrontmatter(await readFileSafe(file));
    nodes.push({
      id: nodeId('skill', slug),
      type: 'skill',
      label: humanize(data.name || slug),
      summary: truncate(data.description || ''),
      path: `.agents/skills/${slug}/SKILL.md`,
    });
  }
  return nodes;
}

export async function collectAgents(repoDir) {
  const root = path.join(repoDir, '.github', 'agents');
  const nodes = [];
  for (const entry of await readDirSafe(root)) {
    if (!entry.isFile() || !entry.name.endsWith('.agent.md')) continue;
    const slug = entry.name.replace(/\.agent\.md$/, '');
    const { data } = parseFrontmatter(await readFileSafe(path.join(root, entry.name)));
    nodes.push({
      id: nodeId('agent', slug),
      type: 'agent',
      label: data.name || slug,
      summary: truncate(data.description || ''),
      path: `.github/agents/${entry.name}`,
    });
  }
  return nodes;
}

export async function collectPackages(repoDir) {
  const root = path.join(repoDir, 'packages');
  const nodes = [];
  const edges = [];
  const known = new Map();

  for (const entry of await readDirSafe(root)) {
    if (!entry.isDirectory()) continue;
    const manifest = path.join(root, entry.name, 'package.json');
    if (!(await pathExists(manifest))) continue;
    let pkg;
    try {
      pkg = JSON.parse(await readFileSafe(manifest));
    } catch {
      continue;
    }
    const name = String(pkg.name || entry.name);
    const short = name.replace(/^@[^/]+\//, '');
    const id = nodeId('package', short);
    known.set(name, id);
    nodes.push({
      id,
      type: 'package',
      label: short,
      summary: truncate(pkg.description || ''),
      path: `packages/${entry.name}`,
      metrics: { version: pkg.version || '', package: name },
    });
  }

  for (const entry of await readDirSafe(root)) {
    if (!entry.isDirectory()) continue;
    const manifest = path.join(root, entry.name, 'package.json');
    if (!(await pathExists(manifest))) continue;
    let pkg;
    try {
      pkg = JSON.parse(await readFileSafe(manifest));
    } catch {
      continue;
    }
    const fromId = known.get(String(pkg.name || ''));
    if (!fromId) continue;
    const deps = {
      ...(pkg.dependencies || {}),
      ...(pkg.peerDependencies || {}),
      ...(pkg.optionalDependencies || {}),
    };
    for (const dep of Object.keys(deps)) {
      const target = known.get(dep);
      if (target && target !== fromId) {
        edges.push({ source: fromId, target, type: 'depends_on' });
      }
    }
  }

  return { nodes, edges };
}

const GET_SLUG_RE = /function\s+get_slug\s*\(\s*\)\s*\{\s*return\s+['"]([^'"]+)['"]/;
const GET_NAME_RE = /function\s+get_name\s*\(\s*\)\s*\{\s*return\s+(?:__\(\s*)?['"]([^'"]+)['"]/;

/** Parse one PHP tool file into `{ slug, name }`, or null when it is not a tool. */
export function parseToolFile(source, fileName) {
  const text = String(source ?? '');
  const slug = GET_SLUG_RE.exec(text);
  if (!slug) return null;
  const name = GET_NAME_RE.exec(text);
  return {
    slug: slug[1],
    name: name ? name[1] : humanize(slugify(slug[1])),
  };
}

function parseToolsInFiles(files, sources) {
  const tools = [];
  for (let i = 0; i < files.length; i++) {
    const parsed = parseToolFile(sources[i], files[i]);
    if (parsed) tools.push(parsed);
  }
  return tools.sort((a, b) => (a.slug < b.slug ? -1 : a.slug > b.slug ? 1 : 0));
}

export async function collectToolkits(repoDir) {
  const root = path.join(repoDir, 'addons', 'pro', 'includes', 'tools');
  const nodes = [];
  const groups = {};
  let total = 0;

  for (const entry of await readDirSafe(root)) {
    if (!entry.isDirectory()) continue;
    const dir = path.join(root, entry.name);
    const files = await walk(dir, (name) => name.endsWith('.php'));
    const sources = await Promise.all(files.map((file) => readFileSafe(file)));
    const tools = parseToolsInFiles(files, sources);
    const id = nodeId('toolkit', entry.name);
    total += tools.length;
    groups[id] = { label: humanize(entry.name), count: tools.length, tools };
    nodes.push({
      id,
      type: 'toolkit',
      label: humanize(entry.name),
      summary: `${tools.length} ${tools.length === 1 ? 'tool' : 'tools'}`,
      path: `addons/pro/includes/tools/${entry.name}`,
      metrics: { tools: tools.length },
    });
  }

  const baseDir = path.join(repoDir, 'includes', 'tools');
  const baseFiles = await walk(baseDir, (name) => name.endsWith('.php'));
  const baseSources = await Promise.all(baseFiles.map((file) => readFileSafe(file)));
  const baseTools = parseToolsInFiles(baseFiles, baseSources);
  total += baseTools.length;
  groups['toolkit:base'] = { label: 'Base tools', count: baseTools.length, tools: baseTools };
  nodes.push({
    id: 'toolkit:base',
    type: 'toolkit',
    label: 'Base tools',
    summary: `${baseTools.length} tools in NV oOS core`,
    path: 'includes/tools',
    metrics: { tools: baseTools.length },
  });

  nodes.sort((a, b) => (a.id < b.id ? -1 : 1));
  return { nodes, groups, total };
}

const PROVIDER_LABELS = {
  openai: 'OpenAI',
  gemini: 'Google Gemini',
  anthropic: 'Anthropic',
  ollama: 'Ollama',
  lm_studio: 'LM Studio',
  huggingface: 'Hugging Face',
  cloudflare: 'Cloudflare',
  deepseek: 'DeepSeek',
  baseten: 'Baseten',
  digitalocean: 'DigitalOcean',
  kimi: 'Kimi',
  nvidia: 'NVIDIA',
  openrouter: 'OpenRouter',
  unsloth: 'Unsloth',
  zai: 'Z.ai',
  azure: 'Azure OpenAI',
  embedded: 'Embedded LLM',
  webllm: 'WebLLM',
  typesafe: 'TypeSafe Jev',
};

const MODEL_CATALOG_PATH = 'includes/data/model-catalog.json';

/** Provider slug → configured model count from the model catalog (`models[].provider`). */
async function readCatalogProviders(repoDir) {
  const counts = new Map();
  const raw = await readFileSafe(path.join(repoDir, 'includes', 'data', 'model-catalog.json'));
  if (!raw) return counts;
  let catalog;
  try {
    catalog = JSON.parse(raw);
  } catch {
    return counts;
  }
  const models = Array.isArray(catalog?.models) ? catalog.models : [];
  for (const model of models) {
    const provider = typeof model?.provider === 'string' ? model.provider.trim() : '';
    if (!provider) continue;
    counts.set(provider, (counts.get(provider) || 0) + 1);
  }
  return counts;
}

/**
 * Every provider the plugin routes to, mirroring
 * `WP_MCP_AI_Model_Config::get_all_provider_slugs()`: each provider-client
 * class under `includes/infrastructure/providers/` plus every provider
 * configured in `includes/data/model-catalog.json` (Azure, Embedded, WebLLM
 * and TypeSafe Jev have catalog entries but no dedicated client class).
 */
export async function collectProviders(repoDir) {
  const clients = new Map();
  const root = path.join(repoDir, 'includes', 'infrastructure', 'providers');
  for (const entry of await readDirSafe(root)) {
    if (!entry.isFile() || !entry.name.endsWith('.php')) continue;
    const match = /^class-wp-mcp-ai-(.+)-provider-client\.php$/.exec(entry.name);
    if (!match) continue;
    const slug = match[1].replace(/-/g, '_');
    if (!clients.has(slug)) clients.set(slug, `includes/infrastructure/providers/${entry.name}`);
  }
  const catalog = await readCatalogProviders(repoDir);
  const nodes = [];
  for (const slug of new Set([...clients.keys(), ...catalog.keys()])) {
    const models = catalog.get(slug) || 0;
    const clientPath = clients.get(slug);
    const summary = [
      clientPath ? 'Model provider client' : '',
      models ? `${models} catalog ${models === 1 ? 'model' : 'models'}` : '',
    ]
      .filter(Boolean)
      .join(' · ');
    nodes.push({
      id: nodeId('provider', slug),
      type: 'provider',
      label: PROVIDER_LABELS[slug] || humanize(slug.replace(/_/g, '-')),
      summary,
      path: clientPath || MODEL_CATALOG_PATH,
      ...(models ? { metrics: { models } } : {}),
    });
  }
  nodes.sort((a, b) => (a.id < b.id ? -1 : 1));
  return nodes;
}

export async function collectDocAreas(repoDir) {
  const root = path.join(repoDir, 'docs');
  const nodes = [];
  for (const entry of await readDirSafe(root)) {
    if (!entry.isDirectory()) continue;
    const dir = path.join(root, entry.name);
    const files = await walk(dir, (name) => name.endsWith('.md'));
    nodes.push({
      id: nodeId('doc-area', entry.name),
      type: 'doc-area',
      label: entry.name,
      summary: `${files.length} markdown ${files.length === 1 ? 'file' : 'files'}`,
      path: `docs/${entry.name}`,
      metrics: { files: files.length },
    });
  }
  nodes.sort((a, b) => (a.id < b.id ? -1 : 1));
  return nodes;
}

const PROPOSAL_FILE_RE = /^(\d{3})-(.+)\.md$/;

/** At most this many explicit `Related:` targets per proposal keep the graph sparse. */
const MAX_RELATED_PROPOSALS = 5;

/** A line that declares relations: `**Related:**`, `> Related in-repo work:`, `See also:`. */
const RELATED_DECL_RE =
  /^\s{0,3}(?:>\s*)?(?:\*\*|__)?\s*(?:related(?:\s+(?:documents?|proposals?|plans?|work|in-repo work))?|see also)\s*(?:\*\*|__)?\s*:/i;

/** Any way a proposal number is written inside a relation block. */
const PROPOSAL_REF_RE =
  /\]\(\.?\/?(\d{3})-[^)]*\.md\)|`?(\d{3})-[a-z0-9][a-z0-9-]*\.md`?|\bproposal\s+(\d{3})\b|\b(\d{3})\b/gi;

/** Status declaration: `**Status:** x`, `> Status: x`, `- **Status:** x`, `| **Status** | x |`. */
const STATUS_DECL_RE = /^\s{0,3}(?:[-*+]\s+)?(?:>\s*)?(?:\*\*|__)?\s*status\s*(?:\*\*|__)?\s*[:|]\s*(.+?)\s*$/i;

/** Date declaration: `**Date:** x`, `> Created: x`, `| **Introduced** | x |`. */
const DATE_DECL_RE =
  /^\s{0,3}(?:[-*+]\s+)?(?:>\s*)?(?:\*\*|__)?\s*(?:date|created|introduced|drafted)\s*(?:\*\*|__)?\s*[:|]\s*(.+?)\s*$/i;

/** Markdown table metadata row: `| **Introduced** | Drafted August 2026 |`. */
const TABLE_DECL_RE = /^\s*\|\s*(?:\*\*|__)?\s*([a-z][a-z ]{1,24}?)\s*(?:\*\*|__)?\s*\|\s*(.+?)\s*\|/i;

/** A date label embedded in another metadata line (`> Status: … · Date: 2026-10-07`). */
const INLINE_DATE_RE = /\b(?:date|created|introduced)\b\s*(?:\*\*|__)?\s*[:|]\s*(?:\*\*|__)?\s*(.+)$/i;

/**
 * Proposal numbers named in the explicit `Related:` / `See also` declarations
 * of `text`, capped at `limit`. Body cross-links are intentionally ignored:
 * linking every mention turned 224 proposals into one dense ring of edges.
 */
export function relatedProposalNumbers(text, knownNumbers, limit = Infinity) {
  const lines = String(text ?? '').replace(/\r/g, '').split('\n');
  const found = [];
  const seen = new Set();
  for (let i = 0; i < lines.length && found.length < limit; i++) {
    if (!RELATED_DECL_RE.test(lines[i])) continue;
    // The declaration continues over following lines until a blank line or heading.
    const block = [lines[i]];
    for (let j = i + 1; j < lines.length && block.length < 8; j++) {
      const line = lines[j].trim();
      if (!line || line.startsWith('#') || line.startsWith('---')) break;
      block.push(lines[j]);
    }
    const source = block.join(' ');
    PROPOSAL_REF_RE.lastIndex = 0;
    let match;
    while (found.length < limit && (match = PROPOSAL_REF_RE.exec(source))) {
      const number = match[1] || match[2] || match[3] || match[4];
      if (!number || seen.has(number) || !knownNumbers.has(number)) continue;
      seen.add(number);
      found.push(number);
    }
  }
  return found;
}

/** Status line, full date and month hint from the first ~40 lines of a proposal. */
export function proposalMetadata(text) {
  const lines = String(text ?? '')
    .replace(/\r/g, '')
    .split('\n')
    .slice(0, 40);
  let status = '';
  let date = '';
  let month = '';
  const clean = (value) => String(value ?? '').replace(/\*\*|__/g, '').replace(/\s+/g, ' ').trim();
  const takeDate = (value) => {
    if (date) return;
    const full = parseProposalDate(value);
    if (full) {
      date = full;
    } else if (!month) {
      month = parseProposalMonth(value);
    }
  };
  for (const raw of lines) {
    const line = raw.trim();
    if (!line) continue;
    const statusDecl = !status ? STATUS_DECL_RE.exec(line) : null;
    if (statusDecl) status = clean(statusDecl[1]);
    const dateDecl = DATE_DECL_RE.exec(line);
    if (dateDecl) takeDate(dateDecl[1]);
    const tableRow = TABLE_DECL_RE.exec(line);
    if (tableRow) {
      const key = tableRow[1].trim().toLowerCase();
      if (!status && key === 'status') status = clean(tableRow[2]);
      if (/^(?:date|created|introduced|drafted)$/.test(key)) takeDate(tableRow[2]);
    }
    if (!date) {
      const inline = INLINE_DATE_RE.exec(line);
      if (inline) takeDate(inline[1]);
    }
  }
  return { status, date, month };
}

export async function collectProposals(repoDir) {
  const root = path.join(repoDir, 'docs', 'project', 'proposals');
  const files = (await readDirSafe(root))
    .filter((entry) => entry.isFile() && PROPOSAL_FILE_RE.test(entry.name))
    .map((entry) => entry.name)
    .sort();

  const byNumber = new Map();
  for (const file of files) {
    const number = PROPOSAL_FILE_RE.exec(file)[1];
    if (!byNumber.has(number)) byNumber.set(number, []);
    byNumber.get(number).push(file);
  }

  const knownNumbers = new Set(byNumber.keys());
  const nodes = [];
  const relations = new Map();

  for (const [number, group] of [...byNumber.entries()].sort()) {
    const primary =
      group.find((f) => f.endsWith('-proposal.md')) || group[0];
    const texts = await Promise.all(group.map((f) => readFileSafe(path.join(root, f))));
    const primaryText = texts[group.indexOf(primary)] || '';

    const heading = /^#\s+(.+)$/m.exec(primaryText);
    let title = heading ? heading[1].trim() : primary;
    title = title
      .replace(/^Proposal\s+\d+\s*[—–-]\s*/i, '')
      .replace(/^\d{3}\s*[—–-]\s*/, '')
      .replace(/\s*\(Proposal\s+\d+\)\s*$/i, '')
      .trim();

    const meta = proposalMetadata(primaryText);

    nodes.push({
      id: nodeId('proposal', number),
      type: 'proposal',
      label: `${number} · ${truncate(title, 46)}`,
      summary: title,
      status: normalizeStatus(meta.status),
      ...(meta.date ? { created_at: meta.date } : {}),
      path: `docs/project/proposals/${primary}`,
      metrics: {
        files: group.length,
        number,
        ...(meta.month && !meta.date ? { introduced: meta.month } : {}),
      },
    });

    const related = [];
    for (const text of texts) {
      const remaining = MAX_RELATED_PROPOSALS - related.length;
      if (remaining <= 0) break;
      for (const other of relatedProposalNumbers(text, knownNumbers, remaining)) {
        if (other !== number && !related.includes(other)) related.push(other);
      }
    }
    for (const other of related) {
      const key = number < other ? `${number}|${other}` : `${other}|${number}`;
      if (!relations.has(key)) {
        relations.set(key, { source: nodeId('proposal', number), target: nodeId('proposal', other) });
      }
    }
  }

  const edges = [...relations.values()].map((pair) => ({ ...pair, type: 'related_to' }));
  return { nodes, edges };
}

const WP_ORG_ASSETS_DIR = '.wordpress-org';

/** Title and stable tag from a WordPress.org `readme.txt` header. */
function readmeHeader(text) {
  const title = /^===\s*(.+?)\s*===$/m.exec(text);
  const stable = /^Stable tag:\s*(.+)$/m.exec(text);
  return { title: title ? title[1].trim() : '', version: stable ? stable[1].trim() : '' };
}

function listingNode(slug, header, dirPath) {
  return {
    id: nodeId('listing', slug),
    type: 'listing',
    label: header.title || slug,
    summary: 'WordPress.org plugin listing',
    path: dirPath,
    metrics: { version: header.version },
  };
}

/**
 * WordPress.org slug for an addon: the main plugin file's `Text Domain`
 * (which must match the wp.org slug), falling back to the folder name.
 */
async function addonListingSlug(dir, folder) {
  for (const entry of await readDirSafe(dir)) {
    if (!entry.isFile() || !entry.name.endsWith('.php')) continue;
    const text = await readFileSafe(path.join(dir, entry.name));
    if (!/^\s*\*\s*Plugin Name:/m.test(text)) continue;
    const domain = /^\s*\*\s*Text Domain:\s*([^\s*]+)/m.exec(text);
    if (domain && SAFE_SLUG_RE.test(domain[1])) return domain[1];
    return folder;
  }
  return folder;
}

/**
 * WordPress.org listings: standalone plugins under `plugins/` that ship a
 * `readme.txt`, and addons that ship a `readme.txt` beside a `.wordpress-org/`
 * assets mirror (the check in marker — `addons/embedded` and `addons/page-agent`
 * have a readme but no published listing).
 */
export async function collectListings(repoDir) {
  const nodes = [];
  const pluginsRoot = path.join(repoDir, 'plugins');
  for (const entry of await readDirSafe(pluginsRoot)) {
    if (!entry.isDirectory() || !SAFE_SLUG_RE.test(entry.name)) continue;
    const readme = path.join(pluginsRoot, entry.name, 'readme.txt');
    if (!(await pathExists(readme))) continue;
    nodes.push(listingNode(entry.name, readmeHeader(await readFileSafe(readme)), `plugins/${entry.name}`));
  }
  const addonsRoot = path.join(repoDir, 'addons');
  for (const entry of await readDirSafe(addonsRoot)) {
    if (!entry.isDirectory() || !SAFE_SLUG_RE.test(entry.name)) continue;
    const dir = path.join(addonsRoot, entry.name);
    const readme = path.join(dir, 'readme.txt');
    if (!(await pathExists(readme))) continue;
    if (!(await pathExists(path.join(dir, WP_ORG_ASSETS_DIR)))) continue;
    const slug = await addonListingSlug(dir, entry.name);
    nodes.push(listingNode(slug, readmeHeader(await readFileSafe(readme)), `addons/${entry.name}`));
  }
  nodes.sort((a, b) => (a.id < b.id ? -1 : 1));
  return nodes;
}

/**
 * Human title for an addon/example from its README H1: strips markup,
 * `(Proposal NNN …)` tags and the long "Open Operator System (NV oOS)" form
 * that repeats the studio name. Falls back to the humanised folder name.
 */
export function moduleTitle(readme, slug) {
  const heading = /^#\s+(.+?)\s*$/m.exec(String(readme ?? ''));
  let title = heading ? heading[1] : '';
  title = title
    .replace(/`/g, '')
    .replace(/\*\*/g, '')
    .replace(/\s*\(Proposal\b[^)]*\)/gi, '')
    .replace(/\s+[—–-]\s+Proposal\s+\d+.*$/i, '')
    .replace(/Open Operator System \(NV oOS\)/g, 'NV oOS')
    .replace(/\s+/g, ' ')
    .trim();
  if (title.length > 48) {
    const paren = title.indexOf(' (');
    if (paren >= 12) title = title.slice(0, paren).trim();
  }
  if (title.length > 48) {
    const head = title.split(/\s+[—–-]\s+/)[0];
    if (head.length >= 12) title = head.trim();
  }
  return truncate(title, 48) || humanize(slug);
}

/** First prose paragraph of a README with badges, links and emphasis stripped. */
export function readmeLead(readme) {
  for (const raw of String(readme ?? '').replace(/\r/g, '').split('\n')) {
    const line = raw.trim();
    if (!line) continue;
    if (/^(?:#|>|!|\||<|={3,}|-{3,}|[-*+]\s|\d+[.)]\s|\[[^\]]+\]:)/.test(line)) continue;
    const text = line
      .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
      .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
      .replace(/[*_`]+/g, '')
      .replace(/\s+/g, ' ')
      .trim();
    if (text.length >= 24) return text;
  }
  return '';
}

const MODULE_MANIFESTS = ['package.json', 'composer.json'];
const MODULE_READMES = ['README.md', 'readme.md', 'Readme.md', 'README.MD', 'readme.txt'];

async function readModuleFacts(dir, slug) {
  let summary = '';
  let version = '';
  for (const manifest of MODULE_MANIFESTS) {
    let parsed;
    try {
      parsed = JSON.parse(await readFileSafe(path.join(dir, manifest)));
    } catch {
      continue;
    }
    if (!parsed || typeof parsed !== 'object') continue;
    if (!summary && typeof parsed.description === 'string') summary = parsed.description;
    if (!version && typeof parsed.version === 'string') version = parsed.version;
    if (summary && version) break;
  }
  let readme = '';
  for (const name of MODULE_READMES) {
    readme = await readFileSafe(path.join(dir, name));
    if (readme) break;
  }
  return {
    label: moduleTitle(readme, slug),
    summary: truncate(summary || readmeLead(readme) || ''),
    version,
  };
}

/**
 * Every valid subdirectory of `folder` as a node. The CI sparse checkout only
 * materialises the README/manifest of each addon/example, so the labels and
 * summaries come from those files; a directory without them still gets a node.
 */
async function collectModules(repoDir, folder, type) {
  const root = path.join(repoDir, folder);
  const nodes = [];
  for (const entry of await readDirSafe(root)) {
    if (!entry.isDirectory() || !SAFE_SLUG_RE.test(entry.name)) continue;
    const facts = await readModuleFacts(path.join(root, entry.name), entry.name);
    nodes.push({
      id: nodeId(type, entry.name),
      type,
      label: facts.label,
      summary: facts.summary,
      path: `${folder}/${entry.name}`,
      ...(facts.version ? { metrics: { version: facts.version } } : {}),
    });
  }
  nodes.sort((a, b) => (a.id < b.id ? -1 : 1));
  return nodes;
}

/** Addon directories under `addons/` (the Pro addon included). */
export function collectAddons(repoDir) {
  return collectModules(repoDir, 'addons', 'addon');
}

/** Example apps under `examples/`. */
export function collectExamples(repoDir) {
  return collectModules(repoDir, 'examples', 'example');
}

/**
 * Per-path git history within `sinceDays`: `{ first, last, heat }` where heat
 * is the number of commits touching the path in the last 14 days. Shallow
 * clones simply report what they have — never a fabricated date.
 */
export async function collectGitHistory(repoDir, { sinceDays = 90, now = Date.now() } = {}) {
  const result = { files: new Map(), dirs: new Map(), window: { sinceDays, from: null, to: null, commits: 0 } };
  let stdout = '';
  try {
    const out = await execFileAsync(
      'git',
      [
        '-C',
        repoDir,
        '-c',
        'core.quotepath=false',
        'log',
        `--since=${sinceDays} days ago`,
        // --no-renames is load-bearing in a partial (blob:none) clone: without
        // it rename detection reads blob content, and every missing blob turns
        // into a lazy promisor fetch. The CI checkout is partial, so the daily
        // run hung on this until the flag was added.
        '--no-renames',
        '--format=C%ct',
        '--name-only',
      ],
      { maxBuffer: 64 * 1024 * 1024, timeout: GIT_HISTORY_TIMEOUT_MS }
    );
    stdout = out.stdout || '';
  } catch {
    return result;
  }

  const hotCutoff = Math.floor(now / 1000) - 14 * 86400;
  let current = 0;
  let commits = 0;
  let minTs = Infinity;
  let maxTs = 0;

  const bump = (map, key, ts) => {
    let entry = map.get(key);
    if (!entry) {
      entry = { first: ts, last: ts, heat: 0 };
      map.set(key, entry);
    }
    if (ts < entry.first) entry.first = ts;
    if (ts > entry.last) entry.last = ts;
    if (ts >= hotCutoff) entry.heat += 1;
  };

  const ancestorCache = new Map();
  const ancestors = (filePath) => {
    if (ancestorCache.has(filePath)) return ancestorCache.get(filePath);
    const parts = filePath.split('/');
    const list = [];
    for (let i = 1; i < parts.length; i++) list.push(parts.slice(0, i).join('/'));
    ancestorCache.set(filePath, list);
    return list;
  };

  for (const line of stdout.split('\n')) {
    if (line.startsWith('C') && /^C\d+$/.test(line)) {
      current = Number(line.slice(1));
      commits += 1;
      if (current < minTs) minTs = current;
      if (current > maxTs) maxTs = current;
      continue;
    }
    const filePath = line.trim();
    if (!filePath || !current) continue;
    bump(result.files, filePath, current);
    for (const dir of ancestors(filePath)) bump(result.dirs, dir, current);
  }

  result.window.commits = commits;
  result.window.from = Number.isFinite(minTs) ? new Date(minTs * 1000).toISOString() : null;
  result.window.to = maxTs ? new Date(maxTs * 1000).toISOString() : null;
  return result;
}

/** Resolve git stats for a node path (file or directory, first hit wins on dirs). */
export function statsForPath(history, nodePath) {
  if (!nodePath) return null;
  const file = history.files.get(nodePath);
  if (file) return file;
  return history.dirs.get(String(nodePath).replace(/\/+$/, '')) || null;
}

export function isoFromUnix(ts) {
  return ts ? new Date(ts * 1000).toISOString() : undefined;
}

/**
 * Birth date of every path in the repository's full history: the earliest
 * commit that *added* it (`--diff-filter=A --no-renames`, so only commits and
 * trees are read — never blob content, which is what a partial clone would
 * fetch one by one). `dirs` aggregates the minimum over each directory prefix.
 *
 * A shallow clone's boundary commit is not a birth: whatever it introduced is
 * excluded rather than reported as created on the boundary date. `root` is the
 * repository's own birth (earliest root-commit date) on a full clone and null
 * on a shallow one, where the root is the clone boundary.
 */
export async function collectBirthDates(repoDir, { timeoutMs = GIT_HISTORY_TIMEOUT_MS } = {}) {
  const result = { files: new Map(), dirs: new Map(), root: null, shallow: false };
  const git = async (args, timeout) =>
    (await execFileAsync('git', ['-C', repoDir, ...args], { maxBuffer: 128 * 1024 * 1024, timeout })).stdout || '';

  let shallow = false;
  try {
    shallow = (await git(['rev-parse', '--is-shallow-repository'], 10000)).trim() === 'true';
  } catch {
    return result;
  }
  result.shallow = shallow;

  const boundary = new Set();
  try {
    const roots = await git(['rev-list', '--max-parents=0', '--timestamp', 'HEAD'], 30000);
    for (const line of roots.split('\n')) {
      const ts = Number(line.trim().split(/\s+/)[0]);
      if (!Number.isFinite(ts) || ts <= 0) continue;
      if (shallow) boundary.add(ts);
      else if (result.root === null || ts < result.root) result.root = ts;
    }
  } catch {
    // No roots means we cannot tell a birth from the boundary: trust nothing.
    if (shallow) return result;
  }

  let stdout = '';
  try {
    stdout = await git(
      [
        '-c',
        'core.quotepath=false',
        'log',
        '--diff-filter=A',
        // Same reason as collectGitHistory: rename detection would read blobs.
        '--no-renames',
        '--format=C%ct',
        '--name-only',
      ],
      timeoutMs
    );
  } catch {
    return result;
  }

  const ancestorCache = new Map();
  const ancestors = (filePath) => {
    if (ancestorCache.has(filePath)) return ancestorCache.get(filePath);
    const parts = filePath.split('/');
    const list = [];
    for (let i = 1; i < parts.length; i++) list.push(parts.slice(0, i).join('/'));
    ancestorCache.set(filePath, list);
    return list;
  };

  let current = 0;
  for (const line of stdout.split('\n')) {
    if (/^C\d+$/.test(line)) {
      current = Number(line.slice(1));
      continue;
    }
    const filePath = line.trim();
    if (!filePath || !current) continue;
    const known = result.files.get(filePath);
    if (known === undefined || current < known) result.files.set(filePath, current);
  }

  // Drop boundary additions before aggregating directories, so one boundary
  // file cannot wipe out the directory's later (real) birth.
  if (boundary.size) {
    for (const [key, ts] of [...result.files.entries()]) {
      if (boundary.has(ts)) result.files.delete(key);
    }
  }
  for (const [filePath, ts] of result.files) {
    for (const dir of ancestors(filePath)) {
      const known = result.dirs.get(dir);
      if (known === undefined || ts < known) result.dirs.set(dir, ts);
    }
  }
  return result;
}

/** Earliest add timestamp for a node path (exact file first, then its directory). */
export function birthForPath(births, nodePath) {
  if (!births || !nodePath) return null;
  const clean = String(nodePath).replace(/\/+$/, '');
  if (births.files.has(clean)) return births.files.get(clean);
  if (births.dirs.has(clean)) return births.dirs.get(clean);
  return null;
}
