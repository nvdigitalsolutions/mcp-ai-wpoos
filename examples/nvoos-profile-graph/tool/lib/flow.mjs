// SPDX-License-Identifier: MIT
/**
 * @fileoverview Renders the README request-flow SVG: how one request moves
 * through NV oOS — you → WordPress or Laravel → one chat/ACP/MCP endpoint →
 * provider router → the measured provider count, with the endpoint's tool
 * registry branching to your data and external APIs.
 *
 * Invariant: static, deterministic SVG (no script) — motion is CSS only and
 * disabled under prefers-reduced-motion; every printed number comes from
 * meta.json / graph.json, never hard-coded; colours resolve through the same
 * visual.json as the constellation, so the two README images cannot disagree.
 */

import { colorForType } from '@nvdigitalsolutions/nvoos-graph-theme';

const FONT = "ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";

const WIDTH = 1200;
const HEIGHT = 552;
const MARGIN = 40;
const RIGHT = WIDTH - MARGIN;
const NODE_H = 76;
const ROW1_Y = 210;
const ROW2_Y = 386;
const BUS_Y = 490;
const MAX_PROVIDER_DOTS = 26;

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

function positive(value) {
  return Number.isFinite(Number(value)) && Number(value) > 0 ? Number(value) : null;
}

function dateLabel(iso) {
  if (!iso) return '';
  return String(iso).slice(0, 10);
}

/** Equal-gap row layout between `left` and `right` (deterministic). */
function rowLayout(items, { left, right, y, h }) {
  const total = items.reduce((sum, item) => sum + item.w, 0);
  const gap = items.length > 1 ? (right - left - total) / (items.length - 1) : 0;
  let x = left;
  return items.map((item) => {
    const node = { ...item, x: Math.round(x), y, h };
    x += item.w + gap;
    return node;
  });
}

function nodeMarkup(node, { halo = false } = {}) {
  const cx = node.x + node.w / 2;
  const cy = node.y + node.h / 2;
  const haloMarkup = halo
    ? `<rect class="nf-halo" x="${node.x - 6}" y="${node.y - 6}" width="${node.w + 12}" height="${node.h + 12}" rx="22" fill="none" stroke="${esc(node.color)}" stroke-width="1.4"/>`
    : '';
  return (
    `${haloMarkup}` +
    `<rect x="${node.x}" y="${node.y}" width="${node.w}" height="${node.h}" rx="16" fill="url(#nf-node-fill)" stroke="${esc(node.color)}" stroke-opacity="${halo ? '0.8' : '0.5'}" stroke-width="${halo ? '1.6' : '1.2'}"/>` +
    `<text class="nf-label nf-font" x="${round(cx)}" y="${round(cy - 3)}" text-anchor="middle">${esc(node.label)}</text>` +
    `<text class="nf-sublabel nf-font" x="${round(cx)}" y="${round(cy + 14)}" text-anchor="middle">${esc(node.sub)}</text>`
  );
}

function markerMarkup(colors) {
  return colors
    .map(
      (color, index) =>
        `<marker id="nf-arrow-${index}" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto"><path d="M 0 1 L 9 5 L 0 9 z" fill="${esc(color)}" fill-opacity="0.85"/></marker>`
    )
    .join('');
}

const BASE_CSS = `
  .nf-font { font-family: ${FONT}; }
  .nf-kicker { font-size: 11px; font-weight: 700; letter-spacing: .16em; fill: #7c9ff2; }
  .nf-title { font-size: 30px; font-weight: 700; fill: #ecebff; letter-spacing: -0.01em; }
  .nf-sub { font-size: 13px; fill: #b8bcd4; }
  .nf-muted { font-size: 11px; fill: #8b8fa3; }
  .nf-link { font-size: 11px; fill: #7c9ff2; }
  .nf-label { font-size: 14px; font-weight: 600; fill: #ecebff; }
  .nf-sublabel { font-size: 11px; fill: #9a9cc0; }
  .nf-edge { fill: none; stroke-linecap: round; stroke-width: 1.3; stroke-opacity: .2; }
  .nf-spark { fill: none; stroke-linecap: round; stroke-width: 1.8; stroke-dasharray: 3 21; animation: nf-flow 1.8s linear infinite; }
  @keyframes nf-flow { from { stroke-dashoffset: 0; } to { stroke-dashoffset: -24; } }
  @keyframes nf-pulse { 0%, 100% { opacity: .06; } 50% { opacity: .3; } }
  .nf-halo { animation: nf-pulse 2.8s ease-in-out infinite; }
  @keyframes nf-twinkle { 0%, 100% { opacity: .35; } 50% { opacity: 1; } }
  .nf-prov { animation: nf-twinkle 3.2s ease-in-out infinite; }
  @media (prefers-reduced-motion: reduce) {
    .nf-spark, .nf-halo, .nf-prov { animation: none; }
    .nf-spark { opacity: .45; }
    .nf-halo { opacity: .14; }
    .nf-prov { opacity: .8; }
  }
`;

/**
 * The README request-flow panel: header, one row for the chat path
 * (you → site → endpoint → router → providers), a second row for the tool
 * path (registry → your data → external APIs) and animated flow dashes on
 * every connector. Counts come from meta.json; provider dots come from the
 * graph's provider nodes.
 */
export function renderFlow({ graph, visual, meta, width = WIDTH, height = HEIGHT }) {
  const counts = meta?.counts || {};
  const live = meta?.live || {};
  const built = dateLabel(meta?.generated_at);
  const sha = meta?.source?.sha ? String(meta.source.sha).slice(0, 7) : '';

  const providerCount = positive(counts.providers);
  const toolCount = positive(counts.tools);
  const toolkitCount = positive(counts.toolkits);

  const colors = {
    you: colorForType('studio', visual),
    site: colorForType('product', visual),
    endpoint: colorForType('addon', visual),
    router: colorForType('provider', visual),
    providers: colorForType('provider', visual),
    registry: colorForType('toolkit', visual),
    data: colorForType('repo', visual),
    apis: colorForType('agent', visual),
  };

  const providersLabel = providerCount ? `${num(providerCount)} model providers` : 'Model providers';
  const registrySub = [
    toolCount ? `${num(toolCount)} tools` : 'your tools',
    toolkitCount ? `${num(toolkitCount)} toolkits` : null,
  ]
    .filter(Boolean)
    .join(' · ');

  const row1 = rowLayout(
    [
      { id: 'you', w: 128, color: colors.you, label: 'You', sub: 'the person asking' },
      { id: 'site', w: 200, color: colors.site, label: 'WordPress or Laravel', sub: 'one plugin, one runtime' },
      { id: 'endpoint', w: 200, color: colors.endpoint, label: 'Chat + ACP + MCP', sub: 'one endpoint, three protocols' },
      { id: 'router', w: 172, color: colors.router, label: 'Provider router', sub: 'ordered fallback' },
      { id: 'providers', w: 200, color: colors.providers, label: providersLabel, sub: 'your keys, your choice' },
    ],
    { left: MARGIN, right: RIGHT, y: ROW1_Y, h: NODE_H }
  );

  const endpoint = row1.find((node) => node.id === 'endpoint');
  const registryW = 200;
  const registryX = Math.round(endpoint.x + (endpoint.w - registryW) / 2);
  const row2 = rowLayout(
    [
      { id: 'registry', w: registryW, color: colors.registry, label: 'Tool registry', sub: registrySub },
      { id: 'data', w: 170, color: colors.data, label: 'Your data', sub: 'posts · orders · CRM' },
      { id: 'apis', w: 192, color: colors.apis, label: 'External APIs', sub: 'MCP servers · SaaS · HTTP' },
    ],
    { left: registryX, right: RIGHT, y: ROW2_Y, h: NODE_H }
  );

  const byId = Object.fromEntries([...row1, ...row2].map((node) => [node.id, node]));
  const cy1 = ROW1_Y + NODE_H / 2;
  const cy2 = ROW2_Y + NODE_H / 2;
  const r1Bottom = ROW1_Y + NODE_H;
  const r2Bottom = ROW2_Y + NODE_H;

  const grid = row2.find((node) => node.id === 'registry');
  const data = row2.find((node) => node.id === 'data');
  const apis = row2.find((node) => node.id === 'apis');
  const registryCx = grid.x + grid.w / 2;
  const apisCx = apis.x + apis.w / 2;
  const busR = 10;

  const edges = [
    { d: `M ${byId.you.x + byId.you.w} ${cy1} H ${byId.site.x}`, color: colors.site },
    { d: `M ${byId.site.x + byId.site.w} ${cy1} H ${endpoint.x}`, color: colors.endpoint },
    { d: `M ${endpoint.x + endpoint.w} ${cy1} H ${byId.router.x}`, color: colors.router },
    { d: `M ${byId.router.x + byId.router.w} ${cy1} H ${byId.providers.x}`, color: colors.providers },
    { d: `M ${Math.round(endpoint.x + endpoint.w / 2)} ${r1Bottom} V ${ROW2_Y}`, color: colors.registry },
    { d: `M ${grid.x + grid.w} ${cy2} H ${data.x}`, color: colors.data },
    {
      d: `M ${registryCx} ${r2Bottom} V ${BUS_Y - busR} Q ${registryCx} ${BUS_Y} ${registryCx + busR} ${BUS_Y} H ${apisCx - busR} Q ${apisCx} ${BUS_Y} ${apisCx} ${BUS_Y - busR} V ${r2Bottom}`,
      color: colors.apis,
    },
  ];

  const edgeColors = [...new Set(edges.map((edge) => edge.color))];
  const markerIndex = new Map(edgeColors.map((color, index) => [color, index]));

  const edgeMarkup = edges
    .map(
      (edge) =>
        `<path class="nf-edge" d="${edge.d}" stroke="${esc(edge.color)}" marker-end="url(#nf-arrow-${markerIndex.get(edge.color)})"/>`
    )
    .join('');
  const sparkMarkup = edges
    .map(
      (edge, index) =>
        `<path class="nf-spark" d="${edge.d}" stroke="${esc(edge.color)}" style="animation-delay:-${(index * 0.25).toFixed(2)}s"/>`
    )
    .join('');

  const providerNames = (Array.isArray(graph?.nodes) ? graph.nodes : [])
    .filter((node) => node && node.type === 'provider')
    .map((node) => String(node.label || '').trim())
    .filter(Boolean)
    .sort((a, b) => (a < b ? -1 : a > b ? 1 : 0));

  const providersNode = byId.providers;
  const shown = providerNames.slice(0, MAX_PROVIDER_DOTS);
  const dotStep = 8;
  const dotStart = providersNode.x + providersNode.w / 2 - ((shown.length - 1) * dotStep) / 2;
  const dotY = providersNode.y + providersNode.h + 16;
  const providerDots = shown
    .map(
      (name, index) =>
        `<circle class="nf-prov" cx="${round(dotStart + index * dotStep)}" cy="${dotY}" r="3" fill="${esc(colors.providers)}" style="animation-delay:-${(index * 0.23).toFixed(2)}s"><title>${esc(name)}</title></circle>`
    )
    .join('');

  const nodesMarkup = [
    ...row1.map((node) =>
      nodeMarkup(node, { halo: node.id === 'endpoint' || node.id === 'providers' })
    ),
    ...row2.map((node) => nodeMarkup(node)),
  ].join('');

  const hubCx = Math.round(endpoint.x + endpoint.w / 2);
  const hubCy = Math.round((r1Bottom + ROW2_Y) / 2);

  const desc =
    `Request flow through NV oOS: you → WordPress or Laravel → chat, ACP and MCP endpoint → provider router → ` +
    `${providerCount ? `${num(providerCount)} model providers` : 'model providers'}; ` +
    `the endpoint also reaches a tool registry of ${toolCount ? `${num(toolCount)} tools` : 'tools'}` +
    `${toolkitCount ? ` across ${num(toolkitCount)} toolkits` : ''}, which reaches your data and external APIs. Rebuilt ${built}.`;

  const footerLeft = [
    'Measured from the repository',
    `rebuilt ${built}`,
    sha ? `source ${sha}` : '',
  ]
    .filter(Boolean)
    .join(' · ');

  const release = live.latest_release?.tag ? `Latest release ${live.latest_release.tag}` : '';
  const stars = Number.isFinite(live.stars) ? `${num(live.stars)} GitHub stars` : '';
  const liveLine = [stars, release].filter(Boolean).join(' · ');

  return `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}" width="${width}" height="${height}" role="img" aria-label="${esc(desc)}">
  <title>NV oOS request flow</title>
  <desc>${esc(desc)}</desc>
  <defs>
    <radialGradient id="nf-bg" cx="62%" cy="30%" r="85%">
      <stop offset="0%" stop-color="#1c1c33"/>
      <stop offset="55%" stop-color="#13131f"/>
      <stop offset="100%" stop-color="#0c0c14"/>
    </radialGradient>
    <linearGradient id="nf-node-fill" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#1d1d3a"/>
      <stop offset="100%" stop-color="#141428"/>
    </linearGradient>
    <radialGradient id="nf-hub" cx="50%" cy="50%" r="50%">
      <stop offset="0%" stop-color="${esc(colors.endpoint)}" stop-opacity="0.16"/>
      <stop offset="100%" stop-color="${esc(colors.endpoint)}" stop-opacity="0"/>
    </radialGradient>
    <pattern id="nf-grid" width="26" height="26" patternUnits="userSpaceOnUse">
      <circle cx="1" cy="1" r="1" fill="#7c9ff2" fill-opacity="0.08"/>
    </pattern>
    ${markerMarkup(edgeColors)}
    <style>${BASE_CSS}</style>
  </defs>
  <rect width="${width}" height="${height}" fill="url(#nf-bg)"/>
  <rect width="${width}" height="${height}" fill="url(#nf-grid)"/>
  <circle cx="${hubCx}" cy="${hubCy}" r="230" fill="url(#nf-hub)"/>
  <g class="nf-edges">${edgeMarkup}</g>
  <g class="nf-sparks">${sparkMarkup}</g>
  <g class="nf-nodes">${nodesMarkup}</g>
  <g class="nf-providers">${providerDots}</g>
  <text class="nf-kicker nf-font" x="${MARGIN}" y="50">NV DIGITAL SOLUTIONS · HOW A REQUEST MOVES</text>
  <text class="nf-title nf-font" x="${MARGIN}" y="96">One request,</text>
  <text class="nf-title nf-font" x="${MARGIN}" y="130">every layer yours.</text>
  <text class="nf-sub nf-font" x="${MARGIN}" y="162">Chat, ACP and MCP share one endpoint — your site, your keys, your data.</text>
  <text class="nf-muted nf-font" x="${MARGIN}" y="${height - 26}">${esc(footerLeft)}</text>
  <text class="nf-muted nf-font" x="${MARGIN}" y="${height - 10}">${esc(liveLine)}</text>
  <text class="nf-link nf-font" x="${RIGHT}" y="${height - 26}" text-anchor="end">nvdigitalsolutions.github.io/nvdigitalsolutions</text>
</svg>
`;
}
