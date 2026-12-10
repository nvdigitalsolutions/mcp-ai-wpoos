# CRM Surface Parity with GoHighLevel — Research

> Proposal 195 research. What GoHighLevel actually exposes, what 2026 UX
> standards say, what NV oOS already has, and what is genuinely missing.

- **Status:** Research complete
- **Date:** 2026-12-10
- **Related:** [Proposal 194](194-crm-communications-intelligence-proposal.md) (CRM communications intelligence), [Implementation plan 195](195-crm-surface-parity-implementation-plan.md)

## 1. Question

GoHighLevel (GHL) publishes documentation and SDKs, not product source. Is
"UI/page parity" with GHL a sound goal for NV oOS, and which surfaces are we
actually missing across Base, Pro, the Laravel runtime and the console?

## 2. Method

1. Read GHL's own published capability map — the **HighLevel MCP supported
   features** article (modified 3 Dec 2026), which enumerates their menu
   structure and operations — plus the HighLevel API v2 documentation index.
2. Reviewed 2026 SaaS/CRM information-architecture guidance.
3. Inventoried this repository: the console router and feature folders, the
   Laravel API routes and models, the toolkit manifests, and the Pro tool map.

Claims about GHL below come from their published documentation; claims about
NV oOS are file-verified and named in §5.

## 3. What GoHighLevel's surface actually is

GHL's MCP reference organises every operation under the same menus a user sees.
That makes it a reliable public map of their product surface:

| Menu | Jobs the surface supports |
|---|---|
| **Conversations** | Search/manage threads, send/schedule messages, attachments, call recordings and transcripts, typing indicators |
| **Calendars** | Calendars and groups, appointments, notes/notifications, availability and blocked time, resources, services and service bookings |
| **Contacts** | Contact CRUD and duplicate lookup, tags, tasks, followers, business assignment, campaign/workflow enrolment, contact appointments |
| **Contact Notes** | Note CRUD, titles/colours, pinning |
| **Companies** | Company CRUD, contact↔company relationships |
| **Opportunities** | Opportunity CRUD/upsert, pipelines, statuses, lost reasons, followers |
| **Payments** | Invoices, estimates, templates, manual payments; orders, subscriptions, coupons, transactions, providers; products, inventory, reviews; store settings, shipping |
| **Documents & Contracts** | Proposals, documents for signature |
| **AI Agents** | Voice AI agents and call history; knowledge bases (crawl/train/FAQs); Agent Studio |
| **Marketing** | Social planner (accounts, publishing, queues, reporting); email marketing (templates, campaigns and A/B, validation/test sends, audiences/Smart Lists/segments, scheduling, reporting, sending domains); email verification; ad manager; affiliate manager; brand boards; trigger links; countdown timers |
| **Automation** | Workflow discovery, definitions, create/validate/update/publish/delete, execution logs and step stats; campaigns list |
| **Sites** | Funnels/websites and redirects; blogs; forms; surveys; chat widgets |
| **Memberships** | Courses, enrolment, progress |
| **Media Storage** | Files/folders, bulk actions, trash |
| **Projects** | Project organisation, recurring tasks |
| **Client Portal** | Portal apps from templates |
| **Settings** | Sub-accounts, CRM settings (channels, custom values, tags, templates, timezone), tasks, custom fields, custom objects and fields, associations, staff, phone numbers and pools, wallets/billing |

Three structural observations:

1. **The product is organised as an operating loop**, not a feature list:
   *conversation → contact → opportunity → campaign → report*. Every menu feeds
   that loop.
2. **"Campaigns" and "workflows" are different things.** GHL's email campaigns
   are one-off bulk sends with A/B, audiences and scheduling; workflows are
   ongoing automations. Proposal 194 already adopts the same distinction.
3. **Snapshots are packaging, not a surface.** GHL snapshots bundle funnels,
   workflows, calendars, forms, custom fields and templates for a new
   sub-account. Our equivalent is the blueprint/portability system, not a page.

## 4. What 2026 standards say

- **Primary navigation should be small and task-oriented.** Current SaaS IA
  guidance recommends 5–7 primary sections, grouped by the job a user is doing,
  with one meaningful action per screen rather than one screen per entity
  ([SaaS UI/UX guide 2026](https://whatifdesign.co/feeds/blog/saassolar-branding-ui-guidelines), [SaaS UX best practices](https://mouseflow.com/blog/saas-ux-design-best-practices/)).
- **CRM interfaces are increasingly role-split** (rep workspace vs manager
  reporting), with progressive disclosure instead of exposing every field at
  once ([CRM UI/UX best practices 2026](https://www.aufaitux.com/blog/crm-ux-design-best-practices/)).
- **Email marketing UX separates one-off campaigns from automations**, and
  makes audiences, validation, test sends and reporting first-class steps
  rather than tabs buried in a settings page ([GHL email marketing surface](https://help.gohighlevel.com/support/solutions/articles/155000009917-highlevel-mcp-supported-features-and-capabilities)).
- **Deliverability is a surface, not a setting.** Sending domains, verification
  and reputation belong in the campaign flow; Proposal 194 already implements
  the underlying gate and readiness tools.

The implication is not "copy GHL's menu". It is: **use the same jobs, then apply
a smaller, task-oriented IA and our own visual language.**

## 5. Verified inventory of NV oOS

### 5.1 Console (`addons/pro/assets/spa-v2`)

`src/router.tsx` registers 35 routes. The CRM routes are generic entity
browsers:

```text
/crm, /pm, /professions, /calendar, /fnb  →  RecordsPage group="…"
```

`RecordsPage` is a schema-driven table/detail browser
(`GET /mcp-ai-pro/v1/records/schema`). There is **no CRM workspace**: no unified
inbox, no contact 360, no pipeline board, no campaign or segment page, no
attribution report. The 33 feature folders cover chat, tools, assistants,
workflows, analytics, docs, media, documents, approvals, teams, toolkits,
schedules, security and operations — not CRM operations.

### 5.2 Pro toolkits

`addons/pro/includes/toolkits/manifests/crm.json` declares
`screens: ["settings"]` and tab labels for qualification, routing, consent,
integrations, hygiene, Upwork, LinkedIn, sourcing, results and operations. The
tooling is broad (contacts, leads, deals, companies, tickets, customers,
sequences, timeline, attribution, segments and campaigns from Proposal 194),
but the console surface is a table plus a settings screen.

### 5.3 Laravel runtime

`docker/laravel/app-skeleton/routes/api.php` has **no CRM routes**. The
`app/Http/Controllers/Pro` directory has records, dashboards, toolkits,
schedules, presets and workflows controllers, but no `Crm` namespace, and there
are no lead/deal/company models. CRM data is currently only reachable through
the WordPress proxy (`WpContentController`). This is the largest parity gap: the
console hides it, but the moment a customer runs the Laravel runtime, CRM
surfaces have no native source.

### 5.4 Base + Pro coverage compared with GHL

| GHL area | NV oOS today | Verdict |
|---|---|---|
| Conversations / inbox | Chat channels, message log, inbound triage, AI chat. No human unified inbox surface. | **Thin surface** |
| Calendars / booking | Calendar-booking toolkit, Google Calendar tools, `/calendar` generic records. No calendar workspace. | **Thin surface** |
| Contacts / notes / tasks / followers | Contact + lead CRUD tools, generic records page. Notes/tasks/followers are partial and have no surface. | **Partial** |
| Companies | Company CPT + tools + records page. | **Have** |
| Opportunities / pipelines | Deal CPT, stage history, analytics tools. No board UI, no lost reasons/followers. | **Thin surface** |
| Payments / invoices / products | WooCommerce tools, invoice/document generation, commerce toolkit. | **Partial (Woo-native)** |
| AI agents / knowledge | Assistants, tools, knowledge graph, OKF, docs hub, vector stores, agent memory. | **Strong** |
| Social planner | Social publishing tools, media studio, design skills. No calendar surface. | **Partial** |
| Email marketing | Sequences, pre-send gate, deliverability, segments and campaign records (194). Campaign runner and campaign UI pending. | **Partial** |
| Email verification | `verify_lead_email`, deliverability toolkit. | **Have (tool)** |
| Ads manager | None. | **Deliberate non-goal** |
| Affiliate manager | None. | **Deliberate non-goal** |
| Brand boards | Brand-kit skill and assets, no surface. | **Partial** |
| Trigger links | Tracked link resolver. | **Have (tool)** |
| Countdown timers | None. | **Low-value gap** |
| Workflows / automation | Workflow builder, triggers, schedule manager, Pro workflow engine. | **Strong** |
| Sites / funnels / blogs | WordPress, Elementor, Astro Forge, forms-core, docs hub. Funnels-as-a-builder is not our model. | **Differentiated, not missing** |
| Forms / surveys | forms-core, JetFormBuilder, Elementor forms. No survey builder surface. | **Partial** |
| Chat widgets | Chat shortcode and Elementor widget. | **Have (embed)** |
| Memberships / courses | None. | **Deliberate non-goal** |
| Media storage | Media studio, media ops, WordPress media. | **Strong** |
| Projects | Project-management toolkit, records. No project workspace. | **Partial** |
| Client portal | Embedded island pattern, remote sites. No portal app builder. | **Partial** |
| Settings / staff / fields / objects | Settings, teams, token manager, remote sites, JetEngine CCT, records schema. Associations and custom objects are partial (194 P2-B). | **Strong** |
| Phone numbers / provisioning | Twilio/WhatsApp tools via configured numbers. No provisioning. | **Deliberate non-goal** |

## 6. The actual gaps, ranked

1. **No CRM operating loop in the console.** The loop is the product. Today a
   user can browse tables but cannot go from a conversation to the contact to
   the deal to the campaign to the result in one workspace.
2. **No Laravel CRM data model.** Every CRM surface is WordPress-only; the
   Laravel runtime cannot serve the console natively. This blocks parity more
   than any missing page.
3. **Marketing has tools but no workspace.** Segments and campaigns exist as
   tools and a generic record; there is no builder, wizard, preview, send
   progress or performance view.
4. **Inbox is AI-first, not human-first.** There is no operator queue with
   assignment, SLA and reply-in-context.
5. **Contact 360 is thin.** Timeline and attribution tools exist (194 P0-A/P0-D)
   but no surface composes them.
6. **Pipeline is a table, not a board.** Lost reasons, followers and
   speed-to-lead are 194 P1-E work with no UI.

## 7. What not to copy

- **GHL's menu count and density.** Mirroring 16 menus would contradict the
  5–7-section guidance and bury our strongest surfaces.
- **Funnels/websites as a builder.** Our differentiation is WordPress +
  Elementor + Astro Forge. Rebuilding a funnel builder is duplicate work.
- **Voice telephony, ad manager, affiliate manager, memberships, phone-number
  provisioning.** Different business lines with carrier/ad-network/compliance
  obligations. They should be integrations, not core surfaces.
- **Snapshots as a brand.** Blueprints and portability already solve the same
  job with an open format.

## 8. Conclusion

The user's instinct is right: **surfaces are missing, but the gap is the
operating loop, not a pixel-for-pixel GHL clone.** The highest-value work is a
CRM workspace in the console plus a native Laravel CRM data model, reusing the
Pro tools and Proposal 194 contracts. Section 5 of the proposal turns this into
a 7-workspace IA and a phased plan; §7 records the deliberate non-goals so the
scope cannot creep into unrelated GHL business lines.
