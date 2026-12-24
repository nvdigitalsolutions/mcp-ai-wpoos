#!/usr/bin/env python3
"""Generate the WordPress.org listing icon and banner for NV oOS Media Studio.

The old listing assets used a terracotta / cream palette that does not match
nvdigitalsolutions.com. This rebuilds the icon and banner in the NV Digital
brand palette (slate page, brand accent, mint, cream) on the teal accent
(#319b88, the nvdigitalsolutions.com theme-color):

    icon-128x128.png, icon-256x256.png,
    banner-772x250.png, banner-1544x500.png

The mark is the Media Studio motif — a stack of layered cards with a circular
mask cut-out — redrawn on the brand colours. Requires Pillow; not shipped
with the plugin.

Usage:
    python bin/generate-wporg-assets.py
"""

from __future__ import annotations

import os
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont

# Brand palette from nvdigitalsolutions.com (theme-color + design tokens).
SLATE = (15, 23, 42)  # #0f172a  page
SLATE_2 = (30, 41, 59)  # #1e293b  panel / card back
MINT = (197, 250, 242)  # #c5faf2  favicon square
CREAM = (248, 250, 252)  # #f8fafc  primary text
MUTED = (148, 163, 184)  # #94a3b8  secondary text

TEAL = (49, 155, 136)  # #319b88  nvdigitalsolutions.com theme-color
TEAL_SOFT = (94, 234, 212)  # #5eead4  light teal for small text on slate

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / ".wordpress-org" / "assets"

FONT_CANDIDATES = (
    r"C:\Windows\Fonts\seguisb.ttf",
    r"C:\Windows\Fonts\segoeuib.ttf",
    r"C:\Windows\Fonts\arialbd.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
)

VARIANTS = {
    "teal": {"accent": TEAL, "soft": TEAL_SOFT, "suffix": ""},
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


def draw_cards(img, x, y, size, accent, soft):
    """Draw the layered-card + mask-ring mark at ``x``, ``y`` with ``size`` square."""
    draw = ImageDraw.Draw(img)
    radius = max(4, size // 8)
    card = int(size * 0.62)
    offset = (size - card) // 2

    # Back card, shifted up-right so the stack reads as layers.
    back = (x + offset + int(size * 0.16), y + offset - int(size * 0.16))
    rounded(draw, (back[0], back[1], back[0] + card, back[1] + card), radius, soft)
    # Middle card.
    mid = (x + offset + int(size * 0.08), y + offset - int(size * 0.08))
    rounded(draw, (mid[0], mid[1], mid[0] + card, mid[1] + card), radius, accent)
    # Front card.
    front = (x + offset, y + offset)
    rounded(draw, (front[0], front[1], front[0] + card, front[1] + card), radius, SLATE_2)

    # Mask ring on the front card.
    ring_r = int(card * 0.32)
    cx = front[0] + card // 2
    cy = front[1] + card // 2
    draw.ellipse(
        (cx - ring_r, cy - ring_r, cx + ring_r, cy + ring_r),
        outline=CREAM,
        width=max(2, card // 14),
    )
    inner = int(ring_r * 0.42)
    draw.ellipse(
        (cx - inner, cy - inner, cx + inner, cy + inner),
        fill=accent,
    )


def make_icon(size, accent, soft):
    """Square icon: mint tile with the layered-card mark."""
    img = Image.new("RGB", (size, size), MINT)
    mark = int(size * 0.78)
    draw_cards(img, (size - mark) // 2, (size - mark) // 2, mark, accent, soft)
    return img


def make_banner(width, height, accent, soft):
    """Wide banner: mark on the left, wordmark and rule on the right."""
    img = Image.new("RGB", (width, height), SLATE)
    scale = height / 250
    mark = int(110 * scale)
    margin = int(40 * scale)
    draw_cards(img, margin, (height - mark) // 2, mark, accent, soft)

    draw = ImageDraw.Draw(img)
    title_font = load_font(int(42 * scale))
    label_font = load_font(int(13 * scale))
    subtitle_font = load_font(int(19 * scale))

    text_x = margin + mark + int(34 * scale)
    label = "NV oOS"
    title = "Media Studio"
    subtitle = "Layers \u00b7 masks \u00b7 Brand Lock \u00b7 proof-stamped export"

    label_box = draw.textbbox((0, 0), label, font=label_font)
    title_box = draw.textbbox((0, 0), title, font=title_font)
    subtitle_box = draw.textbbox((0, 0), subtitle, font=subtitle_font)

    gap_1 = int(8 * scale)
    gap_2 = int(12 * scale)
    block = (
        (label_box[3] - label_box[1])
        + gap_1
        + (title_box[3] - title_box[1])
        + gap_2
        + (subtitle_box[3] - subtitle_box[1])
    )
    top = (height - block) // 2

    draw.text((text_x, top - label_box[1]), label, font=label_font, fill=soft)
    title_top = top + (label_box[3] - label_box[1]) + gap_1
    draw.text((text_x, title_top - title_box[1]), title, font=title_font, fill=CREAM)

    rule_y = title_top + (title_box[3] - title_box[1]) + int(10 * scale)
    draw.line(
        (text_x, rule_y, text_x + int(46 * scale), rule_y),
        fill=accent,
        width=max(2, int(2 * scale)),
    )

    draw.text(
        (text_x, rule_y + int(10 * scale) - subtitle_box[1]),
        subtitle,
        font=subtitle_font,
        fill=MUTED,
    )
    return img


def main():
    """Write every listing asset for both variants."""
    OUT.mkdir(parents=True, exist_ok=True)

    for spec in VARIANTS.values():
        suffix = spec["suffix"]
        accent = spec["accent"]
        soft = spec["soft"]

        make_icon(256, accent, soft).save(OUT / f"icon-256x256{suffix}.png", optimize=True)
        make_icon(128, accent, soft).save(OUT / f"icon-128x128{suffix}.png", optimize=True)
        make_banner(1544, 500, accent, soft).save(
            OUT / f"banner-1544x500{suffix}.png", optimize=True
        )
        make_banner(772, 250, accent, soft).save(
            OUT / f"banner-772x250{suffix}.png", optimize=True
        )

    for name in (
        "icon-128x128.png",
        "icon-256x256.png",
        "banner-772x250.png",
        "banner-1544x500.png",
    ):
        path = OUT / name
        print("{}: {} bytes".format(name, path.stat().st_size))


if __name__ == "__main__":
    main()
