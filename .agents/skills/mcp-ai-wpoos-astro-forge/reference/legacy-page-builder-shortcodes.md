# Legacy page-builder shortcodes (TagDiv Composer / WPBakery)

A WordPress backup can outlive the plugin that owned its page-builder vocabulary.
When the builder plugin is absent, `post_content` still contains
`[tdc_zone]`, `[vc_row]`, `[tdm_block_*]` and friends. WordPress renders those
tokens as literal text, and a REST `content.rendered` can even be empty while
the raw body remains in the database. A headless build must not publish the
tokens, and it cannot simply strip them: TagDiv stores most of the real copy
**base64 + URL-encoded inside shortcode attributes**, so stripping the tags
deletes the words.

## What the normalizer does

`lib/shortcodes.ts` runs before `sanitizeHtml()` and returns semantic HTML plus
a report of the vocabulary it removed:

- **Decode** `description`, `title_text`, `items` and `vc_raw_html` content
  (base64 → URL-decode). Plain values such as `button_text`/`button_url` pass
  through.
- **Decode entities first.** Rendered WordPress content texturizes the
  builder's straight quotes into `&#8221;` / `&#8243;`; the attribute parser
  normalizes the curly/prime delimiters before reading attributes.
- **Map the vocabulary** to semantic markup: `tdb_title` → the page `h1`;
  `tdm_block_column_title` → headings (first heading becomes the `h1` when no
  `tdb_title` exists); `tdm_block_inline_text` → paragraphs; `tdm_block_list`
  → `<ul>`; `tdm_block_button` → a CTA link; `tdm_block_inline_image` →
  `<figure><img>`; `vc_raw_html` → decoded HTML plus a form fallback link.
- **Keep the layout contract**: `vc_row` → `.legacy-row`,
  `vc_column width="2/3"` → `.legacy-col--2-3`, and every second media row
  gets `.legacy-row--reverse` (the classifier splits rows into separate
  section wrappers, so CSS `nth-of-type` cannot alternate them).
- **Unknown tags** are dropped. A paired unknown tag keeps its inner content;
  an ordinary bracketed word such as `[sic]` is left alone.
- **No silent loss**: `removed` and `missingMedia` come back to the loader,
  which logs one warning per entry.

## Loader integration

- `wp-loader.ts` resolves the `tdm_block_inline_image` attachment IDs in one
  bounded `wp/v2/media` batch per collection, then passes the map to the
  normalizer so real `<img src>` URLs reach the post-build media localizer.
- The **excerpt** is normalized too. WordPress auto-generates it from the body,
  so an unnormalized excerpt puts the shortcode wall into
  `<meta name="description">`, OG/Twitter tags and JSON-LD.
- `seoDescription` uses `plainContentText()`: normalize → strip tags for a
  plain-text snippet. `clampDescription()` in the template's `lib/seo.ts`
  bounds the final meta/OG/Twitter description to ~160 characters.

## Security boundary

The normalizer is a **content transform, never a trust boundary**. It decodes
builder attributes and emits HTML; the result must still pass
`sanitizeHtml()` before `set:html`. Scripts in `vc_raw_html` are stripped by
the sanitizer, which is why a JotForm/Typeform script is replaced with a working
link. Never call the normalizer as a substitute for the sanitizer.

## Verification checklist

- `grep` the built page for `[tdc_zone]`, `[vc_row]`, `[tdm_block` — zero.
- Check `<meta name="description">`, `og:description` and JSON-LD descriptions
  for shortcode text and for excessive length.
- Confirm every inline image resolved to `/media/*` and the file exists.
- Check the heading outline: one `h1`, section `h2`s, `xsm` subheadings as `h3`.
- Capture desktop + mobile screenshots with the age-gate cookie set (otherwise
  a modal hides the page) and scroll before capture so lazy images load.
- Do not trust a page-builder title left as "TagDiv Composer Draft"; fix the
  source page title in the CMS so `<title>`/OG/JSON-LD are right.

## Gotchas

- **`content.rendered` can be empty** while the raw body still exists. The
  normalizer must see the raw body (the loader's materialized/local path) — an
  empty REST body is not proof the page has no content.
- **Curly-quote entities are delimiters.** `&#8221;`/`&#8243;` decode to `”`/`″`,
  not ASCII `"`. Normalize the delimiter characters after entity-decoding, or
  every attribute reads as empty.
- **`<br>` inside a heading** has no separating space in `textContent`; emit
  `<br> ` so "ADVERTISE<br>WITH" does not become one word for search engines.
- **A media ID is not a URL.** `image="15840"` needs the attachment endpoint;
  an unresolved image renders nothing and is reported, never a broken tag.
- **A row with only empty columns** must be dropped, or the page gains dead
  white bands.
- **Do not use DOM `nth-of-type` for alternation** on a normalized page: the
  semantic classifier wraps each row in its own section. Emit the alternation
  class in the renderer.
