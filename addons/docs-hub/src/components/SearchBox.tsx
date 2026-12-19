// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * SearchBox — header search input with Cmd-K shortcut and dropdown results.
 *
 * Implements the WAI-ARIA combobox pattern (role="combobox", aria-expanded,
 * aria-controls, aria-activedescendant) and links to the full search results
 * page. Queries the REST API; falls back to the local FlexSearch adapter when
 * the network request fails.
 *
 * @since 1.0.0
 * @since 0.9.0 Combobox ARIA + "See all results" footer.
 */

import { useEffect, useId, useRef, useState, useCallback } from 'react';
import { useNavigate } from 'react-router-dom';
import { fetchSearch, isAnalyticsEnabled, postEvents } from '../api/manifest-client';
import { __, format } from '../i18n';
import { localSearch } from '../search/flexsearch-adapter';
import type { SearchResult } from '../api/manifest-client';

const DEBOUNCE_MS = 200;
const DROPDOWN_LIMIT = 10;

export default function SearchBox() {
	const [ query, setQuery ] = useState( '' );
	const [ results, setResults ] = useState<SearchResult[]>( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ open, setOpen ] = useState( false );
	const [ activeIdx, setActiveIdx ] = useState( -1 );
	const inputRef = useRef<HTMLInputElement>( null );
	const dropdownRef = useRef<HTMLDivElement>( null );
	const debounceTimer = useRef<ReturnType<typeof setTimeout> | null>( null );
	const submittedQuery = useRef( '' );
	const listboxId = useId();
	const navigate = useNavigate();

	const pageEnabled = window.NVOOS_DOCS_HUB?.config?.search_page_enabled !== false;

	// Cmd-K / Ctrl-K shortcut.
	useEffect( () => {
		function onKeyDown( e: KeyboardEvent ) {
			if ( ( e.metaKey || e.ctrlKey ) && e.key === 'k' ) {
				e.preventDefault();
				inputRef.current?.focus();
				inputRef.current?.select();
			}
		}
		window.addEventListener( 'keydown', onKeyDown );
		return () => window.removeEventListener( 'keydown', onKeyDown );
	}, [] );

	// Close dropdown when clicking outside.
	useEffect( () => {
		function onPointerDown( e: PointerEvent ) {
			if (
				inputRef.current && ! inputRef.current.contains( e.target as Node ) &&
				dropdownRef.current && ! dropdownRef.current.contains( e.target as Node )
			) {
				setOpen( false );
			}
		}
		window.addEventListener( 'pointerdown', onPointerDown );
		return () => window.removeEventListener( 'pointerdown', onPointerDown );
	}, [] );

	const doSearch = useCallback( async ( q: string ) => {
		const trimmed = q.trim();
		if ( ! trimmed ) {
			setResults( [] );
			setTotal( 0 );
			setOpen( false );
			return;
		}

		submittedQuery.current = trimmed;

		try {
			const resp = await fetchSearch( trimmed, { limit: DROPDOWN_LIMIT } );
			setResults( resp.results );
			setTotal( typeof resp.total === 'number' ? resp.total : resp.results.length );
			setActiveIdx( -1 );
			setOpen( true );
		} catch {
			// Fall back to local index.
			const local = await localSearch( trimmed );
			setResults(
				local.map( ( r ) => ( {
					slug: r.slug,
					title: r.title,
					excerpt: r.excerpt,
					snippet: r.snippet,
					description: r.description,
					anchor: r.anchor,
					match_type: 'body',
					score: r.score,
				} ) )
			);
			setTotal( local.length );
			setActiveIdx( -1 );
			setOpen( true );
		}
	}, [] );

	function handleChange( e: React.ChangeEvent<HTMLInputElement> ) {
		const q = e.target.value;
		setQuery( q );
		setActiveIdx( -1 );

		if ( debounceTimer.current ) {
			clearTimeout( debounceTimer.current );
		}
		debounceTimer.current = setTimeout( () => doSearch( q ), DEBOUNCE_MS );
	}

	function handleKeyDown( e: React.KeyboardEvent<HTMLInputElement> ) {
		if ( ! open ) {
			return;
		}
		if ( e.key === 'ArrowDown' ) {
			e.preventDefault();
			setActiveIdx( ( i ) => Math.min( i + 1, results.length - 1 ) );
		} else if ( e.key === 'ArrowUp' ) {
			e.preventDefault();
			setActiveIdx( ( i ) => Math.max( i - 1, -1 ) );
		} else if ( e.key === 'Enter' && activeIdx >= 0 ) {
			e.preventDefault();
			const r = results[ activeIdx ];
			if ( r ) {
				selectResult( r.slug );
			}
		} else if ( e.key === 'Escape' ) {
			setOpen( false );
			setActiveIdx( -1 );
		}
	}

	function selectResult( slug: string ) {
		if ( isAnalyticsEnabled() && slug ) {
			postEvents( [
				{ type: 'search_click', query: submittedQuery.current, result_slug: slug },
			] ).catch( () => {} );
		}
		setQuery( '' );
		setResults( [] );
		setTotal( 0 );
		setOpen( false );
		navigate( `/${ slug }` );
	}

	function openAllResults() {
		const q = submittedQuery.current || query.trim();
		setOpen( false );
		if ( q ) {
			navigate( `/search?q=${ encodeURIComponent( q ) }` );
		}
	}

	return (
		<div className="dh-search-input-wrap" role="search">
			<input
				ref={ inputRef }
				type="search"
				role="combobox"
				className="dh-search-input"
				placeholder={ __( 'Search docs…' ) }
				aria-label={ __( 'Search documentation' ) }
				aria-expanded={ open }
				aria-controls={ listboxId }
				aria-autocomplete="list"
				aria-haspopup="listbox"
				aria-activedescendant={ open && activeIdx >= 0 ? `${ listboxId }-option-${ activeIdx }` : undefined }
				value={ query }
				onChange={ handleChange }
				onKeyDown={ handleKeyDown }
				onFocus={ () => { if ( results.length ) setOpen( true ); } }
				autoComplete="off"
				spellCheck={ false }
			/>
			<span className="dh-search-shortcut" aria-hidden="true">⌘K</span>

			{ open && (
				<div ref={ dropdownRef } className="dh-search-panel">
					<div
						id={ listboxId }
						className="dh-search-dropdown"
						role="listbox"
						aria-label={ __( 'Search results' ) }
					>
						{ results.length === 0 ? (
							<div className="dh-search-empty">{ __( 'No results found.' ) }</div>
						) : (
							results.map( ( r, idx ) => (
								<div
									key={ r.slug }
									id={ `${ listboxId }-option-${ idx }` }
									className={ `dh-search-result-item${ activeIdx === idx ? ' dh-active' : '' }` }
									role="option"
									tabIndex={ -1 }
									aria-selected={ activeIdx === idx }
									onClick={ () => selectResult( r.slug ) }
									onKeyDown={ ( e ) => {
										if ( e.key === 'Enter' || e.key === ' ' ) {
											e.preventDefault();
											selectResult( r.slug );
										}
									} }
									onMouseEnter={ () => setActiveIdx( idx ) }
								>
									<div className="dh-search-result-title">{ r.title }</div>
									{ r.excerpt && (
										<div className="dh-search-result-excerpt">{ r.excerpt }</div>
									) }
								</div>
							) )
						) }
					</div>
					{ pageEnabled && total > 0 && (
						<button
							type="button"
							className="dh-search-see-all"
							onClick={ openAllResults }
						>
							{ format(
								__( 'See all %1$d results for “%2$s”' ),
								total,
								submittedQuery.current || query.trim()
							) }
						</button>
					) }
				</div>
			) }
		</div>
	);
}
