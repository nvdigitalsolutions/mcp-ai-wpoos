// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Assistant context — lets page components open the AI assistant drawer with
 * page context (slug/title/selection) without prop drilling.
 *
 * @since 0.11.0
 */

import { createContext, useContext } from 'react';

export interface AssistantPageContext {
	slug?: string;
	title?: string;
	selection?: string;
}

export interface AssistantLauncher {
	open: ( context?: AssistantPageContext ) => void;
}

export const AssistantContext = createContext< AssistantLauncher >( {
	open: () => {},
} );

/**
 * Access the assistant launcher.
 */
export function useAssistant(): AssistantLauncher {
	return useContext( AssistantContext );
}

/**
 * Whether the assistant is enabled for this page load.
 */
export function isAssistantEnabled(): boolean {
	return window.NVOOS_DOCS_HUB?.config?.assistant_enabled === true;
}
