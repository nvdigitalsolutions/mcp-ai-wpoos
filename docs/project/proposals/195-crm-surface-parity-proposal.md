# Proposal 195 — CRM Surface Parity and Console Workspaces

> Adopt GoHighLevel's *jobs*, not its UI. Build the CRM operating loop across
> Base, Pro, the Laravel runtime and the console, to 2026 interaction,
> accessibility, performance and privacy standards.

- **Status:** Proposed (comprehensive)
- **Date:** 2026-12-10
- **Depends on:** [Proposal 194](194-crm-communications-intelligence-proposal.md)
- **Research:** [195 research](195-crm-surface-parity-research.md) (GHL surface map and inventory)
- **Plan:** [195 implementation plan](195-crm-surface-parity-implementation-plan.md)

---

## 1. Executive summary

**Decision: yes to surface parity, no to UI parity.**

GoHighLevel's published MCP capability map (3 Dec 2026) shows a product
organised as an operating loop: *conversation → contact → opportunity →
campaign → result*. NV oOS has most of the **engine** for that loop after
Proposal 194, but almost none of the **cockpit**:

- The console's `/crm` route is a generic `RecordsPage` table.
- `crm.json` declares `screens: ["settings"]`.
- The Laravel runtime has no CRM routes, controllers or models.

This proposal delivers seven task-oriented workspaces (Home, CRM, Marketing,
Automation, Content, Insights, Settings), with the CRM loop as the first-class
product, built to WCAG 2.2 AA, 2026 Core Web Vitals budgets, explicit
consent/audit rules and human-in-the-loop AI patterns. It deliberately does not
clone GHL screens, funnels, telephony, ads, affiliates, memberships or phone
provisioning.

**What ships:** a CRM workspace an operator can actually work in — inbox,
contact 360, pipeline board, segment builder, campaign wizard and results — on
both WordPress and Laravel, behind one `crm` console endpoint.

---

## 2. Scope

In scope:

- Console information architecture and navigation (35 existing routes regrouped).
- CRM, Marketing and Insights surfaces; Home queue.
- Shared components: data table, timeline, kanban board, drawer, filters,
  empty/error states, toasts/undo, form controls.
- One `crm` endpoint key and its resource routes on WordPress and Laravel.
- Design-system tokens and accessibility/performance gates for these surfaces.

Out of scope (see §13): funnel builder, voice/telephony, ad manager, affiliate
manager, memberships, phone-number provisioning, GHL snapshot import, a second
workflow engine, a native mobile app.

---

## 3. What the standards say — and the rule we adopt

| Standard / source | Finding | Rule adopted here |
|---|---|---|
| 2026 SaaS IA guidance ([whatifdesign](https://whatifdesign.co/feeds/blog/saassolar-branding-ui-guidelines)) | 5–7 primary sections, task-oriented | Seven workspaces, max seven sub-items each |
| CRM UX practice ([Aufait 2026](https://www.aufaitux.com/blog/crm-ux-design-best-practices/)) | Role-split dashboards; 360° view; interaction tracking; AI should remove work, not add prompts | Role-aware Home and Contact 360; AI is inline assistance, never a required prompt |
| Shared inbox practice ([Serif](https://www.serif.ai/guides/shared-inbox-best-practices), [Missive](https://missiveapp.com/blog/shared-mailbox-best-practices)) | One owner per thread; statuses; internal notes; SLA per mailbox; real business hours | Thread ownership, status, internal notes, first-response SLA computed on business hours |
| Kanban accessibility ([SaaSUI](https://www.saasui.design/blog/saas-kanban-board-ux-patterns), [SubUX](https://subux.pro/guides/article/accessible-drag-and-drop)) | Drag must have a keyboard/pointer alternative; never colour-only | Card menu "Move to…", keyboard lift/move/drop, stage label + icon, live-region announcements |
| WCAG 2.2 ([W3C](https://www.w3.org/WAI/standards-guidelines/wcag/new-in-22/)) | New AA: 2.4.11 focus not obscured, 2.5.7 dragging alternatives, 2.5.8 target size 24×24; A: 3.2.6 consistent help, 3.3.7 redundant entry; AA: 3.3.8 accessible auth | AA conformance for every new surface; see §7.1 |
| Core Web Vitals 2026 | Good at p75: LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1 | Budgets in §7.2, enforced in CI |
| Human-in-the-loop AI ([AYDesign](https://www.aydesign.ai/blog/human-in-the-loop-ai-design-guide-2026), [925 Studios](https://www.925studios.co/blog/human-in-the-loop-ux-design)) | Diff approval, dry-run, confidence routing, suggest-don't-send; avoid approval fatigue | AI writes drafts/diffs; sending needs approval; low-confidence items are queued, not auto-sent |
| Data tables ([Tabulator](https://www.tabulator.info/blog/data-table-ui-design/), [Setproduct](https://www.setproduct.com/blog/data-table-ui-design)) | Bulk actions only on selection; show totals; active filters visible; actionable empty states | Table contract in §7.3 |
| Destructive actions ([BuiltUX](https://builtux.com/destructive-action-ux-confirmation-modals-vs-undo-2026/)) | Undo for reversible; modal only for irreversible/high-consequence | Undo toast for archive/delete-draft; typed confirmation for segment/campaign hard delete |
| RBAC ([Frontegg](https://frontegg.com/guides/role-based-access-control-best-practices), [DAR Design](https://dardesign.io/blog/multi-role-b2b-saas-ux-roles-permissions-flows)) | Least privilege, tenant boundaries, audit, "request access" | Capability-gated UI with request-access affordance; every denial audited |
| Email campaign practice ([Prospeo](https://prospeo.io/s/email-scheduling-best-practices), [Sender](https://www.sender.net/blog/best-practices-for-email-marketing/)) | Preview/test on mobile, segment ruthlessly, one A/B variable, pre-send buffer | Wizard requires preview + test; 30–60 min default buffer; A/B limited to one variable in v1 |
| Consent practice ([DesignRush](https://www.designrush.com/agency/digital-marketing/trends/email-marketing-compliance), [InboxArmy](https://www.inboxarmy.com/blog/email-marketing-laws-every-marketer-needs-to-know-in-2026/)) | Store consent language, timestamp, source URL, withdrawal status | Consent receipts shown per contact; sends blocked without a receipt; withdrawal recorded |

---

## 4. Users and jobs

| Role | Primary job | Default workspace |
|---|---|---|
| Owner / operator | "What needs me now?" | Home |
| Sales rep | Move deals, answer conversations | CRM / Inbox |
| Marketer | Build audience, send once, read results | Marketing |
| Analyst / manager | Pipeline and campaign performance | Insights |
| Administrator | Configure roles, channels, sending health | Settings |

Role-aware, not role-siloed: every role can reach every surface their
capabilities allow; Home differs by role. Hiding a control is not access
control — the API enforces the same capability. A denied user sees "Request
access" rather than an empty page.

---

## 5. Information architecture

Seven primary workspaces. Legacy routes redirect; deep links survive.

| Workspace | Sub-navigation (max 7) | Existing routes absorbed |
|---|---|---|
| **Home** | Today | — (new) |
| **CRM** | Inbox, Contacts, Companies, Deals, Tasks | `/crm`, `/calendar` (people-related), records groups |
| **Marketing** | Campaigns, Segments, Templates, Sending health, Social, Links | social/media-ops where marketing-owned |
| **Automation** | Workflows, Schedules, Sequences | `/workflows`, `/triggers`, `/schedule-manager` |
| **Content** | Docs, Media, Documents, Paper Store, Forms | `/docs`, `/media`, `/documents`, `/paper-store`, `/toolkits` |
| **Insights** | CRM overview, Pipeline, Campaigns, Attribution | `/analytics`, `/dashboards` |
| **Settings** | General, Toolkits, Teams, Tokens, Remote sites, Security, Diagnostics | `/settings`, `/teams`, `/org-teams`, `/token-manager`, `/remote-sites`, `/security-center`, `/operations`, `/diagnostics` |

Navigation rules:

1. A workspace shows at most seven sub-items; overflow becomes a tab or filter.
2. The active workspace and sub-item are visible at all times (2.4.8 Location).
3. The global "Help / Assistant" control sits in the same relative position on
   every page (3.2.6 Consistent Help).
4. No new top-level route without a review note and a workspace assignment.
5. Chat remains reachable in one click; `/chat` stays the default until Home
   ships, then Home becomes the default.
6. Non-CRM records groups (`/pm`, `/professions`, `/fnb`) are not deleted; they
   move under Content → Toolkits and keep their deep links.

---

## 6. Surface specifications

Each surface states its job, layout, required states, the standards applied and
acceptance criteria. "Done" means both hosts answer or the surface visibly says
"not available on this runtime".

### 6.1 Home — the queue

**Job:** answer "what needs me now?" in under five seconds.

- Cards: unread conversations, tasks due, campaigns awaiting approval, failed
  sends, deals without activity in N days, first-response SLA breaches.
- Each card shows a number, a one-line reason, and a deep link to the filtered
  surface. No charts on Home.
- Role-aware ordering: rep sees conversations and deals first; marketer sees
  campaigns and segments; admin sees sending health and failures.
- Empty state is a checklist, not a blank page: "connect a channel → import
  contacts → create a segment".

**Standards:** 5–7 KPIs with progressive disclosure
([pixxen](https://pixxen.com/blog/progressive-disclosure-saas/)); actionable
empty states.

**Acceptance:** one request loads the queue; every count equals its list
endpoint total; a read-only user sees the queue without action buttons.

### 6.2 Inbox — conversations

**Job:** respond to a customer on the channel they used, with context.

- Three-pane layout: thread list, conversation, contact context (stage, owner,
  open deals, last campaign, consent badges).
- Thread list filters: unassigned, mine, unread, channel, SLA due, tag.
- Thread actions: assign to me/user, status (open/pending/closed), snooze,
  internal note, tag. **One owner per thread** is enforced in the API.
- Reply composer sends through the existing channel tools; the pre-send gate,
  consent, DND, suppression, send window and WhatsApp 24-hour window apply
  unchanged. A blocked send shows the exact gate reason and the template path.
- SLA is computed on configured business hours, not wall-clock time.

**Standards:** shared-inbox practice (one owner, statuses, notes, SLA);
WCAG 2.2 AA; no second transport.

**Acceptance:** replying on a closed WhatsApp window shows
`whatsapp_window_closed` with an "send template" action; unread counts agree
across list, workspace badge and Home; a contract test fails if the reply path
constructs a transport directly.

### 6.3 Contact 360

**Job:** answer "who is this, where did they come from, what have we sent, what
is open?"

- Header: name, lifecycle stage, owner, lead score, consent badges, primary
  channel, last activity.
- Tabs: **Timeline**, **Details**, **Deals**, **Campaigns**, **Attribution**,
  **Notes/Tasks**.
- Timeline: vertical activity feed with per-type icons, relative timestamps,
  cursor pagination, type/channel/direction filters; loads the 194 sources.
- Details: edits exactly the fields the segment vocabulary reads, so the rule
  preview and the contact view cannot disagree (3.3.7 Redundant Entry —
  pre-fill what the system already knows).
- Attribution: first/last touch with UTM/click ids; "not captured" is distinct
  from "unknown source".
- Quick actions: log call/note, create deal, add to segment, send message.

**Standards:** 360° view and interaction tracking; visible provenance
([DesignStudio](https://www.designstudiouiux.com/blog/crm-ux-design-best-practices/)).

**Acceptance:** every timeline type renders with an icon and local time; a
read-only profile sees no write affordances; opening from Inbox preserves the
thread in a side panel.

### 6.4 Pipeline — deals

**Job:** see and move deals without a spreadsheet.

- Board by stage, with a list view for bulk edits. Cards show name, amount,
  owner, age in stage, next task.
- Drag is supported **and** every card has "Move to…" plus keyboard
  lift/move/drop; stage is conveyed by label and icon as well as colour.
- Moving a card writes `deal_stage`, appends stage history and fires the same
  hooks as the deal tool.
- Deal detail: amount, owner, stage history, lost reason, followers, activity.
- Filters: owner, stage, amount range, age, tag; active filters are always
  visible with a one-click clear.

**Standards:** WCAG 2.5.7 Dragging Movements; 2.5.8 Target Size; colour not the
only signal; data-table filter/total rules.

**Acceptance:** a keyboard-only user can move a card between every stage;
screen readers announce "Moved to Proposal"; totals reconcile with the list
endpoint.

### 6.5 Segments

**Job:** define an audience you can trust.

- Builder: all/any groups, closed field/operator vocabulary, max 3 groups and
  20 conditions per group, validation at entry.
- Preview panel: count, sample rows, `scanned`, `truncated`, and the rule hash.
  A bounded scan is never presented as a complete count.
- Save is refused with zero conditions; "everyone" must be an explicit,
  separate choice with a warning.
- Show which fields are available and where they come from (contact meta, deal
  stage, consent, recency) so the user is not guessing.

**Standards:** progressive disclosure; precise empty/partial states; consent
visibility before targeting.

**Acceptance:** preview always shows scanned/truncated; editing a segment does
not change an already-scheduled campaign's snapshot; a deleted segment leaves a
campaign with a clear "segment missing" state.

### 6.6 Campaigns

**Job:** send once to the right people and read the result.

Wizard steps:

1. **Basics** — name, segment.
2. **Channels & content** — channel checkboxes, subject/body or template;
   merge tags validated inline.
3. **Audience** — snapshot preview (count, sample, excluded by consent/DND),
   with the reason breakdown.
4. **Test** — send a test to self; mobile and desktop preview; link check.
5. **Schedule** — date/time, default 30–60 min buffer, timezone shown.
6. **Confirm** — summary with audience count, channels, gate status.

Campaign detail: status, snapshot (rule hash, count, taken time), per-channel
sent/failed/skipped/deferred, capped result list, and a "why skipped" breakdown.
A/B testing in v1 changes one variable only (subject or content), never both.

**Standards:** preview/test before send; segmentation; pre-send buffer; approval
before send; dry-run before schedule.

**Acceptance:** schedule is disabled with a reason when the runner is absent;
outcomes sum to planned + deferred; pausing/cancelling is a state transition,
never a bespoke flag.

### 6.7 Insights

**Job:** answer "is it working?" without exporting to a spreadsheet.

- CRM overview: pipeline value by stage, new contacts, response time, campaign
  performance, attribution source mix, speed-to-lead.
- Every chart has a table equivalent and a date-range control; no chart-only
  data.
- Numbers reconcile with the list endpoints; a contract test asserts the
  reconciliation.

**Standards:** 5–7 headline KPIs; progressive disclosure; accessible charts
(pattern + labels, not colour alone).

### 6.8 Settings, roles and audit

- Role editor with least-privilege defaults, tenant-scoped roles, and an
  "effective permissions" preview before save.
- Every denial is audited; every write is attributed to a user and a request id.
- "Request access" from any gated surface creates a task for the admin.
- Destructive settings changes require typed confirmation and show impact.

**Standards:** RBAC practice; audit history; no hidden privilege escalation.

---

## 7. Cross-cutting interaction standards

### 7.1 Accessibility — WCAG 2.2 AA

| Criterion | Our implementation |
|---|---|
| 2.4.11 Focus Not Obscured (Minimum, AA) | Sticky headers/footers reserve focus room; drawers trap and restore focus |
| 2.5.7 Dragging Movements (AA) | Every drag action has a single-pointer alternative ("Move to…") and a keyboard path |
| 2.5.8 Target Size (Minimum, AA) | Interactive targets ≥ 24×24 CSS px, or 24 px spacing |
| 3.2.6 Consistent Help (A) | Assistant/help control in a fixed relative position on every surface |
| 3.3.7 Redundant Entry (A) | Contact/deal/segment forms pre-fill known values; wizard steps do not ask twice |
| 3.3.8 Accessible Authentication (Minimum, AA) | Password-manager friendly; no puzzle-only login; magic-link path exists |

Also enforced: visible focus, 4.5:1 text contrast, labels for every input,
error text tied to the field, live-region announcements for async results,
`prefers-reduced-motion`, and no colour-only status.

**Gate:** axe-core in component tests; manual keyboard and screen-reader pass
for Inbox, Contact 360 and Pipeline before each phase ships.

### 7.2 Performance budgets

Measured at p75 on a mid-tier device and a throttled network:

| Metric | Good | Our budget | Alert |
|---|---|---|---|
| LCP | ≤ 2.5 s | ≤ 2.0 s | > 2.0 s |
| INP | ≤ 200 ms | ≤ 160 ms | > 160 ms |
| CLS | ≤ 0.1 | ≤ 0.08 | > 0.08 |

- Route-level code splitting already exists; new surfaces stay lazy.
- Initial SPA JS budget: no single surface adds > 60 KB gzip to the initial
  bundle; heavy editors (segment builder, wizard) are lazy chunks.
- Skeletons reserve layout space (CLS); lists virtualise above 200 rows.
- A filtered list must respond in < 100 ms locally; server p95 < 500 ms for
  list endpoints.

### 7.3 Data table contract

Every table surface (Contacts, Companies, Deals list, Campaign results):

- Total count always visible; pagination or virtualised scroll, never an
  unlabelled infinite list.
- Active filters and search are visible as removable chips with "Clear all".
- Bulk actions appear only when rows are selected; selection count is shown.
- Column sorting is keyboard operable and announced.
- Empty states are actionable: clear filters, add first record, import.
- Loading, partial (truncated) and error states are distinct.
- Row actions are reachable by keyboard and do not rely on hover only.

### 7.4 Destructive actions and undo

- Reversible actions (archive, remove tag, pause campaign) → immediate action
  plus an **Undo** toast that pauses on hover/focus and stays long enough to
  reach (≥ 7 s).
- Irreversible/high-consequence actions (hard-delete segment, cancel a running
  campaign with sends in flight) → modal that names the impact and requires an
  explicit confirmation; typed confirmation for bulk deletes.
- No routine confirmation dialogs; they are clicked through.

### 7.5 Forms and validation

- Validate at the field on blur; summarise at submit; never clear input on error.
- Merge tags and links are validated before step advance.
- Required fields are minimal; optional advanced fields are collapsed.
- Errors identify the field and the fix, in plain language.
- Autosave drafts for campaign and segment builders; explicit "saved at" state.

### 7.6 Notifications

- One toast stack, one corner, max three visible; auto-dismiss pauses on
  hover/focus; assertive announcements only for errors.
- Background failures (campaign send, import) surface in Home and the surface,
  not only as a transient toast.
- Every notification has a destination (open the record/campaign).

### 7.7 AI interactions

- **Suggest, don't send.** AI produces drafts, summaries, scores and diffs.
  Sending, publishing, deleting and role changes require a human action.
- **Visible payload.** An approval shows the exact content, audience and channel
  being approved — never "approve action".
- **Dry-run first.** Bulk or destructive AI actions return the planned changes
  before applying them.
- **Confidence routing.** Low-confidence extractions go to a review queue
  instead of being auto-applied; the threshold is configurable per tool.
- **Provenance.** Every AI-generated field shows its source (message, document,
  model) and a regenerate control.
- **No approval fatigue.** Batch approvals group by risk; high-confidence,
  low-risk items can be auto-applied only when the tenant opts in.

### 7.8 Privacy, consent and audit

- Consent receipts are visible on Contact 360: channel, status, timestamp,
  source URL and the exact language shown (where captured).
- A send without a receipt is blocked; the UI explains which receipt is missing
  and how to record it.
- Withdrawal is a first-class action and immediately visible in the timeline.
- PII is minimised in list payloads; exports are audited.
- Every write records actor, tenant, request id, before/after summary.

### 7.9 Internationalisation and time

- All UI strings translatable; no concatenated sentences.
- Dates and numbers use the site locale; relative times are paired with an
  absolute value in a tooltip/`title`.
- Store UTC; display in the user/site timezone; show the timezone next to
  scheduled sends.
- RTL-safe layout: logical CSS properties, mirrored icons where direction
  matters.

### 7.10 Multi-tenant and RBAC

- Tenant resolution happens before any query; a missing tenant fails closed.
- Roles are tenant-scoped; system roles are immutable; custom roles show an
  effective-permission preview.
- Tests assert cross-tenant isolation for segments, campaigns, contacts and
  conversations using identical slugs across two tenants.
- "Request access" is available wherever a capability is missing; the request
  creates an auditable task.

---

## 8. Design system and visual language

- Use the existing NDS tokens (`--nvoos-*`) for colour, spacing, radius and
  typography; no raw hex in feature code.
- Density: comfortable by default, compact toggle for tables; persist per user.
- Dark mode uses the same semantic tokens; no component-level colour overrides.
- Status is always label + icon + colour (colour-blind safe).
- Motion: 150–200 ms for drawers/popovers; respect `prefers-reduced-motion`.
- Every new component is added to the shared component inventory with states
  (default, hover, focus, disabled, loading, error, empty).

---

## 9. Architecture and contracts

1. **One endpoint key: `crm`.** Wired in the five existing points:
   `spa-v2/src/api/config.ts`, the PHP emitter
   `class-wp-mcp-ai-pro-spa-config.php`, both `runtime-config.ts` files,
   `contracts/console-endpoints.json`, `EndpointCapabilities` and the WP twin.
2. Resource routes:
   - `crm/contacts`, `crm/contacts/{id}/timeline`, `crm/attribution/{id}`
   - `crm/companies`, `crm/deals`, `crm/deals/{id}/stage`
   - `crm/conversations`, `crm/conversations/{id}/messages`
   - `crm/segments`, `crm/segments/{id}/preview`
   - `crm/campaigns`, `crm/campaigns/{id}/transition`,
     `crm/campaigns/{id}/performance`
   - `crm/overview`
3. Envelopes: list responses return `items` + `total` + `has_more`; errors use
   the existing taxonomy (`validation_failed`, `forbidden`, `not_found`,
   `conflict`, `rate_limited`) with field-level detail.
4. Writes are idempotent where a retry is plausible (transition, stage move)
   via an `Idempotency-Key` header; reads may be cached, writes never.
5. No new send path: inbox and campaign sends call the existing channel tools.
6. Capability metadata ships with each surface so the console can render
   "not available on this runtime" instead of an empty list.

---

## 10. Host matrix

| Surface | Base | Pro (WordPress) | Laravel runtime | Console |
|---|---|---|---|---|
| Home queue | — | aggregate over message log, activities, campaigns | `crm/overview` native | reads active host |
| Inbox | — | message log + channel threads | conversations read model | same components |
| Contact 360 | — | 194 timeline sources + attribution meta | `CrmTimelineSource`, attribution tables | same tabs |
| Contacts/Companies | — | CPTs + tools | models + adapter | same table/detail |
| Pipeline | — | deal CPT + stage history | deals model + migration | same board |
| Segments | — | option-backed store | `NvoosCrmSegment` + adapter | same builder |
| Campaigns | — | CPT + core tools + runner | `NvoosCrmCampaign` + queued job | same wizard |
| Insights | — | aggregate queries | aggregate queries | same charts |
| Settings/RBAC | — | existing settings + teams | existing | same |

Base intentionally ships no CRM surface: the engine contracts live in
`lib/core`, the stores and tools are Pro. A Base-only install keeps chat,
assistants, tools and settings; CRM surfaces report unavailable.

---

## 11. Metrics and instrumentation

Product events (privacy-safe, no message bodies):

- `crm_inbox_opened`, `crm_thread_replied`, `crm_first_response_seconds`
- `crm_contact_viewed`, `crm_timeline_filtered`, `crm_attribution_viewed`
- `crm_segment_previewed` (count, scanned, truncated), `crm_segment_saved`
- `crm_campaign_created`, `crm_campaign_scheduled`, `crm_campaign_sent`,
  `crm_campaign_result_viewed`
- `crm_deal_moved` (from, to, source: drag|menu|keyboard)

Targets:

| Metric | Target |
|---|---|
| Time to first campaign | < 10 minutes, no tool schema |
| Segment preview honesty | 100% show scanned/truncated when bounded |
| Send outcome coverage | every attempted send has an outcome |
| Attribution coverage | ≥ 80% of new leads have a first touch |
| Inbox first response | measured, visible, per-tenant target |
| Accessibility | 0 critical axe violations on shipped surfaces |
| Performance | p75 within §7.2 budgets |

---

## 12. Delivery plan

Detailed phases, files, gates and effort are in the
[implementation plan](195-crm-surface-parity-implementation-plan.md). Summary:

| Phase | Deliverable | Depends on |
|---|---|---|
| S0 | 7-workspace IA, route redirects, `crm` endpoint key | — |
| S1 | Contacts, Companies, Deals list + board | S0 |
| S2 | Contact 360 (timeline, attribution, details) | S1; 194 P0-A |
| S3 | Inbox with gated replies | S2 |
| S4 | Segment builder + campaign wizard + results | 194 campaign runner |
| S5 | Laravel parity; readiness flips | 194 Laravel adapters |
| S6 | Home queue + Insights | S1–S5 |

Every phase gate includes: unit/contract tests, axe, keyboard pass, performance
budget check, and both-host verification or an explicit unavailability flag.

---

## 13. Non-goals

| Non-goal | Reason |
|---|---|
| Pixel/screen parity with GHL | IP/design risk, no user value |
| Funnel/website builder | WordPress + Elementor + Astro Forge are the differentiator |
| Voice AI telephony | Carrier/compliance obligations; integrate later |
| Ad manager, affiliate manager | Different business lines |
| Memberships/courses | Different product |
| Phone-number provisioning | Carrier relationship; out of scope |
| GHL snapshot import | Blueprints/portability already solve it |
| A second workflow engine | 194 extends `lib/core/Application/Workflow` |
| Native mobile app | Until the web loop is complete |

---

## 14. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Surface sprawl returns | 7-workspace cap; route review note; sub-nav limit |
| Console ships before Laravel data | Host matrix is a release gate; capability flag defaults to unavailable |
| Approval fatigue in AI flows | Confidence routing + batching + auto-apply opt-in for low-risk |
| Accessibility regressions | axe in CI; manual keyboard/SR pass per phase |
| Performance regressions | Budgets in CI; lazy chunks; virtualised lists |
| Duplicate send paths | Replies/sends call existing tools; contract test forbids new transports |
| Segment previews mislead | `scanned/truncated` mandatory in UI and API |
| Tenant leakage | Tenant resolver before query; cross-tenant tests with identical slugs |
| Scope creep into GHL business lines | §13 is a written non-goal list; new items need a new proposal |

---

## 15. Appendix A — Standards checklist

Use this per surface before marking it done.

- [ ] WCAG 2.2 AA: focus visible and not obscured (2.4.11), drag alternative
      (2.5.7), 24×24 targets (2.5.8), consistent help (3.2.6), no redundant
      entry (3.3.7), accessible auth (3.3.8).
- [ ] Keyboard-only path for every primary action; focus restored after drawers.
- [ ] Screen-reader announcements for async results and board moves.
- [ ] No colour-only status; label + icon + colour.
- [ ] Empty, loading, partial, error and "not available" states designed.
- [ ] Active filters visible with clear-all; totals shown.
- [ ] Destructive action uses undo or typed confirmation according to §7.4.
- [ ] Forms validate inline, keep input on error, and pre-fill known values.
- [ ] Consent receipt visible before any send; blocked send names the reason.
- [ ] AI content is a draft/diff with provenance and an explicit approval.
- [ ] Timezone shown for scheduled sends; UTC stored, local displayed.
- [ ] Strings translatable; no concatenation; RTL-safe layout.
- [ ] Capability-gated with "request access"; denial audited.
- [ ] p75 budgets met; no surface adds > 60 KB gzip to the initial bundle.
- [ ] Both hosts answer, or the surface reports unavailable from capability data.
- [ ] Counts reconcile with list endpoints (contract test).

## 16. Appendix B — Component inventory (new)

| Component | Used by | Required states |
|---|---|---|
| `WorkspaceNav` | shell | default, collapsed, active, overflow |
| `DataTable` | contacts, companies, deals list, results | loading, empty, filtered-empty, error, selected, partial |
| `FilterBar` | all tables | default, active chips, overflow |
| `KanbanBoard` | pipeline | drag, keyboard move, disabled, empty column |
| `TimelineList` | contact 360 | loading, empty, paged, filtered, error |
| `ThreadList` / `ThreadView` | inbox | unread, assigned, SLA due, blocked send |
| `ContactHeader` | contact 360, inbox | consent badges, missing data |
| `SegmentBuilder` | segments | valid, invalid, previewing, partial scan |
| `AudiencePreview` | segments, campaigns | loading, count, excluded breakdown, truncated |
| `CampaignWizard` | campaigns | step valid/invalid, test sent, scheduled, blocked |
| `CampaignResults` | campaign detail | progress, completed, failed, skipped reasons |
| `UndoToast` | destructive actions | visible, hover-paused, actioned |
| `ConfirmDialog` | irreversible actions | typed confirmation, impact summary |
| `EmptyState` | all | actionable next step |
| `CapabilityNotice` | all | unavailable, request access |

## 17. Appendix C — References

- HighLevel MCP supported features (3 Dec 2026):
  https://help.gohighlevel.com/support/solutions/articles/155000009917-highlevel-mcp-supported-features-and-capabilities
- HighLevel API documentation: https://marketplace.gohighlevel.com/docs/
- WCAG 2.2 (W3C): https://www.w3.org/TR/WCAG22/ and
  https://www.w3.org/WAI/standards-guidelines/wcag/new-in-22/
- Core Web Vitals thresholds:
  https://www.pagespeedmatters.com/resources/guides/complete-core-web-vitals-guide
- SaaS IA guidance:
  https://whatifdesign.co/feeds/blog/saassolar-branding-ui-guidelines
- CRM UX practice: https://www.aufaitux.com/blog/crm-ux-design-best-practices/
- Shared inbox practice: https://www.serif.ai/guides/shared-inbox-best-practices
- Kanban accessibility: https://www.saasui.design/blog/saas-kanban-board-ux-patterns
- Data table practice: https://www.tabulator.info/blog/data-table-ui-design/
- Destructive actions: https://builtux.com/destructive-action-ux-confirmation-modals-vs-undo-2026/
- RBAC practice: https://frontegg.com/guides/role-based-access-control-best-practices
- HITL AI patterns: https://www.aydesign.ai/blog/human-in-the-loop-ai-design-guide-2026
- Email scheduling/campaign practice:
  https://prospeo.io/s/email-scheduling-best-practices
- Consent records: https://www.designrush.com/agency/digital-marketing/trends/email-marketing-compliance
