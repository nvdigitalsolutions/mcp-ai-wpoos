# Proposal 194 — Implementation Plan (CRM Communications Intelligence)

**Date:** 2026-12-10
**Status:** 🚧 In progress — all package cores are merged and P2-A is complete across core, both stores, both tools and the console. Remaining: host/console wiring for P1-A..E and P2-C, and the P2-B console panel. Slice records: [194.1](./194.1-dnd-v2.md) · [194.2](./194.2-typed-associations.md) · [194.3](./194.3-sending-identities-core.md) · [194.4](./194.4-tag-registry-core.md) · [194.5](./194.5-workflow-primitives.md) · [194.6](./194.6-p1-e-primitives.md) · [194.7](./194.7-p2-c-primitives.md) · [194.8](./194.8-p2-a-snapshot-core.md) · [194.9](./194.9-p2-a-import-planner.md) · [194.10](./194.10-p2-a-applier.md) · [194.11](./194.11-p2-a-import-service.md) · [194.12](./194.12-p2-a-laravel-store.md) · [194.13](./194.13-p2-a-tools-wp-store.md) · [194.14](./194.14-p2-a-console-ui.md).
**Implements:** [Proposal 194 — CRM Communications Intelligence](./194-crm-communications-intelligence-proposal.md)
**Companions:** [Research notes](./194-crm-communications-intelligence-research.md) · [Proposal 129 plan](./129-outreach-crm-sellbird-hardening-implementation-plan.md) · [Proposal 191 plan](./191-business-profile-and-outreach-admissibility-implementation-plan.md) · [CRM toolkit README](../../../addons/pro/includes/tools/crm/README.md) · [Chat channels README](../../../addons/pro/includes/tools/chat-channels/README.md) · skills `mcp-ai-wpoos-toolkit-creation`, `mcp-ai-wpoos-toolkit-audit`, `mcp-ai-wpoos-laravel-runtime`, `mcp-ai-wpoos-spa-ui`, `mcp-ai-wpoos-spa-rest-contract`, `mcp-ai-wpoos-ecosystem-port`, `wp-rest-api`, `wp-security-audit`.

---

## 0. Ground rules

1. **Additive only.** No existing tool slug, option key, meta key, hook or default is removed. Existing slugs are extended in place.
2. **Contract-first.** Every shared behaviour lands in `lib/core` before either host implements it. No WordPress function, Eloquent model or provider SDK may appear in `lib/core`.
3. **One engine, two hosts, one console.** WordPress and Laravel bind the same contracts; the console consumes one REST contract. A page that cannot render on both backends declares the endpoint unavailable with a reason.
4. **Extend, do not fork.** Timeline aggregates existing stores; campaigns reuse the outbound dispatcher; workflow v2 extends `lib/core/Application/Workflow`; tags/attribution/DND extend consent and identity; snapshots reuse the blueprint installer and assistant portability.
5. **No silent default flips.** Existing sites stay on the `legacy` gate profile until an admin adopts `strict`. Each slice has a feature flag and a preview/dry-run path.
6. **Versioning.** Core files are `@since 3.2.0` (MIT). Pro files are `@since 3.5.0` (Proprietary). Laravel migrations follow the existing timestamp convention.
7. **Licence headers.** `lib/core` files carry `@license MIT` + `SPDX-License-Identifier: MIT`. `lib/laravel-adapter` and `addons/pro` files carry `@license Proprietary` + `SPDX-License-Identifier: LicenseRef-Proprietary`. `includes/` stays GPL-3.0-or-later.
8. **Tool authoring gates.** Canonical return envelope, two-gate sanitisation, `is_available()` gated on `enable_crm_toolkit`, capability flags, usage guidance, readiness entry, and all registration surfaces updated.
9. **Test before PR.** `php -l`, PHPCS, the core/adapter/app/Pro suites, console vitest, `tsc --noEmit`, both bundle builds, tool-readiness audit, endpoint-wiring gate and licence-boundary check must pass locally.
10. **Never `git add -A`.** Stage only the files this plan names. The repo is a shared worktree; verify the diff before staging.

---

## 1. Work breakdown

| Slice | Deliverable | Estimate | Depends on | Runtime |
|---|---|---|---|---|
| **Phase 0** | Contract freeze, manifest-entity spike, store/spike proof | 3–4 dev-days | — | All |
| **P0-A** | Unified contact timeline | 4–5 dev-days | Phase 0 | Core + WP + Laravel + console |
| **P0-B** | WhatsApp 24-hour window gate | 1.5–2 dev-days | Phase 0 | Core + WP (Laravel policy) |
| **P0-C** | Segments + campaigns | 7–9 dev-days | Phase 0, P0-A | Core + WP + Laravel + console |
| **P0-D** | First/last-touch attribution | 3–4 dev-days | Phase 0 | Core + WP + Laravel + console |
| **P1-A** | Workflow v2 (wait/if/goal/exit/re-entry) | 5–7 dev-days | P0-A, P0-C | Core + WP + Laravel |
| **P1-B** | Tag registry + bulk ops + triggers | 2.5–3.5 dev-days | P1-A | Core + WP + Laravel + console |
| **P1-C** | Sending identities + reputation | 3.5–4.5 dev-days | P0-C | Core + WP + Laravel + console |
| **P1-D** | DND v2 (global/inbound/reason codes) | 2–3 dev-days | P0-B | Core + WP + Laravel |
| **P1-E** | Lost reasons, followers, speed-to-lead | 3–4 dev-days | P1-A | Core + WP + Laravel + console |
| **P2-A** | Workspace snapshot | 3–4 dev-days | P1-A/B | Core + WP + Laravel + console |
| **P2-B** | Typed associations | 3–4 dev-days | Phase 0 | Core + WP + Laravel + console |
| **P2-C** | Conversation AI controls + surveys | 3–5 dev-days | P0-A, P1-A | Core + WP + Laravel + console |
| **Total** | | **44–61 dev-days** | | |

Estimates are engineering effort, not calendar. After Phase 0, WordPress and Laravel/console work can run in parallel; the per-slice estimates assume one engineer doing all layers. Two engineers (one host each) bring the calendar down to roughly 6–8 weeks.

**Merge order:** Phase 0 → P0-B → P0-A → P0-D → P0-C → P1-A → P1-D → P1-B → P1-C → P1-E → P2-A → P2-B → P2-C. One PR per slice (or per layer within a slice when the diff is large). P0-B is the only slice that can block a send; it ships last within P0 only after the legacy/strict tests pass.

---

## 2. Phase 0 — Architecture spikes and contract freeze

### 2.1 Goal

Prove the three assumptions the whole plan rests on before writing product code:

1. The generic toolkit entity engine can map a new CRM entity family to WordPress CPTs and Laravel records.
2. The console can gain a dedicated CRM page without breaking the existing `RecordsPage` behaviour.
3. `lib/core` can host the new contracts without importing host code.

### 2.2 Spike A — manifest entity mapping

**Question:** if `addons/pro/includes/toolkits/manifests/crm.json` gains `entities` for `segments` and `campaigns`, does the WordPress toolkit engine and the Laravel `ToolkitsController` both serve CRUD with the same envelope?

**Method:**

1. Add a temporary `entities` block for a throwaway `probe` entity (not committed).
2. Run `php artisan test --filter=ToolkitContractTest` on Laravel and the WordPress toolkit contract test.
3. Hit `GET/POST/PUT/DELETE /api/v1/pro/toolkits/crm/entities/probe` and the WordPress equivalent.
4. Confirm the WordPress engine maps the entity to a CPT/CCT through `WP_MCP_AI_Toolkit_Data_Store`; confirm Laravel writes `nvoos_toolkit_records`.
5. Record the envelope, pagination, sanitisation and capability behaviour.

**Outcome:** if both hosts serve CRUD, model `segments` and `campaigns` as manifest entities. If either host cannot, use dedicated `/api/v1/crm/segments` and `/api/v1/crm/campaigns` controllers and a dedicated WordPress CPT, and record the decision in §17.

### 2.3 Spike B — console route and endpoint contract

**Question:** can `spa-v2` own a `CrmPage` while the Complete Console's `/crm` route mounts it, without a second endpoint key per tab?

**Method:**

1. Confirm the current route chain: `ConsoleShell.tsx` `/crm` → `RecordsPage group="crm"`.
2. Confirm `spa-v2/src/router.tsx` can host `/crm` for the standalone app.
3. Add a stub `CrmPage` in spa-v2, mount it in the console, run `tsc --noEmit` and `vitest`.
4. Confirm one `crm` endpoint key is enough: the page calls sub-routes under the base.
5. Record the five wiring points and whether `surface-ownership.json` accepts a console-only row.

### 2.4 Spike C — core purity

**Question:** can the new services be tested in `lib/core` without a WordPress or Laravel bootstrap?

**Method:**

1. Create a throwaway `ContactTimeline` with two in-memory `TimelineSourceInterface` fakes.
2. Run it under `lib/core/phpunit.xml.dist`.
3. Confirm no `ABSPATH`, `get_post_meta`, `get_option`, `$wpdb`, Eloquent or `config()` symbol is reachable.

### 2.5 Contract freeze

Before leaving Phase 0, commit the interfaces and DTO skeletons (no behaviour) so both hosts can code against them:

- `lib/core/src/Domain/Contract/TimelineSourceInterface.php`
- `lib/core/src/Domain/Contract/SegmentStoreInterface.php`
- `lib/core/src/Domain/Contract/CampaignStoreInterface.php`
- `lib/core/src/Domain/Contract/TagRegistryInterface.php`
- `lib/core/src/Domain/Contract/SendingIdentityStoreInterface.php`
- `lib/core/src/Domain/Contract/ReputationStoreInterface.php`
- `lib/core/src/Domain/Contract/DndStoreInterface.php`
- `lib/core/src/Domain/Contract/AssociationRegistryInterface.php`
- `lib/core/src/Domain/Contract/WorkspaceSnapshotStoreInterface.php`
- `lib/core/src/Domain/Crm/*` DTOs and value objects.

### 2.6 Exit criteria

- The manifest-entity decision is recorded.
- The console route/endpoint decision is recorded.
- The contract files are committed and the core suite is green.
- No product behaviour has changed.

---

## 3. P0-A — Unified contact timeline

### 3.1 Files

#### Core

| File | Action | Responsibility |
|---|---|---|
| `lib/core/src/Domain/Crm/TimelineEntry.php` | New | Immutable DTO with `fromArray`/`toArray`, UTC timestamps |
| `lib/core/src/Domain/Crm/TimelinePage.php` | New | Entries, next cursor, per-source counts, `truncated` |
| `lib/core/src/Domain/Contract/TimelineSourceInterface.php` | New | `query( int $contact_id, array $args ): array` |
| `lib/core/src/Application/Crm/ContactTimeline.php` | New | Fan-out, merge, dedupe, sort, cursor |
| `lib/core/src/Tool/Crm/GetContactTimelineTool.php` | New | `get_contact_timeline` |
| `lib/core/resources/tool-readiness.php` | Edit | Readiness entry for the new tool |
| `lib/core/tests/Unit/Domain/Crm/TimelineEntryTest.php` | New | DTO contract |
| `lib/core/tests/Unit/Application/Crm/ContactTimelineTest.php` | New | Merge/dedupe/cursor with fakes |
| `lib/core/tests/Unit/Tool/Crm/GetContactTimelineToolTest.php` | New | Tool contract |

#### WordPress Pro

| File | Action | Responsibility |
|---|---|---|
| `addons/pro/includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-source.php` | New | Composite source; registers sub-sources |
| `addons/pro/includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-activities-source.php` | New | `mcp_ai_crm_activity` |
| `addons/pro/includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-messages-source.php` | New | `mcp_crm_message` |
| `addons/pro/includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-channel-source.php` | New | Chat-channel CCT/CPT |
| `addons/pro/includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-sequence-source.php` | New | Sequence events/outbox |
| `addons/pro/includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-stage-source.php` | New | `stage_history` meta |
| `addons/pro/includes/tools/crm/timeline/README.md` | New | Folder README |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-message-log.php` | Edit | Extend `get_messages_for_contact()` (or add `query()`) with `contact_id`, `channel`, `direction`, `after`, `before`, `limit`, `cursor` |
| `addons/pro/includes/tools/crm/init.php` | Edit | Require the timeline classes |
| `addons/pro/mcp-ai-wpoos-pro.php` | Edit | Register `get_contact_timeline` |
| `addons/pro/includes/tools/crm/README.md` | Edit | Module map + public surface |

#### Laravel

| File | Action | Responsibility |
|---|---|---|
| `docker/laravel/app-skeleton/database/migrations/2026_12_10_000001_create_nvoos_crm_messages_table.php` | New | Canonical message store if absent; guard with `Schema::hasTable` |
| `lib/laravel-adapter/src/Models/NvoosCrmMessage.php` | New | Eloquent model + casts |
| `lib/laravel-adapter/src/Adapter/CrmTimelineSource.php` | New | Implements `TimelineSourceInterface` over messages, toolkit records, workflow runs |
| `docker/laravel/app-skeleton/app/Http/Controllers/Pro/Crm/TimelineController.php` | New | `GET /api/v1/crm/timeline` |
| `docker/laravel/app-skeleton/routes/api.php` | Edit | Route inside `auth:sanctum,auth0` + `ResolveApiTenant` |
| `lib/laravel-adapter/src/ServiceProvider/NvoosServiceProvider.php` | Edit | Bind the source/aggregator; mirror in the app's `AppServiceProvider` where host readers are bound |
| `docker/laravel/app-skeleton/tests/Feature/Crm/CrmTimelineTest.php` | New | Tenant isolation, pagination, source merge |

#### Console

| File | Action | Responsibility |
|---|---|---|
| `addons/pro/assets/spa-v2/src/features/crm/CrmPage.tsx` | New | Shell with tabs |
| `addons/pro/assets/spa-v2/src/features/crm/components/ContactTimeline.tsx` | New | Timeline list, filters, read state |
| `addons/pro/assets/spa-v2/src/features/crm/api/timeline.ts` | New | Client |
| `addons/pro/assets/spa-v2/src/features/crm/crm.css` | New | Feature styles |
| `addons/pro/assets/spa-v2/src/features/crm/__tests__/timeline.test.tsx` | New | Render/filter/empty/error |
| `examples/nvoos-complete-velocity/src/console/ConsoleShell.tsx` | Edit | Mount `CrmPage` at `/crm` |
| `addons/pro/assets/spa-v2/src/api/config.ts` | Edit | `crm` endpoint key |
| `addons/pro/includes/class-wp-mcp-ai-pro-spa-config.php` | Edit | Emit `crm` |
| `examples/nvoos-complete-velocity/src/runtime-config.ts` | Edit | `crm` value |
| `examples/nvoos-pro-spa-vite/src/runtime-config.ts` | Edit | `crm` value |
| `contracts/console-endpoints.json` | Edit | `crm` key |
| `docker/laravel/app-skeleton/app/Support/EndpointCapabilities.php` | Edit | `crm` route mapping |
| `includes/class-wp-mcp-ai-endpoint-capabilities.php` | Edit | WordPress twin |
| `contracts/surface-ownership.json` | Edit | CRM console row |
| Both bundle outputs | Rebuild | `addons/pro/assets/spa-v2/assets/dist/` + `examples/nvoos-complete-velocity/dist/` |

### 3.2 Contract

`TimelineEntry`:

```text
id            string   source-scoped stable id
contact_id    int
occurred_at   string   UTC ISO 8601
type          enum     email|sms|whatsapp|dm|call|meeting|note|task|sequence|campaign|stage|consent|deal
direction     enum     inbound|outbound|internal
channel       string
summary       string   <= 200 chars
body_excerpt  string   <= 500 chars
actor         enum     contact|user|system|agent
source        enum     activity|message|channel|sequence|stage|consent|campaign
source_id     string
thread_id     string|null
read          bool
url           string|null
meta          array    bounded, no secrets
```

`get_contact_timeline` arguments:

| Argument | Type | Default | Notes |
|---|---|---|---|
| `contact_id` | int | required | CRM contact/lead id |
| `types` | string[] | all | Filter |
| `channels` | string[] | all | Filter |
| `direction` | string | all | `inbound|outbound|internal|all` |
| `date_from` / `date_to` | string | — | Inclusive, UTC or site timezone |
| `cursor` | string | — | Opaque; base64 of `{occurred_at, source, source_id}` |
| `limit` | int | 50 | Max 100 |

### 3.3 Merge algorithm

1. Fan out to every enabled source with `limit + 1` and the same upper bound (the cursor's `occurred_at`, or now).
2. Normalise every row to `TimelineEntry`; drop rows without a stable id.
3. Dedupe by `(source, source_id)`; a duplicate from a richer source wins (message > activity > derived).
4. Sort by `occurred_at DESC, source ASC, source_id DESC`.
5. Slice to `limit`; if more rows exist, emit a cursor from the last entry.
6. Return per-source counts and `truncated` when any source hit its cap.

### 3.4 Read state

- `_crm_timeline_last_read_at` on the contact (ISO 8601).
- `unread_count` = entries with `occurred_at > last_read_at` and `direction = inbound`.
- `POST /crm/timeline/read` sets the timestamp; WordPress uses the same capability gate as `get_contact_interactions`.
- Per-user read state is deferred to P2; the MVP is contact-level and documented as such.

### 3.5 Tests

- Core: merge order, duplicate collapse, cursor round-trip, empty sources, a source throwing a typed error (the aggregator degrades, does not fail).
- WordPress: message-log query, channel join by contact id and normalised phone, stage-history entries, capability denial.
- Laravel: tenant isolation (estate A cannot read estate B), SQLite/MySQL date handling, pagination.
- Console: render, filters, empty state, error state, read toggle.

### 3.6 Exit criteria

- One page returns all available sources for a seeded contact.
- p95 < 300 ms for 100 entries on a 10k-message contact in the dev stack.
- No new WordPress table; no duplicate message store.
- `get_contact_timeline` is registered, readiness-verified and in the `sales_crm` preset.
- The console `/crm` page renders the timeline on both backends with no endpoint gaps.

---

## 4. P0-B — WhatsApp 24-hour window and template gate

### 4.1 Files

| File | Action | Responsibility |
|---|---|---|
| `lib/core/src/Domain/Crm/ChannelWindowStatus.php` | New | State, last inbound, expiry, reason |
| `lib/core/src/Application/Crm/ChannelWindowPolicy.php` | New | 24-hour policy + template detection |
| `lib/core/tests/Unit/Application/Crm/ChannelWindowPolicyTest.php` | New | Open/closed/unknown, reset, template |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php` | Edit | Add `channel_window` check + reason codes |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-message-log.php` | Edit | `last_inbound( contact_id, channel )` |
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-whatsapp.php` | Edit | Accept `is_template`, `template_name`, `template_id`; pass to gate |
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-preview-pre-send-gate.php` | Edit | Return window status |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-engine.php` | Edit | Add `channel_window` defaults + settings profile |
| `addons/pro/includes/admin/class-wp-mcp-ai-crm-settings-page.php` | Edit | Add window settings (hours, strict/legacy) |
| `addons/pro/tests/tools/crm/test-crm-whatsapp-window.php` | New | Gate matrix |

### 4.2 Policy

```text
status(contact, channel, at):
  if channel != whatsapp: return open (policy not applicable)
  last = last_inbound(contact, whatsapp)
  if last is null: return unknown
  expires = last + 24h
  if at < expires: return open { last_inbound_at, expires_at }
  return closed { last_inbound_at, expires_at }
```

Gate order (fixed): **consent → DND → suppression → send window → channel window → reputation → content**.

Reason codes:

| Code | Meaning |
|---|---|
| `whatsapp_window_closed` | Free-form send outside 24 hours |
| `whatsapp_template_required` | Outside window; use an approved template |
| `whatsapp_window_unknown` | No inbound record; strict blocks, legacy warns |

### 4.3 Tests

- Free-form inside window → allowed.
- Free-form outside window → held with `whatsapp_window_closed`.
- Template outside window → allowed.
- No inbound + strict → held with `whatsapp_window_unknown`.
- No inbound + legacy → allowed with a warning.
- A later inbound resets the window.
- The preview tool reports the same verdict as the gate.

### 4.4 Exit criteria

- The gate refuses non-compliant WhatsApp sends on every outbound path.
- `review_held_send` can approve a held message with an audited override.
- Existing sites on `legacy` are unchanged.
- The `send_lead_whatsapp` schema is additive (old callers still work).

---

## 5. P0-C — Segments and campaigns

### 5.1 Files

#### Core

| File | Action | Responsibility |
|---|---|---|
| `lib/core/src/Domain/Crm/SegmentCondition.php` | New | Field/operator/value |
| `lib/core/src/Domain/Crm/SegmentRule.php` | New | `all`/`any` groups + validation |
| `lib/core/src/Domain/Crm/AudienceSnapshot.php` | New | Segment id, rule hash, count, sample |
| `lib/core/src/Domain/Crm/Campaign.php` | New | DTO |
| `lib/core/src/Domain/Crm/CampaignStateMachine.php` | New | Legal transitions |
| `lib/core/src/Domain/Contract/SegmentStoreInterface.php` | New | CRUD + preview |
| `lib/core/src/Domain/Contract/CampaignStoreInterface.php` | New | CRUD + recipients + events |
| `lib/core/src/Application/Crm/SegmentEvaluator.php` | New | Count/sample over a `ContentStoreInterface` |
| `lib/core/src/Application/Crm/CampaignPlanner.php` | New | Batch plan, caps, window, consent filter |
| `lib/core/src/Tool/Crm/ManageCrmSegmentTool.php` | New | `manage_crm_segment` |
| `lib/core/src/Tool/Crm/ManageCrmCampaignTool.php` | New | `manage_crm_campaign` |
| `lib/core/src/Tool/Crm/GetCrmCampaignPerformanceTool.php` | New | `get_crm_campaign_performance` |
| `lib/core/resources/tool-readiness.php` | Edit | Three readiness entries |
| `lib/core/tests/Unit/Domain/Crm/SegmentRuleTest.php` | New | Validation + operators |
| `lib/core/tests/Unit/Domain/Crm/CampaignStateMachineTest.php` | New | Transitions |
| `lib/core/tests/Unit/Application/Crm/SegmentEvaluatorTest.php` | New | Count/sample |
| `lib/core/tests/Unit/Application/Crm/CampaignPlannerTest.php` | New | Batch/caps/filters |

#### WordPress Pro

| File | Action | Responsibility |
|---|---|---|
| `addons/pro/includes/tools/crm/campaigns/class-wp-mcp-ai-crm-segment-store.php` | New | Option `wp_mcp_ai_crm_segments`, schema 1, autoload `no` |
| `addons/pro/includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-store.php` | New | CPT `mcp_ai_crm_campaign` + meta |
| `addons/pro/includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-runner.php` | New | Scheduler job, batches, per-recipient result |
| `addons/pro/includes/tools/crm/campaigns/class-wp-mcp-ai-tool-manage-crm-segment.php` | New | Tool |
| `addons/pro/includes/tools/crm/campaigns/class-wp-mcp-ai-tool-manage-crm-campaign.php` | New | Tool |
| `addons/pro/includes/tools/crm/campaigns/class-wp-mcp-ai-tool-get-crm-campaign-performance.php` | New | Tool |
| `addons/pro/includes/tools/crm/campaigns/README.md` | New | Folder README |
| `addons/pro/includes/tools/crm/init.php` | Edit | Require |
| `addons/pro/mcp-ai-wpoos-pro.php` | Edit | Register |
| `addons/pro/includes/admin/class-wp-mcp-ai-crm-settings-page.php` | Edit | Campaigns/segments UI |
| `addons/pro/includes/toolkits/manifests/crm.json` | Edit | Settings; `entities` only if Phase 0 approves |
| `addons/pro/tests/tools/crm/test-crm-segments.php` | New | CRUD + preview |
| `addons/pro/tests/tools/crm/test-crm-campaigns.php` | New | State machine + runner + filters |

#### Laravel

| File | Action | Responsibility |
|---|---|---|
| Migrations | New | Campaign recipients/events if not using toolkit records; segments if not entities |
| `lib/laravel-adapter/src/Adapter/CrmSegmentStore.php` | New | Contract |
| `lib/laravel-adapter/src/Adapter/CrmCampaignStore.php` | New | Contract |
| `lib/laravel-adapter/src/Jobs/RunCrmCampaignJob.php` | New | Batch send, `withoutOverlapping`, retry/backoff |
| `docker/laravel/app-skeleton/app/Http/Controllers/Pro/Crm/SegmentsController.php` | New | CRUD + preview |
| `docker/laravel/app-skeleton/app/Http/Controllers/Pro/Crm/CampaignsController.php` | New | CRUD + schedule/pause/cancel + performance |
| `docker/laravel/app-skeleton/routes/api.php` | Edit | `/crm/segments`, `/crm/campaigns` |
| `docker/laravel/app-skeleton/tests/Feature/Crm/CrmSegmentsTest.php` | New | CRUD + preview + tenant |
| `docker/laravel/app-skeleton/tests/Feature/Crm/CrmCampaignsTest.php` | New | State machine + runner + filters |

#### Console

| File | Action | Responsibility |
|---|---|---|
| `features/crm/pages/CampaignsPage.tsx` | New | List/detail/schedule/results |
| `features/crm/pages/SegmentsPage.tsx` | New | List + rule builder + preview |
| `features/crm/components/SegmentBuilder.tsx` | New | All/any groups |
| `features/crm/components/CampaignTable.tsx` | New | Status, audience, results |
| `features/crm/api/segments.ts` | New | Client |
| `features/crm/api/campaigns.ts` | New | Client |
| `features/crm/__tests__/segments.test.tsx` | New | Builder/preview |
| `features/crm/__tests__/campaigns.test.tsx` | New | Table/actions |

### 5.2 Segment fields and operators

| Field | Type | Operators |
|---|---|---|
| `lifecycle_stage` | enum | `equals`, `in`, `not_in` |
| `lead_status` | enum | `equals`, `in`, `not_in` |
| `pipeline_stage` | enum | `equals`, `in`, `not_in` |
| `tags` | string[] | `contains`, `not_contains`, `exists` |
| `lead_score` / `fit_score` / `intent_score` / `engagement_score` | int | `gte`, `lte`, `between` |
| `consent_email` / `consent_sms` / `consent_whatsapp` | bool | `equals` |
| `source` | string | `equals`, `contains` |
| `timezone` | string | `equals`, `in` |
| `last_activity_days` | int | `gte`, `lte`, `between` |
| `created_days` | int | `gte`, `lte`, `between` |
| `profile_fit_status` | enum | `equals`, `in` |

Validation: max 20 conditions per group, max 3 nested groups, string length caps, no user-supplied regex, allowed fields only.

### 5.3 Campaign state machine

```text
draft → scheduled → running → completed
  │        │           │
  │        ├→ cancelled├→ cancelled
  │        └→ paused ──┘
  └→ cancelled
paused → running | cancelled
```

Illegal transitions return `WP_Error` / a typed Laravel 422. Every transition writes an audit row.

### 5.4 Campaign runner

1. Load the campaign and its audience snapshot; refuse if the snapshot is missing or the rule hash no longer matches (the snapshot is authoritative).
2. Filter the snapshot through consent, DND, suppression, send window, channel window and reputation at **send time** (a contact may have opted out after the snapshot).
3. Apply the batch size (default 50), the daily cap per identity and the throttle (messages per minute).
4. Send through the existing outbound dispatcher; record `sent|delivered|bounced|replied|unsubscribed|held|failed` per recipient.
5. Pause on a global kill switch, an identity reputation block, or an operator action.
6. Emit a summary event; the console polls the performance endpoint.

### 5.5 Tests

- Segment validation rejects unknown fields, too many conditions and invalid operators.
- Preview count matches the snapshot count within 1%.
- Campaign transitions reject illegal moves.
- A contact who opts out after the snapshot is excluded at send time.
- A WhatsApp recipient outside the window is held, not failed.
- The daily cap and throttle are enforced.
- Pause/cancel takes effect within one batch.
- Laravel: tenant isolation, queue retry, `withoutOverlapping`.

### 5.6 Exit criteria

- Segments and campaigns are usable from the console on both backends.
- No second send engine: the campaign runner calls the existing dispatcher and gate.
- Per-channel results reconcile with provider counters.
- The global kill switch and dry-run mode work.

---

## 6. P0-D — First-touch and last-touch attribution

### 6.1 Files

| File | Action | Responsibility |
|---|---|---|
| `lib/core/src/Domain/Crm/AttributionTouch.php` | New | DTO |
| `lib/core/src/Application/Crm/AttributionNormalizer.php` | New | Validation/normalisation |
| `lib/core/src/Application/Crm/AttributionMerger.php` | New | First immutable, last replaceable |
| `lib/core/src/Tool/Crm/GetCrmAttributionReportTool.php` | New | Report |
| `lib/core/tests/Unit/Application/Crm/AttributionTest.php` | New | Normalise/merge |
| `addons/pro/includes/tools/crm/attribution/class-wp-mcp-ai-crm-attribution.php` | New | Capture + meta write |
| `addons/pro/includes/tools/crm/attribution/class-wp-mcp-ai-tool-get-crm-attribution-report.php` | New | Tool |
| `addons/pro/includes/tools/crm/attribution/README.md` | New | Folder README |
| `addons/pro/includes/tools/crm/inbound/class-wp-mcp-ai-crm-web-form-listener.php` | Edit | Capture query/referrer |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-link-tracker.php` | Edit | Capture on tracked visit |
| `addons/pro/includes/tools/crm/leads/class-wp-mcp-ai-tool-create-lead.php` | Edit | Write first touch |
| `addons/pro/tests/tools/crm/test-crm-attribution.php` | New | Capture/merge/report |
| Laravel migration | New | Attribution columns/table with guards |
| `docker/laravel/app-skeleton/app/Http/Controllers/Pro/Crm/AttributionController.php` | New | `POST /crm/attribution`, `GET /crm/attribution/report` |
| `lib/laravel-adapter/src/Adapter/CrmAttributionStore.php` | New | Contract |
| `docker/laravel/app-skeleton/tests/Feature/Crm/CrmAttributionTest.php` | New | Capture/report/tenant |
| Console `AttributionPanel.tsx` + `api/attribution.ts` | New | First/last source, campaign, pipeline value |

### 6.2 Rules

- First touch is written only when `_crm_attribution_first` is absent.
- Last touch is replaced when the new `captured_at` is newer.
- Empty/unknown parameters are dropped, not stored as empty strings.
- URLs must be `http`/`https`; credentials and fragments are stripped; length caps apply.
- IP and user agent are **not** stored by default; a filter can opt in with a documented lawful basis.
- The report groups by first source, last source, campaign, channel and month; it returns deal count and pipeline value.

### 6.3 Exit criteria

- A tracked visit writes both touches; a later visit updates only the last.
- The report matches a hand-computed fixture.
- No PII is stored by default.
- The console panel renders on both backends.

---

## 7. P1-A — Workflow v2

### 7.1 Files

| File | Action | Responsibility |
|---|---|---|
| `lib/core/src/Application/Workflow/Nodes/WaitUntilNode.php` | New | Absolute/duration/business-hours wait |
| `lib/core/src/Application/Workflow/Nodes/IfElseNode.php` | New | all/any conditions |
| `lib/core/src/Application/Workflow/Nodes/GoalNode.php` | New | Goal detection |
| `lib/core/src/Application/Workflow/Nodes/ExitNode.php` | New | Exit-on |
| `lib/core/src/Application/Workflow/WorkflowExecutor.php` | Edit | Register nodes, re-entry |
| `lib/core/src/Application/Workflow/CrmRuleCompiler.php` | New | Rule → graph |
| `lib/core/tests/Unit/Application/Workflow/WaitIfGoalTest.php` | New | Execution |
| `addons/pro/includes/tools/crm/command-center/class-wp-mcp-ai-tool-create-crm-workflow-rule.php` | Edit | Compile on save |
| `addons/pro/includes/tools/crm/command-center/class-wp-mcp-ai-tool-manage-workflow-rules.php` | Edit | Recompile on update |
| `addons/pro/includes/tools/crm/command-center/class-wp-mcp-ai-tool-simulate-workflow-rule.php` | Edit | Simulate the graph |
| `addons/pro/includes/tools/crm/sequences/class-wp-mcp-ai-tool-create-outreach-sequence.php` | Edit | Accept `goal`/`exit_on` |
| `addons/pro/tests/tools/crm/test-crm-workflow-v2.php` | New | Compile/execute/exit/re-entry |
| Laravel | Edit | `WorkflowRunner` + `nvoos:fire-triggers` use the extended executor |

### 7.2 Semantics

- `wait_until`: resume at the absolute UTC time; business-hours waits compute the next window in the contact timezone; a duration is relative to the previous node's completion.
- `if_else`: evaluate conditions against the contact snapshot at node execution time; both branches must terminate or reach an explicit `end`.
- `goal`: if the goal event occurred after the workflow start, skip remaining nodes and record `goal_reached`.
- `exit_on`: same as goal but records `exited`.
- `re_entry`: `once` (default), `after_days`, `always`; keyed by contact + workflow.
- Idempotency: every node execution records a `run_id` + `node_id`; a retry must not double-send.

### 7.3 Exit criteria

- A rule with a 2-day wait, a score branch and an exit-on-reply runs identically on both hosts.
- Existing rules compile to a single-condition graph and behave unchanged.
- Retries do not double-send.
- The simulator and the executor agree.

---

## 8. P1-B — Tag registry

### 8.1 Files

| File | Action |
|---|---|
| `lib/core/src/Domain/Crm/Tag.php` | New |
| `lib/core/src/Domain/Contract/TagRegistryInterface.php` | New |
| `lib/core/src/Application/Crm/TagService.php` | New |
| `lib/core/src/Tool/Crm/ManageCrmTagTool.php` | New |
| `lib/core/tests/Unit/Application/Crm/TagServiceTest.php` | New |
| `addons/pro/includes/tools/crm/tags/class-wp-mcp-ai-crm-tag-registry.php` | New |
| `addons/pro/includes/tools/crm/tags/class-wp-mcp-ai-tool-manage-crm-tag.php` | New |
| `addons/pro/includes/tools/crm/tags/README.md` | New |
| `docker/laravel/app-skeleton/database/migrations/*_create_nvoos_crm_tags_tables.php` | New |
| `lib/laravel-adapter/src/Adapter/CrmTagRegistry.php` + `Pro/Crm/TagsController.php` | New |
| Console tag manager component | New |

### 8.2 Rules

- Slug normalisation: lowercase, hyphens, max 64 chars; a rename updates the label, not the slug, unless `migrate_slug=true`.
- Merge: move all links to the target, delete the source, return the moved count.
- Bulk add/remove: max 500 contacts per call; per-contact result array + `errorCount`.
- Triggers: `tag_added` / `tag_removed` fire once per contact per operation.

### 8.3 Exit criteria

- Bulk operations report partial success.
- Merge is idempotent.
- A tag trigger starts a workflow on both hosts.

---

## 9. P1-C — Sending identities and reputation

### 9.1 Files

| File | Action |
|---|---|
| `lib/core/src/Domain/Crm/SendingIdentity.php` | New |
| `lib/core/src/Domain/Crm/ReputationPolicy.php` | New |
| `lib/core/src/Domain/Contract/SendingIdentityStoreInterface.php` | New |
| `lib/core/src/Domain/Contract/ReputationStoreInterface.php` | New |
| `lib/core/src/Application/Crm/ReputationEvaluator.php` | New |
| `lib/core/src/Tool/Crm/GetSendingReputationTool.php` | New |
| `addons/pro/includes/tools/crm/reputation/class-wp-mcp-ai-crm-sending-identities.php` | New |
| `addons/pro/includes/tools/crm/reputation/class-wp-mcp-ai-tool-manage-sending-identity.php` | New |
| `addons/pro/includes/tools/crm/reputation/class-wp-mcp-ai-tool-get-sending-reputation.php` | New |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-deliverability.php` | Edit: enforce cap + identity pause |
| `addons/pro/includes/tools/crm/outbound/*` | Edit: resolve identity + cap |
| `docker/laravel/app-skeleton/database/migrations/*_create_nvoos_crm_sending_identity_tables.php` + `lib/laravel-adapter/src/Adapter/CrmSendingIdentityStore.php` + `Pro/Crm/ReputationController.php` | New |
| Console reputation dashboard | New |

### 9.2 Thresholds

| Metric | Warn | Block |
|---|---|---|
| Complaint rate (7-day) | 0.1% | 0.3% |
| Bounce rate (7-day) | 1.5% | 2.0% |

Actions: `warn` (audit + inbox item), `throttle` (halve the daily cap), `pause` (cap 0 until an operator clears it). The policy is shared; the host supplies the counters.

### 9.3 Exit criteria

- The warmup cap is enforced on every CRM send path.
- A simulated 0.4% complaint rate pauses the identity.
- The console shows per-identity rates and pause state.

---

## 10. P1-D — DND v2

### 10.1 Files

| File | Action |
|---|---|
| `lib/core/src/Domain/Crm/DndState.php` | New |
| `lib/core/src/Domain/Contract/DndStoreInterface.php` | New |
| `lib/core/src/Tool/Crm/ManageCrmDndTool.php` | New |
| `addons/pro/includes/tools/crm/compliance/class-wp-mcp-ai-crm-dnd.php` | New (or extend consent) |
| `addons/pro/includes/tools/crm/compliance/class-wp-mcp-ai-tool-manage-crm-dnd.php` | New |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-consent.php` | Edit |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-suppression.php` | Edit |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php` | Edit |
| `docker/laravel/app-skeleton/database/migrations/*_create_nvoos_crm_dnd_table.php` + `lib/laravel-adapter/src/Adapter/CrmDndStore.php` + `Pro/Crm/DndController.php` | New |
| Tests | New |

### 10.2 Rules

- `status`: `clear|blocked|unknown`.
- `scope`: `global|channel`; `direction`: `outbound|inbound|both`.
- Inbound DND pauses bots/auto-replies; a human takeover can still reply.
- No record is `clear` (a suppression list is a block list); `unknown` is reserved for a stored record that cannot be read.
- `unknown` (an unreadable stored state) fails closed in `strict`, warns in `legacy`.
- Every change writes an audit row with `set_by`, `reason_code` and `note`.

### 10.3 Exit criteria

- A global DND stops every outbound channel.
- An inbound DND stops auto-replies but not human replies.
- A missing record returns `clear`; a malformed store returns `unknown`, not `clear`.

---

## 11. P1-E — Lost reasons, followers, speed-to-lead

### 11.1 Files

| File | Action |
|---|---|
| `lib/core/src/Domain/Crm/LostReason.php` | New (code pack) |
| `lib/core/src/Domain/Crm/SpeedToLeadStatus.php` | New |
| `addons/pro/includes/tools/crm/deals/class-wp-mcp-ai-tool-move-deal-stage.php` | Edit: `lost_reason`, `lost_reason_note` |
| `addons/pro/includes/tools/crm/deals/class-wp-mcp-ai-crm-lost-reasons.php` | New |
| `addons/pro/includes/tools/crm/deals/class-wp-mcp-ai-tool-manage-crm-follower.php` | New |
| `addons/pro/includes/tools/crm/leads/class-wp-mcp-ai-crm-speed-to-lead.php` | New |
| `addons/pro/includes/tools/crm/leads/class-wp-mcp-ai-tool-get-speed-to-lead-status.php` | New |
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-schedule-follow-up.php` | Edit: SLA escalation |
| `docker/laravel/app-skeleton/database/migrations/*_create_nvoos_crm_followers_table.php` + `lib/laravel-adapter/src/Adapter/CrmFollowerStore.php` | New |
| Console SLA badge + lost-reason picker | New |

### 11.2 Rules

- Moving to `closed_lost` requires a `lost_reason` from the code pack (or `other` + note).
- `_first_response_due_at` defaults to 5 minutes after inbound lead creation; configurable per toolkit.
- `met` / `breached` / `pending` is computed from `_first_response_at`; a breach emits an inbox item and an audit row.
- Followers are user IDs; a follower receives an activity notification but does not become the owner.

### 11.3 Exit criteria

- A closed-lost deal without a reason is refused with a typed error.
- A lead unanswered after the SLA appears in `get_workflow_inbox`.
- The missed-call text-back preset respects consent and quiet hours.

---

## 12. P2-A — Workspace snapshot

### 12.1 Files

| File | Action |
|---|---|
| `lib/core/src/Domain/Crm/WorkspaceSnapshot.php` | New (schema + validator) |
| `lib/core/src/Domain/Contract/WorkspaceSnapshotStoreInterface.php` | New |
| `lib/core/src/Application/Crm/WorkspaceSnapshotService.php` | New (export/import plan) |
| `addons/pro/includes/tools/crm/snapshot/class-wp-mcp-ai-crm-workspace-snapshot.php` | New |
| `addons/pro/includes/tools/crm/snapshot/class-wp-mcp-ai-tool-export-workspace-snapshot.php` | New |
| `addons/pro/includes/tools/crm/snapshot/class-wp-mcp-ai-tool-import-workspace-snapshot.php` | New |
| `docker/laravel/app-skeleton/database/migrations/*_create_nvoos_workspace_snapshots_table.php` + `lib/laravel-adapter/src/Adapter/CrmWorkspaceSnapshotStore.php` + `Pro/Crm/SnapshotsController.php` + `app/Console/Commands/NvoosWorkspaceCommand.php` | New |
| Console export/import UI | New |

### 12.2 Bundle rules

- Schema version 1; `kind: nvoos-crm-workspace`.
- Includes: metadata, settings (secrets redacted), business profile, ICP profiles/weights, sequences, workflow rules + compiled graphs, templates, schedules, presets, segment definitions, tag registry, campaign definitions (no audience), feature toggles.
- Excludes by default: credentials, API keys, PII, message bodies, suppression lists, audit logs, consent records, campaign recipients.
- Import: dry-run by default; conflict policy `skip|overwrite|merge`; unknown keys are preserved under `_unknown` and warned, not dropped.
- Import never overwrites a newer local record unless `overwrite` is explicit.

### 12.3 Exit criteria

- Export → clean import round-trips on both hosts.
- No secret appears in the bundle (test with canary values).
- Dry-run reports create/update/skip counts before writing.

---

## 13. P2-B — Typed associations

### 13.1 Files

| File | Action |
|---|---|
| `lib/core/src/Domain/Crm/AssociationType.php` | New |
| `lib/core/src/Domain/Contract/AssociationRegistryInterface.php` | New |
| `lib/core/src/Application/Crm/AssociationService.php` | New |
| `lib/core/src/Tool/Crm/ManageCrmAssociationTool.php` | New |
| `addons/pro/includes/tools/crm/associations/class-wp-mcp-ai-crm-association-registry.php` | New |
| `addons/pro/includes/tools/crm/associations/class-wp-mcp-ai-tool-manage-crm-association.php` | New |
| `docker/laravel/app-skeleton/database/migrations/*_create_nvoos_associations_table.php` + `lib/laravel-adapter/src/Adapter/CrmAssociationRegistry.php` + `Pro/Crm/AssociationsController.php` | New |
| Console related-records panel | New |

### 13.2 Rules

- Type: `from_type`, `to_type`, `relation`, `cardinality`.
- Edge: `from_type`, `from_id`, `to_type`, `to_id`, `relation`, `meta` (bounded).
- Uniqueness: `(from_type, from_id, to_type, to_id, relation)`.
- Deletion of a record does not cascade by default; a `delete_edges` flag is explicit.
- Cardinality is enforced on create (`one_to_one` rejects a second edge).

### 13.3 Exit criteria

- A contact can be linked to a company and a deal with typed relations.
- The one-to-one constraint is enforced.
- The console lists related records on the contact page.

---

## 14. P2-C — Conversation AI controls and surveys

### 14.1 Files

| File | Action |
|---|---|
| `lib/core/src/Domain/Crm/BotPersona.php` | New |
| `lib/core/src/Domain/Crm/Survey.php` + `SurveyResponse.php` | New |
| `lib/core/src/Application/Crm/SurveyService.php` | New |
| `addons/pro/includes/tools/crm/support/class-wp-mcp-ai-crm-bot-persona.php` | New |
| `addons/pro/includes/tools/crm/support/class-wp-mcp-ai-tool-get-crm-survey-results.php` | New |
| `addons/pro/includes/tools/chat-channels/*` | Edit: auto-pause on takeover, persona resolution |
| `docker/laravel/app-skeleton/database/migrations/*_create_nvoos_crm_surveys_tables.php` + `lib/laravel-adapter/src/Adapter/CrmSurveyStore.php` + `Pro/Crm/SurveysController.php` | New |
| Console AI controls + survey results | New |

### 14.2 Rules

- Persona per channel; an empty persona falls back to the assistant default.
- Confidence below the threshold routes to a human queue.
- A human takeover pauses the bot for that contact until an operator resumes it.
- Survey responses link to the contact and, when present, the deal; NPS is computed, not stored as a single mutable field.

### 14.3 Exit criteria

- A takeover pauses auto-replies within one message.
- A survey response creates a timeline entry.
- The console shows the NPS trend.

---

## 15. Cross-runtime validation matrix

Record the baseline before starting; do not quote a count you have not seen.

| Gate | Command | Baseline (recorded in the runtime skill) |
|---|---|---|
| Core unit | `php -d extension=fileinfo vendor/bin/phpunit` in `lib/core` | 1751 tests / 6185 assertions (2026-11-15) |
| Adapter | `vendor/bin/phpunit` in a scratch `lib/laravel-adapter` tree | 348 tests / 1825 assertions (2026-11-23) |
| Laravel app | `docker exec -w /app oos-laravel-app php -d memory_limit=1G vendor/bin/phpunit` | 920 tests / 5125 assertions (2026-11-17) |
| Laravel style | `php vendor/bin/phpcs --standard=phpcs-laravel.xml.dist --error-severity=1 --warning-severity=8` | 807 files, 0 errors (2026-11-15) |
| WordPress Pro CRM | `vendor/bin/phpunit tests/pro/tools/crm/` | Re-measure |
| WPCS | `composer run lint` / `composer run format` | 0 errors |
| Console unit | `npm test` in `addons/pro/assets/spa-v2` | Re-measure |
| Console typecheck | `npm run typecheck` in the console app | 0 errors |
| Console build | `npm run build` in spa-v2 + `examples/nvoos-complete-velocity` | Deterministic; rebuild both |
| Console smoke | `npm run test:e2e` in `examples/nvoos-complete-velocity` | 6 passed / ~30 s (2026-11-14) |
| Tool readiness | `php bin/audit-tool-readiness.php` | 0 violations |
| Endpoint wiring | `php bin/check-endpoint-wiring.php` + the console contract test | 0 gaps |
| Licence boundary | `bash bin/check-license-boundary.sh` | 0 violations |
| Mirror | Ecosystem-port byte-identity verifier | 0 diffs for mirrored files |

**Runtime traps to respect:**

- `lib/core` is MIT; do not copy a GPL or Proprietary header into it.
- `lib/laravel-adapter` is Proprietary; do not copy an MIT header into it.
- The Laravel app is a synced copy of `docker/laravel/app-skeleton`; sync before running.
- `optimize:clear` does not reach a warm Octane worker; run `octane:reload` after route/panel changes.
- Laravel migrations guard and backfill; SQLite is the test database, MySQL is production.
- The console's two bundles must be rebuilt together; the sync workflow ships the committed `dist/`.
- A new endpoint key is five wiring points, not one.
- The Content Graph Pro mirror is byte-identical; use the register, not a guess.

---

## 16. Rollout and rollback

### 16.1 Rollout

1. Merge Phase 0 with contracts only; no behaviour change.
2. Merge P0-B behind the `legacy` default; enable `strict` only in a previewed admin action.
3. Merge P0-A, P0-D, P0-C in that order; each ships with a feature flag.
4. Merge P1 slices; P1-A compiles existing rules without changing their behaviour.
5. Merge P2 slices behind flags.
6. Update docs, skills, the CRM README, the toolkit manifest, `CHANGELOG.md`, `DOCUMENTATION_INDEX.md`, the release notes and the Content Graph Pro mirror in the same release window.

### 16.2 Feature flags

| Flag | Slice | Default |
|---|---|---|
| `enable_crm_timeline` | P0-A | On when the CRM toolkit is on |
| `crm_whatsapp_window_mode` | P0-B | `legacy` (existing sites), `strict` (new installs) |
| `enable_crm_campaigns` | P0-C | Off until the runner and kill switch are verified |
| `enable_crm_attribution` | P0-D | On |
| `enable_crm_workflow_v2` | P1-A | On after the compile tests pass |
| `enable_crm_tags` | P1-B | On |
| `enable_crm_reputation` | P1-C | On (warn-only until 30 days of data) |
| `enable_crm_dnd_v2` | P1-D | On |
| `enable_crm_speed_to_lead` | P1-E | On |
| `enable_crm_snapshot` | P2-A | Off until the dry-run tests pass |
| `enable_crm_associations` | P2-B | On |
| `enable_crm_ai_controls` | P2-C | Off |

### 16.3 Rollback

- Flip the slice flag off; existing data remains inert.
- `crm_whatsapp_window_mode` back to `legacy`.
- Disable the campaign runner and cancel running campaigns; no recipient rows are deleted.
- Laravel: `down()` drops only the tables added by this programme; no existing table is altered destructively.
- WordPress: options and CPTs remain; no deletion on rollback.

---

## 17. Open decisions

1. **Manifest entities vs dedicated controllers** for segments and campaigns — resolved by Phase 0 Spike A.
2. **One `crm` endpoint key vs per-page keys** — resolved by Phase 0 Spike B; default is one key with sub-routes.
3. **Timeline read-time aggregation vs write-time mirroring** — default is read-time; revisit if p95 exceeds 300 ms.
4. **Laravel WhatsApp sender** — the policy ships now; a native sender is a separate host capability. Decide before P1-C.
5. **Content Graph Pro mirror file list** — the ecosystem-port register is the authority; do not mirror UI-only files.
6. **Per-user read state** — deferred to P2; the MVP is contact-level.
7. **Survey scope** — NPS only in P2-C, or a full question builder? Default is NPS + one open question.

---

## 18. Definition of done

- All slices merged, with the acceptance criteria in the proposal verified.
- `lib/core`, adapter, Laravel app, WordPress Pro CRM, console vitest and console smoke suites green.
- PHPCS (WPCS + PSR-12), tool-readiness, endpoint-wiring and licence-boundary gates green.
- Both console bundles rebuilt in the same PRs; the live console serves the new page on both backends.
- The Content Graph Pro mirror is byte-identical for the mirrored files.
- Docs updated: CRM README, timeline/campaign/attribution/tags/reputation folder READMEs, toolkit manifest, `docs/DOCUMENTATION_INDEX.md`, `CHANGELOG.md`, release notes, and the skills `design-crm`, `design-communications`, `mcp-ai-wpoos-laravel-runtime`, `mcp-ai-wpoos-spa-ui`.
- No silent default flips; every behaviour change has a preview and a rollback.
- No GoHighLevel code, prose or assets imported.
