// SPDX-License-Identifier: LicenseRef-Proprietary
import express from 'express';
import helmet from 'helmet';
import cors from 'cors';
import dotenv from 'dotenv';
import { authMiddleware } from './middleware/auth.js';
import { requestLogger } from './middleware/log.js';
import {
	globalLimiter,
	imageLimiter,
	videoLimiter,
	browserLimiter,
	crawlLimiter,
	workflowLimiter,
	statusLimiter,
	pyLimiter,
} from './middleware/rate-limit.js';
import { detectCapabilities } from './utils/capabilities.js';
import { isMultiTenant, cleanupSiteTemp, tempStats } from './utils/site-paths.js';
import { configuredSites } from './middleware/auth.js';
import { configuredProviders, reloadProviderKeysFromFile, startProviderKeysWatcher } from './utils/provider-keys.js';
import { getUsage } from './utils/usage.js';
import { initRateLimitStore } from './middleware/rate-limit.js';
import { imageRouter } from './routes/image.js';
import { videoRouter } from './routes/video.js';
import { socialRouter } from './routes/social.js';
import { workflowRouter } from './routes/workflow.js';
import { pdfRouter } from './routes/pdf.js';
import { documentRouter } from './routes/document.js';
import { ocrRouter } from './routes/ocr.js';
import { emailRouter } from './routes/email.js';
import { codeRouter } from './routes/code.js';
import { dataRouter } from './routes/data.js';
import { mathRouter } from './routes/math.js';
import { browserRouter } from './routes/browser.js';
import { crawlRouter } from './routes/crawl.js';
import { crawl4aiRouter } from './routes/crawl4ai.js';
import { ingestRouter } from './routes/ingest.js';
import { pythonRouter } from './routes/python.js';
import { statusRouter, counters, alertBus, buildSummary } from './routes/status.js';
import { startSweeper } from './status/sweeper.js';
import { startSyntheticLoop, seedExternalTargets } from './status/synthetic.js';
import { publicSummary, renderStatusPage } from './status/page.js';
import { siteConfig } from './status/config.js';
import { store, disconnectStoreRedis } from './status/store.js';
import { getAllQueues, stopAllQueues, disconnectRedis } from './queue.js';
import { closeEmailTransporter } from './status/alerts.js';

dotenv.config();

const app = express();
const PORT = process.env.PORT || 3100;
const isProduction = 'production' === process.env.NODE_ENV;

// Behind NGINX on managed hosts (Cloudways Velocity), X-Forwarded-For is the
// only client-IP signal. TRUST_PROXY=1 enables it for rate limiting.
if ( '1' === process.env.TRUST_PROXY ) {
	app.set( 'trust proxy', 1 );
}

app.disable( 'x-powered-by' );
app.use( helmet( { crossOriginResourcePolicy: { policy: 'cross-origin' } } ) );
app.use( requestLogger );
app.use( globalLimiter );

// CORS: server-to-server traffic needs no CORS. When ALLOWED_ORIGINS is set
// (comma-separated origins), browser-based consumers are restricted to it.
const allowedOrigins = ( process.env.ALLOWED_ORIGINS || '' )
	.split( ',' )
	.map( ( origin ) => origin.trim() )
	.filter( Boolean );
if ( allowedOrigins.length ) {
	app.use( cors( { origin: allowedOrigins } ) );
}

// OWASP: per-content-type size limits — JSON parsing is blocking and memory
// heavy; keep the default small and let upload routes use multer's 50 MB.
app.use( express.json( { limit: process.env.MAX_JSON_BODY || '10mb' } ) );
app.use( express.urlencoded( { extended: true, limit: '10mb' } ) );

// ── Health (public, minimal) ───────────────────────────────
app.get( '/api/health', (_req, res) => {
	const mem = process.memoryUsage();
	res.json( {
		status: 'ok',
		service: 'design-media-worker',
		version: '3.7.0',
		uptime: process.uptime(),
		memory: {
			rss: mem.rss,
			heap_used: mem.heapUsed,
			heap_total: mem.heapTotal,
			external: mem.external,
		},
	} );
} );

// ── Authentication gate (everything below /api) ────────────
app.use( '/api', authMiddleware );

// ── Status monitoring module (opt-in via STATUS_ENABLED=1) ──
// Heartbeats from connected sites flow through the existing auth gate
// (X-Site-Token → req.site); the dead man's switch sweeper detects
// silence; the public /status page stays outside /api on purpose.
if ( siteConfig( 'default' ).enabled ) {
	app.use( '/api/status', statusLimiter, statusRouter );

	// Alert adapters + sweeper (inert until a transition occurs).
	const bus = alertBus();
	counters.alertBus = bus;
	startSweeper( { store, alertBus: bus } );

	// External targets (no heartbeats — e.g. the MCP gateway) + the
	// synthetic probe loop. Seeding is best-effort and never blocks boot;
	// the loop writes probe results only — the sweeper owns status
	// transitions.
	const externalTargets = siteConfig( 'default' ).externalTargets;
	seedExternalTargets( store, externalTargets ).catch( ( err ) => {
		console.warn( '[Status] External target seeding failed:', err.message );
	} );
	startSyntheticLoop( { store, counters } );

	// Public, allowlisted fleet status (Statuspage-style).
	if ( siteConfig( 'default' ).publicPage ) {
		app.get( '/status', async ( _req, res ) => {
			try {
				const summary = publicSummary( await buildSummary() );
				if ( 'html' === String( _req.query.format || '' ).toLowerCase() ) {
					return res.type( 'html' ).send( renderStatusPage( summary ) );
				}
				return res.json( summary );
			} catch {
				return res.status( 500 ).json( { error: 'status_unavailable' } );
			}
		} );
	}
} else {
	app.get( '/api/status/summary', (_req, res) =>
		res.status( 503 ).json( { error: 'status_not_enabled' } )
	);
	app.post( '/api/status/heartbeat', (_req, res) =>
		res.status( 503 ).json( { error: 'status_not_enabled' } )
	);
}

// ── Health (full matrix, authenticated) ────────────────────
app.get( '/api/health/full', async (_req, res) => {
	try {
		const caps = await detectCapabilities();
		const providers = {
			openai: !!process.env.OPENAI_API_KEY,
			gemini: !!process.env.GEMINI_API_KEY,
			deepseek: !!process.env.DEEPSEEK_API_KEY,
			stability: !!process.env.STABILITY_API_KEY,
			replicate: !!process.env.REPLICATE_API_KEY,
			midjourney: !!process.env.MIDJOURNEY_API_KEY,
			leonardo: !!process.env.LEONARDO_API_KEY,
			ideogram: !!process.env.IDEOGRAM_API_KEY,
			getimg: !!process.env.GETIMG_API_KEY,
			deepai: !!process.env.DEEPAI_API_KEY,
			firefly: !!( process.env.FIREFLY_CLIENT_ID && process.env.FIREFLY_CLIENT_SECRET ),
			clipdrop: !!process.env.STABILITY_API_KEY,
			anthropic: !!process.env.ANTHROPIC_API_KEY,
		};

		const social = {
			twitter: !!( process.env.TWITTER_API_KEY && process.env.TWITTER_ACCESS_TOKEN ),
			facebook: !!process.env.FACEBOOK_PAGE_TOKEN,
			instagram: !!process.env.INSTAGRAM_ACCESS_TOKEN,
			linkedin: !!process.env.LINKEDIN_TOKEN,
		};

		const tenants = {
			mode: isMultiTenant() ? 'multi' : 'single',
			count: configuredSites().length,
			slugs: configuredSites(),
			sites: {},
			usage: getUsage(),
			temp: tempStats(),
		};
		if ( isMultiTenant() ) {
			for ( const slug of configuredSites() ) {
				tenants.sites[ slug ] = { providers: configuredProviders( slug ) };
			}
		}

		res.json( {
			status: 'ok',
			service: 'design-media-worker',
			version: '3.7.0',
			uptime: process.uptime(),
			environment: process.env.NODE_ENV || 'development',
			tenants,
			auth: {
				enabled: Boolean( process.env.WORKER_API_TOKEN ),
				mode: process.env.WORKER_API_TOKEN
					? 'strict'
					: ( 'strict' === ( process.env.AUTH_MODE || '' ).toLowerCase() ? 'fail-closed' : 'lenient' ),
			},
			capabilities: {
				ai_image_generation: Object.values( providers ).some( Boolean ),
				ai_providers: providers,
				ai_content: !!process.env.OPENAI_API_KEY,
				image_optimization: true,
				// The pipeline half of the image family (Proposal 164 section
				// 164.6 phase 2). These are Sharp calls with no external binary,
				// so they are declared unconditionally — except editing, which
				// needs a model key and is refused with 503
				// `capability_unavailable` when none resolves.
				//
				// Separate keys rather than one `image_pipeline`, because a
				// runtime must be able to tell that a specific operation is
				// absent rather than inferring it from a version string.
				image_enhancement: true,
				image_upscaling: true,
				image_batch: true,
				// `position` on the transform resize op is newer than the route.
				image_smart_crop: true,
				// `lossless` and `progressive` on `/api/image/batch` are newer than
				// the route. JPEG has no lossless mode and says so with a 400; the
				// other encoders honour it, and PNG raises its deflate effort.
				image_batch_encoding: true,
				image_editing: !!(
					providers.gemini ||
					providers.openai ||
					providers.replicate
				),
				// Composition sends two images in one turn, so Replicate does not
				// count here even though it serves `/api/image/edit`: its style
				// models take one image. A host holding only a Replicate key can
				// edit but cannot compose, and the matrix has to say so before a
				// caller spends a request finding out.
				image_composition: !!(
					providers.gemini ||
					providers.openai
				),
				video_generation: !!process.env.REPLICATE_API_KEY,
				video_processing: caps.ffmpeg && caps.ffprobe,
				pdf_extraction: true,
				pdf_generation: true,
				pdf_rendering: true,
				// `inline` on `/api/pdf/render` returns the page images as base64
				// rather than paths on this server's filesystem, which a calling host
				// cannot read. A separate key, not a version check: an older worker
				// has the route but not the argument, and must be distinguishable
				// before a caller spends a request finding out.
				pdf_render_inline: true,
				// Page-by-page OCR (pdfjs + tesseract) and styleable watermarks.
				// Separate keys, not a version check: a runtime talking to an older
				// worker must be able to tell that the route or the arguments are
				// absent rather than discovering it by failing a call.
				pdf_ocr: true,
				pdf_watermark_style: true,
				document_excel: true,
				document_word: true,
				document_ocr: true,
				code_formatting: true,
				email: true,
				email_parsing: true,
				translation: true,
				language_detection: true,
				phone_formatting: true,
				qrcode: true,
				math_rendering: true,
				math_eval: true,
				calendar_ics: true,
				chart_rendering: true,
				geospatial: true,
				csv_processing: true,
				ingest_parsing: true,
				markdown: true,
				regression: true,
				currency: true,
				validation: true,
				browser_automation: caps.chromium,
				web_crawling: true,
				social_publishing: Object.values( social ).some( Boolean ),
				social_platforms: social,
				// Reading the channel list and composing copy do not need a platform
				// key: `/accounts` reports which keys are set, and `/generate-content`
				// falls back to a template when no model key resolves. They are
				// declared separately from `social_publishing` so a runtime can tell
				// "this worker predates the read routes" from "this worker has no
				// platform credentials" — two different fixes.
				social_accounts: true,
				social_composition: true,
				workflows: true,
				job_queue: caps.redis,
			},
			endpoints: {
				image: [ '/api/image/generate', '/api/image/optimize', '/api/image/batch', '/api/image/enhance', '/api/image/upscale', '/api/image/edit', '/api/image/vectorize', '/api/image/transform', '/api/image/info', '/api/image/providers' ],
				video: [ '/api/video/generate', '/api/video/process', '/api/video/info', '/api/video/models', '/api/video/prediction/:id' ],
				social: [ '/api/social/post', '/api/social/generate-content', '/api/social/accounts' ],
				workflow: [ '/api/workflow/social-package', '/api/workflow/brand-assets', '/api/workflow/video-pipeline', '/api/workflow/status' ],
				pdf: [ '/api/pdf/extract', '/api/pdf/render', '/api/pdf/generate', '/api/pdf/merge', '/api/pdf/watermark', '/api/pdf/ocr' ],
				document: [ '/api/document/excel', '/api/document/word' ],
				ocr: [ '/api/ocr/recognize' ],
				email: [ '/api/email/send', '/api/email/compile-mjml', '/api/email/parse' ],
				code: [ '/api/code/format', '/api/code/check-syntax' ],
				math: [ '/api/math/derivative', '/api/math/simplify', '/api/math/matrix' ],
				data: [ '/api/data/translate', '/api/data/language-detect', '/api/data/phone-format', '/api/data/qrcode', '/api/data/csv-parse', '/api/data/csv-generate', '/api/data/markdown', '/api/data/math', '/api/data/render-math', '/api/data/regression', '/api/data/currency', '/api/data/validate', '/api/data/generate-ics', '/api/data/render-chart', '/api/data/analyze-geospatial' ],
				browser: [ '/api/browser/screenshot', '/api/browser/pdf' ],
				crawl: [ '/api/crawl/markdown', '/api/crawl/markdown-batch', '/api/crawl/links' ],
				crawl4ai: [ '/api/crawl4ai/crawl', '/api/crawl4ai/task/:id' ],
				ingest: [ '/api/ingest/parse' ],
			},
			queues: await Promise.all(
				getAllQueues().map( async ( queue ) => {
					try {
						return { name: queue.name, ...( await queue.getStats() ) };
					} catch {
						return { name: queue.name, error: 'unavailable' };
					}
				} )
			),
		} );
	} catch {
		res.status( 500 ).json( { error: 'Internal server error' } );
	}
} );

// ── Routes ─────────────────────────────────────────────────
app.use( '/api/image', imageLimiter, imageRouter );
app.use( '/api/video', videoLimiter, videoRouter );
app.use( '/api/social', socialRouter );
app.use( '/api/workflow', workflowLimiter, workflowRouter );
app.use( '/api/pdf', pdfRouter );
app.use( '/api/document', documentRouter );
app.use( '/api/ocr', ocrRouter );
app.use( '/api/email', emailRouter );
app.use( '/api/code', codeRouter );
app.use( '/api/data', dataRouter );
app.use( '/api/math', mathRouter );
app.use( '/api/browser', browserLimiter, browserRouter );
app.use( '/api/crawl', crawlLimiter, crawlRouter );
app.use( '/api/crawl4ai', crawlLimiter, crawl4aiRouter );
app.use( '/api/ingest', ingestRouter );
app.use( '/api/py', pyLimiter, pythonRouter );

// ── 404 ────────────────────────────────────────────────────
app.use( (_req, res) => {
	res.status( 404 ).json( { error: 'Not found' } );
} );

// ── Error handler (no stack traces in production) ──────────
app.use( ( err, _req, res, _next ) => {
	console.error( '[Worker Error]', err.message, err.stack || '' );
	if ( res.headersSent ) {
		return;
	}
	res.status( err.status && err.status >= 400 && err.status < 600 ? err.status : 500 ).json( {
		error: isProduction ? 'Internal server error' : err.message,
	} );
} );

// ── Startup ────────────────────────────────────────────────
const server = app.listen( PORT, async () => {
	// Phase 3 W4: swap rate-limit stores before serving traffic (opt-in).
	await initRateLimitStore();

	// Phase 3 W5: load + watch the provider-keys file (opt-in).
	if ( process.env.PROVIDER_KEYS_FILE ) {
		reloadProviderKeysFromFile();
		startProviderKeysWatcher();
	}

	console.log( `[Design Worker] Running on http://localhost:${ PORT }` );
	console.log( `[Design Worker] Environment: ${ process.env.NODE_ENV || 'development' }` );
	console.log(
		`[Design Worker] Auth: ${ process.env.WORKER_API_TOKEN ? 'strict (X-Site-Token required)' : 'lenient (no WORKER_API_TOKEN set)' }`
	);
	if ( isMultiTenant() ) {
		console.log(
			`[Design Worker] Multi-tenant mode: ${ configuredSites().length } site(s) — ${ configuredSites().join( ', ' ) }`
		);
		for ( const slug of configuredSites() ) {
			const configured = Object.values( configuredProviders( slug ) ).filter( Boolean ).length;
			console.log( `[Design Worker] Site "${ slug }": ${ configured } provider credential(s) configured` );
		}
	}
	console.log( `[Design Worker] SSRF guard: ${ '1' === process.env.SSRF_ALLOW_PRIVATE ? 'DISABLED (SSRF_ALLOW_PRIVATE=1)' : 'enabled' }` );
	console.log( `[Design Worker] Browser sandbox: ${ '1' === process.env.ALLOW_NO_SANDBOX ? 'fallback allowed (ALLOW_NO_SANDBOX=1)' : 'enforced' }` );

	const caps = await detectCapabilities();
	console.log( '' );
	console.log( '[Design Worker] AI Image providers:' );
	console.log( '  OpenAI:', process.env.OPENAI_API_KEY ? '✅ DALL·E 3' : '❌' );
	console.log( '  Gemini:', process.env.GEMINI_API_KEY ? '✅ Imagen / Flash' : '❌' );
	console.log( '  Stability:', process.env.STABILITY_API_KEY ? '✅ SDXL / SD3' : '❌' );
	console.log( '  Replicate:', process.env.REPLICATE_API_KEY ? '✅ Flux / SDXL / Video' : '❌' );
	console.log( '  Midjourney:', process.env.MIDJOURNEY_API_KEY ? '✅ v6 / Niji' : '❌' );
	console.log( '' );
	console.log( '[Design Worker] Document pipeline:' );
	console.log( '  PDF extract:   ✅ pdf-parse + pdfjs-dist' );
	console.log( '  PDF generate:  ✅ puppeteer + pdfkit' );
	console.log( '  Excel/Word:    ✅ exceljs + docx' );
	console.log( '  OCR:           ✅ tesseract.js' );
	console.log( '  Browser:       ', caps.chromium ? '✅ chromium (sandboxed)' : '❌ chromium not found — browser routes return 503' );
	console.log( '  Crawl:         ✅ readability + turndown', caps.chromium ? '(chromium fallback)' : '(static-only — no chromium)' );
	console.log( '  Code format:   ✅ prettier' );
	console.log( '  Email:         ✅ nodemailer + mjml + mailparser' );
	console.log( '' );
	console.log( '[Design Worker] Data utilities:' );
	console.log( '  Translate:     ✅ google-translate-api-x' );
	console.log( '  Language:      ✅ franc + iso-639-1' );
	console.log( '  Phone:         ✅ libphonenumber-js' );
	console.log( '  QR Code:       ✅ qrcode' );
	console.log( '  Math:          ✅ katex + mathjs' );
	console.log( '  CSV:           ✅ csv-parse + csv-stringify' );
	console.log( '  Markdown:      ✅ marked' );
	console.log( '  Regression:    ✅ regression' );
	console.log( '  Currency:      ✅ currency.js' );
	console.log( '  Validation:    ✅ validator' );
	console.log( '  Charts:        ✅ chart.js' );
	console.log( '  Geospatial:    ✅ @turf/turf' );
	console.log( '  Vectorize:     ✅ @neplex/vectorizer' );
	console.log( '' );
	console.log( '[Design Worker] Social platforms:' );
	console.log( '  Twitter:', process.env.TWITTER_ACCESS_TOKEN ? '✅' : '❌' );
	console.log( '  Facebook:', process.env.FACEBOOK_PAGE_TOKEN ? '✅' : '❌' );
	console.log( '  Instagram:', process.env.INSTAGRAM_ACCESS_TOKEN ? '✅' : '❌' );
	console.log( '  LinkedIn:', process.env.LINKEDIN_TOKEN ? '✅' : '❌' );
	console.log( '' );
	console.log( '[Design Worker] Video:', caps.ffmpeg && caps.ffprobe ? '✅ ffmpeg + ffprobe' : '❌ ffmpeg not found — video routes return 503' );
	console.log( '[Design Worker] Job Queue:', process.env.REDIS_URL ? '✅ Redis' : '⚠️  in-memory (single process only)' );

	// PM2 sets NODE_APP_INSTANCE in cluster mode. Both the in-memory rate
	// limiter store and the in-memory queue are per-process; cluster mode
	// silently multiplies rate-limit budgets and isolates queue state, so
	// warn loudly instead of degrading silently (proposal 027, Phase 2d).
	if ( undefined !== process.env.NODE_APP_INSTANCE ) {
		console.warn( '[Design Worker] PM2 cluster mode detected:' );
		console.warn( '  - In-memory rate-limit counters multiply by instance count — set RATE_LIMIT_REDIS=1 with REDIS_URL.' );
		console.warn( '  - The in-memory job queue is single-process — REDIS_URL is required in cluster mode.' );
	}

	// Phase 3 W6 (Q5, resolved 2026-08-26): the default stays permissive in
	// single-tenant mode — flipping it would still break existing deployments
	// whose shared volumes live outside os.tmpdir() and have no TEMP_ROOT set.
	// The safe default the flip was waiting for now exists: with
	// STRICT_PATHS=1 (or STRICT_PDF_PATHS=1), TEMP_ROOT is the allowlisted
	// sandbox root. Re-deferred to worker 4.0.0 (proposal 028).
	if ( ! isMultiTenant() && '1' !== process.env.STRICT_PATHS && '1' !== process.env.STRICT_PDF_PATHS ) {
		console.warn( '[Design Worker] PDF path checks are permissive in single-tenant mode.' );
		console.warn( '  Set STRICT_PATHS=1 to enforce the sandbox now — optionally with TEMP_ROOT to allowlist a shared-volume root.' );
		console.warn( '  Default flip to strict mode is re-deferred to worker 4.0.0 (proposal 028, Q5).' );
	}
} );

// ── Hard limits & graceful shutdown (PM2-compatible) ───────
server.requestTimeout = Number( process.env.REQUEST_TIMEOUT_MS || 60000 );
server.headersTimeout = 30000;
server.keepAliveTimeout = 5000;

// ── Multi-tenant scratch TTL cleanup (no-op in single-tenant mode) ──
// Per-group TTLs: TEMP_TTL_<GROUP> (defaults in site-paths.js TTL_GROUPS).
cleanupSiteTemp();
setInterval( () => cleanupSiteTemp(), 15 * 60 * 1000 ).unref();

async function shutdown( signal ) {
	console.log( `[Design Worker] ${ signal } received — shutting down.` );
	// Release sockets and stop processing loops first so keep-alive
	// connections don't hold server.close() until the force-exit timer.
	try {
		stopAllQueues();
	} catch ( err ) {
		console.warn( '[Design Worker] Queue stop failed:', err.message );
	}
	try {
		await disconnectRedis();
	} catch ( err ) {
		console.warn( '[Design Worker] Queue Redis disconnect failed:', err.message );
	}
	try {
		await disconnectStoreRedis();
	} catch ( err ) {
		console.warn( '[Design Worker] Status-store Redis disconnect failed:', err.message );
	}
	try {
		closeEmailTransporter();
	} catch ( err ) {
		console.warn( '[Design Worker] SMTP transport close failed:', err.message );
	}
	server.close( () => process.exit( 0 ) );
	setTimeout( () => process.exit( 1 ), 10000 ).unref();
}

process.on( 'SIGTERM', () => shutdown( 'SIGTERM' ) );
process.on( 'SIGINT', () => shutdown( 'SIGINT' ) );
