// SPDX-License-Identifier: LicenseRef-Proprietary
//! Capture Studio (Proposal 175): record your own how-to content.
//!
//! Two local capture planes, composed from code that already ships:
//!
//! 1. **Microphone** — reuses `MicCapture`, whose ring buffer exposes
//!    `position()` + `snapshot_range()`, so the session worker copies new
//!    samples on a timer and never blocks the audio callback.
//! 2. **Screen frames** — reuses `snippet::capture::freeze()`, the same
//!    in-memory GDI virtual-screen grab the OCR snippet uses.
//!
//! Nothing here encodes video. The desktop app is deliberately FFmpeg-free
//! (Proposal 071); the session folder is a *contract* that
//! `bin/assemble-capture-session.mjs` turns into an MP4 on the workstation.
//!
//! ## Session folder
//!
//! ```text
//! <session>/
//!   session.json      manifest (schema `nvoos.capture.session/1`)
//!   audio.wav         mono 16-bit PCM
//!   frames/           frame-000000.jpg …
//!   frames.jsonl      one {"file","t_ms"} per line (on-change mode only)
//! ```
//!
//! ## Type stability
//!
//! `CaptureConfig`/`FrameMode` live in `config.rs` and `CaptureSession` has a
//! stub body when the `capture` feature is absent, so `AppState`, the IPC
//! command list, and `Settings` are identical in every build. Only the capture
//! bodies are feature-gated.

use std::path::PathBuf;

use serde::{Deserialize, Serialize};

pub use crate::config::{CaptureConfig, FrameMode};

#[cfg(feature = "capture")]
pub mod encode;
#[cfg(feature = "capture")]
pub mod session;

#[cfg(feature = "capture")]
pub use session::CaptureSession;

#[cfg(not(feature = "capture"))]
pub use stub::CaptureSession;

/// Manifest schema id. Keep in step with `bin/assemble-capture-session.mjs`.
pub const SCHEMA: &str = "nvoos.capture.session/1";

/// Default frame filename pattern (also the ffmpeg `image2` pattern).
pub const FRAME_PATTERN: &str = "frame-%06d.jpg";

/// Whether the capture loop is compiled into this build.
pub fn available() -> bool {
    cfg!(feature = "capture")
}

/// Audio track description in the manifest.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
pub struct AudioTrack {
    pub file: String,
    pub sample_rate: u32,
    pub channels: u16,
    pub format: String,
}

/// Video track description in the manifest.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
pub struct VideoTrack {
    /// `constant` | `timeline`.
    pub mode: String,
    pub dir: String,
    pub fps: u32,
    pub width: u32,
    pub height: u32,
    pub pattern: String,
}

/// One entry in `frames.jsonl`.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
pub struct TimelineEntry {
    pub file: String,
    pub t_ms: u64,
}

/// `session.json` contents.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
pub struct SessionManifest {
    pub schema: String,
    pub name: String,
    pub started_at: String,
    pub ended_at: String,
    pub duration_ms: u64,
    pub audio: Option<AudioTrack>,
    pub video: VideoTrack,
    pub app_version: String,
    pub platform: String,
}

/// What a finished session reports back to the UI.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
pub struct SessionSummary {
    pub dir: PathBuf,
    pub duration_ms: u64,
    pub audio_samples: usize,
    pub frames: usize,
    pub manifest: SessionManifest,
}

/// Live capture state for the Home panel.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
pub struct CaptureStatus {
    pub available: bool,
    pub running: bool,
    pub elapsed_ms: u64,
    pub dir: String,
}

impl CaptureStatus {
    /// Not recording.
    pub fn idle() -> Self {
        Self {
            available: available(),
            running: false,
            elapsed_ms: 0,
            dir: String::new(),
        }
    }
}

/// The canonical frame filename for an index.
///
/// `frame_filename(42)` returns `"frame-000042.jpg"`.
pub fn frame_filename(index: usize) -> String {
    format!("frame-{index:06}.jpg")
}

/// Stub session for builds without the `capture` feature.
///
/// Keeps `AppState`, the IPC command list and the webview contract identical
/// across builds; every method reports the surface as not compiled.
#[cfg(not(feature = "capture"))]
mod stub {
    use std::path::{Path, PathBuf};

    use crate::capture::{CaptureConfig, SessionSummary};
    use crate::error::{AppError, AppResult};

    /// Placeholder that can never start a recording.
    pub struct CaptureSession;

    impl CaptureSession {
        pub fn start(_config: CaptureConfig, _out_dir: PathBuf) -> AppResult<Self> {
            Err(AppError::Unsupported(
                "screen capture is not compiled into this build".into(),
            ))
        }

        pub fn is_recording(&self) -> bool {
            false
        }

        pub fn elapsed_ms(&self) -> u64 {
            0
        }

        pub fn dir(&self) -> &Path {
            Path::new("")
        }

        pub fn stop(self) -> AppResult<SessionSummary> {
            Err(AppError::Unsupported(
                "screen capture is not compiled into this build".into(),
            ))
        }
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn frame_names_are_zero_padded_and_sortable() {
        assert_eq!(frame_filename(0), "frame-000000.jpg");
        assert_eq!(frame_filename(42), "frame-000042.jpg");
        assert_eq!(frame_filename(999_999), "frame-999999.jpg");

        let mut names = vec![frame_filename(10), frame_filename(2), frame_filename(1)];
        names.sort();
        assert_eq!(
            names,
            vec![
                "frame-000001.jpg".to_string(),
                "frame-000002.jpg".to_string(),
                "frame-000010.jpg".to_string()
            ]
        );
    }

    #[test]
    fn on_change_speaks_the_assemblers_timeline_dialect() {
        assert_eq!(FrameMode::Constant.manifest_mode(), "constant");
        assert_eq!(FrameMode::OnChange.manifest_mode(), "timeline");
    }

    #[test]
    fn schema_is_pinned() {
        // The assembler hard-checks this prefix. Changing it is a breaking
        // change to recorded sessions already on disk.
        assert_eq!(SCHEMA, "nvoos.capture.session/1");
        assert!(SCHEMA.starts_with("nvoos.capture.session/"));
    }

    #[test]
    fn manifest_round_trips_with_the_field_names_the_assembler_reads() {
        let manifest = SessionManifest {
            schema: SCHEMA.to_string(),
            name: "how-to-create-an-assistant".to_string(),
            started_at: "2026-12-02T10:00:00+00:00".to_string(),
            ended_at: "2026-12-02T10:03:34+00:00".to_string(),
            duration_ms: 214_000,
            audio: Some(AudioTrack {
                file: "audio.wav".to_string(),
                sample_rate: 16_000,
                channels: 1,
                format: "pcm_s16le".to_string(),
            }),
            video: VideoTrack {
                mode: FrameMode::OnChange.manifest_mode().to_string(),
                dir: "frames".to_string(),
                fps: 12,
                width: 1920,
                height: 1080,
                pattern: FRAME_PATTERN.to_string(),
            },
            app_version: "0.4.0".to_string(),
            platform: "windows".to_string(),
        };

        let json = serde_json::to_string(&manifest).expect("serialize");
        assert!(json.contains("\"duration_ms\":214000"));
        assert!(json.contains("\"sample_rate\":16000"));

        let back: SessionManifest = serde_json::from_str(&json).expect("deserialize");
        assert_eq!(back, manifest);
    }

    #[test]
    fn timeline_entry_matches_the_jsonl_contract() {
        let entry = TimelineEntry {
            file: frame_filename(7),
            t_ms: 1_250,
        };
        let json = serde_json::to_string(&entry).expect("serialize");
        assert_eq!(json, r#"{"file":"frame-000007.jpg","t_ms":1250}"#);
    }

    #[test]
    fn defaults_are_recording_safe() {
        let config = CaptureConfig::default();
        assert_eq!(config.frame_mode, FrameMode::OnChange);
        assert!(config.pointer_marker, "GDI capture has no OS cursor");
        assert!((1..=30).contains(&config.fps));
        assert!((60..=95).contains(&config.jpeg_quality));
        assert_eq!(config.max_seconds, 0, "no silent time limit");
    }

    #[test]
    fn idle_status_reports_the_build_capability() {
        let status = CaptureStatus::idle();
        assert_eq!(status.available, available());
        assert!(!status.running);
        assert_eq!(status.elapsed_ms, 0);
    }
}
