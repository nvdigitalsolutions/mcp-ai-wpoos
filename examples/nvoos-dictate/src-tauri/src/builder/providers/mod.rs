// SPDX-License-Identifier: LicenseRef-Proprietary
//! Provider selection, capability negotiation, and the network boundary.
//!
//! The only network calls in the builder live here. Everything before this
//! layer is deterministic and offline.

pub mod anthropic;
pub mod keys;
pub mod openai_compat;

use crate::builder::error::BuilderError;
use serde_json::Value;
use std::time::Duration;

/// A narrative provider. Sources are *not* providers.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum Provider {
    Ollama,
    LmStudio,
    OpenAi,
    Anthropic,
}

impl Provider {
    pub fn parse(value: &str) -> Option<Provider> {
        match value.trim().to_ascii_lowercase().as_str() {
            "ollama" => Some(Provider::Ollama),
            "lmstudio" | "lm-studio" | "lm_studio" => Some(Provider::LmStudio),
            "openai" | "open-ai" => Some(Provider::OpenAi),
            "anthropic" | "claude" => Some(Provider::Anthropic),
            _ => None,
        }
    }

    pub fn as_str(self) -> &'static str {
        match self {
            Provider::Ollama => "ollama",
            Provider::LmStudio => "lmstudio",
            Provider::OpenAi => "openai",
            Provider::Anthropic => "anthropic",
        }
    }

    /// A provider is local by *kind*. The URL is checked separately.
    pub fn is_local(self) -> bool {
        matches!(self, Provider::Ollama | Provider::LmStudio)
    }

    /// Base URL, with an environment override for self-hosted or LAN setups.
    pub fn base_url(self) -> String {
        let env_name = match self {
            Provider::Ollama => "OLLAMA_BASE_URL",
            Provider::LmStudio => "LMSTUDIO_BASE_URL",
            Provider::OpenAi => "OPENAI_BASE_URL",
            Provider::Anthropic => "ANTHROPIC_BASE_URL",
        };
        if let Ok(value) = std::env::var(env_name) {
            if !value.trim().is_empty() {
                return value;
            }
        }
        match self {
            Provider::Ollama => "http://localhost:11434/v1".into(),
            Provider::LmStudio => "http://localhost:1234/v1".into(),
            Provider::OpenAi => "https://api.openai.com/v1".into(),
            Provider::Anthropic => "https://api.anthropic.com/v1".into(),
        }
    }
}

/// How a provider is asked to constrain its output.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum StructuredMode {
    JsonSchema,
    JsonObject,
    PromptOnly,
}

impl StructuredMode {
    pub fn as_str(self) -> &'static str {
        match self {
            StructuredMode::JsonSchema => "json_schema",
            StructuredMode::JsonObject => "json_object",
            StructuredMode::PromptOnly => "prompt_only",
        }
    }
}

/// The negotiation ladder, most-constrained first.
///
/// Ollama starts at JSON mode because its documentation describes JSON mode
/// rather than guaranteed schema adherence. Anthropic has no documented
/// `json_object` mode, so it drops straight to prompt-only.
pub fn levels(provider: Provider) -> &'static [StructuredMode] {
    match provider {
        Provider::Ollama => &[StructuredMode::JsonObject, StructuredMode::PromptOnly],
        Provider::LmStudio | Provider::OpenAi => &[
            StructuredMode::JsonSchema,
            StructuredMode::JsonObject,
            StructuredMode::PromptOnly,
        ],
        Provider::Anthropic => &[StructuredMode::JsonSchema, StructuredMode::PromptOnly],
    }
}

/// A narrative request after CLI parsing and gating.
#[derive(Debug, Clone)]
pub struct ProviderConfig {
    pub provider: Provider,
    pub model: String,
    pub allow_remote: bool,
}

/// True only for loopback hosts (`localhost`, `127.0.0.1`, `::1`).
pub fn is_loopback_url(base: &str) -> bool {
    let Ok(url) = reqwest::Url::parse(base) else {
        return false;
    };
    match url.host_str() {
        Some("localhost") => true,
        Some(host) => host == "127.0.0.1" || host == "::1" || host == "[::1]",
        None => false,
    }
}

/// Host to print before a call, or `invalid-url`.
pub fn destination_host(base: &str) -> String {
    reqwest::Url::parse(base)
        .ok()
        .and_then(|u| u.host_str().map(str::to_string))
        .unwrap_or_else(|| "invalid-url".to_string())
}

/// The effective gate: local kind **and** loopback URL, or explicit consent.
pub fn ensure_allowed(cfg: &ProviderConfig) -> Result<String, BuilderError> {
    let base = cfg.provider.base_url();
    let local = cfg.provider.is_local() && is_loopback_url(&base);
    if !local && !cfg.allow_remote {
        return Err(BuilderError::RemoteNotAllowed);
    }
    Ok(base)
}

enum SendError {
    Rejected(u16, String),
    Transport(String),
}

async fn post_json(
    client: &reqwest::Client,
    url: &str,
    headers: &[(&str, String)],
    body: &Value,
) -> Result<Value, SendError> {
    let mut request = client.post(url).json(body);
    for (name, value) in headers {
        request = request.header(*name, value);
    }
    let response = request
        .send()
        .await
        .map_err(|e| SendError::Transport(e.to_string()))?;
    let status = response.status();
    if !status.is_success() {
        let text = response.text().await.unwrap_or_default();
        let snippet: String = text.chars().take(500).collect();
        return Err(SendError::Rejected(status.as_u16(), snippet));
    }
    response
        .json::<Value>()
        .await
        .map_err(|e| SendError::Transport(format!("invalid JSON response: {e}")))
}

fn headers_for(provider: Provider, key: &keys::Secret) -> Vec<(&'static str, String)> {
    match provider {
        Provider::Anthropic => vec![
            ("x-api-key", key.expose().to_string()),
            (
                "anthropic-version",
                anthropic::ANTHROPIC_VERSION.to_string(),
            ),
        ],
        _ => vec![("Authorization", format!("Bearer {}", key.expose()))],
    }
}

fn body_for(
    provider: Provider,
    model: &str,
    system: &str,
    user: &str,
    schema: &Value,
    mode: StructuredMode,
) -> Value {
    match provider {
        Provider::Anthropic => anthropic::body(model, system, user, schema, mode),
        Provider::OpenAi => {
            openai_compat::body(model, system, user, schema, mode, "max_completion_tokens")
        }
        _ => openai_compat::body(model, system, user, schema, mode, "max_tokens"),
    }
}

fn url_for(provider: Provider, base: &str) -> String {
    match provider {
        Provider::Anthropic => anthropic::messages_url(base),
        _ => openai_compat::chat_url(base),
    }
}

fn parse_for(provider: Provider, body: &Value) -> Result<String, BuilderError> {
    match provider {
        Provider::Anthropic => anthropic::parse_response(body),
        _ => openai_compat::parse_response(body),
    }
}

/// Call the provider, downgrading structured output only on a documented
/// schema rejection. Returns the raw text and the level that produced it.
pub async fn narrate(
    cfg: &ProviderConfig,
    system: &str,
    user: &str,
    schema: &Value,
) -> Result<(String, StructuredMode), BuilderError> {
    let base = ensure_allowed(cfg)?;
    let key = keys::resolve(cfg.provider)?;
    let client = reqwest::Client::builder()
        .timeout(Duration::from_secs(120))
        .build()
        .map_err(|e| BuilderError::ProviderUnavailable(e.to_string()))?;

    let url = url_for(cfg.provider, &base);
    let headers = headers_for(cfg.provider, &key);

    for mode in levels(cfg.provider) {
        let body = body_for(cfg.provider, &cfg.model, system, user, schema, *mode);
        match post_json(&client, &url, &headers, &body).await {
            Ok(value) => {
                let text = parse_for(cfg.provider, &value)?;
                return Ok((text, *mode));
            }
            Err(SendError::Rejected(status, _)) if status == 400 || status == 422 => {
                // Schema unsupported at this level: downgrade once and retry.
                continue;
            }
            Err(SendError::Rejected(status, snippet)) => {
                return Err(BuilderError::ProviderRejected(format!(
                    "HTTP {status}: {snippet}"
                )))
            }
            Err(SendError::Transport(message)) => {
                return Err(BuilderError::ProviderUnavailable(message))
            }
        }
    }

    Err(BuilderError::ProviderRejected(
        "every structured-output level was rejected".into(),
    ))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn provider_aliases_are_stable() {
        assert_eq!(Provider::parse("lm-studio"), Some(Provider::LmStudio));
        assert_eq!(Provider::parse("Claude"), Some(Provider::Anthropic));
        assert_eq!(Provider::parse("nope"), None);
        assert_eq!(Provider::Ollama.as_str(), "ollama");
    }

    #[test]
    fn ladder_starts_where_documentation_says() {
        assert_eq!(levels(Provider::Ollama)[0], StructuredMode::JsonObject);
        assert_eq!(levels(Provider::LmStudio)[0], StructuredMode::JsonSchema);
        assert_eq!(levels(Provider::OpenAi)[0], StructuredMode::JsonSchema);
        assert_eq!(levels(Provider::Anthropic)[0], StructuredMode::JsonSchema);
        assert_eq!(
            *levels(Provider::Anthropic).last().unwrap(),
            StructuredMode::PromptOnly
        );
    }

    #[test]
    fn loopback_detection_is_exact() {
        assert!(is_loopback_url("http://localhost:11434/v1"));
        assert!(is_loopback_url("http://127.0.0.1:1234/v1"));
        assert!(is_loopback_url("http://[::1]:11434/v1"));
        assert!(!is_loopback_url("http://192.168.1.10:11434/v1"));
        assert!(!is_loopback_url("https://api.openai.com/v1"));
        assert!(!is_loopback_url("not a url"));
    }

    #[tokio::test]
    async fn remote_without_consent_fails_before_any_request() {
        let cfg = ProviderConfig {
            provider: Provider::OpenAi,
            model: "gpt".into(),
            allow_remote: false,
        };
        let err = narrate(&cfg, "s", "u", &serde_json::json!({}))
            .await
            .unwrap_err();
        assert!(matches!(err, BuilderError::RemoteNotAllowed));
    }

    #[tokio::test]
    async fn a_local_provider_pointed_at_a_lan_host_needs_consent() {
        std::env::set_var("OLLAMA_BASE_URL", "http://192.168.1.10:11434/v1");
        let cfg = ProviderConfig {
            provider: Provider::Ollama,
            model: "llama3.2".into(),
            allow_remote: false,
        };
        let err = narrate(&cfg, "s", "u", &serde_json::json!({}))
            .await
            .unwrap_err();
        std::env::remove_var("OLLAMA_BASE_URL");
        assert!(matches!(err, BuilderError::RemoteNotAllowed));
    }
}
