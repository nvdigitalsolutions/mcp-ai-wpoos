// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Diagram spec normalization — bound and classify Mermaid
// source before hydration.
//
// The renderer is a client island (Mermaid needs a DOM), so this module owns
// everything that must be true BEFORE hydration: bound the source, detect
// whether it is a known Mermaid diagram type, and derive a stable, CSS-safe
// id. An unrecognised source is not an error page — it renders the source as
// text, which is still useful to the author and to a screen reader.
//
// Detection is intentionally lenient: leading `%%` comments and `%%{init}%%`
// directives are skipped, because authors copy those from Mermaid docs.
// ---------------------------------------------------------------------------

export type DiagramKind = 'mermaid';

export interface DiagramSpec {
	/** CSS-safe base id for the render target. */
	id: string;
	kind: DiagramKind;
	title?: string;
	caption?: string;
	/** Trimmed, capped Mermaid source. */
	source: string;
	/** Whether the first real line is a known Mermaid diagram keyword. */
	supported: boolean;
	/** Human-readable reason when `supported` is false. */
	error?: string;
}

const MAX_SOURCE = 8000;
const MAX_TITLE = 120;
const MAX_CAPTION = 300;

/**
 * The diagram keywords Mermaid 12 accepts at the start of a document.
 * `graph`/`flowchart` are aliases; `stateDiagram-v2` is the supported form.
 */
const DIAGRAM_KEYWORD =
	/^(?:flowchart|graph|sequenceDiagram|classDiagram|stateDiagram(?:-v2)?|erDiagram|journey|gantt|pie|quadrantChart|requirementDiagram|gitGraph|mindmap|timeline|xychart-beta|block-beta|sankey-beta|packet-beta|architecture-beta)\b/;

const asObject = (value: unknown): Record<string, unknown> | null =>
	value && typeof value === 'object' && !Array.isArray(value)
		? (value as Record<string, unknown>)
		: null;

const asText = (value: unknown, max: number): string | undefined =>
	typeof value === 'string' && value.trim() !== '' ? value.trim().slice(0, max) : undefined;

function hash32(input: string): string {
	let hash = 0x811c9dc5;
	for (let index = 0; index < input.length; index += 1) {
		hash ^= input.charCodeAt(index);
		hash = Math.imul(hash, 0x01000193);
	}
	return (hash >>> 0).toString(36);
}

const slugify = (value: string): string =>
	value
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^-+|-+$/g, '')
		.slice(0, 48);

/** The first meaningful line: skip blanks, `%%` comments, `%%{...}%%` and YAML frontmatter. */
function firstDirectiveLine(source: string): string {
	const lines = source.split(/\r?\n/).map((line) => line.trim());
	const skipNoise = (from: number): number => {
		let index = from;
		while (index < lines.length && (!lines[index] || lines[index].startsWith('%%'))) {
			index += 1;
		}
		return index;
	};

	let index = skipNoise(0);

	// Mermaid 11+ accepts a YAML frontmatter block before the diagram type.
	if (lines[index] === '---') {
		index += 1;
		while (index < lines.length && lines[index] !== '---') {
			index += 1;
		}
		if (index < lines.length) {
			index = skipNoise(index + 1);
		}
	}

	return lines[index] ?? '';
}

/** True when the source opens with a diagram keyword Mermaid understands. */
export function isSupportedMermaid(source: string): boolean {
	return DIAGRAM_KEYWORD.test(firstDirectiveLine(source));
}

/**
 * Derive the render target id. `_key` wins so two diagrams with identical
 * source on one page stay addressable; otherwise the source is hashed.
 */
export function diagramId(input: unknown): string {
	const source = asObject(input);
	const key = asText(source?._key, MAX_TITLE);
	if (key) {
		const slug = slugify(key);
		if (slug) {
			return `diagram-${slug}`;
		}
	}
	return `diagram-${hash32(String(source?.source ?? ''))}`;
}

/** Normalize a diagram payload, or null when there is no source. */
export function normalizeDiagramSpec(input: unknown): DiagramSpec | null {
	const source = asObject(input);
	if (!source) {
		return null;
	}
	const raw = typeof source.source === 'string' ? source.source.trim() : '';
	if (!raw) {
		return null;
	}

	const body = raw.slice(0, MAX_SOURCE);
	const supported = isSupportedMermaid(body);

	return {
		id: diagramId(source),
		kind: 'mermaid',
		title: asText(source.title, MAX_TITLE),
		caption: asText(source.caption, MAX_CAPTION),
		source: body,
		supported,
		error: supported
			? undefined
			: 'This source does not start with a Mermaid diagram keyword, so it is shown as text.',
	};
}
