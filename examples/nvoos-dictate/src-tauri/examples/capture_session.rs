// SPDX-License-Identifier: LicenseRef-Proprietary
//! Capture Studio — headless recorder (Proposal 175).
//!
//! Records a session folder without launching the GUI, so the capture pipeline
//! can be exercised (and a real tutorial recorded) before the Settings and Home
//! panels are wired.
//!
//! ```text
//! cargo run --features capture --example capture_session -- \
//!     --out ./captures/assistant-demo --seconds 20
//!
//! node bin/assemble-capture-session.mjs ./captures/assistant-demo
//! ```
//!
//! Flags:
//!   --out <dir>      session directory (default `capture-session`)
//!   --seconds <n>    recording length (default 10)
//!   --fps <n>        frame-rate ceiling (default 12)
//!   --width <n>      downscale width (default 1920)
//!   --device <name>  microphone by display name (default: OS default)
//!   --constant       write every tick instead of only on change
//!   --no-pointer     do not stamp the synthetic pointer ring

use std::path::PathBuf;
use std::time::Duration;

use nvoos_dictate_lib::capture::{CaptureConfig, CaptureSession, FrameMode};

fn print_usage() {
    println!("Capture Studio — headless recorder");
    println!();
    println!("Usage: cargo run --features capture --example capture_session -- [options]");
    println!();
    println!("  --out <dir>      session directory (default capture-session)");
    println!("  --seconds <n>    recording length (default 10)");
    println!("  --fps <n>        frame-rate ceiling (default 12)");
    println!("  --width <n>      downscale width (default 1920)");
    println!("  --device <name>  microphone by display name");
    println!("  --constant       write every tick instead of only on change");
    println!("  --no-pointer     do not stamp the synthetic pointer ring");
    println!();
    println!("Assemble the result with:");
    println!("  node bin/assemble-capture-session.mjs <dir>");
}

fn main() {
    let mut config = CaptureConfig::default();
    let mut out = PathBuf::from("capture-session");
    let mut seconds = 10u64;

    let mut args = std::env::args().skip(1);
    while let Some(arg) = args.next() {
        match arg.as_str() {
            "--out" => {
                if let Some(value) = args.next() {
                    out = PathBuf::from(value);
                }
            }
            "--seconds" => {
                if let Some(value) = args.next() {
                    seconds = value.parse().unwrap_or(10);
                }
            }
            "--fps" => {
                if let Some(value) = args.next() {
                    config.fps = value.parse().unwrap_or(12);
                }
            }
            "--width" => {
                if let Some(value) = args.next() {
                    config.max_width = value.parse().unwrap_or(1920);
                }
            }
            "--device" => {
                if let Some(value) = args.next() {
                    config.input_device = Some(value);
                }
            }
            "--constant" => config.frame_mode = FrameMode::Constant,
            "--no-pointer" => config.pointer_marker = false,
            "--help" | "-h" => {
                print_usage();
                return;
            }
            other => {
                eprintln!("unknown argument: {other}");
                print_usage();
                std::process::exit(2);
            }
        }
    }

    config.max_seconds = seconds;

    println!("NV oOS Cognition — Capture Studio");
    println!("  out:     {}", out.display());
    println!("  seconds: {seconds}");
    println!("  fps:     {}", config.fps);
    println!("  mode:    {:?}", config.frame_mode);
    println!("  width:   {}", config.max_width);
    println!();

    let session = match CaptureSession::start(config, out) {
        Ok(session) => session,
        Err(error) => {
            eprintln!("could not start capture: {error}");
            std::process::exit(1);
        }
    };

    // The worker self-stops at `max_seconds`; this loop just keeps the CLI
    // alive and prints progress so a long recording does not look hung.
    let deadline = Duration::from_secs(seconds.max(1));
    while session.elapsed_ms() < deadline.as_millis() as u64 {
        std::thread::sleep(Duration::from_secs(1));
        println!("  recording… {}s", session.elapsed_ms() / 1000);
    }

    match session.stop() {
        Ok(summary) => {
            println!();
            println!("✅ session: {}", summary.dir.display());
            println!("   duration: {:.1}s", summary.duration_ms as f64 / 1000.0);
            println!("   frames:   {}", summary.frames);
            println!("   audio:    {} samples", summary.audio_samples);
            println!();
            println!("Assemble it with:");
            println!(
                "  node bin/assemble-capture-session.mjs {}",
                summary.dir.display()
            );
        }
        Err(error) => {
            eprintln!("capture failed: {error}");
            std::process::exit(1);
        }
    }
}
