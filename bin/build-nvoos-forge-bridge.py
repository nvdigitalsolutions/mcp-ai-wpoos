"""
Build the wp.org submission ZIP for the NV oOS Forge Bridge plugin.

Usage:
    python bin/build-nvoos-forge-bridge.py [--version X.Y.Z]

The default version is read from the plugin's `Version:` header, so a bare
run always builds the current release.

Output: build/nvoos-forge-bridge-v<version>.zip
Shape: top-level folder nvoos-forge-bridge/ (readme.txt at the folder root),
forward-slash entry separators (the backend upgrader rejects backslash
entries), exclusions synced with plugins/nvoos-forge-bridge/.distignore and
the `plugin-check` staging list in .github/workflows/phpunit-forge-bridge.yml.

The shared MIT package `nvoos/forms-core` is bundled at
vendor/nvoos/forms-core/. A wp.org install cannot run Composer, so the package
has to be present in the ZIP; building it in from lib/forms-core/ is what makes
the plugin's forms-core autoloader resolve on a real site.
"""

import argparse
import pathlib
import re
import sys
import zipfile

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = ROOT / "plugins" / "nvoos-forge-bridge"
BUILD = ROOT / "build"

SLUG = "nvoos-forge-bridge"

# Source package and the path it is written to inside the plugin folder.
PACKAGE_SRC = ROOT / "lib" / "forms-core"
PACKAGE_TARGET = "vendor/nvoos/forms-core"

# What ships from the package: source, licence, readme, and the composer
# metadata that declares the MIT licence and version.
PACKAGE_INCLUDE = ("src", "LICENSE", "README.md", "composer.json")

# Must stay in sync with .distignore and the CI staging list.
EXCLUDES = {
    ".git",
    ".gitignore",
    ".github",
    ".distignore",
    "node_modules",
    "composer.json",
    "composer.lock",
    "phpcs.xml.dist",
    "phpunit.xml.dist",
    ".phpunit.cache",
    ".phpunit.result.cache",
    "tests",
    "blueprints",
    "vendor",
    "README.md",
    "CHANGELOG.md",
    "CONTRIBUTING.md",
    ".wordpress-org",
    ".DS_Store",
    "Thumbs.db",
}

EXCLUDE_GLOBS = ("*.log", "WPORG-REVIEW-*.md")


def excluded(rel: pathlib.PurePosixPath) -> bool:
    parts = rel.parts
    if not parts:
        return True
    if parts[0] in EXCLUDES:
        return True
    name = parts[-1]
    for glob in EXCLUDE_GLOBS:
        if pathlib.PurePosixPath(name).match(glob):
            return True
    return False


def plugin_version() -> str:
    """Read the `Version:` header from the plugin bootstrap file."""
    bootstrap = SRC / "nvoos-forge-bridge.php"
    if not bootstrap.is_file():
        return ""
    match = re.search(
        r"^\s*\*?\s*Version:\s*([0-9][0-9A-Za-z.\-]*)",
        bootstrap.read_text(encoding="utf-8"),
        re.MULTILINE,
    )
    return match.group(1) if match else ""


def package_files() -> list[tuple[pathlib.PurePosixPath, pathlib.Path]]:
    """Files to bundle from the shared package, relative to its root."""
    if not PACKAGE_SRC.is_dir():
        print(f"forms-core package missing from {PACKAGE_SRC}", file=sys.stderr)
        return []

    files = []
    for entry in PACKAGE_INCLUDE:
        path = PACKAGE_SRC / entry
        if path.is_file():
            files.append((pathlib.PurePosixPath(entry), path))
        elif path.is_dir():
            for p in sorted(path.rglob("*")):
                if p.is_file() and "__pycache__" not in p.parts:
                    files.append((pathlib.PurePosixPath(p.relative_to(PACKAGE_SRC).as_posix()), p))
    return files


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument(
        "--version",
        default=plugin_version(),
        help="Release version (default: the plugin header's Version)",
    )
    args = parser.parse_args()
    version = args.version
    if not version or not version.replace(".", "").isdigit():
        print(f"Invalid version: {version!r}", file=sys.stderr)
        return 1

    if not (SRC / "readme.txt").is_file():
        print(f"readme.txt missing from {SRC}", file=sys.stderr)
        return 1

    package = package_files()
    if not package:
        return 1

    BUILD.mkdir(exist_ok=True)
    out = BUILD / f"{SLUG}-v{version}.zip"

    files = []
    for p in sorted(SRC.rglob("*")):
        if not p.is_file():
            continue
        rel = pathlib.PurePosixPath(p.relative_to(SRC).as_posix())
        if excluded(rel):
            continue
        files.append((rel, p))

    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as zf:
        for rel, p in files:
            zf.write(p, f"{SLUG}/{rel}")
        for rel, p in package:
            zf.write(p, f"{SLUG}/{PACKAGE_TARGET}/{rel}")

    # Verify the shape.
    with zipfile.ZipFile(out) as zf:
        names = zf.namelist()
        bundled = f"{SLUG}/{PACKAGE_TARGET}/"
        assert f"{SLUG}/readme.txt" in names, "readme.txt not at folder root"
        assert all(n.startswith(f"{SLUG}/") for n in names), "entry outside top-level folder"
        assert all("\\" not in n for n in names), "backslash separators in zip"
        assert f"{bundled}src/Http/Verdict.php" in names, "forms-core not bundled"
        assert f"{bundled}LICENSE" in names, "forms-core LICENSE not bundled"
        assert not any(
            ("vendor/" in n and not n.startswith(bundled)) or "tests/" in n or ".wordpress-org" in n
            for n in names
        ), "dev files leaked"

    print(f"Wrote {out} ({len(files)} plugin files + {len(package)} package files)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
