// SPDX-License-Identifier: MIT
/**
 * @fileoverview Cache keys for Astro's experimental incremental static builds
 * (Proposal 199).
 *
 * A key must cover every DATA input the page renders, not only its own entry.
 * The module graph covers code; it cannot see related entries, taxonomy labels
 * or facet counts. Include those explicitly.
 */
import { createHash } from 'node:crypto';

interface Digestable {
	digest?: unknown;
}

/** A short, stable hash of any number of parts. */
export function hashKey( ...parts: unknown[] ): string {
	const hash = createHash( 'sha1' );
	for ( const part of parts ) {
		hash.update( String( part ?? '' ) ).update( '\u0000' );
	}
	return hash.digest( 'base64url' ).slice( 0, 22 );
}

/** A content entry's digest plus any extra data it renders. */
export function entryKey( entry: Digestable | undefined, ...extra: unknown[] ): string {
	return hashKey( String( entry?.digest ?? '' ), ...extra );
}
