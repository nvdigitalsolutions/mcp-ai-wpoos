#!/usr/bin/env python3
"""
port.py — mechanical port of the shared NV oOS commerce + MCP template
libraries into a standalone wp.org plugin.

Usage:
    python3 docs/project/templates/port.py --plugin <slug> --prefix <PREFIX> \
        --class <PLUGIN_CLASS> --name "<PLUGIN_NAME>" --option-key <option_key> \
        --rest-namespace <ns/v1> --rest-class <REST_CLASS> --version-const <VERSION_CONST>

Reads docs/project/templates/{vendor-commerce,mcp-server}/ and writes renamed
copies into the target plugin's includes/checkout and includes/mcp.

The substitution token mapping:
    <PREFIX>          -> upper snake, e.g. NVOOS_NDS
    <prefix>          -> lower snake, e.g. nvoos_nds
    <PLUGIN_CLASS>    -> plugin class suffix, e.g. Design_System  (for @package)
    <PLUGIN_NAME>     -> human name, e.g. NV oOS Design System
    <slug>            -> wp.org slug, e.g. nvoos-design-system
    <text-domain>     -> plugin text domain (same as slug)
    <option_key>      -> plugin settings option key
    <rest_namespace>  -> REST namespace, e.g. nvoos-design-system/v1
    <VERSION_CONSTANT>-> plugin version constant, e.g. NVOOS_DESIGN_SYSTEM_VERSION
    <mcp-server-name> -> MCP serverInfo name
    <PLUGIN_TOOL_SOURCE> -> class that supplies mcp_tools()/mcp_call()
    <PLUGIN_BOOT_CLASS> -> plugin bootstrap class (for docblock refs)
"""

import argparse
import os
import sys

TEMPLATE_ROOT = os.path.dirname(os.path.abspath(__file__))
REPO_ROOT = os.path.abspath(os.path.join(TEMPLATE_ROOT, "..", "..", ".."))


def expand_tokens(text, tokens):
    # Longest keys first so <PREFIX> is not clobbered by <prefix>.
    for key in sorted(tokens, key=len, reverse=True):
        text = text.replace(key, tokens[key])
    return text


def expand_filename(name, tokens):
    # Template file names use the bare tokens:
    #   class-PREFIX-checkout.php  -> class-<lower-prefix>-checkout.php
    #   <prefix>-checkout.js        -> <lower-prefix>-checkout.js
    # The lower-prefix is the plugin-slug-derived dash form, e.g. nvoos-nds.
    lower = tokens["<file-prefix>"].lower()
    name = name.replace("ASSETPREFIX", lower)
    name = name.replace("PREFIX", lower)
    name = name.replace("<prefix>", lower)
    name = name.replace("prefix", lower)
    return expand_tokens(name, tokens)


def write_template(src_dir, dst_dir, tokens):
    if not os.path.isdir(src_dir):
        sys.exit("Missing template directory: %s" % src_dir)
    os.makedirs(dst_dir, exist_ok=True)
    written = []
    for name in sorted(os.listdir(src_dir)):
        src = os.path.join(src_dir, name)
        if not os.path.isfile(src):
            continue
        out_name = expand_filename(name, tokens)
        dst = os.path.join(dst_dir, out_name)
        with open(src, "r", encoding="utf-8") as fh:
            body = fh.read()
        with open(dst, "w", encoding="utf-8", newline="\n") as fh:
            fh.write(expand_tokens(body, tokens))
        written.append(dst)
    return written


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--plugin", required=True, help="plugin directory under plugins/ or addons/")
    ap.add_argument("--prefix", required=True, help="upper snake prefix, e.g. NVOOS_NDS")
    ap.add_argument("--class", dest="klass", required=True, help="plugin class suffix, e.g. Design_System")
    ap.add_argument("--name", required=True, help="human plugin name")
    ap.add_argument("--slug", required=True, help="wp.org slug / text domain")
    ap.add_argument("--option-key", required=True)
    ap.add_argument("--rest-namespace", required=True)
    ap.add_argument("--version-const", required=True)
    ap.add_argument("--mcp-server-name", required=True)
    ap.add_argument("--tool-source", default="", help="class supplying mcp_tools()/mcp_call()")
    ap.add_argument("--boot-class", default="")
    ap.add_argument("--which", choices=["commerce", "mcp", "both"], default="both")
    ap.add_argument("--file-prefix", required=True, help="dash filename prefix, e.g. nvoos-nds")
    args = ap.parse_args()

    # Resolve the plugin dir (plugins/ or addons/).
    plugin_dir = None
    for parent in ("plugins", "addons"):
        cand = os.path.join(REPO_ROOT, parent, args.plugin)
        if os.path.isdir(cand):
            plugin_dir = cand
            break
    if plugin_dir is None:
        sys.exit("Plugin directory not found: %s" % args.plugin)

    slug = args.slug
    tokens = {
        "<PREFIX>": args.prefix,
        "<prefix>": args.prefix.lower(),
        "<PLUGIN_CLASS>": args.klass,
        "<CLASS_SUFFIX>": args.klass,
        "<PLUGIN_NAME>": args.name,
        "<slug>": slug,
        "<text-domain>": slug,
        "<option_key>": args.option_key,
        "<rest_namespace>": args.rest_namespace,
        "<VERSION_CONSTANT>": args.version_const,
        "<mcp-server-name>": args.mcp_server_name,
        "<PLUGIN_TOOL_SOURCE>": args.tool_source,
        "<PLUGIN_BOOT_CLASS>": args.boot_class,
        "<file-prefix>": args.file_prefix,
    }

    written = []
    if args.which in ("commerce", "both"):
        written += write_template(
            os.path.join(TEMPLATE_ROOT, "vendor-commerce"),
            os.path.join(plugin_dir, "includes", "checkout"),
            tokens,
        )
    if args.which in ("mcp", "both"):
        written += write_template(
            os.path.join(TEMPLATE_ROOT, "mcp-server"),
            os.path.join(plugin_dir, "includes", "mcp"),
            tokens,
        )

    for path in written:
        print("wrote", path.encode("ascii", "replace").decode("ascii"))


if __name__ == "__main__":
    main()
