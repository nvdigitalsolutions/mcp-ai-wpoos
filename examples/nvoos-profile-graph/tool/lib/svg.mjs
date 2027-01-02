// SPDX-License-Identifier: MIT
/**
 * @fileoverview Renders the README constellation SVG and the share card from graph.json.
 *
 * Invariant: static, deterministic SVG (no script) — animation is CSS only and
 * disabled under prefers-reduced-motion; every number printed comes from
 * meta.json, never hard-coded. Does not lay out the full corpus: the SVG shows
 * the curated product/toolkit/package/repo subset only.
 */

import { colorForType, tokens } from '@nvdigitalsolutions/nvoos-graph-theme';
import { layoutGraph } from './layout.mjs';

const FONT = "ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";

function esc(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function num(value) {
  return new Intl.NumberFormat('en-US').format(Number(value) || 0);
}

function round(value) {
  return Math.round(value * 10) / 10;
}

function dateLabel(iso) {
  if (!iso) return '';
  return String(iso).slice(0, 10);
}

const SVG_TYPES = ['studio', 'product', 'toolkit', 'addon', 'example', 'package', 'repo'];
const SVG_EDGE_TYPES = new Set(['contains', 'owns', 'belongs_to', 'depends_on']);

function subsetForSvg(graph) {
  const nodes = graph.nodes.filter((node) => SVG_TYPES.includes(node.type));
  const ids = new Set(nodes.map((node) => node.id));
  const edges = graph.edges.filter(
    (edge) => SVG_EDGE_TYPES.has(edge.type) && ids.has(edge.source) && ids.has(edge.target)
  );
  return { nodes, edges };
}

function degreeMap(nodes, edges) {
  const degree = new Map(nodes.map((node) => [node.id, 0]));
  for (const edge of edges) {
    degree.set(edge.source, (degree.get(edge.source) || 0) + 1);
    degree.set(edge.target, (degree.get(edge.target) || 0) + 1);
  }
  return degree;
}

/** Map normalised positions into a rectangle, preserving aspect ratio. */
function fitPositions(positions, rect) {
  let minX = Infinity;
  let minY = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;
  for (const { x, y } of positions.values()) {
    if (x < minX) minX = x;
    if (x > maxX) maxX = x;
    if (y < minY) minY = y;
    if (y > maxY) maxY = y;
  }
  const bw = Math.max(1, maxX - minX);
  const bh = Math.max(1, maxY - minY);
  const scale = Math.min(rect.w / bw, rect.h / bh);
  const offsetX = rect.x + (rect.w - bw * scale) / 2;
  const offsetY = rect.y + (rect.h - bh * scale) / 2;
  const out = new Map();
  for (const [id, pos] of positions) {
    out.set(id, {
      x: offsetX + (pos.x - minX) * scale,
      y: offsetY + (pos.y - minY) * scale,
    });
  }
  return out;
}

const BASE_CSS = `
  .ng-font { font-family: ${FONT}; }
  .ng-title { font-size: 30px; font-weight: 700; fill: #ecebff; letter-spacing: -0.01em; }
  .ng-kicker { font-size: 11px; font-weight: 700; letter-spacing: .16em; fill: #7c9ff2; }
  .ng-sub { font-size: 13px; fill: #b8bcd4; }
  .ng-muted { font-size: 11px; fill: #8b8fa3; }
  .ng-count { font-size: 13px; fill: #d9d9f5; }
  .ng-count-num { font-weight: 700; fill: #ffffff; }
  .ng-label { font-size: 10px; fill: #cfd0ea; }
  .ng-legend { font-size: 10px; fill: #9a9cc0; }
  @keyframes ng-pulse { 0%, 100% { opacity: .08; } 50% { opacity: .38; } }
  .ng-halo { animation: ng-pulse 2.8s ease-in-out infinite; }
  @media (prefers-reduced-motion: reduce) { .ng-halo { animation: none; opacity: .16; } }
`;

function constellationMarkup({ nodes, edges, rect, visual, labelThreshold = 4, nodeScale = 2.1 }) {
  const positions = layoutGraph(nodes, edges, { idealEdgeLength: 95, nodeRepulsion: 4200, gravity: 0.4 });
  const placed = fitPositions(positions, rect);
  const degree = degreeMap(nodes, edges);
  const t = tokens(visual);
  const parts = [];

  const edgeParts = [];
  for (const edge of edges) {
    const a = placed.get(edge.source);
    const b = placed.get(edge.target);
    if (!a || !b) continue;
    edgeParts.push(
      `<line x1="${round(a.x)}" y1="${round(a.y)}" x2="${round(b.x)}" y2="${round(b.y)}" stroke="#7c9ff2" stroke-opacity="0.16" stroke-width="1"/>`
    );
  }
  parts.push(`<g class="ng-edges">${edgeParts.join('')}</g>`);

  const halos = [];
  const dots = [];
  const circles = [];
  const ordered = [...nodes].sort((a, b) => (degree.get(a.id) || 0) - (degree.get(b.id) || 0));
  for (const node of ordered) {
    const pos = placed.get(node.id);
    if (!pos) continue;
    const deg = degree.get(node.id) || 0;
    const r = Math.min(17, 3.5 + Math.sqrt(deg) * nodeScale);
    const color = colorForType(node.type, visual);
    if (Number(node.heat) > 0) {
      halos.push(
        `<circle class="ng-halo" cx="${round(pos.x)}" cy="${round(pos.y)}" r="${round(r + 7)}" fill="${esc(color)}"/>`
      );
    }
    dots.push(
      `<circle cx="${round(pos.x)}" cy="${round(pos.y)}" r="${round(r)}" fill="${esc(color)}" stroke="${esc(t.border)}" stroke-width="1"><title>${esc(node.label)}</title></circle>`
    );
    circles.push({ x: pos.x, y: pos.y, r });
  }

  // Label placement: priority order + greedy collision avoidance against
  // already-placed labels and node circles (deterministic, no randomness).
  const candidates = [...nodes]
    .map((node) => {
      const pos = placed.get(node.id);
      const deg = degree.get(node.id) || 0;
      if (!pos) return null;
      const priority = node.type === 'studio' ? 0 : node.type === 'product' ? 1 : node.type === 'package' ? 2 : 3;
      const wanted = priority <= 2 || deg >= labelThreshold;
      if (!wanted) return null;
      const r = Math.min(17, 3.5 + Math.sqrt(deg) * nodeScale);
      const text = String(node.label).slice(0, 44);
      return { node, pos, deg, priority, r, text };
    })
    .filter(Boolean)
    .sort((a, b) => a.priority - b.priority || b.deg - a.deg || (a.text < b.text ? -1 : 1));

  const placedBoxes = [];
  const overlapsBox = (box) =>
    placedBoxes.some((other) => !(box.x1 > other.x2 || box.x2 < other.x1 || box.y1 > other.y2 || box.y2 < other.y1));
  const overlapsCircle = (box) =>
    circles.some((c) => {
      const cx = Math.max(box.x1, Math.min(c.x, box.x2));
      const cy = Math.max(box.y1, Math.min(c.y, box.y2));
      return (c.x - cx) ** 2 + (c.y - cy) ** 2 < (c.r + 2) ** 2;
    });

  const labels = [];
  let budget = Math.max(18, Math.round(nodes.length * 0.55));
  for (const item of candidates) {
    if (budget <= 0) break;
    const width = item.text.length * 6.0 + 10;
    const box = {
      x1: item.pos.x - width / 2,
      x2: item.pos.x + width / 2,
      y1: item.pos.y + item.r + 3,
      y2: item.pos.y + item.r + 16,
    };
    const insideRect = box.x1 < rect.x - 8 || box.x2 > rect.x + rect.w + 8 || box.y2 > rect.y + rect.h + 10;
    if (insideRect || overlapsBox(box) || overlapsCircle(box)) continue;
    placedBoxes.push(box);
    budget -= 1;
    labels.push(
      `<text class="ng-label ng-font" x="${round(item.pos.x)}" y="${round(box.y1 + 9)}" text-anchor="middle">${esc(item.text)}</text>`
    );
  }

  parts.push(`<g class="ng-halos">${halos.join('')}</g>`);
  parts.push(`<g class="ng-nodes">${dots.join('')}</g>`);
  parts.push(`<g class="ng-labels">${labels.join('')}</g>`);
  return { markup: parts.join(''), placed, degree };
}

/**
 * The README constellation: left column (title + live counts + legend), right
 * stage (products, toolkits, packages, repos with edges and pulse halos).
 */
export function renderConstellation({ graph, visual, meta, width = 1200, height = 760 }) {
  const counts = meta?.counts || {};
  const live = meta?.live || {};
  const built = dateLabel(meta?.generated_at);
  const sha = meta?.source?.sha ? String(meta.source.sha).slice(0, 7) : '';
  const { nodes, edges } = subsetForSvg(graph);
  const stage = { x: 350, y: 26, w: width - 376, h: height - 96 };
  const { markup } = constellationMarkup({ nodes, edges, rect: stage, visual });

  const rows = [
    ['tools', counts.tools],
    ['skills', counts.skills],
    ['proposals', counts.proposals],
    ['packages', counts.packages],
    ['toolkits', counts.toolkits],
    ['addons', counts.addons],
    ['examples', counts.examples],
    ['providers', counts.providers],
    ['docs', counts.docs],
  ].filter(([, value]) => Number.isFinite(Number(value)));

  const countText = rows
    .map(
      ([label, value], index) =>
        `<text class="ng-count ng-font" x="40" y="${186 + index * 23}"><tspan class="ng-count-num">${num(value)}</tspan> ${esc(label)}</text>`
    )
    .join('');

  const legend = [
    ['product', 'products'],
    ['toolkit', 'toolkits'],
    ['addon', 'addons'],
    ['example', 'examples'],
    ['package', 'packages'],
    ['repo', 'repositories'],
  ]
    .map(([type, label], index) => {
      const y = 412 + index * 20;
      return (
        `<circle cx="46" cy="${y - 3}" r="5" fill="${esc(colorForType(type, visual))}"/>` +
        `<text class="ng-legend ng-font" x="60" y="${y}">${esc(label)}</text>`
      );
    })
    .join('');

  const release = live.latest_release?.tag ? `Latest release ${live.latest_release.tag}` : '';
  const stars = Number.isFinite(live.stars) ? `${num(live.stars)} GitHub stars` : '';
  const liveLine = [stars, release].filter(Boolean).join(' · ');

  const desc =
    `Living knowledge graph of NV Digital Solutions: ${num(counts.tools)} tools, ${num(counts.skills)} skills, ` +
    `${num(counts.proposals)} proposals, ${num(counts.packages)} packages, ${num(counts.toolkits)} toolkits, ` +
    `${num(counts.addons)} addons, ${num(counts.examples)} examples, ${num(counts.docs)} documentation files. Rebuilt ${built}.`;

  return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}" width="${width}" height="${height}" role="img" aria-label="${esc(desc)}">
  <title>NV oOS living graph</title>
  <desc>${esc(desc)}</desc>
  <defs>
    <radialGradient id="ng-bg" cx="68%" cy="38%" r="82%">
      <stop offset="0%" stop-color="#1b4642"/>
      <stop offset="55%" stop-color="#0f2829"/>
      <stop offset="100%" stop-color="#071416"/>
    </radialGradient>
    <style>${BASE_CSS}</style>
  </defs>
  <rect width="${width}" height="${height}" fill="url(#ng-bg)"/>
  <text class="ng-kicker ng-font" x="40" y="52">NV DIGITAL SOLUTIONS · LIVING GRAPH</text>
  <text class="ng-title ng-font" x="40" y="92">What is being built</text>
  <text class="ng-title ng-font" x="40" y="126">right now.</text>
  <text class="ng-sub ng-font" x="40" y="156">NV oOS — an AI assistant and MCP server for WordPress and Laravel.</text>
  ${countText}
  ${legend}
  <text class="ng-muted ng-font" x="40" y="${height - 58}">${esc(liveLine)}</text>
  <text class="ng-muted ng-font" x="40" y="${height - 40}">Rebuilt ${esc(built)}${sha ? ` · source ${esc(sha)}` : ''}</text>
  <text class="ng-muted ng-font" x="40" y="${height - 22}">Explore the interactive graph → nvdigitalsolutions.github.io/nvdigitalsolutions</text>
  ${markup}
</svg>
`;
}

/** 1200×630 share card (rasterised to og.png by the CLI with sharp). */
export function renderOgSvg({ graph, visual, meta, width = 1200, height = 630 }) {
  const counts = meta?.counts || {};
  const { nodes, edges } = subsetForSvg(graph);
  const stage = { x: 40, y: 200, w: width - 80, h: height - 250 };
  const { markup } = constellationMarkup({ nodes, edges, rect: stage, visual, labelThreshold: 7, nodeScale: 1.7 });
  const built = dateLabel(meta?.generated_at);

  const stats = [
    [counts.tools, 'tools'],
    [counts.skills, 'skills'],
    [counts.proposals, 'proposals'],
    [counts.packages, 'packages'],
    [counts.toolkits, 'toolkits'],
  ]
    .filter(([value]) => Number.isFinite(Number(value)))
    .map(
      ([value, label], index) =>
        `<text class="ng-font" x="${48 + index * 160}" y="206" font-size="24" font-weight="700" fill="#ffffff">${num(value)}<tspan font-size="13" font-weight="400" fill="#b8bcd4"> ${esc(label)}</tspan></text>`
    )
    .join('');

  return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}" width="${width}" height="${height}" role="img">
  <defs>
    <radialGradient id="og-bg" cx="70%" cy="30%" r="85%">
      <stop offset="0%" stop-color="#1d4a45"/>
      <stop offset="60%" stop-color="#0e2527"/>
      <stop offset="100%" stop-color="#071416"/>
    </radialGradient>
    <style>${BASE_CSS}</style>
  </defs>
  <rect width="${width}" height="${height}" fill="url(#og-bg)"/>
  <text class="ng-kicker ng-font" x="48" y="72">NV DIGITAL SOLUTIONS · LIVING GRAPH</text>
  <text class="ng-font" x="48" y="132" font-size="48" font-weight="700" fill="#ecebff">What is being built — right now.</text>
  ${stats}
  ${markup}
  <text class="ng-muted ng-font" x="48" y="${height - 26}">Rebuilt ${esc(built)} · nvdigitalsolutions.github.io/nvdigitalsolutions</text>
</svg>
`;
}
