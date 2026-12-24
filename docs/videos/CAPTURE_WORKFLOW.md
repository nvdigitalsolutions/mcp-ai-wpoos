# Capturing your own footage (Capture Studio)

The Playwright pipeline in this folder is for **UI tours that must be
re-recorded every release**. Some content should not be generated at all — it
needs a person talking over a real screen.

This page covers the second path: record with **NV oOS Cognition**, assemble on
the workstation, publish the same way as a generated demo.

Related: [Proposal 175](../project/proposals/175-cognition-capture-studio-proposal.md).

---

## Which path for which video

| Content | Path | Why |
|---|---|---|
| Assistant creation, settings tours, tool manager, chat surfaces | **Playwright** (`bin/capture-demo-video-*.js`) | Changes every release; re-recording must be free. |
| Installing on a real host, buying an API key, third-party consoles | **Capture Studio** | Nothing to automate, and it is where users get stuck. |
| "Why this exists" / trade-offs / opinion | **Capture Studio** | TTS cannot carry judgement. |
| Changelog: "what's new in 1.2.x" | **Capture Studio** (2–3 min, screen + voice) | Faster than scripting a tour for a 90-second update. |
| Anything with a customer's data on screen | **Neither** — stage it first | See the privacy note below. |

A good series mixes them: generate the repetitive screens, record the human
explanation. The assembled MP4s sit side by side in `docs/videos/`.

---

## The contract

Cognition writes a session folder; `bin/assemble-capture-session.mjs` turns it
into an MP4. Nothing is encoded inside the desktop app.

```text
<session>/
  session.json      manifest (nvoos.capture.session/1)
  audio.wav         mono 16-bit PCM @ the mic rate
  frames/           frame-000000.jpg …
  frames.jsonl      one {"file","t_ms"} per line (on-change mode)
```

---

## Record (headless, works today)

The GUI panel is M2. Until it lands, record with the example:

```bash
cd examples/nvoos-dictate
npm install
npm run build                      # required: the Tauri macro embeds dist/

cd src-tauri
cargo run --features capture --example capture_session -- \
  --out ../../../captures/03-create-assistant \
  --seconds 180 \
  --fps 12 \
  --width 1920
```

Flags:

| Flag | Default | Use |
|---|---|---|
| `--out <dir>` | `capture-session` | Name the session after the video (`01-install-first-chat`, …). |
| `--seconds <n>` | 10 | Hard stop. Set it slightly longer than your planned take. |
| `--fps <n>` | 12 | 12 is enough for UI work; 15 if you move the pointer a lot. |
| `--width <n>` | 1920 | Never upscales. 1280 is plenty for a docs embed. |
| `--device <name>` | OS default | Substring match on the device name. |
| `--constant` | off | Write every tick. Use only when timing fidelity matters more than size. |
| `--no-pointer` | off | Disable the synthetic pointer ring. |

macOS uses the existing ScreenCaptureKit sidecar; Linux is unsupported.

---

## Assemble

```bash
node bin/assemble-capture-session.mjs captures/03-create-assistant
```

Output: `captures/03-create-assistant/03-create-assistant.mp4` (H.264 + AAC,
`+faststart`). Options:

```bash
# Publish quality, 1080p, delete the working frames afterwards
node bin/assemble-capture-session.mjs captures/03-create-assistant \
  --out docs/videos/base/create-assistant-self-recorded.mp4 \
  --width 1920 --crf 20 --prune-frames

# Inspect without encoding
node bin/assemble-capture-session.mjs captures/03-create-assistant --dry-run
```

---

## Recording settings that matter

- **1080p max.** 4K gets re-encoded to mush by the platform and makes files
  enormous. Use browser/IDE zoom at 125–150% instead.
- **On-change mode (default).** Static screens cost almost nothing; the
  assembler rebuilds exact hold times from `frames.jsonl`.
- **Say the step, then do it.** One action per sentence. It makes trimming
  trivial and it is the same discipline the narration scripts use.
- **Leave 1 second of stillness before and after each action.** It gives the
  assembler a clean hold and gives a viewer time to follow.
- **Pointer marker on.** GDI capture has no OS cursor; the ring is the only
  pointer the recording will show.
- **Microphone first.** Audio quality decides whether a tutorial reads as
  professional far more than frame rate does.

## Privacy

Recording is explicitly started and explicitly stopped. There is no upload path
in `capture/`. Sessions are written only under the directory you pass. Do not
record customer dashboards or anything under an NDA without staging it first.

---

## After assembly

1. Put the MP4 in `docs/videos/base/` (or `pro/`) beside the generated demos.
2. Add a row to [README.md](README.md#available-videos) with
   `(self-recorded)` in the Script column.
3. Captions: the generated pipeline produces `.srt` from TTS timings. A live
   recording has no segment durations, so captions need the app's own
   transcription (M5 in Proposal 175). Until then, upload the MP4 and let the
   platform auto-caption, or run the transcript through the dictation app and
   paste it as a single cue block.

---

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `screen capture unavailable` | Headless session, or a platform without a capture path | Run on an interactive desktop; Linux is unsupported. |
| No audio in the manifest (`audio: null`) | Mic failed to open; the session continued screen-only | Check the device name with `--device`; on Windows confirm the app has mic access. |
| Video is a slideshow | On-change mode skipped frames because the screen barely changed | Use `--constant`, or move the pointer more deliberately. |
| MP4 is much larger than expected | Constant-rate 1080p | Re-assemble from the still-present frames with `--width 1280` and a higher `--crf`. |
| Assembled length is short | `--seconds` cut the take | Re-record; the session is a hard stop. |
