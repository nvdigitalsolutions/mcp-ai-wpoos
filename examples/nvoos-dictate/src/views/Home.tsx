// SPDX-License-Identifier: LicenseRef-Proprietary
import { useEffect, useState } from 'react';
import {
  api,
  onDocumentProgress,
  onGestureAction,
  onGestureError,
  onGesturePendingConfirm,
  onMediaProgress,
  type AskResult,
  type CaptureSessionSummary,
  type CaptureStatus,
  type Detection,
  type DictateEvent,
  type DocumentResult,
  type DeicticAnswer,
  type GestureCatalogue,
  type GestureSnapshot,
  type MediaTranscription,
  type PreviewFrame,
  type SpaCheck,
  type StatusInfo,
} from '../lib/ipc';

interface Props {
  status: StatusInfo | null;
  dictate: DictateEvent;
  onRefresh: () => void;
}

function badge(ok: boolean) {
  return ok ? 'badge ok' : 'badge warn';
}

/** Media transcription panel: pick an audio/video file, transcribe, summarize. */
function MediaPanel() {
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState<string | null>(null);
  const [result, setResult] = useState<MediaTranscription | null>(null);
  const [summary, setSummary] = useState<string | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    const unlisten = onMediaProgress((p) => {
      const pct = Math.round(p.fraction * 100);
      if (p.phase === 'done') setProgress(null);
      else setProgress(p.phase === 'decode' ? `Decoding…` : `Transcribing… ${pct}%`);
    });
    return () => void unlisten.then((fn) => fn());
  }, []);

  const pick = async () => {
    setError('');
    setSummary(null);
    const path = await api.pickMediaFile();
    if (!path) return;
    setBusy(true);
    setResult(null);
    try {
      const res = await api.transcribeMedia(path);
      setResult(res);
    } catch (e) {
      setError(String(e));
    } finally {
      setBusy(false);
    }
  };

  const summarize = async () => {
    if (!result) return;
    setError('');
    setSummary(null);
    setBusy(true);
    try {
      setSummary(await api.summarizeMedia(result.text));
    } catch (e) {
      setError(String(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="card">
      <h2>Transcribe media</h2>
      <p className="muted">
        Transcribe an audio (MP3, M4A, WAV, FLAC, OGG) or video (MP4, MOV, MKV, WebM) file locally,
        then optionally summarize it with your configured AI provider. Video files are handled by
        demuxing their audio track on-device (no FFmpeg).
      </p>
      <div className="btn-row">
        <button className="btn" disabled={busy} onClick={pick}>
          {busy ? 'Working…' : 'Choose file…'}
        </button>
        {result && !busy && (
          <button className="btn ghost" onClick={summarize} disabled={!!summary}>
            {summary ? 'Summarized' : 'Summarize'}
          </button>
        )}
      </div>
      {progress && <p className="muted">{progress}</p>}
      {error && <p className="warn-text">{error}</p>}
      {result && (
        <>
          <p className="muted small">
            {result.container === 'video' ? '🎬 Video' : '🎵 Audio'} ·{' '}
            {(result.duration_ms / 1000).toFixed(1)} s
          </p>
          <pre className="preview">{result.text}</pre>
        </>
      )}
      {summary && (
        <>
          <h3>Summary</h3>
          <pre className="preview">{summary}</pre>
        </>
      )}
    </section>
  );
}

/** Document OCR panel (Proposal 109): pick a PDF or TIFF, transcribe it
 * page-by-page (text-layer extraction or on-device OCR), review with
 * per-page provenance, copy, and export. */
function DocumentPanel() {
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState<string | null>(null);
  const [result, setResult] = useState<DocumentResult | null>(null);
  const [error, setError] = useState('');
  const [exported, setExported] = useState('');

  useEffect(() => {
    const unlisten = onDocumentProgress((p) => {
      if (p.phase === 'extract') setProgress(`Page ${p.page}/${p.page_count} — text layer`);
      else if (p.phase === 'ocr') setProgress(`Page ${p.page}/${p.page_count} — recognizing`);
      else if (p.phase === 'model')
        setProgress(`Page ${p.page}/${p.page_count} — understanding with the local model`);
      else setProgress(`Page ${p.page}/${p.page_count} — polishing`);
    });
    return () => void unlisten.then((fn) => fn());
  }, []);

  const pick = async () => {
    setError('');
    setResult(null);
    setExported('');
    const path = await api.pickDocument();
    if (!path) return;
    setBusy(true);
    try {
      setResult(await api.transcribeDocument(path));
    } catch (e) {
      setError(String(e));
    } finally {
      setBusy(false);
      setProgress(null);
    }
  };

  const copy = () => {
    if (!result) return;
    void navigator.clipboard.writeText(result.pages.map((p) => p.text).join('\n\n'));
  };

  const exportAs = async (format: string) => {
    setError('');
    setExported('');
    try {
      const dest = await api.exportDocument(format);
      if (dest) setExported(dest);
    } catch (e) {
      setError(String(e));
    }
  };

  return (
    <section className="card">
      <h2>Document OCR</h2>
      <p className="muted">
        Extract text from a PDF, multi-page TIFF, or an image (PNG, JPEG, WebP). Born-digital
        pages are read from the document's text layer; scanned pages and images are recognized
        on-device at 300 DPI. Everything stays on this machine.
      </p>
      <div className="btn-row">
        <button className="btn" disabled={busy} onClick={pick}>
          {busy ? 'Working…' : 'Choose document…'}
        </button>
        {busy && (
          <button className="btn ghost" onClick={() => void api.cancelDocument()}>
            Cancel
          </button>
        )}
        {result && !busy && (
          <>
            <button className="btn ghost" onClick={copy}>
              Copy text
            </button>
            <button className="btn ghost" onClick={() => void exportAs('txt')}>
              Export TXT
            </button>
            <button className="btn ghost" onClick={() => void exportAs('md')}>
              Export Markdown
            </button>
            <button className="btn ghost" onClick={() => void exportAs('pdf')}>
              Export searchable PDF
            </button>
          </>
        )}
      </div>
      {progress && <p className="muted">{progress}</p>}
      {error && <p className="warn-text">{error}</p>}
      {exported && <p className="muted">Exported to {exported}</p>}
      {result && (
        <div className="doc-pages">
          {result.pages.map((p) => (
            <details key={p.index} open={p.index === 0}>
              <summary>
                Page {p.index + 1}
                <span className={`badge ${['text', 'polished', 'model'].includes(p.provenance) ? 'ok' : 'warn'}`}>
                  {p.provenance}
                </span>
              </summary>
              <pre className="preview">{p.text}</pre>
            </details>
          ))}
        </div>
      )}
    </section>
  );
}

/** Live webcam preview panel (Proposal 073) with an opt-in local object
 *  detection + tracking overlay (Proposal 075): detects objects on-device,
 *  draws labelled boxes on a canvas, and pins a track on click. */

/** MediaPipe's canonical 21-point hand topology, used by the gesture overlay
 *  (Proposal 153). Index 0 is the wrist. */
const HAND_LINKS: readonly (readonly [number, number])[] = [
  [0, 1],
  [1, 2],
  [2, 3],
  [3, 4],
  [0, 5],
  [5, 6],
  [6, 7],
  [7, 8],
  [5, 9],
  [9, 10],
  [10, 11],
  [11, 12],
  [9, 13],
  [13, 14],
  [14, 15],
  [15, 16],
  [13, 17],
  [17, 18],
  [18, 19],
  [19, 20],
  [0, 17],
];

/** `open_palm` -> `Open palm`. The catalogue supplies proper labels when it has
 *  loaded; this is the fallback so the panel never shows a raw slug. */
function prettify(id: string): string {
  const words = id.replaceAll('_', ' ');
  return words.charAt(0).toUpperCase() + words.slice(1);
}

function CameraPanel() {
  const [available, setAvailable] = useState<boolean | null>(null);
  const [visionAvailable, setVisionAvailable] = useState<boolean>(false);
  const [running, setRunning] = useState(false);
  const [frame, setFrame] = useState<PreviewFrame | null>(null);
  const [visionOn, setVisionOn] = useState(false);
  const [detections, setDetections] = useState<Detection[]>([]);
  const [error, setError] = useState('');

  // Gesture input (Proposal 153). The Rust loop owns recognition; this panel
  // only mirrors its pollable snapshot and announces routed intents.
  const [gesturesAvailable, setGesturesAvailable] = useState(false);
  const [gesturesOn, setGesturesOn] = useState(false);
  const [gesture, setGesture] = useState<GestureSnapshot | null>(null);
  const [catalogue, setCatalogue] = useState<GestureCatalogue | null>(null);
  const [pendingConfirm, setPendingConfirm] = useState<string | null>(null);
  const [gestureError, setGestureError] = useState('');
  const [ask, setAsk] = useState('');
  const [asking, setAsking] = useState(false);
  const [answer, setAnswer] = useState<DeicticAnswer | null>(null);
  const [askError, setAskError] = useState('');

  useEffect(() => {
    let cancelled = false;
    void api.cameraAvailable().then((v) => {
      if (!cancelled) setAvailable(v);
    });
    void api.visionAvailable().then((v) => {
      if (!cancelled) setVisionAvailable(v);
    });
    void api.gesturesAvailable().then((v) => {
      if (cancelled) return;
      setGesturesAvailable(v);
      if (!v) return;
      void api
        .getGestureCatalogue()
        .then((c) => !cancelled && setCatalogue(c))
        .catch(() => {});
    });
    return () => {
      cancelled = true;
    };
  }, []);

  // Poll the preview while running (low rate; the Rust core holds a ring).
  useEffect(() => {
    if (!running) return;
    const id = setInterval(() => {
      void api.getPreviewFrame().then((f) => f && setFrame(f)).catch(() => {});
    }, 200);
    return () => clearInterval(id);
  }, [running]);

  // Poll detections while vision is on (~10 Hz is plenty for the overlay).
  useEffect(() => {
    if (!visionOn) return;
    const id = setInterval(() => {
      void api.getDetections().then(setDetections).catch(() => {});
    }, 100);
    return () => clearInterval(id);
  }, [visionOn]);

  // Poll the gesture snapshot at the same 10 Hz. One `setState` per tick, so
  // the overlay redraws at a steady rate instead of once per camera frame.
  useEffect(() => {
    if (!gesturesOn) return;
    const id = setInterval(() => {
      void api.getGestureState().then(setGesture).catch(() => {});
    }, 100);
    return () => clearInterval(id);
  }, [gesturesOn]);

  // Routed intents. `pending-confirm` means a guarded pose flashed but the
  // deliberate hold never completed, so nothing ran — announce, never execute.
  useEffect(() => {
    if (!gesturesOn) return;
    const pending = [
      onGesturePendingConfirm((intent) => setPendingConfirm(intent.action)),
      onGestureAction(() => setPendingConfirm(null)),
      onGestureError((message) => setGestureError(message)),
    ];
    return () => {
      for (const p of pending) void p.then((unlisten) => unlisten());
    };
  }, [gesturesOn]);

  const start = async () => {
    setError('');
    try {
      await api.startCamera();
      setRunning(true);
    } catch (e) {
      setError(String(e));
    }
  };

  const stop = async () => {
    if (gesturesOn) {
      try {
        await api.stopGestures();
      } catch {
        /* already stopped */
      }
      setGesturesOn(false);
      setGesture(null);
      setPendingConfirm(null);
      setAnswer(null);
      setAskError('');
    }
    if (visionOn) {
      try {
        await api.stopVision();
      } catch {
        /* already stopped */
      }
      setVisionOn(false);
    }
    try {
      await api.stopCamera();
    } catch (e) {
      setError(String(e));
    }
    setRunning(false);
    setFrame(null);
    setDetections([]);
  };

  const toggleVision = async () => {
    setError('');
    if (visionOn) {
      try {
        await api.stopVision();
      } catch (e) {
        setError(String(e));
      }
      setVisionOn(false);
      setDetections([]);
      return;
    }
    try {
      await api.startVision();
      setVisionOn(true);
    } catch (e) {
      setError(String(e));
    }
  };

  const selectTrack = (id: number | null) => {
    if (id == null) return;
    void api.visionSelectTrack(id).catch(() => {});
  };

  const toggleGestures = async () => {
    setGestureError('');
    if (gesturesOn) {
      try {
        await api.stopGestures();
      } catch (e) {
        setGestureError(String(e));
      }
      setGesturesOn(false);
      setGesture(null);
      setPendingConfirm(null);
      setAnswer(null);
      setAskError('');
      return;
    }
    try {
      await api.startGestures();
      setGesturesOn(true);
    } catch (e) {
      setGestureError(String(e));
    }
  };

  const setArming = async (armed: boolean) => {
    try {
      await api.setGestureArming(armed);
      setPendingConfirm(null);
    } catch (e) {
      setGestureError(String(e));
    }
  };

  // Deictic grounding (M5): the gesture supplies the referent, the question
  // supplies the intent. The answer is shown here and never pasted anywhere —
  // "ask your camera" must not be able to write into another app.
  const askCamera = async () => {
    if (!ask.trim() || asking) return;
    setAskError('');
    setAsking(true);
    try {
      setAnswer(await api.askCamera(ask.trim()));
    } catch (e) {
      setAskError(String(e));
      setAnswer(null);
    } finally {
      setAsking(false);
    }
  };

  const gestureLabel = (id: string) =>
    catalogue?.gestures.find((g) => g.id === id)?.label ?? prettify(id);
  const actionLabel = (id: string) =>
    catalogue?.actions.find((a) => a.id === id)?.label ?? prettify(id);

  const dataUri = (() => {
    if (!frame || frame.width === 0 || frame.height === 0) return null;
    const canvas = document.createElement('canvas');
    canvas.width = frame.width;
    canvas.height = frame.height;
    const ctx = canvas.getContext('2d');
    if (!ctx) return null;
    const imgData = ctx.createImageData(frame.width, frame.height);
    const px = frame.width * frame.height;
    for (let p = 0; p < px; p++) {
      imgData.data[p * 4] = frame.rgb[p * 3] ?? 0;
      imgData.data[p * 4 + 1] = frame.rgb[p * 3 + 1] ?? 0;
      imgData.data[p * 4 + 2] = frame.rgb[p * 3 + 2] ?? 0;
      imgData.data[p * 4 + 3] = 255;
    }
    ctx.putImageData(imgData, 0, 0);
    return canvas.toDataURL('image/png');
  })();

  const drawOverlay = (canvas: HTMLCanvasElement | null) => {
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    // The overlay is sized to the displayed preview; boxes are in frame pixel
    // space, so scale by the ratio between frame size and canvas size.
    const cw = canvas.clientWidth || canvas.width;
    const ch = canvas.clientHeight || canvas.height;
    ctx.clearRect(0, 0, cw, ch);
    if (!frame || frame.width === 0) return;
    const sx = cw / frame.width;
    const sy = ch / frame.height;
    for (const d of detections) {
      const x = d.x * sx;
      const y = d.y * sy;
      const w = d.w * sx;
      const h = d.h * sy;
      ctx.strokeStyle = '#22d3ee';
      ctx.lineWidth = 2;
      ctx.strokeRect(x, y, w, h);
      const label = `${d.id != null ? `#${d.id} ` : ''}${d.label} ${(d.confidence * 100).toFixed(0)}%${d.source === 'vlm' ? ' · VLM' : ''}`;
      ctx.fillStyle = '#22d3ee';
      ctx.font = '12px system-ui, sans-serif';
      const th = 16;
      ctx.fillRect(x, Math.max(0, y - th), ctx.measureText(label).width + 8, th);
      ctx.fillStyle = '#0b1120';
      ctx.fillText(label, x + 4, Math.max(th - 3, y - 3));
    }

    // Gesture skeleton (Proposal 153) in the secondary accent so it never reads
    // as a detection box. Landmarks are normalised to the source frame, which
    // shares the preview's aspect ratio.
    if (!gesturesOn) return;
    const points = gesture?.landmarks ?? [];
    if (points.length !== 21) return;
    const px = (i: number) => points[i].x * cw;
    const py = (i: number) => points[i].y * ch;
    ctx.strokeStyle = '#9d7bff';
    ctx.lineWidth = 2;
    ctx.beginPath();
    for (const [a, b] of HAND_LINKS) {
      ctx.moveTo(px(a), py(a));
      ctx.lineTo(px(b), py(b));
    }
    ctx.stroke();
    ctx.fillStyle = '#e8e8f0';
    for (let i = 0; i < 21; i++) {
      ctx.beginPath();
      ctx.arc(px(i), py(i), i === 0 ? 3.5 : 2.5, 0, Math.PI * 2);
      ctx.fill();
    }
  };

  if (available === false) {
    return null; // camera feature not compiled in — hide the panel
  }

  return (
    <section className="card">
      <h2>Camera preview</h2>
      <p className="muted">
        Live webcam preview (no recording). Camera audio transcription uses your webcam's microphone,
        selectable under Settings → Audio.
      </p>
      <div className="btn-row">
        {!running ? (
          <button className="btn" onClick={start}>
            Start camera
          </button>
        ) : (
          <button className="btn ghost danger" onClick={stop}>
            Stop camera
          </button>
        )}
        {running && visionAvailable && (
          <button
            className={visionOn ? 'btn' : 'btn ghost'}
            onClick={toggleVision}
            title="Run local object detection on the preview (opt-in)"
          >
            {visionOn ? 'Stop detection' : 'Detect objects'}
          </button>
        )}
        {running && gesturesAvailable && (
          <button
            className={gesturesOn ? 'btn' : 'btn ghost'}
            onClick={toggleGestures}
            title="Recognise a small set of hand gestures on-device (opt-in)"
          >
            {gesturesOn ? 'Stop gestures' : 'Hand gestures'}
          </button>
        )}
      </div>
      {error && <p className="warn-text">{error}</p>}
      {gestureError && <p className="warn-text">{gestureError}</p>}
      {visionOn && (
        <p className="muted small">
          Tracking {detections.length} object{detections.length === 1 ? '' : 's'} — click a box to
          pin it (keeps its id through brief misses).
        </p>
      )}
      {gesturesOn && gesture && (
        <div className="gesture-status">
          <span className={gesture.armed ? 'badge ok' : 'badge dim'}>
            {gesture.armed ? 'Armed' : 'Disarmed'}
          </span>
          {gesture.gesture ? (
            <span className="gesture-current">
              {gestureLabel(gesture.gesture)}
              <span className="gesture-conf" aria-hidden="true">
                <span
                  className="gesture-conf-fill"
                  style={{ width: `${Math.round(Math.min(1, Math.max(0, gesture.confidence)) * 100)}%` }}
                />
              </span>
              <span className="muted small">{(gesture.confidence * 100).toFixed(0)}%</span>
            </span>
          ) : (
            <span className="muted small">No hand in view</span>
          )}
          {gesture.last_action && (
            <span className="badge dim">Last: {actionLabel(gesture.last_action)}</span>
          )}
          <button
            className="link"
            onClick={() => void setArming(!gesture.armed)}
            title="Arming also happens by holding an open palm to the camera"
          >
            {gesture.armed ? 'Disarm' : 'Arm'}
          </button>
        </div>
      )}
      {pendingConfirm && (
        <p className="gesture-confirm">
          Hold the pose to confirm: {actionLabel(pendingConfirm)}. Nothing has run yet.
        </p>
      )}
      {gesturesOn && catalogue?.deictic_enabled && (
        <div className="ask-camera">
          <div className="btn-row">
            <input
              type="text"
              value={ask}
              aria-label="Ask your camera about what you are pointing at"
              placeholder="Point at something and ask: what is this?"
              onChange={(e) => setAsk(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === 'Enter') void askCamera();
              }}
            />
            <button className="btn" onClick={() => void askCamera()} disabled={asking || !ask.trim()}>
              {asking ? 'Asking…' : 'Ask camera'}
            </button>
          </div>
          {askError && <p className="warn-text">{askError}</p>}
          {answer && (
            <div className="ask-answer">
              <p>{answer.answer}</p>
              <p className="muted small">
                {answer.gesture ? `${gestureLabel(answer.gesture)} · ` : ''}
                crop {answer.region.w}×{answer.region.h} · {answer.elapsed_ms} ms · answered on
                this machine
              </p>
            </div>
          )}
        </div>
      )}
      {gesturesOn && (
        <p className="muted small">
          Frames are classified on this machine and never leave it. Hold an open palm to arm; a
          closed fist disarms. No faces are recognised and no identity is stored.
        </p>
      )}
      {running && (
        <p className="muted small">Previewing{frame ? ` · ${frame.width}×${frame.height}` : ''}</p>
      )}
      {running && dataUri && (
        <div className="camera-frame" style={{ position: 'relative', display: 'inline-block' }}>
          <img src={dataUri} alt="camera preview" className="camera-preview" />
          {(visionOn || gesturesOn) && (
            <canvas
              className={visionOn ? 'vision-overlay' : undefined}
              ref={drawOverlay}
              style={{
                position: 'absolute',
                inset: 0,
                width: '100%',
                height: '100%',
                pointerEvents: detections.length ? 'auto' : 'none',
              }}
              onClick={(e) => {
                if (!frame) return;
                const rect = e.currentTarget.getBoundingClientRect();
                const px = ((e.clientX - rect.left) / rect.width) * frame.width;
                const py = ((e.clientY - rect.top) / rect.height) * frame.height;
                // Pick the smallest box containing the click point.
                let best: Detection | null = null;
                for (const d of detections) {
                  if (
                    px >= d.x &&
                    px <= d.x + d.w &&
                    py >= d.y &&
                    py <= d.y + d.h &&
                    (!best || d.w * d.h < best.w * best.h)
                  ) {
                    best = d;
                  }
                }
                selectTrack(best?.id ?? null);
              }}
            />
          )}
        </div>
      )}
    </section>
  );
}

/** Capture Studio panel (Proposal 175): record screen + voice into a session
 *  folder. The app never encodes video; the folder is assembled on this
 *  machine by `bin/assemble-capture-session.mjs`. */
function CapturePanel() {
  const [available, setAvailable] = useState<boolean | null>(null);
  const [status, setStatus] = useState<CaptureStatus | null>(null);
  const [name, setName] = useState('');
  const [busy, setBusy] = useState(false);
  const [last, setLast] = useState<CaptureSessionSummary | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;
    void api
      .captureAvailable()
      .then((v) => !cancelled && setAvailable(v))
      .catch(() => !cancelled && setAvailable(false));
    void api
      .captureStatus()
      .then((s) => !cancelled && setStatus(s))
      .catch(() => {});
    return () => {
      cancelled = true;
    };
  }, []);

  // Poll while recording so the timer and output folder stay live.
  useEffect(() => {
    if (!status?.running) return;
    const id = setInterval(() => {
      void api.captureStatus().then(setStatus).catch(() => {});
    }, 500);
    return () => clearInterval(id);
  }, [status?.running]);

  const start = async () => {
    setError('');
    setLast(null);
    setBusy(true);
    try {
      setStatus(await api.startCapture(name.trim()));
    } catch (e) {
      setError(String(e));
    } finally {
      setBusy(false);
    }
  };

  const stop = async () => {
    setError('');
    setBusy(true);
    try {
      setLast(await api.stopCapture());
      setStatus(await api.captureStatus());
    } catch (e) {
      setError(String(e));
    } finally {
      setBusy(false);
    }
  };

  if (available === false) {
    return null; // capture feature not compiled in — hide the panel
  }

  const seconds = Math.floor((status?.elapsed_ms ?? 0) / 1000);
  const clock = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(
    seconds % 60,
  ).padStart(2, '0')}`;

  return (
    <section className="card">
      <h2>Record a walkthrough</h2>
      <p className="muted">
        Capture the screen and your voice into a session folder, then assemble it on this machine
        with <code>bin/assemble-capture-session.mjs</code>. Nothing is uploaded, and the app never
        encodes video itself. On-change mode writes frames only when the screen actually changes.
      </p>
      {!status?.running ? (
        <div className="btn-row">
          <input
            className="grow"
            type="text"
            value={name}
            placeholder="Session name (e.g. 03-create-assistant)"
            aria-label="Capture session name"
            onChange={(e) => setName(e.target.value)}
          />
          <button className="btn" disabled={busy} onClick={start}>
            {busy ? 'Starting…' : 'Start recording'}
          </button>
        </div>
      ) : (
        <div className="btn-row">
          <span className="badge warn">● Recording {clock}</span>
          <span className="muted small">{status?.dir}</span>
          <button className="btn ghost danger" disabled={busy} onClick={stop}>
            Stop recording
          </button>
        </div>
      )}
      {error && <p className="warn-text">{error}</p>}
      {last && (
        <>
          <p className="muted">
            Saved {last.frames} frame{last.frames === 1 ? '' : 's'} and{' '}
            {(last.duration_ms / 1000).toFixed(1)} s of audio to <code>{last.dir}</code>.
          </p>
          <pre className="preview">{`node bin/assemble-capture-session.mjs "${last.dir}"`}</pre>
        </>
      )}
    </section>
  );
}

/** Browser-agent panel: dictate/type an instruction, a local model drives a
 *  real browser to carry it out. Gated on the `agent` build feature. */
function BrowserAgentPanel() {
  const [available, setAvailable] = useState<boolean | null>(null);
  const [instruction, setInstruction] = useState('');
  const [busy, setBusy] = useState(false);
  const [snap, setSnap] = useState<{
    running: boolean;
    summary: string | null;
    completed: boolean | null;
    last_error: string | null;
  }>({ running: false, summary: null, completed: null, last_error: null });
  const [pending, setPending] = useState<{ description: string } | null>(null);

  useEffect(() => {
    let cancelled = false;
    void api.agentAvailable().then((v) => {
      if (!cancelled) setAvailable(v);
    });
    return () => {
      cancelled = true;
    };
  }, []);

  // Poll the agent snapshot + any pending approval while a run is in flight.
  useEffect(() => {
    if (!snap.running) return;
    const id = setInterval(() => {
      void api
        .agentStatus()
        .then((s) =>
          setSnap({
            running: s.running,
            summary: s.last?.summary ?? null,
            completed: s.last?.completed ?? null,
            last_error: s.last_error,
          }),
        )
        .catch(() => {});
      void api
        .agentPending()
        .then((p) => setPending(p ? { description: p.description } : null))
        .catch(() => {});
    }, 300);
    return () => clearInterval(id);
  }, [snap.running]);

  const run = async () => {
    const text = instruction.trim();
    if (!text) return;
    setBusy(true);
    setSnap({ running: true, summary: null, completed: null, last_error: null });
    setPending(null);
    try {
      await api.agentRun(text);
    } catch (e) {
      setSnap({ running: false, summary: null, completed: null, last_error: String(e) });
    } finally {
      setBusy(false);
    }
  };

  const respond = async (approve: boolean) => {
    setPending(null);
    await api.agentRespond(approve).catch(() => {});
  };

  if (available === false) {
    return null; // agent feature not compiled in — hide the panel
  }

  return (
    <section className="card">
      <h2>Browser agent</h2>
      <p className="muted">
        Type an instruction (e.g. &ldquo;open example.com and click the login button&rdquo;) and a
        local model will drive a browser to carry it out. Destructive actions pause for
        confirmation when enabled in Settings.
      </p>
      <div className="btn-row">
        <input
          className="grow"
          type="text"
          placeholder="What should the browser do?"
          value={instruction}
          onChange={(e) => setInstruction(e.target.value)}
        />
        <button className="btn" disabled={busy || snap.running} onClick={run}>
          {snap.running ? 'Running…' : 'Run agent'}
        </button>
      </div>
      {snap.running && <p className="muted">Agent is working…</p>}
      {snap.running && (
        <button
          className="btn ghost danger"
          onClick={() => void api.agentStop().catch(() => {})}
        >
          Stop
        </button>
      )}
      {pending && (
        <div className="card warn">
          <p>
            <strong>Confirm action:</strong> {pending.description}
          </p>
          <div className="btn-row">
            <button className="btn" onClick={() => void respond(true)}>
              Approve
            </button>
            <button className="btn ghost danger" onClick={() => void respond(false)}>
              Deny
            </button>
          </div>
        </div>
      )}
      {snap.last_error && <p className="warn-text">{snap.last_error}</p>}
      {snap.summary && (
        <>
          <p className="muted small">
            {snap.completed ? 'Completed:' : 'Stopped:'}
          </p>
          <pre className="preview">{snap.summary}</pre>
        </>
      )}
    </section>
  );
}

/** Memory panel (Proposal 127): ask the corpus — dictations, meetings,
 *  snippets and document pages — and get cited passages back, optionally
 *  answered by the Stage-2 provider. Failure-soft by design: a provider
 *  error still returns passages. */
function MemoryPanel({ enabled }: { enabled: boolean }) {
  const [query, setQuery] = useState('');
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<AskResult | null>(null);
  const [error, setError] = useState<string | null>(null);

  const ask = async () => {
    const q = query.trim();
    if (!q || busy || !enabled) {
      return;
    }
    setBusy(true);
    setError(null);
    try {
      setResult(await api.askMemory(q));
    } catch (e) {
      setError(String(e));
    } finally {
      setBusy(false);
    }
  };

  const copy = (text: string) => {
    void navigator.clipboard.writeText(text);
  };

  return (
    <section className="card">
      <h2>Ask your words</h2>
      <p className="muted">
        {enabled
          ? 'Search everything you have captured — dictations, meetings, screen grabs and documents. Ask a question or type a phrase; matching passages come back cited.'
          : 'Memory is off. Enable it in Settings → Memory to start indexing your captures for search.'}
      </p>
      <div className="row">
        <input
          type="text"
          style={{ flex: 1 }}
          value={query}
          placeholder="What did I say about…?"
          onChange={(e) => setQuery(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === 'Enter') {
              void ask();
            }
          }}
        />
        <button className="btn" disabled={busy || !enabled} onClick={() => void ask()}>
          {busy ? 'Asking…' : 'Ask'}
        </button>
      </div>
      {error && <p className="muted">Error: {error}</p>}
      {result?.answer && <pre className="preview">{result.answer}</pre>}
      {result && result.hits.length === 0 && !result.answer && (
        <p className="muted">No passages found.</p>
      )}
      {result && result.hits.length > 0 && (
        <ul className="hits">
          {result.hits.map((h) => (
            <li key={h.chunk_id} className="hit">
              <span className="row">
                <span className="badge dim">{h.surface}</span>
                <span className="muted">{h.score.toFixed(2)}</span>
                <button className="btn ghost" onClick={() => copy(h.text)}>
                  Copy
                </button>
              </span>
              <p>{h.text}</p>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

export default function Home({ status, dictate, onRefresh }: Props) {
  const [spaChecking, setSpaChecking] = useState(false);
  const [spaCheck, setSpaCheck] = useState<SpaCheck | null>(null);

  const checkSpa = async () => {
    const url = status?.spa_url ?? '';
    if (!url.trim() || spaChecking) {
      return;
    }
    setSpaChecking(true);
    setSpaCheck(null);
    try {
      setSpaCheck(await api.checkSpa(url));
    } catch (e) {
      setSpaCheck({ ok: false, status: null, message: String(e) });
    } finally {
      setSpaChecking(false);
    }
  };

  return (
    <div className="stack">
      <section className="card">
        <h2>Dictation</h2>
        <p className="muted">
          {status?.ptt_mode === 'toggle' ? (
            <>
              Press <strong>{status?.ptt_combo ?? 'the PTT shortcut'}</strong> to start, speak,
              press again to stop — cleaned text pastes into the focused app. Hold{' '}
              <strong>Shift</strong> on stop for raw passthrough.
            </>
          ) : (
            <>
              Hold <strong>{status?.ptt_key ?? 'RAlt'}</strong>, speak, release — cleaned text
              pastes into the focused app. Hold <strong>Shift</strong> on release for raw
              passthrough. Double-tap for hands-free mode, <strong>Esc</strong> cancels.
            </>
          )}
        </p>
        <div className="dictate-state" data-state={dictate.state} role="status" aria-live="polite">
          {dictate.state === 'idle' && 'Idle — hold the PTT key to dictate'}
          {dictate.state === 'recording' &&
            `Listening${dictate.hint ? ` — ${dictate.hint}` : ''}… release to transcribe`}
          {dictate.state === 'processing' && 'Transcribing…'}
          {dictate.state === 'done' && (
            <span className="done">
              Pasted in {dictate.e2e_ms} ms ({dictate.provider})
            </span>
          )}
          {dictate.state === 'error' && `Error: ${dictate.message}`}
          {dictate.state === 'cancelled' && 'Cancelled'}
        </div>
        {dictate.state === 'done' && <pre className="preview">{dictate.text}</pre>}
      </section>

      <MediaPanel />
      <DocumentPanel />
      <CameraPanel />
      <CapturePanel />
      {status?.agent_available && <BrowserAgentPanel />}
      {status?.memory_available && <MemoryPanel enabled={status.memory_enabled} />}

      <section className="card">
        <h2>System</h2>
        <ul className="kv">
          <li>
            <span>Speech engine</span>
            <span className={badge(!!status?.engine)}>
              {status?.engine ?? 'none'} {status?.model ? `· ${status.model}` : ''}
            </span>
          </li>
          <li>
            <span>Polish model</span>
            <span className={badge(!!(status?.polish && !status.polish.startsWith('off')))}>
              {status?.polish || 'off (deterministic only)'}
            </span>
          </li>
          <li>
            <span>NV oOS</span>
            <span className="row">
              <span className={badge(!!status?.spa_configured)}>
                {status?.spa_configured ? status?.spa_url || 'configured' : 'not configured'}
              </span>
              {status?.spa_configured && (
                <button
                  className="btn ghost"
                  disabled={spaChecking}
                  onClick={() => void checkSpa()}
                  title="Probe whether the configured Complete Velocity console answers"
                >
                  {spaChecking ? 'Checking…' : 'Check'}
                </button>
              )}
            </span>
          </li>
          {spaCheck && (
            <li>
              <span>Complete Velocity reachability</span>
              <span className={badge(spaCheck.ok)}>{spaCheck.message}</span>
            </li>
          )}
          <li>
            <span>Microphone</span>
            <span className={badge(!!status?.mic_available)}>
              {status?.mic_available ? 'available' : 'unavailable'}
            </span>
          </li>
          <li>
            <span>System audio (meetings)</span>
            <span className={badge(!!status?.system_audio_available)}>
              {status?.system_audio_available ? 'available' : 'unsupported here'}
            </span>
          </li>
          {status?.vision_available && (
            <li>
              <span>Vision detection</span>
              <span className={badge(!!status?.vision_running)}>
                {status?.vision_running
                  ? `running · ${status?.vision_detector ?? 'detector'}`
                  : 'available (start from Camera preview)'}
              </span>
            </li>
          )}
          {status?.snippet_available && (
            <li>
              <span>Screen OCR</span>
              <span className={badge(!!status?.snippet_hotkey)}>
                {status?.snippet_hotkey
                  ? `${status.snippet_hotkey} · ${status.snippet_engine}`
                  : 'available (no hotkey set)'}
              </span>
            </li>
          )}
          {status?.memory_available && (
            <li>
              <span>Memory</span>
              <span className={badge(status.memory_enabled)}>
                {status.memory_enabled
                  ? `${status.memory_indexed}/${status.memory_chunks} chunks indexed`
                  : 'off (enable in Settings → Memory)'}
              </span>
            </li>
          )}
          <li>
            <span>NV oOS credential</span>
            <span className={badge(!!status?.nvoos_credential_stored)}>
              {status?.nvoos_credential_stored ? 'stored (OS keychain)' : 'not set'}
            </span>
          </li>
          <li>
            <span>OpenAI-compatible key</span>
            <span className={badge(!!status?.openai_key_stored)}>
              {status?.openai_key_stored ? 'stored (OS keychain)' : 'not set'}
            </span>
          </li>
          <li>
            <span>Meeting recording</span>
            <span className={badge(!!status?.meeting_recording)}>
              {status?.meeting_recording ? 'recording…' : 'stopped'}
            </span>
          </li>
        </ul>
        <button className="btn" onClick={onRefresh}>
          Refresh
        </button>
      </section>

      <section className="card">
        <h2>Privacy defaults</h2>
        <p className="muted">
          Push-to-talk only — no always-on listening. Dictation audio lives in a short in-memory
          window and is never written to disk. Meeting recordings are transcribed then deleted
          unless you opt into retention. Screen OCR freezes the screen in memory only — the
          frame is dropped on selection or cancel and never touches disk. Telemetry is
          permanently disabled.
        </p>
      </section>
    </div>
  );
}
