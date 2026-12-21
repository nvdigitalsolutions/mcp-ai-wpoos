// SPDX-License-Identifier: LicenseRef-Proprietary
//! Application state: the shared core graph managed by Tauri.
//!
//! `AppState` is managed via `app.manage()` and handed to every IPC command.
//! Cross-thread state lives here — settings (RwLock), the SQLite handle
//! (Mutex), the secret store (OS keychain), the resident STT engine, the
//! resident microphone, the paste backend, and the meeting recorder.

use std::collections::HashMap;
use std::path::PathBuf;
use std::sync::{Arc, Mutex, RwLock};

#[cfg(feature = "gestures")]
use tauri::Emitter;
use tauri::{AppHandle, Manager};

use crate::audio::capture::MicCapture;
use crate::config::Settings;
use crate::error::{AppError, AppResult};
use crate::meetings::recorder::MeetingRecorder;
use crate::paste::platform_backend;
use crate::paste::PasteBackend;
use crate::storage::Db;
use crate::stt::{create_engine, EngineResources, SttEngine};

/// Keychain service/account names. Values never leave the OS credential store.
pub const KEYRING_SERVICE: &str = "com.nvdigitalsolutions.nvoos-dictate";
pub const KEY_NVOOS_CREDENTIAL: &str = "nvoos/assistant-credential";
pub const KEY_OPENAI_API_KEY: &str = "openai-compat/api-key";
pub const KEY_LM_STUDIO_TOKEN: &str = "lm-studio/bearer-token";
pub const KEY_OLLAMA_TOKEN: &str = "ollama/bearer-token";
pub const KEY_UNSLOTH_TOKEN: &str = "unsloth/api-key";
pub const KEY_WP_USERNAME: &str = "nvoos/wp-username";
pub const KEY_WP_APP_PASSWORD: &str = "nvoos/wp-app-password";

/// Abstraction over the OS credential store. Tests inject an in-memory store.
pub trait SecretStore: Send + Sync {
    fn get(&self, key: &str) -> AppResult<Option<String>>;
    fn set(&self, key: &str, value: &str) -> AppResult<()>;
    fn delete(&self, key: &str) -> AppResult<()>;
}

/// Real implementation backed by the OS keychain
/// (Windows Credential Manager / macOS Keychain / Linux Secret Service).
pub struct OsKeyringStore;

impl SecretStore for OsKeyringStore {
    fn get(&self, key: &str) -> AppResult<Option<String>> {
        let entry = keyring::Entry::new(KEYRING_SERVICE, key)?;
        match entry.get_password() {
            Ok(v) => Ok(Some(v)),
            Err(keyring::Error::NoEntry) => Ok(None),
            Err(e) => Err(AppError::Keyring(e.to_string())),
        }
    }

    fn set(&self, key: &str, value: &str) -> AppResult<()> {
        let entry = keyring::Entry::new(KEYRING_SERVICE, key)?;
        entry.set_password(value)?;
        Ok(())
    }

    fn delete(&self, key: &str) -> AppResult<()> {
        let entry = keyring::Entry::new(KEYRING_SERVICE, key)?;
        match entry.delete_credential() {
            Ok(()) => Ok(()),
            Err(keyring::Error::NoEntry) => Ok(()),
            Err(e) => Err(AppError::Keyring(e.to_string())),
        }
    }
}

/// In-memory store for tests and headless environments.
#[derive(Default)]
pub struct InMemorySecretStore {
    map: Mutex<HashMap<String, String>>,
}

impl SecretStore for InMemorySecretStore {
    fn get(&self, key: &str) -> AppResult<Option<String>> {
        Ok(self.map.lock().unwrap().get(key).cloned())
    }

    fn set(&self, key: &str, value: &str) -> AppResult<()> {
        self.map
            .lock()
            .unwrap()
            .insert(key.to_string(), value.to_string());
        Ok(())
    }

    fn delete(&self, key: &str) -> AppResult<()> {
        self.map.lock().unwrap().remove(key);
        Ok(())
    }
}

/// The shared application state.
/// Most recent paste outcome, shown on the Diagnostics page (Proposal 144 W4).
/// Never carries clipboard contents.
#[derive(Debug, Clone)]
pub struct LastPaste {
    pub outcome: crate::paste::PasteOutcome,
    pub at: String,
}

pub struct AppState {
    pub settings: RwLock<Settings>,
    pub db: std::sync::Arc<Db>,
    pub secrets: Arc<dyn SecretStore>,
    pub app: AppHandle,
    /// Resident microphone (ring buffer). None when no mic exists.
    pub mic: Mutex<Option<Arc<MicCapture>>>,
    /// Resident camera (video preview ring). Feature-gated; `None` without the
    /// `camera` feature or when no camera is running.
    pub camera: Mutex<Option<Arc<crate::camera::CameraCapture>>>,
    /// Resident vision controller (object detection + tracking). `None` when
    /// disabled or not compiled.
    pub vision: Mutex<Option<Arc<crate::vision::controller::VisionController>>>,
    /// Resident hand-gesture controller (Proposal 153). `None` when disabled,
    /// not compiled, or the model is not installed.
    pub gestures: Mutex<Option<Arc<crate::gestures::controller::GestureController>>>,
    /// Resident browser-agent controller. The `AgentController` is always
    /// present (type-stable); its driver only runs behind the `agent` feature.
    pub agent: crate::agent::controller::AgentController,
    /// Resident snippet-OCR controller (Proposal 100). Always present
    /// (type-stable); capture/engines run behind the `snippet` features.
    pub snippet: std::sync::Arc<crate::snippet::controller::SnippetController>,
    /// Capture Studio session (Proposal 175). `None` when not recording.
    /// Type-stable: the stub body reports the feature as not compiled.
    pub capture: Mutex<Option<crate::capture::CaptureSession>>,
    /// Resident document-pipeline state (Proposal 109). Always present
    /// (type-stable); pdfium/tiff/OCR bodies run behind `document`.
    pub document: std::sync::Arc<crate::document::controller::DocumentController>,
    /// Resident memory controller (Proposal 127). Always present
    /// (type-stable); the encoder (ort + tokenizers) runs behind `memory`.
    pub memory: std::sync::Arc<crate::memory::controller::MemoryController>,
    /// Resident STT engine (swapped on settings change).
    pub engine: RwLock<Option<Arc<dyn SttEngine>>>,
    pub paste: RwLock<Arc<dyn PasteBackend>>,
    /// Most recent paste outcome (diagnostics only).
    pub last_paste: Mutex<Option<LastPaste>>,
    pub recorder: Arc<MeetingRecorder>,
    /// Builder-profile panel run state (Proposal 180). Always present; the
    /// engine behind it runs only when the `builder` feature is compiled in.
    pub builder: crate::builder_ipc::BuilderRuntime,
}

impl AppState {
    pub fn new(app: AppHandle, db: Db, secrets: Arc<dyn SecretStore>) -> Self {
        let db = std::sync::Arc::new(db);
        Self {
            settings: RwLock::new(Settings::default()),
            memory: std::sync::Arc::new(crate::memory::controller::MemoryController::new(
                db.clone(),
            )),
            db,
            secrets,
            app,
            mic: Mutex::new(None),
            camera: Mutex::new(None),
            vision: Mutex::new(None),
            gestures: Mutex::new(None),
            agent: crate::agent::controller::AgentController::new(),
            snippet: std::sync::Arc::new(crate::snippet::controller::SnippetController::new()),
            capture: Mutex::new(None),
            document: std::sync::Arc::new(crate::document::controller::DocumentController::new()),
            engine: RwLock::new(None),
            paste: RwLock::new(platform_backend(
                &Settings::load().unwrap_or_default().paste,
            )),
            last_paste: Mutex::new(None),
            recorder: Arc::new(MeetingRecorder::new(16000)),
            builder: crate::builder_ipc::BuilderRuntime::default(),
        }
    }

    /// Clone the active paste backend (cheap: `Arc`).
    pub fn paste_backend(&self) -> Arc<dyn PasteBackend> {
        self.paste.read().unwrap().clone()
    }

    /// Rebuild the paste backend from the clipboard settings.
    fn rebuild_paste_backend(&self, settings: &Settings) {
        *self.paste.write().unwrap() = platform_backend(&settings.paste);
    }

    /// Record the outcome of a paste attempt for Diagnostics.
    pub fn record_paste(&self, outcome: crate::paste::PasteOutcome) {
        *self.last_paste.lock().unwrap() = Some(LastPaste {
            outcome,
            at: chrono::Utc::now().format("%Y-%m-%d %H:%M:%S").to_string(),
        });
    }

    /// Most recent paste outcome, if any.
    pub fn last_paste(&self) -> Option<LastPaste> {
        self.last_paste.lock().unwrap().clone()
    }

    /// Reload the persisted settings file.
    pub fn reload_settings(&self) -> AppResult<Settings> {
        let settings = Settings::load()?;
        *self.settings.write().unwrap() = settings.clone();
        self.rebuild_paste_backend(&settings);
        Ok(settings)
    }

    /// Persist and swap the active settings.
    pub fn update_settings(&self, settings: Settings) -> AppResult<Settings> {
        // Reject catalogue-known engine/model mismatches BEFORE persisting:
        // a broken combo on disk re-fails every boot ("parakeet model
        // 'base.en' not found") and is hard to recover from the UI.
        crate::stt::model_registry::validate_pairing(
            &settings.engine.engine,
            &settings.engine.model,
        )?;
        settings.save()?;
        *self.settings.write().unwrap() = settings.clone();
        self.rebuild_paste_backend(&settings);
        // Re-apply the memory encoder + poll gate. Failure-soft by
        // contract: a missing model leaves keyword-only retrieval.
        self.memory.apply_settings(&settings, &self.models_dir());
        Ok(settings)
    }

    pub fn settings_snapshot(&self) -> Settings {
        self.settings.read().unwrap().clone()
    }

    /// Whether an NV oOS credential is stored in the keychain.
    pub fn has_nvoos_credential(&self) -> bool {
        self.secrets
            .get(KEY_NVOOS_CREDENTIAL)
            .ok()
            .flatten()
            .is_some()
    }

    pub fn has_openai_key(&self) -> bool {
        self.secrets
            .get(KEY_OPENAI_API_KEY)
            .ok()
            .flatten()
            .is_some()
    }

    pub fn has_lm_studio_token(&self) -> bool {
        self.secrets
            .get(KEY_LM_STUDIO_TOKEN)
            .ok()
            .flatten()
            .is_some()
    }

    pub fn has_ollama_token(&self) -> bool {
        self.secrets.get(KEY_OLLAMA_TOKEN).ok().flatten().is_some()
    }

    pub fn has_unsloth_token(&self) -> bool {
        self.secrets.get(KEY_UNSLOTH_TOKEN).ok().flatten().is_some()
    }

    /// Whether a WP application password (for embedded STT) is stored.
    pub fn has_wp_app_password(&self) -> bool {
        self.secrets
            .get(KEY_WP_APP_PASSWORD)
            .ok()
            .flatten()
            .is_some()
    }

    /// Directory for model downloads.
    pub fn models_dir(&self) -> PathBuf {
        dirs::data_dir()
            .unwrap_or_else(|| PathBuf::from("."))
            .join("nvoos-dictate")
            .join("models")
    }

    /// Load the currently configured engine (creating it if needed).
    pub fn ensure_engine(&self) -> AppResult<Arc<dyn SttEngine>> {
        {
            let guard = self.engine.read().unwrap();
            if let Some(engine) = guard.clone() {
                return Ok(engine);
            }
        }
        let settings = self.settings_snapshot();
        let models_dir = self.models_dir();
        // Secrets for the remote `embedded` engine; fetched once so the
        // borrows are stable for the resources struct.
        let credential = self.secrets.get(KEY_NVOOS_CREDENTIAL)?;
        let wp_username = self.secrets.get(KEY_WP_USERNAME)?;
        let wp_app_password = self.secrets.get(KEY_WP_APP_PASSWORD)?;
        let resources = EngineResources {
            models_dir: &models_dir,
            nvoos_site_url: Some(settings.nvoos.site_url.as_str()),
            nvoos_credential: credential.as_deref(),
            wp_username: wp_username.as_deref(),
            wp_app_password: wp_app_password.as_deref(),
        };
        let engine = create_engine(&settings.engine, &resources)?;
        let engine: Arc<dyn SttEngine> = Arc::from(engine);
        engine.warm()?;
        *self.engine.write().unwrap() = Some(engine.clone());
        Ok(engine)
    }

    /// Swap the engine when settings change engine/model.
    pub fn reapply_engine(&self, previous: &Settings) -> AppResult<()> {
        let current = self.settings_snapshot();
        let changed = previous.engine.engine != current.engine.engine
            || previous.engine.model != current.engine.model;
        if !changed {
            return Ok(());
        }
        *self.engine.write().unwrap() = None;
        self.ensure_engine()?;
        Ok(())
    }

    /// Swap the resident microphone when the capture device or ring capacity
    /// changes. Mirrors [`Self::reapply_engine`]: the new capture is built
    /// before the old one is dropped (its Drop stops the worker thread and
    /// releases the cpal stream), and a failure keeps the previous device
    /// active — settings are already persisted, so the swap must not wedge
    /// the next boot.
    pub fn reapply_audio(&self, previous: &Settings) -> AppResult<()> {
        let current = self.settings_snapshot();
        let changed = previous.audio.input_device != current.audio.input_device
            || previous.audio.ring_capacity_secs != current.audio.ring_capacity_secs;
        if !changed {
            return Ok(());
        }
        self.restart_mic()
    }

    /// Rebuild the resident microphone capture on the configured device
    /// (diagnostics recovery: dead/unplugged device, changed OS default).
    /// The previous capture keeps running if the rebuild fails.
    pub fn restart_mic(&self) -> AppResult<()> {
        let settings = self.settings_snapshot();
        match MicCapture::start(
            settings.audio.ring_capacity_secs,
            settings.audio.input_device.as_deref(),
            settings.audio.resume_timeout_ms,
        ) {
            Ok(mic) => {
                if settings.audio.capture_mode == crate::config::CaptureMode::OnDemand {
                    let _ = mic.pause();
                }
                tracing::info!(
                    device = mic.device_name(),
                    rate = mic.sample_rate(),
                    "restarted microphone capture"
                );
                *self.mic.lock().unwrap() = Some(Arc::new(mic));
                Ok(())
            }
            Err(e) => Err(AppError::Audio(format!(
                "microphone restart failed; the previous device is still active: {e}"
            ))),
        }
    }

    /// Start (or restart) the resident camera on the configured device. The
    /// previous camera keeps running if the rebuild fails. A no-op error when
    /// the `camera` feature is not compiled in.
    pub fn restart_camera(&self) -> AppResult<()> {
        let settings = self.settings_snapshot();
        match crate::camera::CameraCapture::start(settings.camera.device.as_deref()) {
            Ok(cam) => {
                tracing::info!(device = cam.device_name(), "started camera capture");
                *self.camera.lock().unwrap() = Some(Arc::new(cam));
                Ok(())
            }
            Err(e) => {
                if !crate::camera::available() {
                    *self.camera.lock().unwrap() = None;
                }
                Err(e)
            }
        }
    }

    /// Stop the resident camera and release the device.
    pub fn stop_camera(&self) {
        // Camera off means gestures off: the worker would otherwise keep
        // reading a stale ring.
        self.stop_gestures();
        *self.camera.lock().unwrap() = None;
    }

    /// Directory where Capture Studio sessions are written.
    pub fn captures_dir(&self) -> PathBuf {
        dirs::data_dir()
            .unwrap_or_else(|| PathBuf::from("."))
            .join("nvoos-dictate")
            .join("captures")
    }

    /// Start a Capture Studio session in `captures/<name>` (Proposal 175).
    ///
    /// `name` is sanitised to a folder-safe slug; an empty name gets a
    /// timestamp. Only one session runs at a time.
    pub fn start_capture(&self, name: &str) -> AppResult<()> {
        let mut guard = self.capture.lock().unwrap();
        if guard.is_some() {
            return Err(AppError::Other(
                "a capture session is already running".into(),
            ));
        }
        let settings = self.settings_snapshot();
        let dir = self.captures_dir().join(capture_slug(name));
        let session = crate::capture::CaptureSession::start(settings.capture.clone(), dir)?;
        *guard = Some(session);
        Ok(())
    }

    /// Stop the running session and return its finished folder.
    pub fn stop_capture(&self) -> AppResult<crate::capture::SessionSummary> {
        // Take the session out before joining: `stop()` waits for the capture
        // worker, and no other caller should observe a half-stopped session.
        let session = self
            .capture
            .lock()
            .unwrap()
            .take()
            .ok_or_else(|| AppError::NotConfigured("no capture session is running".into()))?;
        session.stop()
    }

    /// Live capture state for the Home panel.
    pub fn capture_status(&self) -> crate::capture::CaptureStatus {
        let guard = self.capture.lock().unwrap();
        match guard.as_ref() {
            Some(session) => crate::capture::CaptureStatus {
                available: crate::capture::available(),
                running: session.is_recording(),
                elapsed_ms: session.elapsed_ms(),
                dir: session.dir().display().to_string(),
            },
            None => crate::capture::CaptureStatus::idle(),
        }
    }

    /// Resolve the on-disk path of the configured vision detector model.
    pub fn vision_model_path(&self) -> AppResult<std::path::PathBuf> {
        let settings = self.settings_snapshot();
        let spec = crate::vision::models::find(&settings.vision.detector).ok_or_else(|| {
            AppError::Model(format!(
                "unknown vision model '{}'",
                settings.vision.detector
            ))
        })?;
        Ok(crate::vision::models::model_path(spec, &self.models_dir()))
    }

    /// Start (or restart) the resident vision controller on the configured
    /// detector model, pulling frames from the resident camera ring. Requires
    /// a running camera; errors when the `vision` feature is absent, the model
    /// is not downloaded, or no camera is running.
    pub fn restart_vision(&self) -> AppResult<()> {
        let settings = self.settings_snapshot();
        let model_path = self.vision_model_path()?;
        if !model_path.is_file() {
            return Err(AppError::Model(format!(
                "vision model '{}' is not downloaded — get it from Settings",
                settings.vision.detector
            )));
        }
        // The frame ring must exist (camera running) before the loop can pull.
        let camera = self
            .camera
            .lock()
            .unwrap()
            .clone()
            .ok_or_else(|| AppError::NotConfigured("start the camera preview first".into()))?;
        let frame = camera.frame.clone();
        let detector_cfg = crate::vision::detect::DetectorConfig {
            confidence: settings.vision.confidence,
            iou: settings.vision.iou_threshold,
        };
        let tracker_cfg = crate::vision::tracker::TrackerConfig::default();
        // VLM label-polish (Proposal 076): opt-in, built from the polish
        // settings; an unconfigured/disabled provider yields `None`.
        #[cfg(feature = "vision")]
        let polish = self.vision_polisher(&settings)?;
        #[cfg(not(feature = "vision"))]
        let polish: Option<crate::vision::controller::PolishConfig> = None;
        let controller = crate::vision::controller::VisionController::start(
            model_path,
            detector_cfg,
            tracker_cfg,
            frame,
            polish,
        )?;
        tracing::info!("started vision detection loop");
        *self.vision.lock().unwrap() = Some(Arc::new(controller));
        Ok(())
    }

    /// Build the VLM label-polish config (Proposal 076) from `Settings.vision`,
    /// or `None` when polish is disabled. The local provider is built with the
    /// same secret discipline as the Stage-2 text polish providers.
    #[cfg(feature = "vision")]
    fn vision_polisher(
        &self,
        settings: &Settings,
    ) -> AppResult<Option<crate::vision::controller::PolishConfig>> {
        if !settings.vision.polish_enabled {
            return Ok(None);
        }
        let provider = match settings.vision.polish_provider.as_str() {
            "ollama" => crate::cleanup::providers::local_openai::LocalOpenAiProvider::new(
                crate::cleanup::providers::local_openai::LocalKind {
                    name: "Ollama",
                    id: "ollama",
                    requires_auth: false,
                    unsloth_safety: false,
                },
                &settings.ollama.base_url,
                &settings.vision.polish_model,
                settings.ollama.load_timeout_ms,
                self.secrets.get(KEY_OLLAMA_TOKEN)?,
            )?,
            // `lm_studio` and anything else defaults to LM Studio.
            _ => crate::cleanup::providers::local_openai::LocalOpenAiProvider::new(
                crate::cleanup::providers::local_openai::LocalKind {
                    name: "LM Studio",
                    id: "lm_studio",
                    requires_auth: false,
                    unsloth_safety: false,
                },
                &settings.lm_studio.base_url,
                &settings.vision.polish_model,
                settings.lm_studio.load_timeout_ms,
                self.secrets.get(KEY_LM_STUDIO_TOKEN)?,
            )?,
        };
        let polisher = crate::vision::polish::VisionPolisher::new(provider)?;
        Ok(Some(crate::vision::controller::PolishConfig {
            polisher: std::sync::Arc::new(polisher),
            min_confidence: settings.vision.polish_min_confidence,
            max_per_second: settings.vision.polish_max_per_second,
        }))
    }

    /// Stop the resident vision controller and release the detector.
    pub fn stop_vision(&self) {
        *self.vision.lock().unwrap() = None;
    }

    /// Re-apply vision settings (enable/disable, model/threshold swap).
    pub fn reapply_vision(&self, previous: &Settings) -> AppResult<()> {
        let current = self.settings_snapshot();
        let changed = previous.vision != current.vision;
        if !changed {
            return Ok(());
        }
        self.stop_vision();
        if current.vision.enabled {
            self.restart_vision()?;
        }
        Ok(())
    }

    /// Start (or restart) the resident gesture loop.
    ///
    /// Requires a running camera and a local landmark model. Model resolution
    /// is fail-closed: no verified download exists yet, so the user must point
    /// Settings at an ONNX file (see `gestures/models.rs`).
    pub fn restart_gestures(&self) -> AppResult<()> {
        #[cfg(not(feature = "gestures"))]
        {
            Err(AppError::Unsupported(
                "hand gestures are not compiled into this build".into(),
            ))
        }

        #[cfg(feature = "gestures")]
        {
            let settings = self.settings_snapshot();
            let model_path = crate::gestures::models::resolve_path(
                &settings.gestures.landmark_model,
                Some(&settings.gestures.model_path),
                &self.models_dir(),
            )?;

            let camera =
                self.camera.lock().unwrap().clone().ok_or_else(|| {
                    AppError::NotConfigured("start the camera preview first".into())
                })?;
            let frame = camera.frame_vision.clone();

            let mut allowed = Vec::new();
            for raw in &settings.gestures.allowed_actions {
                match crate::gestures::ActionId::parse(raw) {
                    Some(action) => allowed.push(action),
                    None => tracing::warn!(action = %raw, "ignoring unknown gesture action"),
                }
            }

            let cfg = crate::gestures::controller::GestureRunConfig {
                stabilizer: crate::gestures::stabilize::StabilizerConfig {
                    enter: settings.gestures.min_confidence,
                    exit: settings.gestures.exit_confidence,
                    agree: settings.gestures.debounce_agree,
                    window: settings.gestures.debounce_window,
                    min_track_frames: settings.gestures.min_track_frames,
                },
                motion: crate::gestures::motion::MotionConfig::default(),
                router: crate::gestures::router::RouterConfig {
                    arm_hold_ms: settings.gestures.arm_hold_ms,
                    arm_gesture: crate::gestures::GestureId::OpenPalm,
                    cooldown_ms: settings.gestures.cooldown_ms,
                    armed_timeout_ms: settings.gestures.armed_timeout_ms,
                    confirm_hold_ms: settings.gestures.confirm_hold_ms,
                    allowed,
                },
                disarm_after_ms: settings.gestures.armed_timeout_ms,
            };

            let backend = crate::gestures::landmarks::OrtHandPose::load(
                &model_path,
                settings.gestures.input_size,
                settings.gestures.mirror_preview,
            )?;

            let app = self.app.clone();
            let sink: crate::gestures::controller::IntentSink =
                Arc::new(move |intent: crate::gestures::GestureIntent| {
                    // Guarded actions require the deliberate hold; a quick
                    // flash only announces that confirmation is pending.
                    if intent.requires_confirm && !intent.hold_confirmed {
                        let _ = app.emit("gesture://pending-confirm", &intent);
                        return;
                    }
                    let outcome = match intent.action {
                        crate::gestures::ActionId::StopDictation => {
                            crate::dictation::request_stop()
                        }
                        crate::gestures::ActionId::ToggleDictation => {
                            crate::dictation::request_toggle()
                        }
                        _ => Ok(()),
                    };
                    let _ = app.emit("gesture://action", &intent);
                    if let Err(error) = outcome {
                        let _ = app.emit("gesture://error", error.to_string());
                    }
                });

            let controller = crate::gestures::controller::GestureController::start(
                Box::new(backend),
                cfg,
                frame,
                sink,
            )?;
            tracing::info!(model = %model_path.display(), "started gesture loop");
            *self.gestures.lock().unwrap() = Some(Arc::new(controller));
            Ok(())
        }
    }

    /// Stop the resident gesture loop and release the model.
    pub fn stop_gestures(&self) {
        *self.gestures.lock().unwrap() = None;
    }

    /// Re-apply gesture settings (enable/disable, thresholds, allowlist).
    pub fn reapply_gestures(&self, previous: &Settings) -> AppResult<()> {
        let current = self.settings_snapshot();
        if previous.gestures == current.gestures {
            return Ok(());
        }
        self.stop_gestures();
        if current.gestures.enabled {
            self.restart_gestures()?;
        }
        Ok(())
    }

    /// Deictic grounding ("point at something and ask", Proposal 153 §7.2).
    ///
    /// Reads the live gesture snapshot for the referent, crops that region from
    /// the vision ring, and asks the configured local multimodal model. Returns
    /// text for the Home panel only — nothing is inserted into another app and
    /// no crop is persisted.
    ///
    /// Type-stable across builds: without the `gestures` feature the method
    /// still exists and reports the surface as not compiled, so the IPC
    /// signature never changes.
    pub async fn ask_camera(
        &self,
        question: &str,
    ) -> AppResult<crate::gestures::deictic::DeicticAnswer> {
        #[cfg(not(feature = "gestures"))]
        {
            let _ = question;
            Err(AppError::NotConfigured(
                "hand gestures are not compiled into this build".into(),
            ))
        }

        #[cfg(feature = "gestures")]
        {
            self.ask_camera_impl(question).await
        }
    }

    #[cfg(feature = "gestures")]
    async fn ask_camera_impl(
        &self,
        question: &str,
    ) -> AppResult<crate::gestures::deictic::DeicticAnswer> {
        let question = question.trim();
        if question.is_empty() {
            return Err(AppError::Other("type a question first".into()));
        }
        let settings = self.settings_snapshot();
        if !settings.gestures.deictic_enabled {
            return Err(AppError::NotConfigured(
                "\"ask your camera\" is off — enable it in Settings → Gestures".into(),
            ));
        }

        // Resolve the referent first and drop the locks before any I/O.
        let snapshot = match self.gestures.lock().unwrap().as_ref() {
            Some(controller) => controller.snapshot(),
            None => {
                return Err(AppError::NotConfigured(
                    "start hand gestures on the Camera panel first".into(),
                ))
            }
        };
        let region = {
            let normalised =
                crate::gestures::deictic::normalised_region(&snapshot.landmarks, snapshot.gesture);
            // The snapshot's landmarks are normalised to the vision ring, so
            // the pixel box must be computed in that ring's space.
            let frame_size = self
                .camera
                .lock()
                .unwrap()
                .as_ref()
                .and_then(|camera| camera.frame_vision.lock().unwrap().clone())
                .map(|frame| (frame.width, frame.height));
            match (normalised, frame_size) {
                (Some(norm), Some((width, height))) => {
                    crate::gestures::deictic::pixel_region(norm, width, height)
                }
                _ => None,
            }
        }
        .ok_or_else(|| {
            AppError::Other("no hand in view — show a hand to the camera and ask again".into())
        })?;

        // One frame snapshot for the crop; the guards are released before any I/O.
        let frame = {
            let camera =
                self.camera.lock().unwrap().clone().ok_or_else(|| {
                    AppError::NotConfigured("start the camera preview first".into())
                })?;
            // Bind the clone before the block tail: a `MutexGuard` created in
            // the tail would outlive `camera`.
            let frame = camera.frame_vision.lock().unwrap().clone();
            frame.ok_or_else(|| {
                AppError::Other("no camera frame yet — wait a moment and retry".into())
            })?
        };

        let uri = crate::util::image::crop_to_data_uri(
            &frame.rgb,
            frame.width,
            frame.height,
            region.x,
            region.y,
            region.w,
            region.h,
            Some(crate::gestures::deictic::MAX_EDGE),
        )?;

        let provider = match settings.gestures.deictic_provider.as_str() {
            "ollama" => crate::cleanup::providers::local_openai::LocalOpenAiProvider::new(
                crate::cleanup::providers::local_openai::LocalKind {
                    name: "Ollama",
                    id: "ollama",
                    requires_auth: false,
                    unsloth_safety: false,
                },
                &settings.ollama.base_url,
                &settings.gestures.deictic_model,
                settings.ollama.load_timeout_ms,
                self.secrets.get(KEY_OLLAMA_TOKEN)?,
            )?,
            _ => crate::cleanup::providers::local_openai::LocalOpenAiProvider::new(
                crate::cleanup::providers::local_openai::LocalKind {
                    name: "LM Studio",
                    id: "lm_studio",
                    requires_auth: false,
                    unsloth_safety: false,
                },
                &settings.lm_studio.base_url,
                &settings.gestures.deictic_model,
                settings.lm_studio.load_timeout_ms,
                self.secrets.get(KEY_LM_STUDIO_TOKEN)?,
            )?,
        };

        let started = std::time::Instant::now();
        let answer = provider.ask_crop(&uri, question).await?.trim().to_string();
        if answer.is_empty() {
            return Err(AppError::Other(
                "the local model returned an empty answer".into(),
            ));
        }
        Ok(crate::gestures::deictic::DeicticAnswer {
            answer,
            gesture: snapshot.gesture,
            region,
            elapsed_ms: u64::try_from(started.elapsed().as_millis()).unwrap_or(u64::MAX),
        })
    }

    /// Build an NV oOS client from stored settings + keychain credential.
    pub fn nvoos_client(&self) -> AppResult<crate::nvoos::NvoosClient> {
        let settings = self.settings_snapshot();
        let credential = self
            .secrets
            .get(KEY_NVOOS_CREDENTIAL)?
            .ok_or_else(|| AppError::NotConfigured("NV oOS credential not stored".into()))?;
        crate::nvoos::NvoosClient::new(settings.nvoos.site_url, credential)
    }

    /// Build an NV oOS `CleanupProvider` from stored settings + keychain
    /// credential (the hosted brain for §5a).
    pub fn nvoos_provider(&self) -> AppResult<crate::cleanup::providers::nvoos::NvoosProvider> {
        let settings = self.settings_snapshot();
        crate::cleanup::providers::nvoos::NvoosProvider::new(&settings.nvoos, self.secrets.as_ref())
    }

    /// Build an LM Studio provider from stored settings + keychain token. The
    /// token is optional (local servers need none), so this only errors on an
    /// invalid base URL, not on a missing secret.
    pub fn lm_studio_provider(
        &self,
    ) -> AppResult<crate::cleanup::providers::lm_studio::LmStudioProvider> {
        let settings = self.settings_snapshot();
        crate::cleanup::providers::lm_studio::LmStudioProvider::new(
            &settings.lm_studio,
            self.secrets.as_ref(),
        )
    }

    /// Build an Ollama provider from stored settings + keychain token (token
    /// optional for the local default).
    pub fn ollama_provider(&self) -> AppResult<crate::cleanup::providers::ollama::OllamaProvider> {
        let settings = self.settings_snapshot();
        crate::cleanup::providers::ollama::OllamaProvider::new(
            &settings.ollama,
            self.secrets.as_ref(),
        )
    }

    /// Build an Unsloth provider from stored settings + keychain API key
    /// (required; a missing key is an auth error).
    pub fn unsloth_provider(
        &self,
    ) -> AppResult<crate::cleanup::providers::unsloth::UnslothProvider> {
        let settings = self.settings_snapshot();
        crate::cleanup::providers::unsloth::UnslothProvider::new(
            &settings.unsloth,
            self.secrets.as_ref(),
        )
    }

    /// Build the browser-agent brain from `settings.agent.provider`. Returns a
    /// boxed `CleanupProvider` (its `complete()` seam is what the agent loop
    /// calls). `lm_studio`/`ollama` are the local brains; `nvoos` routes to the
    /// site's hosted model (§5a).
    ///
    /// NOTE: the local providers are built from the shared `lm_studio`/`ollama`
    /// config for base_url + load_timeout, but the **agent's own `agent.model`
    /// overrides the model id** — the shared config's `model` is the Stage-2
    /// cleanup model (e.g. a TTS or VLM model) and must never be silently reused
    /// as the agent brain.
    pub fn agent_brain(&self) -> AppResult<Box<dyn crate::cleanup::providers::CleanupProvider>> {
        let settings = self.settings_snapshot();
        let provider = match settings.agent.provider.as_str() {
            "lm_studio" => {
                let mut cfg = settings.lm_studio.clone();
                cfg.model = settings.agent.model.clone();
                Box::new(crate::cleanup::providers::lm_studio::LmStudioProvider::new(
                    &cfg,
                    self.secrets.as_ref(),
                )?) as Box<dyn crate::cleanup::providers::CleanupProvider>
            }
            "ollama" | "" => {
                let mut cfg = settings.ollama.clone();
                cfg.model = settings.agent.model.clone();
                Box::new(crate::cleanup::providers::ollama::OllamaProvider::new(
                    &cfg,
                    self.secrets.as_ref(),
                )?) as Box<dyn crate::cleanup::providers::CleanupProvider>
            }
            "nvoos" => Box::new(self.nvoos_provider()?)
                as Box<dyn crate::cleanup::providers::CleanupProvider>,
            other => {
                return Err(crate::error::AppError::NotConfigured(format!(
                    "unknown agent provider '{other}'"
                )))
            }
        };
        Ok(provider)
    }

    /// Start a browser-agent run for `instruction`. Builds the brain from
    /// settings and delegates to the resident `AgentController`. The task's
    /// starting origin is derived from the first `navigate` action by the loop
    /// (so it is not needed here — safety gating an unknown start origin lets
    /// the loop's own nav guard govern the first hop).
    pub fn start_agent_run(&self, instruction: String) -> AppResult<()> {
        let settings = self.settings_snapshot();
        if !settings.agent.enabled {
            return Err(crate::error::AppError::NotConfigured(
                "browser agent is disabled — enable it in Settings".into(),
            ));
        }
        let brain: Arc<dyn crate::cleanup::providers::CleanupProvider> =
            Arc::from(self.agent_brain()?);
        let opts = crate::agent::agent_loop::RunOptions {
            task: instruction,
            max_steps: settings.agent.max_steps.max(1),
            confirmation_required: settings.agent.confirmation_required,
            ..crate::agent::agent_loop::RunOptions::default()
        };
        self.agent.start(brain, opts)
    }

    /// Set the browser-agent stop flag. The running loop halts between steps.
    pub fn stop_agent_run(&self) {
        self.agent.stop();
    }
}

/// Folder-safe slug for a capture session name (Proposal 175).
fn capture_slug(raw: &str) -> String {
    let slug: String = raw
        .trim()
        .chars()
        .map(|c| {
            if c.is_ascii_alphanumeric() || c == '-' || c == '_' {
                c
            } else {
                '-'
            }
        })
        .collect();
    let slug = slug.trim_matches('-').to_string();
    if slug.is_empty() {
        format!("capture-{}", chrono::Local::now().format("%Y%m%d-%H%M%S"))
    } else {
        slug
    }
}

/// Build and manage the global AppState in Tauri's setup phase.
pub fn setup(app: &AppHandle) -> AppResult<()> {
    let db = Db::open_default()?;
    // Windows: the native Credential Manager store (keyring 3.6.3 writes
    // CRED_PERSIST_ENTERPRISE, which silently fails to persist from an
    // unelevated app — see storage/win_cred.rs). Other platforms keep the
    // keyring crate (macOS Keychain / Linux Secret Service).
    #[cfg(windows)]
    let secrets: Arc<dyn SecretStore> = Arc::new(crate::storage::win_cred::WindowsCredentialStore);
    #[cfg(not(windows))]
    let secrets: Arc<dyn SecretStore> = Arc::new(OsKeyringStore);
    let state = AppState::new(app.clone(), db, secrets);
    app.manage(state);
    Ok(())
}
