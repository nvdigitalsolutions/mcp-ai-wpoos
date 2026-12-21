// SPDX-License-Identifier: LicenseRef-Proprietary
//! User settings: DTOs, defaults, and persistence.
//!
//! Security invariant: `Settings` holds **no secrets**. Credentials and API
//! keys live exclusively in the OS keychain via `state::SecretStore`. The
//! JSON file at `{app_config_dir}/config.json` must remain safe to back up
//! and safe to read by any local user.

use std::collections::HashMap;
use std::fs;
use std::path::PathBuf;

use serde::{Deserialize, Serialize};

use crate::error::AppResult;

/// Foreground-app category used to pick a cleanup profile.
#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, Deserialize, Default)]
pub enum AppCategory {
    #[default]
    Default,
    Code,
    Terminal,
    Chat,
    Mail,
    Docs,
    Browser,
}

impl AppCategory {
    /// Map a Windows process name (lowercased, with or without `.exe`) to a category.
    pub fn from_process_name(process: &str) -> Self {
        let p = process.to_lowercase();
        match p.as_str() {
            // Code editors / IDEs.
            "code" | "code - insiders" | "devenv" | "idea64" | "pycharm64" | "webstorm64"
            | "sublime_text" | "notepad++" | "cursor" | "zed" => AppCategory::Code,
            // Terminals.
            "windowsterminal" | "wt" | "cmd" | "powershell" | "pwsh" | "alacritty"
            | "wezterm-gui" | "conhost" | "kitty" => AppCategory::Terminal,
            // Chat / messaging.
            "slack" | "discord" | "telegram" | "whatsapp" | "teams" | "zoom" | "signal"
            | "messenger" | "element" => AppCategory::Chat,
            // Mail.
            "outlook" | "hxmail" | "mail" | "thunderbird" => AppCategory::Mail,
            // Documents.
            "winword" | "excel" | "powerpnt" | "notepad" | "write" | "wordpad" | "lyx"
            | "scrivener" => AppCategory::Docs,
            // Browsers.
            "chrome" | "msedge" | "firefox" | "brave" | "opera" | "arc" => AppCategory::Browser,
            _ => AppCategory::Default,
        }
    }

    /// Map a macOS bundle identifier to a category (P5 port; the analogue of
    /// [`Self::from_process_name`]). Bundle IDs are case-sensitive and
    /// conventionally lowercase; compare as-is.
    pub fn from_bundle_id(bundle_id: &str) -> Self {
        match bundle_id {
            // Code editors / IDEs.
            "com.microsoft.VSCode"
            | "com.microsoft.VSCodeInsiders"
            | "com.jetbrains.intellij"
            | "com.jetbrains.pycharm"
            | "com.jetbrains.webstorm"
            | "com.sublimetext.4"
            | "com.todesktop.230313mzl4w4u92"
            | "dev.zed.Zed" => AppCategory::Code,
            // Terminals.
            "com.apple.Terminal"
            | "com.googlecode.iterm2"
            | "org.alacritty"
            | "com.github.wez.wezterm"
            | "net.kovidgoyal.kitty"
            | "io.warp" => AppCategory::Terminal,
            // Chat / messaging.
            "com.tinyspeck.slackmacgap"
            | "com.hnc.Discord"
            | "ru.keepcoder.Telegram"
            | "com.microsoft.teams2"
            | "us.zoom.xos"
            | "org.whispersystems.signal-desktop"
            | "com.viber.osx"
            | "chat.rocket.mac" => AppCategory::Chat,
            // Mail.
            "com.apple.mail"
            | "com.microsoft.Outlook"
            | "com.readdle.smartemail-Mac"
            | "org.mozilla.thunderbird"
            | "com.sparkmailapp.Spark" => AppCategory::Mail,
            // Documents.
            "com.microsoft.Word"
            | "com.microsoft.Excel"
            | "com.microsoft.Powerpoint"
            | "com.apple.TextEdit"
            | "com.apple.iWork.Pages"
            | "com.apple.iWork.Numbers"
            | "com.literatureandlatte.scrivener3" => AppCategory::Docs,
            // Browsers.
            "com.apple.Safari"
            | "com.google.Chrome"
            | "com.brave.Browser"
            | "org.mozilla.firefox"
            | "com.operasoftware.Opera"
            | "company.thebrowser.Browser" => AppCategory::Browser,
            _ => AppCategory::Default,
        }
    }

    pub fn id(&self) -> &'static str {
        match self {
            AppCategory::Default => "default",
            AppCategory::Code => "code",
            AppCategory::Terminal => "terminal",
            AppCategory::Chat => "chat",
            AppCategory::Mail => "mail",
            AppCategory::Docs => "docs",
            AppCategory::Browser => "browser",
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct HotkeyConfig {
    /// Virtual-key name for push-to-talk: `RAlt` or `RCtrl`.
    pub ptt_key: String,
    /// PTT delivery mode: `hold` (press-and-hold, Windows hook or the macOS
    /// CGEventTap) or `toggle` (first activation arms, second finalizes —
    /// the permission-free combo path on macOS/Linux). Windows ignores this
    /// field (the hook always delivers hold semantics).
    pub ptt_mode: String,
    /// Global shortcut combo used in `toggle` mode (tauri global-shortcut
    /// syntax, e.g. `Command+Option+Space`). Unused on Windows.
    pub ptt_combo: String,
    /// Cancel the current dictation with Escape.
    pub esc_cancels: bool,
    /// Window (ms) in which press-release-press counts as a double-tap toggle.
    pub double_tap_ms: u64,
}

impl Default for HotkeyConfig {
    fn default() -> Self {
        Self {
            ptt_key: "RAlt".to_string(),
            // macOS: the permission-free default (macos-port-plan D2). The
            // event-tap hold mode is opt-in from Settings. Linux keeps the
            // existing plugin toggle; Windows ignores the field.
            #[cfg(target_os = "macos")]
            ptt_mode: "toggle".to_string(),
            #[cfg(not(target_os = "macos"))]
            ptt_mode: "hold".to_string(),
            #[cfg(target_os = "macos")]
            ptt_combo: "Command+Option+Space".to_string(),
            #[cfg(not(target_os = "macos"))]
            ptt_combo: "Control+Shift+Space".to_string(),
            esc_cancels: true,
            double_tap_ms: 400,
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct EngineConfig {
    /// `parakeet` | `whisper` | `moonshine` | `mock`.
    pub engine: String,
    /// Model id per engine, e.g. `sherpa-onnx-nemo-parakeet-tdt-0.6b-v2-int8` or `base.en`.
    pub model: String,
    pub language: Option<String>,
    pub num_threads: usize,
}

impl Default for EngineConfig {
    fn default() -> Self {
        Self {
            engine: "mock".to_string(),
            model: "sherpa-onnx-nemo-parakeet-tdt-0.6b-v2-int8".to_string(),
            language: None,
            num_threads: num_cpus::physical(),
        }
    }
}

/// Tiny helper so we don't pull a full num_cpus dep into settings.
mod num_cpus {
    pub fn physical() -> usize {
        std::thread::available_parallelism()
            .map(|n| n.get())
            .unwrap_or(4)
    }
}

/// Stage-1 number normalization (Proposal 144 §4.1). The rule is tiered: the
/// unambiguous tiers are always on, and the tier that rewrote ordinary prose
/// (bare cardinals) is opt-in.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct NumberRuleConfig {
    /// Master switch for the number rule.
    pub enabled: bool,
    /// T4: convert a bare cardinal ("one", "twenty") that has neither a numeric
    /// cue before it nor a unit after it. Off by default.
    pub bare_small: bool,
    /// Run the rule in the Code and Terminal categories (off by default: those
    /// profiles care about identifiers, not prose).
    pub in_code: bool,
    /// Group thousands in prose output (`$1,000` rather than `$1000`).
    pub thousands_separator: bool,
}

impl Default for NumberRuleConfig {
    fn default() -> Self {
        Self {
            enabled: true,
            bare_small: false,
            in_code: false,
            thousands_separator: true,
        }
    }
}

/// One entry in the Stage-2 provider chain (Proposal 215).
///
/// `id` names a provider (`lm_studio`, `ollama`, `nvoos`, `openai_compat`);
/// the optional `model` overrides the provider's configured model for this
/// chain slot.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq, Eq, Default)]
#[serde(default)]
pub struct ProviderEntry {
    pub id: String,
    #[serde(default)]
    pub model: Option<String>,
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct CleanupConfig {
    /// Stage-2 provider: `disabled` | `openai_compat` | `nvoos` | `lm_studio` | `ollama` | `unsloth`.
    /// Legacy single-provider selector — when `provider_chain` is set, the chain wins.
    pub provider: String,
    /// Ordered provider chain (Proposal 215). When non-empty, `LadderProvider`
    /// tries each entry in order until one succeeds or the budget expires.
    /// An empty chain preserves the single-`provider` behaviour byte-for-byte.
    pub provider_chain: Vec<ProviderEntry>,
    /// Master switch for Stage-2 polish. Off by default — the provider must
    /// be explicitly enabled before any polish request is dispatched. This is
    /// intentionally separate from `wait_for_llm_ms` so that a `0` latency knob
    /// can no longer silently disable a feature the user already turned on.
    pub polish_enabled: bool,
    /// Paste waits up to this many ms for the Stage-2 polish before falling
    /// back to Stage-1 text (decision record 0001). Only meaningful when
    /// `polish_enabled`; `0` = paste Stage-1 text immediately (see
    /// `replace_on_completion`).
    pub wait_for_llm_ms: u64,
    /// When true, a fast Stage-2 result replaces the clipboard before paste.
    pub replace_on_completion: bool,
    /// Disable Stage-1 rules entirely (raw ASR output, spacing only).
    pub deterministic_cleanup: bool,
    /// Tiered number normalization (Proposal 144).
    pub numbers: NumberRuleConfig,
}

impl Default for CleanupConfig {
    fn default() -> Self {
        Self {
            provider: "disabled".to_string(),
            provider_chain: Vec::new(),
            polish_enabled: false,
            wait_for_llm_ms: 1500,
            replace_on_completion: true,
            deterministic_cleanup: true,
            numbers: NumberRuleConfig::default(),
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct NvoosConfig {
    pub site_url: String,
    pub assistant_id: Option<String>,
    /// System prompt sent with every cleanup request.
    pub cleanup_prompt: String,
    /// Optional per-request provider override for the polish chat call
    /// (blank = the assistant's configured provider).
    pub polish_provider: Option<String>,
    /// Optional per-request model override for the polish chat call
    /// (blank = the assistant's configured model, e.g. `deepseek-flash`).
    pub polish_model: Option<String>,
    pub archive_enabled: bool,
}

impl Default for NvoosConfig {
    fn default() -> Self {
        Self {
            site_url: String::new(),
            assistant_id: None,
            cleanup_prompt: "You are a dictation editor. Return only the cleaned text: remove filler words, fix grammar and punctuation, keep names, numbers and code identifiers exactly as written, and preserve the meaning.".to_string(),
            polish_provider: None,
            polish_model: None,
            archive_enabled: false,
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct OpenAiCompatConfig {
    /// OpenAI-compatible base URL (defaults to https://api.openai.com/v1).
    pub base_url: String,
    pub model: String,
}

impl Default for OpenAiCompatConfig {
    fn default() -> Self {
        Self {
            base_url: "https://api.openai.com/v1".to_string(),
            model: "gpt-4o-mini".to_string(),
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct LmStudioConfig {
    /// OpenAI-compatible base URL, e.g. `http://localhost:1234/v1`. Local
    /// servers are plain http; a remote/headless server must be https://
    /// (the provider enforces the same egress invariant as the NV oOS client).
    pub base_url: String,
    /// LM Studio model identifier (from `GET /v1/models`), or empty to omit
    /// the `model` field entirely and let the server serve its single loaded
    /// model (LM Studio's documented single-model behaviour).
    pub model: String,
    /// Idle-TTL / cold-load awareness: wait up to this many ms for a model
    /// that LM Studio must Just-In-Time load before the polish call gives up
    /// (0 = rely on `cleanup.wait_for_llm_ms` only).
    pub load_timeout_ms: u64,
}

impl Default for LmStudioConfig {
    fn default() -> Self {
        Self {
            base_url: "http://localhost:1234/v1".to_string(),
            model: String::new(),
            load_timeout_ms: 0,
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct OllamaConfig {
    /// OpenAI-compatible base URL, e.g. `http://localhost:11434/v1`. Local
    /// servers are plain http; a remote/headless server must be https://.
    pub base_url: String,
    /// Ollama model name (from `GET /v1/models`), or empty to omit the
    /// `model` field and let the server use its single loaded model.
    pub model: String,
    /// Cold-load awareness: wait up to this many ms for a model that Ollama
    /// must load on demand before the polish call gives up (0 = rely on
    /// `cleanup.wait_for_llm_ms` only).
    pub load_timeout_ms: u64,
}

impl Default for OllamaConfig {
    fn default() -> Self {
        Self {
            base_url: "http://localhost:11434/v1".to_string(),
            model: String::new(),
            load_timeout_ms: 0,
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct UnslothConfig {
    /// OpenAI-compatible base URL, e.g. `http://localhost:8888/v1`. Local
    /// servers are plain http; a remote/headless server must be https://.
    /// Both `http://host:port` and `http://host:port/v1` are accepted; the
    /// base must carry the `/v1` path (`GET /v1/models`, `/v1/chat/completions`).
    pub base_url: String,
    /// Unsloth model id (from `GET /v1/models`), e.g.
    /// `unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`, or `"default"` for the active
    /// model. Empty = omit the `model` field and let the server pick.
    pub model: String,
    /// Cold-load awareness: wait up to this many ms for a model that Unsloth
    /// must load on demand before the polish call gives up (0 = rely on
    /// `cleanup.wait_for_llm_ms` only).
    pub load_timeout_ms: u64,
}

impl Default for UnslothConfig {
    fn default() -> Self {
        Self {
            base_url: "http://localhost:8888/v1".to_string(),
            model: String::new(),
            load_timeout_ms: 0,
        }
    }
}

/// Microphone capture strategy (Proposal 144 §4.3).
#[derive(Debug, Clone, Copy, Serialize, Deserialize, PartialEq, Eq, Default)]
#[serde(rename_all = "snake_case")]
pub enum CaptureMode {
    /// The stream runs continuously: zero resume latency and a full pre-roll
    /// window, at the cost of the OS microphone-in-use indicator staying lit
    /// while the app runs.
    #[default]
    Resident,
    /// The stream is paused when idle and resumed on key-down. The indicator
    /// clears and the audio endpoint can idle; pre-roll is given up and a
    /// resume latency is paid per dictation.
    OnDemand,
}

impl CaptureMode {
    /// Stable id used in settings JSON and diagnostics.
    pub fn id(self) -> &'static str {
        match self {
            Self::Resident => "resident",
            Self::OnDemand => "on_demand",
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct AudioConfig {
    pub sample_rate: u32,
    /// Pre-roll captured before the hotkey press, so the first syllable is kept.
    pub pre_roll_ms: u64,
    /// Ring buffer capacity in seconds (audio is never persisted).
    pub ring_capacity_secs: usize,
    /// Recording must be at least this long to count.
    pub min_utterance_ms: u64,
    /// Capture device by display name, or `None` for the OS default.
    /// A stored name that no longer resolves (unplugged) falls back to the
    /// default device at start; the actual device is always visible on the
    /// Diagnostics page.
    pub input_device: Option<String>,
    /// Resident (default) or on-demand capture (Proposal 144 §4.3).
    pub capture_mode: CaptureMode,
    /// On-demand only: keep the stream running this long after a dictation so
    /// a quick follow-up does not pay the resume cost again.
    pub linger_ms: u64,
    /// On-demand only: how long to wait for the first callback after a resume
    /// before reporting that capture did not come back.
    pub resume_timeout_ms: u64,
}

impl Default for AudioConfig {
    fn default() -> Self {
        Self {
            sample_rate: 16000,
            pre_roll_ms: 300,
            ring_capacity_secs: 60,
            min_utterance_ms: 120,
            input_device: None,
            capture_mode: CaptureMode::Resident,
            linger_ms: 2000,
            resume_timeout_ms: 250,
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct CameraConfig {
    /// Whether the webcam/camera is enabled as a live source.
    pub enabled: bool,
    /// Camera device by display name, or `None` for the first/default camera.
    pub device: Option<String>,
    /// Show the live preview thumbnail (depends on no vision model — v1 is a
    /// passive preview only).
    pub preview: bool,
}

impl Default for CameraConfig {
    fn default() -> Self {
        Self {
            enabled: false,
            device: None,
            preview: true,
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct VisionConfig {
    /// Whether local object detection is enabled (opt-in; drives a detector+
    /// tracker loop on the live camera preview).
    pub enabled: bool,
    /// Detector model id (`yolov11n` default, `yolov8n` fallback).
    pub detector: String,
    /// Confidence threshold (0..1).
    pub confidence: f32,
    /// NMS IoU threshold (0..1).
    pub iou_threshold: f32,
    /// Assign stable SORT track ids + enable click-to-select pin.
    pub track_objects: bool,
    /// Hand model id (MediaPipe-hand ONNX), or empty to disable.
    pub hand_model: String,
    /// Vision label polish (Proposal 076): relabel detection boxes with a
    /// local VLM. `polish_enabled` is opt-in and off by default (the always-on
    /// YOLO path is zero-egress).
    pub polish_enabled: bool,
    /// Polish provider: `lm_studio` | `ollama`.
    pub polish_provider: String,
    /// VLM model id (e.g. `qwen2.5-vl-7b-instruct`); blank = serve the server's
    /// single loaded model.
    pub polish_model: String,
    /// Only relabel boxes whose YOLO confidence is below this (0 = relabel all).
    pub polish_min_confidence: f32,
    /// Cap on VLM calls per second (the VLM is far slower than the detect loop).
    pub polish_max_per_second: usize,
}

impl Default for VisionConfig {
    fn default() -> Self {
        Self {
            enabled: false,
            detector: "yolov11n".to_string(),
            confidence: 0.25,
            iou_threshold: 0.45,
            track_objects: true,
            hand_model: String::new(),
            polish_enabled: false,
            polish_provider: "lm_studio".to_string(),
            polish_model: "qwen/qwen2.5-vl-7b".to_string(),
            polish_min_confidence: 0.5,
            polish_max_per_second: 2,
        }
    }
}

/// Hand-gesture input (Proposal 153).
///
/// Everything is opt-in and off by default: the camera must already be
/// running, a landmark model must be supplied, and gestures never start a
/// recording on their own.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct GesturesConfig {
    /// Master switch (default off).
    pub enabled: bool,
    /// Catalogue id for the landmark model (`hand-landmark`).
    pub landmark_model: String,
    /// Explicit local `.onnx` path. When non-empty it wins over the
    /// catalogue, which is how the feature is usable before M0 pins a
    /// verified download.
    pub model_path: String,
    /// Square input size the export expects (192 or 224 are common).
    pub input_size: u32,
    /// Mirror the frame before inference so a selfie preview looks natural;
    /// handedness is flipped to match.
    pub mirror_preview: bool,
    /// How long the arm pose must be held.
    pub arm_hold_ms: u64,
    /// Enter threshold for a pose.
    pub min_confidence: f32,
    /// Exit threshold (hysteresis).
    pub exit_confidence: f32,
    /// Agreeing frames required before a pose is reported.
    pub debounce_agree: usize,
    /// Sliding window for the agreement check.
    pub debounce_window: usize,
    /// Frames a hand must be present before gestures count.
    pub min_track_frames: u32,
    /// Per-action cooldown.
    pub cooldown_ms: u64,
    /// Disarm after this long without a hand.
    pub armed_timeout_ms: u64,
    /// Hold time that counts as the second confirmation for guarded actions.
    pub confirm_hold_ms: u64,
    /// Allowed action ids. Empty means "nothing is allowed".
    pub allowed_actions: Vec<String>,
    /// Deictic grounding ("point at something and ask", M5). Off by default:
    /// it is the only gesture path that sends a crop to a model.
    pub deictic_enabled: bool,
    /// `lm_studio` or `ollama` — the local multimodal endpoint to ask.
    pub deictic_provider: String,
    /// Model identifier; empty lets the server serve its single loaded model.
    pub deictic_model: String,
}

impl Default for GesturesConfig {
    fn default() -> Self {
        Self {
            enabled: false,
            landmark_model: "hand-landmark".to_string(),
            model_path: String::new(),
            input_size: 224,
            mirror_preview: true,
            arm_hold_ms: 600,
            min_confidence: 0.75,
            exit_confidence: 0.55,
            debounce_agree: 3,
            debounce_window: 4,
            min_track_frames: 3,
            cooldown_ms: 500,
            armed_timeout_ms: 10_000,
            confirm_hold_ms: 1_500,
            allowed_actions: crate::gestures::catalogue::default_allowed()
                .into_iter()
                .map(|a| a.as_str().to_string())
                .collect(),
            deictic_enabled: false,
            deictic_provider: "lm_studio".to_string(),
            deictic_model: String::new(),
        }
    }
}

/// Browser-agent configuration (dictated web control, §6).
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct AgentConfig {
    /// Master switch. Off by default — the agent must be explicitly enabled
    /// and a provider picked in Settings before any run (decision #6).
    pub enabled: bool,
    /// Brain provider: `lm_studio` | `ollama` (the agent reuses the Stage-2
    /// local providers via `CleanupProvider::complete`; `nvoos` is a §5a
    /// follow-up).
    pub provider: String,
    /// Model id to ask for (empty = serve the server's single loaded model).
    pub model: String,
    /// Maximum brain turns before the loop halts.
    pub max_steps: usize,
    /// Launch the browser headed (debug) vs headless (default).
    pub headless: bool,
    /// Persistent profile directory, or empty = a throwaway session.
    pub persistent_profile_path: String,
    /// Require human confirmation for destructive actions (§4.2).
    pub confirmation_required: bool,
}

impl Default for AgentConfig {
    fn default() -> Self {
        Self {
            enabled: false,
            provider: "ollama".to_string(),
            model: String::new(),
            max_steps: 10,
            headless: true,
            persistent_profile_path: String::new(),
            confirmation_required: true,
        }
    }
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq, Default)]
#[serde(default)]
pub struct PrivacyConfig {
    /// Retain meeting audio files after transcription (default: off — audio never persists).
    pub retain_meeting_audio: bool,
    /// Telemetry is permanently disabled in this edition; kept as a dead switch.
    pub telemetry: bool,
}

#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct UiConfig {
    /// Overlay widget position, per monitor id: "monitor:x,y" -> "x,y".
    pub overlay_positions: HashMap<String, String>,
    pub overlay_opacity: f64,
}

impl Default for UiConfig {
    fn default() -> Self {
        Self {
            overlay_positions: HashMap::new(),
            overlay_opacity: 0.92,
        }
    }
}

/// The hosted NV oOS Pro SPA (chat surface) embedded in the Assistant tab.
/// Empty `url` = the tab shows a "not configured" hint pointing at Settings.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq, Default)]
#[serde(default)]
pub struct SpaConfig {
    /// Full URL of the NV oOS Complete Velocity console (e.g.
    /// `https://console.nvoos.cloud`). The Assistant tab embeds this single
    /// surface — every NV oOS addon UI lives inside the console.
    pub url: String,
}

/// Screen-to-text snippet OCR (Proposal 100). Platform-native engines are
/// the zero-download default; the RapidOCR ONNX pack is opt-in.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct SnippetConfig {
    /// Master switch.
    pub enabled: bool,
    /// Global chord (e.g. `Win+Shift+T` on Windows, `Command+Shift+T` on
    /// macOS). Empty = disabled. Never the PTT hotkey (validated at
    /// registration).
    pub hotkey: String,
    /// `auto` (platform native with ONNX fallback) | `winrt` | `sidecar` |
    /// `onnx` | `vlm_fallback`.
    pub engine: String,
    /// BCP-47-ish language: Windows OCR language on WinRT/Vision, pack id
    /// (`en`, …) on ONNX. Empty = OS default.
    pub language: String,
    /// Opt-in VLM re-recognition for noisy regions (M5; local providers only).
    pub vlm_fallback: bool,
    /// Paste into the previously focused app after copying (dictation parity).
    pub auto_paste: bool,
    /// `off` | `ocr` (dedicated OCR profile) | `full_stage1` (speech rules).
    pub cleanup_profile: String,
    /// Persist snippet results to the local history table (off by default —
    /// OCR text can contain anything on screen).
    pub retain_history: bool,
}

impl Default for SnippetConfig {
    fn default() -> Self {
        Self {
            enabled: true,
            #[cfg(windows)]
            hotkey: "Win+Shift+T".to_string(),
            #[cfg(target_os = "macos")]
            hotkey: "Command+Shift+T".to_string(),
            #[cfg(all(not(windows), not(target_os = "macos")))]
            hotkey: String::new(),
            engine: "auto".to_string(),
            language: String::new(),
            vlm_fallback: false,
            auto_paste: true,
            cleanup_profile: "ocr".to_string(),
            retain_history: false,
        }
    }
}

/// How often Capture Studio writes a screen frame (Proposal 175).
#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, Deserialize, Default)]
#[serde(rename_all = "snake_case")]
pub enum FrameMode {
    /// Write a frame on every tick.
    Constant,
    /// Write a frame only when the screen changed (default).
    #[default]
    OnChange,
}

impl FrameMode {
    /// The `video.mode` value the assembler understands.
    pub fn manifest_mode(self) -> &'static str {
        match self {
            Self::Constant => "constant",
            Self::OnChange => "timeline",
        }
    }
}

/// Capture Studio settings (Proposal 175): record your own how-to content.
///
/// The types live here rather than in `capture/` so they stay compiled into
/// every build: `Settings` must deserialize even when the `capture` feature is
/// absent, exactly like `vision`/`gestures`/`snippet`.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct CaptureConfig {
    /// Frames per second ceiling.
    pub fps: u32,
    /// Downscale frames to this width before JPEG encoding (never upscales).
    pub max_width: u32,
    /// JPEG quality (1–100).
    pub jpeg_quality: u8,
    /// Constant-rate or on-change frame writing.
    pub frame_mode: FrameMode,
    /// On-change only: mean sampled byte delta that counts as a change.
    pub change_threshold: u32,
    /// Draw a synthetic pointer ring (GDI capture has no OS cursor).
    pub pointer_marker: bool,
    /// Capture device by display name, or `None` for the OS default.
    pub input_device: Option<String>,
    /// Hard stop after this many seconds (0 = no limit).
    pub max_seconds: u64,
}

impl Default for CaptureConfig {
    fn default() -> Self {
        Self {
            fps: 12,
            max_width: 1920,
            jpeg_quality: 82,
            frame_mode: FrameMode::OnChange,
            change_threshold: 12,
            pointer_marker: true,
            input_device: None,
            max_seconds: 0,
        }
    }
}

/// Local document-understanding tier (Proposal 111): an optional
/// DeepSeek-OCR-class model served by LM Studio / Ollama, called for pages
/// the box-level OCR engines recognize poorly. Off by default.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct DocumentModelConfig {
    /// Master switch for the tier.
    pub enabled: bool,
    /// Provider: `ollama` | `lm_studio`.
    pub provider: String,
    /// Model id (`deepseek-ocr` for Ollama; blank = the server's single
    /// loaded model).
    pub model: String,
    /// Escalate pages whose mean engine confidence is below this (0..1).
    /// `None` = never escalate on confidence. Note: WinRT reports a
    /// constant 1.0 and ONNX reports None today, so only `all_scans`
    /// fires until an engine reports real scores.
    pub min_confidence: Option<f32>,
    /// Escalate every OCR page regardless of confidence (budgeted).
    pub all_scans: bool,
    /// Cap on model-tier pages per document (the tier is slow).
    pub max_pages: usize,
    /// Cold-load budget for the local server.
    pub load_timeout_ms: u64,
}

impl Default for DocumentModelConfig {
    fn default() -> Self {
        Self {
            enabled: false,
            provider: "ollama".to_string(),
            model: "deepseek-ocr".to_string(),
            min_confidence: None,
            all_scans: false,
            max_pages: 5,
            load_timeout_ms: 120_000,
        }
    }
}

/// The complete persisted settings blob.
/// Document input pipeline settings (Proposal 109).
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct DocumentConfig {
    /// Rasterization DPI for OCR-bound pages (300 standard; 400–600 helps
    /// small fonts).
    pub dpi: u32,
    /// Pages with fewer extracted chars than this route to OCR.
    pub text_page_min_chars: usize,
    /// Hard page cap per document (memory/patience bound).
    pub max_pages: usize,
    /// Opt-in local VLM correction after deterministic OCR cleanup.
    pub polish_enabled: bool,
    /// VLM model for polish (empty = the local server's default).
    pub polish_model: String,
    /// Local document-understanding tier (Proposal 111).
    pub model: DocumentModelConfig,
}

impl Default for DocumentConfig {
    fn default() -> Self {
        Self {
            dpi: 300,
            text_page_min_chars: 50,
            max_pages: 200,
            polish_enabled: false,
            polish_model: String::new(),
            model: DocumentModelConfig::default(),
        }
    }
}

/// Memory layer settings (Proposal 127): the unified, searchable corpus
/// over transcripts, meetings and snippets.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct MemoryConfig {
    /// Master switch. Off = the worker never embeds and the corpus is not
    /// searchable from the Ask panel (chunks already stored stay on disk).
    pub enabled: bool,
    /// Catalogue id of the embedder (`granite-97m-r2-int8` default).
    pub embedder: String,
    /// Blend weight for the vector leg (0 = keyword-only, 1 = semantic-only).
    /// 0.85 is the measured plateau for granite-97m-r2 (SurfSense eval).
    pub semantic_weight: f32,
    /// Chunks per Ask result.
    pub top_k: usize,
    /// Whether Ask also runs a cited answer through the Stage-2 provider
    /// (`cleanup.provider`). Chunks-only when off or when the provider fails.
    pub ask_provider_enabled: bool,
}

impl Default for MemoryConfig {
    fn default() -> Self {
        Self {
            enabled: false,
            embedder: "granite-97m-r2-int8".to_string(),
            semantic_weight: 0.85,
            top_k: 5,
            ask_provider_enabled: true,
        }
    }
}

/// Builder Profile panel defaults (Proposal 180).
///
/// These are **run defaults, not feature flags**: whether the tab exists is
/// decided by whether the `builder` feature was compiled in. `allow_remote`
/// defaults to false so a remote narrative is always a deliberate act, and an
/// empty `model` means the run cannot start until one is chosen.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct BuilderSettings {
    /// `["zed", "codex", "claude_code"]` — order is display order.
    pub sources: Vec<String>,
    pub include_subagents: bool,
    pub narrative_enabled: bool,
    /// `ollama` | `lmstudio` | `openai` | `anthropic`.
    pub provider: String,
    pub model: String,
    pub allow_remote: bool,
    /// `None` means `builder_artifacts::default_out_dir()`.
    pub out_dir: Option<String>,
    /// Out dir of the most recent successful run, so the panel can reopen it.
    pub last_report: Option<String>,
}

impl Default for BuilderSettings {
    fn default() -> Self {
        Self {
            sources: vec![
                "zed".to_string(),
                "codex".to_string(),
                "claude_code".to_string(),
            ],
            include_subagents: false,
            narrative_enabled: false,
            provider: "ollama".to_string(),
            model: String::new(),
            allow_remote: false,
            out_dir: None,
            last_report: None,
        }
    }
}

/// Clipboard behaviour for the paste path (Proposal 144 §4.2).
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq)]
#[serde(default)]
pub struct PasteConfig {
    /// Put the previous clipboard content back after the paste.
    pub restore_clipboard: bool,
    /// Settle time before restoring. A slow target (RDP, large IDE) needs a
    /// longer window or it pastes the restored content instead of the text.
    pub restore_delay_ms: u64,
}

impl Default for PasteConfig {
    fn default() -> Self {
        Self {
            restore_clipboard: true,
            restore_delay_ms: 250,
        }
    }
}

/// The complete persisted settings blob.
#[derive(Debug, Clone, Serialize, Deserialize, PartialEq, Default)]
#[serde(default)]
pub struct Settings {
    pub hotkey: HotkeyConfig,
    pub engine: EngineConfig,
    pub cleanup: CleanupConfig,
    pub nvoos: NvoosConfig,
    pub openai_compat: OpenAiCompatConfig,
    pub lm_studio: LmStudioConfig,
    pub ollama: OllamaConfig,
    pub unsloth: UnslothConfig,
    pub audio: AudioConfig,
    pub paste: PasteConfig,
    pub camera: CameraConfig,
    pub vision: VisionConfig,
    pub gestures: GesturesConfig,
    pub agent: AgentConfig,
    pub privacy: PrivacyConfig,
    pub ui: UiConfig,
    pub spa: SpaConfig,
    pub snippet: SnippetConfig,
    pub capture: CaptureConfig,
    pub document: DocumentConfig,
    pub memory: MemoryConfig,
    pub builder: BuilderSettings,
}

impl Settings {
    pub fn config_path() -> PathBuf {
        dirs::config_dir()
            .unwrap_or_else(|| PathBuf::from("."))
            .join("nvoos-dictate")
            .join("config.json")
    }

    pub fn load() -> AppResult<Self> {
        let path = Self::config_path();
        if !path.exists() {
            return Ok(Self::default());
        }
        let raw = fs::read_to_string(&path)?;
        let settings: Settings = serde_json::from_str(&raw).unwrap_or_default();
        Ok(settings)
    }

    pub fn save(&self) -> AppResult<()> {
        let path = Self::config_path();
        if let Some(parent) = path.parent() {
            fs::create_dir_all(parent)?;
        }
        let raw = serde_json::to_string_pretty(self)?;
        // Atomic write: temp file + rename (crash-safe config).
        let tmp = path.with_extension("json.tmp");
        fs::write(&tmp, raw)?;
        fs::rename(&tmp, &path)?;
        Ok(())
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn cleanup_defaults_polish_off_with_nonzero_wait() {
        let c = CleanupConfig::default();
        // The master switch is off by default — polish must be explicitly
        // enabled, never implied by a provider choice or a wait value.
        assert!(!c.polish_enabled);
        // `wait_for_llm_ms` is a latency knob with a sane non-zero default so
        // a `0` no longer silently disables an otherwise-enabled feature.
        assert_eq!(c.wait_for_llm_ms, 1500);
        assert_eq!(c.provider, "disabled");
    }

    #[test]
    fn settings_without_capture_block_deserializes_with_defaults() {
        // An existing config.json written before Proposal 175 must still load;
        // the new block fills from CaptureConfig::default().
        let raw = r#"{"hotkey":{"ptt_key":"RAlt"}}"#;
        let settings: Settings = serde_json::from_str(raw).expect("old config must load");
        assert_eq!(settings.capture, CaptureConfig::default());
        assert_eq!(settings.capture.frame_mode, FrameMode::OnChange);
        assert!(settings.capture.pointer_marker);
    }

    #[test]
    fn cleanup_missing_polish_enabled_deserializes_off_and_preserves_provider() {
        // An existing config.json (pre-`polish_enabled`) must not reset the
        // user's provider selection; the new field fills from default (false).
        let raw = r#"{"provider":"lm_studio","wait_for_llm_ms":0,"replace_on_completion":true,"deterministic_cleanup":true}"#;
        let c: CleanupConfig = serde_json::from_str(raw).unwrap();
        assert_eq!(c.provider, "lm_studio");
        assert!(!c.polish_enabled);
        assert_eq!(c.wait_for_llm_ms, 0);
    }
}
