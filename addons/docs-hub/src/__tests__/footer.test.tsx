// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview docs-hub — PageFooter edit-link tests (0.12.0).
 *
 * Editors (config.can_edit + editor_url_template) get an "Edit this page"
 * link to the admin Docs Editor; everyone else keeps the GitHub edit link.
 */

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import PageFooter from '../components/PageFooter';

const TEMPLATE =
	'http://example.org/wp-admin/options-general.php?page=nvoos-docs-hub-editor&slug={slug}';

afterEach( () => {
	cleanup();
	vi.unstubAllGlobals();
} );

describe( 'PageFooter edit link', () => {
	it( 'shows an Edit this page link to the Docs Editor for editors', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			config: { can_edit: true, editor_url_template: TEMPLATE },
			strings: {},
		} );

		render( <PageFooter lastModified={ 1700000000 } relativePath="guides/setup.md" slug="guides/setup" /> );

		const link = screen.getByRole( 'link', {
			name: 'Edit this page in the Docs Editor (opens in a new tab)',
		} );
		expect( link ).toHaveAttribute(
			'href',
			'http://example.org/wp-admin/options-general.php?page=nvoos-docs-hub-editor&slug=guides%2Fsetup'
		);
		expect( link ).toHaveTextContent( '✏ Edit this page' );
		expect( link ).not.toHaveAttribute( 'target' );
	} );

	it( 'keeps the GitHub edit link for non-editors', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', {
			githubRepoUrl: 'https://github.com/org/repo/blob/main',
			config: { can_edit: false, editor_url_template: TEMPLATE },
			strings: {},
		} );

		render( <PageFooter lastModified={ 1700000000 } relativePath="guides/setup.md" slug="guides/setup" /> );

		const link = screen.getByRole( 'link', {
			name: 'Edit this page on GitHub (opens in a new tab)',
		} );
		expect( link ).toHaveAttribute(
			'href',
			'https://github.com/org/repo/blob/main/guides/setup.md'
		);
		expect( link ).toHaveAttribute( 'target', '_blank' );
		expect( screen.queryByText( '✏ Edit this page' ) ).toBeNull();
	} );

	it( 'renders no edit link when neither an editor URL nor a GitHub URL is available', () => {
		vi.stubGlobal( 'NVOOS_DOCS_HUB', { config: {}, strings: {} } );

		render( <PageFooter lastModified={ 1700000000 } relativePath="guides/setup.md" slug="guides/setup" /> );

		expect( screen.queryByRole( 'link' ) ).toBeNull();
		expect( screen.getByText( /Last updated:/ ) ).toBeInTheDocument();
	} );
} );
