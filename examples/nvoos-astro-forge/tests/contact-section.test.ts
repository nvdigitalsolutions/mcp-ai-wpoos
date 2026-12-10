// SPDX-License-Identifier: MIT
/**
 * @fileoverview The rebuilt contact band (issue #7549) + footer ink.
 *
 * The source's contact band is theme-injected (absent from post_content), so a
 * one-pager lost both the band and its `#contact` anchor. The profile now
 * declares the copy; the form posts through Proposal 138's transport.
 */

import { mkdtemp, readFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { FORGE_ROOT, scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';
import { rmTemp } from './helpers/tmp.ts';

const tempDirs: string[] = [];

async function tempDir(): Promise<string> {
	const dir = await mkdtemp(path.join(os.tmpdir(), 'forge-contact-'));
	tempDirs.push(dir);
	return dir;
}

afterEach(async () => {
	await Promise.all(tempDirs.splice(0).map((dir) => rmTemp(dir)));
});

const CONTACT = {
	heading: 'Contact Us',
	blurb: 'Choose the access point that works best for you.',
	email: 'hello@example.test',
};

const PROFILE: SiteProfile = {
	url: 'https://virtuallyjamaica.com',
	name: 'Virtually Jamaica',
	shape: 'one-pager',
	collections: [
		{ slug: 'pages', restBase: 'wp/v2/pages', fields: [ 'id', 'slug', 'content' ], embed: true },
	],
	contact: CONTACT,
};

describe( 'contact band (issue #7549)', () => {
	it( 'carries the named bridge form into the manifest', async () => {
		// The designed enquiry surface posts through the SAME bridge as a rebuilt
		// band, so the WordPress form identifier has to survive scaffolding. With
		// no identifier the bridge answers `nvoos_forge_form_not_found`, which is
		// why the page refuses to render a form without one.
		const target = await tempDir();
		await scaffold( {
			profile: { ...PROFILE, forms: { delivery: 'bridge', form: '11199' } },
			targetDir: target,
			template: 'blog',
		} );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) ) as {
			forms?: { endpoint?: string; delivery?: string; form?: string };
		};
		expect( manifest.forms?.form ).toBe( '11199' );
		expect( manifest.forms?.delivery ).toBe( 'bridge' );
		// The endpoint defaults to the CMS origin's bridge namespace, never the
		// static host — the post-cutover origin bug the forms gate reports.
		expect( manifest.forms?.endpoint ).toBe( 'https://virtuallyjamaica.com/wp-json/nvoos-forge/v1' );
	} );

	it( 'carries the contact block into the manifest', async () => {
		const target = await tempDir();
		await scaffold( { profile: PROFILE, targetDir: target, template: 'blog' } );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) ) as {
			contact?: unknown;
		};
		expect( manifest.contact ).toEqual( CONTACT );
	} );

	it( 'renders the band from the front page with the #contact anchor', async () => {
		const target = await tempDir();
		await scaffold( { profile: PROFILE, targetDir: target, template: 'blog' } );

		const index = await readFile( path.join( target, 'src', 'pages', 'index.astro' ), 'utf8' );
		expect( index ).toContain( "import Contact from '../components/design/Contact.astro'" );
		expect( index ).toContain( '{contactBlock && !bodyHasContactBand && <Contact />}' );
		// The guard exists because the body's own enquiry band already renders the
		// contacts when it degrades (a form this build cannot post) — appending
		// `#contact` as well asked the same question twice on one page.
		expect( index ).toContain( "homeBands.some((band) => band.kind === 'form')" );

		const component = await readFile(
			path.join( target, 'src', 'components', 'design', 'Contact.astro' ),
			'utf8'
		);
		expect( component ).toContain( 'id="contact"' );
		// Proposal 138 transport ladder: direct route, then the bridge.
		expect( component ).toContain( "'/api/forms/submit'" );
		expect( component ).toContain( 'forms/submit' );
		expect( component ).toContain( 'data-ds-contact' );
		// Cloudflare's Email Address Obfuscation rewrites a mailto anchor's href and
		// its text, restoring them with JS: a no-JS parent gets a dead link and
		// "[email protected]". Both components that print an address opt out.
		expect( component ).toContain( '<!--email_off-->' );
		expect( component ).toContain( '<!--/email_off-->' );

		const form = await readFile(
			path.join( target, 'src', 'components', 'design', 'Form.astro' ),
			'utf8'
		);
		expect( form ).toContain( '<!--email_off-->' );
		expect( form ).toContain( '<!--/email_off-->' );
	} );

	it( 'omits the block when the profile declares no contact', async () => {
		const target = await tempDir();
		const profile: SiteProfile = { ...PROFILE, contact: undefined };
		await scaffold( { profile, targetDir: target, template: 'blog' } );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) ) as Record<
			string,
			unknown
		>;
		expect( manifest ).not.toHaveProperty( 'contact' );
	} );
} );

describe( 'virtuallyjamaica contact transport', () => {
	it( 'uses direct Brevo delivery to the client inbox', async () => {
		const profile = JSON.parse(
			await readFile( path.join( FORGE_ROOT, 'sites', 'virtuallyjamaica.json' ), 'utf8' )
		) as {
			deploy?: { runtime?: string };
			forms?: { delivery?: string; mail?: { provider?: string; from?: string; to?: string } };
		};

		// Proposal 138: `direct` requires the managed runtime plus a mail block —
		// a static build has nowhere to keep the provider key.
		expect( profile.deploy?.runtime ).toBe( 'managed' );
		expect( profile.forms?.delivery ).toBe( 'direct' );
		expect( profile.forms?.mail ).toMatchObject( {
			provider: 'brevo',
			to: 'info@virtuallyjamaica.com',
		} );
		// The sender must be on a domain authenticated at the provider.
		expect( profile.forms?.mail?.from ).toMatch( /@virtuallyjamaica\.com$/ );
		// Secrets are env-only — never in the profile.
		expect( JSON.stringify( profile ) ).not.toContain( 'API_KEY' );
	} );
} );

describe( 'footer ink', () => {
	it( 'renders footer copy in body ink, not the muted token', async () => {
		const css = await readFile(
			path.join( FORGE_ROOT, 'templates', 'blog', 'src', 'styles', 'global.css' ),
			'utf8'
		);
		expect( css ).toMatch( /\.site-footer\s*\{[^}]*color:\s*var\(--forge-ink\)/s );
		expect( css ).toMatch( /\.site-footer-sub\s*\{[^}]*var\(--forge-footer-ink,\s*var\(--forge-ink\)\)/s );
	} );
} );

describe( 'turnstile ingress', () => {
	const TURNSTILE = { siteKey: '1x00000000000000000000AA' };

	it( 'carries the widget config into the manifest', async () => {
		const target = await tempDir();
		await scaffold( {
			profile: { ...PROFILE, forms: { delivery: 'bridge', form: '11199', turnstile: TURNSTILE } },
			targetDir: target,
			template: 'blog',
		} );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) ) as {
			forms?: { turnstile?: { siteKey?: string; action?: string } };
		};
		expect( manifest.forms?.turnstile ).toEqual( { ...TURNSTILE, action: 'nvoos_forge_form' } );
	} );

	it( 'refuses a turnstile action the bridge would reject', async () => {
		const target = await tempDir();
		await expect(
			scaffold( {
				profile: { ...PROFILE, forms: { delivery: 'bridge', form: '11199', turnstile: { ...TURNSTILE, action: 'contact' } } },
				targetDir: target,
				template: 'blog',
			} )
		).rejects.toThrow( /nvoos_forge_form/ );
	} );
	it( 'renders the widget and sends the token on both transports', async () => {
		const target = await tempDir();
		await scaffold( {
			profile: { ...PROFILE, forms: { delivery: 'bridge', form: '11199', turnstile: TURNSTILE } },
			targetDir: target,
			template: 'blog',
		} );

		const contact = await readFile( path.join( target, 'src', 'components', 'design', 'Contact.astro' ), 'utf8' );
		expect( contact ).toContain( 'class="cf-turnstile"' );
		expect( contact ).toContain( 'data-sitekey={turnstileKey}' );
		// The enhanced path must be JSON: multipart is only the no-JS carrier,
		// and the bridge parses a JSON `fields` object.
		expect( contact ).toContain( 'JSON.stringify(payload)' );
		expect( contact ).not.toContain( 'body: new FormData(formEl)' );
		// The token travels beside the fields, read at submit time.
		expect( contact ).toContain( '[name="cf-turnstile-response"]' );
		expect( contact ).toContain( 'token: tokenEl ? tokenEl.value' );
		// `0` is numeric-but-stale, which the bridge spam ladder silently discards.
		expect( contact ).not.toContain( 'name="timestamp" value="0"' );

		const form = await readFile( path.join( target, 'src', 'components', 'design', 'Form.astro' ), 'utf8' );
		expect( form ).toContain( '[name="cf-turnstile-response"]' );
		expect( form ).toContain( "'cf-turnstile-response'].includes" );
		expect( form ).toContain( 'token:' );

		// Tokens are single-use and expire after 300 s: a retry needs a fresh one.
		expect( contact ).toContain( 'turnstile?.reset()' );
		expect( form ).toContain( 'turnstile?.reset()' );
	} );
} );
