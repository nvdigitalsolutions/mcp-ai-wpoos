// SPDX-License-Identifier: MIT
/**
 * @fileoverview Syncs the profile-graph sources into a profile-repo clone and
 * rewrites the two fenced README blocks (the Action runs the README half).
 *
 * Invariant: the graph block is only replaced between `<!-- nvoos-graph:start -->`
 * and `<!-- nvoos-graph:end -->` (a fresh README gets it inserted before the
 * `--before` heading); the request-flow block is replaced between
 * `<!-- nvoos-flow:start -->` and `<!-- nvoos-flow:end -->`, or — on the first
 * run — it takes the place of the original Mermaid `flowchart` sketch. The rest
 * of the README is never touched. Source copying is explicit and mirrors only
 * tool/, site/ (no node_modules, dist or generated data), the lockfiles, the
 * MIT LICENSE (written to `profile-graph/LICENSE` and to the profile-repo
 * root, where GitHub detects it), profile-graph/.gitignore and the workflow
 * file. `--readme-only` rewrites just
 * the blocks; `--no-readme` updates the sources and leaves the README alone —
 * after the first publish the blocks carry the workflow run's numbers, so a
 * source-only sync must not overwrite them with a local build's counts.
 */

import { cp, mkdir, readFile, readdir, stat, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const TOOL_DIR = path.dirname(fileURLToPath(import.meta.url));
const EXAMPLE_DIR = path.resolve(TOOL_DIR, '..');
const START = '<!-- nvoos-graph:start -->';
const END = '<!-- nvoos-graph:end -->';
const FLOW_START = '<!-- nvoos-flow:start -->';
const FLOW_END = '<!-- nvoos-flow:end -->';
const PAGES_URL = 'https://nvdigitalsolutions.github.io/nvdigitalsolutions/';
const REPO_URL = 'https://github.com/nvdigitalsolutions/mcp-ai-wpoos';

function parseArgs(argv) {
	const args = {};
	for (let i = 0; i < argv.length; i++) {
		const token = argv[i];
		if (!token.startsWith('--')) continue;
		const next = argv[i + 1];
		if (next === undefined || next.startsWith('--')) {
			args[token.slice(2)] = true;
		} else {
			args[token.slice(2)] = next;
			i++;
		}
	}
	return args;
}

async function exists(target) {
	try {
		await stat(target);
		return true;
	} catch {
		return false;
	}
}

function stamp(iso) {
	const date = new Date(iso);
	if (Number.isNaN(date.getTime())) return String(iso || '');
	return `${date.toISOString().slice(0, 10)} ${date.toISOString().slice(11, 16)} UTC`;
}

export function buildBlock(meta, date) {
	const counts = meta.counts || {};
	const num = (value) => new Intl.NumberFormat('en-US').format(Number(value) || 0);
	const sha = meta.source?.sha ? String(meta.source.sha).slice(0, 7) : meta.source?.ref || 'main';
	const alt =
		`NV oOS living graph — ${num(counts.tools)} tools, ${num(counts.skills)} skills, ${num(counts.proposals)} proposals, ` +
		`${num(counts.packages)} packages, ${num(counts.toolkits)} toolkits, ${num(counts.addons)} addons, ` +
		`${num(counts.examples)} examples, ${num(counts.docs)} docs`;
	return [
		START,
		'<div align="center">',
		'',
		`[![${alt}](assets/graph/${date}/ecosystem.svg)](${PAGES_URL} "Tip: middle-click or Ctrl/⌘-click to open in a new tab")`,
		'',
		`**[Explore the live graph →](${PAGES_URL} "Tip: middle-click or Ctrl/⌘-click to open in a new tab")**`,
		'',
		`<sub>Rebuilt ${stamp(meta.generated_at)} from <code>${meta.source?.repo || 'nvdigitalsolutions/mcp-ai-wpoos'}@${sha}</code> · daily rebuilds ~06:00 UTC</sub>`,
		'',
		'</div>',
		END,
	].join('\n');
}

export function applyBlock(readme, block, beforeHeading = '## A strange portfolio') {
	const startIndex = readme.indexOf(START);
	const endIndex = readme.indexOf(END);
	if (startIndex !== -1 && endIndex !== -1 && endIndex > startIndex) {
		return `${readme.slice(0, startIndex)}${block}${readme.slice(endIndex + END.length)}`;
	}
	const headingIndex = readme.indexOf(`\n${beforeHeading}`);
	if (headingIndex !== -1) {
		return `${readme.slice(0, headingIndex)}\n${block}\n${readme.slice(headingIndex)}`;
	}
	const trimmed = readme.replace(/\s*$/, '');
	return `${trimmed}\n\n${block}\n`;
}

/** The request-flow block that sits in `## What we build` where the Mermaid sketch was. */
export function buildFlowBlock(meta, date) {
	const counts = meta.counts || {};
	const num = (value) => new Intl.NumberFormat('en-US').format(Number(value) || 0);
	const providers = Number(counts.providers) > 0 ? `${num(counts.providers)} model providers` : 'model providers';
	const tools = Number(counts.tools) > 0 ? `${num(counts.tools)} tools` : 'tools';
	const alt =
		`NV oOS request flow — you → WordPress or Laravel → chat, ACP and MCP endpoint → provider router → ${providers}; ` +
		`tool registry (${tools}) → your data and external APIs`;
	return [
		FLOW_START,
		'<div align="center">',
		'',
		`[![${alt}](assets/graph/${date}/flow.svg)](${REPO_URL} "Tip: middle-click or Ctrl/⌘-click to open in a new tab")`,
		'',
		`<sub>Rebuilt ${stamp(meta.generated_at)} with the living graph · every number measured from the repository</sub>`,
		'',
		'</div>',
		FLOW_END,
	].join('\n');
}

export function applyFlowBlock(readme, block) {
	const startIndex = readme.indexOf(FLOW_START);
	const endIndex = readme.indexOf(FLOW_END);
	if (startIndex !== -1 && endIndex !== -1 && endIndex > startIndex) {
		return `${readme.slice(0, startIndex)}${block}${readme.slice(endIndex + FLOW_END.length)}`;
	}
	// First run: the original Mermaid `flowchart` sketch is what the block replaces.
	const mermaid = readme.match(/```mermaid[^\n]*\nflowchart[^\n]*\n[\s\S]*?```/);
	if (mermaid && typeof mermaid.index === 'number') {
		return `${readme.slice(0, mermaid.index)}${block}${readme.slice(mermaid.index + mermaid[0].length)}`;
	}
	const anchor = readme.indexOf('\n**The stack, honestly:**');
	if (anchor !== -1) {
		return `${readme.slice(0, anchor)}\n\n${block}\n${readme.slice(anchor)}`;
	}
	return readme;
}

export async function copySources(profileDir, { exampleDir = EXAMPLE_DIR, toolDir = TOOL_DIR } = {}) {
	const target = path.join(profileDir, 'profile-graph');
	await mkdir(target, { recursive: true });

	const skip = (source) => {
		const normalized = source.split(path.sep).join('/');
		return (
			normalized.includes('/node_modules') ||
			normalized.includes('/dist') ||
			normalized.includes('/site/public') ||
			normalized.includes('/assets/graph') ||
			normalized.endsWith('package-lock.json')
		);
	};

	const copy = async (from, to, filter) => {
		for (const entry of await readdir(from, { withFileTypes: true })) {
			const source = path.join(from, entry.name);
			if (filter && !filter(entry.name)) continue;
			if (entry.isDirectory()) {
				if (skip(`${source}/`)) continue;
				await copy(source, path.join(to, entry.name), null);
			} else {
				await mkdir(to, { recursive: true });
				await cp(source, path.join(to, entry.name));
			}
		}
	};

	await copy(toolDir, path.join(target, 'tool'));
	await copy(path.join(exampleDir, 'site'), path.join(target, 'site'), (name) => name !== 'node_modules' && name !== 'dist' && name !== 'public');
	await cp(path.join(exampleDir, 'package.json'), path.join(target, 'package.json'));
	await cp(path.join(exampleDir, 'package-lock.json'), path.join(target, 'package-lock.json'));
	if (await exists(path.join(exampleDir, 'site', 'package-lock.json'))) {
		await cp(path.join(exampleDir, 'site', 'package-lock.json'), path.join(target, 'site', 'package-lock.json'));
	}

	// The profile repository is public: a plain MIT LICENSE at its root is what
	// GitHub detects, and the mirrored copy ships the notice with the package.
	const licenseSource = path.join(exampleDir, 'LICENSE');
	await cp(licenseSource, path.join(profileDir, 'LICENSE'));
	await cp(licenseSource, path.join(target, 'LICENSE'));

	const gitignoreTemplate = path.join(exampleDir, 'profile', 'profile-graph.gitignore');
	if (await exists(gitignoreTemplate)) {
		await cp(gitignoreTemplate, path.join(target, '.gitignore'));
	}

	const workflowTarget = path.join(profileDir, '.github', 'workflows');
	await mkdir(workflowTarget, { recursive: true });
	await cp(path.join(exampleDir, 'profile', '.github', 'workflows', 'graph.yml'), path.join(workflowTarget, 'graph.yml'));
	return target;
}

async function main() {
	const args = parseArgs(process.argv.slice(2));
	const profileDir = path.resolve(args.profile || path.join(EXAMPLE_DIR, '..', '..', '..'));
	const dataDir = path.resolve(args.data || path.join(EXAMPLE_DIR, 'site', 'public', 'data'));
	const meta = JSON.parse(await readFile(path.join(dataDir, 'meta.json'), 'utf8'));
	const date = String(args.date || meta.generated_at || new Date().toISOString()).slice(0, 10);
	const readmeOnly = Boolean(args['readme-only']);
	const skipReadme = Boolean(args['no-readme']);

	if (!readmeOnly) {
		const copiedTo = await copySources(profileDir);
		console.log(`sources copied → ${path.relative(process.cwd(), copiedTo)}`);
	}

	if (skipReadme) {
		console.log('README left untouched (--no-readme)');
		return;
	}

	const readmePath = path.join(profileDir, 'README.md');
	const readme = await readFile(readmePath, 'utf8');
	const block = buildBlock(meta, date);
	const flowBlock = buildFlowBlock(meta, date);
	const before = typeof args.before === 'string' ? args.before : '## A strange portfolio';
	const withGraph = applyBlock(readme, block, before);
	const next = applyFlowBlock(withGraph, flowBlock);
	if (next === readme) {
		console.log('README blocks unchanged');
		return;
	}
	await writeFile(readmePath, next, 'utf8');
	console.log(`README blocks updated (${date}) → ${path.relative(process.cwd(), readmePath)}`);
}

const invokedDirectly = process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url);
if (invokedDirectly) {
	main().catch((error) => {
		console.error(error);
		process.exitCode = 1;
	});
}
