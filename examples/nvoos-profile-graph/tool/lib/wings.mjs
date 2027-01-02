// SPDX-License-Identifier: MIT
/**
 * @fileoverview MemPalace-style `wing` / `room` grouping for every node.
 *
 * Naming mirrors the NV oOS memory system (`wing` = hierarchical scope,
 * `room` = sub-scope inside the wing) and Graphify's memory bridge
 * (`wing:*` / `room:*` nodes). The profile graph invents nothing: both fields
 * come from the curated containment edges the builder already emits.
 *
 *   - wing = the owning scope: a curated product (`nv-oos`, `pro-toolkit`,
 *     `content-graph`, …), or `studio` for the studio itself, its products
 *     and the repos no product claims;
 *   - room = the node's kind inside the wing (`proposals`, `skills`, `agents`,
 *     `docs`, `packages`, `providers`, `toolkits`, `addons`, `examples`,
 *     `listings`, `repos`, `products`, `studio`).
 */

export const ROOM_BY_TYPE = {
  studio: 'studio',
  product: 'products',
  repo: 'repos',
  toolkit: 'toolkits',
  addon: 'addons',
  example: 'examples',
  skill: 'skills',
  agent: 'agents',
  package: 'packages',
  proposal: 'proposals',
  'doc-area': 'docs',
  provider: 'providers',
  listing: 'listings',
  tool: 'tools',
};

export const STUDIO_WING = 'studio';

/** Room slug for a node type. */
export function roomFor(type) {
  return ROOM_BY_TYPE[type] || 'other';
}

function slugOf(id) {
  const text = String(id);
  const cut = text.indexOf(':');
  return cut < 0 ? text : text.slice(cut + 1);
}

/**
 * Assign `wing` and `room` on every node in place (deterministic for the same
 * node/edge set). Edges pointing at missing nodes are ignored, never dangling.
 *
 * @param {{nodes: Array<{id:string,type:string,wing?:string,room?:string}>, edges: Array<{source:string,target:string,type:string}>}} facts
 */
export function assignWings(facts) {
  const { nodes, edges } = facts;
  const byId = new Map(nodes.map((node) => [node.id, node]));

  // Curated product ownership: `product contains|published_as|uses node`.
  const productWing = new Map();
  const ordered = [...edges].sort((a, b) =>
    a.source < b.source ? -1 : a.source > b.source ? 1 : a.target < b.target ? -1 : a.target > b.target ? 1 : a.type < b.type ? -1 : a.type > b.type ? 1 : 0
  );
  for (const edge of ordered) {
    const source = byId.get(edge.source);
    const target = byId.get(edge.target);
    if (!source || !target || source.type !== 'product') continue;
    if (edge.type !== 'contains' && edge.type !== 'published_as' && edge.type !== 'uses') continue;
    if (target.type === 'product' || target.type === 'studio') continue;
    if (!productWing.has(target.id)) productWing.set(target.id, slugOf(source.id));
  }

  // Owner links for nodes no product claims directly: `belongs_to` (repo or
  // addon) and `doc-area contains proposal`.
  const parent = new Map();
  for (const edge of ordered) {
    const source = byId.get(edge.source);
    const target = byId.get(edge.target);
    if (!source || !target) continue;
    if (edge.type === 'belongs_to' && !parent.has(source.id)) {
      parent.set(source.id, target.id);
    } else if (edge.type === 'contains' && source.type === 'doc-area' && target.type === 'proposal' && !parent.has(target.id)) {
      parent.set(target.id, source.id);
    }
  }

  const resolve = (id, seen) => {
    const node = byId.get(id);
    if (!node) return STUDIO_WING;
    if (node.type === 'studio' || node.type === 'product') return STUDIO_WING;
    if (productWing.has(id)) return productWing.get(id);
    // A repo no product claims is a studio-level scope, not its own wing.
    if (node.type === 'repo') return STUDIO_WING;
    if (seen.has(id)) return STUDIO_WING;
    seen.add(id);
    const owner = parent.get(id);
    if (owner && byId.has(owner)) return resolve(owner, seen);
    return STUDIO_WING;
  };

  for (const node of nodes) {
    node.wing = resolve(node.id, new Set());
    node.room = roomFor(node.type);
  }

  return facts;
}
