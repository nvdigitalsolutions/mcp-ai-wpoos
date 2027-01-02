// SPDX-License-Identifier: MIT
/**
 * @fileoverview Links Pro toolkits to the addon that ships them and to the
 * proposals that specify them — from explicit evidence only.
 *
 * Evidence (no fuzzy name matching — an incidental mention never links):
 *   - a proposal document that names the toolkit folder
 *     `addons/pro/includes/tools/<slug>`;
 *   - a file inside the toolkit folder that cites `Proposal NNN`;
 *   - the folder's own container: `addons/pro/includes/tools/<slug>` is part
 *     of the Pro add-on (`addon:pro`), `includes/tools` is the base plugin
 *     (`repo:mcp-ai-wpoos`).
 */

import { readdir, readFile } from 'node:fs/promises';
import path from 'node:path';

import { nodeId } from './schema.mjs';

const PROPOSAL_FILE_RE = /^(\d{3})-(.+)\.md$/;
const PRO_TOOLKIT_PREFIX = 'addons/pro/includes/tools/';
const BASE_TOOLKIT_PATH = 'includes/tools';
const TOOLKIT_PATH_RE = /addons\/pro\/includes\/tools\/([a-z0-9][a-z0-9-]*)/g;
const PROPOSAL_CITE_RE = /Proposal\s+(\d{3})/g;

async function readText(file) {
  try {
    return await readFile(file, 'utf8');
  } catch {
    return '';
  }
}

async function listFiles(dir) {
  const out = [];
  let entries;
  try {
    entries = await readdir(dir, { withFileTypes: true });
  } catch {
    return out;
  }
  for (const entry of entries) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) out.push(...(await listFiles(full)));
    else if (entry.isFile()) out.push(full);
  }
  return out;
}

/** Toolkit slugs a text names by their Pro folder path. */
export function toolkitSlugsInText(text) {
  const found = new Set();
  for (const match of String(text).matchAll(TOOLKIT_PATH_RE)) found.add(match[1]);
  return found;
}

/** Proposal numbers a text cites (`Proposal 129`). */
export function proposalNumbersInText(text) {
  const found = new Set();
  for (const match of String(text).matchAll(PROPOSAL_CITE_RE)) found.add(match[1]);
  return found;
}

/**
 * Scan proposal documents and the toolkit folders themselves for explicit
 * references. Returns Map<toolkitSlug, Set<proposalNumber>> restricted to the
 * toolkits and proposals that exist in this build.
 */
export async function collectToolkitLinks(repoDir, { toolkitSlugs, proposalNumbers }) {
  const links = new Map();
  const knownToolkits = new Set(toolkitSlugs);
  const knownProposals = new Set(proposalNumbers);
  const add = (slug, number) => {
    if (!knownToolkits.has(slug) || !knownProposals.has(number)) return;
    if (!links.has(slug)) links.set(slug, new Set());
    links.get(slug).add(number);
  };

  const proposalDir = path.join(repoDir, 'docs', 'project', 'proposals');
  let proposalFiles = [];
  try {
    proposalFiles = (await readdir(proposalDir)).filter((name) => PROPOSAL_FILE_RE.test(name));
  } catch {
    proposalFiles = [];
  }
  for (const file of proposalFiles) {
    const number = PROPOSAL_FILE_RE.exec(file)[1];
    const text = await readText(path.join(proposalDir, file));
    for (const slug of toolkitSlugsInText(text)) add(slug, number);
  }

  for (const slug of toolkitSlugs) {
    const files = await listFiles(path.join(repoDir, PRO_TOOLKIT_PREFIX, slug));
    for (const file of files) {
      if (!/\.(php|md|json)$/i.test(file)) continue;
      for (const number of proposalNumbersInText(await readText(file))) add(slug, number);
    }
  }

  return links;
}

/**
 * Add the toolkit edges: `toolkit belongs_to addon:pro` (Pro toolkits) or
 * `toolkit belongs_to repo:mcp-ai-wpoos` (base toolkit), and
 * `toolkit implements proposal:NNN` for every cited proposal.
 *
 * @param {{nodes: Array<{id:string,type:string,path?:string}>, edges: Array}} facts
 * @param {{links?: Map<string, Set<string>>, addonId?: string, mainRepoId?: string}} options
 */
export function applyToolkitLinks(facts, { links, addonId = 'addon:pro', mainRepoId = 'repo:mcp-ai-wpoos' } = {}) {
  const { nodes, edges } = facts;
  const have = new Set(nodes.map((node) => node.id));
  const add = (source, target, type) => {
    if (have.has(source) && have.has(target) && source !== target) {
      edges.push({ source, target, type });
    }
  };

  for (const node of nodes) {
    if (node.type !== 'toolkit') continue;
    const nodePath = String(node.path || '');
    if (nodePath.startsWith(PRO_TOOLKIT_PREFIX)) add(node.id, addonId, 'belongs_to');
    else if (nodePath === BASE_TOOLKIT_PATH) add(node.id, mainRepoId, 'belongs_to');
  }
  if (links) {
    for (const [slug, numbers] of links) {
      const toolkitId = nodeId('toolkit', slug);
      for (const number of [...numbers].sort()) {
        add(toolkitId, nodeId('proposal', number), 'implements');
      }
    }
  }

  return facts;
}
