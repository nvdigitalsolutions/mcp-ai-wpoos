# Proposal 194 — CRM Communications Intelligence

**Date:** 2026-12-10
**Status:** 📝 Proposed — research complete, no code started.
**Targets:** `lib/core` (shared contracts, services and tool classes), `lib/laravel-adapter` + `docker/laravel/app-skeleton` (Laravel host), `addons/pro/includes/tools/crm/` (WordPress host), `addons/pro/includes/toolkits/manifests/crm.json` (manifest), `addons/pro/assets/spa-v2/src/features/crm/` + `examples/nvoos-complete-velocity/` (console), `plugins/nvoos-content-graph-pro/src/tools/crm/` (mirror), `contracts/console-endpoints.json`, `contracts/surface-ownership.json`, `docs/`.
**Companions:** [Research notes](./194-crm-communications-intelligence-research.md) · [Implementation plan](./194-crm-communications-intelligence-implementation-plan.md) · [Proposal 129](./129-outreach-crm-sellbird-hardening-proposal.md) · [Proposal 191](./191-business-profile-and-outreach-admissibility-proposal.md) · [CRM toolkit README](../../../addons/pro/includes/tools/crm/README.md) · [Chat channels README](../../../addons/pro/includes/tools/chat-channels/README.md) · skills `mcp-ai-wpoos-toolkit-creation`, `mcp-ai-wpoos-toolkit-audit`, `mcp-ai-wpoos-laravel-runtime`, `mcp-ai-wpoos-spa-ui`, `mcp-ai-wpoos-spa-rest-contract`, `mcp-ai-wpoos-ecosystem-port`, `wp-security-audit`, `wp-rest-api`.

> **Licence boundary (read first).** GoHighLevel's documentation is **CC0-1.0** and its SDKs are **MIT**; the GoHighLevel product source is not published. The NV oOS Pro addon is proprietary, `lib/core` is MIT and `lib/laravel-adapter` is proprietary. No GoHighLevel code, prose, SQL, configuration or assets are copied. This proposal studies patterns and specifies an independent implementation.

---

## 0. Executive summary

NV oOS already has the hard half of an outreach system: a consent ledger, a pre-send gate, deliverability checks, warmup, RFC 8058 unsubscribe, suppression, sequences, inbound listeners, routing, analytics and audit (Proposals 129 and 191). What it lacks is the **connective layer** that makes those pieces feel like one product:

1. **One per-contact timeline** that merges activities, messages, channel threads, sequence events and deal history.
2. **A WhatsApp policy gate** that knows the 24-hour customer-service window and requires a template outside it.
3. **Saved segments and one-off campaigns** with an audience snapshot, schedule and per-channel results.
4. **First-touch and last-touch attribution** stored on the contact, not inferred at report time.
5. **Conditional automation** with waits, if/else branches, goals, exit-on-reply and re-entry.
6. **First-class tags, DND, sending identities, lost reasons, followers and a speed-to-lead SLA.**
7. **A workspace snapshot** and **typed associations** so the system can be cloned and modelled.

The proposal is deliberately **multi-runtime**. Every slice is designed once in `lib/core` and then hosted twice:

- **WordPress** via the Pro addon (CPT/CCT/options, existing integrations).
- **Laravel** via `lib/laravel-adapter` + migrations + the generic toolkit engine.
- **Console** via one contract, rendered by `spa-v2` in both the Complete Console and the standalone app.

### 0.1 Slices and runtime coverage

| Slice | What ships | `lib/core` | WordPress Pro | Laravel | Console | Wave |
|---|---|---|---|---|---|---|
| **P0-A** | Unified contact timeline + inbox parity | Aggregator, DTO, `get_contact_timeline` | Sources over activities/messages/channel CCT/sequences/deals; read state | Eloquent source + readiness entry | Timeline component | 1 (WP), 2 (Laravel/console) |
| **P0-B** | WhatsApp 24-hour window + template gate | `ChannelWindowPolicy` + reason codes | Gate integration, last-inbound lookup | Same policy in the tool path | Gate result display | 1 |
| **P0-C** | Segments + campaigns | Rule evaluator, campaign state machine, DTOs | `manage_crm_segment`, `manage_crm_campaign`, `get_crm_campaign_performance`; CPT + send loop | Table + repository + toolkit entity routes | Campaigns/segments pages | 1 (WP), 2 (Laravel/console) |
| **P0-D** | First/last-touch attribution | `AttributionTouch` + normalizer + merger | Web-form listener + link tracker write meta | Ingestion endpoint + table | Attribution panel | 1 (WP), 2 (Laravel/console) |
| **P1-A** | Workflow v2: wait / if-else / goal / exit / re-entry | Extend the existing `WorkflowExecutor` + rule compiler | Command Center compiles rules to graphs | Same executor + triggers | Existing builder gains CRM presets | 2 |
| **P1-B** | Tag registry + bulk ops + tag triggers | `TagRegistryInterface` | Taxonomy/meta adapter + bulk tool + trigger | `nvoos_crm_tags` + pivot | Tag manager | 2 |
| **P1-C** | Sending identities + reputation | `ReputationPolicy` | Identity store + deliverability adapter + enforced cap | Table + policy | Reputation dashboard | 2 |
| **P1-D** | DND v2: global, per-channel, inbound, reason codes | `DndState` value object | Consent/suppression adapter | Table | DND panel | 2 |
| **P1-E** | Lost reasons, followers, speed-to-lead SLA | DTOs + policy | Deal meta, watcher meta, SLA timer, missed-call preset | Same via ContentStore | Badges + SLA column | 2 |
| **P2-A** | Workspace snapshot | Bundle schema + validator | Blueprint installer + assistant portability | Artisan export/import | Export/import UI | 3 |
| **P2-B** | Typed associations | `AssociationRegistryInterface` | Meta-backed edges | `nvoos_associations` | Graph/list view | 3 |
| **P2-C** | Conversation AI controls + surveys | Persona/confidence contracts | Chat-channel takeover integration | Same | AI controls + survey results | 3 |

Estimates are engineering effort, not calendar; see the implementation plan. **No default is flipped silently.** Existing sites keep the `legacy` gate profile; new installs get `strict`. Existing tool slugs, option keys and meta keys are preserved and extended in place.

---

## 1. Verified findings

### 1.1 What GoHighLevel publishes

The `github.com/GoHighLevel` organisation publishes **documentation and SDKs, not product source**:

- `highlevel-api-docs` — CC0-1.0, OpenAPI v2 specs for 42 app groups.
- `highlevel-api-sdk` and `highlevel-api-python` — MIT SDKs.
- `ghl-marketplace-app-template`, `oauth-demo`, `marketplace-cli` — integration scaffolding.

The reusable lessons are the resource model (contacts, conversations, opportunities, workflows, campaigns, custom objects, associations, snapshots) and API discipline (version header, scoped bearer tokens, cursor pagination, dedupe-aware upsert, partial-success bulk operations, webhook-first ingestion). Their workflow API is **read-only plus contact membership**; authoring is UI-only. We should not copy that limitation.

### 1.2 What NV oOS already has (do not re-propose)

| Capability | Where it lives | State |
|---|---|---|
| Pre-send gate (content, recipient, DNC, evidence) | `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php` | Shipped (Proposal 129) |
| Consent ledger (per channel) + revocation | `class-wp-mcp-ai-crm-consent.php` | Shipped |
| Suppression / DNC / opt-out detection | `class-wp-mcp-ai-crm-suppression.php`, `-opt-out-detector.php`, `-unsubscribe.php` | Shipped |
| Deliverability (SPF/DKIM/DMARC) + warmup | `class-wp-mcp-ai-crm-deliverability.php` | Shipped; cap computed, **not enforced** on the CRM send path (Proposal 191) |
| Send windows | `class-wp-mcp-ai-crm-send-window.php` | Shipped; opt-in |
| Sequences (linear steps, presets) | `crm/sequences/` | Shipped |
| Inbound listeners (Gmail Pub/Sub + poller, IMAP, SMS, WhatsApp, web form) | `crm/inbound/` | Shipped |
| Outbound (email, SMS, WhatsApp, DM, auto-reply, draft) | `crm/outbound/` | Shipped |
| Workflow Command Center (rules, simulate, inbox) | `crm/command-center/` | Shipped; single-condition |
| Analytics (pipeline view, digest, funnel, forecast, top customers) | `crm/analytics/` | Shipped |
| Identity/dedupe, stage history, tracked links | `class-wp-mcp-ai-crm-identity.php`, `-stage-history.php`, `-link-tracker.php` | Shipped |
| ICP fit/intent scoring | `crm/icp/` | Shipped |
| Business profile + import gate | `crm/profile/` | Shipped (Proposal 191) |
| Chat-channels inbox (conversations, messages, reply, takeover, tags, status) | `crm/../chat-channels/` + REST controller | Shipped, separate from CRM |
| Shared core CRM tools | `lib/core/src/Tool/Crm/` (16 files: 14 tools + abstract base + relevance ranker) | Shipped subset |
| Shared workflow executor | `lib/core/Application/Workflow/` (`tool`, `condition`, `agent`, `delay`) | Shipped |
| Generic Laravel toolkit engine | `docker/laravel/app-skeleton/routes/api.php` → `/pro/toolkits/{slug}` | Shipped |
| Console CRM route | `ConsoleShell.tsx` → `RecordsPage group="crm"` | Generic record browser |
| Content Graph Pro mirror | `plugins/nvoos-content-graph-pro/src/tools/crm/` | Mirrors a subset |

### 1.3 Verified gaps

| # | Gap | Evidence |
|---|---|---|
| G1 | No merged per-contact timeline | `get_contact_interactions` queries only `mcp_ai_crm_activity`; `mcp_crm_message` has a paged `get_messages_for_contact()` but no channel/direction/date-range filter or cursor; channel messages are separate |
| G2 | No CRM inbox page | Chat Channels REST exists; the console `/crm` is `RecordsPage` |
| G3 | No WhatsApp window check | `send_lead_whatsapp` calls the gate, but no last-inbound/window policy |
| G4 | No saved segments | `query_signal_cohort` is a one-shot cohort count, not a reusable object |
| G5 | No CRM campaign object | Broadcast tools exist in chat channels; the CRM has sequences only |
| G6 | No first/last-touch attribution | `source` is free text; `CRM_Lineage` strips `utm_*`/`gclid`/`fbclid` for canonicalisation |
| G7 | No waits/branches/goals | Command Center rules are single-condition; sequences are linear |
| G8 | No CRM tag registry | Tag endpoints exist only in chat channels |
| G9 | No identity-level reputation | Deliverability checks domain auth; no bounce/complaint per identity |
| G10 | DND is boolean, outbound-only | `check_dnc()` returns bool; no inbound DND or reason codes |
| G11 | No lost reason or followers | Grep confirms no `lost_reason`; ownership exists, watchers do not |
| G12 | No speed-to-lead SLA | Routing + follow-up tools exist; no timer/escalation |
| G13 | No workspace snapshot | Blueprint/portability exist; no single bundle |
| G14 | No typed associations | CCT/CPT/Content Graph exist; no relation registry |

---

## 2. Industry standards synthesis

### 2.1 Deliverability and unsubscribe

- Google: SPF **or** DKIM for all senders; SPF + DKIM + DMARC (`p=none` acceptable) for 5,000+/day; From alignment; one-click unsubscribe + visible link; spam below **0.3%**, target below **0.1%**; PTR; TLS; slow warmup.
- Yahoo: SPF + DKIM + DMARC for bulk; `List-Unsubscribe` one-click recommended; honour unsubscribes within **2 days**; spam below **0.3%**; separate marketing and transactional streams.
- RFC 8058: one HTTPS URI, `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, DKIM covers both headers, no cookies/auth, no redirect, opaque token.

**Implication:** keep the gate; add identity-level reputation and enforce the warmup cap. Do not loosen authentication to chase volume.

### 2.2 Consent and messaging windows

- CAN-SPAM: truthful headers/subject, physical address, clear opt-out, honour within **10 business days**.
- TCPA: marketing SMS needs prior express written consent; revocation in **any reasonable manner** and honoured within **10 days** (effective 11 April 2025). The one-to-one consent rule was vacated; the revocation rule stands.
- GDPR: legitimate-interest assessment for B2B; sole traders are consumers; Germany is effectively opt-in.
- WhatsApp: opt-in required; **24-hour customer-service window** for free-form service messages; **pre-approved templates** outside it; delivery status via webhooks; quality scored over seven days.

**Implication:** consent is per channel and per direction; the gate must know the channel window, not just the opt-out flag.

### 2.3 Cadence and speed-to-lead

- 2–3 channels, multi-day waits, channel-native copy, exit on reply/booking. Practitioner benchmarks report 1.5–3× reply and 2–4× meeting uplift versus email-only; treat the multipliers as directional.
- The 5-minute rule remains the strongest lead-response heuristic; formal SLAs correlate with materially faster first contact.

**Implication:** sequences stay, but the automation layer needs goals and exit conditions; a first-response SLA belongs in the CRM.

### 2.4 Unified inbox and attribution

- One chronological timeline per contact; assignment, read state, notes, human takeover, SLA.
- Store first-touch and last-touch separately (`utm_*`, `gclid`, `fbclid`, `msclkid`, `dclid`, `fbc`, `fbp`, referrer, landing URL).
- Attribution is only useful if it survives to the opportunity and the report.

### 2.5 Data model

- Custom objects plus **typed associations**; schema-light records and edges instead of a table per object.
- Campaigns are audience **snapshots**; a segment is a saved rule set; a workflow is event-driven automation. Keep the three concepts separate.

---

## 3. Gap analysis

See §1.3. The mapping from gap to slice:

| Gap | Slice | Why now |
|---|---|---|
| G1, G2 | P0-A | The data exists; the missing view is the highest perceived gap |
| G3 | P0-B | A compliance bug, not a feature request |
| G4, G5 | P0-C | The commercial gap: no way to run a one-off audience send |
| G6 | P0-D | Without it, "pipeline by source" is guesswork |
| G7 | P1-A | Turns rules and sequences into one automation model |
| G8 | P1-B | Tags drive segments and triggers |
| G9 | P1-C | Protects the sending domain as volume grows |
| G10 | P1-D | Inbound DND and fail-closed unknown are compliance requirements |
| G11, G12 | P1-E | Win/loss learning and speed-to-lead revenue |
| G13 | P2-A | Tenant/agency cloning |
| G14 | P2-B | Extensibility without schema churn |
| — | P2-C | Human-in-the-loop AI and closed-loop measurement |

---

## 4. Proposed solution

### 4.1 Architecture decision: one engine, two hosts, one console

```mermaid
flowchart TB
    subgraph Surfaces
        WP[WordPress admin + Pro tools]
        LR[Laravel REST + Filament]
        CO[Console spa-v2]
    end
    subgraph Adapters
        WPA[WordPress adapters: CPT/CCT/options, Gmail/IMAP, Twilio/WhatsApp]
        LRA[Laravel adapters: Eloquent, nvoos_* tables, queues]
    end
    subgraph Core[lib/core MIT]
        C1[TimelineSource + aggregator]
        C2[ChannelWindowPolicy]
        C3[SegmentEvaluator + CampaignStateMachine]
        C4[AttributionNormalizer]
        C5[WorkflowExecutor extensions]
        C6[TagRegistry + DndState + ReputationPolicy]
    end
    WP --> WPA --> Core
    LR --> LRA --> Core
    CO --> WP
    CO --> LR
```

**Rules:**

1. **`lib/core` never calls WordPress or Laravel.** No `get_post_meta`, `$wpdb`, `get_option`, Eloquent, or provider SDKs. It depends on interfaces only.
2. **Extend, do not fork.** The timeline aggregates existing stores; campaigns reuse the existing outbound dispatcher and sequence send loop; workflow v2 extends the existing `lib/core/Application/Workflow` executor; tags/attribution/DND extend the consent and identity modules; the snapshot reuses the blueprint installer and assistant portability.
3. **The console is a contract client.** A page must render on both backends or declare the endpoint unavailable with a reason. No WordPress-only endpoint in a shared page.
4. **The Pro addon is the WordPress product layer.** It owns WordPress registration, admin UI, the toolkit manifest, blueprints and host-specific integrations. It does not own shared business rules.
5. **Laravel parity is a contract, not a copy.** The same DTOs and services are bound to Eloquent repositories; the generic toolkit engine serves CRUD where the manifest declares entities.

### 4.2 P0-A — Unified contact timeline and inbox parity

**Goal:** one chronological, filterable, contact-scoped timeline that both hosts and the console can render.

**Core:**

- `TimelineEntry` DTO: `id` (source-scoped), `contact_id`, `occurred_at` (UTC ISO 8601), `type` (`email|sms|whatsapp|dm|call|meeting|note|task|sequence|campaign|stage|consent|deal`), `direction` (`inbound|outbound|internal`), `channel`, `summary`, `body_excerpt`, `actor` (`contact|user|system|agent`), `source` (`activity|message|channel|sequence|stage|consent|campaign`), `source_id`, `thread_id`, `read`, `url`, `meta`.
- `TimelineSourceInterface::query( contact_id, cursor, limit, filters ): TimelinePage`.
- `ContactTimeline` aggregator: query each source with a per-source cap, merge by `occurred_at`, dedupe by `(source, source_id)`, sort newest-first, return a cursor. Stable tie-break: `occurred_at DESC, source ASC, source_id DESC`.
- `get_contact_timeline` tool: arguments `contact_id`, `types[]`, `channels[]`, `direction`, `date_from`, `date_to`, `cursor`, `limit` (default 50, max 100). Returns entries, next cursor, per-source counts and a `truncated` flag.
- Read state: `_crm_timeline_last_read_at` on the contact plus a derived unread count. Per-user read state is a later upgrade; the MVP is contact-level.

**WordPress sources:**

| Source | Store | Notes |
|---|---|---|
| Activities | `mcp_ai_crm_activity` | Existing tool |
| Messages | `mcp_crm_message` | Extend `get_messages_for_contact()` with channel/direction/date-range filters and a cursor; do not duplicate the CPT |
| Channel messages | `jet_cct_channel_messages` / `WP_MCP_AI_Channel_Messages_CPT` | Join on the channel contact or normalised email/phone |
| Sequence events | Sequence meta / outbox | Sends, replies, pauses |
| Stage history | `stage_history` meta | `from`, `to`, `at`, `source` |
| Consent events | `WP_MCP_AI_CRM_Consent` audit | Consent and revocation |
| Campaign sends (after P0-C) | Campaign result log | Per-channel outcome |

**Laravel sources:** `EloquentTimelineSource` over `nvoos_toolkit_records` (`mcp_ai_crm_activity`, `mcp_ai_deal`, `mcp_ai_lead`, `mcp_ai_company`), the messages/activities tables added by this proposal, and `nvoos_workflow_runs` where a workflow touched the contact.

**Console:** a `ContactTimeline` component in `spa-v2/src/features/crm/` with type/channel filters, a date range, a source badge, a read/unread toggle and a "reply" action that routes to the existing channel composer. It is mounted from the `/crm` page (see §4.11).

**Exit criteria:** a contact with activity, email, SMS, WhatsApp, sequence and deal records returns all of them in one page in <300 ms at p95 for 100 entries on a 10k-message contact; no source requires a schema migration on WordPress.

### 4.3 P0-B — WhatsApp 24-hour window and template gate

**Goal:** the server refuses a non-compliant WhatsApp send before it leaves the site.

**Core:**

- `ChannelWindowPolicy::status( array $contact, string $channel, ?DateTimeImmutable $at = null ): ChannelWindowStatus`.
- `ChannelWindowStatus`: `state` (`open|closed|unknown`), `last_inbound_at`, `expires_at`, `reason_code`.
- Policy constants: `WINDOW_HOURS = 24`, `REASON_WHATSAPP_WINDOW_CLOSED`, `REASON_WHATSAPP_TEMPLATE_REQUIRED`, `REASON_WHATSAPP_WINDOW_UNKNOWN`.
- Template detection: `is_template` (boolean) plus `template_name` or `template_id`. A free-form message outside the window is refused; a template is allowed.

**Integration:**

- `WP_MCP_AI_CRM_Pre_Send_Gate` gains a `channel_window` check after consent and before content. The check reads the last inbound timestamp from the message log (P0-A source) by normalised phone/contact id.
- `send_lead_whatsapp` passes `is_template` and the template id; the tool's schema is extended, not replaced.
- `preview_pre_send_gate` returns the window status and the expiry so an operator can see why a send is held.
- Strict/legacy settings profile: `strict` blocks `unknown`; `legacy` allows it with a warning, preserving existing behaviour.
- Laravel: the same policy runs in the shared send tool path; a Laravel WhatsApp sender is **not** required for the policy to ship. If the host has no sender, the tool returns a typed `channel_unavailable` error.

**Exit criteria:** free-form send outside the window → held with `whatsapp_window_closed`; template send → allowed; unknown + strict → held with `whatsapp_window_unknown`; existing sites on `legacy` are unchanged.

### 4.4 P0-C — Segments and campaigns

**Goal:** define an audience once, snapshot it, send a one-off campaign, measure it.

**Core:**

- `SegmentRule` value objects: `all` / `any` groups, each condition `{field, operator, value}`.
- Supported fields (MVP): `lifecycle_stage`, `lead_status`, `pipeline_stage`, `tags`, `lead_score`, `fit_score`, `intent_score`, `engagement_score`, `consent_email`, `consent_sms`, `consent_whatsapp`, `source`, `timezone`, `last_activity_days`, `created_days`, `profile_fit_status`.
- Operators: `equals`, `not_equals`, `in`, `not_in`, `gte`, `lte`, `between`, `exists`, `not_exists`, `contains`.
- `SegmentEvaluator::count()` and `::sample()` with a hard cap and a stable hash for the snapshot.
- `CampaignStateMachine`: `draft → scheduled → running → completed`, with `paused` and `cancelled` from `scheduled|running`. Illegal transitions return a typed error.
- `AudienceSnapshot`: `segment_id`, `rule_hash`, `count`, `captured_at`, `sample_ids` (bounded). A campaign always sends to its snapshot, never to a live query.
- `Campaign` DTO: id, name, segment id, channels, template ids, schedule, throttle, status, counters.

**WordPress Pro:**

- New tools:
  - `manage_crm_segment` — actions `create|update|delete|list|get|preview`. Preview returns count + 10-row sample + rule explanation.
  - `manage_crm_campaign` — actions `create|update|schedule|pause|resume|cancel|delete|list|get`.
  - `get_crm_campaign_performance` — sent, delivered, opened (if the provider reports it), clicked, replied, bounced, unsubscribed, per channel and variant.
- Storage: CPT `mcp_ai_crm_campaign`; segment definitions in option `wp_mcp_ai_crm_segments` (autoload `no`, schema version).
- Sending: reuse the existing outbound dispatcher and the pre-send gate. The campaign runner is a scheduler job that iterates the snapshot in batches, respects the daily cap, the send window, consent, suppression and the channel window, and records a per-recipient result. It is **not** a second sequence engine.
- Admin: a Campaigns tab under the CRM settings page or the existing CRM menu; list, create, preview, schedule, results.

**Laravel:**

- Tables: `nvoos_crm_segments`, `nvoos_crm_campaigns`, `nvoos_crm_campaign_recipients`, `nvoos_crm_campaign_events`.
- Repositories implement the core contracts; the generic toolkit engine serves `segments` and `campaigns` as entities **if Phase 0 confirms the manifest entity mapping**. If not, dedicated `/api/v1/crm/segments` and `/api/v1/crm/campaigns` controllers.
- Queue job `RunCrmCampaignJob` with batch size, retry/backoff, and a `withoutOverlapping` lock.
- Console: `CrmCampaignsPage` and `CrmSegmentsPage` (or tabs on the CRM page).

**Why campaigns are not sequences:** a sequence is a per-lead cadence with waits and exit rules; a campaign is a one-off audience send. Conflating them is how tools end up with a "newsletter sequence" that pauses on reply.

**Exit criteria:** preview count matches the actual snapshot within 1%; a campaign send filters consent/suppression/window; pause/cancel is honoured within one batch; per-channel results reconcile with the provider counters.

### 4.5 P0-D — First-touch and last-touch attribution

**Goal:** every contact carries why they arrived, first and most recently.

**Core:**

- `AttributionTouch` DTO: `touch` (`first|last`), `captured_at`, `landing_url`, `referrer`, `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`, `gclid`, `fbclid`, `msclkid`, `dclid`, `fbc`, `fbp`, `campaign_id`, `source`, `medium`.
- `AttributionNormalizer`: lowercase keys, trim, length caps, http(s)-only URLs, strip credentials/fragments, never store raw IP or user agent unless explicitly consented.
- `AttributionMerger`: first touch is immutable after the first write; last touch is replaced when a newer touch arrives; both are stored as JSON meta `_crm_attribution_first` and `_crm_attribution_last`.
- `get_crm_attribution_report` tool: pipeline value and deal count by first source, last source, campaign and channel, with a date range.

**WordPress:** the web-form listener and the tracked-link resolver capture the query parameters and the referrer at first contact; the lead/contact create path writes the first touch; any later tracked visit writes the last touch. The existing `CRM_Lineage` URL canonicaliser continues to strip tracking parameters for *dedupe*, but the attribution DTO stores them separately.

**Laravel:** `POST /api/v1/crm/attribution` (authenticated, rate-limited) accepts a touch; the repository writes first/last on the contact record. The report reads the same DTO shape.

**Console:** an Attribution panel with first/last source, campaign, channel, pipeline value and conversion.

**Exit criteria:** a tracked visit with `utm_source=linkedin&utm_campaign=q1` writes both touches; a later `gclid` visit replaces only the last touch; the report attributes pipeline value to both.

### 4.6 P1-A — Workflow v2: waits, branches, goals, exits, re-entry

**Goal:** one automation model for CRM rules and workflows, not two.

The existing `lib/core/Application/Workflow` executor already supports `tool`, `condition`, `agent` and `delay` nodes and runs on both hosts. Extend it rather than building a second engine:

| Addition | Semantics |
|---|---|
| `wait_until` | Absolute time, contact timezone, business hours, or a duration; resumes via Action Scheduler (WordPress) or the Laravel queue |
| `if_else` | `all`/`any` conditions over score, stage, tags, consent, engagement, message intent, attribution source |
| `goal` | Reply received, meeting booked, stage moved, link clicked; a goal cancels the remaining path |
| `exit_on` | Reply, booking, unsubscribe, stage change, manual |
| `re_entry` | `once`, `after_days`, `always`; enforced per contact + workflow |

**CRM Command Center:** keep the existing rule slugs and UI. On save, compile the rule to a graph (`trigger` → optional `wait` → `if_else` → actions) and store both the rule and the compiled graph. The simulator runs the graph, not a parallel interpreter. Existing rules compile to a single-condition graph, so behaviour is preserved.

**Why this matters for Laravel:** the Laravel runtime already hosts the workflow executor and the triggers/schedules surfaces. Extending the core executor means CRM automation gets Laravel parity without a second implementation.

### 4.7 P1-B — Tag registry and bulk operations

- `TagRegistryInterface`: `list`, `create`, `rename`, `merge`, `add_to_contacts`, `remove_from_contacts`, `counts`.
- Canonical tag: `slug` + `label` + `color` (optional) + `description` (optional).
- Bulk operations return per-contact results and an `errorCount`, following the GHL pattern.
- WordPress: taxonomy or an indexed meta table for fast filtering; the existing chat-channel tag endpoints remain and delegate to the registry where possible.
- Laravel: `nvoos_crm_tags` + `nvoos_crm_tag_links` (or a JSON column if the query profile allows).
- Triggers: `tag_added` and `tag_removed` become workflow triggers.
- Tool: `manage_crm_tag` with `list|create|rename|merge|add|remove|bulk_add|bulk_remove|counts`.

### 4.8 P1-C — Sending identities and reputation

- `SendingIdentity` DTO: id, label, from name, from email, reply-to, domain, provider, daily cap, warmup state, enabled.
- `ReputationPolicy`: thresholds `complaint_warn = 0.001`, `complaint_block = 0.003`, `bounce_warn = 0.015`, `bounce_block = 0.02`; windows 7 and 30 days; actions `warn|throttle|pause`.
- WordPress: an identity option store plus the existing deliverability/warmup adapter; enforce `daily_cap_for_mailbox()` on every CRM send path (closing the Proposal 191 gap) and auto-pause an identity that breaches a block threshold.
- Laravel: `nvoos_crm_sending_identities`, `nvoos_crm_sending_counters`, `nvoos_crm_sending_events`; a policy service shared with WordPress.
- Tools: `manage_sending_identity` (Pro initially), `get_sending_reputation` (shared read).
- Console: a reputation dashboard with per-identity complaint/bounce rates, cap usage and pause state.

### 4.9 P1-D — DND v2

`DndState`: `status` (`clear|blocked|unknown`), `scope` (`global|channel`), `direction` (`outbound|inbound|both`), `channel`, `reason_code`, `set_by`, `set_at`, `expires_at`, `note`.

- Global DND blocks all outbound; per-channel DND blocks one channel.
- Inbound DND stops bots/auto-replies but allows a human to reply (the chat-channel `takeover` model).
- No record is `clear`; `unknown` is reserved for a stored record that cannot be read (a suppression list is a block list).
- `unknown` (an unreadable stored state) fails closed in `strict`, warns in `legacy`.
- Extend `WP_MCP_AI_CRM_Consent` and `WP_MCP_AI_CRM_Suppression`; do not add a parallel store.
- Tools: `manage_crm_dnd` with `get|set|clear|list`.
- Laravel: a table + repository bound to the same contract.

### 4.10 P1-E — Lost reasons, followers and speed-to-lead

- **Lost reason:** `_lost_reason` and `_lost_reason_note` on deals; code pack `price|timing|no_budget|competitor|no_response|not_a_fit|other`. Extend `move_deal_stage` and the pipeline digest; add a win/loss report.
- **Followers/watchers:** `_crm_followers` user IDs on contacts and deals; notify on activity and stage change; do not confuse with `assignedTo`.
- **Speed-to-lead:** on inbound lead creation, stamp `_first_response_due_at` (default 5 minutes, configurable), `_first_response_at`, `_speed_to_lead_status` (`pending|met|breached`). Escalate via the workflow engine; add a "missed-call text-back" preset for Twilio with consent and quiet-hour checks.
- **Tools:** `get_speed_to_lead_status` (read), `manage_crm_follower` (write), and an extended `move_deal_stage` (`lost_reason`).

### 4.11 P2-A — Workspace snapshot

- `WorkspaceSnapshot` bundle (schema version 1): metadata, toolkit settings (secrets redacted), business profile, ICP profiles and weights, sequences, workflow rules and compiled graphs, email/SMS templates, schedules, presets, segment definitions, tag registry, campaign definitions **without audience data**, and feature toggles.
- **Excluded by default:** credentials, API keys, PII, message bodies, suppression lists, audit logs, campaign recipients, consent records.
- WordPress: export via the blueprint installer + assistant portability; import with dry-run, conflict policy (`skip|overwrite|merge`) and a preview.
- Laravel: `php artisan nvoos:workspace export|import` plus a controller; the same schema and validator from `lib/core`.
- Console: export/import UI with a diff preview.

### 4.12 P2-B — Typed associations

- `AssociationType`: `from_type`, `to_type`, `relation` (`primary_contact`, `decision_maker`, `employee`, `owner`, `related_deal`, `custom`), `cardinality` (`one_to_one|one_to_many|many_to_many`), labels.
- `AssociationRegistryInterface`: `create`, `delete`, `list_for`, `exists`.
- WordPress: a dedicated meta-backed edge store or a custom table if volume requires it; Laravel: `nvoos_associations`.
- Tool: `manage_crm_association` with `create|delete|list`.
- Console: a related-records panel; a graph view is a later enhancement.

### 4.13 P2-C — Conversation AI controls and surveys

- Bot persona per channel, confidence threshold, auto-pause on human takeover (extend the chat-channel takeover), suggested replies (reuse `draft_lead_reply`).
- Survey/NPS object: question set, responses, score, contact and deal link; a `get_crm_survey_results` read tool and a console panel.
- This slice is deliberately last; it depends on the timeline and the automation layer.

### 4.14 Console delivery

The console gets **one new CRM experience**, not a collection of disconnected pages:

- Route `/crm` remains the entry point. Replace the bare `RecordsPage` with a `CrmPage` shell that has tabs: **Overview**, **Timeline/Inbox**, **Campaigns**, **Segments**, **Attribution**, **Reputation**, **Settings**. The existing records browser becomes the Overview tab's "Records" section, so no capability is lost.
- New `spa-v2/src/features/crm/` folder with `api/`, `components/`, `pages/`, `__tests__/`.
- One endpoint key `crm` with sub-routes. This minimises the five-point wiring:
  1. `addons/pro/assets/spa-v2/src/api/config.ts` — `ProSpaEndpoints`.
  2. `addons/pro/includes/class-wp-mcp-ai-pro-spa-config.php` — PHP emitter.
  3. `examples/nvoos-complete-velocity/src/runtime-config.ts`.
  4. `examples/nvoos-pro-spa-vite/src/runtime-config.ts`.
  5. `contracts/console-endpoints.json` + `EndpointCapabilities::ROUTES` + `WP_MCP_AI_Endpoint_Capabilities`.
- Add a `surface-ownership.json` row for the new console surface; add the nav gate in `nav-features.tsx` (the existing `feature: 'crm'` gate stays).
- Rebuild **both** bundles in the same PR: `addons/pro/assets/spa-v2/assets/dist/` and `examples/nvoos-complete-velocity/dist/`.
- Server routes:
  - WordPress: `mcp-ai-pro/v1/crm/timeline`, `/segments`, `/campaigns`, `/attribution`, `/reputation`, `/dnd`.
  - Laravel: `/api/v1/crm/*`, mounted inside `auth:sanctum,auth0` + `ResolveApiTenant`.
- Every write route is capability-gated and audited; every read route is tenant-scoped on Laravel and capability-gated on WordPress.

---

## 5. Data model and storage

| Entity | WordPress | Laravel | Shared contract |
|---|---|---|---|
| Timeline entry | Derived (no table) | Derived (no table) | `TimelineEntry` |
| Segment | Option `wp_mcp_ai_crm_segments` (schema 1, autoload `no`) | `nvoos_crm_segments` | `SegmentRule` |
| Campaign | CPT `mcp_ai_crm_campaign` + meta | `nvoos_crm_campaigns` + recipients/events | `Campaign` |
| Attribution | Meta `_crm_attribution_first` / `_last` (JSON) | JSON columns on the contact record | `AttributionTouch` |
| Tag | Taxonomy or indexed meta; `crm_tag` | `nvoos_crm_tags` + `nvoos_crm_tag_links` | `TagRegistryInterface` |
| Sending identity | Option `wp_mcp_ai_crm_sending_identities` | `nvoos_crm_sending_identities` + counters/events | `SendingIdentity` |
| DND | Extend consent/suppression meta | `nvoos_crm_dnd` | `DndState` |
| Lost reason | Deal meta `_lost_reason` | ContentStore meta | `LostReason` code pack |
| Follower | Meta `_crm_followers` | `nvoos_crm_followers` | `FollowerInterface` |
| Association | Meta edges / custom table | `nvoos_associations` | `AssociationRegistryInterface` |
| Snapshot | JSON file / option | JSON file / `nvoos_workspace_snapshots` | `WorkspaceSnapshot` |

**Migration rules:**

- Every Laravel migration guards with `Schema::hasColumn` / `Schema::hasTable` and backfills existing rows.
- WordPress options are versioned (`wp_mcp_ai_crm_segments_version`, etc.) and migrated lazily on read.
- No option is autoloaded if it can grow (`autoload => no`).
- The core DTOs are the wire shape; host stores may differ, but the projection must be identical (parity tests).

---

## 6. Tool surface

### 6.1 New shared tools (`lib/core`, servable on both hosts)

| Slug | Type | Purpose |
|---|---|---|
| `get_contact_timeline` | read | Merged timeline (P0-A) |
| `manage_crm_segment` | write | CRUD + preview for saved segments (P0-C) |
| `manage_crm_campaign` | write | CRUD + schedule/pause/cancel (P0-C) |
| `get_crm_campaign_performance` | read | Per-channel campaign results (P0-C) |
| `get_crm_attribution_report` | read | Pipeline by first/last source (P0-D) |
| `manage_crm_tag` | write | Tag registry + bulk add/remove/merge (P1-B) |
| `get_sending_reputation` | read | Identity/domain reputation (P1-C) |
| `manage_crm_dnd` | write | Global/per-channel/inbound DND (P1-D) |
| `get_speed_to_lead_status` | read | SLA status per lead (P1-E) |
| `manage_crm_follower` | write | Followers/watchers (P1-E) |
| `manage_crm_association` | write | Typed relations (P2-B) |

### 6.2 New Pro-only tools

| Slug | Why Pro-only |
|---|---|
| `manage_sending_identity` | Host-specific provider/domain configuration |
| `export_workspace_snapshot` / `import_workspace_snapshot` | Host-specific bundle I/O |

### 6.3 Extended existing tools

| Tool | Change |
|---|---|
| `preview_pre_send_gate` | Returns channel-window status, reputation state and DND state |
| `send_lead_whatsapp` | Accepts `is_template` + template id; refuses non-compliant free-form sends |
| `move_deal_stage` | Accepts `lost_reason` + note when moving to `closed_lost` |
| `get_workflow_inbox` | Adds a speed-to-lead section and unread timeline items |
| `create_outreach_sequence` | Accepts `goal` and `exit_on` fields (compiled to the workflow graph) |
| `get_contact_interactions` | Deprecated in favour of `get_contact_timeline`; kept for compatibility |

### 6.4 Readiness and registration

- Every shared tool gets an entry in `lib/core/resources/tool-readiness.php` with `class`, `readiness`, `parity`, `probe`, `reason`, `evidence` and `annotations`.
- Every Pro tool is registered in `addons/pro/mcp-ai-wpoos-pro.php` and added to the `sales_crm` preset, `ToolCapabilityFlagCatalogue`, the CRM README and the toolkit manifest where relevant.
- WordPress-only tools are recorded as `deferred` in the readiness manifest with a named prerequisite, not silently omitted.

---

## 7. Security and compliance

- **Authorization:** WordPress capability checks on every write; Laravel `can:` gates + `ResolveApiTenant`; no `__return_true` on a write route.
- **CSRF:** WordPress nonces; Laravel `X-CSRF-TOKEN` (the console already sends it).
- **Consent:** the gate composes consent, DND, suppression, send window, reputation and channel window. The order is fixed and reason codes are stable.
- **Tenant isolation:** every Laravel query is estate-scoped; a missing estate is a 403, not a fallback to `default`.
- **PII:** timeline bodies are excerpted, not copied wholesale; snapshots exclude PII, credentials and suppression lists by default.
- **Tracking:** keep rejecting open-tracking pixels by default; the CNIL/Garante 2026 position treats them as consent-requiring.
- **Audit:** every campaign send, DND change, attribution write, tag bulk operation and snapshot import writes an audit row with actor, source and run id.
- **Rate limits:** campaign sends are batched and throttled; the Laravel attribution endpoint and console writes are rate-limited per user/IP.

---

## 8. Risks and non-goals

### 8.1 Risks and mitigations

| Risk | Mitigation |
|---|---|
| Timeline read amplification | Per-source caps, indexes on `(contact_id, occurred_at)`, cursor pagination, short-lived cache |
| Campaign runner duplicates sequence logic | Extract a shared `CampaignSender` over the existing outbound dispatcher; one gate path only |
| Laravel CRM drift | Shared DTOs + contract tests on both hosts; the core `CrmTool` type constants are the single vocabulary |
| Console bundle drift | Endpoint contract test, five-point wiring checklist, rebuild both bundles in the same PR |
| Content Graph Pro mirror drift | Byte-identity verifier in the ecosystem-port loop; mirror only files the register names |
| Silent default flips | `legacy` / `strict` settings profiles, preview + explicit adoption |
| WhatsApp window false negatives | `unknown` is explicit; strict blocks, legacy warns; the last-inbound lookup is contact-id first, phone-normalised second |
| Attribution PII leakage | Never store IP/user agent by default; length caps and URL validation |

### 8.2 Non-goals

- A GoHighLevel clone: no funnels, courses, ad manager, affiliate manager, phone system or voice AI in this programme.
- Scraping or purchased lists.
- A second workflow engine.
- Per-user timeline read state in the MVP (contact-level only).
- A native Laravel WhatsApp sender (the policy ships; the sender is a separate host capability).
- Rewriting the existing send paths; every slice is additive.

---

## 9. Acceptance criteria

1. `get_contact_timeline` returns activities, messages, channel messages, sequence events and stage history for one contact, with stable ordering and a next cursor.
2. A free-form WhatsApp send outside the 24-hour window is held with `whatsapp_window_closed`; a template is allowed; `unknown` is held in `strict`.
3. A segment preview count matches the campaign snapshot count within 1%; a campaign send respects consent, suppression, send window and channel window.
4. A tracked visit writes first and last attribution; a later touch replaces only the last; the report attributes pipeline value to both.
5. A workflow with a 2-day wait, an if/else branch and an exit-on-reply runs identically on WordPress and Laravel.
6. Tag bulk operations return per-contact results and an error count.
7. A reputation breach pauses or throttles the identity automatically; the daily cap is enforced on the CRM send path.
8. Global, per-channel and inbound DND are enforced; `unknown` fails closed in `strict`.
9. A closed-lost deal records a reason; followers receive a notification; the speed-to-lead SLA status is queryable.
10. A snapshot exports without secrets/PII and imports on a clean site with a dry-run preview.
11. The console `/crm` page renders on both backends with no endpoint gaps and both bundles rebuilt.
12. `lib/core`, adapter, app, WordPress Pro CRM, console vitest and the console smoke suites pass; PHPCS, tool-readiness, endpoint-wiring and licence-boundary gates pass; the Content Graph Pro mirror is byte-identical for the mirrored files.

---

## 10. References

- Research notes: [194 — Research](./194-crm-communications-intelligence-research.md)
- Implementation plan: [194 — Implementation plan](./194-crm-communications-intelligence-implementation-plan.md)
- Proposal 129: [Outreach & CRM admissibility](./129-outreach-crm-sellbird-hardening-proposal.md)
- Proposal 191: [Business profile and outreach admissibility](./191-business-profile-and-outreach-admissibility-proposal.md)
- Google sender guidelines: `https://support.google.com/a/answer/81126`
- Yahoo sender best practices: `https://senders.yahooinc.com/best-practices/`
- RFC 8058: `https://www.rfc-editor.org/rfc/rfc8058.html`
- Meta WhatsApp service messages: `https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages`
- FTC CAN-SPAM guide: `https://www.ftc.gov/business-guidance/resources/can-spam-act-compliance-guide-business`
- FCC TCPA Consent Order: `https://docs.fcc.gov/public/attachments/DA-25-312A1.pdf`
