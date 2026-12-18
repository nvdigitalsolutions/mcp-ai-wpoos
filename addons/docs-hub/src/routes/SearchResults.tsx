// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview SearchResults — full-page search results route (`/search?q=…`).
 *
 * Renders highlighted snippets as React text/mark nodes (never raw HTML),
 * source/tag/type filters populated from the manifest, and 10-per-page
 * pagination. Works under both HashRouter (`#/search?q=…`) and the island's
 * MemoryRouter.
 *
 * @since 0.9.0
 */

import { useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { fetchSearch } from '../api/manifest-client';
import type { Manifest, SearchResult } from '../api/manifest-client';
import { __, format } from '../i18n';

const PAGE_SIZE = 10;

interface SearchResultsProps {
	manifest?: Manifest;
}

interface FilterOptions {
	sources: string[];
	tags: string[];
	types: string[];
}

function deriveFilterOptions( manifest?: Manifest ): FilterOptions {
	const sources = new Set<string>();
	const tags = new Set<string>();
	const types = new Set<string>();

	if ( manifest ) {
		for ( const group of manifest.tree ?? [] ) {
			if ( group.source ) {
				sources.add( group.source );
			}
			for ( const page of group.pages ?? [] ) {
				if ( page.source ) {
					sources.add( page.source );
				}
				if ( page.type ) {
					types.add( page.type );
				}
				for ( const tag of page.tags ?? [] ) {
					tags.add( tag );
				}
			}
		}
	}

	return {
		sources: Array.from( sources ).sort(),
		tags: Array.from( tags ).sort(),
		types: Array.from( types ).sort(),
	};
}

/**
 * Render a snippet with `<mark>` elements for highlight ranges.
 *
 * Offsets are character offsets produced by the search engine; they are
 * clamped to the snippet length so malformed data can never throw.
 */
function renderSnippet( result: SearchResult ): ReactNode {
	const text = result.snippet ?? result.excerpt ?? '';
	const ranges = result.highlights ?? [];
	if ( ! text || ! ranges.length ) {
		return text;
	}

	const nodes: ReactNode[] = [];
	let cursor = 0;
	ranges.forEach( ( range, index ) => {
		const start = Math.max( cursor, Math.min( text.length, range.start ) );
		const end = Math.max( start, Math.min( text.length, range.end ) );
		if ( start > cursor ) {
			nodes.push( text.slice( cursor, start ) );
		}
		if ( end > start ) {
			nodes.push( <mark key={ index }>{ text.slice( start, end ) }</mark> );
		}
		cursor = end;
	} );
	if ( cursor < text.length ) {
		nodes.push( text.slice( cursor ) );
	}
	return nodes;
}

export default function SearchResults( { manifest }: SearchResultsProps ) {
	const [ searchParams, setSearchParams ] = useSearchParams();
	const q = ( searchParams.get( 'q' ) ?? '' ).trim();
	const source = searchParams.get( 'source' ) ?? '';
	const tag = searchParams.get( 'tag' ) ?? '';
	const type = searchParams.get( 'type' ) ?? '';
	const pageParam = parseInt( searchParams.get( 'page' ) ?? '1', 10 );
	const page = Number.isFinite( pageParam ) && pageParam > 0 ? pageParam : 1;

	const [ results, setResults ] = useState<SearchResult[]>( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState<string | null>( null );
	const [ retry, setRetry ] = useState( 0 );

	const filters = useMemo( () => deriveFilterOptions( manifest ), [ manifest ] );
	const hasFilters = Boolean( source || tag || type );
	const totalPages = Math.max( 1, Math.ceil( total / PAGE_SIZE ) );

	useEffect( () => {
		if ( ! q ) {
			setResults( [] );
			setTotal( 0 );
			setLoading( false );
			setError( null );
			return;
		}

		let cancelled = false;
		setLoading( true );
		setError( null );

		fetchSearch( q, {
			limit: PAGE_SIZE,
			offset: ( page - 1 ) * PAGE_SIZE,
			source,
			tag,
			type,
		} )
			.then( ( resp ) => {
				if ( cancelled ) {
					return;
				}
				const list = resp.results ?? [];
				setResults( list );
				setTotal( typeof resp.total === 'number' ? resp.total : list.length );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( cancelled ) {
					return;
				}
				setError( err instanceof Error ? err.message : String( err ) );
				setLoading( false );
			} );

		return () => {
			cancelled = true;
		};
	}, [ q, source, tag, type, page, retry ] );

	useEffect( () => {
		if ( q ) {
			document.title = format( __( 'Search results for “%s” — Docs' ), q );
		}
	}, [ q ] );

	function updateParam( key: string, value: string ) {
		const next = new URLSearchParams( searchParams );
		if ( value ) {
			next.set( key, value );
		} else {
			next.delete( key );
		}
		if ( key !== 'page' ) {
			next.delete( 'page' );
		}
		setSearchParams( next );
	}

	function clearFilters() {
		const next = new URLSearchParams( searchParams );
		next.delete( 'source' );
		next.delete( 'tag' );
		next.delete( 'type' );
		next.delete( 'page' );
		setSearchParams( next );
	}

	return (
		<main id="nvoos-dh-main" tabIndex={ -1 } className="dh-main-area dh-search-results">
			<header className="dh-search-results-header">
				<h1 className="dh-search-results-heading">
					{ q ? format( __( 'Search results for “%s”' ), q ) : __( 'Search' ) }
				</h1>
				{ q && ! loading && ! error && (
					<p className="dh-search-results-count" role="status">
						{ format( __( '%d results' ), total ) }
					</p>
				) }
			</header>

			{ q && ( filters.sources.length > 0 || filters.tags.length > 0 || filters.types.length > 0 ) && (
				<div className="dh-search-results-filters">
					{ filters.sources.length > 0 && (
						<label className="dh-search-filter">
							<span className="dh-search-filter-label">{ __( 'Source' ) }</span>
							<select
								className="dh-search-filter-select"
								aria-label={ __( 'Filter by source' ) }
								value={ source }
								onChange={ ( e ) => updateParam( 'source', e.target.value ) }
							>
								<option value="">{ __( 'All sources' ) }</option>
								{ filters.sources.map( ( item ) => (
									<option key={ item } value={ item }>{ item }</option>
								) ) }
							</select>
						</label>
					) }
					{ filters.types.length > 0 && (
						<label className="dh-search-filter">
							<span className="dh-search-filter-label">{ __( 'Type' ) }</span>
							<select
								className="dh-search-filter-select"
								aria-label={ __( 'Filter by type' ) }
								value={ type }
								onChange={ ( e ) => updateParam( 'type', e.target.value ) }
							>
								<option value="">{ __( 'All types' ) }</option>
								{ filters.types.map( ( item ) => (
									<option key={ item } value={ item }>{ item }</option>
								) ) }
							</select>
						</label>
					) }
					{ filters.tags.length > 0 && (
						<label className="dh-search-filter">
							<span className="dh-search-filter-label">{ __( 'Tag' ) }</span>
							<select
								className="dh-search-filter-select"
								aria-label={ __( 'Filter by tag' ) }
								value={ tag }
								onChange={ ( e ) => updateParam( 'tag', e.target.value ) }
							>
								<option value="">{ __( 'All tags' ) }</option>
								{ filters.tags.map( ( item ) => (
									<option key={ item } value={ item }>{ item }</option>
								) ) }
							</select>
						</label>
					) }
					{ hasFilters && (
						<button type="button" className="dh-search-filter-clear" onClick={ clearFilters }>
							{ __( 'Clear filters' ) }
						</button>
					) }
				</div>
			) }

			{ ! q && (
				<p className="dh-search-results-hint">
					{ __( 'Enter a search term to find documentation pages.' ) }
				</p>
			) }

			{ loading && (
				<div className="dh-loading" role="status">
					<span className="dh-spinner" aria-hidden="true" />
					{ __( 'Searching…' ) }
				</div>
			) }

			{ ! loading && error && (
				<div className="dh-error dh-search-results-error" role="alert">
					<h2>{ __( 'Could not load search results.' ) }</h2>
					<p>{ error }</p>
					<button
						type="button"
						className="dh-search-retry"
						onClick={ () => setRetry( ( n ) => n + 1 ) }
					>
						{ __( 'Try again' ) }
					</button>
				</div>
			) }

			{ ! loading && ! error && q && results.length === 0 && (
				<div className="dh-search-results-empty">
					<p>
						{ format(
							__( 'No results for “%s”. Try a different search or browse the documentation.' ),
							q
						) }
					</p>
					<Link to="/" className="dh-search-home-link">
						{ __( 'Go to documentation home' ) }
					</Link>
				</div>
			) }

			{ ! loading && ! error && results.length > 0 && (
				<ol className="dh-search-results-list">
					{ results.map( ( result ) => (
						<li key={ result.slug } className="dh-search-result-card">
							<h2 className="dh-search-result-card-title">
								<Link
									to={
										result.anchor
											? `/${ result.slug }#${ result.anchor }`
											: `/${ result.slug }`
									}
								>
									{ result.title }
								</Link>
							</h2>
							{ ( result.plugin_name || result.source || result.type ) && (
								<div className="dh-search-result-card-meta">
									{ result.plugin_name && <span>{ result.plugin_name }</span> }
									{ result.source && <span>{ result.source }</span> }
									{ result.type && <span>{ result.type }</span> }
								</div>
							) }
							<p className="dh-search-result-card-snippet">{ renderSnippet( result ) }</p>
						</li>
					) ) }
				</ol>
			) }

			{ ! loading && ! error && totalPages > 1 && (
				<nav className="dh-search-pagination" aria-label={ __( 'Search pagination' ) }>
					<button
						type="button"
						className="dh-search-page-btn"
						disabled={ page <= 1 }
						onClick={ () => updateParam( 'page', String( page - 1 ) ) }
					>
						{ __( '← Previous' ) }
					</button>
					<span className="dh-search-page-status">
						{ format( __( 'Page %1$d of %2$d' ), page, totalPages ) }
					</span>
					<button
						type="button"
						className="dh-search-page-btn"
						disabled={ page >= totalPages }
						onClick={ () => updateParam( 'page', String( page + 1 ) ) }
					>
						{ __( 'Next →' ) }
					</button>
				</nav>
			) }
		</main>
	);
}
