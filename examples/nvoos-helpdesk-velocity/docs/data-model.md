# Data model

The store is one JSON document (`data/store.json`) plus attachment bytes in
`data/uploads/`. All collections are arrays; the process keeps them in memory
and persists atomically.

## Entities

| Entity | Key fields | Notes |
|---|---|---|
| `meta` | `schemaVersion`, `workspaceName`, `lastTicketNumber`, `bootstrapped` | Workspace-level state |
| `users` | `id`, `name`, `email`, `role`, `title`, `teamIds[]`, `active`, `passwordHash`, `createdAt` | Roles: `admin`, `agent`, `customer`. Customers created by staff may have no password until invited |
| `sessions` | `id`, `userId`, `tokenHash`, `csrf`, `createdAt`, `lastSeenAt`, `ip`, `userAgent` | The bearer token is stored only as a hash; the per-session CSRF token is stored so every tab can receive it from `/bootstrap` |
| `teams` | `id`, `name`, `description`, `memberIds[]`, `assignmentCursor` | Cursor drives round-robin |
| `tickets` | `id`, `number`, `subject`, `description`, `status`, `priority`, `category`, `channel`, `tags[]`, requester/assignee/team, timestamps, `sla`, `timeline[]`, `resolution`, `satisfaction`, `mergedInto` | Display reference is `T-<number>` |
| `messages` | `id`, `ticketId`, `authorId`, `authorName`, `authorRole`, `direction`, `visibility`, `via`, `body`, `attachments[]`, `createdAt` | `visibility`: `public` or `internal`; `direction`: `inbound`/`outbound` |
| `attachments` | `id`, `ticketId`, `messageId`, `filename`, `contentType`, `size`, `sha256`, `storedName`, `uploadedBy` | Bytes live outside the JSON store |
| `categories` | `id`, `name`, `slug`, `description`, `pinned`, `order` | Knowledge-base categories |
| `articles` | `id`, `slug`, `title`, `body`, `categoryId`, `access`, `status`, `pinned`, `weight`, `views`, `helpfulYes/No`, `votes`, `authorId`, timestamps | `access`: `public`/`customers`/`private`; `status`: `draft`/`published`/`archived` |
| `savedReplies` | `id`, `title`, `body`, `shared`, `ownerId`, `uses`, timestamps | `shared` replies are admin-managed |
| `assignmentRules` | `id`, `name`, `enabled`, `order`, `match`, `action` | Ordered; first ownership assignment wins |
| `slaPolicies` | `id`, `name`, `isDefault`, `timezone`, `workdays[]`, `start`, `end`, `break`, `holidays[]`, `targets` | `targets[priority] = { responseMins, resolutionMins }` |
| `views` | `id`, `name`, `ownerId`, `shared`, `builtin`, `filters`, `order` | Built-ins are immutable |
| `audit` | `id`, `at`, `actorId`, `action`, `objectType`, `objectId`, `detail`, `ip` | Bounded to 20,000 entries |
| `events` | `id`, `type`, `ticketId`, `payload`, `createdAt`, `deliveredAt`, `attempts`, `lastError`, `nextAttemptAt` | Outbound webhook outbox |

## Enumerations

**Status** (ITIL-aligned, mirrors the NV oOS Pro support-ticket concept):

| Key | Label | SLA clock |
|---|---|---|
| `new` | New | running |
| `open` | Open | running |
| `pending_customer` | Waiting on customer | **paused** |
| `pending_third_party` | Waiting on 3rd party | **paused** |
| `resolved` | Resolved | running (resolution recorded) |
| `closed` | Closed | stopped (resolution recorded) |

The NV oOS Pro CPT uses a 7-stage pipeline with an explicit `triaged` state.
This app folds triage into `new → open`; the field names (`_ticket_status`,
`_ticket_priority`, `_ticket_sla_status`, …) are deliberately compatible for a
future WordPress bridge.

**Priority:** `urgent` (P1), `high` (P2), `normal` (P3), `low` (P4).

**Channel:** `portal`, `email`, `chat`, `phone`, `api`, `other`.

**Category:** `question`, `bug`, `feature_request`, `account`, `billing`,
`other`.

**Resolution type:** `solved`, `not_reproducible`, `wont_fix`, `duplicate`,
`third_party`.

## Ticket lifecycle

```mermaid
stateDiagram-v2
    [*] --> new
    new --> open
    new --> resolved
    open --> pending_customer
    open --> pending_third_party
    pending_customer --> open: customer reply
    pending_third_party --> open
    open --> resolved
    resolved --> closed
    resolved --> open: reopen / customer reply
    closed --> open: reopen / customer reply
    new --> closed: merge
    open --> closed: merge
```

Rules enforced by the domain layer:

- A **public agent reply** records `firstResponseAt` if it is the first one.
- A **customer reply** to `pending_customer` reopens to `open` and resumes the
  SLA; a reply to `resolved`/`closed` reopens and clears resolution timestamps.
- **Resolving** records `resolvedAt` and the resolution object; the requester
  can rate once.
- **Closing** keeps `resolvedAt`. Reopening clears both.
- **Merging** moves messages and attachments to the target, closes the source
  and records `mergedInto`.

## Serialization

API responses expose a ticket with derived fields (`ref`, labels, requester,
assignee, team, computed `sla`, message count/preview). Internal messages are
removed for customers **before** serialization, not hidden in the client.
`GET /tickets/:ref` additionally returns the message list and the last 100
timeline entries.

## Store shape (abridged)

```json
{
  "meta": { "schemaVersion": 1, "lastTicketNumber": 1024, "workspaceName": "Northwind Cloud Support" },
  "users": [{ "id": "usr_…", "role": "agent", "email": "maya@example.com", "passwordHash": "scrypt$…" }],
  "tickets": [{
    "id": "tkt_…", "number": 1012, "status": "open", "priority": "urgent",
    "requesterId": "usr_…", "assigneeId": "usr_…", "teamId": "team_…",
    "sla": { "policyId": "sla_default", "responseDueAt": "…", "resolutionDueAt": "…", "pausedAt": null, "pausedMinutes": 0 },
    "timeline": [{ "type": "created", "at": "…", "actorName": "Tom Becker" }]
  }],
  "messages": [{ "id": "msg_…", "ticketId": "tkt_…", "visibility": "public", "direction": "inbound", "body": "…" }],
  "articles": [{ "slug": "reset-your-password", "access": "public", "status": "published" }]
}
```

## Retention

`NVOOS_HELPDESK_RETENTION_DAYS` (default 730) is a documented policy shown in
the admin UI. The app does **not** delete automatically: a reviewed purge job
is safer for regulated environments. Back up the data directory before any
retention change.
