// SPDX-License-Identifier: LicenseRef-Proprietary
//! Stage-2 provider ladder (Proposal 215).
//!
//! `LadderProvider` wraps an ordered chain of [`CleanupProvider`]s and tries
//! them in turn until one succeeds or the total polish budget (`wait_for_llm_ms`)
//! is spent. It is the desktop analogue of the gateway's route ladder:
//!
//!   - **Eligible failures only.** `429` / `5xx` / connect / timeout fail over
//!     to the next provider. `401` / `403` / `400` / keychain errors are
//!     terminal — a credential or policy fault is surfaced, never masked.
//!     A local server that is simply not running (LM Studio, Ollama) is also
//!     terminal: hopping silently to a remote provider would be a privacy
//!     surprise, so the user gets the "start the server" hint instead.
//!   - **Local-first.** The chain is user-ordered; the ladder never reorders
//!     it and never adds a provider the user did not configure.
//!   - **Never blocks a paste.** On exhaustion the error propagates and the
//!     dictation controller falls back to Stage-1 text, exactly as before.
//!   - **Total budget.** `wait_for_llm_ms` bounds the whole chain, not one
//!     attempt (decision record 0001).

use std::sync::Arc;
use std::time::{Duration, Instant};

use async_trait::async_trait;

use crate::cleanup::providers::{CleanupProvider, PolishMeta};
use crate::config::AppCategory;
use crate::error::{AppError, AppResult};

/// One slot in the chain: the provider id and the provider instance.
pub struct LadderEntry {
    pub id: String,
    pub provider: Arc<dyn CleanupProvider>,
}

/// Result of normalising a provider error into an eligibility decision.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Eligibility {
    /// Transient — the ladder may try the next provider.
    Retry,
    /// Terminal — surface the error, do not fail over.
    Stop,
}

/// Classify a provider error for the ladder (Proposal 215 §4A.3).
///
/// Mirrors the gateway's eligible-error matrix (`src/routing/eligible.js`):
/// transient HTTP statuses and transport failures are retryable; credential,
/// policy, and configuration faults are terminal.
///
/// The `AppError` variants carry the status indirectly (in the message), so
/// this classifier inspects the `Other`/`Http` text for an HTTP status. That
/// keeps the change local: no provider needs a new error variant.
pub fn classify(err: &AppError) -> Eligibility {
    match err {
        // A keychain failure means every provider would fail the same way.
        AppError::Keyring(_) => Eligibility::Stop,
        // Auth / not-configured are credential or setup faults.
        AppError::Auth(_) | AppError::NotConfigured(_) => Eligibility::Stop,
        crate::error::AppError::Http(e) => {
            if e.is_timeout() || e.is_connect() {
                Eligibility::Retry
            } else if let Some(status) = e.status() {
                classify_status(status.as_u16())
            } else {
                // A transport failure with no status: nothing was received.
                Eligibility::Retry
            }
        }
        AppError::Other(msg) => match extract_status(msg) {
            Some(status) => classify_status(status),
            None => Eligibility::Retry,
        },
        // Everything else (audio/model/etc.) is not a provider fault.
        _ => Eligibility::Stop,
    }
}

fn classify_status(status: u16) -> Eligibility {
    match status {
        // Transient capacity / upstream faults — safe to fail over.
        408 | 429 | 500..=599 => Eligibility::Retry,
        // A credential or policy refusal is terminal.
        _ => Eligibility::Stop,
    }
}

/// Pull an HTTP status from an error message (`… HTTP 429 …` / `HTTP 503`).
fn extract_status(message: &str) -> Option<u16> {
    let upper = message.to_ascii_uppercase();
    let idx = upper.find("HTTP ")?;
    let rest = &message[idx + 5..];
    let digits: String = rest.chars().take_while(|c| c.is_ascii_digit()).collect();
    digits.parse().ok()
}

/// A provider that tries an ordered chain of providers (Proposal 215).
pub struct LadderProvider {
    chain: Vec<LadderEntry>,
    /// Total budget for the chain, in milliseconds (0 = no explicit budget).
    budget_ms: u64,
}

impl LadderProvider {
    /// Build a ladder from the configured chain. Returns `Err` only when the
    /// chain is empty (nothing to try).
    pub fn new(chain: Vec<LadderEntry>, budget_ms: u64) -> AppResult<Self> {
        if chain.is_empty() {
            return Err(AppError::NotConfigured("provider_chain is empty".into()));
        }
        Ok(Self { chain, budget_ms })
    }

    /// Run a closure against the chain until `f` returns `Ok` or the chain is
    /// exhausted or the budget is spent.
    async fn run<T, F, Fut>(&self, mut f: F) -> AppResult<T>
    where
        F: FnMut(&LadderEntry) -> Fut,
        Fut: std::future::Future<Output = AppResult<T>>,
    {
        let start = Instant::now();
        let deadline = if self.budget_ms > 0 {
            Some(Duration::from_millis(self.budget_ms))
        } else {
            None
        };
        let mut last_err: Option<AppError> = None;

        for entry in &self.chain {
            if let Some(limit) = deadline {
                if start.elapsed() >= limit {
                    break;
                }
            }
            match f(entry).await {
                Ok(value) => return Ok(value),
                Err(err) => {
                    let eligibility = classify(&err);
                    last_err = Some(err);
                    if eligibility == Eligibility::Stop {
                        break;
                    }
                }
            }
        }

        Err(last_err.unwrap_or_else(|| {
            AppError::Other("provider ladder exhausted without an attempt".into())
        }))
    }
}

#[async_trait]
impl CleanupProvider for LadderProvider {
    fn id(&self) -> &'static str {
        "ladder"
    }

    /// Warm every slot in the chain. Best-effort: a slot that fails to warm
    /// simply stays cold; this never fails the caller and never blocks a
    /// paste. Each provider gets its own generous timeout (cold-load), not
    /// the `wait_for_llm_ms` polish budget.
    async fn warm_up(&self, timeout_ms: u64) -> AppResult<()> {
        for entry in &self.chain {
            if let Err(err) = entry.provider.warm_up(timeout_ms).await {
                tracing::debug!(slot = %entry.id, "provider warm-up skipped: {err}");
            }
        }
        Ok(())
    }

    async fn polish(&self, text: &str, category: AppCategory) -> AppResult<(String, PolishMeta)> {
        let start = Instant::now();
        let deadline = if self.budget_ms > 0 {
            Some(Duration::from_millis(self.budget_ms))
        } else {
            None
        };
        let mut attempts: u32 = 0;
        let mut last_err: Option<AppError> = None;

        for entry in &self.chain {
            if let Some(limit) = deadline {
                if start.elapsed() >= limit {
                    break;
                }
            }
            attempts += 1;
            match entry.provider.polish(text, category).await {
                Ok((out, mut meta)) => {
                    meta.attempts = attempts;
                    meta.failover = attempts > 1;
                    if meta.provider.is_none() {
                        meta.provider = Some(entry.id.clone());
                    }
                    return Ok((out, meta));
                }
                Err(err) => {
                    let eligibility = classify(&err);
                    last_err = Some(err);
                    if eligibility == Eligibility::Stop {
                        break;
                    }
                }
            }
        }

        Err(last_err.unwrap_or_else(|| {
            AppError::Other("provider ladder exhausted without an attempt".into())
        }))
    }

    async fn summarize(&self, text: &str) -> AppResult<String> {
        self.run(|entry| {
            let provider = entry.provider.clone();
            async move { provider.summarize(text).await }
        })
        .await
    }

    async fn complete(&self, system: &str, user: &str, temperature: f64) -> AppResult<String> {
        self.run(|entry| {
            let provider = entry.provider.clone();
            async move { provider.complete(system, user, temperature).await }
        })
        .await
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn extracts_status_from_error_messages() {
        assert_eq!(extract_status("OpenAI returned HTTP 429"), Some(429));
        assert_eq!(extract_status("upstream error (HTTP 503)"), Some(503));
        assert_eq!(extract_status("no status here"), None);
    }

    #[test]
    fn transient_statuses_are_retryable() {
        for status in [408u16, 429, 500, 502, 503, 504] {
            assert_eq!(
                classify_status(status),
                Eligibility::Retry,
                "status {status} must be retryable"
            );
        }
    }

    #[test]
    fn credential_and_policy_statuses_are_terminal() {
        for status in [400u16, 401, 403, 404, 422] {
            assert_eq!(
                classify_status(status),
                Eligibility::Stop,
                "status {status} must be terminal"
            );
        }
    }

    #[test]
    fn keychain_and_auth_errors_are_terminal() {
        assert_eq!(classify(&AppError::Keyring("x".into())), Eligibility::Stop);
        assert_eq!(classify(&AppError::Auth("x".into())), Eligibility::Stop);
        assert_eq!(
            classify(&AppError::NotConfigured("x".into())),
            Eligibility::Stop
        );
    }

    #[test]
    fn empty_chain_is_not_configured() {
        assert!(LadderProvider::new(vec![], 1500).is_err());
    }

    /// A provider that always fails with a chosen error message.
    struct Failing {
        id: &'static str,
        message: String,
    }

    #[async_trait]
    impl CleanupProvider for Failing {
        fn id(&self) -> &'static str {
            self.id
        }
        async fn polish(&self, _t: &str, _c: AppCategory) -> AppResult<(String, PolishMeta)> {
            Err(AppError::Other(self.message.clone()))
        }
    }

    /// A provider that always succeeds.
    struct Succeeding {
        id: &'static str,
    }

    #[async_trait]
    impl CleanupProvider for Succeeding {
        fn id(&self) -> &'static str {
            self.id
        }
        async fn polish(&self, t: &str, _c: AppCategory) -> AppResult<(String, PolishMeta)> {
            Ok((t.to_string(), PolishMeta::default()))
        }
    }

    fn entry(id: &str, p: Arc<dyn CleanupProvider>) -> LadderEntry {
        LadderEntry {
            id: id.to_string(),
            provider: p,
        }
    }

    #[tokio::test]
    async fn fails_over_on_a_429_to_the_next_provider() {
        let ladder = LadderProvider::new(
            vec![
                entry(
                    "a",
                    Arc::new(Failing {
                        id: "a",
                        message: "a returned HTTP 429".into(),
                    }),
                ),
                entry("b", Arc::new(Succeeding { id: "b" })),
            ],
            1500,
        )
        .unwrap();
        let (out, meta) = ladder.polish("hello", AppCategory::Default).await.unwrap();
        assert_eq!(out, "hello");
        assert_eq!(meta.attempts, 2);
        assert!(meta.failover);
    }

    #[tokio::test]
    async fn does_not_fail_over_on_a_401() {
        let ladder = LadderProvider::new(
            vec![
                entry(
                    "a",
                    Arc::new(Failing {
                        id: "a",
                        message: "a returned HTTP 401".into(),
                    }),
                ),
                entry("b", Arc::new(Succeeding { id: "b" })),
            ],
            1500,
        )
        .unwrap();
        assert!(ladder.polish("hello", AppCategory::Default).await.is_err());
    }

    /// Records warm-up calls and optionally fails (to prove best-effort).
    struct Warming {
        id: &'static str,
        fail: bool,
        warmed: Arc<std::sync::atomic::AtomicUsize>,
    }

    #[async_trait]
    impl CleanupProvider for Warming {
        fn id(&self) -> &'static str {
            self.id
        }
        async fn polish(&self, t: &str, _c: AppCategory) -> AppResult<(String, PolishMeta)> {
            Ok((t.to_string(), PolishMeta::default()))
        }
        async fn warm_up(&self, _timeout_ms: u64) -> AppResult<()> {
            self.warmed
                .fetch_add(1, std::sync::atomic::Ordering::SeqCst);
            if self.fail {
                Err(AppError::Other("warm failed".into()))
            } else {
                Ok(())
            }
        }
    }

    #[tokio::test]
    async fn warm_up_visits_every_slot_even_if_one_fails() {
        let warmed = Arc::new(std::sync::atomic::AtomicUsize::new(0));
        let ladder = LadderProvider::new(
            vec![
                entry(
                    "a",
                    Arc::new(Warming {
                        id: "a",
                        fail: true,
                        warmed: warmed.clone(),
                    }),
                ),
                entry(
                    "b",
                    Arc::new(Warming {
                        id: "b",
                        fail: false,
                        warmed: warmed.clone(),
                    }),
                ),
            ],
            1500,
        )
        .unwrap();
        ladder.warm_up(5_000).await.unwrap();
        assert_eq!(warmed.load(std::sync::atomic::Ordering::SeqCst), 2);
    }

    #[tokio::test]
    async fn warm_up_default_is_a_noop_for_remote_providers() {
        // `Succeeding` does not override warm_up; the trait default is Ok.
        let provider: Arc<dyn CleanupProvider> = Arc::new(Succeeding { id: "remote" });
        assert!(provider.warm_up(1_000).await.is_ok());
    }
}
