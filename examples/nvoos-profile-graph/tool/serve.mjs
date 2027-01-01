// SPDX-License-Identifier: MIT
/**
 * @fileoverview Minimal static server for local preview of the built explorer.
 *
 * Invariant: maps the Vite base prefix (`/nvdigitalsolutions/` by default) onto
 * the dist folder, serves only files inside it, and never proxies anywhere.
 * Dev utility only — GitHub Pages serves the artifact in production.
 */

import http from 'node:http';
import { readFile, stat } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const TOOL_DIR = path.dirname(fileURLToPath(import.meta.url));

const MIME = {
	'.html': 'text/html; charset=utf-8',
	'.js': 'text/javascript; charset=utf-8',
	'.css': 'text/css; charset=utf-8',
	'.json': 'application/json; charset=utf-8',
	'.png': 'image/png',
	'.svg': 'image/svg+xml',
	'.zip': 'application/zip',
	'.txt': 'text/plain; charset=utf-8',
};

function parseArgs(argv) {
	const args = {};
	for (let i = 0; i < argv.length; i++) {
		const token = argv[i];
		if (!token.startsWith('--')) continue;
		const next = argv[i + 1];
		args[token.slice(2)] = next && !next.startsWith('--') ? (i++, next) : true;
	}
	return args;
}

const args = parseArgs(process.argv.slice(2));
const root = path.resolve(args.root || path.resolve(TOOL_DIR, '../site/dist'));
const port = Number(args.port || 4173);
const base = `/${String(args.base || '/nvdigitalsolutions/').replace(/^\/|\/$/g, '')}/`;

const server = http.createServer(async (request, response) => {
	try {
		const url = new URL(request.url || '/', 'http://localhost');
		let pathname = decodeURIComponent(url.pathname);
		if (pathname === '/' || pathname === '/nvdigitalsolutions') {
			response.writeHead(302, { Location: base });
			response.end();
			return;
		}
		if (pathname.startsWith(base)) pathname = pathname.slice(base.length - 1);
		let file = path.join(root, pathname);
		if (!file.startsWith(root)) {
			response.writeHead(403);
			response.end('Forbidden');
			return;
		}
		const info = await stat(file).catch(() => null);
		if (info?.isDirectory()) file = path.join(file, 'index.html');
		const body = await readFile(file).catch(() => null);
		if (!body) {
			response.writeHead(404, { 'Content-Type': 'text/plain' });
			response.end('Not found');
			return;
		}
		response.writeHead(200, {
			'Content-Type': MIME[path.extname(file)] || 'application/octet-stream',
			'Cache-Control': 'no-store',
		});
		response.end(body);
	} catch (error) {
		response.writeHead(500, { 'Content-Type': 'text/plain' });
		response.end(String(error));
	}
});

server.listen(port, '127.0.0.1', () => {
	console.log(`serving ${root} at http://127.0.0.1:${port}${base}`);
});
