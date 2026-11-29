// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// forms-bridge.ts — the WordPress-owned delivery path (Proposal 138 bridge mode).
//
// The Forge's default: the source WordPress site owns the form record. The
// storefront's equivalent is the NV oOS Astro Bridge — POST the submission to
// its public /forms/submit route, where the bridge runs the origin/rate/spam
// gates, stores one private `nvoos_submission` entry (visible in
// Astro CMS → Form Submissions) and optionally emails the site.
//
// Nothing secret lives here: the bridge authenticates the ORIGIN, not the
// visitor, and the site's SMTP/provider credentials stay in WordPress. The
// module is pure (request builder + response mapping) so the route and the
// unit tests share one contract.
// ---------------------------------------------------------------------------

export interface FormsBridgeConfig {
	/** Absolute bridge form endpoint. */
	endpoint: string;
	/** Public site origin sent as provenance when no browser Origin exists. */
	origin?: string;
}

export interface FormsBridgePayload {
	/** Form identifier (`contact` for the storefront form). */
	form: string;
	/** Visible fields only — internal carriers are excluded. */
	fields: Record< string, string >;
	honeypot: string;
	timestamp: number;
	page: string;
	idempotencyKey: string;
	/** Visitor address, forwarded for the bridge's rate limiter only. */
	clientIp?: string;
	/** Visitor user agent, forwarded for the stored submission metadata. */
	userAgent?: string;
}

export interface FormsBridgeResult {
	ok: boolean;
	status: number;
	message: string;
	id?: number;
	errors?: unknown;
}

/**
 * Read the bridge config from the environment.
 *
 * `NVOOS_FORMS_BRIDGE_URL` is the bridge REST base (the `nvoos-commerce/v1`
 * contract URL). Undefined means direct delivery (the provider API path) —
 * the switch is presence-based so no second boolean can drift from it.
 */
export function readFormsBridgeConfig(
	env: Record< string, string | undefined >
): FormsBridgeConfig | undefined {
	const raw = ( env.NVOOS_FORMS_BRIDGE_URL ?? '' ).trim();
	if ( ! raw ) {
		return undefined;
	}

	const base = raw.replace( /\/+$/, '' );
	return {
		endpoint: base.endsWith( '/forms/submit' ) ? base : `${ base }/forms/submit`,
		origin: ( env.NVOOS_FORMS_BRIDGE_ORIGIN ?? '' ).trim() || undefined,
	};
}

/** Build the JSON body the bridge's public form route consumes. */
export function formsBridgeBody( payload: FormsBridgePayload ): Record< string, unknown > {
	return {
		form: payload.form,
		fields: payload.fields,
		honeypot: payload.honeypot,
		timestamp: payload.timestamp,
		page: payload.page,
		idempotency_key: payload.idempotencyKey,
	};
}

/**
 * POST one submission. Never throws — the route decides whether to fall back
 * to direct delivery.
 *
 * The bridge answers `{ ok, message, id? }` on success and a WP REST error
 * envelope (`{ code, message, data: { status } }`) on rejection; both map into
 * the same result shape.
 */
export async function submitToFormsBridge(
	config: FormsBridgeConfig,
	payload: FormsBridgePayload,
	fetchImpl: typeof fetch = fetch
): Promise< FormsBridgeResult > {
	const headers: Record< string, string > = {
		'content-type': 'application/json',
		accept: 'application/json',
	};
	if ( config.origin ) {
		headers[ 'x-nvoos-form-origin' ] = config.origin;
	}
	if ( payload.clientIp ) {
		headers[ 'x-nvoos-client-ip' ] = payload.clientIp;
	}
	if ( payload.userAgent ) {
		headers[ 'x-nvoos-user-agent' ] = payload.userAgent;
	}

	try {
		const response = await fetchImpl( config.endpoint, {
			method: 'POST',
			headers,
			body: JSON.stringify( formsBridgeBody( payload ) ),
		} );

		const body = ( await response.json().catch( () => ( {} ) ) ) as {
			ok?: unknown;
			message?: unknown;
			id?: unknown;
			errors?: unknown;
		};

		const ok = response.ok && body.ok === true;
		const message = typeof body.message === 'string' ? body.message : '';

		return {
			ok,
			status: response.status,
			message: message || ( ok ? 'Submission received.' : 'Delivery failed.' ),
			id: typeof body.id === 'number' ? body.id : undefined,
			errors: body.errors,
		};
	} catch ( error ) {
		return {
			ok: false,
			status: 0,
			message: error instanceof Error ? error.message : String( error ),
		};
	}
}
