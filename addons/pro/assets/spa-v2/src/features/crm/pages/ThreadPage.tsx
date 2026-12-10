// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview ThreadPage — a deep-linked inbox conversation (Proposal 195 S3).
 *
 * `/crm/inbox/:id?channel=whatsapp` renders the same ConversationThread used
 * by the inbox, so a link from a notification or the timeline opens the exact
 * thread and keeps the gated reply path.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type JSX } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { useBootstrap } from '../../../hooks/useBootstrap';
import { CapabilityNotice } from '../../../components/shared/CapabilityNotice';
import { ContactsClient } from '../api/contacts';
import { ConversationThread } from '../components/ConversationThread';
import { useCrmStore } from '../store';

export function ThreadPage(): JSX.Element {
	const { id } = useParams< { id: string } >();
	const [ searchParams ] = useSearchParams();
	const contactId = Number.parseInt( id ?? '', 10 );
	const channel = searchParams.get( 'channel' ) ?? '';

	const { runtime, loading: bootstrapLoading } = useBootstrap();
	const endpoint = runtime?.endpoints.crm ?? '';
	const nonce = runtime?.nonce ?? '';
	const setUnread = useCrmStore( ( store ) => store.setUnread );

	const client = useMemo( () => new ContactsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ contactName, setContactName ] = useState( '' );

	useEffect( () => {
		if ( ! endpoint || ! Number.isFinite( contactId ) || contactId <= 0 ) {
			return;
		}
		const controller = new AbortController();
		client
			.get( contactId, controller.signal )
			.then( ( contact ) => {
				if ( contact ) {
					setContactName( contact.full_name );
				}
			} )
			.catch( () => {
				// The thread still renders with the numeric fallback.
			} );

		return () => controller.abort();
	}, [ client, endpoint, contactId ] );

	if ( bootstrapLoading ) {
		return (
			<p className="nvoos-pro-spa-tools-page__empty" role="status">
				{ __( 'Loading…', 'nvoos-pro-spa' ) }
			</p>
		);
	}

	if ( ! endpoint ) {
		return (
			<CapabilityNotice
				title={ __( 'Conversation unavailable', 'nvoos-pro-spa' ) }
				message={ __( 'The CRM endpoint is not exposed by this site.', 'nvoos-pro-spa' ) }
			/>
		);
	}

	if ( ! Number.isFinite( contactId ) || contactId <= 0 || '' === channel ) {
		return (
			<CapabilityNotice
				title={ __( 'Conversation not found', 'nvoos-pro-spa' ) }
				message={ sprintf(
					/* translators: %s: expected link shape */
					__( 'Open a conversation from the inbox, or use %s.', 'nvoos-pro-spa' ),
					`#/crm/inbox/{contactId}?channel={channel}`
				) }
			/>
		);
	}

	return (
		<section aria-label={ __( 'Conversation', 'nvoos-pro-spa' ) }>
			<p>
				<Link to="/crm/inbox">{ __( '← Back to inbox', 'nvoos-pro-spa' ) }</Link>
			</p>

			<ConversationThread
				contactId={ contactId }
				channel={ channel }
				contactName={ contactName }
				endpoint={ endpoint }
				nonce={ nonce }
				onSeen={ setUnread }
			/>
		</section>
	);
}
