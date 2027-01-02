// SPDX-License-Identifier: MIT
/**
 * @fileoverview Evidence-only cross-links between proposals, skills and the
 * artifacts they name or cite — never fuzzy name matching.
 *
 * Evidence:
 *   - a proposal document naming another node's repo path (bounded match:
 *     `examples/<slug>`, `packages/<slug>`, `.agents/skills/<slug>`,
 *     `.github/agents/<slug>.agent.md`, `addons/<slug>`, `plugins/<slug>`);
 *   - a skill's `SKILL.md` naming another node's repo path or a Pro toolkit
 *     folder (`addons/pro/includes/tools/<slug>`);
 *   - a skill, agent, example, addon or package whose own top-level files cite
 *     `Proposal NNN`.
 *
 * Edge direction starts at the artifact: `example/addon/package/agent
 * implements proposal`, `skill documents proposal`, `skill documents <other
 * artifact>` and `skill related_to skill`. The Pro add-on container
 * (`addons/pro`) is never linked by a path mention — every Pro path starts
 * with it, so it is the toolkits (which already implement their proposals)
 * that carry the evidence.
 */

import { readFile } from 'node:fs/promises';
import path from 'node:path';

import { nodeId } from './schema.mjs';
import { proposalNumbersInText, toolkitSlugsInText } from './toolkit-links.mjs';

const PATH_MENTION_TYPES = new Set(['skill', 'agent', 'example', 'addon', 'package', 'listing']);
const CITED_PROPOSAL_TYPES = new Set(['skill', 'agent', 'example', 'addon', 'package']);
const CONTAINER_ADDON = 'addon:pro';

async function readText(file) {
  try {
    return await readFile(file, 'utf8');
  } catch {
    return '';
  }
}

/** Escape a literal path for a RegExp. */
function escapeRe(text) {
  return String(text).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Repo-path spellings a mention may use: the node's own path plus, for a
 * `SKILL.md` or `.agent.md` file, its containing folder (proposals commonly
 * name the folder, not the file).
 */
export function pathVariants(node) {
  const p = String(node?.path || '');
  if (!p) return [];
  if (p.endsWith('/SKILL.md')) return [p, p.slice(0, -'/SKILL.md'.length)];
  if (p.endsWith('.agent.md')) return [p, p.slice(0, -'.agent.md'.length)];
  return [p];
}

/**
 * Bounded matcher for a path mention: the path must start at a boundary (not
 * mid-path, not inside a longer slug) and end at a boundary. A trailing `/` is
 * allowed so `<path>/README.md` or `<path>/src/x.ts` still name the node.
 */
export function pathMentionMatcher(variant) {
  return new RegExp(`(?<![A-Za-z0-9_./-])${escapeRe(variant)}(?![A-Za-z0-9_-])`);
}

/** Top-level files a node may cite a proposal from (never a recursive scan). */
export function ownCitationFiles(node) {
  const base = String(node?.path || '');
  if (!base) return [];
  if (node.type === 'skill' || node.type === 'agent') return [base];
  if (node.type === 'example' || node.type === 'addon') {
    return [`${base}/README.md`, `${base}/readme.md`, `${base}/package.json`, `${base}/composer.json`, `${base}/readme.txt`];
  }
  if (node.type === 'package') return [`${base}/README.md`, `${base}/readme.md`, `${base}/package.json`];
  return [];
}

/**
 * Scan proposal and skill documents for literal path mentions and artifact
 * files for `Proposal NNN` citations.
 *
 * @param {string} repoDir
 * @param {{nodes: Array<{id:string,type:string,path?:string}>}} options
 * @returns {Promise<{mentions: Map<string, Set<string>>, citations: Map<string, Set<string>>}>}
 */
export async function collectCrossLinks(repoDir, { nodes }) {
  const mentions = new Map();
  const citations = new Map();
  const byId = new Map(nodes.map((node) => [node.id, node]));
  const addMention = (source, target) => {
    if (!source || !target || source === target) return;
    if (!mentions.has(source)) mentions.set(source, new Set());
    mentions.get(source).add(target);
  };
  const addCitation = (source, number) => {
    if (!citations.has(source)) citations.set(source, new Set());
    citations.get(source).add(number);
  };

  // Unique-path targets only: a wp.org listing that shares its addon's folder
  // path duplicates the addon node, so the addon is the link target.
  const addonPaths = new Set(nodes.filter((node) => node.type === 'addon' && node.path).map((node) => node.path));
  const matchers = [];
  for (const node of nodes) {
    if (!PATH_MENTION_TYPES.has(node.type) || !node.path) continue;
    if (node.id === CONTAINER_ADDON) continue;
    if (node.type === 'listing' && addonPaths.has(node.path)) continue;
    for (const variant of pathVariants(node)) matchers.push({ node, re: pathMentionMatcher(variant) });
  }

  const sources = nodes.filter((node) => (node.type === 'proposal' || node.type === 'skill') && node.path);
  for (const source of sources) {
    const text = await readText(path.join(repoDir, source.path));
    if (!text) continue;
    for (const { node, re } of matchers) {
      if (node.id === source.id) continue;
      if (re.test(text)) addMention(source.id, node.id);
    }
    if (source.type === 'skill') {
      for (const slug of toolkitSlugsInText(text)) {
        const toolkitId = nodeId('toolkit', slug);
        if (byId.has(toolkitId)) addMention(source.id, toolkitId);
      }
    }
  }

  const proposalIds = new Set(nodes.filter((node) => node.type === 'proposal').map((node) => node.id));
  for (const node of nodes) {
    if (!CITED_PROPOSAL_TYPES.has(node.type) || !node.path) continue;
    let text = '';
    for (const file of ownCitationFiles(node)) text += `\n${await readText(path.join(repoDir, file))}`;
    if (!text.trim()) continue;
    for (const number of proposalNumbersInText(text)) {
      if (proposalIds.has(nodeId('proposal', number))) addCitation(node.id, number);
    }
  }

  return { mentions, citations };
}

/**
 * Push the cross-link edges for every collected mention and citation whose
 * endpoints exist in the graph.
 *
 * @param {{nodes: Array<{id:string,type:string}>, edges: Array}} facts
 * @param {{links?: {mentions?: Map<string, Set<string>>, citations?: Map<string, Set<string>>}}} options
 */
export function applyCrossLinks(facts, { links } = {}) {
  const { nodes, edges } = facts;
  const byId = new Map(nodes.map((node) => [node.id, node]));
  const add = (source, target, type) => {
    if (source === target) return;
    if (!byId.has(source) || !byId.has(target)) return;
    edges.push({ source, target, type });
  };
  if (!links) return facts;

  for (const [sourceId, targets] of links.mentions || []) {
    const source = byId.get(sourceId);
    if (!source) continue;
    for (const targetId of targets) {
      const target = byId.get(targetId);
      if (!target) continue;
      if (source.type === 'proposal') {
        if (target.type === 'skill') add(target.id, source.id, 'documents');
        else add(target.id, source.id, 'implements');
      } else if (source.type === 'skill') {
        if (target.type === 'proposal') add(source.id, target.id, 'documents');
        else if (target.type === 'skill') add(source.id, target.id, 'related_to');
        else add(source.id, target.id, 'documents');
      }
    }
  }

  for (const [sourceId, numbers] of links.citations || []) {
    const source = byId.get(sourceId);
    if (!source) continue;
    for (const number of numbers) {
      const targetId = nodeId('proposal', number);
      if (!byId.has(targetId)) continue;
      add(source.id, targetId, source.type === 'skill' ? 'documents' : 'implements');
    }
  }

  return facts;
}
