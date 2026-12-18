// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview ConnectMenu — header menu with agent-ready links and copy actions.
 *
 * Exposes the Docs MCP endpoint (copy URL / copy Claude Code install
 * command), the llms.txt directory, and the current page's Markdown URL.
 * Uses the standard menu-button keyboard contract: ArrowDown/ArrowUp move
 * between items, Home/End jump to the ends, Escape closes and returns focus
 * to the trigger, and clicking outside closes the menu.
 *
 * @since 0.7.0
 */

import { useEffect, useId, useRef, useState, useCallback } from 'react';
import type { KeyboardEvent as ReactKeyboardEvent } from 'react';
import { useLocation } from 'react-router-dom';
import { __ } from '../i18n';

interface ConnectConfig {
	enabled?: boolean;
	mcp_enabled?: boolean;
	llms_enabled?: boolean;
	markdown_enabled?: boolean;
	mcp_url?: string;
	llms_url?: string;
	markdown_base_url?: string;
}

interface CopyStatus {
	key: string;
	ok: boolean;
}

async function copyToClipboard( text: string ): Promise< boolean > {
	try {
		if ( navigator.clipboard && typeof navigator.clipboard.writeText === 'function' ) {
			await navigator.clipboard.writeText( text );
			return true;
		}
	} catch {
		// Fall through to the selection-based fallback.
	}

	try {
		const area = document.createElement( 'textarea' );
		area.value = text;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'fixed';
		area.style.top = '0';
		area.style.left = '0';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.focus();
		area.select();
		const ok = typeof document.execCommand === 'function' && document.execCommand( 'copy' );
		document.body.removeChild( area );
		return ok;
	} catch {
		return false;
	}
}

export default function ConnectMenu() {
	const config = ( window.NVOOS_DOCS_HUB?.config ?? {} ) as ConnectConfig;
	const location = useLocation();
	const [ open, setOpen ] = useState( false );
	const [ status, setStatus ] = useState< CopyStatus | null >( null );
	const containerRef = useRef< HTMLDivElement >( null );
	const triggerRef = useRef< HTMLButtonElement >( null );
	const menuRef = useRef< HTMLDivElement >( null );
	const statusTimer = useRef< ReturnType< typeof setTimeout > | null >( null );
	const menuId = useId();

	const mcpUrl = typeof config.mcp_url === 'string' ? config.mcp_url : '';
	const llmsUrl = typeof config.llms_url === 'string' ? config.llms_url : '';
	const markdownBase = typeof config.markdown_base_url === 'string' ? config.markdown_base_url : '';
	const mcpEnabled = config.mcp_enabled !== false && mcpUrl !== '';
	const llmsEnabled = config.llms_enabled !== false && llmsUrl !== '';
	const markdownEnabled = config.markdown_enabled === true;
	const installCommand = mcpEnabled
		? `claude mcp add --transport http nvoos-docs ${ mcpUrl }`
		: '';

	const slug = location.pathname.replace( /^\/+/, '' ).replace( /\/+$/, '' );
	const encodedSlug = slug
		.split( '/' )
		.filter( Boolean )
		.map( encodeURIComponent )
		.join( '/' );
	const markdownUrl =
		markdownEnabled && markdownBase !== '' && encodedSlug !== ''
			? `${ markdownBase.replace( /\/+$/, '' ) }/${ encodedSlug }.md`
			: '';

	const showMenu =
		config.enabled !== false &&
		( mcpEnabled || llmsEnabled || ( markdownEnabled && slug !== '' ) );

	const closeMenu = useCallback( ( returnFocus: boolean ) => {
		setOpen( false );
		if ( returnFocus ) {
			triggerRef.current?.focus();
		}
	}, [] );

	useEffect( () => {
		if ( ! open ) {
			return;
		}
		const first = menuRef.current?.querySelector< HTMLElement >( '[role="menuitem"]' );
		first?.focus();

		function onPointerDown( event: MouseEvent ) {
			if ( containerRef.current && ! containerRef.current.contains( event.target as Node ) ) {
				setOpen( false );
			}
		}
		document.addEventListener( 'mousedown', onPointerDown );
		return () => document.removeEventListener( 'mousedown', onPointerDown );
	}, [ open ] );

	useEffect( () => {
		return () => {
			if ( statusTimer.current ) {
				clearTimeout( statusTimer.current );
			}
		};
	}, [] );

	async function handleCopy( key: string, text: string ) {
		const ok = await copyToClipboard( text );
		setStatus( { key, ok } );
		if ( statusTimer.current ) {
			clearTimeout( statusTimer.current );
		}
		statusTimer.current = setTimeout( () => setStatus( null ), 2000 );
	}

	function labelFor( key: string, fallback: string ): string {
		if ( status?.key === key ) {
			return status.ok ? __( 'Copied!' ) : __( 'Copy failed' );
		}
		return __( fallback );
	}

	function onTriggerKeyDown( event: ReactKeyboardEvent< HTMLButtonElement > ) {
		if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();
			setOpen( true );
		}
	}

	function onMenuKeyDown( event: ReactKeyboardEvent< HTMLDivElement > ) {
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			closeMenu( true );
			return;
		}
		if ( event.key === 'Tab' ) {
			setOpen( false );
			return;
		}
		const items = Array.from(
			menuRef.current?.querySelectorAll< HTMLElement >( '[role="menuitem"]' ) ?? []
		);
		if ( ! items.length ) {
			return;
		}
		const current = items.indexOf( document.activeElement as HTMLElement );
		let next = -1;
		if ( event.key === 'ArrowDown' ) {
			next = current < 0 || current === items.length - 1 ? 0 : current + 1;
		} else if ( event.key === 'ArrowUp' ) {
			next = current <= 0 ? items.length - 1 : current - 1;
		} else if ( event.key === 'Home' ) {
			next = 0;
		} else if ( event.key === 'End' ) {
			next = items.length - 1;
		}
		if ( next >= 0 ) {
			event.preventDefault();
			items[ next ].focus();
		}
	}

	if ( ! showMenu ) {
		return null;
	}

	return (
		<div className="dh-connect-ai" ref={ containerRef }>
			<button
				type="button"
				ref={ triggerRef }
				className="dh-connect-ai-toggle"
				aria-haspopup="menu"
				aria-expanded={ open }
				aria-controls={ open ? menuId : undefined }
				onClick={ () => setOpen( ( value ) => ! value ) }
				onKeyDown={ onTriggerKeyDown }
			>
				{ __( 'Connect AI' ) }
			</button>
			{ open && (
				<div
					id={ menuId }
					ref={ menuRef }
					className="dh-connect-ai-menu"
					role="menu"
					tabIndex={ -1 }
					aria-label={ __( 'Connect AI' ) }
					onKeyDown={ onMenuKeyDown }
				>
					{ mcpEnabled && (
						<button
							type="button"
							role="menuitem"
							className="dh-connect-ai-item"
							onClick={ () => handleCopy( 'mcp', mcpUrl ) }
						>
							{ labelFor( 'mcp', 'Copy MCP server URL' ) }
						</button>
					) }
					{ mcpEnabled && (
						<button
							type="button"
							role="menuitem"
							className="dh-connect-ai-item"
							onClick={ () => handleCopy( 'install', installCommand ) }
						>
							{ labelFor( 'install', 'Copy install command' ) }
						</button>
					) }
					{ llmsEnabled && (
						<a
							role="menuitem"
							className="dh-connect-ai-item"
							href={ llmsUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'View llms.txt' ) }
						</a>
					) }
					{ markdownUrl !== '' && (
						<a
							role="menuitem"
							className="dh-connect-ai-item"
							href={ markdownUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __( 'View this page as Markdown' ) }
						</a>
					) }
				</div>
			) }
		</div>
	);
}
