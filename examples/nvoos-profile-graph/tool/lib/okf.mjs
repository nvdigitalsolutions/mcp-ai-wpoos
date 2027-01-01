// SPDX-License-Identifier: MIT
/**
 * @fileoverview Builds an OKF v0.1 bundle (markdown concepts + frontmatter) from the graph.
 *
 * Invariant: one concept file per structural node, cross-links are relative
 * markdown links, YAML strings are escaped — the bundle must never be able to
 * break out of its own frontmatter. Not a zipper: the caller packs the files.
 */

const OKF_TYPES = new Set([
  'studio',
  'product',
  'repo',
  'toolkit',
  'addon',
  'example',
  'package',
  'provider',
  'listing',
  'skill',
  'agent',
]);

function yamlString(value) {
  return JSON.stringify(String(value ?? ''));
}

function slugOf(id) {
  return String(id).replace(/^[a-z-]+:/, '');
}

function fileFor(id, type) {
  return `concepts/${type}-${slugOf(id)}.md`;
}

export function buildOkfBundle({ graph, meta }) {
  const files = new Map();
  const byId = new Map(graph.nodes.map((node) => [node.id, node]));
  const outgoing = new Map();
  for (const edge of graph.edges) {
    if (!outgoing.has(edge.source)) outgoing.set(edge.source, []);
    outgoing.get(edge.source).push(edge);
  }

  const included = graph.nodes.filter((node) => OKF_TYPES.has(node.type));

  for (const node of included) {
    const lines = [];
    lines.push('---');
    lines.push(`type: ${node.type}`);
    lines.push(`title: ${yamlString(node.label)}`);
    lines.push(`id: ${node.id}`);
    lines.push(`generated_at: ${meta.generated_at}`);
    if (node.status) lines.push(`status: ${node.status}`);
    if (node.url) lines.push(`url: ${node.url}`);
    if (node.path) lines.push(`source_path: ${yamlString(node.path)}`);
    lines.push('---');
    lines.push('');
    lines.push(`# ${node.label}`);
    lines.push('');
    if (node.summary) {
      lines.push(node.summary);
      lines.push('');
    }
    const relations = [];
    for (const edge of outgoing.get(node.id) || []) {
      const target = byId.get(edge.target);
      if (!target || !OKF_TYPES.has(target.type)) continue;
      relations.push(`- **${edge.type}** → [${target.label}](${fileFor(target.id, target.type)})`);
    }
    for (const edge of graph.edges) {
      if (edge.target !== node.id) continue;
      const source = byId.get(edge.source);
      if (!source || !OKF_TYPES.has(source.type)) continue;
      relations.push(`- ← **${edge.type}** from [${source.label}](${fileFor(source.id, source.type)})`);
    }
    if (relations.length) {
      lines.push('## Connections');
      lines.push('');
      lines.push(...relations.slice(0, 28));
      lines.push('');
    }
    files.set(fileFor(node.id, node.type), `${lines.join('\n')}\n`);
  }

  const counts = meta.counts || {};
  const index = [
    '---',
    'type: index',
    `title: ${yamlString('NV oOS living graph — OKF bundle')}`,
    `generated_at: ${meta.generated_at}`,
    '---',
    '',
    '# NV oOS living graph — OKF bundle',
    '',
    `Generated ${meta.generated_at} from \`${meta.source?.repo || 'nvdigitalsolutions/mcp-ai-wpoos'}\` @ \`${meta.source?.sha || 'unknown'}\`.`,
    '',
    'Concepts:',
    '',
    ...included
      .slice()
      .sort((a, b) => (a.label < b.label ? -1 : 1))
      .map((node) => `- [${node.label}](${fileFor(node.id, node.type)}) — ${node.type}`),
    '',
    `Counts: ${Object.entries(counts)
      .map(([key, value]) => `${key} ${value}`)
      .join(' · ')}`,
    '',
  ].join('\n');
  files.set('README.md', index);

  return files;
}
