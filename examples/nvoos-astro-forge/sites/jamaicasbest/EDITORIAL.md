# Jamaica's Best — editorial standard for the Places rebuild

Scope: the 123 listings in `places.json` and anything the forge renders from
them. This document is the review sheet: a description that breaks a rule here
is a bug.

## Why the legacy prose was not carried

The Directory Engine rows held 82,239 characters of prose. The feed records the
length per listing (`details.legacy_content_chars`) but carries none of the
text, because the source of that copy is not established and several listings
read as venue marketing. Google's spam policies treat republishing another
site's content — even lightly edited — as scraping, and "thin affiliation"
when the result is commodity copy around outbound links. The rewrite is
original and fact-derived, which is also the condition for it to be worth
publishing at all.

## Voice and claims

- Third person, present tense, neutral. No "we", no "you".
- **Only facts the directory holds.** The permitted inputs are: name,
  category, location, locality, tags, opening hours (from `serve_day` +
  `open_time`/`close_time`), view count, featured/claimable flags, coordinates.
  Nothing from a venue's own site, no reviews, no prices, no awards.
- **No superlatives or unsupported praise**: no "best", "world-famous",
  "must-visit", "hidden gem", "perfect for", "luxury" unless the listing's own
  tags say it.
- No calls to action, no contact details, no URLs, no promotional pricing.
  Those are rendered as structured fields and partner links; repeating them in
  prose is both duplicate content and, for Google Business Profile-style
  descriptions, prohibited.
- No invented opening days, cuisines, amenities or affiliations. A fact we do
  not hold is omitted, not guessed.
- No keyword lists or city/region stuffing. The location is mentioned once,
  because that is where the place is, not to rank for it.

## Description shape

Target 15–70 words, one paragraph, one `<p>`. A listing whose only facts are
its name, category and location gets a short, honest description rather than
padding; the gate is a floor against empty prose, not a word-count target.

1. **Identity** — name, the directory's category label, locality and
   location. The label is the listing's, not a claim about the venue: the
   legacy data files a convention centre under Hotels, so the prose says
   "listed under Hotels". Example: "Sugar Mill is listed under Restaurant in
   Rose Hall, Montego Bay."
2. **Listing facts** — the tags as a plain list ("Its listing tags include …"),
   only when at least one tag exists. Brands are listed as brands; cuisine and
   style tags are listed as tags, never converted into claims about quality.
3. **Catalogue context** — "It is one of N entries listed under Restaurant in
   Montego Bay." Computed from the feed and varied deterministically; a
   singleton gets "the only entry listed under …". This is a real browsing
   fact and the main source of legitimate variation between listings.
4. **Hours** — only when structured hours exist: "Listed hours are 9:00 am –
   5:00 pm, Monday to Saturday." The window is the source's own text; the days
   come from `serve_day` (below). Two listings have a time pair but no days;
   they get no hours sentence and no structured hours (see below).

No closing sentence, no CTA, no "book now".

## Opening hours: the `serve_day` mapping, now confirmed

The legacy theme documents the field in
`wp-content/themes/myjamaica/includes/template.php`:

```php
/**
 * @param Array $serve_day  0 -> every day, 1 : MonDay, 2 : TuesDay ...
 */
```

So the mapping is **0 = every day, 1–7 = Monday–Sunday**. The earlier migration
dropped it because the base was undocumented; it is documented now. Coverage on
the migrated WordPress (2026-12-03):

| `serve_day` | Listings |
|---|---|
| empty | 93 |
| `[0]` (every day) | 26 |
| `[1..6]` (Mon–Sat) | 3 |
| `[1..5]` (Mon–Fri) | 1 |

Of the 31 listings with a time pair, 29 also have a `serve_day`; those get
`business_hours` for the named days. The two with a time pair and no days
(`hyatt-ziva-rose-hall`, `sandals-royal-plantation`) keep `hours_text` only:
the theme itself renders "No specify serve day" for them, so asserting "daily"
would be an invention. The forge displays an unstructured hours line with an
inference badge, which is the honest presentation.

`serve-days.json` records the raw legacy values per slug, so the conversion is
auditable and a future re-import does not need the old database.

## Photography

**No venue photography is published in this pass.** The legacy `_thumbnail_id`,
`cover_image_url` and `avatar` values were not carried, and their rights are
unknown; a stock photo placed in `gallery[0]` would present itself as a photo
of the venue, which is a misrepresentation and a partner-terms problem on the
Tripadvisor/Booking surfaces.

Rules for the pass that adds images:

- Only photography the owner or the venue has licensed, or original photography.
- A stock image may be used as **category or section art**, never as a
  listing's gallery hero, unless it genuinely depicts that place.
- Licences that permit commercial use without attribution (Unsplash, Pexels)
  still need the source and photographer recorded in `credits.json`; CC BY-SA
  images need visible attribution and share-alike review.
- Do not copy images from the venue's website, a booking platform, or the old
  site without written permission. Google's spam policy on scraping covers
  images as well as text.
- `gallery` stays `[]` until an image passes the above.

## Provenance and disclosure

Every generated description carries `details.editorial`:

```json
{ "method": "fact-derived-v1", "reviewed": false }
```

`reviewed: false` is deliberate and stays until a human editor has read the
description against the listing. Google's guidance on AI-assisted content asks
for a clear "how was this created" signal where a reader would wonder; a
directory summary built from the listing's own fields is disclosed rather than
dressed up as venue copy.

## QA gates before import

`scripts/editorial-places.mjs` refuses to write a feed that fails any gate:

- every description is 30–70 words and mentions the listing's name;
- no description contains a URL, a phone number, an email, or a superlative
  from the banned list;
- no two descriptions are near-duplicates (3-gram Jaccard > 0.85);
- `business_hours` exists only when both a time pair and at least one day are
  known; a day absent from the source stays absent, never "closed";
- every input listing appears exactly once in the output.

## Sources for these rules

- Google Search, *Spam policies for Google web search* — scraping, thin
  affiliation, doorway abuse, scaled content abuse, keyword stuffing:
  https://developers.google.com/search/docs/essentials/spam-policies
- Google Search, *Creating helpful, reliable, people-first content* — E-E-A-T,
  originality, effort, and the "who/how/why" disclosure:
  https://developers.google.com/search/docs/fundamentals/creating-helpful-content
- Google Business Profile, *Guidelines for representing your business on
  Google* — description rules (≤750 characters, no URLs/HTML, no promotional
  pricing): https://support.google.com/business/answer/3038177
- Unsplash licence — free commercial use, attribution appreciated not required,
  no selling unmodified, no competing stock service:
  https://unsplash.com/license
- Pexels licence — free commercial use, no attribution required, no implied
  endorsement, no resale unmodified: https://www.pexels.com/license/
- schema.org `OpeningHoursSpecification` — `dayOfWeek` + `opens`/`closes`, the
  shape the forge emits: https://schema.org/OpeningHoursSpecification
