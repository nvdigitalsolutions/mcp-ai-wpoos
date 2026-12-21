// SPDX-License-Identifier: LicenseRef-Proprietary
//! Unsloth Stage-2 provider: delegates transcript polish to a local model
//! served by Unsloth Studio / `unsloth run` (`http://localhost:8888/v1` by
//! default). Nothing leaves the machine on the default path.
//!
//! Auth: unlike LM Studio/Ollama, Unsloth requires a bearer key
//! (`Authorization: Bearer sk-unsloth-…`) on every request including
//! `GET /v1/models`. The key lives in the OS keychain (`KEY_UNSLOTH_TOKEN`) —
//! never in config. A missing key is a construction-time auth error.
//!
//! Safety: the shared transport sends `enable_tools: false` and
//! `enable_thinking: false` on every request (`LocalKind.unsloth_safety`).
//! Unsloth's server-side Python/terminal/web-search executes on the host, and
//! Unsloth defaults thinking on (which would blow the ~1.5 s polish budget).

use async_trait::async_trait;

use crate::cleanup::providers::local_openai::{LocalKind, LocalOpenAiProvider};
use crate::cleanup::providers::{CleanupProvider, PolishMeta};
use crate::config::{AppCategory, UnslothConfig};
use crate::error::AppResult;
use crate::state::{SecretStore, KEY_UNSLOTH_TOKEN};

/// Result of the Settings-wizard Unsloth connectivity + model-discovery test.
pub use crate::cleanup::providers::local_openai::LocalConnectionTest as UnslothConnectionTest;

fn kind() -> LocalKind {
    LocalKind {
        name: "Unsloth",
        id: "unsloth",
        requires_auth: true,
        unsloth_safety: true,
    }
}

pub struct UnslothProvider {
    inner: LocalOpenAiProvider,
}

impl UnslothProvider {
    pub fn new(config: &UnslothConfig, secrets: &dyn SecretStore) -> AppResult<Self> {
        let token = secrets.get(KEY_UNSLOTH_TOKEN)?;
        let inner = LocalOpenAiProvider::new(
            kind(),
            &config.base_url,
            &config.model,
            config.load_timeout_ms,
            token,
        )?;
        Ok(Self { inner })
    }

    /// Discover models and test connectivity against `GET /v1/models`.
    pub async fn test_connection(&self) -> UnslothConnectionTest {
        self.inner.test_connection().await
    }
}

#[async_trait]
impl CleanupProvider for UnslothProvider {
    fn id(&self) -> &'static str {
        self.inner.kind.id
    }

    fn model(&self) -> Option<&str> {
        Some(self.inner.model())
    }

    async fn warm_up(&self, timeout_ms: u64) -> AppResult<()> {
        self.inner.warm_up(timeout_ms).await
    }

    async fn polish(&self, text: &str, category: AppCategory) -> AppResult<(String, PolishMeta)> {
        self.inner.polish(text, category).await
    }

    async fn summarize(&self, text: &str) -> AppResult<String> {
        self.inner.summarize(text).await
    }

    async fn complete(&self, system: &str, user: &str, temperature: f64) -> AppResult<String> {
        self.inner.complete(system, user, temperature).await
    }
}
