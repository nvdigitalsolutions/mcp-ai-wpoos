# Ayuwanna — Crocoblock / JetAppointment P1 inventory

Verified: 2026-12-04 08:53 UTC · Site: `https://ayuwanna.health` · Cloudways app
`5704439` (`bjfrsqajvy`, NV Digital SIN 1099457) · **read-only** (no writes,
no plugin calls that mutate state).

This is the P1-scoped inventory: what the integration may call, what data exists
today, and what is missing. For the broader audit see
`ayuwanna-crocoblock-audit-2026-12-04.md`.

## 1. How it was produced

`bin/crocoblock-audit.php` via `wp eval-file`, plus the JetAppointment plugin's
own route and calendar sources read over SSH:

```bash
scp bin/crocoblock-audit.php master_assdnaamdg@45.76.191.76:crocoblock-audit.php
ssh master_assdnaamdg@45.76.191.76 \
  'cd /home/1099457.cloudwaysapps.com/bjfrsqajvy/public_html && \
   wp eval-file /home/master/crocoblock-audit.php > /home/master/crocoblock-audit.json'
```

Ran clean (exit 0, 73 KB JSON, empty stderr). Nothing was written to the site
except the staged script in the master `$HOME`.

## 2. Environment

| | |
|---|---|
| WordPress | 7.1.5 (single site) |
| PHP | 8.2.36 |
| Theme | Kadence 1.6.0.1 (+ Kadence Theme Kit Pro 1.3.1) |
| Page builder | Elementor 4.4.2 + Elementor Pro 4.4.2 |
| Commerce | WooCommerce 11.3.1, **HPOS enabled** (`woocommerce_custom_orders_table_enabled = yes`) |

## 3. Crocoblock plugins (active unless noted)

| Plugin | Version |
|---|---|
| Jet Appointments Booking | 2.5.3 |
| JetBooking | 4.1.4 |
| JetEngine | 3.9.1.2 |
| JetFormBuilder | 3.6.8.3 |
| JetFormBuilder Save Form Progress | 1.0.10 |
| JetSmartFilters | 3.8.7 |
| JetPopup / JetTabs / JetBlocks / JetElements / JetTricks | 2.2.3.4 / 2.3.5.1 / 1.5.4 / 2.9.2.8 / 2.0.2 |
| JetThemeCore | 2.3.0.3 — **inactive** |

Absent: JetReviews, JetSearch, JetProductGallery, JetWooBuilder, JetMenu.

## 4. JetAppointment settings (`jet-apb-settings`, 2,931 bytes)

```json
{
  "booking_type": "slot",
  "default_slot": 1800, "step_duration": 300, "max_duration": 3600,
  "min_slot_count": 2, "max_slot_count": 3,
  "services_cpt": "services", "providers_cpt": "team",
  "providers_slot_duplicating": true,
  "manage_capacity": true, "check_by": "global",
  "multi_booking": true,
  "wc_integration": true, "wc_product_id": 2813,
  "buffer_before": 0, "buffer_after": 0,
  "locked_time": 0, "several_days": false, "only_start": false,
  "working_hours": {
    "monday":    [{"from": "9:00",  "to": "19:00"}],
    "tuesday":   [{"from": "9:00",  "to": "19:00"}],
    "wednesday": [{"from": "9:00",  "to": "19:00"}],
    "thursday":  [{"from": "9:00",  "to": "19:00"}],
    "friday":    [{"from": "9:00",  "to": "19:00"}],
    "saturday":  [{"from": "10:00", "to": "16:00"}],
    "sunday":    [{"from": "10:00", "to": "16:00"}]
  }
}
```

Two consequences for P1:

- **`check_by: global`** — capacity/concurrency is checked across the whole
  service, not per provider. A slot read must pass the same `check_by` logic or
  it will over-report availability.
- **`manage_capacity: true`** — the plugin reduces a slot's capacity by
  `count` (`query_with_capacity`) rather than removing it on the first booking.
  A structured read must come from the plugin, not from a `SELECT` on
  `wp_jet_appointments`.

## 5. Data inventory

| Surface | Count |
|---|---|
| `wp_jet_appointments` | **0** — nothing has ever been booked |
| `wp_jet_appointments_meta` / `_external` | 0 / 0 |
| `wp_jet_appointments_excluded` | **6,463** |
| `wp_jet_apartment_units` / `_bookings` | 0 / 0 |
| `wp_jet_bookings_meta` | 0 |
| `services` (publish) | 32 |
| `workshops` (publish) | 9 |
| `team` (providers, publish) | 4 — Physician (1160), Therapist (1159), Counselor (1158), Specialists (1157) |
| `jet-form-builder` forms | 4 |
| `jet-engine-booking` templates | 3 (801, 565, 439) |
| `jet-smart-filters` sets | 1 |
| `elementor_library` | 36 |

The 6,463 `excluded` rows are the plugin's schedule exclusions (mostly
zero-length `start === end`). They are the reason availability cannot be
inferred from the appointment table alone.

## 6. Service ↔ provider relation and pricing

Both `services` and `team` carry the same JetEngine relation meta key:

```text
relation_0b811db1c4a302265705a1dc1bf3e0d4
```

That is a JetEngine **relation**, not a meta list — P1 must resolve providers
through the plugin (`Plugin::instance()->tools->get_providers_for_service( $service )`)
rather than reading a meta array.

Provider pricing meta (`team`): `_app_price` (10), `_app_price_hour` (5),
`_app_price_minute` (1), plus `jet_apb_post_meta` (the plugin's own settings
blob). `services` carry **no** duration/price/slot meta — duration comes from
the global `default_slot` and any per-provider overrides stored in
`jet_apb_post_meta`.

## 7. JetFormBuilder forms

| ID | Title | Actions |
|---|---|---|
| 2453 | Single Page Booking Form | `apartment_booking` (JetBooking) |
| 3222 | Sacred Healing Form (Original) | `send_email`, `save_record` |
| 3236 | Contact Form | `send_email`, `save_record` |
| 3238 | Newletter Signup | `save_record` |

The only booking form targets JetBooking, which has **zero units** — it cannot
book. JetAppointment's booking UI is embedded in Elementor templates/pages, not
in a JFB form. No `NV oOS Sync` action is configured yet.

## 8. REST surface (exact, as registered)

Namespaces: `jet-engine/v1`, `jet-engine/v2`, `jet-booking/v2`,
`jet-form-builder/v1`, `jet-cct`, plus presentation-only
(`jet-blocks-api/v1`, `jet-elements-api/v1`, `jet-popup/v2`,
`jet-smart-filters-api/v1`, `jet-tabs-api/v1`, `jet-tricks-api/v1`).

Appointment and booking routes (70 under `jet-engine/v2`; these are the ones an
integration may use):

```text
/jet-engine/v2/appointment-date-slots
/jet-engine/v2/appointment-refresh-date
/jet-engine/v2/appointment-service-providers
/jet-engine/v2/appointment-provider-services
/jet-engine/v2/appointments-list
/jet-engine/v2/appointment-add-appointment
/jet-engine/v2/get-appointment/(?P<id>[\d]+)
/jet-engine/v2/update-appointment/(?P<id>[\d]+)
/jet-engine/v2/appointment-meta/(?P<id>[\d]+)
/jet-engine/v2/update-appointment-workflows
/jet-engine/v2/update-appointment-integrations
/jet-engine/v2/appointment-zoom-token
/jet-engine/v2/delete-appointment
/jet-booking/v2/add-booking
/jet-booking/v2/booking-config
/jet-booking/v2/bookings-list
/jet-booking/v2/update-booking/(?P<id>[\d]+)
/jet-booking/v2/delete-booking/(?P<id>[\d]+)
/jet-booking/v2/update-workflows
```

## 9. The availability contract P1 must use (the key finding)

`appointment-date-slots` is **not** a JSON availability API:

- it is registered as **POST**, requires `service` + `date`, and `date` is an
  **`absint` timestamp**, not `Y-m-d`;
- its `data.slots` is the **rendered HTML** of the slot picker
  (`Time_Types::get_slots_view()` → `Time_Slots::generate_slots_html()`) for
  non-admin callers.

So P1 must **not** scrape that HTML. The structured source is the plugin's own
calendar, called in-process from a WP-side wrapper route:

```php
$slots = \JET_APB\Plugin::instance()->calendar->get_date_slots(
    $service,          // absint
    $provider,         // absint, 0 = any
    $date_timestamp,   // absint (midnight of the target day, site timezone)
    time(),            // "now" for the from-now cut-off
    []                 // selected slots
);
// => [ <timestamp> => [ 'from' => ts, 'to' => ts ], ... ]   (false on bad input)
```

Related calls the wrapper needs:

```php
\JET_APB\Plugin::instance()->tools->get_providers_for_service( $service ); // relation
new \JET_APB\Appointment_Price( $args ); $price->get_price();              // price + currency
\JET_APB\Plugin::instance()->settings->get( 'check_by' );                  // 'global'
```

`get_date_slots()` already applies working hours/days, `buffer_before/after`,
`locked_time`, the `from_now` cut-off, `manage_capacity` reduction, external
calendar rows and the `providers_slot_duplicating` rule — i.e. everything a
re-implementation would get wrong.

## 10. P1 implications

1. **Add a structured availability route on the WP side**
   (`GET /nvoos-forge/v1/appointment-availability?service=&provider=&date=&venue=`)
   that calls `get_date_slots()` and returns
   `{ date, timezone, service, provider, slots: [{ value, label, price }] }`.
   Do not expose the POST/HTML plugin route to the storefront.
2. **Creation goes through the plugin too.** The plugin validates on write as
   well: the `JET_APB\Insert_Appointment` **trait** (used by the JetFormBuilder
   booking action) exposes `appointment_available()` and
   `check_incorrect_appointment_data()`, and the REST
   `appointment-add-appointment` route runs the same path. A raw insert on
   `wp_jet_appointments` would bypass `manage_capacity`, the exclusion table and
   the optional Woo payment step — do not do it.
3. **Provider resolution is a relation**, so cache `get_providers_for_service()`
   per service (the adapter already caches for 5 minutes).
4. **WooCommerce is the payment path for appointments** (`wc_integration`,
   product 2813). P1 must decide: book-then-pay via the existing product, or
   keep payments out of P1. The plugin already knows how; the site has never
   used it.
5. **The acceptance gate is still a live create → confirm → cancel**, because
   `wp_jet_appointments` is empty and no code path has ever run on this site.

## 11. Decisions still open

- Retire the dead `apartment_booking` form (2453) or create JetBooking units
  before P2 — it currently promises a booking flow it cannot deliver.
- Whether P1 books entire services (32) or starts with a whitelist of
  service+provider pairs.
- Whether the ECA/reservation engine (Proposal 183) and JetAppointment share the
  Astro `/bookings/` surface or stay separate blocks.
