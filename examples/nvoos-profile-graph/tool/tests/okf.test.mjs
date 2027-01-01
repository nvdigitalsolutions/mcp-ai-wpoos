// SPDX-License-Identifier: MIT
/**
 * @fileoverview OKF bundle tests for Proposal 236: one concept per structural
 * node, relative links, and frontmatter that cannot be escaped by a label.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { buildOkfBundle } from '../lib/okf.mjs';
import { GRAPH_SCHEMA, finalizeGraph } from '../lib/schema.mjs';

function fixture() {
  const graph = finalizeGraph({
    schema: GRAPH_SCHEMA,
    generated_at: '2027-01-01T06:00:00.000Z',
    nodes: [
      { id: 'studio:nvdigital-solutions', type: 'studio', label: 'NV Digital Solutions', summary: 'A studio.', x: 0, y: 0 },
      { id: 'product:alpha', type: 'product', label: 'Alpha "quoted"\nlabel', summary: 'Line one.', x: 1, y: 1 },
      {
        id: 'package:beta',
        type: 'package',
        label: 'Beta',
        path: 'packages/beta',
        metrics: { package: '@nvdigitalsolutions/beta' },
        x: 2,
        y: 2,
      },
      { id: 'product:evil', type: 'product', label: 'evil\n---\ntype: pwned', x: 3, y: 3 },
      { id: 'proposal:001', type: 'proposal', label: '001 · Not exported', status: 'shipped', x: 4, y: 4 },
    ],
    edges: [
      { source: 'studio:nvdigital-solutions', target: 'product:alpha', type: 'contains' },
      { source: 'product:alpha', target: 'package:beta', type: 'contains' },
      { source: 'product:alpha', target: 'proposal:001', type: 'related_to' },
    ],
  });
  const meta = {
    generated_at: '2027-01-01T06:00:00.000Z',
    source: { repo: 'nvdigitalsolutions/mcp-ai-wpoos', sha: 'abcdef1234567' },
    counts: { tools: 1632, skills: 103 },
  };
  return { graph, meta };
}

test('buildOkfBundle writes one concept per structural node plus an index', () => {
  const { graph, meta } = fixture();
  const files = buildOkfBundle({ graph, meta });

  assert.deepEqual([...files.keys()].sort(), [
    'README.md',
    'concepts/package-beta.md',
    'concepts/product-alpha.md',
    'concepts/product-evil.md',
    'concepts/studio-nvdigital-solutions.md',
  ]);
  assert.ok(!files.has('concepts/proposal-001.md'), 'proposals are not OKF concepts');
});

test('buildOkfBundle escapes YAML strings and keeps the frontmatter closed', () => {
  const { graph, meta } = fixture();
  const files = buildOkfBundle({ graph, meta });

  const alpha = files.get('concepts/product-alpha.md');
  assert.ok(alpha.startsWith('---\ntype: product\n'));
  assert.ok(alpha.includes(`title: ${JSON.stringify('Alpha "quoted"\nlabel')}`));
  assert.ok(alpha.includes('id: product:alpha'));
  assert.ok(alpha.includes('generated_at: 2027-01-01T06:00:00.000Z'));
  assert.equal(alpha.split('\n').filter((line) => line === '---').length, 2, 'exactly one frontmatter block');

  const evil = files.get('concepts/product-evil.md');
  const frontmatter = evil.slice(4, evil.indexOf('\n---', 3));
  assert.ok(
    !frontmatter.split('\n').includes('type: pwned'),
    'a newline in a label cannot inject a frontmatter key'
  );
  assert.ok(frontmatter.includes(`title: ${JSON.stringify('evil\n---\ntype: pwned')}`));
});

test('buildOkfBundle writes relative cross-links in both directions', () => {
  const { graph, meta } = fixture();
  const files = buildOkfBundle({ graph, meta });

  const alpha = files.get('concepts/product-alpha.md');
  assert.ok(alpha.includes('- **contains** → [Beta](concepts/package-beta.md)'));
  assert.ok(alpha.includes('from [NV Digital Solutions](concepts/studio-nvdigital-solutions.md)'));
  assert.ok(!alpha.includes('Not exported'), 'links to non-OKF node types are dropped');

  const beta = files.get('concepts/package-beta.md');
  assert.ok(beta.includes('source_path: "packages/beta"'));
  assert.ok(beta.includes('**contains** from [Alpha "quoted"'));
  assert.ok(beta.includes('(concepts/product-alpha.md)'));

  const studio = files.get('concepts/studio-nvdigital-solutions.md');
  assert.ok(studio.includes('- **contains** → [Alpha "quoted"'));
});

test('buildOkfBundle index lists every concept and the counts, deterministically', () => {
  const { graph, meta } = fixture();
  const first = buildOkfBundle({ graph, meta });
  const second = buildOkfBundle({ graph, meta });
  assert.deepEqual([...first.entries()], [...second.entries()]);

  const index = first.get('README.md');
  assert.ok(index.includes('- [Beta](concepts/package-beta.md) — package'));
  assert.ok(index.includes('- [NV Digital Solutions](concepts/studio-nvdigital-solutions.md) — studio'));
  assert.ok(index.includes('Counts: tools 1632 · skills 103'));
  assert.ok(index.includes('abcdef1234567'));
  assert.ok(!index.includes('Not exported'));
});
