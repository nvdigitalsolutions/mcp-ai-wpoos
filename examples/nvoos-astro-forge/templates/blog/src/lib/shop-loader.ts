// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview The shop page's data helpers (Proposal 229 §8.29).
//
// Astro hoists `getStaticPaths` out of the component scope, so a route that
// paginates must read its data from an imported module (the same rule the
// `/latest` and `/section` routes follow). These helpers are dependency-free
// except for `astro:content`; they only read the manifest + the products
// collection.
// ---------------------------------------------------------------------------

import { getCollection } from 'astro:content';

export interface ShopProduct {
	title?: string;
	slug?: string;
	price?: string;
	regularPrice?: string;
	salePrice?: string;
	images?: string[];
	productType?: string;
	categories?: string[];
	shopUrl?: string;
	vendor?: string;
	isNew?: boolean;
	collection?: string;
	/** Proposal 229 §8.44 — the quick-view popup's data (a products-api rail row). */
	compareAtPrice?: string;
	front?: string;
	back?: string;
	colors?: Array<{ name: string; front?: string; back?: string }>;
	sizes?: string[];
	variants?: Array<{ id: number; color?: string | null; size?: string | null; available?: boolean; price?: number | null; compare_at_price?: number | null }>;
	blurb?: string;
}

export interface GridProduct {
	title: string;
	slug?: string;
	price?: string;
	image?: string;
	shopUrl?: string;
	type?: string;
	tags?: string[];
	vendor?: string;
	isNew?: boolean;
	collection?: string;
}

type ManifestShape = {
	home?: { layout?: string };
	collections?: Array<{ slug?: string; restBase?: string; source?: string }>;
};

/** Whether the profile opts into the designed shop grid (`nugl-wire`). */
export function isDesignedShop( manifest: unknown ): boolean {
	return ( manifest as ManifestShape )?.home?.layout === 'nugl-wire';
}

/** The declared products collection, if the profile has one. */
export function shopCollection( manifest: unknown ): { slug?: string; restBase?: string; source?: string } | undefined {
	return ( ( manifest as ManifestShape )?.collections ?? [] ).find( ( collection ) => collection.slug === 'products' );
}

/** Whether the profile declares a products collection. */
export function hasShopProducts( manifest: unknown ): boolean {
	return Boolean( shopCollection( manifest ) );
}

/** Load the products collection as the grid's normalised rows (empty when absent). */
export async function loadShopProducts( manifest: unknown ): Promise<GridProduct[]> {
	if ( ! hasShopProducts( manifest ) ) {
		return [];
	}
	try {
		const entries = ( await getCollection( 'products' as never ) ) as unknown as Array<{ data?: ShopProduct }>;
		return entries
			.map( ( entry ) => entry.data )
			.filter( ( data ): data is ShopProduct => Boolean( data?.title ) )
			.map( ( p ) => ( {
				title: p.title as string,
				slug: p.slug,
				price: p.price,
				image: p.images?.[ 0 ],
				shopUrl: p.shopUrl,
				type: p.productType,
				tags: p.categories,
				vendor: p.vendor,
				collection: p.collection,
				isNew: p.isNew === true,
			} ) );
	} catch {
		return [];
	}
}
