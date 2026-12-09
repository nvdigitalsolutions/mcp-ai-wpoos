// SPDX-License-Identifier: MIT
/**
 * @fileoverview Typed access to the media manifest (generated) and the media
 * assignments (curated).
 *
 * Every forged site inherits the source's real photography. The manifest is
 * the inventory the `media-manifest` stage writes from the CMS; the
 * assignments file is the human decision about which image plays which role.
 * Keeping them apart means a re-sync never destroys curation, and curation
 * never depends on a file the CMS overwrites.
 *
 * Roles are plain strings with a light convention:
 *   hero:home, hero:shop, hero:contact
 *   collection:<slug>
 *   pdp:detail:<collection-slug>
 *   story:home, banner:shop, band:<name>
 *
 * An unassigned role resolves to `undefined` — every consumer must render
 * without it. That is what lets a new site ship before curation is finished.
 */

import inventory from '../content/media-manifest.json';
import assignments from '../content/media-assignments.json';

/** One row of the generated inventory. */
export interface MediaItem {
	id: number;
	url: string;
	path: string;
	width: number;
	height: number;
	mime: string;
	bytes: number;
	alt: string;
	title: string;
	parent: number;
	parentTitle: string;
	parentType: string;
	parentCategories: string[];
	orientation: 'landscape' | 'portrait' | 'square' | 'unknown';
	modified: string;
}

/** One curated decision: this image plays these roles, with this alt text. */
export interface MediaAssignment {
	id: number;
	roles: string[];
	alt?: string;
	focal?: string;
	credit?: string;
	note?: string;
}

/** An image plus the copy a page should use with it. */
export interface ResolvedMedia extends MediaItem {
	alt: string;
	focal?: string;
	credit?: string;
}

interface ManifestFile {
	version?: number;
	generatedAt?: string;
	source?: string;
	count?: number;
	truncated?: boolean;
	items?: MediaItem[];
}

interface AssignmentsFile {
	version?: number;
	heroMinWidth?: number;
	images?: MediaAssignment[];
}

const manifest = inventory as unknown as ManifestFile;
const curated = assignments as unknown as AssignmentsFile;

const items: MediaItem[] = Array.isArray(manifest.items) ? manifest.items : [];
const entries: MediaAssignment[] = Array.isArray(curated.images) ? curated.images : [];

const byId = new Map<number, MediaAssignment>(entries.map((entry) => [Number(entry.id), entry]));
const roleIndex = new Map<string, number>();
for (const entry of entries) {
	for (const role of entry.roles ?? []) {
		if (!roleIndex.has(role)) {
			roleIndex.set(role, Number(entry.id));
		}
	}
}

function resolve(item: MediaItem | undefined, entry: MediaAssignment | undefined): ResolvedMedia | undefined {
	if (!item) {
		return undefined;
	}
	const alt = String(entry?.alt ?? item.alt ?? '').trim();
	return {
		...item,
		alt,
		focal: entry?.focal,
		credit: entry?.credit,
	};
}

/**
 * The raw inventory row for an attachment id.
 *
 * @param id Attachment id.
 * @returns The row, or undefined when the manifest predates the upload.
 */
export function getMedia(id: number): MediaItem | undefined {
	return items.find((item) => Number(item.id) === Number(id));
}

/**
 * The image curated for a role, with its page copy.
 *
 * @param role Role key, e.g. `collection:art-deco`.
 * @returns The resolved image, or undefined when the role is unassigned.
 */
export function imageFor(role: string): ResolvedMedia | undefined {
	const id = roleIndex.get(role);
	if (id === undefined) {
		return undefined;
	}
	return resolve(getMedia(id), byId.get(id));
}

/**
 * Every image curated for a role, in assignment order. A role may carry a
 * small set (a PDP detail strip, a gallery of lifestyle shots).
 *
 * @param role Role key.
 * @returns Resolved images (possibly empty).
 */
export function imagesFor(role: string): ResolvedMedia[] {
	const match = new RegExp(`^${role.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(?::\\d+)?$`);
	const seen = new Set<number>();
	const output: ResolvedMedia[] = [];
	for (const entry of entries) {
		for (const candidate of entry.roles ?? []) {
			if (!match.test(candidate)) {
				continue;
			}
			const id = Number(entry.id);
			if (seen.has(id)) {
				continue;
			}
			const image = resolve(getMedia(id), entry);
			if (image) {
				seen.add(id);
				output.push(image);
			}
		}
	}
	return output;
}

/**
 * Lifestyle photography attached to one product.
 *
 * A WooCommerce product's gallery usually carries two kinds of image: square
 * studio mockups (front/back/left/right) and the 1920px editorial shots the
 * source attached as "lifestyle". Width + a non-square aspect ratio separates
 * them without a filename convention, so a PDP can show the product being worn
 * with zero manual curation.
 *
 * @param productId Woo product id (the attachment's post_parent).
 * @returns Resolved lifestyle images (possibly empty).
 */
export function productMedia(productId: number): ResolvedMedia[] {
	return items
		.filter(
			(item) =>
				Number(item.parent) === Number(productId) &&
				Number(item.width) >= 1200 &&
				Number(item.width) !== Number(item.height)
		)
		.map((item) => resolve(item, byId.get(Number(item.id))))
		.filter((item): item is ResolvedMedia => Boolean(item));
}

/**
 * Whether a role has an image — lets a page skip a whole section cleanly.
 *
 * @param role Role key.
 * @returns True when curated.
 */
export function hasRole(role: string): boolean {
	return roleIndex.has(role);
}

/**
 * Manifest health, for a build log or an admin surface.
 *
 * @returns Counts the verify step prints too.
 */
export function manifestStats(): { total: number; assigned: number; roles: number; generatedAt: string } {
	return {
		total: items.length,
		assigned: entries.length,
		roles: roleIndex.size,
		generatedAt: String(manifest.generatedAt ?? ''),
	};
}
