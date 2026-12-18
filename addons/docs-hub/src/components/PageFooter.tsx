// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * PageFooter — displays last-modified date and an edit link.
 *
 * The edit link resolved from (in order of preference):
 *  1. Docs Editor (0.12.0) — when the Docs Editor is enabled and the current
 *     user has edit capability, `NVOOS_DOCS_HUB.config.can_edit` is true and
 *     `editor_url_template` holds the admin editor URL with a `{slug}`
 *     placeholder.
 *  2. `remoteUrl`   — already the GitHub blob URL for remote-sourced pages.
 *  3. `githubBase`  — the "Edit on GitHub base URL" setting, combined with
 *                     `relativePath` (e.g. docs/getting-started.md).
 *
 * If none produces a URL, the edit link is not rendered.
 *
 * @since 0.3.8
 * @since 0.12.0 Adds the capability-gated Docs Editor link.
 */

import { __ } from '../i18n';

interface PageFooterProps {
	/** Unix timestamp (seconds) of the file's last modification. */
	lastModified: number;
	/** Repo-relative file path for constructing the edit URL. */
	relativePath?: string;
	/** Full GitHub blob URL (set for remote-sourced pages). */
	remoteUrl?: string;
	/** Base URL from the "Edit on GitHub" setting (e.g. https://github.com/org/repo/blob/main). */
	githubBase?: string;
	/** Page slug, used to build the Docs Editor admin URL for editors. */
	slug?: string;
}

declare const NVOOS_DOCS_HUB: {
	githubRepoUrl?: string;
	config?: {
		can_edit?: boolean;
		editor_url_template?: string;
	};
	[ key: string ]: unknown;
};

/**
 * Build the Docs Editor admin URL for users with edit capability.
 * Returns null for non-editors or when the editor is disabled.
 */
function buildEditorUrl( slug?: string ): string | null {
	if ( ! slug ) {
		return null;
	}
	const hub = typeof NVOOS_DOCS_HUB !== 'undefined' ? NVOOS_DOCS_HUB : undefined;
	const cfg = hub?.config;
	if ( ! cfg || ! cfg.can_edit || typeof cfg.editor_url_template !== 'string' || ! cfg.editor_url_template ) {
		return null;
	}
	return cfg.editor_url_template.replace( /\{slug\}/g, encodeURIComponent( slug ) );
}

/**
 * Build the edit-on-GitHub URL.
 *
 * - Remote pages already have a full blob URL → use it directly.
 * - Local pages: combine the admin-configured base with the relative path.
 */
function buildEditUrl( remoteUrl?: string, githubBase?: string, relativePath?: string ): string | null {
	if ( remoteUrl ) {
		return remoteUrl;
	}
	const base = githubBase ?? ( typeof NVOOS_DOCS_HUB !== 'undefined' ? NVOOS_DOCS_HUB.githubRepoUrl : undefined );
	if ( base && relativePath ) {
		return base.replace( /\/$/, '' ) + '/' + relativePath.replace( /^\//, '' );
	}
	return null;
}

/** Format a Unix timestamp as a human-readable date (locale-aware). */
function formatDate( unixSeconds: number ): string {
	if ( ! unixSeconds ) {
		return '';
	}
	return new Date( unixSeconds * 1000 ).toLocaleDateString( undefined, {
		year: 'numeric',
		month: 'long',
		day: 'numeric',
	} );
}

export default function PageFooter( { lastModified, relativePath, remoteUrl, githubBase, slug }: PageFooterProps ) {
	const editorUrl = buildEditorUrl( slug );
	const editUrl = editorUrl ?? buildEditUrl( remoteUrl, githubBase, relativePath );
	const dateStr = formatDate( lastModified );

	if ( ! dateStr && ! editUrl ) {
		return null;
	}

	return (
		<footer className="dh-page-footer">
			{ dateStr && (
				<span className="dh-page-footer__modified">
					{ __( 'Last updated:' ) } <time dateTime={ new Date( lastModified * 1000 ).toISOString() }>{ dateStr }</time>
				</span>
			) }
			{ editUrl && editorUrl && (
				<a
					href={ editUrl }
					className="dh-page-footer__edit dh-page-footer__edit--editor"
					aria-label={ __( 'Edit this page in the Docs Editor (opens in a new tab)' ) }
				>
					{ __( '✏ Edit this page' ) }
				</a>
			) }
			{ editUrl && ! editorUrl && (
				<a
					href={ editUrl }
					className="dh-page-footer__edit"
					target="_blank"
					rel="noopener noreferrer"
					aria-label={ __( 'Edit this page on GitHub (opens in a new tab)' ) }
				>
					{ __( '✏ Edit on GitHub' ) }
				</a>
			) }
		</footer>
	);
}
