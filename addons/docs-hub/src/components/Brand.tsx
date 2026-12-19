// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Brand identity helpers (0.17.0).
 *
 * Reads the server-resolved brand object from `window.NVOOS_DOCS_HUB.config.brand`
 * (see `NV_oOS_Docs_Hub_Brand` on the PHP side) and exposes small helpers for
 * the header link, wordmark, logo (light/dark) and footer. When no brand is
 * configured the component falls back to the built-in "Docs" label so the
 * existing appearance is unchanged.
 *
 * @since 0.17.0
 */

import { __ } from '../i18n';

export interface BrandConfig {
	name?: string;
	tagline?: string;
	logo_url?: string;
	logo_dark_url?: string;
	favicon_url?: string;
	accent?: string;
}

/**
 * Read the resolved brand config (never throws).
 */
export function getBrand(): BrandConfig {
	const brand = window.NVOOS_DOCS_HUB?.config?.brand;
	return brand && typeof brand === 'object' ? ( brand as BrandConfig ) : {};
}

/** Best-effort URL guard: only render absolute or root-relative http(s) URLs. */
export function isSafeUrl( value: unknown ): value is string {
	if ( typeof value !== 'string' || value.trim() === '' ) {
		return false;
	}
	const trimmed = value.trim();
	return /^https?:\/\//i.test( trimmed ) || trimmed.startsWith( '/' );
}

interface BrandLinkProps {
	/** Href the brand links to (usually the docs home). */
	href?: string;
}

/**
 * Header brand: logo (light/dark) + wordmark, linking home.
 *
 * Renders the configured logo as accessible image(s); the wordmark is real
 * text for accessibility/SEO. Falls back to the localized "Docs" label when
 * no brand name or logo is configured.
 */
export function BrandLink( { href = '#/' }: BrandLinkProps ) {
	const brand = getBrand();
	const name = brand.name?.trim() ?? '';
	const hasLogo = isSafeUrl( brand.logo_url );
	const hasDarkLogo = isSafeUrl( brand.logo_dark_url );
	const wordmark = name || __( 'Docs' );

	return (
		<a
			className="dh-header-brand-link"
			href={ href }
			aria-label={ name ? name : __( 'Documentation home' ) }
		>
			{ hasLogo && (
				<>
					<img
						className="dh-header-brand-logo dh-header-brand-logo--light"
						src={ brand.logo_url }
						alt=""
						width={ 28 }
						height={ 28 }
					/>
					{ hasDarkLogo && (
						<img
							className="dh-header-brand-logo dh-header-brand-logo--dark"
							src={ brand.logo_dark_url }
							alt=""
							width={ 28 }
							height={ 28 }
						/>
					) }
				</>
			) }
			<span className="dh-header-brand-wordmark">{ wordmark }</span>
		</a>
	);
}

interface BrandFooterProps {
	/** Contact/support email (optional). */
	contactEmail?: string;
	/** Social URLs (optional). */
	social?: string[];
}

/**
 * Branded footer: name, tagline, optional contact + social links.
 *
 * Renders nothing when there is no brand name or tagline to show, so the
 * existing (unbranded) layout keeps no extra chrome.
 */
export function BrandFooter( { contactEmail, social }: BrandFooterProps ) {
	const brand = getBrand();
	const name = brand.name?.trim() ?? '';
	const tagline = brand.tagline?.trim() ?? '';
	const links = Array.isArray( social ) ? social.filter( isSafeUrl ) : [];
	const mailTo =
		typeof contactEmail === 'string' && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test( contactEmail.trim() )
			? `mailto:${ contactEmail.trim() }`
			: '';

	if ( ! name && ! tagline ) {
		return null;
	}

	return (
		<footer className="dh-brand-footer">
			{ name && <span className="dh-brand-footer-name">{ name }</span> }
			{ tagline && <span>{ tagline }</span> }
			{ mailTo && <a href={ mailTo }>{ contactEmail }</a> }
			{ links.length > 0 && (
				<span className="dh-brand-footer-social">
					{ links.map( ( url ) => (
						<a key={ url } href={ url } rel="noopener noreferrer" target="_blank">
							{ url.replace( /^https?:\/\/(www\.)?/i, '' ).split( '/' )[ 0 ] }
						</a>
					) ) }
				</span>
			) }
		</footer>
	);
}
