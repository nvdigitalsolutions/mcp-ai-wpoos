// SPDX-License-Identifier: LicenseRef-Proprietary
//! Shared implementation for **local** OpenAI-compatible Stage-2 providers.
//!
//! LM Studio and Ollama both expose an OpenAI-compatible `/v1` surface over
//! plain `http://localhost` (no auth by default, optional bearer token for a
//! remote/headless server), support `GET /v1/models` discovery, and can cold-
//! load/idle-evict a model. This module owns that common behaviour; each
//! provider (`lm_studio`, `ollama`) is a thin wrapper that supplies the
//! server-specific defaults, labels, and keychain key.

use serde::Serialize;

use crate::cleanup::providers::openai_shape;
use crate::cleanup::providers::PolishMeta;
use crate::config::AppCategory;
use crate::error::{AppError, AppResult};

/// Server-specific identity for a local OpenAI-compatible backend.
///
/// Values stay user-facing in error messages and connection-test results, so
/// they are chosen to read naturally ("LM Studio", "Ollama").
#[derive(Debug, Clone, Copy)]
pub struct LocalKind {
    /// Display name in messages ("LM Studio", "Ollama").
    pub name: &'static str,
    /// Provider id recorded in transcripts/history (`lm_studio`, `ollama`).
    pub id: &'static str,
    /// Whether the server requires a bearer token on every request (Unsloth
    /// Studio does; LM Studio/Ollama do not). When true and no token is stored,
    /// construction fails with an actionable auth error instead of sending an
    /// unauthenticated request.
    pub requires_auth: bool,
    /// Whether to send the Unsloth safety fields on every request:
    /// `enable_tools: false` (server-side Python/terminal/web-search runs on the
    /// host) and `enable_thinking: false` (Unsloth defaults thinking on, which
    /// would blow a ~1.5 s polish budget).
    pub unsloth_safety: bool,
}

/// Result of the Settings-wizard connectivity + model-discovery test.
#[derive(Debug, Clone, Serialize)]
pub struct LocalConnectionTest {
    pub ok: bool,
    pub message: String,
    /// Model identifiers reported by `GET /v1/models`.
    pub models: Vec<String>,
    /// The single loaded model, when exactly one is loaded (LM Studio serves
    /// it regardless of the request `model` field in that case).
    pub recommended_model: Option<String>,
}

/// A local OpenAI-compatible polish provider (LM Studio / Ollama).
pub struct LocalOpenAiProvider {
    pub(crate) kind: LocalKind,
    pub(crate) http: reqwest::Client,
    pub(crate) base_url: String,
    pub(crate) model: String,
    /// Cold-load budget (ms): a separate timeout for a Just-In-Time model
    /// load the user opted into via Settings. Distinct from
    /// `cleanup.wait_for_llm_ms` (which bounds the *whole* polish). 0 = no
    /// extra budget on top of the request client default.
    pub(crate) load_timeout_ms: u64,
}

impl LocalOpenAiProvider {
    /// Build the client, enforcing the local/plain-http vs remote/https
    /// invariant and attaching the optional bearer token.
    pub fn new(
        kind: LocalKind,
        base_url: &str,
        model: &str,
        load_timeout_ms: u64,
        token: Option<String>,
    ) -> AppResult<Self> {
        let base_url = base_url.trim().trim_end_matches('/').to_string();
        // Local servers may be plain http; remote/headless must be https.
        let https_ok = base_url.starts_with("https://");
        let localhost_ok =
            base_url.starts_with("http://localhost") || base_url.starts_with("http://127.0.0.1");
        if !https_ok && !localhost_ok {
            return Err(AppError::Auth(format!(
                "{} server must be http://localhost (local) or https:// (remote)",
                kind.name
            )));
        }

        let mut builder = reqwest::Client::builder();
        let has_token = token
            .as_deref()
            .map(|t| !t.trim().is_empty())
            .unwrap_or(false);
        // Unsloth requires an API key on every request; fail early with an
        // actionable message rather than sending an unauthenticated request.
        if kind.requires_auth && !has_token {
            return Err(AppError::Auth(format!(
                "{} requires an API key — create one in Unsloth → Settings → API \
                 and paste the sk-unsloth-… value in Settings",
                kind.name
            )));
        }
        // Optional bearer token (remote/headless server only).
        if let Some(token) = token {
            let token = token.trim();
            if !token.is_empty() {
                let mut auth = reqwest::header::HeaderValue::from_str(&format!("Bearer {token}"))
                    .map_err(|_| AppError::Auth("invalid bearer token".into()))?;
                auth.set_sensitive(true);
                let mut headers = reqwest::header::HeaderMap::new();
                headers.insert(reqwest::header::AUTHORIZATION, auth);
                builder = builder.default_headers(headers);
            }
        }
        // A soft default so a hung local server can't block the polish path
        // forever even when the user left the budget at 0.
        builder = builder.timeout(std::time::Duration::from_secs(60));
        let http = builder.build()?;

        Ok(Self {
            kind,
            http,
            base_url,
            model: model.to_string(),
            load_timeout_ms,
        })
    }

    /// The model identifier this provider will request (empty = let the
    /// local server pick its single loaded model).
    pub(crate) fn model(&self) -> &str {
        &self.model
    }

    /// Apply the Unsloth safety fields to a chat request body. For LM Studio /
    /// Ollama (`unsloth_safety == false`) this is a no-op. For Unsloth we send
    /// `enable_tools: false` on every request (server-side Python/terminal/
    /// web-search runs on the host) and `enable_thinking: false` (Unsloth
    /// defaults thinking on, which would blow the ~1.5 s polish budget).
    /// Never send `enabled_tools` or `session_id`.
    pub(crate) fn apply_safety(&self, body: &mut serde_json::Value) {
        if self.kind.unsloth_safety {
            body["enable_tools"] = serde_json::json!(false);
            body["enable_thinking"] = serde_json::json!(false);
        }
    }

    /// Discover models and test connectivity against `GET /v1/models`.
    pub async fn test_connection(&self) -> LocalConnectionTest {
        let url = format!("{}/models", self.base_url);
        let resp = match self.http.get(&url).send().await {
            Ok(r) => r,
            Err(e) => {
                let hint = if e.is_connect() || e.is_timeout() {
                    format!(
                        "{} is not reachable — is it running with the server started?",
                        self.kind.name
                    )
                } else {
                    "request failed".to_string()
                };
                return LocalConnectionTest {
                    ok: false,
                    message: format!("{hint} ({e})"),
                    models: Vec::new(),
                    recommended_model: None,
                };
            }
        };
        let status = resp.status().as_u16();
        if status == 404 {
            return LocalConnectionTest {
                ok: false,
                message: "got HTTP 404 — the base URL should include the /v1 path".into(),
                models: Vec::new(),
                recommended_model: None,
            };
        }
        if !resp.status().is_success() {
            return LocalConnectionTest {
                ok: false,
                message: format!("unexpected HTTP {status} from {url}"),
                models: Vec::new(),
                recommended_model: None,
            };
        }
        match resp.json::<serde_json::Value>().await {
            Ok(payload) => {
                let models = parse_models(&payload);
                if models.is_empty() {
                    LocalConnectionTest {
                        ok: false,
                        message: format!(
                            "server reached, but no models are loaded — load a model in {}\
                             first, or pull one",
                            self.kind.name
                        ),
                        models: Vec::new(),
                        recommended_model: None,
                    }
                } else {
                    let recommended = (models.len() == 1).then(|| models[0].clone());
                    LocalConnectionTest {
                        ok: true,
                        message: format!("connected; {} model(s) discovered", models.len()),
                        models,
                        recommended_model: recommended,
                    }
                }
            }
            Err(e) => LocalConnectionTest {
                ok: false,
                message: format!("could not parse the /v1/models response: {e}"),
                models: Vec::new(),
                recommended_model: None,
            },
        }
    }

    /// Warm the local model so the first real polish does not pay the
    /// cold-load cost (a local server loads a model on first use).
    ///
    /// Sends a minimal completion request (one token, tiny prompt).
    /// Best-effort: the caller ignores the result, and a failure only
    /// means the model stays cold. The timeout is deliberately generous
    /// (cold models take tens of seconds) and is *not* `wait_for_llm_ms`,
    /// which bounds a live polish call. An empty `model` lets the server
    /// pick its single loaded model, same as `polish`.
    pub async fn warm_up(&self, timeout_ms: u64) -> AppResult<()> {
        if !self.is_local() {
            // A remote/provider call would cost money and has no cold-load.
            return Ok(());
        }
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let url = format!("{}/chat/completions", self.base_url);
        let mut body = openai_shape::build_chat_body(model, "warm", AppCategory::Default, 0.0);
        body["max_tokens"] = serde_json::json!(1);
        self.apply_safety(&mut body);

        let timeout = std::time::Duration::from_millis(timeout_ms.max(1_000));
        let send = self.http.post(&url).json(&body).send();
        match tokio::time::timeout(timeout, send).await {
            Ok(Ok(resp)) if resp.status().is_success() => Ok(()),
            Ok(Ok(resp)) => Err(AppError::Other(format!(
                "{} warm-up returned HTTP {}",
                self.kind.name,
                resp.status().as_u16()
            ))),
            Ok(Err(e)) => Err(self.map_send_error(e)),
            Err(_) => Err(AppError::Other(format!(
                "{} warm-up timed out after {} ms",
                self.kind.name, timeout_ms
            ))),
        }
    }

    /// True when the base URL is a loopback server (no cold-load elsewhere).
    fn is_local(&self) -> bool {
        let base = self.base_url.as_str();
        base.starts_with("http://localhost") || base.starts_with("http://127.0.0.1")
    }

    /// Run a polish round-trip against `/v1/chat/completions`.
    pub async fn polish(
        &self,
        text: &str,
        category: AppCategory,
    ) -> AppResult<(String, PolishMeta)> {
        // `model` is omitted when empty, so the server serves its single
        // loaded model. Temperature stays low: transcript cleanup is
        // deterministic editing.
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let mut body = openai_shape::build_chat_body(model, text, category, 0.1);
        self.apply_safety(&mut body);
        let url = format!("{}/chat/completions", self.base_url);

        // Measure the round-trip: `total_ms` from just before send to parsed
        // reply; `ttft_ms` from send to the response headers (first byte).
        let total_start = std::time::Instant::now();
        let send_fut = self.http.post(&url).json(&body).send();
        let resp = if self.load_timeout_ms > 0 {
            match tokio::time::timeout(
                std::time::Duration::from_millis(self.load_timeout_ms),
                send_fut,
            )
            .await
            {
                Ok(Ok(r)) => r,
                Ok(Err(e)) => return Err(self.map_send_error(e)),
                Err(_) => {
                    return Err(AppError::Other(format!(
                        "{} did not respond within the {} ms cold-load budget — the model \
                         may still be loading; raise Load timeout in Settings",
                        self.kind.name, self.load_timeout_ms
                    )));
                }
            }
        } else {
            match send_fut.await {
                Ok(r) => r,
                Err(e) => return Err(self.map_send_error(e)),
            }
        };
        let ttft_ms = total_start.elapsed().as_millis() as i64;

        let status = resp.status().as_u16();
        if status == 400 {
            return Err(AppError::Other(format!(
                "{} rejected the request (HTTP 400) — the model identifier may be unknown; \
                 use one from Test connection, or load it first",
                self.kind.name
            )));
        }
        if status == 404 {
            return Err(AppError::Other(
                "got HTTP 404 — the base URL should include the /v1 path".into(),
            ));
        }
        if !resp.status().is_success() {
            return Err(AppError::Other(format!(
                "{} returned HTTP {status}",
                self.kind.name
            )));
        }
        let payload: serde_json::Value = resp.json().await?;
        let total_ms = total_start.elapsed().as_millis() as i64;
        let content = openai_shape::parse_chat_response(&payload)?;
        let meta = PolishMeta {
            ttft_ms: Some(ttft_ms),
            total_ms: Some(total_ms),
            ..PolishMeta::default()
        };
        Ok((content, meta))
    }

    fn map_send_error(&self, e: reqwest::Error) -> AppError {
        let hint = if e.is_connect() || e.is_timeout() {
            format!(
                "{} is not reachable — is it running with the server started?",
                self.kind.name
            )
        } else {
            format!("{} request failed", self.kind.name)
        };
        AppError::Other(format!("{hint}: {e}"))
    }

    /// Produce a structured summary of a (long) transcript. Mirrors `polish`
    /// but uses the summarization prompt and does not carry timing metadata.
    pub async fn summarize(&self, text: &str) -> AppResult<String> {
        self.complete(openai_shape::summarize_prompt(), text, 0.0)
            .await
    }

    /// Generic single-turn completion: an arbitrary system prompt plus user
    /// text, returning the assistant reply. This is the raw building block the
    /// browser agent (§5a) uses to ask the model for a *tool call* — distinct
    /// from `polish` (fixed editor prompt, timing metadata) and `summarize`
    /// (fixed summarizer prompt). Does not carry `PolishMeta`.
    pub async fn complete(&self, system: &str, user: &str, temperature: f64) -> AppResult<String> {
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let mut body = openai_shape::build_chat_body_with_system(model, user, system, temperature);
        self.apply_safety(&mut body);
        let url = format!("{}/chat/completions", self.base_url);
        let resp = match self.http.post(&url).json(&body).send().await {
            Ok(r) => r,
            Err(e) => return Err(self.map_send_error(e)),
        };
        let status = resp.status().as_u16();
        if status == 400 {
            return Err(AppError::Other(format!(
                "{} rejected the completion request (HTTP 400)",
                self.kind.name
            )));
        }
        if status == 404 {
            return Err(AppError::Other(
                "got HTTP 404 — the base URL should include the /v1 path".into(),
            ));
        }
        if !resp.status().is_success() {
            return Err(AppError::Other(format!(
                "{} returned HTTP {status}",
                self.kind.name
            )));
        }
        let payload: serde_json::Value = resp.json().await?;
        openai_shape::parse_chat_response(&payload)
    }

    /// Identify the object in a single image crop (Proposal 076 vision polish).
    /// `image_data_uri` is a base64 data-URI PNG. Returns the raw assistant
    /// text; the caller parses `{label, confidence}` via
    /// `openai_shape::parse_label_response`.
    #[cfg(feature = "vision")]
    pub async fn describe_crop(&self, image_data_uri: &str) -> AppResult<String> {
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let body = openai_shape::build_vision_body(
            model,
            openai_shape::vision_polish_prompt(),
            image_data_uri,
            0.0,
        );
        self.post_vision(&body).await
    }

    /// Answer a question about a crop the user is pointing at (Proposal 153
    /// §7.2, deictic grounding). Returns the raw assistant text; the caller
    /// trims it. Shares the vision transport and the same endpoint/error
    /// mapping, but carries the deictic prompt (which restates the
    /// no-face-identification bright line).
    #[cfg(feature = "gestures")]
    pub async fn ask_crop(&self, image_data_uri: &str, question: &str) -> AppResult<String> {
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let body = openai_shape::build_vision_body(
            model,
            &openai_shape::deictic_prompt(question),
            image_data_uri,
            // Low but non-zero: a factual look at the crop, not a creative one.
            0.1,
        );
        self.post_vision(&body).await
    }

    /// Correct OCR text against a page image (Proposal 109 §3.8 polish).
    #[cfg(feature = "document")]
    /// `image_data_uri` is a base64 data-URI PNG of the page; `text` is the
    /// deterministic OCR output. Returns the raw assistant text — the caller
    /// strips any fences defensively.
    pub async fn correct_ocr(&self, image_data_uri: &str, text: &str) -> AppResult<String> {
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let body = openai_shape::build_vision_body(
            model,
            &openai_shape::ocr_polish_prompt(text),
            image_data_uri,
            0.1,
        );
        self.post_vision(&body).await
    }

    /// Full-page document understanding (Proposal 111): the page image plus
    /// the official grounding prompt; returns the model's fence-stripped
    /// Markdown.
    #[cfg(feature = "document")]
    pub async fn understand_document(
        &self,
        image_data_uri: &str,
        prior_text: &str,
    ) -> AppResult<String> {
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let body = openai_shape::build_document_model_body(model, image_data_uri, prior_text);
        let raw = self.post_vision(&body).await?;
        Ok(openai_shape::parse_document_model_reply(&raw))
    }

    /// Full-page document understanding via Ollama's NATIVE `/api/chat`
    /// endpoint. See `build_document_model_body_native` for why the compat
    /// mount is unreliable for the deepseekocr architecture. The native
    /// mount sits beside the compat mount: `<base without /v1>/api/chat`.
    #[cfg(feature = "document")]
    pub async fn understand_document_native(
        &self,
        image_data_uri: &str,
        prior_text: &str,
    ) -> AppResult<String> {
        let b64 = image_data_uri
            .strip_prefix("data:image/png;base64,")
            .ok_or_else(|| {
                AppError::Document("expected a PNG data-URI for the native endpoint".into())
            })?;
        let model = if self.model.is_empty() {
            None
        } else {
            Some(self.model.as_str())
        };
        let body = openai_shape::build_document_model_body_native(model, b64, prior_text);
        let base = self.base_url.trim_end_matches('/');
        let url = match base.strip_suffix("/v1") {
            Some(host) => format!("{host}/api/chat"),
            None => format!("{base}/api/chat"),
        };
        let resp = match self.http.post(&url).json(&body).send().await {
            Ok(r) => r,
            Err(e) => return Err(self.map_send_error(e)),
        };
        let status = resp.status().as_u16();
        if !resp.status().is_success() {
            return Err(AppError::Other(format!(
                "{} returned HTTP {status} from the native endpoint",
                self.kind.name
            )));
        }
        let payload: serde_json::Value = resp.json().await?;
        Ok(openai_shape::parse_document_model_native_reply(&payload))
    }

    /// Shared multimodal POST (the polish flavours differ only in prompt).
    #[cfg(any(feature = "vision", feature = "document", feature = "gestures"))]
    async fn post_vision(&self, body: &serde_json::Value) -> AppResult<String> {
        let url = format!("{}/chat/completions", self.base_url);
        let resp = match self.http.post(&url).json(body).send().await {
            Ok(r) => r,
            Err(e) => return Err(self.map_send_error(e)),
        };
        let status = resp.status().as_u16();
        if status == 400 {
            return Err(AppError::Other(format!(
                "{} rejected the vision request (HTTP 400) — the model may not be vision-capable; use a multimodal model such as Qwen2.5-VL",
                self.kind.name
            )));
        }
        if status == 404 {
            return Err(AppError::Other(
                "got HTTP 404 — the base URL should include the /v1 path".into(),
            ));
        }
        if !resp.status().is_success() {
            return Err(AppError::Other(format!(
                "{} returned HTTP {status}",
                self.kind.name
            )));
        }
        let payload: serde_json::Value = resp.json().await?;
        openai_shape::parse_chat_response(&payload)
    }
}

/// Extract model identifiers from an OpenAI-compatible `{ data: [{ id, … }] }`.
fn parse_models(payload: &serde_json::Value) -> Vec<String> {
    payload
        .get("data")
        .and_then(|d| d.as_array())
        .map(|items| {
            items
                .iter()
                .filter_map(|m| m.get("id").and_then(|v| v.as_str()).map(str::to_string))
                .collect()
        })
        .unwrap_or_default()
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn parses_openai_compat_model_list() {
        let payload = serde_json::json!({
            "object": "list",
            "data": [
                { "id": "qwen2.5-7b-instruct", "object": "model" },
                { "id": "llama3.2", "object": "model" }
            ]
        });
        let models = parse_models(&payload);
        assert_eq!(models.len(), 2);
        assert_eq!(models[0], "qwen2.5-7b-instruct");
    }

    #[test]
    fn empty_model_list_is_empty() {
        assert!(parse_models(&serde_json::json!({ "data": [] })).is_empty());
        assert!(parse_models(&serde_json::json!({})).is_empty());
    }

    #[test]
    fn rejects_non_local_http_url() {
        let kind = LocalKind {
            name: "Ollama",
            id: "ollama",
            requires_auth: false,
            unsloth_safety: false,
        };
        match LocalOpenAiProvider::new(kind, "http://192.168.1.10:11434/v1", "", 0, None) {
            Ok(_) => panic!("expected non-local http URL to be rejected"),
            Err(err) => assert!(err.to_string().contains("http://localhost")),
        }
    }

    #[test]
    fn unsloth_requires_a_key() {
        let kind = LocalKind {
            name: "Unsloth",
            id: "unsloth",
            requires_auth: true,
            unsloth_safety: true,
        };
        // No key → auth error at construction, not an unauthenticated request.
        let err = match LocalOpenAiProvider::new(kind, "http://localhost:8888/v1", "", 0, None) {
            Ok(_) => panic!("expected auth error for missing Unsloth key"),
            Err(e) => e,
        };
        assert!(err.to_string().contains("requires an API key"));
        // An empty/blank key is treated as missing.
        assert!(LocalOpenAiProvider::new(
            kind,
            "http://localhost:8888/v1",
            "",
            0,
            Some("   ".into())
        )
        .is_err());
        // A real key constructs fine.
        assert!(LocalOpenAiProvider::new(
            kind,
            "http://localhost:8888/v1",
            "",
            0,
            Some("sk-unsloth-abc123".into()),
        )
        .is_ok());
    }

    #[test]
    fn unsloth_safety_fields_are_injected() {
        let kind = LocalKind {
            name: "Unsloth",
            id: "unsloth",
            requires_auth: true,
            unsloth_safety: true,
        };
        let provider = LocalOpenAiProvider::new(
            kind,
            "http://localhost:8888/v1",
            "unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL",
            0,
            Some("sk-unsloth-abc123".into()),
        )
        .expect("provider builds with a key");
        let mut body = serde_json::json!({"model": "default", "messages": []});
        provider.apply_safety(&mut body);
        assert_eq!(body["enable_tools"], serde_json::json!(false));
        assert_eq!(body["enable_thinking"], serde_json::json!(false));
    }

    #[test]
    fn lm_studio_safety_fields_are_not_injected() {
        let kind = LocalKind {
            name: "LM Studio",
            id: "lm_studio",
            requires_auth: false,
            unsloth_safety: false,
        };
        let provider =
            LocalOpenAiProvider::new(kind, "http://localhost:1234/v1", "", 0, None).unwrap();
        let mut body = serde_json::json!({"model": "default", "messages": []});
        provider.apply_safety(&mut body);
        assert!(body.get("enable_tools").is_none());
        assert!(body.get("enable_thinking").is_none());
    }

    #[test]
    fn tolerates_model_list_without_optional_fields() {
        // Unsloth's /v1/models may omit `loaded`/`owned_by`; ids may carry
        // `/` and `:` (unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL).
        let payload = serde_json::json!({
            "object": "list",
            "data": [
                { "id": "unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL", "loaded": true },
                { "id": "Qwen4-35B-A3B-GGUF" },
                { "id": "default" }
            ]
        });
        let models = parse_models(&payload);
        assert_eq!(models.len(), 3);
        assert_eq!(models[0], "unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL");
    }
}
