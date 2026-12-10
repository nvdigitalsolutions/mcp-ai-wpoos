# Proposal 195 — CRM Surface Parity and Console Workspaces

> Adopt GoHighLevel's *jobs*, not its UI. Build the CRM operating loop across
> Base, Pro, the Laravel runtime and the console.

- **Status:** Proposed
- **Date:** 2026-12-10
- **Depends on:** [Proposal 194](194-crm-communications-intelligence-proposal.md) (P0-A timeline, P0-C segments/campaigns, P0-D attribution, P1-E pipeline facts)
- **Research:** [195 research](195-crm-surface-parity-research.md)
- **Plan:** [195 implementation plan](195-crm-surface-parity-implementation-plan.md)

## 1. Decision

**Yes to surface parity. No to UI parity.**

- We will cover the *jobs* GHL exposes in its CRM operating loop:
  conversation → contact → opportunity → campaign → result.
- We will **not** clone GHL screens, menus, trade dress or funnel-builder
  behaviour. Parity is measured by task completion, not visual resemblance.
- We will apply a **7-workspace IA** (below) rather than GHL's 16-menu density,
  consistent with 2026 guidance for 5–7 primary sections.
- Every surface must declare which host owns its data. A page that silently
  returns empty on the Laravel runtime is not delivered.

## 2. Why now

1. Proposal 194 supplies the contracts the loop needs (timeline sources,
   attribution, segments/campaigns, channel windows, pre-send gate).
2. The console already has the shell, routing, token bridge and 33 feature
   islands; adding a CRM workspace is composition, not a new app.
3. The Laravel runtime has no CRM model at all. Building the console first
   would hide that gap; the plan builds the data model in parallel.

## 3. Target information architecture

Seven primary workspaces, each with a single dominant job:

| Workspace | Job | Primary surfaces |
|---|---|---|
| **Home** | "What needs me now?" | Today queue: unread conversations, tasks due, campaigns needing approval, failed sends |
| **CRM** | "Who is this and what is happening?" | Contacts, Companies, Deals (board + list), Inbox, Contact 360 |
| **Marketing** | "Reach the right people once." | Campaigns, Segments, Templates, Sending health, Social calendar, Trigger links |
| **Automation** | "What should run without me?" | Workflows, Schedules, Sequences |
| **Content** | "Publish and store knowledge." | Docs, Media, Documents, Paper Store, Forms/Surveys (when present) |
| **Insights** | "Is it working?" | CRM dashboard, Pipeline, Campaign performance, Attribution, existing analytics |
| **Settings** | "Configure the estate." | Existing settings, toolkits, teams, tokens, remote sites, security |

Rules:

- The existing 35 routes are **regrouped**, not deleted. Each workspace owns a
  sub-navigation; deep links keep working.
- Home is the default landing surface once it exists; `/chat` remains one click
  away and stays the default until Home ships.
- No workspace may exceed seven sub-items. Overflow becomes a tab or a filter.

## 4. The operating loop and its surfaces

### 4.1 Inbox (CRM)

- Unified thread list across email, SMS, WhatsApp and chat channels, newest
  first, unread and assigned filters.
- Thread view shows contact context (stage, score, open deals, last campaign)
  beside the messages.
- Reply sends through the **existing** channel tools, so the pre-send gate,
  consent, DND, suppression and the WhatsApp window apply unchanged.
- Assignment, snooze, SLA age and "first response due" are metadata on the
  thread, not a second messaging system.

**Acceptance:** an operator can find an unread thread, see who the contact is,
reply on the same channel, and the send is gated and logged.

### 4.2 Contact 360 (CRM)

- Tabs: Timeline, Details, Deals, Campaigns, Attribution, Notes/Tasks.
- Timeline composes the 194 sources (activities, messages, channel threads,
  sequence events, stage history, consent, campaign sends).
- Attribution shows first/last touch with the captured UTM/click ids.
- Details edits the fields the segment vocabulary reads, so the rule preview
  and the contact view cannot disagree.

**Acceptance:** opening a contact answers "where did they come from, what have
we sent, what changed, what is open" without leaving the page.

### 4.3 Pipeline (CRM)

- Board by stage with drag-to-move, plus a list view for bulk edits.
- Deal detail shows amount, owner, stage history, lost reason and followers.
- Lost reasons and followers are 194 P1-E fields; the board is the surface.

**Acceptance:** moving a card writes `deal_stage`, appends stage history, and
fires the same hooks the tool path fires.

### 4.4 Campaigns and Segments (Marketing)

- Segment builder: all/any groups, the closed field/operator vocabulary,
  preview with count, sample and `scanned/truncated` honesty.
- Campaign wizard: name → segment → channels and content → audience preview →
  schedule → confirm. Publish is guarded; draft by default.
- Campaign detail: status, audience snapshot (rule hash, count, taken time),
  per-channel sent/failed/skipped/deferred, and the capped result list.
- Sending health: domain readiness, warmup and gate blocks, linking to the
  existing deliverability tools.

**Acceptance:** a user can build a segment, preview it, create a campaign,
schedule it, and read its results without touching a tool schema.

### 4.5 Home and Insights

- Home is a queue, not a chart wall: unread conversations, tasks due, campaigns
  awaiting approval, failed sends, deals without activity in N days.
- Insights adds pipeline value by stage, campaign performance, attribution
  source mix and speed-to-lead to the existing analytics page.

### 4.6 What stays as-is

- Chat, assistants, tools, workflows, schedules, media, docs, documents, paper
  store, toolkits, security, operations and diagnostics keep their current
  pages; they move under the new workspaces.
- WordPress/Elementor/Astro remain the site-building story. We do not add a
  funnel builder.

## 5. Host matrix

| Surface | Base | Pro (WordPress) | Laravel runtime | Console |
|---|---|---|---|---|
| Inbox thread list | — | message log + channel threads | needs a conversations read model (194 Laravel slice) | reads the active host |
| Contact 360 timeline | — | 194 timeline sources | `CrmTimelineSource` adapter (194 P0-A) | same component |
| Contact fields / segments | — | option-backed segment store | `NvoosCrmSegment` model + adapter | same rule builder |
| Campaigns | — | CPT + core tools (194 P0-C) | `NvoosCrmCampaign` model + adapter | same wizard |
| Campaign runner | — | Action Scheduler batches | queued job | no direct send |
| Attribution | — | contact meta | contact/attribution tables | same tab |
| Pipeline board | — | deal CPT + stage history | deals table + stage history | same board |

**Rule:** the console talks to one `crm` endpoint key. The host decides whether
that resolves to WordPress REST or Laravel controllers; the UI never branches on
host except through the existing runtime config.

## 6. Contract changes

1. One console endpoint key, `crm`, wired in the five existing places:
   `spa-v2/src/api/config.ts`, the PHP emitter
   `class-wp-mcp-ai-pro-spa-config.php`, both `runtime-config.ts` files
   (Complete Console and standalone), `contracts/console-endpoints.json`,
   `EndpointCapabilities`, and the WP twin.
2. Resource routes under that key:
   - `crm/contacts`, `crm/contacts/{id}/timeline`
   - `crm/companies`, `crm/deals`, `crm/deals/{id}/stage`
   - `crm/conversations`, `crm/conversations/{id}/messages`
   - `crm/segments`, `crm/segments/{id}/preview`
   - `crm/campaigns`, `crm/campaigns/{id}/transition`, `crm/campaigns/{id}/performance`
   - `crm/attribution/{contactId}`
3. Every list response uses the existing collection envelope; every write is
   capability-checked and audited. Reads may be cached; writes may not.
4. No new send path. Inbox and campaign sends call the existing channel tools.

## 7. Non-goals

| Non-goal | Reason |
|---|---|
| Pixel/screen parity with GHL | IP/design risk; no user value |
| Funnel/website builder | WordPress + Elementor + Astro Forge are the differentiator |
| Voice AI telephony, ad manager, affiliate manager, memberships, phone-number provisioning | Different business lines; integrate later if a customer requires it |
| GHL snapshot import | Blueprints/portability already solve the job with an open format |
| A second workflow engine | Proposal 194 extends `lib/core/Application/Workflow` |
| Role-split mobile app | Out of scope until the web loop is complete |

## 8. Success metrics

| Metric | Target |
|---|---|
| Time to first campaign (new site) | < 10 minutes, no tool schema |
| Inbox first response (median) | measured and visible; target set per tenant |
| Segment preview honesty | 100% of previews show scanned/truncated when bounded |
| Campaign result coverage | every attempted send has a recorded outcome |
| Attribution coverage | ≥ 80% of new leads have a first touch |
| Laravel parity | every CRM surface returns data on both hosts or is explicitly flagged |

## 9. Risks and mitigations

| Risk | Mitigation |
|---|---|
| Surface sprawl returns | 7-workspace cap, sub-nav limit, review gate on new routes |
| Console ships before Laravel data exists | Host matrix is a release checklist; no surface is "done" until both hosts answer |
| Duplicate send paths | Inbox and campaigns call the existing tools; a contract test fails if a new sender appears |
| Segment previews mislead | `scanned/truncated` is mandatory in the UI and the API |
| Multi-tenant leakage | every query goes through the existing tenant resolver; tests assert isolation |
| Scope creep into GHL business lines | §7 is a written non-goal list; new items need a new proposal |

## 10. Relationship to Proposal 194

194 is the engine: timeline, attribution, segments, campaigns, gate, windows,
pipeline facts. 195 is the cockpit. 194 can ship without 195 (tools and MCP
work); 195 must not ship a surface whose 194 dependency is not ready. The
implementation plan sequences the two accordingly.
