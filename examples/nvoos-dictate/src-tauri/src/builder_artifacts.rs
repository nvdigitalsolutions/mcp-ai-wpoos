// SPDX-License-Identifier: LicenseRef-Proprietary
//! Artifact names and output-directory rules shared by the CLI, the engine,
//! and the panel (Proposal 180).
//!
//! This module is compiled **unconditionally**. The `builder` engine is not:
//! the IPC layer still has to validate a directory and list what a report
//! contains in a build compiled without the feature.

use std::path::{Path, PathBuf};

/// Every file a run may write. Order is the write order in `write_artifacts`.
pub const ARTIFACTS: &[&str] = &[
    "report.md",
    "profile.html",
    "stats.json",
    "run.json",
    "stats.schema.json",
    "narrative.md",
];

/// A directory is only treated as a builder report when this file is present.
pub const MARKER: &str = "run.json";

/// Default artifact directory, shared by the CLI and the panel so reports do
/// not scatter across two trees.
pub fn default_out_dir() -> PathBuf {
    let stamp = chrono::Utc::now().format("%Y%m%dT%H%M%SZ").to_string();
    dirs::data_dir()
        .unwrap_or_else(std::env::temp_dir)
        .join("nvoos-dictate")
        .join("builder")
        .join(stamp)
}

/// Delete known artifacts under `dir`, ignoring files this tool did not write.
///
/// Deliberately does **not** require [`MARKER`]: the CLI's `--purge` is
/// idempotent and returns `0` for a directory that holds nothing. Callers that
/// act on a user-supplied path (the IPC command) check [`MARKER`] first.
pub fn purge_known(dir: &Path) -> std::io::Result<usize> {
    let mut removed = 0usize;
    for name in ARTIFACTS {
        let path = dir.join(name);
        if path.exists() {
            std::fs::remove_file(&path).map_err(|e| {
                std::io::Error::new(e.kind(), format!("remove {}: {e}", path.display()))
            })?;
            removed += 1;
        }
    }
    Ok(removed)
}

/// Artifact names present in `dir`, in [`ARTIFACTS`] order.
pub fn artifacts_present(dir: &Path) -> Vec<String> {
    ARTIFACTS
        .iter()
        .filter(|name| dir.join(name).exists())
        .map(|name| (*name).to_string())
        .collect()
}

/// Directories that hold source stores and must never be used as an output
/// directory. This is a foot-gun guard, not a security boundary: the run only
/// ever writes [`ARTIFACTS`] names inside the chosen directory.
pub fn source_store_roots() -> Vec<PathBuf> {
    let mut roots = Vec::new();
    for base in [dirs::data_local_dir(), dirs::data_dir()]
        .into_iter()
        .flatten()
    {
        for vendor in ["Zed", "zed"] {
            roots.push(base.join(vendor));
        }
    }
    if let Some(home) = dirs::home_dir() {
        roots.push(home.join(".codex"));
        roots.push(home.join(".claude"));
    }
    roots
}

/// True when `dir` sits inside a known source store.
pub fn is_inside_source_store(dir: &Path) -> bool {
    source_store_roots()
        .iter()
        .any(|root| dir.starts_with(root))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn purge_removes_only_known_artifacts() {
        let dir = tempfile::tempdir().unwrap();
        std::fs::write(dir.path().join("report.md"), "x").unwrap();
        std::fs::write(dir.path().join("stats.json"), "{}").unwrap();
        let keep = dir.path().join("keep.txt");
        std::fs::write(&keep, "x").unwrap();

        assert_eq!(purge_known(dir.path()).unwrap(), 2);
        assert!(keep.exists());
    }

    #[test]
    fn purge_on_an_empty_directory_is_zero() {
        let dir = tempfile::tempdir().unwrap();
        assert_eq!(purge_known(dir.path()).unwrap(), 0);
    }

    #[test]
    fn source_store_check_rejects_a_zed_root() {
        let Ok(base) = dirs::data_local_dir().ok_or(()) else {
            return;
        };
        let root = base.join("Zed");
        assert!(is_inside_source_store(&root));
        assert!(is_inside_source_store(&root.join("threads")));
        assert!(!is_inside_source_store(&default_out_dir()));
    }
}
