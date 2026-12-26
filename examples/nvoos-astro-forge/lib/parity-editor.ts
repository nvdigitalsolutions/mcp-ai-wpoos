// SPDX-License-Identifier: MIT
/**
 * @fileoverview The parity loop's EDITOR step (Proposal 230 §3.2).
 *
 * The last step of the loop: given the ranked findings from TRIAGE, propose
 * the single next CSS edit. It is ADVISORY BY DESIGN — it never applies the
 * edit, never votes on whether a band passes, and the finding is re-measured
 * after a human (or an agent) applies it, so the math gate stays the arbiter.
 *
 *   1. `proposeEdits` — deterministic, model-free: one `EditSuggestion` per
 *      finding (selector + property + current + suggested + a reasons line),
 *      derived from the same source/built values the finding carries.
 *   2. `refineWithModel` — OPTIONAL: send the top suggestions to a local
 *      OpenAI-compatible model (Ollama/LM Studio, temperature 0, JSON only)
 *      for a one-line rationale. A malformed answer is dropped, never thrown.
 *   3. `buildEditorProposal` — `{ findings, edits, next?, rationale? }`, the
 *      shape written to `parity-edits-pass-N.json` and printed to the pass
 *      markdown.
 *
 * The loop's `onTriage` hook consumes this; nothing here can fail a run.
 */

import { rankFindings, suggestFix, type TriageModel, type TriagedFinding } from './parity-triage.ts';
import type { ParityFinding } from './parity-contract.ts';

/** One advisory CSS edit derived from a single finding. */
export interface EditSuggestion {
	/** 1-based rank (mirrors the finding's rank). */
	rank: number;
	/** The finding this edit answers. */
	finding: ParityFinding;
	/** The selector whose declaration the edit would change. */
	selector: string;
	/** The CSS declaration property (e.g. `padding-top`, `border-radius`). */
	property: string;
	/** The value currently measured on the built side (may be empty). */
	current?: string;
	/** The value the source measures (the target — never invented). */
	suggested?: string;
	/** A one-line, mechanical reason: what would change and by how much. */
	reason: string;
	/** `css` for a declaration edit, `markup` when the element is absent. */
	kind: 'css' | 'markup';
	/** Always true: an advisory suggestion is never applied automatically. */
	advisory: true;
}

/** The editor proposal the loop writes per pass. */
export interface EditorProposal {
	/** The ranked findings the edits were derived from. */
	findings: TriagedFinding[];
	/** The proposed edits, deterministic order (rank asc). */
	edits: EditSuggestion[];
	/** The single next edit, formatted for the pass file (the #1 edit). */
	next?: string;
	/** An optional model rationale (advisory; absent when no model answered). */
	rationale?: string;
}

/**
 * The selector a finding's edit targets.
 *
 * A `parity.missing` finding names the element as its `target` and the
 * selector in `property` (the source rule the build lacks); every other
 * finding keeps the target name and the CSS property. A selector-shaped
 * property (`.foo`) is treated as the selector either way.
 */
function editSelector( finding: ParityFinding ): { selector: string; property: string; kind: 'css' | 'markup' } {
	// A property that looks like a selector (starts with `.`/`#` or contains a
	// combinator) is the absent element's rule, not a CSS property.
	const propertyLooksLikeSelector = finding.property.startsWith( '.' ) || finding.property.startsWith( '#' );
	if ( finding.code === 'parity.missing' && propertyLooksLikeSelector ) {
		return { selector: finding.property, property: 'display', kind: 'markup' };
	}
	return { selector: finding.target, property: finding.property, kind: 'css' };
}

/**
 * Derive one advisory edit per finding — deterministic, model-free.
 *
 * The suggested value is ALWAYS the source's measured value (or the nearest
 * 4px step for an off-scale warning); an edit never invents a value the
 * design did not measure. Result is in rank order.
 */
export function proposeEdits( findings: ParityFinding[] ): EditSuggestion[] {
	return rankFindings( findings ).map( ( triaged ) => {
		const { selector, property, kind } = editSelector( triaged );
		const reason = suggestFix( triaged );
		if ( triaged.code === 'parity.missing' ) {
			return {
				rank: triaged.rank,
				finding: triaged,
				selector,
				property,
				reason,
				kind,
				advisory: true as const,
			};
		}
		if ( triaged.code === 'parity.off-scale' ) {
			return {
				rank: triaged.rank,
				finding: triaged,
				selector,
				property,
				current: triaged.built,
				suggested: triaged.built,
				reason,
				kind,
				advisory: true as const,
			};
		}
		return {
			rank: triaged.rank,
			finding: triaged,
			selector,
			property,
			current: triaged.built,
			suggested: triaged.source,
			reason,
			kind,
			advisory: true as const,
		};
	} );
}

/** The #1 edit rendered as the single next line ("[1] selector { property: x → y }"). */
export function formatEdit( edit: EditSuggestion ): string {
	if ( edit.kind === 'markup' ) {
		return `[${ edit.rank }] render \`${ edit.selector }\` (marked ${ edit.property }) — ${ edit.reason }`;
	}
	const arrow =
		edit.current !== undefined && edit.suggested !== undefined && edit.current !== edit.suggested
			? `${ edit.current } → ${ edit.suggested }`
			: ( edit.suggested ?? edit.current ?? '' );
	return `[${ edit.rank }] \`${ edit.selector }\` { ${ edit.property }: ${ arrow } } — ${ edit.reason }`;
}

/**
 * Ask a local model for a one-line rationale on the proposed edits.
 *
 * Advisory only: temperature 0, a terse system prompt that names the rule
 * ("you name the next edit; you never decide whether a band passes"), and a
 * JSON parse that accepts only an object with a string `rationale`. Any
 * failure — network, timeout, non-2xx, malformed body — returns undefined.
 */
export async function refineWithModel(
	edits: EditSuggestion[],
	model: TriageModel,
	timeoutMs = 60000
): Promise< string | undefined > {
	if ( edits.length === 0 ) {
		return undefined;
	}
	const top = edits.slice( 0, 8 );
	const controller = new AbortController();
	const timer = setTimeout( () => controller.abort(), timeoutMs );
	try {
		const response = await fetch( `${ model.base }/v1/chat/completions`, {
			method: 'POST',
			headers: { 'content-type': 'application/json' },
			signal: controller.signal,
			body: JSON.stringify( {
				model: model.model,
				temperature: 0,
				messages: [
					{
						role: 'system',
						content:
							'You suggest the next CSS edit for visual parity between a design and its rebuild. You only explain, in ONE sentence, why this edit is the best next step. The math gate decides pass/fail; you never decide that, and you never invent values the design did not measure. Reply with JSON only: {"rationale":"..."}',
					},
					{
						role: 'user',
						content: JSON.stringify(
							top.map( ( edit ) => ( {
								rank: edit.rank,
								kind: edit.kind,
								selector: edit.selector,
								property: edit.property,
								current: edit.current,
								suggested: edit.suggested,
								reason: edit.reason,
							} ) )
						),
					},
				],
			} ),
		} );
		if ( ! response.ok ) {
			return undefined;
		}
		const payload = ( await response.json() ) as { choices?: Array< { message?: { content?: string } } > };
		const raw = payload.choices?.[ 0 ]?.message?.content ?? '';
		const fenced = /```(?:json)?\s*([\s\S]*?)```/i.exec( raw );
		const candidate = ( fenced ? fenced[ 1 ] : raw ).trim();
		const start = candidate.indexOf( '{' );
		const end = candidate.lastIndexOf( '}' );
		if ( start === -1 || end <= start ) {
			return undefined;
		}
		const parsed = JSON.parse( candidate.slice( start, end + 1 ) ) as { rationale?: unknown };
		return typeof parsed.rationale === 'string' && parsed.rationale.trim().length > 0
			? parsed.rationale
			: undefined;
	} catch {
		return undefined;
	} finally {
		clearTimeout( timer );
	}
}

/**
 * Build the editor proposal for a pass: the deterministic edits and, when a
 * model is given, its advisory rationale. Never throws.
 */
export async function buildEditorProposal(
	findings: ParityFinding[],
	model?: TriageModel,
	timeoutMs = 60000
): Promise< EditorProposal > {
	const edits = proposeEdits( findings );
	const proposal: EditorProposal = {
		findings: rankFindings( findings ),
		edits,
		...( edits.length > 0 ? { next: formatEdit( edits[ 0 ] ) } : {} ),
	};
	if ( model && edits.length > 0 ) {
		const rationale = await refineWithModel( edits, model, timeoutMs );
		if ( rationale ) {
			proposal.rationale = rationale;
		}
	}
	return proposal;
}
