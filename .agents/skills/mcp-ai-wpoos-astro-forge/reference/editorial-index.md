# Editorial index and newsletter home (2026-12-11)

A published blog preset ships a uniform paginated card wall. That is the right
archive, but it is the wrong front page for a publication: every story has the
same weight, there is no edition framing, and there is no subscription path.
This reference records the reusable page-one pattern built for a magazine
front end — an editorial “dispatch” — so a forge pass can apply it without
re-deriving the hierarchy.

Use it when the profile is a publication with enough posts to paginate and at
least one section taxonomy (typically > 40 posts). Do **not** use it for a
docs site, changelog, or a catalogue archive where the flat grid *is* the
product.

## Page-one hierarchy

- **One `<h1>`** — the archive title. Every band below uses `<h2>`.
- **Masthead** — eyebrow, title, deck, two actions: subscribe (anchor to the
  module) and browse the archive (anchor to the grid), plus a “latest edition”
  aside (date, story count, page x of y).
- **Lead** — the featured card, one story, priority image.
- **Secondaries** — two cards beside the lead.
- **The Brief** — a numbered list of six stories (index, kicker · date, title).
- **Newsletter module** — beside The Brief in a two-column band; stacks first
  on mobile.
- **Section rails** — up to three categories, up to two stories each, each with
  an “All {section} →” link.
- **Archive** — the remaining stories in a card grid, capped (12 is a good
  default), then the pager.

Allocation runs through **one `used` set**, applied in order: lead → secondaries
→ brief → each rail → archive. A rail is dropped when it has no unused story;
never render an empty or placeholder rail.

Pages 2+ must render the plain archive component, not the dispatch layout.
The dispatch is a page-one surface; the archive stays crawlable and cheap.

## Shared pagination

Extract the pager into one component with `page`, `totalPages`,
`paginationBase`, and `label` props:

- page 1 is the base path (`/stories/`), never `/page/1/` — avoiding a duplicate
  URL;
- later pages are real URLs (`/stories/page/2/`);
- render `rel="prev"` / `rel="next"` conditionally;
- window the page numbers around the current page with `…` gaps;
- mark the current page with `<span aria-current="page">`.

Every archive that paginates (`/stories/`, `/events/`, `/category/*`) uses the
same component. After extracting it, verify each archive renders **exactly one**
pager — double pagers are the classic extraction bug.

## Signup contract

**Endpoint-first, fallback-always.** A form that silently drops an address is
worse than no form.

When `forms.endpoint` (profile) or `NVOOS_FORGE_FORMS_ENDPOINT` (build env) is
configured, POST JSON to `<endpoint>/forms/submit`:

```json
{
  "form": "newsletter",
  "fields": { "email": "reader@example.com" },
  "honeypot": "",
  "timestamp": 1765000000000,
  "page": "https://example.com/stories/",
  "token": ""
}
```

- strip trailing slashes from the configured endpoint;
- support `delivery: "direct"` → same-origin `/api/forms/submit`;
- always include the honeypot and a filled timestamp;
- emit Turnstile only when a site key is configured;
- announce success/failure in a `role="status"` region and never navigate;
- the plain HTML form POST is the no-JS floor; JS only enhances it.

When no endpoint is configured, render a **mailto subscription link** (button +
text link) to the publication’s address. No `<form>`, no input, no JavaScript —
nothing that can fail silently. Do not claim a live list when one is not wired.

## Performance

- The lead image is the only priority asset: `loading="eager"` +
  `fetchpriority="high"`, with slot-accurate `sizes`.
- Everything else stays lazy.
- No endpoint → the signup is static HTML; ship **zero** client JS.
- Endpoint → scope one small inline island to the form.
- No new dependencies, origins, or layout-shift risk: explicit dimensions or a
  responsive layout contract on every media slot.

## Accessibility

- One `h1`; section headings `h2`.
- Visible, programmatically associated label on the email field; `type="email"`,
  `autocomplete="email"`, `inputmode="email"`.
- Subscribe control 44–48 px high (WCAG 2.2 SC 2.5.8 is 24×24; 44×44 is the
  enhanced target).
- `role="status"` + `aria-live="polite"` for the form result (SC 4.1.3).
- Focus-visible inherited from the design system; reduced-motion respected.
- Contrast: a mid-luminance accent fill takes ink text, not white; panel body
  text must pass 4.5:1 against the panel.

## Profile options — do not hardcode

The site component may name its own sections, but the reusable contract should
expose:

- `sections`: ordered category slugs (default: top categories by count);
- `lead`/`secondary`/`brief`/`archiveCap`/`perRail` counts;
- title, description, path, pagination base, breadcrumb trail;
- newsletter address, heading, description, success path, form name.

A profile without these options gets the default archive, not a broken
dispatch.

## Verification recipe

Serve `dist` locally (cookie for any age gate) and assert:

1. build page count unchanged; the archive still paginates;
2. `/stories/`: one `h1`, one lead, two secondaries, six brief items, expected
   rail count, archive > 0, one pager;
3. the lead image is `eager` + `fetchpriority="high"`;
4. with no endpoint: a `mailto:` link to the configured address, and no form;
5. subscribe control ≥ 44 px; no horizontal overflow at 390 and 1440; zero
   console/page errors;
6. `/stories/page/2/`: no dispatch lead, full card grid, one pager;
7. `/events/` and `/category/*`: still render their archive grid — and exactly
   one pager **when they paginate**. Do not assert a pager when `totalPages` is
   1; small category archives render on a single page by design.

## Pitfalls

- **Duplicate stories.** Without a single `used` set, the lead reappears in a
  rail or the archive.
- **Categories can be absent.** Resolve rails from real category records and
  drop empties; never emit a heading with no list.
- **`/page/1/` aliases.** Page 1 must point at the base path.
- **Name collisions.** `Pagination` must not collide with the framework’s or a
  template’s existing pager; keep one implementation per site.
- **Endpoint trailing slash** produces `//forms/submit` on some origins.
- **Turnstile with no key** renders an empty widget; gate it on the site key.
- **`rel=next/prev`** is no longer used by Google for indexing, but real
  paginated URLs with unique titles still matter.
- **Dark subscribe panels** are where contrast regressions hide; verify both
  themes and the button’s hover/focus states.
