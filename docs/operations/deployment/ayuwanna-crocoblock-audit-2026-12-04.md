# Ayuwanna — Crocoblock / JetAppointment audit (P0)

Date: 2026-12-04 · Site: `ayuwanna.health` · Cloudways app `5704439`
(`bjfrsqajvy`, NV Digital SIN) · Read-only audit, no live writes.

Tooling: `bin/crocoblock-audit.php` (new) via `wp eval-file`, plus the
JetAppointment plugin's own REST route files read over SSH.

## 1. Environment

| | |
|---|---|
| WordPress | 7.1.5 (single site) |
| PHP | 8.2.36 |
| Theme | Kadence 1.6.0.1 |
| Page builder | Elementor 4.4.2 + Elementor Pro 4.4.2 |
| Commerce | WooCommerce 11.3.1, **HPOS enabled** |

## 2. Crocoblock inventory

| Plugin | Version | Active | Notes |
|---|---|---|---|
| Jet Appointments Booking | 2.5.3 | yes | `services_cpt: services`, `providers_cpt: team`; Woo product **2813**; `booking_type: slot`; step 300s / default 1800s / max 3600s; Mon–Fri 09–19, Sat–Sun 10–16 |
| JetBooking | 4.1.4 | yes | **0 units, 0 bookings**; 3 booking-form templates exist |
| JetEngine | 3.9.1.2 | yes | 32 published `services`, 9 `workshops`, 4 `team`; `ayuwanna_service_type` (2 terms) |
| JetFormBuilder | 3.6.8.3 | yes | 4 forms; see §3 |
| JetFormBuilder Save Progress | 1.0.10 | yes | |
| JetSmartFilters | 3.8.7 | yes | 1 filter set |
| JetPopup / JetTabs / JetBlocks / JetElements / JetTricks | — | yes | presentation |
| JetThemeCore | 2.3.0.3 | **no** | Kadence is the theme |
| JetReviews / JetSearch / JetProductGallery / JetWooBuilder / JetMenu | — | absent | not installed |

**JetAppointment data:** `wp_jet_appointments` = **0** (no appointments yet);
`wp_jet_appointments_excluded` = **6,463** (schedule exclusions/capacity).
**JetBooking data:** `wp_jet_apartment_units` = 0, `wp_jet_apartment_bookings` = 0.

## 3. Forms

| ID | Title | JFB actions |
|---|---|---|
| 2453 | Single Page Booking Form | **`apartment_booking`** (JetBooking) |
| 3222 | Sacred Healing Form (Original) | `send_email`, `save_record` |
| 3236 | Contact Form | `send_email`, `save_record` |
| 3238 | Newletter Signup | `save_record` |

Booking-form templates: 801 "Single Teams Booking Form", 565 "Single Service
Booking Form", 439 "Static Page Booking Form" (JetBooking instances).

**Gap:** the only JFB booking form targets JetBooking (`apartment_booking`),
but JetBooking has no units — it cannot book. JetAppointment's booking UI is
embedded in Elementor templates/pages (the `%appointment%` references in
`_elementor_data`), not in a JFB form. No `NV oOS Sync` action exists yet.

## 4. Adapter defects found and fixed

The Pro toolkit's `WP_MCP_AI_JetAppointment_Adapter` was **inert** on this
site. Four independent drifts, all fixed in the same cluster:

1. **Table/option detection.** It checked `wp_jet_appointment` (singular) and
   `jet_appointment_settings`; the live plugin uses `wp_jet_appointments`
   (plural) and `jet-apb-settings`. `is_available()` returned false, so every
   JetAppointment tool reported "adapter unavailable".
2. **CPT settings keys.** It read `provider_post_type` / `service_post_type`;
   the live settings are `providers_cpt` / `services_cpt` (legacy keys kept as
   fallbacks).
3. **Endpoint construction.** `api_request()` prefixed every path with
   `appointment-`, producing nonexistent routes for get/update/delete;
   `get-appointment`/`update-appointment` require the ID in the **path**, and
   `delete-appointment` is **POST items[]**, not `DELETE ?id=`.
4. **Slot engine.** It hardcoded 09:00–17:00 hourly slots, ignored
   `working_hours`, `default_slot`, `max_duration`, `step_duration`, buffers
   and timezone, and its overlap test never matched the live **zero-length**
   excluded-day rows (`start === end`, 6,463 of them).

Also fixed: the `get_available_slots` tool schema now advertises
`provider_id`, `service_id`, `instance_id` and `check_external_systems`; the
implementation read them but the schema hid them.

## 5. Validation

- `bin/crocoblock-audit.php` — read-only, rerun clean against the live site.
- New `addons/pro/tests/adapters/test-jetappointment-adapter.php` — **11 tests
  / 30 assertions green** on WP 6.9 (PHP 8.3, `oos-wp`), covering availability,
  CPT key mapping, path-ID routes, delete items[], add route, working-hours
  slots and zero-length excluded days.
- phpcs: **0 errors** on the adapter + tool (WPCS gate counts errors).
- The test uses the raw mysqli handle to create the fixture table because the
  WP harness rewrites `CREATE TABLE` to a TEMPORARY table (invisible to
  `SHOW TABLES`).

## 6. Operational findings (not code)

1. **JetBooking is configured but unusable** — zero units while the only JFB
   booking form uses `apartment_booking`. Either create the units (rooms /
   spaces) or retire the form; decide before enabling the booking path.
2. **No appointment bookings yet.** The 6,463 exclusions show the schedule is
   configured; the first real booking should be exercised end-to-end after the
   adapter deploys.
3. **No `NV oOS Sync` JFB action** on the contact/healing/newsletter forms.
   This is the P0 integration seam for CRM/notifications. **Built 2026-12-04**
   (see §8) — still needs enabling on each form after deploy.
4. **Woo integration** is on with product 2813; verify its price/stock before
   taking paid appointments.
5. **No JetReviews / JetSearch / gallery plugins.** Add only if the storefront
   needs social proof or faceted search; the current site does not.

## 7. Next steps

1. Ship the adapter/tool fix in the next Complete build; verify live with
   `site_status`-style read-only checks (`is_available`, services, slots).
2. Add the `NV oOS Sync` JetFormBuilder action to forms 3222/3236/3238 (P0).
3. Decide JetBooking units vs form removal; then configure the JetAppointment
   booking surface end-to-end.
4. Validate a real appointment (create → confirm → cancel) against the live
   plugin once deployed.

## 8. P0 remediation landed (2026-12-04)

**`NV oOS Sync` JetFormBuilder action**
(`addons/pro/includes/integrations/jetformbuilder/`):

- `WP_MCP_AI_JFB_Sync_Engine` — normalises and sanitises the submission,
  applies `wp_mcp_ai_jfb_sync_payload`, routes to the CRM inbound pipeline and
  fires `wp_mcp_ai_jfb_submission`. A CRM failure is reported on the result and
  never thrown, so a booking form cannot be blocked by NV oOS.
- `WP_MCP_AI_JFB_Action_Nvoos_Sync` (`get_id()` = `nvoos_sync`) — fixed-key
  field map (email, first/last name, phone, subject, message) plus
  `create_lead` and `fire_hook` toggles. Advertises its form context and writes
  `nvoos_lead_id` into the JFB action context for downstream actions.
- `assets/js/nvoos-sync-editor.js` — single-path editor registration (modern
  `jfb.actions.registerAction`, legacy `JetFBActions.addAction` fallback; never
  both).
- Loaded by the Pro module registry unconditionally (engine + hook bootstrap);
  the action class is required lazily from the `jet-form-builder/actions/register`
  callback, so plugin activation order cannot silently disable it. Works in
  Complete (base + Pro) and in the standalone Pro add-on build.

**CRM seam fix.** `WP_MCP_AI_CRM_Web_Form_Listener::route_to_crm()` was calling
`extract_lead_from_message` with `user_id => 0`, which the tool rejects — so
**every** anonymous submission from Gravity Forms / CF7 / WPForms silently
no-opped. `route_to_crm()` is now public, returns the tool result, and passes
`system => true`; the tool honours that flag for runtime ingestion only (MCP
callers cannot set execution context). New `handle_jetformbuilder()` entry
point rejects identifier-less payloads with `missing_identifier`.

**Email normalisation.** Payloads are lowercased before `sanitize_email()` so
`Ada@Example.COM` and `ada@example.com` match one lead instead of creating two.

**CG Pro mirror.** `plugins/nvoos-content-graph-pro/src/adapters/` and
`src/tools/calendar-booking/` re-ported byte-identically (body parity PASS);
calendar-extras + jet-sync suites green (2 expected standalone skips each).

**Validation.** `addons/pro/tests/integrations/test-jfb-sync-engine.php` —
**12 tests / 51 assertions green**. phpcs **0 errors** on all touched files;
ESLint clean on the editor script.
