// SPDX-License-Identifier: LicenseRef-Proprietary
//! Two-gate redaction for any text that could reach an artifact or a model.
//!
//! Gate 1 runs at extraction (tool-input summaries). Gate 2 runs again at the
//! artifact/model boundary. The redactor is **fail-closed**: if a pattern
//! cannot be compiled or applied, the whole field is replaced rather than
//! emitted.
//!
//! Patterns are deliberately broad. Over-redaction of a 200-character summary
//! is harmless; under-redaction of a credential is not.

use regex::Regex;
use std::sync::OnceLock;

/// Placeholder written in place of a match.
pub fn marker(kind: &str) -> String {
    format!("[REDACTED:{kind}]")
}

struct Rule {
    kind: &'static str,
    pattern: &'static str,
}

/// Ordered so that structural secrets (PEM blocks, URLs) are consumed before
/// the token-shaped patterns that might otherwise shred them into fragments.
const RULES: &[Rule] = &[
    Rule {
        kind: "private_key",
        pattern: r"-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----[\s\S]*?-----END [A-Z0-9 ]*PRIVATE KEY-----",
    },
    Rule {
        kind: "db_url",
        pattern: r"(?i)\b[a-z][a-z0-9+.\-]*://[^/\s:@]+:[^/\s@]+@",
    },
    Rule {
        kind: "jwt",
        pattern: r"\beyJ[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\.[A-Za-z0-9_\-]{8,}\b",
    },
    Rule {
        kind: "api_key",
        pattern: r"\bsk-(?:ant-)?[A-Za-z0-9_\-]{16,}\b",
    },
    Rule {
        kind: "github_token",
        pattern: r"\b(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{20,}\b",
    },
    Rule {
        kind: "github_token",
        pattern: r"\bgithub_pat_[A-Za-z0-9_]{20,}\b",
    },
    Rule {
        kind: "gitlab_token",
        pattern: r"\bglpat-[A-Za-z0-9_\-]{16,}\b",
    },
    Rule {
        kind: "slack_token",
        pattern: r"\bxox[baprs]-[A-Za-z0-9\-]{10,}\b",
    },
    Rule {
        kind: "aws_key",
        pattern: r"\b(?:AKIA|ASIA)[0-9A-Z]{16}\b",
    },
    Rule {
        kind: "bearer_token",
        pattern: r"(?i)\bBearer\s+[A-Za-z0-9._\-]{12,}",
    },
    Rule {
        kind: "assignment",
        pattern: r#"\b[A-Z][A-Z0-9_]{2,}\s*=\s*["']?[^\s"']{8,}"#,
    },
];

/// Lazily compiled rule set. `None` means compilation failed, which makes the
/// caller fail closed.
fn compiled() -> Option<&'static [(Regex, &'static str)]> {
    static COMPILED: OnceLock<Option<Vec<(Regex, &'static str)>>> = OnceLock::new();
    COMPILED
        .get_or_init(|| {
            let mut out = Vec::with_capacity(RULES.len());
            for rule in RULES {
                match Regex::new(rule.pattern) {
                    Ok(re) => out.push((re, rule.kind)),
                    Err(_) => return None,
                }
            }
            Some(out)
        })
        .as_deref()
}

/// Redact every recognised secret shape in `input`.
pub fn redact(input: &str) -> String {
    let Some(rules) = compiled() else {
        return marker("redactor_error");
    };
    let mut out = input.to_string();
    for (re, kind) in rules {
        if re.is_match(&out) {
            out = re.replace_all(&out, marker(kind).as_str()).into_owned();
        }
    }
    out
}

/// Redact and cap to `max` characters (char-boundary safe).
pub fn redact_capped(input: &str, max: usize) -> String {
    let redacted = redact(input);
    if redacted.chars().count() <= max {
        return redacted;
    }
    let mut capped: String = redacted.chars().take(max).collect();
    capped.push('…');
    capped
}

/// Gate 2: check whether a string still looks like it carries a secret.
/// Used by tests and by the artifact writer's assertion.
pub fn contains_secret_shape(input: &str) -> bool {
    let Some(rules) = compiled() else {
        return true;
    };
    rules.iter().any(|(re, _)| re.is_match(input))
}

#[cfg(test)]
mod tests {
    use super::*;

    // Every literal below is synthetic and shaped only to exercise a pattern.
    #[test]
    fn redacts_common_token_shapes() {
        let cases = [
            ("sk-abcdefghijklmnopqrstuvwx", "api_key"),
            ("sk-ant-abcdefghijklmnopqrstuvwx", "api_key"),
            ("ghp_abcdefghijklmnopqrstuvwxyz0123456789", "github_token"),
            ("glpat-abcdefghijklmnop", "gitlab_token"),
            ("xoxb-1234567890-abcdefghij", "slack_token"),
            ("AKIAABCDEFGHIJKLMNOP", "aws_key"),
            (
                "eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.dozjgNryP4J3jVmNHl0w5N_XgL0n3I9PlFUP0THsR8U",
                "jwt",
            ),
            ("Bearer abcdefghijklmnop", "bearer_token"),
            ("postgres://user:hunter2@db.example.com/app", "db_url"),
        ];
        for (input, kind) in cases {
            let out = redact(input);
            assert!(
                out.contains(&marker(kind)),
                "expected {kind} marker in {out:?} for {input:?}"
            );
            assert_ne!(out, input, "unchanged: {input:?}");
        }
    }

    #[test]
    fn redacts_pem_blocks_and_assignments() {
        let pem = "-----BEGIN RSA PRIVATE KEY-----\nMIIEow\n-----END RSA PRIVATE KEY-----";
        assert_eq!(redact(pem), marker("private_key"));

        let assignment = "OPENAI_API_KEY=abcdef1234567890";
        let out = redact(assignment);
        assert!(out.contains("[REDACTED:"), "{out:?}");
        assert!(!out.contains("abcdef1234567890"), "{out:?}");
    }

    #[test]
    fn leaves_ordinary_prose_alone() {
        let prose = "refactored the checkout handler and ran the test suite";
        assert_eq!(redact(prose), prose);
        assert!(!contains_secret_shape(prose));
    }

    #[test]
    fn cap_is_char_boundary_safe() {
        let input = "éééééééééé";
        let out = redact_capped(input, 4);
        assert_eq!(out.chars().count(), 5); // 4 + ellipsis
        assert!(out.ends_with('…'));
    }

    #[test]
    fn detector_agrees_with_redactor() {
        let secret = "ghp_abcdefghijklmnopqrstuvwxyz0123456789";
        assert!(contains_secret_shape(secret));
        assert!(!contains_secret_shape(&redact(secret)));
    }
}
