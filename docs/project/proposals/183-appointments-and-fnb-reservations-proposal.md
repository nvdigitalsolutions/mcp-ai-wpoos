# 183 — Appointments and F&B table reservations on JetAppointment (Ayuwanna)

Status: **proposal (revised, awaiting approval)** · Date: 2026-12-04 · Owner:
Pro toolkit
Builds on: 044 (outbound booking), 163 (calendar front-end), 182 (site MCP),
`addons/pro/includes/tools/calendar-booking/`,
`addons/pro/includes/adapters/class-wp-mcp-ai-jetappointment-adapter.php`.

## 1. Summary

Ayuwanna runs **JetAppointment** and owns the **complete Crocoblock suite**
(lifetime licence), so the booking layer must ride Crocoblock — not a parallel
reservation engine. The repo already has a JetAppointment REST adapter that
creates appointments and reads providers/services. The work is to **extend that
adapter for F&B semantics** and expose it through the existing tools and the
Astro front-end.

Decision:

1. **Appointments:** unchanged — JetAppointment provider/service/slot.
2. **F&B reservations:** JetAppointment with **providers = tables** and
   **services = party-size/duration bands**. No new engine.
3. **Forms / admin:** JetFormBuilder (booking action) + JetEngine (meta fields,
   reservation-book listing) + JetSmartFilters — all inside the lifetime licence.
4. **Custom engine:** fallback only if a required behaviour (cross-provider
   table combinations) cannot be modelled — not the default.

## 2. Mapping the F&B domain onto JetAppointment

| Restaurant concept | JetAppointment / Crocoblock |
|---|---|
| Venue | Provider category or a JetEngine taxonomy (`_venue`) |
| Service period (lunch/dinner) | Service working hours, or separate services per period |
| Table | **Provider** (JetEngine CPT) with meta: `_seats_min`, `_seats_max`, `_zone`, `_combinable_group`, `_accessible` |
| Party-size band | **Service** ("Lunch for 2 — 90 min", "Dinner for 4 — 105 min") with duration + price |
| Turn time | Service duration (+ `_buffer_minutes` meta) |
| Reservation details | JetEngine meta on the appointment: party size, occasion, notes, deposit status |
| Booking form | **JetFormBuilder** form with the JetAppointment action |
| Reservation book | JetEngine listing grid + JetSmartFilters over appointments |
| Deposits | JetFormBuilder payment / WooCommerce (the suite) |

A party of 3 books the "for 4" service; the service's provider assignment
limits the candidate tables. Availability is per **provider** (table), so two
reservations can never take the same table in the same slot.

**Limitation to document:** JetAppointment books one provider per slot. A
combined seating ("Tables 5+6") must be a **pseudo-provider** with its own
capacity; JetAppointment cannot enforce exclusivity between the pair and the
individual tables. Either mark combinable tables as pair-only for large parties,
or keep combinations manual in P2.

## 3. Adapter gaps (verified in the current code)

The adapter is a good base but not yet usable for F&B:

1. **Slot generation is hardcoded 9–17** (`get_available_slots`). It reads only
   `availableWeekDays` and `excludedDates` from JetAppointment's `refresh-date`;
   it ignores the provider/service working hours, service duration and buffer.
   Lunch/dinner services cannot render correctly until this becomes real data.
2. **Client details are dropped.** `create_booking()` sends only `user_email` to
   `add-appointment`; name, phone, party size, occasion and notes have no path.
   They must be sent in the fields JetAppointment accepts and/or written as
   appointment meta after creation.
3. **No provider capacity/party-size filtering.** `get_providers()` returns
   title/description only; table seats, zone and combinability are not read.
4. **No timezone handling.** Slot timestamps use the site clock; the venue
   timezone should be explicit and DST-tested.
5. **No tests** for the adapter (the adapters folder has no PHPUnit coverage).

These are P0 fixes — they also improve ordinary appointment bookings.

## 4. Public contract and front-end

Keep one versioned envelope, `nvoos-booking/v1`:

```json
{ "mode": "reservation", "venue": "ayuwanna", "date": "2026-12-12",
  "partySize": 4, "slot": "19:15",
  "guest": { "name": "…", "email": "…", "phone": "…" },
  "notes": "Window seat if possible" }
```

- `GET /availability?mode=reservation&date=…&partySize=…` → slots + table
  options (seats/zone only; never other guests).
- `POST /reservations` → creates the JetAppointment booking through the adapter
  (or, for P0, submits the JetFormBuilder form).
- `POST /reservations/{id}/cancel` with a signed token.

Front-end options, in preference order:

1. **Server-rendered slots + native form** — the Astro page renders date, party
   size and slot radios from `/availability`; the form posts through the forge
   bridge, which dispatches the JetFormBuilder form id (the existing
   `forms.form` contract). No Crocoblock JS in the Astro page.
2. **Embed the JetFormBuilder form** — simplest, but ships Crocoblock CSS/JS and
   loses the zero-JS guarantee; acceptable for a managed app, not the forge
   template default.

The shipped `Calendar.astro` renders the agenda/month view; the reservation form
is a separate block.

## 5. Tool surface

Reuse (already shipped): `get_jetappointment_providers`,
`get_jetappointment_services`, `check_availability`, `get_available_slots`,
`create_appointment`, `cancel_appointment`, `send_booking_confirmation`,
`export_calendar_ics`.

Extend for F&B (thin layer over the same adapter):
`get_table_availability` (party size + table capacity),
`create_reservation` (adds party/occasion/notes meta),
`get_reservation`, `cancel_reservation`, `get_reservations_for_date`.

`set_table_inventory` is not a tool — tables are JetEngine provider posts; the
operator manages them in WordPress. Waitlist is a JetEngine CPT + status, not a
new booking engine.

## 6. Security and operations

- Public availability returns slots only; no guest enumeration.
- The booking form keeps the bridge's origin allowlist, per-IP rate limit,
  honeypot/timestamp and optional Turnstile.
- JetAppointment's own REST API credentials stay server-side (the adapter
  already authenticates); never expose them to the Astro bundle.
- Reservation writes stay off the site MCP (Proposal 182).
- Deposits/no-show policy is venue config; never hard-coded.
- Cancellation tokens are HMAC-signed, single-purpose, expiring.

## 7. Ayuwanna phases

| Phase | Scope | Est. |
|---|---|---|
| **P0** | Adapter fixes (working hours, duration/buffer, timezone, client fields, table meta) + JetFormBuilder reservation form + provider/service setup | 2–3 d |
| **P1** | Server-rendered availability route + native Astro form via the bridge; confirmation + cancellation link; appointment mode verified | 3–4 d |
| **P2** | Deposits, waitlist, combined-table pseudo-providers, reminders | 3–4 d |
| **P3** | JetEngine reservation book + JetSmartFilters; ICS; channel review | 3–5 d |

P0 can ship a request-only form (staff confirm) if live slot rendering needs
more time, but the adapter fixes are the prerequisite for either.

## 8. Risks

| Risk | Mitigation |
|---|---|
| Hardcoded 9–17 slots | Read the real working hours/duration from JetAppointment; fixture-test the response |
| Party size encoded in services | Keep a clear service naming scheme; validate mapping in an admin notice |
| Combined tables | Pseudo-provider, pair-only policy, or manual P2 |
| Plugin API changes | Adapter is the only seam; contract tests against the installed JetAppointment version |
| Timezone/DST | Venue timezone explicit; UTC storage; DST boundary tests |
| Double-booking | JetAppointment's provider/slot uniqueness is the lock; confirm 409 handling in the adapter |

## 9. References

- `addons/pro/includes/adapters/class-wp-mcp-ai-jetappointment-adapter.php` —
  REST endpoints: `refresh-date`, `add-appointment`, `update-appointment`,
  `delete-appointment`; providers/services from the configured CPTs.
- `addons/pro/includes/tools/calendar-booking/` — tools that wrap the adapter.
- Proposal 044 (outbound booking), 163 (calendar front-end), 182 (site MCP).
- Shipped `Calendar.astro` / `CalendarBlock.astro`.
