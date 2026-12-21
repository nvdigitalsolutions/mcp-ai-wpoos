// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Typed IPC surface mirroring `src-tauri/src/ipc.rs`.
 *
 * The webview is thin: all state lives in Rust, and these wrappers only marshal
 * calls and events. They never cache, apply business rules, or mutate state on
 * their own.
 */

import { invoke } from '@tauri-apps/api/core';
import { listen, type UnlistenFn } from '@tauri-apps/api/event';
import type {
  BuilderRunRequest,
  BuilderRunSummary,
  BuilderSourceInfo,
} from './builderModel';

export type AppCategory =
  | 'Default'
  | 'Code'
  | 'Terminal'
  | 'Chat'
  | 'Mail'
  | 'Docs'
  | 'Browser';

/** One slot in the Stage-2 failover chain (Proposal 215). */
export interface ProviderChainEntry {
  /** Provider id: disabled | openai_compat | nvoos | lm_studio | ollama | unsloth. */
  id: string;
  /** Per-slot model override; null/blank keeps the provider's configured model. */
  model?: string | null;
}

export interface Settings {
  hotkey: {
    ptt_key: string; // RAlt | RCtrl
    ptt_mode: string; // hold | toggle (macOS PTT delivery mode)
    ptt_combo: string; // global shortcut used in toggle mode
    esc_cancels: boolean;
    double_tap_ms: number;
  };
  engine: {
    engine: string; // parakeet | whisper | moonshine | mock
    model: string;
    language: string | null;
    num_threads: number;
  };
  cleanup: {
    provider: string; // disabled | openai_compat | lm_studio | ollama | unsloth | nvoos
    /**
     * Ordered failover chain (Proposal 215). When non-empty the single
     * `provider` above is ignored and each entry is tried in order within
     * `wait_for_llm_ms`. `model` optionally overrides the provider's model
     * for that slot only (null/blank = the provider's configured model).
     */
    provider_chain?: ProviderChainEntry[];
    polish_enabled: boolean;
    wait_for_llm_ms: number;
    replace_on_completion: boolean;
    deterministic_cleanup: boolean;
  };
  nvoos: {
    site_url: string;
    assistant_id: string | null;
    cleanup_prompt: string;
    polish_provider: string | null;
    polish_model: string | null;
    archive_enabled: boolean;
  };
  openai_compat: {
    base_url: string;
    model: string;
  };
  lm_studio: {
    base_url: string;
    model: string;
    load_timeout_ms: number;
  };
  ollama: {
    base_url: string;
    model: string;
    load_timeout_ms: number;
  };
  unsloth: {
    base_url: string;
    model: string;
    load_timeout_ms: number;
  };
  audio: {
    sample_rate: number;
    pre_roll_ms: number;
    ring_capacity_secs: number;
    min_utterance_ms: number;
    input_device: string | null;
  };
  camera: {
    enabled: boolean;
    device: string | null;
    preview: boolean;
  };
  vision: {
    enabled: boolean;
    detector: string;
    confidence: number;
    iou_threshold: number;
    track_objects: boolean;
    hand_model: string;
    polish_enabled: boolean;
    polish_provider: string; // lm_studio | ollama
    polish_model: string;
    polish_min_confidence: number;
    polish_max_per_second: number;
  };
  gestures: {
    enabled: boolean;
    landmark_model: string;
    model_path: string;
    input_size: number;
    mirror_preview: boolean;
    arm_hold_ms: number;
    min_confidence: number;
    exit_confidence: number;
    debounce_agree: number;
    debounce_window: number;
    min_track_frames: number;
    cooldown_ms: number;
    armed_timeout_ms: number;
    confirm_hold_ms: number;
    allowed_actions: string[];
    /** "Ask your camera" (deictic grounding, Proposal 153 M5). */
    deictic_enabled: boolean;
    deictic_provider: string; // lm_studio | ollama
    deictic_model: string;
  };
  agent: {
    enabled: boolean;
    provider: string; // lm_studio | ollama | nvoos
    model: string;
    max_steps: number;
    headless: boolean;
    persistent_profile_path: string;
    confirmation_required: boolean;
  };
  privacy: {
    retain_meeting_audio: boolean;
    telemetry: boolean;
  };
  ui: {
    overlay_positions: Record<string, string>;
    overlay_opacity: number;
  };
  spa: {
    url: string;
  };
  snippet: {
    enabled: boolean;
    hotkey: string;
    engine: string; // auto | winrt | sidecar | onnx | vlm_fallback
    language: string;
    vlm_fallback: boolean;
    auto_paste: boolean;
    cleanup_profile: string; // off | ocr | full_stage1
    retain_history: boolean;
  };
  capture: {
    fps: number;
    max_width: number;
    jpeg_quality: number;
    frame_mode: 'constant' | 'on_change';
    change_threshold: number;
    pointer_marker: boolean;
    input_device: string | null;
    max_seconds: number;
  };
  document: {
    dpi: number;
    text_page_min_chars: number;
    max_pages: number;
    polish_enabled: boolean;
    polish_model: string;
    model: {
      enabled: boolean;
      provider: string;
      model: string;
      min_confidence: number | null;
      all_scans: boolean;
      max_pages: number;
      load_timeout_ms: number;
    };
  };
  memory: {
    enabled: boolean;
    embedder: string;
    semantic_weight: number;
    top_k: number;
    ask_provider_enabled: boolean;
  };
  builder: {
    sources: string[];
    include_subagents: boolean;
    narrative_enabled: boolean;
    provider: string;
    model: string;
    allow_remote: boolean;
    out_dir: string | null;
    /** Out dir of the most recent successful run, if any. */
    last_report: string | null;
  };
}

export interface StatusInfo {
  ptt_key: string;
  ptt_mode: string;
  ptt_combo: string;
  engine: string | null;
  model: string | null;
  engine_features: string;
  mic_available: boolean;
  nvoos_configured: boolean;
  nvoos_credential_stored: boolean;
  openai_key_stored: boolean;
  lm_studio_token_stored: boolean;
  ollama_token_stored: boolean;
  unsloth_token_stored: boolean;
  wp_app_password_stored: boolean;
  meeting_recording: boolean;
  system_audio_available: boolean;
  vision_available: boolean;
  vision_running: boolean;
  vision_detector: string | null;
  vision_hand_model: string | null;
  gestures_available: boolean;
  gestures_running: boolean;
  gesture_armed: boolean;
  gesture_last: string | null;
  agent_available: boolean;
  agent_running: boolean;
  version: string;
  polish: string;
  spa_configured: boolean;
  spa_url: string;
  snippet_available: boolean;
  snippet_engine: string;
  snippet_hotkey: string;
  document_available: boolean;
  memory_available: boolean;
  memory_enabled: boolean;
  memory_indexed: number;
  memory_chunks: number;
}

export interface SpaCheck {
  ok: boolean;
  status: number | null;
  message: string;
}

/** Live Capture Studio state (Proposal 175). */
export interface CaptureStatus {
  available: boolean;
  running: boolean;
  elapsed_ms: number;
  dir: string;
}

/** A finished capture session, as returned by `stop_capture`.
 *  Mirrors `capture::SessionSummary` in Rust. */
export interface CaptureSessionSummary {
  dir: string;
  duration_ms: number;
  audio_samples: number;
  frames: number;
  manifest: {
    schema: string;
    name: string;
    started_at: string;
    ended_at: string;
    duration_ms: number;
    audio: {
      file: string;
      sample_rate: number;
      channels: number;
      format: string;
    } | null;
    video: {
      mode: string;
      dir: string;
      fps: number;
      width: number;
      height: number;
      pattern: string;
    };
    app_version: string;
    platform: string;
  };
}

export interface TranscriptRow {
  id: number;
  text_raw: string;
  text_clean: string;
  engine: string;
  model: string;
  target_app: string;
  provider: string;
  e2e_ms: number;
  created_at: string;
  media: string;
}

export interface SnippetRow {
  id: number;
  text_raw: string;
  text_clean: string;
  engine: string;
  language: string;
  region_w: number;
  region_h: number;
  ocr_ms: number;
  created_at: string;
}

export interface SnippetModelStatus {
  id: string;
  label: string;
  size_mb: number;
  license: string;
  installed: boolean;
}

export interface MeetingRow {
  id: number;
  title: string;
  text: string;
  duration_ms: number;
  created_at: string;
}

export interface MeetingSummary {
  id: number;
  title: string;
  text: string;
  duration_ms: number;
  system_audio: boolean;
}

export interface ModelSpec {
  engine: string;
  id: string;
  description: string;
  size_mb: number;
  license: string;
  languages: string;
  installed: boolean;
}

export interface ConnectionTest {
  ok: boolean;
  message: string;
  authenticated: boolean;
}

export interface LmStudioConnectionTest {
  ok: boolean;
  message: string;
  models: string[];
  recommended_model: string | null;
}

export interface OllamaConnectionTest {
  ok: boolean;
  message: string;
  models: string[];
  recommended_model: string | null;
}

export interface UnslothConnectionTest {
  ok: boolean;
  message: string;
  models: string[];
  recommended_model: string | null;
}

export interface MediaTranscription {
  text: string;
  duration_ms: number;
  container: string; // 'audio' | 'video'
}

export interface MediaProgress {
  phase: string; // 'decode' | 'transcribe' | 'done'
  fraction: number;
}

export type PageProvenance = 'text' | 'ocr' | 'polished' | 'model';

export interface DocumentWord {
  text: string;
  x: number;
  y: number;
  w: number;
  h: number;
}

export interface DocumentLine {
  text: string;
  words: DocumentWord[];
  x: number;
  y: number;
  w: number;
  h: number;
}

export interface DocumentPage {
  index: number;
  text: string;
  provenance: PageProvenance;
  lines?: DocumentLine[];
}

export interface DocumentResult {
  path: string;
  pages: DocumentPage[];
  page_count: number;
  duration_ms: number;
}

export interface DocumentProgress {
  page: number;
  page_count: number;
  phase: 'extract' | 'ocr' | 'polish' | 'model';
  fraction: number;
}

export interface PreviewFrame {
  width: number;
  height: number;
  rgb: number[]; // width * height * 3 bytes
}

export interface Detection {
  id: number | null;
  label: string;
  confidence: number;
  x: number;
  y: number;
  w: number;
  h: number;
  source: string; // 'coco' | 'vlm'
}

export interface VisionModelStatus {
  id: string;
  description: string;
  size_mb: number;
  license: string;
  installed: boolean;
}

export interface GestureModelStatus {
  id: string;
  description: string;
  license: string;
  installed: boolean;
  downloadable: boolean;
  expected_path: string;
}

export interface GestureInfo {
  id: string;
  label: string;
  description: string;
  action: string | null;
  motion: boolean;
  default_enabled: boolean;
}

export interface GestureActionInfo {
  id: string;
  label: string;
  safety: 'safe' | 'guarded';
  keyboard_equivalent: string;
  default_enabled: boolean;
}

export interface GestureCatalogue {
  gestures: GestureInfo[];
  actions: GestureActionInfo[];
  /** Whether "ask your camera" (deictic grounding) is enabled. */
  deictic_enabled: boolean;
}

/** Result of pointing at something and asking (Proposal 153 M5). */
export interface DeicticAnswer {
  answer: string;
  gesture: string | null;
  /** The crop that was sent, in source-frame pixels. */
  region: { x: number; y: number; w: number; h: number };
  elapsed_ms: number;
}

export interface GestureSnapshot {
  running: boolean;
  armed: boolean;
  gesture: string | null;
  confidence: number;
  held_ms: number;
  handedness: 'left' | 'right' | 'unknown';
  /** 21 normalised landmarks (0..1 of the source frame); empty when no hand. */
  landmarks: { x: number; y: number; z: number }[];
  at_ms: number;
  last_action: string | null;
}

/** A routed gesture action, emitted on `gesture://action`.
 *  `requires_confirm && !hold_confirmed` means the pose flashed but the
 *  deliberate hold never completed, so nothing was executed. */
export interface GestureIntent {
  action: string;
  gesture: string;
  confidence: number;
  source: 'geometry' | 'learned' | 'llm';
  requires_confirm: boolean;
  hold_confirmed: boolean;
  held_ms: number;
  at_ms: number;
}

export interface AgentSnapshot {
  running: boolean;
  last: {
    completed: boolean;
    summary: string;
    steps: {
      turn: number;
      action: unknown;
      verdict: string;
      detail: string;
    }[];
    final_url: string | null;
  } | null;
  last_error: string | null;
}

export interface PendingApproval {
  action: unknown;
  description: string;
}

export interface DiagnosticsInfo {
  version: string;
  os: string;
  config_path: string;
  models_dir: string;
  hotkey: {
    ptt_key: string;
    ptt_mode: string;
    hook_installed: boolean;
    hook_heartbeat_age_ms: number;
    hook_calls: number;
    swallow_pending: boolean;
  };
  mic: {
    available: boolean;
    device_name: string | null;
    sample_rate: number;
    channels: number;
    buffered_samples: number;
    live_rms: number;
    live_peak: number;
    vad_kind: string;
    capture_callbacks: number;
    capture_stall_ms: number;
    capture_errors: number;
    capture_last_error: string | null;
    capture_mode: string;
    paused: boolean;
    last_resume_ms: number;
  };
  paste: {
    backend: string;
    snapshot_kind: string;
    restored: boolean;
    restore_skipped: string | null;
    partial_formats: number;
    elapsed_ms: number;
    at: string;
  } | null;
  engine: {
    configured: string;
    model: string;
    loaded: boolean;
    features: string;
    models: ModelSpec[];
  };
  credentials: {
    nvoos_configured: boolean;
    nvoos_credential_stored: boolean;
    openai_key_stored: boolean;
    lm_studio_token_stored: boolean;
    ollama_token_stored: boolean;
    unsloth_token_stored: boolean;
    wp_credentials_stored: boolean;
  };
  vision: {
    available: boolean;
    enabled: boolean;
    running: boolean;
    detector: string;
    hand_model: string;
    detector_installed: boolean;
    confidence_threshold: number;
    iou_threshold: number;
    frames: number;
    total_detections: number;
    track_events: number;
    active_tracks: number;
    last_infer_ms: number;
    errors: number;
    last_error: string | null;
    models: VisionModelStatus[];
    polish_enabled: boolean;
    polish_provider: string;
    polish_model: string;
    polish_calls: number;
    polish_results: number;
  };
  gestures: {
    available: boolean;
    enabled: boolean;
    running: boolean;
    armed: boolean;
    landmark_model: string;
    model_path: string;
    input_size: number;
    mirror_preview: boolean;
    frames: number;
    detections: number;
    observations: number;
    intents: number;
    last_infer_ms: number;
    errors: number;
    last_error: string | null;
    last_gesture: string | null;
    last_action: string | null;
    confidence: number;
    dictation_phase: string;
    models: GestureModelStatus[];
  };
  agent: {
    available: boolean;
    enabled: boolean;
    running: boolean;
    provider: string;
    model: string;
    max_steps: number;
    confirmation_required: boolean;
    last_error: string | null;
  };
  snippet: {
    available: boolean;
    enabled: boolean;
    hotkey: string;
    engine: string;
    language: string;
    phase: string;
    ocr_languages: string[];
    captures: number;
    recognitions: number;
    last_ocr_ms: number;
    errors: number;
    last_error: string | null;
    last_region: { x: number; y: number; w: number; h: number } | null;
    models: SnippetModelStatus[];
    onnx_available: boolean;
  };
  document: {
    available: boolean;
    pdf_export_available: boolean;
    busy: boolean;
    documents: number;
    pages: number;
    text_pages: number;
    ocr_pages: number;
    model_pages: number;
    last_ms: number;
    errors: number;
    last_error: string | null;
    dpi: number;
    max_pages: number;
    polish_enabled: boolean;
    model_enabled: boolean;
    model_provider: string;
    model_model: string;
  };
  memory: MemoryStatus;
  last_dictation: {
    window_ms: number;
    utterance_ms: number;
    sample_rate: number;
    rms: number;
    peak: number;
    vad_threshold: number;
    engine: string;
    model: string;
    ok: boolean;
    error: string | null;
    e2e_ms: number | null;
    polish_ttft_ms: number | null;
    polish_total_ms: number | null;
  } | null;
}

export type DictateEvent =
  | { state: 'idle' }
  | { state: 'recording'; hint: string | null }
  | { state: 'processing' }
  | { state: 'done'; text: string; raw: string; provider: string; e2e_ms: number }
  | { state: 'error'; message: string }
  | { state: 'cancelled' };

export type SnippetEvent =
  | {
      state: 'frame';
      image: string;
      frame_w: number;
      frame_h: number;
      origin_x: number;
      origin_y: number;
      preview_w: number;
      preview_h: number;
    }
  | { state: 'done'; text: string; engine: string; ocr_ms: number; pasted: boolean }
  | { state: 'error'; message: string }
  | { state: 'cancelled' }
  | { state: 'idle' };

export interface PermissionInfo {
  kind: 'microphone' | 'accessibility' | 'input_monitoring' | 'screen_recording';
  label: string;
  explanation: string;
  granted: boolean;
  promptable: boolean;
}

// ---- memory (Proposal 127) -----------------------------------------------

export interface MemoryHit {
  chunk_id: number;
  surface: string; // 'transcript' | 'meeting' | 'snippet'
  surface_id: number;
  seq: number;
  text: string;
  score: number;
  matched_terms: number;
}

export interface MemoryStatus {
  available: boolean;
  enabled: boolean;
  embedder: string;
  model_installed: boolean;
  dim: number;
  semantic_weight: number;
  chunks_total: number;
  chunks_indexed: number;
  chunks_pending: number;
  last_batch_ms: number;
  errors: number;
  recent_ops: {
    action: string; // 'purge' | 'reindex'
    detail: string;
    created_at: string;
  }[];
}

export interface AskResult {
  hits: MemoryHit[];
  answer: string | null;
}

/** Whether the webview runs inside the macOS app (permission rows are mac-only). */
export function isMac(): boolean {
  return /Mac/i.test(navigator.platform) || /Macintosh/i.test(navigator.userAgent);
}

// ---- commands ------------------------------------------------------------

export const api = {
  getSettings: () => invoke<Settings>('get_settings'),
  updateSettings: (settings: Settings) => invoke<Settings>('update_settings', { settings }),
  getStatus: () => invoke<StatusInfo>('get_status'),
  	checkSpa: (url: string) => invoke<SpaCheck>('check_spa', { url }),
  	openNvoosConsole: () => invoke<void>('open_nvoos_console'),
  getDiagnostics: () => invoke<DiagnosticsInfo>('get_diagnostics'),
  listInputDevices: () => invoke<string[]>('list_input_devices'),
  restartMicrophone: () => invoke<DiagnosticsInfo['mic']>('restart_microphone'),
  listCameraDevices: () => invoke<string[]>('list_camera_devices'),
  cameraAvailable: () => invoke<boolean>('camera_available'),
  startCamera: () => invoke<void>('start_camera'),
  stopCamera: () => invoke<void>('stop_camera'),
  getPreviewFrame: () => invoke<PreviewFrame | null>('get_preview_frame'),

  visionAvailable: () => invoke<boolean>('vision_available'),
  startVision: () => invoke<void>('start_vision'),
  stopVision: () => invoke<void>('stop_vision'),
  getDetections: () => invoke<Detection[]>('get_detections'),
  visionSelectTrack: (id: number) => invoke<boolean>('vision_select_track', { id }),
  getVisionModels: () => invoke<VisionModelStatus[]>('get_vision_models'),
  downloadVisionModel: (model: string, force = false) =>
    invoke<string>('download_vision_model', { model, force }),
  testVisionPolish: () => invoke<LmStudioConnectionTest>('test_vision_polish'),

  gesturesAvailable: () => invoke<boolean>('gestures_available'),
  startGestures: () => invoke<void>('start_gestures'),
  stopGestures: () => invoke<void>('stop_gestures'),
  getGestureState: () => invoke<GestureSnapshot>('get_gesture_state'),
  setGestureArming: (armed: boolean) =>
    invoke<boolean>('set_gesture_arming', { armed }),
  getGestureCatalogue: () => invoke<GestureCatalogue>('get_gesture_catalogue'),
  getGestureModels: () => invoke<GestureModelStatus[]>('get_gesture_models'),
  downloadGestureModel: (model: string) =>
    invoke<string>('download_gesture_model', { model }),
  askCamera: (question: string) => invoke<DeicticAnswer>('ask_camera', { question }),

  agentAvailable: () => invoke<boolean>('agent_available'),
  agentRun: (instruction: string) => invoke<void>('agent_run', { instruction }),
  agentStatus: () => invoke<AgentSnapshot>('agent_status'),
  agentPending: () => invoke<PendingApproval | null>('agent_pending'),
  agentRespond: (approve: boolean) => invoke<boolean>('agent_respond', { approve }),
  agentStop: () => invoke<void>('agent_stop'),

  setNvoosCredential: (siteUrl: string, credential: string) =>
    invoke<void>('set_nvoos_credential', { siteUrl, credential }),
  clearNvoosCredential: () => invoke<void>('clear_nvoos_credential'),
  testNvoosConnection: () => invoke<ConnectionTest>('test_nvoos_connection'),
  setOpenaiApiKey: (apiKey: string) => invoke<void>('set_openai_api_key', { apiKey }),
  clearOpenaiApiKey: () => invoke<void>('clear_openai_api_key'),
  setLmStudioToken: (token: string) => invoke<void>('set_lm_studio_token', { token }),
  clearLmStudioToken: () => invoke<void>('clear_lm_studio_token'),
  testLmStudioConnection: () => invoke<LmStudioConnectionTest>('test_lm_studio_connection'),
  setOllamaToken: (token: string) => invoke<void>('set_ollama_token', { token }),
  clearOllamaToken: () => invoke<void>('clear_ollama_token'),
  testOllamaConnection: () => invoke<OllamaConnectionTest>('test_ollama_connection'),
  setUnslothToken: (token: string) => invoke<void>('set_unsloth_token', { token }),
  clearUnslothToken: () => invoke<void>('clear_unsloth_token'),
  testUnslothConnection: () => invoke<UnslothConnectionTest>('test_unsloth_connection'),
  setWpAppPassword: (username: string, appPassword: string) =>
    invoke<void>('set_wp_app_password', { username, appPassword }),
  clearWpAppPassword: () => invoke<void>('clear_wp_app_password'),

  listHistory: (query = '', limit = 100, offset = 0) =>
    invoke<TranscriptRow[]>('list_history', { query, limit, offset }),
  deleteHistory: (id: number) => invoke<void>('delete_history', { id }),
  clearHistory: () => invoke<void>('clear_history'),
  exportHistory: () => invoke<string>('export_history'),

  getDictionary: () => invoke<[string, string][]>('get_dictionary'),
  setDictionary: (entries: [string, string][]) => invoke<void>('set_dictionary', { entries }),

  builderAvailable: () => invoke<boolean>('builder_available'),
  builderSources: () => invoke<BuilderSourceInfo[]>('builder_sources'),
  builderRun: (request: BuilderRunRequest) =>
    invoke<BuilderRunSummary>('builder_run', { req: request }),
  builderCancel: () => invoke<boolean>('builder_cancel'),
  builderLoad: (outDir: string) => invoke<BuilderRunSummary>('builder_load', { outDir }),
  builderOpen: (outDir: string, kind: 'html' | 'folder' | 'stats') =>
    invoke<void>('builder_open', { outDir, kind }),
  builderPurge: (outDir: string) => invoke<number>('builder_purge', { outDir }),

  startMeeting: () => invoke<void>('start_meeting'),
  stopMeeting: (title: string) => invoke<MeetingSummary>('stop_meeting', { title }),
  listMeetings: () => invoke<MeetingRow[]>('list_meetings'),
  deleteMeeting: (id: number) => invoke<void>('delete_meeting', { id }),

  getModels: () => invoke<ModelSpec[]>('get_models'),
  getCompiledEngines: () => invoke<string[]>('get_compiled_engines'),
  downloadModel: (engine: string, model: string, force = false) =>
    invoke<string>('download_model', { engine, model, force }),
  transcribeFile: (path: string) => invoke<string>('transcribe_file', { path }),
  transcribeMedia: (path: string) => invoke<MediaTranscription>('transcribe_media', { path }),
  summarizeMedia: (text: string) => invoke<string>('summarize_media', { text }),
  pickMediaFile: () => invoke<string | null>('pick_media_file'),

  documentAvailable: () => invoke<boolean>('document_available'),
  documentModelAvailable: () => invoke<boolean>('document_model_available'),
  testDocumentModelConnection: () =>
    invoke<string>('test_document_model_connection'),
  pickDocument: () => invoke<string | null>('pick_document'),
  transcribeDocument: (path: string) =>
    invoke<DocumentResult>('transcribe_document', { path }),
  cancelDocument: () => invoke<void>('cancel_document'),
  exportDocument: (format: string) =>
    invoke<string | null>('export_document', { format }),
  cancelDictation: () => invoke<void>('cancel_dictation'),

  snippetAvailable: () => invoke<boolean>('snippet_available'),
  snippetRegionSelected: (x: number, y: number, w: number, h: number) =>
    invoke<void>('snippet_region_selected', { x, y, w, h }),
  snippetCancel: () => invoke<void>('snippet_cancel'),
  listSnippets: (limit = 100, offset = 0) =>
    invoke<SnippetRow[]>('list_snippets', { limit, offset }),
  deleteSnippet: (id: number) => invoke<void>('delete_snippet', { id }),
  getSnippetModels: () => invoke<SnippetModelStatus[]>('get_snippet_models'),
  downloadSnippetModel: (pack: string, force = false) =>
    invoke<string>('download_snippet_model', { pack, force }),
  listOcrLanguages: () => invoke<string[]>('list_ocr_languages'),

  captureAvailable: () => invoke<boolean>('capture_available'),
  captureStatus: () => invoke<CaptureStatus>('capture_status'),
  startCapture: (name: string) => invoke<CaptureStatus>('start_capture', { name }),
  stopCapture: () => invoke<CaptureSessionSummary>('stop_capture'),

  getPermissions: () => invoke<PermissionInfo[]>('get_permissions'),
  requestPermission: (kind: string) =>
    invoke<PermissionInfo>('request_permission', { kind }),
  openSystemSettings: (kind: string) => invoke<void>('open_system_settings', { kind }),

  memoryStatus: () => invoke<MemoryStatus>('memory_status'),
  askMemory: (query: string) => invoke<AskResult>('ask_memory', { query }),
  reindexMemory: (confirmation: string) => invoke<void>('reindex_memory', { confirmation }),
  purgeMemory: (confirmation: string) => invoke<void>('purge_memory', { confirmation }),
  downloadMemoryModel: (force = false) => invoke<void>('download_memory_model', { force }),
};

// ---- events --------------------------------------------------------------

export function onDictateEvent(handler: (event: DictateEvent) => void): Promise<UnlistenFn> {
  return listen<DictateEvent>('dictate://state', (e) => handler(e.payload));
}

export interface BuilderProgress {
  phase: 'discover' | 'probe' | 'read' | 'metrics' | 'narrative' | 'write' | 'done';
  source: string | null;
  done: number;
  total: number | null;
}

export function onBuilderProgress(
  handler: (progress: BuilderProgress) => void,
): Promise<UnlistenFn> {
  return listen<BuilderProgress>('builder://progress', (e) => handler(e.payload));
}

export function onSnippetEvent(handler: (event: SnippetEvent) => void): Promise<UnlistenFn> {
  return listen<SnippetEvent>('snippet://state', (e) => handler(e.payload));
}

export function onModelProgress(
  handler: (progress: { engine: string; model: string; fraction: number }) => void,
): Promise<UnlistenFn> {
  return listen<{ engine: string; model: string; fraction: number }>(
    'model://progress',
    (e) => handler(e.payload),
  );
}

export function onGestureAction(handler: (intent: GestureIntent) => void): Promise<UnlistenFn> {
  return listen<GestureIntent>('gesture://action', (e) => handler(e.payload));
}

/** Fires when a guarded gesture was seen but the confirmation hold has not
 *  completed yet — announce it, do not treat it as executed. */
export function onGesturePendingConfirm(
  handler: (intent: GestureIntent) => void,
): Promise<UnlistenFn> {
  return listen<GestureIntent>('gesture://pending-confirm', (e) => handler(e.payload));
}

export function onGestureError(handler: (message: string) => void): Promise<UnlistenFn> {
  return listen<string>('gesture://error', (e) => handler(e.payload));
}

export function onMediaProgress(handler: (progress: MediaProgress) => void): Promise<UnlistenFn> {
  return listen<MediaProgress>('media://progress', (e) => handler(e.payload));
}

export function onDocumentProgress(
  handler: (progress: DocumentProgress) => void,
): Promise<UnlistenFn> {
  return listen<DocumentProgress>('document://progress', (e) => handler(e.payload));
}

/** Which webview window is this? (overlay = focusless PTT capsule,
 * snippet = full-screen OCR selection overlay) */
export function windowKind(): 'main' | 'overlay' | 'snippet' {
  const q = new URLSearchParams(window.location.search).get('window');
  if (q === 'overlay') return 'overlay';
  if (q === 'snippet') return 'snippet';
  return 'main';
}