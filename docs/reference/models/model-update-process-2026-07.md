# Model Catalog Update Process — July 2026

> **Purpose**: Repeatable checklist for monthly model configuration updates across the NV oOS plugin (base + pro).

## Quick Reference: Files Touched

| # | File | Role |
|---|---|---|
| 1 | `includes/data/model-catalog.json` | **Single source of truth** — all model metadata |
| 2 | `includes/class-wp-mcp-ai-model-catalog-migration.php` | Legacy ID → current ID rewrite map |
| 3 | `includes/class-wp-mcp-ai-model-selector.php` | Auto-routing: light/advanced model selection & fallbacks |
| 4 | `includes/class-wp-mcp-ai-language-model-router.php` | Draft & verification model tier maps (17 providers) |
| 5 | `includes/admin/class-wp-mcp-ai-admin-settings-base.php` | All plugin setting defaults |
| 6 | `includes/admin/class-wp-mcp-ai-admin-settings.php` | `get_default_model()` fallback, hardcoded dropdown fallback |
| 7 | `includes/services/class-wp-mcp-ai-token-budget-service.php` | Context windows, TPM fallbacks, max output tokens, higher-limit suggestions |
| 8 | `includes/class-wp-mcp-ai-cost-calculator.php` | Per-model pricing (USD per 1M tokens) |
| 9 | `includes/class-wp-mcp-ai-usage-tracker.php` | Per-model fallback pricing (per 1K tokens) |
| 10 | `includes/class-wp-mcp-ai-anthropic-client.php` | Static model list, resolve_model default, test connection fallback |
| 11 | `includes/class-wp-mcp-ai-gemini-live-client.php` | `DEFAULT_MODEL` constant |
| 12 | `includes/class-wp-mcp-ai-default-assistants.php` | Pre-built assistant model assignments |
| 13 | `includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php` | Anthropic connection test default model |
| 14 | `includes/admin/sections/class-wp-mcp-ai-section-orchestration.php` | Placeholder text examples |
| 15 | `includes/admin/class-wp-mcp-ai-admin-profession-settings.php` | Placeholder text examples |
| 16 | `includes/admin/class-wp-mcp-ai-admin-team-settings.php` | Placeholder text examples |
| 17 | `includes/class-wp-mcp-ai-model-rate-limits-cct.php` | Meta field description examples |
| 18 | `includes/class-wp-mcp-ai-token-tracking-database.php` | Docblock example models |
| 19 | `includes/cli/class-wp-mcp-ai-cli-assistant-command.php` | Help text examples |
| 20 | `assets/examples/model-config-capability-filtering.php` | Example code model IDs |
| 21 | `addons/pro/includes/tools/extended-cognition/class-wp-mcp-ai-tool-ext-cog-analyze-sensory-input.php` | Tool model enum |
| 22 | `addons/pro/includes/tools/healthcare/imaging/class-wp-mcp-ai-tool-interpret-imaging-study.php` | Tool default models |
| 23 | `addons/pro/includes/tools/orchestration/class-wp-mcp-ai-pro-tool-generate-research-report.php` | Tool default models |
| 24 | `addons/pro/includes/tools/research/class-wp-mcp-ai-tool-research-product.php` | Tool default models |
| 35 | `addons/pro/includes/metaboxes/class-wp-mcp-ai-media-template-metabox-operation.php` | Docs example model |

---

## Process Checklist (Run Monthly)

### Phase 1: Research (Web)

Search each major provider for model changes:

```text
"OpenAI API models deprecated discontinued [MONTH] [YEAR]"
"Anthropic Claude models latest [MONTH] [YEAR] deprecated sunset"
"Google Gemini models latest [MONTH] [YEAR] deprecated"
"DeepSeek API models latest [MONTH] [YEAR]"
```

Key sources:
- OpenAI: `https://developers.openai.com/api/docs/deprecations`
- Anthropic: `https://platform.claude.com/docs/en/about-claude/models/overview`
- Google: `https://blog.google/innovation-and-ai/models-and-research/gemini-models/`
- DeepSeek: `https://api-docs.deepseek.com/quick_start/pricing`

### Phase 2: Update the Catalog (`model-catalog.json`)

This is the **single source of truth**. Every other file derives from this.

**Actions:**
1. Add new models with full metadata (model_name, provider, tpm_limit, rpm_limit, context_window, max_output_tokens, supports_function_calling, supports_vision, cost_per_1k_input_tokens, cost_per_1k_output_tokens, fallback_model, status, sunset_date, notes)
2. Mark deprecated models: `"status": "deprecated"`, set `"sunset_date"`, set `"fallback_model"` to successor
3. Bump `"version"` and `"updated_at"` to current date
4. Validate JSON: `php -r "json_decode(file_get_contents('includes/data/model-catalog.json'), true); echo json_last_error_msg();"`

**Entry template:**
```json
{
  "model_name": "model-id",
  "provider": "openai|anthropic|gemini|deepseek|nvidia|cloudflare|huggingface|ollama|lm_studio|kimi|baseten|digitalocean|openrouter|embedded|webllm|azure",
  "tpm_limit": 0,
  "rpm_limit": 0,
  "tpd_limit": 0,
  "rpd_limit": 0,
  "context_window": 0,
  "max_output_tokens": 0,
  "tier": "free|tier-1|tier-2|paid|local|cloud",
  "supports_streaming": true,
  "supports_function_calling": true,
  "supports_vision": true,
  "cost_per_1k_input_tokens": 0.0,
  "cost_per_1k_output_tokens": 0.0,
  "fallback_model": "model-id-or-empty",
  "status": "active|deprecated|legacy",
  "sunset_date": "YYYY-MM-DD-or-empty",
  "notes": "Human-readable description."
}
```

### Phase 3: Update the Migration Map

**File**: `includes/class-wp-mcp-ai-model-catalog-migration.php`

Add entries in `get_legacy_id_map()` for any newly deprecated models. Map old model IDs → their successors.

**Rule**: Target must exist in the catalog. Never map to a model that isn't in `model-catalog.json`.

### Phase 4: Update Settings Defaults

**File**: `includes/admin/class-wp-mcp-ai-admin-settings-base.php` → `get_default_settings()`

Check these keys:
- `default_model` — Stable OpenAI model (currently `gpt-4.1`)
- `default_gemini_model` — Fast/reliable Gemini (currently `gemini-3.5-flash`)
- `nvidia_model` — Current-gen NIM model (currently `nvidia/nemotron-3-nano-30b-a3b`)
- `cloudflare_model` — Current Workers AI model
- `high_token_fallback_model` — Highest TPM model for emergency fallback (currently `gemini-2.5-flash`)
- `openai_realtime_model` — Latest realtime model (currently `gpt-realtime-2`)
- `gemini_live_model` — Latest Gemini Live model (currently `gemini-3.1-flash-live-preview`)
- `gemini_image_model` — Latest image gen model (currently `gemini-3.1-flash-image`)
- `openai_image_model` — Current image model (currently `gpt-image-1`)

**File**: `includes/admin/class-wp-mcp-ai-admin-settings.php`
- `get_default_model()` fallback: match `default_model` setting
- Hardcoded model dropdown fallback (line ~5319): add any major new models

### Phase 5: Update the Model Selector

**File**: `includes/class-wp-mcp-ai-model-selector.php`

- `get_default_light_model()` — Fast/cheap model for simple tasks (currently `gpt-4.1-mini`, filterable via `wp_mcp_ai_default_light_model`)
- `get_default_advanced_model()` — Capable model for complex tasks (currently `gpt-4.1`, filterable via `wp_mcp_ai_default_advanced_model`)
- `check_tpm_and_suggest_fallback()` — Provider-specific fallback chains for OpenAI, Gemini, Claude
- `get_high_capacity_fallback_model()` — Ultimate fallback (currently `gemini-2.5-flash`)
- Docblock comments referencing specific model names

### Phase 6: Update the Language Model Router

**File**: `includes/class-wp-mcp-ai-language-model-router.php`

- `get_draft_model_for_provider()` — Fast/cheap model per provider (17 entries)
- `get_verification_model_for_provider()` — Most capable model per provider (17 entries)
- Both have a fallback default (`gpt-4.1-nano` / `gpt-4.1`)

### Phase 7: Update Provider Clients

**File**: `includes/class-wp-mcp-ai-anthropic-client.php`
- `list_models()` — Static model list, add new entries at top, label legacy entries
- `resolve_model()` — Default fallback model
- `test_connection()` — Test connection fallback model

**File**: `includes/class-wp-mcp-ai-gemini-live-client.php`
- `DEFAULT_MODEL` constant

### Phase 8: Update Token Budget Service

**File**: `includes/services/class-wp-mcp-ai-token-budget-service.php`

Three arrays to check:
- `$model_limits` — Context window sizes for every model
- `$default_tpm_limits` — TPM fallback limits (Anthropic only; others from CCT)
- `$model_max_output_tokens` — Max output token caps per model
- `get_higher_limit_models()` — Suggested alternatives when TPM exceeded (OpenAI & Gemini arrays)
- `resolve_tiktoken_encoding()` — Remove any non-existent model mappings

### Phase 9: Update Cost Tables

**File**: `includes/class-wp-mcp-ai-cost-calculator.php` (pricing per 1M tokens)
**File**: `includes/class-wp-mcp-ai-usage-tracker.php` → `get_fallback_pricing()` (pricing per 1K tokens)

- Add entries for all new models
- Remove entries for models no longer in API
- Update prices if provider changed pricing
- Remove expired promotional pricing (e.g., DeepSeek V4-Pro promo ended 2026-05-31)

### Phase 10: Update Admin UI References

These are placeholder examples shown in admin forms. Use `sed` for bulk updates:

```bash
sed -i "s/old-model-id/new-model-id/g" \
  includes/admin/class-wp-mcp-ai-admin-profession-settings.php \
  includes/admin/class-wp-mcp-ai-admin-team-settings.php \
  includes/admin/sections/class-wp-mcp-ai-section-orchestration.php \
  includes/cli/class-wp-mcp-ai-cli-assistant-command.php \
  includes/class-wp-mcp-ai-model-rate-limits-cct.php \
  includes/class-wp-mcp-ai-token-tracking-database.php
```

Also check:
- `includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php` — test connection defaults
- `includes/class-wp-mcp-ai-default-assistants.php` — pre-built assistant `'model'` values

### Phase 11: Update Pro Tool Files

Grep for hardcoded model references in `addons/pro/includes/tools/`:

```bash
grep -rn "gpt-4o\|gemini-1.5\|claude-3-haiku\|claude-3-5-sonnet" addons/pro/includes/tools/
```

Common patterns to fix in each tool:
- `get_model()` / `get_research_model()` — default model fallback
- `get_parameters_schema()` — `'enum'` arrays listing models
- Docblock comments / parameter descriptions referencing specific models
- `get_definition()` — model parameter enums

### Phase 12: Update Example Files

- `assets/examples/model-config-capability-filtering.php` — Example model IDs
- `addons/pro/includes/metaboxes/class-wp-mcp-ai-media-template-metabox-operation.php` — Docs

### Phase 13: Validate

```bash
# JSON validity
php -r "json_decode(file_get_contents('includes/data/model-catalog.json'), true); echo json_last_error_msg();"

# PHP syntax on all changed files
php -l includes/class-wp-mcp-ai-model-selector.php
php -l includes/class-wp-mcp-ai-language-model-router.php
php -l includes/class-wp-mcp-ai-anthropic-client.php
php -l includes/class-wp-mcp-ai-cost-calculator.php
php -l includes/class-wp-mcp-ai-usage-tracker.php
php -l includes/services/class-wp-mcp-ai-token-budget-service.php
php -l includes/admin/class-wp-mcp-ai-admin-settings-base.php
php -l includes/admin/class-wp-mcp-ai-admin-settings.php
php -l includes/class-wp-mcp-ai-default-assistants.php
# ... all other changed files

# Git diff review
git --no-pager diff --stat
git --no-pager diff -- includes/ addons/pro/includes/
```

---

## This Month's Changes (July 2026)

### New Models Added to Catalog
| Model | Provider | Notes |
|---|---|---|
| `gpt-5.6` | openai | Latest flagship (July 9, 2026). $5/$30 per 1M. 1.05M context. |
| `claude-sonnet-5` | anthropic | New default Claude (June 30, 2026). $2/$10 intro through Aug 31. |
| `claude-fable-5` | anthropic | Top tier above Opus (June 2026). $10/$50 per 1M. |
| `gpt-4o` | openai | Added as deprecated (was only under Azure). Sunset 2026-06-30. |

### Status Changes
| Model | Old Status | New Status | Reason |
|---|---|---|---|
| `claude-sonnet-4-6` | active | deprecated | Replaced by claude-sonnet-5 (sunset 2026-09-30) |

### Default Changes
| Setting | Old | New |
|---|---|---|
| `default_gemini_model` | `gemini-2.5-flash` | `gemini-3.5-flash` |
| `nvidia_model` | `meta/llama-3.1-8b-instruct` | `nvidia/nemotron-3-nano-30b-a3b` |
| `gemini_live_model` | `gemini-2.5-flash-live` | `gemini-3.1-flash-live-preview` |
| Anthropic `resolve_model()` | `claude-3-5-sonnet-20241022` | `claude-sonnet-5` |

### Pricing Fixes
| Model | Old Price | New Price | Notes |
|---|---|---|---|
| `claude-opus-4-7` input | $15/1M | $5/1M | Was 3x too high |
| `claude-opus-4-6` input | $15/1M | $5/1M | Was 3x too high |
| `claude-opus-4-5` input | $15/1M | $5/1M | Was 3x too high |
| `deepseek-v4-pro` input | $0.435/1M | $1.74/1M | Promo ended May 31 |

### Deletions
- `o4-mini` from cost calculator and token budget encoding map (doesn't exist in API)
- `o4` / `o4-mini` from token budget `$model_limits` array
- `gpt-5.5-mini` from token budget `$model_limits` array (doesn't exist)

### Migration Map Fixes
| Legacy ID | Old Target | New Target |
|---|---|---|
| `gpt-4-vision-preview` | `gpt-4o` | `gpt-4.1` |
| `chatgpt-4o-latest` | `gpt-4o` | `gpt-4.1` |
| `o1` / `o1-mini` / `o1-preview` | `o4-mini` | `o3-mini` |
| `claude-mythos-preview` | `claude-opus-4-7` | `claude-opus-4-8` |
| `imagen-3` | `imagen-4` | `gemini-3.1-flash-image` |

---

## This Month's Changes (September 2026)

### New Models Added to Catalog
| Model | Provider | Notes |
|---|---|---|
| `gpt-6-astra` | openai | Next-gen flagship, limited preview (Sept 3, 2026). $10/$50 per 1M, 1M ctx, computer use. |
| `gpt-5.6-sol` | openai | GPT-5.6 flagship tier. $4/$20 promo through Nov 21, 2026 (standard $5/$30). |
| `gpt-5.6-terra` | openai | Balanced tier. $2/$12. Replacement for gpt-3.5-turbo-instruct/babbage/davinci (Sept 28). |
| `gpt-5.6-luna` | openai | Cost tier. $0.20/$1.20 after July 30 80% cut. |
| `gpt-image-2` | openai | Token-based image model replacing the gpt-image-1 family (retires Oct 23 / Dec 1). |
| `claude-opus-5` | anthropic | New default flagship (July 24, 2026). $5/$25, 1M ctx, 128K out. |
| `claude-fable-5.1` | anthropic | Top tier (Sept 1, 2026). $10/$50; cache reads cut 75% to $0.25. |
| `claude-mythos-5` | anthropic | Invitation-gated top tier (restored July 1). Successor of claude-mythos-preview. |
| `gemini-3.8-flash` | gemini | Third Flash in six weeks (Sept 2, 2026). $0.75/$3.75 intro through Dec 31. |
| `gemini-3.7-flash` | gemini | Workhorse Flash targeting coding/agents. $0.75/$3.75 intro through Dec 31. |
| `gemini-3.6-flash` | gemini | GA July 21, 2026. New default Gemini model. $0.75/$3.75 intro through Dec 31. |
| `gemini-3.5-flash-lite` | gemini | GA July 21, 2026. $0.30/$2.50 per 1M. |
| `gemini-3.1-flash-image-preview` | gemini | Migration target for gemini-2.5-flash-image (shutdown Oct 2, 2026). |
| `deepseek-v4-flash-vision-exp` | deepseek | Experimental vision V4 Flash (Aug 21, 2026). Images billed as input tokens. |
| `kimi-k3` | kimi | 2.8T MoE flagship (July 16, 2026), open weights, 1M ctx. $3/$15 per 1M. |
| `kimi-k2.7-code` | kimi | June 2026 code model; referenced by the admin Kimi default before K3. |

### Status Changes / Removals
| Model | Change | Reason |
|---|---|---|
| `gemini-3.1-flash` | Removed | Sunset 2026-09-01 passed. |
| `imagen-4` | Removed | Shut down Aug 17, 2026. |
| `deepseek-chat` / `deepseek-reasoner` / `deepseek-coder` | Removed | Retired from the DeepSeek API on July 24, 2026. |
| `gemini-2.5-flash-image` | Sunset set to 2026-10-02 | Google shutdown date; fallback now points at the preview endpoint. |
| `claude-sonnet-4-6` | Sunset cleared | Anthropic publishes retirement floors into 2027; the Sept-30 date was wrong. |

### Default Changes
| Setting | Old | New |
|---|---|---|
| `default_gemini_model` | `gemini-3.5-flash` | `gemini-3.6-flash` |
| `openai_image_model` | `gpt-image-1` | `gpt-image-2` |
| Kimi `DEFAULT_MODEL` / section default | `kimi-k2.6` / `kimi-k2.7-code` | `kimi-k3` |
| Router verification: anthropic | `claude-opus-4-8` | `claude-opus-5` |
| Router verification: deepseek | `deepseek-reasoner` | `deepseek-v4-pro` |
| Router verification: kimi | `moonshot-v1-128k` | `kimi-k3` |
| Router verification: gemini | `gemini-2.5-pro` | `gemini-3.1-pro` |
| OpenAI image tool `DEFAULT_MODEL` | `gpt-image-1` | `gpt-image-2` |
| DeepSeek research-tool fallbacks (pro ×9 + deep-research) | `deepseek-chat` | `deepseek-v4-flash` |

### Pricing Fixes
| Model | Old | New | Notes |
|---|---|---|---|
| `deepseek-v4-flash` input | $0.014/1M | $0.14/1M | Catalog entry was 10x too low. |
| `deepseek-v4-pro` | $1.74/$3.48 | $0.435/$0.87 | Official pricing per DeepSeek's pricing page (Aug 2026). |
| `gemini-2.5-flash` (usage tracker) | $0.075/$0.30 | $0.30/$2.50 | Tracker was 10x off; aligned with catalog. |
| `claude-opus-4-5/4-6/4-7` input | $15/1M | $5/1M | July fix finally applied in the cost calculator. |

### Migration Map Fixes
| Legacy ID | Old Target | New Target |
|---|---|---|
| `claude-mythos-preview` | `claude-opus-4-8` | `claude-mythos-5` |
| `gemini-3.1-flash` | — | `gemini-3.5-flash` |
| `imagen-4` | — | `gemini-3.1-flash-image` |
| `deepseek-reasoner` / `deepseek-coder` | `deepseek-v4-flash` | `deepseek-v4-pro` |

---

## This Month's Changes (September 10, 2026 — DeepSeek V4.1 Flash refresh)

Triggered by DeepSeek's V4.1 Flash release (2026-09-10): new-architecture flagship
with native multimodal vision, V4 Flash / V4 Flash Vision retired, V4 Pro routing
to V4.1 Flash from 2026-09-14. Sources: https://api-docs.deepseek.com/updates/ and
https://api-docs.deepseek.com/quick_start/pricing/ (fetched 2026-09-10); cross-checked
with CellCog's release tracker (yuan figures: cache hit 0.02 / cache miss 1.00 /
output 4.00 off-peak, peak 2×).

### Correction (September 12, 2026) — V4 Pro stays servable

DeepSeek's 2026-09-10 changelog (the same update that shipped V4.1 Flash) also
announced: "we have decided to continue providing API services for DeepSeek V4
Pro after September 14, 2026, with the billing method remaining unchanged. We
will provide further notice should there be any changes."

The `deepseek-v4-pro` catalog entry is therefore **active** again: no
`sunset_date`, no `fallback_model` rewrite, and the migration map continues to
leave stored `deepseek-v4-pro` references untouched. Admin copy, dropdown
labels, cost-table comments, and the model-config test message were updated to
match. The `deepseek-flash` defaults set by this run are unchanged (V4.1 Flash
remains the recommended default).

### New Models Added to Catalog
| Model | Provider | Notes |
|---|---|---|
| `deepseek-flash` | deepseek | V4.1 Flash flagship (Sept 10, 2026). Native vision, 1M ctx, 384K out. Off-peak $0.15/$0.60 per 1M (cache miss; cache hit $0.003); peak 2× (Mon–Fri 01:00–04:00 + 06:00–10:00 UTC). Canonical id: `deepseek-flash`. |

### Status Changes / Removals
| Model | Change | Reason |
|---|---|---|
| `deepseek-v4-flash` | Removed | Retired 2026-09-10 — id now routes to V4.1 Flash and bills at Flash prices. |
| `deepseek-v4-flash-vision-exp` | Removed | Retired 2026-09-10 — id now routes to V4.1 Flash. |
| `deepseek-v4-pro` | ~~Deprecated, sunset 2026-09-14~~ → **Active** (reverted 2026-09-12) | DeepSeek announced continuation past 2026-09-14 with unchanged billing — see the correction note above. |

### Default Changes
| Setting | Old | New |
|---|---|---|
| DeepSeek client `DEFAULT_MODEL` | `deepseek-v4-flash` | `deepseek-flash` |
| DeepSeek section default / diagnostics fallbacks | `deepseek-v4-flash` | `deepseek-flash` |
| Router draft: deepseek | `deepseek-v4-flash` | `deepseek-flash` |
| Router verification: deepseek | `deepseek-v4-pro` | `deepseek-flash` |
| Model-service fallback map (stable/latest/budget) | `deepseek-v4-flash` / `deepseek-v4-pro` | `deepseek-flash` |
| Blueprint installer fallback: deepseek | `deepseek-v4-pro` | `deepseek-flash` |
| Research-tool fallbacks (pro ×10 + deep-research) | `deepseek-v4-flash` | `deepseek-flash` |

### Pricing Fixes
| Model | Old | New | Notes |
|---|---|---|---|
| `deepseek-v4-pro` | $0.435/$0.87 | $0.66/$1.98 | Current pricing page (off-peak cache miss; peak 2×). |
| `deepseek-v4-flash` | $0.14/$0.28 | $0.15/$0.60 | Retired id — billed at V4.1 Flash prices. |

### New: Peak/Off-Peak Pricing Support
`WP_MCP_AI_Cost_Calculator` now models DeepSeek's peak/off-peak billing
(peak = Mon–Fri 01:00–04:00 + 06:00–10:00 UTC, all other hours off-peak at half price):

- New additive keys on pricing entries: `peak_input`, `peak_output` (+ optional
  `peak_cached_input`).
- New `PEAK_WINDOWS` const holds the per-provider UTC schedule.
- New methods: `is_peak_time()`, `get_model_pricing_at()`, `calculate_cost_at()`
  (timestamp injectable for deterministic tests).
- Legacy `calculate_cost()` / `get_model_pricing()` are unchanged and stay
  time-independent on the canonical off-peak rates — no caller or test breakage.
- The usage tracker's per-1K table mirrors the peak keys
  (`peak_input_cost_per_1k` / `peak_output_cost_per_1k`); wiring a tracker-side
  `calculate_cost_at()` is a follow-up.

### Migration Map Fixes
| Legacy ID | Old Target | New Target |
|---|---|---|
| `deepseek-chat` | `deepseek-v4-flash` | `deepseek-flash` |
| `deepseek-reasoner` / `deepseek-coder` | `deepseek-v4-pro` | `deepseek-flash` |
| `deepseek-v4-flash` / `deepseek-v4-flash-vision-exp` | — | `deepseek-flash` |
| `deepseek-v4-pro` | — | **Deferred** — no mapping yet: stays servable until the 2026-09-14 sunset, so stored references are left alone. The post-sunset refresh adds `deepseek-v4-pro` → `deepseek-flash`. |

### Out of Scope (flagged, not edited)
- `lib/core/src/Infrastructure/Cost/CostCalculator.php` and the other `lib/core`
  model mirrors keep their own tracks.
- `plugins/nvoos-content-graph-ai/` mirrors the catalog in its own
  `src/Model/model-catalog.json` — flagged for the content-graph workstream.

---

## This Month's Changes (October 2026)

Full refresh as of 2026-10-03 (catalog version 2026.10.03, 238 models across 18
providers — the `zai` provider joins the catalog for the first time). Sources:
OpenAI deprecations + endoflife.date (fetched 2026-10-03), Anthropic model
deprecations page, Google Gemini deprecations + changelog, Kimi model list,
Cloudflare Workers AI pricing (updated 2026-10-01), Z.AI pricing pages, DeepSeek
pricing page (unchanged).

### New Models Added to Catalog
| Model | Provider | Notes |
|---|---|---|
| `gpt-6-sol` | openai | Sep 22, 2026. $2/$10 per 1M, 1.05M ctx. Replacement for the legacy gpt-5.1/gpt-5.3-codex line. |
| `gpt-6-luna` | openai | Sep 22, 2026. $0.10/$0.50 per 1M, 1.05M ctx. |
| `claude-sonnet-5-5` | anthropic | Sep 28, 2026. $2/$10 per 1M (Sonnet 5 pricing). |
| `claude-opus-5-5` | anthropic | Sep 22, 2026. $4/$20 per 1M (20% cut from Opus 5). |
| `claude-mythos-5-1` | anthropic | Sep 1, 2026. Invitation-gated; $10/$50 per 1M. |
| `gemini-3.8-live` | gemini | Sep 15, 2026 GA. Speech-to-speech; $0.75/$4.50 text, $3/$12 audio. |
| `gemini-omni-1.1-flash` | gemini | Aug 27, 2026 GA (renamed from `gemini-omni-flash`). |
| `@cf/google/gemma-4-26b-a4b-it`, `@cf/moonshotai/kimi-k2.6`, `@cf/moonshotai/kimi-k2.7-code`, `@cf/zai-org/glm-4.7-flash`, `@cf/zai-org/glm-5.2`, `@cf/zai-org/glm-5.3`, `@cf/zai-org/glm-5.3-flash`, `@cf/nvidia/nemotron-3-120b-a12b`, `@cf/openai/gpt-oss-120b`, `@cf/openai/gpt-oss-20b`, `@cf/deepseek-ai/deepseek-v4-flash-0731`, `@cf/deepseek-ai/deepseek-v4-pro-0813` | cloudflare | Workers AI catalog refresh; pricing from the 2026-10-01 pricing page. |
| `glm-5.3`, `glm-5.3-flash`, `glm-5.3-flashx`, `glm-5.2` | zai | New Z.AI provider entries (GLM-5.3 Aug 18, 2026). |

### Status Changes / Removals
| Model | Change | Reason |
|---|---|---|
| `gpt-5-codex`, `gpt-5.1-codex`, `gpt-5.1-codex-max`, `gpt-5.1-codex-mini`, `gpt-5.2-codex` | Removed | OpenAI shut these down 2026-07-23. |
| `gpt-5` / `-mini` / `-nano` / `-pro` | Deprecated | OpenAI shutdown 2026-12-11. |
| `gpt-5.1`, `gpt-5.3-codex`, `gpt-5.4-nano` | Deprecated | OpenAI shutdown 2027-04-01. |
| `gpt-4o`, `gpt-4.1-nano` | Deprecated | OpenAI shutdown 2026-10-23 (documented successors gpt-5.6-sol / gpt-5.6-luna). Pinned-ID test updated to the deprecated+successor contract. |
| `claude-3-5-haiku-20241022`, `claude-3-5-sonnet-20241022` | Removed | Retired by Anthropic (Feb 19 / Oct 28 2025). |
| `claude-sonnet-4-5-20250929` | Sunset set | Retirement 2026-11-30 → claude-sonnet-5-5. |
| `gemini-2.5-flash-image` | Removed | Shutdown 2026-10-02 (sunset passed) → gemini-3.1-flash-image. |
| `gemini-live-2.5-flash-preview` | Removed | Shutdown passed → gemini-3.8-live. |
| `gemini-3.1-flash-lite` | Deprecated | Google shutdown 2027-05-07 → gemini-3.5-flash-lite. |
| `kimi-k2`, `kimi-k2.5`, `kimi-k2-thinking`, `moonshot-v1-8k/32k/128k` | Removed | Discontinued (k2 series 2026-05-25; k2.5 + moonshot-v1 2026-08-31) → kimi-k3. |
| `@cf/google/gemma-3-12b-it` | Deprecated | Cloudflare catalog refresh 2026-05-30 → gemma-4-26b-a4b-it. |

### Default Changes
| Setting | Old | New |
|---|---|---|
| `default_gemini_model` | `gemini-3.6-flash` | `gemini-3.8-flash` |
| `gemini_live_model` + Gemini Live client `DEFAULT_MODEL` | `gemini-3.1-flash-live-preview` | `gemini-3.8-live` |
| `openai_realtime_model` + realtime client `DEFAULT_MODEL` | `gpt-realtime-2` | `gpt-realtime-2.1` |
| `openai_transcribe_model` | `gpt-4o-mini-transcribe` | `gpt-transcribe` |
| Anthropic `resolve_model()` / list order | `claude-sonnet-5` | `claude-sonnet-5-5` |
| Router verification: anthropic | `claude-opus-5` | `claude-opus-5-5` |
| Router draft: openai | `gpt-4.1-nano` | `gpt-6-luna` |
| Router draft: gemini | `gemini-2.5-flash` | `gemini-3.5-flash-lite` |
| Router draft/verification: zai | `glm-4-flash` / `glm-4-plus` | `glm-5.3-flash` / `glm-5.3` |
| Z.AI client `DEFAULT_MODEL` + section default | `glm-5.2` | `glm-5.3` |
| `gemini_video_model` + Omni service `OMNI_MODEL` + Veo tool default | `gemini-omni-flash` | `gemini-omni-1.1-flash` |
| Kimi dropdowns + client lists | k2/k2.5/k2-thinking/moonshot-v1 | current k3/k2.7-code(+highspeed)/k2.6 only |
| Research-tool zai fallbacks (pro ×10 + deep-research) | `glm-4` | `glm-5.3-flash` |
| Model-service lanes (openai/anthropic/gemini) | gpt-5.4 / sonnet-4-6 / 2.5-flash | gpt-6-sol/luna / sonnet-5-5 / 3.8-flash |

### Pricing Fixes
| Model | Old | New | Notes |
|---|---|---|---|
| `@cf/meta/llama-4-scout-17b-16e-instruct` output | $0.81/1M | $0.85/1M | Workers AI pricing page. |
| `@cf/google/gemma-3-12b-it` | $0.15/$0.45 | $0.345/$0.556 | Catalog was ~2x off; deprecated but still billed. |

### Migration Map Fixes
| Legacy ID | Old Target | New Target |
|---|---|---|
| `gpt-5-codex` / `-5.1-codex` / `-5.1-codex-max` / `-5.2-codex` | — | `gpt-5.6-sol` |
| `gpt-5.1-codex-mini` | — | `gpt-5.6-terra` |
| `gpt-5-chat-latest` / `gpt-5.1-chat-latest` / `gpt-5.2-chat-latest` / `gpt-5.3-chat-latest` | — | `gpt-5.6-sol` |
| `claude-3-5-haiku-20241022` | — | `claude-haiku-4-5` |
| `claude-3-5-sonnet-20241022` | — | `claude-sonnet-4-6` |
| `gemini-2.0-flash-image` / `gemini-2.5-flash-image` | 2.5 / preview | `gemini-3.1-flash-image` |
| `gemini-live-2.5-flash-preview` | — | `gemini-3.8-live` |
| `gemini-omni-flash` | — | `gemini-omni-1.1-flash` |
| `kimi-latest` / `kimi-k2` / `kimi-k2-thinking` / `kimi-k2.5` / `moonshot-v1-*` | — | `kimi-k3` |
| `o1` / `o1-preview` / `o1-pro` | `o3-mini` / `o3-pro` (absent from catalog) | `gpt-5.6-sol` |
| `o1-mini` | `o3-mini` (absent) | `gpt-5.6-terra` |

### Deferred (still servable — no migration entries yet)
`gpt-4o`, `gpt-4.1-nano`, `gpt-5`, `gpt-5-mini`, `gpt-5-nano`, `gpt-5-pro`,
`gpt-5.1`, `gpt-5.3-codex`, `gpt-5.4-nano` stay deprecated-with-sunset in the
catalog; the post-sunset refresh adds their migration entries (the
`deepseek-v4-pro` precedent).

### Notes
- TTS default (`openai_speech_model`) deliberately unchanged: the speech tools
  call the `/audio/speech` TTS endpoint, and OpenAI's replacement
  (`gpt-realtime-2.1-mini`) targets the Realtime API. The section description
  now documents the 2027-01-06 TTS retirement.
- DeepSeek, TypeSafe Jev, NVIDIA NIM, and the local providers needed no changes
  this month.
- `plugins/nvoos-content-graph-ai/` mirrors (catalog, UsageTracker, realtime
  client) were flagged, not edited.

## This Month's Changes (November 2026)

Full refresh as of 2026-11-03 (catalog version 2026.11.03, 251 models across 18
providers — up from 238). Sources: OpenAI deprecations page + model pages
(fetched 2026-11-03), Anthropic model deprecations page, Google Gemini
deprecations + changelog, NVIDIA NIM catalog, Cloudflare Workers AI pricing
page, Kimi model list + pricing, Z.AI pricing pages, TypeSafe Jev releases.

### New Models Added to Catalog
| Model | Provider | Notes |
|---|---|---|
| `gpt-6.1-sol` | openai | $2/$10 per 1M, 1.05M ctx. New advanced-tier default. |
| `gpt-6.1-terra` | openai | $1/$5 per 1M, 1.05M ctx. |
| `gpt-image-2.5-sunburst`, `gpt-image-2.5-flare` | openai | Image models; $8/$30 image + $5 text. |
| `claude-haiku-5-5` | anthropic | $0.10/$0.50 per 1M, 1M ctx. |
| `gemini-4-argon` | gemini | Flagship GA. $2/$10 intro through Nov 30 → $4/$20 from Dec 1, 1M ctx. |
| `gemini-nano-banana-2.1` | gemini | October 2026 GA image model; $1.50 in / $30 images out. New `gemini_image_model` default. |
| `nvidia/nemotron-3.5-super-vl-120b-a12b` | nvidia | $0.06/$0.35 per 1M. |
| `nvidia/nemotron-3.5-lightning-30b-a3b` | nvidia | $0.06/$0.20 per 1M. |
| `@cf/deepseek-ai/deepseek-v4.1-flash-1017` | cloudflare | $0.30/$1.20 per 1M. |
| `@cf/qwen/qwen3.8-27b` | cloudflare | $0.45/$3.20 per 1M, 262K ctx. |
| `@cf/ibm-granite/granite-4.0-h-micro` | cloudflare | $0.017/$0.112 per 1M, 131K ctx. |
| `kimi-k3.1-pro` | kimi | $2/$10 per 1M. |
| `kimi-k2.7-code-highspeed` | kimi | High-speed code variant. |
| `jev-1.14.0` | typesafe | Jev decision-provider release; `jev-latest`/`jev-preview` notes updated. |

### Status Changes / Removals
| Model | Change | Reason |
|---|---|---|
| `gpt-4o`, `gpt-4o-mini`, `gpt-4.1`, `gpt-4.1-mini` | Deprecated | OpenAI shutdown 2027-01-14 → `gpt-6-luna`. |
| `gpt-4.1-nano` | Removed | Sunset 2026-10-23 passed. |
| `claude-haiku-4-5-20251001` | Back to active | Anthropic page still lists it active. |
| `gemini-3.5-flash`, `gemini-3.7-flash` | Deprecated | Auto-route to 3.6/3.8 flash. |
| `gemini-2.5-pro`, `gemini-2.5-flash` | Deprecated | Route Dec 1 to 3.8-flash / 3.5-flash-lite. |
| `gemini-3.1-flash-image` | Deprecated | Nano Banana 2 superseded by `gemini-nano-banana-2.1`. |
| `nvidia/nemotron-3-super-120b-a12b` | Removed | Retired 2026-10-19 → `nvidia/nemotron-3.5-super-vl-120b-a12b`. |
| `kimi-k2.6`, `kimi-k2.7-code`, `kimi-k2.7-code-highspeed` | Deprecated | K2 series sunset 2026-12-31. |

### Default Changes
| Setting | Old | New |
|---|---|---|
| `default_model` (+ `get_default_model()`) | `gpt-4.1` | `gpt-6.1-sol` |
| Model selector light default | `gpt-4.1-mini` | `gpt-6-luna` |
| Model selector advanced default | `gpt-4.1` | `gpt-6.1-sol` |
| `gemini_image_model` + Gemini client/tool defaults | `gemini-3.1-flash-image` | `gemini-nano-banana-2.1` |
| High-token fallback | `gemini-2.5-flash` | `gemini-3.5-flash-lite` |
| Kimi client `DEFAULT_MODEL` + dropdowns | k2-era | current k3.1-pro line |
| Swept fallbacks | 31× `gemini-2.5-flash`, 48× `gpt-4.1` | `gemini-3.5-flash-lite` / `gpt-6.1-sol` |

### Pricing Fixes
| Model | Old | New | Notes |
|---|---|---|---|
| `glm-5.3-flash` | $0.08/$0.25 | $0.15/$0.50 | Z.AI pricing page. |
| Anthropic Sonnet 5.5 / Fable 5.1 / Mythos 5.1 / Haiku 5.5 context | 200K | 1M | Corrected per Anthropic docs. |

### Migration Map Fixes
| Legacy ID | Old Target | New Target |
|---|---|---|
| `gpt-4.1-nano` | — | `gpt-5.6-luna` |
| `nvidia/nemotron-3-super-120b-a12b` | — | `nvidia/nemotron-3.5-super-vl-120b-a12b` |

### Deferred (still servable — no migration entries yet)
`gpt-4o`, `gpt-4o-mini`, `gpt-4.1`, `gpt-4.1-mini` stay deprecated-with-sunset
(2027-01-14) in the catalog; the post-sunset refresh adds their migration
entries.

### Notes
- Fallback sweep covered production `includes/` + `addons/pro/includes/` files
  only; `lib/core/`, `plugins/*` mirrors, and test fixtures were excluded per
  track boundaries.
- Test drift fixed in `test-model-catalog`, `test-model-rate-limits-cct`,
  `test-admin-settings`, `test-cost-calculator`, `test-kimi-client`,
  `test-kimi-integration`, `test-model-selector`, `test-onboarding-wizard`,
  `test-image-tool-settings`. Model sweep: 554 tests + adjacent batches green.
- Pre-existing cross-file isolation quirk (not this track):
  `test-gemini-tool-token-tracking` and `test-lm-studio-client` fail when batched
  after client tests whose `tearDown()` deletes `wp_mcp_ai_settings`; each passes
  in isolation.
- `plugins/nvoos-content-graph-*` mirrors flagged, not edited.

## This Month's Changes (December 2026)

Full refresh as of 2026-12-07 (catalog version 2026.12.07, 262 models across 18
providers — up from 251). Sources fetched 2026-12-07: OpenAI models, pricing and
deprecations pages; Anthropic models overview + model deprecations page; Google
Gemini API deprecations + pricing pages; DeepSeek pricing; Kimi model pricing;
Z.AI pricing; NVIDIA NIM model catalog; Cloudflare Workers AI pricing; TypeSafe
Jev model changelog.

### New Models Added to Catalog
| Model | Provider | Notes |
|---|---|---|
| `gpt-6.2-astra` | openai | $8/$40 per 1M, 1.05M ctx, 128K out. Flagship for the hardest reasoning/coding work. |
| `gpt-6.2-sol` | openai | $2/$10 per 1M. New balanced default; documented replacement for gpt-5, gpt-5-pro, gpt-5.1 and gpt-5.3-codex. |
| `gpt-image-2.6-sunburst`, `gpt-image-2.6-flare` | openai | Image input $8/1M, text $5/1M, output $30/1M; replace gpt-image-2. |
| `claude-fable-5-2` | anthropic | $8/$40 per 1M, 1M ctx. Top tier for demanding reasoning and long-horizon agents. Retirement floor Nov 9, 2027. |
| `claude-mythos-5-2` | anthropic | Invitation-gated Project Glasswing variant of Fable 5.2; $8/$40. |
| `claude-opus-4-5-20251101` | anthropic | Added as deprecated (retires 2027-01-22 → claude-opus-5-5) so stored references can migrate. |
| `gemini-4-carbon` | gemini | $4/$20 per 1M; the documented successor to gemini-4-argon. |
| `gemini-4-neon` | gemini | $3/$15 per 1M; faster frontier alternative. |
| `gemini-4-hydrogen` | gemini | $1.50/$7.50 per 1M; free tier available. |
| `gemini-4-live` | gemini | Speech-to-speech; text $0.75/$4.50, audio $3/$12 per 1M. Replacement for gemini-3.8-live. |
| `gemini-4-live-translate` | gemini | Speech-to-speech translation; $3.50/$21 per 1M audio. |
| `gemini-omni-1.2-flash` | gemini | Up to 15s video with native audio; $1.50 input, $9 text / $12 video output per 1M (~$0.07/s 720p). |
| `glm-5.4` | zai | $1.40/$4.40 per 1M (cached input $0.26); latest flagship. |

### Status Changes / Removals
| Model | Change | Reason |
|---|---|---|
| `gemini-4-argon` | Deprecated (sunset 2026-12-15) | Google deprecated it 2026-12-07; requests auto-route to gemini-4-carbon at Carbon rates from December 15. Pricing also moved to the standard $4/$20 on December 1. |
| `gemini-omni-1.1-flash` | Removed | Google routed all requests to gemini-omni-1.2-flash on 2026-12-03. |
| `gemini-3.1-flash-image-preview` | Removed | Preview endpoint shut down 2026-06-25; migration target is gemini-nano-banana-2.1. |
| `claude-sonnet-4-5-20250929` | Removed | Anthropic retired it 2026-11-30. |
| `claude-opus-4-5-20251101` | Deprecated | Anthropic notice 2026-11-23; retires 2027-01-22 → claude-opus-5-5. |
| `gpt-image-2` | Deprecated (sunset 2027-02-10) | OpenAI notice 2026-11-10; replace with gpt-image-2.6-sunburst/-flare. |
| `gpt-5`, `gpt-5-mini`, `gpt-5-nano`, `gpt-5-pro` | Stay deprecated; successors updated | Shutdown 2026-12-11. Fallbacks now point at gpt-6.2-sol / gpt-6.1-terra / gpt-6-luna per the OpenAI deprecations page. |
| `gpt-5.1`, `gpt-5.3-codex` | Stay deprecated; successors updated | Shutdown 2027-04-01 → gpt-6.2-sol (was gpt-6-sol). |
| `claude-fable-5.1` | ID corrected → `claude-fable-5-1` | Anthropic's documented API id is hyphenated; the dotted form was never callable. |
| `claude-fable-5`, `claude-sonnet-5` | Context corrected 200K → 1M | Anthropic models overview (2026-12-07) lists 1M for both. |
| `gemini-3.1-pro` | ID corrected → `gemini-3.1-pro-preview`; context 2M → 1M | The API id is `gemini-3.1-pro-preview`; the undocumented alias was never callable. |

### Default Changes
| Setting | Old | New |
|---|---|---|
| `default_model` + `get_default_model()` | `gpt-6.1-sol` | `gpt-6.2-sol` |
| Model selector advanced default + OpenAI TPM fallback | `gpt-6.1-sol` | `gpt-6.2-sol` |
| Router verification: openai | `gpt-6.1-sol` | `gpt-6.2-sol` |
| Router verification: gemini | `gemini-4-argon` | `gemini-4-carbon` |
| Router verification: zai | `glm-5.3` | `glm-5.4` |
| `openai_image_model` + image choices/defaults + image tools | `gpt-image-2` | `gpt-image-2.6-sunburst` |
| `gemini_live_model` + Gemini Live client `DEFAULT_MODEL` | `gemini-3.8-live` | `gemini-4-live` |
| `gemini_video_model` + Omni service `OMNI_MODEL` + Veo tool fallback | `gemini-omni-1.1-flash` | `gemini-omni-1.2-flash` |
| Gemini managed agent `DEFAULT_MODEL` | `gemini-3.6-flash` | `gemini-3.8-flash` |
| Model-service lanes (openai stable/vision, image, anthropic latest/budget, gemini latest) | 6.1-sol / gpt-image-2 / opus-5-5 / haiku-4-5 / argon | 6.2-sol / gpt-image-2.6-sunburst / fable-5-2 / haiku-5-5 / carbon |
| Swept OpenAI fallbacks (production base + Pro) | 40+ × `gpt-6.1-sol` | `gpt-6.2-sol` |

### Pricing Fixes
| Model | Old | New | Notes |
|---|---|---|---|
| `gemini-4-argon` | $2/$10 per 1M | $4/$20 per 1M | Launch promo ended 2026-11-30 (ai.google.dev pricing). |
| `gpt-5.6-sol` | $4/$20 per 1M | $5/$30 per 1M | Promo ended 2026-11-21; catalog + cost calculator + usage tracker. |
| `gemini-omni-1.2-flash` video | $0.04/s (1.1 rate) | $0.07/s | $12/1M video output at 5,792 tokens/s (ai.google.dev). |
| DeepSeek, Kimi, Z.AI GLM-5.3, Cloudflare, NVIDIA | — | Verified, no change | Fetched pages match the catalog (DeepSeek peak/off-peak included). |

### Migration Map Fixes
| Legacy ID | Old Target | New Target |
|---|---|---|
| `gemini-omni-1.1-flash` / `gemini-omni-flash` | `gemini-omni-1.1-flash` | `gemini-omni-1.2-flash` |
| `gemini-3.1-pro` | — | `gemini-3.1-pro-preview` |
| `gemini-3.1-pro-preview` | `gemini-3.1-pro` (reverse entry) | Removed — the preview id is the live one. |
| `gemini-3-pro-preview` | `gemini-3.1-pro` | `gemini-3.1-pro-preview` |
| `gemini-3.1-flash-image-preview` | — | `gemini-nano-banana-2.1` |
| `claude-fable-5.1` | — | `claude-fable-5-1` |
| `claude-sonnet-4-5`, `claude-sonnet-4-5-20250929` | — | `claude-sonnet-5-5` |
| `claude-opus-4-5`, `claude-opus-4-5-20251101` | — | `claude-opus-5-5` |

### Deferred (still servable — no migration entries yet)
`gpt-5`, `gpt-5-mini`, `gpt-5-nano`, `gpt-5-pro` stay deprecated-with-sunset
(2026-12-11); the January run removes them and adds their migration entries.
`gpt-image-2` stays deprecated until its 2027-02-10 sunset. OpenAI also
deprecated `gpt-realtime-2` and `gpt-live-1` on 2026-12-01 (shutdown
2027-06-01) — neither is a catalog entry, so the defaults already point at
`gpt-realtime-2.1`. The TTS retirement (`tts-1`, `tts-1-hd`,
`gpt-4o-mini-tts`, 2027-01-06) is unchanged: the speech tools call
`/audio/speech`, while OpenAI's replacement targets the Realtime API.

### Industry-standard lifecycle rules applied
- **OpenAI** publishes three states (Active / Deprecated / Shutdown) with
  minimum notice of 6 months for GA models, 3 months for specialized and image
  variants, and 2 weeks for previews. The catalog mirrors this with
  `status` + `sunset_date` + `fallback_model`, and the migration routine never
  rewrites an id without a documented successor.
- **Anthropic** publishes Active / Legacy / Deprecated / Retired with at least
  60 days' notice and a Models API `lifecycle` + `retires_at` contract. Catalog
  entries carry the same retirement floors in `notes`.
- **Google** publishes *earliest* shutdown dates and auto-routes deprecated
  endpoints; the catalog records the routing target as `fallback_model` so
  cost and capability lookups stay correct after the route flips.
- **Single source of truth:** every derived file (router, selector, clients,
  cost tables, admin dropdowns, Laravel mirror) was updated from the JSON in
  this pass; discovery suggestions remain suggestion-only.

### Notes
- 262 models across 18 providers (anthropic 18, gemini 22, openai 36, zai 5).
- Laravel mirror regenerated with `bin/generate-laravel-model-catalog.php`
  (262 models written); run `php artisan nvoos:sync-models` on deploy.
- Test drift fixed in `test-admin-settings`, `test-anthropic-model-service`,
  `test-model-catalog`, `test-model-config`, `test-model-rate-limits-cct`,
  `test-model-selector`, `test-onboarding-wizard`, `test-image-tool-settings`,
  `test-openai-image-tool`, `test-veo-settings-defaults`,
  `test-professional-selector-model-loading`, `test-default-assistants`,
  `test-assistant-builder-assistant`, `test-architect-agent-assistant-creation`,
  `test-enhanced-openai-client-stabilization`, `test-get-environment-status-tool`.
- `lib/core/`, `plugins/nvoos-content-graph-*`, and the `examples/nvoos-dictate`
  engine defaults were flagged, not edited, per the track boundary.

## This Month's Changes (December 20, 2026)

Mid-month refresh (catalog version **2026.12.20**, **266 models** across 18
providers — 262 at the December 7 pass). Sources fetched 2026-12-20: OpenAI
deprecations, models and pricing pages; Google Gemini changelog, deprecations,
pricing and models pages (incl. Gemini Helium); Anthropic model deprecations;
DeepSeek pricing. No change to Anthropic, DeepSeek, Kimi or Z.AI lineups.

### New Models Added to Catalog
| Model | Provider | Notes |
|---|---|---|
| `gpt-6.3-astra` | openai | Released 2026-12-11. $8/$40 per 1M, cached input $0.40/1M; long context (>272K) $16/$60; batch $4/$20; Fast $16/$80. 1.05M ctx, 128K out, text + image + audio in. Fallback `gpt-6.2-astra`. |
| `gemini-helium` | gemini | GA 2026-12-18, successor to `gemini-4-hydrogen`. $1.50/$7.50 per 1M (batch/flex $0.75/$3.75), 1M ctx, 64K out, free tier. Fallback `gemini-4-hydrogen`. |
| `gemini-live-1` | gemini | Realtime speech-to-speech. Text $0.75/$4.50; audio $3/$12 per 1M. Modality `realtime`. |
| `gemini-live-duplex-1` | gemini | Realtime duplex (v1beta), $0.09/min audio. Modality `realtime`. |
| `gemini-transcribe-1` | gemini | $1.25/$7.50 per 1M. Modality `transcribe`. |
| `gemini-transcribe-live-1` | gemini | $2.50/$15 per 1M. Modality `transcribe`. |
| `gemini-decision-2` | gemini | $0.10 per 1M input, zero output tokens. Modality `decision`. |
| `gemini-decision-1` | gemini | Superseded by `gemini-decision-2`; kept for stored references. Modality `decision`. |
| `gemini-nano-banana-3` | gemini | GA 2026-12-08. $1.50 in / $7.50 text out / $30 image out per 1M, 1K–8K. Fallback `gemini-nano-banana-2.1`. Modality `image`. |

### Status Changes / Removals
| Model | Change | Reason |
|---|---|---|
| `gpt-5`, `gpt-5-mini`, `gpt-5-nano`, `gpt-5-pro` | Removed | OpenAI shut these down 2026-12-11 (notice window expired). Migration entries added: `gpt-5` → `gpt-6.2-sol`, `gpt-5-mini` → `gpt-6.1-terra`, `gpt-5-nano` → `gpt-6-luna`, `gpt-5-pro` → `gpt-6.2-sol`. |
| `gemini-4-argon` | Removed | Google shut it down 2026-12-15 (requests auto-routed to `gemini-4-carbon`). Migration entry added: `gemini-4-argon` → `gemini-4-carbon`. |
| `gemini-4-hydrogen`, `gemini-4-neon` | Fallback updated → `gemini-helium` | Helium (GA 2026-12-18) supersedes Hydrogen on the same rate card; Neon's fallback is Helium too. |
| OpenAI `gpt-4.1`, `gpt-4.1-mini`, `gpt-4o`, `gpt-4o-mini` | Stay deprecated | Shutdown 2027-01-14 → `gpt-6-luna`; still servable, removal + migration entries queued for the January run. |
| `gpt-4.1-turbo` | Stay as-is for now | Sunset 2026-12-31. |

### Default Changes
| Setting | Old | New |
|---|---|---|
| `WP_MCP_AI_Tool_Get_Gdacs_Events::DEFAULT_MODEL` | `gpt-5` | `gpt-6.2-sol` |
| OpenAI admin fallback lists | included `gpt-5` family | `gpt-6.3-astra`, `gpt-6.2-sol`, `gpt-6.2-astra` |
| Gemini provider fallback list | `gemini-4-argon` | `gemini-helium` |
| Token-budget OpenAI alternatives | `gpt-5*` entries | `gpt-6.3-astra`, `gpt-6.2-sol`, `gpt-6.2-astra` |

No default was silently bumped beyond the retired-model repair above: the
`gpt-6.2-sol` / `gemini-4-carbon` defaults set on December 7 remain current.

### Pricing Added
| Model | Input / Output per 1M | Cached input | Notes |
|---|---|---|---|
| `gpt-6.3-astra` | $8 / $40 | $0.40 | Long context (>272K) $16/$60; batch $4/$20; Fast $16/$80. Added to cost calculator (per 1M), usage tracker (per 1K) and token-budget context map (1,050,000). |
| `gemini-helium` | $1.50 / $7.50 | $0.075 | Batch/flex $0.75/$3.75. |
| `gemini-live-1` | text $0.75 / $4.50 | — | Audio $3/$12 per 1M. |
| `gemini-transcribe-1` | $1.25 / $7.50 | — | — |
| `gemini-transcribe-live-1` | $2.50 / $15 | — | — |
| `gemini-decision-1` / `-2` | $0.10 input / $0 output | — | Zero output tokens. |
| `gemini-nano-banana-3` | $1.50 in / $7.50 text out | — | Image output $30 per 1M. |

### Migration Map Additions
| Legacy ID | Target |
|---|---|
| `gemini-4-argon` | `gemini-4-carbon` |
| `gpt-5` | `gpt-6.2-sol` |
| `gpt-5-mini` | `gpt-6.1-terra` |
| `gpt-5-nano` | `gpt-6-luna` |
| `gpt-5-pro` | `gpt-6.2-sol` |

### `modality` field (new)
The catalog is a provider portfolio: it always carried non-chat entries (Gemini
Live, image generation, video, omni) alongside chat models, but had no field to
tell them apart. A `modality` key is now present on the **19 non-chat entries**:

| Modality | Entries |
|---|---|
| `realtime` | `gemini-4-live`, `gemini-live-1`, `gemini-live-duplex-1`, `gemini-4-live-translate`, `gemini-3.1-flash-live-preview`, `gemini-3.8-live` |
| `transcribe` | `gemini-transcribe-1`, `gemini-transcribe-live-1` |
| `decision` | `gemini-decision-1`, `gemini-decision-2` |
| `video` | `gemini-omni-1.2-flash` |
| `image` | `gemini-3.1-flash-image`, `gemini-nano-banana-2.1`, `gemini-nano-banana-3`, `gpt-image-2`, `gpt-image-2.5-sunburst`, `gpt-image-2.5-flare`, `gpt-image-2.6-sunburst`, `gpt-image-2.6-flare` |

Chat models **omit** the key (implied `chat`), so existing filter-added entries
without a modality keep working. `Model_Config::get_models_by_provider()` now
takes an optional `$modality = 'chat'` argument; the default filters non-chat
models out of every chat dropdown, and `null` returns all modalities. The Laravel
mirror carries the field too, and `ModelConfigCatalogue::entries()` filters it to
`chat` so the text table stays chat-only (247 chat models, 18 providers).

### Notes
- 266 models across 18 providers (chat 247, image 8, realtime 6, transcribe 2,
  decision 2, video 1).
- Laravel mirror regenerated with `bin/generate-laravel-model-catalog.php`
  (266 models written, `modality` included); `resources/settings/catalogue.json`
  Gemini image + dropdown labels updated (`gemini-4-argon` → `gemini-helium`).
- Test drift fixed in `test-model-catalog`, `test-model-config` (new
  `test_get_models_by_provider_filters_by_modality`), `test-cost-calculator`,
  `test-admin-settings`, `test-model-pricing-checker`,
  `test-model-rate-limits-cct`, `test-gdacs-tool`, and the Laravel
  `ModelConfigManagerTest` (media ids must not reach the text catalogue).
- `lib/core/` and `plugins/nvoos-content-graph-*` mirrors were flagged, not
  edited, per the track boundary.
- OpenAI realtime / GPT-Live ids remain settings-level defaults
  (`openai_realtime_model = gpt-realtime-2.1`), not catalog entries.
