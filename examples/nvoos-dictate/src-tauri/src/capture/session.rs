// SPDX-License-Identifier: LicenseRef-Proprietary
//! The Capture Studio session worker.
//!
//! One worker thread owns the microphone handle and the frame loop. It is
//! deliberately a plain `std::thread` (not async): `MicCapture` is polled with
//! `position()` + `snapshot_range()`, and `snippet::capture::freeze()` is a
//! blocking GDI call. Keeping both on one thread keeps audio time and frame
//! time trivially comparable.
//!
//! The GUI never blocks on capture: [`CaptureSession::start`] returns a `Send`
//! handle immediately, and [`CaptureSession::stop`] joins the worker.

use std::path::{Path, PathBuf};
use std::sync::atomic::{AtomicBool, Ordering};
use std::sync::Arc;
use std::thread::JoinHandle;
use std::time::{Duration, Instant};

use crate::audio::capture::MicCapture;
use crate::audio::wav::encode_f32_to_wav;
use crate::capture::encode;
use crate::capture::{
    frame_filename, AudioTrack, CaptureConfig, FrameMode, SessionManifest, SessionSummary,
    TimelineEntry, VideoTrack, FRAME_PATTERN, SCHEMA,
};
use crate::error::{AppError, AppResult};
use crate::snippet::capture::FrozenFrame;

/// A running capture session.
pub struct CaptureSession {
    stop: Arc<AtomicBool>,
    /// Set by the worker on every exit path, so a dead worker never reads as
    /// "recording".
    finished: Arc<AtomicBool>,
    started: Instant,
    out_dir: PathBuf,
    handle: Option<JoinHandle<AppResult<SessionSummary>>>,
}

impl CaptureSession {
    /// Begin recording into `out_dir` (created if missing).
    ///
    /// Fails fast when the screen-capture path is unavailable: the first frame
    /// is captured before the loop starts, so a headless or unsupported host
    /// reports the real error instead of recording silence for a minute.
    pub fn start(config: CaptureConfig, out_dir: PathBuf) -> AppResult<Self> {
        if config.fps == 0 {
            return Err(AppError::Other("capture fps must be at least 1".into()));
        }

        std::fs::create_dir_all(&out_dir)?;

        let stop = Arc::new(AtomicBool::new(false));
        let finished = Arc::new(AtomicBool::new(false));
        let stop_flag = Arc::clone(&stop);
        let finished_flag = Arc::clone(&finished);
        let started = Instant::now();
        let started_at = chrono::Utc::now();
        let dir = out_dir.clone();
        let (ready_tx, ready_rx) = std::sync::mpsc::channel();

        let handle = std::thread::Builder::new()
            .name("nvoos-capture".into())
            .spawn(move || {
                worker(
                    config,
                    dir,
                    stop_flag,
                    finished_flag,
                    started,
                    started_at,
                    ready_tx,
                )
            })
            .map_err(|error| AppError::Other(format!("could not start capture worker: {error}")))?;

        // Wait for the worker's first frame (or its failure) before handing a
        // session back. Without this, an unavailable screen-capture path would
        // still look like a running recording.
        match ready_rx.recv_timeout(Duration::from_secs(10)) {
            Ok(Ok(())) => Ok(Self {
                stop,
                finished,
                started,
                out_dir,
                handle: Some(handle),
            }),
            Ok(Err(error)) => {
                let _ = handle.join();
                Err(error)
            }
            Err(_) => {
                stop.store(true, Ordering::SeqCst);
                let _ = handle.join();
                Err(AppError::Other(
                    "capture did not produce a first frame within 10 seconds".into(),
                ))
            }
        }
    }

    /// Whether the session is still recording.
    pub fn is_recording(&self) -> bool {
        !self.stop.load(Ordering::SeqCst) && !self.finished.load(Ordering::SeqCst)
    }

    /// Elapsed recording time.
    pub fn elapsed_ms(&self) -> u64 {
        self.started.elapsed().as_millis() as u64
    }

    /// The session directory.
    pub fn dir(&self) -> &Path {
        &self.out_dir
    }

    /// Stop recording and return the finished session.
    ///
    /// The audio WAV, frames, optional timeline, and `session.json` are all
    /// written before this returns.
    pub fn stop(mut self) -> AppResult<SessionSummary> {
        self.stop.store(true, Ordering::SeqCst);
        match self.handle.take() {
            Some(handle) => handle
                .join()
                .map_err(|_| AppError::Other("capture worker panicked".into()))?,
            None => Err(AppError::Other("capture session already stopped".into())),
        }
    }
}

impl Drop for CaptureSession {
    fn drop(&mut self) {
        // A dropped handle must not leave a recording running.
        self.stop.store(true, Ordering::SeqCst);
        if let Some(handle) = self.handle.take() {
            let _ = handle.join();
        }
    }
}

/// Convert a frozen frame to RGB and stamp the synthetic pointer on it.
///
/// GDI `BitBlt` captures the desktop without the OS cursor, so this is the only
/// pointer the recording will show.
fn frame_to_rgb(frame: &FrozenFrame, pointer_marker: bool) -> Vec<u8> {
    let mut rgb = encode::bgra_to_rgb(&frame.bgra, frame.width, frame.height);

    if pointer_marker {
        if let Some((pointer_x, pointer_y)) = pointer_position() {
            encode::draw_pointer_marker(
                &mut rgb,
                frame.width,
                frame.height,
                pointer_x - frame.origin.0,
                pointer_y - frame.origin.1,
            );
        }
    }

    rgb
}

fn worker(
    config: CaptureConfig,
    out_dir: PathBuf,
    stop: Arc<AtomicBool>,
    finished: Arc<AtomicBool>,
    started: Instant,
    started_at: chrono::DateTime<chrono::Utc>,
    ready: std::sync::mpsc::Sender<AppResult<()>>,
) -> AppResult<SessionSummary> {
    let result = worker_inner(config, out_dir, stop, started, started_at, ready);
    // Every exit path (success, early failure, panic-free return) flips this,
    // so `is_recording()` cannot outlive the worker.
    finished.store(true, Ordering::SeqCst);
    result
}

fn worker_inner(
    config: CaptureConfig,
    out_dir: PathBuf,
    stop: Arc<AtomicBool>,
    started: Instant,
    started_at: chrono::DateTime<chrono::Utc>,
    ready: std::sync::mpsc::Sender<AppResult<()>>,
) -> AppResult<SessionSummary> {
    let frames_dir = out_dir.join("frames");
    std::fs::create_dir_all(&frames_dir)?;

    let fps = config.fps.clamp(1, 30);
    let interval = Duration::from_millis((1000 / fps as u64).max(10));

    // Screen-only recording is allowed: a missing microphone degrades the
    // session instead of failing it.
    let mic = match MicCapture::start(60, config.input_device.as_deref(), 250) {
        Ok(mic) => Some(mic),
        Err(error) => {
            tracing::warn!("capture: microphone unavailable ({error}); recording screen only");
            None
        }
    };
    let has_mic = mic.is_some();
    let sample_rate = mic.as_ref().map(|mic| mic.sample_rate()).unwrap_or(16_000);

    let mut last_position = mic.as_ref().map(MicCapture::position).unwrap_or(0);
    let mut samples: Vec<f32> = Vec::new();
    let mut timeline: Vec<TimelineEntry> = Vec::new();

    // Fail fast: capture the first frame before entering the loop.
    let first = match crate::snippet::capture::freeze() {
        Ok(frame) => frame,
        Err(error) => {
            let message = format!("screen capture unavailable: {error}");
            let _ = ready.send(Err(AppError::Other(message.clone())));
            return Err(AppError::Other(message));
        }
    };

    let first_rgb = frame_to_rgb(&first, config.pointer_marker);
    let first_signature = encode::sample_signature(&first_rgb, 97);
    let (width, height) = match write_frame(
        &config,
        &frames_dir,
        first_rgb,
        first.width,
        first.height,
        0,
    ) {
        Ok(size) => size,
        Err(error) => {
            let _ = ready.send(Err(AppError::Other(error.to_string())));
            return Err(error);
        }
    };
    timeline.push(TimelineEntry {
        file: frame_filename(0),
        t_ms: 0,
    });
    let mut frame_size = (width, height);
    let mut frames = 1usize;

    let mut previous_signature = first_signature;
    let mut next_tick = Instant::now() + interval;

    // The session is real from here on: the first frame is on disk.
    let _ = ready.send(Ok(()));

    loop {
        if stop.load(Ordering::SeqCst) {
            break;
        }
        if config.max_seconds > 0 && started.elapsed().as_secs() >= config.max_seconds {
            break;
        }

        if let Some(mic) = &mic {
            let position = mic.position();
            if position > last_position {
                samples.extend(mic.snapshot_range(last_position, position));
                last_position = position;
            }
        }

        if Instant::now() >= next_tick {
            next_tick += interval;
            let t_ms = started.elapsed().as_millis() as u64;

            match crate::snippet::capture::freeze() {
                Ok(frame) => {
                    let rgb = frame_to_rgb(&frame, config.pointer_marker);
                    let signature = encode::sample_signature(&rgb, 97);
                    let changed = encode::sample_delta(&previous_signature, &signature)
                        >= config.change_threshold;

                    if config.frame_mode == FrameMode::Constant || changed {
                        let (width, height) = write_frame(
                            &config,
                            &frames_dir,
                            rgb,
                            frame.width,
                            frame.height,
                            frames,
                        )?;
                        if config.frame_mode == FrameMode::OnChange {
                            timeline.push(TimelineEntry {
                                file: frame_filename(frames),
                                t_ms,
                            });
                        }
                        previous_signature = signature;
                        frame_size = (width, height);
                        frames += 1;
                    }
                }
                Err(error) => tracing::warn!("capture: frame skipped: {error}"),
            }
        }

        std::thread::sleep(Duration::from_millis(4));
    }

    // Final audio drain before the stream is dropped.
    if let Some(mic) = &mic {
        let position = mic.position();
        if position > last_position {
            samples.extend(mic.snapshot_range(last_position, position));
        }
    }
    drop(mic);

    if has_mic {
        std::fs::write(
            out_dir.join("audio.wav"),
            encode_f32_to_wav(&samples, sample_rate),
        )?;
    }

    if config.frame_mode == FrameMode::OnChange {
        let mut jsonl = String::with_capacity(timeline.len() * 48);
        for entry in &timeline {
            let line = serde_json::to_string(entry)
                .map_err(|error| AppError::Other(format!("frames.jsonl: {error}")))?;
            jsonl.push_str(&line);
            jsonl.push('\n');
        }
        std::fs::write(out_dir.join("frames.jsonl"), jsonl)?;
    }

    let duration_ms = started.elapsed().as_millis() as u64;
    let name = out_dir
        .file_name()
        .and_then(|name| name.to_str())
        .unwrap_or("capture")
        .to_string();

    let manifest = SessionManifest {
        schema: SCHEMA.to_string(),
        name,
        started_at: started_at.to_rfc3339(),
        ended_at: chrono::Utc::now().to_rfc3339(),
        duration_ms,
        audio: has_mic.then(|| AudioTrack {
            file: "audio.wav".to_string(),
            sample_rate,
            channels: 1,
            format: "pcm_s16le".to_string(),
        }),
        video: VideoTrack {
            mode: config.frame_mode.manifest_mode().to_string(),
            dir: "frames".to_string(),
            fps,
            width: frame_size.0,
            height: frame_size.1,
            pattern: FRAME_PATTERN.to_string(),
        },
        app_version: env!("CARGO_PKG_VERSION").to_string(),
        platform: std::env::consts::OS.to_string(),
    };

    let manifest_json = serde_json::to_string_pretty(&manifest)
        .map_err(|error| AppError::Other(format!("session.json: {error}")))?;
    std::fs::write(out_dir.join("session.json"), manifest_json)?;

    Ok(SessionSummary {
        dir: out_dir,
        duration_ms,
        audio_samples: samples.len(),
        frames,
        manifest,
    })
}

/// Downscale, encode, and write one frame. Returns the stored dimensions.
fn write_frame(
    config: &CaptureConfig,
    frames_dir: &Path,
    rgb: Vec<u8>,
    source_width: u32,
    source_height: u32,
    index: usize,
) -> AppResult<(u32, u32)> {
    let (scaled, width, height) =
        encode::downscale_rgb(rgb, source_width, source_height, config.max_width);

    encode::write_jpeg_rgb(
        &scaled,
        width,
        height,
        config.jpeg_quality,
        &frames_dir.join(frame_filename(index)),
    )?;

    Ok((width, height))
}

/// The OS pointer position, if available.
///
/// `GetCursorPos` reports virtual-screen coordinates, matching
/// `FrozenFrame::origin`, so the caller subtracts the origin.
#[cfg(windows)]
fn pointer_position() -> Option<(i32, i32)> {
    use windows::Win32::Foundation::POINT;
    use windows::Win32::UI::WindowsAndMessaging::GetCursorPos;

    let mut point = POINT::default();
    // SAFETY: GetCursorPos writes one POINT to a valid stack location and
    // touches no other caller state.
    unsafe {
        GetCursorPos(&mut point).ok()?;
    }
    Some((point.x, point.y))
}

#[cfg(not(windows))]
fn pointer_position() -> Option<(i32, i32)> {
    None
}
