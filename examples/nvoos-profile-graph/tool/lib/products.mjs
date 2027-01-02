// SPDX-License-Identifier: MIT
/**
 * @fileoverview Curated product surfaces of the NV Digital Solutions account.
 *
 * Invariant: this is the only subjective part of the graph — a hand-maintained
 * map from product names to public repo names. Everything else is measured.
 * Never include client names, private repos or non-public surfaces here.
 */

import { nodeId } from './schema.mjs';

export const STUDIO = {
  id: 'studio:nvdigital-solutions',
  type: 'studio',
  label: 'NV Digital Solutions',
  summary: 'Husband-and-wife studio in the USA, Jamaica & Sri Lanka building websites, AI systems and NV oOS.',
};

export const PRODUCTS = [
  {
    slug: 'nv-oos',
    label: 'NV oOS',
    summary: 'AI assistant and MCP server for WordPress and Laravel — tools, providers, agents, skills.',
    repos: [
      'mcp-ai-wpoos',
      'nvoos-core',
      'nvoos-wordpress-adapter',
      'nvoos-laravel-adapter',
      'nvoos-craft-adapter',
      'nvoos-database-kernel',
    ],
    allPackages: true,
    providerUsers: true,
    toolkits: ['base'],
  },
  {
    slug: 'pro-toolkit',
    label: 'NV oOS Pro Toolkit',
    summary: 'Pro toolkits — CRM, e-commerce, project management, security, documents and more.',
    repos: [],
    allToolkits: true,
    addons: ['pro', 'toolkit-shell'],
  },
  {
    slug: 'content-graph',
    label: 'Content Graph',
    summary: 'WordPress content as an interactive knowledge graph — explorer, exports, AI and platform addons.',
    repos: [
      'nvoos-content-graph',
      'nvoos-content-graph-ai',
      'nvoos-content-graph-ai-platform',
      'nvoos-content-graph-pro',
    ],
    packages: ['nvoos-graph-theme', 'nvoos-content-graph-client'],
    listings: ['nvoos-content-graph'],
  },
  {
    slug: 'astro-forge',
    label: 'Astro Forge',
    summary: 'WordPress → Astro frontend generator with design rebuild, feeds and a deploy contract.',
    repos: ['nvoos-astro-forge'],
    examples: ['nvoos-astro-forge'],
  },
  {
    slug: 'astro-velocity',
    label: 'Astro Velocity',
    summary: 'Managed Velocity app tier for forged Astro sites.',
    repos: ['nvoos-astro-velocity', 'nvoos-complete-velocity'],
    examples: ['nvoos-astro-velocity', 'nvoos-complete-velocity'],
  },
  {
    slug: 'mcp-gateway',
    label: 'MCP Gateway',
    summary: 'One public MCP endpoint for a fleet of WordPress and Laravel sites.',
    repos: ['nvoos-mcp-gateway', 'nvoos-mcp-wordpress', 'nv-remote-mcp-server'],
    addons: ['mcp-gateway'],
    examples: ['cloudflare-access-worker'],
  },
  {
    slug: 'cognition',
    label: 'Cognition',
    summary: 'Local-first dictation, screen OCR and browser agent (Rust + Tauri).',
    repos: ['nvoos-cognition'],
    examples: ['nvoos-dictate'],
  },
  {
    slug: 'media-studio',
    label: 'Media Studio',
    summary: 'Media generation and optimisation worker.',
    repos: ['nvoos-media-studio', 'mcp-ai-wpoos-media-worker'],
    addons: ['media-studio', 'media-worker', 'media-worker-py', 'blender-worker'],
    listings: ['nvoos-media-studio'],
  },
  {
    slug: 'schedule-anything',
    label: 'Schedule Anything',
    summary: 'Scheduling SaaS stack and tenant SPA.',
    repos: ['nvoos-schedule-anything-velocity'],
    addons: ['schedule-anything-platform', 'schedule-anything-spa', 'tenant-router'],
    examples: ['schedule-anything-velocity'],
  },
  {
    slug: 'design-system',
    label: 'Design System',
    summary: 'Shared tokens and components for the NV oOS surfaces.',
    repos: ['nvoos-design-system'],
    addons: ['nvoos-design-system'],
    listings: ['nvoos-design-system'],
  },
  {
    slug: 'docs-hub',
    label: 'Docs Hub',
    summary: 'Documentation hub.',
    repos: ['nvoos-docs-hub'],
    addons: ['docs-hub'],
    listings: ['nvoos-docs-hub'],
  },
  {
    slug: 'forge-bridge',
    label: 'Forge Bridge',
    summary: 'WordPress companion plugin for forged frontends.',
    repos: ['nvoos-forge-bridge'],
    listings: ['nvoos-forge-bridge'],
  },
  {
    slug: 'pro-spa',
    label: 'Pro SPA',
    summary: 'Standalone React console for the Pro toolkit.',
    repos: ['nvoos-pro-spa-standalone'],
    examples: ['nvoos-pro-spa-vite'],
  },
  {
    slug: 'chat-gateways',
    label: 'ChatGPT / Claude gateways',
    summary: 'Gateway plugins that expose NV oOS as a tool server to ChatGPT and Claude.',
    repos: ['nvoos-chatgpt-gateway-plugin', 'nvoos-chatgpt-plugin', 'nvoos-claude-gateway-plugin'],
    addons: ['chatgpt-gateway-plugin', 'chatgpt-plugin', 'claude-gateway-plugin'],
  },
  {
    slug: 'nvoos-wifi',
    label: 'NV oOS WiFi',
    summary: 'WiFi toolkit add-on.',
    repos: ['nvoos-wifi'],
    addons: ['nvoos-wifi'],
  },
  {
    slug: 'acp-adapter',
    label: 'ACP adapter',
    summary: 'Agent Client Protocol adapter for third-party runtimes.',
    repos: ['t3-acp-adapter'],
  },
];

export function productNodes() {
  return PRODUCTS.map((product) => ({
    id: nodeId('product', product.slug),
    type: 'product',
    label: product.label,
    summary: product.summary,
  }));
}

/**
 * Build the curated edges once every other node type exists, then stamp each
 * product's `created_at` with the earliest birth among what it contains.
 *
 * @param {{nodes: Array<{id:string,type:string,path?:string,created_at?:string}>, edges: Array}} facts
 */
export function applyProductEdges(facts) {
  const { nodes, edges } = facts;
  const have = new Set(nodes.map((node) => node.id));
  const repoIds = new Set(nodes.filter((node) => node.type === 'repo').map((node) => node.id));
  const toolkitIds = nodes.filter((node) => node.type === 'toolkit').map((node) => node.id);
  const packageIds = nodes.filter((node) => node.type === 'package').map((node) => node.id);
  const providerIds = nodes.filter((node) => node.type === 'provider').map((node) => node.id);
  const listingIds = new Set(nodes.filter((node) => node.type === 'listing').map((node) => node.id));
  const mainRepo = 'repo:mcp-ai-wpoos';
  const add = (source, target, type) => {
    if (have.has(source) && have.has(target) && source !== target) {
      edges.push({ source, target, type });
    }
  };

  for (const product of PRODUCTS) {
    const pid = nodeId('product', product.slug);
    add(STUDIO.id, pid, 'contains');

    for (const repo of product.repos || []) {
      const rid = nodeId('repo', repo);
      if (repoIds.has(rid)) add(pid, rid, 'contains');
    }
    for (const pkg of product.packages || []) {
      const pkgId = nodeId('package', pkg);
      if (have.has(pkgId)) add(pid, pkgId, 'contains');
    }
    for (const addon of product.addons || []) {
      const addonId = nodeId('addon', addon);
      if (have.has(addonId)) add(pid, addonId, 'contains');
    }
    for (const example of product.examples || []) {
      const exampleId = nodeId('example', example);
      if (have.has(exampleId)) add(pid, exampleId, 'contains');
    }
    for (const toolkit of product.toolkits || []) {
      const toolkitId = nodeId('toolkit', toolkit);
      if (have.has(toolkitId)) add(pid, toolkitId, 'contains');
    }
    if (product.allPackages) {
      for (const pkgId of packageIds) add(pid, pkgId, 'contains');
    }
    if (product.allToolkits) {
      // `toolkit:base` is the core plugin's tools, not a Pro toolkit.
      for (const toolkitId of toolkitIds) {
        if (toolkitId !== 'toolkit:base') add(pid, toolkitId, 'contains');
      }
    }
    if (product.providerUsers) {
      for (const providerId of providerIds) add(pid, providerId, 'uses');
    }
    for (const listing of product.listings || []) {
      const lid = nodeId('listing', listing);
      if (listingIds.has(lid)) add(pid, lid, 'published_as');
    }
  }

  for (const repoId of repoIds) add(STUDIO.id, repoId, 'owns');
  for (const node of nodes) {
    if (
      node.type === 'skill' ||
      node.type === 'agent' ||
      node.type === 'doc-area' ||
      node.type === 'addon' ||
      node.type === 'example'
    ) {
      add(node.id, mainRepo, 'belongs_to');
    }
    // Proposals live in docs/project/proposals/, inside the project docs area.
    // Without a parent of their own they floated as a disconnected ring.
    if (node.type === 'proposal') add('doc-area:project', node.id, 'contains');
  }

  // A product is born with its earliest member: the time machine must not show
  // "NV oOS Pro Toolkit" before its first toolkit existed. Children without a
  // date are ignored; a product with no dated children keeps no created_at.
  const createdById = new Map();
  for (const node of nodes) {
    if (node.id && node.created_at) createdById.set(node.id, node.created_at);
  }
  for (const product of PRODUCTS) {
    const pid = nodeId('product', product.slug);
    const node = nodes.find((candidate) => candidate.id === pid);
    if (!node || node.created_at) continue;
    let earliest = null;
    let earliestMs = Infinity;
    for (const edge of edges) {
      if (edge.source !== pid || edge.type !== 'contains') continue;
      const created = createdById.get(edge.target);
      if (!created) continue;
      const ms = Date.parse(created);
      if (Number.isFinite(ms) && ms < earliestMs) {
        earliestMs = ms;
        earliest = created;
      }
    }
    if (earliest) node.created_at = earliest;
  }

  return facts;
}
