# Proposal 197 — Claimable Listings & Owner Accounts: Implementation Plan

**Claimable listings, owner accounts and self-service management**

- **Status:** Draft for approval
- **Date:** 2026-12-13
- **Companion to:** `197-claimable-listings-and-owner-accounts-proposal.md`
- **Decisions locked:** D1 = **Option A now** (staging is the record, local mirror derives), C scheduled for when the site is ready (§15)
- **Constraint that shapes everything:** staging runs **no NV oOS plugin**, so the claim engine must live in `nvoos-forge-bridge`, which is already installed there.

---

## 0. Decisions carried into this plan

| ID | Decision | Rationale |
|---|---|---|
| **D1** | Staging is the system of record; the local `mcp_ai_place` collection is a derived projection | Staging holds the editorial data, the six self-service forms, Jet Reviews, the editors and the backups. The local container is `unhealthy` and has previously lost its plugin stack while the DB still listed plugins active. |
| **D2** | Owner auth = **one-time code → 60 s signed assertion → BFF session on the frontend origin** | Application Passwords carry the user's *full* capability set and bypass most 2FA; long-lived JWTs cannot be revoked. Both are disqualified for end users. |
| **D3** | Claim engine lives in **`nvoos-forge-bridge`** (target 0.7.0) | The bridge is present on staging; NV oOS is not. Pro/CRM must consume claims over REST, never assume the tables are local. |
| **D4** | Claims **expire and re-verify** | Only Sabai models expiry; nobody documents bounce/domain-expiry handling. It is the cheapest defence against abandoned ownership. |
| **D5** | Sensitive edits are **field-level pending diffs**, not whole-record moderation | Every reviewed product flips the whole listing to `pending`. WordPress revisions already give the diff primitive; surfacing it is the parity gap worth beating. |
| **D6** | The exchange also mints an **opaque, revocable portal token** (sha256 at rest, 7-day TTL) | A 60 s assertion cannot carry a week-long account session, and handing Astro the signing secret would make every Astro host a token mint. The token is not a JWT: it is a database row that logout, a dispute or a role change can revoke, and capabilities are still re-derived per request. |

---

## 1. Architecture at a glance

```text
Browser ──► Astro SSR /account ──► bridge /auth  ──► WP (verify OTP, resolve caps)
                │                    │
                │                    └── 60 s HMAC assertion ──► Astro sets __Host-session
                │
                ├──► bridge /claims   ──► nvoos_claims (staging)
                ├──► bridge /listings ──► listings post + pending edit queue
                └──► bridge /claims/events (audit)

build: forge derive  ──► staging REST (listings + claim status) ──► local mcp_ai_place ──► Astro build
        (deterministic, idempotent, watermark + drift gate)
```

Two write paths, one read path. The public site never talks to WP at runtime except for the
cached claims JSON; the account surface never touches the database directly.

---

## 2. Phase 0 — foundations (3–4 dev-days)

**Goal:** schema, capabilities, backfill, and the derivation contract skeleton. No user-facing
surface yet.

### 2.1 Schema

New in `plugins/nvoos-forge-bridge/includes/claims/`:

| File | Responsibility |
|---|---|
| `class-claims-schema.php` | `dbDelta` for the three tables, version option, upgrade routine |
| `class-claims-repository.php` | CRUD + all queries (no raw SQL outside this class) |
| `class-claim-audit.php` | append-only event writer |
| `class-claim-capabilities.php` | capability registration + role mapping |

```sql
nvoos_claims
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY
  listing_key   VARCHAR(64) NOT NULL           -- canonical identity, NOT post_id
  user_id       BIGINT UNSIGNED NOT NULL
  role          ENUM('primary','manager','read_only') NOT NULL DEFAULT 'primary'
  status        ENUM('pending','verified','rejected','disputed','revoked') NOT NULL
  method        ENUM('email_domain','phone','dns','document','licence','manual','invite') NOT NULL
  evidence_ref  VARCHAR(255) NULL              -- opaque key, never the blob
  evidence_hash CHAR(64) NULL                  -- sha256, for the audit trail
  verified_at   DATETIME NULL
  verified_by   BIGINT UNSIGNED NULL
  expires_at    DATETIME NULL                  -- D4
  dispute_of    BIGINT UNSIGNED NULL
  created_at    DATETIME NOT NULL
  updated_at    DATETIME NOT NULL
  UNIQUE KEY one_primary (listing_key, role, status)
  KEY by_user (user_id, status)
  KEY by_listing (listing_key)

nvoos_claim_events                       -- append-only, never updated
  id, claim_id, listing_key, actor_id, action, field,
  old_value, new_value, ip_hash, user_agent_hash, created_at

nvoos_listing_edits                      -- field-level moderation (D5)
  id, listing_key, claim_id, field, proposed_value, base_revision,
  status ENUM('pending','approved','rejected'), reviewed_by, reviewed_at, created_at
```

`UNIQUE KEY one_primary` is the D1 guarantee: the database, not application code, prevents two
primary owners.

### 2.2 Capabilities

Registered by `class-claim-capabilities.php`, mapped to roles through a **must-use plugin** so a
User Role Editor save cannot strip them:

`nvoos_claim_view`, `nvoos_claim_edit_operational`, `nvoos_claim_edit_sensitive`,
`nvoos_claim_manage_team`, `nvoos_claim_transfer`, `nvoos_claim_resolve_dispute`.

`premium_member` is re-scoped to a billing marker (§5.4 of the proposal). No capability is granted
to it implicitly.

### 2.3 Backfill

`wp nvoos-claims backfill` — for every published `listings` post:

1. derive `listing_key` = `slug` + `-` + `substr(sha256(post_id|slug), 0, 8)`;
2. write `nvoos_claim_status = unclaimed` post meta;
3. **do not** set an owner. The single existing author is editorial staff; granting it ownership
   would reproduce the "one account owns everything" anti-pattern visible in the data.

Idempotent: re-running must not create a second key for the same post. Store the mapping in post
meta `_nvoos_listing_key`.

### 2.4 Acceptance

- [ ] Tables exist, `dbDelta` is idempotent across two runs.
- [ ] All 85 listings have a `listing_key`; a second backfill changes nothing.
- [ ] Attempting to insert a second `primary/verified` row for one listing fails at the DB.
- [ ] Capability matrix test: primary/manager/read_only/admin × six capabilities.

---

## 3. Phase 1 — WordPress portal and verification (8–10 dev-days)

> **SUPERSEDED — do not build.** This phase described a CMS-side portal
> (JetEngine Profile Builder + the six JetFormBuilder forms) as a stopgap while
> the Astro account surface did not exist. Phase 3 replaced it: owners sign in
> on the forged site, and the write guard (merged in #8953) deliberately refuses
> JFB edits to a published listing's title, status, slug and claim-managed
> fields. Two pieces of this phase were still worth keeping and shipped
> elsewhere: verification (email/phone/DNS) lives in the bridge verifier, and the
> field-level moderation queue is the `/listings/{key}/edits` surface. The rest
> of this section is kept for history only.

**Goal:** a real owner claims a real listing end-to-end on staging, without the Astro surface.

### 3.1 Surfaces

- **Public CTA** on the staging listing page: `Claim this listing` (hero-adjacent).
- **Portal** at a JetEngine Profile Builder page: `My listings`, `Claim status`, `Edit`, `Team`.
- Reuse the three existing edit forms (`Edit Listing`, `Edit Brand`, `Edit Listing and Assign
  Brand`) for operational fields; they write through the claim check, not around it.

### 3.2 Verification ladder

| Step | Implementation | Auto-pass rule |
|---|---|---|
| Email domain | send code to an address on the listing's website host | low-risk category **and** registrable domain matches |
| Phone/SMS | **Twilio Verify** (managed): $0.05/success + SMS fee, attempt caps and Fraud Guard built in | code returned |
| DNS | TXT at `_nvoos-verify.<host>` **or** file at `/.well-known/nvoos-verify.txt` | token found on authoritative NS **and** 1.1.1.1/8.8.8.8 |
| Document | upload → manual queue | reviewer approves |
| Licence | number + legal name against the state registry | exact match; mismatch → manual |

Rules encoded from the evidence:

- **Phone alone never authorises a transfer.** It may verify a claim; transfer requires
  re-verification by the recipient.
- **Any change of phone or website domain re-arms verification** on that listing.
- SMS without attempt caps is an OTP brute-force and SMS-pumping vector — Twilio Verify provides
  the caps; do not hand-roll.
- DNS TXT cannot coexist with a CNAME at the same name; document the fallback to `/.well-known/`.
- KYC (Phase 5) is billed **per attempt**, not per pass — cache the result against the user and
  listing, and never re-run on a re-claim by the same verified user.

### 3.3 Moderation (D5)

`nvoos_listing_edits` rows are created per field. The admin queue shows a **field-level diff**
against `base_revision` using `wp_get_post_revision()`. Approve → write the field + audit event;
reject → audit with reason code. Whole-record `pending` status is *not* used for edits, only for
new listings.

### 3.4 Email matrix

Four statuses, distinct subjects and bodies, placeholder tags, plus an admin alert — the pattern
Listeo ships and the one owners actually expect:

`claim_received`, `claim_approved`, `claim_rejected` (must include a reason **and** an appeal
link), `claim_disputed`. Add `claim_expiring` in Phase 4.

### 3.5 Acceptance

- [ ] A real owner claims a real listing; every transition writes one audit row.
- [ ] A sensitive edit lands in the queue with a visible diff and does not touch the live post.
- [ ] Rejection email contains a reason and a working appeal path.
- [ ] `claim` on an already-claimed listing creates a `disputed` row rather than a second primary.
- [ ] Phone-only claim cannot transfer.

---

## 4. Phase 2 — bridge auth + claims API (5–6 dev-days)

**Goal:** a machine surface the Astro site can use, with the security properties tested, not
asserted.

### 4.1 New bridge files

```text
includes/rest/class-nvoos-forge-bridge-claim-base.php  session + listing lookup, namespaced NS
includes/rest/class-nvoos-forge-bridge-auth.php        /auth/*
includes/rest/class-nvoos-forge-bridge-claims.php      /claims/*
includes/rest/class-nvoos-forge-bridge-listings.php    /listings/* (+ /edits, /managers)
includes/claims/class-nvoos-forge-bridge-tokens.php    portal tokens (D6)
includes/claims/class-nvoos-forge-bridge-edits.php     field queue + sanitizers (D5)
includes/claims/class-nvoos-forge-bridge-throttle.php  per-key fixed window
```

Schema 1.1.0 adds `nvoos_claim_sessions` and `nvoos_claims.transfer_of`.

**Shipped** (branch `feat/nvoos-claims-rest`): all three controllers, the token store, the edit
queue and its moderation routes, and `tests/test-claims-rest.php` (invariants 1–3, 5, 7, 8 plus
the manager/transfer and single-owner cases). Deliberately deferred to Phase 4: expiry wiring
(`Repository::expiring()` + CLI `expire` already exist) and dispute resolution by staff.

### 4.2 Auth flow (D2)

1. `POST /auth/request-code { email }` → always `202` (no account enumeration). Code stored as
   **sha256**, TTL 10 min, single use, attempt counter.
2. `POST /auth/exchange { email, code }` → atomic consume (`DELETE … RETURNING`-equivalent;
   read-then-delete is replayable). Returns a **60-second HMAC assertion**:
   `{ sub, purpose, exp, nonce, caps, listings[] }`.
3. The response also carries `portal.token` (D6): 32 random bytes, stored only as a sha256 hash.
   The Astro BFF keeps it server-side and stores nothing but its own session id in
   `__Host-nvoos_session` (`HttpOnly; Secure; SameSite=Lax`); every BFF → bridge call sends it as
   `Authorization: Bearer`. Logout revokes the family, so a stolen cookie dies with the row.
   Astro never verifies an assertion itself, so no signing secret leaves the bridge.

Why not the alternatives (all tested against documented behaviour):

| Option | Why rejected |
|---|---|
| Application Passwords | Full user capability set over REST, no scoping, no revocation on password change, bypasses most 2FA plugins |
| Long-lived JWT in localStorage | XSS-readable, unrevokable until secret rotation |
| WP auth cookie cross-origin | Host-only unless `COOKIE_DOMAIN`; Safari ITP/Firefox block third-party cookies outright → login loops |
| Shared cookie on `.nugl.com` | Works **only** if the account surface is on `nugl.com`; the Velocity preview host is a different registrable domain, so the BFF session is the portable answer |

### 4.3 Endpoints

As specified in the proposal §5.3, with these additions from research:

- `POST /auth/request-code`, `/auth/exchange`, `/auth/logout`
- `GET  /claims/mine` — claims + listing summaries + verification state
- `POST /claims` — re-checks ownership **server-side at submit** (the "requests from older forms"
  trap), never trusts the rendered button
- `POST /claims/{id}/verify`, `/dispute`, `/transfer`
- `PATCH /listings/{key}` — allowlist by sensitivity class; returns `pending` for sensitive fields
- `POST /listings/{key}/managers`
- `GET  /claims/events`

### 4.4 Security invariants → tests

Each of these is a failing test first, then a fix:

1. Session cannot be minted from the build application credential.
2. `PATCH /listings/{key}` rejects every field not in the caller's sensitivity allowlist.
3. A claim row's capabilities are re-derived per request, never read from the session payload.
4. Rate limits: per user and per IP; the existing `forms-core` Gate ladder is reused so the
   controls are one implementation, not two.
5. Every mutation emits exactly one audit row, including failures.
6. Evidence blobs are written outside the webroot; logs carry `evidence_hash` only.
7. Replaying an OTP twice fails the second time.
8. A `disputed` claim blocks `PATCH` on the contested fields.

**Bypass discipline (learned from Directorist's "administrator approval bypass through REST API"
fix):** every write surface — REST, WP-CLI, admin AJAX, JetFormBuilder `insert_post` — is assumed
to bypass until it is gated. The JFB edit forms must run the same claim check as the REST route.

### 4.5 Acceptance

- [x] Auth matrix green across primary/manager/read_only/admin/anonymous.
- [x] Invariants 1–8 each have a named test (invariant 4's per-user limiter is covered by
  `Throttle`; its per-IP ladder is asserted in `request-code`).
- [x] A manager can edit operational fields and cannot transfer.
- [x] Rate limit returns a paced `429` with `Retry-After`.

---

## 5. Phase 3 — Astro account surface and public badge (8–10 dev-days)

**Goal:** owners work on the premium site, not in wp-admin; the public pages reflect claim state
without a rebuild.

### 5.1 Forge / site changes

| File | Change |
|---|---|
| `nvoos.json` | `claims: { enabled, portalBase: "/account", verify: {...} }` |
| `lib/places-claims.ts` (new) | emit the claims JSON route + claim-state helper |
| `lib/claims-ui.ts` (new) | `ClaimCTA`, `ClaimedBadge`, `LicenceLine`, `VerificationStatus` |
| `templates/blog/src/pages/account/index.astro` | SSR dashboard |
| `templates/blog/src/pages/account/[key].astro` | listing detail + edit + team |
| `templates/blog/src/pages/places-claims.json.ts` | cached claim state for the badge |
| `templates/blog/src/components/place/ClaimBand.astro` | CTA placement, hero-adjacent |

Routes are emitted **only** when `claims.enabled`, so the preset stays opt-in and the drift gate
(126) covers the new files.

**Shipped** (branch `feat/nvoos-claims-phase-3`): the account surface is generated by the forge
(`lib/places-claims.ts` → `claimsRouteFiles()`), not committed as template files, for the same
reason the places catalogue is generated: the page is a pure function of the profile, and a
template file would be copied into every site whether or not it opts in. Three files differ from
the table above:

- `lib/places-claims.ts` renders the config, the BFF helper, the five API routes, both account
  pages, the state endpoint and `ClaimBand` — the `claims-ui.ts` split was not worth a second
  module for one component.
- The verified badge already existed (`record.claim.approved` → `.place-badge--verified`), so no
  separate `ClaimedBadge` was added; `ClaimBand` renders only for
  `record.claim.claimable && !record.claim.approved`.
- `LicenceLine` stays in Phase 5 with the licence fields it needs.

Gating is enforced twice: `claimsErrors()` refuses the profile **before any write** (static tier,
non-http `apiBase`, protocol-relative `portalBase`, `__Host-` on a non-https profile), and
`claimsEnabled()` keeps the files out of an unclaimed project entirely.

The badge's freshness comes from a new public bridge route, `GET /claims/state`: one map of
`post_id → verified|disputed` for published listings only, cacheable for five minutes, no account
data. It is the only bridge addition in this phase and it never reveals pending claims, user ids
or addresses.

Not yet proven: the end-to-end login on the managed tier. The unit suite
(`tests/places-claims.test.ts`, 12 cases) and the full forge suite (2,860) cover the generated
strings and the gating, but no page has rendered against a live bridge yet — that is the first
item of the deploy runbook.

### 5.2 Runtime tier

`/account/*` requires the **managed (SSR)** runtime. The static build must not attempt to render
it; scaffold emits `export const prerender = false` for those routes and the profile must declare
the managed tier. This is the trigger for Decision C (§15).

### 5.3 Public badge without rebuilds

- `places-claims.json` is small, cached, and client-fetched — a new claim never blocks a deploy.
- Structured data (`LocalBusiness` + `sameAs` + `ContactPoint`) is baked at build time and
  refreshed by the existing debounced rebuild webhook on `verified`.
- **No cloaking:** unclaimed and claimed pages are both indexable; the badge is additive.

### 5.4 Accessibility and gating

- The claim flow sits **outside** the age gate (owners must reach it); the age gate stays for
  consumer content.
- Badge state is conveyed by text, not colour alone.
- Modal focus management + `aria-live` for verification status.

### 5.5 Acceptance

- [ ] Owner logs in via code, edits an operational field, sees it live on the next refresh.
- [ ] A sensitive edit shows "pending review" and does not change the live page.
- [ ] Badge reflects a newly verified claim within one cache window, with no rebuild.
- [ ] `/account/*` renders under SSR only; static build output contains no account HTML.
- [ ] Axe pass on the claim modal and the dashboard.

---

## 6. Phase 4 — disputes, transfer, team, expiry (5–6 dev-days)

### 6.1 Dispute

Second claimant on a claimed listing → `disputed`, both parties notified, contested fields frozen.
Admin resolution writes `revoked` on the loser (never deletes) and one audit row per party.
Resolution UI shows both evidence sets side by side.

### 6.2 Transfer

Primary owner initiates → recipient must **re-verify** (phone or DNS) → old row `revoked`, new row
`primary/verified`. The `UNIQUE` key makes a double-primary impossible even under a race.

### 6.3 Team

Invite by email → accept link (single use, 7 days) → `manager` or `read_only`. Removing a manager
revokes their sessions for that listing immediately (session payload carries listing scope).

### 6.4 Expiry and drift (D4)

| Event | Behaviour |
|---|---|
| 12 months without re-verification | `claim_expiring` email, 30-day grace |
| Grace elapsed | status → `pending`, listing marked `claim-at-risk` |
| Owner email bounces twice | `claim-at-risk` + admin task |
| Listed domain no longer resolves | re-verify required before next sensitive edit |
| Owner account idle 24 months | `dormant` flag; admin may reassign after documented notice |

### 6.5 Acceptance

- [x] Dispute freezes sensitive edits for both parties.
- [x] Transfer yields exactly one primary owner under a concurrent double-submit test.
- [x] A revoked manager's session cannot mutate that listing.
- [x] An invitation is stored only as a hash, is single-use, and expires in seven days.
- [x] A `read_only` grant can read the account surface and cannot mutate the listing.
- [x] A rejected claim can be appealed once per thirty days, and the appeal re-enters review.
- [x] Expiry job is idempotent and produces the same set when run twice.

**Shipped** (branch `feat/nvoos-claims-lifecycle`): `Claims\Expiry` (hourly sweep, 30-day warning
sent once per claim, twelve-month release), `Repository::expiring_soon()` / `release_owner()`, the
`expired` notification, and `POST /claims/{id}/resolve` with both outcomes. Tests:
`tests/test-claims-lifecycle.php`.

Two deliberate deviations from the text above, recorded so the plan stays honest:

1. **Expiry ends `expired`, not `pending`.** A distinct terminal state preserves the twelve-month
   history and keeps "never claimed" separate from "lapsed"; the listing returns to the queue
   either way (`Keys::set_state('unclaimed')`).
2. **Transfer acceptance is the re-verification.** The recipient must already hold a portal
   session, which is only mintable from a code sent to the account's own address; asking for a
   second phone/DNS proof at accept time adds a step without adding proof.

**Shipped** (branch `feat/nvoos-claims-team-appeals`): `Claims\Invites` (schema 1.2.0,
`nvoos_claim_invites`), `Capabilities::grantable_roles()` = `manager` + `read_only`, the invite
REST routes, `POST /claims/accept-invite`, `POST /claims/{id}/appeal`, and the generated Astro
surfaces (`/api/claims/invite`, `/api/claims/accept-invite`, `/api/claims/appeal`,
`{portalBase}/invite`, plus the team and appeal cards on the listing page). Tests:
`tests/test-invites.php`, plus the forge's `tests/places-claims.test.ts`.

Four research-driven choices, recorded because they are easy to "simplify" back into bugs:

1. **Accept is a POST, and the GET only renders a button.** Mail-security scanners and link
   previewers follow every GET in a message. A GET that consumed the token would burn the
   invitation before the person opened it — a documented failure mode for invite systems. The
   emailed link therefore opens a page whose button posts, and the page never calls the bridge.
2. **The sign-in round trip preserves the token.** An unauthenticated invite page redirects to
   `{portalBase}/?next=<invite url>`; the account index forwards that `next` through both sign-in
   forms and redirects once a session exists. Without this the token is dropped at the login step
   and the invitation is unusable.
3. **One pending invite per address, rotated not accumulated.** Re-inviting updates the existing
   row, so there is never a stack of live links nobody can enumerate. Revoking is a hard delete of
   the row (the token hash goes with it).
4. **`read_only` is grantable only by invitation.** It is not a claim outcome: a person is either
   the verified owner (`primary`) or explicitly invited by that owner. This keeps the claim ladder
   (email/phone/DNS) about ownership, and team access about the owner's consent.

Operational note: schema 1.2.0 lands on the next plugin activation; `Invites::sweep()` joins
`Licence::sweep()` in the hourly `Expiry::run()` so abandoned invitations do not accumulate.

---

## 7. Phase 5 — licence verification and franchise (5–8 dev-days)

### 7.1 Licence

- Fields: `licence_number`, `licence_type`, `licence_state`, `licence_expires_at`,
  `licence_checked_at`, `licence_source`.
- Check against the state registry (California DCC search is the reference; no unified US API —
  automate per state or provide an admin "checked" action with an evidence link).
- Store the **result**, not the scrape. Re-check on expiry or on any name change.
- California SB 378 (from 1 Jul 2026) makes marketplace verification a legal requirement — treat
  the field as first-class from Phase 0 even though enforcement ships here.

**Shipped** (branch `feat/nvoos-claims-licence`), with the research that shaped it:

- **The legal driver is real and dated.** California SB 378 is operative 1 July 2026 and asks a
  marketplace to disclose *whether* it verifies sellers and to check a valid, unexpired licence
  **on the DCC website**. That is why the record stores `source`, `checked_at` and `evidence`
  alongside the status — "we think it is licensed" is not a defensible record.
- **There is no official DCC API.** The public search at `search.cannabis.ca.gov` is a website
  refreshed roughly daily; the "APIs" sold in front of it are unofficial and break without notice.
  So the bridge never scrapes: a person checks the register, records the outcome and an evidence
  link, and the bridge stores the **result**. Automating per state is deliberately deferred until
  a state publishes a real feed.
- **A rename invalidates the check.** The listing title is hashed at verification time; if it
  changes, `Licence::status()` reports `stale` and the page shows "re-check needed" rather than
  vouching for a differently named business.

What ships:

| Piece | Detail |
|---|---|
| Editable fields | `licence_number`, `licence_type`, `licence_state`, `licence_expires_at` — all **reviewed**, so an owner's change queues as a field-level diff |
| Result metas | `_nvoos_licence_status|checked_at|checked_by|source|evidence|name_hash` (staff-only) |
| Public mirrors | `licence_status`, `licence_checked_at`, `licence_source` so the forged site can render without a bridge call |
| REST | `GET /listings/{key}/licence` (owner/staff), `POST …/licence` (staff: verified / rejected / expired, evidence required for verified, reason required otherwise) |
| Sweep | `Licence::sweep()` runs inside the hourly `Expiry` job |
| Forge | `PlacesRecord.licence` (status, number, type, state, expiry, checked-at, source) and `LicenceLine.astro` on the place page |

Display rules: `verified` is green with type/number/state, expiry and a "Checked <date>" link to the
register; `expired` and `stale` are amber and say so; `rejected` is red; `unverified` (or an absent
record) renders nothing at all.

Tests: `plugins/nvoos-forge-bridge/tests/test-licence.php` (review queue, evidence/expiry
requirements, publish, rename → stale, sweep, non-staff refusal) and
`examples/nvoos-astro-forge/tests/places-licence.test.ts` (normaliser, non-http source dropped,
component emitted, unverified hidden).

Not shipped: §7.2 franchise, which is a separate slice.

### 7.2 Franchise

- `brands` becomes the franchise container; `listings` gain `_nvoos_brand_id`.
- A brand-level claim grants cross-location **read-only** visibility.
- Franchisor edit rights are **opt-in per listing**, recorded on the claim row — mirroring the
  absence of any platform-wide rule.
- Backfill candidate links by name/slug match into a review queue; never auto-link (the
  `pair-listing-form` intent was never materialised, so there is no data to migrate, only guesses).

---

## 8. Derivation contract (Option A)

### 8.1 Direction

```text
staging (record)                      local container (projection)
listings + brands + claim status  ──►  mcp_ai_place + facets
```

Run **before** every build, on the workstation (this is what "A now" means until C lands).

### 8.2 Requirements

- **Idempotent:** upsert by `listing_key`, never by title.
- **Watermarked:** store last successful `modified_gmt` per source; a re-run with no changes must
  write nothing.
- **Lossless for the fields the site renders:** title, slug, summary, address, coordinates, phone,
  website, categories, locations, tags, logo, gallery, rating, `claimStatus`, `licence`.
- **Deletes are explicit:** a listing removed on staging is unpublished locally, not deleted, so
  the URL survives long enough to redirect.
- **Drift gate:** compare counts + a hash of the rendered claim state; fail the build when they
  disagree rather than publishing stale ownership.

### 8.3 Command shape

```text
forge places derive --from staging --to local --watermark .forge-cache/derive.json
```

Implementation may extend an existing migration feed if the places preset ships one; otherwise it
is a new script under `examples/nvoos-astro-forge/scripts/`. Either way the four properties above
are the contract, and a test fixture must cover: new listing, edited listing, deleted listing,
claim status change.

---

## 9. Retention and privacy

| Data | Keep | Where |
|---|---|---|
| Claim metadata (who, when, method, decision) | life of the claim + limitation period (6 years reference) | `nvoos_claims` + `nvoos_claim_events` |
| Evidence blob (ID, utility bill) | **delete on final decision**; 30-day appeal buffer | outside webroot |
| Evidence hash | with the metadata (proves what was checked) | `nvoos_claims` |
| IP / user agent | 90 days, hashed | events table |
| Consent version | with the claim | `nvoos_claims` |

DSAR: export the claim file and delete evidence without breaking the ownership record. A claim
file is personal data — the export path must exist before the first real claim.

---

## 10. Test matrix

| Layer | Coverage |
|---|---|
| Unit | state machine (all transitions incl. illegal ones), `listing_key` derivation, capability matrix |
| Integration | schema `dbDelta` idempotency, OTP atomic consume, audit row per mutation |
| Security | invariants §4.4 (eight named tests), ownership re-check on submit, bypass via JFB `insert_post` |
| E2E | claim → verify → edit → moderation → badge; dispute; transfer |
| Build | derive idempotency + drift gate; claimed page structured data snapshot |
| A11y | claim modal, dashboard, badge (no colour-only state) |
| Regression | the 775-page build still passes; forms bridge unchanged |

---

## 11. Observability

| Metric | Alert |
|---|---|
| Claims created / verified / rejected / disputed per day | rejection rate > 40% (verification too strict or abuse) |
| Verification attempts per user | > 5 in 24 h → flag |
| OTP send failures | > 5% → provider issue |
| Time in `pending` | p95 > 72 h → staffing |
| Fallback to `manual` | > 30% → automate a method |
| Derive drift events | any → block deploy |

---

## 12. Rollback

- `claims.enabled = false` in the manifest removes the public CTA and the account routes on the
  next build; claims already recorded are untouched.
- Bridge: `nvoos_forge_claims_enabled = 0` disables every new route (404, not 500 — the same
  lesson as the forms bridge's disabled state).
- Schema stays on disk; disabling never drops tables.
- Session kill switch: bump the assertion secret to invalidate every outstanding session.

---

## 13. Migration runbook (85 listings, 10 brands)

1. Deploy bridge 0.7.0 with claims **disabled**; run schema migration.
2. Run `backfill` → 85 `listing_key`s, all `unclaimed`.
3. Enable the **admin-only** claim surface; staff-perform two pilot claims on internal listings.
4. Verify audit rows, emails, moderation queue, and the derived `claimStatus` in the projection.
5. Enable the public CTA for 10% of categories; watch rejection rate for a week.
6. Enable globally; seed an outreach list of the top 50 unclaimed listings (unclaimed is a sales
   signal for the CRM, not a data defect).

---

## 14. Effort

| Phase | Dev-days | Depends on |
|---|---|---|
| 0 Foundations | 3–4 | D1 confirmed |
| 1 WP portal + verification | 8–10 | 0 |
| 2 Bridge auth + API | 5–6 | 0 |
| 3 Astro account + badge | 8–10 | 2, managed runtime |
| 4 Disputes/transfer/expiry | 5–6 | 1, 2 |
| 5 Licence + franchise | 5–8 | 1, 4 |
| **Total** | **34–44** | |

Phase 3 is the one that needs the managed tier; Phases 0–2 and 4 can run on staging alone.

---

## 15. Decision C — scheduled

**Trigger:** the site is ready to run the managed (SSR) tier in production.

Cutover checklist:

1. Staging exposes the places feed (or the forge reads `listings` directly) over REST with a
   **read-only** application credential — distinct from the build credential, which must never
   mint a session.
2. `placesSourceOrigin` points at staging; the local container is retired or relegated to
   scratch.
3. Derive step removed from the build; drift gate repurposed to compare CMS vs deployed artifact.
4. Build becomes CI-capable for the first time (today it requires `127.0.0.1:8097`).
5. Rollback: repoint the origin and re-run derive; no data migration involved, because claims
   reference `listing_key`, not a CMS-specific id.

**That last point is why D1 chose a canonical key.** Option C becomes a configuration change, not
a data migration.

---

## 16. Acceptance gates (summary)

| Gate | Blocks |
|---|---|
| G1 schema + backfill + capability matrix | Phase 1 |
| G2 end-to-end claim on staging | Phase 2 |
| G3 eight security invariants green | Phase 3 |
| G4 a11y + badge without rebuild | Phase 4 |
| G5 dispute/transfer race tests | Phase 5 |
| G6 licence mismatch routes to manual | release |
| G7 derive drift gate | any deploy |
| G8 DSAR export + evidence deletion | first real claim |
