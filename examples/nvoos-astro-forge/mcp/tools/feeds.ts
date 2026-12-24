// SPDX-License-Identifier: MIT
/**
 * @fileoverview The feed tool slice (Proposal 223): inspect and verify a
 * profile's declared live feeds.
 *
 * Read-only: `feed_get` fetches one feed's upstream through the same
 * allowlisted URL the generated route would use and returns the PROJECTED
 * envelope (never the raw body). The tool consults the profile's feeds only —
 * it never accepts an arbitrary URL — so the open-world fetch surface stays
 * closed.
 *
 * Exports `FEED_TOOLS`.
 */

import { z } from 'zod';

import { normalizeForgeFeeds, feedRoutePath } from '../../lib/feeds.ts';
import { SitesStore } from '../../lib/sites.ts';
import type { SiteProfile } from '../../lib/types.ts';
import type { ToolDef } from '../tool-def.ts';
import { errorResult, READ_ONLY_TOOL, text } from '../util.ts';

/** Resolve a site's profile (the feeds block lives on it). */
async function resolveProfile( env: { homeDir: string }, name: string ): Promise< SiteProfile > {
	const { profile } = await new SitesStore( env.homeDir ).resolve( name );
	return profile;
}

export const FEED_TOOLS: ToolDef[] = [
	{
		name: 'feed_list',
		title: 'List a site profile\'s live feeds',
		description:
			'List the live third-party feeds declared on a site profile (the managed-tier `/api/feed/<name>` routes). Read-only: no network call. A profile with no `feeds` block returns an empty list.',
		schema: z.object( { site: z.string().min( 1 ) } ),
		annotations: READ_ONLY_TOOL,
		write: false,
		handler: async ( args, env ) => {
			const { site } = args as { site: string };
			try {
				const profile = await resolveProfile( env, site );
				const feeds = normalizeForgeFeeds( profile, profile.deploy?.runtime === 'managed' );
				return text(
					`${ site }: ${ feeds.length } feed(s)${ feeds.length ? '' : ' (none declared)' }.`,
					{
						feeds: feeds.map( ( feed ) => ( {
							name: feed.name,
							route: feedRoutePath( feed.name ),
							url: feed.url,
							ttl: feed.ttl,
							maxItems: feed.maxItems,
							shape: feed.shape,
						} ) ),
					}
				);
			} catch ( error ) {
				return errorResult( `feed_list failed: ${ ( error as Error ).message }` );
			}
		},
	},
	{
		name: 'feed_get',
		title: 'Read one live feed (projected envelope)',
		description:
			'Fetch a declared live feed from its allowlisted upstream URL and return the projected envelope (the same field allowlist, topic filter and maxItems the generated route enforces). Read-only. The upstream URL comes from the profile — the tool never accepts an arbitrary URL — and the response is a projection, never the raw upstream body.',
		schema: z.object( {
			site: z.string().min( 1 ),
			feed: z.string().min( 1 ),
			maxItems: z.number().int().min( 1 ).max( 500 ).optional(),
		} ),
		annotations: READ_ONLY_TOOL,
		write: false,
		handler: async ( args, env ) => {
			const { site, feed: feedName, maxItems } = args as { site: string; feed: string; maxItems?: number };
			try {
				const profile = await resolveProfile( env, site );
				const feeds = normalizeForgeFeeds( profile, profile.deploy?.runtime === 'managed' );
				const feed = feeds.find( ( candidate ) => candidate.name === feedName );
				if ( ! feed ) {
					return errorResult( `feed "${ feedName }" is not declared on site "${ site }".` );
				}
				const response = await fetch( feed.url, {
					method: 'GET',
					headers: { accept: 'application/json' },
					signal: AbortSignal.timeout( 10000 ),
				} );
				if ( ! response.ok ) {
					return errorResult( `feed upstream answered ${ response.status }.` );
				}
				const payload = ( await response.json() ) as unknown;
				const raw = Array.isArray( payload )
					? payload
					: ( payload as { items?: unknown } )?.items ?? [];
				let items = raw as Record< string, unknown >[];
				if ( feed.topics && feed.topics.length > 0 ) {
					items = items.filter( ( item ) => typeof item?.category === 'string' && feed.topics!.includes( item.category as string ) );
				}
				if ( feed.fields ) {
					items = items.map( ( item ) => {
						const out: Record< string, unknown > = {};
						for ( const field of feed.fields! ) {
							if ( field in item ) {
								out[ field ] = item[ field ];
							}
						}
						return out;
					} );
				}
				const cap = maxItems ?? feed.maxItems;
				items = items.slice( 0, cap );
				return text( `feed "${ feedName }": ${ items.length } item(s).`, {
					feed: feedName,
					url: feed.url,
					ttl: feed.ttl,
					total: items.length,
					items,
				} );
			} catch ( error ) {
				return errorResult( `feed_get failed: ${ ( error as Error ).message }` );
			}
		},
	},
];
