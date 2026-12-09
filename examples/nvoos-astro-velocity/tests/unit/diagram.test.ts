// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for the Mermaid block's pre-hydration half.
//
// The island cannot be unit-tested without a DOM/Mermaid, so everything the
// server promises is pinned here: bounded source, diagram-type detection
// (including frontmatter and init directives), and a stable id.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import {
	diagramId,
	isSupportedMermaid,
	normalizeDiagramSpec,
} from '../../src/lib/diagram/spec';

describe('isSupportedMermaid', () => {
	it('accepts the documented diagram keywords', () => {
		expect(isSupportedMermaid('flowchart TD\n  A --> B')).toBe(true);
		expect(isSupportedMermaid('graph LR\n  A --> B')).toBe(true);
		expect(isSupportedMermaid('sequenceDiagram\n  A->>B: hi')).toBe(true);
		expect(isSupportedMermaid('stateDiagram-v2\n  [*] --> A')).toBe(true);
		expect(isSupportedMermaid('erDiagram\n  A ||--o{ B : has')).toBe(true);
		expect(isSupportedMermaid('gantt\n  title Plan')).toBe(true);
		expect(isSupportedMermaid('xychart-beta\n  bar [1, 2]')).toBe(true);
	});

	it('skips leading comments and init directives', () => {
		const source = '%% a comment\n%%{init: {"theme": "dark"}}%%\nflowchart TD\nA --> B';
		expect(isSupportedMermaid(source)).toBe(true);
	});

	it('skips a YAML frontmatter block', () => {
		const source = '---\ntitle: Booking flow\n---\nflowchart TD\nA --> B';
		expect(isSupportedMermaid(source)).toBe(true);
	});

	it('rejects prose and empty input', () => {
		expect(isSupportedMermaid('hello world')).toBe(false);
		expect(isSupportedMermaid('')).toBe(false);
		expect(isSupportedMermaid('%% only a comment')).toBe(false);
	});
});

describe('normalizeDiagramSpec', () => {
	it('returns null without a source', () => {
		expect(normalizeDiagramSpec(null)).toBeNull();
		expect(normalizeDiagramSpec({})).toBeNull();
		expect(normalizeDiagramSpec({ source: '   ' })).toBeNull();
	});

	it('trims and caps the source at 8000 characters', () => {
		const spec = normalizeDiagramSpec({ source: `  flowchart TD\n${'A'.repeat(9000)}  ` });
		expect(spec?.source.startsWith('flowchart TD')).toBe(true);
		expect(spec?.source.length).toBe(8000);
	});

	it('marks an unknown source as unsupported with an explanation', () => {
		const spec = normalizeDiagramSpec({ source: 'not a diagram' });
		expect(spec?.supported).toBe(false);
		expect(spec?.error).toMatch(/Mermaid diagram keyword/);
	});

	it('prefers _key for the id and stays stable otherwise', () => {
		expect(diagramId({ _key: 'Booking Flow', source: 'flowchart TD' })).toBe(
			'diagram-booking-flow'
		);
		const source = 'flowchart TD\nA --> B';
		expect(diagramId({ source })).toBe(diagramId({ source }));
		expect(diagramId({ source })).toMatch(/^diagram-[a-z0-9]+$/);
	});

	it('keeps the title and caption bounded', () => {
		const spec = normalizeDiagramSpec({
			title: '  Flow  ',
			caption: 'A decision',
			source: 'flowchart TD\nA --> B',
		});
		expect(spec?.title).toBe('Flow');
		expect(spec?.caption).toBe('A decision');
		expect(spec?.kind).toBe('mermaid');
	});
});
