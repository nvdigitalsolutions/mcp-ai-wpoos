# SLA model

This is the normative description of the SLA engine in
`src/server/sla.mjs`. The unit tests in `test/sla.test.mjs` are the executable
specification.

## Two clocks per ticket

Every ticket gets two targets from its priority:

| Priority | Default first response | Default resolution |
|---|---|---|
| P1 Urgent | 30 business minutes | 4 business hours |
| P2 High | 60 business minutes | 8 business hours |
| P3 Normal | 240 business minutes | 1 business day (1,440 min) |
| P4 Low | 480 business minutes | 2 business days (2,880 min) |

Operators can change targets per policy. Changing a policy affects **new**
tickets; existing tickets keep their recorded policy and due dates. Raising a
ticket's priority recalculates its deadlines from the original `startedAt`
using the new targets and preserving accumulated pause extensions.

## Business calendar

A policy defines:

- **IANA timezone** (e.g. `America/New_York`).
- **Working weekdays** (0 = Sunday … 6 = Saturday).
- **Opening and closing time** (`HH:MM`), with closing after opening.
- **At most one break** strictly inside the working window (e.g. lunch).
- **Holiday dates** (`YYYY-MM-DD`) that are skipped entirely.

Only working minutes consume a clock. A ticket raised outside working hours
starts consuming at the next opening. Weekends, holidays, the break and time
after closing never count.

### Timezone and DST

All civil dates are resolved in the policy timezone. The implementation:

- converts wall-clock times to UTC with `Intl.DateTimeFormat` offsets;
- scans a three-hour window if a wall time is **nonexistent** (spring-forward
  gap) and returns the first valid instant;
- returns the **earlier** instant for an **ambiguous** wall time (fall-back
  overlap);
- derives day boundaries per calendar date, so a DST transition cannot shift a
  deadline by an hour.

## Worked example

Policy: America/New_York, Mon–Fri 09:00–17:00, break 12:00–13:00, no holidays.
Ticket created **Monday 11:30**, priority Normal (240 / 1,440).

**First response (240 business minutes):**

| Segment | Minutes | Running |
|---|---|---|
| Mon 11:30–12:00 | 30 | 30 |
| Mon 13:00–16:30 | 210 | 240 |

Due **Monday 16:30**.

**Resolution (1,440 business minutes):**

| Segment | Minutes | Running |
|---|---|---|
| Mon 11:30–12:00 + 13:00–17:00 | 270 | 270 |
| Tue 09:00–12:00 + 13:00–17:00 | 480 | 750 |
| Wed 09:00–12:00 + 13:00–17:00 | 480 | 1,230 |
| Thu 09:00–12:00 | 180 | 1,410 |
| Thu 13:00–13:30 | 30 | 1,440 |

Due **Thursday 13:30**.

### Pause

If the ticket enters `pending_customer` at **Tuesday 10:00** and returns to
`open` at **Tuesday 14:00**, the paused business time is:

- 10:00–12:00 = 120 minutes
- 13:00–14:00 = 60 minutes
- total = **180 minutes**

Both unmet deadlines shift by 180 business minutes:

- Response due: Mon 16:30 → Tue 11:30.
- Resolution due: Thu 13:30 → Thu 16:30.

Pausing is idempotent; resuming with no elapsed business time changes nothing.
If a target was already met before the pause, it stays `met`.

## State evaluation

For each component (`response`, `resolution`):

| Condition | State |
|---|---|
| Recorded completion at or before due | `met` |
| Recorded completion after due | `breached` |
| No completion, effective now > due | `breached` |
| No completion, remaining ≤ threshold | `at_risk` |
| Otherwise | `on_track` |

`effective now` is the pause instant while the ticket is paused, so the clock
genuinely stops. The ticket-level state is the worst component
(`breached > at_risk > on_track > met`).

**At-risk threshold:** `max(30 business minutes, 20% of the target)`.

Examples:

- P1 response target 30 → threshold 30 minutes (the whole window).
- P3 response target 240 → threshold 48 minutes.
- P3 resolution 1,440 → threshold 288 minutes.

## Priority changes

`PATCH /tickets/:ref { priority }` rebuilds both due dates from
`ticket.createdAt` with the new targets. Previously accumulated
`pausedMinutes` are added back. This prevents a high-priority ticket from
inheriting a low-priority deadline, while keeping pause credit honest. The
change is audited and written to the ticket timeline.

## What pauses

| Status | Clock |
|---|---|
| `new`, `open` | running |
| `pending_customer` | paused |
| `pending_third_party` | paused |
| `resolved` | stopped; completion recorded |
| `closed` | stopped; completion recorded |

A customer reply to a pending ticket transitions to `open` and resumes the
clock. A reply to a resolved/closed ticket reopens it; the original deadline is
kept, so a reopened ticket can immediately show as breached. This is
intentional: reopening does not erase the missed commitment.

## Reporting vs SLA clocks

- **SLA state and deadlines** use business minutes and the policy calendar.
- **Dashboard averages** (first response, resolution) use wall-clock elapsed
  time, because that is what customers experience and what most helpdesk
  reports quote. The dashboard labels this explicitly.

## Operational guidance

- Keep one default policy unless you genuinely serve distinct calendars.
- Review targets quarterly against measured performance; too many goals make
  the queue illegible.
- Use holidays, not “closed” workdays, for one-off closures.
- If you need different calendars per customer tier, create additional
  policies and add a policy-selection rule in a future release; v1 assigns the
  default policy to every new ticket.
