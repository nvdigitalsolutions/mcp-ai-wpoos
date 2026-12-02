// SPDX-License-Identifier: LicenseRef-Proprietary
//! Frame encoding helpers for Capture Studio.
//!
//! Everything here is pure except [`write_jpeg_rgb`], which needs a path.
//! The pure helpers are unit-tested without a screen, a GPU, or a file system.

use std::path::Path;

use image::codecs::jpeg::JpegEncoder;
use image::{ExtendedColorType, ImageEncoder};

use crate::error::{AppError, AppResult};

/// Convert a top-down BGRA buffer (what `snippet::capture::freeze` returns)
/// into tightly-packed RGB (what a JPEG encoder wants).
///
/// A short or malformed buffer yields an empty vec rather than panicking: a
/// torn frame should cost one dropped frame, not the recording.
pub fn bgra_to_rgb(bgra: &[u8], width: u32, height: u32) -> Vec<u8> {
    let pixels = (width as usize).saturating_mul(height as usize);
    if pixels == 0 || bgra.len() < pixels * 4 {
        return Vec::new();
    }

    let mut rgb = Vec::with_capacity(pixels * 3);
    let (source_pixels, _remainder) = bgra.as_chunks::<4>();
    for px in source_pixels.iter().take(pixels) {
        rgb.push(px[2]);
        rgb.push(px[1]);
        rgb.push(px[0]);
    }
    rgb
}

/// Downscale an RGB buffer so its width is at most `max_width`.
///
/// Never upscales: a 1280-wide capture with `max_width = 1920` is returned
/// unchanged. Aspect ratio is preserved and both dimensions stay even, which
/// keeps `yuv420p` chroma subsampling happy.
///
/// Returns `(rgb, width, height)`.
pub fn downscale_rgb(rgb: Vec<u8>, width: u32, height: u32, max_width: u32) -> (Vec<u8>, u32, u32) {
    let expected = (width as usize).saturating_mul(height as usize) * 3;
    if width == 0 || height == 0 || rgb.len() != expected || max_width == 0 || width <= max_width {
        return (rgb, width, height);
    }

    let target_width = max_width.max(2) & !1;
    let scale = target_width as f64 / width as f64;
    let target_height = (((height as f64 * scale) as u32).max(2)) & !1;

    let Some(source) = image::RgbImage::from_raw(width, height, rgb) else {
        // Only reachable if the length check above was defeated; keep the
        // caller's data rather than dropping the frame.
        return (Vec::new(), width, height);
    };

    let resized = image::imageops::resize(
        &source,
        target_width,
        target_height,
        image::imageops::FilterType::Lanczos3,
    );

    (resized.into_raw(), target_width, target_height)
}

/// Encode an RGB buffer as a JPEG at `quality`.
pub fn write_jpeg_rgb(
    rgb: &[u8],
    width: u32,
    height: u32,
    quality: u8,
    path: &Path,
) -> AppResult<()> {
    let expected = (width as usize).saturating_mul(height as usize) * 3;
    if width == 0 || height == 0 || rgb.len() != expected {
        return Err(AppError::Other(format!(
            "refusing to encode a {width}x{height} frame from {} bytes",
            rgb.len()
        )));
    }

    let file = std::fs::File::create(path)?;
    let writer = std::io::BufWriter::new(file);
    let encoder = JpegEncoder::new_with_quality(writer, quality.clamp(1, 100));

    encoder
        .write_image(rgb, width, height, ExtendedColorType::Rgb8)
        .map_err(|error| AppError::Other(format!("jpeg encode failed: {error}")))?;

    Ok(())
}

/// Cheap frame fingerprint: one byte per sampled pixel.
///
/// Sampling every `step`-th pixel keeps change detection O(samples) instead of
/// O(pixels), which matters at 12–15 fps on a 4K screen.
pub fn sample_signature(rgb: &[u8], step: usize) -> Vec<u8> {
    let step = step.max(1);
    let (pixels, _remainder) = rgb.as_chunks::<3>();
    pixels.iter().step_by(step).map(|px| px[1]).collect()
}

/// Mean absolute difference between two fingerprints (0 = identical).
///
/// Length mismatches are treated as a maximal change so a resized screen
/// forces a fresh frame rather than silently freezing the recording.
pub fn sample_delta(a: &[u8], b: &[u8]) -> u32 {
    if a.len() != b.len() {
        return u32::MAX;
    }
    if a.is_empty() {
        return 0;
    }

    let total: u64 = a
        .iter()
        .zip(b.iter())
        .map(|(left, right)| (*left as i32 - *right as i32).unsigned_abs() as u64)
        .sum();

    (total / a.len() as u64).min(u32::MAX as u64) as u32
}

/// Draw a high-contrast pointer ring at `(x, y)` in RGB pixel coordinates.
///
/// GDI `BitBlt` captures the desktop without the OS cursor, so a tutorial
/// recording would otherwise have no visible pointer. A dark halo under a
/// white ring stays legible on both light and dark UIs.
pub fn draw_pointer_marker(rgb: &mut [u8], width: u32, height: u32, x: i32, y: i32) {
    const RADIUS: i32 = 15;
    const HALO: i32 = 2;

    if width == 0 || height == 0 || rgb.len() != width as usize * height as usize * 3 {
        return;
    }

    // Halo first, then the ring on top.
    draw_ring(
        rgb,
        width,
        height,
        x,
        y,
        Ring {
            radius: RADIUS + HALO,
            thickness: HALO + 3,
            color: [20, 20, 20],
        },
    );
    draw_ring(
        rgb,
        width,
        height,
        x,
        y,
        Ring {
            radius: RADIUS,
            thickness: 3,
            color: [255, 255, 255],
        },
    );
}

/// One ring to paint.
struct Ring {
    radius: i32,
    thickness: i32,
    color: [u8; 3],
}

/// Draw one ring, clipped to the frame.
fn draw_ring(rgb: &mut [u8], width: u32, height: u32, cx: i32, cy: i32, ring: Ring) {
    let frame_width = width as i32;
    let frame_height = height as i32;
    let radius = ring.radius;
    let outer = radius * radius;
    let inner_radius = (radius - ring.thickness.max(1)).max(0);
    let inner = inner_radius * inner_radius;

    let y_start = (cy - radius).max(0);
    let y_end = (cy + radius).min(frame_height - 1);
    let x_start = (cx - radius).max(0);
    let x_end = (cx + radius).min(frame_width - 1);

    for py in y_start..=y_end {
        let dy = py - cy;
        for px in x_start..=x_end {
            let dx = px - cx;
            let distance_sq = dx * dx + dy * dy;
            if distance_sq > outer || distance_sq < inner {
                continue;
            }

            let index = (py as usize * width as usize + px as usize) * 3;
            rgb[index] = ring.color[0];
            rgb[index + 1] = ring.color[1];
            rgb[index + 2] = ring.color[2];
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn bgra_swaps_the_blue_and_red_channels() {
        // One pixel: B=10, G=20, R=30, A=255.
        let rgb = bgra_to_rgb(&[10, 20, 30, 255], 1, 1);
        assert_eq!(rgb, vec![30, 20, 10]);
    }

    #[test]
    fn bgra_rejects_short_buffers_instead_of_panicking() {
        assert!(bgra_to_rgb(&[1, 2, 3], 4, 4).is_empty());
        assert!(bgra_to_rgb(&[], 0, 0).is_empty());
    }

    #[test]
    fn downscale_never_upscales() {
        let rgb = vec![0u8; 64 * 32 * 3];
        let (out, w, h) = downscale_rgb(rgb, 64, 32, 1920);
        assert_eq!((w, h), (64, 32));
        assert_eq!(out.len(), 64 * 32 * 3);
    }

    #[test]
    fn downscale_preserves_aspect_and_even_dimensions() {
        // Keep the buffer small: Lanczos in a debug build is not free.
        let rgb = vec![0u8; 640 * 360 * 3];
        let (out, w, h) = downscale_rgb(rgb, 640, 360, 320);
        assert_eq!(w, 320);
        assert_eq!(h, 180);
        assert_eq!(out.len(), (w * h * 3) as usize);
        assert_eq!(w % 2, 0);
        assert_eq!(h % 2, 0);
    }

    #[test]
    fn downscale_leaves_malformed_buffers_alone() {
        let rgb = vec![0u8; 10];
        let (out, w, h) = downscale_rgb(rgb, 100, 100, 50);
        assert_eq!(out.len(), 10, "a short buffer is passed through untouched");
        assert_eq!((w, h), (100, 100));
    }

    #[test]
    fn signature_is_stable_and_detects_change() {
        let frame = vec![100u8; 30 * 30 * 3];
        let same = sample_signature(&frame, 7);
        assert_eq!(sample_delta(&same, &same), 0);

        let mut changed = frame.clone();
        // The signature samples the green channel, and the mean is integer-divided,
        // so flip every green byte rather than a single pixel.
        for byte in changed.iter_mut().skip(1).step_by(3) {
            *byte = 0;
        }
        let other = sample_signature(&changed, 7);
        assert!(sample_delta(&same, &other) > 0);
    }

    #[test]
    fn length_mismatch_is_a_maximal_change() {
        assert_eq!(sample_delta(&[1, 2, 3], &[1, 2]), u32::MAX);
    }

    #[test]
    fn pointer_marker_stays_inside_the_frame() {
        let (w, h) = (64u32, 48u32);
        let mut rgb = vec![0u8; (w * h * 3) as usize];

        // Centre: the ring must paint something.
        draw_pointer_marker(&mut rgb, w, h, 32, 24);
        assert!(rgb.iter().any(|b| *b > 0), "ring painted no pixels");

        // Fully off-frame: must not panic or wrap around.
        let mut edge = vec![0u8; (w * h * 3) as usize];
        draw_pointer_marker(&mut edge, w, h, -500, -500);
        assert!(edge.iter().all(|b| *b == 0));

        // Partially off-frame near the origin: clipped, not wrapped.
        draw_pointer_marker(&mut edge, w, h, 0, 0);
        assert!(edge.iter().any(|b| *b > 0));
    }

    #[test]
    fn pointer_marker_ignores_wrongly_sized_buffers() {
        let mut rgb = vec![0u8; 9];
        draw_pointer_marker(&mut rgb, 100, 100, 50, 50);
        assert_eq!(rgb, vec![0u8; 9]);
    }
}
