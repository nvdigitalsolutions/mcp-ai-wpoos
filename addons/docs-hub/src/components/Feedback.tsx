// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Feedback — accessible page/section/code feedback widget.
 *
 * Renders only when `feedback_enabled` is true in the injected config and the
 * requested kind is listed in `feedback_types`. Votes are deduplicated per
 * page/kind/anchor in sessionStorage; posting is non-blocking with a quiet
 * inline error state and a live status region for success.
 *
 * @since 0.8.0
 */

import { useId, useState } from 'react';
import { __ } from '../i18n';
import { postFeedback } from '../api/manifest-client';

export type FeedbackKind = 'page' | 'section' | 'code';

interface FeedbackConfig {
	feedback_enabled?: boolean;
	feedback_types?: string[];
	feedback_collect_email?: boolean;
}

function getFeedbackConfig(): FeedbackConfig {
	return ( window.NVOOS_DOCS_HUB?.config ?? {} ) as FeedbackConfig;
}

/**
 * Whether feedback of a given kind is enabled for this page load.
 *
 * @param kind Feedback kind.
 * @return True when enabled.
 */
export function isFeedbackEnabled( kind: FeedbackKind ): boolean {
	const config = getFeedbackConfig();
	if ( config.feedback_enabled !== true ) {
		return false;
	}
	const types = Array.isArray( config.feedback_types ) ? config.feedback_types : [ 'page' ];
	return types.includes( kind );
}

/**
 * Deterministic short hash for a code block (used as `code_hash`).
 *
 * @param text Code text.
 * @return Hex hash string.
 */
export function hashCode( text: string ): string {
	let hash = 5381;
	for ( let i = 0; i < text.length; i++ ) {
		hash = ( ( hash << 5 ) + hash + text.charCodeAt( i ) ) >>> 0;
	}
	return hash.toString( 16 ).padStart( 8, '0' ) + text.length.toString( 16 );
}

function readSubmitted( key: string ): boolean {
	try {
		return sessionStorage.getItem( key ) === '1';
	} catch {
		return false;
	}
}

function markSubmitted( key: string ): void {
	try {
		sessionStorage.setItem( key, '1' );
	} catch {
		// Ignore storage failures (private mode / quota).
	}
}

interface FeedbackProps {
	/** Current documentation page slug. */
	slug: string;
	/** Feedback kind: page (default), section or code. */
	kind?: FeedbackKind;
	/** Heading anchor for section feedback. */
	sectionAnchor?: string;
	/** Code hash for code-block feedback. */
	codeHash?: string;
	/** Compact inline variant (section/code). */
	compact?: boolean;
}

export default function Feedback( {
	slug,
	kind = 'page',
	sectionAnchor = '',
	codeHash = '',
	compact = false,
}: FeedbackProps ) {
	const config = getFeedbackConfig();
	const enabled = isFeedbackEnabled( kind );
	const storageKey = `nvoos_dh_feedback_${ slug }_${ kind }_${ sectionAnchor || codeHash || '' }`;
	const [ rating, setRating ] = useState< 'up' | 'down' | '' >( '' );
	const [ comment, setComment ] = useState( '' );
	const [ email, setEmail ] = useState( '' );
	const [ formOpen, setFormOpen ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ submitted, setSubmitted ] = useState< boolean >( () => readSubmitted( storageKey ) );
	const [ failed, setFailed ] = useState( false );
	const idPrefix = useId();

	if ( ! enabled ) {
		return null;
	}

	const prompt =
		kind === 'section'
			? __( 'Was this section helpful?' )
			: kind === 'code'
				? __( 'Was this code helpful?' )
				: __( 'Was this page helpful?' );

	async function send( chosen: 'up' | 'down' | '' ) {
		if ( busy || chosen === '' ) {
			return;
		}
		setBusy( true );
		setFailed( false );
		try {
			await postFeedback( {
				slug,
				kind,
				rating: chosen,
				comment,
				section_anchor: sectionAnchor,
				code_hash: codeHash,
				page_url: typeof window !== 'undefined' ? window.location.href : '',
				email:
					kind === 'page' && config.feedback_collect_email === true && email.trim() !== ''
						? email.trim()
						: undefined,
				nvoos_docs_hp: '',
			} );
			markSubmitted( storageKey );
			setSubmitted( true );
			setFormOpen( false );
		} catch {
			setFailed( true );
		} finally {
			setBusy( false );
		}
	}

	function choose( chosen: 'up' | 'down' ) {
		setRating( chosen );
		if ( compact ) {
			void send( chosen );
		} else {
			setFormOpen( true );
		}
	}

	if ( submitted ) {
		return (
			<div className={ `dh-feedback dh-feedback-${ compact ? 'compact' : 'page' }` } role="status">
				{ __( 'Thanks for your feedback' ) }
			</div>
		);
	}

	const buttons = (
		<div className="dh-feedback-buttons">
			<button
				type="button"
				className="dh-feedback-btn"
				aria-label={ __( 'Yes, this was helpful' ) }
				aria-pressed={ rating === 'up' }
				disabled={ busy }
				onClick={ () => choose( 'up' ) }
			>
				{ compact ? __( '👍' ) : __( '👍 Yes' ) }
			</button>
			<button
				type="button"
				className="dh-feedback-btn"
				aria-label={ __( 'No, this was not helpful' ) }
				aria-pressed={ rating === 'down' }
				disabled={ busy }
				onClick={ () => choose( 'down' ) }
			>
				{ compact ? __( '👎' ) : __( '👎 No' ) }
			</button>
		</div>
	);

	if ( compact ) {
		return (
			<div className="dh-feedback dh-feedback-compact">
				<span className="dh-feedback-question">{ prompt }</span>
				{ buttons }
				{ failed && (
					<span className="dh-feedback-error" role="alert">
						{ __( 'Could not submit feedback. Please try again.' ) }
					</span>
				) }
			</div>
		);
	}

	return (
		<section className="dh-feedback dh-feedback-page" aria-label={ __( 'Page feedback' ) }>
			<p className="dh-feedback-question">{ prompt }</p>
			{ ! formOpen && buttons }
			{ formOpen && (
				<form
					className="dh-feedback-form"
					onSubmit={ ( e ) => {
						e.preventDefault();
						void send( rating );
					} }
				>
					<label className="dh-feedback-label" htmlFor={ `${ idPrefix }-comment` }>
						{ __( 'Add a comment (optional)' ) }
					</label>
					<textarea
						id={ `${ idPrefix }-comment` }
						className="dh-feedback-comment"
						rows={ 3 }
						value={ comment }
						placeholder={ __( 'Tell us what could be better…' ) }
						onChange={ ( e ) => setComment( e.target.value ) }
					/>
					{ config.feedback_collect_email === true && (
						<>
							<label className="dh-feedback-label" htmlFor={ `${ idPrefix }-email` }>
								{ __( 'Email (optional)' ) }
							</label>
							<input
								id={ `${ idPrefix }-email` }
								type="email"
								className="dh-feedback-email"
								value={ email }
								onChange={ ( e ) => setEmail( e.target.value ) }
							/>
						</>
					) }
					<div className="dh-feedback-actions">
						<button type="submit" className="dh-feedback-submit" disabled={ busy }>
							{ __( 'Submit feedback' ) }
						</button>
					</div>
					{ failed && (
						<p className="dh-feedback-error" role="alert">
							{ __( 'Could not submit feedback. Please try again.' ) }
						</p>
					) }
				</form>
			) }
		</section>
	);
}
