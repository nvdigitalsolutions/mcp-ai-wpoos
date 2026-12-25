// SPDX-License-Identifier: MIT
/**
 * @fileoverview The parity loop's TRIAGE step (Proposal 230 §3.2).
 *
 * AI as triage, never the verdict: the math gate (checkParity + SSIM) decides
 * whether a band passes; this module only NAMES the next fix so a human (or an
 * agent) does not have to re-read the findings. It is advisory by design:
 *
 *   1. `rankFindings` — deterministic, model-free: order the findings by
 *      severity (fail before warn), then by the size of the delta (the biggest
 *      drift first — the Layout Instability "biggest contributors" precedent).
 *   2. `suggestFix` — a deterministic, templated "next fix" per finding family
 *      (padding/gap: "set X to `<source>`"; radius: "border-radius: <source>";
 *      overlay: "missing overlay ..."). No model, always available.
 *   3. `triageWithModel` — OPTIONAL: send the ranked findings to a local
 *      OpenAI-compatible model (Ollama/LM Studio, the `content-review` pattern)
 *      for a one-line rationale. Its answer is advisory and never applied.
 *
 * The loop's `onTriage` hook consumes this; nothing here can fail a run.
 */

import type { ParityFinding } from './parity-contract.ts';

/** One ranked finding with its templated next-fix suggestion. */
export interface TriagedFinding extends ParityFinding {
	/** 1-based rank (biggest, most severe first). */
	rank: number;
	/** The templated next fix ("set padding-top to `0px`"). */
	fix: string;
}

/** The proposal the triage step produces for a pass. */
export interface TriageProposal {
	/** The findings, ranked, each with a `fix`. */
	findings: TriagedFinding[];
	/** The single next edit to try (the #1 ranked finding's fix), when any. */
	next?: string;
	/** An optional model rationale (advisory; absent when no model answered). */
	rationale?: string;
}

/** Severity weight for ranking: a fail outranks any warn. */
function severityWeight( severity: ParityFinding[ 'severity' ] ): number {
	return severity === 'fail' ? 1000 : 0;
}

/**
 * Rank the findings: fail before warn, then the largest numeric delta first
 * (the Layout Instability "biggest contributors" precedent), then by target
 * name so the order is deterministic on ties.
 */
export function rankFindings( findings: ParityFinding[] ): TriagedFinding[] {
	const ranked = [ ...findings ]
		.map( ( finding ) => ( {
			...finding,
			rank: 0,
			fix: suggestFix( finding ),
			_weight: severityWeight( finding.severity ) + Math.abs( finding.delta ?? 0 ),
		} ) )
		.sort( ( a, b ) => {
			if ( b._weight !== a._weight ) {
				return b._weight - a._weight;
			}
			if ( a.target !== b.target ) {
				return a.target.localeCompare( b.target );
			}
			return a.property.localeCompare( b.property );
		} );
	return ranked.map( ( entry, index ) => {
		const { _weight, ...rest } = entry;
		void _weight;
		return { ...rest, rank: index + 1 };
	} );
}

/**
 * The templated next-fix line for a deterministic finding.
 *
 * Deliberately mechanical: a delta names the source value, so the fix is
 * "make the built value `source`". An overlay/selector missing says add it (or
 * check its selector). A non-px delta (colour, font-size) says to align it.
 */
export function suggestFix( finding: ParityFinding ): string {
	const target = finding.target;
	if ( finding.code === 'parity.missing' ) {
		return `\`${ target }\` is absent from the built page — check its selector (\`${ finding.property }\`) or render the element.`;
	}
	if ( finding.code === 'parity.off-scale' ) {
		return `\`${ target }\` ${ finding.property } is ${ finding.built }; nearest 4px step is the suggested value (advisory — a source value off-scale is not a bug).`;
	}
	const expected = finding.source ?? '';
	const actual = finding.built ?? '';
	const delta = finding.delta;
	if ( delta !== undefined ) {
		const direction = ( actual && expected && parseFloat( actual ) > parseFloat( expected ) ) ? 'decrease' : 'increase';
		return `\`${ target }\` ${ finding.property }: ${ direction } from ${ actual } to ${ expected } (Δ${ Math.round( delta ) }px).`;
	}
	return `\`${ target }\` ${ finding.property}: align ${ actual } to the source ${ expected }.`;
}

/** The single next edit to try — the #1 ranked finding's fix. */
export function nextFix( findings: ParityFinding[] ): string | undefined {
	const ranked = rankFindings( findings );
	return ranked.length > 0 ? `[${ ranked[ 0 ].rank }] ${ ranked[ 0 ].fix }` : undefined;
}

/** A local OpenAI-compatible model endpoint (Ollama / LM Studio). */
export interface TriageModel {
	base: string;
	model: string;
	runtime?: string;
}

/**
 * Ask a local model for a one-line rationale on the ranked findings.
 *
 * Advisory only: `temperature: 0`, a terse system prompt naming the rule
 * ("you name the next fix; you never decide whether a band passes"), and a
 * parse that returns `undefined` for anything other than a JSON object.
 * Never throws — a dead model is a silent skip.
 */
export async function triageWithModel(
	findings: ParityFinding[],
	model: TriageModel,
	timeoutMs = 60000
): Promise< string | undefined > {
	if ( findings.length === 0 ) {
		return undefined;
	}
	const ranked = rankFindings( findings ).slice( 0, 8 );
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
							'You triage visual-parity findings for a website. You only name the SINGLE next fix, in one sentence. The math gate decides pass/fail; you never decide that. Reply with JSON only: {"rationale":"..."}',
					},
					{
						role: 'user',
						content: JSON.stringify(
							ranked.map( ( finding ) => ( {
								rank: finding.rank,
								severity: finding.severity,
								target: finding.target,
								property: finding.property,
								expected: finding.source,
								actual: finding.built,
								fix: finding.fix,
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
		return typeof parsed.rationale === 'string' ? parsed.rationale : undefined;
	} catch {
		return undefined;
	} finally {
		clearTimeout( timer );
	}
}

/**
 * Build the triage proposal for a pass: rank the findings and, when a model is
 * given, append its rationale. Never throws.
 */
export async function buildTriage(
	findings: ParityFinding[],
	model?: TriageModel
): Promise< TriageProposal > {
	const ranked = rankFindings( findings );
	const proposal: TriageProposal = {
		findings: ranked,
		...( ranked.length > 0 ? { next: `[${ ranked[ 0 ].rank }] ${ ranked[ 0 ].fix }` } : {} ),
	};
	if ( model && findings.length > 0 ) {
		const rationale = await triageWithModel( findings, model );
		if ( rationale ) {
			proposal.rationale = rationale;
		}
	}
	return proposal;
}
