# 184 — Crocoblock suite integration plan (Ayuwanna)

Status: **proposal (awaiting approval)** · Date: 2026-12-04 · Owner: Pro toolkit /
forge track
Builds on: 183 (appointments + F&B reservations), 182 (site MCP), 163 (ECA
front-end), `addons/pro/includes/adapters/`, `addons/pro/includes/bundled-skills/jfb-*`.

## 1. Summary

Ayuwanna runs **JetAppointment**. The lifetime Crocoblock licence covers the
whole suite, but "activate everything" is the wrong plan: each plugin adds
weight and surface. The integration should:

1. **Keep Crocoblock as the system of record** for appointments, bookings and
   form submissions.
2. **Use the existing adapters and the JetFormBuilder action kit** rather than
   a second booking implementation.
3. **Start with four plugins** — JetAppointment, JetFormBuilder, JetEngine and
   JetSmartFilters (+ JetSearch) — then add JetBooking/ JetReviews/ galleries
   where they earn their keep.
4. **Add only what Crocoblock cannot model**: turn-time table reservations
   (Proposal 183) with JetEngine CCTs for editable metadata and a custom
   reservation ledger.

## 2. What already exists in the repo (verified)

| Surface | Location | Status |
|---|---|---|
| JetAppointment adapter | `addons/pro/includes/adapters/class-wp-mcp-ai-jetappointment-adapter.php` | REST bridge to `/wp-json/jet-engine/v2/`; corrected route set, real settings keys, 5-min provider/service cache |
| JetBooking adapter | `.../class-wp-mcp-ai-jetbooking-adapter.php` | REST `/jet-booking/v2/` + documented `wp_jet_apartment_*` reads |
| Calendar-booking tools | `addons/pro/includes/tools/calendar-booking/` | providers, services, instances, units, availability, create/update/cancel, sync both ways |
| JetEngine integration | `addons/pro/includes/class-wp-mcp-ai-jetengine-*` | compat, CCTs, meta helper, MCP client/resources/prompts, export provider |
| JetFormBuilder action kit | `addons/pro/includes/bundled-skills/jfb-*` | reference skills (form action, external API, events, item decorator, messages, sidebar, settings tab; tested against JFB **3.5.6**) |
| **`NV oOS Sync` action** | `addons/pro/includes/integrations/jetformbuilder/` | **new** — `WP_MCP_AI_JFB_Sync_Engine` + `nvoos_sync` action + editor panel; mirrors submissions into the CRM pipeline and fires `wp_mcp_ai_jfb_submission` |
| CRM web-form seam | `addons/pro/includes/tools/crm/inbound/class-wp-mcp-ai-crm-web-form-listener.php` | `handle_jetformbuilder()`; system-context ingestion so anonymous submissions reach the lead pipeline |
| Forge form bridge | `plugins/nvoos-forge-bridge/includes/rest/class-nvoos-forge-bridge-forms.php` | forged forms dispatch to **JetFormBuilder first**, then Elementor Pro; validation/storage/mail/post-submit actions run natively |
| JetAppointment REST contract | Crocoblock gist + adapter README | `appointment-refresh-date` (GET), `appointment-add-appointment` (POST), `get-appointment/{id}` (GET), `update-appointment/{id}` (POST), `delete-appointment` (POST `items[]`); Application Password + `manage_options` |

The integration foundation is real; the plan is about **scope and sequencing**,
not a greenfield build.

### 2.1 Confirmed live inventory (Ayuwanna, 2026-12-04)

- WP 7.1.5, PHP 8.2.36, JetAppointment 2.5.3, JetBooking 4.1.4, JetEngine
  3.9.1.2, JetFormBuilder 3.6.8.3, JetSmartFilters 3.8.7, JetThemeCore inactive.
- JetAppointment config: `services_cpt=services`, `providers_cpt=team`, Woo
  product **2813**, slot mode, Mon–Fri 09–19, Sat–Sun 10–16.
- Content: 32 `services`, 9 `workshops`, 4 `team`. `wp_jet_appointments` is
  **empty**; `excluded` holds **6,463** rows, almost all zero-length
  (`start === end`).
- JetBooking has **zero units and zero bookings**, but form 2453
  (`apartment_booking`) depends on it — decide between creating units and
  retiring the form before P2.
- JFB forms: 2453 Single Page Booking (`apartment_booking`), 3222 Sacred
  Healing, 3236 Contact, 3238 Newsletter. No NV oOS sync action configured
  yet.
- Nothing has ever been booked: live verification (create → confirm → cancel)
  remains the P1 acceptance gate.

## 3. Plugin matrix

| Plugin | Role for Ayuwanna | Integration point | Phase |
|---|---|---|---|
| **JetAppointment** | Services, providers, recurring/multi-booking, capacity, confirmations, Woo payments | Existing adapter (REST); JFB booking form | **P1** |
| **JetFormBuilder** | Booking, enquiry and reservation-request forms | Bridge dispatch (already) + custom actions (`jfb-*` skills) | **P0/P1** |
| **JetEngine** | Venue/table/service metadata (CCTs), listing grids, Query Builder, REST | Existing compat/CCT layer | **P0 (audit), P2 (metadata)** |
| **JetSmartFilters + JetSearch** | Catalogue filters (day/category/venue) and search | Replicate the filter contract in the Astro read path; keep WP native | **P2/P3** |
| **JetBooking** | Private dining rooms, cabanas, experiences (date-range units) | Existing adapter; **not turn-time tables** | **P2 (spaces only)** |
| **JetReviews** | Service/venue social proof | Read via REST; schema caveat (§7) | P3 |
| **JetProductGallery** | Venue/gallery imagery | Astro gallery + existing lightbox | P3 |
| **JetWooBuilder / JetCompareWishlist** | Only if Ayuwanna sells retail | Woo/JetEngine surfaces | Later |
| **JetMenu, JetTabs, JetBlocks, JetPopup, JetElements, JetThemeCore, JetStyleManager** | Presentation only | No data integration — use as-is | — |

**Recommendation:** activate only the plugins the site uses. The lifetime licence
is an update entitlement, not a reason to load the whole suite.

## 4. Architecture principles

1. **No dual writes.** Crocoblock owns appointment/booking records; NV oOS
   reads, orchestrates and enriches. The reservation ledger (183) is the one
   new system of record, because Crocoblock has no turn-time table model.
2. **Official APIs only.** JetAppointment REST v2, JetBooking REST v2, JFB
   action hooks, JetEngine CCT API. Never write plugin tables directly; the
   adapter README's rule stands (class + table + config detection, canonical
   envelopes, transient caches).
3. **JFB is the orchestration seam.** A custom action runs after submit and can
   write back to `jet_fb_context()` for downstream actions (already documented
   in `jfb-action-external-api`). This is how NV oOS CRM/notification/analytics
   hooks in without forking the booking form.
4. **Feature-detect and degrade.** Missing plugin/version → typed error, never a
   fatal. Assert the supported REST namespaces (`jet-engine/v2`,
   `jet-booking/v2`) and JFB 3.x.
5. **Credentials stay server-side.** Application Password with
   `manage_options`, stored in the Password Vault; never in the Astro bundle or
   the forged site.
6. **Cache and prune.** Provider/service lists (5-min TTL, already), `_fields`
   on REST reads, no N+1 listing queries; JetEngine grids on WP stay native.

## 5. Appointment pattern (JetAppointment)

- **Keep the JetAppointment booking form as the primary UI** on WordPress. It
  already handles time picker, capacity, recurring/multi-booking,
  confirmations and Woo checkout; rebuilding it in Astro would duplicate a
  mature surface.
- **Headless Astro reads** go through the adapter/bridge:
  availability from `appointment-refresh-date`; creation via
  `appointment-add-appointment` (array payload: service, date, slot, status,
  user_email — plus `provider` where set). Use an idempotency key and the
  toolkit's confirmation-link flow.
- **Add a `NV oOS Sync` JFB action** (using the bundled JFB skills) to:
  upsert a CRM contact, log an activity, fire the NV oOS notification, and
  optionally webhook the site MCP. It runs **in addition to** JFB's native
  storage/mail actions, never replacing them.
- **SEO/UX:** `Service` + `Offer` + `ReserveAction` JSON-LD, an `.ics` link, a
  visible cancellation policy, and the venue timezone rendered explicitly.
- **Do not** build a second slot engine for appointments.

## 6. F&B reservation pattern

- **JetBooking is the wrong engine for turn-time tables.** Its model is
  date-range units (daily rentals, check-in/check-out), which fits private
  dining rooms, cabanas and experiences — use it there (adapter already
  supports units/availability).
- **Tables** use the Proposal 183 engine:
  - JetEngine **CCTs** for editable metadata (venues, tables, service periods)
    so the client can manage them in WP.
  - A **custom reservation ledger** for the atomic hold/confirm path
    (`$wpdb` transaction + unique lock + idempotency key). CCT tables alone
    cannot guarantee no-double-booking under concurrency.
  - A JFB **reservation-request form** for P0 (date, party size, preferred
    slot, contact), dispatched through the forge bridge; live slots land in P1.
- **Deposits** via Stripe (velocity) or Woo checkout (JetBooking/ JetAppointment
  Woo modes); never raw card data on the site.

## 7. Front-end integration

- Reuse the shipped `Calendar.astro` / `calendar` block (agenda + month grid)
  for availability and the daily book.
- Booking/reservation forms: native date input, party-size select,
  server-rendered slot radios — no calendar library, no client-only flow.
- **JetSmartFilters / JetSearch contract:** map their facets to the read API
  (`day`, `category`, `venue`, `date`, `partySize`) and keep filtering
  server-side. Do not re-implement filter logic in the browser.
- Reviews: read `JetReviews` data via REST; **do not emit `AggregateRating`**
  for self-serving reviews — Google does not show review snippets for
  LocalBusiness/Organization self-reviews, and marking them up is a policy
  risk.

## 8. Industry standards applied

| Concern | Standard / practice |
|---|---|
| Structured data | schema.org `Service`, `Offer`, `ReserveAction`, `FoodEstablishmentReservation`, `Restaurant` |
| Calendar export | RFC 5545 (`VEVENT`, `RRULE`, `EXDATE`, `TZID`) — the toolkit already exports ICS |
| Concurrency | Never "check availability, then insert"; use a transaction/lock + idempotency key |
| Payments | PCI DSS SAQ A/A-EP; hosted fields only; deposits/no-show policy as a venue setting |
| Accessibility | WCAG 2.2: SC 2.5.8 target size, 2.4.7 focus visible, 3.3.1 error identification, 2.2.1 timing (hold timers must be extendable) |
| Privacy | GDPR data minimisation, retention window, no guest enumeration, consent for marketing |
| Booking UX | Show availability before asking for details; explicit timezone; confirmation + cancellation link; mobile-first |
| Commercial comparables | Turn times, table combinations, waitlist, deposits and no-show protection as in OpenTable/SevenRooms |

## 9. Ayuwanna phases

**P0 — audit + request forms (1–2 days)**
- Inventory live plugins/versions, JetAppointment services/providers, JFB forms,
  JetEngine CCTs and theme; record the supported namespace versions.
- Enable the `NV oOS Sync` JFB action (CRM/notification) on the existing
  booking/enquiry forms.
- Ship the reservation-request form (Proposal 183 P0) through the bridge.
- Acceptance: a booking and a reservation request both arrive, notify and log;
  no live inventory yet.

**P1 — appointment booking (3–5 days)**
- Astro availability read + create via the adapter; confirmation links; ICS;
  `Service`/`Offer`/`ReserveAction` JSON-LD.
- Acceptance: no double-booking under parallel requests; timezone correct;
  cancellation works; Woo path unchanged.

**P2 — tables and spaces (3–5 days)**
- Reservation engine P1 (183): live slots, smallest-fit allocation, hold,
  deposits, cancellation.
- JetBooking units for private dining/experiences only.
- JetEngine CCT metadata + WP daily book.
- Acceptance: party of 2 never consumes a 6-top while a 2-top is free; DST
  boundary tests pass; concurrent bookings cannot double-book a table.

**P3 — catalogue, reviews, gallery (2–3 days)**
- JetSmartFilters/JetSearch contract for the Astro catalogue; JetReviews read;
  gallery; optional WooBuilder if retail.
- Acceptance: facet counts match WP; no self-serving `AggregateRating`.

## 10. Risks

| Risk | Mitigation |
|---|---|
| Plugin version drift (REST/JFB) | Assert namespaces + JFB 3.x; contract tests; typed errors |
| Two sources of truth | Crocoblock owns appointments/bookings; 183 owns only tables |
| JetBooking misused for tables | Written rule: date-range units only |
| Suite bloat | Activate only used plugins; no full-suite install by default |
| REST capability exposure | Dedicated integration user + vaulted Application Password |
| Review snippets policy | No `AggregateRating` for self-reviews |
| Public booking abuse | Rate limit, honeypot/timestamp, optional CAPTCHA, idempotency |
| Double-booking | Transaction + lock + idempotency; never check-then-insert |

## 11. References

- Crocoblock JetAppointment KB (schedule types, capacity, confirmations, booking
  form, Woo, Google Calendar) and the JetAppointment REST gist
  (`/jet-engine/v2/appointment-*`).
- Crocoblock JetBooking KB (Plain / Woo modes, units, availability calendar,
  seasonal pricing, ICS sync).
- JetFormBuilder action skills in
  `addons/pro/includes/bundled-skills/jfb-*` (API stable since 3.0; tested
  3.5.6).
- `addons/pro/includes/adapters/README.md` — detection, caching, envelope rules.
- `plugins/nvoos-forge-bridge/includes/rest/class-nvoos-forge-bridge-forms.php`
  — JFB-first dispatch for forged forms.
- Proposals 183 (reservation engine), 182 (site MCP), 163 (ECA front-end).
