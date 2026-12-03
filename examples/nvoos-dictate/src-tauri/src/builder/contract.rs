// SPDX-License-Identifier: LicenseRef-Proprietary
//! Versioned contract identifiers, schema fingerprints, and the published
//! `stats.json` JSON Schema.

use crate::builder::model::Source;
use sha2::{Digest, Sha256};
use std::path::Path;

/// `stats.json` contract identifier. A formula or shape change is breaking.
pub const STATS_CONTRACT: &str = "nvoos.builder.stats/1";

/// Metric catalogue identifier.
pub const METRICS_VERSION: &str = "nvoos.builder.metrics/1";

/// Tool name recorded in every artifact.
pub const TOOL_NAME: &str = "nvoos-cognition-builder";

/// Crate version, so a report can be tied to a release.
pub fn tool_version() -> &'static str {
    env!("CARGO_PKG_VERSION")
}

/// SHA-256 over ordered parts, rendered as `sha256:<hex>`.
///
/// Parts are separated by NUL so `["ab", "c"]` and `["a", "bc"]` differ.
pub fn fingerprint(parts: &[&str]) -> String {
    let mut hasher = Sha256::new();
    for (i, part) in parts.iter().enumerate() {
        if i > 0 {
            hasher.update([0u8]);
        }
        hasher.update(part.as_bytes());
    }
    format!("sha256:{}", hex::encode(hasher.finalize()))
}

/// Fingerprint of a filesystem path, never the path itself.
pub fn path_hash(path: &Path) -> String {
    fingerprint(&[&path.to_string_lossy()])
}

/// Fingerprint of a source's observed shape: ordered column/key names plus
/// any recorded format versions.
pub fn schema_fingerprint(kind: Source, shape: &[String], versions: &[String]) -> String {
    let mut parts: Vec<&str> = Vec::with_capacity(shape.len() + 2);
    parts.push(kind.as_str());
    parts.extend(shape.iter().map(String::as_str));
    parts.extend(versions.iter().map(String::as_str));
    fingerprint(&parts)
}

/// Published JSON Schema for `stats.json`.
///
/// The schema is intentionally permissive inside `facts` (metric blocks are
/// versioned by `metrics_version`), but strict about the envelope: a consumer
/// can rely on every top-level key and on the observation/suppression shapes.
pub const STATS_SCHEMA: &str = r#"{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "$id": "https://nvoos.pro/schemas/nvoos.builder.stats.v1.schema.json",
  "title": "NV oOS builder profile stats (nvoos.builder.stats/1)",
  "type": "object",
  "additionalProperties": false,
  "required": [
    "contract",
    "generated_at",
    "tool",
    "sources",
    "range",
    "metrics_version",
    "facts",
    "observations",
    "suppressed",
    "data_quality"
  ],
  "properties": {
    "contract": { "const": "nvoos.builder.stats/1" },
    "generated_at": { "type": "string", "format": "date-time" },
    "tool": {
      "type": "object",
      "additionalProperties": false,
      "required": ["name", "version"],
      "properties": {
        "name": { "type": "string" },
        "version": { "type": "string" }
      }
    },
    "sources": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": ["kind", "status", "schema_fingerprint", "path_hash", "records", "analyzed", "capabilities"],
        "properties": {
          "kind": { "enum": ["zed", "codex", "claude_code"] },
          "status": { "enum": ["ok", "no_store", "unsupported_schema", "error"] },
          "schema_fingerprint": { "type": "string" },
          "path_hash": { "type": "string" },
          "records": { "type": "integer", "minimum": 0 },
          "analyzed": { "type": "integer", "minimum": 0 },
          "capabilities": { "type": "object" }
        }
      }
    },
    "range": {
      "type": "object",
      "additionalProperties": false,
      "required": ["since", "until"],
      "properties": {
        "since": { "type": ["string", "null"] },
        "until": { "type": ["string", "null"] }
      }
    },
    "metrics_version": { "const": "nvoos.builder.metrics/1" },
    "facts": {
      "type": "object",
      "additionalProperties": false,
      "required": ["union", "by_source"],
      "properties": {
        "union": { "type": ["object", "null"] },
        "by_source": { "type": "object" }
      }
    },
    "observations": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": ["key", "value", "n", "source", "threshold", "statement"],
        "properties": {
          "key": { "type": "string" },
          "value": { "type": "number" },
          "n": { "type": "integer", "minimum": 0 },
          "source": { "enum": ["zed", "codex", "claude_code"] },
          "threshold": { "type": "number" },
          "statement": { "type": "string" }
        }
      }
    },
    "suppressed": {
      "type": "array",
      "items": {
        "type": "object",
        "additionalProperties": false,
        "required": ["key", "source", "reason", "n", "minimum"],
        "properties": {
          "key": { "type": "string" },
          "source": { "enum": ["zed", "codex", "claude_code", "union"] },
          "reason": { "type": "string" },
          "n": { "type": "integer", "minimum": 0 },
          "minimum": { "type": "integer", "minimum": 0 }
        }
      }
    },
    "narrative": {
      "type": "object",
      "additionalProperties": false,
      "required": ["requested", "provider", "model", "local", "structured_output", "validation"],
      "properties": {
        "requested": { "type": "boolean" },
        "provider": { "type": "string" },
        "model": { "type": "string" },
        "local": { "type": "boolean" },
        "structured_output": { "type": "string" },
        "validation": { "type": "string" }
      }
    },
    "data_quality": {
      "type": "object",
      "additionalProperties": true,
      "required": ["sessions_total", "sessions_analyzed", "skips"],
      "properties": {
        "sessions_total": { "type": "integer", "minimum": 0 },
        "sessions_analyzed": { "type": "integer", "minimum": 0 },
        "skips": { "type": "object" }
      }
    }
  }
}"#;

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn fingerprints_are_deterministic_and_separated() {
        assert_eq!(fingerprint(&["a", "b"]), fingerprint(&["a", "b"]));
        assert_ne!(fingerprint(&["ab", "c"]), fingerprint(&["a", "bc"]));
        assert!(fingerprint(&["a"]).starts_with("sha256:"));
    }

    #[test]
    fn schema_is_valid_json_with_the_expected_id() {
        let value: serde_json::Value = serde_json::from_str(STATS_SCHEMA).unwrap();
        assert_eq!(
            value["$id"],
            "https://nvoos.pro/schemas/nvoos.builder.stats.v1.schema.json"
        );
        assert_eq!(value["properties"]["contract"]["const"], STATS_CONTRACT);
        assert_eq!(
            value["properties"]["metrics_version"]["const"],
            METRICS_VERSION
        );
    }

    #[test]
    fn published_schema_matches_the_embedded_schema() {
        let embedded: serde_json::Value = serde_json::from_str(STATS_SCHEMA).unwrap();
        let published: serde_json::Value = serde_json::from_str(include_str!(
            "../../../docs/schemas/nvoos.builder.stats.v1.schema.json"
        ))
        .unwrap();
        assert_eq!(embedded, published, "docs schema drifted from contract.rs");
    }
}
