// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview AssistantPanel — accessible "Ask AI" drawer / inline assistant.
 *
 * Answers are rendered as plain text (React-escaped — no raw HTML) with `[n]`
 * citations turned into links. History lives in component state only (never
 * persisted). The drawer traps focus, closes on Escape, returns focus to the
 * opener (handled by App) and supports starter questions, page/selection
 * context, refusals with support routing, and thumbs up/down feedback.
 *
 * @since 0.11.0
 */

import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { KeyboardEvent as ReactKeyboardEvent } from 'react';
import { __, format } from '../i18n';
import { askAssistant, postAssistantFeedback } from '../api/manifest-client';
import type { AssistantCitation, AssistantSupport } from '../api/manifest-client';

interface ChatMessage {
	role: 'user' | 'assistant';
	content: string;
	citations?: AssistantCitation[];
	no_answer?: boolean;
	support?: AssistantSupport;
	feedback?: 'up' | 'down' | '';
}

interface AssistantPanelProps {
	open?: boolean;
	onClose?: () => void;
	variant?: 'drawer' | 'inline';
	pageSlug?: string;
	pageTitle?: string;
	selection?: string;
	showStarters?: boolean;
}

const MAX_STARTERS = 6;
const MAX_HISTORY = 6;

export default function AssistantPanel( {
	open = true,
	onClose,
	variant = 'drawer',
	pageSlug = '',
	pageTitle = '',
	selection = '',
	showStarters = true,
}: AssistantPanelProps ) {
	const config = window.NVOOS_DOCS_HUB?.config ?? {};
	const starters = useMemo( () => {
		const list = Array.isArray( config.assistant_starters ) ? config.assistant_starters : [];
		return list.filter( ( item ): item is string => typeof item === 'string' && item.trim() !== '' ).slice( 0, MAX_STARTERS );
	}, [ config ] );

	const canFeedback = config.analytics_enabled === true || config.feedback_enabled === true;

	const [ messages, setMessages ] = useState< ChatMessage[] >( [] );
	const [ input, setInput ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const idPrefix = useId();
	const titleId = `${ idPrefix }-title`;
	const inputId = `${ idPrefix }-input`;
	const dialogRef = useRef< HTMLDivElement >( null );
	const inputRef = useRef< HTMLTextAreaElement >( null );

	// Focus management: move focus into the drawer on open, trap Tab inside,
	// and close on Escape.
	useEffect( () => {
		if ( ! open || variant !== 'drawer' ) {
			return;
		}
		const node = dialogRef.current;
		if ( ! node ) {
			return;
		}
		const getFocusable = () =>
			Array.from(
				node.querySelectorAll< HTMLElement >(
					'button:not([disabled]), textarea:not([disabled]), a[href], input:not([disabled]), [tabindex]:not([tabindex="-1"])'
				)
			);
		if ( inputRef.current ) {
			inputRef.current.focus();
		} else {
			getFocusable()[ 0 ]?.focus();
		}
		function onKeyDown( e: KeyboardEvent ) {
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				onClose?.();
				return;
			}
			if ( e.key !== 'Tab' ) {
				return;
			}
			const items = getFocusable();
			if ( ! items.length ) {
				return;
			}
			const first = items[ 0 ];
			const last = items[ items.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
		document.addEventListener( 'keydown', onKeyDown );
		return () => document.removeEventListener( 'keydown', onKeyDown );
	}, [ open, variant, onClose ] );

	async function submit( raw: string ) {
		const question = raw.trim();
		if ( ! question || busy ) {
			return;
		}
		const history = messages
			.slice( -MAX_HISTORY )
			.filter( ( m ) => m.role === 'user' || m.role === 'assistant' )
			.map( ( m ) => ( { role: m.role, content: m.content.slice( 0, 1200 ) } ) );
		setMessages( ( prev ) => [ ...prev, { role: 'user', content: question } ] );
		setInput( '' );
		setBusy( true );
		setError( '' );
		try {
			const res = await askAssistant( {
				question,
				page: pageSlug || undefined,
				selection: selection || undefined,
				history,
			} );
			setMessages( ( prev ) => [
				...prev,
				{
					role: 'assistant',
					content: typeof res.answer === 'string' ? res.answer : '',
					citations: Array.isArray( res.citations ) ? res.citations : [],
					no_answer: res.no_answer === true,
					support: res.support,
					feedback: '',
				},
			] );
		} catch ( err ) {
			const status = ( err as { status?: number } ).status;
			const rawMessage = err instanceof Error ? err.message : '';
			if ( status === 429 ) {
				setError( __( 'Too many questions right now. Please wait a moment and try again.' ) );
			} else if ( rawMessage && ! /^HTTP \d+/.test( rawMessage ) && rawMessage !== 'Invalid response' ) {
				setError( rawMessage );
			} else {
				setError( __( 'Could not get an answer. Please try again.' ) );
			}
		} finally {
			setBusy( false );
		}
	}

	async function sendFeedback( index: number, rating: 'up' | 'down' ) {
		const target = messages[ index ];
		if ( ! target || target.feedback ) {
			return;
		}
		const slug = pageSlug || target.citations?.[ 0 ]?.slug || '';
		setMessages( ( prev ) => prev.map( ( m, i ) => ( i === index ? { ...m, feedback: rating } : m ) ) );
		try {
			await postAssistantFeedback( rating, slug );
		} catch {
			// Best effort — the choice is already shown to the visitor.
		}
	}

	function renderAnswerText( content: string, citations: AssistantCitation[] ) {
		const parts = content.split( /(\[\d{1,3}\])/g );
		const byIndex: Record< string, AssistantCitation > = {};
		citations.forEach( ( citation, i ) => {
			byIndex[ String( citation.index ?? i + 1 ) ] = citation;
		} );
		return parts.map( ( part, i ) => {
			const match = /^\[(\d{1,3})\]$/.exec( part );
			if ( match && byIndex[ match[ 1 ] ] ) {
				const citation = byIndex[ match[ 1 ] ];
				return (
					<a key={ i } className="dh-assistant-cite" href={ citation.url } title={ citation.title }>
						{ part }
					</a>
				);
			}
			return <span key={ i }>{ part }</span>;
		} );
	}

	return (
		<div
			ref={ dialogRef }
			className={ `dh-assistant dh-assistant-${ variant }` }
			role={ variant === 'inline' ? 'region' : 'dialog' }
			aria-modal={ variant === 'inline' ? undefined : true }
			aria-labelledby={ titleId }
		>
			<div className="dh-assistant-header">
				<h2 id={ titleId } className="dh-assistant-title">
					{ __( 'Ask AI' ) }
				</h2>
				{ variant === 'drawer' && (
					<button
						type="button"
						className="dh-assistant-close"
						aria-label={ __( 'Close assistant' ) }
						onClick={ onClose }
					>
						×
					</button>
				) }
			</div>

			<div className="dh-assistant-body">
				{ pageTitle && (
					<p className="dh-assistant-context">{ format( __( 'Using page context: %s' ), pageTitle ) }</p>
				) }
				{ selection && <p className="dh-assistant-context">{ __( 'Including the selected text.' ) }</p> }

				{ showStarters && starters.length > 0 && messages.length === 0 && (
					<div className="dh-assistant-starters">
						<p className="dh-assistant-starters-title">{ __( 'Try asking:' ) }</p>
						<div className="dh-assistant-chips">
							{ starters.map( ( starter, index ) => (
								<button
									key={ index }
									type="button"
									className="dh-assistant-chip"
									disabled={ busy }
									onClick={ () => void submit( starter ) }
								>
									{ starter }
								</button>
							) ) }
						</div>
					</div>
				) }

				<div className="dh-assistant-messages" role="log" aria-live="polite" aria-relevant="additions">
					{ messages.map( ( message, index ) => (
						<div
							key={ index }
							className={ `dh-assistant-msg dh-assistant-msg-${ message.role }` }
						>
							<span className="dh-sr-only">
								{ message.role === 'user' ? __( 'You' ) : __( 'Assistant' ) }
							</span>
							{ message.role === 'user' ? (
								<p className="dh-assistant-bubble">{ message.content }</p>
							) : (
								<div className="dh-assistant-bubble">
									<p className="dh-assistant-answer">
										{ renderAnswerText( message.content, message.citations ?? [] ) }
									</p>
									{ message.citations && message.citations.length > 0 && (
										<div className="dh-assistant-sources">
											<p className="dh-assistant-sources-title">{ __( 'Sources' ) }</p>
											<ol className="dh-assistant-sources-list">
												{ message.citations.map( ( citation, ci ) => (
													<li key={ `${ citation.slug }-${ citation.anchor ?? '' }-${ ci }` }>
														<a href={ citation.url }>{ citation.title }</a>
													</li>
												) ) }
											</ol>
										</div>
									) }
									{ message.no_answer && message.support && ( message.support.email || message.support.url ) && (
										<div className="dh-assistant-support">
											<span className="dh-assistant-support-label">{ __( 'Need more help?' ) }</span>
											{ message.support.url && (
												<a href={ message.support.url } target="_blank" rel="noopener noreferrer">
													{ __( 'Contact support' ) }
												</a>
											) }
											{ message.support.email && (
												<a href={ `mailto:${ message.support.email }` }>{ message.support.email }</a>
											) }
										</div>
									) }
									{ canFeedback && (
										<div className="dh-assistant-feedback">
											{ message.feedback ? (
												<span className="dh-assistant-thanks">{ __( 'Thanks for your feedback' ) }</span>
											) : (
												<>
													<button
														type="button"
														className="dh-assistant-feedback-btn"
														aria-label={ __( 'Yes, this answer was helpful' ) }
														onClick={ () => void sendFeedback( index, 'up' ) }
													>
														{ __( '👍' ) }
													</button>
													<button
														type="button"
														className="dh-assistant-feedback-btn"
														aria-label={ __( 'No, this answer was not helpful' ) }
														onClick={ () => void sendFeedback( index, 'down' ) }
													>
														{ __( '👎' ) }
													</button>
												</>
											) }
										</div>
									) }
								</div>
							) }
						</div>
					) ) }
					{ busy && (
						<div className="dh-assistant-typing" role="status">
							<span className="dh-assistant-typing-dot" aria-hidden="true" />
							{ __( 'Thinking…' ) }
						</div>
					) }
				</div>

				{ error && (
					<div className="dh-assistant-error" role="alert">
						{ error }
					</div>
				) }
			</div>

			<div className="dh-assistant-footer">
				<form
					className="dh-assistant-form"
					onSubmit={ ( e ) => {
						e.preventDefault();
						void submit( input );
					} }
				>
					<label className="dh-sr-only" htmlFor={ inputId }>
						{ __( 'Ask a question about the documentation' ) }
					</label>
					<textarea
						ref={ inputRef }
						id={ inputId }
						className="dh-assistant-input"
						rows={ 2 }
						value={ input }
						placeholder={ __( 'Ask a question about the docs…' ) }
						disabled={ busy }
						onChange={ ( e ) => setInput( e.target.value ) }
						onKeyDown={ ( e: ReactKeyboardEvent< HTMLTextAreaElement > ) => {
							if ( e.key === 'Enter' && ! e.shiftKey ) {
								e.preventDefault();
								void submit( input );
							}
						} }
					/>
					<button
						type="submit"
						className="dh-assistant-send"
						disabled={ busy || input.trim() === '' }
					>
						{ __( 'Send' ) }
					</button>
				</form>
				<p className="dh-assistant-disclaimer">
					{ __( 'Answers are generated from these docs; verify critical details.' ) }
				</p>
			</div>
		</div>
	);
}

/**
 * Standalone inline assistant used by the `[nvoos_docs_assistant]` shortcode /
 * `nvoos/docs-assistant` block mount.
 */
export function AssistantStandalone( { showStarters = true }: { showStarters?: boolean } ) {
	return <AssistantPanel open variant="inline" showStarters={ showStarters } />;
}
