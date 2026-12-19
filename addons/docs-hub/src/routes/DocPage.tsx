// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * DocPage — fetches a documentation page by slug and renders it.
 *
 * Composed of: Breadcrumbs + ContentArea + RightTOC + PrevNext.
 *
 * @since 1.0.0
 */

import { useEffect, useState } from 'react';
import { useLocation, useParams } from 'react-router-dom';
import { fetchPage, isAnalyticsEnabled, postEvents } from '../api/manifest-client';
import { __, format } from '../i18n';
import type { DocPage as DocPageData } from '../api/manifest-client';
import ContentArea from '../components/ContentArea';
import RightTOC from '../components/RightTOC';
import Breadcrumbs from '../components/Breadcrumbs';
import PrevNext from '../components/PrevNext';
import PageFooter from '../components/PageFooter';
import PageMeta from '../components/PageMeta';
import Feedback from '../components/Feedback';
import { isAssistantEnabled, useAssistant } from '../assistant-context';
import NotFound from './NotFound';

interface DocPageProps {
	/** Set of every slug in the manifest, used for internal link resolution. */
	slugSet?: Set<string>;
}

export default function DocPage( { slugSet }: DocPageProps ) {
	const params = useParams<{ '*': string }>();
	const location = useLocation();
	const slug = params[ '*' ] ?? '';

	const [ page, setPage ] = useState< DocPageData | null >( null );
	const [ loading, setLoading ] = useState( true );
	const [ notFound, setNotFound ] = useState( false );
	const [ pageError, setPageError ] = useState< string | null >( null );
	const assistant = useAssistant();
	const assistantEnabled = isAssistantEnabled();

	useEffect( () => {
		if ( ! slug ) {
			setLoading( false );
			setNotFound( true );
			return;
		}

		setLoading( true );
		setNotFound( false );
		setPage( null );
		setPageError( null );

		fetchPage( slug )
			.then( ( data ) => {
				setPage( data );
				setLoading( false );

				// Best-effort, privacy-first page-view counter (no identifiers).
				if ( isAnalyticsEnabled() && data.slug ) {
					postEvents( [ { type: 'page_view', slug: data.slug } ] ).catch( () => {} );
				}

				// Update document title.
				if ( data.title ) {
					document.title = format( __( '%s — Docs' ), data.title );
				}
			} )
			.catch( ( err: unknown ) => {
				const msg = err instanceof Error ? err.message : String( err );
				const is404 = msg.startsWith( 'HTTP 404' );
				setNotFound( is404 );
				if ( ! is404 ) {
					setPageError( msg );
				}
				setLoading( false );
			} );
	}, [ slug ] );

	// Scroll to top on slug change.
	useEffect( () => {
		const main = document.querySelector( '.dh-main-area' );
		if ( main ) {
			main.scrollTo( { top: 0, behavior: 'instant' } );
		}
	}, [ slug ] );

	// Scroll to a heading anchor carried across a page navigation
	// (links like `#/slug#anchor`). The router consumes the first fragment
	// as the route, so the browser never scrolls to the second one on its
	// own — do it manually once the content has rendered.
	useEffect( () => {
		if ( loading || ! page ) {
			return;
		}
		// Read the fragment from the router location instead of
		// window.location.hash: MemoryRouter islands (the Pro SPA embed) never
		// write the host's hash, so the fragment only exists on the in-memory
		// location. HashRouter mounts behave identically (the router strips
		// the route part off the window hash into location.hash).
		const frag = /#([^#]+)$/.exec( location.hash );
		if ( ! frag ) {
			return;
		}
		// Skip when the trailing fragment is just the route itself (#/slug).
		if ( frag[ 1 ] === slug ) {
			return;
		}
		const target = document.getElementById( decodeURIComponent( frag[ 1 ] ) );
		if ( target ) {
			target.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}, [ loading, page, slug, location ] );

	if ( loading ) {
		return (
			<div className="dh-loading">
				<span className="dh-spinner" role="status" aria-label={ __( 'Loading' ) } />
				{ __( 'Loading…' ) }
			</div>
		);
	}

	if ( pageError ) {
		return (
			<main id="nvoos-dh-main" tabIndex={ -1 } className="dh-error dh-main-area">
				<h2>{ __( 'Could not load page' ) }</h2>
				<p style={ { marginTop: '0.5rem', fontSize: 'var(--dh-font-size-sm)' } }>{ pageError }</p>
			</main>
		);
	}

	if ( notFound || ! page ) {
		return <NotFound slug={ slug } />;
	}

	return (
		<>
			<main id="nvoos-dh-main" tabIndex={ -1 } className="dh-main-area">
				<Breadcrumbs slug={ page.slug } title={ page.title } />
				{ assistantEnabled && (
					<div className="dh-page-actions">
						<button
							type="button"
							className="dh-assistant-page-btn"
							aria-haspopup="dialog"
							onClick={ () => {
								let selected = '';
								try {
									if ( typeof window.getSelection === 'function' ) {
										selected = String( window.getSelection() || '' );
									}
								} catch {
									selected = '';
								}
								assistant.open( {
									slug: page.slug,
									title: page.title,
									selection: selected.slice( 0, 1500 ),
								} );
							} }
						>
							{ __( 'Ask about this page' ) }
						</button>
					</div>
				) }
				<ContentArea
					content={ page.content }
					remoteUrl={ page.remote_url }
					slugSet={ slugSet }
					pagePath={ page.relative_path }
					slug={ page.slug }
					meta={
						<PageMeta
							description={ page.description }
							verification={ page.verification }
							readingTime={ page.reading_time }
						/>
					}
				/>
				<PrevNext prev={ page.prev } next={ page.next } />
				<Feedback slug={ page.slug } kind="page" />
				<PageFooter
					lastModified={ page.last_modified }
					relativePath={ page.relative_path }
					remoteUrl={ page.remote_url }
					slug={ page.slug }
				/>
			</main>
			<aside className="dh-toc-area">
				<RightTOC items={ page.toc } />
			</aside>
		</>
	);
}
