# Learning Path — NV oOS in Five Videos

This path takes a new site owner from a downloaded plugin to a chat surface that fits their audience. The five videos are short, single-objective microlearning modules meant to be watched in order once and then used as reference: install and activate, connect an AI provider, create an assistant with tools, update safely, and choose where the chat appears. Each module has one narration script, one capture script (or a self-recorded take), and one output video in `docs/videos/base/`.

## Which videos are automated

| Video | Capture method | Why |
| --- | --- | --- |
| 1. Install & first chat | Playwright (`bin/capture-demo-video-install.js`) | The flow is fully deterministic inside the demo stack: Plugins list, Getting Started wizard, page creation, first message. The plugin-directory search screen is deliberately skipped because it needs wordpress.org reachability. |
| 2. API keys & AI providers | Playwright (`bin/capture-demo-video-provider.js`) | A settings form with a masked placeholder key. No real credential is ever on screen. |
| 3. Create & configure an assistant | Playwright (`bin/capture-demo-video-assistant.js`) | The assistant CPT editor is stable and the tool panel is part of the plugin, so the whole flow can be driven headlessly. |
| 4. Update plugin + Pro addon | Playwright for the state capture and verification; Capture Studio for the real upgrade | The demo fixture normally has **no pending update**, so the script renders a caption instead of clicking. To film the actual click, either record a take on a site with a pending version or set `DEMO_CLICK_UPDATE=true` against such a fixture. |
| 5. Chat surfaces | Playwright for shortcode, guest page, and members page; Capture Studio optional for the Elementor segment | Elementor is not guaranteed to be installed in the demo stack. The script treats the widget scene as best effort and never fails; when Elementor is absent, record that segment in Capture Studio on a site that has it. |

## Word counts and runtime

Narration word counts below exclude the `#` header comment lines; the raw `wc -w` figure is in parentheses. Runtime assumes a 120 wpm read of the spoken lines.

| Video | Narration file | Words (spoken) | Runtime target | Runtime at 120 wpm |
| --- | --- | --- | --- | --- |
| 1. Install & first chat | `install-first-chat.txt` | 319 (349 raw) | ~2:45 | ~2:40 |
| 2. API keys & AI providers | `configure-ai-provider.txt` | 145 (168 raw) | ~1:15 | ~1:13 — **under 2 minutes** |
| 3. Create & configure an assistant | `add-assistant-tools.txt` | 161 (187 raw) | ~1:20 | ~1:21 — **under 2 minutes** |
| 4. Update plugin + Pro addon | `update-plugin-safely.txt` | 263 (291 raw) | ~2:00 | ~2:12 |
| 5. Chat surfaces | `chat-surfaces.txt` | 396 (424 raw) | ~3:15 | ~3:18 |

Videos 2 and 3 were authored as short single-task clips and land just over one minute each. That is below the two-minute floor for this path; if you need a uniform 2–5 minute set, pair each with its companion clip (video 2 with the first-message scene, video 3 with the tools-manager clip) rather than padding the narration. The floor holds at any realistic pace: at 140 wpm the same scripts run about 1:00 and 1:07.

Times in the scene tables are planning estimates for the narrated cut. Final segment boundaries come from the `durations.json` manifest that `generate-narration-audio.js` writes; the merge step uses it.

---

## Video 1 — Install & first chat

- **Capture script:** `bin/capture-demo-video-install.js`
- **Narration:** `docs/videos/narration/install-first-chat.txt`
- **Output:** `docs/videos/base/install-first-chat.webm`
- **Runtime target:** ~2:45 · **narration:** 319 spoken words

| # | Time | On screen | Selector / action | Narration cue |
| --- | --- | --- | --- | --- |
| 1 | 0:00–0:03 | Title card | `showIntroCard()` — icon `site` | — |
| 2 | 0:03–0:07 | WordPress login → dashboard | `admin.login()`, `injectCursor()` | "Welcome to NV oOS..." |
| 3 | 0:07–0:18 | Plugins list with the NV oOS row | `tr[data-slug="mcp-ai-wpoos"]`, glide, activate if inactive | "Find NV oOS in the list and click Activate." |
| 4 | 0:18–0:34 | Getting Started checklist | `goToAdminPage('wp-mcp-ai-getting-started')`, slow scroll | "This checklist walks through the remaining setup steps..." |
| 5 | 0:34–0:46 | Pages list | `createTestPage('AI Chat', '[mcp_ai_chat allow_guests="true"]', 'ai-chat-demo-first')` | "Now create the page that will hold the chat." |
| 6 | 0:46–2:18 | Front-end page with the chat | `/?page_id=<id>`, scroll, type and send the first message | "Type a question and send it." |
| 7 | 2:18–2:30 | Chat with no reply | `showOverlay()` — API key caption | "For a real reply, the site needs an AI provider key." |
| 8 | 2:30–2:45 | Outro card | `showOutroCard()` | "That is the whole install path." |

```bash
node bin/capture-demo-video-install.js
OPENAI_API_KEY=... node bin/generate-narration-audio.js install-first-chat
node bin/merge-demo-video.js install-first-chat
node bin/generate-demo-captions.js install-first-chat
```

---

## Video 2 — API keys & AI providers

- **Capture script:** `bin/capture-demo-video-provider.js`
- **Narration:** `docs/videos/narration/configure-ai-provider.txt`
- **Output:** `docs/videos/base/configure-ai-provider.webm`
- **Runtime target:** ~1:15 · **narration:** 145 spoken words

| # | Time | On screen | Selector / action | Narration cue |
| --- | --- | --- | --- | --- |
| 1 | 0:00–0:04 | WordPress login | `admin.login()` | "Welcome to NV oOS..." |
| 2 | 0:04–0:18 | Settings → AI Providers | `goToAdminPage('wp-mcp-ai-dashboard', { tab: 'providers' })` | "Navigate to the plugin settings and open the AI Providers tab." |
| 3 | 0:18–0:28 | Provider selector | `select[name*="provider"]`, `[data-testid="provider-select"]` | "Select your default AI provider." |
| 4 | 0:28–0:42 | OpenAI API key field | `input[name*="openai_api_key"]`, placeholder `sk-proj-●●●` | "Enter your OpenAI API key." |
| 5 | 0:42–0:52 | Model dropdown | `select[name*="default_model"]` | "Choose your preferred model." |
| 6 | 0:52–1:03 | Test Connection button | `button:has-text("Test Connection")` | "Click the Test Connection button..." |
| 7 | 1:03–1:12 | Save button | `input[type="submit"]`, `#submit` | "Save your settings." |
| 8 | 1:12–1:15 | Success notice | `.notice-success`, `.updated` | "That's it. The plugin is now configured..." |

```bash
node bin/capture-demo-video-provider.js
OPENAI_API_KEY=... node bin/generate-narration-audio.js configure-ai-provider
node bin/merge-demo-video.js configure-ai-provider
node bin/generate-demo-captions.js configure-ai-provider
```

---

## Video 3 — Create & configure an assistant

- **Capture script:** `bin/capture-demo-video-assistant.js`
- **Narration:** `docs/videos/narration/add-assistant-tools.txt`
- **Output:** `docs/videos/base/add-assistant-tools.webm`
- **Runtime target:** ~1:20 · **narration:** 161 spoken words

| # | Time | On screen | Selector / action | Narration cue |
| --- | --- | --- | --- | --- |
| 1 | 0:00–0:05 | WordPress login | `admin.login()` | "Welcome to NV oOS..." |
| 2 | 0:05–0:10 | AI Assistants list | `goToPostTypeList('mcp_ai_assistant')` | "First, navigate to AI Assistants in the WordPress admin menu." |
| 3 | 0:10–0:16 | Add New assistant | `goToPostTypeNew('mcp_ai_assistant')` | "Click Add New to open the assistant editor." |
| 4 | 0:16–0:28 | Assistant title | `#title` | "Give your assistant a descriptive name." |
| 5 | 0:28–0:38 | System prompt | `[data-testid="system-prompt"]`, `textarea[name*="system_prompt"]` | "Write a system prompt." |
| 6 | 0:38–0:48 | Model dropdown | `select[name*="model"]` | "Choose a default model." |
| 7 | 0:48–1:08 | Tools tab, search, checkboxes | `SELECTORS.assistant.toolsTab`, `toolSearchInput`, `toolCheckboxes` | "Now let's assign tools." |
| 8 | 1:08–1:16 | Publish + return to list | `#publish`, `goToPostTypeList('mcp_ai_assistant')` | "Click Publish... Return to the Assistants list." |
| 9 | 1:16–1:20 | Outro card | `showOutroCard()` | "That's it. Your AI assistant with tools is ready to use..." |

```bash
node bin/capture-demo-video-assistant.js
OPENAI_API_KEY=... node bin/generate-narration-audio.js add-assistant-tools
node bin/merge-demo-video.js add-assistant-tools
node bin/generate-demo-captions.js add-assistant-tools
```

---

## Video 4 — Update plugin + Pro addon

- **Capture script:** `bin/capture-demo-video-update.js`
- **Narration:** `docs/videos/narration/update-plugin-safely.txt`
- **Output:** `docs/videos/base/update-plugin-safely.webm`
- **Runtime target:** ~2:00 · **narration:** 263 spoken words

| # | Time | On screen | Selector / action | Narration cue |
| --- | --- | --- | --- | --- |
| 1 | 0:00–0:03 | Title card | `showIntroCard()` — icon `dashboard` | — |
| 2 | 0:03–0:07 | WordPress login | `admin.login()`, `injectCursor()` | "Welcome back to NV oOS." |
| 3 | 0:07–0:34 | Settings → General, before | `goToAdminPage('wp-mcp-ai-dashboard', { tab: 'general' })`, slow scroll | "Open the NV oOS settings and visit the General tab." |
| 4 | 0:34–1:02 | Settings → AI Providers, before | `goToAdminPage(..., { tab: 'providers' })`, slow scroll | "This is the state that has to survive." |
| 5 | 1:02–1:18 | Plugins list, NV oOS row | `tr[data-slug="mcp-ai-wpoos"]`, glide cursor | "Find NV oOS in the list and look at the row." |
| 6 | 1:18–1:36 | Update link or caption | `.update-link` / `a[href*="action=upgrade-plugin"]`; else `showOverlay()` | "When a new version is available, an update link appears in that row." |
| 7 | 1:36–1:52 | Settings → General, after | `goToAdminPage(..., { tab: 'general' })` | "Return to the General tab and confirm your settings are still there." |
| 8 | 1:52–2:04 | Settings → AI Providers, after | `goToAdminPage(..., { tab: 'providers' })` | "Confirm the provider and model are unchanged." |
| 9 | 2:04–2:12 | Settings → Tools | `goToAdminPage(..., { tab: 'tools' })` | "Confirm your tool access is what it was." |
| 10 | 2:12–2:20 | Outro card | `showOutroCard()` | "Back up, note the current state, update, and verify." |

The upgrade click only runs when a pending update exists **and** `DEMO_CLICK_UPDATE=true`. Otherwise the scene is the caption plus the narration, which is the normal case for the demo fixture.

```bash
node bin/capture-demo-video-update.js
# Optional, on a fixture with a pending update:
DEMO_CLICK_UPDATE=true node bin/capture-demo-video-update.js

OPENAI_API_KEY=... node bin/generate-narration-audio.js update-plugin-safely
node bin/merge-demo-video.js update-plugin-safely
node bin/generate-demo-captions.js update-plugin-safely
```

---

## Video 5 — Chat surfaces

- **Capture script:** `bin/capture-demo-video-chat-surfaces.js`
- **Narration:** `docs/videos/narration/chat-surfaces.txt`
- **Output:** `docs/videos/base/chat-surfaces.webm`
- **Runtime target:** ~3:15 · **narration:** 396 spoken words

| # | Time | On screen | Selector / action | Narration cue |
| --- | --- | --- | --- | --- |
| 1 | 0:00–0:03 | Title card | `showIntroCard()` — icon `chat` | — |
| 2 | 0:03–0:07 | WordPress login | `admin.login()`, `injectCursor()` | "Welcome back to NV oOS." |
| 3 | 0:07–0:10 | Chapter 1 | `showChapter('1 — One shortcode, one page')` | — |
| 4 | 0:10–0:30 | Pages list with the new page | `createTestPage(..., '[mcp_ai_chat allow_guests="true"]', 'ai-chat-surfaces')`, `#post-<id>` | "Every surface starts with one shortcode." |
| 5 | 0:30–0:33 | Chapter 2 | `showChapter('2 — What a visitor sees')` | — |
| 6 | 0:33–1:20 | Front-end guest page | `/?page_id=<id>`, scroll; `SELECTORS.chat.guestBadge`, `SELECTORS.chat.loginPrompt` | "Guests see it on a public page..." |
| 7 | 1:20–1:23 | Chapter 3 | `showChapter('3 — Members-only variant')` | — |
| 8 | 1:23–2:10 | Members page editor | `createTestPage(..., '[mcp_ai_chat]', 'ai-chat-surfaces-members')`, `post.php?post=<id>&action=edit`, `showOverlay()` | "For a members-only surface, leave the attribute off." |
| 9 | 2:10–2:40 | Elementor editor, widget panel | `/post.php?post=<id>&action=elementor`, `#elementor-panel-elements-search-input` | "If you build with Elementor..." |
| 10 | 2:40–3:18 | Outro card | `showOutroCard()` | "One shortcode, two access levels, and a widget when you want one." |

The Elementor scene is wrapped in a `try`/`catch` and a 10-second `waitForSelector`. When Elementor is not active the script logs it and continues; record that segment separately with Capture Studio if you need it on screen.

```bash
node bin/capture-demo-video-chat-surfaces.js
OPENAI_API_KEY=... node bin/generate-narration-audio.js chat-surfaces
node bin/merge-demo-video.js chat-surfaces
node bin/generate-demo-captions.js chat-surfaces
```

---

## Build commands

Every narrated video uses the same four-step pipeline:

```bash
# 1. Record the visuals (writes docs/videos/base/<video>.webm)
node bin/capture-demo-video-<name>.js

# 2. Synthesize one MP3 per narration line (writes durations.json)
OPENAI_API_KEY=... node bin/generate-narration-audio.js <video-name>

# 3. Mux narration over the recording (writes <video>.mp4)
node bin/merge-demo-video.js <video-name>

# 4. Emit WebVTT + SRT captions from the same timing manifest
node bin/generate-demo-captions.js <video-name>
```

For a self-recorded take from Capture Studio:

```bash
node bin/assemble-capture-session.mjs <session-dir>
```

`<session-dir>` must contain `session.json`, `audio.wav`, and `frames/`, per the `nvoos.capture.session/1` contract. Add `--out clip.mp4` to name the output, `--fps 15 --width 1920` to pin the encode, and `--dry-run` to validate the session without encoding.

## Standards

Each rule below maps to a published guideline rather than to taste.

- **Length — 2–5 minutes.** TechSmith's 2024 Video Viewer Trends Report found more than 30% of viewers prefer three to six minutes ([TechSmith](https://www.techsmith.com/blog/video-length/)). The edX study of 6.9 million video-watching sessions found median engagement plateaus at about six minutes regardless of video length ([summary](https://www.boclips.com/blog/whats-the-optimum-length-for-an-instructional-video-and-why-does-it-matter)). Two to five minutes sits inside both windows with margin.
- **One objective per video.** Rey et al.'s 2019 meta-analysis in *Educational Psychology Review* (56 studies, 88 comparisons) found better retention and transfer when multimedia instruction is segmented into meaningful units instead of delivered continuously ([summary](https://www.visla.us/blog/guides/what-makes-a-good-training-video-best-practices-for-ld-teams/)). Every module here states its objective in the first ten seconds and restates it on the outro card.
- **Pace — deliberately slower than the industry band.** E-learning narration guidance clusters at 130–150 wpm, with 130–145 for dense technical material ([VoiceJungle](https://www.voicejungle.com/elearning-and-training-voiceover/audio-narration-in-elearning/), [Parlixa](https://www.parlixa.com/blog/words-per-minute-voice-over)). The runtime table above is computed at **120 wpm**, which is intentionally below that band: the viewer is reading a WordPress admin screen while listening, not just listening. Treat those runtimes as an upper bound — at 140 wpm the same scripts finish roughly 15% sooner.
- **Captions are required, not optional.** WCAG 2.2 SC 1.2.2 (Captions, Prerecorded) is Level A, the minimum conformance level, and requires synchronized captions for all prerecorded audio in synchronized media ([W3C](https://www.w3.org/WAI/WCAG22/Understanding/captions-prerecorded.html)). `generate-demo-captions.js` emits VTT and SRT from the same `durations.json` that drives the mux, so captions cannot drift from the narration.
- **Show the real UI.** When a step cannot be shown — no pending update, Elementor not installed — say so on screen and in the narration instead of staging a fake state. A tutorial that fakes a screen teaches a screen that does not exist.
- **Record visuals first, narrate after.** The four-step pipeline enforces this: capture, synthesize narration, mux, caption. Narrating while clicking produces hesitation and re-takes. The shooting checklist for a self-recorded take — 1080p cap, one action per sentence, a second of stillness around each action, microphone quality over frame rate — is in [CAPTURE_WORKFLOW.md](CAPTURE_WORKFLOW.md#recording-settings-that-matter).
- **Cut dead time, do not speed up the voice.** Zoom or spotlight small targets; fast, circling cursor motion is the most common reason a tutorial feels hard to follow.
