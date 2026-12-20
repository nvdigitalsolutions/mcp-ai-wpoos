// SPDX-License-Identifier: MIT
/**
 * @fileoverview Drive the ADS ThemeToggle in BOTH of its modes.
 *
 * ThemeToggle is a single-button cycle when the registry has ≤ 3 themes
 * (light + dark + ≤ 1 brand) and a role=menu picker when it has more. A test
 * that only clicks the button assumes the cycle; once a second brand theme
 * ships (Proposal 216 added `misk-example`) the button opens the menu and a
 * bare click no longer changes the theme. These helpers make one call work in
 * either mode by clicking the button and, if a menu appears, picking the item.
 */
import { expect, type Page } from '@playwright/test';

/** Select a theme via the toggle, whether it cycles or opens the menu. */
export async function chooseTheme( page: Page, theme: string ): Promise< void > {
	const toggle = page.locator( '[data-theme-toggle]' );
	await toggle.click();

	const menu = page.locator( '[data-theme-menu]' );
	if ( ( await menu.count() ) > 0 && ( await menu.isVisible() ) ) {
		const item = page.locator( `[data-theme-choice="${ theme }"]` );
		await expect( item ).toBeVisible();
		await item.click();
	}

	// The attribute is the contract every test asserts on (light = absent).
	if ( theme === 'light' ) {
		await expect( page.locator( 'html' ) ).not.toHaveAttribute( 'data-theme' );
	} else {
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'data-theme', theme );
	}
}
