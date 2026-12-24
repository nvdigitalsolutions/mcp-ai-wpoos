// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Sidebar — collapsible folder tree navigation.
 *
 * Renders the manifest `tree` as one collapsible group per plugin/source.
 * Inside each group, page slugs are organised into a nested, collapsible
 * folder tree (e.g. features/ai-providers/gemini/overview becomes
 * Features -> AI Providers -> Gemini -> Overview). Folders start collapsed
 * unless they contain the active page; root-level pages render first.
 *
 * @since 1.0.0
 */

import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import type { Manifest, ManifestEntry } from '../api/manifest-client';
import { __ } from '../i18n';

interface SidebarProps {
	manifest: Manifest;
	onNavClose?: () => void;
}

interface FolderNode {
	kind: 'folder';
	path: string;
	label: string;
	children: TreeNode[];
}

interface PageNode {
	kind: 'page';
	page: ManifestEntry;
}

type TreeNode = FolderNode | PageNode;

interface GroupTree {
	rootPages: ManifestEntry[];
	folders: FolderNode[];
}

const ACRONYMS: Record< string, string > = {
	ai: 'AI',
	api: 'API',
	cct: 'CCT',
	cli: 'CLI',
	cpt: 'CPT',
	faq: 'FAQ',
	id: 'ID',
	llm: 'LLM',
	mcp: 'MCP',
	oauth: 'OAuth',
	rag: 'RAG',
	rest: 'REST',
	spa: 'SPA',
	sql: 'SQL',
	tts: 'TTS',
	ui: 'UI',
	ux: 'UX',
};

/**
 * Turn a slug segment into a readable folder label.
 *
 * @param segment Raw slug segment, e.g. "ai-providers".
 * @return Human label, e.g. "AI Providers".
 */
export function prettifySegment( segment: string ): string {
	return segment
		.split( /[-_]+/ )
		.filter( Boolean )
		.map( ( word ) => ACRONYMS[ word.toLowerCase() ] ?? word.charAt( 0 ).toUpperCase() + word.slice( 1 ) )
		.join( ' ' );
}

function pageSortKey( page: ManifestEntry ): string {
	return ( page.sidebarTitle || page.title || page.slug ).toLowerCase();
}

function sortNodes( nodes: TreeNode[] ): void {
	nodes.sort( ( a, b ) => {
		if ( a.kind !== b.kind ) {
			return a.kind === 'folder' ? -1 : 1;
		}
		if ( a.kind === 'folder' && b.kind === 'folder' ) {
			return a.label.localeCompare( b.label );
		}
		const pa = ( a as PageNode ).page;
		const pb = ( b as PageNode ).page;
		if ( ( pa.order ?? 999 ) !== ( pb.order ?? 999 ) ) {
			return ( pa.order ?? 999 ) - ( pb.order ?? 999 );
		}
		return pageSortKey( pa ).localeCompare( pageSortKey( pb ) );
	} );
	for ( const node of nodes ) {
		if ( node.kind === 'folder' ) {
			sortNodes( node.children );
		}
	}
}

/**
 * Group pages into a nested folder tree keyed by their slug path.
 *
 * @param pages Manifest entries for one sidebar group.
 * @return Root-level pages and the sorted folder tree.
 */
export function buildSidebarTree( pages: ManifestEntry[] ): GroupTree {
	const rootPages: ManifestEntry[] = [];
	const folders: FolderNode[] = [];
	const index = new Map< string, FolderNode >();

	const ensureFolder = ( segments: string[] ): FolderNode => {
		let path = '';
		let siblings: TreeNode[] = folders;
		let current: FolderNode | null = null;
		for ( const segment of segments ) {
			path = path ? `${ path }/${ segment }` : segment;
			let node = index.get( path );
			if ( ! node ) {
				node = {
					kind: 'folder',
					path,
					label: prettifySegment( segment ),
					children: [],
				};
				index.set( path, node );
				siblings.push( node );
			}
			siblings = node.children;
			current = node;
		}
		return current as FolderNode;
	};

	for ( const page of pages ) {
		const parts = page.slug.split( '/' ).filter( Boolean );
		if ( parts.length <= 1 ) {
			rootPages.push( page );
			continue;
		}
		const folder = ensureFolder( parts.slice( 0, -1 ) );
		folder.children.push( { kind: 'page', page } );
	}

	rootPages.sort( ( a, b ) => {
		if ( ( a.order ?? 999 ) !== ( b.order ?? 999 ) ) {
			return ( a.order ?? 999 ) - ( b.order ?? 999 );
		}
		return pageSortKey( a ).localeCompare( pageSortKey( b ) );
	} );
	sortNodes( folders );
	return { rootPages, folders };
}

export default function Sidebar( { manifest, onNavClose }: SidebarProps ) {
	const params = useParams<{ '*': string }>();
	const currentSlug = params[ '*' ] ?? '';

	// Track which top-level groups are collapsed. All open by default.
	const [ collapsed, setCollapsed ] = useState< Record< string, boolean > >( {} );
	// Explicit folder overrides; folders without an entry auto-open only
	// when they contain the active page.
	const [ folderState, setFolderState ] = useState< Record< string, boolean > >( {} );

	function toggleGroup( key: string ) {
		setCollapsed( ( prev ) => ( { ...prev, [ key ]: ! prev[ key ] } ) );
	}

	function isFolderOpen( path: string ): boolean {
		if ( Object.prototype.hasOwnProperty.call( folderState, path ) ) {
			return folderState[ path ];
		}
		return currentSlug === path || currentSlug.startsWith( `${ path }/` );
	}

	function toggleFolder( path: string ) {
		const next = ! isFolderOpen( path );
		setFolderState( ( prev ) => ( { ...prev, [ path ]: next } ) );
	}

	function renderPage( page: ManifestEntry ) {
		const isActive = currentSlug === page.slug;
		return (
			<li key={ page.slug }>
				<Link
					to={ `/${ page.slug }` }
					className={ `dh-sidebar-link${ isActive ? ' dh-active' : '' }` }
					aria-current={ isActive ? 'page' : undefined }
					onClick={ onNavClose }
				>
					{ page.icon && (
						<span className="dh-sidebar-icon" aria-hidden="true">
							{ page.icon }
						</span>
					) }
					<span className="dh-sidebar-title">
						{ page.sidebarTitle || page.title }
					</span>
				</Link>
			</li>
		);
	}

	function renderNode( node: TreeNode ) {
		if ( node.kind === 'page' ) {
			return renderPage( node.page );
		}
		const open = isFolderOpen( node.path );
		return (
			<li key={ `folder:${ node.path }` } className="dh-sidebar-folder">
				<button
					type="button"
					className="dh-sidebar-folder-label"
					aria-expanded={ open }
					onClick={ () => toggleFolder( node.path ) }
				>
					<span className="dh-sidebar-folder-caret" aria-hidden="true">
						{ open ? '▾' : '▸' }
					</span>
					<span className="dh-sidebar-folder-name">{ node.label }</span>
				</button>
				{ open && (
					<ul className="dh-sidebar-folder-children">
						{ node.children.map( ( child ) => renderNode( child ) ) }
					</ul>
				) }
			</li>
		);
	}

	return (
		<nav className="dh-sidebar" aria-label={ __( 'Documentation navigation' ) }>
			{ manifest.tree.map( ( group ) => {
				const groupKey = `${ group.source }-${ group.plugin_name }`;
				const isCollapsed = !! collapsed[ groupKey ];
				const { rootPages, folders } = buildSidebarTree( group.pages );

				return (
					<div key={ groupKey } className="dh-sidebar-group">
						<button
							type="button"
							className="dh-sidebar-group-label"
							aria-expanded={ ! isCollapsed }
							onClick={ () => toggleGroup( groupKey ) }
						>
							<span>{ group.plugin_name }</span>
							<span aria-hidden="true">{ isCollapsed ? '▶' : '▼' }</span>
						</button>

						{ ! isCollapsed && rootPages.length > 0 && (
							<ul className="dh-sidebar-list">
								{ rootPages.map( ( page ) => renderPage( page ) ) }
							</ul>
						) }

						{ ! isCollapsed && folders.length > 0 && (
							<ul className="dh-sidebar-list dh-sidebar-folder-list">
								{ folders.map( ( folder ) => renderNode( folder ) ) }
							</ul>
						) }
					</div>
				);
			} ) }

			{ manifest.tree.length === 0 && (
				<p style={ { padding: '1rem', color: 'var(--dh-text-muted)', fontSize: 'var(--dh-font-size-sm)' } }>
					{ __( 'No documents indexed yet.' ) }
				</p>
			) }
		</nav>
	);
}
