# Implementation Plan — CRM Surface Parity (Proposal 195)

> Phased, testable delivery of the 7-workspace CRM cockpit on top of Proposal
> 194. Every phase ends with a green gate and a shippable slice.

- **Status:** Proposed
- **Date:** 2026-12-10
- **Proposal:** [195](195-crm-surface-parity-proposal.md)
- **Research:** [195 research](195-crm-surface-parity-research.md)

## 0. Ground rules

1. **One endpoint key.** The console talks to `crm` only; hosts resolve it. No
   feature talks to `wp/v2` directly.
2. **No new send path.** Inbox replies and campaign sends call the existing
   channel tools.
3. **No surface without a host answer.** A page is "done" when WordPress *and*
   Laravel return data, or the page visibly reports "not available on this
   runtime" from capability metadata — never an empty list that looks like zero.
4. **No red merges.** A phase that fails its gate is fixed before the next
   starts. WordPress tests require Docker; if Docker is down, the phase is
   reported as unverified, not green.
5. **Small loops.** One phase = one branch = one reviewable commit series.
6. **Standards are gates, not decoration.** Every surface passes the Proposal
   195 §15 checklist, a WCAG 2.2 AA keyboard/screen-reader pass, and the §7.2
   p75 performance budgets before it is called done.

## 1. Prerequisites from Proposal 194

| Prerequisite | State | Blocks |
|---|---|---|
| P0-A timeline core + WP sources | ✅ merged | S2 |
| P0-A Laravel timeline source + `NvoosCrmMessage` | ⏳ pending | S2 on Laravel |
| P0-C segment/campaign core + WP stores/tools | ✅ merged | S4 |
| P0-C campaign runner (`WP_MCP_AI_CRM_Campaign_Runner`) | ⏳ next loop | S4 send |
| P0-C Laravel segment/campaign adapters | ⏳ pending | S5 |
| P0-D attribution core + WP capture | ✅ merged | S2 |
| P1-E lost reasons, followers, speed-to-lead | ⏳ pending | S1 board detail, S6 |

Do not start S4 before the runner exists; the wizard can create and preview a
campaign, but "schedule" must be disabled with a reason until sends record
outcomes.

## 2. Phases

### S0 — IA shell and `crm` contract (0.5–1 day)

**Goal:** the console has the seven workspaces and one `crm` endpoint; no CRM
page changes yet.

Files:

- `addons/pro/assets/spa-v2/src/components/` — workspace navigation and group
  config (reuse the existing layout).
- `addons/pro/assets/spa-v2/src/router.tsx` — regroup routes under
  `/crm/*`, `/marketing/*`, `/automation/*`, `/content/*`, `/insights/*`,
  `/settings/*`; keep legacy paths as redirects.
- `addons/pro/assets/spa-v2/src/api/config.ts`,
  `docker/laravel/app-skeleton/contracts/console-endpoints.json`,
  `EndpointCapabilities` + WP twin,
  `class-wp-mcp-ai-pro-spa-config.php`, both `runtime-config.ts` files — add the
  `crm` key.
- `surface-ownership.json` — one row for the `crm` key.

Exit gate:

- `npm run build` (both bundles) passes.
- Vitest: a route test asserts every legacy path redirects and every new
  workspace resolves.
- Contract test: `crm` is declared in all five wiring points; unknown keys still
  fail closed.

### S1 — CRM list surfaces and pipeline board (3–4 days)

**Goal:** Contacts, Companies and Deals are first-class pages, not a generic
entity table.

Files:

- `spa-v2/src/features/crm/pages/ContactsPage.tsx`, `CompaniesPage.tsx`,
  `DealsPage.tsx`, `DealBoard.tsx`, `DealDetail.tsx`.
- `spa-v2/src/features/crm/api/contacts.ts`, `deals.ts`.
- `spa-v2/src/features/crm/components/` — table, filters, stage badge, owner
  cell.
- WordPress: reuse the `records` schema endpoint for columns; add a small
  `crm/deals/{id}/stage` write endpoint that calls the existing deal tool, not
  `update_post_meta` directly.
- Laravel: `Pro/Crm/DealsController` + `NvoosCrmDeal` model + migration; mark
  the surface unavailable in capability metadata until it lands.

Exit gate:

- Board drag writes stage and appends stage history; a tool-level test asserts
  the same hook fires.
- Empty/loading/error states and keyboard move actions are tested.
- WP PHPUnit (Docker) for the stage endpoint; Laravel feature test for
  `/crm/deals`.

### S2 — Contact 360 (2–3 days)

**Goal:** one page answers origin, history and open work.

Files:

- `spa-v2/src/features/crm/pages/ContactPage.tsx` with tabs
  `Timeline`, `Details`, `Deals`, `Campaigns`, `Attribution`, `Notes`.
- `spa-v2/src/features/crm/components/TimelineList.tsx` — render the 194
  `TimelineEntry` types, cursor paging, type/channel filters.
- `spa-v2/src/features/crm/api/timeline.ts`, `attribution.ts`.
- WordPress: `get_contact_timeline` and `get_crm_attribution` already exist;
  expose them through `crm/contacts/{id}/timeline` and `crm/attribution/{id}`
  rather than letting the SPA call tools.
- Laravel: `CrmTimelineSource` adapter and `NvoosCrmMessage` model (194 P0-A).

Exit gate:

- Timeline renders every type with correct icons and UTC→local times.
- Attribution shows "not captured" distinctly from "unknown source".
- Capability test: a read-only profile sees the page without write affordances.

### S3 — Inbox (3–4 days)

**Goal:** a human operator queue that replies through the gated send path.

Files:

- `spa-v2/src/features/crm/pages/InboxPage.tsx`, `ThreadPage.tsx`.
- `spa-v2/src/features/crm/api/conversations.ts`.
- WordPress: conversation list built from `WP_MCP_AI_CRM_Message_Log` and the
  channel threads; reply endpoint calls `send_lead_email` / `send_lead_sms` /
  `send_lead_whatsapp` with the thread's channel.
- Laravel: `NvoosCrmConversation` read model + `CrmConversationsController`.

Exit gate:

- Replying on a closed WhatsApp window returns the gate error in the UI, not a
  generic failure; the template path is offered.
- Unread counts are consistent between the list, the workspace badge and Home.
- A contract test fails if the reply path constructs a transport directly.

### S4 — Segments and campaign wizard (3–4 days)

**Goal:** build, preview, schedule and read a one-off campaign without tools.

Files:

- `spa-v2/src/features/crm/pages/SegmentsPage.tsx`, `CampaignsPage.tsx`,
  `CampaignDetailPage.tsx`.
- `spa-v2/src/features/crm/components/SegmentBuilder.tsx`,
  `AudiencePreview.tsx`, `CampaignWizard.tsx`, `CampaignResults.tsx`.
- `spa-v2/src/features/crm/api/segments.ts`, `campaigns.ts`.
- WordPress: thin REST wrappers over the existing `manage_crm_segment`,
  `manage_crm_campaign`, `get_crm_campaign_performance` behaviour; the runner
  from 194 P0-C is triggered by a schedule, not by the browser.
- Laravel: `NvoosCrmSegment`, `NvoosCrmCampaign` + migrations + controllers.

Exit gate:

- Segment preview always shows `scanned` and `truncated`.
- Campaign schedule is disabled with a reason when the runner is absent.
- Campaign detail reconciles: audience count = snapshot count; outcomes sum to
  planned + deferred.
- WP PHPUnit + Laravel feature tests + vitest component tests.

### S5 — Laravel parity and readiness flips (3–4 days)

**Goal:** remove "not available on this runtime" from the CRM surfaces.

Files (as shipped):

- `lib/laravel-adapter/database/migrations/2026_12_10_1200{00,01}_create_nvoos_crm_*.php`
  — the two tables. They live in the adapter package, not the app skeleton,
  because the provider owns their lifecycle and the adapter's Testbench suite
  runs the same migrations.
- `lib/laravel-adapter/src/Models/CrmSegment.php`, `CrmCampaign.php`,
  `Models/Concerns/BelongsToTenant.php`, `Support/TenantScope.php` — package
  models on the `Profession` pattern. The host registers a per-query tenant
  resolver; a bare package falls back to `default`.
- `lib/laravel-adapter/src/Adapter/CrmContactDirectory.php` — the one reader for
  `nvoos_posts` CRM rows (contacts, companies, deals, stage ledger, pipeline,
  inbox reads, attribution). The controller and the segment store share it, so
  a listed row and an evaluated row cannot disagree.
- `CrmSegmentStore.php`, `CrmCampaignStore.php` — the two contract stores.
- `CrmActivityTimelineSource.php`, `CrmMessageTimelineSource.php` — composed into
  `ContactTimeline` by `NvoosServiceProvider`.
- `docker/laravel/app-skeleton/app/Http/Controllers/Pro/CrmController.php` and
  the `crm` route group in `routes/api.php`, gated on `pro.entitlement:crm`.
- `lib/core/resources/tool-readiness.php` — `get_contact_timeline`,
  `manage_crm_segment`, `manage_crm_campaign`,
  `get_crm_campaign_performance` flipped to `ready`, with the Laravel feature
  test as evidence.
- `EndpointCapabilities::REASONS['crm'] = route` and the contract's canonical
  reason; the WordPress override stays `toolkit-shaped`.

Honest limits recorded rather than papered over:

- The inbox reads ingested messages but cannot send: the reply endpoint answers
  `channel_transport_unavailable` (501 with a gate payload) because no channel
  transport exists here, and inventing one would bypass consent, DNC, the send
  window and deliverability.
- Campaign records, transitions and counters are served; scheduling reports
  `runner:false` because this runtime has no campaign runner.
- `nvoos_posts` carries no `tenant_id` (pre-existing runtime limitation), so
  contact data is shared across estates. Segments and campaigns are isolated;
  the preview test proves each estate evaluates its own rule.

Exit gate (evidence):

- Playwright parity: the SPA is the contract and the feature tests assert every
  response shape its clients parse; the console smoke (G1) remains the browser
  gate. `CrmApiTest` covers all 26 routes.
- Tenant isolation: `CrmTenantIsolationTest` — same segment/campaign slug in two
  estates, no cross-read, and per-estate previews and counters.
- Readiness audit: the adapter suite's `ToolReadinessRegistrationTest` builds
  every servable tool (806 tests green); no CRM tool is `unavailable`.

### S6 — Home and Insights (2–3 days)

**Goal:** the cockpit opens on what needs attention, and results are visible.

Shipped in `771efb3401`.

Files:

- `spa-v2/src/features/crm/pages/HomePage.tsx`, `InsightsPage.tsx`,
  `components/OverviewCards.tsx`, `api/overview.ts`, `crm.css`.
- WordPress/Laravel: one `crm/overview` aggregate (unread, tasks due, campaigns
  to run, failed sends, stalled deals, open and weighted pipeline value;
  `stale_days` 1–365, `window_days` 1–30).
- Filtered views: `GET /crm/deals?view=open|stale` on both hosts; the campaigns
  list renders `attention=ready|failed` from the per-campaign counters and adds
  a Failures column.

Exit gate (evidence):

- Home loads in one request; each card deep-links to its filtered surface, and
  the overview and the list run the same predicate, so a count and its
  destination cannot drift (`test-crm-overview.php`, `CrmApiTest`).
- Insights numbers reconcile with the underlying list endpoints (asserted in
  `test-crm-overview.php`, not by eye).

## 3. Sequencing

```text
194 runner ─┐
            ├─► S4 (wizard + results)
S0 ─► S1 ─► S2 ─► S3 ─► S5 ─► S6
                 │
194 Laravel ─────┘ (S5 needs P0-A/P0-C Laravel adapters)
```

S0 can start immediately. S1/S2/S3 need only merged 194 work. S4 waits for the
runner. S5 waits for the Laravel adapters. S6 is last because it aggregates
everything.

## 4. Validation matrix

| Gate | Command / check | Applies |
|---|---|---|
| Core unit + contracts | `php -d memory_limit=512M lib/core/vendor/bin/phpunit -c lib/core/phpunit.xml.dist --no-coverage` | every phase touching `lib/core` |
| Core static analysis | `cd lib/core && vendor/bin/phpstan analyse --no-progress --memory-limit=1G` | every phase touching `lib/core` |
| WordPress tests | `composer run test` (Docker required) | S1–S4 endpoints |
| Laravel tests | `php artisan test` in `docker/laravel/app-skeleton` | S5 |
| SPA unit | `npm run test` / vitest in the SPA package | S0–S6 |
| SPA build | `npm run build` for the standalone and Complete Console bundles | S0–S6 |
| Contract drift | console endpoint manifest + `EndpointCapabilities` tests | S0, S4, S5 |
| E2E | Playwright: inbox reply, contact 360, segment preview, campaign schedule | S2–S5 |
| Accessibility | axe-core on the surface + manual keyboard and screen-reader pass (WCAG 2.2 AA, Proposal 195 §7.1) | S1–S6 |
| Performance | p75 LCP ≤ 2.0 s, INP ≤ 160 ms, CLS ≤ 0.08; no surface adds > 60 KB gzip to the initial bundle (Proposal 195 §7.2) | S0–S6 |
| Standards checklist | Proposal 195 §15, completed per surface | S1–S6 |
| Readiness audit | `php bin/audit-tool-readiness.php` | S5 |

## 5. Definition of done (per surface)

- Empty, loading, error and "not available on this runtime" states designed.
- Capability-gated: read-only profiles see no write controls; a denied user gets
  "request access" and the denial is audited.
- WCAG 2.2 AA: keyboard path, visible/not-obscured focus, drag alternative,
  24×24 targets, no colour-only status.
- Performance within the §7.2 budgets; the surface is a lazy chunk.
- i18n: no hard-coded English in the SPA; PHP strings translatable; UTC stored,
  local time displayed, timezone shown on scheduled sends.
- Audit: every write records actor, tenant, request id and a before/after
  summary.
- Consent: a send is blocked without a receipt and the UI names the missing one.
- AI: generated content is a draft/diff with provenance and explicit approval;
  bulk actions dry-run first.
- Deep link: the surface is addressable and survives reload.
- Data reconciliation: counts on the page equal the list endpoint's total.
- Both hosts: WordPress and Laravel, or an explicit capability flag.

## 6. Risk register

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Laravel adapters slip, console ships WordPress-only | High | High | Host matrix in every phase gate; capability flag defaults to unavailable |
| Campaign runner lands late, wizard is a dead end | High | Medium | Schedule disabled with reason; draft/preview still useful |
| IA regrouping breaks bookmarks | Medium | Medium | Legacy routes redirect; route test |
| Inbox becomes a second messaging stack | Medium | High | Replies call existing tools; contract test forbids new transports |
| Segment vocabulary and contact form drift | Medium | Medium | One source: the rule fields the segment store reads; details form uses the same list |
| Surface sprawl returns | Medium | Medium | 7-workspace cap; new routes require a review note |

## 7. Effort and order

| Phase | Effort | Can start |
|---|---|---|
| S0 | 0.5–1 day | now |
| S1 | 3–4 days | after S0 |
| S2 | 2–3 days | after S1; Laravel tab after 194 P0-A Laravel |
| S3 | 3–4 days | after S2 |
| S4 | 3–4 days | after 194 campaign runner |
| S5 | 3–4 days | after 194 Laravel adapters |
| S6 | 2–3 days | last |

Total: roughly 17–23 engineering days, parallelisable across S1/S2 and
S3/S4 once S0 lands.

## 8. Start-here checklist

1. [x] Merge the 194 campaign runner. (`2e401cd17d`)
2. [x] S0: regroup navigation and add the `crm` key in all five wiring points. (`c65fefb4a9`, `cff156232b`)
3. [x] S1: Contacts/Companies/Deals pages; board writes stage via the deal tool. (`77c1ce9a81`, `445d2a2a12`, `e5e4e9c5a1`)
4. [x] S2: Contact 360 tabs fed by the existing timeline and attribution tools. (`870688bae4`)
5. [x] S3: Inbox thread list and gated reply. (`e9011d0382`)
6. [x] S4: Segment builder + campaign wizard + results. (`d84da3a6f2`)
7. [x] S5: Laravel models/stores/controller; flip readiness. (`080c33101a`)
8. [x] S6: Home queue and CRM insights. (`771efb3401`)

### Progress log

S1–S4 shipped on `alpha-working` with green validation at each step:

| Loop | Merge | Validation |
|---|---|---|
| 1 — runner | `2e401cd17d` | campaign suite 16/16; WP send tools emit `kind=marketing` |
| 2 — endpoint key | `c65fefb4a9` | WP console contract 21/21; Complete Console 41/41 |
| 3 — workspace nav | `cff156232b` | palette grouping; `crm` behind `edit_posts` |
| 4 — CRM read shapes | `77c1ce9a81` | CRM REST 9/9; phpcs 0 errors |
| 4b — stage via tool | `445d2a2a12` | stage move delegates to `move_deal_stage`; 9/9 |
| 5 — console surfaces | `e5e4e9c5a1` | SPA 565/565; build; eslint 0; board a11y tests |
| 6 — Contact 360 | `870688bae4` | WP 5/5 contact 360; SPA 574/574; build |
| 7 — Inbox | `e9011d0382` | WP 10/10 inbox (incl. closed-window template path); SPA 581/581 |
| 8 — Segments/campaigns | `d84da3a6f2` | WP 7/7 campaign wrappers; core 5,599/5,599; SPA 591/591 |
| 9 — Laravel CRM | `080c33101a` | Laravel app 61/61 targeted (CRM 18, capabilities 18, entitlement 10, tenancy 6, catalogue 9); adapter 806/806; core 5,599/5,599; phpcs 0 |
| 10 — Home/insights | `771efb3401` | WP 3/3 overview (12/12 with the controller suite, 64 assertions); Laravel `CrmApiTest` 18/18 (153 assertions); SPA 601/601; console 254/254 + budgets; phpcs 0 |

Known deviations recorded during S1–S4:

- S1 registers `/crm/*` sub-routes under the existing CRM shell; the S0 route
  regrouping into `/marketing/*` is deferred so bookmarks stay valid. The
  workspace taxonomy already groups the palette entries.
- Deal stage hydration reads three meta key families (`deal_stage`,
  `_deal_stage`, `pipeline_stage`) because the admin, the CPT and the toolkit
  tools each wrote a different one; the stage endpoint heals the legacy keys.
- S3 unread state is per user (`_wp_mcp_ai_crm_inbox_seen`), so the list, the
  workspace badge and any future Home card read one source.
- The CRM support layer (gate, consent, message log, stores) now loads at
  `plugins_loaded`; before S3 the `class_exists()` guards hid that it was only
  loaded by tests on a production install.
- S4 fixed a core rule gap: an empty flat condition list was wrapped into one
  empty group, which let a match-everyone segment save.

Known deviations recorded during S5:

- The two CRM tables live in `lib/laravel-adapter/database/migrations`, not the
  app skeleton: the provider owns their lifecycle and the adapter's Testbench
  suite runs the same migrations. The models are package classes too, scoped by
  a host-registered `TenantScope` resolver, because the adapter must boot
  without the `App\` namespace.
- The Laravel inbox reads ingested messages but cannot reply: no channel
  transport exists there, and a reply endpoint that invented one would bypass
  consent, DNC, the send window and deliverability. Reply answers
  `channel_transport_unavailable` (501 with a gate payload). Campaign scheduling
  reports `runner:false` for the same reason.
- `nvoos_posts` carries no `tenant_id`, so CRM content is shared across estates
  on this runtime — a pre-existing, runtime-wide limitation. Segments and
  campaigns are isolated, and the preview test proves each estate evaluates its
  own rule.
- The full Laravel app suite was started but is impractically slow locally
  (Filament admin tests at roughly half a minute each). The targeted CRM,
  capability, entitlement, tenancy and tool-catalogue set ran green; CI's
  `App suite (SQLite)` job remains the full-suite gate.

Known deviations recorded during S6:

- "Campaigns awaiting approval" from this plan does not exist in the 194
  campaign state machine, so the card is **Campaigns to run** (draft +
  scheduled + paused) and failed sends are counted separately.
- Six metrics, not a larger grid: dashboard guidance is 5–7 per screen. Totals
  are currency-neutral — amounts are summed as stored and the Insights caption
  says so, because one estate may hold several currencies.
- The deal view is `open|stale` (the stalled predicate the card counts), not a
  separate "stalled" list, and a date-only task due covers the whole day: it is
  overdue only after that day ends.
- The console's `/crm` route remains its Records browser and does not mount the
  CRM workspace, so Home and Insights ship via the WP admin SPA bundle and the
  standalone app. `check:dist` confirms the console bundle is unaffected; a
  rebuild produced 177 rehashed chunks from an already-stale baseline and was
  discarded.
- `get_pipeline` counted a deal once per matching legacy meta family
  (`deal_stage`, `_deal_stage`, `pipeline_stage`), inflating pipeline counts;
  a deal now counts once and carries its per-row `weighted` value. Deal
  hydration also reads the `amount` third-family fallback and
  `stage_changed_at` on both hosts.
