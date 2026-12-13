# 204 — NUGL as a verified cannabis guide: strategy and path forward

**Status:** proposal — for decision
**Relates to:** 197 (claimable listings and owner accounts), 199 (forge incremental builds),
203 (forge SEO sidecar and place logo)
**Scope:** product strategy for NUGL, and the ordered slices that follow from it

---

## 1. The target, stated honestly

"Weedmaps, but better" is achievable only if "better" is defined against what Weedmaps is
actually good at and what it is actually bad at. Its strengths are structural and not worth
attacking head-on; its weaknesses are the whole opening.

| Dimension | Weedmaps today | Implication for NUGL |
|---|---|---|
| Catalogue | National, tens of thousands of listings, POS-fed menus | Do **not** compete on breadth. A 85-listing corpus loses that fight by three orders of magnitude |
| Menu | Live inventory via POS integrations (Dutchie, Jane, Treez, Flowhub, Meadow, Alleaves, Cova, Blaze, BioTrack…) | Do **not** build a POS sync in v1. Syndicate and deep-link instead (§5) |
| Demand | App installs, brand advertising budget, national SEO | Compete regionally first, where editorial beats volume (§4) |
| Economics | ~$2,807/month average revenue per paying client (Q2 2026); listings quoted from ~$300 to over $30,000/month | There is real willingness to pay in this category. A local guide can price far below and still be profitable |
| Trust | Repeated, documented complaints about stale menus and wrong product/brand data | This is the wedge. NUGL already owns the machinery to fix it (§3) |

The strategic sentence:

> NUGL is not a smaller Weedmaps. It is the **verified, editorially curated guide** to a
> regional market — the one where every listing has a named owner, a checked licence, and a
> date you can trust.

That is a defensible position because it is a *process* position, not a catalogue position.
Catalogue can be copied by scraping. A verified owner relationship cannot.

---

## 2. The evidence for the wedge

Two independent complaint clusters show up across reviews, operator forums and UX audits:

1. **Stale and wrong data.** UX audits of Leafly report the app "frequently displays outdated
   or incorrect information about dispensary locations and product availability, undermining
   its reliability as a resource." Operators on r/weedbiz describe the mirror-image problem on
   Weedmaps: brand pictures and strain information that are wrong, including products "we
   haven't grown in almost 5 years."
2. **Listings that nobody owns.** Paid listings are maintained by an account manager, not by
   the business. When the account lapses, the data rots silently and the consumer cannot tell.

Both failures have the same root cause: **the business is not the custodian of its own record.**
Proposal 197 inverted that for NUGL — a claim is verified by email, phone or DNS, the owner
edits their own fields, sensitive changes go through review, and a claim expires after twelve
months unless re-verified. That is precisely the mechanism the incumbents lack.

The second half of the wedge is editorial. A magazine that writes about the market can say
"this is the best-run dispensary in Long Beach and here is why". A marketplace cannot, because
every listing is a customer. NUGL already has the magazine; the directory should read like it
belongs to it.

---

## 3. What "verified" should mean, concretely

Verification is only a moat if it is **visible**. Three artefacts, all already buildable on
what shipped:

| Artefact | Source | Where it renders |
|---|---|---|
| `Owned by the business` | verified claim (197 §3.2) | listing page, claim band |
| `Licence checked <date>` | `Claims\Licence` (197 §7.1) | listing page, `LicenceLine.astro` |
| `Details updated <date>` | newest audited edit on the claim | listing page, city page sort/filter |

Together they produce a filter no incumbent offers: **"only show me listings a human has
verified this year."** That is a consumer-facing promise, not an internal flag, and it is the
thing to put in the hero copy.

---

## 4. Regional before national

Current corpus: 85 listings, 10 brands, concentrated in California (Los Angeles 15, Desert Hot
Springs 5, Lompoc, Sun Valley, Van Nuys, San Diego, Santa Ana…), with outliers in Oakland,
Santa Barbara, Thousand Oaks and one in Yarmouth.

That is not a national directory and should not pretend to be one. It is the seed of a
**California guide**, and possibly a **Jamaica/Caribbean guide** given the Kaya Herb House
relationship — a market the incumbents serve badly or not at all.

Sequence:

1. **Own California city by city.** A city page is only published when it has ≥5 verified
   listings and at least one piece of local editorial. Below that it is a thin page and
   Google's helpful-content systems treat it accordingly.
2. **Then the Caribbean corridor** (Jamaica first), where NUGL has a brand relationship and
   where Weedmaps' coverage is thin.
3. **Never publish a city page with no local fact.** Programmatic local SEO guidance is
   consistent on this: entity strength (licence number, years operating, certifications,
   verified date) is what separates a page that ranks from one that is filtered.

---

## 5. The menu decision: syndicate, do not sync

The single most expensive mistake available here is to build a POS integration layer. There are
fourteen-plus POS systems in the compatibility matrices, each with its own auth, rate limits and
schema, and the integration is worthless without a commercial agreement with each.

The pragmatic model, and the one that fits an editorial guide:

| Layer | What NUGL stores | What it links to |
|---|---|---|
| Identity | name, address, GPS, phone, hours, licence, categories, services | — |
| **Menu** | a **menu link** plus `menu_provider` (`dutchie`, `jane`, `leafly`, `weedmaps`, `own`) | the dispensary's own hosted menu |
| **Specials** | owner-authored deal text + window + optional image | the listing page and city page bands |
| Products | **not stored** in v1 | — |

This gives the consumer a working menu (the dispensary's own, which is by definition current),
gives the owner a reason to come back to the portal (to update the special), and costs nothing
in partner negotiations. A real product catalogue is a **v2 decision**, taken only if the
special/deal surface proves there is demand for SKU-level browsing.

Deep-link-out is also honest: it never shows a price NUGL cannot honour.

---

## 6. The path, in slices

Ordered by dependency, not by excitement. Each slice is independently shippable and leaves the
site better even if the next one never happens.

### Slice A — Brand ↔ listing links (the franchise foundation)

The blocker found on staging: **10 brands, 85 listings, 0 links.** Brands are a standalone CPT
with `brand-*` metas and their own taxonomies; no listing references one.

- schema 1.3.0: `nvoos_brand_links` (`brand_key`, `listing_key`, `status` = candidate /
  confirmed / rejected, `score`, `reasons`, `decided_by`, `decided_at`, unique pair)
- matcher: normalise (case, punctuation, legal suffixes `llc|inc|co|ltd|corp`), token-set
  similarity + exact-slug bonus, write **candidates only**
- WP-CLI: `brands:scan`, `brands:links`, `brands:link`, `brands:unlink`
- hard invariant: **a candidate is never auto-confirmed** (197 §7.2 — there is no historical
  pair data to migrate, only guesses)

Why first: every later brand surface depends on it, and it also produces the internal linking
(brand page ↔ location page) that city pages need.

**Effort:** 2–3 dev-days.

**Shipped** (branch `feat/nvoos-brand-links`): schema 1.3.0 (`nvoos_brand_links`),
`Claims\Brands` (brand key, link queue, `for_listing()`, `scan()`), `Claims\Brand_Matcher`
(pure scoring), and `wp nvoos-brands scan|links|confirm|reject|unlink`.

Four decisions the research settled, recorded because they are easy to undo by accident:

1. **Legal suffixes are stripped from the matching key, never from the display name.**
   Entity-resolution practice is consistent on this: the suffix is noise for identity and
   signal for the record. Longest-first removal (`incorporated` before `inc`) avoids the
   `orated` artefact.
2. **A shared menu host identifies nobody.** Two dispensaries on `dutchie.com` are not the same
   business, so known platforms (Dutchie, Jane, Leafly, Weedmaps, DoorDash, the socials) return
   an empty domain. Without this the queue fills with vendor noise.
3. **Same domain outranks a similar name.** 60 points, against 55 for an exact name match, because
   a shared registrable domain is the harder identifier.
4. **The threshold is low on purpose (45/100).** A wrong candidate costs one click in a review
   queue; a missed franchise link leaves a location invisible. Recall belongs to the matcher,
   precision belongs to the reviewer.

Scale note: both post types come from `Targets::post_types()` and a `brands` filter, so the
staging CPT move (`mcp_ai_place` ↔ `listings`) needs no code change.

Expectation, measured against the real corpus: this matcher will find very little. Brand and
listing names in the current data are largely unrelated (`Hitoki` vs `Farmacy Santa Ana`) because
most brand↔location relationships are commercial — who stocks whom — and no lexical matcher can
infer a purchase order. The queue earns its place on franchise and chain cases (Kaya, multi-site
operators); the primary source will be the owner-declared brand list in Slice B/C. Build order is
unchanged; only the expected queue size is.

### Slice B — The owner maintenance surface

The reason an owner returns to the portal after claiming. Four fields, all live-editable:

| Field | Type | Notes |
|---|---|---|
| `hours` | structured (day → open/close, closed flag) | powers "open now" and the city filter |
| `menu_url` + `menu_provider` | URL + enum | deep-link out; validated as https and provider-matched |
| `special` | text + `special_until` | the deal band on the listing and city pages |
| `accessibility` / `payment` flags | booleans | cheap facet value, high consumer utility |

Renders into `PlacesRecord` and the place template. `special_until` drives an expiry nudge
through the existing hourly sweep.

**Effort:** 3–4 dev-days (bridge + forge + template).

### Slice C — Brand claims and brand pages

- brand claim uses the same ladder as a listing claim (email / phone / DNS on `brand-website`)
- a verified brand claim grants **cross-location read-only** visibility of linked listings
- franchisor edit rights are **opt-in per listing**, recorded on the claim row (197 §7.2)
- brand page: identity, licence where applicable, every confirmed location, editorial mentions

**Effort:** 3–4 dev-days.

### Slice D — City pages worth indexing

Programmatic pages, but gated:

- publish a city page only at **≥5 verified listings** and ≥1 local editorial item
- each page carries entity strength: count, licence-checked badges, "updated" dates, category
  mix, services, price band — not just a list of names
- filters: category, services, verified-only, open-now, price band
- kill rule: a page with zero impressions after 90 days is merged into its parent and
  redirected, not left to rot

**Effort:** 4–5 dev-days (mostly forge templates + data).

### Slice E — Reviews, or something better

Unmoderated reviews are a spam and liability vector, and they are the incumbent's most
complained-about surface. Two acceptable shapes:

1. **Editorial "NUGL Picks"** — a human verdict, attributed, dated. Cheap, on-brand with the
   magazine, impossible to spam.
2. **Invited reviews only** — the owner sends a review link from the portal; the review enters a
   moderation queue; only published reviews count toward a rating.

Start with (1). Add (2) only when there is moderation capacity.

**Effort:** 1–2 dev-days for (1); 4–5 for (2) with moderation.

### Slice F — Monetisation surface

Sell the verified relationship, not the traffic.

| Product | What the buyer gets | Anchor |
|---|---|---|
| Free verified listing | claim, edit, verified badges | — |
| Featured placement | city-page + homepage slot, clearly labelled | Weedmaps quotes ~$300–$1,500/month typical |
| Brand page | brand identity, locations, editorial mentions | bundle with featured |
| Special / deal promotion | deal band + newsletter inclusion | seasonal |
| Newsletter sponsorship | magazine audience, single sponsor per send | direct sale |

**Do not** rely on display advertising: directory display CPMs run roughly $0.50–$3, which at
this traffic scale is noise, and programmatic cannabis ad demand is thin.

**Effort:** 2–3 dev-days for slots + labelling + reporting; self-serve is a later project.

---

## 7. Sequencing

```mermaid
graph LR
    A[Slice A<br/>brand links] --> C[Slice C<br/>brand claims]
    A --> D[Slice D<br/>city pages]
    B[Slice B<br/>owner surface] --> D
    B --> F[Slice F<br/>monetisation]
    C --> F
    D --> F
    E[Slice E<br/>editorial picks] --> D
```

A and B are parallel and unblock everything. D is the demand engine. F only makes sense once D
has traffic and A/B have produced verified density — selling placement over unverified data is
exactly the incumbent failure NUGL is positioned against.

---

## 8. Metrics that matter

| Metric | Why | Target shape |
|---|---|---|
| % of listings claimed | the moat's width | >40% of active listings within 6 months |
| % with licence checked | the trust claim | >60% of claimed |
| Median days since owner update | freshness, the wedge | <120 days |
| City pages with ≥5 verified | indexable surface | every published city page |
| Owner portal monthly actives | supply-side health | >50% of claimed owners |
| Outbound menu click-through | does the menu link earn its place | track from day one |
| Claim → featured conversion | monetisation readiness | measured, not assumed |

---

## 9. What not to do

1. **Do not build a POS integration in v1.** Fourteen-plus systems, each with its own contract,
   for a benefit the deep link already delivers.
2. **Do not publish city pages before the density gate.** Thin pages are worse than no pages.
3. **Do not ship unmoderated reviews.** The incumbents' review surface is a case study in why.
4. **Do not monetise before verification density.** Placement sold over unowned data reproduces
   the exact problem the product claims to solve.
5. **Do not fork the CMS.** Staging remains the record; the forge remains a projection (197 D1).
6. **Do not chase national coverage.** California, then the Caribbean corridor.

---

## 10. Open decisions

| # | Decision | Recommendation |
|---|---|---|
| 1 | Build the brand-link matcher (Slice A) or hand-curate 10 brands? | Build it — 10 brands today, more tomorrow, and the queue documents the judgement |
| 2 | Reviews: editorial picks first, or invited reviews? | Editorial picks first |
| 3 | Specials: free for claimed owners, or paid from day one? | Free, to drive claim density; monetise placement instead |
| 4 | Second region after California | Jamaica, on the existing Kaya relationship |
