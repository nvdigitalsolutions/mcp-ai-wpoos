# Proposal 197 — Seamless Onboarding: NV oOS Cloud and Five Setup Blueprints

**Status:** implemented; v2 is the default onboarding
**Date:** 2026-12-11
**Implementation:** `docs/admin-guides/onboarding-v2.md`
**Plugin version:** 1.2.33
**Touches:** `includes/admin/class-wp-mcp-ai-onboarding-wizard.php`,
`assets/js/onboarding-wizard.js`, new onboarding classes under
`includes/admin/`, `tests/test-onboarding-wizard.php`
**Related:** `docs/project/proposals/UI_UX_ONBOARDING_PROPOSAL.md` (implemented
wizard and preset gallery), `docs/project/proposals/015-chat-profile-read-only-mode-implementation-plan.md`,
`docs/project/proposals/197-seamless-onboarding-cloud-blueprints-implementation-plan.md`

> **Implementation status (2026-12-11):** delivered with the six-step flow as
> the default onboarding. New services: Site Profiler, Blueprint registry,
> Recommender, Pricing/Consent, Provider Probe, Cloud Client, OKF Seeder,
> Verifier, and the six-step V2 controller. The admin guide is
> `docs/admin-guides/onboarding-v2.md`. Targeted PHPUnit coverage: 67 tests,
> 518 assertions, all passing in the `oos-wp` Docker environment; PHPCS and
> ESLint are clean. The legacy four-step wizard remains available through the
> `wp_mcp_ai_onboarding_v1` flag as the rollout kill switch.

---

## 1. Executive summary

The current onboarding wizard asks for an API key and lets the user tick
assistant presets. Everything else — embeddings, model roles, memory, toolkit
toggles, security posture, cost controls, integrations, and a first successful
AI action — is still manual. That is the gap between "installed" and "working".

This proposal makes onboarding **outcome-first and near zero-decision**:

1. The user lands on a welcome screen with their site URL already filled in and
   an optional one-sentence goal.
2. The plugin builds a **deterministic Site Brief** (site type, content volume,
   active plugins, commerce signals) and recommends one of **five end-to-end
   Setup Blueprints**.
3. The user chooses **NV oOS Cloud (Pro or Complete)** or **brings their own
   provider key**. One connection action is the only required input.
4. Every plugin-wide pillar is **checked**, **set**, **verified**, and **configured**:
   connection, model capabilities, assistants, memory/knowledge, tools and
   integrations, security, cost, and a first-value action.
5. A **site onboarding OKF knowledge pack** is generated from the Site Brief
   and the selected blueprint, so the user starts with both a knowledge base
   and assistants that can use it.
6. Before any billable call, the user sees an estimated monthly range, sets a
   cap, and explicitly accepts the variable cost.

The existing assistant preset gallery is **kept exactly as it is**. The five
blueprints are a configuration layer above the gallery, not a replacement for
it. Any preset, including addon-registered presets, remains individually
selectable under "Customize assistants".

**Target outcome:** a new install reaches its first useful AI action in under
five minutes, with no settings-page detour and no surprise spend.

---

## 2. The decision: keep the preset gallery, add a blueprint layer

### 2.1 What stays exactly as it is

- The current wizard steps and their behavior:
  - Welcome (`render_step_welcome()`)
  - Provider (`render_step_provider()`, line 471)
  - Presets (`render_step_presets()`, line 939)
  - Finish (`render_step_finish()`, line 1014)
- The preset gallery returned by `get_presets()` (line 1362) and the
  `wp_mcp_ai_onboarding_presets` filter. Existing preset slugs, labels, icons,
  prompts, temperatures, and tool lists are not renamed or removed.
- The seeding behavior in `seed_preset_assistants()` (line 1764), including its
  slug-based idempotency and the `wp_mcp_ai_onboarding_presets_seeded` action.
- The existing options `wp_mcp_ai_onboarding_presets` and
  `wp_mcp_ai_onboarding_complete`, and the provider key handling already
  implemented in `handle_save_provider_step()` (line 1179).

> **Note on the preset count:** the current `get_presets()` array contains nine
> built-in keys, with `knowledge_graph` conditional on graph detection, and the
> filter can add more. The brief refers to ten presets. This proposal therefore
> treats the gallery as an **open, filterable set** and never hard-codes a
> count. If a tenth preset exists in an addon or a newer branch, it is
> preserved and remains selectable.

### 2.2 What is new

| Layer | Purpose |
|---|---|
| **Site Brief** | URL plus optional one-sentence goal. Builds a local, deterministic profile used for recommendation and personalization. No API key required. |
| **Recommendation** | Scores the five blueprints against the Site Brief and shows one recommended setup with a plain-language reason. |
| **Connection mode** | NV oOS Cloud (Pro or Complete) or BYOK. Both validate capabilities, not just the key. |
| **Five Setup Blueprints** | Curated, plugin-wide configurations that reference existing presets and set models, memory, tools, integrations, security, cost, and a first win. |
| **Eight pillars** | A verification framework that checks, sets, verifies, and configures the whole plugin. |
| **OKF knowledge pack** | A generated, validated `site-onboarding` bundle containing the site profile, assistant roster, first-win guide, tool guide, cost and security policy, and troubleshooting. |
| **Cost consent** | Estimate, provider, mode, cap, and an auditable acceptance record before any billable call. |
| **Setup Health** | A persistent dashboard widget showing pillar status, drift, and the next fix. |

### 2.3 Why five blueprints instead of five assistant presets

Assistant presets answer "who is the assistant?". They do not answer "is the
plugin configured to do useful work?". The missing configuration is spread
across provider settings, model roles, embedding settings, toolkit toggles,
integration detection, security profile, and cost controls.

Five blueprints solve that without shrinking user choice:

- They are **bundles**, not replacements. Each references one or more existing
  preset slugs.
- They configure the **whole plugin**, not just assistant posts.
- They give the recommendation engine a meaningful unit to score.
- They keep the ten-preset gallery available for users who want to mix and
  match.

The five blueprints together reference every current core preset slug:
`content_creator`, `seo_research`, `ecommerce`, `customer_support`,
`knowledge_graph` (when available), `general`, `site_admin`, `developer`, and
`media_creative`.

---

## 3. Current state and gaps

### 3.1 What the wizard does today

| Area | Current behavior | Location |
|---|---|---|
| Entry | Welcome notice and wizard page; redirect transient after activation | `render_welcome_notice()`, `render_wizard_page()` |
| Provider | Eight provider tabs; key entry; per-provider "Test Connection" AJAX | `render_step_provider()`, line 471 |
| Provider persistence | Saves keys, enables providers, preserves masked keys | `handle_save_provider_step()`, line 1179 |
| Presets | Multi-select gallery; saves selection; seeds assistant CPTs | `render_step_presets()`, line 939; `seed_preset_assistants()`, line 1764 |
| Completion | Summary screen; stores completion option | `render_step_finish()`, line 1014 |
| Tests | Wizard behavior covered in `tests/test-onboarding-wizard.php` | — |

The wizard is a solid foundation. It already implements the important
WordPress conventions: capability checks, nonces, masked key handling, and
idempotent assistant seeding.

### 3.2 What it does not do

| Gap | Consequence |
|---|---|
| No managed cloud option | Pro and Complete customers still have to obtain and manage provider keys and billing. |
| Connection test is shallow | A key can pass auth but fail tool calling, embeddings, vision, or image generation. |
| Presets seed assistants only | Embeddings, model roles, memory, toolkits, integration flags, security profile, and cost caps remain unset. |
| No plugin-wide verification | The user cannot tell whether the install is actually ready. |
| No cost transparency | Variable provider cost is invisible until the first invoice. |
| No site-aware recommendation | The user must understand the feature set before choosing. |
| No first-value moment | Finishing the wizard does not prove that anything works. |
| No drift detection | A later provider/model/plugin change can silently break the setup. |

---

## 4. Research and industry standards

### 4.1 Time to first value

Onboarding literature consistently measures success by time to first value
(TTFV), not by feature exposure. Strong flows reduce TTFV, lower support load,
and increase the share of signups that become retained accounts [7]. The
practical pattern is to surface a quick win as early as possible and let the
user experience the product's core value before asking for configuration
detail [1].

**Applied:** the recommended blueprint includes a one-click first win, and the
wizard measures activation as the first successful assistant reply or tool call,
whichever happens first.

### 4.2 Progressive disclosure and template-driven setup

Progressive disclosure delays advanced controls until the user has enough
context to need them [3][4]. For AI tools, a documented pattern is to start
with one use case, one template, and one workflow, then unlock more as usage
grows [6]. Feature dumping and calendar-driven tours are explicitly avoided;
pacing should respond to actual behavior [5].

**Applied:** one recommended blueprint is shown first, with four alternatives
behind a single expandable list. Model-role mapping, MCP connections, and
per-toolkit settings live under "Advanced". The full preset gallery stays
available under "Customize assistants" rather than on the first screen.

### 4.3 Connection verification

Developer onboarding guidance recommends giving developers a working key and a
realistic sandbox response early, and validating environment claims rather than
only checking that a key exists [19]. The design implication is that a
"connection test" must test the capabilities the chosen blueprint will use, not
just authentication.

**Applied:** the verifier probes authentication, chat, tool calling, and
embeddings with minimal calls. Expensive modalities (image, speech) are
validated against model metadata and marked "configured, not billed" unless the
user explicitly runs a paid probe.

### 4.4 Managed cloud versus BYOK

Managed inference removes key and billing management from the user; BYOK keeps
the user in control of provider choice and spend. Hosts that cannot complete a
browser redirect need a device-code flow. RFC 8628 defines the OAuth 2.0 Device
Authorization Grant for exactly this case: the device displays a user code and
verification URI, the user approves in a browser, and the device polls for a
token [16].

**Applied:** NV oOS Cloud uses device authorization as the primary flow, with a
paste-key fallback for restricted hosts. BYOK remains a first-class path.
Neither mode is hidden behind the other.

### 4.5 Usage-based pricing transparency

Usage-based pricing guidance is consistent: customers need visibility into what
drives usage, an estimate before committing, and controls that prevent
runaway bills. Stripe describes usage-based pricing as aligning cost with
actual consumption and recommends clear, transparent presentation [8][9]. Zuora
frames the core risk as customers not realizing how much they are using, and
prescribes transparency and mediation [10]. Younium recommends estimated cost
projections so users can plan budgets [11].

**Applied:** every blueprint shows low/typical/high monthly ranges before
activation, the user sets a soft/hard cap, alerts fire at 50/80/100 percent,
and billable calls are blocked at the hard cap. Consent is recorded with the
pricing-catalog version.

### 4.6 WordPress setup-wizard conventions

WordPress itself has an open request for a framework for plugin onboarding
experiences, using WooCommerce, Yoast SEO, and GiveWP as examples of plugins
whose "Configure" link should open an onboarding wizard [12]. WooCommerce
documents a re-openable setup wizard and a task list that persists after
dismissal [13], and its extension UX guidance recommends helpful empty states
and relying on existing plugin UI where possible [14]. WPForms documents a
one-time guided flow on first activation [15]. The existing NV oOS wizard
already follows these conventions; this proposal extends them rather than
replacing them.

**Applied:** the wizard remains re-openable, the setup checklist persists after
completion or dismissal, and the flow uses the existing WordPress admin shell.

### 4.7 Accessibility and secrets

WCAG 2.2 AA is the baseline for focus management, keyboard operation, status
announcements, and contrast [18]. The provider tabs already implement an ARIA
tablist; the new verification UI must announce status changes through a polite
live region and move focus to the step heading on navigation.

OWASP's Secrets Management Cheat Sheet is the reference for key storage,
masking, rotation, and avoiding secrets in logs [17]. The existing masked-key
behavior and `WP_MCP_AI_API_Key_Store` are the foundation.

### 4.8 Research-to-design mapping

| Source principle | Design decision |
|---|---|
| TTFV, quick wins [1][7] | First-win action in the launch step; activation metric |
| Progressive disclosure [3][4][5][6] | One recommendation, advanced settings collapsed, full gallery optional |
| Verify real capabilities [19] | Capability probes, not just auth |
| Device authorization for restricted hosts [16] | Cloud device code plus paste-key fallback |
| Cost estimates and caps [8][9][10][11] | Range estimate, cap, alerts, consent record |
| WP wizard conventions [12][13][14][15] | Re-openable wizard and persistent checklist |
| WCAG 2.2 AA [18] | Focus management, live regions, keyboard support |
| OWASP secrets guidance [17] | Encrypted storage, masking, redaction, rotation |

---

## 5. Design principles

1. **Outcome-first, not feature-first.** Ask what the user wants to accomplish,
   then configure features to achieve it.
2. **One primary decision per screen.** Defaults are pre-selected; advanced
   controls are collapsed.
3. **The URL is the only free-text requirement.** A one-sentence goal is
   optional. Everything else is detected or inferred.
4. **Verify before declaring success.** A pillar is not "configured" until a
   live, safe probe passes, or the user explicitly accepts a warning.
5. **No surprise spend.** Show the cost model and estimated range, require
   acceptance, and enforce a cap.
6. **Idempotent and reversible.** Re-running onboarding must not duplicate
   assistants or overwrite user changes without consent. Every apply has a
   rollback.
7. **Least privilege by default.** Blueprints that operate a site start
   read-only or draft-first; destructive actions still pass the existing gate.
8. **Resumable and skippable.** The user can leave and return; non-critical
   steps can be skipped and completed later from Setup Health.
9. **WordPress-native.** Capability checks, nonces, Settings API where
   appropriate, i18n, escaping, and WPCS.
10. **Accessible.** WCAG 2.2 AA, keyboard operation, focus management, and
    status announcements.

---

## 6. The new onboarding flow

### 6.1 Step 1 — Site Brief: a URL or a sentence

The welcome screen becomes a short brief instead of a feature tour.

**Inputs**

| Field | Required | Behavior |
|---|---|---|
| Site URL | Yes | Pre-filled with `home_url()`. If the user enters a different URL, it is treated as an external profile source and requires consent. |
| Goal | No | Six chips, max two selections: Write content, Sell products, Support customers, Research/knowledge, Run and protect the site, Create visuals. |
| One-sentence description | No | 500 characters. Used for recommendation and assistant naming. |
| Brand voice | No | Professional, Friendly, Bold. Defaults to Professional. |

**What is built without an API key**

The Site Profiler reads only local, already-available data:

- Site name, tagline, locale, timezone, HTTPS, permalink structure.
- Post/page counts, category and tag counts, top categories, recent titles.
- WooCommerce presence, product count, product categories, currency.
- Active integrations: Rank Math, Yoast, Elementor, JetEngine, WPCode,
  Content Graph, Graphify, Pro addon, Complete plugin.
- Assistant count and existing chat surfaces.
- Theme type, memory limit, max execution time.

The result is stored in `wp_mcp_ai_site_profile` with a schema version and a
timestamp. It is deterministic and can be refreshed without side effects.

**The brief becomes knowledge.** The profile is also written into the OKF
knowledge pack as `site/profile`, so every seeded assistant can answer
questions about the site from the first message instead of guessing. No API
key is needed to create this concept.

**External URL handling**

If the user enters a URL that is not the current site:

- Require explicit consent before fetching.
- Use `wp_safe_remote_get` with a 5-second timeout, a 512 KB response limit,
  and a maximum of two redirects.
- Reject non-HTTP(S) schemes, private/reserved IPs, link-local addresses, and
  cloud metadata endpoints.
- Extract only the title, meta description, headings, language, and
  schema.org type. Do not crawl the site or follow links.
- Store the extracted summary, not the raw HTML.

### 6.2 Step 2 — Recommendation: one setup, four alternatives

The recommender scores each blueprint against the Site Brief:

```text
score = goal_match * 3
      + integration_match * 2
      + content_signal * 1
      + commerce_signal * 1
      + knowledge_signal * 1
      + media_signal * 0.5
      + baseline * 0.25
```

The top blueprint is shown as a card:

> **Recommended for Acme Studio: Storefront Growth**
> Because WooCommerce is active, you have 84 products, and you chose
> "Sell products". This sets up product copy, image generation, and shopper
> support.

The other four are listed below with their reasons. The user can switch with
one click. The recommendation is advisory, never a lock-in.

If the site does not have enough signal, the default is **Content and SEO
Engine** because it uses the widest set of core capabilities; the card explains
that it is a general-purpose starting point.

### 6.3 Step 3 — Connection: cloud or key

The user chooses one of two cards:

- **NV oOS Cloud — Pro or Complete.** Sign in with a device code or paste a
  cloud key. No provider key is needed.
- **Use my own provider key.** The existing provider tabs, improved with
  blueprint-aware recommendations and capability probes.

If a local Ollama or LM Studio endpoint is detected, a tertiary inline option
offers "Use local model — no key". This is a sub-option of BYOK, not a third
main path.

### 6.4 Step 4 — Configure and accept cost

Most values are pre-filled from the blueprint and the Site Brief:

- Model roles: primary, fast, vision, embedding, image, speech.
- Assistants and prompts (from the referenced presets).
- Memory and knowledge settings.
- An OKF knowledge pack generated from the profile and blueprint.
- Toolkits and integrations.
- Security profile: read-only, draft-first, or standard.
- Estimated monthly range and cap.

Advanced controls are collapsed. The user can accept the defaults with one
button or expand "Review every setting".

Before activation, the screen shows:

- Who bills whom (provider directly vs NV oOS Cloud).
- What drives usage (messages, images, embeddings, research).
- Low/typical/high monthly estimate.
- The selected cap and alert thresholds.
- A required, unchecked consent checkbox.

### 6.5 Step 5 — Verify: the eight pillars

The wizard runs the verifier and shows a live checklist. Each pillar moves
through `pending → checking → verified | warning | failed | skipped` and shows
a one-line explanation plus a "Fix" link.

Critical pillars must be `verified`, or `warning` with an explicit override,
before the launch button becomes primary. Non-critical failures never trap the
user; they remain on the Setup Health list.

### 6.6 Step 6 — Launch: the first win

The launch screen opens the seeded assistant in chat with a pre-filled starter
prompt tailored to the blueprint. The first win is a real, user-visible action:

| Blueprint | First win |
|---|---|
| Content and SEO Engine | Draft a post outline, body, SEO meta, and featured-image prompt |
| Storefront Growth | Improve one product description and produce an image brief |
| Knowledge and Research Hub | Answer a question grounded in the site's own content, with citations |
| Site Guardian | Run a read-only health, security, and update audit with prioritized fixes |
| Media and Creative Studio | Generate a small brand-consistent visual set with alt text |

Expensive first wins (image generation, deep research) require a confirmation
that states the estimated cost. Read-only first wins run immediately.

### 6.7 Flow diagram

```mermaid
flowchart TD
    A[Welcome and Site Brief] --> B[Site profile]
    B --> C[Recommended blueprint]
    C --> D{Connection mode}
    D -->|Cloud| E[Cloud Pro or Complete]
    D -->|BYOK| F[Provider key]
    D -->|Local| G[Ollama or LM Studio]
    E --> H[Configure defaults and accept cost]
    F --> H
    G --> H
    H --> I[Verify eight pillars]
    I --> J{Critical pillars pass}
    J -->|Yes| K[Launch first win]
    J -->|No| L[Fix and retry]
    L --> I
    K --> M[Done and Setup Health]
```

### 6.8 Canvas, navigation, and layout

- **Focus mode inside wp-admin.** Keep the admin bar available as an escape
  hatch, hide unrelated admin notices and the footer on the wizard screen, and
  suppress third-party banners. Do not use a full-screen takeover that traps
  the user.
- **Width and grid.** Maximum width 1120px. Two columns at 1100px and above:
  a 720px main column and a 320px context rail with a 32px gap. Below 1100px
  the layout is a single column and the rail becomes inline callouts.
- **Header.** 56px tall: NV oOS mark and "Setup", segmented progress with step
  labels, "Step 2 of 6 - about 3 minutes left", and a "Save & exit" text
  button. Completed steps are clickable; future steps are not.
- **Footer.** Sticky action bar on every screen size. Back on the left; one
  primary action on the right; a tertiary "Save & exit" beside it. Never more
  than one primary button.
- **Step header.** Eyebrow, outcome-first H1 at 28/34, one-sentence subcopy at
  14/20, and an optional "Why we ask" disclosure. Focus moves to this heading
  on every step change.
- **Content density.** One decision per screen. Advanced settings stay
  collapsed under "Review every setting". Long explanations use progressive
  disclosure, not walls of text.
- **Context rail.** Shows "What happens next", the current estimate, and a
  short privacy note. On the verification step it becomes the live pillar
  score.

### 6.9 Screen-by-screen UX

**Step 1 - Welcome and Site Brief**

- Hero with a restrained inline illustration, H1 "Let's set up your AI team",
  and the subcopy "Tell us your site. We'll recommend a working setup and check
  every piece."
- URL field with a globe icon, prefilled with the current site, a "This site"
  badge, and the helper "We only read your site's title, content types, and
  active plugins."
- Six goal chips with icons, maximum two selected, fully keyboard-operable.
- Optional 500-character sentence field with a live counter and the label
  "Optional - one sentence about what you want".
- Primary "Analyze my site". Secondary text link "I already know what I want"
  opens the blueprint list directly.
- Trust line: "No provider is contacted until you connect one."
- Loading state: replace the form with a three-row progress list (Reading site,
  Checking content, Detecting plugins) and a skeleton recommendation card. Show
  "Still working" after three seconds and allow "Continue with defaults".

**Step 2 - Recommendation**

```text
+--------------------------------------------------------------+
| NV oOS Setup       Step 2 of 6   ***ooo       Save & exit    |
+-----------------------------------------------+--------------+
| Recommended for Acme Studio                   | Why this?    |
| +-------------------------------------------+ | - Woo active |
| | Storefront Growth          [Recommended]  | | - 84 products|
| | Turn product pages into revenue...        | | - Goal: sell |
| | 2 assistants  Product tools  Cost cap     | |              |
| | Est. $18-$46/mo                           | |              |
| | [ Use this setup ]  [ Compare all five ]  | |              |
| +-------------------------------------------+ |              |
| Other setups                                  |              |
| [Content] [Knowledge] [Guardian] [Media]      |              |
+-----------------------------------------------+--------------+
```

- The recommended card uses an accent left border and a "Recommended for your
  site" badge, followed by the outcome, three reason bullets, included chips
  (assistants, memory, tools, integrations, cost cap), the estimate, and the
  primary action.
- Alternatives appear as a 2x2 grid of selectable cards with radio semantics,
  requirement tags ("WooCommerce", "Pro", "Complete"), and a cost band.
- "Why this recommendation?" lists the signals in plain language.
- "Customize assistants" is an accordion containing the full existing preset
  gallery, grouped into Included, Optional, and All presets. The blueprint's
  presets are pre-checked; changes update the chips and estimate.
- On mobile, the selected summary sticks above the footer.

**Step 3 - Connection**

- Two large choice cards, Cloud and BYOK. The selected card expands in place;
  the page does not jump.
- Cloud: Pro/Complete segmented control; device-code panel with a large
  monospace code, Copy button, primary "Open verification page", optional QR
  code, and a "Waiting for approval" polling status; fallback link "Paste a
  cloud key instead".
- BYOK: provider grid with logos; the selected provider expands a masked key
  field, a docs link, and "Connect and check capabilities"; a per-capability
  checklist appears as results arrive.
- If a local provider is detected, an inline banner offers "Use local model"
  with the endpoint and installed model count.
- Errors render inline under the field, preserve the entered value, and never
  echo the key.

**Step 4 - Configure and accept cost**

- "Your setup" summary card with five groups: Models, Assistants, Memory and
  knowledge, Tools and integrations, Security. Each row has a one-line summary,
  a "Ready" chip, and an Edit link that expands inline.
- An OKF pack card: "Knowledge base: site-onboarding - 11 concepts, validated"
  with Preview and Rebuild actions.
- Cost panel: billing party, usage drivers with icons, a low-typical-high range
  bar, cap input or slider, alert thresholds, an unchecked consent checkbox,
  and a "What changes this estimate?" disclosure. Sticky on desktop, in-flow on
  mobile.
- Primary "Apply setup and verify"; secondary "Save & exit". Recalculate the
  estimate after a change with a short debounce, without a full page reload.

**Step 5 - Verify**

- Header with a progress ring and "5 of 8 verified"; supporting line "Usually
  20-60 seconds."
- Vertical checklist. Each row has a status icon, pillar title, one-line
  result, and a Fix link. Checking rows use a subtle shimmer and announce
  through `aria-live="polite"`.
- A failure expands an inline remediation panel with exact steps and Retry.
  "Skip for now" appears only for non-critical pillars.
- A critical failure produces a sticky callout above the footer; the launch
  action is disabled but never hidden.
- Success uses a restrained check animation, not confetti. "Continue to first
  win" becomes primary.
- "Last checked" time and "Re-run all checks" remain visible.

**Step 6 - Launch**

- H1 "You're ready", followed by summary chips for mode, blueprint, assistants,
  and cap.
- First-win card with the assistant avatar, a prompt preview, and the primary
  "Open assistant" action. Guardian shows "Run a read-only audit"; Media shows
  the estimated cost of the image run.
- Secondary "Go to dashboard". Next-steps checklist: review the cost cap,
  invite a teammate, connect a channel.
- A compact Setup Health preview closes the screen.

**Setup Health widget**

- Score ring, "6 of 8 healthy", the top issue with a Fix link, Re-check, and
  Open setup.
- Compact on the dashboard; the full pillar detail lives in the wizard.
- States: healthy, warning, failed, checking, unknown.

### 6.10 Visual system

Use the existing NV oOS design language and map it to scoped CSS variables. Do
not introduce a new palette or override global WordPress admin styles.

| Token | Use |
|---|---|
| `--nvoos-surface` | Page and card background |
| `--nvoos-surface-alt` | Secondary panels, code blocks |
| `--nvoos-text` | Primary text |
| `--nvoos-text-muted` | Helper and secondary text |
| `--nvoos-accent` | Primary action, selected state |
| `--nvoos-accent-contrast` | Text on accent |
| `--nvoos-success` | Verified state |
| `--nvoos-warning` | Warning state |
| `--nvoos-danger` | Failed state |
| `--nvoos-border` | Card and divider borders |
| `--nvoos-focus` | Focus ring |

- **Typography:** system UI stack; H1 28/34, H2 20/28, body 14/20, small
  12/16. Use sentence case.
- **Spacing:** 4, 8, 12, 16, 24, 32, 48.
- **Radius:** 8px for inputs and chips, 12px for cards, 16px for the main
  canvas panels.
- **Elevation:** one subtle shadow for cards; no heavy drop shadows.
- **Buttons:** one solid accent primary, one outline secondary, text-only
  tertiary. Destructive actions use the danger token and require confirmation.
- **Status chips:** icon plus text plus color; never color alone.
- **Illustrations:** lightweight inline SVG, no external requests. Decorative
  images use empty alt text; meaningful images have concise alt text.
- **WordPress fit:** inherit the admin font size where possible, respect the
  admin color scheme for focus and links, and scope every rule under
  `.wp-mcp-ai-wizard-wrap`.

### 6.11 Component inventory

| Component | Used in | States | Accessibility notes |
|---|---|---|---|
| `WizardShell` | All steps | default, focus mode | Skip link, landmarks, admin bar preserved |
| `StepHeader` | All steps | default, completed | Receives focus on step change |
| `ProgressRail` | Header | current, complete, upcoming | `aria-current="step"`, progressbar semantics |
| `GoalChip` | Site Brief | unselected, selected, disabled | Toggle button, Space/Enter, max-two announcement |
| `SiteBriefForm` | Site Brief | idle, loading, error | Labels, helper text, `aria-describedby` |
| `RecommendationCard` | Recommendation | default, selected | Radio semantics, reason list, one primary action |
| `ChoiceCard` | Connection | default, selected, expanded | Radio or button semantics, visible focus |
| `ProviderGrid` | Connection | idle, checking, success, error | Radio group, per-provider status text |
| `DeviceCodePanel` | Cloud connection | waiting, approved, expired | Copy button with success announcement, no focus trap unless modal |
| `ConfigSummary` | Configure | ready, attention | Edit links expand inline, headings per group |
| `CostPanel` | Configure | idle, updated, over cap | Range text equivalents, consent not pre-checked |
| `PillarRow` | Verify | pending, checking, verified, warning, failed, skipped | Live region, icon plus text, Fix link |
| `FirstWinCard` | Launch | ready, running, done, error | Cost confirmation for billable actions |
| `SetupHealthWidget` | Dashboard | healthy, warning, failed, checking, unknown | Text score, list semantics, no color-only |

### 6.12 States, feedback, and microcopy

| State | UX behavior |
|---|---|
| Loading | Skeleton or progress rows; explain what is happening; show a "Still working" message after three seconds. |
| Empty | Explain what will appear and offer one action; never show a blank card. |
| Partial | Show what succeeded, what is warning, and the next fix; allow continue. |
| Error | Inline, specific, preserves input, includes a retry and a support code. |
| Success | Restrained confirmation, next action, and a link to details. |
| Offline or provider unreachable | Explain the failure, offer retry, BYOK switch, or local provider. |
| Permission denied | Name the capability and the required role; do not loop. |
| Expired token | One-click re-authenticate; keep local settings. |
| Missing plugin or edition | Explain the dependency and offer activate or upgrade. |

**Microcopy rules**

- Second person, outcome-first, no jargon. Say "remembers your site" before
  "vector memory".
- Give reasons, not claims: "Because WooCommerce is active and you chose Sell
  products."
- Errors follow: what happened, why, what to do next. Include an error code for
  support.
- Cost copy always says "estimated", explains what changes it, and states who
  bills whom in the first sentence.
- Buttons use verb plus outcome: "Use this setup", "Connect and check",
  "Apply and verify".
- No dark patterns: no pre-checked consent, no fake urgency, no hidden cap
  control.

### 6.13 Responsive and accessible behavior

- **Breakpoints:** 782px, 960px, 1100px. Single column below 1100px; sticky
  footer below 782px; tap targets at least 44x44px.
- **Keyboard:** visible focus at all times; Enter submits; Space toggles chips;
  arrow keys move within tabs and segmented controls; Escape closes inline
  editors. Do not trap focus except in a true modal.
- **Screen readers:** step heading receives focus on navigation; progress uses
  `role="progressbar"` with `aria-valuenow`; verification uses a polite live
  region; errors are linked with `aria-describedby`; decorative icons are
  hidden.
- **Contrast:** 4.5:1 for body text, 3:1 for large text and UI boundaries;
  status is always icon plus text.
- **Zoom and reflow:** usable at 200 percent zoom and 320px width without
  horizontal scrolling.
- **Motion:** 150-200ms ease-out for expansion, up to 250ms for step changes;
  `prefers-reduced-motion` disables transforms and shimmer.
- **RTL:** logical properties for spacing and alignment; no directional icons
  that imply the wrong flow.

---

## 7. Connection modes

### 7.1 NV oOS Cloud — Pro and Complete

NV oOS Cloud is a managed path for customers who do not want to manage provider
keys. It has two proposed plans. Final entitlements are an open question; this
table is the working model.

| Capability | Cloud Pro | Cloud Complete |
|---|---|---|
| Hosted inference gateway and model routing | Yes | Yes |
| Pro toolkit access | Yes | Yes |
| Complete-only bundles, for example Content Graph AI and Media Studio | No | Yes |
| All five blueprints | Content, Storefront, Knowledge, Guardian, Media | All five, with Complete-only options enabled |
| Usage billing | Metered | Metered |
| Support | Standard | Priority |

**Connection flow**

1. `POST /oauth/device_authorization` returns `device_code`, `user_code`,
   `verification_uri`, `expires_in`, and `interval`.
2. The wizard displays the code and opens the verification URI in a new tab.
3. The plugin polls `POST /oauth/token` with the device code at the advertised
   interval.
4. On success, tokens are stored encrypted; the refresh token is never exposed
   to JavaScript.
5. `GET /v1/entitlements` and `GET /v1/capabilities` are read to populate the
   blueprint and model roles.
6. The wizard continues to configuration and verification.

**Paste-key fallback**

If the host blocks pop-ups, the browser, or outbound polling, the user can paste
a cloud key beginning with `nvoos_cloud_`. The same capability and entitlement
checks run. This is also the path for headless or locked-down environments.

**Scopes**

Request only what is needed:

- `inference:invoke`
- `models:read`
- `usage:read`
- `license:read`
- `config:write` only if cloud-side configuration sync is offered later

**Disconnect**

Disconnect revokes the token, clears cloud credentials, keeps local assistants
and settings, and sets the connection mode to "unconfigured" or "BYOK" as the
user chooses. A revoked or expired token produces a clear re-authenticate
action, not a generic error.

### 7.2 Bring your own key

The existing provider tabs remain. Enhancements:

- Blueprint-aware badges: "Recommended for this setup" or "Needs embeddings".
- Capability probes after a successful auth:
  - Models list or provider metadata.
  - Minimal chat completion (`max_tokens` 1) to prove inference.
  - Tool-calling probe with a trivial function schema.
  - Embedding probe with a single short input.
  - Vision, image, and speech are validated against model metadata and marked
    "configured, not billed" unless the user runs a paid probe.
- Model-role mapping: primary, fast, vision, embedding, image, speech. If one
  provider cannot cover a role, the wizard offers a secondary provider or a
  cloud embedding option.
- Local providers: endpoint reachability, installed models, tool-calling
  support, and context window. If reachable, offer "Use local model".

Keys are stored through the existing encrypted path, displayed masked, never
returned in AJAX responses, and never logged.

### 7.3 Hybrid and local

Hybrid (for example, BYOK chat with cloud embeddings) is supported but hidden
under "Advanced". The default is a single route to reduce cognitive load. Local
providers are offered when detected, because they provide a zero-variable-cost
starting point for evaluation.

### 7.4 Edition and entitlement awareness

The wizard detects the active edition:

- Base plugin (`WP_MCP_AI_BASE_VERSION` or absence of Pro).
- Pro addon active.
- Complete standalone plugin active.

Blueprints and tools that require Pro or Complete are disabled with a clear
reason and an upgrade or activation link. A Cloud Pro or Cloud Complete
entitlement can unlock the corresponding edition; if the edition is entitled
but not installed, the wizard shows an install/activate call to action. The
actual install flow is out of scope for this proposal.

---

## 8. The five setup blueprints

### 8.1 Blueprint schema

```php
array(
    'id'                     => 'storefront_growth',
    'label'                  => 'Storefront Growth',
    'outcome'                => 'Turn product pages into revenue with AI copy, images, and shopper support.',
    'tier'                   => array( 'pro', 'complete' ),
    'presets'                => array( 'ecommerce', 'customer_support' ),
    'optional_presets'       => array( 'media_creative' ),
    'required_capabilities'  => array( 'chat', 'tool_calling', 'vision' ),
    'optional_capabilities'  => array( 'embeddings', 'image_generation' ),
    'integrations'           => array( 'woocommerce' ),
    'memory'                 => 'embeddings_optional',
    'security_profile'       => 'draft_first_writes',
    'model_roles'            => array( /* role => preferred capability */ ),
    'toolkit_toggles'        => array( /* toolkit => enabled */ ),
    'cost_profile'           => 'storefront_growth',
    'first_win'              => array(
        'label'    => 'Improve one product draft',
        'prompt'   => 'Pick one product and produce an improved description, alt text, and a lifestyle image brief.',
        'assistant'=> 'onboarding-ecommerce',
        'billable' => false,
    ),
    'okf'                    => array(
        'bundle'   => 'site-onboarding',
        'concepts' => array( 'site/profile', 'blueprint/overview', 'guides/first-win' ),
    ),
    'verification_focus'     => array( 'connection', 'models', 'assistants', 'tools', 'security', 'cost' ),
)
```

Blueprint definitions are filterable. Prices live in the pricing catalog, not
in the blueprint.

### 8.2 Blueprint 1 — Content and SEO Engine

**Outcome:** publish faster with research, drafting, SEO metadata, internal
links, and images.

- **Presets:** `content_creator`, `seo_research`. Optional: `media_creative`.
- **Plugin-wide configuration:** primary and fast chat models, embedding model
  for related-content and internal links, image model, Rank Math or Yoast
  detection, draft-first publishing, content freshness schedule.
- **Required capabilities:** chat, tool calling. Optional: embeddings, image
  generation.
- **Integrations:** Rank Math or Yoast when active.
- **Security profile:** draft-first writes; publishing requires an explicit
  action.
- **First win:** research a topic from the site's top category, draft an
  outline and body, generate SEO metadata and internal-link suggestions, and
  propose a featured image prompt.
- **Cost band:** low to medium.
- **Verification focus:** embeddings and image model availability, content
  tools registered, draft creation permitted.

### 8.3 Blueprint 2 — Storefront Growth

**Outcome:** better product pages and faster shopper answers.

- **Presets:** `ecommerce`, `customer_support`. Optional: `media_creative`.
- **Plugin-wide configuration:** WooCommerce detection, read-only order access,
  draft-first product creation, product image pipeline, support assistant
  readiness, embeddings for product search.
- **Required capabilities:** chat, tool calling, vision. Optional: embeddings,
  image generation.
- **Integrations:** WooCommerce.
- **Security profile:** draft-first writes; order mutations disabled by
  default; publishing requires confirmation.
- **First win:** pick one existing product, produce an improved description,
  alt text, and a lifestyle image brief. No product is modified.
- **Cost band:** medium.
- **Verification focus:** WooCommerce tools, product read access, image/vision
  metadata, draft-only write policy.

### 8.4 Blueprint 3 — Knowledge and Research Hub

**Outcome:** answers grounded in the site's own content, not model memory.

- **Presets:** `knowledge_graph` when available, `seo_research`, optional
  `general`.
- **Plugin-wide configuration:** embedding model, vector store, semantic
  search, OKF bundle bootstrap, deep research access, citations, memory.
- **Required capabilities:** chat, tool calling, embeddings.
- **Integrations:** Content Graph or Graphify when detected; OKF.
- **Security profile:** read-only by default; graph builds and remote syncs
  require confirmation.
- **First win:** answer "What are the three main topics on this site and how
  are they connected?" with citations to content or graph nodes.
- **Cost band:** medium.
- **Verification focus:** embedding probe, vector store, OKF read, semantic
  search tool, memory store/retrieve.

If no knowledge graph is detected, the blueprint uses content search and
semantic retrieval only, and offers the Content Graph as an optional next step.

### 8.5 Blueprint 4 — Site Guardian

**Outcome:** a safer, healthier site with an assistant that watches operations.

- **Presets:** `site_admin`, `developer`.
- **Plugin-wide configuration:** health and security scans, log review, update
  status, cron inspection, backup status check, cost and usage monitoring,
  audit logging.
- **Required capabilities:** chat, tool calling.
- **Integrations:** detected caching, security, and backup plugins where
  supported.
- **Security profile:** read-only operations by default. Destructive actions
  remain behind the existing destructive-operations gate and require
  confirmation.
- **First win:** run a read-only health, security, and update audit and list
  the top five fixes with severity.
- **Cost band:** low.
- **Verification focus:** security posture scan, read-only profile, logs,
  cron, capability checks.

This is the safest default for a site owner who does not yet know what they
want, because it produces value without writing content or changing commerce
data.

### 8.6 Blueprint 5 — Media and Creative Studio

**Outcome:** on-brand visuals and accessible media without leaving WordPress.

- **Presets:** `media_creative`, optional `content_creator`.
- **Plugin-wide configuration:** image model, vision model, speech model,
  media library optimization, alt text generation, brand style from the Site
  Brief, WebP/AVIF handling.
- **Required capabilities:** chat, tool calling, vision. Optional: image
  generation, speech.
- **Integrations:** media library; Elementor when active.
- **Security profile:** standard; generated files go to the media library
  without overwriting existing attachments.
- **First win:** generate a small visual set for the next post, with alt text
  and size variants. This is billable and requires confirmation.
- **Cost band:** medium to high.
- **Verification focus:** image model metadata, media tools, alt-text tool,
  attachment permissions.

### 8.7 Blueprint-to-preset matrix

| Blueprint | Required presets | Optional presets | Pro or Complete needed |
|---|---|---|---|
| Content and SEO Engine | `content_creator`, `seo_research` | `media_creative` | No |
| Storefront Growth | `ecommerce`, `customer_support` | `media_creative` | WooCommerce |
| Knowledge and Research Hub | `seo_research`; `knowledge_graph` if available | `general` | Content Graph optional |
| Site Guardian | `site_admin`, `developer` | — | No |
| Media and Creative Studio | `media_creative` | `content_creator` | No |

### 8.8 Customize assistants

The recommendation screen includes a collapsed "Customize assistants" section
that exposes the full existing gallery. Presets referenced by the selected
blueprint are pre-checked; the rest are available with their original labels
and descriptions. Selecting or deselecting a preset updates the blueprint's
assistant list without changing the plugin-wide configuration.

This satisfies both requirements:

- The user gets a complete, working setup with one choice.
- The existing preset gallery remains fully available and unchanged.

### 8.9 OKF knowledge pack from day one

**Why a pack, not just assistants.** Assistants without site context fall back
on generic model memory. The existing OKF engine already provides a validated,
file-based knowledge format through `WP_MCP_AI_OKF_Parser`,
`WP_MCP_AI_OKF_Reader`, `WP_MCP_AI_OKF_Writer`,
`WP_MCP_AI_OKF_Bundle_Manager`, and the registered `okf_*` tools. Onboarding
should seed that knowledge base immediately, so the user starts with both a
knowledge base and assistants that can use it.

**One bundle per site.** Default name `site-onboarding`; multisite uses
`site-onboarding-<blog_id>`. The name is filterable. The seeder:

1. Calls `WP_MCP_AI_OKF_Bundle_Manager::bundle_stats()` to detect an existing
   bundle.
2. Creates it with `create_bundle()` when absent; otherwise reuses the existing
   path.
3. Writes concepts with `WP_MCP_AI_OKF_Writer::write_concept()`. Every concept
   includes a `type`, as required by OKF v0.2.
4. Validates the bundle with the OKF validator or reader and records
   conformance.
5. Writes only generated concepts; user-created concepts are untouched.

**Concept set**

| Concept ID | OKF type | Contents |
|---|---|---|
| `site/profile` | `SiteProfile` | Site name, URL, type, language, top categories, product or service counts, detected integrations. No secrets. |
| `blueprint/overview` | `Guide` | Chosen blueprint, outcome, what was configured, and the first win. |
| `blueprint/assistants` | `Reference` | Assistant roster with role, when to use it, tools, and starter prompts. |
| `guides/first-win` | `Guide` | Step-by-step first win for the chosen blueprint. |
| `guides/using-tools` | `Guide` | Tool groups, safety notes, and read-only versus write behavior. |
| `policies/cost` | `Policy` | Billing party, estimate range, cap, and alert thresholds. |
| `policies/security` | `Policy` | Read-only or draft-first profile, destructive-operations gate, and data handling. |
| `reference/models` | `Reference` | Model roles and capability notes. |
| `reference/integrations` | `Reference` | Detected plugins and the capabilities they add. |
| `troubleshooting/common-issues` | `Guide` | Verification failures and their fixes. |
| `changelog/onboarding` | `Note` | Plugin version, blueprint version, and generation timestamp. |

**Frontmatter example**

```yaml
type: Guide
title: First win for Storefront Growth
description: Improve one product description without changing the product.
status: stable
stale_after: 2027-03-11
verified:
  - by: process:onboarding
    at: 2026-12-11T10:00:00Z
tags: [onboarding, storefront, first-win]
```

**Assistant wiring**

At seed time, append a short block to each assistant's system prompt. The
preset definitions themselves remain unchanged; the addendum is applied by the
seeder:

```text
SITE KNOWLEDGE
You have an OKF bundle named "site-onboarding". Before answering questions
about this site's setup, tools, costs, or security policy, use okf_browse on
the bundle index and okf_search or okf_read_concept for the relevant concept.
Cite the concept ID. Never invent setup details that are not in the pack.
```

Add these read tools to every seeded assistant, de-duplicated against the
preset's existing tool list: `okf_browse`, `okf_search`, `okf_read_concept`,
`okf_traverse`, `okf_list_bundles`. Do not add the write tools by default; the
pack is curated by the wizard.

**Safety, freshness, and conflict handling**

- Never write keys, tokens, credential material, account emails, or prompt
  transcripts into the pack.
- Store a hash per generated concept in `wp_mcp_ai_onboarding_okf`. On rebuild,
  rewrite concepts whose generated hash still matches; preserve concepts the
  user edited and report them as user-owned.
- Set `stale_after` to 90 days. The drift check refreshes generated concepts
  when the site profile, blueprint, plugin version, or active integrations
  change.
- Cap the pack at 25 generated concepts, 100 KB per concept, and 1 MB total.
- Validation warnings and broken links appear in Setup Health but do not block
  launch; they never prevent the assistant from starting.

**Rollback**

The default is to keep the knowledge pack because it remains useful. "Remove
this setup" offers a separate confirmation to delete the generated bundle.
User-created concepts are never deleted.

---

## 9. The eight pillars

Each pillar is **checked**, **set**, **verified**, and **configured**. The verbs
are deliberate:

- **Checked:** discover the current state without changing anything.
- **Set:** apply the blueprint's defaults.
- **Verified:** run a safe live probe or a deterministic check.
- **Configured:** persist the state and make it available to the runtime.

### 9.1 States and gating

| State | Meaning |
|---|---|
| `pending` | Not started. |
| `checking` | A probe is running. |
| `verified` | The probe passed. |
| `warning` | Non-critical capability missing or unverified. |
| `failed` | Critical check failed. |
| `skipped` | User chose to defer. |
| `configured` | Settings applied; expensive probe intentionally not run. |

Critical pillars are: connection, models, assistants, security (for any
write-capable blueprint), and cost consent. They must be `verified`, or
`warning` with an explicit override, before launch becomes the primary action. A user may always
finish with "Setup incomplete"; the checklist then persists on the dashboard.

### 9.2 Pillar checks

| Pillar | Checked | Set | Verified | Typical failure and remediation |
|---|---|---|---|---|
| 1. Connection and entitlement | Key or token present; auth round-trip; cloud tier and license | Save encrypted; enable provider; set default; pair site | Models list or auth endpoint; cloud entitlements | Invalid key, expired token, revoked license: re-enter or re-authenticate |
| 2. Model capability and roles | Chat, tool calling, vision, embeddings, image, speech | Map primary, fast, vision, embedding, image, speech roles | Minimal chat, tool-call, and embedding probes; metadata for expensive modalities | Model unavailable, quota, region, no tool calling: choose another model or provider |
| 3. Assistants and prompts | Selected presets exist; assistant CPTs; tool slugs resolve | Create assistants, attach tools, set prompts, temperatures, default assistant | Load each assistant; confirm tools resolve in the registry | Missing tool, slug collision, CPT error: repair or choose a compatible preset |
| 4. Memory and knowledge | Embedding provider, vector store, memory, OKF bundle existence, OKF conformance, concept readability, assistant OKF tool wiring | Enable embeddings, attach vector store, set memory TTL, create or refresh the `site-onboarding` bundle, attach OKF read tools and the prompt addendum | Embed "ping"; store and retrieve a test context; read `site/profile` and `blueprint/overview` through `okf_read_concept`; confirm each seeded assistant has the read tools | No embedding provider, dimension mismatch, vector auth, missing or non-conformant bundle, assistant missing tools: add a provider, rebuild the pack, repair assistant wiring |
| 5. Tools and integrations | Required tools registered; integrations active; toolkit toggles | Enable toolkits, record detected integrations, optional MCP connections | Invoke one read-only tool per required toolkit; check the canonical envelope | Dependency inactive, tool disabled, MCP auth: activate plugin, enable toolkit, reconnect |
| 6. Security and guardrails | Capability profile, read-only mode, destructive gate, URL guard, CORS/CSP, key storage, audit log | Apply blueprint profile; enable audit; restrict CORS | Run security posture scan; confirm a simulated destructive op is blocked; confirm keys are not exposed | Permissive CORS, missing capability, plaintext key: apply recommended fix |
| 7. Cost and operations | Pricing catalog, estimate, consent, cap, alerts, cron, queue | Store consent; set cap; schedule alerts; verify cron | Read back cap; simulate a cost event above cap and confirm it is blocked; confirm cron event | No consent, no cap, cron disabled: complete consent, set cap, enable cron |
| 8. First value | Blueprint quick win | Pre-fill a starter prompt; open the assistant; confirm billable actions | Successful assistant reply or tool call; activation event recorded | Provider or tool error: retry, switch model, open support with diagnostic context |

### 9.3 Persistence and drift

Verification results are stored in `wp_mcp_ai_onboarding_verification`:

```json
{
  "version": 1,
  "blueprint": "storefront_growth",
  "mode": "cloud_complete",
  "checked_at": "2026-12-11T10:00:00Z",
  "pillars": {
    "connection": { "status": "verified", "checked_at": "...", "details": {} },
    "models": { "status": "warning", "message": "Embeddings unavailable; using keyword search" },
    "assistants": { "status": "verified", "details": { "created": [101, 102] } }
  }
}
```

A daily or on-demand drift check re-runs cheap probes when one of these changes:

- Provider key, default model, or cloud token.
- Active plugin set or integration status.
- Assistant configuration hash.
- Pricing catalog version.
- Plugin update.

A drift result updates Setup Health but does not change settings without
consent.

### 9.4 Setup Health widget

The WordPress dashboard widget shows:

- A score: verified pillars divided by applicable pillars.
- The next failing or warning pillar with a one-line fix.
- "Re-check" and "Open wizard" actions.
- "Remind me later" dismissal; it returns after seven days or on drift.

The widget is also linked from the plugin action links and the existing welcome
notice.

---

## 10. Cost transparency and consent

### 10.1 Pricing catalog

The pricing catalog is a filterable, versioned structure:

```php
array(
    'version'   => '2026-12-01',
    'currency'  => 'USD',
    'providers' => array(
        'openai' => array(
            'chat_input_per_million'  => 0.0,
            'chat_output_per_million' => 0.0,
            'image_each'              => 0.0,
            'embedding_per_million'   => 0.0,
        ),
        // Other providers...
    ),
    'cloud' => array(
        'pro'      => array( 'base_monthly' => 0.0, 'metered_markup' => 0.0 ),
        'complete' => array( 'base_monthly' => 0.0, 'metered_markup' => 0.0 ),
    ),
)
```

Values are populated from the provider or cloud API at runtime and cached with
a TTL. The catalog is versioned so a consent record can be audited later.
BYOK estimates are clearly labeled as estimates; cloud prices are authoritative
from the cloud API.

### 10.2 Estimation model

For each blueprint, define expected monthly usage units:

- Chat: messages per month, average input and output tokens.
- Embeddings: documents or tokens per month.
- Images: images per month.
- Research: deep-research runs per month.
- Speech: characters or minutes per month.

```text
estimate = chat_input_tokens * input_rate
         + chat_output_tokens * output_rate
         + embedding_tokens * embedding_rate
         + images * image_rate
         + speech_units * speech_rate
```

Show low, typical, and high ranges using a 0.5x to 1.5x multiplier and explain
the assumptions in plain language. The numbers below are placeholders for the
calculation, not a price quote:

| Driver | Typical monthly units | Illustrative rate |
|---|---|---|
| Content drafting | 20 posts, 1,500 input and 1,200 output tokens each | per-million rates from the catalog |
| Shopper support | 1,000 messages, 500 input and 300 output tokens each | per-million rates from the catalog |
| Embeddings | 2 million tokens | per-million rate from the catalog |
| Images | 100 images | per-image rate from the catalog |
| Deep research | 10 runs | per-run or token-based rate from the catalog |

The user sees a range, not a false precision number:

> Estimated at typical usage: **$12–$38 per month**. Your actual cost depends
> on how often you use the assistants. You can change the cap at any time.

### 10.3 Consent record

Before cloud activation or the first billable BYOK call, store:

```json
{
  "mode": "cloud_complete",
  "provider": "nv-oos-cloud",
  "tier": "complete",
  "blueprint": "content_seo",
  "currency": "USD",
  "estimate_low": 12,
  "estimate_typical": 24,
  "estimate_high": 38,
  "cap_monthly": 40,
  "catalog_version": "2026-12-01",
  "accepted_at": "2026-12-11T10:05:00Z",
  "accepted_by": 1,
  "checkbox_text_version": "1"
}
```

The consent checkbox is never pre-checked. The record is stored for audit and
shown in Settings → Usage. A material change (new provider, new tier, cap
removed, price catalog change above a threshold) requires new consent.

### 10.4 Caps and alerts

- Default cap: enabled, pre-filled with the high end of the typical range,
  editable.
- Soft thresholds: alerts at 50, 80, and 100 percent, using the existing cost
  tracker and WordPress mail.
- Hard cap: block billable calls with a clear error that links to Settings →
  Usage. No silent overage.
- Per-assistant caps are optional and advanced.
- Removing a cap requires an explicit "I understand there is no spending limit"
  confirmation.
- Cap state and alerts are verified as part of pillar 7.

### 10.5 Copy requirements

- State who bills whom in the first sentence.
- Say "estimated" and explain what changes the estimate.
- Never hide the cap control behind an advanced toggle.
- Do not use pre-checked consent or countdown pressure.
- Provide a one-click link to disconnect, cancel, or switch to BYOK.

---

## 11. Architecture

### 11.1 Components

```mermaid
flowchart LR
    W[Onboarding Wizard] --> P[Site Profiler]
    W --> B[Blueprint Registry]
    W --> R[Recommendation Scorer]
    W --> C[Cloud Client]
    W --> K[Provider Key Store]
    W --> V[Verifier]
    W --> $[Pricing and Consent]
    V --> S[Settings and Assistants]
    V --> T[Tool Registry and Integrations]
    V --> Z[Security Classes]
    V --> O[Cost Tracker]
    V --> OKF[OKF Bundle Manager]
    W --> OKF
    C --> API[NV oOS Cloud API]
    K --> PR[AI Providers]
```

### 11.2 New classes

| Class | Responsibility |
|---|---|
| `WP_MCP_AI_Onboarding_Site_Profiler` | Deterministic site signals; optional consented external URL summary; stores `wp_mcp_ai_site_profile`. |
| `WP_MCP_AI_Onboarding_Blueprints` | Five definitions, preset references, toolkit and security profiles, first-win metadata, filters. |
| `WP_MCP_AI_Onboarding_Recommender` | Scoring, reasons, and fallback behavior. |
| `WP_MCP_AI_Onboarding_Verifier` | Pillar registry, probe execution, state transitions, persistence, drift checks. |
| `WP_MCP_AI_Onboarding_Pricing` | Catalog, estimator, consent validation and storage. |
| `WP_MCP_AI_Onboarding_Cloud_Client` | Device authorization, token refresh, entitlements, capabilities, usage estimate, revoke. |
| `WP_MCP_AI_Onboarding_OKF_Seeder` | Creates or refreshes the `site-onboarding` bundle, writes generated concepts, attaches OKF tools and the prompt addendum, validates conformance, and preserves user edits. |

The existing `WP_MCP_AI_Onboarding_Wizard` becomes the controller and renderer
for the new steps. It continues to own the AJAX save step and the existing
preset behavior.

### 11.3 Data model

| Option | Autoload | Purpose |
|---|---|---|
| `wp_mcp_ai_onboarding_state` | No | Step, mode, tier, blueprint, timestamps, skipped steps, schema version. |
| `wp_mcp_ai_site_profile` | No | Deterministic profile plus optional consented external summary. |
| `wp_mcp_ai_onboarding_verification` | No | Per-pillar status, details, timestamps, probe version. |
| `wp_mcp_ai_onboarding_consent` | No | Consent record, catalog version, cap. |
| `wp_mcp_ai_onboarding_seeded` | No | Blueprint, preset key to assistant ID, creation timestamp. |
| `wp_mcp_ai_onboarding_okf` | No | Bundle name, generated concept hashes, user-edited concepts, last build timestamp, OKF version. |
| `wp_mcp_ai_onboarding_presets` | Yes, existing | Existing selected preset slugs. |
| `wp_mcp_ai_onboarding_complete` | Yes, existing | Existing completion flag. |
| `wp_mcp_ai_settings` | Yes, existing | Provider keys and defaults; unchanged. |

Cloud tokens are stored through the existing API key store or an encrypted,
non-autoloaded option. They are never stored in `wp_mcp_ai_settings` in plain
text and never sent back to the browser.

### 11.4 AJAX endpoints

All endpoints use `check_ajax_referer()` and
`current_user_can( 'manage_options' )`, sanitize at entry, and escape at output.

| Action | Purpose |
|---|---|
| `wp_mcp_ai_onboarding_profile` | Build or refresh the Site Brief. |
| `wp_mcp_ai_onboarding_recommend` | Return the scored blueprint list and reasons. |
| `wp_mcp_ai_onboarding_cloud_start` | Start device authorization; return code and URI. |
| `wp_mcp_ai_onboarding_cloud_poll` | Poll for the token; return connected or pending. |
| `wp_mcp_ai_onboarding_cloud_disconnect` | Revoke and clear cloud credentials. |
| `wp_mcp_ai_onboarding_apply_blueprint` | Apply the selected blueprint idempotently. |
| `wp_mcp_ai_onboarding_rollback_blueprint` | Restore the snapshot and trash only seeded assistants. |
| `wp_mcp_ai_onboarding_verify` | Run one pillar or all pillars; return statuses. |
| `wp_mcp_ai_onboarding_okf_rebuild` | Rebuild generated OKF concepts, preserving user-edited concepts. |
| `wp_mcp_ai_onboarding_consent` | Validate and store the cost consent record. |
| Existing `wp_mcp_ai_wizard_save_step` | Extended to accept mode, blueprint, and provider capabilities. |

### 11.5 Cloud API contract v1

The host is configured through `WP_MCP_AI_CLOUD_API_BASE` and a filter. The
final host is an open question; no arbitrary host is accepted from the browser.

| Method and path | Purpose |
|---|---|
| `POST /oauth/device_authorization` | Return device code, user code, verification URI, expiry, interval. |
| `POST /oauth/token` | Exchange the device code; return access and refresh tokens. |
| `GET /v1/me` | Account identity and plan. |
| `GET /v1/entitlements` | Feature flags, limits, edition entitlements. |
| `GET /v1/capabilities` | Models by role, modalities, regions, context windows. |
| `POST /v1/usage/estimate` | Estimate for a blueprint and usage profile. |
| `GET /v1/usage` | Current period usage, cap, and alert state. |
| `POST /v1/revoke` | Revoke the current token. |

Errors use `{ "error": "...", "error_description": "...", "request_id": "..." }`.
The client maps them to actionable messages and never displays raw tokens.

### 11.6 Blueprint apply and rollback

**Apply**

1. Snapshot `wp_mcp_ai_settings`, `wp_mcp_ai_onboarding_presets`, the blueprint
   option, and any toolkit toggles the blueprint will touch.
2. Create assistants through an extended `seed_preset_assistants()` that
   records preset key to post ID in `wp_mcp_ai_onboarding_seeded`.
3. Apply model roles, memory, integration flags, security profile, and cost
   defaults.
4. Run verification.
5. Record the applied blueprint and catalog version.

**Rollback**

- Trash only assistants whose IDs are recorded for this blueprint and whose
  slug starts with `onboarding-`.
- Restore the option snapshot.
- Leave user-created assistants and unrelated settings untouched.
- Clear verification and consent only if the user explicitly chooses "remove
  this setup"; otherwise keep them for audit.

Re-running apply is idempotent: existing assistants with the expected slug are
reused and updated only when the user chooses "Repair" or "Reconfigure".

### 11.7 Hooks and filters

| Hook | Purpose |
|---|---|
| `wp_mcp_ai_onboarding_blueprints` | Add, remove, or modify blueprints. |
| `wp_mcp_ai_onboarding_pricing_catalog` | Override or extend the pricing catalog. |
| `wp_mcp_ai_onboarding_verification_probes` | Register custom pillar probes. |
| `wp_mcp_ai_onboarding_recommendation_scores` | Adjust scoring signals. |
| `wp_mcp_ai_onboarding_cloud_capabilities` | Adjust the cloud capability map. |
| `wp_mcp_ai_onboarding_okf_concepts` | Add or modify generated OKF concepts before they are written. |
| `wp_mcp_ai_onboarding_okf_bundle_name` | Override the default `site-onboarding` bundle name, for example in multisite or agency setups. |
| `wp_mcp_ai_onboarding_consent_required` | Decide whether a specific action requires fresh consent. |
| Existing `wp_mcp_ai_onboarding_presets` | Preset gallery remains unchanged. |
| Existing `wp_mcp_ai_onboarding_presets_seeded` | Fires after seeding, with created IDs. |

### 11.8 Performance

- The deterministic profile is computed in under two seconds on a typical site.
- Probes are batched and run only when the user clicks "Verify" or when a
  drift check is due.
- Probe results are cached with a short TTL and invalidated by key, model,
  plugin, or blueprint changes.
- Expensive probes (image, speech) are skipped by default and marked
  `configured`.
- The wizard assets load only on the wizard screen.

---

## 12. Security and privacy

### 12.1 Threat model

| Threat | Impact | Control |
|---|---|---|
| Key exfiltration | Provider account compromise | Encrypted storage, masked display, no key in AJAX responses, redaction in logs |
| CSRF on onboarding actions | Unauthorized configuration | Nonces on every mutation, capability checks, no state-changing GET |
| OAuth token replay | Cloud account abuse | Device flow, short-lived access tokens, refresh rotation, revoke on disconnect |
| SSRF through external URL | Internal network probing | `wp_safe_remote_get`, scheme allowlist, private/reserved IP rejection, redirect and size limits |
| Cost runaway | Unexpected bill | Consent, default cap, alerts, hard block at cap |
| Privilege escalation | Assistant performs admin actions | Blueprint security profiles, read-only/draft-first defaults, existing destructive-ops gate |
| Secret leakage in diagnostics | Key exposure in support bundles | Redaction of key patterns and bearer tokens |
| Cross-site data leakage on multisite | One site reads another's key | Per-site options, network capability checks, no network-wide key reuse without explicit action |

### 12.2 Controls

- Capability `manage_options` on all onboarding mutations; network admin for
  network-wide actions.
- Nonce verification through `check_ajax_referer()`.
- Sanitize input at entry; escape output at the rendering boundary.
- Cloud base URL is a constant or filter, never a user-supplied value.
- Site Brief external fetch requires consent and obeys the SSRF limits in
  section 6.1.
- No secret is ever logged. The verifier's diagnostic output is redacted.
- Consent and blueprint apply events are written to the audit logger with user,
  timestamp, mode, tier, blueprint, and catalog version.
- The existing read-only profile and destructive-operations gate remain in
  force. A blueprint cannot silently disable them.
- The OKF knowledge pack never contains API keys, cloud tokens, credential
  material, account emails, or prompt transcripts. Generation strips secret
  patterns before writing and records a redaction count.

### 12.3 Site Brief data handling

- Local signals stay in the WordPress database and are not transmitted.
- External URL content is fetched only with consent, summarized, and stored as
  a short summary; raw HTML is discarded.
- Cloud profiling, if offered, is opt-in and covered by the cloud data
  processing terms. It sends the site summary, not post content, unless the
  user explicitly opts in.
- A "Delete profile" action removes `wp_mcp_ai_site_profile` and any derived
  summary.

### 12.4 Multisite

- Each site has its own onboarding state, profile, consent, and credentials.
- Network activation may offer a network-wide cloud connection, but it requires
  `manage_network_options` and explicit confirmation.
- Blueprint apply on one site never creates assistants or changes settings on
  another site.

---

## 13. WordPress standards, i18n, accessibility

- **Capabilities and nonces** on every action; no `nopriv` endpoints.
- **Sanitization and escaping** at the two gates: input at entry, output at
  exit.
- **Settings API** for values that belong in registered settings; dedicated
  options for wizard state.
- **PHP 8.1+ compatibility** and WPCS; new classes follow the existing
  `WP_MCP_AI_` prefix and file naming.
- **i18n:** all strings use the `mcp-ai-wpoos` text domain, with translator
  comments for placeholders; no concatenated translatable strings.
- **Accessibility:** WCAG 2.2 AA. Move focus to the step heading on navigation;
  announce verification status with `aria-live="polite"`; keep the ARIA tablist
  keyboard model; associate errors with `aria-describedby`; do not use color as
  the only status indicator; respect reduced motion.
- **Asset loading:** wizard CSS and JS only on the wizard screen; no global
  admin CSS.
- **Data lifecycle:** uninstall removes onboarding options only if the user
  opted into full data removal; otherwise they remain for audit.

---

## 14. Success metrics

| Metric | Definition | Target |
|---|---|---|
| Activation rate | Installs that reach first successful assistant reply or tool call within 24 hours | 80 percent |
| Time to first value | Median time from wizard start to activation | Under 5 minutes |
| Onboarding completion | Users who reach the launch step | 85 percent |
| Pillar pass rate | Pillars verified after one remediation attempt | 90 percent |
| Blueprint acceptance | Users who accept the recommendation without override | 60 percent |
| 30-day assistant retention | Seeded assistants used at least once in 30 days | 50 percent |
| Cloud conversion | Cloud-connected installs among eligible Pro/Complete users | Tracked, target set after beta |
| Cap adherence | Users who set a cap before first billable call | 95 percent |
| Support load | Tickets tagged onboarding per 100 installs | Down 50 percent |
| OKF grounding | Seeded assistants that call an OKF tool within 7 days | 40 percent |
| Secret leakage | Confirmed secrets in logs, AJAX responses, or OKF concepts | Zero |

Instrumentation uses local aggregate counters and an opt-in telemetry event
stream. No prompt content, post content, or personal data is included. Event
names and properties are documented before rollout.

---

## 15. Rollout and feature flags

| Flag | Default | Purpose |
|---|---|---|
| `wp_mcp_ai_onboarding_v1` | Off | Legacy four-step wizard. Opt-in and rollout kill switch. |
| `wp_mcp_ai_onboarding_v2` | On | Default six-step flow. Setting it false also falls back to v1. |

Rollout:

1. V2 ships as the default onboarding.
2. Internal and staging dogfood with a cloud sandbox and at least two BYOK
   providers.
3. Use the v1 flag per cohort if a regression appears; retain the kill switch
   for one release cycle.

Existing completed installs are not forced through onboarding. They receive a
one-time "What's new" notice with a link to Setup Health. Incomplete installs
keep their saved provider key and preset selection; the new flow resumes from
the equivalent state.

---

## 16. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Cloud API not ready | Medium | High | Ship BYOK and blueprints first; keep cloud behind a flag; paste-key fallback. |
| Cost estimates are inaccurate | Medium | Medium | Show ranges, label as estimates, use live catalog, keep caps and alerts. |
| Probes create unexpected cost | Low | Medium | Minimal tokens, batch, cache, skip expensive modalities, require a click. |
| Site Brief privacy concerns | Medium | High | Local-first, explicit consent for external fetch, delete action, no content upload. |
| Preset renamed or removed | Low | Medium | Blueprint references slugs; missing preset becomes a warning with a fallback. |
| Verification false negatives | Medium | Medium | Warning state, manual override, diagnostics, re-check. |
| Multisite credential leakage | Low | High | Per-site options, network capability, explicit network-wide consent. |
| OAuth blocked by host | Medium | Medium | Device code plus paste-key fallback; clear error copy. |
| Over-configuration and user confusion | Medium | Medium | Defaults, advanced collapsed, rollback, "review every setting" optional. |
| Edition mismatch (Pro/Complete) | Medium | Medium | Edition detection, disabled blueprints with reasons, upgrade or activate CTA. |
| Stale OKF knowledge | Medium | Medium | `stale_after` 90 days, drift check, rebuild action, generated hashes. |
| User OKF edits overwritten | Low | Medium | Hash tracking and user-edited list; never overwrite without "Rebuild knowledge pack". |

---

## 17. Open questions

1. What is the final NV oOS Cloud API host, and who owns the OAuth
   authorization server?
2. What exactly do Cloud Pro and Cloud Complete entitle, and how do they map to
   the Pro addon and Complete plugin editions?
3. What is the default monthly cap, and should a cap be mandatory for cloud?
4. Which pricing sources are authoritative, and how often is the catalog
   refreshed?
5. Is the Site Brief retained locally only, or may it sync to the cloud for
   cross-site recommendations?
6. Should external URL profiling be allowed at all, or only the current site?
7. How should agency and multisite reseller keys work?
8. Which locale and currency rules apply to estimates and tax?
9. Is opt-in telemetry acceptable, and what is the retention period?
10. Should the five blueprints be filterable by third-party addons in v1, or
    after the first release?
11. Should the OKF bundle be named `site-onboarding` per site, or use a
    site-specific suffix on multisite?
12. Should the generated OKF pack be exposed as a browsable knowledge base in
    the chat UI, or only through assistant tools in v1?

---

## 18. Acceptance criteria

- [ ] A new user can complete onboarding with a pre-filled URL, one connection
      action, and default acceptance in under five minutes.
- [ ] The existing preset gallery is unchanged; all current and addon-registered
      presets remain selectable.
- [ ] Five blueprints apply idempotently, reference existing presets, and seed
      no duplicate assistants.
- [ ] Cloud Pro and Cloud Complete connect through device authorization, with a
      working paste-key fallback.
- [ ] BYOK validates chat, tool calling, and embeddings, and reports expensive
      modalities as configured rather than silently failing.
- [ ] All eight pillars are checked, set, verified, and configured, with
      actionable remediation for failures.
- [ ] A `site-onboarding` OKF bundle is created and valid; `site/profile` and
      `blueprint/overview` are readable; seeded assistants receive the OKF read
      tools and the system-prompt addendum.
- [ ] Critical pillar failures block launch unless the user explicitly
      overrides; setup can always be resumed later.
- [ ] Cost estimate, cap, and consent are recorded before any billable call;
      hard caps block usage.
- [ ] Setup Health shows status, next fix, drift, and re-check.
- [ ] Rollback removes only blueprint-seeded assistants and restores the
      snapshot.
- [ ] No secret appears in logs, AJAX responses, or diagnostics.
- [ ] PHPCS, PHPUnit, and JS lint pass; the wizard passes the accessibility
      checklist; all strings are translatable.
- [ ] Feature flags can disable the new flow and restore the existing wizard
      without data loss.

---

## 19. References

1. Product School, "User Onboarding Done Right: Learn From These Examples" —
   <https://productschool.com/blog/product-strategy/user-onboarding>
2. Userpilot, "User Onboarding in 2026" —
   <https://userpilot.com/blog/user-onboarding/>
3. UIUX Designing, "10 User Onboarding Best Practices for 2026" —
   <https://uiuxdesigning.com/user-onboarding-best-practices/>
4. userTourKit, "Progressive disclosure in onboarding" —
   <https://usertourkit.com/blog/progressive-disclosure-onboarding>
5. Intempt, "SaaS Onboarding: Best Practices & Examples" —
   <https://intempt.com/blog/saas-onboarding>
6. Firsto, "AI Tool Post-Launch Strategy: User Onboarding Sequences" —
   <https://firsto.co/blog/ai-tool-post-launch-strategy-user-onboarding-sequence-saas-product-follow-up>
7. 925 Studios, "Boost Conversions: SaaS Onboarding Best Practices 2026" —
   <https://www.925studios.co/blog/saas-onboarding-best-practices>
8. Stripe, "Usage-Based Pricing 101" —
   <https://stripe.com/resources/more/usage-based-pricing-101-what-it-is-and-strategies-to-implement-it>
9. Stripe, "Usage-Based Pricing Strategy for SaaS" —
   <https://stripe.com/resources/more/usage-based-pricing-strategy-for-saas>
10. Zuora, "Usage-Based Pricing: Models, Benefits and Rollout" —
    <https://www.zuora.com/guides/ultimate-guide-to-usage-based-pricing/>
11. Younium, "Usage-Based Pricing: Models, Examples & Best Practices" —
    <https://www.younium.com/blog/usage-based-pricing>
12. WordPress Trac #61040, "Provide a framework for plugin onboarding
    experiences" — <https://core.trac.wordpress.org/ticket/61040>
13. WooCommerce, "Setup Wizard" —
    <https://woocommerce.com/document/woocommerce-setup-wizard/>
14. WooCommerce Developer Docs, "Onboarding" —
    <https://developer.woocommerce.com/docs/extensions/ux-guidelines-extensions/onboarding/>
15. WPForms, "Using the WPForms Setup Wizard" —
    <https://wpforms.com/docs/using-the-wpforms-setup-wizard/>
16. RFC 8628, "OAuth 2.0 Device Authorization Grant" —
    <https://datatracker.ietf.org/doc/html/rfc8628>
17. OWASP, "Secrets Management Cheat Sheet" —
    <https://cheatsheetseries.owasp.org/cheatsheets/Secrets_Management_Cheat_Sheet.html>
18. W3C, "Web Content Accessibility Guidelines 2.2" —
    <https://www.w3.org/TR/WCAG22/>
19. Let's Build, "Building a Developer Portal That Converts: API Docs,
    Sandboxes, and Onboarding Flows" -
    <https://letsbuildsolutions.com/blog/web-engineering/building-a-developer-portal-that-converts-api-docs-sandboxes-and-onboarding-flows/>
20. Open Knowledge Format v0.2 specification -
    <https://github.com/GoogleCloudPlatform/knowledge-catalog/blob/main/okf/SPEC.md>
