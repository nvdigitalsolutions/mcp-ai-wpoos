#!/usr/bin/env python3
"""Recolour the NV oOS Design System listing screenshots onto the NV Digital palette.

The six ``.wordpress-org/screenshot-*.png`` files were captured from a live
admin session that no longer exists, so they are re-mapped here instead of
re-shot. The mapping swaps the old olive/brown letterhead tokens for the
NV Digital Solutions brand palette:

    #8b9f48 (accent)       -> #319b88 (teal) / #2563eb (blue)
    #a3b85a (accent hover) -> #5eead4        / #93c5fd
    #c9b96e (olive gold)   -> #93c5fd        / #93c5fd
    #f5f0e8 / #f0ede8      -> #f8fafc  (cool cream -> slate-50)
    #9a9488                -> #94a3b8  (warm grey -> slate-400)
    #0f1e18 (page dark)    -> #0f172a

Writes the teal set in place and the blue set as ``screenshot-N-blue.png``.
Reads from ``.wordpress-org/_originals/`` when present so reruns are idempotent.
Requires Pillow; not shipped with the plugin.

Usage:
    python bin/recolor-wporg-screenshots.py
"""

from __future__ import annotations

import colorsys
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / ".wordpress-org"
SRC = OUT / "_originals"

COLOR_MAPS = {
    "teal": {
        "accent": (49, 155, 136),  # #319b88
        "accent_soft": (94, 234, 212),  # #5eead4
        "suffix": "",
    },
    "blue": {
        "accent": (37, 99, 235),  # #2563eb
        "accent_soft": (147, 197, 253),  # #93c5fd
        "suffix": "-blue",
    },
}

# Hues (0..1 HSV) that identify the olive/gold accent family.
OLIVE_MIN, OLIVE_MAX = 0.13, 0.30
# Light warm neutrals (cream / beige page backgrounds).
WARM_MAX_SAT = 0.25
WARM_MIN_VALUE = 0.85
# Dark green page tone from the old letterhead (#0f1e18 family).
DARK_MAX_VALUE = 0.25
DARK_HUE_MIN, DARK_HUE_MAX = 0.25, 0.55
DARK_MIN_SAT = 0.10


def classify(px):
    """Return a role for a pixel, or ``None`` when it is not a brand colour.

    Roles: ``olive`` (saturated accent family), ``warm_neutral`` (light cream
    and beige page backgrounds), ``dark_green`` (the old letterhead page).
    The orange warning swatch (#ff9800) sits at hue ~0.08 with high
    saturation and is deliberately left alone.
    """
    r, g, b = (v / 255 for v in px)
    h, s, v = colorsys.rgb_to_hsv(r, g, b)
    if s > 0.40 and 0.03 <= h < 0.12:
        return None  # warning orange, keep it
    if s > 0.15 and OLIVE_MIN <= h <= OLIVE_MAX:
        return "olive"
    if 0.02 < s <= WARM_MAX_SAT and v > WARM_MIN_VALUE and (h < 0.17 or h > 0.95):
        return "warm_neutral"
    if v < DARK_MAX_VALUE and DARK_MIN_SAT < s and DARK_HUE_MIN <= h <= DARK_HUE_MAX:
        return "dark_green"
    # Secondary teal from the old letterhead (#4d8a7b) and its dark variant
    # (#2e4a3e) sit in the same green hue family and are remapped too.
    if s > 0.06 and 0.35 <= h <= 0.55 and v < 0.70:
        return "dark_green" if v < 0.32 else "olive"
    return None


def recolour(img, accent, accent_soft):
    """Map the olive/gold family onto the brand accent, preserve light neutrals."""
    px = img.load()
    w, h = img.size
    for y in range(h):
        for x in range(w):
            role = classify(px[x, y])
            if role is None:
                continue
            r, g, b = (v / 255 for v in px[x, y])
            _, s, v = colorsys.rgb_to_hsv(r, g, b)
            if role == "olive":
                # Tint the olive family toward the accent, weighted by saturation
                # so anti-aliased edges stay smooth.
                blend = min(1.0, s / 0.45)
                target = accent if v < 0.75 else accent_soft
                px[x, y] = tuple(
                    int(round(orig * (1 - blend) + new * blend))
                    for orig, new in zip((r * 255, g * 255, b * 255), target)
                )
            else:
                if role == "dark_green":
                    # Old letterhead page (#0f1e18) -> brand slate (#0f172a).
                    target = (15, 23, 42) if v <= 0.15 else (30, 41, 59)
                    px[x, y] = tuple(
                        int(round(orig * (1 - 0.9) + new * 0.9))
                        for orig, new in zip((r * 255, g * 255, b * 255), target)
                    )
                    continue
                # Neutralise the warm beige to the cool slate tint (#f8fafc).
                if v <= 0.94:
                    target = (241, 245, 249)  # slate-100
                else:
                    target = (248, 250, 252)  # slate-50
                px[x, y] = tuple(
                    int(round(orig * (1 - 0.85) + new * 0.85))
                    for orig, new in zip((r * 255, g * 255, b * 255), target)
                )
    return img


def main():
    """Write both screenshot sets."""
    for idx in range(1, 7):
        src = SRC / f"screenshot-{idx}.png"
        if not src.exists():
            src = OUT / f"screenshot-{idx}.png"
        if not src.exists():
            print(f"missing screenshot-{idx}.png")
            continue
        for spec in COLOR_MAPS.values():
            out = OUT / f"screenshot-{idx}{spec['suffix']}.png"
            img = Image.open(src).convert("RGB")
            recolour(img, spec["accent"], spec["accent_soft"]).save(out, optimize=True)
            print(f"{out.name}: {out.stat().st_size} bytes")


if __name__ == "__main__":
    main()
