// SPDX-License-Identifier: MIT
/**
 * @fileoverview Small DOM/format helpers shared by the explorer panels.
 *
 * Invariant: all node-derived text goes through `textContent` (never
 * innerHTML) — the graph is our own data, but the rule keeps it safe by
 * construction. No network or state here.
 */

export function el<K extends keyof HTMLElementTagNameMap>(
	tag: K,
	attrs: Record<string, string | boolean | undefined> = {},
	...children: (Node | string | null | undefined)[]
): HTMLElementTagNameMap[K] {
	const node = document.createElement(tag);
	for (const [key, value] of Object.entries(attrs)) {
		if (value === undefined || value === false) continue;
		if (key === 'class') {
			node.className = String(value);
		} else if (key === 'text') {
			node.textContent = String(value);
		} else if (value === true) {
			node.setAttribute(key, '');
		} else {
			node.setAttribute(key, String(value));
		}
	}
	for (const child of children) {
		if (child === null || child === undefined) continue;
		node.append(child);
	}
	return node;
}

export function fmt(value: number | null | undefined): string {
	if (value === null || value === undefined || !Number.isFinite(Number(value))) return '—';
	return new Intl.NumberFormat('en-US').format(Number(value));
}

export function fmtDate(value: string | undefined | null): string {
	if (!value) return '—';
	return String(value).slice(0, 10);
}

export function fmtDateTime(value: string | undefined | null): string {
	if (!value) return '—';
	const date = new Date(value);
	if (Number.isNaN(date.getTime())) return String(value);
	return `${date.toISOString().slice(0, 16).replace('T', ' ')} UTC`;
}

export function downloadFile(name: string, mime: string, content: string): void {
	const blob = new Blob([content], { type: mime });
	const url = URL.createObjectURL(blob);
	const link = el('a', { href: url, download: name });
	document.body.append(link);
	link.click();
	link.remove();
	setTimeout(() => URL.revokeObjectURL(url), 2000);
}

export function debounce<A extends unknown[]>(fn: (...args: A) => void, wait: number): (...args: A) => void {
	let timer: number | undefined;
	return (...args: A) => {
		if (timer) window.clearTimeout(timer);
		timer = window.setTimeout(() => fn(...args), wait);
	};
}

export function prefersReducedMotion(): boolean {
	return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Cheap WebGL probe run before the lazy 3D chunk is fetched, so a device or
 * browser with WebGL disabled never downloads (or crashes in) the renderer.
 */
export function webglAvailable(): boolean {
	try {
		const canvas = document.createElement('canvas');
		return Boolean(canvas.getContext('webgl2') || canvas.getContext('webgl'));
	} catch {
		return false;
	}
}

export function download(name: string, mime: string, content: string): void {
	downloadFile(name, mime, content);
}
