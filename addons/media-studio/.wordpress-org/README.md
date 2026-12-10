# WordPress.org listing assets

This directory is **not part of the plugin ZIP**. `.distignore` excludes it.
Upload these files to the WordPress.org SVN repository's top-level `assets/`
directory (a sibling of `trunk/` and `tags/`), never to `trunk/assets/`.

## Files

| File | Dimensions | Bytes | Source |
| --- | ---: | ---: | --- |
| `icon-128x128.png` | 128 × 128 | 5,176 | Downscaled from the 1024 px master |
| `icon-256x256.png` | 256 × 256 | 11,909 | Downscaled from the 1024 px master |
| `banner-772x250.png` | 772 × 250 | 62,668 | Downscaled from the 1544 × 500 banner |
| `banner-1544x500.png` | 1544 × 500 | 218,096 | HTML/CSS render at 2× |
| `screenshot-1.png` | 1680 × 1260 | 263,284 | Layer canvas, inspector and edit graph |
| `screenshot-2.png` | 1680 × 1260 | 246,598 | Rectangle mask in progress |
| `screenshot-3.png` | 1680 × 1260 | 279,816 | Brand Lock palette, fonts and contrast |
| `screenshot-4.png` | 1680 × 1260 | 308,861 | Proof view with the export manifest |
| `screenshot-5.png` | 1680 × 1260 | 258,405 | Edit graph masters, compare and operations |

All screenshots are 4:3 and use the WordPress.org display ratio (772 × 579).
Filenames are lowercase; PNGs stay well under the 1 MB icon, 4 MB banner and
10 MB screenshot limits.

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

- Screenshots: 1680 × 1260 CSS viewport at DPR 2, captured as PNG, then
  downscaled to 1680 × 1260 with GD (`imagecopyresampled`).
- Icon: layered-card SVG rendered at 1024 px, then downscaled to 256 and 128.
- Banner: HTML/CSS at 1544 × 500 rendered at DPR 2, then downscaled to
  1544 × 500 and 772 × 250.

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
