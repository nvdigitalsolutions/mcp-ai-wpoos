# Proposal 197 — Claimable listings, owner accounts and self-service management

- **Status:** Draft for approval
- **Date:** 2026-12-13
- **Surface:** Astro Forge (`examples/nvoos-astro-forge`), `nvoos-forge-bridge`, WordPress CMSs (staging + local build mirror)
- **Related:** 114 (form bridge), 126 (generated-artifact drift), 138 (form transport), 143 (service exchange), 171 (bridge selection), 195/196 (CRM surfaces)
- **Companion:** `197-claimable-listings-and-owner-accounts-implementation-plan.md` — phases, schemas, API contracts, security tests, migration runbook, effort

---

## 1. Summary

The directory is a **one-way projection**: WordPress publishes, Astro renders, nobody owns
anything. The staging CMS still carries the scaffolding of a claim/manage product — brand and
listing post types, six JetFormBuilder forms for creating/editing them, JetEngine Profile
Builder, Jet Reviews, and leftover membership roles — but **no ownership data exists**. Every
one of the 85 listings is authored by a single account, and there is no claim, owner or manager
record anywhere in the database.

This proposal adds the missing half:

1. an **ownership record** (owner-of-record, managers, immutable audit),
2. a **verification ladder** appropriate to a regulated vertical,
3. a **self-service surface** that starts on WordPress and graduates to an Astro SSR account
   area, and
4. a **bridge API** that lets a static site expose authenticated writes without becoming a
   server.

The recommendation is deliberately two-phase: ship claims on the CMS that already has the forms
and the review data (weeks), then move the experience to the Astro site once the model is proven
(month).

---

## 2. What actually exists (verified 2026-12-13)

### 2.1 CMS inventory

| Item | Finding |
|---|---|
| Theme | Newspaper (TagDiv) |
| Directory CPTs | `listings` (85 published), `brands` (10 published) |
| Taxonomies | `listing-categories`, `services`, `brand-categories` (+ `_yoast_wpseo_primary_*`) |
| Plugins | `jet-engine` 3.9.3, `jet-blocks`, `jet-reviews` 3.1.3, `jet-search`, `jet-smart-filters` 3.9.0, `jetformbuilder` 3.6.8.4 (+ Stripe, PayPal subscriptions, Save Progress, Select Autocomplete), `user-role-editor` |
| JetEngine modules | `custom-content-types`, `maps-listings`, `booking-forms`, `dynamic-visibility`, **`profile-builder`**, `data-stores`, `listing-injections`, gallery, qr-code, calendar |
| CCTs defined | **None** (module on, no definitions) |
| Relations | **None** (`jet_engine_relations` absent) |
| Meta boxes | `jet_engine_meta_boxes` present but empty — fields are written by JFB `insert_post` |

### 2.2 Stored field names

- **listings:** `listing-address`, `listing-announcement`, `listing-email`, `listing-gallery`,
  `listing-gps`, `listing-gps-object`, `listing-headline`, `listing-logo`, `listing-phone`,
  `listing-website`, `facebook-username`, `instagram-username`, `linkedin-username`,
  `twitter-username`, `post_views_count`, Jet Reviews keys, `_thumbnail_id`.
- **brands:** `brand-email`, `brand-gallery`, `brand-logo`, `brand-phone`, `brand-slogan`,
  `brand-website`, `brand-zip`, `vimeo`, socials, Jet Reviews keys.

### 2.3 Self-service forms that already exist

| Form | ID | Shape |
|---|---|---|
| New Listing (JetForms) | 21891 | `_title`, `_thumb`, logo, headline, announcement, address, GPS, phone, email, website, services, categories, body |
| Edit Listing (JetForms) | 21968 | same, minus services/categories |
| Edit Listing and Assign Brand (JetForms) | 22171 | Edit + `user-brands-form` |
| New Brand (JetForm) | 21717 | `user_id`, logo, title, website, slogan, email, phone, zip, socials, vimeo, services, brand categories |
| Edit Brand (JetForm) | 21750 | Edit + `pair-listing-form` |

These are the seed of the owner dashboard. They are **not** access-controlled per listing today,
and the `user-brands-form` / `pair-listing-form` association was never materialised — no
brand↔listing meta key exists in either post type.

### 2.4 Ownership reality

| Signal | Value |
|---|---|
| Distinct `post_author` across 85 listings | **1** |
| Listings with `post_author = 0` | 0 |
| Claim/owner/user meta keys on listings or brands | **none** |

### 2.5 Roles and membership debris

`standard_member` and `premium_member` exist (User Role Editor), with `_mepr_*` meta on listings
and `_mepruserroles_*` on users — **MemberPress is not installed**. The roles are orphans from a
previous membership design. They should be reused (see §6.4) or retired, not silently inherited.

### 2.6 Two CMSs, one of them the build source

The Astro catalogue is **not** read from staging. It is read at build time from the local
container:

```text
placesSourceOrigin = http://127.0.0.1:8097
placesRestBase     = /wp/v2/mcp_ai_place
facets             = wp/v2/mcp_ai_place_type|location|tag
```

`nugl-wp` + `nugl-db` are up; `mcp_ai_place` answers. Protected facts (address, coordinates,
hours) require `WP_APPLICATION_USER` / `WP_APPLICATION_PASSWORD`, and the loader warns loudly
when they are missing.

> **Decision D1 (blocking):** which CMS is the system of record for listings?
> Today: staging holds the editorial data (`listings`, `brands`), the local mirror holds the
> `mcp_ai_place` projection the site builds from. Claims must attach to **one** of them, and the
> other must become a derivation. Recommendation in §5.1.

---

## 3. Industry evidence (what good looks like)

Condensed from platform documentation and policy; full sources in §12.

### 3.1 Verification proves *control*, never title

| Platform | Methods |
|---|---|
| Google Business Profile | phone/SMS, email, live video call, recorded walkthrough, postcard (not universal), Search Console; bulk at 10+ locations |
| Yelp | automated call to the listed number, or email/SMS code |
| TripAdvisor | claim + identity/affiliation check (phone, photo ID, documents), ~5 days |
| Apple Business Connect | document review (licence/utility bill) or **DNS TXT**; D-U-N-S/EIN secondary |
| Bing Places | PIN by phone, mail, email or text |
| Trustpilot | email on the business domain → DNS/domain verification → bank account on paid plans |
| G2 | work email on company domain (freemail rejected) + research-team vetting |
| Clutch | Google/LinkedIn/company email; "Verified" adds registration + credit check |

**Implication.** No single method is sufficient across a directory with 85 mixed businesses.
A ladder with escalating evidence and a manual fallback is the norm, not an over-engineered
choice.

### 3.2 Ownership is a role model, not a boolean

- Google: exactly **one primary owner**, plus owners/managers; only the primary owner can
  transfer. "Request access" emails the incumbent, who has ~7 days before appeal.
- Apple: Administrator vs read-only team roles.
- Yelp: up to 15 users with **identical** access — the documented anti-pattern.
- Franchising: **no platform rule**; ownership is contractual. Ex-franchisee profiles left
  claimed are a known failure mode.
- Dormant accounts: Google may delete accounts inactive for 2 years — an ownership-continuity
  risk that a directory must handle explicitly.

**Implication.** Model primary owner + managers + read-only, enforce one primary owner with a
uniqueness constraint, and give transfer/dispute first-class states.

### 3.3 The states most directories omit

Industry pattern: `unclaimed → pending → verified → rejected → disputed`.

**`disputed` is the one that matters** and the one usually missing. Naive "first approval wins"
flows create duplicate ownership with no way out.

### 3.4 Abuse surface

- Open "suggest an edit" (Google's model) is the largest sabotage surface — reactive moderation
  of hours/phone/category changes is well documented.
- Phone/SMS is weak evidence: numbers are reassigned, VoIP is cheap.
- Domain-email verification excludes franchisees and agencies operating on brand domains.
- Document review creates PII-handling obligations.

**Implication.** Risk-based verification, edit-then-moderate on sensitive fields, and an
immutable audit trail.

### 3.5 Regulated-vertical overlay (cannabis)

- **Age gate before content** is a live legal requirement in several states (MD explicitly;
  CA/CO/NY variants). The public site already has an age gate — the **claim portal must not be
  gated**, or owners cannot get to their dashboard.
- **Licence verification is becoming mandatory**: California SB 378 (from 1 Jul 2026) requires
  online cannabis marketplaces to verify sellers against the state licence lookup; Leafly and
  Weedmaps require the listing DBA to match the legal name.
- Treat **"licensed" and "owned/claimed" as two separate checks**. Store licence number, type and
  expiry; re-check periodically.

### 3.6 What the directory products actually ship (and what they miss)

Reviewed: GeoDirectory (Claim Listings add-on), Directories Pro, Listeo, MyListing, Brilliant
Directories, Sabai Directory.

| Product | Model worth copying | Gap |
|---|---|---|
| GeoDirectory | Claims in **custom tables**, not post meta; admin queue; approval reassigns owner + sets an `Is Claimed` field and Verified badge | Three modes including "auto-approve on payment" |
| Directories Pro | Claims are a **first-class record** with their own status; configurable evidence field; "my claims" list for the claimant | — |
| Listeo | The **email matrix**: distinct subjects/bodies per status plus an admin alert | Ships an **instant-approval** toggle — the anti-pattern |
| Sabai | Owner carries **Claimed Date and End Date** — the only product modelling expiry | — |
| Brilliant Directories | Claim as a paid signup funnel with lead management | No evidence step at all |
| MyListing | Claim requests under the user dashboard | Ownership rides on `post_author` (no separate record) |

**The parity gap to beat:** every product moderates the *whole record* (the listing flips to
`pending`). None surfaces a **field-level pending-edit diff**, even though WordPress revisions
already provide the primitive. That is a small amount of work with a disproportionate effect on
trust — and it is what prevents "owner quietly changes the phone number".

**Anti-patterns documented in the field**, all of which this design rejects:

- instant approval (a verified badge that anyone can take becomes meaningless);
- a claim that **creates a new listing** instead of binding to the existing one (duplicate
  explosion);
- rejection with **no reason and no appeal path**;
- charging for edit rights (support and dispute load);
- trusts the rendered button instead of re-checking ownership at submit (the "requests from older
  forms" bug class);
- a write surface that bypasses the gate — Directorist shipped a fix for exactly this
  ("administrator approval bypass through REST API").

---

## 4. Target model

### 4.1 Claim states

```text
                    ┌──────────── rejected ◄── evidence fails
                    │
unclaimed ──claim──► pending ──verify──► verified ──revoke──► revoked
   ▲                   │  ▲                  │
   │                   │  └── appeal ────────┘
   │                   ▼
   └────────────── disputed ◄── second claimant / incumbent objects
```

`disputed` freezes self-service edits on the contested fields until an admin resolves. `revoked`
keeps history (soft state, never delete).

### 4.2 Ownership record (new)

One table, not post meta — it needs a unique constraint, an audit trail and queryable state.

```text
nvoos_claims
  id                bigint PK
  listing_key       varchar(64)   -- canonical listing identity (see D1)
  user_id           bigint
  role              enum(primary, manager, read_only)
  status            enum(pending, verified, rejected, disputed, revoked)
  method            enum(email_domain, phone, dns, document, licence, manual, invite)
  evidence_ref      varchar(255)  -- hash/opaque ref to stored evidence, never the blob
  verified_at       datetime NULL
  verified_by       bigint NULL
  dispute_of        bigint NULL   -- FK to the claim being contested
  created_at        datetime
  updated_at        datetime
  UNIQUE KEY one_primary_per_listing (listing_key, role, status)  -- partial semantics in app layer

nvoos_claim_events   -- append-only
  id, claim_id, actor_id, action, field, old_value, new_value, ip_hash, created_at

nvoos_listing_edits  -- moderation queue for sensitive fields
  id, listing_key, claim_id, field, proposed_value, status(pending, approved, rejected), reviewed_by, reviewed_at
```

Why a table rather than `postmeta`:

- `UNIQUE` on the primary owner is enforced by the database, not by hope.
- The audit trail must be append-only and queryable per actor.
- Claims must survive a listing re-key (migration, dedupe, re-import).

**Denormalised read field:** write `nvoos_claim_status` into the listing projection so the static
site can render the badge without joining.

### 4.3 Field sensitivity classes

| Class | Fields | Default behaviour |
|---|---|---|
| **Sensitive** | name, address, category, licence number, phone | edit-then-moderate |
| **Operational** | hours, description, announcement, photos, gallery | live edit |
| **Social** | instagram/facebook/linkedin/twitter, vimeo | live edit |
| **Protected** | claim status, owner, verification evidence, reviews | never owner-writable |

This split is what stops a compromised or hostile owner account from moving a listing's phone
number to a competitor — the exact sabotage pattern seen on Google.

### 4.4 Roles and capabilities

Do not overload `standard_member` / `premium_member` with edit rights. Add explicit capabilities
and map them:

| Capability | primary | manager | read_only | admin |
|---|---|---|---|---|
| `nvoos_claim_view` | ✓ | ✓ | ✓ | ✓ |
| `nvoos_claim_edit_operational` | ✓ | ✓ | | ✓ |
| `nvoos_claim_edit_sensitive` | ✓ | ✓ | | ✓ |
| `nvoos_claim_manage_team` | ✓ | | | ✓ |
| `nvoos_claim_transfer` | ✓ | | | ✓ |
| `nvoos_claim_resolve_dispute` | | | | ✓ |

`premium_member` becomes a **billing/feature** marker (multiple listings, featured placement,
review responses) rather than an authorisation shortcut.

---

## 5. Architecture

### 5.1 Decision D1 — system of record

| Option | Assessment |
|---|---|
| **A. Staging is the record; local mirror derives** | Matches editorial reality. Claims live beside the data editors maintain. Requires a documented, idempotent derivation into `mcp_ai_place` for the build. |
| B. Local `mcp_ai_place` is the record | Fastest for the site, worst for operations: the mirror is a container that already died once, and no editor works there. |
| C. Consolidate on staging and point the build at it | Cleanest long term; needs the staging REST surface to serve `mcp_ai_place` (or the forge to read `listings`), plus protected-meta credentials. |

**Recommendation: A now, C as the end state.** Write claims on staging, keep the build reading a
deterministic projection, and schedule the consolidation as its own track. Do **not** build
claims against a local container.

### 5.2 Identity and session

WordPress stays the identity provider. Astro never stores passwords.

| Phase | Surface | Auth |
|---|---|---|
| **P1** | WordPress-side portal on staging (JetEngine Profile Builder + the six existing JFB forms) | native WP login + capability checks |
| **P2** | Astro SSR `/account` (managed runtime) | bridge-minted session §5.3 |

P1 is deliberately unglamorous: it validates the state machine and the verification ladder
against real owners before any Astro work, and it reuses forms that already exist.

P2 exists because a premium directory should not send owners to a WordPress admin theme. It needs
the forge's **managed** runtime (SSR) — a static build cannot hold a session.

**The mechanism is a one-time code → 60-second signed assertion → BFF session** (Decision D2):

1. the owner requests a code on the frontend; the bridge stores a **hash** of it with a 10-minute
   TTL, a single-use flag and an attempt counter;
2. exchange consumes the code **atomically** (read-then-delete is replayable) and returns an HMAC
   assertion bound to user, purpose, expiry and nonce;
3. the Astro server verifies it and mints its **own** session cookie (`__Host-`, `HttpOnly`,
   `Secure`, `SameSite=Lax`) with rotation and reuse detection.

The alternatives are documented and rejected:

| Option | Why it cannot be used for owners |
|---|---|
| Application Passwords | The user's **full** capability set over REST, no scoping, not revoked by a password change, and it bypasses most 2FA plugins |
| Long-lived JWT in localStorage | XSS-readable and unrevokable short of rotating the secret |
| WP auth cookie cross-origin | Host-only unless `COOKIE_DOMAIN` is set; Safari ITP and Firefox block third-party cookies outright → login loops |
| Shared cookie on `.nugl.com` | Works only while the account surface is on `nugl.com`; the Velocity preview host is a different registrable domain, so the BFF session is the portable answer |

### 5.3 Bridge API (new, authenticated)

**Placement is forced, not chosen:** staging runs no NV oOS plugin, so the claim engine — schema,
capabilities, verification and REST — must live in `nvoos-forge-bridge`, which is already
installed there. Pro/CRM consumes claims over this API; it must never assume the tables are local.

Mounted under the existing bridge namespace, separate from the public forms route:

| Method | Route | Purpose |
|---|---|---|
| `POST` | `/nvoos-forge/v1/auth/session` | exchange WP credential (app password / one-time code) for a short-lived signed session |
| `POST` | `/nvoos-forge/v1/auth/logout` | revoke |
| `GET` | `/nvoos-forge/v1/claims/mine` | claims + listings for the caller |
| `POST` | `/nvoos-forge/v1/claims` | start a claim (`listing_key`, `method`) |
| `POST` | `/nvoos-forge/v1/claims/{id}/verify` | submit evidence for a method |
| `POST` | `/nvoos-forge/v1/claims/{id}/dispute` | raise/respond to a dispute |
| `POST` | `/nvoos-forge/v1/claims/{id}/transfer` | primary-owner transfer (re-verify required) |
| `PATCH` | `/nvoos-forge/v1/listings/{key}` | owner edit; field allowlist by sensitivity class |
| `POST` | `/nvoos-forge/v1/listings/{key}/managers` | add/remove manager by email |
| `GET` | `/nvoos-forge/v1/claims/events` | audit trail for the caller's listings |

**Security invariants** (each becomes a test):

1. Session cookie is `HttpOnly`, `Secure`, `SameSite=Lax`, scoped to the public origin; CSRF token
   on every mutation.
2. Every handler re-checks `nvoos_claim_*` against the claim row — never trusts the session's
   claimed identity alone.
3. Session cannot be minted from the **build** application credential; that credential is
   read-only and must never be present in a runtime environment.
4. Evidence blobs are stored outside the webroot; only an opaque reference is persisted.
5. Rate limits per user **and** per IP; the existing FormsCore origin/rate ladder is reused.
6. A failed verification attempt is audited and counted; N failures escalate to `manual`.

### 5.4 How claims reach the static site

The public page needs exactly two new facts: *is it claimed* and *who to contact*. Options:

| Approach | Cost | Verdict |
|---|---|---|
| Client fetch of claim badge | one extra request, no rebuild | **use for the badge** |
| Rebuild on every claim | minutes, thrash | no |
| Rebuild on `verified` only (debounced webhook) | one rebuild per approval | **use for structured data** |

Recommended split: render the unclaimed/claimed **badge** from a small JSON endpoint
(`/places-claims.json`, cached, client-fetched) so a claim never blocks a rebuild; include
`claimStatus` in the place record for `LocalBusiness` structured data, refreshed on the existing
bridge rebuild webhook (already debounced).

**SEO constraint:** the badge must not exist only for crawlers. Both unclaimed and claimed pages
are indexable; claimed pages add `sameAs` and a `ContactPoint`, never hide the listing.

---

## 6. Flows

### 6.1 Claim

1. Visitor clicks **Claim this listing** next to the place title (hero-adjacent, not a footer link).
2. Chooses a method from the ladder appropriate to the listing's category risk.
3. Evidence submitted → `pending`. Incumbent (if any) notified with a **7-day** response window.
4. Success → `verified`; primary owner set; audit event; rebuild webhook (debounced).
5. Failure → `rejected` with a reason code and an appeal path to `manual`.

### 6.2 Verification ladder

| Step | Method | Auto-approve when |
|---|---|---|
| 1 | Email on the listing's website domain | low-risk category, domain matches |
| 2 | SMS/call to the listed number | number matches, OTP returned |
| 3 | DNS TXT or `/.well-known/` file on the listed domain | token found |
| 4 | Document upload (licence, utility bill) | **manual review** |
| 5 | Licence number against the state registry | number + name match (**manual if mismatch**) |

Rules from the evidence: email-domain alone is insufficient for high-risk categories; phone alone
is never sufficient for a transfer; and **any** change of phone or domain re-arms verification.

Implementation notes that change the cost model:

- **SMS must be a managed verifier** (e.g. Twilio Verify): roughly $0.05 per success plus the SMS
  fee, and it ships attempt caps and fraud controls. Raw SMS without caps is both an OTP
  brute-force surface and an SMS-pumping cost sink.
- **DNS has no universal token standard.** Use `_nvoos-verify.<host>` TXT *or*
  `/.well-known/nvoos-verify.txt`, query the authoritative nameserver **and** a public resolver,
  and retry for up to 72 h. A TXT record cannot coexist with a CNAME at the same name — document
  the `/.well-known/` fallback.
- **Document/KYC is billed per attempt, not per pass.** Cache the result against the user *and*
  the listing so a repeat claim by the same verified person does not re-bill; prefer a provider
  that offers a reusable verification.
- **US business-entity verification is not automatable today** — there is no unified state API and
  beneficial ownership is not a usable public source. Plan for manual review with an evidence
  link.

### 6.3 Transfer, managers, dormancy

- Transfer requires the **primary owner** to initiate **and** the recipient to re-verify.
  Admin override is possible but audited.
- Managers are invited by email, accept, and hold `nvoos_claim_edit_*` but not transfer.
- Dormancy: 24 months without login → owner flagged `dormant`, listing stays claimed but an admin
  can reassign after a documented notice period.
- **Expiry (D4).** A claim carries `verified_at` and `expires_at`. Twelve months without
  re-verification triggers a warning and a 30-day grace; after the grace the claim returns to
  `pending` and the listing is flagged `claim-at-risk`. A bounced owner email or a listed domain
  that stops resolving raises the same flag — ownership drift is the failure mode no reviewed
  directory product handles.

### 6.4 Franchise / multi-location

No platform gets this right by policy, so it must be a data decision:

- `brands` becomes the **franchise container**; `listings` link to it (the never-materialised
  `pair-listing-form` intent).
- A brand-level claim grants **read-only visibility** across its locations and manager rights only
  where a listing-level claim exists. Franchisor edit rights over a franchisee's listing are
  opt-in per listing, recorded in the claim row.

---

## 7. Astro / Forge changes

| Area | Change |
|---|---|
| Place page | `ClaimCTA` (states: unclaimed / pending / claimed-by-you), `ClaimedBadge`, licence line |
| Data | `claimStatus`, `claimMethod`, `licence` added to `PlacesRecord`; `nvoos_claim_status` in the projection |
| Runtime | `/account/*` behind the managed (SSR) tier; static build unaffected |
| Components | `AccountShell`, `ListingSwitcher`, `VerificationStatus`, `TeamManager`, `AuditTrail` |
| Manifest | `claims: { enabled, portalBase, verification: [...] }` in `nvoos.json`; forge emits the routes only when enabled |
| Build | `places-claims.json` endpoint; rebuild webhook on `verified` |
| A11y | claim flow is **not** behind the age gate; focus management on the modal; no colour-only state |
| Tests | state-machine unit tests, bridge auth matrix, "session cannot be minted from build creds", claimed-page structured-data snapshot |

Forge-level: the `places` preset gains an optional `claims` capability so a future directory gets
the same scaffold; the drift gate (126) covers the new generated routes.

---

## 8. Migration of the existing 85 listings / 10 brands

1. **Backfill** every listing as `unclaimed` with `listing_key` derived from the current slug;
   keep `nvoos_claim_status = unclaimed`.
2. **Do not** assign the existing single author as owner — that account is editorial staff, and
   granting it ownership would create the "one user owns everything" anti-pattern visible in the
   data today.
3. **Brand↔listing linkage** was never stored. Derive candidates by name/slug match into a review
   queue; do not auto-link.
4. **Reviews** (`jet-reviews`) are unaffected; a claimed owner gets reply rights, not deletion.
5. **Roles**: keep `standard_member`; repurpose `premium_member` as a billing marker; add the
   `nvoos_claim_*` capabilities via a small must-use plugin so they survive User Role Editor edits.

---

## 9. Phases and acceptance

| Phase | Deliverable | Done when |
|---|---|---|
| **0** | D1 decision recorded; claim tables + caps; backfill | 85 listings report `unclaimed`; capability matrix passes |
| **1** | WP portal: claim + verify (email, phone, DNS) + edit-then-moderate | A real owner claims a real listing end-to-end; audit row per transition |
| **2** | Bridge auth + `/claims` API + tests | Auth matrix green; session cannot be minted from build creds; rate limits proven |
| **3** | Astro `/account` (SSR) + place-page badge + `places-claims.json` | Owner edits a live listing from the Astro surface; badge reflects state without a rebuild |
| **4** | Disputes, transfer, team management, dormancy | Dispute freezes edits; transfer produces exactly one primary owner |
| **5** | Licence verification (state registry) + franchise model | Mismatch routes to manual; franchisor rights recorded per listing |

**Non-goals for this proposal:** payments/upgrades for premium placement, review solicitation
(see §11), and a public API for third parties.

---

## 10. Risks

| Risk | Mitigation |
|---|---|
| Claiming a competitor's listing (sabotage) | transfer re-verification, `disputed` state, audit, edit-then-moderate on phone/address |
| Evidence PII (licences, bills) | store outside webroot, opaque refs, retention policy, access log |
| Two CMSs drift further | D1 decision + derivation contract with a drift check |
| Owners edit into the build source | writes only via bridge/portal to the record CMS; build credential read-only |
| Empty-state problem (nobody claims) | seed outreach list for the top 50 listings; "unclaimed" is a sales signal, surfaced to CRM |
| Age gate blocks owners | portal is exempt and linked from a non-gated footer/utility area |
| Licence law changes (SB 378) | licence fields are first-class from day 1 even if verification ships in P5 |

---

## 11. Deliberately excluded

**Review solicitation and gating.** Google prohibits selectively soliciting positive reviews, and
Yelp prohibits asking at all; the FTC rule (Oct 2024) bans fake/paid/insider reviews and
suppression. Any "request a review" feature needs its own legal review — it is not a side effect
of claiming, and shipping it casually is a compliance incident.

---

## 12. Sources

- Google Business Profile Help — verification methods, owners/primary owner, request access, bulk
  verification, third-party policy, inactive-account deletion.
- Yelp Support — claiming a page, additional logins, substantial business changes, "Don't Ask for
  Reviews".
- TripAdvisor Owners — claim review process.
- Apple Business Connect — verification (documents, DNS TXT), team roles and permissions.
- Bing Places, Foursquare, Trustpilot, G2, Clutch, Angi — claim and verification requirements.
- FTC final rule banning fake reviews and testimonials (Aug 2024).
- California SB 378 (marketplace seller licence verification, from 1 Jul 2026); California DCC
  licence search; Maryland Cannabis Administration age-verification bulletin.
- Sterling Sky — Google Maps edit moderation / review gating commentary.
- JMG Group — listing-claim system design (state model, duplicate ownership).
- GeoDirectory Claim Listings docs; Directories Pro claiming documentation; Listeo claim-listing
  knowledge base; MyListing claim-request docs; Brilliant Directories claimable-listings add-on;
  Sabai Directory FAQ (claim expiry); Directorist changelog (REST approval-bypass fix).
- WordPress core Application Passwords (5.6 dev note); JWT Authentication for WP REST API and
  WPGraphQL JWT documentation; hosted-identity guidance on third-party cookie blocking (Safari
  ITP, Firefox TCP).
- Twilio Verify pricing and Fraud Guard; AWS End User Messaging SMS pricing and 10DLC registration;
  ACME `_acme-challenge` and comparable DNS-verification token formats; Stripe Identity pricing
  (per attempt) and Persona reusable verifications.
- ICO storage-limitation guidance and TermsFeed on destroying verification evidence once the
  decision is final.

---

## 13. Open questions

1. **D1** — confirm staging as record (§5.1). Blocks Phase 0.
2. Is the local container a permanent build mirror or a temporary scaffold artefact?
3. Does `premium_member` correspond to a live billing product, or is it dead? Determines whether
   Phase 1 ties claim limits to membership.
4. Franchise posture: is a brand-level claim a sales product or a data-integrity tool?
5. Who owns moderation — editorial staff on staging, or the Pro CRM team?
