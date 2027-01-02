// SPDX-License-Identifier: MIT
/**
 * @fileoverview Deterministic force layout (d3-force) for build-time positions.
 *
 * Invariant: d3-force seeds nodes by index (phyllotaxis) and has no randomness,
 * so the same graph always yields the same x/y — no fcose `randomize:false`
 * collapse to a line. Runs in Node only; the browser consumes the result.
 *
 * Depth (`z`) is a separate deterministic pass, `wingFloors`: the 3D explorer
 * reads it as the memory-palace stack of wings, so it must never depend on
 * iteration order — only on the sorted wing names and the 2D extent.
 */

import { forceCollide, forceLink, forceManyBody, forceSimulation, forceX, forceY } from 'd3-force';

const LINK_DISTANCE = {
  depends_on: 34,
  // Similarity links are declarations, not structure: a long, soft spring so a
  // web of "Related:" references cannot pull a ring around the hub clusters.
  related_to: 170,
  belongs_to: 46,
  contains: 70,
  uses: 42,
  published_as: 44,
  owns: 88,
  documents: 46,
  implements: 46,
};

const LINK_STRENGTH = {
  related_to: 0.05,
  belongs_to: 0.45,
  contains: 0.4,
  owns: 0.4,
  depends_on: 0.4,
};
const DEFAULT_LINK_STRENGTH = 0.32;

function degreeMap(nodes, edges) {
  const degree = new Map(nodes.map((node) => [node.id, 0]));
  for (const edge of edges) {
    degree.set(edge.source, (degree.get(edge.source) || 0) + 1);
    degree.set(edge.target, (degree.get(edge.target) || 0) + 1);
  }
  return degree;
}

/**
 * Lay out `nodes`/`edges`; returns Map<nodeId, {x, y}> centred on the origin.
 *
 * @param {Array<{id:string}>} nodes
 * @param {Array<{source:string,target:string,type?:string}>} edges
 * @param {{iterations?:number,gravity?:number,linkScale?:number,chargeScale?:number}} options
 */
export function layoutGraph(nodes, edges, options = {}) {
  if (!nodes.length) return new Map();
  const ids = new Set(nodes.map((node) => node.id));
  const degree = degreeMap(nodes, edges);
  const simNodes = nodes.map((node) => ({ id: node.id, degree: degree.get(node.id) || 0 }));
  const simLinks = edges
    .filter((edge) => ids.has(edge.source) && ids.has(edge.target) && edge.source !== edge.target)
    .map((edge) => ({ source: edge.source, target: edge.target, type: edge.type || 'related_to' }));

  const linkScale = options.linkScale ?? 1;
  const chargeScale = options.chargeScale ?? 1;

  const sim = forceSimulation(simNodes)
    .force(
      'link',
      forceLink(simLinks)
        .id((node) => node.id)
        .distance((link) => (LINK_DISTANCE[link.type] || 46) * linkScale)
        .strength((link) => LINK_STRENGTH[link.type] ?? DEFAULT_LINK_STRENGTH)
    )
    // Charge grows with degree, and leaves barely repel: a low constant made
    // every degree-1 document push its neighbours out into a shell around the
    // centre (the proposal ring), instead of packing next to its own hub.
    .force('charge', forceManyBody().strength((node) => -(14 + Math.min(150, node.degree * 9)) * chargeScale))
    .force('collide', forceCollide().radius((node) => 8 + Math.sqrt(node.degree + 1) * 3.2).strength(0.9))
    .force('x', forceX(0).strength(options.gravity ?? 0.08))
    .force('y', forceY(0).strength(options.gravity ?? 0.08))
    .stop();

  const iterations = options.iterations ?? 420;
  for (let i = 0; i < iterations; i++) sim.tick();

  let minX = Infinity;
  let minY = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;
  for (const node of simNodes) {
    if (node.x < minX) minX = node.x;
    if (node.x > maxX) maxX = node.x;
    if (node.y < minY) minY = node.y;
    if (node.y > maxY) maxY = node.y;
  }
  const cx = (minX + maxX) / 2;
  const cy = (minY + maxY) / 2;
  const positions = new Map();
  for (const node of simNodes) {
    positions.set(node.id, {
      x: Number.isFinite(node.x) ? node.x - cx : 0,
      y: Number.isFinite(node.y) ? node.y - cy : 0,
    });
  }
  return positions;
}

/**
 * Depth planes for the 3D view: each wing (owning scope, `studio` first) sits
 * on its own floor in sorted order, centred on z = 0. The floor gap is capped
 * at half the 2D extent so a long tail of product wings never stretches the
 * scene into a tower, and shrinks as the wing count grows.
 *
 * @param {Array<{id:string,wing?:string,x?:number,y?:number}>} nodes
 * @returns {Map<string, number>} Map<nodeId, z>
 */
export function wingFloors(nodes) {
  if (!nodes.length) return new Map();
  const wings = [...new Set(nodes.map((node) => node.wing || 'studio'))].sort((a, b) =>
    a === b ? 0 : a === 'studio' ? -1 : b === 'studio' ? 1 : a < b ? -1 : 1
  );
  let extent = 0;
  for (const node of nodes) {
    if (Number.isFinite(node.x)) extent = Math.max(extent, Math.abs(node.x));
    if (Number.isFinite(node.y)) extent = Math.max(extent, Math.abs(node.y));
  }
  const gap = wings.length > 1 ? Math.min(extent * 0.5, (2 * extent) / (wings.length - 1)) : 0;
  const centre = (wings.length - 1) / 2;
  const floor = new Map(wings.map((wing, index) => [wing, (index - centre) * gap]));
  return new Map(nodes.map((node) => [node.id, floor.get(node.wing || 'studio') || 0]));
}
