// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * Zod schemas for the credentials wizard.
 *
 * Centralizing the validation rules here keeps the React form components
 * thin and ensures the same rules ship in the JSDoc tooltip text shown
 * to the operator.
 *
 * Every credential is *optional* at the API boundary: an empty field means
 * "leave the stored value untouched". Validation therefore runs per field,
 * on the fields the operator actually filled in, rather than on the
 * provider pair — otherwise rotating only the Stripe webhook secret would
 * demand retyping the secret key.
 *
 * @package NV_oOS_SaaS_Controller
 */

import { z } from 'zod';

export type CredentialKey =
	| 'cloudflare_account_id'
	| 'cloudflare_api_token'
	| 'stripe_secret_key'
	| 'stripe_webhook_secret'
	| 'openrouter_api_key'
	| 'openrouter_provisioning_key'
	| 'saas_api_key';

export type CredentialValues = Partial< Record< CredentialKey, string > >;

/**
 * Per-field schemas.
 *
 * Mirrors the server-side rules in
 * `NVOOS_SaaS_Controller_Connection_Tester` so the wizard fails fast with
 * the same wording the preflight would return.
 */
export const credentialSchemas: Record< CredentialKey, z.ZodTypeAny > = {
	// Cloudflare account IDs are typically 32 hex chars; accept 16–64
	// defensively for legacy/test accounts.
	cloudflare_account_id: z
		.string()
		.trim()
		.regex(
			/^[a-f0-9]{16,64}$/i,
			'Cloudflare account ID must be 16–64 hex characters.'
		),
	// Both user-owned tokens and account-owned tokens (`cfat_…`) are
	// accepted; the preflight picks the matching verify endpoint.
	cloudflare_api_token: z
		.string()
		.trim()
		.min( 20, 'Cloudflare API token looks too short.' ),
	// Secret keys start `sk_`, restricted keys start `rk_` (both have
	// live/test variants).
	stripe_secret_key: z
		.string()
		.trim()
		.regex(
			/^(sk|rk)_(live|test)_[A-Za-z0-9]+$/,
			'Stripe key must start with sk_ or rk_ (live or test).'
		),
	stripe_webhook_secret: z
		.string()
		.trim()
		.regex(
			/^whsec_[A-Za-z0-9]+$/,
			'Stripe webhook secret must start with whsec_.'
		),
	// OpenRouter does not publish a format spec; only assert a sensible
	// minimum length.
	openrouter_api_key: z
		.string()
		.trim()
		.min( 20, 'OpenRouter API key looks too short.' ),
	// Optional management/provisioning key. Distinct from the runtime key:
	// only this one may call /api/v1/keys.
	openrouter_provisioning_key: z
		.string()
		.trim()
		.min( 20, 'OpenRouter provisioning key looks too short.' ),
	// Optional shared secret for the Worker's tenant/heartbeat surface.
	saas_api_key: z
		.string()
		.trim()
		.min( 16, 'SaaS API key must be at least 16 characters.' ),
};

/**
 * Validate only the fields the operator actually supplied.
 *
 * @param values Non-empty credential values from the form.
 * @return Map of credential key → first error message.
 */
export function validateCredentials(
	values: CredentialValues
): Record< string, string > {
	const errors: Record< string, string > = {};

	( Object.keys( values ) as CredentialKey[] ).forEach( ( key ) => {
		const value = values[ key ];
		if ( ! value ) {
			return;
		}
		const schema = credentialSchemas[ key ];
		if ( ! schema ) {
			return;
		}
		const result = schema.safeParse( value );
		if ( ! result.success && result.error.errors.length ) {
			errors[ key ] = result.error.errors[ 0 ].message;
		}
	} );

	return errors;
}

export interface PreflightResult {
	ok: boolean;
	latency_ms: number;
	status: number;
	message: string;
}

export interface PreflightResponse {
	ok: boolean;
	results: {
		cloudflare: PreflightResult;
		stripe: PreflightResult;
		openrouter: PreflightResult;
	};
}

export interface MaskedCredential {
	configured: boolean;
	masked: string;
}

export interface MaskedCredentialsResponse {
	credentials: Record< CredentialKey, MaskedCredential >;
}
