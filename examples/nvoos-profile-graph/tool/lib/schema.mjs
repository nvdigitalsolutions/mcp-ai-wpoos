// SPDX-License-Identifier: MIT
/**
 * @fileoverview Graph contract for the NV oOS profile living graph (Proposal 236).
 *
 * Invariant: node ids are `type:slug` and stable across runs; every edge
 * references an existing node; serialisation is deterministic (sorted ids,
 * rounded coordinates) so a daily rebuild only commits when facts changed.
 * Not a storage or query layer — pure shapes, validation and finalisation.
 */

export const GRAPH_SCHEMA = 'nvoos-profile-graph/v1';
export const META_SCHEMA = 'nvoos-profile-graph-meta/v1';
export const HISTORY_SCHEMA = 'nvoos-profile-graph-history/v1';
export const TOOLS_SCHEMA = 'nvoos-profile-graph-tools/v1';

/** Node types, with the human label and the icon glyph slug used by the theme engine. */
export const NODE_TYPES = {
  studio: { label: 'Studio', icon: 'building' },
  product: { label: 'Product', icon: 'cube' },
  repo: { label: 'Repository', icon: 'code' },
  toolkit: { label: 'Toolkit', icon: 'grid' },
  addon: { label: 'Addon', icon: 'grid' },
  example: { label: 'Example', icon: 'page' },
  skill: { label: 'Skill', icon: 'bulb' },
  agent: { label: 'Agent', icon: 'bot' },
  package: { label: 'Package', icon: 'file' },
  proposal: { label: 'Proposal', icon: 'doc' },
  'doc-area': { label: 'Docs', icon: 'page' },
  provider: { label: 'Provider', icon: 'star' },
  listing: { label: 'WP.org listing', icon: 'external' },
  tool: { label: 'Tool', icon: 'link' },
};

export const EDGE_TYPES = [
  'contains',
  'owns',
  'belongs_to',
  'related_to',
  'published_as',
  'depends_on',
  'uses',
  'implements',
  'documents',
];

export const PROPOSAL_STATUSES = ['shipped', 'partial', 'in-progress', 'proposed', 'unknown'];

/** Normalise a slug into a safe id fragment. */
export function slugify(value) {
  return String(value ?? '')
    .trim()
    .toLowerCase()
    .replace(/['"]/g, '')
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 120);
}

/** Build a stable node id (`type:slug`). */
export function nodeId(type, slug) {
  if (!NODE_TYPES[type]) {
    throw new Error(`Unknown node type: ${type}`);
  }
  return `${type}:${slugify(slug)}`;
}

/**
 * Validate a graph. Returns an array of human-readable errors (empty = valid).
 * Never throws so the builder can print every problem in one pass.
 */
export function validateGraph(graph) {
  const errors = [];
  if (!graph || typeof graph !== 'object') {
    return ['graph is not an object'];
  }
  if (graph.schema !== GRAPH_SCHEMA) {
    errors.push(`schema must be "${GRAPH_SCHEMA}" (got ${JSON.stringify(graph.schema)})`);
  }
  const nodes = Array.isArray(graph.nodes) ? graph.nodes : [];
  const edges = Array.isArray(graph.edges) ? graph.edges : [];
  if (!nodes.length) {
    errors.push('graph has no nodes');
  }

  const ids = new Set();
  for (const node of nodes) {
    if (!node || typeof node.id !== 'string' || !node.id) {
      errors.push('node is missing an id');
      continue;
    }
    if (ids.has(node.id)) {
      errors.push(`duplicate node id: ${node.id}`);
    }
    ids.add(node.id);
    if (!NODE_TYPES[node.type]) {
      errors.push(`unknown node type "${node.type}" (${node.id})`);
    }
    if (typeof node.label !== 'string' || !node.label.trim()) {
      errors.push(`missing label: ${node.id}`);
    }
    if (!Number.isFinite(node.x) || !Number.isFinite(node.y)) {
      errors.push(`missing position: ${node.id}`);
    }
    if (node.z !== undefined && !Number.isFinite(node.z)) {
      errors.push(`invalid depth: ${node.id}`);
    }
    if (node.type === 'proposal' && !PROPOSAL_STATUSES.includes(node.status)) {
      errors.push(`invalid proposal status "${node.status}" (${node.id})`);
    }
  }

  const allowed = new Set(EDGE_TYPES);
  const seenEdges = new Set();
  for (const edge of edges) {
    if (!edge || !ids.has(edge.source) || !ids.has(edge.target)) {
      errors.push(`edge references a missing node: ${edge?.source} -> ${edge?.target}`);
      continue;
    }
    if (edge.source === edge.target) {
      errors.push(`self edge: ${edge.source}`);
    }
    if (!allowed.has(edge.type)) {
      errors.push(`unknown edge type "${edge.type}" (${edge.source} -> ${edge.target})`);
    }
    const key = `${edge.source}|${edge.target}|${edge.type}`;
    if (seenEdges.has(key)) {
      errors.push(`duplicate edge: ${key}`);
    }
    seenEdges.add(key);
  }

  return errors;
}

/**
 * Deterministic label-propagation communities over the undirected graph.
 * Sorted iteration + lexicographic tie-breaks keep the result byte-stable.
 * Returns Map<nodeId, "c1…cN"> with communities numbered by size then name.
 */
export function assignCommunities(nodes, edges, maxIterations = 24) {
  const ids = nodes.map((n) => n.id).sort();
  const neighbours = new Map(ids.map((id) => [id, new Map()]));
  for (const edge of edges) {
    if (!neighbours.has(edge.source) || !neighbours.has(edge.target)) continue;
    const a = neighbours.get(edge.source);
    const b = neighbours.get(edge.target);
    a.set(edge.target, (a.get(edge.target) || 0) + 1);
    b.set(edge.source, (b.get(edge.source) || 0) + 1);
  }

  const label = new Map(ids.map((id) => [id, id]));
  for (let iteration = 0; iteration < maxIterations; iteration++) {
    let changed = false;
    for (const id of ids) {
      const counts = new Map();
      for (const [other, weight] of neighbours.get(id)) {
        const next = label.get(other);
        counts.set(next, (counts.get(next) || 0) + weight);
      }
      if (!counts.size) continue;
      let best = label.get(id);
      let bestCount = -1;
      for (const [candidate, count] of [...counts.entries()].sort((x, y) => (x[0] < y[0] ? -1 : 1))) {
        if (count > bestCount) {
          best = candidate;
          bestCount = count;
        }
      }
      if (best !== label.get(id)) {
        label.set(id, best);
        changed = true;
      }
    }
    if (!changed) break;
  }

  const members = new Map();
  for (const id of ids) {
    const root = label.get(id);
    if (!members.has(root)) members.set(root, []);
    members.get(root).push(id);
  }
  const ordered = [...members.entries()].sort(
    (a, b) => b[1].length - a[1].length || (a[0] < b[0] ? -1 : 1)
  );
  const map = new Map();
  ordered.forEach(([, list], index) => {
    for (const id of list) map.set(id, `c${index + 1}`);
  });
  return map;
}

/**
 * Finalise a graph in place: degrees, communities, rounding, sorting.
 * Returns a new, plain object ready for JSON.stringify.
 */
export function finalizeGraph(graph) {
  const nodes = graph.nodes
    .map((node) => {
      const clean = { ...node };
      clean.label = String(clean.label ?? '').trim() || clean.id;
      if (clean.summary) clean.summary = String(clean.summary).trim();
      clean.x = Number.isFinite(clean.x) ? Math.round(clean.x * 2) / 2 : 0;
      clean.y = Number.isFinite(clean.y) ? Math.round(clean.y * 2) / 2 : 0;
      clean.z = Number.isFinite(clean.z) ? Math.round(clean.z * 2) / 2 : 0;
      return clean;
    })
    .sort((a, b) => (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));

  const edges = graph.edges
    .map((edge) => ({
      source: edge.source,
      target: edge.target,
      type: edge.type,
      ...(edge.weight && edge.weight !== 1 ? { weight: edge.weight } : {}),
    }))
    .sort((a, b) =>
      a.source < b.source ? -1
        : a.source > b.source ? 1
          : a.target < b.target ? -1
            : a.target > b.target ? 1
              : a.type < b.type ? -1
                : a.type > b.type ? 1 : 0
    );

  const degree = new Map(nodes.map((n) => [n.id, 0]));
  for (const edge of edges) {
    degree.set(edge.source, (degree.get(edge.source) || 0) + 1);
    degree.set(edge.target, (degree.get(edge.target) || 0) + 1);
  }
  const community = assignCommunities(nodes, edges);
  for (const node of nodes) {
    node.degree = degree.get(node.id) || 0;
    node.community = community.get(node.id) || 'c1';
  }

  return {
    ...graph,
    schema: GRAPH_SCHEMA,
    nodes,
    edges,
  };
}
