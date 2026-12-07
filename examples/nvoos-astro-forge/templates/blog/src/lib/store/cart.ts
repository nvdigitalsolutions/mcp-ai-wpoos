// SPDX-License-Identifier: MIT
/**
 * @fileoverview The storefront's local cart + cart-session identity.
 *
 * The local cart is the shopper-facing source of truth until checkout: the
 * cart page reconciles it into the WooCommerce session cart through the
 * bridge, then the checkout reads that server cart. Lines are keyed by
 * product + variation so two colours/sizes of the same tee stay distinct.
 *
 * No framework dependency: the PDP, the cart page and the checkout island all
 * import these functions (the checkout only needs the session id + clear).
 */

export interface CartAttribute {
	name: string;
	value: string;
}

export interface CartLine {
	/** Stable line key: `productId:variantId` (or `productId:simple`). */
	key: string;
	productId: number;
	variantId?: number;
	name: string;
	price: number;
	image: string;
	/** The PDP path this line came from, for the cart's product link. */
	href?: string;
	qty: number;
	attributes: CartAttribute[];
}

const CART_KEY = 'nvoos-storefront-cart-v1';
const SESSION_KEY = 'nvoos-cart-session';

function storage(): Storage | null {
	try {
		return typeof localStorage === 'undefined' ? null : localStorage;
	} catch {
		return null;
	}
}

export function lineKey(productId: number, variantId?: number): string {
	return `${productId}:${variantId && variantId > 0 ? variantId : 'simple'}`;
}

export function readCart(): CartLine[] {
	const store = storage();
	if (!store) return [];
	try {
		const raw = store.getItem(CART_KEY);
		if (!raw) return [];
		const parsed = JSON.parse(raw) as unknown;
		if (!Array.isArray(parsed)) return [];
		return parsed
			.filter(
				(line): line is CartLine =>
					Boolean(line) &&
					typeof line === 'object' &&
					typeof (line as CartLine).key === 'string' &&
					typeof (line as CartLine).productId === 'number' &&
					typeof (line as CartLine).qty === 'number'
			)
			.map((line) => ({ ...line, attributes: Array.isArray(line.attributes) ? line.attributes : [] }));
	} catch {
		return [];
	}
}

function notify(): void {
	if (typeof window !== 'undefined') {
		window.dispatchEvent(new CustomEvent('nvoos:cart-updated'));
	}
}

export function writeCart(lines: CartLine[]): void {
	const store = storage();
	if (store) {
		try {
			store.setItem(CART_KEY, JSON.stringify(lines));
		} catch {
			// Storage blocked — the in-memory page still works.
		}
	}
	notify();
}

export function addLine(line: Omit<CartLine, 'key'> & { key?: string }): CartLine[] {
	const key = line.key ?? lineKey(line.productId, line.variantId);
	const lines = readCart();
	const existing = lines.find((entry) => entry.key === key);
	if (existing) {
		existing.qty = Math.min(99, existing.qty + Math.max(1, line.qty));
	} else {
		lines.push({ ...line, key, qty: Math.min(99, Math.max(1, line.qty)) });
	}
	writeCart(lines);
	return lines;
}

export function removeLine(key: string): CartLine[] {
	const lines = readCart().filter((line) => line.key !== key);
	writeCart(lines);
	return lines;
}

export function setLineQty(key: string, qty: number): CartLine[] {
	const next = Math.max(0, Math.min(99, Math.floor(qty)));
	let lines = readCart();
	if (next === 0) {
		lines = lines.filter((line) => line.key !== key);
	} else {
		lines = lines.map((line) => (line.key === key ? { ...line, qty: next } : line));
	}
	writeCart(lines);
	return lines;
}

export function clearCart(): void {
	const store = storage();
	if (store) {
		try {
			store.removeItem(CART_KEY);
		} catch {
			// Ignore.
		}
	}
	rotateCartSession();
	notify();
}

export function cartCount(): number {
	return readCart().reduce((total, line) => total + line.qty, 0);
}

function newSessionId(): string {
	if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
		return crypto.randomUUID();
	}
	return `s-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;
}

/**
 * Rotate the server-cart identity before a sync.
 *
 * The bridge's cart sync is additive, so a fresh session per checkout attempt
 * guarantees one clean server cart and avoids duplicate lines after the
 * shopper returns to edit the local cart. The old Woo cart expires with its
 * transient.
 */
export function rotateCartSession(): string {
	const session = newSessionId();
	const store = storage();
	if (store) {
		try {
			store.setItem(SESSION_KEY, session);
		} catch {
			// Ignore.
		}
	}
	return session;
}

export function getCartSessionId(): string {
	const store = storage();
	if (!store) return '';
	try {
		const existing = store.getItem(SESSION_KEY);
		if (existing) return existing;
		return rotateCartSession();
	} catch {
		return '';
	}
}
