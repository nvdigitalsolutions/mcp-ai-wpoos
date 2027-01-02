// SPDX-License-Identifier: MIT
/**
 * @fileoverview Graph-contract tests for Proposal 236: stable ids, validation
 * errors, deterministic finalisation and label-propagation communities.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
  GRAPH_SCHEMA,
  assignCommunities,
  finalizeGraph,
  nodeId,
  slugify,
  validateGraph,
} from '../lib/schema.mjs';

function smallGraph() {
  return {
    schema: GRAPH_SCHEMA,
    generated_at: '2027-01-01T06:00:00.000Z',
    nodes: [
      { id: 'proposal:001', type: 'proposal', label: '001 · First', status: 'shipped', x: 4, y: 2 },
      { id: 'product:alpha', type: 'product', label: 'Alpha', x: 10.2, y: -3.3 },
      { id: 'product:beta', type: 'product', label: 'Beta', x: -8.75, y: 8.25 },
      { id: 'studio:nvdigital-solutions', type: 'studio', label: 'NV Digital Solutions', x: 0, y: 0 },
    ],
    edges: [
      { source: 'studio:nvdigital-solutions', target: 'product:alpha', type: 'contains' },
      { source: 'studio:nvdigital-solutions', target: 'product:beta', type: 'contains' },
      { source: 'product:alpha', target: 'product:beta', type: 'depends_on' },
    ],
  };
}

test('slugify normalises case, quotes and separators', () => {
  assert.equal(slugify('  NV oOS — Living Graph!  '), 'nv-oos-living-graph');
  assert.equal(slugify("NV Digital's Studio"), 'nv-digitals-studio');
  assert.equal(slugify('wp-plugin-bootstrap'), 'wp-plugin-bootstrap');
  assert.equal(slugify(''), '');
});

test('nodeId prefixes the type and rejects unknown types', () => {
  assert.equal(nodeId('skill', 'WP Plugin Bootstrap'), 'skill:wp-plugin-bootstrap');
  assert.equal(nodeId('proposal', '236'), 'proposal:236');
  assert.throws(() => nodeId('widget', 'x'), /Unknown node type: widget/);
});

test('validateGraph accepts a well-formed graph', () => {
  assert.deepEqual(validateGraph(smallGraph()), []);
});

test('validateGraph reports structural problems without throwing', () => {
  assert.deepEqual(validateGraph(null), ['graph is not an object']);
  assert.ok(validateGraph({}).includes(`schema must be "${GRAPH_SCHEMA}" (got undefined)`));
  assert.ok(validateGraph({ schema: GRAPH_SCHEMA, nodes: [], edges: [] }).includes('graph has no nodes'));

  const duplicate = smallGraph();
  duplicate.nodes.push({ ...duplicate.nodes[1] });
  assert.ok(validateGraph(duplicate).some((error) => /duplicate node id: product:alpha/.test(error)));

  const unknownType = smallGraph();
  unknownType.nodes[1].type = 'widget';
  assert.ok(validateGraph(unknownType).some((error) => /unknown node type "widget"/.test(error)));

  const noLabel = smallGraph();
  noLabel.nodes[1].label = '   ';
  assert.ok(validateGraph(noLabel).some((error) => /missing label: product:alpha/.test(error)));

  const noPosition = smallGraph();
  delete noPosition.nodes[1].x;
  assert.ok(validateGraph(noPosition).some((error) => /missing position: product:alpha/.test(error)));

  const badDepth = smallGraph();
  badDepth.nodes[1].z = Number.NaN;
  assert.ok(validateGraph(badDepth).some((error) => /invalid depth: product:alpha/.test(error)));

  const badStatus = smallGraph();
  badStatus.nodes[0].status = 'done';
  assert.ok(validateGraph(badStatus).some((error) => /invalid proposal status "done"/.test(error)));

  const danglingEdge = smallGraph();
  danglingEdge.edges.push({ source: 'studio:nvdigital-solutions', target: 'product:ghost', type: 'contains' });
  assert.ok(validateGraph(danglingEdge).some((error) => /edge references a missing node/.test(error)));

  const selfEdge = smallGraph();
  selfEdge.edges.push({ source: 'product:alpha', target: 'product:alpha', type: 'contains' });
  assert.ok(validateGraph(selfEdge).some((error) => /self edge: product:alpha/.test(error)));

  const unknownEdge = smallGraph();
  unknownEdge.edges.push({ source: 'product:alpha', target: 'proposal:001', type: 'eats' });
  assert.ok(validateGraph(unknownEdge).some((error) => /unknown edge type "eats"/.test(error)));

  const duplicateEdge = smallGraph();
  duplicateEdge.edges.push({ ...duplicateEdge.edges[0] });
  assert.ok(validateGraph(duplicateEdge).some((error) => /duplicate edge: studio:nvdigital-solutions/.test(error)));
});

test('finalizeGraph sorts, rounds, computes degrees and is deterministic', () => {
  const input = smallGraph();
  const graph = finalizeGraph(input);

  assert.equal(input.nodes[1].x, 10.2, 'input nodes are not mutated');
  assert.deepEqual(
    graph.nodes.map((node) => node.id),
    ['product:alpha', 'product:beta', 'proposal:001', 'studio:nvdigital-solutions']
  );
  assert.deepEqual(
    graph.edges.map((edge) => `${edge.source}→${edge.target}:${edge.type}`),
    [
      'product:alpha→product:beta:depends_on',
      'studio:nvdigital-solutions→product:alpha:contains',
      'studio:nvdigital-solutions→product:beta:contains',
    ]
  );

  const byId = new Map(graph.nodes.map((node) => [node.id, node]));
  assert.equal(byId.get('product:alpha').x, 10);
  assert.equal(byId.get('product:alpha').y, -3.5);
  assert.equal(byId.get('product:alpha').z, 0, 'depth defaults to 0 when the input has none');
  assert.equal(byId.get('product:beta').x, -8.5);
  assert.equal(byId.get('product:beta').y, 8.5);
  assert.equal(byId.get('studio:nvdigital-solutions').degree, 2);
  assert.equal(byId.get('product:alpha').degree, 2);
  assert.equal(byId.get('proposal:001').degree, 0);
  for (const node of graph.nodes) {
    assert.match(node.community, /^c\d+$/);
  }

  assert.deepEqual(finalizeGraph(smallGraph()), graph);
});

test('finalizeGraph rounds depth to the same 0.5 grid as x and y', () => {
  const input = smallGraph();
  input.nodes[1].z = 12.3;
  input.nodes[2].z = -7.2;
  const graph = finalizeGraph(input);
  const byId = new Map(graph.nodes.map((node) => [node.id, node]));
  assert.equal(byId.get('product:alpha').z, 12.5);
  assert.equal(byId.get('product:beta').z, -7);
  assert.equal(input.nodes[1].z, 12.3, 'input nodes are not mutated');
  assert.deepEqual(validateGraph(graph), []);
});

test('assignCommunities finds two clusters and ignores edge order', () => {
  const nodes = ['a', 'b', 'c', 'd', 'e'].map((id) => ({ id }));
  const edges = [
    { source: 'a', target: 'b' },
    { source: 'b', target: 'c' },
    { source: 'a', target: 'c' },
    { source: 'd', target: 'e' },
  ];
  const communities = assignCommunities(nodes, edges);
  assert.equal(communities.get('a'), communities.get('b'));
  assert.equal(communities.get('b'), communities.get('c'));
  assert.equal(communities.get('d'), communities.get('e'));
  assert.notEqual(communities.get('a'), communities.get('d'));
  assert.equal(communities.get('a'), 'c1', 'largest cluster is numbered first');
  assert.equal(communities.get('d'), 'c2');

  const reversed = assignCommunities(nodes, [...edges].reverse());
  assert.deepEqual([...reversed.entries()], [...communities.entries()]);
});
