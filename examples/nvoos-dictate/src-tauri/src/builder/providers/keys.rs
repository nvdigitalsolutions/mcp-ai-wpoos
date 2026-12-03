// SPDX-License-Identifier: LicenseRef-Proprietary
//! API-key lookup. Keys are read from the environment for the duration of a
//! run and never persisted, serialised, or printed.
//!
//! `Secret` deliberately does not implement `Serialize`, and its `Debug` is
//! redacted, so a key cannot reach `stats.json`, a log line, or an error
//! string by accident.

use super::Provider;
use crate::builder::error::BuilderError;

/// A credential that refuses to describe itself.
#[derive(Clone)]
pub struct Secret(String);

impl Secret {
    pub fn new(value: impl Into<String>) -> Self {
        Self(value.into())
    }

    /// Read the value for exactly one request.
    pub fn expose(&self) -> &str {
        &self.0
    }

    pub fn is_empty(&self) -> bool {
        self.0.is_empty()
    }
}

impl std::fmt::Debug for Secret {
    fn fmt(&self, f: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        f.write_str("Secret([REDACTED])")
    }
}

/// Environment variable that carries each provider's key.
pub fn env_var(provider: Provider) -> &'static str {
    match provider {
        Provider::Ollama => "OLLAMA_API_KEY",
        Provider::LmStudio => "LMSTUDIO_API_KEY",
        Provider::OpenAi => "OPENAI_API_KEY",
        Provider::Anthropic => "ANTHROPIC_API_KEY",
    }
}

/// Resolve the key for a provider.
///
/// Local providers accept a placeholder key (both servers ignore it), but an
/// explicit env var is honoured when present. Remote providers fail closed.
pub fn resolve(provider: Provider) -> Result<Secret, BuilderError> {
    if let Ok(value) = std::env::var(env_var(provider)) {
        if !value.trim().is_empty() {
            return Ok(Secret::new(value));
        }
    }
    match provider {
        Provider::Ollama => Ok(Secret::new("ollama")),
        Provider::LmStudio => Ok(Secret::new("lmstudio")),
        Provider::OpenAi | Provider::Anthropic => Err(BuilderError::ProviderUnavailable(format!(
            "{} is not set",
            env_var(provider)
        ))),
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn local_providers_get_a_placeholder() {
        // These env vars are not set in the test environment.
        let secret = resolve(Provider::Ollama).unwrap();
        assert!(!secret.is_empty());
    }

    #[test]
    fn debug_never_prints_the_value() {
        let secret = Secret::new("sk-super-secret-value");
        let rendered = format!("{secret:?}");
        assert!(!rendered.contains("super-secret"));
        assert!(rendered.contains("REDACTED"));
    }

    #[test]
    fn remote_providers_fail_closed_without_a_key() {
        std::env::remove_var("OPENAI_API_KEY");
        let err = resolve(Provider::OpenAi).unwrap_err();
        assert!(matches!(err, BuilderError::ProviderUnavailable(_)));
        // The error names the variable, never a value.
        assert!(format!("{err}").contains("OPENAI_API_KEY"));
    }
}
