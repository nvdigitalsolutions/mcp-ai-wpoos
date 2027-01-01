// SPDX-License-Identifier: MIT
/**
 * @fileoverview SVG render tests for Proposal 236: deterministic, script-free
 * constellation and share card whose printed numbers all come from meta.json.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { GRAPH_SCHEMA, finalizeGraph } from '../lib/schema.mjs';
import { renderConstellation, renderOgSvg } from '../lib/svg.mjs';
import { buildVisualConfig } from '../lib/visual.mjs';

const visual = buildVisualConfig();

function graphFixture({ heat = 0 } = {}) {
  return finalizeGraph({
    schema: GRAPH_SCHEMA,
    generated_at: '2027-01-01T06:00:00.000Z',
    nodes: [
      { id: 'studio:nvdigital-solutions', type: 'studio', label: 'NV Digital Solutions', x: 0, y: 0 },
      { id: 'product:nv-oos', type: 'product', label: 'NV oOS', heat, x: 10, y: 4 },
      { id: 'toolkit:base', type: 'toolkit', label: 'Base tools', heat, x: 20, y: -6 },
      { id: 'package:nvoos-graph-theme', type: 'package', label: 'nvoos-graph-theme', heat, x: 14, y: 12 },
      { id: 'repo:mcp-ai-wpoos', type: 'repo', label: 'mcp-ai-wpoos', heat, x: -12, y: -8 },
      { id: 'proposal:236', type: 'proposal', label: '236 · Profile graph', status: 'in-progress', x: 2, y: 2 },
      { id: 'skill:demo', type: 'skill', label: 'Demo skill', x: -2, y: 3 },
    ],
    edges: [
      { source: 'studio:nvdigital-solutions', target: 'product:nv-oos', type: 'contains' },
      { source: 'product:nv-oos', target: 'toolkit:base', type: 'contains' },
      { source: 'product:nv-oos', target: 'package:nvoos-graph-theme', type: 'contains' },
      { source: 'product:nv-oos', target: 'repo:mcp-ai-wpoos', type: 'contains' },
      { source: 'package:nvoos-graph-theme', target: 'repo:mcp-ai-wpoos', type: 'depends_on' },
      { source: 'proposal:236', target: 'product:nv-oos', type: 'related_to' },
    ],
  });
}

const meta = {
  generated_at: '2027-01-01T06:00:00.000Z',
  source: { repo: 'nvdigitalsolutions/mcp-ai-wpoos', sha: 'abcdef1234567' },
  counts: { tools: 1632, skills: 103, proposals: 224, packages: 30, toolkits: 58, providers: 15, docs: 2529 },
  live: { stars: 10, latest_release: { tag: 'nvdigital-oos-v1.2.43' } },
};

test('renderConstellation is deterministic, script-free and self-describing', () => {
  const graph = graphFixture();
  const svg = renderConstellation({ graph, visual, meta });

  assert.equal(svg, renderConstellation({ graph, visual, meta }), 'same input, same bytes');
  assert.ok(svg.startsWith('<?xml version="1.0" encoding="UTF-8"?>'));
  assert.ok(svg.includes('xmlns="http://www.w3.org/2000/svg"'));
  assert.ok(svg.includes('viewBox="0 0 1200 760"'));
  assert.ok(svg.includes('role="img"'));
  assert.ok(svg.includes('<title>NV oOS living graph</title>'));
  assert.ok(/<desc>[^<]*1,632 tools[^<]*<\/desc>/.test(svg), 'desc repeats the measured counts');
  assert.ok(!/<script/i.test(svg), 'never a script tag');
  assert.ok(svg.includes('prefers-reduced-motion'), 'CSS motion is reduced-motion aware');
});

test('renderConstellation prints the meta counts, live line and rebuild date', () => {
  const svg = renderConstellation({ graph: graphFixture(), visual, meta });
  assert.ok(svg.includes('1,632'));
  assert.ok(svg.includes('2,529'));
  assert.ok(svg.includes('10 GitHub stars'));
  assert.ok(svg.includes('Latest release nvdigital-oos-v1.2.43'));
  assert.ok(svg.includes('Rebuilt 2027-01-01'));
  assert.ok(svg.includes('source abcdef1'));
});

test('renderConstellation renders only the curated subset types', () => {
  const svg = renderConstellation({ graph: graphFixture(), visual, meta });
  assert.ok(svg.includes('NV Digital Solutions'));
  assert.ok(svg.includes('NV oOS'));
  assert.ok(!svg.includes('236 · Profile graph'), 'proposals stay out of the README image');
  assert.ok(!svg.includes('Demo skill'), 'skills stay out of the README image');
});

test('renderConstellation pulses recently-active nodes and stays still otherwise', () => {
  const hot = renderConstellation({ graph: graphFixture({ heat: 5 }), visual, meta });
  const cold = renderConstellation({ graph: graphFixture({ heat: 0 }), visual, meta });
  assert.ok(/class="ng-halo"/.test(hot));
  assert.ok(!/class="ng-halo"/.test(cold));
});

test('renderConstellation never prints NaN when live metrics are missing', () => {
  const svg = renderConstellation({
    graph: graphFixture(),
    visual,
    meta: { ...meta, live: {} },
  });
  assert.ok(!svg.includes('NaN'));
  assert.ok(!svg.includes('GitHub stars'));
  assert.ok(!svg.includes('Latest release'));
});

test('renderOgSvg is a deterministic 1200x630 share card without scripts', () => {
  const graph = graphFixture({ heat: 3 });
  const og = renderOgSvg({ graph, visual, meta });
  assert.equal(og, renderOgSvg({ graph, visual, meta }));
  assert.ok(og.includes('viewBox="0 0 1200 630"'));
  assert.ok(og.includes('1,632'));
  assert.ok(og.includes('Rebuilt 2027-01-01'));
  assert.ok(!/<script/i.test(og));
});
