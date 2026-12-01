// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * Generic helpers — JSON / error responses, micro-USD math, hashing,
 * site-URL normalization, request IDs.
 *
 * Kept dependency-free so it's trivially unit-testable.
 */

import type { PricingMath } from './types';

/** Convert a USD amount (e.g. 0.0123) to integer micro-USD. */
export function usdToMicro(usd: number): number {
	if (!Number.isFinite(usd) || usd < 0) {
		return 0;
	}
	// Round half-away-from-zero; 6 decimal places of fidelity.
	return Math.round(usd * 1_000_000);
}

/** Convert integer micro-USD back to USD as a JS number. */
export function microToUsd(micro: number): number {
	if (!Number.isFinite(micro)) {
		return 0;
	}
	return Math.round(micro) / 1_000_000;
}

/**
 * Apply the configured markup. Returns integer micro-USD across all three
 * columns (wholesale, fee, total). Must match the plugin's `apply_markup()` to
 * the cent.
 */
export function applyMarkup(wholesaleUsd: number, markupRate: number): PricingMath {
	const wholesale = usdToMicro(wholesaleUsd);
	const fee = Math.round(wholesale * markupRate);
	return {
		wholesale_micro_usd: wholesale,
		fee_micro_usd: fee,
		total_micro_usd: wholesale + fee,
	};
}

/**
 * Where the platform service fee is collected.
 *
 * - `purchase` (product default): the fee is added to each top-up and the
 *   wallet is credited the full amount; inference is billed at upstream cost.
 * - `usage`: legacy metered markup, charged per request.
 */
export type ServiceFeeMode = 'usage' | 'purchase';

/** Structural subset of the Worker env used by the fee helpers. */
export interface FeeEnv {
	SERVICE_FEE_MODE?: string;
	SERVICE_FEE_RATE?: string;
	MARKUP_RATE?: string;
	STRIPE_FEE_PERCENT?: string;
	STRIPE_FEE_FIXED_USD?: string;
}

/** Resolve the active fee mode. Unknown values fall back to `usage`. */
export function serviceFeeMode(env: FeeEnv): ServiceFeeMode {
	return (env.SERVICE_FEE_MODE ?? '').trim().toLowerCase() === 'purchase'
		? 'purchase'
		: 'usage';
}

/**
 * Resolve the service-fee rate. `SERVICE_FEE_RATE` wins; `MARKUP_RATE` is the
 * legacy alias. Falls back to the 7% product default.
 */
export function serviceFeeRate(env: FeeEnv): number {
	const raw = env.SERVICE_FEE_RATE ?? env.MARKUP_RATE ?? '';
	const rate = parseFloat(raw);
	return Number.isFinite(rate) && rate >= 0 ? rate : 0.07;
}

/** Round a USD amount to whole cents (Stripe's charge precision). */
function roundCents(usd: number): number {
	return Math.round((usd + Number.EPSILON) * 100) / 100;
}

/** Top-up breakdown returned by `computeTopupTotals()`. */
export interface TopupMath {
	credit_micro_usd: number;
	service_fee_micro_usd: number;
	processor_fee_micro_usd: number;
	total_micro_usd: number;
}

/**
 * Compute a top-up.
 *
 * `purchase` mode (the default): one all-in platform service fee, grossed up
 * so that after the card processor's cut the platform retains
 * `credit × rate`. Presenting a single fee — rather than a separate
 * "processor pass-through" line — avoids card-surcharge rules (CT/ME/MA/PR
 * ban surcharges; debit and prepaid cards can never be surcharged; EU/UK ban
 * consumer-card surcharges). The processing component is still recorded for
 * accounting.
 *
 *   total     = (credit × (1 + rate) + fixed) / (1 − percent)
 *   fee       = total − credit
 *   processor = total × percent + fixed
 *   service   = fee − processor
 *
 * `usage` mode keeps the legacy behaviour: no service fee, and the processor
 * cost is added on top of the credit.
 */
export function computeTopupTotals(env: FeeEnv, creditUsd: number): TopupMath {
	const credit = roundCents(Math.max(0, creditUsd));

	const percentRaw = parseFloat(env.STRIPE_FEE_PERCENT ?? '');
	const fixedRaw = parseFloat(env.STRIPE_FEE_FIXED_USD ?? '');
	const percent =
		Number.isFinite(percentRaw) && percentRaw >= 0 && percentRaw < 0.5 ? percentRaw : 0.029;
	const fixed = Number.isFinite(fixedRaw) && fixedRaw >= 0 ? fixedRaw : 0.3;

	if (serviceFeeMode(env) !== 'purchase') {
		const processorFee = roundCents(credit * percent + fixed);
		const total = roundCents(credit + processorFee);

		return {
			credit_micro_usd: usdToMicro(credit),
			service_fee_micro_usd: 0,
			processor_fee_micro_usd: usdToMicro(processorFee),
			total_micro_usd: usdToMicro(total),
		};
	}

	const rate = serviceFeeRate(env);
	const total = roundCents((credit * (1 + rate) + fixed) / (1 - percent));
	const fee = roundCents(total - credit);
	const processorFee = roundCents(total * percent + fixed);
	const serviceFee = Math.max(0, roundCents(fee - processorFee));

	// Re-derive the charge from the components so the split always adds up,
	// even if rounding pushed one of them by a cent.
	const chargedTotal = roundCents(credit + serviceFee + processorFee);

	return {
		credit_micro_usd: usdToMicro(credit),
		service_fee_micro_usd: usdToMicro(serviceFee),
		processor_fee_micro_usd: usdToMicro(processorFee),
		total_micro_usd: usdToMicro(chargedTotal),
	};
}

/** SHA-256 hex digest using the Web Crypto API (available in Workers). */
export async function sha256Hex(input: string): Promise<string> {
	const data = new TextEncoder().encode(input);
	const buf = await crypto.subtle.digest('SHA-256', data);
	const bytes = new Uint8Array(buf);
	let hex = '';
	for (let i = 0; i < bytes.length; i += 1) {
		hex += bytes[i]!.toString(16).padStart(2, '0');
	}
	return hex;
}

/**
 * Normalize a site URL for site-binding comparison. Lowercases the host,
 * strips any path/query/hash, removes trailing slash. Throws on invalid input.
 */
export function normalizeSiteUrl(url: string): string {
	const parsed = new URL(url);
	if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
		throw new Error('site_url must be http or https');
	}
	const host = parsed.host.toLowerCase();
	return `${parsed.protocol}//${host}`;
}

/**
 * Generate a high-entropy Connect Token. 32 bytes of random data, base64url.
 * The plaintext is shown to the customer once; only the SHA-256 hash is stored.
 */
export function generateConnectToken(): string {
	const bytes = new Uint8Array(32);
	crypto.getRandomValues(bytes);
	return 'nvc_' + base64UrlEncode(bytes);
}

function base64UrlEncode(bytes: Uint8Array): string {
	let str = '';
	for (let i = 0; i < bytes.length; i += 1) {
		str += String.fromCharCode(bytes[i]!);
	}
	return btoa(str).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/** Get a stable request id from the CF-Ray header, or fall back to a uuid. */
export function getRequestId(req: Request): string {
	const ray = req.headers.get('cf-ray');
	if (ray) {
		return `ray_${ray}`;
	}
	return crypto.randomUUID();
}

/** Generic JSON error response. */
export function errorResponse(status: number, code: string, message: string): Response {
	return Response.json(
		{
			error: { code, message },
		},
		{ status }
	);
}

/**
 * Constant-time string equality. Used for sensitive comparisons so we don't
 * leak signature/token bytes via timing.
 */
export function timingSafeEqual(a: string, b: string): boolean {
	if (a.length !== b.length) {
		return false;
	}
	let diff = 0;
	for (let i = 0; i < a.length; i += 1) {
		diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
	}
	return diff === 0;
}

/**
 * Escape a string for safe interpolation into HTML text or an attribute.
 * The connect page renders caller-supplied query params, so every value that
 * reaches the markup goes through this first.
 */
export function escapeHtml(value: string): string {
	return value
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#39;');
}

/**
 * Parse an absolute http(s) URL, returning null for anything invalid, too
 * long, or carrying credentials. Used to validate public connect parameters
 * before they are echoed or forwarded to Stripe.
 */
export function parseHttpUrl(value: string): URL | null {
	if (!value || value.length > 2048) {
		return null;
	}
	try {
		const url = new URL(value);
		if (url.protocol !== 'http:' && url.protocol !== 'https:') {
			return null;
		}
		if (url.username || url.password) {
			return null;
		}
		return url;
	} catch {
		return null;
	}
}

/**
 * Append Stripe's `{CHECKOUT_SESSION_ID}` template to a success URL once.
 * Stripe substitutes the real session id into the redirect, which lets the
 * WordPress site verify and finish the connection server-side.
 */
export function withCheckoutSessionId(url: string): string {
	if (url.includes('{CHECKOUT_SESSION_ID}')) {
		return url;
	}
	const separator = url.includes('?') ? '&' : '?';
	return `${url}${separator}session_id={CHECKOUT_SESSION_ID}`;
}

/**
 * Fixed-window rate limit backed by KV. KV is eventually consistent, so this
 * is an abuse guard rather than an exact counter.
 */
export async function consumeRateLimit(
	env: { RATE_KV: KVNamespace },
	key: string,
	limit: number,
	windowSeconds: number
): Promise<boolean> {
	const current = parseInt((await env.RATE_KV.get(key)) ?? '0', 10) || 0;
	if (current >= limit) {
		return false;
	}
	await env.RATE_KV.put(key, String(current + 1), { expirationTtl: windowSeconds });
	return true;
}
