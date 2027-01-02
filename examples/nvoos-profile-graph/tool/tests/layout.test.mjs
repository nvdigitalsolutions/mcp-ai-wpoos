// SPDX-License-Identifier: MIT
/**
 * @fileoverview Layout tests for Proposal 236: d3-force positions are
 * deterministic, finite and spread out — never the fcose headless line.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { layoutGraph, wingFloors } from '../lib/layout.mjs';

test('layoutGraph positions every node deterministically', () => {
  const nodes = ['a', 'b', 'c', 'd', 'e', 'f'].map((id) => ({ id }));
  const edges = [
    { source: 'a', target: 'b', type: 'contains' },
    { source: 'b', target: 'c', type: 'depends_on' },
    { source: 'd', target: 'e', type: 'related_to' },
    { source: 'f', target: 'ghost', type: 'contains' },
    { source: 'f', target: 'f', type: 'contains' },
  ];

  const first = layoutGraph(nodes, edges);
  const second = layoutGraph(nodes, edges);
  assert.equal(first.size, nodes.length);
  assert.deepEqual([...first.entries()], [...second.entries()]);

  for (const [id, position] of first) {
    assert.equal(typeof id, 'string');
    assert.ok(Number.isFinite(position.x), `${id} x is finite`);
    assert.ok(Number.isFinite(position.y), `${id} y is finite`);
  }

  const positions = [...first.values()];
  for (let i = 0; i < positions.length; i++) {
    for (let j = i + 1; j < positions.length; j++) {
      const distance = Math.hypot(positions[i].x - positions[j].x, positions[i].y - positions[j].y);
      assert.ok(distance > 2, 'collision force keeps nodes apart');
    }
  }
});

test('layoutGraph handles an empty graph and nodes without edges', () => {
  assert.equal(layoutGraph([], []).size, 0);
  const isolated = layoutGraph([{ id: 'a' }, { id: 'b' }], []);
  assert.equal(isolated.size, 2);
  assert.ok(isolated.get('a').x !== isolated.get('b').x || isolated.get('a').y !== isolated.get('b').y);
});

// The proposal ring regression: a similarity edge used to be the shortest link
// in the graph, so a web of "Related:" references pulled its leaves into a
// tight circle. Similarity links must now stretch further than containment.
test('related_to leaves sit farther from their hub than contained leaves', () => {
  const radiusFor = (type) => {
    const nodes = [{ id: 'hub' }, ...Array.from({ length: 24 }, (_, i) => ({ id: `leaf-${i}` }))];
    const edges = nodes.slice(1).map((node) => ({ source: 'hub', target: node.id, type }));
    const positions = layoutGraph(nodes, edges);
    const hub = positions.get('hub');
    const distances = nodes
      .slice(1)
      .map((node) => Math.hypot(positions.get(node.id).x - hub.x, positions.get(node.id).y - hub.y));
    return distances.reduce((sum, value) => sum + value, 0) / distances.length;
  };

  const related = radiusFor('related_to');
  const contains = radiusFor('contains');
  assert.ok(related > contains, `related_to radius ${related.toFixed(1)} > contains radius ${contains.toFixed(1)}`);
});

// The 3D view stacks wings as depth floors (memory-palace wings). The order
// must come from the wing name alone — never from array order — and the stack
// must stay centred on the 2D map.
test('wingFloors stacks wings on sorted depth planes, studio first, centred on zero', () => {
  const nodes = [
    { id: 's', wing: 'studio', x: 0, y: 0 },
    { id: 'a', wing: 'alpha', x: 10, y: 40 },
    { id: 'b', wing: 'beta', x: -10, y: -40 },
    { id: 'orphan', x: 2, y: 2 },
  ];
  const first = wingFloors(nodes);
  const second = wingFloors([...nodes].reverse());
  const sorted = (map) => [...map.entries()].sort((a, b) => (a[0] < b[0] ? -1 : 1));
  assert.deepEqual(sorted(first), sorted(second), 'independent of node order');

  for (const [, z] of first) assert.ok(Number.isFinite(z), 'every floor is finite');
  assert.equal(first.get('orphan'), first.get('s'), 'a node without a wing sits in the studio wing');
  // Extent is 40 → gap is min(40 * 0.5, 2 * 40 / 2) = 20, three floors centred on 0.
  assert.equal(first.get('s'), -20);
  assert.equal(first.get('a'), 0);
  assert.equal(first.get('b'), 20);
  assert.ok(first.get('s') < first.get('a') && first.get('a') < first.get('b'));
});

test('wingFloors collapses to one plane for a single wing and handles an empty graph', () => {
  assert.equal(wingFloors([]).size, 0);
  const one = wingFloors([{ id: 'a', wing: 'studio', x: 1, y: 1 }, { id: 'b', x: 2, y: 2 }]);
  assert.equal(one.get('a'), 0);
  assert.equal(one.get('b'), 0);
});

// A long tail of product wings must not turn the 3D scene into a tower: the
// gap shrinks with the wing count and never exceeds half the 2D extent.
test('wingFloors caps the floor gap so many wings stay within the 2D extent', () => {
  const nodes = [{ id: 's', wing: 'studio', x: 0, y: 100 }];
  for (let i = 0; i < 29; i++) nodes.push({ id: `w${i}`, wing: `wing-${String(i).padStart(2, '0')}`, x: 0, y: -100 });
  const floors = wingFloors(nodes);
  const values = [...floors.values()];
  const depth = Math.max(...values) - Math.min(...values);
  assert.ok(depth <= 200, `depth ${depth} stays within the 2D extent`);
  assert.equal(new Set(values).size, 30, 'every wing gets its own floor');
});
