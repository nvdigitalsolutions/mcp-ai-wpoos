// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview ConversationThread — one inbox thread and its gated reply box (S3).
 *
 * Replies always go through `POST /crm/conversations/{id}/reply`, which
 * delegates to the channel's send tool. A blocked send renders the gate
 * reasons; a closed WhatsApp window additionally offers the template retry
 * (WCAG-safe: a plain button, no gesture).
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { useEffect, useMemo, useState, type FormEvent, type JSX } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import {
	ConversationsClient,
	gateReason,
	replyGate,
	type CrmConversationMessage,
	type CrmReplyGate,
} from '../api/conversations';
import { formatDate } from '../format';

export interface ConversationThreadProps {
	contactId: number;
	/** Channel slug for the thread and the reply. */
	channel: string;
	contactName?: string;
	endpoint: string;
	nonce: string;
	/** Called with the fresh unread count after the thread is marked seen. */
	onSeen?: ( unread: number ) => void;
	/** Called after a successful reply. */
	onReplied?: () => void;
}

export function ConversationThread( {
	contactId,
	channel,
	contactName,
	endpoint,
	nonce,
	onSeen,
	onReplied,
}: ConversationThreadProps ): JSX.Element {
	const client = useMemo( () => new ConversationsClient( { endpoint, nonce } ), [ endpoint, nonce ] );

	const [ messages, setMessages ] = useState< CrmConversationMessage[] >( [] );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ reloadToken, setReloadToken ] = useState( 0 );

	const [ subject, setSubject ] = useState( '' );
	const [ body, setBody ] = useState( '' );
	const [ sending, setSending ] = useState( false );
	const [ notice, setNotice ] = useState< string | null >( null );
	const [ gate, setGate ] = useState< CrmReplyGate | null >( null );
	const [ formError, setFormError ] = useState< string | null >( null );

	useEffect( () => {
		if ( ! endpoint || contactId <= 0 ) {
			return;
		}
		const controller = new AbortController();
		setLoading( true );
		setError( null );
		client
			.messages( contactId, { channel, limit: 100, signal: controller.signal } )
			.then( ( rows ) => {
				setMessages( rows );
				setLoading( false );
			} )
			.catch( ( err: unknown ) => {
				if ( err instanceof Error && err.name === 'AbortError' ) {
					return;
				}
				setError( err instanceof Error ? err.message : __( 'Failed to load the thread.', 'nvoos-pro-spa' ) );
				setLoading( false );
			} );

		// Opening the thread clears its unread flag for this user.
		client
			.markSeen( contactId, channel )
			.then( ( unread ) => onSeen?.( unread ) )
			.catch( () => {
				// A failed seen write must not block reading the thread.
			} );

		return () => controller.abort();
	}, [ client, endpoint, contactId, channel, reloadToken ] );

	const send = ( allowTemplate = false ): void => {
		setFormError( null );
		setGate( null );
		setNotice( null );

		const text = body.trim();

		if ( '' === text ) {
			setFormError( __( 'Write a message first.', 'nvoos-pro-spa' ) );
			return;
		}
		if ( 'email' === channel && '' === subject.trim() ) {
			setFormError( __( 'An email reply needs a subject.', 'nvoos-pro-spa' ) );
			return;
		}

		setSending( true );
		client
			.reply( contactId, {
				channel,
				message: text,
				subject: 'email' === channel ? subject.trim() : undefined,
				allowTemplate,
			} )
			.then( () => {
				setSending( false );
				setBody( '' );
				if ( 'email' !== channel ) {
					setSubject( '' );
				}
				setNotice( __( 'Reply sent.', 'nvoos-pro-spa' ) );
				onReplied?.();
			} )
			.catch( ( err: unknown ) => {
				setSending( false );
				const parsed = replyGate( err );
				if ( parsed ) {
					setGate( parsed );
				} else {
					setError( err instanceof Error ? err.message : __( 'Failed to send the reply.', 'nvoos-pro-spa' ) );
				}
			} );
	};

	const onSubmit = ( event: FormEvent< HTMLFormElement > ): void => {
		event.preventDefault();
		send( false );
	};

	return (
		<section
			className="nvoos-pro-spa-crm-thread"
			aria-label={ sprintf(
				/* translators: %s: contact name */
				__( 'Conversation with %s', 'nvoos-pro-spa' ),
				contactName || `#${ contactId }`
			) }
		>
			<header className="nvoos-pro-spa-crm-detail__header">
				<h3 className="nvoos-pro-spa-crm-detail__title">
					{ contactName || sprintf(
						/* translators: %d: contact id */
						__( 'Contact #%d', 'nvoos-pro-spa' ),
						contactId
					) }
				</h3>
				<span className="nvoos-pro-spa-tools-list__badge">{ channel }</span>
			</header>

			{ error ? (
				<div className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
					<p>{ error }</p>
					<button
						type="button"
						className="nvoos-pro-spa-page__retry"
						onClick={ () => setReloadToken( ( token ) => token + 1 ) }
					>
						{ __( 'Retry', 'nvoos-pro-spa' ) }
					</button>
				</div>
			) : null }

			{ loading && messages.length === 0 ? (
				<p className="nvoos-pro-spa-tools-page__empty" role="status">
					{ __( 'Loading the thread…', 'nvoos-pro-spa' ) }
				</p>
			) : messages.length === 0 ? (
				<p className="nvoos-pro-spa-tools-page__empty" role="status">
					{ __( 'No inbound messages on this channel yet.', 'nvoos-pro-spa' ) }
				</p>
			) : (
				<ol className="nvoos-pro-spa-crm-thread__messages">
					{ messages.map( ( message ) => (
						<li key={ message.id } className="nvoos-pro-spa-crm-thread__message">
							<div className="nvoos-pro-spa-crm-thread__meta">
								<strong>{ message.sender_name || message.sender_email || message.channel }</strong>
								<span className="nvoos-pro-spa-crm-timeline__at">
									{ formatDate( message.logged_at || message.date ) }
								</span>
							</div>
							{ message.subject ? (
								<p className="nvoos-pro-spa-crm-thread__subject">{ message.subject }</p>
							) : null }
							<p className="nvoos-pro-spa-crm-thread__body">{ message.body }</p>
						</li>
					) ) }
				</ol>
			) }

			{ notice ? (
				<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--success" role="status">
					{ notice }
				</p>
			) : null }

			{ gate ? (
				<div className="nvoos-pro-spa-crm-gate" role="alert">
					<p className="nvoos-pro-spa-crm-gate__title">{ gateReason( gate ) }</p>
					{ gate.codes.length > 0 ? (
						<p className="nvoos-pro-spa-crm-gate__codes">
							{ gate.codes.join( ', ' ) }
						</p>
					) : null }
					{ gate.template_available ? (
						<button
							type="button"
							className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
							disabled={ sending }
							onClick={ () => send( true ) }
						>
							{ __( 'Send as an approved template', 'nvoos-pro-spa' ) }
						</button>
					) : null }
				</div>
			) : null }

			<form className="nvoos-pro-spa-records-search" onSubmit={ onSubmit }>
				{ 'email' === channel ? (
					<>
						<label className="nvoos-pro-spa-records-search__label" htmlFor={ `crm-reply-subject-${ contactId }` }>
							{ __( 'Subject', 'nvoos-pro-spa' ) }
						</label>
						<input
							id={ `crm-reply-subject-${ contactId }` }
							type="text"
							className="nvoos-pro-spa-records-search__input"
							value={ subject }
							onChange={ ( event ) => setSubject( event.target.value ) }
						/>
					</>
				) : null }

				<label className="nvoos-pro-spa-records-search__label" htmlFor={ `crm-reply-body-${ contactId }` }>
					{ __( 'Reply', 'nvoos-pro-spa' ) }
				</label>
				<textarea
					id={ `crm-reply-body-${ contactId }` }
					className="nvoos-pro-spa-records-search__input"
					rows={ 3 }
					value={ body }
					onChange={ ( event ) => setBody( event.target.value ) }
				/>

				{ formError ? (
					<p className="nvoos-pro-spa-page__message nvoos-pro-spa-page__message--error" role="alert">
						{ formError }
					</p>
				) : null }

				<button
					type="submit"
					className="nvoos-pro-spa-page__retry nvoos-pro-spa-page__retry--primary"
					disabled={ sending }
				>
					{ sending ? __( 'Sending…', 'nvoos-pro-spa' ) : __( 'Send reply', 'nvoos-pro-spa' ) }
				</button>
			</form>
		</section>
	);
}
