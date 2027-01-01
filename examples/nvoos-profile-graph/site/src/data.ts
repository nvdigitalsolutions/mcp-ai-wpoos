// SPDX-License-Identifier: MIT
/**
 * @fileoverview Loads the static data files written by the builder (same-origin).
 *
 * Invariant: no runtime third-party requests — every fetch is relative to the
 * Vite base so the site works on a GitHub Pages project path. Never calls the
 * GitHub API; `meta.json` already carries the snapshot.
 */

import type { Graph, HistoryFile, Meta, ToolsFile, VisualConfig } from './types';

const BASE = import.meta.env.BASE_URL || '/';

async function getJson<T>(file: string): Promise<T> {
	const response = await fetch(`${BASE}data/${file}`, { credentials: 'omit' });
	if (!response.ok) {
		throw new Error(`Failed to load data/${file} (${response.status})`);
	}
	return (await response.json()) as T;
}

export interface LoadedData {
	graph: Graph;
	meta: Meta;
	visual: VisualConfig;
	tools: ToolsFile;
	history: HistoryFile;
}

export async function loadAll(): Promise<LoadedData> {
	const [graph, meta, visual, tools, history] = await Promise.all([
		getJson<Graph>('graph.json'),
		getJson<Meta>('meta.json'),
		getJson<VisualConfig>('visual.json'),
		getJson<ToolsFile>('tools.json'),
		getJson<HistoryFile>('history.json'),
	]);
	return { graph, meta, visual, tools, history };
}
