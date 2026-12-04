// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// MermaidDiagram island — client:load (the CSP rule: no per-page inline
// bootstrap, so client:visible/idle are not allowed).
//
// Mermaid is a large optional dependency, so it is dynamically imported: the
// chunk is built as an external asset (assetsInlineLimit: 0, covered by
// script-src 'self') and only downloads on pages that actually carry a
// diagram. The server-rendered block always ships the source in a <details>
// disclosure, so a no-JS reader still gets the content.
//
// Security: `securityLevel: 'strict'` makes Mermaid sanitize labels and drop
// click handlers; htmlLabels is off, so no foreignObject is produced.
// ---------------------------------------------------------------------------

import { useEffect, useRef, useState } from 'react';

interface Props {
	/** CSS-safe base id from lib/diagram/spec.ts. */
	id: string;
	source: string;
}

type Status = 'pending' | 'ready' | 'error';
type Theme = 'light' | 'dark';

let mermaidPromise: Promise<typeof import('mermaid')['default']> | null = null;

/** Load Mermaid once per page, whatever the number of diagram islands. */
function loadMermaid(): Promise<typeof import('mermaid')['default']> {
	mermaidPromise ??= import('mermaid').then((module) => module.default);
	return mermaidPromise;
}

function readTheme(): Theme {
	return document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
}

export default function MermaidDiagram({ id, source }: Props) {
	const target = useRef<HTMLDivElement>(null);
	const [status, setStatus] = useState<Status>('pending');
	const [theme, setTheme] = useState<Theme>('dark');
	const renderCount = useRef(0);

	// The app toggles data-theme on <html>; re-render when it changes so the
	// diagram follows light/dark instead of staying on the boot-time palette.
	useEffect(() => {
		setTheme(readTheme());
		const observer = new MutationObserver(() => setTheme(readTheme()));
		observer.observe(document.documentElement, {
			attributes: true,
			attributeFilter: ['data-theme'],
		});
		return () => observer.disconnect();
	}, []);

	useEffect(() => {
		let cancelled = false;
		const sequence = (renderCount.current += 1);

		const render = async () => {
			try {
				const mermaid = await loadMermaid();
				if (cancelled || !target.current) {
					return;
				}
				mermaid.initialize({
					startOnLoad: false,
					securityLevel: 'strict',
					theme: theme === 'light' ? 'default' : 'dark',
					fontFamily: 'inherit',
					flowchart: { htmlLabels: false, useMaxWidth: true },
				});
				// Mermaid requires a document-unique id per render call.
				const { svg } = await mermaid.render(`${id}-${sequence}`, source);
				if (cancelled || !target.current) {
					return;
				}
				if (!/^<svg[\s>]/i.test(svg)) {
					throw new Error('Mermaid returned a non-SVG payload');
				}
				target.current.innerHTML = svg;
				setStatus('ready');
			} catch {
				if (!cancelled) {
					setStatus('error');
				}
			}
		};

		void render();
		return () => {
			cancelled = true;
		};
	}, [id, source, theme]);

	return (
		<div className="diagram" data-status={status}>
			<div ref={target} className="diagram__canvas" />
			{status === 'error' && (
				<p className="diagram__error" role="status">
					The diagram could not be rendered. Its source is available below.
				</p>
			)}
		</div>
	);
}
