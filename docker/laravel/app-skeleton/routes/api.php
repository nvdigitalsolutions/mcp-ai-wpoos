<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AcpController;
use App\Http\Controllers\AcpPermissionController;
use App\Http\Controllers\AcpPromptStreamController;
use App\Http\Controllers\ApprovalsController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AssistantTestController;
use App\Http\Controllers\BlueprintController;
use App\Http\Controllers\AssistantPortabilityController;
use App\Http\Controllers\CommandCenterController;
use App\Http\Controllers\ChatStreamController;
use App\Http\Controllers\ChatProfileController;
use App\Http\Controllers\DiagnosticsController;
use App\Http\Controllers\FeaturesController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\MagicLoginController;
use App\Http\Controllers\MemoryController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MediaUploadController;
use App\Http\Controllers\OkfController;
use App\Http\Controllers\OkfWriteController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\OpsController;
use App\Http\Controllers\OpenAiChatCompletionsController;
use App\Http\Controllers\OpenAiEmbeddingsController;
use App\Http\Controllers\OpenAiModelsController;
use App\Http\Controllers\OrchestrationStatsController;
use App\Http\Controllers\PaperStoreController;
use App\Http\Controllers\Pro\CrmController;
use App\Http\Controllers\Pro\DashboardsController;
use App\Http\Controllers\Pro\MediaCcController;
use App\Http\Controllers\Pro\PresetsController;
use App\Http\Controllers\Pro\RecordsController;
use App\Http\Controllers\Pro\RemoteSitesController;
use App\Http\Controllers\Pro\SchedulesController;
use App\Http\Controllers\Pro\SlashCommandsController;
use App\Http\Controllers\Pro\ToolkitsController;
use App\Http\Controllers\Pro\WorkflowNodeController;
use App\Http\Controllers\Pro\WorkflowPresetsController;
use App\Http\Controllers\McpAppsController;
use App\Http\Controllers\PersonalTokenController;
use App\Http\Controllers\ProfessionController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\RootKeyController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\TeamCatalogueController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TokenManagerController;
use App\Http\Controllers\ToolController;
use App\Http\Controllers\ToolShortcutsController;
use App\Http\Controllers\MachineToolController;
use App\Http\Controllers\ToolsController;
use App\Http\Controllers\TranscriptsController;
use App\Http\Controllers\TriggersController;
use App\Http\Controllers\WorkflowController;
use App\Http\Controllers\WorkflowRunController;
use App\Http\Controllers\Wifi\KpiController as WifiKpisController;
use App\Http\Controllers\Wp\ContentController as WpContentController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use App\Http\Middleware\EnsureAcpEnabled;
use App\Http\Middleware\ResolveApiTenant;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Console contract (Proposal 090-B, Phases 0-2)
|--------------------------------------------------------------------------
|
| Paths mirror the console's expected `/api/v1` base. Auth-bearing routes use
| Sanctum (bearer or the SPA cookie mode enabled in bootstrap/app.php).
|
| Authorization (090-g Phase 5): site roles are WordPress's, and the admin
| surfaces below carry `can:manage_options` — the same gate the console's nav
| uses. Hiding a button is UX; the middleware is the enforcement.
|
*/
Route::prefix('api/v1')->group(function (): void {
    Route::get('/features', FeaturesController::class);
    Route::get('/site', SiteController::class);

    // All three session routes share the `api` group so `statefulApi()` owns the
    // one session store. `/session/nonce` used to add the `web` group as well;
    // that started a second store, so the token it returned belonged to a
    // session the login POST could not see and every sign-in was a 419 CSRF
    // mismatch. Logout stays on `api` for the same reason.
    Route::get('/session/nonce', [SessionController::class, 'nonce']);

    Route::post('/session/login', [SessionController::class, 'login'])
        ->middleware('throttle:6,1');
    Route::post('/session/logout', [SessionController::class, 'logout'])
        ->middleware('auth');

    // Passwordless sign-in (149 §103). Unauthenticated by necessity — the caller
    // has no session yet, which is the point — and invisible when no estate has
    // opted in: both routes answer 404 in that case. The limiters are named
    // rather than per-minute counts because the request endpoint has to be
    // limited on TWO dimensions (identifier and IP) and a per-identifier limit
    // cannot be expressed as route middleware.
    Route::post('/magic-login/request', [MagicLoginController::class, 'request'])
        ->middleware('throttle:magic-login-request');
    Route::post('/magic-login/confirm', [MagicLoginController::class, 'confirm'])
        ->middleware('throttle:magic-login-confirm');

    // Inbound webhooks are public by necessity — the provider calls a fixed URL
    // with no session. The connection ULID in the URL is the capability; the
    // X-Hub-Signature-256 is the proof. Fail-closed: no secret → 403.
    Route::prefix('webhooks/whatsapp')->group(function (): void {
        Route::get('/{connectionId}', [WhatsAppWebhookController::class, 'verify'])
            ->middleware('throttle:120,1');
        Route::post('/{connectionId}', [WhatsAppWebhookController::class, 'handle'])
            ->middleware('throttle:120,1');
    });

    // Identity endpoint. Deliberately OUTSIDE tenant resolution: it is how a
    // client learns who it is and which estates it may select, so requiring a
    // selection first would leave a multi-estate client with no way to ask.
    // A machine principal reading its own identity has no narrower scope to
    // name, so this is the one route declaring `any` (159 §10.4).
    Route::middleware(['auth:sanctum', 'scope:any'])
        ->get('/session/me', [SessionController::class, 'me']);

    // Personal access tokens are user-scoped, not estate-scoped: a token belongs
    // to a person across every estate they can reach, so demanding an estate
    // selection before minting one would be a fiction (149 §26). Ownership is
    // the authorization on every route — no capability gate, because the token
    // carries the user's own authority and nothing more.
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/personal-tokens', [PersonalTokenController::class, 'index'])
            ->middleware('throttle:console');

        // Tighter than the console default: minting a credential is the one
        // action here that produces a durable secret.
        Route::post('/personal-tokens', [PersonalTokenController::class, 'store'])
            ->middleware('throttle:6,1');

        Route::delete('/personal-tokens/{token}', [PersonalTokenController::class, 'destroy'])
            ->middleware('throttle:console');
    });

    // Everything authenticated below acts inside one estate (149 §21).
    Route::middleware(['auth:sanctum,auth0', ResolveApiTenant::class])->group(function (): void {

        // Chat streams. Its own limiter, tighter than the console default,
        // because a stream holds the connection open.
        //
        // `/chat-client` is the console's transport: `useChatSpoke` →
        // `createChatFetch` POSTs here and translates the OpenAI-compatible
        // SSE frames into the AI SDK data-stream protocol client-side, so the
        // controller's `event: message` + `choices[].delta` output is the
        // whole contract. WordPress serves the same path and differs from
        // `/chat` only by its agentic-iteration ceiling (15 vs 5); the
        // orchestrator default is already 15.
        Route::middleware('throttle:chat')->group(function (): void {
            Route::post('/chat/stream', ChatStreamController::class);
            Route::post('/chat-client', ChatStreamController::class);
        });

        // OpenAI-compatible facade (Proposal 190, F1). Raw mode forwards tools
        // and returns tool_calls so LiteLLM-based runtimes (Frappe Flow) and
        // OpenAI SDKs can use the estate as a provider. Its own limiter: a
        // completion spends provider tokens, and a stream holds the connection.
        // `scope:estate,assistant` is what makes a scoped machine token usable:
        // the API group default-denies an unannotated route, so without a
        // declaration the documented server-to-server credential would 403
        // before the controller ran. Raw mode needs `estate`; assistant mode
        // needs `assistant`. Personal tokens carry `*` and are unaffected.
        Route::prefix('openai/v1')->middleware(['throttle:openai', 'scope:estate,assistant'])->group(function (): void {
            Route::get('/models', OpenAiModelsController::class);
            Route::post('/chat/completions', OpenAiChatCompletionsController::class);
            Route::post('/embeddings', OpenAiEmbeddingsController::class);
        });

        // ACP private HTTP bridge (Proposal 208). The ACP wire itself is spoken
        // over stdio by the local adapter; these routes are the host bridge it
        // drives. Feature-gated per estate (`enable_acp_server`) with a 404, and
        // `scope:estate,assistant` opens them to scoped machine credentials.
        Route::prefix('acp')
            ->middleware(['throttle:acp', 'scope:estate,assistant', EnsureAcpEnabled::class])
            ->group(function (): void {
                Route::post('/', AcpController::class);
                Route::post('/prompt', AcpPromptStreamController::class);
                Route::post('/permission', AcpPermissionController::class);
                Route::post('/tool-result', [AcpController::class, 'toolResultReserved']);
                Route::get('/sse', [AcpController::class, 'sseDeprecated']);
            });

        // ── Available to any authenticated user ──────────────────────────
        // Chat and its satellite surfaces are per-user, not administrative.
        // `wp/*` and `media` mirror WordPress's own capabilities: authors may
        // create content and upload files, subscribers may not.
        Route::middleware('throttle:console')->group(function (): void {
            // Proposal 162 — reading a stored file. A public file's URL is stable and
            // never needs this route; a private file has no URL at all, so this is the
            // only way in and the estate is checked per request.
            Route::get('/files/{id}', FileController::class)->whereNumber('id');

            Route::get('/chat-transcripts', [TranscriptsController::class, 'index']);
            Route::post('/chat-transcripts', [TranscriptsController::class, 'store']);
            Route::get('/chat-transcripts/{sessionKey}', [TranscriptsController::class, 'show']);
            Route::delete('/chat-transcripts/{sessionKey}', [TranscriptsController::class, 'destroy']);

            Route::get('/chat-memory/preferences', [MemoryController::class, 'preferences']);
            Route::post('/chat-memory/preferences', [MemoryController::class, 'updatePreferences']);
            Route::get('/chat-memory/recall', [MemoryController::class, 'recall']);
            Route::post('/chat-memory/store', [MemoryController::class, 'store']);
            Route::get('/chat-memory/audit', [MemoryController::class, 'audit']);
            Route::match(['put', 'patch'], '/chat-memory/{id}', [MemoryController::class, 'update']);
            Route::delete('/chat-memory/{id}', [MemoryController::class, 'destroy']);

            // Chat profiles — a per-user permission boundary over tool calls
            // (Proposal 015 port). The GET is the catalogue plus the resolved
            // profile; the PUT is the only writer, and selecting the site
            // default clears the override instead of pinning it.
            Route::get('/chat-profile', [ChatProfileController::class, 'show']);
            Route::match(['put', 'patch'], '/chat-profile', [ChatProfileController::class, 'update']);

            Route::get('/tools', ToolsController::class);

            // 159 slice 4 — machine tool execution. The catalogue above
            // stays readable to any member; executing is an action, so it
            // requires an assistant scope, the assistant's own tool list,
            // and an operator allowlist (`oos.deployment_machine_tools`).
            Route::post('/tools/{tool}', MachineToolController::class)
                ->middleware('scope:assistant');

            // The list stays readable: the console shows every role the
            // assistant catalogue. Everything below it is administrative.
            // A machine principal reaches the catalogue only with the estate
            // permission that names it — the setting gates the fleet, the scope
            // names the slice (159 §5 rule 4, §10.3).
            Route::get('/assistants', [AssistantController::class, 'index'])
                ->middleware(['assistant.rest:list', 'scope:estate:assistants.list']);

            // 090-g Phase 3 — org teams and user membership.
            //
            // `/teams` is already the WordPress agent-team surface (a named
            // collection of professions, consumed by the SPA's TeamsPage), so
            // the org primitive — users with roles — mounts under `/org`.
            // Reusing `/teams` would return a different shape at the same URL
            // and silently break the shared console.
            //
            // No `manage_options` here: membership is the authorization, and
            // TeamAccess decides per ability (a site administrator overrides).
            Route::prefix('org')->group(function (): void {
                Route::get('/teams', [TeamController::class, 'index']);
                Route::post('/teams', [TeamController::class, 'store']);
                Route::get('/teams/{team}', [TeamController::class, 'show']);
                Route::match(['put', 'patch'], '/teams/{team}', [TeamController::class, 'update']);
                Route::delete('/teams/{team}', [TeamController::class, 'destroy']);
                Route::post('/teams/{team}/members', [TeamController::class, 'storeMember']);
                Route::match(['put', 'patch'], '/teams/{team}/members/{user}', [TeamController::class, 'updateMember']);
                Route::delete('/teams/{team}/members/{user}', [TeamController::class, 'destroyMember']);
            });

            Route::middleware('can:edit_posts')->group(function (): void {
                // Phase 3c — WordPress-compatible content shim. The Laravel
                // profile points the console's `wpBase` at /api/v1/wp.
                Route::get('/wp/{restBase}', [WpContentController::class, 'index']);
                Route::post('/wp/{restBase}', [WpContentController::class, 'store']);
                Route::get('/wp/{restBase}/{id}', [WpContentController::class, 'show'])
                    ->whereNumber('id');

                // Assistant tool shortcuts (090-i). Same shaping rules as the
                // Pro route, shared through lib/core; editors only, matching
                // the console's permission matrix for this surface.
                Route::get('/pro/tool-shortcuts', [ToolShortcutsController::class, 'index']);

                // Slash commands (090-i). The console's chat drawer reads the
                // catalogue and the composer POSTs `/execute`. Per-command
                // capability is enforced by the executor, which is why this
                // group is edit_posts rather than manage_options.
                Route::get('/pro/slash-commands', [SlashCommandsController::class, 'index']);
                Route::post('/pro/slash-commands/execute', [SlashCommandsController::class, 'execute']);
            });

            Route::middleware('can:upload_files')->group(function (): void {
                // Phase 3d — media library. `wp/v2/media`-shaped list, read and
                // multipart upload (`file` field) for the console's Media
                // Library and the chat attachment picker.
                Route::get('/media', [MediaController::class, 'index']);
                Route::post('/media', [MediaController::class, 'store']);
                Route::get('/media/{id}', [MediaController::class, 'show'])->whereNumber('id');

                // Proposals 164 §164.30 — resumable uploads (tus 1.0.0 core).
                // PHP's `upload_max_filesize` is 2 MB in this image, so a file of
                // any real size cannot arrive in one request however wide the
                // application's own allowance is. Small requests, big files.
                Route::options('/media/uploads', [MediaUploadController::class, 'options']);
                Route::post('/media/uploads', [MediaUploadController::class, 'create']);

                // `Route::head()` is not on the registrar, so HEAD is declared through
                // `match`. Laravel answers a HEAD request by running the GET handler and
                // discarding the body; there is no GET here, so the handler is the status
                // probe itself.
                Route::match(['head'], '/media/uploads/{uploadId}', [MediaUploadController::class, 'status'])
                    ->where('uploadId', '[A-Fa-f0-9]{32}');
                Route::patch('/media/uploads/{uploadId}', [MediaUploadController::class, 'append'])
                    ->where('uploadId', '[A-Fa-f0-9]{32}');
                Route::delete('/media/uploads/{uploadId}', [MediaUploadController::class, 'destroy'])
                    ->where('uploadId', '[A-Fa-f0-9]{32}');

                // 090-j slice 2 — alt text is the one mutable field.
                Route::match(['put', 'patch'], '/media/{id}', [MediaController::class, 'update'])
                    ->whereNumber('id');
            });

            // OKF knowledge drawer. Any authenticated reader — the drawer sits
            // in the chat toolbar for every console user, which is the same
            // `read` permission WordPress requires on this surface. The `pro`
            // prefix matches `EndpointCapabilities::ROUTES['okf']` and the
            // console's `proApi` base.
            Route::prefix('pro/okf')->group(function (): void {
                Route::get('/bundles', [OkfController::class, 'bundles']);
                Route::get('/bundles/{bundle}/concepts', [OkfController::class, 'concepts'])
                    ->where('bundle', '[a-z0-9][a-z0-9_-]{0,99}');
                // Concept ids carry slashes (bundle-relative paths) and arrive
                // URL-encoded, so the segment constraint must allow them.
                Route::get('/bundles/{bundle}/concepts/{concept}', [OkfController::class, 'concept'])
                    ->where(['bundle' => '[a-z0-9][a-z0-9_-]{0,99}', 'concept' => '.+']);
                Route::get('/search', [OkfController::class, 'search']);
                Route::get('/skills', [OkfController::class, 'skills']);
            });
        });

        // ── Administrative surfaces (manage_options) ─────────────────────
        Route::middleware(['throttle:console', 'can:manage_options'])->group(function (): void {
            Route::get('/settings', [SettingsController::class, 'index']);
            Route::get('/settings/schema', [SettingsController::class, 'schema']);
            Route::get('/settings/values', [SettingsController::class, 'values']);
            Route::post('/settings/values', [SettingsController::class, 'updateValues']);

            // Proposal 162 §162.10 — the OKF write side. A bundle is
            // deployment-global knowledge, so writes are operator-scoped even
            // though they live on the console's `pro/okf` base: `manage_options`
            // is the authority, and no surface renders an editor yet.
            Route::post('/pro/okf/bundles/{bundle}/concepts', [OkfWriteController::class, 'writeConcept'])
                ->where('bundle', '[a-z0-9][a-z0-9_-]{0,99}');
            Route::delete('/pro/okf/bundles/{bundle}/concepts/{concept}', [OkfWriteController::class, 'deleteConcept'])
                ->where(['bundle' => '[a-z0-9][a-z0-9_-]{0,99}', 'concept' => '.+']);
            Route::post('/pro/okf/bundles/{bundle}/index', [OkfWriteController::class, 'regenerateIndex'])
                ->where('bundle', '[a-z0-9][a-z0-9_-]{0,99}');

            // 149 §188 — step-up verification for operator writes. The limiter is
            // tighter than the console default because this endpoint verifies a
            // password-like secret.
            Route::get('/ops/root-key', [RootKeyController::class, 'status']);
            Route::post('/ops/root-key/unlock', [RootKeyController::class, 'unlock'])
                ->middleware('throttle:6,1');
            Route::delete('/ops/root-key', [RootKeyController::class, 'lock']);

            Route::get('/diagnostics/overview', DiagnosticsController::class);

            // Proposal 150 — NV oOS WiFi. The controller adds no logic of its
            // own: it calls the portable NvoosWifi\Services\Class_Kpi_Service,
            // so this payload must match the WordPress route's by content.
            // tests/Feature/WifiKpisTest.php pins both against one committed
            // fixture (addons/nvoos-wifi/tests/fixtures/), which is the Phase 0
            // exit condition for portability.
            Route::get('/wifi/venues/{venue}/kpis', WifiKpisController::class)
                ->where('venue', '[A-Za-z0-9_\-]+');
            Route::get('/operations/cron', [OperationsController::class, 'cron']);
            Route::delete('/operations/cron/{jobId}', [OperationsController::class, 'removeCron']);
            Route::get('/operations/dlq', [OperationsController::class, 'dlq']);
            Route::post('/operations/dlq/{itemId}/retry', [OperationsController::class, 'retry']);
            Route::post('/operations/dlq/{itemId}/dismiss', [OperationsController::class, 'dismiss']);
            Route::get('/operations/timeline', [OperationsController::class, 'timeline']);

            // Portability mutates the whole assistant catalogue.
            Route::post('/assistants/export', [AssistantPortabilityController::class, 'export']);
            Route::post('/assistants/import', [AssistantPortabilityController::class, 'import']);

            Route::get('/cost/dashboard-summary', [AnalyticsController::class, 'summary']);
            Route::get('/cost/trend', [AnalyticsController::class, 'trend']);
            Route::get('/cost/by-provider', [AnalyticsController::class, 'byProvider']);

            // 090-i — the media command centre. Registered unconditionally so
            // the capability manifest can see the route; availability is
            // config-gated on `oos.media_worker.url`, because with no worker
            // there is nothing to report.
            Route::get('/pro/media-cc/health', [MediaCcController::class, 'health']);
            Route::post('/pro/media-cc/compression-sweep', [MediaCcController::class, 'sweep']);

            // 090-i — remote sites (Connections). The wizard posts flat
            // fields and reads them back flat, so the controller owns the
            // split into config/credentials.
            Route::get('/pro/remote-sites', [RemoteSitesController::class, 'index']);
            Route::get('/pro/remote-sites/types', [RemoteSitesController::class, 'types']);
            Route::post('/pro/remote-sites', [RemoteSitesController::class, 'store']);
            Route::post('/pro/remote-sites/{id}', [RemoteSitesController::class, 'update']);
            Route::delete('/pro/remote-sites/{id}', [RemoteSitesController::class, 'destroy']);
            Route::post('/pro/remote-sites/{id}/test', [RemoteSitesController::class, 'test']);

            // 090-i — the console Dashboard's command-centre section. Six
            // sourced KPIs, a derived agent-status map and the activity feed.
            Route::get('/pro/command-center/overview', [CommandCenterController::class, 'overview']);

            Route::post('/assistants', [AssistantController::class, 'store'])
                ->middleware(['assistant.rest:create', 'scope:estate:assistants.create']);
            Route::get('/assistants/{assistant}', [AssistantController::class, 'show']);
            Route::match(['put', 'patch'], '/assistants/{assistant}', [AssistantController::class, 'update']);
            Route::delete('/assistants/{assistant}', [AssistantController::class, 'destroy'])
                ->middleware(['assistant.rest:delete', 'scope:estate:assistants.delete']);

            // 090-b task 2.7 — the Test Assistant surface (WordPress's
            // Admin → AI Assistants → Test Assistant). Empty body resolves the
            // plan; a message runs one non-streaming turn and persists nothing.
            Route::post('/assistants/{assistant}/test', AssistantTestController::class);

            // Agent Skills catalogue — the assistant editor's skill picker
            // (090-b; WordPress serves the same shape from the base MCP
            // controller, administrators only). Read-only here.
            Route::get('/skills', [SkillController::class, 'index']);

            // Assistant MCP app assignments (090-i). The console's
            // McpAppsClient reads and replaces this list; secrets never
            // travel over it.
            Route::get('/mcp-apps/{assistant}', [McpAppsController::class, 'show']);
            Route::put('/mcp-apps/{assistant}', [McpAppsController::class, 'update']);

            // Assistant blueprint catalogue (090-b task 2.4, read half).
            Route::get('/blueprints', [BlueprintController::class, 'index']);
            Route::get('/blueprints/{toolkit}/{slug}', [BlueprintController::class, 'show'])
                ->where(['toolkit' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+']);
            Route::post('/blueprints/{toolkit}/{slug}/install', [BlueprintController::class, 'install'])
                ->where(['toolkit' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+']);

            // Phase 4 parity — WordPress's read-only team catalogue.
            Route::get('/teams', [TeamCatalogueController::class, 'index']);
            Route::get('/teams/{team}/members', [TeamCatalogueController::class, 'members']);

            // Phase 4 — profession catalogue (the assistant selector's source).
            Route::get('/professions', [ProfessionController::class, 'index']);
            Route::get('/professions/{slug}', [ProfessionController::class, 'show'])
                ->where('slug', '[a-z0-9_-]+');

            Route::get('/pro/ops/overview', OpsController::class);

            // Phase 3b — HITL approvals.
            Route::get('/approvals', [ApprovalsController::class, 'index']);
            Route::post('/approvals', [ApprovalsController::class, 'store']);
            Route::post('/approvals/{id}/{action}', [ApprovalsController::class, 'resolve'])
                ->whereIn('action', ['approve', 'deny']);

            // Phase 3b — workflow triggers. The console points `triggers` at
            // `/orchestration/triggers`; `/triggers` stays as the client-default
            // alias and the WordPress route parity.
            foreach (['/triggers', '/orchestration/triggers'] as $triggersPath) {
                Route::get($triggersPath, [TriggersController::class, 'index']);
                Route::post($triggersPath, [TriggersController::class, 'store']);
                Route::put($triggersPath.'/{id}', [TriggersController::class, 'update']);
                Route::delete($triggersPath.'/{id}', [TriggersController::class, 'destroy']);
                // 090-h — fire the trigger's workflow now (manual half of
                // trigger → execute; the scheduled half is nvoos:fire-triggers).
                Route::post($triggersPath.'/{id}/fire', [TriggersController::class, 'fire'])
                    ->whereNumber('id');
            }

            // Token manager — the credentials `AuthProvider::issueCredential()`
            // creates (Sanctum tokens named `oos-assistant-{id}`).
            Route::get('/token-manager/overview', [ TokenManagerController::class, 'overview' ]);
            Route::post('/token-manager/credentials/{assistant}/{credential}/revoke', [ TokenManagerController::class, 'revoke' ])
                ->whereNumber('assistant');
            Route::post('/token-manager/credentials/{assistant}/{credential}/delete', [ TokenManagerController::class, 'delete' ])
                ->whereNumber('assistant');
            Route::post('/token-manager/restrictions/{user}/lift', [ TokenManagerController::class, 'liftRestriction' ])
                ->whereNumber('user');

            // Orchestration overview — the console's Orchestration page. An
            // agent is an assistant record on this runtime, so the inventory
            // is real, and the recent-run feed reads `nvoos_workflow_runs`
            // (090-h H3). Only `last_used`, `workflow_pattern` and the
            // profession task patterns have no column here.
            Route::get('/orchestration/stats', OrchestrationStatsController::class);

            // 090-h H2 — workflow graph storage. A workflow is a content
            // record (`mcp_ai_workflow`), not a new table. WordPress gates
            // every one of these endpoints on `manage_options`
            // (WP_MCP_AI_REST_Workflow_CPT_Controller::permissions_check),
            // so they sit in this group rather than the edit_posts one.
            Route::get('/orchestration/workflows', [WorkflowController::class, 'index']);
            Route::post('/orchestration/workflows', [WorkflowController::class, 'store']);
            Route::get('/orchestration/workflows/{id}', [WorkflowController::class, 'show'])
                ->whereNumber('id');
            Route::match(['put', 'patch'], '/orchestration/workflows/{id}', [WorkflowController::class, 'update'])
                ->whereNumber('id');
            Route::delete('/orchestration/workflows/{id}', [WorkflowController::class, 'destroy'])
                ->whereNumber('id');

            // 090-h H3 — execution and run history. The executor walks the
            // saved graph (Kahn order); WordPress instead hands the graph to
            // an LLM-planned tool. Divergence recorded in the proposal.
            Route::post('/orchestration/workflows/{id}/execute', [WorkflowRunController::class, 'execute'])
                ->whereNumber('id');
            Route::get('/orchestration/runs', [WorkflowRunController::class, 'index']);
            Route::get('/orchestration/runs/{id}', [WorkflowRunController::class, 'show'])
                ->whereNumber('id');

            // 090-h H3 — the canvas's per-node run button.
            Route::post('/pro/workflow-builder/nodes/execute', [WorkflowNodeController::class, 'execute']);

            // Phase 3b — security posture, snapshots, self-test.
            Route::get('/security/posture', [SecurityController::class, 'posture']);
            Route::get('/security/preview-headers', [SecurityController::class, 'previewHeaders']);
            Route::get('/security/snapshots', [SecurityController::class, 'snapshots']);
            Route::post('/security/snapshot', [SecurityController::class, 'saveSnapshot']);
            Route::post('/security/restore', [SecurityController::class, 'restoreSnapshot']);
            Route::post('/security/self-test', [SecurityController::class, 'selfTest']);

            // Phase 3b — Paper Store (090-f Phase 3). `/search` must precede
            // `{collection}`. Segments are constrained to what the store accepts
            // as a path segment, so a traversal attempt is a 404 rather than an
            // exception from inside the store.
            $paperSegment = '[A-Za-z0-9][A-Za-z0-9_-]{0,63}';

            Route::get('/paper-store', [PaperStoreController::class, 'collections']);
            Route::get('/paper-store/search', [PaperStoreController::class, 'search']);
            Route::get('/paper-store/{collection}', [PaperStoreController::class, 'records'])
                ->where('collection', $paperSegment);
            Route::post('/paper-store/{collection}', [PaperStoreController::class, 'store'])
                ->where('collection', $paperSegment);
            Route::get('/paper-store/{collection}/{id}', [PaperStoreController::class, 'show'])
                ->where(['collection' => $paperSegment, 'id' => $paperSegment]);
            Route::put('/paper-store/{collection}/{id}', [PaperStoreController::class, 'update'])
                ->where(['collection' => $paperSegment, 'id' => $paperSegment]);
            Route::delete('/paper-store/{collection}/{id}', [PaperStoreController::class, 'destroy'])
                ->where(['collection' => $paperSegment, 'id' => $paperSegment]);

            // Phase 3c — Pro Schedule Manager. The console's `scheduleManager`
            // endpoint is `${pro}`, so these live under /api/v1/pro.
            Route::middleware('pro.entitlement:schedules')->prefix('pro')->group(function (): void {
                Route::get('/schedules', [SchedulesController::class, 'index']);
                Route::post('/schedules', [SchedulesController::class, 'store']);
                Route::get('/schedules/fleet-stats', [SchedulesController::class, 'fleetStats']);
                Route::get('/schedules/{id}', [SchedulesController::class, 'show']);
                Route::post('/schedules/{id}', [SchedulesController::class, 'update']);
                Route::delete('/schedules/{id}', [SchedulesController::class, 'destroy']);
                Route::post('/schedules/{id}/toggle', [SchedulesController::class, 'toggle']);
                Route::post('/schedules/{id}/trigger', [SchedulesController::class, 'trigger']);
                // The poll half of the async trigger: 202 + run id is useless
                // without a status resource the console can read.
                Route::get('/schedules/{id}/runs/{runId}', [SchedulesController::class, 'run'])
                    ->whereNumber('runId');
                Route::get('/schedules/{id}/history', [SchedulesController::class, 'history']);
                Route::get('/schedules/{id}/results', [SchedulesController::class, 'results']);

                Route::get('/presets', [PresetsController::class, 'index']);
                Route::get('/presets/{id}', [PresetsController::class, 'show']);
                Route::post('/presets/{id}/install', [PresetsController::class, 'install']);
            });

            // 090-h H1 — the workflow-preset catalogue. Separate from the
            // schedule presets above: different controller, different client.
            Route::prefix('pro/workflow-presets')->group(function (): void {
                Route::get('/', [WorkflowPresetsController::class, 'index']);
                Route::post('/{id}/install', [WorkflowPresetsController::class, 'install'])
                    ->where('id', '[a-z0-9_-]+');
            });

            // Phase 3c — Pro Records schema (content entities only).
            Route::middleware('pro.entitlement:records')->prefix('pro/records')->group(function (): void {
                Route::get('/schema', [RecordsController::class, 'schema']);

                // Not ported: WordPress-to-WordPress proxy and the
                // deep_research create flow. Answer 501, not 404.
                Route::get('/remote/{entity}', [RecordsController::class, 'remoteIndex']);
                Route::get('/remote/{entity}/{id}', [RecordsController::class, 'remoteShow'])->whereNumber('id');
                Route::post('/{entity}/research', [RecordsController::class, 'research']);
            });

            // Proposal 195 S5 — the console's `#/crm` surface. Response shapes
            // mirror the WordPress `mcp-ai-pro/v1/crm` controller because the SPA
            // is the contract: lists are bare page envelopes, single records are
            // bare rows, and segment/campaign endpoints are tool envelopes.
            Route::middleware('pro.entitlement:crm')->prefix('crm')->group(function (): void {
                Route::get('/overview', [CrmController::class, 'overview']);
                Route::get('/contacts', [CrmController::class, 'contacts']);
                Route::get('/contacts/{id}', [CrmController::class, 'contact'])->whereNumber('id');
                Route::get('/contacts/{id}/timeline', [CrmController::class, 'contactTimeline'])->whereNumber('id');
                Route::get('/contacts/{id}/attribution', [CrmController::class, 'contactAttribution'])->whereNumber('id');
                Route::get('/contacts/{id}/deals', [CrmController::class, 'contactDeals'])->whereNumber('id');
Route::get('/contacts/{id}/dnd', [CrmController::class, 'contactDnd'])->whereNumber('id');
Route::put('/contacts/{id}/dnd', [CrmController::class, 'setContactDnd'])->whereNumber('id');
Route::delete('/contacts/{id}/dnd', [CrmController::class, 'clearContactDnd'])->whereNumber('id');
Route::get('/{type}/{id}/associations', [CrmController::class, 'associations'])->where('type', '[a-z_]+')->whereNumber('id');
Route::post('/associations', [CrmController::class, 'linkAssociation']);
Route::post('/associations/unlink', [CrmController::class, 'unlinkAssociation']);

                Route::get('/companies', [CrmController::class, 'companies']);
                Route::get('/companies/{id}', [CrmController::class, 'company'])->whereNumber('id');

                Route::get('/deals', [CrmController::class, 'deals']);
                Route::get('/deals/{id}', [CrmController::class, 'deal'])->whereNumber('id');
                Route::post('/deals/{id}/stage', [CrmController::class, 'moveStage'])->whereNumber('id');
                Route::get('/pipeline', [CrmController::class, 'pipeline']);

                Route::get('/conversations', [CrmController::class, 'conversations']);
                Route::get('/conversations/{id}/messages', [CrmController::class, 'messages'])->whereNumber('id');
                Route::post('/conversations/{id}/reply', [CrmController::class, 'reply'])->whereNumber('id');
                Route::post('/conversations/{id}/seen', [CrmController::class, 'seen'])->whereNumber('id');
                Route::get('/inbox/unread', [CrmController::class, 'unread']);

                Route::get('/segments', [CrmController::class, 'segments']);
                Route::post('/segments', [CrmController::class, 'saveSegment']);
                Route::get('/segments/{id}', [CrmController::class, 'segment'])->where('id', '[A-Za-z0-9_\-]+');
                Route::get('/segments/{id}/preview', [CrmController::class, 'previewSegment'])->where('id', '[A-Za-z0-9_\-]+');

                // Literal before `{id}` so the capability read wins the match.
                Route::get('/campaigns/capabilities', [CrmController::class, 'campaignCapabilities']);
                Route::get('/campaigns', [CrmController::class, 'campaigns']);
                Route::post('/campaigns', [CrmController::class, 'saveCampaign']);
                Route::get('/campaigns/{id}', [CrmController::class, 'campaign'])->where('id', '[A-Za-z0-9_\-]+');
                Route::post('/campaigns/{id}/transition', [CrmController::class, 'transitionCampaign'])->where('id', '[A-Za-z0-9_\-]+');
                Route::get('/campaigns/{id}/performance', [CrmController::class, 'campaignPerformance'])->where('id', '[A-Za-z0-9_\-]+');
            });

            			// Proposal 084 — repeating dashboards. The console points
            // `dashboardsSchema` at `${pro}/dashboards/schema`; `DashboardsClient`
            // strips the trailing `/schema` and appends `/{id}/data`, so both
            // routes hang off this prefix. Responses are unwrapped to match
            // WordPress's `rest_ensure_response()` shape.
            Route::prefix('pro/dashboards')->group(function (): void {
                Route::get('/schema', [DashboardsController::class, 'schema']);
                Route::get('/{id}/data', [DashboardsController::class, 'data'])
                    ->where('id', '[a-z0-9_-]+');
            });

            // Phase 4 — manifest-driven Pro toolkits. Entitlement is checked
            // per manifest (`feature`) inside the controller, so the list can
            // filter unentitled families instead of failing wholesale.
            Route::prefix('pro/toolkits')->group(function (): void {
                Route::get('/', [ToolkitsController::class, 'index']);
                Route::get('/{slug}', [ToolkitsController::class, 'show']);
                Route::get('/{slug}/settings', [ToolkitsController::class, 'settings']);
                Route::post('/{slug}/settings', [ToolkitsController::class, 'updateSettings']);
                // Draft-from-query. Returns a draft for review; saving still goes
                // through storeEntity so one validation path governs writes.
                Route::post('/{slug}/research', [ToolkitsController::class, 'research']);
                Route::get('/{slug}/dashboard', [ToolkitsController::class, 'dashboard']);
                Route::get('/{slug}/entities/{entity}', [ToolkitsController::class, 'indexEntity']);
                Route::post('/{slug}/entities/{entity}', [ToolkitsController::class, 'storeEntity']);
                // Registered before `{id}` so the literal segments win the match.
                Route::get('/{slug}/entities/{entity}/duplicates', [ToolkitsController::class, 'duplicates']);
                Route::post('/{slug}/entities/{entity}/import', [ToolkitsController::class, 'importEntity']);
                Route::get('/{slug}/entities/{entity}/{id}', [ToolkitsController::class, 'showEntity']);
                Route::put('/{slug}/entities/{entity}/{id}', [ToolkitsController::class, 'updateEntity']);
                Route::delete('/{slug}/entities/{entity}/{id}', [ToolkitsController::class, 'destroyEntity']);
            });
        });
    });
});

Route::middleware(['auth:sanctum', 'throttle:tools', 'spike.local'])
    ->post('/dev/tools/{slug}', ToolController::class);
