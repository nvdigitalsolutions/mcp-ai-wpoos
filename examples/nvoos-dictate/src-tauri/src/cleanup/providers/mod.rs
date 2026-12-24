// SPDX-License-Identifier: LicenseRef-Proprietary
//! Stage-2 LLM polish providers.
//!
//! Each provider receives text only (plus the target-app category) — never
//! audio. Failures are returned as errors; the dictation controller always
//! falls back to Stage-1 text, so a provider can never block a paste.

mod disabled;
pub mod ladder;
pub mod lm_studio;
pub(crate) mod local_openai;
pub mod nvoos;
pub mod ollama;
mod openai_compat;
pub(crate) mod openai_shape;
pub mod unsloth;

pub use lm_studio::LmStudioConnectionTest;
pub use ollama::OllamaConnectionTest;
pub use unsloth::UnslothConnectionTest;

use async_trait::async_trait;

use crate::config::{AppCategory, Settings};
use crate::error::AppResult;
use crate::state::SecretStore;

/// Metadata the polish round-trip returned (site v1.2.x): the resolved
/// assistant id + chat session key (needed by the transcript archive
/// route) and the model/provider that answered (observability for model
/// tuning). Empty for providers that don't report it.
///
/// `ttft_ms` / `total_ms` are measured client-side by the provider when it
/// supports timing (local `lm_studio` does; `nvoos` / `openai_compat` leave
/// them `None`). `total_ms` covers the full request from send to parsed
/// reply; `ttft_ms` is the time to the first response byte where measurable.
#[derive(Debug, Clone, Default, serde::Serialize)]
pub struct PolishMeta {
    pub assistant_id: Option<String>,
    pub session_key: Option<String>,
    pub model: Option<String>,
    pub provider: Option<String>,
    pub ttft_ms: Option<i64>,
    pub total_ms: Option<i64>,
    /// Number of chain candidates tried (Proposal 215; 0/1 when not a ladder).
    pub attempts: u32,
    /// True when a candidate other than the first answered (failover happened).
    pub failover: bool,
}

/// A Stage-2 polish provider.
#[async_trait]
pub trait CleanupProvider: Send + Sync {
    /// Provider id: `openai_compat` | `nvoos` | `lm_studio` | `ollama` | `unsloth`.
    fn id(&self) -> &'static str;

    /// The model this provider will request, when it is known (empty = let
    /// the server pick its single loaded/default model). Used by diagnostics
    /// and by the per-slot override test; `None` = not applicable.
    fn model(&self) -> Option<&str> {
        None
    }

    /// Best-effort warm-up so the first real call does not pay a cold-load
    /// cost. Default is a no-op (remote providers have no local cold-load).
    #[allow(unused_variables)]
    async fn warm_up(&self, timeout_ms: u64) -> AppResult<()> {
        Ok(())
    }

    /// Polish already-deterministically-cleaned text.
    async fn polish(&self, text: &str, category: AppCategory) -> AppResult<(String, PolishMeta)>;

    /// Produce a structured summary of a (long) transcript. Providers that
    /// support summarization (NV oOS, local LM Studio/Ollama) override this;
    /// the default reports it as unsupported so a call never silently no-ops.
    #[allow(unused_variables)]
    async fn summarize(&self, text: &str) -> AppResult<String> {
        Err(crate::error::AppError::NotConfigured(format!(
            "provider '{}' does not support summarization",
            self.id()
        )))
    }

    /// Generic single-turn completion (arbitrary system + user text → reply).
    /// The building block the browser agent uses to ask the model for a tool
    /// call. Only the local providers implement it today; `nvoos`/`openai_compat`
    /// fall back to the default and report unsupported until the hosted-brain
    /// seam (§5a) is wired.
    #[allow(unused_variables)]
    async fn complete(&self, system: &str, user: &str, temperature: f64) -> AppResult<String> {
        Err(crate::error::AppError::NotConfigured(format!(
            "provider '{}' does not support agent completions",
            self.id()
        )))
    }
}

/// Build the configured provider. `Ok(None)` = disabled.
///
/// When `cleanup.provider_chain` is non-empty a [`ladder::LadderProvider`]
/// is built (Proposal 215) and the legacy single-`provider` selector is
/// ignored; an empty chain preserves the single-provider behaviour exactly.
pub fn create(
    settings: &Settings,
    secrets: &dyn SecretStore,
) -> AppResult<Option<Box<dyn CleanupProvider>>> {
    // ── Route ladder (Proposal 215) ───────────────────────────────
    if !settings.cleanup.provider_chain.is_empty() {
        let mut entries = Vec::with_capacity(settings.cleanup.provider_chain.len());
        for slot in &settings.cleanup.provider_chain {
            let model = slot.model.as_deref();
            if let Some(provider) = build_one(&slot.id, model, settings, secrets)? {
                entries.push(ladder::LadderEntry {
                    id: slot.id.clone(),
                    provider: std::sync::Arc::from(provider),
                });
            }
        }
        if entries.is_empty() {
            return Ok(None);
        }
        let budget_ms = settings.cleanup.wait_for_llm_ms;
        return Ok(Some(Box::new(ladder::LadderProvider::new(
            entries, budget_ms,
        )?)));
    }

    build_one(&settings.cleanup.provider, None, settings, secrets)
}

/// Build a single provider by id (`disabled` / unknown → `Ok(None)` for
/// `disabled`, `Err` for an unknown id).
///
/// `model` is the per-chain-slot override from [`crate::config::ProviderEntry`]
/// (Proposal 215). `None`/blank keeps the provider's configured model.
fn build_one(
    id: &str,
    model: Option<&str>,
    settings: &Settings,
    secrets: &dyn SecretStore,
) -> AppResult<Option<Box<dyn CleanupProvider>>> {
    let model = model.map(str::trim).filter(|m| !m.is_empty());
    match id {
        "disabled" | "" => Ok(None),
        "openai_compat" => {
            let mut config = settings.openai_compat.clone();
            if let Some(model) = model {
                config.model = model.to_string();
            }
            Ok(Some(Box::new(openai_compat::OpenAiCompatProvider::new(
                &config, secrets,
            )?)))
        }
        "lm_studio" => {
            let mut config = settings.lm_studio.clone();
            if let Some(model) = model {
                config.model = model.to_string();
            }
            Ok(Some(Box::new(lm_studio::LmStudioProvider::new(
                &config, secrets,
            )?)))
        }
        "ollama" => {
            let mut config = settings.ollama.clone();
            if let Some(model) = model {
                config.model = model.to_string();
            }
            Ok(Some(Box::new(ollama::OllamaProvider::new(
                &config, secrets,
            )?)))
        }
        "unsloth" => {
            let mut config = settings.unsloth.clone();
            if let Some(model) = model {
                config.model = model.to_string();
            }
            Ok(Some(Box::new(unsloth::UnslothProvider::new(
                &config, secrets,
            )?)))
        }
        "nvoos" => {
            let mut config = settings.nvoos.clone();
            if let Some(model) = model {
                config.polish_model = Some(model.to_string());
            }
            Ok(Some(Box::new(nvoos::NvoosProvider::new(&config, secrets)?)))
        }
        other => Err(crate::error::AppError::NotConfigured(format!(
            "unknown cleanup provider '{other}'"
        ))),
    }
}

#[cfg(test)]
mod tests {
    use super::*;
    use crate::config::{ProviderEntry, Settings};
    use crate::state::InMemorySecretStore;

    #[test]
    fn provider_chain_model_override_applies_to_the_slot() {
        let mut settings = Settings::default();
        settings.cleanup.provider_chain = vec![ProviderEntry {
            id: "lm_studio".into(),
            model: Some("qwen2.5-7b-instruct".into()),
        }];
        settings.lm_studio.model = "configured-default".into();

        let provider = build_one(
            "lm_studio",
            Some("qwen2.5-7b-instruct"),
            &settings,
            &InMemorySecretStore::default(),
        )
        .unwrap()
        .unwrap();
        assert_eq!(provider.model(), Some("qwen2.5-7b-instruct"));
    }

    #[test]
    fn provider_chain_without_model_override_keeps_configured_model() {
        let mut settings = Settings::default();
        settings.lm_studio.model = "configured-default".into();

        let provider = build_one(
            "lm_studio",
            None,
            &settings,
            &InMemorySecretStore::default(),
        )
        .unwrap()
        .unwrap();
        assert_eq!(provider.model(), Some("configured-default"));
    }

    #[test]
    fn unsloth_chain_slot_builds_with_model() {
        let settings = Settings::default();
        let store = InMemorySecretStore::default();
        store
            .set(crate::state::KEY_UNSLOTH_TOKEN, "sk-unsloth-test")
            .unwrap();

        let provider = build_one(
            "unsloth",
            Some("unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL"),
            &settings,
            &store,
        )
        .unwrap()
        .unwrap();
        assert_eq!(provider.id(), "unsloth");
        assert_eq!(
            provider.model(),
            Some("unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL")
        );
        // The default config is untouched by the per-slot override.
        assert_eq!(settings.unsloth.base_url, "http://localhost:8888/v1");
    }
}
