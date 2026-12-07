// SPDX-License-Identifier: MIT
/**
 * @fileoverview Server-side shop globals for the cart/checkout surfaces.
 *
 * The browser never calls the CMS: the checkout page reads the bridge's
 * public shop doc server-to-server, then hands the embeddable payment facts
 * (Stripe publishable key, gateway list, guest switch) to the React island.
 */
import manifest from '../../../nvoos.json';
import type { PaymentMethod, ShopDoc } from './types.ts';

const DEFAULT_SHOP: ShopDoc = {
	checkoutUrl: '',
	cartUrl: '',
	returnUrl: '',
	currency: 'USD',
	currencySymbol: '$',
	updatedAt: '',
	productsSource: 'native',
	paymentMethods: [],
	stripePublishableKey: '',
	guestCheckout: false,
};

/** Read and normalise the bridge's `/nvoos-commerce/v1/globals/shop`. */
export async function getShopDoc(): Promise<ShopDoc | null> {
	const base = (process.env.WP_SITE_URL ?? manifest.url ?? '').replace(/\/+$/, '');
	if (!base) return null;
	try {
		const response = await fetch(`${base}/wp-json/nvoos-commerce/v1/globals/shop`, {
			headers: { accept: 'application/json' },
		});
		if (!response.ok) return null;
		const raw = (await response.json()) as Partial<ShopDoc> | null;
		if (!raw || typeof raw !== 'object') return null;
		const methods: PaymentMethod[] = Array.isArray(raw.paymentMethods)
			? raw.paymentMethods.filter(
					(method): method is PaymentMethod =>
						Boolean(method) &&
						typeof method === 'object' &&
						typeof method.id === 'string' &&
						typeof method.title === 'string'
			  )
			: [];
		return {
			...DEFAULT_SHOP,
			checkoutUrl: typeof raw.checkoutUrl === 'string' ? raw.checkoutUrl : '',
			cartUrl: typeof raw.cartUrl === 'string' ? raw.cartUrl : '',
			returnUrl: typeof raw.returnUrl === 'string' ? raw.returnUrl : '',
			currency: typeof raw.currency === 'string' ? raw.currency : 'USD',
			currencySymbol: typeof raw.currencySymbol === 'string' ? raw.currencySymbol : '$',
			updatedAt: typeof raw.updatedAt === 'string' ? raw.updatedAt : '',
			productsSource:
				raw.productsSource === 'woo' || raw.productsSource === 'both' ? raw.productsSource : 'native',
			paymentMethods: methods,
			stripePublishableKey:
				typeof raw.stripePublishableKey === 'string' ? raw.stripePublishableKey : '',
			guestCheckout: raw.guestCheckout === true,
		};
	} catch {
		return null;
	}
}
