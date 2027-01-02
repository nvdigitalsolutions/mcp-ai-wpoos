// SPDX-License-Identifier: MIT
/**
 * @fileoverview Curated-product tests for Proposal 236: product ids are unique
 * and curated edges only ever join nodes that exist.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { PRODUCTS, STUDIO, applyProductEdges, productNodes } from '../lib/products.mjs';
import { nodeId } from '../lib/schema.mjs';

function baseNodes() {
  return [
    STUDIO,
    ...productNodes(),
    { id: 'repo:mcp-ai-wpoos', type: 'repo', label: 'mcp-ai-wpoos' },
    { id: 'package:nvoos-graph-theme', type: 'package', label: 'nvoos-graph-theme' },
    { id: 'toolkit:demo', type: 'toolkit', label: 'Demo' },
    { id: 'toolkit:base', type: 'toolkit', label: 'Base tools', path: 'includes/tools' },
    { id: 'provider:openai', type: 'provider', label: 'OpenAI' },
    { id: 'listing:nvoos-content-graph', type: 'listing', label: 'NV oOS Content Graph' },
    { id: 'skill:demo', type: 'skill', label: 'Demo' },
    { id: 'skill:mcp-ai-wpoos-dictation-app', type: 'skill', label: 'Cognition app' },
    { id: 'doc-area:project', type: 'doc-area', label: 'project' },
    { id: 'proposal:001', type: 'proposal', label: '001 · First', status: 'proposed' },
    { id: 'addon:pro', type: 'addon', label: 'NV oOS - Pro Add-on' },
    { id: 'example:nvoos-dictate', type: 'example', label: 'NV oOS Cognition' },
  ];
}

test('productNodes mirrors the curated PRODUCTS list with stable ids', () => {
  const nodes = productNodes();
  assert.equal(nodes.length, PRODUCTS.length);
  assert.equal(new Set(nodes.map((node) => node.id)).size, nodes.length, 'ids are unique');
  assert.equal(new Set(PRODUCTS.map((product) => product.slug)).size, PRODUCTS.length, 'slugs are unique');
  for (const [index, node] of nodes.entries()) {
    assert.equal(node.id, nodeId('product', PRODUCTS[index].slug));
    assert.equal(node.type, 'product');
    assert.ok(node.label.trim());
    assert.notEqual(node.id, STUDIO.id);
  }
});

test('applyProductEdges joins only existing nodes and never self-loops', () => {
  const facts = { nodes: baseNodes(), edges: [] };
  applyProductEdges(facts);

  const has = (source, target, type) =>
    facts.edges.some((edge) => edge.source === source && edge.target === target && edge.type === type);

  assert.ok(has(STUDIO.id, 'product:nv-oos', 'contains'));
  assert.ok(has('product:nv-oos', 'repo:mcp-ai-wpoos', 'contains'));
  assert.ok(has('product:nv-oos', 'package:nvoos-graph-theme', 'contains'), 'allPackages covers every package');
  assert.ok(has('product:nv-oos', 'provider:openai', 'uses'), 'providerUsers covers every provider');
  assert.ok(has('product:pro-toolkit', 'toolkit:demo', 'contains'), 'allToolkits covers every toolkit');
  assert.ok(has('product:nv-oos', 'toolkit:base', 'contains'), 'the base toolkit is part of NV oOS core');
  assert.ok(!has('product:pro-toolkit', 'toolkit:base', 'contains'), 'base tools are not a Pro toolkit');
  assert.ok(has('product:content-graph', 'listing:nvoos-content-graph', 'published_as'));
  assert.ok(has(STUDIO.id, 'repo:mcp-ai-wpoos', 'owns'));
  assert.ok(has('skill:demo', 'repo:mcp-ai-wpoos', 'belongs_to'));
  assert.ok(
    has('product:cognition', 'skill:mcp-ai-wpoos-dictation-app', 'contains'),
    'curated skill mappings attach to their product'
  );
  assert.ok(
    !facts.edges.some((edge) => edge.target === 'skill:demo' && edge.type === 'contains'),
    'unmapped skills stay on the repo only'
  );
  assert.ok(has('product:pro-toolkit', 'addon:pro', 'contains'), 'curated addon mappings attach to their product');
  assert.ok(has('product:cognition', 'example:nvoos-dictate', 'contains'), 'curated example mappings attach to their product');
  assert.ok(has('addon:pro', 'repo:mcp-ai-wpoos', 'belongs_to'), 'addons live in the monorepo');
  assert.ok(has('example:nvoos-dictate', 'repo:mcp-ai-wpoos', 'belongs_to'), 'examples live in the monorepo');
  assert.ok(has('doc-area:project', 'proposal:001', 'contains'), 'proposals belong to the project docs area');

  const ids = new Set(facts.nodes.map((node) => node.id));
  for (const edge of facts.edges) {
    assert.ok(ids.has(edge.source), `${edge.source} exists`);
    assert.ok(ids.has(edge.target), `${edge.target} exists`);
    assert.notEqual(edge.source, edge.target);
  }
  assert.ok(
    !facts.edges.some((edge) => edge.target === 'repo:nvoos-core'),
    'repos that are not in the node set produce no dangling edges'
  );
});

test('each curated skill maps to exactly one product', () => {
  const slugs = PRODUCTS.flatMap((product) => product.skills || []);
  assert.ok(slugs.length > 0, 'the curated map is not empty');
  assert.equal(new Set(slugs).size, slugs.length, 'a skill is curated under one product only');
  for (const slug of slugs) {
    assert.match(slug, /^[a-z0-9][a-z0-9-]*$/, `${slug} is a skill slug`);
  }
});

test('applyProductEdges is deterministic for the same node set', () => {
  const first = applyProductEdges({ nodes: baseNodes(), edges: [] });
  const second = applyProductEdges({ nodes: baseNodes(), edges: [] });
  assert.deepEqual(first.edges, second.edges);
});

test('a product is born with its earliest dated member', () => {
  const nodes = baseNodes().map((node) => {
    if (node.id === 'repo:mcp-ai-wpoos') return { ...node, created_at: '2025-10-22T12:00:00.000Z' };
    if (node.id === 'toolkit:demo') return { ...node, created_at: '2026-12-02T14:00:00.000Z' };
    if (node.id === 'addon:pro') return { ...node, created_at: '2025-11-15T00:00:00.000Z' };
    if (node.id === 'package:nvoos-graph-theme') return { ...node, created_at: '2026-06-01T00:00:00.000Z' };
    if (node.id === 'skill:mcp-ai-wpoos-dictation-app') return { ...node, created_at: '2024-01-01T00:00:00.000Z' };
    return node;
  });
  const facts = applyProductEdges({ nodes, edges: [] });
  const product = (id) => facts.nodes.find((node) => node.id === id);
  assert.equal(product('product:nv-oos').created_at, '2025-10-22T12:00:00.000Z', 'the earliest contained member wins');
  assert.equal(product('product:pro-toolkit').created_at, '2025-11-15T00:00:00.000Z', 'the Pro add-on predates its toolkits');
  assert.equal(product('product:content-graph').created_at, '2026-06-01T00:00:00.000Z', 'a single dated member is enough');
  assert.equal(product('product:cognition').created_at, undefined, 'no dated members leaves the product undated');
});
