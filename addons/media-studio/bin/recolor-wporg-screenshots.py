#!/usr/bin/env python3
"""Recolour the NV oOS Media Studio listing screenshots onto the NV Digital palette.

The five ``.wordpress-org/assets/screenshot-*.png`` files show the Media Studio
canvas with a terracotta/cream demo document (logo, bottle still, backdrop).
They were captured from a live WordPress session that no longer exists, so
they are hue-rotated here to the NV Digital brand palette instead of re-shot:

    terracotta/orange (hue ~0.04-0.10) -> teal (#319b88 family), same
                                          saturation and value, so the proof
                                          and the contrast math stay readable.

Writes the teal set in place. Reads from ``assets/_originals/`` so reruns are
idempotent. Requires Pillow; not shipped with the plugin.

Usage:
    python bin/recolor-wporg-screenshots.py
"""

from __future__ import annotations

import colorsys
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / ".wordpress-org" / "assets"
SRC = OUT / "_originals"

# Hue target in 0..1 HSV space (teal, #319b88).
VARIANTS = {
    "teal": {"hue": 0.485, "suffix": ""},
}

# The warm family spans orange -> terracotta -> cream. Hue 0 near 0.02..0.16.
WARM_HUE_MAX = 0.17


def is_warm(h, s, v):
    """True for the terracotta/cream family, ignoring neutral greys."""
    if s < 0.04:
        return False
    return h <= WARM_HUE_MAX or h >= 0.94


def recolour(img, target_hue):
    """Rotate the warm hue family to ``target_hue``, keeping S and V."""
    px = img.load()
    w, h = img.size
    for y in range(h):
        for x in range(w):
            r, g, b = (v / 255 for v in px[x, y])
            hue, sat, val = colorsys.rgb_to_hsv(r, g, b)
            if not is_warm(hue, sat, val):
                continue
            # Keep the shape of the hue band but centre it on the target.
            shifted = target_hue + (hue - 0.08) * 0.35
            shifted %= 1.0
            nr, ng, nb = colorsys.hsv_to_rgb(shifted, sat, val)
            px[x, y] = (
                int(round(nr * 255)),
                int(round(ng * 255)),
                int(round(nb * 255)),
            )
    return img


def main():
    """Write both screenshot sets."""
    for idx in range(1, 6):
        src = SRC / f"screenshot-{idx}.png"
        if not src.exists():
            src = OUT / f"screenshot-{idx}.png"
        if not src.exists():
            print(f"missing screenshot-{idx}.png")
            continue
        for spec in VARIANTS.values():
            out = OUT / f"screenshot-{idx}{spec['suffix']}.png"
            img = Image.open(src).convert("RGB")
            recolour(img, spec["hue"]).save(out, optimize=True)
            print(f"{out.name}: {out.stat().st_size} bytes")


if __name__ == "__main__":
    main()
