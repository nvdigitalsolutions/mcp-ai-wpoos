// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * App — root component.
 *
 * Fetches the manifest on mount, seeds the FlexSearch index, and renders
 * the three-column layout with HashRouter routes.
 *
 * Route structure:
 *   /#/           → first page in manifest (or empty state)
 *   /#/:slug*     → DocPage
 *
 * @since 1.0.0
 */

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { BrowserRouter, HashRouter, MemoryRouter, Routes, Route, Navigate } from 'react-router-dom';
import { fetchManifest } from './api/manifest-client';
import { indexManifest } from './search/flexsearch-adapter';
import type { Manifest } from './api/manifest-client';
import { DocRouterModeContext, type DocRouterMode } from './navigation';
import { __ } from './i18n';
import Sidebar from './components/Sidebar';
import SearchBox from './components/SearchBox';
import ConnectMenu from './components/ConnectMenu';
import DocPage from './routes/DocPage';
import SearchResults from './routes/SearchResults';
import AssistantButton from './components/AssistantButton';
import AssistantPanel from './components/AssistantPanel';
import { BrandFooter, BrandLink, getBrand } from './components/Brand';
import { AssistantContext, type AssistantPageContext } from './assistant-context';

// ---------------------------------------------------------------------------
// Theming helper
// ---------------------------------------------------------------------------

function getInitialTheme(): string {
	const config = window.NVOOS_DOCS_HUB?.config ?? {};
	if ( config.theme ) {
		return config.theme;
	}
	if ( typeof window !== 'undefined' && window.matchMedia( '(prefers-color-scheme: dark)' ).matches ) {
		return 'dark';
	}
	return 'light';
}

// ---------------------------------------------------------------------------
// Shell configuration helpers
// ---------------------------------------------------------------------------

const LAYOUT_MODES = [ 'locked', 'bounded', 'auto' ];
const THEME_SOURCES = [ 'auto', 'nds', 'plugin' ];

function resolveOption( value: unknown, allowed: string[], fallback: string ): string {
	return typeof value === 'string' && allowed.includes( value ) ? value : fallback;
}

function resolveLength( value: unknown ): string | undefined {
	return typeof value === 'string' && /^\d+(\.\d+)?(px|vh|dvh|svh|rem)$/.test( value )
		? value
		: undefined;
}

// ---------------------------------------------------------------------------
// Home redirect
// ---------------------------------------------------------------------------

function HomeRedirect( { manifest }: { manifest: Manifest } ) {
	const config = window.NVOOS_DOCS_HUB?.config ?? {};
	const home = config.home;

	// Use configured home page or first page in manifest.
	const firstSlug = home ?? manifest.tree[ 0 ]?.pages[ 0 ]?.slug ?? '';

	if ( firstSlug ) {
		return <Navigate to={ `/${ firstSlug }` } replace />;
	}

	return (
		<div className="dh-loading" style={ { flexDirection: 'column', gap: '1rem' } }>
			<p>{ __( 'No documentation pages found.' ) }</p>
			<p style={ { fontSize: 'var(--dh-font-size-sm)', color: 'var(--dh-text-muted)' } }>
				{ __( 'Add Markdown files to your' ) } <code>docs/</code> { __( 'directory and trigger a rebuild.' ) }
			</p>
		</div>
	);
}

// ---------------------------------------------------------------------------
// Main App
// ---------------------------------------------------------------------------

export default function App() {
	const [ manifest, setManifest ] = useState<Manifest | null>( null );
	const [ manifestError, setManifestError ] = useState<string | null>( null );
	const [ theme, setTheme ] = useState<string>( getInitialTheme );
	const [ mobileSidebarOpen, setMobileSidebarOpen ] = useState( false );
	const [ focusMode, setFocusMode ] = useState( false );
	const rootRef = useRef<HTMLDivElement>( null );

	// Host islands (the Pro SPA) inject `router: 'memory'` so the app never
	// writes window.location.hash — the host owns it. Route-mode pages inject
	// `router: 'browser'` so the SPA runs under BrowserRouter at /{base}/.
	const appConfig = window.NVOOS_DOCS_HUB?.config ?? {};
	const routerMode: DocRouterMode =
		appConfig.router === 'memory'
			? 'memory'
			: appConfig.router === 'browser'
				? 'browser'
				: 'hash';
	const routeBasePath = ( () => {
		let path = typeof appConfig.route_base_path === 'string' ? appConfig.route_base_path : '';
		if ( ! path && typeof appConfig.route_base_url === 'string' && appConfig.route_base_url ) {
			try {
				path = new URL( appConfig.route_base_url, window.location.origin ).pathname;
			} catch {
				path = '/';
			}
		}
		const trimmed = path.replace( /\/+$/, '' );
		if ( ! trimmed ) {
			return '/';
		}
		return trimmed.startsWith( '/' ) ? trimmed : '/' + trimmed;
	} )();
	const initialRoute =
		typeof appConfig.initial_route === 'string' && appConfig.initial_route ? appConfig.initial_route : '/';
	const layout = resolveOption( appConfig.layout, LAYOUT_MODES, 'locked' );
	const themeSource = resolveOption( appConfig.theme_source, THEME_SOURCES, 'auto' );
	const layoutHeight = resolveLength( appConfig.layout_height );
	const topOffset = resolveLength( appConfig.top_offset );
	const fullscreenEnabled = appConfig.fullscreen === 'true';
	const assistantEnabled = appConfig.assistant_enabled === true;

	// Set of every indexed slug — used by ContentArea to rewrite internal
	// `.md` links into `#/slug` hash routes.
	const slugSet = useMemo(
		() => new Set( ( manifest?.tree ?? [] ).flatMap( ( g ) => g.pages.map( ( p ) => p.slug ) ) ),
		[ manifest ]
	);

	// AI assistant drawer (0.11.0): state + page/selection context.
	const [ assistantOpen, setAssistantOpen ] = useState( false );
	const [ assistantContext, setAssistantContext ] = useState< AssistantPageContext >( {} );
	const lastFocusRef = useRef< HTMLElement | null >( null );
	const openAssistant = useCallback( ( context: AssistantPageContext = {} ) => {
		lastFocusRef.current =
			typeof document !== 'undefined' ? ( document.activeElement as HTMLElement | null ) : null;
		setAssistantContext( context );
		setAssistantOpen( true );
	}, [] );
	const closeAssistant = useCallback( () => {
		setAssistantOpen( false );
		const opener = lastFocusRef.current;
		if ( opener && typeof opener.focus === 'function' ) {
			opener.focus();
		}
	}, [] );
	const assistantApi = useMemo( () => ( { open: openAssistant } ), [ openAssistant ] );

	useEffect( () => {
		fetchManifest()
			.then( async ( m ) => {
				setManifest( m );
				// Flatten all entries and seed the search index.
				const allEntries = m.tree.flatMap( ( g ) => g.pages );
				await indexManifest( allEntries );
			} )
			.catch( ( err: unknown ) => {
				setManifestError( err instanceof Error ? err.message : String( err ) );
			} );
	}, [] );

	// Focus mode: Escape closes it and Tab cycles inside the dialog so focus
	// never escapes to the surrounding WordPress page.
	useEffect( () => {
		if ( ! focusMode ) {
			return;
		}
		function onKeyDown( e: KeyboardEvent ) {
			if ( e.key === 'Escape' ) {
				setFocusMode( false );
				return;
			}
			if ( e.key !== 'Tab' ) {
				return;
			}
			const root = rootRef.current;
			if ( ! root ) {
				return;
			}
			const focusable = Array.from(
				root.querySelectorAll<HTMLElement>(
					'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
				)
			);
			if ( ! focusable.length ) {
				return;
			}
			const first = focusable[ 0 ];
			const last = focusable[ focusable.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
		document.addEventListener( 'keydown', onKeyDown );
		return () => document.removeEventListener( 'keydown', onKeyDown );
	}, [ focusMode ] );

	function toggleTheme() {
		setTheme( ( t ) => ( t === 'dark' ? 'light' : 'dark' ) );
	}

	const closeMobileSidebar = () => setMobileSidebarOpen( false );

	const rootClassName = [
		'nvoos-docs-hub-root',
		mobileSidebarOpen ? 'dh-mobile-nav-open' : '',
		focusMode ? 'dh-focus-mode' : '',
	]
		.filter( Boolean )
		.join( ' ' );

	const styleVars: Record<string, string> = {};
	if ( layoutHeight ) {
		styleVars['--dh-bounded-height'] = layoutHeight;
	}
	if ( topOffset ) {
		styleVars['--dh-top-offset'] = topOffset;
	}
	// Brand accent override (0.17.0): only apply when it looks like a colour.
	const brand = getBrand();
	if ( typeof brand.accent === 'string' && /^(#[0-9a-fA-F]{3,8}|(rgba?|hsla?)\([^)]*\))$/.test( brand.accent.trim() ) ) {
		styleVars['--dh-accent-brand'] = brand.accent.trim();
	}

	const rootAttrs = {
		className: rootClassName,
		role: focusMode ? 'dialog' : 'application',
		'aria-modal': focusMode ? 'true' : undefined,
		'aria-label': __( 'Documentation browser' ),
		'data-theme': theme,
		'data-layout': layout,
		'data-theme-source': themeSource,
		style: Object.keys( styleVars ).length ? ( styleVars as React.CSSProperties ) : undefined,
	} as React.HTMLAttributes<HTMLDivElement>;

	if ( manifestError ) {
		return (
			<div { ...rootAttrs }>
				<div className="dh-error">
					<h2>{ __( 'Could not load documentation' ) }</h2>
					<p style={ { marginTop: '0.5rem', fontSize: 'var(--dh-font-size-sm)' } }>{ manifestError }</p>
				</div>
			</div>
		);
	}

	if ( ! manifest ) {
		return (
			<div { ...rootAttrs }>
				<div className="dh-loading">
					<span className="dh-spinner" role="status" aria-label={ __( 'Loading documentation' ) } />
					{ __( 'Loading documentation…' ) }
				</div>
			</div>
		);
	}

	const shell = (
		<>
			<a
				href="#nvoos-dh-main"
				className="dh-skip-link"
				onClick={ ( e ) => {
					// MemoryRouter islands must not touch the host's hash; browser
					// route pages scroll to the main region without a router push.
					if ( routerMode === 'memory' || routerMode === 'browser' ) {
						e.preventDefault();
						document.getElementById( 'nvoos-dh-main' )?.focus();
					}
				} }
			>
				{ __( 'Skip to main content' ) }
			</a>
			<div className="dh-layout">
				{ /* Header */ }
				<header className="dh-header-area">
					<button
						type="button"
						className="dh-mobile-menu-btn"
						aria-label={ __( 'Open navigation' ) }
						onClick={ () => setMobileSidebarOpen( true ) }
					>
						☰
					</button>
					<span className="dh-header-brand-wrap">
						<BrandLink href={ routerMode === 'browser' ? routeBasePath : '#/' } />
					</span>
					<div className="dh-header-search-wrap">
						<SearchBox />
					</div>
					{ fullscreenEnabled && (
						<button
							type="button"
							className="dh-header-focus-toggle"
							aria-label={ focusMode ? __( 'Exit focus mode' ) : __( 'Enter focus mode' ) }
							aria-pressed={ focusMode }
							onClick={ () => setFocusMode( ( v ) => ! v ) }
						>
							{ __( 'Focus mode' ) }
						</button>
					) }
					<button
						type="button"
						className="dh-header-theme-toggle"
						aria-label={ theme === 'dark' ? __( 'Switch to light theme' ) : __( 'Switch to dark theme' ) }
						onClick={ toggleTheme }
					>
						{ theme === 'dark' ? '☀️' : '🌙' }
					</button>
					{ assistantEnabled && <AssistantButton onClick={ () => openAssistant( {} ) } /> }
					<ConnectMenu />
				</header>

				{ /* Mobile sidebar overlay backdrop */ }
				{ mobileSidebarOpen && (
					<div
						className="dh-sidebar-overlay"
						role="button"
						tabIndex={ 0 }
						aria-label={ __( 'Close navigation' ) }
						onClick={ closeMobileSidebar }
						onKeyDown={ ( e ) => { if ( e.key === 'Enter' || e.key === ' ' ) closeMobileSidebar(); } }
					/>
				) }

				{ /* Sidebar */ }
				<aside className={ `dh-sidebar-area${ mobileSidebarOpen ? ' dh-sidebar-open' : '' }` }>
					<Sidebar manifest={ manifest } onNavClose={ closeMobileSidebar } />
				</aside>

				{ /* Main content (routes) — DocPage / NotFound own their own
				     `.dh-main-area` grid cell. The skip-link above targets
				     `#nvoos-dh-main`, which is set on the rendered route's
				     wrapper so screen-reader users land directly on the
				     content region rather than the sidebar. */ }
				<Routes>
					<Route path="/" element={ <HomeRedirect manifest={ manifest } /> } />
					<Route path="search" element={ <SearchResults manifest={ manifest } /> } />
					{ /* DocPage renders NotFound itself for unknown slugs; a
						 separate `*` fallback would be unreachable because `/*`
						 already matches everything. */ }
					<Route path="/*" element={ <DocPage slugSet={ slugSet } /> } />
				</Routes>
				</div>
				<BrandFooter />
		</>
	);

	return (
		<div { ...rootAttrs } ref={ rootRef }>
			<AssistantContext.Provider value={ assistantApi }>
				<DocRouterModeContext.Provider value={ routerMode }>
					{ routerMode === 'browser' ? (
						<BrowserRouter basename={ routeBasePath }>{ shell }</BrowserRouter>
					) : routerMode === 'memory' ? (
						<MemoryRouter initialEntries={ [ initialRoute ] }>{ shell }</MemoryRouter>
					) : (
						<HashRouter>{ shell }</HashRouter>
					) }
				</DocRouterModeContext.Provider>
				{ assistantEnabled && assistantOpen && (
					<>
						<button
							type="button"
							className="dh-assistant-backdrop"
							aria-label={ __( 'Close assistant' ) }
							onClick={ closeAssistant }
						/>
						<AssistantPanel
							open={ assistantOpen }
							onClose={ closeAssistant }
							pageSlug={ assistantContext.slug }
							pageTitle={ assistantContext.title }
							selection={ assistantContext.selection }
						/>
					</>
				) }
			</AssistantContext.Provider>
		</div>
	);
}
