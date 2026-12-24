#!/usr/bin/env python3
"""Generate the WordPress.org listing assets for NV oOS Design System.

Produces the icon and banner set in ``.wordpress-org/`` for two NV Digital
brand variants:

    variant a ("teal"):        icon-128x128.png, icon-256x256.png,
                               banner-772x250.png, banner-1544x500.png
    variant b ("blue"):        icon-128x128-blue.png, icon-256x256-blue.png,
                               banner-772x250-blue.png, banner-1544x500-blue.png

The artwork is a token-swatch motif drawn from the NV Digital Solutions brand
palette (deep slate page, brand accent, mint tint, cream text) instead of the
old olive/teal letterhead palette, so the listing matches nvdigitalsolutions.com.
The icon is a mint square carrying the dark NV monogram, taken from the site's
favicon (https://nvdigitalsolutions.com/wp-content/uploads/2025/09/nv-favicon-31-300x300.jpg).

Requires Pillow; not shipped with the plugin.

Usage:
    python bin/generate-wporg-assets.py
"""

from __future__ import annotations

import os
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

# Brand palette pulled from nvdigitalsolutions.com (theme-color + design tokens).
SLATE = (15, 23, 42)  # #0f172a  page
SLATE_2 = (30, 41, 59)  # #1e293b  card / panel
MINT = (197, 250, 242)  # #c5faf2  favicon square
CREAM = (248, 250, 252)  # #f8fafc  primary text
MUTED = (148, 163, 184)  # #94a3b8  secondary text

# Two accent candidates for the mark.
TEAL = (49, 155, 136)  # #319b88  nvdigitalsolutions.com theme-color
TEAL_SOFT = (94, 234, 212)  # #5eead4  light teal for small text on slate
BLUE = (37, 99, 235)  # #2563eb  brand blue
BLUE_SOFT = (147, 197, 253)  # #93c5fd  light blue for small text on slate

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / ".wordpress-org"

FONT_CANDIDATES = (
    r"C:\Windows\Fonts\seguisb.ttf",
    r"C:\Windows\Fonts\segoeuib.ttf",
    r"C:\Windows\Fonts\arialbd.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
)

VARIANTS = {
    "teal": {"accent": TEAL, "accent_soft": TEAL_SOFT, "suffix": ""},
    "blue": {"accent": BLUE, "accent_soft": BLUE_SOFT, "suffix": "-blue"},
}


def load_font(size):
    """Load a bold sans font at ``size``, falling back to PIL's default."""
    for candidate in FONT_CANDIDATES:
        if os.path.exists(candidate):
            try:
                return ImageFont.truetype(candidate, size)
            except OSError:
                continue
    return ImageFont.load_default()


def rounded(draw, box, radius, fill):
    """Draw a filled rounded rectangle."""
    draw.rounded_rectangle(box, radius=radius, fill=fill)


def draw_mark(img, x, y, size, accent):
    """Draw the 2x2 token-swatch mark at ``x``, ``y`` with ``size`` square."""
    draw = ImageDraw.Draw(img)
    pad = max(2, size // 16)
    cell = (size - pad * 3) // 2
    radius = max(3, cell // 4)

    positions = (
        (x + pad, y + pad, accent),
        (x + pad * 2 + cell, y + pad, MINT),
        (x + pad, y + pad * 2 + cell, CREAM),
        (x + pad * 2 + cell, y + pad * 2 + cell, SLATE_2),
    )
    for cx, cy, colour in positions:
        rounded(draw, (cx, cy, cx + cell, cy + cell), radius, colour)


def make_icon(size, accent):
    """Square icon: mint tile with the dark NV monogram and an accent corner."""
    img = Image.new("RGB", (size, size), MINT)
    draw = ImageDraw.Draw(img)

    # Dark NV monogram, scaled to the tile.
    font = load_font(int(size * 0.56))
    text = "NV"
    box = draw.textbbox((0, 0), text, font=font)
    tw, th = box[2] - box[0], box[3] - box[1]
    tx = (size - tw) // 2 - box[0]
    ty = (size - th) // 2 - box[1] - max(1, size // 40)
    draw.text((tx, ty), text, font=font, fill=SLATE)

    # Accent corner bar, a nod to the teal/blue brand accent.
    bar = max(3, size // 14)
    draw.rectangle(
        (0, size - bar, size, size),
        fill=accent,
    )
    return img


def make_banner(width, height, accent, accent_soft):
    """Wide banner: mark on the left, wordmark and rule on the right."""
    img = Image.new("RGB", (width, height), SLATE)

    scale = height / 250
    mark = int(96 * scale)
    margin = int(36 * scale)
    draw_mark(img, margin, (height - mark) // 2, mark, accent)

    draw = ImageDraw.Draw(img)

    title_size = int(38 * scale)
    subtitle_size = int(19 * scale)
    title_font = load_font(title_size)
    subtitle_font = load_font(subtitle_size)

    text_x = margin + mark + int(28 * scale)
    title = "NV oOS Design System"
    subtitle = "Design tokens \u00b7 Global Styles \u00b7 Branded email"

    title_box = draw.textbbox((0, 0), title, font=title_font)
    subtitle_box = draw.textbbox((0, 0), subtitle, font=subtitle_font)

    block = (title_box[3] - title_box[1]) + int(14 * scale) + (subtitle_box[3] - subtitle_box[1])
    top = (height - block) // 2

    draw.text((text_x, top - title_box[1]), title, font=title_font, fill=CREAM)

    rule_y = top - title_box[1] + (title_box[3] - title_box[1]) + int(7 * scale)
    draw.line(
        (text_x, rule_y, text_x + int(46 * scale), rule_y),
        fill=accent,
        width=max(2, int(2 * scale)),
    )

    draw.text(
        (text_x, rule_y + int(7 * scale) - subtitle_box[1]),
        subtitle,
        font=subtitle_font,
        fill=accent_soft,
    )

    return img


def main():
    """Write every listing asset for both variants."""
    OUT.mkdir(parents=True, exist_ok=True)

    for spec in VARIANTS.values():
        suffix = spec["suffix"]
        accent = spec["accent"]
        accent_soft = spec["accent_soft"]

        make_icon(256, accent).save(OUT / f"icon-256x256{suffix}.png", optimize=True)
        make_icon(128, accent).save(OUT / f"icon-128x128{suffix}.png", optimize=True)
        make_banner(1544, 500, accent, accent_soft).save(
            OUT / f"banner-1544x500{suffix}.png", optimize=True
        )
        make_banner(772, 250, accent, accent_soft).save(
            OUT / f"banner-772x250{suffix}.png", optimize=True
        )

    for name in (
        "icon-128x128.png",
        "icon-256x256.png",
        "banner-772x250.png",
        "banner-1544x500.png",
        "icon-128x128-blue.png",
        "icon-256x256-blue.png",
        "banner-772x250-blue.png",
        "banner-1544x500-blue.png",
    ):
        path = OUT / name
        print("{}: {} bytes".format(name, path.stat().st_size))


if __name__ == "__main__":
    main()
