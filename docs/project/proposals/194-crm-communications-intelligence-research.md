# 194 — CRM Communications Intelligence: Research Notes

**Date:** 2026-12-10
**Status:** Research complete — no code started.
**Scope:** Study GoHighLevel's public API model and the 2026 standards for outreach, consent, deliverability, unified inboxes, attribution and CRM data modelling; assess them against the NV oOS CRM toolkit, chat-channels toolkit, `lib/core`, the Laravel runtime and the console.
**Companions:** [Proposal 194](./194-crm-communications-intelligence-proposal.md) · [Implementation plan](./194-crm-communications-intelligence-implementation-plan.md) · [Proposal 129](./129-outreach-crm-sellbird-hardening-proposal.md) · [Proposal 191](./191-business-profile-and-outreach-admissibility-proposal.md) · [CRM toolkit README](../../../addons/pro/includes/tools/crm/README.md) · [Chat channels README](../../../addons/pro/includes/tools/chat-channels/README.md) · [Laravel runtime skill](../../../.agents/skills/mcp-ai-wpoos-laravel-runtime/SKILL.md) · [SPA UI skill](../../../.agents/skills/mcp-ai-wpoos-spa-ui/SKILL.md).

> **Licence boundary (read first).** The GoHighLevel documentation repository is **CC0-1.0**; the official SDKs are **MIT**. The NV oOS Pro addon is proprietary and `lib/core` is MIT. No source code, prompt text, documentation prose, SQL, configuration or assets from GoHighLevel are copied into this repository. This document studies *patterns* — resource shapes, state transitions, thresholds and API discipline — and specifies an independent implementation. Citations are in §8.

---

## 1. Method

1. Inspected the public `github.com/GoHighLevel` organisation (34 repositories; 10 shown in the organisation view) and identified which repositories are product source versus public documentation and SDKs.
2. Pulled two representative OpenAPI specifications from `highlevel-api-docs`: `apps/contacts.json` and `apps/workflows.json`. Enumerated the 42 application groups under `apps/` to recover the domain model.
3. Verified the local surfaces that a native implementation would touch:
   - `addons/pro/includes/tools/crm/` — CRM toolkit (engine, tools, sequences, inbound, outbound, command center, compliance, analytics, ICP, profile, quality, support).
   - `addons/pro/includes/tools/chat-channels/` — channel provider tools and the conversations inbox REST controller.
   - `lib/core/src/Tool/Crm/` — the shared core CRM tool ports.
   - `lib/core/resources/tool-readiness.php` — the servable-tool manifest.
   - `lib/core/Application/Workflow/` — the shared workflow executor.
   - `lib/laravel-adapter/` and `docker/laravel/app-skeleton/` — the Laravel host.
   - `addons/pro/assets/spa-v2/src/features/` and `examples/nvoos-complete-velocity/` — the console.
   - `contracts/console-endpoints.json`, `contracts/surface-ownership.json`, `addons/pro/includes/toolkits/manifests/crm.json`.
4. Checked primary standards: Google's email sender guidelines, Yahoo's sender best practices, RFC 8058, Meta's WhatsApp service-message documentation, the FTC's CAN-SPAM guide, and the FCC's 2025 TCPA revocation rules. Practitioner benchmarks were used only where a standard does not exist (cadence shape, reply-rate uplift, speed-to-lead uplift) and are labelled as such.

---

## 2. What GoHighLevel actually publishes

### 2.1 Repository facts

| Repository | Licence | What it actually contains | Useful for |
|---|---|---|---|
| `highlevel-api-docs` | CC0-1.0 | OpenAPI v2 specifications for 42 app groups; Markdown/OpenAPI source | The domain model and payload shapes |
| `highlevel-api-sdk` | MIT | TypeScript SDK | Field-level contract details |
| `highlevel-api-python` | MIT | Python SDK | Same |
| `ghl-sdk-examples` | — | PHP examples | Integration ergonomics |
| `ghl-marketplace-app-template` | — | TypeScript marketplace app scaffold | OAuth + install flow |
| `oauth-demo` | — | JavaScript OAuth demo | Agency/sub-account token model |
| `marketplace-cli` | MIT | Marketplace CLI | App packaging |
| Forks (`hyperdx`, `outline`, `flutter_launcher_icons`, `schedulers_dart`) | upstream licences | Observability, docs, Flutter tooling | Not product-relevant |

**Conclusion:** the organisation does **not** publish the GoHighLevel product. There is no CRM, workflow engine, inbox or campaign source to copy. The learnable assets are the API contract, the resource model and the integration discipline.

### 2.2 The API v2 domain map

`highlevel-api-docs/apps/` exposes these groups:

`ad-manager`, `affiliate-manager`, `agent-studio`, `associations`, `blogs`, `brand-boards`, `businesses`, `calendars`, `campaigns`, `companies`, `contacts`, `conversation-ai`, `conversations`, `courses`, `custom-fields`, `custom-menus`, `email-isv`, `emails`, `forms`, `funnels`, `invoices`, `knowledge-base`, `links`, `locations`, `marketplace`, `medias`, `oauth`, `objects`, `opportunities`, `payments`, `phone-system`, `products`, `proposals`, `saas-api`, `snapshots`, `social-media-posting`, `store`, `surveys`, `users`, `voice-ai`, `workflows`, `v3`.

Distilled to the concepts that matter for outreach and CRM:

1. **Contacts** — the system of record, with tags, typed custom fields, per-channel DND, followers, notes, tasks, appointments and attribution.
2. **Conversations** — a unified inbox across SMS, email, WhatsApp, social DMs and web chat.
3. **Opportunities** — pipelines and stages with monetary value.
4. **Workflows** — trigger → wait → branch → action automation.
5. **Campaigns** — one-off bulk sends to an audience, distinct from workflows and sequences.
6. **Custom objects + associations** — schema-light data modelling beyond contact/company.
7. **Snapshots** — clone a configured sub-account into a new tenant.
8. **Capture surfaces** — forms, funnels, surveys, calendars, links.
9. **AI surfaces** — conversation AI, voice AI, agent studio, knowledge base.
10. **Commerce surfaces** — products, invoices, payments, proposals, store.

### 2.3 Contacts: the shape worth studying

Verified from `apps/contacts.json`:

- **Typed custom fields** — nine input variants: text, large text, single select, radio, numeric, monetary, checkbox, multi-select, file. Each carries `id`, optional `key`, and `field_value`; the type is inferred from the field definition, not the payload.
- **Per-channel DND** — `dnd` (global) plus `dndSettings` for `Call`, `Email`, `SMS`, `WhatsApp`, `GMB`, `FB`, each with `status` (`active`, `inactive`, `permanent`), `message` and `code`. There is also `inboundDndSettings` (stop inbound auto-replies).
- **Attribution** — `attributionSource` and `lastAttributionSource`, with `url`, `campaign`, `utmSource`, `utmMedium`, `utmContent`, `referrer`, `campaignId`, `fbclid`, `gclid`, `msclkid`, `dclid`, `fbc`, `fbp`, `fbEventId`, `userAgent`, `ip`, `medium`, `mediumId`. That is a **first-touch and last-touch** pair, not a single source string.
- **Followers** — users who receive visibility of the contact, separate from `assignedTo`.
- **Notes** — title, body, colour, `pinned`, user id, timestamp.
- **Tasks** — title, body, due date, `completed`, `assignedTo`.
- **Appointments** — calendar id, status, start/end, assigned user, address, contact id.
- **Upsert semantics** — `POST /contacts/upsert` obeys the location's "Allow Duplicate Contact" setting; when both email and phone match different existing contacts, it updates the first configured field and ignores the second to prevent duplication. `createNewIfDuplicateAllowed` is an explicit escape hatch.
- **Bulk tag operations** — `POST /contacts/bulk/tags/update/{type}` with per-contact results, an error count and old/new tag deltas.
- **Campaign and workflow membership** — `POST/DELETE /contacts/{id}/campaigns/{campaignId}` and `/contacts/{id}/workflow/{workflowId}`; adding a contact to a workflow accepts an `eventStartTime`.
- **Search** — `POST /contacts/search` replaces the deprecated list endpoint; cursor pagination uses `startAfterId` + `startAfter`.

### 2.4 Workflows: what the API exposes and what it does not

Verified from `apps/workflows.json`:

- The only workflow endpoints are `GET /workflows/` (list) and the contact-membership endpoints in the contacts spec.
- There is **no create, update, publish or delete** endpoint. Workflow authoring is UI-only.

This is a deliberate product boundary, and it is the opposite of what NV oOS should do. Our automation layer should be **API-first**: if the console can build it, the API should be able to build it.

### 2.5 API design lessons

| Pattern | GoHighLevel | Native lesson |
|---|---|---|
| Versioning | `Version: 2021-07-28` header on every call | Version the contract, not the URL alone |
| Auth | Bearer token with scopes such as `contacts.readonly` / `contacts.write` | Scope per resource family; never a single omnipotent token |
| Pagination | Cursor (`startAfterId`, `startAfter`) | Cursor pagination for large contact sets; avoid offset drift |
| Upsert | Dedupe-aware, with an explicit duplicate escape hatch | Make dedupe policy explicit and previewable |
| Bulk writes | Per-item result array with `errorCount` and old/new deltas | Bulk operations must report partial success, not just 200 |
| Webhooks | Acknowledge fast; process asynchronously | The receiver should enqueue and return 2xx quickly |
| Rate limits | Third-party guides report ~100 requests/10 s and 200k/day per app per sub-account | Design idempotent writes, backoff and webhook-first reads |

---

## 3. Industry standards (2026)

### 3.1 Authentication and bulk-sender rules

**Google (verified 2026-12-10):**

- All senders to personal Gmail: SPF **or** DKIM; valid forward/reverse DNS (PTR); TLS; spam rate below **0.3%**; RFC 5322 formatting; no Gmail `From:` impersonation.
- Senders above **5,000 messages/day** to Gmail: SPF **and** DKIM; DMARC (`p=none` is acceptable); From domain aligned with SPF or DKIM; one-click unsubscribe plus a visible unsubscribe link in the body.
- Google's practical spam-rate target is **below 0.10%**, and it warns against ever reaching 0.30%.
- Warm up slowly, send at a consistent rate, avoid bursts, and monitor Postmaster Tools.

**Yahoo (verified 2026-12-10):**

- All senders: SPF or DKIM; spam rate below **0.3%**; valid PTR; RFC 5321/5322.
- Bulk senders: SPF **and** DKIM; DMARC at least `p=none` and passing; From alignment; a working `List-Unsubscribe` (RFC 8058 recommended); a visible unsubscribe link; unsubscribes honoured within **2 days**.
- Separate marketing mail from transactional mail by IP or DKIM domain; use confirmed opt-in; remove invalid recipients promptly; monitor complaint feedback loops.

### 3.2 One-click unsubscribe (RFC 8058)

Verified against RFC 8058:

- The message carries one `List-Unsubscribe` header containing **one HTTPS URI** (it may also contain a `mailto:` URI) and one `List-Unsubscribe-Post` header with the exact value `List-Unsubscribe=One-Click`.
- The message **MUST** have a valid DKIM signature covering both headers in its `h=` tag.
- The POST must not include cookies or authorization; the sender must not return an HTTPS redirect.
- The URI should contain an opaque, hard-to-forge identifier; the server should verify it.

Proposal 129 already ships the signed unsubscribe route and the headers. The gap is not the standard; it is the **operational enforcement** around it (identity, cap, window).

### 3.3 Reputation and list hygiene

The 2026 practitioner consensus converges on:

- **Hard bounces suppressed immediately**; bounce rate held **under 2%**.
- **Sunset policy**: re-engage, then remove contacts with no opens/clicks for **90–180 days**.
- Re-validate lists quarterly; remove spam traps and role accounts (`info@`, `sales@`) from cold sends.
- Warm up domains/mailboxes for **2–4 weeks**, ramp volume, and never double volume overnight.
- Complaints below **0.3%**, with **0.1%** as the practical danger line.

### 3.4 Consent and revocation

- **CAN-SPAM (US):** truthful headers and subject, identification as an advertisement where required, a valid physical postal address, a clear opt-out, opt-out honoured within **10 business days**, no harvesting. Penalties are indexed (2025–2026 guidance cites **$53,088 per email**).
- **TCPA (US, SMS/voice):** marketing messages need prior express written consent. The FCC's **revocation-of-consent rules took effect 11 April 2025**: consumers may revoke in **any reasonable manner**, and revocation must be honoured within **10 days**. The separate "one-to-one consent" rule was vacated before taking effect; do not design around it, but do design around the revocation rule.
- **GDPR (EU/UK):** B2B email can rely on Article 6(1)(f) legitimate interests only with a documented legitimate-interest assessment. Freelancers and sole traders are consumers; generic inboxes are lower risk than named individuals; Germany's UWG is effectively opt-in.
- **CASL (Canada):** express or implied consent with a defined expiry; penalties up to **CAD 10M**.
- **WhatsApp:** opt-in is mandatory; the 24-hour customer-service window determines whether a free-form service message or a pre-approved template is allowed.

### 3.5 WhatsApp's 24-hour window

Verified from Meta's service-message documentation:

- When a user messages or calls the business, a **24-hour customer-service window** opens; each new user message or call resets it.
- **Inside the window:** free-form service messages (text, media, interactive replies, lists, flows, location, contacts, reactions, etc.).
- **Outside the window:** only **pre-approved template messages** (marketing, utility, authentication).
- The send response only means the request was accepted; delivery status arrives via **messages webhooks**.
- Quality is scored over the last seven days from blocks, reports, mutes, archives and block reasons; high-traffic numbers can change quality within minutes.
- Default message TTL is **30 days** (authentication templates: **10 minutes**).

**Native implication:** the pre-send gate must check the last inbound WhatsApp timestamp per contact and refuse or convert free-form messages outside the window. This is a hard policy, not a copywriting preference.

### 3.6 Multichannel cadence

Practitioner benchmarks (2026), labelled as such because no standards body publishes cadence data:

- The winning shape is **2–3 channels**, not five: e.g. email day 1 → LinkedIn day 3 → email day 6 → call day 10 → email day 14 → call day 18 → break-up day 21.
- Multi-channel sequences are reported at **1.5–3× the reply rate** and **2–4× the meeting rate** of email-only sequences; LinkedIn-first sequences report higher reply rates than email-first in some datasets.
- The non-negotiable operational rule is **exit on reply or booking**, with reply detection that distinguishes a human reply from an auto-reply/out-of-office.
- Channel-native copy matters: a LinkedIn DM that reads like an email underperforms; a WhatsApp message outside an opted-in, open window is non-compliant.

### 3.7 Speed-to-lead

- The "5-minute rule" is the most cited lead-response heuristic: responding within five minutes is associated with up to **8×** the conversion rate of responding after six minutes (XANT and later replications; treat the multiplier as directional).
- 2026 form-response studies report that most B2B forms still receive no reply, and only a small single-digit percentage receive a reply within five minutes.
- Companies with a formal response SLA report **54.9%** of leads contacted within 15 minutes versus **29.5%** without an SLA (2026 benchmark; label as reported).

**Native implication:** a speed-to-lead timer, escalation, and a first-touch SLA belong in the CRM workflow layer, not in a marketing email tool.

### 3.8 Unified inbox

The 2026 unified-inbox literature converges on:

- One **chronological per-contact timeline** across email, SMS, WhatsApp, social DMs and web chat.
- **Assignment/ownership**, **read state**, **internal notes**, and **human takeover** from an AI/bot.
- **SLA timers** and an attention queue (unanswered, overdue, hot).
- **Reply detection** that distinguishes human replies from auto-replies, bounces and opt-outs.

Today NV oOS has the data (CRM message log, activities, chat-channel messages) but not the merged view. That is the single largest product gap.

### 3.9 Attribution

- Store **first-touch** and **last-touch** separately: `utm_*`, `gclid`, `fbclid`, `msclkid`, `dclid`, `fbc`, `fbp`, `referrer`, landing URL, campaign id.
- Attribution belongs on the **contact** (and on the opportunity close), so pipeline-by-source is a first-class report rather than a join-time guess.
- GHL's contact schema is the clearest public example: `attributionSource` + `lastAttributionSource`.

### 3.10 Data model: custom objects and associations

- GHL exposes `objects` (custom objects) and `associations` (typed relationships) as separate app groups.
- The operational lesson is **schema-light modelling with typed relations**: do not add a new table for every object; define object types and relation types, then store records and edges.
- NV oOS already has CCT/CPT and the Content Graph; the missing piece is a **typed association registry** that both hosts can implement.

---

## 4. Gap analysis against this repository

Verified in the working tree on 2026-12-10.

| # | Capability | GHL / standard | NV oOS today | Gap |
|---|---|---|---|---|
| G1 | Per-contact unified timeline | Conversations inbox | `get_contact_interactions` queries **only** `mcp_ai_crm_activity`. `WP_MCP_AI_CRM_Message_Log` stores inbound messages and exposes a paged `get_messages_for_contact()`, but it has no channel/direction/date-range filter or cursor. Chat-channel messages live in a separate CPT/CCT. | No merged chronological view |
| G2 | Unified inbox UI | Conversations | Chat Channels has `/chat-channels/conversations`, `/messages`, `/reply`, `/takeover`; the CRM does not surface it. The console `/crm` is a generic `RecordsPage`. | Two inbox models, no CRM inbox page |
| G3 | WhatsApp 24h window | Meta policy | `send_lead_whatsapp` + pre-send gate exist; no last-inbound window check. | Template/window enforcement missing |
| G4 | Segments | Campaigns/workflows | `query_signal_cohort` supports must-have/disqualify/numeric ranges; no saved segment object, no preview count API. | No reusable audience definition |
| G5 | Campaigns (one-off bulk) | Campaigns | `unified_channel_broadcast` and `create_messenger_broadcast` exist in chat channels; the CRM has sequences, not campaigns. | No campaign record, schedule, analytics |
| G6 | First/last-touch attribution | `attributionSource` + `lastAttributionSource` | `source` is a free string; `CRM_Lineage` strips `utm_*`/`gclid`/`fbclid` for URL canonicalisation. | No first/last-touch store |
| G7 | Workflow waits/branches/goals | Trigger → wait → if/else → action | Command Center rules are single-condition (`inbound_message_received`, `lead_score_exceeds`); sequences are linear with `wait_hours` and `branch_on_reply`. | No general conditional/time-based automation |
| G8 | Tags as a first-class object | Tags + bulk tag API | Chat channels has tag endpoints; CRM tags are incidental meta. | No tag registry, bulk ops or tag trigger |
| G9 | Sending identities + reputation | Email ISV | `CRM_Deliverability` checks SPF/DKIM/DMARC and computes a warmup cap; cap is **not enforced** on the CRM send path (Proposal 191 identified this); no per-identity reputation store. | No identity-level reputation or auto-throttle |
| G10 | DND v2 | Global + per-channel + inbound DND + reason codes | `CRM_Consent` is per-channel; `check_dnc` is boolean and fails open on a malformed option; no inbound DND. | No three-state DND or bot pause |
| G11 | Lost reasons + followers | Opportunity `lostReasonId`, contact followers | Deals have no `lost_reason` (grep verified). Ownership exists; no watchers/followers. | No win/loss reason, no watcher model |
| G12 | Speed-to-lead SLA | 5-minute rule | Inbound triage + routing + follow-up tools exist; no SLA timer/escalation or missed-call text-back preset. | No first-response SLA |
| G13 | Workspace snapshot | Snapshots | Blueprint installer + assistant portability + Service Exchange exist; no single workspace bundle. | No tenant clone artefact |
| G14 | Typed associations | Custom objects + associations | CCT/CPT + Content Graph exist; no relation registry. | No typed edge model |

**Explicitly not a gap:** the pre-send gate, consent ledger, RFC 8058 unsubscribe, opt-out detection, suppression, send windows, deliverability checks, warmup, sequences, inbound listeners (Gmail/IMAP/SMS/WhatsApp/web form), analytics, routing, stage history, dedupe and audit. Proposal 129 and 191 built those; this proposal composes them.

---

## 5. Multi-runtime implications

### 5.1 What already runs where

| Surface | Verified state |
|---|---|
| `lib/core/src/Tool/Crm/` | 16 files (14 tool classes plus the abstract base and a relevance ranker): contact/company CRUD, email search, interactions, handover, hygiene, capture, research. They use `ContentStoreInterface` and the same `mcp_ai_*` type constants/meta families as WordPress. |
| `lib/core/resources/tool-readiness.php` | Readiness manifest for shared tools. The following CRM slugs are **absent**: `create_lead`, `update_lead`, `move_deal_stage`, `create_deal`, `enroll_lead_in_sequence`, `create_outreach_sequence`, `send_lead_email`, `send_lead_whatsapp`, `record_consent`, `get_workflow_inbox`. |
| `lib/laravel-adapter` | Proprietary adapter over `lib/core`; the Laravel app binds the same contracts. |
| Laravel routes | `/api/v1/pro/toolkits/{slug}` provides manifest-driven `settings`, `entities` CRUD, `dashboard`, `research` and `import`. |
| CRM toolkit manifest | `addons/pro/includes/toolkits/manifests/crm.json` is **settings-only** (`screens: ["settings"]`, no `entities`). |
| Console | `/crm` renders `<RecordsPage group="crm" allowRemote />`, gated on `feature: 'crm'` + `manage_options`. There is **no** `crm` key in `contracts/console-endpoints.json` and **no** CRM row in `contracts/surface-ownership.json`. |
| Chat channels | Conversations REST controller exists on WordPress (`/chat-channels/conversations`, `/messages`, `/reply`, `/takeover`, `/tag`, `/status`). The console has a `chat-channels` feature folder. |
| Workflow engine | `lib/core/Application/Workflow` already has a Kahn executor with `tool`, `condition`, `agent` and `delay` nodes; Laravel stores runs in `nvoos_workflow_runs`. |
| Content Graph Pro | `plugins/nvoos-content-graph-pro/src/tools/crm/` mirrors a subset of the Pro CRM tool files. Any mirrored cluster must remain byte-identical under the ecosystem-port loop. |

### 5.2 The layer rule

Any feature that must run on both hosts is split into three layers:

1. **`lib/core` (MIT):** contracts, DTOs, value objects and pure services. No WordPress functions, no Eloquent, no provider SDKs. Tool classes live here when the slug is servable on both runtimes.
2. **Host adapters:**
   - WordPress: `lib/wordpress-adapter`, `includes/bridge`, `addons/pro/includes/tools/crm/` over CPT/CCT/options, plus the Gmail/IMAP/Twilio/WhatsApp integrations.
   - Laravel: `lib/laravel-adapter` over Eloquent tables and the existing queue/provider router, plus migrations in `docker/laravel/app-skeleton/database/migrations`.
3. **Surfaces:**
   - Pro addon: WordPress tool registration, admin UI, toolkit manifest, blueprints, MCP tools.
   - Laravel: controllers, routes, Filament pages, Artisan commands.
   - Console: `spa-v2` feature folders, the Complete Console shell/nav, and the standalone mirror — one contract, both backends.

### 5.3 What is shared vs host-specific

| Concern | Shared in `lib/core` | WordPress-only | Laravel-only |
|---|---|---|---|
| Timeline | `TimelineEntry`, `TimelineSourceInterface`, aggregator, `get_contact_timeline` tool | Sources over activities, message log, channel CCT, sequence events, deal history | `EloquentTimelineSource` over toolkit records/messages; readiness entry |
| WhatsApp window | `ChannelWindowPolicy` + reason codes | Pre-send gate + last-inbound lookup; Meta sender already exists | Same policy in the tool path; no Meta sender required to ship |
| Segments | `SegmentRule`, evaluator, audience snapshot | `manage_crm_segment` tool + settings/admin | Repository + generic toolkit entity route |
| Campaigns | `CampaignStateMachine`, `Campaign` DTO, scheduler contract | CPT + send loop + provider tools | Table + queue job + controller |
| Attribution | `AttributionTouch`, normalizer, first/last merger | Web-form listener + link tracker writes meta | Ingestion endpoint + table |
| Workflow v2 | Executor extensions (`wait_until`, `if_else`, `goal`, `exit_on`, `re_entry`) + rule compiler | Command Center compiles rules to graphs | Same executor; trigger/schedule wiring |
| Tags | `TagRegistryInterface` | Taxonomy/meta adapter, bulk tool, tag trigger | `nvoos_crm_tags` + pivot |
| Reputation | `ReputationPolicy` | Deliverability/warmup adapter + identity store | Table + policy |
| DND | `DndState` value object | Consent/suppression adapter | Table |
| Snapshot | `WorkspaceSnapshot` schema/validator | Blueprint installer + assistant portability | Artisan export/import |
| Associations | `AssociationRegistryInterface` | Meta-backed edges | `nvoos_associations` table |

---

## 6. Design decisions that differ from GoHighLevel

| GHL pattern | Native decision | Why |
|---|---|---|
| `locationId` on every payload | Site-scoped or estate-scoped tenancy; `X-Tenant-Id` on the console API | Cleaner isolation; the Laravel runtime already resolves the estate per request |
| Workflows are UI-only | API-first automation; the console and API share one graph contract | An agent must be able to build what a human can build |
| All-in-one funnels/courses/stores/ads | Integrate, do not absorb | Out of scope; the marketplace/connected-app model already covers it |
| Aggressive volume sending | Gate-first, evidence-based sending with enforced caps | Deliverability and consent are the differentiator, not volume |
| Closed SaaS | Shared MIT core + host adapters + portable bundles | One engine, two hosts, exportable workspace |

---

## 7. Open questions

1. **Campaign/segment storage.** Can the generic toolkit entity engine map a new CRM entity family to WordPress CPTs and Laravel toolkit records without a bespoke controller? Phase 0 must prove this with a throwaway entity before committing.
2. **Console endpoint shape.** One `crm` endpoint key with sub-routes, or one key per page (`crmTimeline`, `crmCampaigns`, …)? One key reduces the five-point wiring; per-page keys allow independent gating.
3. **Timeline source of truth.** Does the CRM message log become the canonical inbound store, with chat-channel messages mirrored into it, or does the timeline aggregate at read time? Read-time aggregation is additive and avoids a migration; write-time mirroring is faster but risks drift.
4. **Laravel CRM scope.** Which of the missing slugs (`create_lead`, `move_deal_stage`, sequences, sends) are in the first Laravel parity wave, and which remain WordPress-only with a named prerequisite?
5. **Content Graph Pro mirror.** Which new files belong to the mirrored CRM cluster, and which are WordPress-surface-only? The ecosystem-port register is the authority.
6. **Reputation data source.** Do we compute per-identity bounce/complaint rates from the message log and provider webhooks, or require the provider's stats API? A provider-agnostic store is preferable.

---

## 8. Sources

### GoHighLevel (studied, not imported)

- Organisation: `https://github.com/GoHighLevel`
- API v2 docs: `https://github.com/GoHighLevel/highlevel-api-docs` (CC0-1.0)
- Contacts OpenAPI: `https://raw.githubusercontent.com/GoHighLevel/highlevel-api-docs/main/apps/contacts.json`
- Workflows OpenAPI: `https://raw.githubusercontent.com/GoHighLevel/highlevel-api-docs/main/apps/workflows.json`
- SDKs: `https://github.com/GoHighLevel/highlevel-api-sdk` (MIT), `https://github.com/GoHighLevel/highlevel-api-python` (MIT)

### Standards

- Google, *Email sender guidelines*: `https://support.google.com/a/answer/81126`
- Yahoo, *Deliverability / Sender best practices*: `https://senders.yahooinc.com/best-practices/`
- IETF RFC 8058, *Signaling One-Click Functionality for List Email Headers*: `https://www.rfc-editor.org/rfc/rfc8058.html`
- FTC, *CAN-SPAM Act: A Compliance Guide for Business*: `https://www.ftc.gov/business-guidance/resources/can-spam-act-compliance-guide-business`
- FCC, *TCPA Consent Order* / DA 25-312: `https://docs.fcc.gov/public/attachments/DA-25-312A1.pdf`
- Meta, *Service messages* (WhatsApp 24-hour window): `https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages`
- Meta, *WhatsApp Business Policy*: `https://business.whatsapp.com/policy`

### Practitioner benchmarks (directional, not standards)

- Multichannel cadence and channel mix: `https://hub.causo.ai/guides/h1-2026-multichannel-outreach-report`; `https://leadhaste.com/blog/b2b-multi-channel-outreach-guide-2026`; `https://prospeo.io/s/multi-channel-outreach`
- List hygiene and sunset: `https://webinvolved.com/guides/email-list-hygiene/`; `https://syncgtm.com/blog/email-hygiene`
- Speed-to-lead: `https://www.digitalapplied.com/blog/speed-to-lead-response-time-benchmarks-2026-data-playbook`; `https://outsales.ai/blog/lead-response-time-statistics`
- Unified inbox: `https://lucky4.tech/resources/crm-unified-inbox`; `https://www.brandjet.ai/blog/best-unified-inboxes-multichannel-sales-outreach/`

### Local verification

- `addons/pro/includes/tools/crm/README.md` (module map, phases, Proposal 129/191 surfaces)
- `addons/pro/includes/tools/crm/sequences/class-wp-mcp-ai-tool-create-outreach-sequence.php` (step schema)
- `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-message-log.php` (CPT `mcp_crm_message`)
- `addons/pro/includes/tools/crm/class-wp-mcp-ai-tool-get-contact-interactions.php` (activity-only query)
- `addons/pro/includes/tools/chat-channels/init.php` and `addons/pro/includes/rest/class-wp-mcp-ai-chat-channels-rest-controller.php` (conversations inbox)
- `lib/core/src/Tool/Crm/` and `lib/core/resources/tool-readiness.php` (shared ports)
- `docker/laravel/app-skeleton/routes/api.php` (generic toolkit routes)
- `addons/pro/includes/toolkits/manifests/crm.json` (settings-only manifest)
- `examples/nvoos-complete-velocity/src/console/ConsoleShell.tsx` and `nav-features.tsx` (`/crm` = `RecordsPage`)
- `contracts/console-endpoints.json` and `contracts/surface-ownership.json` (no CRM row)
- `plugins/nvoos-content-graph-pro/src/tools/crm/` (mirror subset)
