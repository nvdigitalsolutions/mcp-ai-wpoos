# WordPress.org listing assets

This directory is **not part of the plugin ZIP**. `.distignore` excludes it.
Upload these files to the WordPress.org SVN repository's top-level `assets/`
directory (a sibling of `trunk/` and `tags/`), never to `trunk/assets/`.

## Files

The listing uses the **teal** accent — the nvdigitalsolutions.com theme-color —
on the NV Digital brand palette.

| File | Dimensions | Source |
| --- | ---: | --- |
| `icon-128x128.png` | 128 × 128 | Layered-card mark, teal |
| `icon-256x256.png` | 256 × 256 | Layered-card mark, teal |
| `banner-772x250.png` | 772 × 250 | Downscaled from `banner-1544x500.png` |
| `banner-1544x500.png` | 1544 × 500 | 2× render |
| `screenshot-1.png` | 1680 × 1260 | Layer canvas, inspector and edit graph |
| `screenshot-2.png` | 1680 × 1260 | Rectangle mask in progress |
| `screenshot-3.png` | 1680 × 1260 | Brand Lock palette, fonts and contrast |
| `screenshot-4.png` | 1680 × 1260 | Proof view with the export manifest |
| `screenshot-5.png` | 1680 × 1260 | Edit graph masters, compare and operations |

All screenshots are 4:3 and use the WordPress.org display ratio (772 × 579).
Filenames are lowercase; PNGs stay well under the 1 MB icon, 4 MB banner and
10 MB screenshot limits.

## Palette

The assets use the nvdigitalsolutions.com brand palette: slate `#0f172a`
page, mint `#c5faf2`, cream `#f8fafc`, and the teal accent `#319b88` (the
site `theme-color`).

The pre-refresh terracotta/cream originals are kept in `_originals/` (not
uploaded to SVN).

## Caption contract

`readme.txt` → `== Screenshots ==` must have exactly one numbered line per
`screenshot-N.png`, in the same order. The current mapping:

1. `screenshot-1.png` — layer canvas, inspector, edit graph
2. `screenshot-2.png` — rectangle mask
3. `screenshot-3.png` — Brand Lock and contrast
4. `screenshot-4.png` — proof view and export manifest
5. `screenshot-5.png` — edit graph and masters

## How they were produced

Captured from the **standalone** plugin (no base plugin, no AI provider) in a
clean WordPress 6.9 / PHP 8.3 install with the NV oOS Design System companion
active for the Brand Lock palette. The page rendered
`[nvoos_media_studio_app mode="canvas-studio" document_id="…"]` with a seeded
1,800 × 1,200 demo document, a real composite export, and two masters.

The screenshots above were the original capture. The current teal and blue
sets are rebuilds:

- **Icon and banner** — `bin/generate-wporg-assets.py` draws the layered-card
  mark on the NV Digital palette with Pillow.
- **Screenshots** — the original terracotta captures live in `_originals/`;
  `bin/recolor-wporg-screenshots.py` hue-rotates the warm family to teal while
  keeping saturation, value, text and the contrast numbers intact.

The demo document, brand tokens, and export are fixtures only; none of that
content ships in the plugin.

## Replacing an asset

1. Keep the exact filename and dimensions implied by the name.
2. Re-check the file size limits above.
3. If a screenshot is added or removed, update both this table and the
   `== Screenshots ==` section of `readme.txt` in the same commit.
4. After uploading to SVN, set the MIME type so browsers display the image
   instead of downloading it:

   ```sh
   svn propset svn:mime-type image/png *.png
   ```
