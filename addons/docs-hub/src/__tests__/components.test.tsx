// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * docs-hub — unit tests.
 *
 * Tests CodeBlock (syntax-highlighted code block with copy button) and
 * ContentArea (Markdown renderer). All dependencies are pure-JS and work
 * safely in jsdom; no canvas or media APIs are used.
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import type { ReactElement } from 'react';

import CodeBlock from '../components/CodeBlock';
import ContentArea from '../components/ContentArea';

afterEach( () => {
	vi.restoreAllMocks();
} );

// ---------------------------------------------------------------------------
// CodeBlock
// ---------------------------------------------------------------------------
describe( 'CodeBlock', () => {
	it( 'renders children inside a <pre> element', () => {
		const { container } = render(
			<CodeBlock rawCode="const x = 1;" children="const x = 1;" />
		);
		expect( container.querySelector( 'pre' ) ).not.toBeNull();
	} );

	it( 'renders the code string as content', () => {
		render( <CodeBlock rawCode="alert()" children="alert()" /> );
		expect( screen.getByText( 'alert()' ) ).toBeInTheDocument();
	} );

	it( 'does NOT render a language badge when no language prop is passed', () => {
		const { container } = render(
			<CodeBlock rawCode="x = 1" children="x = 1" />
		);
		expect( container.querySelector( '.dh-code-header' ) ).toBeNull();
	} );

	it( 'renders a language badge when language prop is supplied', () => {
		render( <CodeBlock language="typescript" rawCode="const x: number = 1;" children="const x: number = 1;" /> );
		expect( screen.getByText( 'typescript' ) ).toBeInTheDocument();
	} );

	it( 'adds language-{lang} class to the <code> element', () => {
		const { container } = render(
			<CodeBlock language="python" rawCode="print('hi')" children="print('hi')" />
		);
		expect( container.querySelector( '.language-python' ) ).not.toBeNull();
	} );

	it( 'renders a Copy button when language is supplied', () => {
		render(
			<CodeBlock language="js" rawCode="console.log(1)" children="console.log(1)" />
		);
		expect( screen.getByRole( 'button', { name: /copy/i } ) ).toBeInTheDocument();
	} );

	it( 'shows "Copied!" after the copy button is clicked (clipboard mock)', async () => {
		// Mock the clipboard API (not available in jsdom by default).
		const writeText = vi.fn().mockResolvedValue( undefined );
		Object.defineProperty( navigator, 'clipboard', {
			value:        { writeText },
			writable:     true,
			configurable: true,
		} );

		render(
			<CodeBlock language="js" rawCode="alert()" children="alert()" />
		);

		fireEvent.click( screen.getByRole( 'button', { name: /copy code/i } ) );

		// findByRole waits for the async clipboard promise → setCopied(true) → re-render.
		const copiedBtn = await screen.findByRole( 'button', { name: /copied!/i } );
		expect( copiedBtn ).toBeInTheDocument();
		expect( writeText ).toHaveBeenCalledWith( 'alert()' );
	} );
} );

// ---------------------------------------------------------------------------
// ContentArea
// ---------------------------------------------------------------------------
describe( 'ContentArea', () => {
	// ContentArea resolves internal links through useNavigate(), so every
	// render needs a router context. Hash-mode behaviour is the default
	// (the DocRouterModeContext default) — the island's MemoryRouter
	// interception is covered in island.test.tsx.
	const renderArea = ( ui: ReactElement ) =>
		render( <MemoryRouter>{ ui }</MemoryRouter> );

	it( 'renders an <article> with the dh-content class', () => {
		const { container } = renderArea( <ContentArea content="Hello" /> );
		expect( container.querySelector( 'article.dh-content' ) ).not.toBeNull();
	} );

	it( 'renders plain text content', () => {
		renderArea( <ContentArea content="Hello world" /> );
		expect( screen.getByText( /Hello world/i ) ).toBeInTheDocument();
	} );

	it( 'renders markdown heading as an <h1>', () => {
		const { container } = renderArea( <ContentArea content="# My Heading" /> );
		expect( container.querySelector( 'h1' ) ).not.toBeNull();
		expect( container.querySelector( 'h1' )?.textContent ).toContain( 'My Heading' );
	} );

	it( 'renders a markdown link', () => {
		renderArea( <ContentArea content="[Click here](https://example.com)" /> );
		const link = screen.getByRole( 'link', { name: 'Click here' } );
		expect( link ).toBeInTheDocument();
	} );

	it( 'renders a GFM table', () => {
		const tableMarkdown = `
| Name | Value |
|------|-------|
| foo  | bar   |
`;
		const { container } = renderArea( <ContentArea content={ tableMarkdown } /> );
		expect( container.querySelector( 'table' ) ).not.toBeNull();
	} );

	it( 'renders a fenced code block via CodeBlock', () => {
		const codeMarkdown = '```js\nconsole.log("hi")\n```';
		const { container } = renderArea( <ContentArea content={ codeMarkdown } /> );
		// CodeBlock wraps its output in .dh-code-block.
		expect( container.querySelector( '.dh-code-block' ) ).not.toBeNull();
	} );

	it( 'renders a :::note container directive as a Callout (regression: 0.17.0 flattened it to a div)', () => {
		const md = ':::note\nThis is a note.\n:::\n';
		const { container } = renderArea( <ContentArea content={ md } /> );
		const callout = container.querySelector( '.dh-callout' );
		expect( callout ).not.toBeNull();
		expect( callout ).toHaveClass( 'dh-callout-note' );
		expect( callout?.textContent ).toContain( 'This is a note.' );
		// The raw directive markup must never leak into the rendered output.
		expect( container.textContent ).not.toContain( ':::' );
	} );

	it( 'renders :::tip / :::warning / :::danger variants', () => {
		const md = ':::tip\nTip body\n:::\n\n:::warning\nWarning body\n:::\n\n:::danger\nDanger body\n:::\n';
		const { container } = renderArea( <ContentArea content={ md } /> );
		const variants = Array.from( container.querySelectorAll( '.dh-callout' ) ).map(
			( el ) => el.className
		);
		expect( variants ).toEqual(
			expect.arrayContaining( [
				expect.stringContaining( 'dh-callout-tip' ),
				expect.stringContaining( 'dh-callout-warning' ),
				expect.stringContaining( 'dh-callout-danger' ),
			] )
		);
	} );

	it( 'renders inline code inside a callout as <code>, not a code block (regression: 0.17.0)', () => {
		const md = ':::note\nThis is what a `:::note` callout looks like.\n:::\n';
		const { container } = renderArea( <ContentArea content={ md } /> );
		// The callout body must not contain a block code panel.
		expect( container.querySelector( '.dh-code-block' ) ).toBeNull();
		// The inline code span is present with its literal text.
		const inline = container.querySelector( '.dh-callout code' );
		expect( inline ).not.toBeNull();
		expect( inline?.textContent ).toBe( ':::note' );
	} );

	it( 'renders plain inline code as <code> (not .dh-code-block)', () => {
		const md = 'Use the `wp nvoos-docs rebuild` command.';
		const { container } = renderArea( <ContentArea content={ md } /> );
		expect( container.querySelector( '.dh-code-block' ) ).toBeNull();
		expect( container.querySelector( 'p code' )?.textContent ).toBe( 'wp nvoos-docs rebuild' );
	} );

	it( 'opens remote links in a new tab when remoteUrl is supplied', () => {
		renderArea(
			<ContentArea
				content="[External](https://other.com/page)"
				remoteUrl="https://github.com/owner/repo/blob/main/docs/page.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'External' } );
		expect( link ).toHaveAttribute( 'target', '_blank' );
		expect( link ).toHaveAttribute( 'rel', 'noopener noreferrer' );
	} );

	it( 'rewrites a local .md link into a #/slug hash route', () => {
		const slugSet = new Set( [ 'features/chat' ] );
		renderArea(
			<ContentArea
				content="[Chat](chat.md)"
				slugSet={ slugSet }
				pagePath="docs/features/chat.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Chat' } );
		expect( link ).toHaveAttribute( 'href', '#/features/chat' );
	} );

	it( 'preserves heading anchors when rewriting a local .md link', () => {
		const slugSet = new Set( [ 'features/chat' ] );
		renderArea(
			<ContentArea
				content="[Chat setup](chat.md#setup)"
				slugSet={ slugSet }
				pagePath="docs/features/chat.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Chat setup' } );
		expect( link ).toHaveAttribute( 'href', '#/features/chat#setup' );
	} );

	it( 'resolves parent-relative local .md links against the page path', () => {
		const slugSet = new Set( [ 'reference/tools/tool-reference' ] );
		renderArea(
			<ContentArea
				content="[Tools](../reference/tools/tool-reference.md)"
				slugSet={ slugSet }
				pagePath="docs/admin-guides/tools-manager.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Tools' } );
		expect( link ).toHaveAttribute( 'href', '#/reference/tools/tool-reference' );
	} );

	it( 'leaves links to unindexed files untouched', () => {
		const slugSet = new Set( [ 'features/chat' ] );
		renderArea(
			<ContentArea
				content="[Internal](internal-notes.md)"
				slugSet={ slugSet }
				pagePath="docs/features/chat.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Internal' } );
		expect( link ).toHaveAttribute( 'href', 'internal-notes.md' );
	} );

	it( 'leaves absolute URLs untouched on local pages', () => {
		const slugSet = new Set( [ 'features/chat' ] );
		renderArea(
			<ContentArea
				content="[Site](https://example.com/x.md)"
				slugSet={ slugSet }
				pagePath="docs/features/chat.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Site' } );
		expect( link ).toHaveAttribute( 'href', 'https://example.com/x.md' );
	} );

	it( 'resolves a local directory link with trailing slash to its README slug', () => {
		const slugSet = new Set( [ 'getting-started/readme', 'features/chat/readme' ] );
		renderArea(
			<ContentArea
				content="[Getting Started](getting-started/)"
				slugSet={ slugSet }
				pagePath="docs/README.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Getting Started' } );
		expect( link ).toHaveAttribute( 'href', '#/getting-started/readme' );
	} );

	it( 'resolves a local directory link without trailing slash', () => {
		const slugSet = new Set( [ 'user-guides/chat/readme' ] );
		renderArea(
			<ContentArea
				content="[Chat](user-guides/chat)"
				slugSet={ slugSet }
				pagePath="docs/README.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Chat' } );
		expect( link ).toHaveAttribute( 'href', '#/user-guides/chat/readme' );
	} );

	it( 'falls back to an index slug then the directory slug itself', () => {
		const slugSet = new Set( [ 'reference/models' ] );
		renderArea(
			<ContentArea
				content="[Models](reference/models/)"
				slugSet={ slugSet }
				pagePath="docs/README.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Models' } );
		expect( link ).toHaveAttribute( 'href', '#/reference/models' );
	} );

	it( 'preserves the fragment on a directory link', () => {
		const slugSet = new Set( [ 'features/chat/readme' ] );
		renderArea(
			<ContentArea
				content="[Chat setup](features/chat/#setup)"
				slugSet={ slugSet }
				pagePath="docs/README.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Chat setup' } );
		expect( link ).toHaveAttribute( 'href', '#/features/chat/readme#setup' );
	} );

	it( 'leaves an unindexed directory link untouched', () => {
		const slugSet = new Set( [ 'features/chat' ] );
		renderArea(
			<ContentArea
				content="[Missing](does-not-exist/)"
				slugSet={ slugSet }
				pagePath="docs/README.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Missing' } );
		expect( link ).toHaveAttribute( 'href', 'does-not-exist/' );
	} );

	it( 'leaves a non-markdown file link untouched', () => {
		const slugSet = new Set( [ 'features/chat/readme' ] );
		renderArea(
			<ContentArea
				content="[Diagram](assets/diagram.png)"
				slugSet={ slugSet }
				pagePath="docs/README.md"
			/>
		);
		const link = screen.getByRole( 'link', { name: 'Diagram' } );
		expect( link ).toHaveAttribute( 'href', 'assets/diagram.png' );
	} );
} );
