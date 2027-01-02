// SPDX-License-Identifier: MIT
/**
 * @fileoverview Wing/room tests (MemPalace naming): every node gets a scope
 * (`wing`) and a kind (`room`) derived from curated containment only.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { STUDIO_WING, assignWings, roomFor } from '../lib/wings.mjs';

function baseFacts() {
  const nodes = [
    { id: 'studio:nv', type: 'studio', label: 'NV Digital Solutions' },
    { id: 'product:nv-oos', type: 'product', label: 'NV oOS' },
    { id: 'product:pro-toolkit', type: 'product', label: 'NV oOS Pro Toolkit' },
    { id: 'repo:mcp-ai-wpoos', type: 'repo', label: 'mcp-ai-wpoos' },
    { id: 'repo:other', type: 'repo', label: 'other' },
    { id: 'toolkit:base', type: 'toolkit', label: 'Base' },
    { id: 'toolkit:crm', type: 'toolkit', label: 'CRM' },
    { id: 'addon:pro', type: 'addon', label: 'Pro' },
    { id: 'example:orphan', type: 'example', label: 'Orphan' },
    { id: 'package:theme', type: 'package', label: 'theme' },
    { id: 'provider:openai', type: 'provider', label: 'OpenAI' },
    { id: 'skill:demo', type: 'skill', label: 'Demo' },
    { id: 'agent:acp', type: 'agent', label: 'ACP' },
    { id: 'doc-area:project', type: 'doc-area', label: 'project' },
    { id: 'proposal:001', type: 'proposal', label: '001 · First' },
    { id: 'listing:content-graph', type: 'listing', label: 'Content Graph' },
  ];
  const edges = [
    { source: 'studio:nv', target: 'product:nv-oos', type: 'contains' },
    { source: 'studio:nv', target: 'product:pro-toolkit', type: 'contains' },
    { source: 'studio:nv', target: 'repo:mcp-ai-wpoos', type: 'owns' },
    { source: 'studio:nv', target: 'repo:other', type: 'owns' },
    { source: 'product:nv-oos', target: 'repo:mcp-ai-wpoos', type: 'contains' },
    { source: 'product:nv-oos', target: 'package:theme', type: 'contains' },
    { source: 'product:nv-oos', target: 'provider:openai', type: 'uses' },
    { source: 'product:nv-oos', target: 'toolkit:base', type: 'contains' },
    { source: 'product:pro-toolkit', target: 'toolkit:crm', type: 'contains' },
    { source: 'product:pro-toolkit', target: 'addon:pro', type: 'contains' },
    { source: 'product:pro-toolkit', target: 'listing:content-graph', type: 'published_as' },
    { source: 'skill:demo', target: 'repo:mcp-ai-wpoos', type: 'belongs_to' },
    { source: 'agent:acp', target: 'repo:mcp-ai-wpoos', type: 'belongs_to' },
    { source: 'doc-area:project', target: 'repo:mcp-ai-wpoos', type: 'belongs_to' },
    { source: 'example:orphan', target: 'repo:mcp-ai-wpoos', type: 'belongs_to' },
    { source: 'addon:pro', target: 'repo:mcp-ai-wpoos', type: 'belongs_to' },
    { source: 'toolkit:crm', target: 'addon:pro', type: 'belongs_to' },
    { source: 'doc-area:project', target: 'proposal:001', type: 'contains' },
  ];
  return { nodes, edges };
}

test('roomFor maps every node type to a plural kind', () => {
  assert.equal(roomFor('proposal'), 'proposals');
  assert.equal(roomFor('doc-area'), 'docs');
  assert.equal(roomFor('toolkit'), 'toolkits');
  assert.equal(roomFor('unknown-type'), 'other');
});

test('assignWings resolves the owning scope and the room for every node', () => {
  const facts = assignWings(baseFacts());
  const wing = (id) => facts.nodes.find((node) => node.id === id).wing;
  const room = (id) => facts.nodes.find((node) => node.id === id).room;

  assert.equal(wing('studio:nv'), STUDIO_WING);
  assert.equal(room('studio:nv'), 'studio');
  assert.equal(wing('product:nv-oos'), STUDIO_WING, 'products are studio-level scopes');
  assert.equal(room('product:nv-oos'), 'products');
  assert.equal(wing('repo:other'), STUDIO_WING, 'a repo no product claims stays studio-level');
  assert.equal(room('repo:other'), 'repos');

  assert.equal(wing('repo:mcp-ai-wpoos'), 'nv-oos');
  assert.equal(wing('package:theme'), 'nv-oos');
  assert.equal(room('package:theme'), 'packages');
  assert.equal(wing('provider:openai'), 'nv-oos', 'product uses counts as ownership');
  assert.equal(room('provider:openai'), 'providers');
  assert.equal(wing('toolkit:base'), 'nv-oos');
  assert.equal(room('toolkit:base'), 'toolkits');

  assert.equal(wing('toolkit:crm'), 'pro-toolkit');
  assert.equal(wing('addon:pro'), 'pro-toolkit', 'direct product containment beats belongs_to');
  assert.equal(wing('listing:content-graph'), 'pro-toolkit', 'published_as attaches to its product');

  assert.equal(wing('skill:demo'), 'nv-oos', 'belongs_to repo follows the repo wing');
  assert.equal(room('skill:demo'), 'skills');
  assert.equal(wing('agent:acp'), 'nv-oos');
  assert.equal(room('agent:acp'), 'agents');
  assert.equal(wing('doc-area:project'), 'nv-oos');
  assert.equal(room('doc-area:project'), 'docs');
  assert.equal(wing('proposal:001'), 'nv-oos', 'proposals follow their doc-area');
  assert.equal(room('proposal:001'), 'proposals');
  assert.equal(wing('example:orphan'), 'nv-oos', 'an unclaimed example follows its repo');
  assert.equal(room('example:orphan'), 'examples');
});

test('a product contains edge gives a skill that product wing', () => {
  const facts = {
    nodes: [
      { id: 'product:content-graph', type: 'product', label: 'Content Graph' },
      { id: 'repo:mcp-ai-wpoos', type: 'repo', label: 'mcp-ai-wpoos' },
      { id: 'skill:demo', type: 'skill', label: 'Demo' },
    ],
    edges: [
      { source: 'skill:demo', target: 'repo:mcp-ai-wpoos', type: 'belongs_to' },
      { source: 'product:content-graph', target: 'skill:demo', type: 'contains' },
    ],
  };
  assignWings(facts);
  const skill = facts.nodes.find((node) => node.id === 'skill:demo');
  assert.equal(skill.wing, 'content-graph', 'direct product containment beats the repo belongs_to');
  assert.equal(skill.room, 'skills');
});

test('assignWings ignores dangling edges, breaks cycles and is deterministic', () => {
  const facts = {
    nodes: [
      { id: 'skill:a', type: 'skill', label: 'A' },
      { id: 'skill:b', type: 'skill', label: 'B' },
      { id: 'addon:c', type: 'addon', label: 'C' },
    ],
    edges: [
      { source: 'skill:a', target: 'skill:b', type: 'belongs_to' },
      { source: 'skill:b', target: 'skill:a', type: 'belongs_to' },
      { source: 'addon:c', target: 'repo:missing', type: 'belongs_to' },
    ],
  };
  assignWings(facts);
  for (const node of facts.nodes) {
    assert.equal(node.wing, STUDIO_WING, 'unresolvable owners fall back to the studio wing');
  }
  assert.equal(facts.nodes.find((node) => node.id === 'addon:c').room, 'addons');

  const first = assignWings(baseFacts());
  const second = assignWings(baseFacts());
  assert.deepEqual(
    first.nodes.map((node) => [node.id, node.wing, node.room]),
    second.nodes.map((node) => [node.id, node.wing, node.room])
  );
});
