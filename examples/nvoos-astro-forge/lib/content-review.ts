// SPDX-License-Identifier: MIT
/**
 * @fileoverview A NON-BLOCKING content pass over a forged site (Proposal 172 §5).
 *
 * Two layers with different trustworthiness: reproducible deterministic metrics
 * (title/meta length, heading outline, sentence length, Flesch, CTA presence),
 * which a strict run may fail on, and an advisory local-model review that never
 * changes the exit code unless asked and skips when no runtime answers.
 */
// ---------------------------------------------------------------------------
// content-review.ts — a NON-BLOCKING content pass (Proposal 172 §5, Phase 4).
//
// Deliberately two layers, because they have different trustworthiness:
//
//   1. DETERMINISTIC metrics — title/meta length, heading outline, sentence
//      length, Flesch Reading Ease, word count, CTA presence. These are
//      reproducible, so they are the part a `--strict` run may fail on.
//
//   2. LOCAL-MODEL review — Ollama / LM Studio over the OpenAI-compatible
//      `/v1/chat/completions` route, `temperature: 0`, JSON-only reply. This is
//      editorial opinion, not a measurement: it never changes the exit code
//      unless `--strict-llm` is passed explicitly, and it is skipped silently
//      when no local runtime answers.
//
// Why the model is not used for the thresholds: an LLM's opinion on contrast or
// spacing is not reproducible in CI, so those stay arithmetic (contrast.ts,
// composition.ts, rendered-audit.ts). Copy tone is a judgement call, which is
// exactly what a model is good at.
// ---------------------------------------------------------------------------

import type { CompositionFinding } from './composition.ts';

/** What the built page gives the reviewer. */
export interface ContentDocument {
	url?: string;
	title: string;
	metaDescription: string;
	/** Every `h1` on the page (a marketing one-pager should have exactly one). */
	h1: string[];
	/** Heading outline in document order. */
	headings: ReadonlyArray< { level: number; text: string } >;
	/** Visible body text, whitespace-collapsed. */
	text: string;
	/** Links/buttons that read like a call to action. */
	ctaCount: number;
}

/** Ideal title/meta bands (Google truncates ~60 / ~160 characters). */
export const TITLE_MIN = 15;
export const TITLE_MAX = 60;
export const META_MIN = 50;
export const META_MAX = 160;
/** Sentences longer than this read as dense on marketing copy. */
export const MAX_AVG_SENTENCE_WORDS = 25;
/** Flesch Reading Ease below this is "difficult" for general audiences. */
export const MIN_FLESCH = 50;
/** Below this word count a page reads thin to a search engine. */
export const MIN_WORDS = 120;

/** Vowel-group syllables, with the common silent-`e` correction. */
export function syllables( word: string ): number {
	const clean = word.toLowerCase().replace( /[^a-z]/g, '' );
	if ( clean.length === 0 ) {
		return 0;
	}
	const groups = clean.match( /[aeiouy]+/g ) ?? [];
	let count = groups.length;
	if ( clean.length > 2 && clean.endsWith( 'e' ) && ! clean.endsWith( 'le' ) ) {
		count -= 1;
	}
	return Math.max( 1, count );
}

const sentencesOf = ( text: string ): string[] =>
	text
		.split( /(?<=[.!?])\s+/ )
		.map( ( sentence ) => sentence.trim() )
		.filter( ( sentence ) => sentence.length > 0 );

/** Decode the handful of entities a marketing page actually uses. */
const decodeEntities = ( text: string ): string =>
	text
		.replace( /&nbsp;/gi, ' ' )
		.replace( /&amp;/gi, '&' )
		.replace( /&lt;/gi, '<' )
		.replace( /&gt;/gi, '>' )
		.replace( /&quot;/gi, '"' )
		.replace( /&#0*39;|&#x0*27;/gi, "'" )
		.replace( /&#8217;|&rsquo;/gi, '\u2019' )
		.replace( /&#8212;|&mdash;/gi, '\u2014' );

const stripTags = ( html: string ): string =>
	decodeEntities( html.replace( /<[^>]*>/g, ' ' ) )
		.replace( /\s+/g, ' ' )
		.trim();

const CTA_PATTERN = /contact|enquir|get started|learn more|book|request|quote|send|subscribe|buy|shop|call/i;

/** Read `<meta name="<name>" content="…">` regardless of attribute order. */
const metaContent = ( html: string, name: string ): string => {
	for ( const match of html.matchAll( /<meta\b[^>]*>/gi ) ) {
		const tag = match[ 0 ];
		const lower = tag.toLowerCase();
		if ( ! lower.includes( `name="${ name }"` ) && ! lower.includes( `name='${ name }'` ) && ! lower.includes( `name=${ name }` ) ) {
			continue;
		}
		const content = /content\s*=\s*(?:"([^"]*)"|'([^']*)')/i.exec( tag );
		if ( content ) {
			return decodeEntities( content[ 1 ] ?? content[ 2 ] ?? '' );
		}
	}
	return '';
};

/**
 * Extract the reviewable content from a built HTML document, WITHOUT a browser.
 *
 * This is what lets the weekly pass run anywhere — a self-hosted runner, a cron
 * container, a laptop with no Chromium. A forged site is statically built, so
 * the served HTML IS the page; the metrics are exact rather than approximate.
 */
export function extractFromHtml( html: string ): ContentDocument {
	const title = stripTags( /<title[^>]*>([\s\S]*?)<\/title>/i.exec( html )?.[ 1 ] ?? '' );
	const h1 = [ ...html.matchAll( /<h1\b[^>]*>([\s\S]*?)<\/h1>/gi ) ]
		.map( ( match ) => stripTags( match[ 1 ] ) )
		.filter( Boolean );
	const headings = [ ...html.matchAll( /<h([1-6])\b[^>]*>([\s\S]*?)<\/h\1>/gi ) ]
		.map( ( match ) => ( { level: Number( match[ 1 ] ), text: stripTags( match[ 2 ] ) } ) )
		.filter( ( heading ) => heading.text );

	// Visible copy: drop non-content elements, then prefer <main> when the
	// template uses one — the header and footer are chrome, not the argument.
	const withoutNoise = html
		.replace( /<(script|style|noscript|template|svg)\b[^>]*>[\s\S]*?<\/\1>/gi, ' ' )
		.replace( /<!--[\s\S]*?-->/g, ' ' );
	const scope =
		/<main\b[^>]*>([\s\S]*?)<\/main>/i.exec( withoutNoise )?.[ 1 ] ??
		/<body\b[^>]*>([\s\S]*?)<\/body>/i.exec( withoutNoise )?.[ 1 ] ??
		withoutNoise;
	const text = stripTags( scope );

	const ctaCount = [ ...scope.matchAll( /<(a|button)\b[^>]*>([\s\S]*?)<\/\1>/gi ) ].filter( ( match ) =>
		CTA_PATTERN.test( stripTags( match[ 2 ] ) )
	).length;

	return { title, metaDescription: metaContent( html, 'description' ), h1, headings, text, ctaCount };
}

/**
 * Flesch Reading Ease (0-100, higher is easier). The classic formula:
 * 206.835 − 1.015 × (words/sentences) − 84.6 × (syllables/words).
 */
export function fleschReadingEase( text: string ): number | undefined {
	const sentences = sentencesOf( text );
	const words = text.trim().split( /\s+/ ).filter( ( word ) => /[a-z]/i.test( word ) );
	if ( sentences.length === 0 || words.length === 0 ) {
		return undefined;
	}
	const totalSyllables = words.reduce( ( sum, word ) => sum + syllables( word ), 0 );
	const score = 206.835 - 1.015 * ( words.length / sentences.length ) - 84.6 * ( totalSyllables / words.length );
	return Math.max( 0, Math.min( 100, score ) );
}

/** Deterministic content findings — the part a strict run may fail on. */
export function reviewContent( doc: ContentDocument ): CompositionFinding[] {
	const findings: CompositionFinding[] = [];
	const add = ( code: string, severity: 'error' | 'warn', subject: string, message: string ): void => {
		findings.push( { code, severity, subject, message } );
	};

	const titleLength = doc.title.trim().length;
	if ( titleLength === 0 ) {
		add( 'content.title-missing', 'error', 'title', 'The page has no <title>.' );
	} else if ( titleLength > TITLE_MAX ) {
		add(
			'content.title-length',
			'warn',
			'title',
			`<title> is ${ titleLength } characters — search results truncate around ${ TITLE_MAX }.`
		);
	} else if ( titleLength < TITLE_MIN ) {
		add( 'content.title-length', 'warn', 'title', `<title> is only ${ titleLength } characters — thin for a search result.` );
	}

	const metaLength = doc.metaDescription.trim().length;
	if ( metaLength === 0 ) {
		add( 'content.meta-missing', 'warn', 'meta[name=description]', 'No meta description — the search engine will invent one.' );
	} else if ( metaLength < META_MIN || metaLength > META_MAX ) {
		add(
			'content.meta-length',
			'warn',
			'meta[name=description]',
			`Meta description is ${ metaLength } characters — the useful band is ${ META_MIN }-${ META_MAX }.`
		);
	}

	if ( doc.h1.length === 0 ) {
		add( 'content.h1-missing', 'error', 'h1', 'The page has no <h1>.' );
	} else if ( doc.h1.length > 1 ) {
		add( 'content.h1-multiple', 'warn', 'h1', `The page has ${ doc.h1.length } <h1> elements — one primary heading is the convention.` );
	}

	let previous = 0;
	for ( const heading of doc.headings ) {
		if ( previous > 0 && heading.level > previous + 1 ) {
			add(
				'content.heading-order',
				'warn',
				`h${ heading.level }`,
				`Heading order skips h${ previous } → h${ heading.level } at "${ heading.text.slice( 0, 40 ) }".`
			);
		}
		previous = heading.level;
	}

	const words = doc.text.trim().split( /\s+/ ).filter( ( word ) => /[a-z]/i.test( word ) );
	if ( words.length < MIN_WORDS ) {
		add( 'content.thin', 'warn', 'body', `Only ${ words.length } words of visible copy — thin for a landing page.` );
	}

	const sentences = sentencesOf( doc.text );
	if ( sentences.length > 0 ) {
		const average = words.length / sentences.length;
		if ( average > MAX_AVG_SENTENCE_WORDS ) {
			add(
				'content.sentence-length',
				'warn',
				'body',
				`Average sentence is ${ average.toFixed( 1 ) } words — above ${ MAX_AVG_SENTENCE_WORDS } reads dense.`
			);
		}
	}

	const flesch = fleschReadingEase( doc.text );
	if ( flesch !== undefined && flesch < MIN_FLESCH ) {
		add(
			'content.readability',
			'warn',
			'body',
			`Flesch Reading Ease is ${ flesch.toFixed( 0 ) } — below ${ MIN_FLESCH } is "difficult" for a general audience.`
		);
	}

	if ( doc.ctaCount === 0 ) {
		add( 'content.no-cta', 'warn', 'body', 'No call to action was found — a landing page needs one obvious next step.' );
	}

	return findings;
}

// -- local-model review ------------------------------------------------------

export interface LocalModel {
	/** e.g. `http://localhost:11434`. */
	base: string;
	/** The model id the runtime reports. */
	model: string;
	/** `ollama` or `lmstudio`, for the report. */
	runtime: string;
}

/** The two runtimes the operator is most likely to have running locally. */
export const LOCAL_RUNTIMES = [
	{ runtime: 'ollama', base: 'http://localhost:11434' },
	{ runtime: 'lmstudio', base: 'http://localhost:1234' },
] as const;

/**
 * Model ids that are the wrong tool for a copy review: embeddings, speech, and
 * vision-first builds (which answer text but load and decode far slower).
 */
const NOT_A_COPY_MODEL = /embed|rerank|tts|stt|whisper|speech|ocr|coder/i;
const VISION_FIRST = /\bvl\b|-vl|vision|llava|moondream|qwen2\.5vl/i;

/**
 * Probe the local runtimes for an OpenAI-compatible `/v1/models` and return the
 * best usable model. Returns undefined when neither answers — the caller then
 * reports "skipped", never an error.
 */
export async function detectLocalModel( timeoutMs = 1500 ): Promise< LocalModel | undefined > {
	for ( const candidate of LOCAL_RUNTIMES ) {
		try {
			const controller = new AbortController();
			const timer = setTimeout( () => controller.abort(), timeoutMs );
			const response = await fetch( `${ candidate.base }/v1/models`, { signal: controller.signal } );
			clearTimeout( timer );
			if ( ! response.ok ) {
				continue;
			}
			const payload = ( await response.json() ) as { data?: Array< { id?: string } > };
			const ids = ( payload.data ?? [] )
				.map( ( entry ) => entry.id )
				.filter( ( id ): id is string => typeof id === 'string' && id.length > 0 );
			const usable = ids.filter( ( id ) => ! NOT_A_COPY_MODEL.test( id ) );
			const preferred = usable.filter( ( id ) => ! VISION_FIRST.test( id ) );
			const model = preferred[ 0 ] ?? usable[ 0 ];
			if ( model ) {
				return { base: candidate.base, model, runtime: candidate.runtime };
			}
		} catch {
			// Not running — try the next.
		}
	}
	return undefined;
}

export interface LlmIssue {
	severity: 'info' | 'warn';
	area: string;
	note: string;
}

export interface LlmReview {
	tone?: string;
	clarity?: string;
	seo?: string;
	cta?: string;
	issues: LlmIssue[];
}

/** Strip a ```json fence or leading prose the model may add despite the ask. */
export function parseModelJson( raw: string ): LlmReview | undefined {
	const fenced = /```(?:json)?\s*([\s\S]*?)```/i.exec( raw );
	const candidate = ( fenced ? fenced[ 1 ] : raw ).trim();
	const start = candidate.indexOf( '{' );
	const end = candidate.lastIndexOf( '}' );
	if ( start === -1 || end <= start ) {
		return undefined;
	}
	try {
		const parsed = JSON.parse( candidate.slice( start, end + 1 ) ) as Record< string, unknown >;
		const issues = Array.isArray( parsed.issues )
			? parsed.issues
					.map( ( issue ) => issue as Record< string, unknown > )
					.filter( ( issue ) => typeof issue.note === 'string' )
					.map( ( issue ) => ( {
						severity: ( issue.severity === 'warn' ? 'warn' : 'info' ) as 'warn' | 'info',
						area: typeof issue.area === 'string' ? issue.area : 'copy',
						note: String( issue.note ),
					} ) )
			: [];
		const text = ( key: string ): string | undefined => ( typeof parsed[ key ] === 'string' ? ( parsed[ key ] as string ) : undefined );
		return { tone: text( 'tone' ), clarity: text( 'clarity' ), seo: text( 'seo' ), cta: text( 'cta' ), issues };
	} catch {
		return undefined;
	}
}

const SYSTEM_PROMPT = [
	'You are a terse editorial reviewer for marketing websites.',
	'Judge the copy only: tone, clarity, search intent, and whether the call to action is obvious.',
	'Do not comment on layout, colour, contrast or code.',
	'Reply with JSON only, no prose and no code fence, matching:',
	'{"tone":"...","clarity":"...","seo":"...","cta":"...","issues":[{"severity":"info|warn","area":"tone|clarity|seo|cta","note":"..."}]}',
].join( ' ' );

/**
 * Ask a local model for an editorial read. `temperature: 0` and a schema-shaped
 * prompt keep it as reproducible as an LLM gets; the result is advisory.
 */
export async function reviewWithLocalModel(
	doc: ContentDocument,
	model: LocalModel,
	// 120s, not 60s: a cold model load (a fresh Ollama pull, a swapped LM Studio
	// preset) takes 30-90s before the first token, and a timeout reads as a bug.
	timeoutMs = 120000
): Promise< { review?: LlmReview; error?: string } > {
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
					{ role: 'system', content: SYSTEM_PROMPT },
					{
						role: 'user',
						content: JSON.stringify( {
							title: doc.title,
							metaDescription: doc.metaDescription,
							h1: doc.h1,
							headings: doc.headings.map( ( heading ) => `h${ heading.level }: ${ heading.text }` ),
							copy: doc.text.slice( 0, 1500 ),
						} ),
					},
				],
			} ),
		} );
		if ( ! response.ok ) {
			return { error: `${ model.runtime } returned HTTP ${ response.status }` };
		}
		const payload = ( await response.json() ) as { choices?: Array< { message?: { content?: string } } > };
		const raw = payload.choices?.[ 0 ]?.message?.content ?? '';
		const review = parseModelJson( raw );
		if ( review ) {
			return { review };
		}
		// One repair attempt: smaller instruct models sometimes wrap the object in
		// prose despite the system prompt. Cheaper than failing the pass.
		const repaired = await fetch( `${ model.base }/v1/chat/completions`, {
			method: 'POST',
			headers: { 'content-type': 'application/json' },
			signal: controller.signal,
			body: JSON.stringify( {
				model: model.model,
				temperature: 0,
				messages: [
					{ role: 'system', content: 'Return ONLY the JSON object. No prose, no code fence.' },
					{ role: 'user', content: raw.slice( 0, 2000 ) || '{}' },
				],
			} ),
		} );
		if ( repaired.ok ) {
			const retryPayload = ( await repaired.json() ) as { choices?: Array< { message?: { content?: string } } > };
			const retryReview = parseModelJson( retryPayload.choices?.[ 0 ]?.message?.content ?? '' );
			if ( retryReview ) {
				return { review: retryReview };
			}
		}
		return { error: 'the model reply was not parseable JSON' };
	} catch ( error ) {
		return { error: error instanceof Error ? error.message : String( error ) };
	} finally {
		clearTimeout( timer );
	}
}

/** Flatten a model review into the shared finding shape. ALWAYS `warn`:
 * a model's editorial opinion must never fail a build (that is what
 * `--strict-llm` is for at the call site, and even then it is opt-in). */
export function llmFindings( review: LlmReview ): CompositionFinding[] {
	return review.issues.map( ( issue ) => ( {
		code: `content.llm.${ issue.area }`,
		severity: 'warn' as const,
		subject: 'copy',
		message: issue.note,
	} ) );
}
