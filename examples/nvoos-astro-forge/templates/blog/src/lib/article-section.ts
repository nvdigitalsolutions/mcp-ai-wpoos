// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Article → section resolution (Proposal 229 §8.27).
//
// The design's article header shows a section name (`Wellness / NUGL original`
// and a `Wellness` breadcrumb). The source posts carry free-form WordPress
// category slugs (`medical`, `cannabis-industry`, `policy-legalization`, …)
// while the manifest declares the sections the site publishes (`wellness`,
// `business`, …). The section assignment is server-side in the design and not
// in the SPA bundle, so the profile declares the mapping: each section lists
// its primary `category` plus optional `categories` aliases. A post resolves to
// the section that matches its first listed category term (the post's own
// category order is its editorial priority), then its remaining terms.
//
// Pure and dependency-free so the component and the unit tests share ONE
// definition.
// ---------------------------------------------------------------------------

/** One declared section landing as the manifest carries it. */
export interface ArticleSectionEntry {
	slug: string;
	category: string;
	/** Post-category slugs that also belong to this section (aliases). */
	categories?: string[];
	title?: string;
}

/** The resolved section for a post: its display name, landing href and slug. */
export interface ResolvedArticleSection {
	title: string;
	href: string;
	/** The matched section slug, or null when no section matched. */
	slug: string | null;
	/** The matched section entry, or undefined when nothing matched. */
	match: ArticleSectionEntry | undefined;
}

/** Whether a declared section claims `categorySlug` (primary or alias). */
export function sectionClaimsCategory( section: ArticleSectionEntry, categorySlug: string ): boolean {
	const slug = String( categorySlug ?? '' ).trim().toLowerCase();
	if ( ! slug ) {
		return false;
	}
	if ( String( section.category ?? '' ).trim().toLowerCase() === slug ) {
		return true;
	}
	return Array.isArray( section.categories ) && section.categories.some( ( alias ) => String( alias ).trim().toLowerCase() === slug );
}

/**
 * Turn a category slug into a display name without leaking hyphens/underscores:
 * `cannabis-industry` → "Cannabis Industry", `pmg_digital` → "PMG Digital".
 */
export function titleCaseSlug( value: string ): string {
	const parts = String( value ?? '' ).trim().split( /[-_\s]+/ ).filter( Boolean );
	if ( parts.length === 0 ) {
		return '';
	}
	return parts.map( ( word ) => word.charAt( 0 ).toUpperCase() + word.slice( 1 ) ).join( ' ' );
}

/**
 * Resolve the section a post belongs to given its category slugs and the
 * manifest's declared sections. Returns the first section (in post-term order)
 * that claims one of the post's categories; when nothing matches, the title
 * falls back to the post's first category (title-cased) and the href to the
 * archive index.
 */
export function resolveArticleSection(
	categories: string[],
	sections: ArticleSectionEntry[],
	fallbackHref = '/latest/'
): ResolvedArticleSection {
	const terms = ( Array.isArray( categories ) ? categories : [] ).map( ( c ) => String( c ?? '' ).trim().toLowerCase() ).filter( Boolean );
	const list = Array.isArray( sections ) ? sections : [];
	for ( const term of terms ) {
		const match = list.find( ( section ) => sectionClaimsCategory( section, term ) );
		if ( match ) {
			return {
				title: match.title ? String( match.title ) : titleCaseSlug( match.slug ),
				href: `/section/${ match.slug }/`,
				slug: String( match.slug ),
				match,
			};
		}
	}
	return {
		title: terms[ 0 ] ? titleCaseSlug( terms[ 0 ] ) : 'Story',
		href: fallbackHref,
		slug: null,
		match: undefined,
	};
}

/**
 * The "Filed under" category links: a category that maps to a declared section
 * (primary or alias) links to that section landing; any other to the
 * `/category/<slug>/` archive.
 */
export function articleCategoryLinks(
	categories: string[],
	sections: ArticleSectionEntry[]
): Array<{ name: string; href: string }> {
	const list = Array.isArray( sections ) ? sections : [];
	return ( Array.isArray( categories ) ? categories : [] ).map( ( raw ) => {
		const slug = String( raw ?? '' ).trim();
		const sec = list.find( ( section ) => sectionClaimsCategory( section, slug ) );
		return {
			name: titleCaseSlug( slug ),
			href: sec ? `/section/${ sec.slug }/` : `/category/${ slug }/`,
		};
	} );
}
