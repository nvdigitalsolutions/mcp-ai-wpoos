// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * ContentArea — renders Markdown content with custom components.
 *
 * Uses react-markdown with:
 *   - remark-gfm (tables, strikethrough, task lists)
 *   - remark-directive (:::note/tip/warning/danger callouts)
 *   - remark-frontmatter (strip frontmatter from display)
 *   - rehype-slug (id attributes on headings)
 *   - rehype-autolink-headings (# anchor links)
 *
 * Custom renderers:
 *   - `code` → CodeBlock (language label + copy button)
 *   - container directives → Callout
 *
 * @since 1.0.0
 */

import ReactMarkdown from 'react-markdown';
import { useNavigate } from 'react-router-dom';
import remarkGfm from 'remark-gfm';
import remarkDirective from 'remark-directive';
import remarkFrontmatter from 'remark-frontmatter';
import rehypeSlug from 'rehype-slug';
import rehypeAutolinkHeadings from 'rehype-autolink-headings';
import rehypeHighlight from 'rehype-highlight';
import { visit } from 'unist-util-visit';
import CodeBlock from './CodeBlock';
import Callout from './Callout';
import Feedback, { hashCode, isFeedbackEnabled } from './Feedback';
import { useDocRouterMode } from '../navigation';
import type { Components } from 'react-markdown';
import type { Element } from 'hast';

interface ContentAreaProps {
	content: string;
	remoteUrl?: string;
	/**
	 * Set of every slug in the manifest. Used to rewrite internal `.md`
	 * links on local (non-remote) pages into `#/slug` hash routes so clicks
	 * stay inside the SPA instead of navigating the browser away.
	 */
	slugSet?: Set<string>;
	/**
	 * Repo-relative path of the current page (e.g. `docs/features/chat.md`),
	 * used as the base for resolving relative link targets.
	 */
	pagePath?: string;
	/**
	 * Optional page metadata block (description, verification badge, reading
	 * time). Rendered immediately after the leading H1 when present, or before
	 * the article when the content has no H1.
	 */
	meta?: React.ReactNode;
	/** Current page slug, used to attach section/code feedback widgets. */
	slug?: string;
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Parse the GitHub owner + repo (lowercased) from any github.com URL.
 * Returns null for non-GitHub URLs.
 */
function parseGitHubOwnerRepo( url: string ): { owner: string; repo: string } | null {
	const m = /^https?:\/\/github\.com\/([^/?#]+)\/([^/?#]+)/i.exec( url );
	return m ? { owner: m[ 1 ].toLowerCase(), repo: m[ 2 ].toLowerCase() } : null;
}

/**
 * Derive a docs-hub slug from a GitHub repo-relative file path.
 * Mirrors NV_oOS_Docs_Hub_Indexer::derive_slug() in PHP so that the
 * generated hash route matches the slug stored in the manifest.
 *
 * Examples:
 *   docs/getting-started.md  → getting-started
 *   README.md                → readme
 *   docs/features/chat.md   → features/chat
 */
function deriveSlugFromPath( filePath: string ): string {
	let s = filePath.replace( /^docs\//i, '' );   // strip leading docs/
	s = s.replace( /\.[a-z]+$/i, '' );             // strip file extension
	s = s.toLowerCase();
	s = s.replace( /[^a-z0-9/\-]/g, '-' );        // non-alnum/slash/hyphen → -
	s = s.replace( /-{2,}/g, '-' );                // collapse runs of hyphens
	s = s.replace( /^[/\-]+|[/\-]+$/g, '' );      // trim leading/trailing /- 
	return s;
}

/**
 * Resolve a link href for a page sourced from a remote GitHub repository.
 *
 * Resolution rules (applied in order):
 *  1. Pure `#section` anchors  → unchanged (in-page scroll via HashRouter).
 *  2. Relative links           → resolved to an absolute URL using the
 *                               GitHub blob URL of the current page as base.
 *  3. Same-repo GitHub blob/tree `.md` links (whether originally absolute or
 *     resolved from relative) → converted to a SPA hash route `#/{slug}`
 *     so the user stays inside the docs hub.
 *  4. All other absolute URLs  → returned as-is; `RemoteAnchor` will add
 *                               `target="_blank"` so they open in a new tab.
 */
function resolveRemoteHref( href: string, remoteUrl: string ): string {
	// Rule 1 — pure in-page anchor.
	if ( href.startsWith( '#' ) ) {
		return href;
	}

	// Rule 2 — resolve relative links against the GitHub blob base URL.
	let absoluteHref: string;
	if ( /^[a-z][a-z0-9+\-.]*:/i.test( href ) ) {
		absoluteHref = href;
	} else {
		try {
			absoluteHref = new URL( href, remoteUrl ).href;
		} catch {
			return href;
		}
	}

	// Rule 3 — same-repo GitHub blob/tree links to .md files → SPA hash route.
	const currentRepo = parseGitHubOwnerRepo( remoteUrl );
	if ( currentRepo ) {
		const targetRepo = parseGitHubOwnerRepo( absoluteHref );
		if (
			targetRepo &&
			targetRepo.owner === currentRepo.owner &&
			targetRepo.repo === currentRepo.repo
		) {
			// Extract path after /blob/{ref}/ or /tree/{ref}/
			const pathMatch = /^https?:\/\/github\.com\/[^/]+\/[^/]+\/(?:blob|tree)\/[^/]+\/([^?#]*)([#?].*)?$/i.exec( absoluteHref );
			if ( pathMatch ) {
				const filePath = decodeURIComponent( pathMatch[ 1 ] );
				const fragment = pathMatch[ 2 ] ?? '';
				if ( /\.md$/i.test( filePath ) ) {
					const slug = deriveSlugFromPath( filePath );
					if ( slug ) {
						// Preserve heading anchor (e.g. #installation) for in-page scroll.
						return '#/' + slug + ( fragment.startsWith( '#' ) ? fragment : '' );
					}
				}
			}
		}
	}

	// Rule 4 — return the absolute URL unchanged; caller adds target="_blank".
	return absoluteHref;
}

/**
 * Normalize a link path by resolving `.` and `..` segments.
 * Mirrors NV_oOS_Docs_Hub_Indexer::normalize_link_path() in PHP.
 */
function normalizeLinkPath( path: string ): string {
	const segments: string[] = [];
	for ( const seg of path.split( '/' ) ) {
		if ( seg === '' || seg === '.' ) {
			continue;
		}
		if ( seg === '..' ) {
			segments.pop();
			continue;
		}
		segments.push( seg );
	}
	return segments.join( '/' );
}

/**
 * Directory index page candidates, in priority order.
 *
 * Mirrors the SPA/README convention (MkDocs accepts README.md as an
 * index page; this repo has 120 README.md and 0 index.md): a directory
 * link such as `getting-started/` resolves to `<dir>/readme` when that
 * page is indexed, then `<dir>/index`, then `<dir>/<dirname>`.
 *
 * @param dirSlug The directory path as a slug (e.g. `getting-started/chat`).
 * @return string[] Candidate slugs in priority order.
 */
function directoryIndexSlugs( dirSlug: string ): string[] {
	const trimmed = dirSlug.replace( /\/+$/, '' );
	if ( ! trimmed ) {
		return [];
	}
	const lastSegment = trimmed.slice( trimmed.lastIndexOf( '/' ) + 1 );
	return [ trimmed + '/readme', trimmed + '/index', trimmed ];
}

/**
 * Resolve an internal `.md` link or a directory link on a LOCAL page to a
 * SPA hash route.
 *
 * The server resolves the same way (slug map first, then the filesystem),
 * so the slug computed here matches the manifest when the target page is
 * indexed. Directory links (no extension, optional trailing slash, e.g.
 * `features/chat/`) resolve to the directory's index page when one is
 * indexed. Links to files that are not indexed (e.g. `.context/*` for
 * guests) are left untouched so the browser falls back to its default
 * behaviour instead of silently dropping the click.
 */
function resolveLocalHref( href: string, pagePath: string, slugSet: Set<string> ): string {
	// Absolute URLs pass through untouched.
	if ( /^[a-z][a-z0-9+.-]*:/i.test( href ) ) {
		return href;
	}

	const fragMatch = /#(.*)$/.exec( href );
	const fragment = fragMatch ? '#' + fragMatch[ 1 ] : '';
	const hrefPath = href.replace( /#.*$/, '' );

	const sourceDir = pagePath.includes( '/' ) ? pagePath.replace( /\/[^/]*$/, '' ) : '';
	const target = sourceDir ? sourceDir + '/' + hrefPath : hrefPath;
	const normalized = normalizeLinkPath( target );

	if ( /\.md$/i.test( hrefPath ) ) {
		const slug = deriveSlugFromPath( normalized );
		if ( ! slug || ! slugSet.has( slug ) ) {
			return href;
		}
		// Preserve heading anchors (e.g. #/slug#installation) for in-page scroll.
		return '#/' + slug + fragment;
	}

	// Directory link: only resolve bare paths (no extension) to an index page.
	if ( /\.[a-z0-9]+$/i.test( hrefPath.replace( /\/$/, '' ) ) ) {
		return href;
	}
	const dirSlug = deriveSlugFromPath( normalized );
	for ( const candidate of directoryIndexSlugs( dirSlug ) ) {
		if ( slugSet.has( candidate ) ) {
			return '#/' + candidate + fragment;
		}
	}

	return href;
}

// ---------------------------------------------------------------------------
// Shared helpers
// ---------------------------------------------------------------------------

/**
 * Strip the docs route base URL from the injected config (right-trimmed).
 */
function routeBaseUrl(): string {
	const cfg = ( window.NVOOS_DOCS_HUB?.config ?? {} ) as { route_base_url?: string };
	return typeof cfg.route_base_url === 'string' ? cfg.route_base_url.replace( /\/+$/, '' ) : '';
}

/**
 * Strip trailing slashes from the asset base URL from the injected config.
 */
function assetBaseUrl(): string {
	const cfg = ( window.NVOOS_DOCS_HUB?.config ?? {} ) as { asset_base_url?: string };
	return typeof cfg.asset_base_url === 'string' ? cfg.asset_base_url.replace( /\/+$/, '' ) : '';
}

/**
 * Resolve a content-relative image/asset URL on a local page to the public
 * asset route (`{asset_base_url}/{relative_path}`).
 *
 * Absolute URLs, protocol-relative URLs, site-root paths and non-asset
 * extensions are returned unchanged. Mirrors the PHP renderer's
 * NV_oOS_Docs_Hub_Renderer::resolve_asset_url() so pre-rendered HTML and
 * the hydrated SPA point at the same URL.
 */
export function resolveLocalAssetSrc( src: string, pagePath: string, assetBase: string ): string {
	if ( ! src || ! assetBase ) {
		return src;
	}
	if ( src.startsWith( '#' ) || src.startsWith( '/' ) || /^\/\//.test( src ) || /^[a-z][a-z0-9+.-]*:/i.test( src ) ) {
		return src;
	}
	if ( ! /\.(png|jpe?g|webp|gif|avif)([?#].*)?$/i.test( src ) ) {
		return src;
	}
	const qIdx = src.search( /[?#]/ );
	const suffix = qIdx >= 0 ? src.slice( qIdx ) : '';
	const pathPart = qIdx >= 0 ? src.slice( 0, qIdx ) : src;
	const sourceDir = pagePath.includes( '/' ) ? pagePath.replace( /\/[^/]*$/, '' ) : '';
	const trimmed = pathPart.replace( /^\.\//, '' );
	const combined = sourceDir ? sourceDir + '/' + trimmed : trimmed;
	const normalized = normalizeLinkPath( combined );
	if ( ! normalized ) {
		return src;
	}
	const encoded = normalized
		.split( '/' )
		.map( ( segment ) => encodeURIComponent( segment ) )
		.join( '/' );
	return assetBase.replace( /\/+$/, '' ) + '/' + encoded + suffix;
}

/**
 * Convert an internal SPA hash route (`#/slug#anchor`) to a route-mode URL
 * (`{base}/slug#anchor`) when BrowserRouter is active.
 */
function spaHashToRouteHref( hashHref: string ): string {
	const base = routeBaseUrl();
	if ( ! base || ! hashHref.startsWith( '#/' ) ) {
		return hashHref;
	}
	const rest = hashHref.slice( 2 );
	const hashIdx = rest.indexOf( '#' );
	const slug = hashIdx >= 0 ? rest.slice( 0, hashIdx ) : rest;
	const fragment = hashIdx >= 0 ? rest.slice( hashIdx ) : '';
	return `${ base }/${ slug }${ fragment }`;
}

/**
 * Scroll to the element with the given id without changing window.location.hash.
 * Used for in-page section anchors so they don't corrupt the HashRouter state.
 */
function scrollToAnchor( e: React.MouseEvent<HTMLAnchorElement>, id: string ) {
	e.preventDefault();
	const target = document.getElementById( id );
	if ( target ) {
		target.scrollIntoView( { behavior: 'smooth', block: 'start' } );
	}
}

/**
 * Return true for pure in-page section anchors (`#something`) that must NOT
 * navigate the HashRouter.  SPA hash routes (`#/slug`) are excluded.
 */
function isInPageAnchor( href: string ): boolean {
	return href.startsWith( '#' ) && ! href.startsWith( '#/' );
}

// ---------------------------------------------------------------------------
// Custom component map
// ---------------------------------------------------------------------------

/**
 * Render a fenced code block (with optional code-feedback footer).
 *
 * rehype-highlight transforms code children to hljs span tokens before this
 * renderer is called, so `children` may be React nodes rather than a plain
 * string. We extract the raw text from the hast node's original value (set
 * before highlighting) for the copy button and feedback hash.
 *
 * @param props        react-markdown component props.
 * @param feedbackSlug When set, append a compact code-feedback widget.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
function renderCode( props: any, feedbackSlug?: string ) {
	const { node, inline, className, children, ...rest } = props;
	void rest;

	// react-markdown v10 no longer passes `inline` to the code component
	// (it is undefined) — every inline `code` span was being routed through
	// the block CodeBlock path and rendered as a full code block (regression
	// in 0.17.0: `:::note` callout bodies turned into dark code panels).
	// Detect inline the v10 way: no `language-*` class AND the raw text has
	// no trailing newline (a fenced block always ends with `\n`).
	const classNameStr = ( className ?? '' ) as string;
	const rawText = ( ( node?.children ?? [] ) as Array<{ value?: string }> )
		.map( ( child ) => child.value ?? '' )
		.join( '' );
	const isInlineCode =
		inline === true ||
		( inline === undefined &&
			! /language-/.test( classNameStr ) &&
			! rawText.endsWith( '\n' ) );

	if ( isInlineCode ) {
		return <code className={ className }>{ children }</code>;
	}

	const match = /language-(\w+)/.exec( classNameStr );
	const lang = match ? match[ 1 ] : undefined;

	// Extract raw text from hast node for the copy button.
	// rehype-highlight replaces text children with span elements but the
	// original text content is still accessible by walking hast children.
	function extractText( nodeArg: { type: string; value?: string; children?: unknown[] } ): string {
		if ( nodeArg.type === 'text' ) {
			return nodeArg.value ?? '';
		}
		if ( Array.isArray( nodeArg.children ) ) {
			return ( nodeArg.children as Array<{ type: string; value?: string; children?: unknown[] }> )
				.map( extractText )
				.join( '' );
		}
		return '';
	}
	const rawCode = node ? extractText( node as { type: string; value?: string; children?: unknown[] } ) : String( children );
	const code = rawCode.replace( /\n$/, '' );

	return (
		<>
			<CodeBlock language={ lang } rawCode={ code }>
				{ children }
			</CodeBlock>
			{ feedbackSlug ? (
				<Feedback compact kind="code" slug={ feedbackSlug } codeHash={ hashCode( code ) } />
			) : null }
		</>
	);
}

const components: Components = {
	// Fenced code blocks.
	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	code( props: any ) {
		return renderCode( props );
	},

	// Container directives become callouts.
	// remark-directive transforms :::note into a container directive; the
	// remarkDirectiveCallouts plugin adds hProperties { data-directive },
	// which react-markdown v10 surfaces as a `data-directive` prop on this
	// renderer (node.data.directiveName does NOT survive remark-rehype into
	// the component — a real regression in 0.17.0 that flattened every
	// callout to a plain div). Read the prop first, fall back to node.data
	// for older react-markdown shapes.
	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	div( props: any ) {
		const { node, className, children, ...rest } = props as {
			node?: Element;
			className?: string;
			children: React.ReactNode;
			[ key: string ]: unknown;
		};

		const nodeData = node?.data as
			| { directiveName?: string; hProperties?: { title?: string } }
			| undefined;
		const rawDirective = ( rest[ 'data-directive' ] as string | undefined ) ?? nodeData?.directiveName;

		if ( rawDirective ) {
			const titleNode = nodeData?.hProperties;
			return (
				<Callout variant={ rawDirective as 'note' | 'tip' | 'warning' | 'danger' } title={ titleNode?.title }>
					{ children }
				</Callout>
			);
		}

		return <div className={ className }>{ children }</div>;
	},

	// Anchors: intercept pure `#section` hrefs so they don't corrupt the
	// HashRouter by changing the hash to a path-less fragment.
	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	a( props: any ) {
		const { href, children, ...rest } = props;
		const hrefStr = href ? String( href ) : '';

		if ( hrefStr && isInPageAnchor( hrefStr ) ) {
			return (
				<a
					href={ hrefStr }
					{ ...rest }
					onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) =>
						scrollToAnchor( e, hrefStr.slice( 1 ) )
					}
				>
					{ children }
				</a>
			);
		}

		return <a href={ hrefStr || undefined } { ...rest }>{ children }</a>;
	},
};

// ---------------------------------------------------------------------------
// Remark plugin to expose directive node data through the MDAST tree
// ---------------------------------------------------------------------------

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function remarkDirectiveCallouts() {
	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	return ( tree: any ) => {
		visit( tree, [ 'containerDirective' ], ( node: { type: string; name: string; data?: object } ) => {
			if ( ! node.data ) {
				node.data = {};
		  }
			Object.assign( node.data, {
				hName: 'div',
				directiveName: node.name,
				hProperties: { 'data-directive': node.name },
			} );
		} );
	};
}

// ---------------------------------------------------------------------------
// Component
// ---------------------------------------------------------------------------

export default function ContentArea( { content, remoteUrl, slugSet, pagePath, meta, slug }: ContentAreaProps ) {
	const navigate = useNavigate();
	const routerMode = useDocRouterMode();
	const extraComponents: Components = {};

	// Insert the page metadata block right after the first H1 (so the
	// description reads as a subtitle under the title), or before the
	// article when the document has no H1.
	const bodyWithoutFrontmatter = content.replace( /^-{3}[ \t]*\r?\n[\s\S]*?\r?\n-{3}[ \t]*(?:\r?\n|$)/, '' );
	const contentHasH1 = /^#\s+/m.test( bodyWithoutFrontmatter );
	let metaInjected = false;
	if ( meta && contentHasH1 ) {
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		extraComponents.h1 = ( props: any ) => {
			const { node, children, ...rest } = props;
			void node;
			const showMeta = ! metaInjected;
			metaInjected = true;
			return (
				<>
					<h1 { ...rest }>{ children }</h1>
					{ showMeta ? meta : null }
				</>
			);
		};
	}

	// Section feedback: compact widget after each H2 when enabled.
	if ( slug && isFeedbackEnabled( 'section' ) ) {
		const feedbackSlug = slug;
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		extraComponents.h2 = ( props: any ) => {
			const { node, children, ...rest } = props;
			const id =
				typeof rest.id === 'string' && rest.id
					? rest.id
					: typeof node?.properties?.id === 'string'
						? node.properties.id
						: '';
			return (
				<>
					<h2 { ...rest } id={ id || undefined }>
						{ children }
					</h2>
					{ id ? (
						<Feedback compact kind="section" slug={ feedbackSlug } sectionAnchor={ id } />
					) : null }
				</>
			);
		};
	}

	// Code feedback: compact widget under each fenced code block when enabled.
	if ( slug && isFeedbackEnabled( 'code' ) ) {
		const feedbackSlug = slug;
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		extraComponents.code = ( props: any ) => renderCode( props, feedbackSlug );
	}

	if ( ! remoteUrl && slugSet && pagePath ) {
		// Local page: rewrite internal `.md` links to `#/slug` hash routes.
		const capturedSlugSet = slugSet;
		const capturedPagePath = pagePath;
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		extraComponents.a = function LocalAnchor( props: any ) {
			const { href, children, ...rest } = props;
			const hrefStr = href ? String( href ) : '';

			// Literal `#/slug` route links authored in the content (or emitted
			// by server-side adapters like the OKF knowledge source). Under
			// MemoryRouter the host owns window.location.hash, so intercept
			// and navigate the island router; HashRouter picks them up natively.
			if ( hrefStr.startsWith( '#/' ) ) {
				if ( routerMode === 'memory' ) {
					return (
						<a
							href={ hrefStr }
							{ ...rest }
							onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) => {
								e.preventDefault();
								navigate( hrefStr.slice( 1 ) );
							} }
						>
							{ children }
						</a>
					);
				}
				if ( routerMode === 'browser' ) {
					return (
						<a
							href={ spaHashToRouteHref( hrefStr ) }
							{ ...rest }
							onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) => {
								e.preventDefault();
								navigate( hrefStr.slice( 1 ) );
							} }
						>
							{ children }
						</a>
					);
				}
				return <a href={ hrefStr } { ...rest }>{ children }</a>;
			}

			if ( hrefStr && isInPageAnchor( hrefStr ) ) {
				return (
					<a
						href={ hrefStr }
						{ ...rest }
						onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) =>
							scrollToAnchor( e, hrefStr.slice( 1 ) )
						}
					>
						{ children }
					</a>
				);
			}

			if ( hrefStr ) {
				const resolved = resolveLocalHref( hrefStr, capturedPagePath, capturedSlugSet );
				if ( resolved !== hrefStr ) {
					// MemoryRouter islands: the host owns window.location.hash,
					// so route anchors must navigate the island's own router.
					if ( routerMode === 'memory' && resolved.startsWith( '#/' ) ) {
						return (
							<a
								href={ resolved }
								{ ...rest }
								onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) => {
									e.preventDefault();
									navigate( resolved.slice( 1 ) );
								} }
							>
								{ children }
							</a>
						);
					}
					// BrowserRouter route pages: rewrite hash routes to /{base}/slug
					// and perform client-side navigation.
					if ( routerMode === 'browser' && resolved.startsWith( '#/' ) ) {
						return (
							<a
								href={ spaHashToRouteHref( resolved ) }
								{ ...rest }
								onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) => {
									e.preventDefault();
									navigate( resolved.slice( 1 ) );
								} }
							>
								{ children }
							</a>
						);
					}
					return <a href={ resolved } { ...rest }>{ children }</a>;
				}
			}

			return <a href={ hrefStr || undefined } { ...rest }>{ children }</a>;
		};
	}

	// Images: rewrite content-relative image sources to the public asset route
	// for local pages (0.12.0) and lazy-load every image.
	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	extraComponents.img = function ContentImage( props: any ) {
		const { node, src, alt, ...rest } = props;
		void node;
		const srcStr = src ? String( src ) : '';
		const resolved = ! remoteUrl && pagePath ? resolveLocalAssetSrc( srcStr, pagePath, assetBaseUrl() ) : srcStr;
		return <img { ...rest } src={ resolved || undefined } alt={ alt ?? '' } loading="lazy" decoding="async" />;
	};

	if ( remoteUrl ) {
		const capturedUrl = remoteUrl;
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		extraComponents.a = function RemoteAnchor( props: any ) {
			const { href, children, ...rest } = props;
			const resolvedHref = href ? resolveRemoteHref( String( href ), capturedUrl ) : '';

			// Pure in-page section anchor → smooth-scroll, don't change the hash.
			if ( resolvedHref && isInPageAnchor( resolvedHref ) ) {
				return (
					<a
						href={ resolvedHref }
						{ ...rest }
						onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) =>
							scrollToAnchor( e, resolvedHref.slice( 1 ) )
						}
					>
						{ children }
					</a>
				);
			}

			// SPA hash route (e.g. #/slug from a same-repo .md link) → navigate
			// normally; BrowserRouter route pages rewrite to /{base}/slug.
			if ( resolvedHref && resolvedHref.startsWith( '#/' ) && routerMode === 'browser' ) {
				return (
					<a
						href={ spaHashToRouteHref( resolvedHref ) }
						{ ...rest }
						onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) => {
							e.preventDefault();
							navigate( resolvedHref.slice( 1 ) );
						} }
					>
						{ children }
					</a>
				);
			}

			// SPA hash route (e.g. #/slug from a same-repo .md link) → navigate
			// normally; HashRouter will pick it up. Under MemoryRouter the host
			// owns the hash, so intercept and navigate the island router.
			if ( resolvedHref && resolvedHref.startsWith( '#' ) ) {
				if ( routerMode === 'memory' && resolvedHref.startsWith( '#/' ) ) {
					return (
						<a
							href={ resolvedHref }
							{ ...rest }
							onClick={ ( e: React.MouseEvent<HTMLAnchorElement> ) => {
								e.preventDefault();
								navigate( resolvedHref.slice( 1 ) );
							} }
						>
							{ children }
						</a>
					);
				}
				return <a href={ resolvedHref } { ...rest }>{ children }</a>;
			}

			// External absolute URL → open in a new tab.
			return (
				<a href={ resolvedHref || undefined } { ...rest } target="_blank" rel="noopener noreferrer">
					{ children }
				</a>
			);
		};
	}

	return (
		<>
			{ meta && ! contentHasH1 ? meta : null }
			<article className="dh-content">
			<ReactMarkdown
				remarkPlugins={ [
					remarkGfm,
					remarkFrontmatter,
					remarkDirective,
					remarkDirectiveCallouts,
				] }
				rehypePlugins={ [
					rehypeSlug,
					[
						rehypeAutolinkHeadings,
						{
							behavior: 'prepend',
							properties: { className: 'dh-heading-anchor', ariaHidden: true, tabIndex: -1 },
							content: { type: 'text', value: '#' },
						},
					],
					[
						rehypeHighlight,
						{
							// Subset of languages — covers most documentation use-cases without
							// pulling in the full 190-language highlight.js build.  Additional
							// languages can be added here if needed.
							subset: false,
							detect: true,
							ignoreMissing: true,
						},
					],
				] }
				components={ { ...components, ...extraComponents } }
			>
				{ content }
			</ReactMarkdown>
			</article>
		</>
	);
}
