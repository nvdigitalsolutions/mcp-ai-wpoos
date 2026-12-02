// SPDX-License-Identifier: LicenseRef-Proprietary
//! Tauri build script: compiles the app and stages the optional PDFium runtime
//! beside dev and integration-test binaries when the `document` feature is on.
fn main() {
    tauri_build::build();
    #[cfg(feature = "document")]
    stage_pdfium_for_dev();
}

/// Best-effort: copy the gitignored `resources/pdfium.dll` beside the built
/// binary and beside integration-test binaries (`target/<profile>/deps/`)
/// so dev exes and the document test suite find the runtime library without
/// a manual copy. Silently skipped when the source is absent (CI, fresh
/// checkouts) — the dll is never fetched here; run
/// `scripts/fetch-pdfium.ps1` once per machine (Proposal 109 provisioning).
#[cfg(feature = "document")]
fn stage_pdfium_for_dev() {
    println!("cargo:rerun-if-changed=resources/pdfium.dll");
    let src = std::path::Path::new(env!("CARGO_MANIFEST_DIR"))
        .join("resources")
        .join("pdfium.dll");
    if !src.is_file() {
        return;
    }
    let out = std::path::PathBuf::from(std::env::var("OUT_DIR").expect("OUT_DIR"));
    // OUT_DIR lives under the profile's `build` dir, but the depth above it
    // is not stable:
    //   rustc <= 1.99: target/<profile>/build/<pkg>-<hash>/out      (build at [2])
    //   rustc >= 1.100: target/<profile>/build/<pkg>/<hash>/out    (build at [3])
    // and --target inserts target/<triple>/<profile>. Take the `build`
    // directory's parent instead of a fixed index, then fall back to the old
    // nth(3) for exotic layouts.
    let profile_root = out
        .ancestors()
        .find(|p| p.file_name().and_then(|n| n.to_str()) == Some("build"))
        .and_then(|build| build.parent())
        .map(std::path::Path::to_path_buf)
        .or_else(|| out.ancestors().nth(3).map(std::path::Path::to_path_buf));
    if let Some(profile_root) = profile_root {
        for dest in [
            profile_root.join("pdfium.dll"),
            profile_root.join("deps").join("pdfium.dll"),
        ] {
            let _ = std::fs::copy(&src, &dest);
        }
    }
}
