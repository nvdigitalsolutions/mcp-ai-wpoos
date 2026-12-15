// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CRM store — shared console state for the CRM workspace.
 *
 * The unread count is written by the inbox surfaces after a seen write or a
 * reply and read by the workspace tab badge, so the list, the badge and Home
 * all show one number.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { create } from 'zustand';

interface CrmState {
	/** Unread conversation count for the current user. */
	unread: number;
	setUnread: ( unread: number ) => void;
}

export const useCrmStore = create< CrmState >( ( set ) => ( {
	unread: 0,
	setUnread: ( unread ) => set( { unread: Math.max( 0, unread ) } ),
} ) );
