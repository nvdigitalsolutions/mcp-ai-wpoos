// SPDX-License-Identifier: MIT
/**
 * @fileoverview CLI: graph.json + meta.json → date-versioned constellation SVG,
 * request-flow SVG, OG share card (PNG via sharp) and the site's public og.png.
 *
 * Invariant: the output paths are date-versioned (Camo-safe: a new path always
 * means a new image URL); the SVGs are static with CSS-only motion. Does not
 * touch the README — `sync-profile.mjs` owns both fenced blocks.
 */

import { mkdir, readFile, writeFile, copyFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';

import { renderConstellation, renderOgSvg } from './lib/svg.mjs';
import { renderFlow } from './lib/flow.mjs';

const TOOL_DIR = path.dirname(fileURLToPath(import.meta.url));

function parseArgs(argv) {
  const args = {};
  for (let i = 0; i < argv.length; i++) {
    const token = argv[i];
    if (!token.startsWith('--')) continue;
    const key = token.slice(2);
    const next = argv[i + 1];
    if (next === undefined || next.startsWith('--')) {
      args[key] = true;
    } else {
      args[key] = next;
      i++;
    }
  }
  return args;
}

async function readJson(file) {
  return JSON.parse(await readFile(file, 'utf8'));
}

async function main() {
  const args = parseArgs(process.argv.slice(2));
  const dataDir = path.resolve(args.data || path.resolve(TOOL_DIR, '../site/public/data'));
  const outRoot = path.resolve(args.out || path.resolve(TOOL_DIR, '../assets/graph'));
  const sitePublic = path.resolve(args['site-public'] || path.resolve(TOOL_DIR, '../site/public'));

  const [graph, visual, meta] = await Promise.all([
    readJson(path.join(dataDir, 'graph.json')),
    readJson(path.join(dataDir, 'visual.json')),
    readJson(path.join(dataDir, 'meta.json')),
  ]);

  const date = args.date || String(meta.generated_at || new Date().toISOString()).slice(0, 10);
  const outDir = path.join(outRoot, date);
  await mkdir(outDir, { recursive: true });
  await mkdir(sitePublic, { recursive: true });

  const svg = renderConstellation({ graph, visual, meta });
  const svgFile = path.join(outDir, 'ecosystem.svg');
  await writeFile(svgFile, svg, 'utf8');

  const flow = renderFlow({ graph, visual, meta });
  const flowFile = path.join(outDir, 'flow.svg');
  await writeFile(flowFile, flow, 'utf8');

  const ogSvg = renderOgSvg({ graph, visual, meta });
  await writeFile(path.join(outDir, 'og.svg'), ogSvg, 'utf8');
  const ogPng = path.join(outDir, 'og.png');
  await sharp(Buffer.from(ogSvg)).png({ compressionLevel: 9 }).toFile(ogPng);
  await copyFile(ogPng, path.join(sitePublic, 'og.png'));

  const sizeKb = (value) => `${Math.round(value / 1024)} KB`;
  console.log(`constellation → ${path.relative(process.cwd(), svgFile)} (${sizeKb(Buffer.byteLength(svg))})`);
  console.log(`request flow  → ${path.relative(process.cwd(), flowFile)} (${sizeKb(Buffer.byteLength(flow))})`);
  console.log(`share card    → ${path.relative(process.cwd(), ogPng)} · og.png copied to site/public/`);
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
