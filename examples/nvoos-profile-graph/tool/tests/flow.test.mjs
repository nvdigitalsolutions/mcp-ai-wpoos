// SPDX-License-Identifier: MIT
/**
 * @fileoverview Request-flow SVG tests: deterministic, script-free, every
 * number printed comes from meta.json, provider dots from graph provider nodes.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { GRAPH_SCHEMA, finalizeGraph } from '../lib/schema.mjs';
import { renderFlow } from '../lib/flow.mjs';
import { buildVisualConfig } from '../lib/visual.mjs';

const visual = buildVisualConfig();

const meta = {
  generated_at: '2027-01-01T06:00:00.000Z',
  source: { repo: 'nvdigitalsolutions/mcp-ai-wpoos', sha: 'abcdef1234567' },
  counts: { tools: 1632, toolkits: 58, providers: 19 },
  live: { stars: 10, latest_release: { tag: 'nvdigital-oos-v1.2.43' } },
};

function graphFixture() {
  return finalizeGraph({
    schema: GRAPH_SCHEMA,
    generated_at: '2027-01-01T06:00:00.000Z',
    nodes: [
      { id: 'studio:nvdigital-solutions', type: 'studio', label: 'NV Digital Solutions', x: 0, y: 0 },
      { id: 'product:nv-oos', type: 'product', label: 'NV oOS', x: 10, y: 4 },
      { id: 'provider:google-gemini', type: 'provider', label: 'Google Gemini', x: 6, y: 6 },
      { id: 'provider:openai', type: 'provider', label: 'OpenAI', x: 4, y: 4 },
    ],
    edges: [
      { source: 'studio:nvdigital-solutions', target: 'product:nv-oos', type: 'contains' },
    ],
  });
}

test('renderFlow is deterministic, script-free and self-describing', () => {
  const graph = graphFixture();
  const svg = renderFlow({ graph, visual, meta });

  assert.equal(svg, renderFlow({ graph, visual, meta }), 'same input, same bytes');
  assert.ok(svg.startsWith('<?xml version="1.0" encoding="UTF-8"?>'));
  assert.ok(svg.includes('xmlns="http://www.w3.org/2000/svg"'));
  assert.ok(svg.includes('viewBox="0 0 1200 552"'));
  assert.ok(svg.includes('role="img"'));
  assert.ok(svg.includes('<title>NV oOS request flow</title>'));
  assert.ok(/<desc>[^<]*19 model providers[^<]*<\/desc>/.test(svg), 'desc repeats the measured counts');
  assert.ok(svg.includes('1,632 tools'));
  assert.ok(svg.includes('58 toolkits'));
  assert.ok(!/<script/i.test(svg), 'never a script tag');
  assert.ok(svg.includes('prefers-reduced-motion'), 'CSS motion is reduced-motion aware');
});

test('renderFlow prints every step of the request path', () => {
  const svg = renderFlow({ graph: graphFixture(), visual, meta });
  for (const label of [
    'You',
    'WordPress or Laravel',
    'Chat + ACP + MCP',
    'Provider router',
    '19 model providers',
    'Tool registry',
    'Your data',
    'External APIs',
  ]) {
    assert.ok(svg.includes(label), `missing node label: ${label}`);
  }
  assert.ok(svg.includes('1,632 tools · 58 toolkits'));
  assert.ok(svg.includes('10 GitHub stars'));
  assert.ok(svg.includes('Latest release nvdigital-oos-v1.2.43'));
  assert.ok(svg.includes('Rebuilt 2027-01-01'));
  assert.ok(svg.includes('source abcdef1'));
});

test('renderFlow animates the connectors, the hub and the provider dots', () => {
  const svg = renderFlow({ graph: graphFixture(), visual, meta });
  assert.ok(svg.includes('class="nf-spark"'), 'animated flow dashes on connectors');
  assert.ok(svg.includes('class="nf-halo"'), 'pulse halo on the endpoint and providers');
  assert.ok(svg.includes('@keyframes nf-flow'));
  assert.ok(svg.includes('@keyframes nf-pulse'));
  assert.ok(svg.includes('@keyframes nf-twinkle'));
});

test('renderFlow draws one provider dot per provider node, named in the title', () => {
  const svg = renderFlow({ graph: graphFixture(), visual, meta });
  const dots = svg.match(/class="nf-prov"/g) || [];
  assert.equal(dots.length, 2);
  assert.ok(svg.includes('<title>OpenAI</title>'));
  assert.ok(svg.includes('<title>Google Gemini</title>'));
});

test('renderFlow degrades honestly when counts and live metrics are missing', () => {
  const svg = renderFlow({
    graph: graphFixture(),
    visual,
    meta: { ...meta, counts: {}, live: {} },
  });
  assert.ok(!svg.includes('NaN'));
  assert.ok(svg.includes('Model providers'), 'falls back to a word, never a wrong number');
  assert.ok(svg.includes('your tools'));
  assert.ok(!svg.includes('GitHub stars'));
  assert.ok(!svg.includes('Latest release'));
});
