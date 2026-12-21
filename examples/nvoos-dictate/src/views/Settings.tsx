// SPDX-License-Identifier: LicenseRef-Proprietary
import { useCallback, useEffect, useRef, useState } from 'react';
import {
  api,
  isMac,
  onModelProgress,
  type ConnectionTest,
  type GestureCatalogue,
  type GestureModelStatus,
  type LmStudioConnectionTest,
  type ModelSpec,
  type OllamaConnectionTest,
  type PermissionInfo,
  type ProviderChainEntry,
  type Settings,
  type StatusInfo,
  type UnslothConnectionTest,
} from '../lib/ipc';

interface Props {
  onChanged: () => void;
  status: StatusInfo | null;
}

type SettingsTab =
  | 'general'
  | 'engine'
  | 'nvoos'
  | 'openai'
  | 'lmstudio'
  | 'ollama'
  | 'unsloth'
  | 'agent'
  | 'snippet'
  | 'documents'
  | 'capture'
  | 'memory'
  | 'privacy'
  | 'permissions';

export default function SettingsView({ onChanged, status }: Props) {
  const [tab, setTab] = useState<SettingsTab>('general');
  const [settings, setSettings] = useState<Settings | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  // Typed-confirmation words for the destructive memory ops (Proposal 128).
  const [reindexConfirm, setReindexConfirm] = useState('');
  const [purgeConfirm, setPurgeConfirm] = useState('');

  const testDocModel = async () => {
    setBusy(true);
    setMessage('');
    try {
      const reply = await api.testDocumentModelConnection();
      setMessage(`Document model connected — reply: ${reply}`);
    } catch (e) {
      setMessage(String(e));
    } finally {
      setBusy(false);
    }
  };
  const [loadFailed, setLoadFailed] = useState(false);
  const [devices, setDevices] = useState<string[]>([]);
  const [cameras, setCameras] = useState<string[]>([]);
  const [visionModels, setVisionModels] = useState<
    { id: string; description: string; size_mb: number; license: string; installed: boolean }[]
  >([]);
  const [modelDownloading, setModelDownloading] = useState<string | null>(null);
  const [polishTesting, setPolishTesting] = useState(false);
  const [visionPolishModels, setVisionPolishModels] = useState<string[]>([]);
  const [gestureModels, setGestureModels] = useState<GestureModelStatus[]>([]);
  const [gestureCatalogue, setGestureCatalogue] = useState<GestureCatalogue | null>(null);
  const [snippetModels, setSnippetModels] = useState<
    { id: string; label: string; size_mb: number; license: string; installed: boolean }[]
  >([]);
  const [snippetDownloading, setSnippetDownloading] = useState<string | null>(null);
  const [ocrLanguages, setOcrLanguages] = useState<string[]>([]);

  // Gesture catalogue + model list (empty without the `gestures` feature).
  useEffect(() => {
    api
      .getGestureCatalogue()
      .then(setGestureCatalogue)
      .catch(() => setGestureCatalogue(null));
    api
      .getGestureModels()
      .then(setGestureModels)
      .catch(() => setGestureModels([]));
  }, []);

  // Latest settings + a debounce timer: typing must not fire an
  // `update_settings` (which swaps the speech engine) on every keystroke.
  const latestRef = useRef<Settings | null>(null);
  const saveTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const load = useCallback(async () => {
    setLoadFailed(false);
    try {
      const loaded = await api.getSettings();
      latestRef.current = loaded;
      setSettings(loaded);
    } catch (e) {
      setLoadFailed(true);
      setMessage(`Failed to load settings: ${e}`);
    }
  }, []);

  useEffect(() => {
    void load();
    // Input devices for the microphone picker; failures leave the dropdown
    // at "System default" only.
    api
      .listInputDevices()
      .then(setDevices)
      .catch(() => setDevices([]));
    // Camera devices for the preview picker (empty without the `camera` feature).
    api
      .listCameraDevices()
      .then(setCameras)
      .catch(() => setCameras([]));
    // Vision detector catalogue (empty without the `vision` feature).
    api
      .getVisionModels()
      .then(setVisionModels)
      .catch(() => setVisionModels([]));
    // Snippet OCR packs + installed Windows OCR languages (Proposal 100).
    api
      .getSnippetModels()
      .then(setSnippetModels)
      .catch(() => setSnippetModels([]));
    api
      .listOcrLanguages()
      .then(setOcrLanguages)
      .catch(() => setOcrLanguages([]));
    return () => {
      if (saveTimer.current) clearTimeout(saveTimer.current);
    };
  }, [load]);

  const flush = useCallback(async () => {
    if (saveTimer.current) {
      clearTimeout(saveTimer.current);
      saveTimer.current = null;
    }
    const next = latestRef.current;
    if (!next || busy) return;
    setBusy(true);
    setMessage('');
    try {
      const saved = await api.updateSettings(next);
      latestRef.current = saved;
      setSettings(saved);
      setMessage('Saved.');
      onChanged();
    } catch (e) {
      setMessage(`Save failed: ${e}`);
    } finally {
      setBusy(false);
    }
  }, [busy, onChanged]);

  if (!settings) {
    if (loadFailed) {
      return (
        <section className="card">
          <p className="muted">Could not load settings from the backend.</p>
          <button className="btn" onClick={() => void load()}>
            Retry
          </button>
        </section>
      );
    }
    return <p className="muted">Loading settings…</p>;
  }

  // Debounced, serialized save: latest settings win, one request at a time.
  // Returns a resolved promise to match the `onPatch` contract of the tabs.
  const patch = (partial: Partial<Settings>): Promise<void> => {
    const current = latestRef.current ?? settings;
    const next = { ...current, ...partial };
    latestRef.current = next;
    setSettings(next);
    if (saveTimer.current) clearTimeout(saveTimer.current);
    saveTimer.current = setTimeout(() => void flush(), 400);
    return Promise.resolve();
  };

  // Failover chain editor (Proposal 215). Writes through the same debounced
  // patch so the chain is saved with the rest of the cleanup config.
  const patchChain = (chain: ProviderChainEntry[]): Promise<void> => {
    const current = latestRef.current ?? settings;
    return patch({ cleanup: { ...current.cleanup, provider_chain: chain } });
  };

  const downloadModel = async (model: string) => {
    setModelDownloading(model);
    setMessage('');
    try {
      await api.downloadVisionModel(model);
      // Refresh the catalogue so the installed flag updates.
      setVisionModels(await api.getVisionModels());
    } catch (e) {
      setMessage(`Download failed: ${e}`);
    } finally {
      setModelDownloading(null);
    }
  };

  const downloadGestureModel = async (model: string) => {
    setModelDownloading(model);
    setMessage('');
    try {
      await api.downloadGestureModel(model);
      // Refresh the catalogue so `installed` flips and the button disappears.
      setGestureModels(await api.getGestureModels());
    } catch (e) {
      setMessage(`Download failed: ${e}`);
    } finally {
      setModelDownloading(null);
    }
  };

  const testVisionPolish = async () => {
    setPolishTesting(true);
    setMessage('');
    try {
      const result = await api.testVisionPolish();
      setVisionPolishModels(result.models);
      setMessage(result.message);
    } catch (e) {
      setMessage(`Vision test failed: ${e}`);
    } finally {
      setPolishTesting(false);
    }
  };

  const downloadSnippetModel = async (pack: string) => {
    setSnippetDownloading(pack);
    setMessage('');
    try {
      await api.downloadSnippetModel(pack);
      setSnippetModels(await api.getSnippetModels());
      setMessage('OCR language pack installed.');
    } catch (e) {
      setMessage(`Download failed: ${e}`);
    } finally {
      setSnippetDownloading(null);
    }
  };

  return (
    <div className="stack">
      <nav className="sub-tabs">
        <button className={tab === 'general' ? 'tab active' : 'tab'} onClick={() => setTab('general')}>
          General
        </button>
        <button className={tab === 'engine' ? 'tab active' : 'tab'} onClick={() => setTab('engine')}>
          Engine & Models
        </button>
        <button className={tab === 'nvoos' ? 'tab active' : 'tab'} onClick={() => setTab('nvoos')}>
          NV oOS
        </button>
        <button className={tab === 'openai' ? 'tab active' : 'tab'} onClick={() => setTab('openai')}>
          OpenAI-compatible
        </button>
        <button className={tab === 'lmstudio' ? 'tab active' : 'tab'} onClick={() => setTab('lmstudio')}>
          LM Studio
        </button>
        <button className={tab === 'ollama' ? 'tab active' : 'tab'} onClick={() => setTab('ollama')}>
          Ollama
        </button>
        <button className={tab === 'unsloth' ? 'tab active' : 'tab'} onClick={() => setTab('unsloth')}>
          Unsloth
        </button>
        <button className={tab === 'agent' ? 'tab active' : 'tab'} onClick={() => setTab('agent')}>
          Browser Agent
        </button>
        <button className={tab === 'snippet' ? 'tab active' : 'tab'} onClick={() => setTab('snippet')}>
          Screen OCR
        </button>
        <button className={tab === 'documents' ? 'tab active' : 'tab'} onClick={() => setTab('documents')}>
          Documents
        </button>
        <button className={tab === 'capture' ? 'tab active' : 'tab'} onClick={() => setTab('capture')}>
          Capture Studio
        </button>
        <button className={tab === 'memory' ? 'tab active' : 'tab'} onClick={() => setTab('memory')}>
          Memory
        </button>
        <button className={tab === 'privacy' ? 'tab active' : 'tab'} onClick={() => setTab('privacy')}>
          Privacy
        </button>
        {isMac() && (
          <button
            className={tab === 'permissions' ? 'tab active' : 'tab'}
            onClick={() => setTab('permissions')}
          >
            Permissions
          </button>
        )}
      </nav>

      {message && <p className="muted">{message}</p>}

      {tab === 'general' && (
        <section className="card">
          <h2>Hotkey</h2>
          <label className="row">
            <span>Push-to-talk key</span>
            <select
              value={settings.hotkey.ptt_key}
              onChange={(e) =>
                patch({ hotkey: { ...settings.hotkey, ptt_key: e.target.value } })
              }
            >
              <option value="RAlt">Right Alt (recommended — AltGr stays usable outside dictation)</option>
              <option value="RCtrl">Right Control</option>
            </select>
          </label>
          {isMac() && (
            <>
              <label className="row">
                <span>PTT mode</span>
                <select
                  value={settings.hotkey.ptt_mode}
                  onChange={(e) =>
                    patch({ hotkey: { ...settings.hotkey, ptt_mode: e.target.value } })
                  }
                >
                  <option value="toggle">
                    Toggle via shortcut (no permissions needed — recommended)
                  </option>
                  <option value="hold">
                    Hold Right Option (needs Accessibility + Input Monitoring)
                  </option>
                </select>
              </label>
              {settings.hotkey.ptt_mode === 'toggle' && (
                <label className="row">
                  <span>Shortcut combo</span>
                  <input
                    type="text"
                    value={settings.hotkey.ptt_combo}
                    onChange={(e) =>
                      patch({ hotkey: { ...settings.hotkey, ptt_combo: e.target.value } })
                    }
                  />
                </label>
              )}
            </>
          )}
          <label className="row">
            <span>Esc cancels</span>
            <input
              type="checkbox"
              checked={settings.hotkey.esc_cancels}
              onChange={(e) =>
                patch({ hotkey: { ...settings.hotkey, esc_cancels: e.target.checked } })
              }
            />
          </label>
          <h2>Microphone</h2>
          <label className="row">
            <span>Input device</span>
            <select
              value={settings.audio.input_device ?? ''}
              onChange={(e) =>
                patch({
                  audio: { ...settings.audio, input_device: e.target.value || null },
                })
              }
            >
              <option value="">System default</option>
              {devices.map((name) => (
                <option key={name} value={name}>
                  {name}
                </option>
              ))}
            </select>
          </label>
          <p className="muted">
            Capture restarts on the selected device when you save. The Diagnostics tab shows
            which device the app is actually hearing, with a live level meter.
          </p>
          {cameras.length > 0 && (
            <>
              <h2>Camera</h2>
              <label className="row">
                <span>Preview device</span>
                <select
                  value={settings.camera.device ?? ''}
                  onChange={(e) =>
                    patch({
                      camera: { ...settings.camera, device: e.target.value || null },
                    })
                  }
                >
                  <option value="">First camera</option>
                  {cameras.map((name) => (
                    <option key={name} value={name}>
                      {name}
                    </option>
                  ))}
                </select>
              </label>
              <p className="muted">
                Live preview only in this version — audio transcription uses your selected
                microphone (a webcam mic appears under Microphone above).
              </p>
            </>
          )}
          {visionModels.length > 0 && (
            <>
              <h2>Vision</h2>
              <label className="row">
                <span>Object detection (auto-start with camera)</span>
                <input
                  type="checkbox"
                  checked={settings.vision.enabled}
                  onChange={(e) =>
                    patch({ vision: { ...settings.vision, enabled: e.target.checked } })
                  }
                />
              </label>
              <label className="row">
                <span>Detector model</span>
                <select
                  value={settings.vision.detector}
                  onChange={(e) =>
                    patch({ vision: { ...settings.vision, detector: e.target.value } })
                  }
                >
                  {visionModels.map((m) => (
                    <option key={m.id} value={m.id}>
                      {m.id}
                      {m.installed ? '' : ' (not downloaded)'}
                    </option>
                  ))}
                </select>
              </label>
              <div className="btn-row">
                {visionModels
                  .filter((m) => !m.installed)
                  .map((m) => (
                    <button
                      key={m.id}
                      className="btn ghost"
                      disabled={modelDownloading !== null}
                      onClick={() => downloadModel(m.id)}
                    >
                      {modelDownloading === m.id ? 'Downloading…' : `Download ${m.id}`}
                    </button>
                  ))}
              </div>
              <label className="row">
                <span>Confidence threshold</span>
                <input
                  type="number"
                  step={0.05}
                  min={0.05}
                  max={0.95}
                  value={settings.vision.confidence}
                  onChange={(e) =>
                    patch({
                      vision: {
                        ...settings.vision,
                        confidence: parseFloat(e.target.value) || 0.25,
                      },
                    })
                  }
                />
              </label>
              <label className="row">
                <span>Stable track ids (click-to-pin)</span>
                <input
                  type="checkbox"
                  checked={settings.vision.track_objects}
                  onChange={(e) =>
                    patch({ vision: { ...settings.vision, track_objects: e.target.checked } })
                  }
                />
              </label>

              <h3>Label polish (local VLM)</h3>
              <label className="row">
                <span>Relabel detections with a vision model</span>
                <input
                  type="checkbox"
                  checked={settings.vision.polish_enabled}
                  onChange={(e) =>
                    patch({ vision: { ...settings.vision, polish_enabled: e.target.checked } })
                  }
                />
              </label>
              {settings.vision.polish_enabled && (
                <>
                  <label className="row">
                    <span>Provider</span>
                    <select
                      value={settings.vision.polish_provider}
                      onChange={(e) =>
                        patch({
                          vision: { ...settings.vision, polish_provider: e.target.value },
                        })
                      }
                    >
                      <option value="lm_studio">LM Studio</option>
                      <option value="ollama">Ollama</option>
                    </select>
                  </label>
                  <label className="row">
                    <span>Vision model</span>
                    <input
                      type="text"
                      value={settings.vision.polish_model}
                      placeholder="qwen/qwen2.5-vl-7b"
                      onChange={(e) =>
                        patch({ vision: { ...settings.vision, polish_model: e.target.value } })
                      }
                    />
                  </label>
                  <div className="btn-row">
                    <button className="btn ghost" onClick={testVisionPolish}>
                      {polishTesting ? 'Testing…' : 'Test / list models'}
                    </button>
                    {visionPolishModels.length > 0 && (
                      <select
                        value=""
                        onChange={(e) => {
                          if (e.target.value) {
                            patch({
                              vision: { ...settings.vision, polish_model: e.target.value },
                            });
                          }
                        }}
                      >
                        <option value="">use a discovered model…</option>
                        {visionPolishModels.map((m) => (
                          <option key={m} value={m}>
                            {m}
                          </option>
                        ))}
                      </select>
                    )}
                  </div>
                  <label className="row">
                    <span>Relabel only below COCO confidence</span>
                    <input
                      type="number"
                      step={0.05}
                      min={0}
                      max={0.95}
                      value={settings.vision.polish_min_confidence}
                      onChange={(e) =>
                        patch({
                          vision: {
                            ...settings.vision,
                            polish_min_confidence: parseFloat(e.target.value) || 0.5,
                          },
                        })
                      }
                    />
                  </label>
                  <label className="row">
                    <span>VLM calls per second</span>
                    <input
                      type="number"
                      step={1}
                      min={1}
                      max={10}
                      value={settings.vision.polish_max_per_second}
                      onChange={(e) =>
                        patch({
                          vision: {
                            ...settings.vision,
                            polish_max_per_second: parseInt(e.target.value, 10) || 2,
                          },
                        })
                      }
                    />
                  </label>
                  <p className="muted">
                    A local vision model (e.g. Qwen2.5-VL) names each detected object accurately,
                    replacing the generic COCO label. Runs entirely on-device via LM Studio/Ollama.
                  </p>
                </>
              )}
              <p className="muted">
                Fully on-device (YOLO via ONNX Runtime + optional local VLM) — pixels never leave
                your computer. Detects objects in the live preview; no facial recognition or person
                identity. Toggle detection on the Home camera preview (or auto-start with the camera).
              </p>
            </>
          )}
          <h2>Gestures</h2>
          <label className="row">
            <span>Hand gestures from the camera (opt-in)</span>
            <input
              type="checkbox"
              checked={settings.gestures.enabled}
              onChange={(e) =>
                patch({ gestures: { ...settings.gestures, enabled: e.target.checked } })
              }
            />
          </label>
          <p className="muted">
            {status?.gestures_available
              ? 'Recognition runs locally. No frames leave the device, there is no facial recognition, and every gesture has a keyboard equivalent below.'
              : 'This build was compiled without the `gestures` feature.'}
          </p>
          {settings.gestures.enabled && (
            <>
              <label className="row">
                <span>Landmark model</span>
                <select
                  value={settings.gestures.landmark_model}
                  onChange={(e) =>
                    patch({
                      gestures: { ...settings.gestures, landmark_model: e.target.value },
                    })
                  }
                >
                  {(gestureModels.length > 0
                    ? gestureModels
                    : [
                        {
                          id: 'hand-landmark',
                          description: '',
                          license: '',
                          installed: false,
                          downloadable: false,
                          expected_path: '',
                        },
                      ]
                  ).map((m) => (
                    <option key={m.id} value={m.id}>
                      {m.id}
                      {m.installed ? '' : ' (file not found)'}
                    </option>
                  ))}
                </select>
              </label>
              <label className="row">
                <span>Model path (optional, wins over the catalogue)</span>
                <input
                  type="text"
                  value={settings.gestures.model_path}
                  placeholder="C:\\models\\hand_landmark.onnx"
                  onChange={(e) =>
                    patch({ gestures: { ...settings.gestures, model_path: e.target.value } })
                  }
                />
              </label>
              {gestureModels
                .filter((m) => !m.installed && m.downloadable)
                .map((m) => (
                  <div key={m.id} className="btn-row">
                    <button
                      className="btn ghost"
                      disabled={modelDownloading !== null}
                      onClick={() => downloadGestureModel(m.id)}
                    >
                      {modelDownloading === m.id ? 'Downloading…' : `Download ${m.id}`}
                    </button>
                  </div>
                ))}
              <p className="muted">
                Downloads are pinned to an exact revision and verified by SHA-256 (Apache-2.0:
                OpenCV Zoo's conversion of Google's MediaPipe Hands). You can also supply any
                MediaPipe-compatible 21-landmark .onnx file — the expected catalogue path is{' '}
                <code>{gestureModels[0]?.expected_path ?? 'models/hand-landmark.onnx'}</code>.
              </p>
              <label className="row">
                <span>Model input size</span>
                <input
                  type="number"
                  min={96}
                  max={640}
                  step={16}
                  value={settings.gestures.input_size}
                  onChange={(e) =>
                    patch({
                      gestures: {
                        ...settings.gestures,
                        input_size: parseInt(e.target.value, 10) || 224,
                      },
                    })
                  }
                />
              </label>
              <label className="row">
                <span>Mirror the preview</span>
                <input
                  type="checkbox"
                  checked={settings.gestures.mirror_preview}
                  onChange={(e) =>
                    patch({
                      gestures: { ...settings.gestures, mirror_preview: e.target.checked },
                    })
                  }
                />
              </label>
              <label className="row">
                <span>Arm hold (ms)</span>
                <input
                  type="number"
                  min={200}
                  max={2000}
                  step={100}
                  value={settings.gestures.arm_hold_ms}
                  onChange={(e) =>
                    patch({
                      gestures: {
                        ...settings.gestures,
                        arm_hold_ms: parseInt(e.target.value, 10) || 600,
                      },
                    })
                  }
                />
              </label>
              <label className="row">
                <span>Confirmation hold (ms)</span>
                <input
                  type="number"
                  min={500}
                  max={3000}
                  step={100}
                  value={settings.gestures.confirm_hold_ms}
                  onChange={(e) =>
                    patch({
                      gestures: {
                        ...settings.gestures,
                        confirm_hold_ms: parseInt(e.target.value, 10) || 1500,
                      },
                    })
                  }
                />
              </label>
              <label className="row">
                <span>Enter confidence</span>
                <input
                  type="number"
                  min={0.5}
                  max={0.95}
                  step={0.05}
                  value={settings.gestures.min_confidence}
                  onChange={(e) =>
                    patch({
                      gestures: {
                        ...settings.gestures,
                        min_confidence: parseFloat(e.target.value) || 0.75,
                      },
                    })
                  }
                />
              </label>
              <label className="row">
                <span>"Ask your camera" (point + ask)</span>
                <input
                  type="checkbox"
                  checked={settings.gestures.deictic_enabled}
                  onChange={(e) =>
                    patch({
                      gestures: { ...settings.gestures, deictic_enabled: e.target.checked },
                    })
                  }
                />
              </label>
              <p className="muted small">
                Sends a crop of what a hand is pointing at to your <em>local</em> multimodal model
                and shows the answer. Off by default; the answer is never pasted into another app
                and no crop is saved.
              </p>
              {settings.gestures.deictic_enabled && (
                <>
                  <label className="row">
                    <span>Ask provider</span>
                    <select
                      value={settings.gestures.deictic_provider}
                      onChange={(e) =>
                        patch({
                          gestures: { ...settings.gestures, deictic_provider: e.target.value },
                        })
                      }
                    >
                      <option value="lm_studio">LM Studio</option>
                      <option value="ollama">Ollama</option>
                    </select>
                  </label>
                  <label className="row">
                    <span>Ask model (vision-capable)</span>
                    <input
                      type="text"
                      value={settings.gestures.deictic_model}
                      placeholder="empty = the server's loaded model"
                      onChange={(e) =>
                        patch({
                          gestures: { ...settings.gestures, deictic_model: e.target.value },
                        })
                      }
                    />
                  </label>
                </>
              )}
              <div className="btn-row">
                <button
                  className="btn ghost"
                  disabled={busy}
                  onClick={async () => {
                    setBusy(true);
                    setMessage('');
                    try {
                      await api.startGestures();
                      setMessage('Gesture loop started');
                      onChanged();
                    } catch (e) {
                      setMessage(String(e));
                    } finally {
                      setBusy(false);
                    }
                  }}
                >
                  Start gestures
                </button>
                <button
                  className="btn ghost"
                  disabled={busy}
                  onClick={async () => {
                    setBusy(true);
                    try {
                      await api.stopGestures();
                      setMessage('Gesture loop stopped');
                      onChanged();
                    } catch (e) {
                      setMessage(String(e));
                    } finally {
                      setBusy(false);
                    }
                  }}
                >
                  Stop gestures
                </button>
              </div>

              <h3>Allowed actions</h3>
              <p className="muted">
                Guarded actions also require holding the pose for the confirmation window.
              </p>
              {gestureCatalogue?.actions.map((action) => (
                <label className="row" key={action.id}>
                  <span>
                    {action.label}
                    {action.safety === 'guarded' ? ' (guarded)' : ''}
                    <br />
                    <span className="muted">keyboard: {action.keyboard_equivalent}</span>
                  </span>
                  <input
                    type="checkbox"
                    checked={settings.gestures.allowed_actions.includes(action.id)}
                    onChange={(e) => {
                      const next = new Set(settings.gestures.allowed_actions);
                      if (e.target.checked) {
                        next.add(action.id);
                      } else {
                        next.delete(action.id);
                      }
                      patch({
                        gestures: { ...settings.gestures, allowed_actions: [...next] },
                      });
                    }}
                  />
                </label>
              ))}

              <h3>Vocabulary</h3>
              {gestureCatalogue?.gestures.map((gesture) => (
                <div key={gesture.id} className="muted">
                  <strong>{gesture.label}</strong> — {gesture.description}
                </div>
              ))}
            </>
          )}

          <h2>Cleanup</h2>
          <label className="row">
            <span>Stage-2 AI polish</span>
            <select
              value={settings.cleanup.provider}
              onChange={(e) => patch({ cleanup: { ...settings.cleanup, provider: e.target.value } })}
            >
              <option value="disabled">Disabled (deterministic only — recommended default)</option>
              <option value="nvoos">NV oOS assistant (your WordPress site)</option>
              <option value="openai_compat">OpenAI-compatible API</option>
              <option value="lm_studio">LM Studio (local model)</option>
              <option value="ollama">Ollama (local model)</option>
              <option value="unsloth">Unsloth (local model)</option>
            </select>
          </label>
          <label className="row">
            <span>Enable Stage-2 polish</span>
            <input
              type="checkbox"
              checked={settings.cleanup.polish_enabled}
              onChange={(e) =>
                patch({ cleanup: { ...settings.cleanup, polish_enabled: e.target.checked } })
              }
            />
          </label>
          <p className="muted">
            Runs after deterministic cleanup. Picking a provider above no longer enables it on its
            own — flip this switch on too, or only the deterministic pass runs.
          </p>
          <label className="row">
            <span>Wait for polish (ms, 0 = paste immediately)</span>
            <input
              type="number"
              min={0}
              max={8000}
              value={settings.cleanup.wait_for_llm_ms}
              onChange={(e) =>
                patch({
                  cleanup: { ...settings.cleanup, wait_for_llm_ms: Number(e.target.value) },
                })
              }
            />
          </label>
          <label className="row">
            <span>Deterministic cleanup</span>
            <input
              type="checkbox"
              checked={settings.cleanup.deterministic_cleanup}
              onChange={(e) =>
                patch({
                  cleanup: { ...settings.cleanup, deterministic_cleanup: e.target.checked },
                })
              }
            />
          </label>
          <ProviderChainEditor
            chain={settings.cleanup.provider_chain ?? []}
            onChange={patchChain}
          />
        </section>
      )}

      {tab === 'engine' && (
        <EngineTab settings={settings} onPatch={patch} />
      )}

      {tab === 'nvoos' && <NvoosTab settings={settings} onPatch={patch} status={status} onChanged={onChanged} />}

      {tab === 'lmstudio' && <LmStudioTab settings={settings} onPatch={patch} status={status} onChanged={onChanged} />}

      {tab === 'ollama' && <OllamaTab settings={settings} onPatch={patch} status={status} onChanged={onChanged} />}

      {tab === 'unsloth' && <UnslothTab settings={settings} onPatch={patch} status={status} onChanged={onChanged} />}

      {tab === 'agent' && (
        <section className="card">
          <h2>Browser agent</h2>
          <p className="muted">
            Dictate an instruction and a local model will drive a real browser to carry it
            out. Destructive actions (clicks, submits, PDFs) pause for confirmation by
            default. Requires the `agent` build feature and a local model server.
          </p>
          <label className="row">
            <span>Enable browser agent</span>
            <input
              type="checkbox"
              checked={settings.agent.enabled}
              onChange={(e) =>
                patch({ agent: { ...settings.agent, enabled: e.target.checked } })
              }
            />
          </label>
          <label className="row">
            <span>Brain provider</span>
            <select
              value={settings.agent.provider}
              onChange={(e) =>
                patch({ agent: { ...settings.agent, provider: e.target.value } })
              }
            >
              <option value="ollama">Ollama (local)</option>
              <option value="lm_studio">LM Studio (local)</option>
              <option value="nvoos">NV oOS (hosted, your site)</option>
            </select>
          </label>
          <label className="row">
            <span>Model (empty = serve the single loaded model)</span>
            <input
              type="text"
              value={settings.agent.model}
              onChange={(e) => patch({ agent: { ...settings.agent, model: e.target.value } })}
            />
          </label>
          <label className="row">
            <span>Max steps per run</span>
            <input
              type="number"
              min={1}
              max={50}
              value={settings.agent.max_steps}
              onChange={(e) =>
                patch({
                  agent: { ...settings.agent, max_steps: Number(e.target.value) || 10 },
                })
              }
            />
          </label>
          <label className="row">
            <span>Require confirmation for destructive actions</span>
            <input
              type="checkbox"
              checked={settings.agent.confirmation_required}
              onChange={(e) =>
                patch({
                  agent: { ...settings.agent, confirmation_required: e.target.checked },
                })
              }
            />
          </label>
        </section>
      )}

      {tab === 'openai' && (
        <section className="card">
          <h2>OpenAI-compatible provider</h2>
          <label className="row">
            <span>Base URL</span>
            <input
              type="text"
              value={settings.openai_compat.base_url}
              onChange={(e) =>
                patch({ openai_compat: { ...settings.openai_compat, base_url: e.target.value } })
              }
            />
          </label>
          <label className="row">
            <span>Model</span>
            <input
              type="text"
              value={settings.openai_compat.model}
              onChange={(e) =>
                patch({ openai_compat: { ...settings.openai_compat, model: e.target.value } })
              }
            />
          </label>
          <ApiKeyPanel
            onSet={(key) => api.setOpenaiApiKey(key).then(() => onChanged())}
            onClear={() => api.clearOpenaiApiKey().then(() => onChanged())}
            stored={!!status?.openai_key_stored}
            label="API key (stored in the OS keychain, never in config files)"
          />
        </section>
      )}

      {tab === 'snippet' && (
        <section className="card">
          <h2>Screen OCR</h2>
          <p className="muted">
            Press the hotkey anywhere, drag a region over the frozen screen, and the text in
            it lands on the clipboard (optionally pasted into the focused app) — entirely
            on-device. The native Windows/macOS engine needs no model download.
          </p>
          <label className="row">
            <span>Enable screen OCR</span>
            <input
              type="checkbox"
              checked={settings.snippet.enabled}
              onChange={(e) =>
                patch({ snippet: { ...settings.snippet, enabled: e.target.checked } })
              }
            />
          </label>
          <label className="row">
            <span>Hotkey</span>
            <input
              type="text"
              value={settings.snippet.hotkey}
              onChange={(e) =>
                patch({ snippet: { ...settings.snippet, hotkey: e.target.value } })
              }
            />
          </label>
          <label className="row">
            <span>Engine</span>
            <select
              value={settings.snippet.engine}
              onChange={(e) =>
                patch({ snippet: { ...settings.snippet, engine: e.target.value } })
              }
            >
              <option value="auto">Auto (native engine first)</option>
              <option value="winrt">Windows OCR (built-in)</option>
              <option value="sidecar">Apple Vision (built-in)</option>
              <option value="onnx">RapidOCR (ONNX, multilingual)</option>
            </select>
          </label>
          <label className="row">
            <span>Language (OCR pack or BCP-47 tag; empty = OS default)</span>
            <input
              type="text"
              value={settings.snippet.language}
              onChange={(e) =>
                patch({ snippet: { ...settings.snippet, language: e.target.value } })
              }
            />
          </label>
          {ocrLanguages.length > 0 && (
            <p className="muted">Installed Windows OCR languages: {ocrLanguages.join(', ')}</p>
          )}
          <label className="row">
            <span>Auto-paste into the focused app</span>
            <input
              type="checkbox"
              checked={settings.snippet.auto_paste}
              onChange={(e) =>
                patch({ snippet: { ...settings.snippet, auto_paste: e.target.checked } })
              }
            />
          </label>
          <label className="row">
            <span>Cleanup profile</span>
            <select
              value={settings.snippet.cleanup_profile}
              onChange={(e) =>
                patch({ snippet: { ...settings.snippet, cleanup_profile: e.target.value } })
              }
            >
              <option value="ocr">OCR (whitespace + artifacts)</option>
              <option value="off">Off (raw)</option>
              <option value="full_stage1">Full speech rules</option>
            </select>
          </label>
          <label className="row">
            <span>Keep snippet history</span>
            <input
              type="checkbox"
              checked={settings.snippet.retain_history}
              onChange={(e) =>
                patch({ snippet: { ...settings.snippet, retain_history: e.target.checked } })
              }
            />
          </label>
          {status?.snippet_available && snippetModels.length > 0 && (
            <>
              <h3>RapidOCR language packs (ONNX)</h3>
              <ul className="model-list">
                {snippetModels.map((m) => (
                  <li key={m.id}>
                    <span>
                      {m.label} · {m.size_mb} MB · {m.license}
                    </span>
                    <button
                      className="btn"
                      disabled={snippetDownloading === m.id}
                      onClick={() => void downloadSnippetModel(m.id)}
                    >
                      {m.installed ? 'Re-download' : 'Download'}
                    </button>
                  </li>
                ))}
              </ul>
            </>
          )}
          {!status?.snippet_available && (
            <p className="muted">
              Screen OCR is not compiled into this build — install a build with the `snippet`
              feature.
            </p>
          )}
        </section>
      )}

      {tab === 'documents' && (
        <section className="card">
          <h2>Documents</h2>
          <p className="muted">PDF / TIFF / image extraction (Proposal 109).</p>
          <label className="row">
            <span>Rasterization DPI</span>
            <input
              type="number"
              value={settings.document.dpi}
              onChange={(e) =>
                patch({ document: { ...settings.document, dpi: Number(e.target.value) || 300 } })
              }
            />
          </label>
          <label className="row">
            <span>Page cap per document</span>
            <input
              type="number"
              value={settings.document.max_pages}
              onChange={(e) =>
                patch({
                  document: { ...settings.document, max_pages: Number(e.target.value) || 200 },
                })
              }
            />
          </label>
          <label className="row">
            <span>Polish OCR with a local VLM</span>
            <input
              type="checkbox"
              checked={settings.document.polish_enabled}
              onChange={(e) =>
                patch({
                  document: { ...settings.document, polish_enabled: e.target.checked },
                })
              }
            />
          </label>
          {settings.document.polish_enabled && (
            <label className="row">
              <span>Polish model</span>
              <input
                type="text"
                value={settings.document.polish_model}
                placeholder="qwen/qwen2.5-vl-7b"
                onChange={(e) =>
                  patch({ document: { ...settings.document, polish_model: e.target.value } })
                }
              />
            </label>
          )}
          <h3>DeepSeek-OCR model tier</h3>
          <p className="muted">
            Optional: pages the box-level OCR handles poorly are sent to a local
            DeepSeek-OCR-class model (Ollama / LM Studio) which returns structured Markdown.
            Slow — budgeted per document. Pull the model first (e.g. ollama pull deepseek-ocr,
            ~6.7 GB).
          </p>
          <label className="row">
            <span>Enable model tier</span>
            <input
              type="checkbox"
              checked={settings.document.model.enabled}
              onChange={(e) =>
                patch({
                  document: {
                    ...settings.document,
                    model: { ...settings.document.model, enabled: e.target.checked },
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>Provider</span>
            <select
              value={settings.document.model.provider}
              onChange={(e) =>
                patch({
                  document: {
                    ...settings.document,
                    model: { ...settings.document.model, provider: e.target.value },
                  },
                })
              }
            >
              <option value="ollama">Ollama</option>
              <option value="lm_studio">LM Studio</option>
            </select>
          </label>
          <label className="row">
            <span>Model id</span>
            <input
              type="text"
              value={settings.document.model.model}
              placeholder="deepseek-ocr"
              onChange={(e) =>
                patch({
                  document: {
                    ...settings.document,
                    model: { ...settings.document.model, model: e.target.value },
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>Use for every scanned page</span>
            <input
              type="checkbox"
              checked={settings.document.model.all_scans}
              onChange={(e) =>
                patch({
                  document: {
                    ...settings.document,
                    model: { ...settings.document.model, all_scans: e.target.checked },
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>Min confidence (0–1, empty = off)</span>
            <input
              type="text"
              value={settings.document.model.min_confidence ?? ''}
              onChange={(e) =>
                patch({
                  document: {
                    ...settings.document,
                    model: {
                      ...settings.document.model,
                      min_confidence: e.target.value === '' ? null : Number(e.target.value),
                    },
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>Model pages per document</span>
            <input
              type="number"
              value={settings.document.model.max_pages}
              onChange={(e) =>
                patch({
                  document: {
                    ...settings.document,
                    model: {
                      ...settings.document.model,
                      max_pages: Number(e.target.value) || 5,
                    },
                  },
                })
              }
            />
          </label>
          <div className="btn-row">
            <button className="btn" disabled={busy} onClick={() => void testDocModel()}>
              Test connection
            </button>
          </div>
        </section>
      )}

      {tab === 'capture' && (
        <section className="card">
          <h2>Capture Studio</h2>
          <p className="muted">
            Screen-and-voice recording for your own how-to videos (Proposal 175). The app writes a
            session folder (JPEG frames + WAV + manifest); FFmpeg assembly runs on this machine
            through <code>bin/assemble-capture-session.mjs</code>. Start and stop it from the Home
            panel.
          </p>
          <label className="row">
            <span>Frame rate ceiling</span>
            <input
              type="number"
              min={1}
              max={30}
              value={settings.capture.fps}
              onChange={(e) =>
                patch({
                  capture: { ...settings.capture, fps: parseInt(e.target.value, 10) || 12 },
                })
              }
            />
          </label>
          <label className="row">
            <span>Frame width (never upscales)</span>
            <input
              type="number"
              min={640}
              max={3840}
              step={2}
              value={settings.capture.max_width}
              onChange={(e) =>
                patch({
                  capture: {
                    ...settings.capture,
                    max_width: parseInt(e.target.value, 10) || 1920,
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>JPEG quality</span>
            <input
              type="number"
              min={60}
              max={95}
              value={settings.capture.jpeg_quality}
              onChange={(e) =>
                patch({
                  capture: {
                    ...settings.capture,
                    jpeg_quality: parseInt(e.target.value, 10) || 82,
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>Frame mode</span>
            <select
              value={settings.capture.frame_mode}
              onChange={(e) =>
                patch({
                  capture: {
                    ...settings.capture,
                    frame_mode: e.target.value === 'constant' ? 'constant' : 'on_change',
                  },
                })
              }
            >
              <option value="on_change">Only when the screen changes (recommended)</option>
              <option value="constant">Every tick (exact timing, much larger)</option>
            </select>
          </label>
          <label className="row">
            <span>Change threshold (higher = fewer frames)</span>
            <input
              type="number"
              min={1}
              max={64}
              value={settings.capture.change_threshold}
              onChange={(e) =>
                patch({
                  capture: {
                    ...settings.capture,
                    change_threshold: parseInt(e.target.value, 10) || 12,
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>Stamp a pointer ring (GDI has no OS cursor)</span>
            <input
              type="checkbox"
              checked={settings.capture.pointer_marker}
              onChange={(e) =>
                patch({
                  capture: { ...settings.capture, pointer_marker: e.target.checked },
                })
              }
            />
          </label>
          <label className="row">
            <span>Hard stop after (seconds, 0 = no limit)</span>
            <input
              type="number"
              min={0}
              max={14400}
              value={settings.capture.max_seconds}
              onChange={(e) =>
                patch({
                  capture: {
                    ...settings.capture,
                    max_seconds: parseInt(e.target.value, 10) || 0,
                  },
                })
              }
            />
          </label>
          <p className="muted">
            Sessions land in your app data directory under <code>captures/</code>. At 1080p,
            on-change mode costs roughly 15–45 MB per minute; a constant 12 fps costs about
            150 MB per minute. Frames are working data — the assembler can prune them.
          </p>
        </section>
      )}

      {tab === 'memory' && (
        <section className="card">
          <h2>Memory</h2>
          <p className="muted">
            Searchable corpus over your dictations, meetings and screen captures (Proposal 127).
            Everything stays on this machine; the embedder runs locally.
          </p>
          <label className="row">
            <span>Enable memory indexing</span>
            <input
              type="checkbox"
              checked={settings.memory.enabled}
              onChange={(e) =>
                patch({ memory: { ...settings.memory, enabled: e.target.checked } })
              }
            />
          </label>
          <label className="row">
            <span>Embedder</span>
            <select
              value={settings.memory.embedder}
              onChange={(e) =>
                patch({ memory: { ...settings.memory, embedder: e.target.value } })
              }
            >
              <option value="granite-97m-r2-int8">granite-97m-r2-int8 (multilingual, ~118 MB)</option>
              <option value="granite-97m-r2-fp32">granite-97m-r2-fp32 (fallback, ~372 MB)</option>
              <option value="bge-small-en-v1.5">bge-small-en-v1.5 (English only, ~64 MB)</option>
            </select>
          </label>
          <label className="row">
            <span>Semantic weight ({settings.memory.semantic_weight.toFixed(2)})</span>
            <input
              type="range"
              min={0}
              max={1}
              step={0.05}
              value={settings.memory.semantic_weight}
              onChange={(e) =>
                patch({
                  memory: { ...settings.memory, semantic_weight: Number(e.target.value) },
                })
              }
            />
          </label>
          <label className="row">
            <span>Passages per answer</span>
            <input
              type="number"
              value={settings.memory.top_k}
              onChange={(e) =>
                patch({
                  memory: {
                    ...settings.memory,
                    top_k: Math.max(1, Math.min(20, Number(e.target.value) || 5)),
                  },
                })
              }
            />
          </label>
          <label className="row">
            <span>Answer with the Stage-2 provider</span>
            <input
              type="checkbox"
              checked={settings.memory.ask_provider_enabled}
              onChange={(e) =>
                patch({
                  memory: { ...settings.memory, ask_provider_enabled: e.target.checked },
                })
              }
            />
          </label>
          <div className="btn-row">
            <button
              className="btn"
              disabled={busy}
              onClick={() => {
                setBusy(true);
                void api
                  .downloadMemoryModel()
                  .then(() => setMessage('Embedder installed.'))
                  .catch((e) => setMessage(String(e)))
                  .finally(() => setBusy(false));
              }}
            >
              Download embedder model
            </button>
          </div>
          <label className="row">
            <span>Type REINDEX to rebuild the vector index</span>
            <input
              type="text"
              value={reindexConfirm}
              placeholder="REINDEX"
              onChange={(e) => setReindexConfirm(e.target.value)}
            />
          </label>
          <div className="btn-row">
            <button
              className="btn ghost"
              disabled={busy || reindexConfirm !== 'REINDEX'}
              onClick={() => {
                setBusy(true);
                void api
                  .reindexMemory(reindexConfirm)
                  .then(() => {
                    setReindexConfirm('');
                    setMessage('Reindexing started (runs in the background).');
                  })
                  .catch((e) => setMessage(String(e)))
                  .finally(() => setBusy(false));
              }}
            >
              Reindex
            </button>
          </div>
          <label className="row">
            <span>Type PURGE to wipe the index (history kept, search lost)</span>
            <input
              type="text"
              value={purgeConfirm}
              placeholder="PURGE"
              onChange={(e) => setPurgeConfirm(e.target.value)}
            />
          </label>
          <div className="btn-row">
            <button
              className="btn ghost"
              disabled={busy || purgeConfirm !== 'PURGE'}
              onClick={() => {
                setBusy(true);
                void api
                  .purgeMemory(purgeConfirm)
                  .then(() => {
                    setPurgeConfirm('');
                    setMessage('Memory corpus wiped (history kept, audit log kept).');
                  })
                  .catch((e) => setMessage(String(e)))
                  .finally(() => setBusy(false));
              }}
            >
              Wipe index
            </button>
          </div>
          <p className="muted">
            Destructive operations are gated by a typed confirmation and recorded in an
            append-only audit log (visible on Diagnostics).
          </p>
        </section>
      )}

      {tab === 'privacy' && (
        <section className="card">
          <h2>Privacy</h2>
          <label className="row">
            <span>Retain meeting audio after transcription</span>
            <input
              type="checkbox"
              checked={settings.privacy.retain_meeting_audio}
              onChange={(e) =>
                patch({ privacy: { ...settings.privacy, retain_meeting_audio: e.target.checked } })
              }
            />
          </label>
          <p className="muted">
            Off = audio is deleted immediately after transcription. Telemetry is permanently
            disabled in this edition and cannot be enabled.
          </p>
        </section>
      )}

      {tab === 'permissions' && isMac() && <PermissionsTab />}

      {busy && <p className="muted">Saving…</p>}
    </div>
  );
}

/** macOS TCC permission rows (phase M1): detect, request, deep-link. */
function PermissionsTab() {
  const [permissions, setPermissions] = useState<PermissionInfo[]>([]);
  const [error, setError] = useState('');

  const load = useCallback(() => {
    api
      .getPermissions()
      .then(setPermissions)
      .catch((e) => setError(`Failed to read permissions: ${e}`));
  }, []);

  useEffect(() => {
    load();
    // Permissions can change while the app runs (user toggles the pane,
    // grants from the prompt) — re-check when the window regains focus.
    const onFocus = () => void load();
    window.addEventListener('focus', onFocus);
    return () => window.removeEventListener('focus', onFocus);
  }, [load]);

  if (permissions.length === 0 && !error) {
    return (
      <section className="card">
        <p className="muted">Reading macOS permissions…</p>
      </section>
    );
  }

  return (
    <section className="card">
      <h2>macOS permissions</h2>
      <p className="muted">
        Each capability is a separate macOS grant. Denied permissions degrade gracefully —
        dictation always works with the shortcut toggle, and meetings can run microphone-only.
      </p>
      {error && <p className="danger">{error}</p>}
      <ul className="permissions">
        {permissions.map((p) => (
          <li key={p.kind} className="permission-row">
            <div>
              <strong>{p.label}</strong>
              <span className="muted">{p.granted ? 'Granted ✓' : 'Not granted'}</span>
              <div className="muted">{p.explanation}</div>
            </div>
            <span className="row">
              <button
                className="btn"
                disabled={p.granted}
                onClick={() =>
                  void api
                    .requestPermission(p.kind)
                    .then(() => load())
                    .catch((e) => setError(String(e)))
                }
              >
                {p.kind === 'microphone'
                  ? 'Start microphone (triggers the prompt)'
                  : p.promptable
                    ? 'Request'
                    : 'Open settings pane'}
              </button>
              <button className="btn" onClick={() => void api.openSystemSettings(p.kind)}>
                System Settings
              </button>
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}

function EngineTab({
  settings,
  onPatch,
}: {
  settings: Settings;
  onPatch: (p: Partial<Settings>) => Promise<void>;
}) {
  const [models, setModels] = useState<ModelSpec[]>([]);
  const [engines, setEngines] = useState<string[]>([]);
  const [progress, setProgress] = useState<Record<string, number>>({});
  const [error, setError] = useState('');

  useEffect(() => {
    api
      .getModels()
      .then(setModels)
      .catch((e) => setError(`Failed to list models: ${e}`));
    api
      .getCompiledEngines()
      .then(setEngines)
      .catch((e) => setError(`Failed to list engines: ${e}`));
    const unlisten = onModelProgress(({ engine, model, fraction }) => {
      setProgress((p) => ({ ...p, [`${engine}/${model}`]: fraction }));
    });
    return () => {
      void unlisten.then((u) => u());
    };
  }, []);

  const download = async (engine: string, model: string, force = false) => {
    setError('');
    setProgress((p) => ({ ...p, [`${engine}/${model}`]: 0 }));
    try {
      await api.downloadModel(engine, model, force);
      setProgress((p) => ({ ...p, [`${engine}/${model}`]: 1 }));
      setModels(await api.getModels());
    } catch (e) {
      setError(`Download failed: ${e}`);
    }
  };

  const entries = models.filter(
    (m) => m.engine === settings.engine.engine || m.engine === 'vad',
  );
  const modelsForEngine = models.filter((m) => m.engine === settings.engine.engine);

  return (
    <section className="card">
      <h2>Speech engine</h2>
      <label className="row">
        <span>Engine</span>
        <select
          value={settings.engine.engine}
          onChange={(e) => {
            const engine = e.target.value;
            // Reset the model to a catalogue entry of the new engine so the
            // dropdown can never land on a cross-engine mismatch.
            const first = models.find((m) => m.engine === engine);
            patchEngine(onPatch, settings, {
              engine,
              model: first ? first.id : '',
            });
          }}
        >
          {engines.includes('mock') && (
            <option value="mock">Mock (no model — pipeline testing only)</option>
          )}
          {engines.includes('parakeet') && (
            <option value="parakeet">Parakeet TDT (fastest English, ~600 MB, local)</option>
          )}
          {engines.includes('whisper') && (
            <option value="whisper">Whisper (multilingual, local)</option>
          )}
          {engines.includes('moonshine') && (
            <option value="moonshine">Moonshine v2 (streaming — experimental, local)</option>
          )}
          {engines.includes('fastconformer') && (
            <option value="fastconformer">FastConformer-CTC (high accuracy English, ~162 MB, local)</option>
          )}
          <option value="embedded">Embedded (plugin) — remote STT via your NV oOS site</option>
          {!engines.includes(settings.engine.engine) && (
            <option value={settings.engine.engine} disabled>
              {settings.engine.engine} (not compiled into this build)
            </option>
          )}
        </select>
      </label>
      {settings.engine.engine === 'embedded' && (
        <p className="muted">
          The Embedded engine transcribes on your NV oOS site (Gemma 4 audio endpoint) — no
          local model download. Audio is sent only to that site. Configure the Site URL and a
          WP application password in the NV oOS tab.
        </p>
      )}
      <label className="row">
        <span>Model</span>
        {modelsForEngine.length > 0 ? (
          <select
            value={settings.engine.model}
            onChange={(e) => patchEngine(onPatch, settings, { model: e.target.value })}
          >
            {!modelsForEngine.some((m) => m.id === settings.engine.model) && (
              <option value={settings.engine.model} disabled>
                {settings.engine.model} (not in catalogue)
              </option>
            )}
            {modelsForEngine.map((m) => (
              <option key={m.id} value={m.id}>
                {m.id}
              </option>
            ))}
          </select>
        ) : (
          <select disabled value={settings.engine.model}>
            <option>{settings.engine.model || 'no model'}</option>
          </select>
        )}
      </label>
      <p className="muted">
        Only models belonging to the selected engine are offered, so a mismatch like
        &ldquo;parakeet + base.en&rdquo; cannot be saved. Custom model ids can still be
        edited directly in config.json.
      </p>
      <label className="row">
        <span>Language (optional BCP-47, e.g. en)</span>
        <input
          type="text"
          value={settings.engine.language ?? ''}
          placeholder="auto"
          onChange={(e) =>
            patchEngine(onPatch, settings, { language: e.target.value || null })
          }
        />
      </label>

      <h3>Available models for this engine</h3>
      {error && <p className="danger">{error}</p>}
      {entries.length === 0 && <p className="muted">No catalogue entries.</p>}
      <ul className="models">
        {entries.map((m) => (
          <li key={m.id}>
            <div>
              <strong>{m.id}</strong> — {m.description}
              <div className="muted">
                ~{m.size_mb} MB · {m.license} · {m.languages}
              </div>
            </div>
            {m.installed ? (
              <span className="row">
                <span className="muted">Installed ✓</span>
                <button
                  className="btn"
                  disabled={progress[`${m.engine}/${m.id}`] !== undefined &&
                    progress[`${m.engine}/${m.id}`] < 1}
                  onClick={() => void download(m.engine, m.id, true)}
                  title="Discard and re-download this model from scratch (useful when a file is suspected corrupt)"
                >
                  Re-download
                </button>
              </span>
            ) : (
              <button
                className="btn"
                disabled={progress[`${m.engine}/${m.id}`] !== undefined &&
                  progress[`${m.engine}/${m.id}`] < 1}
                onClick={() => void download(m.engine, m.id)}
              >
                {progress[`${m.engine}/${m.id}`] === undefined
                  ? 'Download'
                  : progress[`${m.engine}/${m.id}`] < 1
                    ? `Downloading ${Math.round(progress[`${m.engine}/${m.id}`] * 100)}%`
                    : 'Downloaded'}
              </button>
            )}
          </li>
        ))}
      </ul>
    </section>
  );
}

function patchEngine(
  onPatch: (p: Partial<Settings>) => Promise<void>,
  settings: Settings,
  partial: Partial<Settings['engine']>,
) {
  return void onPatch({ engine: { ...settings.engine, ...partial } });
}

function NvoosTab({
  settings,
  onPatch,
  status,
  onChanged,
}: {
  settings: Settings;
  onPatch: (p: Partial<Settings>) => Promise<void>;
  status: StatusInfo | null;
  onChanged: () => void;
}) {
  const [test, setTest] = useState<ConnectionTest | null>(null);
  const [credValue, setCredValue] = useState('');
  const [credError, setCredError] = useState('');
  const [wpUser, setWpUser] = useState('');
  const [wpPass, setWpPass] = useState('');
  const [wpError, setWpError] = useState('');
  const stored = !!status?.nvoos_credential_stored;

  return (
    <section className="card">
      <h2>NV oOS WordPress site</h2>
      <p className="muted">
        Your site is the optional AI enrichment backend: the Stage-2 polish call sends only the
        transcript text (plus the target-app category) to your assistant over the chat REST
        endpoint. Create an assistant credential in the NV oOS plugin first.
      </p>
      <label className="row">
        <span>Site URL (https)</span>
        <input
          type="text"
          value={settings.nvoos.site_url}
          placeholder="https://yoursite.com"
          onChange={(e) => patchNvoos(onPatch, settings, { site_url: e.target.value })}
        />
      </label>
      <label className="row">
        <span>Default Complete Velocity URL</span>
        <input
          type="text"
          value={settings.spa.url}
          placeholder="https://console.nvoos.cloud"
          onChange={(e) => onPatch({ spa: { ...settings.spa, url: e.target.value } })}
        />
      </label>
      <p className="muted">
        The NV oOS tab embeds the Complete Velocity console at this URL. All assistant, chat,
        toolkit, and addon surfaces live inside it — no separate per-addon URLs or sub-tabs are
        needed.
      </p>
      <label className="row">
        <span>Assistant ID (optional — uses site default)</span>
        <input
          type="text"
          value={settings.nvoos.assistant_id ?? ''}
          onChange={(e) =>
            patchNvoos(onPatch, settings, { assistant_id: e.target.value || null })
          }
        />
      </label>
      <label className="row">
        <span>Polish provider override (optional)</span>
        <input
          type="text"
          value={settings.nvoos.polish_provider ?? ''}
          placeholder="deepseek"
          onChange={(e) =>
            patchNvoos(onPatch, settings, { polish_provider: e.target.value || null })
          }
        />
      </label>
      <label className="row">
        <span>Polish model override (optional)</span>
        <input
          type="text"
          value={settings.nvoos.polish_model ?? ''}
          placeholder="deepseek-flash"
          onChange={(e) =>
            patchNvoos(onPatch, settings, { polish_model: e.target.value || null })
          }
        />
      </label>
      <p className="muted">
        Sent as <code>options.provider</code> / <code>options.model</code> on the polish chat
        request; blank uses the assistant&#39;s configured provider and model. The site answers
        only with providers that have an API key configured on it — e.g.{' '}
        <code>deepseek</code> + <code>deepseek-flash</code> (fast, cheap — recommended for
        transcript cleanup), <code>gemini</code> + <code>gemini-3.8-flash</code>, or{' '}
        <code>openai</code> + <code>gpt-5.6-luna</code>.
      </p>
      <label className="row">
        <span>Cleanup system prompt</span>
        <textarea
          value={settings.nvoos.cleanup_prompt}
          rows={3}
          onChange={(e) => patchNvoos(onPatch, settings, { cleanup_prompt: e.target.value })}
        />
      </label>
      <label className="row">
        <span>Archive transcripts to the site</span>
        <input
          type="checkbox"
          checked={settings.nvoos.archive_enabled}
          onChange={(e) =>
            patchNvoos(onPatch, settings, { archive_enabled: e.target.checked })
          }
        />
      </label>

      <CredentialPanel
        value={credValue}
        onValueChange={setCredValue}
        stored={stored}
        error={credError}
        onSet={async (cred) => {
          setCredError('');
          try {
            await api.setNvoosCredential(settings.nvoos.site_url, cred);
            // Refresh the app status so the stored badge + Test button
            // reflect the new state immediately.
            onChanged();
            setTest(null);
          } catch (e) {
            setCredError(String(e));
            throw e;
          }
        }}
        onClear={async () => {
          setCredError('');
          try {
            await api.clearNvoosCredential();
            onChanged();
            setTest(null);
          } catch (e) {
            setCredError(String(e));
          }
        }}
        label="Assistant credential (cred_XXXXX.SECRET — stored in the OS keychain)"
      />
      <button
        className="btn"
        disabled={credValue.trim() !== '' && !stored}
        title={
          credValue.trim() !== '' && !stored
            ? 'Store the credential first (or type it and press Store)'
            : undefined
        }
        onClick={() => void api.testNvoosConnection().then(setTest)}
      >
        Test connection
      </button>
      {test && (
        <p className={test.ok ? 'ok-text' : 'warn-text'}>
          {test.ok ? '✓ ' : '✗ '}
          {test.message}
          {test.authenticated ? ' (credential accepted)' : ''}
        </p>
      )}
      {!stored && (
        <p className="muted">
          No credential stored yet — paste one above, press <strong>Store</strong>, then test.
        </p>
      )}

      <h3>WP application password (for Embedded STT)</h3>
      <p className="muted">
        Create one in wp-admin → Users → Profile → Application Passwords. This authorizes the
        Embedded engine without any addon changes; both values live in the OS keychain.
      </p>
      <div className="credential">
        <label className="row">
          <span>WP username</span>
          <input
            type="text"
            value={wpUser}
            onChange={(e) => setWpUser(e.target.value)}
            autoComplete="off"
          />
        </label>
        <label className="row">
          <span>Application password</span>
          <input
            type="password"
            value={wpPass}
            onChange={(e) => setWpPass(e.target.value)}
            autoComplete="off"
          />
        </label>
        <div className="btn-row">
          <button
            className="btn"
            disabled={!wpUser.trim() || !wpPass.trim()}
            onClick={() =>
              void api
                .setWpAppPassword(wpUser.trim(), wpPass.trim())
                .then(() => {
                  setWpUser('');
                  setWpPass('');
                  setWpError('');
                  onChanged();
                })
                .catch((e) => setWpError(String(e)))
            }
          >
            Store
          </button>
          <button className="btn ghost" onClick={() => void api.clearWpAppPassword()}>
            Remove
          </button>
        </div>
        {wpError && <p className="warn-text">{wpError}</p>}
      </div>
    </section>
  );
}

function patchNvoos(
  onPatch: (p: Partial<Settings>) => Promise<void>,
  settings: Settings,
  partial: Partial<Settings['nvoos']>,
) {
  return void onPatch({ nvoos: { ...settings.nvoos, ...partial } });
}

function LmStudioTab({
  settings,
  onPatch,
  status,
  onChanged,
}: {
  settings: Settings;
  onPatch: (p: Partial<Settings>) => Promise<void>;
  status: StatusInfo | null;
  onChanged: () => void;
}) {
  const [test, setTest] = useState<LmStudioConnectionTest | null>(null);
  const [testing, setTesting] = useState(false);

  const runTest = async () => {
    setTesting(true);
    setTest(null);
    try {
      const result = await api.testLmStudioConnection();
      setTest(result);
      // Auto-select a discovered model that isn't already pinned.
      if (result.ok && result.recommended_model && !settings.lm_studio.model) {
        onPatch({ lm_studio: { ...settings.lm_studio, model: result.recommended_model } });
      }
    } catch (e) {
      setTest({ ok: false, message: String(e), models: [], recommended_model: null });
    } finally {
      setTesting(false);
    }
  };

  return (
    <section className="card">
      <h2>LM Studio (local model)</h2>
      <p className="muted">
        Run Stage-2 polish against a model served locally by LM Studio — text never leaves
        your machine. Start the server in LM Studio (Developer → Local Server), then test the
        connection here to discover the loaded model.
      </p>
      <label className="row">
        <span>Base URL (include /v1)</span>
        <input
          type="text"
          value={settings.lm_studio.base_url}
          placeholder="http://localhost:1234/v1"
          onChange={(e) => patchLmStudio(onPatch, settings, { base_url: e.target.value })}
        />
      </label>
      <label className="row">
        <span>Model (empty = server's loaded model)</span>
        <input
          type="text"
          value={settings.lm_studio.model}
          placeholder="e.g. qwen2.5-7b-instruct"
          onChange={(e) => patchLmStudio(onPatch, settings, { model: e.target.value })}
        />
      </label>
      {test && test.models.length > 0 && (
        <label className="row">
          <span>Discovered models</span>
          <select
            value={settings.lm_studio.model}
            onChange={(e) => patchLmStudio(onPatch, settings, { model: e.target.value })}
          >
            <option value="">Use the server's loaded model</option>
            {test.models.map((m) => (
              <option key={m} value={m}>
                {m}
              </option>
            ))}
          </select>
        </label>
      )}
      <ApiKeyPanel
        onSet={(token) => api.setLmStudioToken(token).then(() => onChanged())}
        onClear={() => api.clearLmStudioToken().then(() => onChanged())}
        stored={!!status?.lm_studio_token_stored}
        label="Bearer token (optional — only for a remote/headless server, stored in the OS keychain)"
      />
      <label className="row">
        <span>Cold-load wait (ms, 0 = default)</span>
        <input
          type="number"
          min={0}
          max={30000}
          value={settings.lm_studio.load_timeout_ms}
          onChange={(e) =>
            patchLmStudio(onPatch, settings, { load_timeout_ms: Number(e.target.value) })
          }
        />
      </label>
      <p className="muted">
        LM Studio can idle-unload a model; the next dictation then pays a one-time cold-load
        cost. Increase the wait in the General tab's <em>Wait for polish</em> field if the
        first dictation after a pause falls back to deterministic text.
      </p>
      <button className="btn" disabled={testing} onClick={() => void runTest()}>
        {testing ? 'Testing…' : 'Test connection'}
      </button>
      {test && (
        <p className={test.ok ? 'ok-text' : 'warn-text'}>
          {test.ok ? '✓ ' : '✗ '}
          {test.message}
        </p>
      )}
    </section>
  );
}

function patchLmStudio(
  onPatch: (p: Partial<Settings>) => Promise<void>,
  settings: Settings,
  partial: Partial<Settings['lm_studio']>,
) {
  return void onPatch({ lm_studio: { ...settings.lm_studio, ...partial } });
}

function OllamaTab({
  settings,
  onPatch,
  status,
  onChanged,
}: {
  settings: Settings;
  onPatch: (p: Partial<Settings>) => Promise<void>;
  status: StatusInfo | null;
  onChanged: () => void;
}) {
  const [test, setTest] = useState<OllamaConnectionTest | null>(null);
  const [testing, setTesting] = useState(false);

  const runTest = async () => {
    setTesting(true);
    setTest(null);
    try {
      const result = await api.testOllamaConnection();
      setTest(result);
      if (result.ok && result.recommended_model && !settings.ollama.model) {
        onPatch({ ollama: { ...settings.ollama, model: result.recommended_model } });
      }
    } catch (e) {
      setTest({ ok: false, message: String(e), models: [], recommended_model: null });
    } finally {
      setTesting(false);
    }
  };

  return (
    <section className="card">
      <h2>Ollama (local model)</h2>
      <p className="muted">
        Run Stage-2 polish against a model served locally by Ollama — text never leaves your
        machine. Start Ollama (<code>ollama serve</code> or the desktop app), pull a model
        (<code>ollama pull llama3.2</code>), then test the connection here.
      </p>
      <label className="row">
        <span>Base URL (include /v1)</span>
        <input
          type="text"
          value={settings.ollama.base_url}
          placeholder="http://localhost:11434/v1"
          onChange={(e) => patchOllama(onPatch, settings, { base_url: e.target.value })}
        />
      </label>
      <label className="row">
        <span>Model (empty = server's loaded model)</span>
        <input
          type="text"
          value={settings.ollama.model}
          placeholder="e.g. llama3.2"
          onChange={(e) => patchOllama(onPatch, settings, { model: e.target.value })}
        />
      </label>
      {test && test.models.length > 0 && (
        <label className="row">
          <span>Discovered models</span>
          <select
            value={settings.ollama.model}
            onChange={(e) => patchOllama(onPatch, settings, { model: e.target.value })}
          >
            <option value="">Use the server's loaded model</option>
            {test.models.map((m) => (
              <option key={m} value={m}>
                {m}
              </option>
            ))}
          </select>
        </label>
      )}
      <ApiKeyPanel
        onSet={(token) => api.setOllamaToken(token).then(() => onChanged())}
        onClear={() => api.clearOllamaToken().then(() => onChanged())}
        stored={!!status?.ollama_token_stored}
        label="Bearer token (optional — only for a remote/headless server, stored in the OS keychain)"
      />
      <label className="row">
        <span>Cold-load wait (ms, 0 = default)</span>
        <input
          type="number"
          min={0}
          max={30000}
          value={settings.ollama.load_timeout_ms}
          onChange={(e) =>
            patchOllama(onPatch, settings, { load_timeout_ms: Number(e.target.value) })
          }
        />
      </label>
      <p className="muted">
        Ollama loads a model on demand; the next dictation can pay a one-time cold-load cost.
        Increase the wait in the General tab's <em>Wait for polish</em> field if the first
        dictation after a pause falls back to deterministic text.
      </p>
      <button className="btn" disabled={testing} onClick={() => void runTest()}>
        {testing ? 'Testing…' : 'Test connection'}
      </button>
      {test && (
        <p className={test.ok ? 'ok-text' : 'warn-text'}>
          {test.ok ? '✓ ' : '✗ '}
          {test.message}
        </p>
      )}
    </section>
  );
}

function patchOllama(
  onPatch: (p: Partial<Settings>) => Promise<void>,
  settings: Settings,
  partial: Partial<Settings['ollama']>,
) {
  return void onPatch({ ollama: { ...settings.ollama, ...partial } });
}

function UnslothTab({
  settings,
  onPatch,
  status,
  onChanged,
}: {
  settings: Settings;
  onPatch: (p: Partial<Settings>) => Promise<void>;
  status: StatusInfo | null;
  onChanged: () => void;
}) {
  const [test, setTest] = useState<UnslothConnectionTest | null>(null);
  const [testing, setTesting] = useState(false);

  const runTest = async () => {
    setTesting(true);
    setTest(null);
    try {
      const result = await api.testUnslothConnection();
      setTest(result);
      // Auto-select a discovered model that isn't already pinned.
      if (result.ok && result.recommended_model && !settings.unsloth.model) {
        onPatch({ unsloth: { ...settings.unsloth, model: result.recommended_model } });
      }
    } catch (e) {
      setTest({ ok: false, message: String(e), models: [], recommended_model: null });
    } finally {
      setTesting(false);
    }
  };

  return (
    <section className="card">
      <h2>Unsloth (local model)</h2>
      <p className="muted">
        Run Stage-2 polish against a model served locally by Unsloth Studio / `unsloth run` —
        text never leaves your machine by default. Unsloth requires an API key (Unsloth →
        Settings → API, `sk-unsloth-…`). Start the server (e.g.{' '}
        <code>unsloth run --model unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL --disable-tools</code>
        ), then test the connection here to discover the loaded model.
      </p>
      <label className="row">
        <span>Base URL (include /v1)</span>
        <input
          type="text"
          value={settings.unsloth.base_url}
          placeholder="http://localhost:8888/v1"
          onChange={(e) => patchUnsloth(onPatch, settings, { base_url: e.target.value })}
        />
      </label>
      <label className="row">
        <span>Model (empty = server's loaded model)</span>
        <input
          type="text"
          value={settings.unsloth.model}
          placeholder="e.g. unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL"
          onChange={(e) => patchUnsloth(onPatch, settings, { model: e.target.value })}
        />
      </label>
      {test && test.models.length > 0 && (
        <label className="row">
          <span>Discovered models</span>
          <select
            value={settings.unsloth.model}
            onChange={(e) => patchUnsloth(onPatch, settings, { model: e.target.value })}
          >
            <option value="">Use the server's loaded model</option>
            {test.models.map((m) => (
              <option key={m} value={m}>
                {m}
              </option>
            ))}
          </select>
        </label>
      )}
      <ApiKeyPanel
        onSet={(token) => api.setUnslothToken(token).then(() => onChanged())}
        onClear={() => api.clearUnslothToken().then(() => onChanged())}
        stored={!!status?.unsloth_token_stored}
        label="API key (required — `sk-unsloth-…`, stored in the OS keychain)"
      />
      <label className="row">
        <span>Cold-load wait (ms, 0 = default)</span>
        <input
          type="number"
          min={0}
          max={30000}
          value={settings.unsloth.load_timeout_ms}
          onChange={(e) =>
            patchUnsloth(onPatch, settings, { load_timeout_ms: Number(e.target.value) })
          }
        />
      </label>
      <p className="muted">
        Unsloth loads a model on demand; the next dictation can pay a one-time cold-load cost.
        Increase the wait in the General tab's <em>Wait for polish</em> field if the first
        dictation after a pause falls back to deterministic text. Server-side tools
        (Python/terminal/web-search) are always disabled by the app.
      </p>
      <button className="btn" disabled={testing} onClick={() => void runTest()}>
        {testing ? 'Testing…' : 'Test connection'}
      </button>
      {test && (
        <p className={test.ok ? 'ok-text' : 'warn-text'}>
          {test.ok ? '✓ ' : '✗ '}
          {test.message}
        </p>
      )}
    </section>
  );
}

function patchUnsloth(
  onPatch: (p: Partial<Settings>) => Promise<void>,
  settings: Settings,
  partial: Partial<Settings['unsloth']>,
) {
  return void onPatch({ unsloth: { ...settings.unsloth, ...partial } });
}

function CredentialPanel({
  value,
  onValueChange,
  stored,
  error,
  onSet,
  onClear,
  label,
}: {
  value: string;
  onValueChange: (v: string) => void;
  stored: boolean;
  error: string;
  onSet: (value: string) => Promise<void>;
  onClear: () => Promise<void>;
  label: string;
}) {
  const [localError, setLocalError] = useState('');
  return (
    <div className="credential">
      <label className="row">
        <span>{label}</span>
        <input
          type="password"
          value={value}
          onChange={(e) => onValueChange(e.target.value)}
          autoComplete="off"
        />
      </label>
      <div className="btn-row">
        <button
          className="btn"
          disabled={!value.trim()}
          onClick={() =>
            void onSet(value.trim())
              .then(() => {
                onValueChange('');
                setLocalError('');
              })
              .catch((e) => setLocalError(String(e)))
          }
        >
          Store
        </button>
        <button className="btn ghost" onClick={() => void onClear()}>
          Remove
        </button>
        <span className={stored ? 'badge ok' : 'badge warn'}>
          {stored ? 'stored' : 'not set'}
        </span>
      </div>
      {(error || localError) && <p className="warn-text">{error || localError}</p>}
    </div>
  );
}

function ApiKeyPanel({
  onSet,
  onClear,
  stored,
  label,
}: {
  onSet: (value: string) => Promise<void>;
  onClear: () => Promise<void>;
  stored: boolean;
  label: string;
}) {
  const [value, setValue] = useState('');
  return (
    <CredentialPanel
      value={value}
      onValueChange={setValue}
      stored={stored}
      error=""
      onSet={onSet}
      onClear={onClear}
      label={label}
    />
  );
}

/** Stage-2 polish providers that can appear in the failover chain. */
const POLISH_PROVIDER_OPTIONS: { value: string; label: string }[] = [
  { value: 'nvoos', label: 'NV oOS assistant (your WordPress site)' },
  { value: 'openai_compat', label: 'OpenAI-compatible API' },
  { value: 'lm_studio', label: 'LM Studio (local model)' },
  { value: 'ollama', label: 'Ollama (local model)' },
  { value: 'unsloth', label: 'Unsloth (local model)' },
];

/**
 * Ordered failover-chain editor (Proposal 215).
 *
 * Empty = the single "Stage-2 AI polish" provider above is used. Non-empty =
 * each slot is tried in order within the `Wait for polish` budget until one
 * succeeds; the single provider is ignored while a chain is set.
 */
function ProviderChainEditor({
  chain,
  onChange,
}: {
  chain: ProviderChainEntry[];
  onChange: (next: ProviderChainEntry[]) => Promise<void>;
}) {
  const setSlot = (index: number, partial: Partial<ProviderChainEntry>) => {
    const next = chain.map((slot, i) => (i === index ? { ...slot, ...partial } : slot));
    void onChange(next);
  };

  const addSlot = () => void onChange([...chain, { id: 'lm_studio', model: null }]);

  const removeSlot = (index: number) => {
    void onChange(chain.filter((_, i) => i !== index));
  };

  const moveSlot = (index: number, delta: -1 | 1) => {
    const target = index + delta;
    if (target < 0 || target >= chain.length) return;
    const next = [...chain];
    [next[index], next[target]] = [next[target], next[index]];
    void onChange(next);
  };

  return (
    <div className="stack">
      <h3>Failover chain (advanced)</h3>
      <p className="muted">
        Optional. When a chain is set, the single Stage-2 provider above is ignored: slots are
        tried in order until one succeeds, all within the <em>Wait for polish</em> budget
        (shared, not per-slot). Leave empty to use the single provider.
      </p>
      {chain.length === 0 && (
        <p className="muted">No chain set — using the Stage-2 AI polish provider above.</p>
      )}
      {chain.map((slot, index) => (
        <div className="row" key={index}>
          <select
            value={slot.id}
            onChange={(e) => setSlot(index, { id: e.target.value })}
          >
            {POLISH_PROVIDER_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </select>
          <input
            type="text"
            placeholder="model override (empty = provider default)"
            value={slot.model ?? ''}
            onChange={(e) => setSlot(index, { model: e.target.value || null })}
          />
          <button
            type="button"
            onClick={() => moveSlot(index, -1)}
            disabled={index === 0}
            title="Move up"
          >
            ↑
          </button>
          <button
            type="button"
            onClick={() => moveSlot(index, 1)}
            disabled={index === chain.length - 1}
            title="Move down"
          >
            ↓
          </button>
          <button type="button" onClick={() => removeSlot(index)} title="Remove slot">
            Remove
          </button>
        </div>
      ))}
      <button type="button" onClick={addSlot}>
        Add chain slot
      </button>
    </div>
  );
}
