// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * Public connect flow — no Connect Token required (this is how a site GETS
 * one).
 *
 * Endpoints:
 *
 *   GET  /connect/         onboarding page (site_url + return_url params)
 *   POST /connect/start    body: { email, site_url, amount_usd, return_url, cancel_url }
 *                          → { checkout_url, session_id }
 *   POST /connect/finish   body: { stripe_session_id, site_url, label? }
 *                          → { connect_token, balance_usd }
 *
 * Stripe replaces the `{CHECKOUT_SESSION_ID}` template in the success URL, so
 * the WordPress site can verify the paid session server-side and finish the
 * connection on return.
 */

import { Hono } from 'hono';
import type { Context } from 'hono';
import type { Env, Wallet } from './types';
import { createCheckoutSession, findOrCreateCustomer } from './stripe';
import {
	computeTopupTotals,
	consumeRateLimit,
	errorResponse,
	escapeHtml,
	generateConnectToken,
	microToUsd,
	normalizeSiteUrl,
	parseHttpUrl,
	serviceFeeMode,
	serviceFeeRate,
	sha256Hex,
	withCheckoutSessionId,
} from './utils';

const connectApp = new Hono<{ Bindings: Env }>();

interface ConnectStartBody {
	email: string;
	site_url: string;
	amount_usd: number;
	return_url: string;
	cancel_url: string;
}

interface ConnectFinishBody {
	stripe_session_id: string;
	site_url: string;
	label?: string;
}

interface ConnectPageArgs {
	siteUrl: string;
	siteHost: string;
	returnUrl: string;
	cancelUrl: string;
	minTopup: number;
	feePercent: number;
	feeFixed: number;
	/** Service-fee percentage (e.g. 7). Zero in usage-fee mode. */
	serviceFeePercent: number;
	nonce: string;
	error: string;
}

function pageHeaders(nonce: string): Record<string, string> {
	return {
		'content-type': 'text/html; charset=utf-8',
		'content-security-policy':
			`default-src 'none'; style-src 'nonce-${nonce}'; script-src 'nonce-${nonce}'; ` +
			`connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'`,
		'cache-control': 'no-store',
		'referrer-policy': 'no-referrer',
		'x-content-type-options': 'nosniff',
	};
}

/**
 * Render the connect page. Every caller-supplied value is escaped before it
 * reaches the markup; the inline script/style carry the per-request nonce.
 */
function renderConnectPage(args: ConnectPageArgs): string {
	const min = Number.isFinite(args.minTopup) ? args.minTopup : 25;
	const percent = Number.isFinite(args.feePercent) ? args.feePercent : 0.029;
	const fixed = Number.isFinite(args.feeFixed) ? args.feeFixed : 0.3;
	const serviceRate = Number.isFinite(args.serviceFeePercent) ? args.serviceFeePercent / 100 : 0;
	const site = escapeHtml(args.siteUrl);
	const host = escapeHtml(args.siteHost);
	const returnUrl = escapeHtml(args.returnUrl);
	const cancelUrl = escapeHtml(args.cancelUrl);
	const error = args.error ? `<p class="error" role="alert">${escapeHtml(args.error)}</p>` : '';
	const form = args.error
		? error
		: `
${error}
<form id="connect-form" data-site-url="${site}" data-return-url="${returnUrl}" data-cancel-url="${cancelUrl}">
<label for="email">Email</label>
<input id="email" name="email" type="email" autocomplete="email" required>
<label for="amount">Amount (USD)</label>
<input id="amount" name="amount" type="number" min="${min}" step="1" value="${min}" inputmode="decimal" required>
<p class="fee" id="fee"></p>
<button type="submit" id="submit">Continue to Stripe</button>
<p class="error" id="error" role="alert"></p>
</form>`;

	return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Connect to NV oOS Cloud</title>
<style nonce="${args.nonce}">
:root{color-scheme:light dark}
*{box-sizing:border-box}
body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;background:#f6f7f9;color:#1d2327;display:grid;min-height:100vh;place-items:center;padding:24px}
main{width:100%;max-width:440px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:28px}
h1{font-size:1.35rem;margin:0 0 8px}
p{margin:0 0 16px}
label{display:block;font-weight:600;margin:16px 0 6px}
input{width:100%;padding:10px 12px;border:1px solid #8c8f94;border-radius:4px;font:inherit}
button{width:100%;margin-top:20px;padding:11px 16px;border:0;border-radius:4px;background:#2271b1;color:#fff;font:inherit;font-weight:600;cursor:pointer}
button:disabled{opacity:.6;cursor:progress}
.fee,.note{font-size:.85rem;color:#50575e}
.error{color:#b32d2e;font-size:.9rem;margin-top:12px}
@media (prefers-color-scheme:dark){body{background:#1d2327;color:#f0f0f1}main{background:#2c3338;border-color:#3c434a}.fee,.note{color:#a7aaad}}
</style>
</head>
<body>
<main>
<h1>Connect to NV oOS Cloud</h1>
<p>Link <strong>${host}</strong> to managed inference. Your first top-up creates the wallet and issues the connect token. Inference is billed at upstream cost; the service fee is charged once, on top-up.</p>
${form}
<p class="note">You will be redirected to Stripe. After payment you return to your site and it completes the connection automatically.</p>
</main>
<script nonce="${args.nonce}">
(function () {
	var form = document.getElementById('connect-form');
	if (!form) { return; }
	var errorBox = document.getElementById('error');
	var submit = document.getElementById('submit');
	var amountInput = document.getElementById('amount');
	var feeBox = document.getElementById('fee');
	var MIN = ${min};
	var PERCENT = ${percent};
	var FIXED = ${fixed};
	var SERVICE = ${serviceRate};
	function usd(n) { return '$' + n.toFixed(2); }
	function updateFee() {
		var amount = parseFloat(amountInput.value);
		if (!isFinite(amount) || amount < MIN) { feeBox.textContent = ''; return; }
		var total, fee;
		if (SERVICE > 0) {
			// One all-in fee, grossed up so the platform nets amount * SERVICE.
			total = Math.round(((amount * (1 + SERVICE) + FIXED) / (1 - PERCENT)) * 100) / 100;
			fee = Math.round((total - amount) * 100) / 100;
			feeBox.textContent = 'You pay ' + usd(total) + ': ' + usd(amount) + ' wallet credit + ' + usd(fee) + ' platform service fee (includes card processing). Itemised on your receipt.';
		} else {
			var processor = Math.round((amount * PERCENT + FIXED) * 100) / 100;
			total = Math.round((amount + processor) * 100) / 100;
			feeBox.textContent = 'You pay ' + usd(total) + ': ' + usd(amount) + ' wallet credit + ' + usd(processor) + ' card processing. Itemised on your receipt.';
		}
	}
	amountInput.addEventListener('input', updateFee);
	updateFee();
	form.addEventListener('submit', function (event) {
		event.preventDefault();
		errorBox.textContent = '';
		var email = document.getElementById('email').value.trim();
		var amount = parseFloat(amountInput.value);
		if (email.indexOf('@') < 1) { errorBox.textContent = 'Enter a valid email address.'; return; }
		if (!isFinite(amount) || amount < MIN) { errorBox.textContent = 'Minimum top-up is ' + usd(MIN) + '.'; return; }
		submit.disabled = true;
		submit.textContent = 'Opening Stripe…';
		fetch('/connect/start', {
			method: 'POST',
			headers: { 'content-type': 'application/json' },
			body: JSON.stringify({
				email: email,
				site_url: form.dataset.siteUrl,
				amount_usd: amount,
				return_url: form.dataset.returnUrl,
				cancel_url: form.dataset.cancelUrl
			})
		}).then(function (res) {
			return res.json().then(function (body) { return { ok: res.ok, body: body }; });
		}).then(function (result) {
			if (!result.ok || !result.body.checkout_url) {
				throw new Error(result.body && result.body.error ? result.body.error.message : 'Could not create a checkout session.');
			}
			window.location.assign(result.body.checkout_url);
		}).catch(function (err) {
			submit.disabled = false;
			submit.textContent = 'Continue to Stripe';
			errorBox.textContent = err.message || 'Could not create a checkout session.';
		});
	});
})();
</script>
</body>
</html>`;
}

/**
 * Serve the public onboarding page. Registered at both `/connect` and
 * `/connect/` in index.ts: the zone route is `/connect/*`, while a link may
 * omit the trailing slash.
 *
 * @param c Request context.
 * @returns HTML response.
 */
export function serveConnectPage(c: Context<{ Bindings: Env }>) {
	const rawSite = c.req.query('site_url') ?? '';
	const rawReturn = c.req.query('return_url') ?? '';
	const site = parseHttpUrl(rawSite);
	const ret = parseHttpUrl(rawReturn);
	const nonce = crypto.randomUUID().replace(/-/g, '');
	const rawNonce = c.req.query('nvnonce') ?? '';
	const nonceParam = /^[A-Za-z0-9_-]{8,128}$/.test(rawNonce) ? rawNonce : '';

	let error = '';
	let siteUrl = '';
	let siteHost = '';
	let returnUrl = '';
	let cancelUrl = '';

	if (!site) {
		error = 'This link is missing a valid site_url. Open the Connect button from your WordPress admin.';
	} else if (!ret) {
		error = 'This link is missing a valid return_url. Open the Connect button from your WordPress admin.';
	} else if (site.origin !== ret.origin) {
		error = 'site_url and return_url must be on the same origin.';
	} else {
		siteUrl = site.origin;
		siteHost = site.host;
		const responseUrl = new URL(ret.toString());
		if (nonceParam) {
			responseUrl.searchParams.set('nvnonce', nonceParam);
		}
		returnUrl = withCheckoutSessionId(responseUrl.toString());
		const cancel = new URL(ret.toString());
		cancel.searchParams.set('nvcloud', 'cancel');
		cancelUrl = cancel.toString();
	}

	const html = renderConnectPage({
		siteUrl,
		siteHost,
		returnUrl,
		cancelUrl,
		minTopup: parseFloat(c.env.MIN_TOPUP_USD),
		feePercent: parseFloat(c.env.STRIPE_FEE_PERCENT),
		feeFixed: parseFloat(c.env.STRIPE_FEE_FIXED_USD),
		serviceFeePercent:
			serviceFeeMode(c.env) === 'purchase' ? serviceFeeRate(c.env) * 100 : 0,
		nonce,
		error,
	});

	return new Response(html, { headers: pageHeaders(nonce) });
}

connectApp.post('/start', async (c) => {
	let body: ConnectStartBody;
	try {
		body = (await c.req.json()) as ConnectStartBody;
	} catch {
		return errorResponse(400, 'invalid_body', 'JSON body required.');
	}

	const minTopup = parseFloat(c.env.MIN_TOPUP_USD);
	if (!Number.isFinite(body.amount_usd) || body.amount_usd < minTopup) {
		return errorResponse(
			400,
			'amount_below_minimum',
			`First top-up must be at least $${minTopup.toFixed(2)} USD.`
		);
	}
	if (!body.email || !body.email.includes('@')) {
		return errorResponse(400, 'invalid_email', 'A valid email is required.');
	}

	const site = parseHttpUrl(body.site_url);
	const returnUrl = parseHttpUrl(body.return_url);
	const cancelUrl = parseHttpUrl(body.cancel_url);
	if (!site) {
		return errorResponse(400, 'invalid_site_url', 'site_url must be an absolute http(s) URL.');
	}
	if (!returnUrl || !cancelUrl) {
		return errorResponse(
			400,
			'invalid_return_url',
			'return_url and cancel_url must be absolute http(s) URLs.'
		);
	}
	if (returnUrl.origin !== site.origin || cancelUrl.origin !== site.origin) {
		return errorResponse(
			400,
			'origin_mismatch',
			'return_url and cancel_url must share the site_url origin.'
		);
	}

	// Abuse guard: creating Stripe customers is the expensive public action.
	const ip = c.req.header('cf-connecting-ip') ?? 'unknown';
	const allowed = await consumeRateLimit(c.env, `connect:start:${ip}`, 5, 3600);
	if (!allowed) {
		return errorResponse(429, 'rate_limited', 'Too many connect attempts. Try again later.');
	}

	let siteUrl: string;
	try {
		siteUrl = normalizeSiteUrl(body.site_url);
	} catch {
		return errorResponse(400, 'invalid_site_url', 'site_url could not be parsed.');
	}

	// Find or create the Stripe customer + the wallet.
	const customer = await findOrCreateCustomer(c.env, { email: body.email, siteUrl });
	const existing = await c.env.NVOOS_DB.prepare(
		'SELECT id, stripe_customer_id, email, balance_micro_usd, created_at, updated_at ' +
			'FROM wallets WHERE stripe_customer_id = ?1 LIMIT 1'
	)
		.bind(customer.id)
		.first<Wallet>();

	let walletId: string;
	if (existing) {
		walletId = existing.id;
	} else {
		walletId = crypto.randomUUID();
		await c.env.NVOOS_DB.prepare(
			'INSERT INTO wallets (id, stripe_customer_id, email, balance_micro_usd, created_at, updated_at) ' +
				'VALUES (?1, ?2, ?3, 0, ?4, ?4)'
		)
			.bind(walletId, customer.id, body.email, Date.now())
			.run();
	}

	const totals = computeTopupTotals(c.env, body.amount_usd);
	const purchaseFeeRate =
		serviceFeeMode(c.env) === 'purchase' ? serviceFeeRate(c.env) : 0;

	const checkout = await createCheckoutSession(c.env, {
		walletId,
		stripeCustomerId: customer.id,
		creditAmountUsd: body.amount_usd,
		feeUsd: microToUsd(totals.service_fee_micro_usd + totals.processor_fee_micro_usd),
		serviceFeeUsd: microToUsd(totals.service_fee_micro_usd),
		serviceFeeRate: purchaseFeeRate,
		processorFeeUsd: microToUsd(totals.processor_fee_micro_usd),
		returnUrl: withCheckoutSessionId(body.return_url),
		cancelUrl: body.cancel_url,
		siteUrl,
	});

	await c.env.NVOOS_DB.prepare(
		`INSERT INTO topup_sessions (id, wallet_id, amount_micro_usd, service_fee_micro_usd, processor_fee_micro_usd, status, created_at, site_url)
		 VALUES (?1, ?2, ?3, ?4, ?5, 'pending', ?6, ?7)`
	)
		.bind(
			checkout.id,
			walletId,
			totals.credit_micro_usd,
			totals.service_fee_micro_usd,
			totals.processor_fee_micro_usd,
			Date.now(),
			siteUrl
		)
		.run();

	return Response.json({
		checkout_url: checkout.url,
		session_id: checkout.id,
		amount_usd: body.amount_usd,
		service_fee_usd: microToUsd(totals.service_fee_micro_usd),
		processor_fee_usd: microToUsd(totals.processor_fee_micro_usd),
		fee_usd: microToUsd(totals.service_fee_micro_usd + totals.processor_fee_micro_usd),
		total_usd: microToUsd(totals.total_micro_usd),
	});
});

connectApp.post('/finish', async (c) => {
	let body: ConnectFinishBody;
	try {
		body = (await c.req.json()) as ConnectFinishBody;
	} catch {
		return errorResponse(400, 'invalid_body', 'JSON body required.');
	}

	if (!body.stripe_session_id || !body.site_url) {
		return errorResponse(400, 'missing_fields', 'stripe_session_id and site_url required.');
	}

	let siteUrl: string;
	try {
		siteUrl = normalizeSiteUrl(body.site_url);
	} catch {
		return errorResponse(400, 'invalid_site_url', 'site_url could not be parsed.');
	}

	// The session must be marked completed by the webhook before we issue a token.
	const session = await c.env.NVOOS_DB.prepare(
		'SELECT id, wallet_id, status, site_url FROM topup_sessions WHERE id = ?1 LIMIT 1'
	)
		.bind(body.stripe_session_id)
		.first<{ id: string; wallet_id: string; status: string; site_url: string | null }>();

	if (!session) {
		return errorResponse(404, 'session_not_found', 'Stripe session not recognized.');
	}
	if (session.site_url && session.site_url !== siteUrl) {
		return errorResponse(
			403,
			'site_mismatch',
			'This session was created for a different site_url.'
		);
	}
	if (session.status !== 'completed') {
		return errorResponse(409, 'session_not_paid', 'Top-up has not yet been confirmed by Stripe.');
	}

	// Idempotency — one token per paid session. The plaintext cannot be
	// re-derived, so a replay is refused rather than returning the old token.
	const issued = await c.env.NVOOS_DB.prepare(
		'SELECT id FROM connect_tokens WHERE topup_session_id = ?1 LIMIT 1'
	)
		.bind(body.stripe_session_id)
		.first<{ id: string }>();
	if (issued) {
		return errorResponse(
			409,
			'token_already_issued',
			'A connect token has already been issued for this session.'
		);
	}

	const wallet = await c.env.NVOOS_DB.prepare(
		'SELECT id, stripe_customer_id, email, balance_micro_usd, created_at, updated_at ' +
			'FROM wallets WHERE id = ?1 LIMIT 1'
	)
		.bind(session.wallet_id)
		.first<Wallet>();

	if (!wallet) {
		return errorResponse(404, 'wallet_missing', 'Wallet for session was not found.');
	}

	// Issue the Connect Token (plaintext shown ONCE).
	const plaintext = generateConnectToken();
	const tokenHash = await sha256Hex(plaintext);
	const tokenId = crypto.randomUUID();

	await c.env.NVOOS_DB.prepare(
		`INSERT INTO connect_tokens (id, wallet_id, token_hash, site_url, label, created_at, topup_session_id)
		 VALUES (?1, ?2, ?3, ?4, ?5, ?6, ?7)`
	)
		.bind(
			tokenId,
			wallet.id,
			tokenHash,
			siteUrl,
			body.label ?? 'production',
			Date.now(),
			body.stripe_session_id
		)
		.run();

	return Response.json({
		connect_token: plaintext,
		balance_usd: microToUsd(wallet.balance_micro_usd),
		token_id: tokenId,
	});
});

export default connectApp;
