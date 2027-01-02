=== NV Digital Open Operator System (oOS) ===
Contributors: nvdigitalsolutions
Donate link: https://nvdigitalsolutions.com/wpoos
Tags: ai assistant, openai, chatbot, mcp, automation
Requires at least: 6.0
Tested up to: 6.10
Requires PHP: 8.1
Stable tag: 1.2.45
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

AI Assistant framework with 19 AI providers (OpenAI, Gemini, Anthropic, DeepSeek, OpenRouter, Baseten, Kimi, Z.AI, DigitalOcean, NVIDIA NIM, Cloudflare, Hugging Face, LM Studio, Ollama, Unsloth, Azure, TypeSafe Jev, WebLLM & embedded engines). 300+ built-in tools.

== Submission Scope ==

This WordPress.org submission contains **only the base plugin** — every file in this ZIP lives outside the `addons/` directory of the upstream GitHub repository. The following addons are developed in the same repository but are **NOT** part of this submission and are distributed only via GitHub Releases (`-full.zip` artifact) or via separate sales channels:

* `addons/pro` — NV oOS Pro (PHP 8.2+ extension; sold separately)
* `addons/embedded` — Embedded device runtime
* `addons/fantasy-football` — Fantasy Sports tooling
* `addons/algorave`, `addons/canvas`, `addons/cornerstone3d`, `addons/graphify` — domain-specific add-ons
* `addons/docs-hub`, `addons/chat-spa`, `addons/canvas-toolkit`, `addons/document-editor`, `addons/media-studio`, `addons/toolkit-shell` — React Single-Page-App add-ons
* `addons/saas-controller`, `addons/cloud-worker` — server-side companion plugins

If a code reviewer sees a path beginning with `addons/` in any reported finding, that finding is out of scope for this submission. The release pipeline (`.github/workflows/release.yml`) builds two artifacts: a base-only ZIP (this submission) and a separate full ZIP for GitHub. Both `.distignore` and the workflow's rsync exclusion list assert `addons/` is absent before any upload. See `SUBMISSION.md` in the upstream repository for the full payload manifest.

== Description ==

**NV Digital Open Operator System (oOS)** is a comprehensive AI Assistant framework that transforms your WordPress site into an intelligent automation platform. Create custom AI assistants that can search content, generate media, manage operations, and interact with users through a modern chat interface.

The same MIT-licensed `lib/core` engine also powers a **Laravel 13 / Octane** runtime (`nvoos/laravel-adapter`, proprietary, distributed to licensed customers), so assistants, tools and the MCP endpoint are portable across **WordPress and Laravel**. This WordPress.org package is the GPL-3.0-or-later distribution of that shared engine.

The plugin works standalone with vanilla WordPress and can be extended with optional third-party plugin integrations (JetEngine, WooCommerce, Elementor) to unlock additional capabilities.

= Versions =

**Base Plugin (PHP 8.1+):** Works out of the box on any PHP 8.1+ installation. Includes all tools shipped in `includes/tools/` — currently 300+ tools covering content management, media generation, research, site operations, analytics, MCP server, and more. Tools that integrate with optional third-party plugins (WooCommerce, JetEngine, Elementor, etc.) are also included and activate automatically when those plugins are detected; no Pro addon is required to use them. **All base plugin features are fully available without any license key or paid upgrade.**

**Pro Addon (PHP 8.2+):** A completely separate plugin that **adds brand-new tools** not present in the base plugin. It is a genuine extension — not an upgrade that unlocks hidden base-plugin capabilities. Pro-only tools share the same PHP 8.2+ baseline (enums, readonly properties, named arguments, fibers) and include entirely new toolsets: advanced multi-agent orchestration, autonomous research pipelines, project management, vault/secret management, real-time collaboration, Shopify catalog, medical imaging, CRM integrations, and more. Installing the Pro addon does not change how any existing base plugin tool works.

**How they relate:** The base plugin is complete and fully functional on its own. The Pro addon sits alongside it to add more tools — the same way a second plugin would. No tool in `includes/tools/` is hidden, locked, or limited without the Pro addon.

**Important:** This plugin sends data to third-party AI services. Please review the [Privacy & Data Usage section](#privacy-policy) and each provider's terms before use:
* [OpenAI Terms of Service](https://openai.com/policies/terms-of-use) | [Privacy Policy](https://openai.com/privacy)
* [Google Gemini Terms](https://ai.google.dev/terms) | [Privacy](https://policies.google.com/privacy)
* [Anthropic Terms](https://www.anthropic.com/legal/consumer-terms) | [Privacy](https://www.anthropic.com/legal/privacy)
* [Cloudflare Terms](https://www.cloudflare.com/terms/) | [Privacy](https://www.cloudflare.com/privacypolicy/)
* [Hugging Face Terms](https://huggingface.co/terms-of-service) | [Privacy](https://huggingface.co/privacy)
* [NVIDIA Terms](https://www.nvidia.com/en-us/about-nvidia/privacy-policy/) | [NIM Terms](https://www.nvidia.com/en-us/data-center/products/nvidia-ai-enterprise/eula/)
* [DeepSeek Terms](https://platform.deepseek.com/terms) | [Privacy](https://platform.deepseek.com/privacy)
* [OpenRouter Terms](https://openrouter.ai/terms) | [Privacy](https://openrouter.ai/privacy)
* [Kimi (Moonshot AI) Terms](https://platform.moonshot.ai/docs/policy/service-agreement) | [Privacy](https://platform.moonshot.ai/docs/policy/privacy-policy)
* [DigitalOcean Terms](https://www.digitalocean.com/legal/terms-of-service-agreement) | [Privacy](https://www.digitalocean.com/legal/privacy-policy)
* [Baseten Terms](https://www.baseten.co/terms-and-conditions/) | [Privacy](https://www.baseten.co/privacy-policy/)
* Ollama (self-hosted, no external data transmission)
* LM Studio (self-hosted, no external data transmission)


= Why oOS? =

Unlike simple chatbot plugins, oOS is a complete **AI orchestration system** designed for modern WordPress sites:

* **Comprehensive Tool Library** - Content management, media generation, research, site operations
* **Optional Integrations** - Enhanced features with WooCommerce, JetEngine, Elementor when installed
* **Multi-Provider Support** - OpenAI, Google Gemini, Anthropic, DeepSeek, OpenRouter, Baseten, Kimi (Moonshot AI), DigitalOcean Serverless Inference, NVIDIA NIM, Cloudflare, Hugging Face, Ollama (local AI), and LM Studio
* **MCP Server** - Standards-compliant Model Context Protocol server for Claude Desktop, LM Studio, and other AI clients
* **Enterprise Security** - Rate limiting, usage tracking, capability-based access control
* **Zero Lock-in** - Works with vanilla WordPress; optional integrations enhance functionality

= Key Features =

**AI Assistant Management**
* Create unlimited AI assistants with custom system prompts
* Per-assistant model configuration (temperature, max tokens)
* 296 pre-built profession templates across 17 industry categories
* One-click team deployments for coordinated AI workflows
* 16 pre-built Agent Skills (document editing, design, MCP server building, testing, and more) included in the base plugin — auto-installed on activation, fully customisable

**Multi-Provider AI Routing**
* **OpenAI** - GPT-4o, GPT-4, GPT-4o-mini ([Terms](https://openai.com/policies/terms-of-use) | [Privacy](https://openai.com/privacy))
* **Google Gemini** - Gemini Pro, Gemini 1.5 ([Terms](https://ai.google.dev/terms) | [Privacy](https://policies.google.com/privacy))
* **Anthropic** - Claude 3.5 Sonnet, Claude 3 Opus ([Terms](https://www.anthropic.com/legal/consumer-terms) | [Privacy](https://www.anthropic.com/legal/privacy))
* **Baseten** - Managed open-source LLMs (DeepSeek, GLM, Kimi) via OpenAI-compatible API ([Terms](https://www.baseten.co/terms-and-conditions/) | [Privacy](https://www.baseten.co/privacy-policy/))
* **Cloudflare Workers AI** - Image generation models ([Terms](https://www.cloudflare.com/terms/) | [Privacy](https://www.cloudflare.com/privacypolicy/))
* **Hugging Face** - Dataset access and exploration ([Terms](https://huggingface.co/terms-of-service) | [Privacy](https://huggingface.co/privacy))
* **NVIDIA NIM** - Llama, Mistral, Nemotron via NVIDIA cloud inference ([Terms](https://www.nvidia.com/en-us/data-center/products/nvidia-ai-enterprise/eula/) | [Privacy](https://www.nvidia.com/en-us/about-nvidia/privacy-policy/))
* **Ollama** - Privacy-focused local AI (self-hosted, no external data)
* **LM Studio** - Local AI with function calling (self-hosted, no external data)
* **DeepSeek** - deepseek-chat, deepseek-reasoner, deepseek-coder ([Terms](https://platform.deepseek.com/terms) | [Privacy](https://platform.deepseek.com/privacy))
* **OpenRouter** - Unified gateway to 200+ models (OpenAI, Anthropic, Meta, Mistral and more) via one API key ([Terms](https://openrouter.ai/terms) | [Privacy](https://openrouter.ai/privacy))
* **Kimi (Moonshot AI)** - Kimi K2.7 Code, K2.6, K2.5, K2 with 256K context and tool calling ([Terms](https://platform.moonshot.ai/docs/policy/service-agreement) | [Privacy](https://platform.moonshot.ai/docs/policy/privacy-policy))
* **DigitalOcean Serverless Inference** - Llama, DeepSeek-R1, and more via DigitalOcean's OpenAI-compatible cloud inference API ([Terms](https://www.digitalocean.com/legal/terms-of-service-agreement) | [Privacy](https://www.digitalocean.com/legal/privacy-policy))
* Automatic provider fallback for maximum uptime

**Built-in Tools:**
* **Content Tools** - Search posts, save drafts, manage attachments (15+ tools)
* **Media Generation** - AI images (OpenAI, Gemini, Cloudflare), text-to-speech, vectorization, graphic editing (10+ tools)
* **Research Tools** - Web search, weather, disaster alerts, Crawl4AI integration (8+ tools)
* **Site Operations** - Cache management, cron jobs, health checks, WP-CLI integration (12+ tools)
* **Analytics** - Token usage tracking, cost attribution, social media analytics (9+ tools)
* **Multi-Agent Orchestration** - DeepSeek V4-inspired agent coordination with 9 specialized tools, A2A protocol for inter-agent communication, Agent Command Center dashboard

**Chat Interface**
* Modern, responsive chat UI
* Shortcode: `[mcp_ai_chat assistant="123"]`
* Floating chat bubble widget (Elementor + Gutenberg) — configurable position, size, animations
* Elementor widget support
* File attachments (images, PDFs, documents)
* Real-time streaming responses (SSE)
* Chat history persistence (24h localStorage)
* Sub-agent panel with live workflow tracking

**MCP Server (Model Context Protocol 2024-11-05)**
* Full JSON-RPC 2.0 implementation with batching support (up to 20 messages per batch)
* Connect Claude Desktop, LM Studio, and other MCP clients
* All 11 MCP methods: `initialize`, `ping`, `tools/list`, `tools/call`, `resources/list`, `resources/read`, `prompts/list`, `prompts/get`, `completion/complete`, `logging/setLevel`, `notifications/cancelled`
* Tool annotations (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`)
* Argument autocompletion for tools and prompts
* Session management via `Mcp-Session-Id` header (1h TTL)
* REST API endpoints for remote integration
* SSE streaming for real-time responses

**Security & Compliance**
* Capability-based access control
* API key management (never stored in plain text)
* Rate limiting per user/model
* Restricted-user flagging — persistent, reviewable restriction records with one-click lift (Token Manager panel), REST/AJAX/WP-CLI operations, and IETF rate-limit response headers
* Comprehensive audit logging
* GDPR-ready with data export options

= Third-Party Plugin Support (Optional) =

NV oOS works perfectly standalone. Optional integrations add enhanced functionality:

* **JetEngine** (paid) - Advanced integration with AI-powered features
  - AI metaboxes for all JetEngine CPTs and taxonomies
  - Research & Add pages with automatic field mapping
  - Server-side chat transcript storage via CCT
  - Conversation import — bring ChatGPT, Gemini Takeout, Claude, ShareGPT, and OpenAI JSONL history into the transcript CCT (v1.1.60)
* **WooCommerce** (free) - E-commerce automation tools
* **Elementor** (freemium) - Template management, pre-built widgets
* **Rank Math SEO** (freemium) - SEO analysis and optimization
* **WPCode** (freemium) - Code snippet automation

= System Requirements =

* WordPress 6.0 or higher
* PHP 8.1 or higher
* MySQL 5.7 or higher (or MariaDB 10.3+)
* API key from OpenAI, Google, or local AI server

= Documentation =

Comprehensive documentation is available in the plugin's `/docs/` directory:

* [Quick Reference Guide](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/QUICK_REFERENCE.md)
* [REST API Documentation](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/reference/api/rest-api.md)
* [Tool Reference](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/reference/tools/tool-reference.md)
* [MCP Server Authentication](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/reference/api/mcp-server-authentication.md)

= Open Source =

NV oOS is 100% open source and licensed under GPLv3. We welcome contributions:

* [GitHub Repository](https://github.com/nvdigitalsolutions/mcp-ai-wpoos)
* [Issue Tracker](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues)
* [Contributing Guide](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/CONTRIBUTING.md)

== Installation ==

**Plugin Directory Status:** This plugin is currently pending approval in the WordPress Plugin Directory. We are committed to maintaining high quality and security standards throughout the review process.

= Automatic Installation =

Once approved in the WordPress Plugin Directory:

1. Go to Plugins → Add New in your WordPress admin
2. Search for "Open Operator System"
3. Click "Install Now" and then "Activate"
4. Navigate to Settings → NV oOS to configure your API key

= Manual Installation =

1. Download the plugin ZIP file
2. Go to Plugins → Add New → Upload Plugin
3. Upload the ZIP file and click "Install Now"
4. Activate the plugin

= Configuration =

1. Go to **Settings → NV oOS**
2. Enter your OpenAI API key (get one at [platform.openai.com](https://platform.openai.com))
3. (Optional) Configure Gemini API key for Google AI support
4. (Optional) Configure Ollama endpoint for local AI

= Creating Your First Assistant =

1. Go to **AI Assistants → Add New**
2. Give your assistant a name and description
3. Configure the system prompt (instructions for the AI)
4. Select which tools the assistant can use
5. Publish the assistant
6. Add `[mcp_ai_chat assistant="YOUR_ID"]` to any page

= Multisite Installation =

NV oOS supports WordPress multisite:

* **Network Activation** - Activate network-wide from Network Admin → Plugins
* **Individual Activation** - Activate on specific sites as needed
* Settings are configured per-site for maximum flexibility

== Frequently Asked Questions ==

= Do I need an OpenAI API key? =

Yes, you need an API key from at least one AI provider. OpenAI is recommended for beginners. Alternatively, you can use:
* Google Gemini API key
* Ollama (free, runs locally on your server)
* LM Studio (free, runs on your computer)

= How much does it cost to use the AI features? =

NV oOS itself is free. AI provider costs depend on usage:
* OpenAI charges per token (~$0.002 per 1K tokens for GPT-4o-mini)
* Gemini has a generous free tier
* Ollama is completely free (runs on your hardware)

= Is my data sent to OpenAI/Google? =

Yes, when you use cloud AI providers, your chat messages are sent to their APIs. For complete data privacy, use Ollama for local AI processing. Review the privacy policies of your chosen provider.

= Does per-IP rate limiting work behind a proxy or CDN? =

Yes, once you declare the proxy. IP-based limits and audit logs use the direct connection address (`REMOTE_ADDR`) by default; forwarding headers are ignored because clients can spoof them. If your site sits behind a load balancer, reverse proxy, or CDN, add that proxy's IP or CIDR range with the `wp_mcp_ai_trusted_proxies` filter so the visitor's address is used:

`add_filter( 'wp_mcp_ai_trusted_proxies', function () { return array( '10.0.0.0/8', '2001:db8::/32' ); } );`

A trusted proxy must overwrite `CF-Connecting-IP` / `X-Real-IP` and append to `X-Forwarded-For`; the chain is then read from the right so a client-supplied prefix cannot spoof the result.

= Can I use this without JetEngine? =

Absolutely! NV oOS works perfectly with vanilla WordPress. JetEngine integration is optional and adds:
- AI metaboxes for all JetEngine custom post types and taxonomies
- Research & Add pages with automatic field mapping for AI-powered content creation
- Server-side chat transcript storage via CCT

Without it, chat history is stored in browser localStorage (24 hours).

= How do I connect Claude Desktop or LM Studio? =

NV oOS includes a full MCP server:
1. Generate API credentials from the assistant editor
2. Configure your MCP client with the credentials
3. Use endpoint: `https://yoursite.com/wp-json/mcp-ai/v1/`

See our [MCP Server Documentation](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/reference/api/mcp-server-authentication.md) for detailed setup.

= Is this plugin GDPR compliant? =

NV oOS includes features to help with GDPR compliance:
* Activation tracking is opt-in and collects no PII (see External Services section)
* No tracking scripts or cookies
* Optional logging (can be disabled)
* API keys are never stored in plain text
* Chat transcripts can be configured or disabled

You are responsible for reviewing your AI provider's data processing agreements and informing users about AI processing.

= How do I extend NV oOS with custom tools? =

NV oOS has a developer-friendly tool registry:

`add_action( 'wp_mcp_ai_register_tools', function( $registry ) {
    require_once 'path/to/class-my-custom-tool.php';
    $registry->register_tool( 'My_Custom_Tool_Class' );
} );`

See our [Tool Reference](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/reference/tools/tool-reference.md) for examples.

= Where can I get support? =

* [GitHub Issues](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues) - Bug reports and feature requests
* [Documentation](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/tree/main/docs) - Comprehensive guides

= Is this plugin patented? =

Yes. NV oOS is the subject of a pending patent application (Application #19/410,504) for "System and Method for Dynamic AI Orchestration Layer with Real-Time Capability Gating and Resource Budgeting."

**Your Rights:** The patent will not be used to restrict your GPL rights. This plugin is licensed under GPLv3 or later, and you have all the freedoms granted by that license:

* Freedom to use the software for any purpose
* Freedom to study and modify the source code
* Freedom to redistribute copies
* Freedom to distribute modified versions

The patent protects our novel orchestration system while ensuring the open source community retains full GPL rights. We will not use the patent offensively against GPL-licensed derivative works.

For more details, see our [CONTRIBUTING.md](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/CONTRIBUTING.md) file.

== Screenshots ==

1. **Assistant Editor** - Configure AI assistants with custom system prompts, model settings, and tool selection
2. **Chat Interface** - Modern, responsive chat UI with file attachments and streaming responses
3. **Settings Dashboard** - Configure API keys, default models, and plugin settings
4. **Tool Registry** - 300+ tools for content, media, research, and operations
5. **Profession Templates** - 296 pre-built profession templates for quick assistant creation
6. **MCP Server** - Connect Claude Desktop, LM Studio, and other MCP clients

== Changelog ==

= 1.2.45 - January 2, 2027 =
The profile living knowledge graph explorer gets an opt-in, lazily loaded 3D view (three.js + 3d-force-graph, ~241 kB gzip chunk): the generator emits z wing floors so Map shows the memory palace as one depth floor per wing and Clusters seeds a 3D force layout; the scene mirrors the 2D state (visibility, hidden families, colour basis, node scale, search dimming, highlights, selection, drawer), adds zoom-depth label LOD, reduced-motion settle, WebGL fallback and the dim=3d deep link. New camera controls (minus / percent / plus / Fit, + / - / 0 keys), screen-space collision-free 3D labels, zoom-adaptive spheres and depth shading land with a second-click grab mode (raycast against the armed ball), drop re-aim of the orbit target, a fixed Spread slider in the 3D force layout, drawer focal actions (Recentre + a 4-way move pad, C key) and a keyboard-operable table route; the default Everything view opens with Clusters, hides the reference/similarity families and colours by node type, the time machine throttles the 3D sync (leading + trailing 120 ms), the profile-repo sync installs the root LICENSE and links the constellation image to the live graph, and skills attach to their products (99 product contains skill edges). The Content Graph plugin moves 1.1.0 to 1.3.1: zoom-aware label level-of-detail (1.2.0), the opt-in 3D lens with an accessible Node list table view, 3D Force / 3D Layers layouts, visual_3d_enabled + the nvoos_content_graph/enable_3d filter, the local vendored 3d-force-graph bundle with 37 licence files (1.3.0), and 1.3.1 restores the tracked runtime bundle that the gitignore *.min.js rule had hidden, adds screenshots 10/11, the 65-check verify-3d-lens.js build gate and the leading + trailing sync3D throttle; 172 Plugin Check warnings drop to 0 (%i table placeholders, scoped phpcs:enable, DbTest prepare emulation) and the build workflow tolerates a clean PCP report. NV oOS Forge Bridge clears its 26 Plugin Check warnings the same way, raises its minimum WordPress to 6.2 and ships 0.9.1 (immutable 0.9.0 tag). Twenty-one published npm packages sync to 0.1.0-alpha.6 (type module, adapt-for-npm.cjs, SPDX headers, peerDependencies, LICENSE, repository block) with latest moved via dist-tag-add. Proposals 237 (focal-point graph navigation) and 238 (Content Graph 3D lens) are added and the skills record the PCP cleanup mechanics and the distribution-sync runbook. Tool count unchanged ~413 base + ~1,486 Pro (~1,899 total); model catalog 2026.12.20 unchanged (266 models, 18 catalog providers); addons 37, packages 30, coding-time skills 103, security classes 13, base REST controllers 37; stale 1.2.43 build ZIPs (30 files) and superseded content-graph v1.1.0/v1.2.0/v1.3.0 and forge-bridge v0.9.0 addon ZIPs (8 files) removed.

= 1.2.44 - January 2, 2027 =
Profile living knowledge graph (Proposal 236): a new MIT example (examples/nvoos-profile-graph 0.1.0) reads NV oOS repo facts into graph.json and feeds a date-versioned README constellation SVG, a Vite + Cytoscape.js explorer deployed to GitHub Pages (relationship filters, Map/Clusters/Rings/Grid layouts, spread and node-size sliders, label modes, deep links, teal theme, wing/room grouping, evidence-only toolkit/proposal/skill cross-links), a generated request-flow SVG, and OKF/JSON/CSV/GraphML exports, with a release-time repository_dispatch step in the release workflow. Pro meta sanitization is fixed: the JetEngine meta helper now registers arrays/objects with type-matched sanitizers and REST schemas (17 array + 5 object keys repaired so quiz questions and structured meta persist) and the records REST controller registers sanitize_meta_number() instead of raw floatval() (PHP 8 ArgumentCountError on number-typed meta writes). OKF regenerate_index() now rescans the bundle via browse( $path, $fresh ) so concepts written after the first index get entries. Dependency advisories: ws 8.23.4, js-yaml 4.3.3 and glob 15.0.20 clear 33 Dependabot alerts across 13 npm trees. CI: actionlint computes PR changes from git (the PR-files API 422s on large sync PRs), 29 PHPCompatibility false positives across 22 files are silenced with rationale'd ignore pragmas, and a calendar time-bomb expiry fixture in CredentialTest is moved to 2099. Mirror sync workflows stop force-moving published release tags, and 21 standalone READMEs gain banners, screenshots and listing captures. ARCHITECTURE.md is reconciled to the 1.2.43 counts (19 providers, ~1,899 tools, 37 base + 47 Pro controllers, 119 services, 37 addons). Tool count unchanged ~413 base + ~1,486 Pro (~1,899 total); model catalog 2026.12.20 unchanged (266 models, 18 catalog providers); addons 37, packages 30, coding-time skills 103, security classes 13, base REST controllers 37; stale 1.2.42 build ZIPs (30 files) removed.

= 1.2.43 - December 30, 2026 =
The Astro Forge visual-parity loop (Proposal 230) is completed: a tested feed-band model + Topic mix/Latest/One per topic view switcher, the Shopify product quick-view dialog built from the rail endpoint, recorded text and build pixel baselines seeded from sites/<name>.verify, the parity contract as the one blocking browser gate on deploy, an advisory AI editor step (parity-editor.ts), a scoped dead-CMS asset check, DTCG token alias resolution + derived accent-hover, the media.endpoints route generator and the unknown same-origin API asset gate (Proposal 229 §8.46), plus the NUGL parity close-out (topic-mix home wire band, section cards, rail foot, boxed newsletter). The Pro addon PHP floor rises 8.1 to 8.2 (base stays 8.1) and composer audit advisories are cleared across root, addons/pro, app-skeleton and the four content-graph plugin locks (TCPDF 7.0.35, phpspreadsheet 5.13.0, Filament 5.12.7, laravel/framework 13.50.0, Symfony 7.4.27, nesbot/carbon 3.17.0); npm minimatch 11.0.31 and postcss-selector-parser 6.1.6/7.1.8 clear 21 Dependabot alerts (pillow alert 1916 stays open - no patched release). Base+Pro CRM fatals without lib/core fixed (CRM_DND, CRM_Association_Registry and the CRM workspace REST controller are guarded). The Laravel estate fixes the machine_tools config/setting collision (-> deployment_machine_tools) and ignores generated frankenphp-worker.php. Agent-workspace standards adoption (Proposal 234): AGENTS.md slimmed to a router (349 -> 83 lines), CLAUDE.md extracted (1,124 -> 482 lines), nested AGENTS.md files, .context/agent-inventory.md + agentic-security.md + skill-authoring.md, docs/project/CONSTITUTION.md, root scripts/validate-skill-{frontmatter,placement}.mjs with npm run validate:skills, and 44 skills touched (description payload 43,982 B / 46,000 B). The dictation app gains a standalone agent workspace; git-ops and astro-forge skills are updated. Tool count unchanged ~413 base + ~1,486 Pro (~1,899 total); model catalog 2026.12.20 unchanged (266 models, 18 catalog providers); addons 37, packages 30, coding-time skills 103, security classes 13, base REST controllers 37; stale 1.2.41 build ZIPs (27 files) removed. The Laravel app-skeleton upgrades to Laravel 13 (#9195): laravel/framework 13.50.0, PHP 8.3, laravel/tinker 3.2.0 and PHPUnit 12 (#[DataProvider] attributes, createStub()), with PreventRequestForgery CSRF in both Filament panel providers.

= 1.2.42 - December 25, 2026 =
Two new Pro toolkit tracks ship (Proposal 233): Architectural Design 3D/BIM (8 arch_* tools — arch_create_scene_from_floor_plan, arch_export_gltf, arch_render_architectural_still, arch_render_panorama, arch_render_walkthrough_frames, arch_extract_scene_quantities, arch_check_render_job, arch_cancel_render_job — with a pure-PHP glTF fallback, mcp_ai_arch_scene/arch_job CPTs, an optional Blender worker sidecar addons/blender-worker and a default-OFF blender_3d MCP tool group) and Video Production AI-generation depth (7 video_* tools — video_manage_shot_list, video_generate_storyboard, video_assemble_timeline, video_burn_captions, video_select_thumbnail, video_generate_clips_from_shot_list, video_check_generation_job — with mcp_ai_vp_shotlist/timeline/job CPTs and media-worker /api/video/assemble + /api/video/burn-captions routes). The Astro Forge gains a systematic visual-parity loop (Proposal 230): a profile-declared visual contract + dependency-free SSIM score, a recursive MEASURE→DIFF→TRIAGE→NARROW→SCORE pass, per-page parity contracts, an advisory design↔build class-set diff, and the NUGL parity close-out (designed article, dosage calculator, front-pages world viewer, shop pagination, category aliases, footer addresses). The Laravel estate adds multi-channel messaging: whatsapp/brevo/notify_lk remote-site connection types, a channel-agnostic send layer, and a WhatsApp inbound webhook (GET hub.challenge verification + constant-time X-Hub-Signature-256 HMAC). BOLA fix: embedded-client-config and vector-store-preload enforce object-level assistant/profession visibility. Five wp.org plugins gain commerce + MCP parity (Content Graph 1.1.0, Design System 1.0.3, Forge Bridge 0.9.0, Media Studio 1.0.3); nvoos/wifi is re-licenced proprietary. Tool count +15 Pro to ~413 base + ~1,486 Pro (~1,899 total); model catalog 2026.12.20 unchanged (266 models, 18 catalog providers); addons 37 (new blender-worker 0.1.0); coding-time skills 103; stale 1.2.40 build ZIPs (30 files) and superseded addon ZIPs removed.

= 1.2.41 - December 25, 2026 =
Content Graph moves 1.0.13 to 1.0.14 (Proposal 231, continuous lens exploration): six additive, opt-in explorer capabilities — lens/present mode (visual_lens_enabled), depth-field focus (visual_depth_focus), view presets (views / nvoos_content_graph/views), basis chips (visual_color_by), cluster level-of-detail (visual_cluster_mode), auto-pilot tour (visual_tour_enabled); new shortcode atts lens and depth_focus, new visual_config() keys; two Proposal 065 npm packages ship alongside (nvoos-graph-theme 1.1.0, nvoos-content-graph-client 1.1.0). A new ShedCloud client-app tier lands (Proposal 200): addons/shed-client 0.1.0-alpha.1 (MIT MCP client — stdio-to-HTTP shim, tool-policy mirror with drift gate, write gate) plus examples/nvoos-shed-pilot; the MCP Gateway rejects a tool name prefixed for a site the caller's key is not bound to (Proposal 225). research_product fixes the gpt-6 max_completion_tokens 400 (the shared research-completion trait now matches the whole gpt-5+ family; the OpenAI client gains a one-shot 400 self-heal). Twelve npm advisories are patched (parse5 8.1.1, es-toolkit 1.53.1, sanitize-html 2.18.2, hono 4.13.26, domutils 4.1.2, postcss-selector-parser 7.2.1) and saas-controller npm 10 ci is fixed. Media Studio gains a Live Preview blueprint and NV Digital listing palette (readme trimmed under the char cap); the WooCommerce set_id() attribute trap is documented. Three new skills: design-stitch-design-framework, hermes-mcp-orchestration, hermes-bmad-context, plus a skill placement guard. Tool count unchanged ~413 base + ~1,471 Pro (~1,884 total); model catalog 2026.12.20 unchanged (266 models, 18 catalog providers); addons 36 (new shed-client 0.1.0-alpha.1; content-graph 1.0.14), packages 30, coding-time skills 103, security classes 13, base REST controllers 37; stale 1.2.39 build ZIPs (30 files) removed.

= 1.2.40 - December 22, 2026 =
Adds the Robotics Mathematics Pro Toolkit (Proposal 220): 18 deterministic robo_math_* Pro tools (robo_math_rotation, robo_math_transform, robo_math_forward_kinematics, robo_math_inverse_kinematics, robo_math_jacobian, robo_math_workspace, robo_math_triangulate, robo_math_lidar_to_points, robo_math_sensor_fusion, robo_math_kalman_filter, robo_math_plan_path, robo_math_avoid_obstacles, robo_math_trajectory, robo_math_pid_step, robo_math_simulate_step_response, robo_math_evaluate_policy, robo_math_reward_aggregate, robo_math_plot) gated by enable_robotics_math_toolkit — pure-PHP computation, advisory and off-robot, REP 103 conventions, per-result diagnostics and a 20-fixture oracle catalog, plus a deterministic SVG plot. A new Python media-worker sidecar (addons/media-worker-py, 0.1.0, LicenseRef-Proprietary) joins the fleet with routes for 2D geometry, CRS, barcode decode, audio analysis and audio metadata; the Node media worker proxies it via src/routes/python.js. Fleet Operator is unblocked for the operator MCP loop (wp_mcp_ai_default_assistant_for_request filter, wp_mcp_ai_tool_call_full_registry_when_unscoped opt-in), and the NV oOS WebUI bundle (extensions/nv-oos-webui-ops) lands with the Hermes orchestration proposals. Docs Hub moves 0.17.1 to 0.17.2 (directory links resolve to their landing page). The dictation app adds an Unsloth Stage-2 polish provider and releases 0.6.0. Tool count +18 Pro to ~413 base + ~1,471 Pro (~1,884 total); model catalog 2026.12.20 unchanged (266 models, 18 catalog providers); addons 35 (new media-worker-py 0.1.0, Docs Hub 0.17.2), packages 28, coding-time skills 100, security classes 13, base REST controllers 37; stale 1.2.38 build ZIPs (30 files) and the superseded docs-hub 0.17.1 ZIP are removed.

= 1.2.39 - December 21, 2026 =
The December 20, 2026 model catalog refresh moves the catalog to 2026.12.20 (266 models across 18 catalog providers): new OpenAI gpt-6.3-astra; new Google gemini-helium, gemini-live-1, gemini-live-duplex-1, gemini-transcribe-1, gemini-transcribe-live-1, gemini-decision-1/-2 and gemini-nano-banana-3; and the gpt-5/gpt-5-mini/gpt-5-nano/gpt-5-pro and gemini-4-argon retirements are processed with migration entries (gpt-5 and gpt-5-pro to gpt-6.2-sol, gpt-5-mini to gpt-6.1-terra, gpt-5-nano to gpt-6-luna, gemini-4-argon to gemini-4-carbon), while gemini-4-hydrogen and gemini-4-neon fall back to gemini-helium. A new optional modality field marks the 19 non-chat entries (image, video, realtime, transcribe, decision) while chat entries omit it, and Model_Config::get_models_by_provider() defaults to chat-only so non-chat models never reach chat dropdowns. MCP Gateway moves 0.5.1 to 0.6.0 (Proposal 215: GATEWAY_ROUTE_LADDER failover with eligible-error matrix and _meta.gateway.route metadata, circuit breaker via GATEWAY_BREAKER_THRESHOLD/GATEWAY_BREAKER_COOLDOWN_MS, GET /admin/route, GATEWAY_ADMIN_TOKEN_PREVIOUS rotation overlap). Docs Hub moves 0.13.0 to 0.17.1 (sidebar folder tree, design-system branding, lint accuracy, broken-link out-of-scope filter, and the react-markdown v10 callout and inline-code rendering fix). The dictation app adds a Stage-2 provider chain (cleanup.provider_chain with per-slot ProviderEntry.model, LadderProvider failover inside the total wait_for_llm_ms budget, startup warm-up). Astro Forge gains Proposal 216 site MCP operator controls (deploy.mcp.tools allowlist, kill switch, Connect AI menu), publication-gate Coming-soon triage and shared-mirror deploy notes; the learning-repo patterns add storefront cart-math, ECA detail accessibility, cart UI states and a misk-example NDS theme. New bin/check-content-html.php detects malformed post_content HTML; wp.org release artifacts are refreshed for Content Graph 1.0.13, Forge Bridge 0.8.0 and Docs Hub 0.17.0. Tool count unchanged ~413 base + ~1,453 Pro (~1,866 total); model catalog 2026.12.20 (266 models, 18 catalog providers); addons 34 (Docs Hub 0.17.1, MCP Gateway 0.6.0), packages 28, coding-time skills 100, security classes 13, base REST controllers 37; stale 1.2.37 build ZIPs (30 files) and the superseded docs-hub 0.13.0-0.17.0 ZIPs are removed.

= 1.2.38 - December 19, 2026 =
Unsloth joins as the 19th chat provider (Proposal 213): a local, runtime-discovered OpenAI-compatible server with a required API key (stored encrypted and never echoed), endpoint /v1 normalisation, SSE streaming, thinking mode (auto/on/off), vision support and model listing with loaded metadata; the client always sends enable_tools: false and never emits enabled_tools or session_id. It is registered across the language model router, model config provider slugs, cost calculator, rate limiting, diagnostics/onboarding probes, CLI, REST, admin settings and AJAX (wp_mcp_ai_test_unsloth_connection, wp_mcp_ai_fetch_unsloth_models), the embedded addon backend registry (Unsloth -> server-side llama.cpp -> WebLLM), Pro's inference-backend selector, lib/core (UnslothClient, 3.9.0) and the Laravel/Craft/WordPress SettingsStore maps. graphic_editor_plus add_logo gains a content-aware 25-box placement grid, a busyness-driven size ladder, brand-hierarchy logo roles (primary/secondary), an anchor policy with a logo_allowed_anchors whitelist, and solid-patch rescue with logo_avoid_boxes co-brand separation. Docs Hub moves 0.5.3 to 0.13.0 (Proposal 212 knowledge-base parity: app-shell routing and SEO, llms.txt, Docs MCP server, Markdown export, privacy-first analytics/feedback, opt-in Ask AI assistant, wp-admin docs editor, opt-in GitHub PR authoring). Media Studio moves 1.0.1 to 1.0.2 (wp.org review fixes: wp_unique_filename destinations, temp path handling, export reference authorization and manifest user scope). Vite and semver advisories are patched (three glob alerts remain open in #8866). Flowhub test isolation and the shared WP_CLI stub are fixed, and the Velocity sync workflow gains a real gate output and token preflight (owner must re-mint the two Funiq PATs). Tool count unchanged ~413 base + ~1,453 Pro (~1,866 total); chat providers 18 to 19 (Unsloth; the model catalog stays 2026.12.07, 262 models); addons 34 (Docs Hub 0.13.0, Media Studio 1.0.2), packages 28, coding-time skills 100, security classes 13, base REST controllers 37; stale 1.2.36 build ZIPs (30 files) and the superseded nvoos-docs-hub-v0.5.3.zip are removed.

= 1.2.37 - December 17, 2026 =
Two new Pro toolkits ship: Robotics Training (Proposal 210 - 24 robotics_* tools gated by enable_robotics_training_toolkit, combining Team Academy programmes/tracks/lessons/consent-gated trainees/sessions/checkoffs/certificates with the off-robot read-only Robot Companion pit assistant under enable_robot_companion, an 11-lesson controls curriculum seed, FRC 2026 rules citations and a gated offline .wpilog / read-only NT4 sidecar sketch) and Flowhub Order Ahead (Proposal 211 - OAuth2/Auth0 client credentials, order payload/store/service/scheduler/transport, a signed replay-safe postback REST controller, five new tools flowhub_orders, flowhub_order_status, flowhub_order_create, flowhub_customer_lookup and flowhub_customer_sync, WP-CLI auth test and order create|status|list|sync|reconcile|retry, admin settings, and logger redaction of key headers and access_token previews). ACP sessions become durable on both hosts (mcp_ai_acp_sessions table, 30-day TTL, legacy transient migration, stable iss/sub bearer principals, transcript projection into JetEngine ai_chat_transcripts with an hourly reconcile cron and wp mcp-ai acp reconcile, privacy export/erase; Laravel nvoos_acp_sessions/DatabaseAcpSessionStore/TranscriptAcpSessionProjector with reconcile and prune commands), and @nvdigitalsolutions/nvoos-acp moves 0.1.0 to 0.1.3 (OIDC trusted publishing, registry icon, bare commands on Windows, parallel connect with a 15s timeout, non-stdio servers skipped). MCP Gateway moves 0.4.0 to 0.5.1 (GATEWAY_OAUTH_USER_SITES / GATEWAY_OAUTH_USER_SITE_CLAIM per-user OAuth site binding, GATEWAY_OAUTH_PUBLIC_SITES advertised-reach allowlist, tools/list titles, OAuth-first landing page with the sandbox key in its own section) and Claude Gateway Plugin moves 0.1.3 to 0.1.4 (directory text-scan scrub plus a validator scan). graphic_editor_plus add_logo gains vision-aware placement, safe-zone insets and a duplicate-logo guard. Proprietary licensing is documented as source-available with third-party notices, Media Studio rebuilds its clean wp.org ZIP behind the PCP matrix, and Content Graph 1.0.12 to 1.0.13 fixes Related Content. Tool count moves to ~413 base + ~1,453 Pro (~1,866 total, +29 Pro); addons 34 (MCP Gateway 0.5.1, Claude Gateway Plugin 0.1.4), packages 28 (nvoos-acp 0.1.3), coding-time skills 100 (new flowhub-order-ahead), security classes 13, base REST controllers 37; stale 1.2.35 build ZIPs (30 files) and the superseded nvoos-content-graph-v1.0.12.zip are removed.

= 1.2.36 - December 14, 2026 =
ACP v1 registry agent and dual-host bridge: the MIT @nvdigitalsolutions/nvoos-acp 0.1.0 stdio adapter (registry id nv-oos) lets Zed, JetBrains and any Agent Client Protocol client drive an assistant on a WordPress or Laravel site. The ACP protocol, session lifecycle, chat bridge and approval broker move into lib/core behind host-owned stores and emitters; WordPress mounts /wp-json/mcp-ai/v1/acp (unary JSON-RPC), /acp/prompt (SSE updates/permission/done/error), /acp/permission and the deprecated /acp/sse (410) behind enable_acp_server (404 when off), requiring PHP 8.2+ and lib/core and rejecting guest tokens, with .well-known/ai-peer advertising the bridge; Laravel mirrors /api/v1/acp* with throttle:acp, scope:estate,assistant and EnsureAcpEnabled. Bootstrap autoload now skips loader-guarded class-only requires through the Composer classmap (side-effect files stay eager in an enforced blocklist), and the Pro vendor autoloader is lazy-loaded through a prefix-scoped shim before Pro tool registration. MCP Gateway moves 0.3.4 to 0.4.0: MCP 2025-11-25 negotiation, GET /mcp 405 for SSE clients, MCP-Protocol-Version validation, a tool-name preflight CLI, GATEWAY_KEY_LABELS/fingerprints replacing raw-key logging, Cloudflare Access JWT identity and origin-bypass protection, plus a deploy-verify job in the sync workflow. Fleet Operator moves to 1.1.0 with Claude Code (.mcp.json) and Codex (config.toml) client configs; Claude Gateway Plugin moves to 0.1.3; Forge Bridge moves to 0.8.0 (cannabis licence verification, team invitations and appeals, brand link queue and matcher, read-only listing meta on the REST record). Astro Forge defaults the managed proxy to the record origin, prerenders every emitted route via a src/pages walk, probes the listen port before binding, returns a transparent SVG placeholder for HTML-fallback media, emits Pagefind facets, defines numeric spacing tokens and adds forge gate-install/gate-link. Fixed: the legacy cron migration no longer removes its own plugins_loaded callback (which skipped priority-30 callbacks such as transcript retention init), and transcript retention is loaded with the transcript chain and initialized immediately when autoloaded after plugins_loaded. Stale 1.2.34 build ZIPs (30 files) and the superseded nvoos-fleet-operator-v1.0.0.zip are removed. Tool count (~413 base + ~1,424 Pro = ~1,837), addons (34), base REST controllers (37) and the model catalog (2026.12.07) are unchanged; coding-time skills 99; security classes 13.

= 1.2.35 - December 14, 2026 =
Forge Bridge 0.7.0 adds claimable listings and owner accounts: passwordless owner sign-in (`/auth/request-code` to `/auth/exchange`, a revocable portal token stored hashed with a 7-day TTL, throttled per IP and per address), `/claims/*` for create, verify by email/phone/DNS, dispute, transfer and accept, allowlisted `/listings/{key}` reads and patches with field-level pending diffs and approve/reject moderation, `/listings/{key}/managers` for team members, and a data-layer write guard that funnels every write through `wp_insert_post_data` and the post-meta filters, reverting unauthorised column changes and refusing meta writes so a form, AJAX handler or integration cannot edit a claimed listing behind the checks. On the plugin side, two chat-client bugs and two security defects where the plugin reported protection it did not have. The async stream endpoint keeps its {session_id} placeholder now (esc_url_raw() was stripping the braces, so every reply retried a literal session_id path against a 401), and chat_theme reaches the browser with precedence explicit visitor choice, then site setting, then OS; the default moves from light to auto so an un-configured site is not pinned to light on upgrade. WP_MCP_AI_AI_Safety_Guard enforces enable_prompt_injection_detector, prompt_injection_sensitivity, prompt_injection_mode, enable_pii_filter, pii_filter_patterns, pii_filter_side and pii_filter_mode on the WordPress chat path; they were declared, validated and scored by WP_MCP_AI_Security_Posture but read only by the Laravel adapter. Screening vetoes at wp_mcp_ai_pre_chat_message, request redaction transforms at wp_mcp_ai_chat_messages (a veto hook cannot rewrite), and response handling runs at wp_mcp_ai_pre_response_render; the system prompt is never scrubbed. pii_filter_side now defaults to request, because response scrubbing cannot tell a visitor's card number from the business's own support address. Guest rate limiting resolves through wp_mcp_ai_get_client_ip() instead of raw REMOTE_ADDR, so a CDN edge no longer collapses every visitor into one bucket, and rate_limit_by (user_id, ip, both) is honoured; it was previously read by no enforcement code. wp_mcp_ai_prompt_injection_detected has one contract, ($detection_result, $text, $assistant_id), matching its only production listener. Saved excerpts are normalised to plain text and the excerpt is recorded as a text sink. The forms bridge accepts a forged front end's cross-origin referrer through wp_validate_redirect() with the operator's forms-origin allowlist added for the dispatch only, CTA tokens survive the token-span rewrite, incremental forge builds are opt-in, and mirror syncs snapshot correctly from a shallow checkout. Media Studio moves to 1.0.1 for the WordPress.org pre-review fixes. New mcp-ai-wpoos-public-chat-bubble skill (99 coding-time skills) and six stale bundled mirrors re-synced byte-identical; wp-security-deep gains a decorative-controls check and wp-plugin-hooks documents that a veto filter cannot transform. Security classes 13. Tool count, addons (34), base REST controllers (37) and the model catalog (2026.12.07) unchanged.

= 1.2.34 - December 12, 2026 =
v2 onboarding is now the default first run: Site Brief, recommendation, connection (NV oOS Cloud Pro/Complete or BYOK), review and consent, eight-pillar verification and first win, with five presets that configure assistants, tools, models, memory, the OKF knowledge pack and monthly cost caps. Variable-cost consent and caps are recorded before any API call. The legacy wizard remains a kill switch (WP_MCP_AI_ONBOARDING_V1 or the wp_mcp_ai_onboarding_v1_enabled filter); WP_MCP_AI_ONBOARDING_V2=false or the wp_mcp_ai_onboarding_v2_enabled filter disables v2. The first-run path also fixes the form wipe in setStatus(), redacts credential-like keys from rollback snapshots while preserving live provider keys, and clears wp_mcp_ai_onboarding_complete on "Start over". The Nvoos\Core autoloader now loads before the Pro addon (includes/bootstrap/oos-autoloader.php), and the Pro CRM support classes guard their contracts with interface_exists(), fixing the CampaignStoreInterface fatal on Complete 1.2.32/1.2.33 with the CRM toolkit enabled.

Runtime trust and evaluation hardening lands (Proposal 198): response-confidence extractors (OpenAI/Gemini/Hugging Face logprobs plus a null extractor) feed a geometric-mean/P10/min aggregator, isotonic calibration (fitter, metrics, identity/isotonic/stored calibrators and a store) and a CascadeRouter whose off/shadow/validator mode decides whether confidence gates acceptance; dataset contracts and eval evidence extend the promotion gate, and ml_train gains metric_baseline and degradation (standard = the seven-condition suite) plus a simple-model baseline. PSI, KSWIN and Page-Hinkley drift detectors, a seeded drift benchmark, the degradation suite and a baseline policy wire into MlService, the eval suite, the drift monitor and the promotion gate with typed failures. Trust quarantine adds ContentTrust, UntrustedContentGuard, TurnTrustTracker, ToolResultSanitizer integration, QuarantineRegistry/QuarantineRecord/store, QuarantineGuard and SharedStateAccessGuard, with Pro quarantine/trust stores and a CLI command; wake_up_context is behind the shared-state guard. Router weights/regret and semantic rulers (ConceptRuler, ConceptScore, builder/scorer, store contract) land with a Pro concept-ruler store and a confidence/ruler CLI report. Every new behaviour is off by default, classify() is byte-identical, and Epic 8 (cross-tenant evaluation) is parked at its data gate (at least 30 incidents per quarter and 100 labelled transitions). Proposal 198 adds no tools.

CRM communications intelligence lands (Proposal 194, P1/P2): DND v2 replaces the boolean DNC check at the send gate (clear/blocked/unknown, global or channel scope, inbound/outbound/both, closed reason pack, audited writes; an absent row is clear and only an unreadable stored record is unknown), typed associations enforce cardinality for works_for, employs, belongs_to, associated_with and opened, and the tag registry, sending-identity/reputation, workflow wait/re-entry, lost-reason/speed-to-lead and bot-persona/NPS primitives ship in lib/core with WordPress and Laravel stores. Four Pro tools join the registry: manage_crm_dnd, manage_crm_association, export_workspace_snapshot and import_workspace_snapshot. The workspace snapshot is a schema-1 nvoos-crm-workspace bundle with an export allowlist, recursive secret redaction, a dry-run planner (skip/merge/overwrite), a pure applier, a WordPress store (autoload off, 1 MB guard), a Laravel store and a Pro console Workspace tab with mandatory preview and overwrite acknowledgement. The missing-record rule is aligned across the tool, WordPress gate, Laravel endpoint and Proposal 194.1 with the CAN-SPAM/GDPR Art. 21(2)-(3) rationale.

Astro Forge renders legacy TagDiv Composer and WPBakery shortcodes as semantic HTML (base64 and URL-encoded attributes decoded, unknown paired shortcodes preserved, [sic] untouched, SEO descriptions clamped to about 160 characters), re-points Photon upload URLs at the CMS before Astro's Image fetch, exposes media.maxTotalMb as a typed profile field, adds a scale_reference anchor and warning to product_actualization for small items, and gates deploy CI on a public CMS source. Forge Bridge moves to 0.6.1: the CMS front-end redirect exempts BlogVault/MalCare management probes on the home path with an uncached 200 and X-NV-Management-Health: 1, while every other path still 301s; header calls guard headers_sent(). Media Studio 1.0.0 gains a public mirror and standalone-first listing. Dependency advisories in css-what, archiver and glob are closed, the Pro tool coverage manifest is regenerated, and the Astro Forge skill is split below Zed's 100 KB load limit.

Tool count: about 413 base + 1,424 Pro (about 1,837 total, +4 Pro). Addons 34 (Media Studio 1.0.0; Forge Bridge distribution 0.6.1). Model catalog 2026.12.07 unchanged (262 models, 18 providers). Coding-time skills 98; security classes 12; base REST controllers 37. The stale 1.2.32 build set (30 files) is removed.

= 1.2.33 - December 11, 2026 =
The CRM workspace lands on both runtimes, and the Laravel toolkit parity track closes three toolkits. The Pro SPA gains a tabbed CRM workspace (Contacts, Companies, Deals with a drag/keyboard pipeline board, Inbox with gated replies, Segments, Campaigns, Insights and Records), Contact 360, a six-metric home cockpit and a measured attribution timeline; five Pro tools join the registry (get_contact_timeline, get_crm_attribution, manage_crm_segment, manage_crm_campaign, get_crm_campaign_performance), and the CRM support layer now loads before init so consent, DNC, the pre-send gate, the message log and deliverability caps cannot be skipped. The Laravel runtime serves /api/v1/crm/* (contacts, companies, deals with the stage ledger and moves, timeline, attribution, pipeline, inbox read model, segments and campaigns) with per-estate tenant scoping; email-marketing reaches 7/7, project-management 19/19 and places 11/13 (reads, enrichment/search over Places API New with field masks, import/research, proximity/price/amenity/open-now filters, aggregate and write with hierarchy, provenance and review distribution), while import_places_from_html and find_bookable_places are deferred with named prerequisites. Media Studio 1.0.0 ships standalone WordPress.org packaging (readme, LICENSE, listing assets, Plugin Check 0 errors, no React bundled). The MCP Gateway moves to 0.3.4 with a published read-only demo key, and the root README, manifests, registry and listings gain WordPress/Laravel/licence metadata plus JSON-LD. The licence scope preface is restored in LICENSE. Fixed: the inverted base-opacity image-mask check, empty-touch attribution and stale campaign-id caching, CRM pipeline double counting and meta-family drift. Quality: PSR-12/WPCS and PHPStan iterable-type gates are clean, inherited PHPUnit drift is repaired, npm 10.8.2 npm ci works again, and the docs budget is ratcheted. Tool count: about 413 base + 1,420 Pro (about 1,833 total, +5 Pro). Addons 34 (MCP Gateway 0.3.4). Coding-time skills 98.

= 1.2.32 - December 10, 2026 =
Canvas Studio and Nano Banana 3 layer tools land. addons/media-studio reaches 0.8.0 with a layer-based, mask-first editing surface (document CRUD, Konva stage with zoom/pan/undo, layer inspector, rectangle/brush/lasso masks, 9 foundational + 14 capability recipes, an edit graph with masters/compare/branch, Brand Lock tokens and WCAG contrast, reference-image slots, async operations with polling, a proof view and composite export) behind a private nvoos_canvas CPT and /nvoos-media-studio/v1/canvas/* routes. Async canvas operations queue through Action Scheduler group nvoos-canvas. Canvas provenance renders the composite, runs the Brand Lock contrast gate, writes IPTC XMP, builds the nvoos-canvas-c2pa/v1 manifest, hashes and signs the final bytes through the c2pa_sign_url seam. Canvas agent tools: canvas_get_state, canvas_apply_recipe, canvas_create_mask, canvas_decompose and canvas_export. Five new base image tools (decompose_image_layers, vectorize_image_layers, upscale_image_nano_banana, segment_image_objects, generate_depth_map) and two OKF tools (okf_read_concepts, okf_patch_concept); edit_gemini_image gains image_size, background, thinking_level, mask_attachment_id, reference_attachment_ids and previous_interaction_id. gemini-nano-banana-3 is in both Gemini image allowlists, the admin image-model selector and media-model-catalog.json (v1.2.0). The window also reconciles bridge cart sync (#8843), isolates the cart cookie (#8844), guards remote product publishing (#8842), adds the POD resolution gate and print-master/mockup queues (#8817/#8833/#8834, +2 Pro), preserves nested OKF frontmatter (#8830), honours the assistant provider in the chat CLI (#8814), wires Turnstile into the emitted forms (#8850), and fixes the contradictory SPDX licence headers with a hardened boundary gate (#8847). Tool count: about 413 base + 1,415 Pro (about 1,828 total). Addons 34 (media-studio 0.8.0). Coding-time skills 98.

= 1.2.31 - December 8, 2026 =

Bumped to 1.2.31 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION, package.json and readme.txt Stable tag (README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md follow). Default-data seeding is now one-shot, locked and idempotent. The team and task-plan seeders no longer insert on admin_init; they queue a single unique Action Scheduler job (WP-Cron fallback) when the completion gate is unset, run it under the new WP_MCP_AI_Seed_Guard lock, and mark a versioned gate only on success. The guard re-reads through the notoptions negative cache, so a finished seed cannot look unfinished and re-run. Seeding is create-if-absent: an existing slug in any non-trash status is skipped (a draft is never published by a seed), inserts stop at expected_count plus 10 percent, and WP_MCP_AI_Team_Repository::save() resolves an existing team by slug when no ID is supplied, so a retry or a double-clicked reseed cannot duplicate rows. Expected counts, gates and versions now live in includes/knowledge-base/seed-registry.json; the Content Graph AI Platform ships a mirror with the same gate names. The team reseed AJAX handler takes the lock, refuses a bulk replace above the ceiling, and marks the dataset seeded only when every save succeeded.

Proposal 191 lands the CRM business profile and import gate: one validated profile record (schema version 1) with lineage, a suppression list, a deliverability check and a pre-send gate, a profile-aware CSV import gate, and the get_business_profile and update_business_profile tools. The Astro Bridge maps the WooCommerce 11 cart and checkout payloads and emits on-site commerce events (bridge 1.3.2); the Astro Forge hardens the gate/managed cache boundaries, adds a prewarm step and ships a shared media-manifest stage with EditorialBand and commerce cart/checkout templates; the page-agent header and Schedule Anything dist are re-synced; dead error_log calls across the DietPi, architect, regulatory-registration and site-builder tools route through the plugin logger; minimatch moves to 11.0.10; and the root phpcs ruleset stops applying base-plugin conventions to plugins/*. The 56 accidentally committed temporary bridge-package files are removed and .tmp-*/ is gitignored.

Tool count moves to ~406 base + ~1,413 Pro (~1,819 total, +2 Pro); addons 34 (Astro Bridge 1.3.0 to 1.3.2); model catalog 2026.12.07 unchanged (262 models, 18 providers); coding-time skills 98; the knowledge-base facts are refreshed to 1.2.31.

= 1.2.30 - December 7, 2026 =

Bumped to 1.2.30 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION, package.json and readme.txt Stable tag (README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md follow). The Frappe product suite lands (Proposal 189): a shared MIT lib/core client speaks Frappe 16's built-in MCP server (POST /api/v2/mcp, with a server/discover fallback) and the REST resource API for v15 and non-MCP roles, and 46 new base tools cover schema discovery, document reads and counts, draft-only creates (docstatus 0, typed allowlists, dry_run, write and state-changing flags), comments, aggregates, reports, ERP ageing/stock/project/finance, reorder suggestions, quotation and purchase-order drafts, Wiki, Gameplan, Raven, Suite, Insights, LMS, Builder and Education. The tools register through wp_mcp_ai_default_tools only when lib/core is present, so a WordPress.org base build without lib/ never advertises them; results redact salary, bank, tax-id, national-id and SSN shapes, and the set is bench-verified against live Frappe 16 sites.

The OpenAI-compatible facade (Proposal 190) makes the estate a provider for LiteLLM/Frappe Flow and any OpenAI SDK: lib/core maps requests to chat.completion and chat.completion.chunk, WordPress serves /wp-json/mcp-ai/v1/openai/v1/models and /chat/completions behind the REST authenticator with guest tokens rejected and the OpenAI error envelope on every failure, and Laravel serves the same routes inside sanctum/auth0 plus tenant scoping with throttle:openai and a pre-dispatch budget check. stream=true is a live stream on both hosts, docs/contracts/openai-chat-completions.md v1.0.1 plus 21 shared vectors, a PHPUnit runner and bin/openai-contract-smoke.mjs make the contract executable, and examples/nvoos-frappe-flow ships the LiteLLM provider. Provider keys now resolve through WP_MCP_AI_Credential_Resolver.

A native Frappe bridge (Proposal 187) lands as examples/nvoos-frappe-bridge: a Frappe app (nvoos_bridge) with same-origin whitelisted methods, a server-side Python client holding the credential, Settings/Health/Audit DocTypes, CSRF on every POST and a React 19 plus frappe-ui SPA, validated by a deterministic bench (reset, seed, 13-check acceptance, harness + bench Playwright lanes, multi-site and ERPNext coexistence, V6 drills). The storefront gains Print-on-demand and Printful fulfilment (webhook, idempotent queueing, mockups, size guides), ProductGroup JSON-LD, server-rendered variant PDPs, ten more static chart types and PDF/DOCX spec sheets; F&B reservations add an atomic slot-hold ledger and the public nvoos-booking/v1 contract with HMAC-signed cancellations; and get_table_availability and create_reservation are the two new Pro tools. Forged managed sites gain an opt-in /mcp surface with four credential modes, aggregate-only availability, key-gated invoices and a server-rendered booking form, and Places gains full directory parity. The Complete Console gains /org-teams routing, endpoint-axis gating, a route-parity test, build budgets and axe/nav sweeps that fixed real contrast, focus-trap and accessible-name defects. dompurify moves to 3.5.1 across seven npm trees (14 advisories) and CREDITS.md is rebuilt to 505 packages across 46 sections behind automated gates.

The December 2026 model catalog moves to 2026.12.07 with 262 models across 18 providers: OpenAI adds gpt-6.2-astra, gpt-6.2-sol, gpt-image-2.6-sunburst and gpt-image-2.6-flare; Anthropic adds Fable 5.2 and Mythos 5.2; Google adds Gemini 4 Carbon/Neon/Hydrogen/Live/Live Translate and Gemini Omni 1.2 Flash; Z.AI adds GLM-5.4. Gemini 4 Argon is deprecated; Gemini Omni 1.1 Flash, Gemini 3.1 Flash Image Preview and Claude Sonnet 4.5 are removed with migration entries; GPT Image 2 and Claude Opus 4.5 are recorded as deprecated; defaults move to gpt-6.2-sol, gpt-image-2.6-sunburst, gemini-4-live and gemini-omni-1.2-flash. The Laravel mirror is regenerated. Tool count moves to ~406 base + ~1,411 Pro (~1,817 total, +46 base and +2 Pro); addons 34; coding-time skills 98.

= 1.2.29 - December 3, 2026 =

Bumped to 1.2.29 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION, package.json and readme.txt Stable tag (README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md follow). The Places directory toolkit lands end to end. lib/core (MIT) gains the framework-agnostic domain - Place, PlaceQuery, PlaceCollection, PlaceFacets, the address/geo/hours/rating/socials/term/link value objects, PlacesService, PlacesPaths, PlacesLandingPolicy and the PlaceStoreInterface/PlaceProviderInterface/PlaceLinkAggregatorInterface contracts - while the WordPress storage, capability checks and partner credentials stay proprietary. The Pro adapter registers the mcp_ai_place CPT, makes every _place_* fact REST-readable with a JSON Schema, adds orderby=rating|views|reviews|featured, and never drops an unrated place from an ordered query (each sort joins a grouped subquery and orders on COALESCE(value, 0) instead of INNER JOINing on meta_key); facets count the filtered selection, search widens to the address meta, and the mapper absorbs legacy hours shapes. place_providers joins the toolkit: links returns grouped outbound descriptors, sync persists a parsed identifier with a dry run through PlacesService::syncProvider(), and lookup is an admin-only Tripadvisor preview carrying display_rules (indexable false, cache 24 hours). Tripadvisor, Booking.com and Uber Eats are first-class partners: identifiers and canonical URLs only, no licensed content persisted, a 10-second GET that caches only successes, Booking marked sponsored only with an affiliate id, Uber Eats only with a network tracking URL, and a malformed tracking URL ignored rather than used. A Proprietary Laravel adapter binds the same contracts over nvoos_places, nvoos_place_terms, the term pivot and PlaceStore, with oos.places reading the WordPress option names verbatim and binding non-singleton so a changed partner key applies on the next request. The jamaicas.best migration turns a Directory Engine export into 123 places (coordinates, phones, websites, view counts), a 301 map and a term manifest while discarding all 82,239 characters of legacy prose and every scraped image; the forge build produces 166 pages, 10 indexable landings and 123 redirects with every target present.

Pilot readiness Phase 0 (Proposal 177) ships the policy, eval and audit cores: a strict PolicyProfileLoader and deterministic first-match PolicyEvaluator with dec_ ids; a deny-only ClaimPolicyGuard that fails closed on an unauthenticated subject, a missing tenant claim, undeclared capability flags, or approval without a ticket store; a content-addressed EvalDatasetCompiler with canonical dedupe, conflict reporting, seeded splits and a sealed holdout; self-verifying DatasetVersion manifests and EvalRunRecord pins (tag and hash); and an HMAC audit chain (nvoos.audit.v1, canonical JSON with floats rejected, first-invalid-sequence verification) whose export bundle refuses to ship a broken chain. Three versioned dbDelta tables store datasets, versions and content-addressed items. The post-window (32 PRs, #8644-#8675) ships the rest of the enforcement stack: WP_MCP_AI_REST_Policy_Gate runs on rest_pre_dispatch and returns 401 (with a Bearer challenge), 403, 428 or 403 policy_core_missing before the handler, reading the tenant only from wp_mcp_ai_auth_claims and emitting wp_mcp_ai_policy_decision for every outcome; WP_MCP_AI_Db_Policy_Guard derives the tier from the db_ slug and the tenant from the execution context (never an argument), and the write compiler refuses any SET naming the tenant column; the twelve-case negative matrix asserts status, error code, the Bearer challenge and exactly one audit decision per case. The WordPress audit chain adds nvoos.mcp_ai_audit_chain (unique tenant/sequence), a per-tenant lock, an HTTPS external writer with a dead-letter queue, 6-year/180-day retention that archives without deleting, and wp mcp-ai audit verify|export|retain|tail (the export refuses a chain that does not verify); W3C traceparent is parsed to its 32-hex trace id. Eval gains LangSmith/JSONL import with PII scrubbing, the append-only review queue and rubric v1 (kappa/alpha floor 0.667), the provider matrix runner with Wilson intervals, and local-mode run manifests plus smoke repeats (paid_calls = 0, variance/flakiness reported). The Python nvoos-mcp-client gains a TokenProvider (client-credentials, PKCE S256, RFC 8707 resource indicators, issuer-keyed cache, redacted tokens) and W3C trace propagation, and lib/core gains the host-free ClaimNormalizer. The gateway can require namespaced claims and scopes in policy rules, and a signature-valid token with no aud is a hard 401. Cognition ships the Builder Profile (Proposals 179/180: a 34-metric local report plus an in-app Builder tab that consumes only nvoos.builder.stats/1), and the MongoDB PD-11 evidence pack (Docker fixture, 33/33 gate, intake sheet) lands. Kitesurf (Proposal 178) becomes an opt-in CDP render backend: canonical /api/browser/screenshot|pdf plus an action dispatcher, RENDER_BACKEND=chromium|kitesurf|auto (default Chromium), engine-native settle with a 500 ms quiet window, a fail-closed egress allowlist, a raw-CDP PDF bridge, a circuit breaker and a secret-free health endpoint; Docker G0 is GO (warm p50 about 300 ms, 637.5 MiB after 100+ renders, 8/8 concurrent), and fidelity gates stay on Chromium. Forge operations stop aborting on one site (per-site subshell isolation, a failing run at the end), design-less profiles run the browser-free verify --minimal gates, and a new actionlint gate lints changed workflows. Design System moves 1.0.1 to 1.0.2 behind a new full-severity Plugin Check workflow (WooCommerce email rebrand veto, entity-decoded import validation, is_scalar guards, a Linux ZIP-builder fix). All 58 Dependabot alerts close (react-router 7.18.7, tar removed via canvas 3.2.3, ws, websocket-driver, terser, webpack-dev-middleware, Laravel framework 12.75.0) and npm 10 npm ci validates again after the glob 14 floor. CancellationToken::withDeadline(0.0) now deterministically reports deadline_exceeded. Model catalog stays v2026.11.03 (251 models, 18 providers). Tool count moves to about 360 base + 1,409 Pro (about 1,769 total, +1 Pro for place_providers; base registry zero diff; the Places/policy/eval/audit lib/core classes are dual-layer and described, not counted); addons 34 (Design System 1.0.1 to 1.0.2); coding-time skills 96 (no new skill; 14 updated in place; description payload 45,456 B against the 46,000 B gate). Counts are unchanged in the post-window (tool count about 360 base + 1,409 Pro, addons 34, catalog v2026.11.03, security classes 12, base REST controllers 36). Thirty-six new @since tags that read 1.2.30/1.2.31/1.2.32 are corrected to 1.2.29 across 23 files. No stale build ZIPs: every nvoos-*.zip matches its addon header and the 1.2.29 current plus 1.2.28 fallback sets are retained; the 1.2.27 set (30 files) and the superseded nvoos-design-system-v1.0.1.zip were removed by the catch-up.

= 1.2.28 - December 2, 2026 =

Bumped to 1.2.28 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION, package.json and readme.txt Stable tag (README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md follow). A classical ML engine ships inside Pro (Proposal 176): eight estimators (linear/logistic regression, decision tree, random forest, k-nearest neighbours, SVM, k-means, naive Bayes) train and score in lib/core, with versioned, hash-verified artifacts persisted by WordPress and Laravel. Five tools - ml_train, ml_predict, ml_evaluate, ml_list_models and ml_job_status - read from WooCommerce orders and products, inventory, metric events and CRM deals, queue async training on a dedicated ml.training RabbitMQ queue (6-hour TTL, shared dead-letter exchange, bin/ml-worker.php consumer), calibrate with Platt/isotonic, explain natively or by permutation, and report evaluation v2 with 95% confidence intervals. Promotion is gated on structural/PII/marginal-gain admission and eval history, with an admitted-alias map, a promotion learning log and gate-safe rollback; model cards are PII-redacted, PSI drift is recorded with alert hooks, and an opt-in weekly outcome trainer learns from tool-scorer acceptance history. Artifacts up to 256 KB stay in post_content, 256 KB to 8 MB spill to wp_mcp_ai_ml_payloads with a SHA-256 checksum, and anything larger is refused (ml_model_too_large). The Laravel profile adds nvoos_ml_models and nvoos_ml_aliases migrations, a tenant-scoped EloquentMlModelStore that refuses champion deletion, TrainMlModelJob, MlModelPolicy over oos.ml.* Gate abilities, and ml:models/ml:train/ml:evaluate/ml:promote commands. The engine is gated by the Advanced Analytics toolkit, wp_mcp_ai_ml_enabled and PHP 8.2+, and deterministic analytics paths keep working with it off; the engine API was normalised to PSR-1 camelCase (array keys and the artifact JSON schema stay snake_case), a breaking change only for out-of-repo nvoos/core consumers of the unreleased engine.

Cognition moves to 0.5.0 with Capture Studio (Proposal 175): a capture module composes the existing mic capture and freeze-frame snippet path around a session-folder contract (session.json in nvoos.capture.session/1, audio.wav, frames/, optional frames.jsonl); the app records and the workstation encodes (bin/assemble-capture-session.mjs), with on-change frames as the default and no FFmpeg in the app. A five-video getting-started series adds three capture scripts plus SRT/VTT caption generation, and fixes four pipeline bugs (segment naming before merge, the providers-tab selector, ffprobe narration timing, pad-to-narration instead of -shortest). scripts/feature-union.txt is now the single feature list read by CI and publish-nvoos-dictate.yml - the previous publish passed no --features at all, so 0.4.0 shipped default-feature installers; ONNX Runtime is statically linked and the Windows resource map that broke plain cargo clippy/test is reverted. The Forge Bridge gains a real WordPress Playground preview: the Live Preview blueprint installs and activates the published plugin, an idempotent seed configures posts, /bridge-console/, redirects and settings, and a demo-only mu-plugin intercepts the outbound demo URLs; the directory importer appends a missing self-install step after every other step, so the preview must install first. NV oOS Cloud is hardened: the Stripe webhook is reachable again (the authenticated app mounts on /v1/*, not /), automatic_tax is opt-in via STRIPE_AUTOMATIC_TAX because fresh customers have no address, and SaaS Controller 0.4.0 resolves real D1/KV bindings, unwraps the multipart worker script before hashing, uses POST for D1 and fails closed (worker_binding_unresolved) instead of sending names. The PHP 8 REST fatal is fixed: sanitize_callback receives three arguments, so every affected REST argument and show_in_rest meta registration now uses a one-argument closure instead of a bare floatval, with a rest_do_request regression test. 16 of 19 Dependabot alerts close (glob 14.0.6, minimatch >=11.0.8, http-proxy-middleware >=4.2.1 <5), composer audit is clean (Symfony http-client/filesystem/validator), Rust cookie moves to 0.18.3, and the Pro tar override is bounded below 8 because tar 8 breaks canvas 2.x. npm catches up to 0.1.0-alpha.5 for nvoos-audio, nvoos-dom-batcher, nvoos-slash-commands, nvoos-mcp-client and nvoos-tool-types (three were bumped but never republished; two were never published), and npm-publish.yml now handles source-only packages and a lockfile-less TypeScript build. Model catalog stays v2026.11.03 (251 models, 18 providers). Tool count moves to ~360 base + ~1,408 Pro (~1,768 total, +5 Pro for the ML tools; base registry zero diff); addons 34 (SaaS Controller 0.3.0 to 0.4.0); coding-time skills 96 (no new skill; eight updated in place; description payload 45,906 B against the 46,000 B gate). No in-window @since correction was owed. Stale build ZIPs removed: the 1.2.26 set (30 files) plus the superseded nvoos-saas-controller-v0.3.0.zip.

= 1.2.27 - December 1, 2026 =

Bumped to 1.2.27 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION, package.json and readme.txt Stable tag (README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md follow). The polyglot boundary lands (Proposal 174, Phases 0-5): PHP lib/core stays the shared kernel, and other languages join the estate only as clients, gateways, tool packs and sidecars over the MCP wire - never as a translation of the core. New .context/polyglot-boundary.md and the 96th coding-time skill, mcp-ai-wpoos-polyglot-boundary, record the four roles, the three licence tiers (MIT shared kernel, GPL distribution channel, Proprietary sold product) and findings F-2 to F-6. The Astro Bridge's private client is extracted as @nvdigitalsolutions/nvoos-mcp-client 0.1.0-alpha.1 (TypeScript) and nvoos-mcp-client 0.1.0a1 (Python): cursor-paginated tools/list, MRTR input_required, a typed error taxonomy and an optional outputSchema hook, with the bridge's conformance test as the oracle (empty diff past the import line) and shared JSON vectors (21 TS and 30 Python, drift-gated by sync-vectors.py --check). nvoos-tool-types 0.1.0-alpha.1 generates TypeScript types and optional Zod schemas from a tools/list payload as committed source, because Zod 4's fromJSONSchema() is still experimental, and the new addons/nvoos-mcp-tool-pack 0.1.0-alpha.1 is a first-party MCP server that authors its own tools with zero runtime dependencies (addon count 33 to 34). Phase 0 makes metadata drift fail the build: bin/check-npm-parity.php cross-checks every package.json against its server.json and the docs-scopes licence fallback (26 packages consistent), packages/ joins bin/check-license-boundary.sh through a JS/TS/.py header scan, npm-publish.yml gains id-token: write and --provenance, the registry lag is corrected in server.json (alpha.4 to alpha.5), and packages/README.md states the licence matrix with the bridge's GPL derivation asserted positively. Gmail reads get cheaper and quieter: search_gmail excludes Promotions, Social and Forums by default (noise_filter standard, strict or off, filterable via wp_mcp_ai_search_gmail_default_noise_filter), honours inclusive date bounds, exclude_domains and has_attachment, and returns its dropped pagination fields again (effective_query, noise_filter, noise_suppressed, next_page_token, has_more); the new Pro tool get_gmail_threads reads 1 to 25 threads per call in metadata-first mode (40 Gmail quota units per thread against 120 for full) with per-thread errors and a max_total_chars budget. query becomes optional because scope, date bounds and the noise filter can describe a complete search; a new inbox_and_sent scope answers "who still owes me a reply" and stays opt-in so inbox volumes do not double; three silent bugs in WP_MCP_AI_Gmail_Search_Query are fixed (the default in:inbox scope and the category exclusions were skipped on an empty query, and the effective query carried a leading space); and a Gmail 404 now returns wp_mcp_ai_gmail_not_found naming the entity, its ID and the mailbox with typed thread_id and message_id data. The agentic loop gets a wall clock: wp_mcp_ai_max_agentic_loop_seconds (0 unbounded by default) stops before the next tool round, strips unexecuted tool calls so no orphaned assistant turn is stored, appends a filterable truncation notice and returns partial, loop_time_exhausted and agentic_iterations, while scheduled assistant runs derive the budget from their dispatch timeout minus the 150-second ASSISTANT_RUN_BUDGET_MARGIN scoped to rest_do_request() so interactive chat stays unbounded. lib/core gains deadline parity: CancellationToken::withDeadline() now has callers, a deadline exit is recorded as deadline_exceeded rather than an operator aborted, it carries the same truncation notice (overridable via options[deadline_notice]) and emits a streaming status event. raise_time_limit_for_loop() raises the ceiling to budget plus 60 seconds (wp_mcp_ai_agentic_loop_time_limit_margin) and only ever raises. The queue-only switch is site-wide: wp_mcp_ai_pro_schedule_allow_async_runner (default true) is registered at init() rather than around the enqueue, because Action Scheduler dispatches its async request runner on the shutdown of any request that finds due actions, so an enqueue-scoped filter had no effect; measured on the affected host, the dying web request already carried a 900-second max_execution_time and still ended at 60.6 seconds, a host-level cap set_time_limit() cannot override. Running schedule records now carry a lease (RUN_LEASE_TTL 240 seconds, RUN_HEARTBEAT_INTERVAL 30 seconds) with a heartbeat on wp_mcp_ai_agentic_iteration_complete that refuses to touch a terminal record, so is_run_expired() prefers the lease and falls back to RUN_STALE_AFTER for older histories and a dead worker releases a schedule in about 4 minutes instead of 15; queued runs keep the legacy clock because reaping one early would release the lock while the Action Scheduler action still exists. Assistant-run schedules with no timeout default to 900 seconds so set_time_limit() applies and the run records a real timeout, and max_agentic_iterations and context are exposed in the create/update schedule schemas. Release builds now tag the commit they built: nine release steps across eight build workflows gain target_commitish: ${{ github.sha }}, after the v1.2.26 tag was created at main HEAD (a tree still reading Version: 1.2.25 and 2,399 commits behind alpha-working) while the assets came from alpha-working; the tag has been re-pointed at the built commit and the release republished. Two dependency advisories are cleared: react-router 8.3.0 to 8.5.3 in addons/docs-hub (in-major through the existing >=8.5.1 <9 override; the tracked assets/dist/docs-hub.js bundle is rebuilt) and i18next 23.16.8 to 26.7.2 in addons/pro (cross-major because the advisory covers below 26.3.4 with no 23.x backport; the vendored assets/vendor/i18next copy and the vendor manifest are refreshed so the vulnerable deepExtend no longer ships). Documentation: Proposal 173 ships scoped-database use cases in USE_CASES_AND_QUICKSTARTS.md rev 4.0 (section 5.6 analysis and reporting with the five-layer model, grant tiers and six worked examples; a verified ideabits readiness case study; a 10-step client-onboarding recipe; section 6.6 database toolkit operations with the five-tab console, REST routes, role bootstrap and all 27 refusal codes), a new docs/toolkits/database-toolkit-client-onboarding.md runbook, three corrections against shipped 1.2.26 (five admin tabs not four, no role-SQL generator, verify-ca and verify-full need sslrootcert the form does not expose), and proposals 054 and 055 flip from PENDING to SHIPPED with the registry lag named. Model catalog stays v2026.11.03 (251 models, 18 providers). Tool count moves to ~360 base + ~1,403 Pro (~1,763 total, +1 Pro for get_gmail_threads); addons 34; coding-time skills 96 with a 45,897-byte description payload against the 46,000-byte gate. Ten in-window @since tags that named 1.2.28 are corrected to 1.2.27.

= 1.2.26 - November 30, 2026 =

Bumped to 1.2.26 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION, package.json and readme.txt Stable tag (README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md follow). Both WordPress bridges now run one form-ingress ladder. lib/forms-core (MIT, Nvoos\FormsCore) extracts the contract - ingress config, request snapshot, Verdict, field normaliser, fingerprint and four ports over the origin, proxy-trust, rate-limit, honeypot, timestamp, cap, captcha, idempotency and redirect gates - and the free Forge Bridge and the commercial Astro Bridge consume it through thin adapters. Verdict equality is the CI oracle (bin/render-verdict-matrix.php against lib/forms-core/tests/fixtures/verdicts.php), so the ladder cannot drift between the products, and Proposal 171 D-7 keeps security out of the paid difference. The package is WordPress-free by construction (bin/check-domain-purity.php), declared an MIT root in bin/check-license-boundary.sh, and tested in the lib-suites matrix. The licensing boundary is enforced: the new .github/scripts/check-wporg-compliance.php (composer run quality:wporg-compliance, wired into the forge-bridge PHPUnit and sync workflows) fails on licence machinery anywhere in the WordPress.org artifact and on rendered upsell copy from a page that registers admin UI, keeping the free bridge clear of wp.org G5 trialware and G6. The Astro Bridge moves 1.1.3 to 1.3.0: public form submissions land in the CMS at POST /nvoos-commerce/v1/forms/submit (plus the funiq/v1 alias), running the full ladder and storing one private nvoos_submission entry readable under Astro CMS - Form Submissions with show_in_rest false, idempotent retries, a no-JS 302 back to the allowlisted _redirect, an open-redirect guard, and sanitization that strips reserved routing and spam keys. Forwarding headers are honoured only when the direct peer is in the new Trusted proxies setting (one IP or CIDR per line plus the nvoos_astro_bridge_trusted_proxies filter), with multiple X-Forwarded-For headers read as an ordered chain walked right to left - previously a rotating X-Nvoos-Client-IP defeated the per-IP limit. Sec-Fetch-Site: cross-site is rejected, a 429 carries Retry-After plus the IETF RateLimit fields, and nvoos_bridge_form_submission is the unified audit hook while the original hook keeps its signature. A proxied site must list its proxy or every visitor shares one 5-per-10-minute bucket. The Forge Bridge moves 0.3.4 to 0.4.0: an Idempotency-Key header (quoted structured field or bare) or an idempotency_key field replays the first outcome within ten minutes and the same key with a different fingerprint is a 422, request bodies are capped at 256 KB, and the origin and field checks delegate to forms-core. Astro Forge gains Proposal 172 Phase 0: a shared composition vocabulary (gutter, balance, rhythm, lane split), a pinned composition tier separate from measured facts, and a brand-contract gate where a DTCG semantic layer with a hole fails instead of rendering the template default; packages/nvoos-design-import's contrast audit grows a missing bucket because a role with no value is a failure, not unchecked (the accent role had fallen through to the template green). The composition gate runs on every forged deploy with an ink-fix loop and a weekly content review. A real managed site ships: examples/nvoos-astro-forge/sites/eca.json builds The British School in Colombo activities directory at eca.directory with its CMS at cms.eca.directory - canonical activity URLs under /activities, the home/about/contact design pass, a scannable calendar with the month-grid count stacked under its date, collapsible mobile filters that hide the badge when no filter is active, an opt-in hero h1, repaired band composition and brand tokens, the measured 50px copy-panel inset, working kicker leading and tracking, the school's photos, and an opt-in Turnstile profile. Data routes prerender on the server build and every ECA page route is prerendered; band text baselines refresh from materialised pages and skip a hand-designed front page; a structure gate scopes dead routes, serves redirects and blocks on page structure while resolving site assets; manage sign-in accepts account passwords and a same-origin opaque origin; and @fileoverview headers land across the forge and its gate modules. nvoos/laravel-adapter is relicensed from MIT to Proprietary: 125 PHP files carry @license Proprietary and SPDX-License-Identifier: LicenseRef-Proprietary, a new LICENSE.txt scopes the adapter, the README states licensed-customer distribution and never Packagist, bin/check-license-boundary.sh refuses any MIT or GPL declaration under the tree, and the mirror sync becomes a depth-1 snapshot commit because the full-monorepo clone stalled on the about-68-GiB pack. The repository now has two PHP floors: lib/* requires 8.2 (readonly classes in nvoos/core, nvoos/wordpress-adapter and nvoos/craft-adapter) while the WordPress plugin keeps 8.1, recorded in .context/conventions.md and CLAUDE.md; nvoos-content-graph-ai gates on 8.2 in its header, its Composer platform.php and a runtime guard that returns before any autoloader or hook, and nvoos/craft-adapter resolves nvoos/core from dev-main because no 1.x tag exists on Packagist. Mirrors and identity: every sync-nvoos-* workflow replaces subtree split plus full clone with a depth-1 snapshot commit, a new tag-nvoos-release.yml cuts semver tags with tree-parity and tag-immutability checks, the content-graph-ai mirror is rewritten path-free and re-sourced from Packagist, the nvoos-core mirror strip regex is fixed and guarded against silent no-ops, and a Commit Identity workflow with bin/check-commit-identity.sh and composer run quality:commit-identity rejects placeholder authors, committers and Co-authored-by trailers while stripping them from the nvoos-core mirror (the rule is in CLAUDE.md and docs/developer/git-identity-hygiene.md). Docs and CI: every lib/* package ships folder READMEs enforced by bin/check-folder-readmes.php, with the nvoos/core layer counts refreshed to 123 ports, 677 tools and 16 providers; docs/developer/file-header-convention.md, folder-readme-convention.md and docs/project/BRIDGE-SELECTION.md land; the WPCS budget stops counting unfixable warnings; the forge-bridge PHPCS ratchet overage is fixed; and new forge-sites.yml and forge-content-review.yml workflows gate forged deploys and copy. Tool count unchanged at ~360 base + ~1,402 Pro (~1,762 total) with a zero diff in includes/, the tool registry and the Pro registration file; the window is lib/*, the two bridges, examples/ and docs. Model catalog v2026.11.03 unchanged (251 models, 18 providers); addons 33 unchanged (no new addon; the Astro Bridge moves to 1.3.0); forge-bridge 0.4.0, content-graph 1.0.12, content-graph-ai 1.0.4, content-graph-ai-platform 2.0.0, astro-forge 0.3.0 and astro-velocity 0.4.2. Coding-time skills 95 with three updated in place (astro-forge, astro-storefront, git-ops) and the description payload at 45,658 bytes against the 46,000-byte gate. The window's 37 @since 0.1.0 tags belong to the new lib/forms-core package and are its own version line, so no @since correction was owed. Stale 1.2.24 build ZIPs removed (30 files - 9 root + 2 optional-components + 19 toolkit-addons) plus the superseded nvoos-astro-bridge v1.1.3 ZIP; the 1.2.25 set stays as the fallback.

= 1.2.25 - November 29, 2026 =

Bumped to 1.2.25 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION, package.json and readme.txt Stable tag (README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md follow). Assistants can now query external databases without being handed SQL. The scoped database access toolkit (Proposal 167) reaches PostgreSQL, MySQL, MariaDB and SQLite through one portable kernel in the Pro add-on, with the shared gate and adapters in includes/database. Eleven read tools plus db_propose_write and db_apply_write; raw SQL is refused by default, and db_query requires the raw_sql grant, is admitted lexically (SELECT and WITH...SELECT only, no SET ROLE, no file functions), runs on a prepared statement inside BEGIN READ ONLY and executes as a role that cannot write. Scopes come from the principal through TenantResolverInterface, never from the payload, so there is no tenant_id argument to widen; credentials at rest go through WP_MCP_AI_Encryption; connections reuse the Remote Sites store via WP_MCP_AI_Connection_Resolver; there are no persistent connections. Writes are two-phase and off by default behind enable_database_writes, the second gate being the scope's tiers, so a site that never opted in has no write tool at all. The toolkit needs PHP 8.2 while the plugin floor stays 8.1 (Proposal 170), and WP_MCP_AI_Db_Runtime is the single availability gate, so an 8.1 site simply never loads it. db_export runs as an asynchronous job. Mailjet joins Remote Sites as mailjet_mcp, one connection type with two shapes: a credential source supplies the per-account key pair for the three existing Mailjet tools, and an MCP connection adds the official server's read-only tool surface for assistant MCP Apps. There is deliberately no default endpoint because mailgun/mailjet-mcp-server is stdio-only and registers GET verbs alone, so examples/mailjet-mcp-http-bridge ships the Streamable HTTP wrapper that makes the MCP shape possible, and sending stays on send_mailjet_email. The resolver refuses to guess between two assigned connections, because a Mailjet key is effectively a subaccount and a wrong auto-pick reports the wrong analytics or fails a send; the new list_mailjet_connections tool names both. The Laravel production-toolkit parity programme (Proposal 164) lands its largest wave: 317 new lib/core tool classes in ten families. Cloudways closes 60 of 60; regulatory registration lands 50; orchestration 39; calendar and booking 37; chat channels 59 across Discord, Slack, Telegram, WhatsApp, Messenger, Google Chat, the eight Microsoft Graph tools, Twitter/X DM and webhook, the Apple and iCloud gateways and the unified broadcaster; GTmetrix 27; ecommerce 28 covering WooCommerce orders, products, price and stock, the bulk product updater, bulk order status, order analytics, the sales dashboard, top products, customers, segments, lifetime value, the customer directory and the subject-access export, plus Shopify Admin and catalog, Printful, the shipping box packer and rate estimator, the product and vehicle image validators and image composition and product actualization; math closes with nine tools over a real LaTeX renderer; database adds 13. The Laravel runtime gains OrderStore with NvoosOrder and NvoosOrderLine, ProductCatalog with NvoosProduct and NvoosProductVariant behind a new commerce contract, CustomerDirectory, and a QuickBooks report reader. The completions are measured rather than asserted: ecommerce slice 2 closes with one register entry after seven undecided tools are measured, the GTmetrix, math and image worker routes are measured before they are ported, and the F&B audit log lands while the F&B import is deferred with evidence, with every declined or deferred slug recorded in lib/core/resources/toolkit-parity-decisions.json. The media worker grows a math group (calculate_integral and friends run in the sidecar over new polynomial, integrate, graph-sample and chart-render utilities) and moves 3.4.0 to 3.7.0 across three releases; video generation becomes submit-only with a reference-frame animation route and per-site keys; and the vision seam is bound to a real inference contract. The memory scope gate is now unconditional, so a scoped recall cannot be bypassed by omitting the scope. Proposals 168 (multi-agent team scale and A2A conformance, with its P0 plan and run-board schema), 169 (the Design System's WordPress.org brand-ops entry) and 170 (the PHP floor stays 8.1 and the declared-versus-tested gap is closed by adding 8.1 to CI, with the estate measured across all nine servers on both Cloudways accounts) land as decision documents. The Design System ships to WordPress.org as a standalone plugin at 1.0.1: one token source for the --nds-* CSS, the block editor's Global Styles and branded email, a DTCG 2025.10 codec with aliases, cycle detection, $root, group $extends, $deprecated, $extensions and transactional import, an opt-in wp_theme_json_data_theme bridge that writes no files, a brand kit with JSON and printable HTML guide, a WCAG 2.2 contrast engine, an email wrapper off by default with four delivery modes, five accessible templates and eight nds_* tools. It has zero hard dependencies, and AI generation goes through the WordPress AI Client, so there is no direct provider call, no stored provider credential and no AIProvider Plugin Check row. 1.0.1 exists because 1.0.0 was a development label that never published, so the release is version literals only and the WordPress.org submission is distinguishable from the pre-submission mirror snapshot; bin/audit-plugin-bug-classes.py and an advisory-only workflow were added in-window for the runtime defect classes Plugin Check, PHPCS and a green unit suite cannot see. Ten new coding-time agent skills land under .agents/skills (six build-side, astro-developer, and the contribution-workflow set), taking the catalog from 85 to 95, with the description payload at 45,658 bytes against the 46,000-byte gate. Mirror snapshots are now named by plugin version and the rule is recorded in the git-ops skill, and the mirror sync no longer hangs on a full clone. CI and harness fixes: PHPUnit data providers use attributes instead of the deprecated annotation, toolkit CI gates and database suite discovery are repaired, the docs contract tolerates a deleted base ref, the WPCS warning budget and the post-merge PHPUnit failures after the Mailjet merge are corrected, the site-health no-action test is scoped to its page, and the NDS per-email rebrand test names the filter it asserts. Tool count moves by 14 Pro registrations: ~360 base + ~1,402 Pro (~1,762 total), with base unchanged at zero plugin-registry diff and every new lib/core class dual-layer, described not counted. Model catalog v2026.11.03 unchanged (251 models, 18 providers); addons 33 unchanged (the Design System moves to 1.0.1 and the Media Worker to 3.7.0, verified across package.json, both health payloads and WORKER_VERSION); coding-time skills 95. The window's 31 @since 1.2.25 tags are correct and no @since correction was owed. Stale 1.2.23 build ZIPs removed (27 files - 6 root + 2 optional-components + 19 toolkit-addons) plus four superseded addon artefacts: nvoos-design-system v0.3.0 and v1.0.0, and the orphans of the renamed crocoblock-ds and funiq-bridge folders.

= 1.2.24 - November 26, 2026 =

Bumped to 1.2.24 across the plugin header, WP_MCP_AI_VERSION, WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md. This window writes the licence and the purpose onto every first-party source file. The cross-language documentation contract (Proposal 166, P8-P12) extends the PHP header discipline to TS/JS/Astro/Rust: one SPDX-License-Identifier line equal to the nearest manifest (.github/docs-scopes.json resolves 13 scopes; UNLICENSED becomes LicenseRef-Proprietary) plus a purpose header - @fileoverview for TS/JS/Astro, //! module docs for Rust - sized by file class (1-5 lines for a module, 1-3 for a test or config, none for generated code, and never @package or @since in a TS/Rust header because ownership lives in the folder README and stability uses TSDoc release tags). 2,237 verified one-line SPDX insertions landed across 2,247 in-scope files with 0 missing and 0 wrong, never inside generated bundles. The contract is a ratchet rather than a cliff: .github/docs-budget.json baselines the 2,078 files still missing a purpose statement so the gate fails on regression, bin/check-file-docs.php with bin/lib/header-contract.php enforces the shape, bin/check-license-boundary.sh enforces the licence split, and the new Docs Contract workflow runs a self-test, a scope audit, the licence boundary, the folder-README check and a new-files-only gate on PRs. Rust keeps item docs best-effort (missing_docs measured 739 against a 300 threshold) while crate and module docs are enforced 153/153, and three folder READMEs land beside them. Both bundlers, esbuild included, now emit the banner their artefacts already carried, and REUSE.toml records the mapping. The Laravel production-toolkit parity programme (Proposal 164) closes the document family: generate_pdf renders through a tiered PdfDocumentComposer with a declared fidelity class (a portable renderer never silently substitutes for a browser renderer), with ProPdfDocumentTool, a shared HtmlFormatter and the invoice path; the spreadsheet pair gains its write half and the Excel route can freeze and compute; archive becomes a state rather than a delete; ProWordDocumentTool ships; three portable document-generation tools close the tail; pro_batch_ocr becomes a loop over the worker's existing extract-render-recognise ladder; the ignored page window is fixed and vision OCR receives real page images. The controlled-document register is a lifecycle rather than a schema: DocumentLifecycle writes draft-review-approved-released-superseded-obsolete once, grounded in ISO 9001 section 7.5.2/7.5.3 and 21 CFR Part 11, and ten qms_* tools read from it. The docs corpus lands as DocsCorpusInterface plus five docs_hub_* tools, OKF closes 2/2 with a FilesystemBundleLocator supplying the missing bundle-name-to-root seam, okf_enrich_site_content writing one concept per record and a hybrid router deciding which store answers a knowledge question first. Media gains extract_audio that copies the stream instead of re-encoding (reencoded: false in the envelope), transcribe_video, generate_video_captions, video asset gaps read from the registry and resize_image_smart closing image-production. The substrate gains a package-only install's file-identity columns (they had landed only in the app skeleton, so the adapter's Testbench suite threw on the first store()), a required ext-fileinfo, resumable uploads over tus core (nvoos_upload_sessions), a file-derivative store, produced-file-to-source links, retention reported from a trigger, and one nullable JSON provenance column on agent memory so ten capture fields stop vanishing under success: true while search() finally returns the metadata key its contract documented. The toolkit register replaces guesswork: lib/core/resources/toolkit-parity-decisions.json records every declined slug (not ported, not intended, subtracted from remaining) and every deferred one (blocked on a named prerequisite, stays in remaining) with its reason, ToolkitParityDecisions reads it in the runtime and bin/toolkit-parity.php --write regenerates the baseline while failing only when a served slug disappears. CRM closes 13/13, ECA-management 22/22, F&B reaches 21/23 with two slugs deferred with evidence, paper-store and OKF close 2/2 each, toolkit_cpt lands as list_types plus discovery because the five other actions already existed under other slugs, capture_webpage_screenshot moves to inline bytes, and four toolkits close outright. The media worker composes: xfade and acrossfade join merge and slideshow with cumulative offsets (offset_i = sum(duration_j - transition_j)), each pair normalised before the cross-fade, names looked up rather than relayed, and a latent WebM bug fixed; Ken Burns motion adds the one zoom value that is not a boundary and upscales before it pans because a 1:1 pan shimmers. Audio and video are accepted by the media library, stored audio resolves by attachment_id, and resumable uploads run over tus core. Astro Forge measures the band row: a band is gated on its content box rather than its container, the analyzer records its real surface, comparison matrix and row (direction, gap, lane measures) with per-device lane tracks so a structure a source hides at one width is honoured, plus a measured-structure channel and the vision verdict that feeds it; Elementor's container model is named once and its lanes recorded, the rebuild places a component band beside its measured media lane, and the band-box gate holds every band's box against the source. Two authorship rules fall out: a card that is really the band title is folded rather than duplicated, and a listing page is claimed by its title rather than its slug, so 'Monday- Junior School' finally renders the Monday record set; parseDays() expands a day range (Monday to Friday, Mon-Fri, through/thru/until/till, wrapping the weekend) only when both words are day names, leaving a clock range and a hyphenated title untouched. Managed sites honour the CMS publication gate (Proposal 165): maintenance or coming-soon mode shows a holding page to the public while a signed-in manager sees the real site, and /manage embeds the CMS bundle rather than linking out. ECA is the first run and switches to the managed tier with its content source on the new CMS host; the managed BFF forwards an allowlist, caps a relayed cache lifetime, stamps proxied media URLs with the build that produced them and fixes the managed media path end to end; /manage sign-in works behind the proxy including a www visitor and the slashed /manage/, prerendered documents stay on a server build, un-slashed page URLs redirect to the canonical form, and the deploy skill warns against deploying from a stale base. Reliability: DeepSeek V4.1 Flash accepts the token budget under max_completion_tokens (deepseek-flash, deepseek-v4-flash* and deepseek-v4.1*; deepseek-v4-pro and legacy ids keep max_tokens) with a one-shot 400 self-heal across the buffered path, real-time streaming, the Pro research completion ladder (which also learns OpenAI o-series and gpt-5), the lib/core clients and the Diagnostics probe; remote WP connections resolve products and variations by SKU (resolved_by: 'sku', the parent product in the reply, an explicit error for a variation-only SKU) and include_variations actually works now that payload items are normalised to objects; the console's React #185 render loop and SSE stream loss are fixed, transcript storage bytes are cached so the poll cannot stall, and ability registration stops enumerating the tool registry on unrelated REST routes (wp_abilities_api_init fires on every REST request, and a bridge had loaded 999 PHP files and about 56 MB to answer a 401 on a core route). Sub-projects: forge-bridge 0.3.4 is live on WordPress.org (PCP 0/0 at full severity, 83/83 tests, clean install with an empty debug.log, directory ZIP 16/16 identical); content-graph 1.0.12, -ai 1.0.4, -ai-platform 2.0.0, Cognition 0.4.0 and astro-forge 0.3.0 are unchanged by this release. Tool count unchanged: ~360 base + ~1,388 Pro (~1,747 total; zero plugin-registry registrations - every new tool this window is a lib/core class served by the package registry, described not counted). Model catalog v2026.11.03 unchanged (251 models, 18 providers); addons 33 unchanged (no addons/** header moved, Media Worker stays 3.4.0 in package.json, the health payloads and WORKER_VERSION); coding-time skills 85 (13 updated in place; three bundled mirrors re-synced byte-identical). Stale 1.2.22 build ZIPs removed (27 files - 6 root + 2 optional-components + 19 toolkit-addons); the 1.2.23 set stays as the fallback. Twenty in-window @since tags corrected from 1.2.23 to the shipping 1.2.24.

= 1.2.23 - November 25, 2026 =

Bumped to 1.2.23 across the plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md. The window is the Laravel runtime learning who is acting and what it may spend. Machine principals (Proposal 159): nvoos:machine-token mints a personal access token with an explicit scope, refusing * and any because that is the owner's own authority; an assistant scope must resolve in the issuing estate and the owner needs manage_options; expiry defaults to 90 days and every mint is audited. The route guard is default-deny, rotation/revocation/execution ship with approvals in nvoos_approvals, tool-manifest annotations veto unattended use, and the expiry report gains a channel, a dedupe, an acknowledgement and an escalation. Estate scope and budgets (Proposals 152/154): tenant columns land on nvoos_token_usage, nvoos_token_usage_daily, nvoos_harness_trace_records, nvoos_activity_events and nvoos_files; the token view and traces are readable per estate and an assistant's model resolves server-side inside it; nvoos_budgets plus BudgetGuard run before the provider call at both chat routes, the assistant test probe and AgentNodeRunner, where spend is SUM(cost) over the window rather than a stored counter, at or over the limit is 429 budget_exceeded with window/spend/limit, and an unreadable store is 503 budget_unverifiable because under-reporting is over-spending. Turn ceilings and queued schedule-run tracking land alongside. The root security key becomes a real second credential (Proposal 189): stored as a hash with Hash::check, proved by X-Root-Key or a 15-minute session grant, refused with 423 rather than 403 because the caller is authorised and is being asked for a second credential, every attempt audited, nvoos:root-key as an ungated break-glass path, and the first-key exemption narrowed to the credential and its flag. It gates destructive operator actions, the machine allowlist and the new /ops skill manager, whose installer slugifies folder names, re-resolves targets inside the root before every write, caps size/name/description, writes to a temp name and renames, refuses symlinked folders and deletes only when SKILL.md is the folder's only entry. CORS and request limits apply from settings, failed auth is locked out, SSE streams are capped, and security events and headers are recorded. Stored files gain an identity (Proposal 162): FileStore used to write bytes and return crc32(path) without inserting a row, so the id it returned could not be resolved and upload_file -> get_file_info/delete_file never worked. nvoos_files now carries the id, visibility as a column (not a disk name), an owner, a slug, an extension from the sniffed type and a ULID basename; a private file has no URL and is readable only through GET /api/v1/files/{id}, which resolves the row inside the current estate (a foreign id is absent rather than forbidden) with nosniff, a sandboxing CSP and private caching; uploads, every image generator's bytes and content/media links all write through the registry, and the media library gains an estate and is writeable. The core tool surface grows: list_mcp_tools reads the live registry rather than the manifest, excludes itself, sorts and reports the pre-page total, and mcp_server_info, get_system_logs and get_site_health follow; assistant portability becomes a tool surface (create_assistant, duplicate_assistant, export_assistant, import_assistant with the credential denylist stripped and replaced_by validated against the WordPress corpus); analyze_image analyses through the vision path, five tools share one completion seam, and core ships an OKF bundle writer exposed through operator routes. Production toolkit parity (Proposal 164) ports the image pipeline and document families and six video tools onto the media worker (metadata, trim, compress, convert, resize presets, thumbnails) plus transcode_video, add_watermark_to_video, merge_videos, create_video_from_images, optimize_for_platform and adjust_video_speed. Reading that route exposed five worker defects, all fixed: eval?.() on ffprobe output (remote code execution reachable by uploading a video), shell strings interpolating caller-supplied values, a format interpolated into the output filename, no +faststart, and trim using input-side -ss so cuts landed on keyframes; the sixth defect was the host's, where a filename checked by charset let ../../etc/passwd through, so every segment is now validated by name as well with eight hostile names pinned. publish_to_social defaults dry_run to true, refuses schedule outright because a scheduled post fires with no human present, and spends its approval ticket exactly once. The dispatcher gains the waterfall capability, send_group_email binds the email contract, agent orchestration ports with create_agent_team accepting the WordPress task_type, per-tool daily quotas land, the profession catalogue is served from an estate overlay with its licence declared, and the assistant form reaches parity. Tool governance (Proposals 160/161): readiness is triaged in four batches with provider fakes and evidence attached to 22 rows that already had tests, the 22 ContentStore-backed tools and the last 21 admin/queue tools; the HuggingFace dataset tools are served on evidence, replacing 1.2.22's unavailable classification with per-tool tests plus a documented token path; capability flags get one canonical vocabulary and a CI gate; addition-only tool flag overrides ship; the necessity gate is switched on after two measured defects are fixed, with approval tickets and a pre-approved media policy; and the marker-interface seams are decided one reader at a time. The WPCS gate becomes a ratchet (#8110): .github/phpcs-budget.json and bin/phpcs-ratchet.php enforce committed budgets with no scope over its errors or warnings, no stale slack (an improvement must be recorded in the same PR, tolerance 25), named sources carrying their own budgets, and --update refusing to raise one without --allow-increase. The old gate allowed ten errors per changed file and compared a hardcoded 1200 against a baseline of 1175 that nothing ever moved, which is how the tree reached roughly 3,000 errors and 5,700 warnings while every PR reported success. The canonical envelope class closes tree-wide (WP_Error from the DJ, image, document/math/regulatory, AI Tool Builder, CRM/developer and check_tool_compliance paths), and the commenting, array-spacing, string-concat, Yoda/reflow, trait-import and namespace-prefix classes close with it. Ten dashboards merge into seven on both runtimes with section-namespaced keys; the command centre, token inventory and /ops nav groups port; settings-coverage, memory-health and orchestration-presets pages ship; 179 sections are numbered in order; every tool execution is recorded in the trace in OpenTelemetry's execute_tool shape; and taxonomy terms are replaced on both hosts with save_post covered. The OOS engine's PHP floor is made honest: lib/core's DTOs are final readonly class (PHP 8.2), so the bridge gates on 8.2 while the plugin keeps its 8.1 floor and simply does not load the engine there. Astro Forge measures instead of guessing (chrome, nav type, eyebrows, lanes, hover states, panel slab, ink by role, band padding) with band-width and band-height drift gates, carries Flatsome per-element rules and the source's own fonts, publishes the ECA site's calendar/timetable/shortlist/help pages with live enquiry forms, and gates retired CMSs, hotlinks and gated sources. Cognition gains hand-gesture input (Proposal 153) at 0.4.0; astro-forge moves 0.2.0 -> 0.3.0; forge-bridge moves 0.3.1 -> 0.3.4 for its wp.org resubmission. CI adds lib-suites.yml, media-worker-tests.yml, the phpcs ratchet, the capability-flag catalogue gate and the parity inventory gate. The checkout addon serves the license read side (#8234): namespaced /license/check and /license/activate routes plus rewrites for the legacy /api/licenses/* paths both clients post to, a key bound to its issuing site, the internal mcp-ai-wpoos-pro slug aliased to the sold bundle, one uniform {status:invalid} so the route is not a key oracle, and a filterable plan map so re-tiering needs no migration. Tool count unchanged: ~360 base + ~1,388 Pro (~1,747 total; zero plugin-registry registrations — the 62 new lib/core Tool classes, 3 abstract, are dual-layer and described, not counted). Model catalog v2026.11.03 unchanged (251 models, 18 providers); addons 33 unchanged (no addons/** header moved, Media Worker stays 3.4.0); coding-time skills 85 (18 updated in place; five bundled mirrors re-synced byte-identical). Stale 1.2.21 build ZIPs removed (30 files). Two in-window @since tags corrected from 1.10.0 to the shipping 1.2.23.

= 1.2.22 - November 19, 2026 =

Bumped to 1.2.22 across the plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md. The window is the Laravel runtime reaching admin parity (Proposal 149) while WordPress gains the console contracts it was missing. On Laravel, settings are now two-layer and single-writer — every ported field declares an operator or tenant owner, and an endpoint-wiring gate (52 checks) caught seven providers whose adapters read a different key name than the settings surface writes, so their base-URL overrides had never applied. Toolkit settings gained one save path and a display half (eight pages had printed literal defaults and posted them back over the saved value), and nine new manifests take the catalogue 12 -> 21. The security tab re-tiers 29 of its 74 fields to operator scope and splits into eleven sections; descriptions render as plain text instead of WordPress markup. The operator panel ships runtime health probes, an audit trail, personal access tokens, estate credentials, read-only tool/automation/profession catalogues, a derived ISO 27001 asset register, compliance report exports and estate scoping for workflows, triggers, tokens and remote sites. Telemetry closes: every provider hop is attributed, routing metrics export as OTLP or flat JSON with at-least-once delivery (a per-event id is the collector's dedupe key), the push is watermark-scheduled, retryable, jittered and gzip-capable with a scraper-readable backoff gauge, and token usage is finally recorded, retention-bounded and rolled up daily before pruning. /ops/models serves a 251-row, 18-provider text-model catalogue that now drives same-provider fallback retries and pre-flight token limits (the budget manager had never been wired, so context-window validation had never run). On WordPress, org teams ship (mcp-ai/v1/org/teams, a tenant's users with roles), /features emits connected-app discovery through a registry that refuses private resolutions and pins the validated address, and connected-app tokens are encrypted. NV oOS WiFi 0.1.0 joins as the 33rd addon with a portable domain layer, one MCP tool, a REST route on both runtimes and a domain-purity gate. QuickBooks connections save with just the Client ID and gain a clean-path OAuth callback, encrypted rotated refresh tokens and a bearer fix. The AJAX test base class now fails on an unbound dispatch, which exposed 260 dispatches that had been reaching nothing and two production defects. Toolchain: ESLint 9, Node 18 dropped, patched minimatch/fflate/lopdf. Tool count unchanged: ~360 base + ~1,388 Pro (~1,747 total; live registry authoritative — the WiFi tool is addon-registered and described, not counted). Model catalog v2026.11.03 unchanged (251 models, 18 providers); addons 32 -> 33; coding-time skills 85 (in-place updates only, 32 descriptions trimmed under the now-enforced 46 KB catalog budget). Stale 1.2.20 build ZIPs removed (30 files). Fourteen in-window @since tags corrected from 1.2.23/1.2.24 to the shipping 1.2.22.

= 1.2.21 - November 15, 2026 =

Bumped to 1.2.21 across the plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md and DOCUMENTATION_INDEX.md. The AI-safety harness is ported into the framework-neutral engine (Proposal 090-K): retrieval, citation verification, the reasoning trace, the self-refine loop plus a trace store, the scored tool router (RRF fusion), the output guardrail and the guardrail prompt/block policy now live in lib/core and are wired into the WordPress chat path, and the port fixed four live defects (output_guard never survived the profile sanitiser, no necessity-gate delegate, unserialised preset weights, and an uncomposed guardrail prompt). Tool registration now derives from a declarative 223-class readiness manifest (090-M) with a Tool Readiness CI auditor, closing both an allowlist that had reached 55 of ~223 classes and nineteen prompt-builder stand-ins sharing a real tool's slug. AI-safety defaults flip two log-only input controls on (pii_filter, prompt_injection_detector in log mode) while output_guard, necessity_gate and the scored router stay off by decision, and the Laravel orchestrator now applies the assistant system prompt server-side on both the streaming and non-streaming paths. One 27-signal security catalogue replaces the two incompatible posture vocabularies (WordPress 21 checks, Laravel a different eight) with per-runtime applicability. The Laravel runtime closes the remaining console surfaces: the workflow engine (storage, preset catalogue, Kahn-order executor, run history, triggers), shared MCP handshake/OAuth/envelope policy with a client and assistant MCP Apps, remote sites with sealed credentials and a QuickBooks Online MCP connection type, command-centre telemetry, the token manager (including the undefined manage_oos gate that blocked credential issuance), slash commands, the read-only agent-skills catalogue, the OKF knowledge drawer, media health/optimise/sweep, and an endpoint-availability contract guarded on both CIs. Thirteen classroom/ECA tools plus generate_email_template, scope_memory, list_prompt_cues, enable_reasoning_mode and the schedule presets are ported to lib/core (core registry only — base/Pro counts unchanged), and the ECA port surfaced a real LIKE-pattern parity bug fixed for every future list tool. lib/core is reformatted to PSR-12 (533 files) and the style gate is switched on at 799 files with zero errors or warnings. Astro Forge gains forge materialize (recovering content from the baked store after a site outlives its CMS), the content-snapshot outage net, a timeout- and RFC 9110-typed managed proxy with a direct forms fallback (Turnstile, clock tolerance, proxy-aware throttling), the CMS-less Virtually Jamaica unlock, and a fidelity wave (host-relative links, fill-image geometry, band minHeight, jayainc hero/logo-cloud, MDX source bodies, font sheets). Retired gemini-2.0 defaults are replaced by gemini-3.8-flash, gemini-3.8-live, gemini-3.5-flash-lite and gemini-nano-banana-2.1 (catalog unchanged). Tool count unchanged: ~360 base + ~1,388 Pro (~1,747 total; live registry authoritative). Model catalog v2026.11.03 unchanged (251 models, 18 providers); addons 32 unchanged; coding-time skills 85 (in-place updates only). Stale 1.2.19 build ZIPs removed (30 files); the three npm packages that had drifted from the registry could not be republished (the publish workflow returns E404 on the scope; tracked as OI-11).

= 1.2.20 - November 13, 2026 =

Bumped to 1.2.20 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Generative media gets a declarative capability registry (Proposal 141): a validated 12-model media-model-catalog.json now drives the schema enums of the Sora, Veo, Omni and Higgsfield image/video tools, and two new base tools ship (media_model_capabilities and enhance_media_prompt, with a string-typed aperture enum). The Pro toolkit engine becomes manifest-driven (Proposal 090-B): commerce and documents manifests, one nvoos_toolkit_records table, identical mcp-ai-pro/v1/toolkit-manifests envelopes on WordPress and Laravel, console catalogue/settings/entity/dashboard/research screens, server-side consolidation and previewed bulk import, plus the Schedule Anything route-collision fix. Commercial Pro entitlement moves into lib/core (ProPlanCatalog; the new LicensedProEntitlement driver reuses the licence HTTP contract), the X-WP-Nonce CSRF shim is retired for X-CSRF-TOKEN, and ReadOnlyToolGuard is a deny-only runtime profile (NVOOS_READ_ONLY). The Laravel runtime reaches parity (Proposal 090-b/f/g): admin surfaces, tenant-scoped assistants, WordPress-role authorization on every route, a version-keyed profession catalogue, team storage, meta/tax-aware content store, the project-management read/write stack, the shared atomic Paper Store contract, and the eight missing nvoos_* tables now shipped as migrations. save_profession actually writes, verify_information and validate_tool_schema run natively in lib/core, and the OKF engine gains 19-case parser and 36-case reader corpus harnesses, concept-relative link resolution and BOM stripping. EZuite, FlowHub and Shopify Sync no longer silently drop new CCT columns (throttled duplicate healing, highest-ID canonical record, Factory rebuild; schema 1.10.1), and ICS availability gates on the sidecar or filter instead of a local Node install. App-side: new Service Exchange (Proposal 143), Cognition v0.4.0 (tag nvoos-dictate-v0.4.0), and the Astro Forge interaction/chrome/colour gates, gradient and parallax surfaces, animation inventory and band/carousel measurement. Two new coding-time skills (mcp-ai-wpoos-laravel-runtime, mcp-ai-wpoos-service-exchange) take the catalog to 85. Tool count: ~360 base + ~1,388 Pro (~1,747 total; +2 base; live registry authoritative). Model catalog v2026.11.03 unchanged (251 models, 18 providers); addons 32 unchanged. Stale 1.2.18 build ZIPs removed.

= 1.2.19 - November 11, 2026 =

Bumped to 1.2.19 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Security hardening leads: seventeen duplicated get_client_ip() implementations across base and Pro collapse into one canonical resolver (REMOTE_ADDR authoritative, forwarding headers honoured only for peers in the new wp_mcp_ai_trusted_proxies filter, X-Forwarded-For walked right-to-left, HTTP_CLIENT_IP no longer read), closing spoofing of IP allow/deny checks, per-IP rate limits and audit-log IPs — proxied hosts must configure the filter. Public write routes must now authorize their target: the workflow-trigger webhook fails closed (503) when no signing secret is configured, outbound booking rejects unpublished links, and a repo-wide CI gate reviews every __return_true write route. nvoos-forge-bridge moves to 0.3.1 from the WordPress.org T2 review (published-form checks, trusted-proxy rate limiting, buffered wp_send_json dispatch, carrier stripping, safe unserialize, redirect control-character rejection). Every source file now declares an SPDX licence header, with a licence-boundary CI gate behind it; includes/ is GPL, lib/core MIT and the Pro tree Proprietary, and GitHub source ZIPs no longer ship the proprietary tree. The Astro Forge gains the managed tier, vendor-agnostic band extraction (Elementor, WPBakery, Divi, Beaver, Bricks, Gutenberg, Oxygen, Flatsome), measured band geometry, text/colour/pixel parity gates and a managed deploy tree that ships its runtime dependencies behind a blocking boot gate. The EZuite inventory CCT gains printing_name, group_name and remark columns, and the vendored Pro dependencies refresh (ics, mailparser, sharp, validator). Fixes: auto-select tool-index cache poisoning, the AJAX coverage inventory, the bundled MCP Adapter deprecation in tests, release-body facts, isomorphic-git past two advisories, and npm ci cache retries. Tool count unchanged: ~358 base + ~1,388 Pro (~1,745 total; live registry authoritative). Coding-time skills 82 -> 83 (nvoos-forge-deploy). Stale 1.2.17 build ZIPs removed.

= 1.2.18 - November 08, 2026 =

Bumped to 1.2.18 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The plugin's PHP floor rises from 7.4 to 8.1 (header, readme.txt, the new WP_MCP_AI_MIN_PHP guard, composer.json, Site Health, docs), lib/core is typed to PHPStan level 8, and a tool-schema contract CI gate audits all 446 tools; the combined build now ships lib/ so the extracted OOS engine can boot, and GitHub's Download ZIP now drops exactly the same tracked files. Proposal 129 adds the outreach and CRM admissibility layer with ten new Pro tools (pre-send gate, deliverability/warmup, RFC 8058 unsubscribe plus a signed route, multilingual opt-out detection, a 13-signal store, an agent-output guard, sequence presets and a held-mail review state) wired into every outbound path. The Astro Forge design-rebuild engine lands (Proposal 114 — vocabulary learning, vision-verified rebuild comparison, section/band facts, a11y and token-drift gates, the form bridge and a redirects surface; the standalone nvoos-forge-bridge moves to 0.3.0) and the shared nvoos-design-import 0.1.0 package is extracted. Sub-projects: the new QuickBooks Desktop MCP server (Proposal 113) with its new coding-time skill, and the Cognition app's on-device memory layer (hybrid retrieval plus safety gates). Gateway 0.3.2 publishes the landing-page demo key, the Claude gateway plugin moves to 0.1.1, and packages/nvoos-mcp-bridge honours MCP_AI_ENV_FILE; the shipped profession knowledge base is refreshed and CI-enforced. Tool count: ~358 base + ~1,388 Pro (~1,745 total; +10 Pro; live registry authoritative). Coding-time skills 81 -> 82. Stale 1.2.16 build ZIPs removed.

= 1.2.17 - November 04, 2026 =

Bumped to 1.2.17 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The Astro storefront content & checkout wave lands (Proposals 104–108): server-rendered product pages with a tag-based cache-purge endpoint, the bridge theme policy and variant/CMS-content routes, the content_* MCP tool slice with the Pages/Posts workbench, the Q6 component library (Incluud adapted, Zag.js adopted headless), and the Woo checkout/cart hardening with the Store API cart-sync proxy. The embedded checkout ships (Proposal 110) with typed 502s, in-process Store API dispatch, and the Stripe CSP nonce fix; the native→Woo catalog migration lands (Proposal 112 — Woo-owned catalog, one-time idempotent migrate-native CLI). Sub-projects: the Cognition app gains the Document OCR pipeline (Proposal 109 — PDF/TIFF/image, hOCR/ALTO word boxes, searchable-PDF export) and the DeepSeek-OCR escalation tier (Proposal 111); the November 2026 model catalog refresh ships (v2026.11.03, 251 models — gpt-6.1-sol defaults, the gpt-4.1 family deprecates); gateway 0.3.1 normalizes tool annotations for the OpenAI portal scan and the new claude-gateway-plugin addon 0.1.0 ships. The Pro Schedule Manager gains the Runs & Reports surface plus the fleet overview card. Tool count unchanged: ~358 base + ~1,378 Pro (~1,735 total; live registry authoritative). Coding-time skills 81. Stale 1.2.15 build ZIPs + superseded astro-bridge ZIPs removed.

= 1.2.16 - November 02, 2026 =

Bumped to 1.2.16 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The deep-research reliability pass lands (report validation gate, measurable depth, staged evidence, richer diagnostics) with three new base job tools (research_status/research_result/research_cancel), the new deep_research_model setting, and the thinking-model recovery ladder shared across the ten Pro research tools; the Abilities bridge verifies against the official MCP Adapter (raw WP_Error passthrough, pessimistic destructive hints). The gateway's ChatGPT OAuth connector goes live (Proposal 099 Phases 0–4) with the GATEWAY_OAUTH_DEFAULT_SITES fallback and spec-compliant underscore tool names; gateway 0.3.0 adds the OpenAI challenge route; the new chatgpt-gateway-plugin addon 0.1.0 ships (Proposal 101) and the chatgpt-plugin addon moves to 0.2.0. Sub-projects: the dictate app rebrands to NV oOS Cognition v0.3.0 with the first-party console window and on-device screen OCR; Forge Bridge completes its wp.org pre-submission pass and forge npm ships 0.1.1. Dependencies: glob 9/11/13 copies → 14.0.2 via scoped overrides. Tool count: ~358 base + ~1,378 Pro (~1,735 total; +3 base; live registry authoritative). Coding-time skills 81. Stale 1.2.14 build ZIPs removed.

= 1.2.15 - November 01, 2026 =

Bumped to 1.2.15 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The Astro Forge WP→Astro generator ships end-to-end (Proposal 096, MIT — the content-layer loader, versioned sanitizer, scaffold CLI, WooCommerce storefront template, site_analyze, the 29-tool /mcp surface, and the companion standalone plugin nvoos-forge-bridge 0.1.0). The design-language import pipeline lands (Proposal 098 — inspired-by, never a clone) with draft/publish bridge products; Proposal 095 completes (CMS/ops slices, NDS DTCG round-trip, the /manage Design tab); the console brands from the WordPress site title with Records remote browsing; the npx MCP bridge gains manager-session bootstrap (0.1.0-alpha.5); the MCP gateway goes live on the official MCP Registry (0.2.0 + the PUBLIC_SITE_SLUGS privacy filter); Proposal 099 ships as docs with a 7-test PKCE e2e harness; the dictate release pipeline is fixed end-to-end. Dependencies: multer 2.5.0, the 2026-10-30 sweep (44 alerts), follow-redirects floor 1.16.2. Tool count unchanged: ~355 base + ~1,378 Pro (~1,732 total; live registry authoritative). Coding-time skills 79 → 81. Stale 1.2.13 build ZIPs removed.

= 1.2.14 - October 30, 2026 =

Bumped to 1.2.14 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The Astro storefront lands end-to-end (Proposal 092): the bridge renames to Astro Bridge 1.0.1 (nvoos-astro-bridge) with the standalone Astro CMS /manage surface (contract-auth sign-in, managers section, WooCommerce product source) and REST cookie-auth restored on single-site HTTPS — permission callbacks re-resolve the session and /auth/nonce mints for it, fixing the /manage 401/403 outage. The Astro Design System tokens + nvoos-astro-mcp assistant-control surface ship (Proposal 095), and the mirror deploy loop hardens. F&B gains multi-connection Drive source routing with a Table Sources review panel (Proposal 093); Google Workspace tools auto-fallback to enabled Remote Sites connections and restricted assistants gain the site-wide settings grant; the MCP gateway ships its policy & governance layer (Proposal 094, addon 0.2.0); the commerce sync toolkits move under E-Commerce subtabs. Fixed: front-end asset leaks on visitor pages, OKF neighbour ordering, F&B mapping proposals stuck on apply/discard, and 16 fast-uri advisories. Tool count unchanged: ~355 base + ~1,378 Pro (~1,732 total; live registry authoritative). Coding-time skills 76 → 79. Stale 1.2.12 build ZIPs removed.

= 1.2.13 - October 27, 2026 =

Bumped to 1.2.13 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Dify parity gap-fill ships (Proposal 091): workflow DSL export/import with a v1 envelope, validation findings, credential redaction, dry-run, a Dify import adapter, and the Pro SPA import/export panel; assistant prompt versioning lite (immutable snapshots, restore/promote, 50-version cap); ordered model fallback chains in the ProviderRouter with provider cooldowns and Retry-After honoring (assistant chain wins over global); GenAI observability spans with an opt-in, off-by-default OTLP exporter plus the annotation store and the new export_annotation_dataset Pro tool. The OTLP endpoint joins a deny-list that AI tools can never write even with manage_options (DifyTap defense in depth). The console gains accessible pagination with true totals on every server-side-paged table, keep-previous-data loading states, and admin-only surface gating for non-admin roles; the /approvals envelope now returns the pending-queue depth with an offset. New GET /mcp-ai/v1/session/me plus a Breeze cache integration (dashboard/wp-admin exclusions) close the author-role stale-nonce boot wall. Fixed: OAuth redirect_uri values are now percent-encoded in every authorize URL (verified live — redirect_uri_mismatch resolved) with a bare-URL return fallback across all eight Remote Sites flows, Drive tools auto-resolve the only enabled Remote Sites connection, and every Remote Sites connection family enforces the assistant's connection allowlist (403 gates, settings-fallback refusal, Drive folder-scope enforcement). Proposal 092 (Astro storefront layer) ships as docs. Sub-projects: content-graph-ai RAG upgrades (hybrid RRF, local reranker, hit-test runner, searchHybrid) and the CG-Pro scoping/OAuth mirrors. Tool count: ~355 base + ~1,378 Pro (~1,732 total; +1 Pro — export_annotation_dataset; live registry authoritative). Stale 1.2.11 build ZIPs removed.

= 1.2.12 - October 25, 2026 =

Bumped to 1.2.12 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Opt-in passwordless sign-in ships: the new WP_MCP_AI_REST_Magic_Login_Controller (POST /mcp-ai/v1/magic-login/request + /confirm, off by default) with CSPRNG tokens hashed at rest, 15-minute single-use expiry, uniform anti-enumeration responses, and transient rate limits, plus a Magic Link Sign-In settings subtab and Password/Magic-link tabs on the Complete Console login screen. The console gains the registry-backed assistant tool picker (Proposal 088 — searchable multiselect with capability colour coding and a new scope=all tools-route opt-out), the Connections page for Remote Sites (mcp-ai-pro/v1/remote-sites with a 32-type catalogue and test-before-trust), the Commerce toolkit surfaces (Proposal 089 — settings tabs, sync-runs bridge, records entities, remote-site proxy), the Paper Store page, and native addon islands for Docs Hub / Media Studio / Document Editor replacing the iframe embeds (Proposal 087, plus the mcp-ai-pro/v1/okf/docs OKF adapter). Fixed: tool-schema integer bounds on 763 fields (JSON-safe 2^53-1 ceiling, Site Health clean), profession meta invisible to the console (custom-fields support + team relink after Replace All), records 404 on posts/pages (registered restBase), console settings coercion (int round-trip, RAW option keys, hidden-tab exclusion), Connections/dark-mode token gaps, and the author sign-in 403. Proposal 090 records the G9 Laravel decision + v1.4.0 spike plan. Tool count unchanged: ~355 base + ~1,377 Pro (~1,731 total; live registry authoritative).

= 1.2.11 - October 24, 2026 =

Bumped to 1.2.11 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The Complete Console and Schedule Anything Velocity apps gain a full caching layer (no-cache + ETag index, immutable hashed assets, gzip/brotli, and a default-deny proxy micro-cache with NVOOS_PROXY_CACHE knobs), and GET /mcp-ai/v1/features opts into a 60-second shared cache via the new WP_MCP_AI_REST_Cache_Control. Chat SSE streams that near proxy idle-read timeouts now hand the remaining agentic work to the job queue (the new WP_MCP_AI_Chat_Stream_Offload_Worker) and close with a job_offload event instead of being reset. The Complete Console gains in-app login, sign-out, a session-expiry gate, and favicon. Fixed: the console REST bridges silently degrading on front-end requests, the profession ballooning (stale counts cache + duplicate seeding), the dashboards blank page (disabled map), the Security Center raw-JSON dump, the workflow node config editor, the command-center 500 (static-call fatal), the chat continuation null response, and the console mobile gutters/dock. Dependency advisories closed: vitest-mocker, dompurify, sharp, ip-address, vite, and esbuild (67 of 74 alerts). Sub-projects: nvoos-content-graph 1.0.12 upload prep. Tool count unchanged: ~355 base + ~1,377 Pro (~1,731 total; live registry authoritative).

= 1.2.10 - October 23, 2026 =

Bumped to 1.2.10 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The admin-surface console migration continues (Proposal 084 Phase 5b–5d): the orphaned cost/analytics REST controllers now register, the real Analytics page ships, the Unified Blueprints catalogue bridges behind mcp-ai-pro/v1/blueprints, and the Agent Command Center absorbs into the console Dashboard — plus the console polish (semantic DataTable, standardized buttons, grouped collapsible sidebar). Fixed: the blueprints 500 (admin-context class gating), React error #310 on four console pages (rules-of-hooks ESLint gate), the settings page (section cards, cross-tab search, sticky save), and the chat dock UX. The SPA status-bar storage meter now reads real server transcript storage via the storage_bytes envelope field. Dependency advisories closed: markdown-it 14.3.3, @modelcontextprotocol/sdk 1.32.0, launch-editor 2.14.2 (14 of 16 alerts). Full tracked-bundle rebuild after the lockfile movement. Cloudways Anti-Bot Protection playbook added to the Schedule Anything ops skill. Tool count unchanged: ~355 base + ~1,377 Pro (~1,731 total; live registry authoritative).

= 1.2.9 - October 22, 2026 =

Bumped to 1.2.9 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. The NV oOS Complete Console Velocity app (Proposal 083) and the admin-surface console migration Phases 0–4d (Proposal 084) — a schema-driven Settings engine, feature-gated console nav, and nine REST contract parity fixes. Schedule Anything gets the live sa-tools registry route, toolkit entitlement visibility, idempotent toggles, and a platform bump to 0.1.2. New base routes: GET/POST mcp-ai/v1/settings, /features, /teams, and the settings schema/values pair. Debug logging gates behind an opt-in setting. Memory-graph bridge seams for provenance and RRF. The Pro zip stops shipping root examples/ (5.4 MB smaller). Dependency advisories closed (vite, hono, follow-redirects). New mcp-ai-wpoos-spa-rest-contract coding-time skill (75 → 76). Tool count unchanged: ~355 base + ~1,377 Pro (~1,731 total; live registry authoritative).

= 1.2.8 - October 19, 2026 =

Bumped to 1.2.8 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Schedule Anything presets + toolkits REST API (Proposal 081) with schedule-record redaction, and single-site sole-tenant mode for the platform plugin (Proposal 082, 0.1.1). F&B ingest offloads to the media worker (Proposal 079: the new /api/ingest/parse route, batch image hardening, and an opt-in vision OCR rung). MCP OAuth authorize hardening (RFC 9700 exact-string redirect matching, consent page, scope validation). WP-CLI integration gaps closed: a canonical 40-toolkit settings map, gated toolkit mutations, and new foundry/para/qms/mcp-app/fnb commands. Expandable chat composer and collapsible toolbar (Proposal 080). Gmail body hydration + attachment text. F&B fixes: serial-date trend collapse, resume/retry imports, table_map trust order. Schedule Anything Velocity app with a server.js entry shim; the platform plugin's slug-specific Requires Plugins header dropped so the oos-complete bundle activates. Dictation macOS boot-smoke + interactive CI and universal builds. New mcp-ai-schedule-anything-ops coding-time skill (74 → 75). Tool count unchanged: ~355 base + ~1,377 Pro (~1,731 total; live registry authoritative).

= 1.2.7 - October 17, 2026 =

Bumped to 1.2.7 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Food & Beverage universalisation (Proposal 078): a multi-tenant Tenant Profile with legacy LKR aliases, a universal single-folder ingestor, and CSV/PDF report export via the new fnb_export_report tool. New Sinhala TTS tool (generate_sinhala_speech) for the Sri Lankan teacher assistant. Pro SPA gains Docs Hub, Media Studio, and Document Editor pages, plus framed-credential auth and keep-alive hub tabs. Tool-schema hardening for strict providers (boolean required hoisting + empty properties as objects). Google Workspace credential unification plus native Google Sheets reads in get_drive_file. F&B reliability fixes (recoverable unknown-metric errors, complete-by-default imports, metric/KPI resolution). MCP gateway SDK patched to 1.31.0. Tool count: ~355 base + ~1,377 Pro (~1,731 total; live registry authoritative).

= 1.2.6 - October 14, 2026 =

Bumped to 1.2.6 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Google Drive OAuth restored to full read access (drive.readonly alongside drive.file) after the drive.file-only narrowing broke search_drive/get_drive_file and the F&B tools for pre-existing content. Food & Beverage reliability: multi-worksheet workbook reads via the Sheets API, a demo-workbook fallback, the spreadsheets.readonly OAuth scope, actionable Sheets-scope error surfacing, a CSV exporter, and 18 shipped demo tables. The self-hosted OCR client now speaks the vLLM request contract (was SGLang, so the no-repeat-ngram processor never ran). Drive fixes: the inline-async-tick trait double-declare fatal, response-body logging, and folder_id clearing. The dictation companion app gains a CDP browser-control agent, a FastConformer STT engine, a Stage-2 polish master switch, model-download hardening, and an NV oOS multi-SPA hub (spa-surfaces discovery endpoint). Pro SPA v2 fixes for last-message save, assistant memory, and the drawer 401 in the dictate iframe. shell-quote patched to 1.12.0. Tool count unchanged: ~354 base + ~1,376 Pro (~1,730 total; live registry authoritative).

= 1.2.5 - October 13, 2026 =

Bumped to 1.2.5 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. New GTmetrix × WPCode performance-optimization Pro toolkit (Proposal 068): 23 gtmetrix_* tools plus the read-only list_wpcode_snippets tool on a shared WPCode repository. Food & Beverage Phase 9: five transactional CPTs, the fnb_import_table bridge, and nine fnb_pr_* purchase-request tools on the QMS engine. F&B admin menu + module-registry fix, assistant-pack seeding, and CSV directory guidance. The dictation companion app is hardened (live capture, hotkey, VAD, credential persistence) with local LM Studio/Ollama polish providers, video input, a macOS port, and VLM label polish. Standalone SPA gains env-driven login presets. Two new coding-time skills (71 → 72). Tool count: ~354 base + ~1,376 Pro (~1,730 total; live registry authoritative).

= 1.2.4 - October 12, 2026 =

Bumped to 1.2.4 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. MCP client-quirk hardening (Proposal 066): every advertised tools/list schema carries a root type: object and hazardous schemas are skipped-with-reason instead of dropping the whole catalog (the new WP_MCP_AI_Tool_Schema_Auditor); nvoos_get_profile advertises structuredContent; discovery caches respect server TTLs. nvoos-chart recipe rendering: fenced nvoos-chart JSON renders as real HTML/CSS charts (29 types) on all three chat surfaces, plus the new create_chart_fence base tool. Model Foundry Phase 1 (Proposal 067): three corpus exporters behind the consent fail-closed governance engine. The Pro SPA gains the Content Graph explorer page (#/knowledge-graph) with a read-only visual-config route on the CG plugin. Fixed: standalone SPA cross-host login redirects + explorer AJAX auth, static-server nosniff/HSTS headers, and the F&B toolkit toggle that never rendered. User-directed partial @since reconciliation plus three new coding-time skills (66 → 69). Tool count: ~354 base + ~1,342 Pro (~1,696 total; live registry authoritative).

= 1.2.3 - October 10, 2026 =

CORS same-origin enforcement, WordPress login for the standalone SPA, and the SPA REST auth fixes release. Added: the fourth standalone-SPA auth mode — WordPress login via an Application Password (#6993, Proposal 064 — wp/v2/users/me?context=edit validation with a UTF-8-safe Basic header, the real user + capabilities mounted so the deployed app gets real server-side capability enforcement; the Basic header attaches only to the configured site origin). Fixed: the CORS same-origin setting was a silent no-op — WordPress core rest_send_cors_headers reflects any Origin back with credentials on every REST response; the new WP_MCP_AI_CORS_Guard (12th security class) replaces the reflection with the configured policy in site mode (exact-allowlisted origins echoed with credentials, everything else gets the site's own origin with credentials off) (#6986). Fixed: the OOS SSE chat stream emitted no CORS headers (every cross-origin browser chat stream was blocked — WP_MCP_AI_CORS_Guard::emit_stream_cors_headers() now fires from the WP adapter) (#6993). Fixed: transcripts/approvals now accept a pure assistant credential (reads scoped to the credential's issuing assistant; approve/deny stay manage_options-only) and the session nonce re-binds the auth cookie before minting (#6990 — closes #6987, #6985). Changed: Pro Schedule Manager notify_email accepts comma/space/semicolon-separated recipient lists with per-address validation (#6991 — closes #6642; the tool-status.txt CRM slugs and the pagination fixture fix fold in). Changed: the standalone SPA cookie mode gained proxy detection + JSON guards, a zero-dependency production proxy (scripts/serve.mjs), and React.lazy chunk splitting (entry 501 KB → 196 KB minified) (#6994); .env files now load NVOOS_TARGET_SITE with shell > .env > docker-default precedence (#6996). Fixed: three npm package dists (nvoos-slash-commands, nvoos-dom-batcher, nvoos-audio) were invalid ESM — all 23 packages rebuilt with valid dists and a new Vite demo example; the three fixed packages bump to 0.1.0-alpha.4 with the publish deferred pending npm auth (#6984). Build: the spa-standalone workflows pin main at git init (#6988) and assemble the deploy tree under examples/ so Velocity's root directory finds package.json (#6995). Docs: the CORS guard + Velocity deployment guide (#6989) and the open-issues triage snapshot (#6992). Tool count: ~353 base + ~1,339 Pro (~1,692 total; unchanged — no registry diffs in-window; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Security classes: 11 → 12. Stale build ZIPs removed: the 1.2.1 oOS build set (30 files).

= 1.2.2 - October 10, 2026 =

Chat profiles with a server-enforced read-only mode, the F&B assistant packs, and the Google OAuth production-readiness release. Added: chat profiles (Proposal 015, #6977) — the write (non-restrictive default) and read-only built-ins with profiles resolved server-side per request (user meta → site default → write fail-safe), a client-sent profile honoured only for wp_mcp_ai_change_chat_profile (manage_options) holders, guests defaulting to read-only, the 11th security class WP_MCP_AI_Read_Only_Profile_Gate (priority 0, before the destructive-ops gate — deny → ask → allow; 403 envelope + chat_profile_blocked/chat_profile_escalation_attempt audit events), the GET/POST /mcp-ai/v1/chat-profile REST endpoints (deliberately not a tool, so an agent can't self-elevate mid-run), the wp mcp-ai chat-profile WP-CLI tree, and the Pro SPA v2 profile selectors; Phase D gaps documented (async worker-side enforcement is queue-time only; the confirm_write override is deferred). Added: the F&B assistant packs A1-A4 (#6982, Proposal 062 Phase 4) — four importable nvoos-assistant bundles (Manager, Kitchen & Bar Stock, Financial, Content) with spec-verbatim G-01…G-12 instructions, the wp mcp-ai pro fnb seed-assistants seeder (--dry-run/--mode/--status/--porcelain/--include-image-tools) importing through the shared WP_MCP_AI_Assistant_Portability engine, READ + DRAFT tiers with ACT off, and a standalone 4/4 bundle validator. Changed: Google OAuth production readiness (#6981) — Drive scopes unified on the non-sensitive drive.file scope across all four flows behind the wp_mcp_ai_google_drive_oauth_scope filter (removes Drive from the CASA verification surface; full-Drive reads remain available via the filter), the Calendar permission profile defaults to Minimal for new installs, upstream token revocation on Gmail/Drive disconnect satisfies the Limited Use deletion requirement, and publishing-status warnings land on the Gmail/Drive footers. Fixed: the Pro SPA v2 default-assistant dead reference (#6974 — WP_MCP_AI_Assistant_Manager never existed; new wp_mcp_ai_pro_get_default_assistant_id() + non-admin directory visibility + the assistantSelector runtime flag), the embedded sidebar toggle + live session storage figure (#6976), and the workflow-builder TS util parity (exportWorkflow/importWorkflow + DFS validateWorkflow restored, dead JS duplicates dropped) with every JS package rebuilt (#6979); the F&B oracle test drift (#6978) and the CG-AI platform evolved-prompt test isolation (#6980). Build: the SPA addon tag-release flow works now (#6970 — new release-spa-addons.yml) and the demo-videos pipeline is manual-only until verified in CI (#6972). Changed: nvoos-content-graph 1.0.9 → 1.0.10 (#6973 — excluded CCTs/CPTs now actually leave the graph via pruneExcludedSources() with a post_id > 0 guard; opt-in CPTs via extra_post_types are now captured; run Rebuild Graph once after deploying 1.0.10) and nvoos-docs-hub 0.5.2 → 0.5.3 (#6966 checkout config object name, #6967 rebuild reliability — the live cache is no longer cleared on settings saves/updates — and #6968 the pre-submission pass; PCP 0 blocking errors; tag docs-hub-v0.5.3 pushed and 0.5.3 is live on the wp.org directory). Docs: Proposal 063 (PhreshOS Pro toolkit + Cloudways Velocity addon) added (#6969, docs only). Tool count: ~353 base + ~1,339 Pro (~1,692 total; unchanged — no registry diffs in-window; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.99 oOS build set (30 files) + the superseded docs-hub v0.5.1/v0.5.2 and content-graph v1.0.8 addon ZIPs (4 files).

= 1.2.1 - October 8, 2026 =

First release on the 1.2 line: the Food & Beverage Management Pro Toolkit, Docs Hub content tools, MCP server identity discovery, and the Docs Hub checkout upsell release. Added: Proposal 062 — the Food & Beverage Management Pro Toolkit (#6962) with 21 fnb_* Pro tools (read/search/calculate/compare/variance/stock/waste/cover/weekend/price/budget/margin/duplicate-invoice/labour/utilities/report/drafts/audit) behind the enable_fnb_toolkit toggle, a deterministic metric engine (M-01 through M-21 + menu-engineering quadrants) verified against the demo workbook's Check totals (20/20 oracle PASS — food cost % 26.88%, beverage cost % 28.15%, total opex 9,988,745.79), 5 schedule presets + 2 workflow presets, and the SA Toolkit Manager registration; Phases 4/5b/6/8/9/10 are deferred per the implementation plan. Added: five docs_hub_* Pro tools in the Document Generation toolkit (#6964) — write/read/list/delete/rebuild the Docs Hub uploads content folder with traversal-safe path validation, the 2 MB cap, and graceful degradation when the plugin is inactive. Added: the mcp_server_info base tool (#6956) — server identity (name, version, mode, site, MCP endpoint, optional bridge name) with a deliberately non-sensitive payload, the list_mcp_tools _meta block, and the X-MCP-Bridge-Name header seam (informational only, never used for authorization). Added: the Docs Hub checkout upsell (#6963, addon 0.5.1 → 0.5.2) — the Content Graph commerce stack ported into the wp.org Docs Hub plugin (vendor session/verify/health client, admin-only REST, already-licensed short-circuit, on-demand Stripe.js purchase modal with ToS/refund consent + EU VAT, External Services disclosure + commerce review notes). Fixed: the skill-catalogue gaps (#6954 — subfolder sidecars install, GitHub token support with anonymous enrichment capped and stopped on 403/429, the empty VoltAgent default removed; notes under the 1.1.99 entry) and the Elementor partial-deploy warning flood (#6961 — class_exists( $widget_class, false ) keeps the registration loop off the Composer autoloader). Changed: nvoos-content-graph 1.0.8 → 1.0.9 (#6959 — the wp.org re-submission review pass: cron scheduling on init, packaging tri-sync, External-services disclosure, regenerated POT; PCP 0 errors) with the checkout-modal polish (#6958 — Stripe loading state, free base-version option, development-status note). Docs: three new coding-time skills ship in-window (#6955 spa-ui, #6962 toolkit-creation, #6963 checkout-integration — count 63 → 66) and the content-graph 1.0.9 lessons fold into the wporg-submission + test-suite skills (#6960). Tool count: ~353 base + ~1,339 Pro (~1,692 total; +1 base +26 Pro; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.98 oOS build set (30 files).

= 1.1.99 - October 7, 2026 =

SPA UI stack enhancement, gateway OAuth 2.1 resource server, and Docs Hub Playground release. Added: Proposal 060 — the SPA UI stack enhancement (#6952) upgrades toolkit-shell 0.2.0 → 0.3.0 (Radix Dialog/ConfirmDialog/DropdownMenu/Select/Tabs/Checkbox + CVA Button primitives, a TanStack TableView with sortable headers and ConfirmDialog deletes, a @dnd-kit KanbanView with persisted reorder + cross-column moves, a react-hook-form + zod FormView built from the manifest at runtime, sonner toasts, 14 --nds-* design-token references, and an ESLint dual-React guard) and schedule-anything-spa → 0.2.0 (Tailwind v3 → v4, a 16-primitive shadcn-style UI kit, @xyflow/react v12, route-level code splitting, i18n bootstrap, axe + jsx-a11y gate) with shipped test suites (31/31 + 23/23). Added: the MCP Gateway OAuth 2.1 resource server (#6945, Phase 1) — RFC 9728 metadata endpoints, WWW-Authenticate challenges with resource_metadata + scopes, zero-dependency JWT validation (RS256/384/512 + ES256/384, JWKS cache with rotation refetch, strict iss/aud/exp/nbf/scope, fail-closed), scope-based site binding (site:<slug>), no token passthrough, inert when GATEWAY_OAUTH_ISSUER is unset; Phases 2-5 (Auth0 provisioning, PKCE e2e, registry submission, deployment guide) deferred. Added: the Docs Hub Playground demo + wp.org Live Preview (#6944/#6946-#6949) — an idempotent local-first seed, a standalone demo.json, the Live Preview blueprint with a self-activate loader fix, a 10-page plugin wiki seed, a full-page /docs/ SPA demo, and a Playground badge. Added: the figma/mcp-server-guide default skill catalogue with name-dedupe (#6938) and the gateway listing prep (GPL LICENSE + license field + directory-submission doc), icon, and Claude Code plugin + /connect command (#6941-#6943). Fixed: Gmail body extraction — empty-part skipping, text/plain ↔ text/html fallback, message/rfc822 recovery, base64 decoding, and actionable body_source/body_empty_reason fields (#6939); the Complete ZIP shipped 0 of 65 blueprint JSONs in 1.1.98 — the remaining unanchored 'examples' excludes in bin/build-plugin-zip.sh and release.yml are now root-anchored with a hard CI guard (#6936/#6940); the media worker's synthetic external targets (STATUS_EXTERNAL_TARGETS, synthetic-only mode) with the split-brain checkedAt and sweeper downSince fixes (#6941); and the docs-hub rsync line-continuation build abort (#6951); the three skill-catalogue gaps from the figma verification — subfolder sidecars (references/scripts trees) now install with non-executable extensions + a 40-file cap, GitHub token support (constant → filter → github_access_token setting; 5,000 req/hr) with anonymous enrichment capped at 10 skills per source and stopped on the first 403/429, and the empty VoltAgent/awesome-agent-skills default removed (#6938 follow-up). Security: Fleet Operator tokens are no longer printed in plaintext — readonly password input with Show/Hide + Copy and collapsed credential blocks (#6950). Tool count: ~352 base + ~1,313 Pro (~1,665 total; unchanged; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.97 oOS build set (6 files) + the superseded toolkit-shell v0.2.0 ZIP.

= 1.1.98 - October 6, 2026 =

Figma-to-Elementor design-to-build pipeline, Unified Blueprints fixes, and dependabot sweep release. Added: the Figma-to-Elementor design-to-build pipeline (#6934, Proposals 057-059) — the 7-stage pipeline (Scope → Read → Plan → Tokenize → Build → Verify → Handoff) riding the shipped MCP Apps / OAuth / A2A / per-toolkit MCP server machinery with Figma MCP on the read side and Elementor MCP on the write side, single-assistant and split topologies, the normative stage rules (get_design_context first, tokenize-before-build, drafts only, never publish, Figma read-only), and the build-manifest contract + JSON Schema; the new bundled skill design-figma-to-elementor (coding-time skills 62 → 63, base bundled 75 → 76) + the user guide; Proposal 058 (transactional DTCG token import) is the user-facing follow-up and Proposal 057 (SPA toolkit design-file system) stays parked as reference; Phase 3 (end-to-end demo + Verify seed test) deferred on live endpoints; the gateway mirror sync gains a workflow_dispatch trigger + a version guard against stale promotions and addons/mcp-gateway/CHANGELOG.md now tracks 0.1.0 → 0.1.1 (#6927). Fixed: the Unified Blueprints page no longer ships empty in release builds — the unanchored examples exclusions that stripped all 65 toolkit blueprint JSONs are now root-anchored — and the page now gates blueprints on toolkit enablement (both AJAX handlers reject disabled toolkits, post_title card fallback) (#6933). Security: 138 of 166 open npm alerts resolved via bounded in-major bumps across 17 trees (axios, brace-expansion@^1, source-map-js, dompurify, proxy-addr, compression, joi, katex, moment, simple-git + argv-parser, basic-ftp, postcss-selector-parser@^7, webpack-dev-middleware; 28 deferred in #6930 — the dashboard is closed out: 138 fix_started + 28 tolerable_risk) (#6931). Fixed: the memory-leak hardening pass (#6937) — worker queue retries now fail permanently after maxAttempts instead of retrying forever, the Puppeteer slot is held until the browser closes, SMTP transports are reused, uploads are unlinked on every path, and the worker gains a heap cap + OOM snapshots + memory in /api/health; browser chat teardown fixes; keyset-paginated transcript/provenance scans, the semantic cache moved from a 10 MB option blob to per-hash TTL transients, the tool-load monitor consolidated to one option, Redis pconnect; new 365d/90d retention crons for vitals and execution history, dedupe guards on report scheduling and Gmail Pub/Sub imports, health reminders non-autoloaded; and the job-notifier cleanup that was wiping all fresh job-status transients hourly is fixed (webhook registry pruned after 30d); webhook dispatch coalesces bursts via a transient dedupe gate, DLQ retry_history is ring-buffered with a max-retry gate, the async queue's daily cleanup reaps stale running/queued jobs, and two latent calls to nonexistent methods are replaced with the real DLQ add() / notifier handle_job_completed() APIs. Tool count: ~352 base + ~1,313 Pro (~1,665 total; unchanged; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.96 oOS build set (30 files).

= 1.1.97 - October 6, 2026 =

ECC-inspired agent-harness enhancements, OOS parity-gap closure, and gateway protocol negotiation release. Added: six inert-by-default harness enhancements from Proposal 056 (#6912) — cascade model routing on both engines (the framework-core `CascadeRouter` injects into the OOS engine via WordPress `CascadeClassifier`/`CascadeValidator` adapters, and `WP_MCP_AI_Cascade_Executor` gates the legacy `create_chat_completion()` path; one `wp_mcp_ai_cascade_enabled` switch + Jev classifier govern both, with post-call validation + escalation added to the previously dormant tier machinery), the `run_assistant_eval` base tool (three trajectory judges + deterministic checks, +1 base), hook profiles (minimal/standard/strict gating, master switch + kill list), the `scan_assistant_security` base tool (OWASP-informed config audit with masked secret evidence, +1 base), the session distiller (session-end transcript → canonical `wp_mcp_ai_memory_stored` event, zero provider cost by default), and the `suggest_workflows_from_history` Pro tool (harness trace-store mining, frequency × recency × success, +1 Pro); ECC MIT attribution in CREDITS.md. Changed: the four Proposal 029 G2 guardrail gaps are closed (#6913) — the destructive-ops gate no longer becomes an HTTP 500 on the OOS path (typed catch → canonical 428/429 envelopes via `WP_MCP_AI_REST::translate_gate_exception()`), `apply_pre_response_render()` runs the Output Guardrail + Citation Verifier at the final payload on all three chat surfaces, the OOS bridge fires `wp_mcp_ai_agentic_iteration_complete`, the before-tool-execute waterfall bridge gains regression tests, and `bin/check-chat-parity.php` now tracks all four surfaces (35 → 38 features, 100% parity) with a parity-check CI job. Fixed: the MCP Gateway's `initialize` now negotiates the protocol version (`negotiateProtocolVersion()`, `2024-11-05` fallback) so Zed and other strict MCP clients stop aborting with "Unsupported protocol version" (#6914); the npm publish wave — the YAML `name:` quoting fix (#6898), the provenance `id-token: write` grant (#6904), the bare-npx bin alias (#6905), and the TypeScript-in-JS tarballs republished as valid JS (#6908). Build: all 23 `packages/` now live on the public npm registry (0.1.0-alpha.3; nvoos-api/nvoos-sse-client 0.1.0-alpha.4; nvoos-mcp-bridge `latest` = 0.1.0-alpha.3 — the v1.1.96-deferred publish executed), GitHub Packages parity + the npm-maintenance workflow (#6907/#6909/#6911). Tool count: ~352 base + ~1,313 Pro (~1,665 total; +2 base +1 Pro; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.95 oOS build set (30 files).

= 1.1.96 - October 5, 2026 =

NV oOS MCP bridge npx package, MCP Gateway addon, and per-request memory cut release. Added: the @nvdigitalsolutions/nvoos-mcp-bridge zero-dependency stdio↔HTTP relay npm package — `npx` connects Zed / Claude Desktop / Cursor / Codex to any NV oOS site (`nvoos-mcp` + `nvoos-mcp-ssh` bins, byte-identity CI sync from bin/, hermetic node:test suites, opt-in Docker E2E, npm-publish workflow; the public publish itself is deferred on the npm scope claim + NPM_TOKEN) (#6897, Proposals 054/055); the Fleet Operator addon's Zed / VS Code / Claude Desktop config generators (`generate_zed_json()` / `generate_claude_json()` emit copy-paste `context_servers` / `mcpServers` blocks through the npx package) alongside the Hermes YAML (#6897); and the MCP Gateway addon (`addons/mcp-gateway/`, 0.1.0) — a public fleet MCP endpoint (stateless streamable HTTP, MCP 2026-07-28) with public API-key auth and rotation, per-key rate limits, `<site-slug>.<tool>` namespacing, graceful per-site degradation, and fail-closed env config (#6897). Changed: the per-request memory cut + bootstrap hardening — plain front-end requests no longer load ~350 tool classes (the registry defers defaults until first tool access; REST/admin/AJAX/cron/CLI load eagerly; third-party tools win slug conflicts), the OOS engine pre-warm is gated off front-end page views, the model-catalog migration reads the catalog only on filemtime change, Pro blob options (remote sites, workflows, execution logs, approvals, pricing buffers, slash-command history, license key) write with autoload=false plus a one-time repair, and a bootstrap-integrity guard + fail-soft loader chain make missing files degrade instead of fataling (one-time admin notice, self-healing prune, updater VERIFY_FILES +17 paths, new Site Health wp_mcp_ai_file_integrity test); nine dead FF/Yahoo registry entries removed and the Inline_Async_Tick_Trait double-declaration activation fatal fixed — A/B probe 42 MB vs 74 MB per front-end render (#6896). Fixed: the media worker's runtime version strings now report 3.4.0 (the #6881 bump missed both /api/health version fields and the WORKER_VERSION heartbeat constant) (#6895). Tool count: ~350 base + ~1,312 Pro (~1,662 total; unchanged; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.94 oOS build set (30 files).

= 1.1.95 - October 4, 2026 =

Toolkit hardening wave, real image processing, toolkit labels, and SSE keepalives release. Added: the four placeholder image tools now run real processing through the media worker sidecar (worker 3.3.0 → 3.4.0, issue #6877) — Wave 1 Sharp-native `POST /api/image/enhance` + `/api/image/upscale` with the new Pro `WP_MCP_AI_Sharp_Image_Processing` trait behind `enhance_image_quality`/`upscale_image_ai`, and Wave 2 `POST /api/image/edit` (colorize/style_transfer, Gemini → OpenAI → Replicate auto-resolution) with the `WP_MCP_AI_Provider_Image_Edit` trait behind `colorize_image`/`apply_artistic_style` — success meta written only on real success (#6881); inter-step SSE keepalive comment frames on the chat stream at four boundaries, so long agentic tool runs no longer get reset by proxy idle-read timeouts (#6879); `list_mcp_tools` now labels previously-unlabelled Pro tools with their toolkit namespace via the new `WP_MCP_AI_Tool_Registry::get_tool_toolkit()` resolver + `wp_mcp_ai_tool_toolkit` filter (#6874). Fixed: the nine-toolkit hardening wave — document-generation (`shell_exec()` unguarded, the nonexistent Gemini `generate_content()` call, array-content flattening, the repaired fenced-JSON regex, the Anthropic OCR provider, #6875), image-production (provider bypass in the prompt optimizer, Stability parsing, sidecar guards, #6876), CRM (the Gemini `trim()` fatal in draft_upwork_proposal, the permanently-dead `wp_mcp_ai_chat_completion()` path in draft_lead_reply, #6882), ECA management (the research_eca `preg_match()` fatal, #6883), ecommerce (unguarded `exec()` gated behind `WP_MCP_AI_ALLOW_SHELL_TOOLS` + Process Service, #6885), media (nested `WP_Error` reads, non-canonical envelopes, the `year_month` directory traversal closed, the unreferenced-media meta fail-safe, #6886), healthcare (audit-trail rewire + OpenMed guards, #6887), shopify-sync (the `count(null)` fatal on the failure path + MCP-server descriptor wiring, #6889), orchestration (envelope + parser flattening, cross-tool `is_wp_error()` guards, #6892), and the loose incident tools + shared services (never-loadable `execute()` signatures, the nonexistent Paper Store `maybe_commit()`, Qdrant/gmail/roboflow/data-quality guards, #6893) — all mirrored byte-identical to nvoos-content-graph-pro where mirrors exist; the Newsletter 9.4.6+ bootstrap fatal (the optional-plugins loader now requires Newsletter on `plugins_loaded`, #6874). Changed: the email-marketing toolkit audit verified clean (tests only, #6891); `create_company` uses the canonical `write`/`state-changing` capability flags (#6874). New coding-time skill `mcp-ai-wpoos-toolkit-audit` (62 skills, #6875). Tool count: ~350 base + ~1,312 Pro (~1,662 total; unchanged; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.93 oOS build set (30 files).

= 1.1.94 - October 3, 2026 =

ChatGPT plugin addon, decision-scope guard, and MCP grant enforcement release. Added: the ChatGPT / Codex plugin addon (addons/chatgpt-plugin/, 0.1.0) — portable plugin.json + mcp.json (Agent Plugins schema) plus a .codex-plugin compatibility overlay pointing at the site's native MCP bridge (POST /wp-json/mcp-ai/v1/mcp), three runtime skills (site-operations, content-studio, commerce-desk), dependency-free bin/ scripts, and subtree-split sync to the nvoos-chatgpt-plugin mirror (#6871); the base OAuth 2.1 resource-server contract (RFC 9728) — /.well-known/oauth-protected-resource + /.well-known/openai-apps-challenge endpoints, 401 WWW-Authenticate on the MCP route, per-tool securitySchemes in tools/list, and the nvoos_get_profile tool (+1 base) with the OpenAI profile schema (#6871); the Decision-Scope Guard (Proposal 052) — every decision-model dispatch now declares a domain (advisory/content/operations/verification) and an authority ceiling (inform → suggest → act), banned domains (life, people, ethics, identity) fail closed, act authority requires the wp_mcp_ai_decision_act_domains filter, and the new WPMCPAI.Decisions.ScopeDeclared PHPCS sniff makes undeclared dispatches a CI build failure — all six existing Jev dispatch sites declared and gated with zero behavior change (#6866). Fixed: the toolkit MCP server grant gate now actually runs outside wp-admin — non-granted assistant-scoped tools/call requests return -32601 and initialize always echoes the exact grant list, and granted servers' tools now flow into the chat payload, tools/list, and the context-window estimate (#6872); the OOS chat path now runs the same tool-slug pipeline as the legacy path and the WordPress EventDispatcher translates domain events into the documented legacy hook argument tuples — fixing the ArgumentCountError → HTTP 500 on every OOS chat (#6872); the FlowHub MCP Apps OAuth login flow now carries the connection proxy through discovery, DCR, and token exchange (flow-state persistence) so geo-blocked deployments can log in (#6867); api_error_verbosity safe no longer hides REST error detail from admins — ?verbose_errors=1 opt-in per request, a 10-char correlation ref mapped to a server-side log entry, and the original HTTP status preserved (#6869); get_site_health no longer fatals on WordPress 6.9 (wp_check_php_version redeclare) and Site Health stops flagging never-written options and cold analytics caches (#6870). Changed: markdown-it override floor >=14.2.0 → >=14.3.1 <15 across three trees (GHSA-253c-mchw-3w2r, #6868). Tool count: ~350 base + ~1,312 Pro (~1,662 total; +1 base; live registry authoritative). Model catalog: v2026.10.03 (unchanged; 18 providers). Stale build ZIPs removed: the 1.1.92 oOS build set (30 files).

= 1.1.93 - October 3, 2026 =

Fleet status monitoring, WP-CLI parity, FlowHub MCP Apps, and financial planner release. Added: the media worker becomes the fleet status/monitoring service (worker 3.2.0 → 3.3.0, all opt-in behind STATUS_ENABLED=1) — heartbeat validation, a state machine (at_risk → major_outage), Redis/in-memory store, dead man's switch sweeper, synthetic HTTP/TLS checks through the shared SSRF guard, HMAC-signed webhook + email alerts with cooldown, OpenMetrics, and a public allowlisted status page (POST /api/status/heartbeat, GET /api/status/summary|sites/:slug|history/:slug|metrics) (#6849); the plugin half ships the shared WP_MCP_AI_Media_Worker_Config, an opt-in heartbeat emitter, the status-alert poller, the remote_monitor service-status source, two new base tools (get_fleet_status, get_site_uptime), REST GET /mcp-ai/v1/status/sites, and the /status fleet slash sub-command — Pro adds incident auto-create/resolve plus a server-rendered Fleet section on the Pro Status Dashboard; FlowHub MCP-mode connections surface in MCP Apps (#6854) — the assistant "Add from Remote Sites" dropdown lists them (labelled with the mcp.flowhub.com gateway) with the full OAuth login flow, chat-time resolution via build_flowhub_mcp_app_config(), and the connection's encrypted proxy now applies to the MCP Apps gateway path (#6861) so geo-blocked deployments need no direct egress; OpenStock parity for the Financial Planner toolkit (#6857, Proposal 051) — the new Finnhub provider (BYO-key with rotation, SWR cache, cached/realtime modes) plugged at the yfinance filter seam, three new Pro tools (watchlist_sync, market_overview_widget, plus the previously orphaned import_financial_planning_blueprint registered), price_alerts data_mode parity, an openstock-market-analyst assistant blueprint, and masked key inputs in Financial Planner settings; WP-CLI parity & hardening (#6852, Proposal 050) — the legacy dispatcher extracts into includes/cli with manage_options gating on every mutating subcommand, wp mcp-ai tool call <slug> with per-tool capability checks, new wp mcp-ai security + model commands, nine new Pro command trees (crm, incident, maintenance, schedule, workflow, vault, remote-site, communication, media-studio), assistant meta fidelity, and canonical mcp-ai namespaces with legacy aliases (docs/operations/wp-cli.md); the October 2026 model catalog refresh (#6863) — catalog v2026.10.03, 238 models, 18 providers, Z.AI joins, new GPT-6/Claude-5.5/Gemini-3.8 models, codex-line + Kimi k2 removals with migration entries, deprecations with sunset dates, and refreshed defaults. Fixed: Media Studio /ai/generate no longer 500s in fashion mode — transforms now pass the resolved Gemini image model through the registry gate, tool-rule validation failures return HTTP 400 with the error list, and the required_settings gate falls back to the credential resolver (#6853); Media Studio bumped 0.6.0 → 0.6.1 so deployed sites can verify the fix (#6858); schedules no longer trigger on create/save — metadata-only saves leave the cron event untouched, recurring schedules start one full interval from creation, re-enabling schedules one interval out (#6856), and the schedule edit modal no longer sends workflow_steps on non-workflow schedules (#6855); aspect_ratio "auto" now passes the validated Gemini image tools (#6859); undici 7.30.0 across 8 addon lockfiles (GHSA-w293-vg96-wgc3, #6850); the fleet pair joins the site_management preset and the coverage manifests (#6851). Tool count: ~349 base + ~1,312 Pro (~1,661 total; +2 base +3 Pro; live registry authoritative). Model catalog: v2026.10.03 (238 models; Z.AI joins — 18 providers). Stale build ZIPs removed: the 1.1.91 oOS set (6 files) + superseded media-studio and saas-controller addon ZIPs (5 files).

= 1.1.92 - October 2, 2026 =

Media Studio AI fashion production release. Added: the Media Studio addon gains a fashion-studio AI mode (0.1.0 → 0.6.0) — eight AI transforms (on-model, model-swap, face-swap, background, recolor, packshot, detail-repair, try-on) driven by Gemini via edit_gemini_image behind the D-1 consent gate and D-3 cost tripwires, a lazy-loaded fashion-studio SPA mode, forced disclosure watermarks on face outputs, and a metadata disclosure floor (#6839); Pro fashion identities + batch/review queue (mcp_ai_fashion_model + mcp_ai_fashion_job CPTs, approve/reject/reroll, WooCommerce + media collection export) and the fashion_studio Pro module (#6844); a marketplace output pipeline (amazon/woocommerce/social/web profiles); IPTC 2025.1 XMP + best-effort C2PA provenance; a sidecar-backed fashion video transform; eight new Pro tools (fashion_onmodel_generate, fashion_model_swap, fashion_background_generate, fashion_recolor, fashion_packshot, fashion_virtual_tryon, fashion_batch_job, fashion_identity_manage — self-gated on the Media Studio AI service); and the Workflow Builder fashion preset category (#6844). Fixed: provider-side image download failures — submit_document_prompt and every vision chat path now inline base64 data URLs fetched by the WordPress server instead of handing remote URLs to OpenAI/DeepSeek, with a new Inline Image Optimization toggle (Chat Client → Features, default on) that downscales oversized images to 2048px and re-encodes opaque PNGs as JPEG (#6846); research tools no longer fatal on array AI content from Gemini/OpenAI-compatible gateways (shared content-normalization trait) and research_project's JSON extraction is repaired; DeepSeek flattens array content blocks; create_post stops auto-applying noisy substring tags (word-boundary matching, single-word tags suggested only); vision tools resolve API keys through the merged settings + credential resolver (#6845); Pro tool coverage manifest regenerated (#6847). Tool count: ~347 base + ~1,309 Pro (~1,656 total; +8 Pro; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.90 build set (30 files).

= 1.1.91 - October 1, 2026 =

FlowHub MCP mode and MCP App OAuth discovery release. Added: a FlowHub Connection MCP mode (#6836) — FlowHub Remote Sites connections gain a flowhub_mode selector (api default | mcp); MCP mode designates the connection as the backend for the FlowHub toolkit MCP server, and MCP-triggered refresh/sync calls now inherit the connection's encrypted proxy (WP_MCP_AI_FlowHub_Connection_Helper::get_mcp_connection_id() resolves the first enabled MCP-mode connection and the toolkit MCP REST controller injects its ID only when the caller passes none — explicit connection_id always wins, and without an MCP-designated connection behavior is unchanged); the seam is generic via WP_MCP_AI_Toolkit_Server_Base::get_mcp_connection_id(). Fixed: MCP App OAuth discovery now walks the full MCP spec chain (#6835) — RFC 8414 metadata with §3.2 path insertion, RFC 9728 protected-resource metadata trying every authorization_servers entry, the 401 WWW-Authenticate probe, OIDC fallback, and WordPress REST fallback — with both-endpoints validation, per-attempt diagnostics surfaced in the failure alert (real cURL/DNS/TLS errors instead of the generic message), server-advertised default_scope honored, multi-challenge parsing, and a 10s per-probe cap; OAuth redirect allowlists for LinkedIn, QuickBooks, Mailjet, and Yahoo (#6831/#6832) — connect buttons no longer bounce to wp-admin via the wp_safe_redirect fallback; orchestration CCT reads now gate on the physical table (is_storage_ready: table + every required column) and the new WP_MCP_AI_Db_Output_Guard wraps the central tool dispatch so no surface can leak database error HTML into a JSON response (#6827); the Security tab's recent-events table and the compliance CSV exporter read the canonical event_type/ip_address keys (#6829); the orchestration dashboard no longer renders twice (#6830); rfdetr_catalog_search joins the ecommerce preset and the Pro coverage manifest is regenerated (#6828). Security: nodemailer ^10.0.9 in pro + media-worker (GHSA-g57g-f23g-4646) with the vendor bundle refreshed, and the fast-uri override floor raised to >=4.1.5 across four trees (GHSA-jvvf-x445-j334) — four Dependabot alerts each. Tool count: ~347 base + ~1,301 Pro (~1,648 total; unchanged; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.89 build set (30 files).

= 1.1.90 - September 30, 2026 =

RF-DETR cognition enhancement (Proposal 049). Added: the Roboflow Inference service (self-hosted Docker / Serverless Cloud API / dedicated deployments, one HTTP client across all three tiers) with fail-closed credential rules — serverless/dedicated require va_roboflow_api_key sent as the raw Authorization header, self-hosted loopback/private hosts work key-less over plain HTTP, and every endpoint URL passes the SSRF guard; the roboflow detection provider inside analyze_image_objects (RF-DETR boxes flow through the shared count normalizer — the detector owns the count); two new Pro tools — rfdetr_detect (task=detect|segment|keypoints: ranked boxes, instance-segmentation mask polygons, 17-COCO person keypoints) and rfdetr_catalog_search (fine-tuned catalog models with a per-model + dHash 5-minute transient cache); RF-DETR as rung 3c of the identify_image ladder (additional detections source, class-guarded, Base installs skip cleanly); Apache-2.0 aliases enabled by default with XL/2XL (PML 1.0) behind an admin consent toggle; and a Roboflow deployment guide (docs/operations/deployment/). Also in this release: Upwork MCP connections are now first-class MCP Apps references (#6823) — they appear in the assistant "Add from Remote Sites" dropdown with the full OAuth login flow, resolve at chat time via the encrypted central mcp_oauth store, and survive the post-login reload; the strict MCP assistant-scope toggle (#6819) — opt-in mcp_require_assistant_scope (default off) makes tools/list and tools/call fail closed with HTTP 403 when no assistant resolves; memory identity resolution + cross-agent access closure (#6815) — the eight memory tools resolve the caller's agent_id from the execution context, cross-agent access is gated behind manage_options (403), stored contexts gain a credential-pattern scan, and retrievals carry expiry signalling; the letterhead email template now renders Dear {{to_name}} with conditional blocks, and bundled template reads prefer the direct filesystem transport (#6816); js-yaml and webpack-dev-middleware advisories patched across all 13 package trees (#6817, 15 of 17 alerts; the AI SDK migration is tracked separately). Tool count: ~347 base + ~1,301 Pro (~1,648 total; +2 Pro; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.88 build set (30 files).

= 1.1.89 - September 29, 2026 =

Google Classroom ECA, Design System rename + email templates, and Upwork MCP mode release. Added: a Google Classroom integration for the ECA Pro Toolkit (Proposal 046, #6809) — a shared includes/google/ Classroom foundation mirroring the Calendar stack (restricted-scope discipline, REST v1 client with pagination/backoff/@MissingGrant handling, Pro Remote Sites credential resolution, Pub/Sub push receiver with shared-secret verification + weekly renewal) plus a google_classroom Remote Sites connection type and twelve new ECA tools (list_classroom_courses, sync_classroom_roster_to_students, sync_classroom_courses_to_ecas, link_classroom_course_to_eca, create_classroom_course, update_classroom_course, post_classroom_announcement, create_classroom_coursework, list_classroom_submissions, classroom_course_analytics, list_classroom_guardians, manage_classroom_push_watch) with a nightly jittered sync engine — everything off by default behind enable_eca_classroom_integration; the Design System addon rename + token-driven email module (#6810) — addons/crocoblock-ds becomes addons/nvoos-design-system (0.1.0 to 0.3.0, zero-breakage shims) with 5 built-in accessible email templates, a global wp_mail wrapper, WCAG/EMC audit gates, multipart plain-text pairing, opt-in WooCommerce rebrand, Paper Store mirror/import, and 8 admin-gated nds_* tools (generate/list/preview/audit/set-active/test-send/export/import) — plus two latent addon bugs fixed (double-prefixed CSS vars, broken integration autoloader); an Upwork MCP connection mode (#6804) — a third upwork_mode alongside api and web_search that talks to the official Upwork MCP gateway (mcp.upwork.com/mcp, 51 upwork__* tools) through a sessionful bridge (upwork__find_jobs/upwork__list_accounts) with org_uid resolution, real-handshake Test Connection, and OAuth login reusing the MCP Apps flow (connection_ref) with tokens in the encrypted central store. Fixed: vision attachments (#6805) — submit_document_prompt routes image MIME attachments through the input_image vision segment path, the DeepSeek client converts them to OpenAI-compatible image_url blocks for deepseek-flash with the wp_mcp_ai_deepseek_supports_vision filter gating the payload, and DeepSeek gains a vision lane; remote connections check access controls against canonical slugs (page/attachment) and rest_no_route 404s carry actionable guidance; EZuite enforces the requested item_code client-side and resolves product names across cached + live rows; the model catalog migration now rewrites per-provider model settings too; and the MCP App client caches the legacy-dialect handshake per server (24h per-URL hint) so strict 2025-era gateways skip the doomed server/discover probe — Upwork Test Connection ~24.9s to ~8.5s steady state (#6802). Security: all 38 CodeQL alerts closed (repo at 0 open — DOM XSS escaping, CSPRNG OAuth1 nonces, yfinance cleanup, #6807) and three dependency advisories patched (ip-address NAT64 SSRF, undici WebSocket DoS, multer orphaned writes, #6806). Tool count: ~347 base + ~1,299 Pro (~1,646 total; +12 Pro — the classroom tools; the 8 nds_* tools are addon-provided and not counted; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.87 build set (30 files).

= 1.1.88 - September 28, 2026 =

Decision-model orchestration and MCP Apps hardening release. Added: decision-model orchestration Phase A (Proposal 045, #6792) — the base WP_MCP_AI_Verification_Cascade implements the TypeSafe SDE-cascade pattern (per-field noul battery, max aggregation, single-rung escalation behind a filterable threshold, injectable decision client) plus a new wp_mcp_ai_execution_depth_confidence filter seam, Pro gains the opt-in enable_jev_tier_routing tier-routing signal ((2 - complexity)/2 confidence with a neutral fallback) and the enable_jev_citation_escalation citation cascade wired into research_eca / generate_research_report — fail-open everywhere, off by default, Jev never sees more than the first user message; the MCP Apps OAuth hardening wave for Upwork (#6794/#6795/#6798) — loopback-only redirect URIs supported via a manual paste-back flow (new POST mcp-ai/v1/mcp-apps/oauth/complete endpoint, 10-minute state TTL, JSON-first with form-encoded retry on 415), client_id sent in token-exchange/refresh bodies, and inline MCP App secrets plus Remote Sites verify_token/verification_token now encrypted at rest (AES-256-CBC) with persisted OAuth refresh rotation and mcp_oauth_refresh activity events. Security: toolkit MCP servers are now gated on per-assistant grants (deny-by-default, #6796) — assistant-scoped calls to non-granted servers return -32601, initialize/ping stay open, and the toolkitServers handshake always reflects the exact grant list. Fixed: strict 2025-era gateways that reject the server/discover probe with a bare HTTP 400 now fall back to the legacy initialize handshake without the 2026-only headers (#6799); SSE-answering gateways no longer fail tool enumeration with invalid JSON — the client parses event-stream responses from the message event (#6800); Upwork job links are canonicalised to the /jobs/<slug>_~<jobId>/ marketplace form (the #6790 /freelance-jobs/apply/ form still produced wrong links, #6793), with login-walled SPA surfaces filtered and tracking query strings dropped; the PayHere + Flowhub tools no longer fatal when a client file is missing — guarded requires with graceful self-reporting (#6801). Sub-projects: SaaS Controller 0.1.0 to 0.3.0 — 0.2.0 ships the production NV oOS Cloud worker (byte-identical port from cloud-worker) plus the repaired lint stack, 0.3.0 (Phase 12) folds Worker secrets + D1 schema into the Plan/Apply flow so the whole cloud deployment runs from WP-Admin (#6791/#6797); the mcp-wordpress gateway bumps express to 4.22.3 closing four Dependabot alerts (#6787). Tool count: ~347 base + ~1,287 Pro (~1,634 total; unchanged; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.86 build set (30 files).

= 1.1.87 - September 27, 2026 =

Parity suite, image identification, and outbound booking release. Added: a 30-tool mcp-wordpress parity suite ported from the MIT upstream into the base plugin (#6777) — comment CRUD (list/get/create/update/delete_comments), user CRUD (list/create/update/delete_users), content/media/terms (get_post_revisions, get_term, delete_term, get_media, upload_media, update_media, delete_media), site settings + application passwords (get/update_site_settings allowlist-only, list/create/delete_application_passwords with log masking), and a 9-tool SEO toolkit (seo_analyze_content, seo_generate_schema, seo_validate_schema, seo_bulk_update_metadata, seo_site_audit, seo_test_integration, seo_get_live_data, seo_track_serp, seo_keyword_research) with capability checks, multisite guards, the chat-client restriction trait on sensitive write tools, and new comment_id/user_id/attachment_id ID-handoff contracts; a non-LLM image identification ladder (Proposal 043, #6780/#6785) — identify_image orchestrates metadata → perceptual-hash media lookup → classic Cloud Vision detection → deterministic layout description → optional reverse-image web search without ever calling a vision LLM, with five new base tools (identify_image, get_image_metadata, find_similar_media, detect_image_content, describe_image_layout) joining the Media Generation preset and two new Pro tools (ocr_image_classic tesseract-only OCR, search_similar_images Bing Visual Search / SerpApi Google Lens) on a shared WP_MCP_AI_Cloud_Vision_Client; every external rung is key-gated and fails closed (skipped, never an HTTP request without credentials; SSRF-guarded); an outbound appointment booking Pro toolkit (Proposal 044, #6786) gated by enable_outbound_booking_toolkit — ICP list building, hourly sequence engine with send windows/daily caps/consent attestation, email + LinkedIn/Instagram DM channels behind a human approval board, the mcp_ai_oa_angle CPT angle bank with A/B tests, booking links + shortcode + rate-limited honeypotted consent-gated public booking endpoint, and three new Pro tools (outbound_get_pipeline_stats, outbound_import_leads, outbound_manage_angle); and the mcp-wordpress gateway addon (#6778) — an auth-gated Streamable HTTP MCP server for Cloudways Velocity (timing-safe X-MCP-Token auth, 1 MB body cap, deny-wins tool policy, subtree-split deploy to the nvoos-mcp-wordpress mirror). Fixed: the per-session tool-token budget is now visible — blocked-session messages report session state and point at the real reset path, the dormant 75% wp_mcp_ai_session_limit_approaching hook is wired to a one-shot warning on the next chat turn via the new wp_mcp_ai_chat_messages filter, and the Token Manager reset semantics are documented (#6776); the "N users have been restricted" admin notice no longer over-counts (one entry per user, distinct-user counting) and no longer lingers after restrictions are lifted (render-time sweep + lift pruning, Pro command-center banner fixed too, #6779). Changed: update_pro_schedule now edits workflow steps in place and search_upwork_jobs gains exclude_keywords, an all sentinel, quoted-OR skills, tier/budget parsing, and criteria echoing, with a byte-identical CG Pro port (#6784). Docs & skills: the two untracked Elementor bundled skills are committed (75 base bundled skills now genuinely tracked), proposals 043/044 ship, the new .context/image-identification.md lands, and the design-pro-schedule-manager + design-crm coding-time skills document the new surfaces. Sub-projects: content-graph explorer motion/UX polish + remote-source driver fixes on its own track (1.0.8 unchanged). Tool count: ~347 base + ~1,287 Pro (~1,634 total; +35 base +5 Pro; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.85 build set (30 files).

= 1.1.86 - September 25, 2026 =

MCP Apps as a Remote Sites connection type, Higgsfield media provider, log filters, and delivery-template release. Added: a new mcp_server Remote Sites connection type (Proposal 041, #6761) with AES-256-CBC encrypted central credentials, a real JSON-RPC handshake Test Connection, tool discovery with persisted snapshots, restricted-host enforcement, and auth mapping for Elementor application passwords (basic_auth/application_password to MCP basic, custom_header to header, bearer, oauth); per-assistant connection_ref reference mode resolves credentials decrypt-on-use at chat time (never written back to post meta), missing refs skip with error-status snapshots, and imported bundles with missing refs are auto-disabled with a warning; assistant export/import now redacts MCP App token/oauth_data by default (opt-out filters) and reference entries survive import as non-secret pointers; the metabox gains "Add from Remote Sites" reference rows and read-only "Managed in Remote Sites" rows. Four new base tools (#6772): generate_higgsfield_video (five verified models behind one model parameter), generate_higgsfield_image (SOUL V2 + SOUL Cinema), check_higgsfield_request, and cancel_higgsfield_request, backed by the shared WP_MCP_AI_Higgsfield_Client (two-part Key ID:SECRET auth, submit/status/cancel lifecycle, backoff+jitter polling, immediate download); Higgsfield provider settings section with a settings-env-constants credential chain. get_system_logs gains optional since/levels/search filters over the structured buffers and file logs with a filters summary and filtered_out counts (#6768). Scheduled result digests gain a new action_items delivery template and smarter summary excerpts that prefer the response's own distillation section instead of blind 80-word trims (#6773). Fixed: get_environment_status always-on "no assistants published" warning + dead default-assistant warning branch (envelope-key mismatch, base + CG port) and a new plugin.default_provider_model field resolving the effective per-provider model, with DeepSeek added to the provider warning maps (#6767); tool-execution costs now reach the final response label via a top-level cost envelope on both the agentic loop and SSE streaming, with matching client-side badges on tool bubbles (#6771). Docs & skills: proposals 041/042, remote-sites feature docs, tool-status +4, and the new design-elementor-mcp-connection coding-time skill (59 to 60 coding-time skills). Tool count: ~312 base + ~1,282 Pro (~1,594 total; +4 base Higgsfield; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.84 wp.org package set (6 files).

= 1.1.85 - September 24, 2026 =

MCP Apps connection and exposure release. Added: the MCP Apps metabox gains per-row Test Connection / Discover Tools buttons with inline results (negotiated protocol, handshake type, server info, session state, latency, live tool count, verbatim errors), a persisted per-app status badge + tool-count chip, and a Test All button; basic auth is supported end-to-end (raw user:pass auto-encoded or pre-encoded base64) with token masking — stored credentials are never echoed into the metabox HTML and empty values mean keep (#6753); the client records the negotiated protocol version and advertises it on post-initialize requests, suppressing the 2026-only _meta envelope once a legacy session is established, so sessionful servers stop rejecting tools/list with "Unsupported protocol version" (#6754); a new wp_mcp_ai_chat_effective_tools filter seam exposes MCP App bridge tools (mcp_app_<label>_<tool>) to the chat payload after attention filtering and before capability checks, so assistants with enabled MCP Apps can finally call the bridged tools (#6755); same-site MCP endpoints now dispatch in-process via rest_do_request() — no outbound socket, no TLS handshake, no second PHP-FPM worker — ending the self-request TLS deadlock, with outbound HTTP kept for remote hosts, unregistered routes, and the disable filter (#6756); the in-process bridge re-applies rest_post_dispatch so response-side session headers reach the client (#6757); the seam carries the resolved assistant ID across handle_tools_list(), handle_tool_request(), execute_tool_call_internal(), and the list_mcp_tools catalogue, with rest_pre_dispatch registration, a 60-second negative discovery cache, and save-time cache invalidation (#6758). The Security Center gains an MCP App Allowed Hosts textarea (constant hard override, then filter + saved setting merged, #6753). Fixed: Docs Hub 0.5.1 — the addon went local-first by default (uploads docs source, zero remote calls) with the GitHub importer as an explicit opt-in service in 0.5.0, is_path_safe() symlink-escape hardening, and a slug-named uploads folder with a one-time non-destructive migration of the legacy uploads/docs path (0 blocking Plugin Check errors, #6749/#6750/#6759). Docs: README TOC anchors fixed and the anchor validator repaired to GitHub's real rules with CI enforcement (#6751); the README release history was consolidated into a single 12-release section plus a complete Previous Releases table (4,423 to 3,301 lines, #6752). Tool count: ~308 base + ~1,282 Pro (~1,590 total; unchanged — the bridge slugs are dynamic chat-time registrations; live registry authoritative). Model catalog: v2026.09.22 (unchanged). Stale build ZIPs removed: the 1.1.83 set (30 files) + the superseded docs-hub 0.4.7/0.5.0 ZIPs.

= 1.1.84 - September 22, 2026 =

TypeSafe Jev enhancement release. Added: the Jev decision stack lands its plan-040 fidelity fixes — noul criteria and structured EntryType fields with a recursive two-gate sanitisation walk, bounded 429/5xx retries honouring retry-after shared by the native client and the OpenRouter decisions bridge (4xx/transport errors never retried), an opt-in advisory decision cache with zeroed usage on hits, a typesafe_endpoint override, the jev-preview alias, and typesafe_decide gains min_confidence, composite-scoring weights, advisory token warnings, and prompt_tokens/completion_tokens usage aliases (#6747); the new base tool typesafe_guardrail batches one noul question per hazard category into advisory pass/review/block verdicts, alongside a new bundled skill mcp-ai-wpoos-jev-decisions; Pro gains an opt-in fail-open guest-chat Jev guardrail on the Layer I pre-chat filter, citation checking for generate_research_report/research_eca (advisory citation_checks), and three new manage_options-gated tools — typesafe_rerank (batched re-ranking with a keep-minimum floor), typesafe_eval (labeled-example accuracy report), and typesafe_skill_select (two-stage rank + re-check) (#6747). Fixed: typesafe_decide's declared capability now matches its enforced manage_options gate (metadata-only; no runtime change, #6745). Docs: proposal + implementation plan 040 ship with the wave (#6746). Tool count: ~308 base + ~1,282 Pro (~1,590 total; +1 base +3 Pro; live registry authoritative). Model catalog: v2026.09.22 (+1 jev-preview entry).

= 1.1.83 - September 21, 2026 =

Tool guidance, Jev decisions, Pro bootstrap hardening, and Upwork-workflow release. Added: every base+Pro tool class now carries model-facing usage guidance — a new usage-guidance interface (when_to_use / when_not_to_use / related_tools / notes) assembles a compact [Usage] suffix on the model-facing payload, legacy-format classes opt in through the legacy tool wrapper, and the Phase 2 sweep completes the full base+pro tree (1,584/1,584 files clean at the enforced severity-5 guidance sniff, so new tool classes without guidance surface on PRs; the post-window close-out adds the last three webchat tools and the CG Pro member mirrors, #6740); an opt-in adaptive tool cap (per-site option plus a per-assistant three-state override) sizes the tools sent per model context window; list_mcp_tools gains tool_slug and include_schemas for lazy schema loading; the TypeSafe Jev "System One" decision provider joins as a first-class decision provider (typed choice/score/noul decisions in 70-500 ms; new base tool typesafe_decide with the canonical envelope and an adversarial-state caveat, OpenRouter decisions bridge, TypeSafe settings subtab, Pro cascade routing via the Jev classifier and an opt-in research source filter, #6728); "The Assistant Builder" meta-assistant seeds on activation and designs/builds/verifies other assistants (default roster now 7, #6727); ID-handoff data contracts now annotate every ID-bearing tool family (post, cron, term, assistant, vector store, batch, Pro schedule, toolkit_cpt, medical record, plan, calendar, WPCode, session, member, webchat room) with produces/consumes handoffs, enforced by permanent manifest-driven honesty and round-trip test suites (#6729-#6739); a Pro bootstrap incomplete-install guard keeps the site running on the base plugin when a partial Pro deploy leaves required files missing (admin notice instead of a site-wide fatal); send_telegram_message auto-chunks messages over 4,096 characters (paragraph, line, then hard splits; parse_mode dropped on hard splits; chunk=false restores legacy single-send). Fixed: the Usage Monitor sub-tab settings save is no longer a silent no-op (the dashboard save handler now applies the monitor bridge filter, #6726); Upwork job search now honors web_search-mode and API credential gates (no more missing-refresh-token failures on scheduled discovery scans), drops category landing pages, extracts budget/job type/recency from search snippets, always runs a second broad pass when the first is thin, and gains sort/location arguments; workflow result deliveries now carry the full result set (50-item cap instead of 5, filterable) with per-item URLs, budget, contract type, and recency, rendered as a single properly numbered list; workflow full deliveries render steps as a compact execution log instead of raw flattened payloads; the literal connection_id "settings" now resolves to the settings-based credential fallback across the Pro Gmail tools, the Drive client, and the base search_gmail tool; load_skill and OKF bundle errors append the available assignments/bundles for self-correction; five webchat tools no longer hit a latent fatal on their unavailable branch (log_activity is now log_event, #6738) and get_webchat_messages SQL prepare warnings are fixed at the root (#6740); the Playground Ollama demo seed sets pretty permalinks so the landing page no longer 404s on fresh installs, and the local npx run is now the documented primary test path; npm advisories closed (adm-zip 0.6.1, js-yaml 4.3.2, colord 2.10.0). Changed: five regulatory tools migrate to the canonical WP_Error envelope; format_code_prettier failure returns migrate to the canonical envelope. Tool count: ~307 base + ~1,279 Pro (~1,586 total; +1 base — typesafe_decide; live registry authoritative). Stale build ZIPs removed: the 1.1.81 set (30 files), then the 1.1.82 set (30 files) after the 1.1.83 wp.org packages rebuilt.

= 1.1.82 - September 18, 2026 =

Playground demos, Pro SPA, and hardening release. Added: two one-click WordPress Playground demo blueprints — the Content Graph demo seeds a fictional sci-fi universe (26 posts, 5 pages, 3 true orphans) and builds the graph deterministically via the public initial_build hook, and the NV oOS Complete demo boots the Complete bundle against the user's local Ollama (pre-wired provider, the Oma assistant, and an Ollama Test Lab page with the status banner plus embedded Pro SPA chat); the Ollama blueprint generator now auto-discovers the newest Complete bundle ZIP instead of a hardcoded pin, and the build-assets workflow regenerates the blueprint with every build; a Demo NV oOS Complete button joins the README badge row; and a new end-user Playground walkthrough (docs/user-guides/playground-demo.md) covers Ollama setup, what to expect, and troubleshooting. Added: a new coding-time skill (mcp-ai-wpoos-playground-demos, the 59th) and the updates skill gains the PR deferred-item sweep track. Fixed: the [ollama_status] banner frozen by wptexturize (checker JS is now footer-enqueued instead of an inline script inside the_content); the embedded Pro SPA no longer overrides the assistant's real model with a hardcoded gpt-4o (the model store seeds from assistant config); token-tracking table creation is hardened for SQLite-backed environments (verify-then-version, hourly retry backoff, quiet failure, graceful reads — no more per-request database error dumps); schedule result delivery no longer duplicates the summary or leaks assistant_id/is_agentic metadata into reports; and the assistant portability coverage guards are repaired. Added (Pro): [nvoos_pro_spa cron_monitor="0"] no-ops the blocking SSE cron-status stream and REST poll for constrained hosts. Sub-projects: Docs Hub 0.4.7 (third wp.org reviewer pass — invalid PHP header removed, rebuild cron moved to init, deactivation cleanup, third-party library + external services disclosures, 0 blocking Plugin Check errors). Tool count: ~306 base + ~1,279 Pro (~1,585 total; unchanged; live registry authoritative). Stale build ZIPs removed: the 1.1.80 set (30 files) + the superseded docs-hub 0.4.6 ZIP.

= 1.1.81 - September 17, 2026 =

Shopify UCP, FlowHub, CRM, and financial-resilience release. Added: Shopify tools are now UCP catalog mode-aware (storefront/global connections drive live search/lookup/get_product queries with buyer context, cursor passthrough, and per-mode clamps; admin-only tools refuse catalog connections with an actionable hint; shopify_catalog is the unified live catalog tool; remote_shopify_connection validates UCP modes via the tools/list handshake) and every product-returning path ships the product image (images[] URLs plus a chat-rendered markdown card, 10-card cap on lists); FlowHub tools resolve credentials from Remote Sites connections via a shared resolver chain (explicit connection_id, toolkit settings, sync connections, first enabled connection); five new Pro CRM tools adopt JobNavigator mechanics (bulk_move_deal_stages, record_crm_reply, get_crm_handover, get_pipeline_digest, create_tracked_link) with deal stage history, lead dedup + canonical companies, reply signals, and won-deal lead release; a Gmail reply poller classifies inbound replies on cron with optional stage advancement and ships a pipeline-digest scheduling recipe; eight new Pro financial tools (market_screener, macro_data_fetcher, economic/earnings calendar fetchers, options_chain_fetcher, crypto_market_data, portfolio_transaction_log, price_alerts) add provider fallback chains, stale-while-revalidate caching, keyless auth, technical indicators, a portfolio ledger, and price alerts; and the Result Delivery email field accepts comma/semicolon/whitespace-separated recipient lists (sanitized, deduped, fanned out via Nodemailer and wp_mail). Fixed: live FlowHub requests honor the Remote Sites connection proxy. Ports: all Shopify/CRM/financial changes land byte-identical in nvoos-content-graph-pro. Tool count: ~306 base + ~1,279 Pro (~1,585 total; +13 Pro; live registry authoritative). Stale build ZIPs removed: the 1.1.79 set (30 files) + superseded docs-hub 0.4.3/0.4.4/0.4.5 ZIPs.

= 1.1.80 - September 15, 2026 =

Portability, Shopify catalog, and security-operations release. Added: assistant export/import across all surfaces (WP-CLI, REST /mcp-ai/v1/assistants/export|import, admin row/bulk actions + Import/Export page, and 3 new base tools — export_assistant, import_assistant, duplicate_assistant — plus a Pro export_assistant_blueprint tool) with credential hashes never exported and stripped from imports; a Security Center Usage Monitor sub-tab with the violation triage log, editable monitor config, and REST clear endpoints; keyless Shopify Storefront and Global Catalog UCP connection modes replacing the deprecated REST Catalog API (public /ucp/agent-profile route, CCT sync rejected per UCP guidelines); and WhatsApp webhook self-tests on the Remote Sites edit form. Fixed: WP-CLI provider list and chat no longer fatal on PHP 8+ and `--stream` now streams token-by-token; Shopify Catalog 401s (token capped at 60 minutes, scope validation, 401 purge-and-retry) and the JetEngine sync gate (System Status and the gate now share one check); unrelated settings saves no longer silently disable the security monitor, malformed patterns are dropped/skipped instead of warning; and the OKF editor keeps its bundle/concept context on save. Tool count: ~306 base + ~1,266 Pro (~1,572 total; live registry authoritative). Stale 1.1.78 build ZIPs removed (30 files).

= 1.1.79 - September 13, 2026 =

Security, checkout, and sub-project release. Fixed: the imaging study-deletion paths are hardened against symlink traversal (links are removed as links and never followed, every entry is realpath-verified against the storage root, and blocked removals are audit-logged), Content Graph checkout no longer fails for non-EU buyers (Stripe Payment Element billing-address requirement) and already-licensed sites can no longer be charged twice (the purchase modal shows the recorded license instead of a payment form), and the vendor checkout API fixes the statement-descriptor rejection that was failing every live session and repairs product/price creation after switching Stripe accounts. Added: the vendor checkout API now emails buyers their license key once per license from both issuance paths. Docs Hub bumps 0.4.5 to 0.4.6 for its wp.org re-upload, and Content Graph ships 1.0.8 with the checkout fixes. Tool count unchanged: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative). Stale 1.1.77 build ZIPs removed.

= 1.1.78 - September 12, 2026 =

Slash-command, DeepSeek, checkout-hardening, and legal-consolidation release. Changed: the slash-command layer is reworked as declarative tool wrappers (the ~76 "implementation coming soon" placeholders are purged and 36 commands across 15 toolkits now map to verified real tool slugs; execution delegates to the tool registry through a new tool adapter so capability gates, validation, and sanitisation live in the tool layer, and a new prompts bridge exposes every command as an MCP prompt template (`slash.*` via prompts/list and prompts/get) wired into the per-toolkit MCP servers; all 19 built-in orchestrator workflows now chain registered, tool-backed commands). Added: DeepSeek V4 Pro support is restored across all tracks (DeepSeek's changelog confirms V4 Pro continues past September 14 — the model is active again at $0.66/$1.98 off-peak with the migration map left unmapped; the Content Graph AI mirror catches up to catalog v2026.09.10 and its stale V4 Pro pricing is corrected; lib/core mirrors align). Fixed: Content Graph assets are now cache-busted by file mtime (the 1.0.7 purchase-modal hotfix had stayed invisible behind a year-long cache), the purchase modal syncs its price from the vendor session with a new $34.99 fallback default, the checkout modal is restyled, and Docs Hub bumps to 0.4.4 fixing every wp.org review finding (search context-source filtering for non-managers, source-code disclosure section, symlink-safe deletion, staging-transient isolation, sitemap slug-leak fix, notice scoping). Docs: the Terms of Service consolidate site and product terms, api-licenses aligns with the new legal set, the two-entity seller model lands (NV Digital Unlocked LLC sells the Products and operates the marketplace; NV Digital Solutions develops and supports), and Content Graph 1.0.7 ships with its wp.org 18-point sign-off. Stale 1.1.76 build ZIPs removed (30 files). Tool count unchanged: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative).

= 1.1.77 - September 11, 2026 =

Model-refresh, base+pro, and checkout-launch release. Added: the DeepSeek catalog refreshes to V4.1 Flash (new deepseek-flash with vision; V4 Flash and V4 Flash Vision Exp retired; V4 Pro deprecated with a 2026-09-14 sunset and deepseek-flash fallback — the migration map rewrites all six legacy DeepSeek ids) and the cost calculator gains peak/off-peak pricing (DeepSeek's Mon-Fri 01:00-04:00 + 06:00-10:00 UTC schedule; legacy calculate_cost stays time-independent); a new featured Knowledge Graph Companion onboarding preset ships (listed first, pre-checked when the standalone Content Graph plugin, Graphify addon, or any graph memory-bridge retriever is detected — saved selections win; 20 graph-aware base tools plus all 14 graphify tools when Graphify is enabled); a new base+pro PHPUnit regression matrix (15 contract tests, dedicated CI job, composer run test:basepro) pins the gating contracts. Fixed: Pro toolkits silently failed to load in base+pro installs (load gates treated the base constant as "no Pro" even with the Pro addon active — all 21 toolkit init gates, the module registry, Telegram Mini App media listing, AI CPT management, site templates, embedded webchat, and ~550 Pro tool availability gates now use the Regulatory Registration escape pattern); the Pro addon no longer fatals under WP-CLI when activated before the base plugin (CLI loader defers to plugins_loaded, undefined WP_MCP_AI_PATH guarded); and the agent-memory CCT phantom slug is fixed (Graphify bridge and Pro memory retention read the canonical ai_agent_memories table instead of a table nothing registers, with a legacy-table fallback — dormancy sweeps, per-user caps, expiry pruning, and Memory Health stats all start working). Security: sharp 0.35.4, nodemailer 9.1.1, joi 18.2.8, and postcss-selector-parser 6.1.3/7.1.6 bumps clear open Dependabot alerts. The NV oOS Complete checkout launch series completes: Checkout API bumps 0.1.0 to 0.1.1 (settings-form redirect fixed, Stripe connection test, public GET /health, Stripe boolean serialization fixed so PaymentIntents succeed, and a 424/502 error contract that surfaces Stripe rejections in the purchase modal instead of redirecting) and Content Graph bumps 1.0.6 to 1.0.7 (JetEngine CCT source selection with per-CCT status notes, trust/value/post-purchase modal content with 1-year updates, health diagnostics, and the Stripe element and release-tag URL fixes). The ecosystem Wave G continues in nvoos-content-graph-pro (still v1.0.0): law-firm, cre-debt, quiz, eca, and chat-channels toolkits complete, and the places data layer lands. Stale 1.1.75 build ZIPs removed (30 files). Tool count unchanged: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative).

= 1.1.76 - September 10, 2026 =

Scheduled-delivery, checkout-launch, and ecosystem-port release. Added: chat channels now support the full result-delivery template (complete summary, substantive response, and envelope data — mirroring email) plus a per-channel format setting with per-channel allowlists (Telegram html/markdown/markdown_v2/plain; WhatsApp/Slack/Discord/Teams markdown/plain; Messenger/Google Chat plain) — Telegram delivery routes through send_telegram_message directly so the Bot API parse_mode works, with the cron capability waiver extended to that tool for the internal delivery context only, MarkdownV2 reserved-character escaping, and a new log event when require_mention drops a group message. The Comic Creation toolkit's enable toggle is now registered in the Tools settings, Pro Features subtab, memory estimator, and WP-CLI toolkit maps (the toolkit's 12 tools shipped previously). The NV oOS Complete checkout launch series completes: required ToS/refund consent and buyer email at purchase (receipt_email, stored fill-once on the license), EU country selector with required billing-address block (buyer_country column), Stripe Product/Price creation with product metadata and statement descriptor, manual install promoted to the primary path, and the full commercial legal document set (privacy policy, acceptable-use policy, clickwrap guide, compliance checklist) plus updated Terms of Service. Fixed: full delivery templates no longer print the assistant summary twice (response_starts_with_summary skips the derived header when the response already opens with it), and profession playbook syncs no longer delete and recreate attachments every second (the Generated timestamp is stripped before content hashing). Security: nine Dependabot alerts closed (tiptap, multer, csv-parse, react-router-dom), the SVGO XSS bypass (CVE-2026-84370) patched to svgo >=4.1.0 across media-worker, pro, and saas-controller, and svgo/hono/vitest raised to patched versions repo-wide with the schedule-anything-spa build unblocked. The docs-hub wp.org ZIP no longer ships dev Markdown files (packaging tri-sync, ZIP rebuilt). The ecosystem Wave F2 continues in nvoos-content-graph-pro (still v1.0.0): site-creator (33 tools), document-generation, regulatory-registration, healthcare (nine batches through interop/OpenMed), and law-firm toolkits complete, plus image-production, comic-creation, dj-management, ai-tool-builder, architect-agent, and architectural-design slices. New coding-time skill mcp-ai-wpoos-ecosystem-port (skills 55 to 56). Stale 1.1.74 build ZIPs removed (30 files). Tool count unchanged: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative).

= 1.1.75 - September 9, 2026 =

Scheduled-delivery and ecosystem-port release. Fixed: assistant-run schedules with Telegram broadcast crashed with a TypeError because inline credentials were stored as a JSON string and passed to the array-typed broadcast tool — credentials are now normalized and validated end-to-end (malformed values fail gracefully per channel, and already-saved broken schedules repair without a re-save); scheduled delivery to Telegram failed with "no valid credentials" even though interactive chat worked — the pipeline now falls back to the first enabled Remote Sites connection of the channel type (preferring the assistant-assigned one), waives the broadcast capability gate for cron delivery (internal context only), and create/update_pro_schedule plus the schedules REST endpoint now accept result_delivery instead of silently dropping it, with diagnostics that never carry secrets. Added: the standalone Content Graph plugin gains a full memory bridge (base and ecosystem memories projected into the graph with advisory degradation) behind a new wake_up_context graph-retriever filter seam, and its checkout now sells the NV oOS Complete bundle (base + Pro) with a conflict guard — nvoos-content-graph bumps 1.0.4 to 1.0.6. The ecosystem Wave F2 continues in nvoos-content-graph-pro (still v1.0.0): the financial-planning toolkit port completes (16 tools + admin slice), the social-media toolkit port completes (32 tools + settings page), and all 33 MCP toolkit servers land standalone, plus remote-sites, video-production, analytics, multilingual, cloudways, dj-management, and image-production slices. Stale 1.1.73 build ZIPs and the superseded content-graph 1.0.4 ZIPs removed. Tool count unchanged: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative).

= 1.1.74 - September 8, 2026 =

Calendar, scheduling, and ecosystem-port release. Fixed: every date-filtered Google Calendar query failed with a 400 because query values were built unencoded (the + in RFC3339 timestamps was decoded as a space) — all calendar query values are now percent-encoded, fixing every tool on the shared client, and calendar.freebusy joins the Standard scope profile so availability checks work on a normal connection (new OAuth grants only). Added: Result Delivery emails now render assistant Markdown digests as HTML — a new Markdown converter (escaped + wp_kses allowlisted + protocol-allowlisted links, so raw assistant HTML can never reach the email body) powers a per-channel email format setting (both/html/markdown, default both with zero migration); the Pro Schedule Manager edit modal can now display and update the assistant prompt for assistant_run schedules (merged config, create-path validation), and update_pro_schedule accepts assistant_config via MCP. The Content Graph ecosystem Wave F2 continues: the Project Management toolkit port completes (data layer through research/settings pages) and the calendar-booking toolkit port completes (data layer through the calendar admin slice) in nvoos-content-graph-pro (still v1.0.0). Test/CI: the perf-suite MCP-abilities CI failure is fixed process-wide in tests/bootstrap.php, and nvoos-content-graph-pro is excluded from the root WPCS gate (it lints under its own standard). Stale 1.1.72 build ZIPs removed. Tool count unchanged: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative).

= 1.1.73 - September 8, 2026 =

WooCommerce tool-upgrade and ecosystem-port release. bulk_update_products gains variable-parent scope expansion: a new scope argument (all by default) expands price/stock fields from variable parents to their variations and grouped parents to their children via the shared Woo price/qty updater trait, re-syncs variable parents, and reports targets per input ID (scope=product keeps the legacy exact-ID behavior); status/featured/category/tag updates always apply to the selected product. update_woo_product_qty gains a notify flag (default true) that suppresses the low-stock/no-stock notification emails for a single write without touching the woocommerce_low_stock/no_stock actions. Fixed: the async job queue table bootstrap — the class was never loaded in time to create its table, so the Load Guard queried a missing table on every REST dispatch (SQL-error flood); the class now boots properly, activation creates the table, and queue stats fail soft on a missing table. The Comic Reader addon jumps 0.2.0 to 0.5.0 with a Komga-parity upgrade (archive validation, Range serving, vertical/webtoon modes, ComicInfo.xml RTL detection, per-user progress, settings page). The Content Graph ecosystem completes Wave F2: the new nvoos-content-graph-pro standalone addon (v1.0.0) ports the Pro CRM and e-commerce surface byte-identical (43 e-commerce tools), and Docs Hub 0.4.3 completes wp.org submission prep. New mcp-ai-wpoos-wporg-submission coding-time skill (skills now 55). Stale comic-reader 0.2.0 and docs-hub 0.4.2 build ZIPs removed. Tool count unchanged: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative).

= 1.1.72 - September 7, 2026 =

E-commerce and ecosystem-port release. Two new Pro tools give agents direct WooCommerce price and stock control: update_woo_product_price (regular and sale price) and update_woo_product_qty (stock quantity with stock management), both all-product-type-aware and sharing a new Woo price/qty updater trait that bulk_update_products also uses. Fixed: scheduled EZuite and FlowHub inventory syncs now deliver their assigned connection ID (the scheduled action was dropping it, failing with "No EZuite connection ID provided"); "Update Pro Now" verifies Pro vendor integrity before and after updating, so an incomplete package can no longer white-screen the site; the container's tool_registry binding now always resolves the live tool-registry singleton (stale cached binding broke the transcript-mining job). Security: browserslist and qs bumped to patched versions across all seven package-lock files (12 Dependabot alerts). The OpenAI image model default now reads gpt-image-2 across all three settings layers. The Content Graph ecosystem completes its engine waves: Content Graph AI executes the base tool inventory standalone (Wave D8) and gains the shadow engine, markup, Paper Store, OKF, crawler, and OOS-bridge ports (Wave E6); the platform addon closes Waves E2/E3/E5/E1/E4 plus the E-UI-1/2/3 admin screen ports; the standalone Content Graph plugin was hardened for wp.org resubmission. Stale 1.1.70 and 1.1.71 build ZIPs removed. Tool count: ~303 base + ~1,265 Pro (~1,568 total; live registry authoritative).

= 1.1.71 - September 5, 2026 =

Rate-limit, model-catalog, and ecosystem release. Admins can now lift REST rate-limit blocks from the Command Center: the general request limiter uses fixed-window accounting (retry_after reports the true remaining time instead of a sliding full window; legacy transients normalize on read) and fires a new wp_mcp_ai_rest_request_rate_limit_exceeded action that flags the restriction registry, so blocked users appear in the Restrictions tab and Token Manager with the existing Lift button — lifting also clears the request window, and guest (IP-keyed) blocks expire on their own. The wake_up_context tool now enforces wing/room scope exclusions (Graphify graph anchors could leak cross-wing memories into a wing-scoped block). The checkout-api addon joins the standard build and test pipeline (nvoos-checkout-api ZIP in the addon build + its 6 suites in the main PHPUnit gate) and its token/crypto classes derive salts from wp_salt() instead of reading AUTH_KEY/SECURE_AUTH_KEY directly (a latent fatal on installs without salt constants). The Settings → Connectors links now point at the real core Connectors screen (options-connectors.php). September 2026 model catalog refresh: 228 models (gpt-5.6 family, gpt-6-astra preview, gpt-image-2, claude-opus-5, gemini-3.6/3.7/3.8-flash, kimi-k3, kimi-k2.7-code), retired DeepSeek chat/reasoner/coder plus gemini-3.1-flash and imagen-4 IDs with migration-map successors, pricing drift fixes (DeepSeek v4-flash input was 10x too low, Claude Opus inputs $15 → $5), and new defaults (default Gemini model gemini-3.6-flash, OpenAI image model gpt-image-2, Kimi default kimi-k3). The standalone Content Graph plugin ships its 1.0.4 visual experience system (theme engine, appearance tab, SVG type glyphs, legend/minimap/keyboard explorer chrome, edges REST route, export, WCAG-checked palettes, checkout fallback); Content Graph AI gains the assistant-builder block set and the settings shell; the Content Graph AI Platform completes the Wave E2 queue layer (async job queue, queue manager, job queue manager, dead-letter queue). New mcp-ai-wpoos-updates coding-time skill — coding-time agent skills are now 54. Stale 1.1.68 and 1.1.69 build ZIPs removed. Tool count unchanged: ~303 base + ~1,263 Pro (~1,566 total; live registry authoritative).

= 1.1.70 - September 5, 2026 =

Host-hardening and test-suite stability release. Pro admin pages and the OCR service no longer fatal on hosts that disable exec (new exec-first / Process Service fallback helpers for Node.js probes and CLI tools, plus max(0, ...) clamps replacing absint() across the CPT/settings sanitizers). A fifth PHPUnit repair wave (~29 test-only PRs across two CI triage runs) closed the remaining clusters and carried grouped production fixes: transcript display metadata (attachments key) is no longer stripped on save and default max tokens are capped by the model's window; Pro dashboard event stats accept both underscore and dashed event slugs; the validated web_search tool's profession tags align with the base tool; schedule presets drop a phantom tool step and place the hook in schedule_data; mesh peer URLs are validated before sanitization (scheme-less strings no longer accepted); opt-in guest memory auto-capture writes under a stable shared guest bucket; JetEngine gates require the real plugin's load marker and a physical CCT-table probe (plus a transactional-DDL-safe table check, restored JetFormBuilder id/flat params, and a cached Pro tool map for the token manager); light/advanced complexity routing works again (the default model no longer short-circuits it) and provider-prefixed model slugs resolve their real token limits; Auth0 audience validation is structural (no DNS resolution; the domain keeps the SSRF guard) and image tools check permissions against the acting user; markup REST validation errors return 400 and the legacy SSE handshake is filterable; skill packs reject numeric-keyed entries and always fire their installed action; Elementor editor detection honours the action=elementor flag; the recent-activity allowlist gains the agentic event types and trace durations use millisecond precision; webhook IDs are sanitize_key-stable with dotted event names, the settings repository falls back to the canonical settings blob so runtime gates see dashboard-saved values, chart HTML attachments gate on the acting user's unfiltered_html, social publishing resets post dates, PSO keywords match inflected forms, site-builder heading tags are allowlisted, and the schema verifier enforces required independently of properties. Tool count unchanged: ~303 base + ~1,263 Pro (~1,566 total; live registry authoritative).

= 1.1.69 - September 4, 2026 =

AI-vision and admin-compat release. Pro gains a new Vision Analysis toolkit: the analyze_image_objects tool detects and counts objects in an image (attachment, file, URL, or base64) with HuggingFace OWLv2 / Ollama detection, VLM counting, hybrid label normalization, and an annotate=true mode that returns a GD-drawn labeled bounding-box copy as a media attachment; a new NV oOS → Vision Analysis settings page gates the toolkit (off by default) with SSRF-guarded remote URLs. Fixed: the four SiteKit tools returned a non-existent capability-flag constant that crashed the assistant tools metabox on the tagDiv Newspaper theme (string flag arrays now; the sortable shim also prints its bundled copy whenever td_wp_admin is enqueued, and the tools metabox CSS is enqueued in the head); DeepSeek 400s on argument-less tools whose properties encoded as [] instead of {} (29 files emit {} and LegacyToolAdapter preserves object maps); a dead-code ZipSlip guard (ZipArchive::$num_files doesn't exist on PHP 8.x — count($zip) restores path-traversal rejection in OKF bundle import and four Pro admin pages); rate-limiter classification by the dispatching request's real HTTP verb with a separate nefarious-monitor counter and dual-shape chat hook tolerance; assistant edit screen no longer fatals when one tool's shortcut tasks throw; model catalog fixes (gpt-4o 128k context, gemini-2.0-flash video-capable typo, claude-sonnet-4-6/gpt-4o active status, two Qwen entries); and a settings-save bug that left object-cache additions suspended (jamming inline-async tick locks on WP 7.1). Fourth PHPUnit repair wave (~9 test PRs); the mcp-ai-wpoos-test-suite skill now distills 37 root-cause patterns. Tool count: ~303 base + ~1,263 Pro (~1,566 total; live registry authoritative).

= 1.1.68 - September 3, 2026 =

Front-end surfaces, stability and defaults release. Pro SPA v2 ships a new [nvoos_pro_spa] shortcode with a chat-first embedded mode (drawers, tool shortcuts, OKF drawer, optional guest mode behind the guest-token machinery) for page builders and client portals. Hermes WebUI gains a new extensions/ tree: a fleet monitoring + control plane extension (Python plugin API over ~35 sites), plus backup-download, external-app-tab, and mcp-tool-shortcuts extensions with installer and smoke tests. Chat surfaces self-heal stale REST nonces: the new GET /mcp-ai/v1/session/nonce endpoint mints a fresh session-bound nonce, so full-page caching and session-token rotation no longer produce opaque "Cookie check failed" 403s on long-lived pages. Docs Hub bumps to 0.4.2: internal links on local pages resolve to in-app hash routes, TOC anchors match github-slugger exactly, "Accept fix" suggestions are directory-relative and ../ links are validated, skipped fixes show reasons, sync failures surface as errors, and the emoji loader no longer crashes the SPA's React DOM. Fresh installs now default OpenAI/Anthropic/Gemini to disabled (dropdowns list only enabled + credentialed providers; the onboarding wizard auto-enables the provider whose key you enter). Fixed: Google Calendar granted-scopes corruption from URL-encoding (space-delimited scope grants keep their separators), Tiptap mergeAttributes prototype pollution (canvas/document editor pins 3.30.4), fast-uri bumped to >=4.1.4 across npm trees, assistant untrash restores the pre-trash status (CCT sync resumes), tool presets gain the missing Google/Gmail/Drive/OKF/git tools, and a jQuery UI sortable shim stops third-party admin scripts from fatalling on post edit screens. Third PHPUnit repair wave (~21 PRs) keeps the suite green; a late-merged fix adds the wp_mcp_ai_attachment_segment_provider filter so providers without a remote file API (e.g. Ollama) resolve attachments to local references. Stale 1.1.67 build ZIPs removed. Tool count unchanged: ~303 base + ~1,262 Pro (~1,565 total; live registry authoritative).

= 1.1.67 - September 2, 2026 =

Ecosystem-extraction release. New standalone Content Graph AI Platform addon v2.0.0 (plugins/nvoos-content-graph-ai-platform) ships the platform extraction Waves A–C + Blueprints — namespace-bridged admin UI, skill/slash-command/agent bridges, platform dashboard, harness router, a 74-skill bundled-skills pack, knowledge base, and its own PHPUnit matrix — no longer requiring the base plugin for its own logic. The additive Base+Pro → Content Graph ecosystem port lands Wave D + D-UI in nvoos-content-graph-ai: the chat runtime core (prompt optimizer, response cache, SSE rate limiter, semantic cache, summarizer, thread manager, attachments, transcript recorder/retention, ChatKit), providers beyond the 13 (Zai, Google Maps, OpenAI Realtime voice/translate/whisper, RabbitMQ, STDIO MCP transport, file services), model management (catalog migration + integrity verifier, rate-limits CCT, pricing checker), analytics + token tracking (engine, usage tracker, token DB, tool token limits), security guards, and the assistant admin pages (Add/Build/Test) plus chat blocks, Elementor widgets, guest-token flow, agent-memory CCTs, WP-CLI, chat compat route, and MCP JSON-RPC controller — Content Graph AI bumps 1.0.3 → 1.0.4. Pro gains six Google Workspace read tools with two new clients: Gmail (get_gmail_message, get_gmail_thread, list_gmail_connections, modify_gmail_message — gated behind the destructive-ops confirmation) and Drive (get_drive_file, list_drive_connections), both resolving credentials through the shared Google foundation and Remote Sites. A second PHPUnit repair campaign wave (~95 PRs) carried grouped production fixes: assistant-directory REST guard, null-safe tool-error reporting, LLM sanitization delegated to the REST validator, display-metadata persistence, crawler job-contract hardening (task-ID sanitization, base_url validation) plus a wp_mcp_ai_crawl4ai_auto_spawn_cron filter, create-post taxonomy guards, toolkit-registry live-singleton resolution, external-API query-string encoding (LinkedIn/Shopify/Google Maps/ReliefWeb/web-search), Veo 5-second duration floor, token-tier caching guards, credential-resolver cache invalidation, cache-helper option-cache eviction, settings-registry unregister_section(), destructive-ops gate reading the canonical combined-settings array, WhatsApp webhook signature rejection without an app secret, and Graphify/Content Graph HTTP 304 cached-body re-serve. Test-suite skill refreshed (26 root-cause patterns). Also: the Gemini video-generation service completes the parent async job only after the Veo job-completion hook fires (race fix), orchestration-renderer token-budget display fixes, a Shopify Sync client-availability filter seam, slash-command workflow metrics + parallel/conditional block rendering guards, and Paper Store array-field query matching (#6209–#6222, merged upstream after the main pass). Stale 1.1.66 build ZIPs removed. Tool count: ~303 base + ~1,262 Pro (~1,565 total; live registry authoritative).

= 1.1.66 - August 31, 2026 =

A test-suite and stability release. New coding-time skill mcp-ai-wpoos-test-suite captures the PHPUnit repair workflow (Docker commands, CI-log triage, 16 recurring root-cause patterns) plus a standing TEST-SUITE-REMAINING-FIXES-PLAN tracker; coding-time agent skills are now 53. A ~100-PR campaign (Aug 28–31) repaired the PHPUnit suite cluster-by-cluster — REST endpoints, AJAX handlers, provider/client suites, admin pages, chat/channel integrations, CRM, professions/teams, multi-agent orchestration, cron/notifier, federation, healthcare interop, security, logger, transcripts. Production fixes carried by the campaign: assistant-access caching via a new wp_mcp_ai_assistant_access_cache_enabled filter with WP_Error caching, attachment-segment validation errors now return explicit HTTP 400s, token-tier endpoint + tier-change audit logging, REST permission-callback allowlist refresh, bearer-auth context sync, job-queue closure serialization in legacy option storage, custom-table query guards against missing schema (Graphify DB, job store, tenant DB), restored job-notifier update_status() with dot-preserving job IDs and owner-scoped REST routes, job status promoted to running on progress updates, web-search result building restored for Exa/Perplexity, auto-categorize router/client fixes, Cloudways analytics adapter auth check, Media Toolkit WP_Error normalization, Remove Background path guard, memory-capture envelope contract restored, output-buffer leak fixes across render/AJAX paths, Graphic Editor Plus image access on WP 6.9+, profession meta clamping and team CPT sanitization, federation mesh-sync init, and defensive Graphify admin loading on the Project Management submenu. Shopify Sync CCT manager validates variant IDs before the JetEngine availability check (deterministic errors). Content Graph AI standalone plugin bumped to 1.0.3 with a tool permission-check fix. New Checkout API addon (v0.1.0, vendor-server only): Stripe session/verify endpoints, license store, signed expiring ZIP downloads, webhook license issuance/revocation, encrypted secrets, and per-IP rate limiting; the free nvoos-content-graph plugin gains the matching paid-checkout client (Stripe Payment Element, verify, license, install from signed URL — no Stripe keys ship in the plugin). Addon count is now 27. Stale 1.1.65 build ZIPs removed. Tool count unchanged: ~303 base + ~1,256 Pro (~1,559 total; live registry authoritative).

= 1.1.65 - August 28, 2026 =

Media Worker full-Crawl4AI proxy (proposal 031 Phase 3): new env-gated POST /api/crawl/full and GET /api/crawl/full/task/:id routes forward to a CRAWL4AI_FULL_URL deployment with SSRF-validated targets, token gating, and 503/502/400 envelopes, plus a TEMP_ROOT allowlist for strict-path single-tenant mode (proposal 028 Q5). Fixed: OpenAI reasoning models (o-series/gpt-5) no longer receive max_tokens/temperature — unsupported parameters are stripped and 400 rejections retried with corrected payloads; Content Graph AI embedding 500s (provider/model resolution, exception guards) and keyword-search graph context without an embeddings index. Security-posture findings closed (issue #5972): Algorave Tone.js raw eval now requires a per-session confirmation plus warning banner, the TMA markdown source map is removed, and remaining webhook __return_true callbacks carry justification comments. Chat/REST hardening: legacy top-level attachments parameters tolerated, custom message roles work again, orphaned tool messages silently discarded before dispatch, attachment prep errors propagated, sign-preserving transcript pagination. Webhook/shortcode fixes: Google Chat verification-token shared-secret auth when OIDC is disabled, Slack link/italic conversion ordering, paper-store collection guards, idempotent scheduled-result block registration. Slash-command handler staleness + CSV list parsing fixed; assistant-builder/Pro toolkit blocks register idempotently. AJAX double-output fix, model-manager overwrite parsing, TPM fallback to the bundled model catalog without JetEngine, legacy admin-settings cleanup, WP 7.0 connector registry guard, Graphify sensitive _key fields + canonical WP_Error, and remote_wp_connection list_connections guidance. Content Graph wp.org assets refreshed (icons v5, screenshot, page preview) and the AI chat tester fixed. Test-suite cluster fixes across SSE, WP 7.1 bootstrap, transcripts, slash commands, and remote-connection suites. Tool count unchanged: ~303 base + ~1,256 Pro (~1,559 total; live registry authoritative).

= 1.1.64 - August 26, 2026 =

Google Calendar connection & shared Google services (Base + Pro): a new shared Google foundation in includes/google/ (OAuth service, Calendar API v3 client, scope registry, credential resolver, sync and push) replaces four drifted copy-pasted Google OAuth flows, and a new google_calendar connection type appears on both connection surfaces (base Settings → Integrations and Pro Remote Sites). Six new Pro tools in the google-workspace toolkit (list_google_calendars, list_google_calendar_events, update_google_calendar_event, delete_google_calendar_event, check_google_calendar_availability, quick_add_google_calendar_event) join a reworked create_google_calendar_event (scope-enforced writes, Meet conferencing) and a real sync_google_calendar. Composio Connect hardening: a verified account-health engine with live probe discovery and a new composio_manage_accounts tool (validate/reconnect/delete/prune), in-place reconnect, identity-bound execution, nonce-gated app removal, deterministic zero-argument probes, and proxied provider failures now surface as real errors with reconnect guidance. Tool results can now declare non-loggable fields (new WP_MCP_AI_Tool_Sensitive_Result_Interface) and credential-bearing URL query params are redacted from every logged string. Log buffers gained per-entry context budgets plus Data Management compact/delete actions. Fixed: validated-tool argument validation silently skipped on Symfony 5.4 (constraint loading restored), MCP JSON-RPC error envelopes reachable again and the diagnostics page re-wired, Pro SPA v2 conversation/assistant sync, vision tools now accept a 5–300s timeout (cURL error 28 on large images), WP_Error envelope drift and cron/memory/elementor tool bugs, and test-env registration follow-ups. Tool count: ~303 base + ~1,256 Pro (~1,559 total; live registry authoritative).

= 1.1.63 - August 23, 2026 =

Artifact Evolution Phases A–G (Base + Pro): the Continual Harness Evolver and Meta-Harness become a complete gated Darwinian self-improvement loop for skills, prompts, and roles — competing artifact populations with fitness-weighted parent selection, failure-case replay and post-mutation verification, learning-log-aware mutators, a pre-commit admission gate (structural/harmlessness/marginal-gain critics), holdout-gated deployment with shadow A/B and drift rollback, a unified evolution governor (budget, rate limits, site-wide cap), a human approval queue with per-artifact lineage graphs, an artifact-governance metabox on the assistant screen, and the evolution switches surfaced in Settings → Orchestration Layer. Every layer is opt-in and defaults off. Pro gains a new Addons admin page (NV oOS Pro Dashboard → Addons) with one-click install/activate for standalone addons whose ZIPs ship in the build directory (nonce + install_plugins + allowlist gated; non-WordPress components listed read-only). Chat conversation saves at or above a 10,000-char threshold now offload JSON stringify to a browser storage worker with synchronous fallback and a filter-based kill switch. Fixed: DeepSeek 400 errors on empty tool schema properties (empty maps now encode as {} never []); OKF skill-knowledge conformance (type: Skill frontmatter on all 91 bundled SKILL.md files plus restored reference files); Pro SPA v2 slash-command composer insertion; and test-suite exit traps with a new parallel sweep harness (bin/sweep-tests.php) plus minimal production fixes (bare-exit test seams, duplicate CRM workflow-rule class rename, toolkit MCP scope check and nvoos:// resource URIs, SSE/Veo polling-limit filters). Tool count unchanged: ~303 base + ~1,249 Pro (~1,552 total; live registry authoritative).

= 1.1.62 - August 22, 2026 =

OKF bundle management (Base): new WP_MCP_AI_OKF_Bundle_Manager gives OKF knowledge bundles a full lifecycle (create, list, rename, archive, delete, ZipSlip-safe ZIP import/export, health stats) with the auto-generated skill-knowledge bundle protected from writes; three new tools (okf_list_bundles, okf_validate_bundle, okf_import_bundle) and the extended okf_write_concept provenance schema (resource/sources/usage_window/verified) bring the OKF tool surface to 10; a new OKF Bundle Manager admin screen (Bundles/Browser/Editor/Import-Export/Validate) mirrors the Skill Manager UX. Pro: OKF-to-Skill Bridge resolves load_skill bundle:concept_id names with per-assistant grants and trust gating; the auto-enrichment agent generates OKF concepts from published site content (deterministic/idempotent, okf_enrich_site_content tool); the hybrid knowledge router (route_knowledge_query) classifies queries across OKF/vector/Paper stores; the Pro SPA v2 gains an OKF Skills Drawer backed by a new read-only mcp-ai-pro/v1/okf REST surface (bundles, concept browse/search, assistant skill grants). Vector store tools migrated off the deprecated Assistants API to the Responses API (headerless calls, file_batches ingestion with bounded polling + fallback) ahead of OpenAI's 2026-08-26 Assistants API removal. Fixed: 404 on percent-encoded OKF concept routes (%2F now decoded in the handler). Tool count: ~303 base + ~1,249 Pro (~1,552 total; live registry authoritative).

= 1.1.61 - August 21, 2026 =

Agent identity bridging in memory store & recall: new WP_MCP_AI_Agent_Identity_Resolver canonicalises virtual agent keys (SPA drawer aliases, virtual planners) to the canonical assistant post ID, so store_agent_context saves into the same bucket the memory drawer recalls from; chat-memory recall merges alias buckets with a stored_under stamp per record, and the memory drawers (base, chat-spa, pro-spa) show scope/stored-under chips, an agent-ID diagnostic, a show-all-scopes toggle, and store-triggered refresh; graph-bridge and scoped-recall failures degrade gracefully. OKF skill-knowledge bundle now auto-generated from bundled skills on bootstrap and after bundled-skill reinstall (fixes "OKF bundle not found" on every okf_* tool). Fixed: undici override pinned to ^7.29.0 (jsdom compatibility across seven addons, all CVE fixes retained) and content-graph CI ZIP checksum drift. nvoos-content-graph ships a wp.org review reply + detailed report (excluded from distribution ZIPs). Tool count unchanged: ~300 base + ~1,247 Pro (~1,547 total; live registry authoritative).

= 1.1.60 - August 21, 2026 =

Restricted-user flagging & unblocking: new restriction registry (includes/class-wp-mcp-ai-restriction-registry.php) converts ephemeral rate-limit and token-budget blocks into persistent, reviewable restriction records with auto-expiry and audit logging; admin surfaces (Token Manager "Restricted Users" panel, Pro Command Center Restrictions tab) plus REST (GET /mcp-ai/v1/restrictions, GET|POST /mcp-ai/v1/users/{id}/restrictions, DELETE /mcp-ai/v1/users/{id}/restrictions/{type}), AJAX, and WP-CLI (wp mcp-ai restrictions list|lift|add) operations; IETF rate-limit response headers; configurable chat rate limits (wp_mcp_ai_chat_rate_limit / wp_mcp_ai_chat_rate_limit_window filters); new restriction_registry_on security-posture signal. Full reference: docs/features/security/user-restrictions.md.

Conversation import to transcript CCT (Full version, JetEngine): new includes/conversation-import/ subsystem imports ChatGPT, Gemini Takeout, Claude, ShareGPT, and OpenAI fine-tuning JSONL exports into the JetEngine ai_chat_transcripts CCT with format detection, dedupe, batching, and resume tokens; four new tools (conversation_import_detect/run/status/delete), an admin page, and WP-CLI (wp mcp-ai conversation-import detect|import|status|delete); GDPR export/erase and optional memory mining. Guide: docs/user-guides/conversation-import.md.

Tool schemas are now normalized before provider payloads (DeepSeek client, REST /tools output, Tool Service, ChatOrchestrator), preventing provider streaming errors; the registry logs registrations skipped for missing tool contracts. Fixed WP_Error fatals in the memory layer and REST chat-memory paths. nvoos-content-graph standalone plugin bumped to v1.0.3 for wp.org resubmission. Tool count: ~300 base + ~1,247 Pro (~1,547 total; live registry authoritative).

= 1.1.59 - August 19, 2026 =

Bumped to 1.1.59 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Media Worker v3.2.0: native /api/crawl/* endpoints (single-URL markdown, batched crawling, link scans) with a static-first two-tier extraction pipeline and SSRF-guarded URLs, plus a Crawl4AI-compatible facade for the run_crawl4ai_job remote mode and LLM-based page extraction. Research tools hardened: semantic_content_search resolves embeddings through the shared provider abstraction (OpenAI, Gemini, Ollama, DigitalOcean) with keyword-search fallback and mismatched-model vector skipping; deep_research retries empty or truncated completions across the provider chain and never caches empty reports; new read-only base tools list_terms and list_taxonomies. Fixed: Docs Hub cache/rebuild staleness after in-place plugin updates (new wp_mcp_ai_plugin_updated action plus a version-mismatch rebuild guard and broken-link suggestion fixes) and tool registration gaps (~32 previously-orphaned base tools now registered, legacy-format tool classes auto-wrapped). Tool count: ~300 base + ~1,243 Pro (~1,543 total; live registry authoritative).

= 1.1.58 - August 18, 2026 =

Bumped to 1.1.58 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Composio Connect integration (Pro): six new beta tools (composio_list_tools, composio_get_tool_schema, composio_list_connected_accounts, composio_create_connect_link, composio_execute_tool, composio_manage_triggers) with OAuth account linking, signed webhook ingestion, trigger bridge, and a remote-sites admin UI. OOS engine runtime consolidation Phases 0-5.8: parity foundations, tool-surface and security-gate parity, event-sourced session log, opt-in shadow mode with a parity CLI, canary routing, scoped tools with a compaction seam, Pro composition and child binding, and single-path telemetry. Standalone Graphify plugins renamed to Content Graph (nvoos-content-graph, nvoos-content-graph-ai, nvoos-content-graph-ai-platform v1.0.2); the Graphify knowledge-graph addon is unchanged. Fixed: Security Center wp.apiRequest error on refresh (wp-api script now enqueued on the security tab) and deepmerge-ts CVE-2026-40345 overridden in the media-worker and Pro packages. Tool count: ~265 base + ~1,243 Pro (~1,508 total; live registry authoritative).

= 1.1.57 - August 15, 2026 =

Bumped to 1.1.57 across plugin header, WP_MCP_AI_VERSION and WP_MCP_AI_PRO_VERSION constants, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Plugin updater rework: new base-only update flow so WordPress.org base installs can update in place without upgrading to the complete build (new "Base Version" panel in Settings → Advanced), copy-in-place installation with backup and rollback replacing Plugin_Upgrader (ZIP folder-name mismatches no longer break updates), and Pro version read from the plugin header instead of the manually maintained constant. Hermes WebUI chat reworked to async submit/poll with approval-gate answers and a still_running status on timeout expiry; answer extraction fixed for live WebUI payloads. Service Status AI-provider detection now resolves credentials through the canonical credential resolver (plugin settings, WP 7.0 Connectors, environment variables, PHP constants). New fleet-operator addon agent-context tree (18 files, 6 operator roles). Post-release fixes: attention routing no longer truncates assistant tool lists (activates only above the 100-tool chat payload cap, returns all tools when scoring is unavailable, and scores against the actual user query); MCP prompts/list and prompts/get scoped to the authenticated assistant; MCP tools/call completes non-background tools synchronously instead of exhausting the async poll budget; queue worker standalone-CLI fatals and empty-queue null envelope fixed; media-worker puppeteer ^25.7.0 and uuid override (GHSA-jmr9-qjv8-65gv, GHSA-w5hq-g745-h8pq) with Node engine floor >=22.12.0.

= 1.1.56 - August 14, 2026 =

Bumped to 1.1.56 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Highlights: Media Worker v3.0.0 with multi-tenant shared worker mode (SITE_TOKENS per-site isolation, per-site rate limits), Phase 2 per-site provider keys (SITE_PROVIDER_KEYS) plus per-site usage counters, grouped temp TTLs, cluster-mode warnings, and a k6 load-test kit; Phase 3 operational scale (multisite per-blog tokens, usage reporter, env-var merges, opt-in Redis rate-limit store, provider-keys file hot-reload); zero-downtime token rotation (WORKER_API_TOKEN_PREVIOUS) and Canvas v3 napi prebuilds; Cloudways readiness hardening and live route bug fixes; worker routing expansion for document generation, OCR, frames, charts, email, QR/translate/PDF, and vectorization with local fallbacks; and Hermes tooling (WebUI MCP server, SSH bridge, skill sync, Zed Console profile). Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

= 1.1.55 - August 13, 2026 =

Bumped to 1.1.55 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Highlights: MCP agent compatibility fixes (legacy HTTP+SSE transport, JSON-RPC errors return HTTP 200, tool rate limiter settings, raw credential headers, bounded async polling), Hermes Fleet Operator addon (scoped operator credentials, admin page, WP-CLI, skills pack), Media Worker v2.2.0 security hardening (timing-safe token auth, SSRF guard, sandboxed Puppeteer, rate limiting, Helmet headers) plus WP_MEDIA_WORKER_TOKEN constant support, RabbitMQ status widget fix (settings registry read + AJAX handler registration), database connection pooling stance (RabbitMQ gating, atomic concurrency slots, PDO persistent connections, Site Health checks), PostCSS bumped to 8.5.26 (GHSA-6g55-p6wh-862q), and a media-worker subtree sync workflow. Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

= 1.1.50 - August 10, 2026 =

Bumped to 1.1.50 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

**Media Worker Sidecar, Site Health Fix, NPM Security, BMAD Agent Updates**

* **Media Worker Sidecar.** New Docker-based Node.js sidecar (`addons/media-worker/`) with 11 Express route handlers: browser (Puppeteer), code (sandboxed execution), data (ETL), document (generation), email (rendering), image (manipulation), ocr (Tesseract), pdf (generation), social (cross-platform), video (transcoding), and workflow (pipeline). Queue module with concurrent processing and retry logic. Pro integration via WP_MCP_AI_Media_Worker_Settings + Media_Worker_Client trait. Docker DNS-to-IP loopback resolution. Updated docker-compose.yml. Pro services updated (Fluent FFmpeg, Language Detection, MJML, Nodemailer, OCR, Prettier, Video Frame Extractor). (PRs #5822, #5823)
* **Site Health Redeclaration Fix.** Fixed PHP fatal error from function redeclaration in ensure_site_health_dependencies(). Now guarded with function_exists(). (PR #5824)
* **NPM Security Fixes.** Resolved nanoid, js-yaml, and dompurify vulnerabilities across 11+ addon package-lock.json files. (PR #5821)
* **BMAD Agent Editing Conventions.** Developer and QA agent YAMLs updated with code editing conventions for consistent agent behavior. (PR #5825)
* **WPCS Cleanup.** Repository-wide PHPCS fixes: tabs, docblock formatting, and code style corrections. No functional changes.

= 1.1.49 - August 8, 2026 =

Bumped to 1.1.49 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

**Gemini Model Resolution Fix, Update Reactivation, Release ZIP Cleanup**

* **Gemini Model Resolution Fix.** Gemini client now uses the correct settings key for model resolution; deprecated `gemini-pro` fallback removed. (PR #5817)
* **Update Reactivation Fix.** Plugin updater now correctly reactivates the plugin after update. Nonce-scoped update actions hardened. Dev files (`.agents/`, `.context/`, `.github/`, IDE configs) excluded from release ZIPs via `.distignore` and `.gitattributes`. (PR #5816)

= 1.1.48 - August 8, 2026 =

Bumped to 1.1.48 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

**Shopify Sync Toolkit Fixes, PHPCS Security, Default Skill Catalogues**

* **Shopify Sync Toolkit (7 fixes).** Fatal error fix: `graphql_query()` → `graphql()`. Dead code removed. Always-zero analytics count fixed. Duplicate settings fetch removed. Infinite loop risk eliminated via direct DELETE SQL. Double DB query per upsert resolved. Missing `orderby`/`order` schema parameters added.
* **PHPCS Security (CVE-2026-67434).** `squizlabs/php_codesniffer` bumped 3.13.4 → 3.13.6 across all composer.lock files. Arbitrary code execution via crafted ruleset XML. Dev dependency only — no functional impact.
* **Default Skill Catalogues.** Brave Search Skills and WordPress Agent Skills (22 patterns) added to the default skill catalogue for new assistants out of the box.

= 1.1.47 - August 7, 2026 =

Bumped to 1.1.47 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

**MySQL Connection Exhaustion Fix, Update Cache Bust, Mermaid Security Fixes**

* **MySQL Connection Exhaustion (Cloudways).** Cron system overhaul with unified concurrency limits, per-process memory caps, and staggered offset scheduling to prevent connection-pool saturation on Cloudways and similar hosts with MySQL connection limits. Activation bootstrap updated with connection throttling. Service status registry hardened for transient health-check failures. Maintenance CPT streamlined. Pro status page JS, AJAX handler, and dashboard improvements (7 files, +438/-89).
* **Update Checker Cache Bust.** Both ajax_check_update() and ajax_check_pro_update() now clear the cached release data before fetching, so clicking 'Check for Updates' always returns live data instead of stale 12h cache.
* **Mermaid Security Fixes.** npm audit fix: mermaid 11.15.0 → 11.16.1 resolves 5 CVEs (prototype pollution, CSS injection, DoS). Transitive bumps: dompurify 3.4.13, nanoid 3.3.18. Zero functional impact (mermaid mode not yet implemented).

= 1.1.46 - August 6, 2026 =

Bumped to 1.1.46 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

**Backup & Restore, Plugin Updater, Abilities API, Status Page Fixes, PHPCS Cleanup**

* **Comprehensive Backup & Restore (Proposal 020).** New modular export system with export manager and 11 export providers (8 base + 3 Pro). JSON-based export/import with chunked file I/O and progress reporting. Admin UI in Settings → Advanced.
* **GitHub-Based Plugin Updater.** New WP_MCP_AI_Plugin_Updater fetches releases from GitHub Releases API, compares versions, and installs updates via WordPress Plugin_Upgrader. Base-to-complete upgrade path in Settings → Advanced. Pro addon update support with rollback.
* **Abilities API Selective Adoption (Proposal 019).** New includes/abilities/ framework: Registrar, Bridge, Category Registrar, and Security Bridge for machine-readable plugin operations with JSON Schema contracts. Tool-ability interface for MCP/AI agent discovery. 5 test files.
* **Status Page Fixes.** Fatal error in Pro status REST endpoint resolved. JS errors and i18n text domain consistency fixed on the status dashboard.
* **Knowledge Base Auto-Build.** CI auto-builds knowledge-base.zip when playbook files change.
* **PHPCS Cleanup.** Parse error fixes from canonical envelope conversion, text domain mismatch corrections, and WPCS formatting across 100+ tool files.

= 1.1.45 - August 5, 2026 =

Bumped to 1.1.45 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, and DOCUMENTATION_INDEX.md. Tool count: ~265 base + ~1,237 Pro (~1,502 total; live registry authoritative).

**Self-Hosted OCR (Unlimited-OCR + DeepSeek-OCR), Embedded v0.2.0, AI Transparency, Graphify Ecosystem**

* **Self-Hosted OCR — Proposal 018 (17 files, +4,087 lines).** Unified vLLM client for Baidu Unlimited-OCR (93.23% OmniDocBench) and DeepSeek-OCR. New Pro tools: pro_unlimited_ocr (structured output, table/form extraction) and pro_batch_ocr (Action Scheduler). Structured extraction service. Embedded backend + health dashboard. Admin settings UI with Test Connection buttons.
* **Embedded Addon v0.2.0.** Voice tool calling, OpenMed healthcare tools, MCP abilities. OCR document ability via WordPress Abilities API.
* **AI Transparency & SGI Compliance (Proposal 017).** Regulatory compliance infrastructure for AI operations.
* **Comic Reader v0.2.0.** Enhanced format support and reading interface.
* **Graphify Ecosystem.** Standalone plugins: nvoos-graphify v1.0.1, nvoos-graphify-ai v1.0.0, nvoos-graphify-ai-platform v1.0.0.
* **Build Automation.** Auto-build nvdigital-oos WP.org packages on every release.

= 1.1.38 - July 10, 2026 =

Bumped to 1.1.38 across plugin header, WP_MCP_AI_VERSION constant, readme.txt Stable tag, README.md, CHANGELOG.md, QUICK_REFERENCE.md, ROADMAP.md, and DOCUMENTATION_INDEX.md. Tool count: ~195 base + ~830+ Pro (~1,025+ total; live registry authoritative).

**Page Agent Addon, Pro SPA v2 Parity, User Memory Toggle, Tool Enhancements, Workflow Improvements**

* **Page Agent Addon v0.1.0.** AI-powered browser page control copilot powered by Alibaba Page Agent (MIT). Client-side only — no headless browser required. Shortcode, Elementor widget, REST endpoints, MCP tool bridge.
* **Pro SPA v2 — Major Parity & Polish.** Voice pipeline, tasks drawer, workflow tracker, file attachment upload to Media Library. Tool Shortcuts and Slash Commands drawers. Mobile hamburger sidebar. Speech/audio button fixes. Autoscroll fixes. Viewport height chain fixes. filemtime cache-busting. Assistant preloading. Model sync and auth bypass fixes. Conversation title improvements.
* **Per-User Chat Memory Preferences.** Users can toggle chat memory on/off from WordPress user profile.
* **create_post / save_post Enhancements.** Markdown-to-HTML conversion via new trait. Smart taxonomy suggestions. Block content corruption fix for non-post post types.
* **Workflow Blueprint & Schedule Improvements.** Existing-content awareness in Content Publisher and Keyword Pipeline blueprints. Blog schedule presets now check for duplicate content. Readable result delivery responses.
* **SPA Accessibility.** Annotation pills made clickable with meaningful screen-reader labels.

= 1.1.37 - July 8, 2026 =

Bumped to 1.1.37 across all version-bearing files. Tool count: ~195 base + ~830+ Pro (~1,025+ total; live registry authoritative). Provider count: 15 first-class.

**JetEngine Meta Helper, Places Enrichment, RabbitMQ + Queue Infrastructure, Multi-Tenant DB Isolation, DSpark Admin UI, Crocoblock DS Addon, Test Coverage, Docs Hub Broken Link Engine**

* **JetEngine Meta Helper (Universal).** Unified REST exposure for all 25 Pro CPTs via show_in_rest and register_post_meta. ECA _eca_* and _student_* field registration. MCP routing and load-order fixes.
* **Places Toolkit Enrichment.** enrich_place_coordinates and enrich_place_details tools for batch geocoding. Social and booking fields added to Places CCT. HTTrack import fixes.
* **RabbitMQ Integration.** RabbitMQ client, queue manager, and async tool interception wired into the plugin. Queue storage migrated to custom DB tables with health endpoint and queue worker.
* **Multi-Tenant Database Isolation (Phase 0–4).** Database isolation primitives, query scoping, schema isolation, cross-tenant safety guards, and admin controls.
* **DSpark Admin UI & Orchestration.** Settings page, threshold configuration, efficiency dashboard, presets, and hook system.
* **Crocoblock Design System Addon.** All 5 phases: unified CSS custom properties, preset templates, admin-controlled theming.
* **Test Coverage Campaign.** 301 previously untested tools, 6 untested pro toolkits, 22 toolkits now covered.
* **Docs Hub Broken Link Engine.** Automated detection and repair with Accept fix buttons.
* **30+ Bug Fixes.** Shopify Catalog API, recurring sync, sync log batching, webhook auto-reply, import-blueprints, extended-cognition, tool test infrastructure, CRM/PM/DietPi/Cloudways test fixes, js-yaml CVE, ESLint/WPCS compliance.

= 1.1.36 - July 4, 2026 =

Bumped to 1.1.36 across all version-bearing files. Tool count: ~195 base + ~830+ Pro (~1,025+ total; live registry authoritative). Provider count: 15 first-class.

**EZuite Inventory Sync, Ralph Loop Orchestration, JetBooking/JetAppointment, Moonshot/Z.AI Parity, Sync Log Manager, Tool Presets, HTTrack Cache**

* **EZuite Inventory Sync Pro Toolkit.** ERP-integrated inventory sync: product pull, inventory query, item create/update, ERP settings, CLI sync commands.
* **Ralph Loop CCT Migration & Orchestration.** Circuit breaker pattern, execution logger, CCT migration tools.
* **JetBooking/JetAppointment Integration (8 tools).** Adapter layer for Crocoblock booking/appointment plugins.
* **Moonshot AI (Kimi) & Z.AI (GLM) Provider Parity.** Both providers upgraded to full DeepSeek-level chat client capabilities.
* **Unified Sync Log Manager.** Per-item audit trail with sync history, error tracking, and status dashboards.
* **Tool Presets Auto-Select & Chips Bar.** Selected tools display as clickable chips with +N overflow.
* **HTTrack Cache Support & Place-to-Service Bridge.** HTML mirror import supports HTTrack cache directories.
* **45+ Bug Fixes.** CCT module API mismatches, EZuite sync, FlowHub sync, Shopify sync, duplicate column errors, SQLite meta cache, HTTrack import, Necessity Gate, and more.

= 1.1.35 - June 29, 2026 =

Bumped to 1.1.35 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `readme.txt` Stable tag, `README.md`, `CHANGELOG.md`, `QUICK_REFERENCE.md`, `ROADMAP.md`, and `DOCUMENTATION_INDEX.md`. Tool count: ~195 base + ~810+ Pro (~1,005+ total; live registry via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative).

**FlowHub Inventory Sync, Shopify Sync, Necessity Gate Layer J, Local Voice STT, Remote Site Admin Blueprint, Bulk Import, Fixes**

* **FlowHub Inventory Sync Pro Toolkit (PR #5501).** 6-tool cannabis dispensary management: products, inventory, locations, sync, analytics, alerts. P1 proxy support via `http_api_curl` hook + P2 CCT auto-registration (PR #5502). Auth, decryption, location_id, null-guard fixes (PRs #5500, #5503, #5507, #5510).
* **Shopify Sync Pro Toolkit (PR #5502).** 5-tool bi-directional e-commerce sync: products, orders, inventory, analytics, settings. Dashboard widget. Tool reference docs.
* **Necessity Gate Layer J.** Irreversibility-weighted safety profiles scoring tool calls by risk before execution. Safety profile trait. Request context crash fix.
* **Local Voice Embedded STT (PR #5498).** Three pluggable browser-side STT backends (Web Speech, Whisper.cpp WASM, Vosk WASM). Offline-first architecture.
* **Remote Site Administrator Blueprint.** 22-tool assistant blueprint for full remote/local WP/WooCommerce management with JetEngine, JetFormBuilder, and REST API control.
* **Places & Calendar Bulk Import (PR #5509).** Batch import tools for Places and Calendar Booking toolkits.
* **CLI site-import Subcommand.** Multi-phase HTML mirror import for migrating static sites into WordPress.
* **Voice Realtime Auto-Detect (PR #5508).** WebRTC/WebSocket auto-selection, duplicate message fix, VAD improvements.
* **Remote Connections Fixes (PR #5499).** WordPress case handling, FlowHub/Printful storage, Printful connection type.
* **Bug Fix — Token-Scoped Assistant Resolution (PR #5497).** Token-scoped assistant preferred over site default.
* **Bug Fix — User ID Empty Fallback (PR #5495).** `user_id` fallback uses `empty()` instead of `isset()`.
* **Bug Fix — Local Credential Token Mapping (PR #5493).** Identity resolution consistency fix.
* **Bug Fix — Post Type Name Lengths (PR #5484).** Exceeding 20-char limit now truncated with warnings.
* **Bug Fix — OpenAI Image Deprecation Cleanup (PRs #5489–#5491).** Removed deprecated DALL-E models, applied chat model fallback, fixed defaults.
* **Documentation.** Agent context sync — AGENTS.md, CLAUDE.md, .context/pro-vs-base.md updated.
* **Housekeeping.** Stale 1.1.34 build zips removed (6 files).

= 1.1.34 - June 27, 2026 =

Bumped to 1.1.34 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `readme.txt` Stable tag, `README.md`, `CHANGELOG.md`, `DOCUMENTATION_INDEX.md`, `QUICK_REFERENCE.md`, and `ROADMAP.md`. Tool count: ~195 base + ~795 Pro (~990 total; live registry via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative).

**GPT-Realtime-2 Voice Models, Multi-Channel Result Delivery UI, Graphify Ecosystem, Bug Fixes**

* **GPT-Realtime-2 Voice Models Upgrade (PR #5479).** Migrated from deprecated beta to GA Realtime API endpoints. WebRTC transport as primary (WebSocket fallback preserved) with ephemeral token minting and SDP relay. GPT-Realtime-2 model with 128K context and 5-level configurable reasoning effort. 12-section structured prompt template with per-section filter hooks. 2 new models: GPT-Realtime-Translate (70+ input → 13 output languages) and GPT-Realtime-Whisper (streaming STT). New `wait_for_user` tool for silence/noise handling. PTT mode extended to WebRTC. Commentary phase support. 7 new admin settings defaults. Per-session ICE reconnection with exponential backoff.
* **Multi-Channel Result Delivery UI (PR #5465).** Telegram, Discord, WhatsApp, and Google Chat channels added to schedule edit modal Result Delivery section. All 11 delivery channels now exposed in admin UI (up from 4: Email, Slack, Paper Store, WordPress Post).
* **Pro Scheduler AI/Workflow Response Delivery (PR #5466).** AI/workflow-generated responses routed through the pro scheduler delivery pipeline for richer formatting and multi-step AI output delivery.
* **Graphify Ecosystem Enhancements (PRs #5475–#5480).** Standalone remote source drivers with Bridge class for nvoos-graphify standalone plugin (PRs #5476, #5477). WP 7.0 Connectors credential resolution integrated into graphify ecosystem (PR #5478). wp.org compliance sweep: escape, crypto, webhook, config, truncate, and readme fixes for nvoos-graphify (PR #5480). Plugin Sources tab and Remote Sources UI fix (PR #5475).
* **API/Web Search Mode Toggle for Upwork & LinkedIn (PR #5473).** New `mode` parameter on Upwork and LinkedIn remote connections: `api` (direct API access) or `web_search` (browser-based search). Allows fallback to web search when API credentials are unavailable.
* **Bug Fix — 3 Reasoning Tools.** `enable_reasoning_mode`, `analyze_code_sequence`, and `validate_reasoning_chain` called non-existent `$this->success()` causing PHP fatal errors. Replaced with canonical `format_chat_response()`. Also fixed `trim()` on array TypeError in `validate_reasoning_chain` and added `count()` on null guard in `get_environment_status`.
* **Bug Fix — CRM Pipeline (PRs #5474, #5469).** Deal import and Gmail source pipeline fixed. Configured sources count corrected and multi-source auto-import pipeline added.
* **Bug Fix — Docs Hub (PRs #5472, #5468).** REST fatal error and plain-permalink URL bug resolved. Settings sync reliability improved, rebuild reliability hardened, repo lookup logic fixed.
* **Bug Fix — nv-cloud-init (PR #5470).** `require_once` for nv-cloud-init.php now guarded with `file_exists()` check to prevent fatal errors when the file is absent.
* **Bug Fix — wait_for_user Tool.** Base class loading ensured before extending and invalid base class extension removed.
* **Security.** http-proxy-middleware CVE-2026-55602 CRLF injection fix (PR #5464). Gemini prompt caching `cache_control` error resolved (PR #5463). GPT image models correctly routed to Responses API (PR #5461).
* **Documentation.** GPT-Realtime-2 upgrade proposal + 1,166-line implementation plan. FastAPI porting implementation plan (PR #5467). Multi-channel result delivery enhancement proposal. Voice feature guide and wait_for_user tool reference added.
* **Housekeeping.** Stale build artifacts and `build/toolkit-addons` directory removed.

= 1.1.33 - June 24, 2026 =

Bumped to 1.1.33 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `readme.txt` Stable tag, `README.md`, and `CHANGELOG.md`. Tool count: ~195 base + ~795 Pro (~990 total; live registry via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative).

**WP 7.0 Connectors Credential Integration, nvoos-graphify v1.0.0, Security Fixes**

* **WP 7.0 Connectors Credential Integration (PR #5458).** Credential_Resolver integrated into all 17 AI client `get_api_key()` methods. Fallback chain: WP 7.0 Connectors → plugin settings → env vars → PHP constants. `get_key_source()` / `get_key_source_label()` added to Credential_Resolver. Credential source badges and WP 7.0 Connectors hints rendered in admin settings UI. All 13 provider API key field descriptions updated to mention alternative sources. Provider diagnostics now show key source column. Settings health check counts credentials via resolver.
* **nvoos-graphify v1.0.0 Release (PR #5456).** Standalone nvoos-graphify plugin released at v1.0.0 (Plugin Check compliant). nvoos-graphify-ai plugin released at v1.0.0-dev. Fixed 8 output-escaping errors and critical `->prepare()` spread-operator bug in `Db::listNodes()`. Renamed `vector` column → `embedding_vector` to avoid MariaDB/MySQL reserved-word conflict; bumped DB version. Fixed snake_case→camelCase method calls across tools, controllers, and cross-plugin integrations. Documented actual REST access model: read + guest token for reads, `manage_options` for export/write.
* **Security Dependencies (PR #5457).** guzzlehttp/guzzle 7.10.0 → 7.12.1 (CVE-2026-55568, CVE-2026-55767). guzzlehttp/psr7 2.11.0 → 2.12.1 (CVE-2026-55766). guzzlehttp/promises 2.3.0 → 2.5.0. undici npm override tightened from `>=7.28.0` to `>=8.5.0`.
* **npm Security (PR #5438).** 29 npm alerts resolved across 14 packages: undici (TLS bypass CVE-2026-9697, cache info disclosure CVE-2026-9678), http-proxy-middleware (CRLF injection CVE-2026-55603), nodemailer (raw option bypass GHSA-p6gq-j5cr-w38f), webpack-dev-server (HMR interception CVE-2026-9595), dompurify (ALLOWED_ATTR pollution GHSA-cmwh-pvxp-8882). Fixed critical duplicate `overrides` key in root `package.json`.
* **Bug Fix — WP All Import/Export Pro Tools.** Fixed four missing `-pro-` in require_once paths in the Pro bootstrap, causing fatal errors when those tools loaded.
* **Bug Fix — Tool Status Label Loader.** Replaced `@file_get_contents()` with explicit `set_error_handler` to prevent leaked warnings from corrupting MCP JSON-RPC HTTP responses.
* **Dependencies.** 15 Dependabot bumps: composer (guzzlehttp/psr7), npm (eslint-plugin, stripe, zod, p-queue, csv-parse, react-query, puppeteer, vitest, workers-types, types/node, wrangler), GitHub Actions (codecov/codecov-action 4→7, softprops/action-gh-release 2→3).
* **Housekeeping.** Stale 1.1.31 and 1.1.32 build zips removed. SPA addon ZIPs rebuilt with updated security overrides.

= 1.1.32 - June 19, 2026 =

Bumped to 1.1.32 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `readme.txt` Stable tag, `README.md`, and `CHANGELOG.md`. Tool count: ~195 base + ~795 Pro (~990 total; live registry via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative).

**Content Format Templates, Result Delivery Pipeline, Featured Images, Provider Timeout Fixes**

* **Content Format Templates & Featured Image Generation (PR #5433).** New Content Format Template CPT. Content Template Engine with Anthropic-optimised AI prompts. Featured Image Service with 3-provider fallback (DALL-E/Gemini/Cloudflare) and 5 image styles. Image Generation Provider dropdown on CPT metabox. Provider image settings (model, quality, aspect ratio) respected instead of hardcoded defaults. 5 workflow presets updated with image gen nodes. `resolve_node_template_variables` for cross-node variable passthrough. 5 default templates seeded on activation.
* **Result Delivery Pipeline (PR #5425).** `WP_MCP_AI_Result_Delivery_Service` (1,056 lines) routes schedule results to 8 channels: email, Slack, Discord, Telegram, SMS, Paper Store, WordPress post, webhook. Both success and failure paths deliver. Pre-configured Paper Store delivery for 8 presets.
* **ECA Document Generation (PR #5423).** ECA Consolidate & Add page with document generation tools.
* **Duplicate Posts Fix (PR #5434).** WordPress delivery removed from `weekly_blog_post_writer` and `weekly_blog_topic_research` presets. Systemic guard skips WordPress delivery when AI tool calls include `create_post`/`save_post`.
* **6 Provider Clients Timeout Fix (PR #5431).** DeepSeek, Baseten, DigitalOcean, OpenRouter, Kimi, and Cloudflare now respect global `request_timeout` setting.
* **Schedule Trigger Stability (PRs #5429, #5430).** Trigger crash fixed with try/catch + REST check. Result delivery sanitizer preserves channels wrapper. AJAX handler captures PHP warnings that corrupt JSON.
* **Paper Store Delete Fix (PR #5432).** Hidden inputs added to delete confirmation form.
* **ECA Settings & Attachment Fix (PR #5421).** Menu placement and upload crash resolved.
* **npm CI & Jest Resilience (PR #5428).** Babel ESM override for Node 18/20. Jest graceful fallback. npm ci lockfile sync for 5 addons.
* **Dependencies.** 14 Dependabot bumps. 8 npm audit CVEs (nodemailer, tar, tar-fs). phpspreadsheet 5.7.0→5.8.0.

= 1.1.31 - June 17, 2026 =

Bumped to 1.1.31 across plugin header, constants, readme.txt, README.md, and CHANGELOG.md. Tool count: ~195 base + ~795 Pro (~990 total; live registry authoritative).

**Media Command Center, Pro SPA v2, Workflow Presets, npm CVE Fixes, Gemini 3.1 Flash**

* **Media Command Center (PR #5402).** Top-level NV Media admin menu with command center for media templates, presets, and blueprints.
* **Pro SPA v2 — Rich Rendering & Scoping (PRs #5401, #5412, #5414, #5416).** Ported to feature parity. Rich markdown rendering, per-assistant scoping, agent selector. Conversations primary, threads read-only. Version 2.0.1.
* **34 Workflow Preset Tools (PR #5418).** All missing presets implemented across 10 toolkits. PHPCS compliance and test suite for 36 tools.
* **npm Audit CVE Fixes (PR #5419).** 12 CVEs (vite, launch-editor, markdown-it, ws, js-yaml, form-data, hono, dompurify, babel, opentelemetry, joi). Root audit: 51→0.
* **Gemini 3.1 Flash Image (PR #5404).** Default image model upgraded.
* **Media Toolkit Blueprints (PRs #5398, #5411).** Blueprints and presets synced to Data Management.
* **OpenAI/DeepSeek stream_options (PR #5400).** Streaming usage tracking enabled.
* **Agentic-Loop Cost Tracking (PRs #5394, #5395).** Tool result costs and provider pricing fixed.
* **Vite CVEs (PR #5403).** vite ^8.0.16 for CVE-2026-53571 / CVE-2026-53632.
* **1,658 PHPCS Lint Fixes (PR #5397).** Across base + pro (44 toolkits).
* **CI Disk Space (PR #5417).** Free disk space step in build workflows.
* **Data Integrity Fixes.** PII pseudonymisation restored (PR #5398). CPT type mismatch resolved (PR #5396).

= 1.1.30 - June 15, 2026 =

Bumped to 1.1.30 across manifests. Tool count: ~195 base + ~795 Pro (~990 total; live registry authoritative).

**Chat SPA Phase 8, PM Toolkit A–D, CRM Duplicates/Hygiene, DietPi Toolkit, LibreChat, Context Windows, WP 7.0 Bridge**

* **Chat SPA Phase 8 (PRs #5381, #5383, #5390).** Conversations sidebar. Auto-create thread. Message actions: edit, delete, regenerate, copy, content enrichment.
* **PM Toolkit A–D (PR #5370).** Shared PM Engine. Command Center dashboard. 28 new AI tools.
* **CRM Duplicates & Hygiene (PRs #5362, #5367, #5368).** Duplicate detection/merge. Email hygiene. Top Customers/Clients analytics. LinkedIn & Upwork sourcing.
* **DietPi Pro Toolkit (PRs #5346, #5348, #5350).** 19+ tools for DietPi server management. MCP server integration.
* **LibreChat Addon (PR #5336).** Code interpreter, speech services, web search reranker.
* **Layer I Guardrails (PRs #5340, #5344).** Jailbreak prevention. Configurable per-assistant.
* **Context Window Management (PRs #5335, #5348, #5352).** Pre-flight validation for all 13 providers. tiktoken integration. Token-budget tool capping.
* **WP 7.0 Bridge (PR #5387).** Forward-compatible provider credential bridge.
* **Chat Transcript & Memory Retention (PRs #5356, #5357).** TTL-based cleanup (base). Agent memory lifecycle (Pro).
* **Pro Toolkit Optimizations (PRs #5355, #5356, #5357).** Performance across 6 toolkits.
* **OAuth Disconnect (PR #5351).** One-click disconnect with token clearing.
* **30+ Fixes.** SPA reliability sweep. CPT slug limits. Security CVEs (guzzlehttp/psr7, esbuild, shell-quote).

= 1.1.28 - June 8, 2026 =

Bumped to 1.1.28 across manifests. Tool count: ~195 base + ~765 Pro (~960 total; live registry authoritative).

**CRM Phase C, Customer CPT, Support Tickets, QKV Attention Routing, Graphify Ecosystem**

* **CRM Phase C (PRs #5290–#5310).** IMAP email polling, Twilio SMS, Meta WhatsApp, Gmail OAuth.
* **Customer CPT + 360 (PR #5324).** 5 CRUD tools. Customer Research & Add with 360 dashboard. Lead-to-customer conversion.
* **Support Ticket Module (PRs #5300–#5310).** 10 AI tools + SLA. Ticket lifecycle with cron.
* **QKV Attention Routing (PR #5315).** 5-head multi-head attention for semantic tool selection.
* **TF-IDF + BM25 Search (PR #5315).** Dual-algorithm relevance ranking.
* **Funiq Bridge Addon (PR #5240).** Payload-to-WordPress bridge with React admin SPA.
* **NVOOS Graphify Ecosystem (PR #5325).** 3 standalone plugins. 14 tools. Visual knowledge graph.
* **Demo Video Pipeline (PR #5325).** Scripted scene recording, AI voiceover, automated assembly.
* **CRM Enhancements.** Lead/company tables enriched. Data completeness KPI.
* **Documentation.** Folder READMEs for new CRM subdirectories. Compliance check errors resolved.

= 1.1.27 - June 5, 2026 =

Bumped to 1.1.27 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `readme.txt` Stable tag, and `CHANGELOG.md`.

**Real-Time SSE Streaming, 35 New OOS Core Tools, JFB Submission Fixes, and Model Pricing Update**

* **Real-Time SSE Streaming.** Enabled for OpenAI, DeepSeek, and all OpenAI-compatible providers. "Disable Native Streaming" setting in Advanced → System tab. `wp_mcp_ai_disable_native_streaming` filter. WPCS violations fixed in streaming clients.
* **35 New OOS Core Tools.** 35 tools migrated with full test coverage: Data Tools (GetPostTaxonomies, CountPosts, GetPostMeta, TruncateText, MergeArrays), Format Tools (FormatDate, TimeAgo, ParseCsv, MathEval, ColorConvert), Infrastructure (EventDispatcher, Queue), Cache Tools + DeleteSettingTool. OOS/core test infrastructure established.
* **Extended Cognition Vision Recognition.** Visual product/brand recognition. Camera viewfinder UI with detection overlays, consent gate, camera switcher, torch, scan region, and file upload.
* **Graphify Tools Fixes.** Missing `WP_MCP_AI_Tool_Default_Capability` trait added. Explicit `get_required_capability()` added to all Graphify tools.
* **JetFormBuilder Submission Tools — 8 Fixes.** Empty results for non-admin users resolved (direct DB fallback). Form discovery pipeline fixed. PHPCS warnings resolved. REST routes matched to actual JFB endpoints. Form-type auto-detection fixed for JFB vs Elementor. Plugin detection fixed with namespaced class. Integration reference docs added.
* **DeepSeek Agentic Tool Result Handling.** Tool message filtering and payload normalisation for agentic multi-turn workflows.
* **Documentation Fixes.** Broken doc links after Unix-theory reorganization resolved.
* **Model Pricing Update.** All 13 provider pricing updated to June 2026 rates.
* **Plugin Restructuring Proposals.** Graphify-core spec and base restructuring roadmap added. Proposals updated to v3.0 Graphify-centric architecture.

= 1.1.26 - June 3, 2026 =

Bumped to 1.1.26 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `readme.txt` Stable tag, and `CHANGELOG.md`. Tool counts: ~195 base + ~765 Pro (~960 total; live registry via `WP_MCP_AI_Tool_Registry::get_tools()` is authoritative).

**Cross-Platform Extraction Engine Phases 0–2 + Site-Builder Node-Graph + SPA a11y Hardening + Screenshot & Docs Overhaul**

* **Cross-Platform Extraction Engine (Phases 0–2).** Framework-agnostic OOS core in `lib/`: monorepo foundations, 8 domain interfaces with WordPress adapters, 12 AI provider clients, core application layer, AbstractTool base class, SkillRegistry, 33 migrated tools. OOS bridge with feature flag (`WP_MCP_AI_OOS_ENGINE_ENABLED`). Full proposal: `docs/project/proposals/cross-platform-extraction-architecture.md`.
* **Site-Builder Node-Graph Pipeline (Phases 1–4).** Visual site construction subsystem with node-graph architecture. SPA blueprint v3.0 from pipeline output.
* **SPA a11y Hardening Phase 5.** axe-core accessibility testing across all 7 SPA addons. Keyboard navigation, ARIA labels, focus management, screen-reader support.
* **Screenshot Overhaul.** 137 Playwright captures, 79 tracked pages, inventory + maintenance plan + coverage checker.
* **Docs Reorganization.** Unix-theory separation of concerns across `docs/`. Per-folder READMEs restored.
* **Form Submissions Data Source.** JFB + Elementor integration with admin dashboard. PHPUnit tests + PHPStan fixes.
* **Cloudways Dashboard SPA v0.1.0.** New React SPA addon.
* **Laravel & Craft CMS Adapters.** OOS core extraction adapters.
* **Blueprint Profession Roles.** 6 missing definitions + CRM/healthcare role assignments.
* **Pro Toolkits Security Audit Phase 1.** 9 HIGH-severity findings fixed.
* **OOS Engine Stability.** PSR-4 event classes, ErrorFactoryInterface imports, provider client imports, event dispatcher dependency, parse/CacheStore errors, Gemini tools fix, team/profession integration.
* **Reviewer Onboarding Docs.** Complete suite at `docs/project/FOR_REVIEWERS.md`.
* **Docker Dev Environments.** WordPress, Laravel, Craft CMS all fixed.
* **Test Infrastructure.** 95% of PHPUnit failures resolved across all suites.
* **Infrastructure Fixes.** TCPDF autoloader, Pro vendor files, puppeteer detection, NPM package status, vendor gitignore, shallow clone recommendation.

= 1.1.21 - May 20, 2026 =

Bumped to 1.1.21 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`. Tool counts remain reconciled at ~195 base / ~635 Pro / ~830 total — the live registry via `WP_MCP_AI_Tool_Registry::get_tools()` remains authoritative.

**WordPress.org Compliance Multi-Sweep Hardening + Capability Fence P2b Full Rollout + Security Center + Model Catalog May 2026 Refresh**

* **WordPress.org Compliance Re-Audit (May 20).** All inline JS/CSS removed from 53 base-plugin files — converted to `wp_add_inline_style()` and `wp_print_inline_script_tag()`. PHP parse errors fixed (duplicate `<?php`, spurious `?>` tags) across 7 files. Findings F3/F5/F6/F7b resolved. Four new audit categories verified clean (dangerous-functions, superglobal-access, HTTP-timeout, inline-notice). Build pipeline excludes `.codex-wordpress` and `phpcs` from ZIPs. Pro Settings CSS loading restored.
* **Capability Fence P2b — Full Rollout.** `get_required_capability()` on `WP_MCP_AI_Tool_Interface` deployed to all ~830 tool classes. `WP_MCP_AI_Tool_Default_Capability` trait for test stubs. Central capability map with sanitized values. `WPMCPAI.Tools.RequiredCapabilityDeclared` PHPCS sniff at severity 5. Capability Fence Audit UI fixed.
* **Security Center.** 5-tab admin page: Posture (live scoring), Compliance Report, OTel Telemetry, Deprecated-Alias Tracking, MCP Token Inventory. REST endpoints + PHPUnit coverage.
* **Model Catalog May 2026 Refresh.** DeepSeek V4 model family. Gemini consolidation. May 2026 pricing across all providers. 88 WPCS lint errors resolved.
* **Domain Migration.** `nvoos.com` → `nvoos.pro` / `nvoos.cloud` (docs + ISO 27001 + cloud-worker).
* **Cloud Worker Local Dev Setup.** `README-LOCAL.md`, `scripts/seed-local.mjs`, `wp-config-local.php`.
* **Translation Loading Fix.** `NOOP_Translations` pre-population + deferred Security Audit CPT registration to `init`.
* **Unix Theory P5 Part 2.** `git_operations` → `git_inspect` + `git_change`.
* **Docs Hub + SaaS Controller fixes.** Non-JSON REST response guard. Base-plugin detection corrected.
* **Folder README Convention Phase P7.** Every `includes/` and `addons/pro/includes/` PHP subdirectory ships a `README.md` — completing Unix Theory P0–P7.

= 1.1.20 - May 18, 2026 =

Bumped to 1.1.20 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`. Tool counts remain reconciled at ~195 base / ~635 Pro / ~830 total — the live registry via `WP_MCP_AI_Tool_Registry::get_tools()` remains authoritative.

**Memory Layer 2026 — Phase 7 UI/UX complete (7a/7b/7c)**

* **Phase 7a — Memory Health subtab.** Added Orchestration → Memory Health view with live status, threshold policy, memory budget insights, and chat-memory gate state.
* **Phase 7b — Retrieval Waterfall panel.** Added Memory Drawer retrieval-path panel (RRF + legacy breakdowns + path metadata) using existing recall response metadata, with no REST shape breakage.
* **Phase 7c — Session Replay tab.** Added read-only chat-memory replay endpoint `GET /mcp-ai/v1/chat-memory/sessions/{session_id}` and wired a new Session Replay tab in the Memory Drawer (`sessionReplay` via localized `memoryEndpoints.sessionBase`).

= 1.1.19 - May 18, 2026 =

Bumped to 1.1.19 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`. Tool counts remain reconciled at ~195 base / ~635 Pro / ~830 total — the live registry via `WP_MCP_AI_Tool_Registry::get_tools()` remains authoritative. Provider count: 10 first-class language-model providers.

**Kimi (Moonshot AI) provider (10th provider) + Agent Client Protocol (ACP) Server + MCP Bridge + Unix Theory P7 + GDPR + Security Hardening (5 patches) + Chat Bubble / Test Model UI Sweep (13 PRs)**

* **Kimi (Moonshot AI) provider — 10th first-class language-model provider.** New `WP_MCP_AI_Kimi_Client` wrapping the OpenAI-compatible API at `https://api.moonshot.cn/v1`. Models: `kimi-k2.6` (256K context, multimodal, tool calling — default), `kimi-k2.5`, `kimi-k2` (reasoning), `kimi-k2-thinking` (chain-of-thought), legacy `moonshot-v1-8k/-32k/-128k`. Settings → Providers → Kimi subtab. WP.org compliance docs updated with Kimi, OpenRouter, and DigitalOcean service disclosures.

* **Agent Client Protocol (ACP) Server.** Full ACP standard enabling external AI clients (Zed, JetBrains, Neovim, Claude Desktop) to natively drive NV oOS assistants over JSON-RPC 2.0 + HTTP/SSE. Core: `WP_MCP_AI_ACP_Server`, `WP_MCP_AI_ACP_JSONRPC_Dispatcher`, `WP_MCP_AI_ACP_Session_Manager`, `WP_MCP_AI_ACP_Session_Bridge`, `WP_MCP_AI_ACP_Transport_HTTP`. `/.well-known/ai-peer` extended; `enable_acp_server` + `acp_require_approval` toggles in Orchestration → Settings. PHPUnit coverage scaffolding in `tests/acp/`.

* **MCP Bridge (`bin/mcp-bridge.js`).** Node.js stdio-to-HTTP relay for Claude Desktop, Cursor, Zed. Bridges MCP stdio transport to the plugin's HTTP + SSE endpoint.

* **Unix Theory Phase P7 — Folder README convention.** Every PHP-bearing `includes/` subdirectory ships a `README.md`. Enforced by `composer run docs:check-folder-readmes`. Completes P0–P7.

* **GDPR — JetEngine Privacy Exporters.** Privacy exporter classes for JetEngine CCT data (transcripts, agent memory, approval queue entries) via `wp_privacy_personal_data_exporters`.

* **Security hardening (5 patches).** Settings-key encryption + admin-UI masking (#4990); webhook secret enforcement (#4988); SSRF hardening via `wp_safe_remote_get` (#4991); attachment URL scheme allowlist (#4975); client-log debug-gate (#4984).

* **Chat Bubble / Test Model UI sweep (13 PRs).** Self-init via `wpMcpAiChatInit.init(scope)`; `kses_chat_output()` preserves form/button/input controls; Test Model submission restored; panel-fit + scoped CSS; bubble re-init isolated; submit button fixed inside outer page forms; unified team chat response normalization.

* **Asset Inventory.** Discover Assets button restored; `discover_assets` gains debug logging + Jest coverage.

= 1.1.18 - May 14, 2026 =

Bumped to 1.1.18 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`. Tool counts remain reconciled at ~195 base / ~635 Pro / ~830 total — the live registry via `WP_MCP_AI_Tool_Registry::get_tools()` remains authoritative.

**Unix Theory Compliance Phases P0–P6 + DigitalOcean Serverless Inference + Async Chat Continuation + Jobs/Tasks Drawer + Toolkit MCP Servers Phase 7 Admin UI**

* **Unix Theory P0–P6 (Phases landed across this cycle):**
  * **P0/P1 — Canonical return envelope.** Tool-agnostic trait `WP_MCP_AI_Tool_Envelope` (`includes/tools/trait-wp-mcp-ai-tool-envelope.php`); `WP_MCP_AI_Tool_Chat_Response` composes it. New PHPCS sniff `WPMCPAI.Tools.CanonicalReturnEnvelope` (severity 5) warns on `array( 'success' => false, ... )` — visible under `composer run lint`, silent under `composer run lint:base`.
  * **P2 — Capability-fence audit.** All optional-dep touch-points verified fenced (Rank Math, WPCode, JetEngine, Elementor, WooCommerce); no Base→Pro reach-throughs.
  * **P3 — Data-contract metadata.** New optional `WP_MCP_AI_Tool_Data_Contract_Interface` (`get_data_contract() => array{produces?, consumes?}`). Tool-service appends `[Data contract: produces=X, consumes=A|B]` to the OpenAI function-calling description. Filter `wp_mcp_ai_tool_data_contract_description_suffix`.
  * **P4 — Tool lifecycle descriptor.** Optional 5th arg on `wp_mcp_ai_after_tool_execution`; helper `WP_MCP_AI_Tool_Lifecycle_Descriptor::build()` returns `{success, error_code, data_type, duration_ms}`. OTel spans gain `nvoos.tool.data_type` + `nvoos.tool.duration_ms`. 4-arg subscribers stay back-compat.
  * **P5 — Back-compat alias infrastructure.** `WP_MCP_AI_Tool_Registry::register_deprecated_alias()`, `get_deprecated_aliases()`, `resolve_deprecated_alias()`, `reset_deprecated_alias_invocations()`. Action `wp_mcp_ai_tool_deprecated_alias_invoked` fires once per request per slug. Aliases live in a separate map invisible to `build_tools_payload`. Sets up Tier-A decompositions for v1.3.0.
  * **P6 — Sanitize-at-entry sniff.** New PHPCS sniff `WPMCPAI.Tools.SanitizeAtEntry` enforces Gate 1 of the two-gate sanitisation rule. Codification: `docs/project/proposals/audits/P6-sanitize-escape-codification-2026-05.md`.

* **DigitalOcean Serverless Inference provider (new — 9th provider).** `WP_MCP_AI_DigitalOcean_Client` wraps the OpenAI-compatible API at `https://inference.do-ai.run/v1`. Chat completions, tool/function calling, JSON mode, SSE streaming, native `/embeddings`, model listing, reasoning passthrough. Settings → Providers → DigitalOcean subtab; Model Discovery `digitalocean` branch; Provider Diagnostics card with `GET /v1/models` probe; default embedding model `gte-large-en-v1.5`. DigitalOcean Agent endpoints (`*.agents.do-ai.run`) intentionally out of scope.

* **Async chat continuation (slices 1–6 complete).** Durable continuation store + dispatcher for async tool jobs, LLM re-entry, session frame buffer, SSE stream controller, chat.js client integration, Pro webhook notifier (`addons/pro/includes/services/class-wp-mcp-ai-pro-chat-continuation-notifier.php`), OTel hooks + Jest tests. Plan doc `docs/features/chat/async-continuation.md`.

* **Jobs/Tasks Drawer + cron-status (PRs A–G complete).**
  * Inline job progress card (BEM `.wp-mcp-ai-job-card__*`) — progress bar, ETA, step list, Cancel/Retry buttons; feature-gated via `state.config.inlineJobCard`. Subscribes to `wpMcpAiJobBus` events (`job:started`, `job:step`, `job:progress`, `job:completed`, `job:failed`, `job:cancelled`).
  * New REST routes `POST /mcp-ai/v1/cron-status/{job_id}/cancel` and `.../retry`. Async-executor gains `cancel_job()`, `retry_job()`, `is_owned_by()`. Actions: `wp_mcp_ai_job_cancelled`, `wp_mcp_ai_job_retried`.
  * Tasks Drawer + toasts in chat shortcode; default on via filter `wp_mcp_ai_chat_tasks_drawer`. localStorage key `wp_mcp_ai_tasks_{assistantId}` (max 200 entries).
  * Five new OTel hooks (`wp_mcp_ai_chat_jobs_snapshot|stream|cancel|retry`) emit `nvoos.chat.jobs.*` OTLP spans.
  * Docs: `docs/features/chat/cron-status-integration.md`, `docs/developer/tool-development/registering-a-job-source.md`.

* **Toolkit MCP Servers Phase 7 admin UI.** New `WP_MCP_AI_Pro_Toolkit_MCP_Servers_Page` (slug `nvoos-pro-toolkit-mcp-servers`) — 5-tab admin page (Servers / Detail / Audit / Discovery / Help). Action hook `wp_mcp_ai_toolkit_mcp_server_toggled`. Observability card + assistant metabox links updated. `addons/pro/mcp-ai-wpoos-pro.php` load order fix so the toolkit page registers before the admin block.

* **JetEngine CCT memory mirror.** `retrieve_agent_memory` + `recall` now hydrate directly from the JetEngine CCT mirror when available; pipeline deduped to avoid double-suppression.

* **Security / maintenance.**
  * Bumped npm `langsmith` minimum to `>=0.6.0` (GHSA-3644-q5cj-c5c7).
  * Added `wp_read_video_metadata` guard (`media.php`) in Veo and Sora video tools to handle hosts without the helper preloaded.
  * Production autoload restored: `--no-dev --classmap-authoritative`; `vendor/composer/installed.json` (`dev: false`, `dev-package-names: []`) and `installed.php` (`dev => false`) patched manually.

**Agent surfaces refreshed.** All hidden folders that host coding-agent context (`.bmad/`, `.codex/`, `.context/`, `.devcontainer/`, `.github/agents/`, `.vscode/`, `.zed/`) refreshed in this release so contributors get consistent guidance regardless of editor or agent. The `toolkit-spa-maintainer` agent is now mirrored from `examples/agents/` into both `.github/agents/` and `.zed/settings.json` (13 profiles).

= 1.1.17 - May 10, 2026 =

Bumped to 1.1.17 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`. Tool counts remain reconciled at ~195 base / ~635 Pro / ~830 total — the live registry via `WP_MCP_AI_Tool_Registry::get_tools()` remains authoritative.

**WP.org Compliance Hardening + Chat SPA (all 7 phases) + Docs Hub v0.3.8 + Toolkit SPA Blueprint Phases 5–12 + Coverage Campaign + Dependabot Security Sweep**

*Fixed — WordPress.org Reviewer Findings (PRs #4892, #4902)*

* B3 — Inline script/style echoes removed; config blocks converted to wp_print_inline_script_tag(); telemetry CSS moved to wp_add_inline_style().
* B8 — Cache path moved from WP_CONTENT_DIR/cache/wp-mcp-ai to wp_upload_dir()['basedir']/wp-mcp-ai-cache.
* B10 — New WP_MCP_AI_User_Context_Helper::safe_set_current_user() validates get_userdata() and multisite membership before touching global state.
* B13 — wp_unslash() added to approval handler $_POST reads; phpcs:ignore annotations annotated with explanations.
* B1/B2/B5/B11/B12 — unescape-before-output patterns removed, dead WP < 5.7 branches deleted, permission callback gaps closed.
* 49/49 base AJAX handlers confirmed with check_ajax_referer(). Full evidence: docs/operations/compliance/WORDPRESS_ORG_COMPLIANCE_2026_05_09.md.

*Added — Chat SPA addon (addons/chat-spa/, v0.6.0 — all 7 phases)*

* React replacement for the legacy chat shortcode using Vercel AI SDK UI with a custom SSE adapter.
* Phase 2: tool-call cards + memory pills + admin embed (WP-Admin → NV oOS Chat).
* Phase 3: transcripts sidebar (load / save / delete); session key matches legacy chat.js format.
* Phase 4: memory drawer with Memories / Scope / Audit tabs; scope persisted in localStorage.
* Phase 5: HITL approval bar polling /mcp-ai/v1/approvals every 6 s during streaming.
* Phase 6: file attachments (5 MB per file, 10 MB total, 10 files max), regenerate, message branching.
* Phase 7: WP_MCP_AI_LEGACY_CHAT_JS constant (default true) gates the legacy shortcode; blueprint §20 migration guide.

*Added — Docs Hub addon (addons/docs-hub/, v0.1.0 → v0.3.8)*

* Remote-first defaults + tree-picker UX; chunked rebuild + CLI subcommand; mobile sidebar; RemoteAnchor; in-page link routing.
* SSRF hardening (resolve_public_ip via DNS A/AAAA); defensive remote_repos coercion.
* a11y: ARIA root attrs, skip-link, prefers-reduced-motion. Syntax highlighting via rehype-highlight + lowlight.
* NV_oOS_Docs_Hub_Sitemap_Provider (WP_Sitemaps_Provider); PageFooter (last_modified + edit-on-GitHub); admin repo-picker.js extracted.

*Added — Toolkit SPA Blueprint Phases 5–12*

* SPA a11y CI (spa-a11y.yml), bundle-size CI (spa-bundle-size.yml), i18n pass (wp.i18n external + wp_set_script_translations), expanded PHPUnit tests (Phase 7).
* Scaffolder auto-patches CI workflows on new addon creation (Phase 9).
* All 10 Tier-A toolkit-shell manifests complete (Phase 10).
* canvas-toolkit v0.2.0: whiteboard (tldraw v5), bpmn (bpmn-js), mermaid modes. document-editor v0.2.0: GrapesJS site-creator. media-studio Phase 4: image-editor, media-player, audio-waveform.

*Added — Build Pipeline*

* bin/build-plugin-zip.sh --wp-org flag: produces WP.org-compliant base-only ZIP (addons/, .zed, root *.md excluded).

*Security — Dependabot Alert Sweep (33 alerts)*

* Root: axios, basic-ftp, ip-address overrides bumped (3 alerts).
* addons/pro: axios bumped (3 alerts).
* addons/saas-controller: @wordpress/scripts, diff, esbuild, miniflare + webpack-dev-server overrides (17 alerts).
* addons/docs-hub: react-router-dom 7.5.3 → ^7.15.0 (2 alerts).
* addons/cloud-worker: @cloudflare/vitest-pool-workers, vitest, wrangler bumped (10 alerts).
* Dependabot extended to all addon manifests (4 npm + 4 composer watchers added).

*Tests*

* PHPUnit + Vitest coverage campaign (PRs #1–#11): 271 AJAX handlers covered; PHPUnit baseline + non-regression CI gate; Vitest scaffolding for all 6 SPA addons (~71 tests).
* New test files: test-user-context-helper.php, test-hooks-tool-lifecycle.php, test-hooks-chat-lifecycle.php, test-hooks-registry.php, test-security-regression.php, and Pro/service/REST controller suites.

= 1.1.16 - May 6, 2026 =

**SaaS Controller Addon (v0.1.0) + Structured Logging Integration**

*Added — SaaS Controller Addon (addons/saas-controller/)*

* Operator-side WordPress admin toolkit (WP-Admin → NV oOS SaaS, manage_options) for provisioning and managing the NV oOS Cloud control plane — Cloudflare Workers + D1 + KV + AI Gateway, Stripe billing, and OpenRouter — without leaving WP-Admin.
* Four admin tabs: Overview (React Credentials Wizard + masked-credentials fallback), Deployment (topology editor + Run Plan), Operations (HITL Apply + Drift Detector + Orphan Review + Webhook Events + Smoke Tests + Audit Log), Packages (credits surface).
* Phases 2–11 shipped: encrypted credential store (AES-256-CBC), deployment-config store, connection tester, read-only Cloudflare client, reconcile-plan generator (creates/updates/noops/orphans/errors), mutating Cloudflare client (D1/KV/AI Gateway/Worker upload), HITL-gated Apply (sync + background async), drift detector (manifest + post-apply fingerprint), orphan cleanup, Stripe webhook verifier (HMAC-SHA256, constant-time, 300 s replay guard), webhook event store (200-entry ring buffer, idempotent), audit log (200-entry ring buffer).
* REST namespace /wp-json/nvoos-saas/v1/ — all routes require manage_options except POST /webhooks/stripe (signature-gated). 19 routes covering credentials, deployment, plan, audit-log, smoke tests, apply (sync + async + orphans), drift, and webhooks.
* Key filters: nvoos_saas_controller_apply_token_ttl, nvoos_saas_controller_audit_log_max_entries, nvoos_saas_controller_audit_log_record, nvoos_saas_controller_webhook_events_max_entries, nvoos_saas_controller_apply_job_state_ttl, nvoos_saas_controller_worker_dist_path.
* See addons/saas-controller/README.md for the full implementation reference.

*Added / Improved — Structured Logging Integration (PR #4849)*

* WP_MCP_AI_Agent_Memory_CCT_Bridge — all bridge writes, CCT mirror failures, filter-suppressed writes, and deletions logged via WP_MCP_AI_Logger.
* WP_MCP_AI_Transcript_Mining_Job — structured logging for the full job lifecycle (enqueue, tick, completion, cancellation, all error paths).
* WP_MCP_AI_Logger integrated across Algorave, Canvas, Webchat, Fantasy Football, Graphify, SaaS Controller addons; admin (Run Timeline, Approvals, Settings Base); cost calculator; model catalog migration; workflow engine V2; harness layers; and more.
* New PHPUnit tests: test-agent-memory-cct-bridge-logging.php and test-transcript-mining-job-logging.php.

= 1.1.15 - May 5, 2026 =

**New providers (OpenRouter, DeepSeek), Orchestration Phases 1–7 re-landed, LLM Harnessing GA, 19 new slash commands, Memory Bridge G-series, Retroactive Transcript Mining, Graphify NV oOS data-source bridge, stability sweep**

*Added — New AI providers*

* **OpenRouter** — `WP_MCP_AI_OpenRouter_Client`, a unified OpenAI-compatible gateway in front of OpenAI, Anthropic, Google, Meta, Mistral, and others via a single API key. Selectable from Settings → Providers. PR #4840.
* **DeepSeek** — `WP_MCP_AI_DeepSeek_Client`, first-class provider with model selection and `reasoning_content` passthrough. PR #4820.
* **Kimi K2.6 + Qwen 3.6** — added to the model catalog and provider dropdowns. PR #4810.

*Added — LM Studio parity (May 2026 LM Studio capabilities)*

Real-time token streaming via native cURL SSE (#4839) plus full provider parity: native `/api/v0` endpoint opt-in (#4818), embeddings, bearer-token auth, capability-aware tool gating, `reasoning_content` passthrough, malformed-argument repair, TTL + structured-output pass-through, and improved `test_connection()` fallback to `/api/v0/models`. New filter: `wp_mcp_ai_lm_studio_stream_request_args`.

*Added — Orchestration roadmap Phases 1–7 (re-landed with JetEngine CCT init-priority fix)*

HITL approval queue (`WP_MCP_AI_Approval_Queue`, CPT `mcp_ai_approval`, REST `/mcp-ai/v1/approvals/*`), prompt-injection guardrail (Layer I, `WP_MCP_AI_Prompt_Injection_Detector`), structured-output guardrail, OTel span exporter, visual DAG builder, durable run store, trigger CPTs + webhooks, sub-agent dispatch, Pro vector-store adapter (openai/pgvector/qdrant), and Pro team budget manager (per-team daily caps). All CCT bootstraps now register on `init` at priority 11+ to avoid racing JetEngine's cache hydration. PRs #4816, #4821.

*Added — Observability UI*

Observability dashboard surfaced under the **Orchestration** tab (#4833). OpenTelemetry OTLP endpoint and token configurable under **Tools → Connections** (#4837).

*Added — LLM Harnessing Subsystem (Layers A-H)*

Seven opt-in per-request layers in `includes/harness/` improve response quality without changing existing tool behaviour: Layer A (Prompt/Cue Library with 7 named templates), Layer B (Reasoning Trace + self-consistency vote), Layer C (Tool Routing with preset_weights), Layer D (Retrieval fan-out + citation verification), Layer E (Self-Refine loop with cost caps), Layer F (Memory Scoping + PII Filter), Layer G (Eval Scheduler cron). Pro Layer H exports fine-tune curricula as OpenAI JSONL. Profile stored in `_wp_mcp_ai_harness_profile` post meta. Reference: `docs/features/llm-harness.md`.

*Added — 19 new slash commands (11 base + 8 Pro, 32 total)*

New base commands: `/jobs`, `/status`, `/cost`, `/diagnose`, `/tools`, `/skills`, `/preset`, `/model`, `/markup-stats`, `/remember`, `/forget`, `/scope`, `/compact`, `/context`, `/clear`, `/reset`, `/resume`, `/workflow`, `/sync-docs`, `/optimize-perf`. New Pro commands: `/schedule`, `/schedule-preset`, `/workflow-preset`, `/run`, `/agent`, `/mcp-app`, `/persona`, `/broadcast`.

*Added — Chat-client Memory Bridge (G-series completion)*

Memory Drawer with three tabs (Memories / Scope / Audit), auto-badge on memory-touching messages, SSE `memory_event` frame, pagehide auto-capture, drawer export. REST proxy at `/mcp-ai/v1/chat-memory/`. Three gates: `wp_mcp_ai_chat_memory_enabled` filter, per-user meta, and a new site-wide **Enable Chat-Client Memory** toggle in **Orchestration → Settings** (#4802).

*Added — Retroactive Transcript Mining*

`WP_MCP_AI_Transcript_Mining_Job` background worker with REST API (`/mcp-ai/v1/transcript-mining/jobs*`). New `transcripts` source on `mine_agent_memory` tool with provenance metadata and dedupe.

*Added — Graphify NV oOS data-source bridge*

Private CPTs, JetEngine CCT resolvers, MemPalace edges, and external `$wpdb` tables are now first-class Graphify data sources. A new **Sources (CPT / CCT)** tab on the Knowledge Graph settings page exposes per-source control. PR #4834.

*Added — Pro Packages Tier 5*

Five new NPM packages: `nvoos-client-tools`, `nvoos-chat-memory`, `nvoos-attachments`, `nvoos-cron-status`, `nvoos-transcription`.

*Added — DX*

* Custom devcontainer image for WordPress plugin development (#4811).
* `examples/agents/` roster mirrored as native Zed agent profiles in `.zed/settings.json` (#4808).

*Fixed*

* Transcript-mining queued job never executed — future cron timestamp + missing `spawn_cron()` call. Three-root-cause sweep (#4804, #4826).
* "Workflow not found" error on admin Workflows tab for orchestrator-managed workflows (#4803).
* `workflow-cpt` `map_meta_cap=false` blocked JetEngine on WP 6.1 delete_post notice (#4822).
* Graphify `get_settings()` infinite recursion causing 502 on admin page (#4835).
* Graphify Sources (CPT / CCT) tab missing from Knowledge Graph settings page (#4836).
* Graphify admin settings file PHP linting CI failure (#4838).
* Multi-agent dashboard TypeError when `primary_roles` post meta is unset (#4823).
* Nonce field-name mismatches breaking Generate Credential, Revoke, and Delete credential buttons (#4824, #4825).
* JetEngine CCT table prefix corrected to `jet_cct_` (underscores) in transcript repository and all direct SQL paths; chat channel SQL queries now backtick-quote hyphenated table names to satisfy MySQL (#4827, #4828, #4830).
* Site-health polyfill `wp_is_auto_update_forced_for_item` added before early-return guard (#4832).
* README TOC anchor links corrected (#4807).
* `/status` slash command PHP notice on malformed async health-check shape.

*Versioning*

Bumped to 1.1.15 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`. Tool counts remain reconciled at ~195 base / ~635 Pro / ~830 total — the live registry via `WP_MCP_AI_Tool_Registry::get_tools()` remains authoritative.

= 1.1.14 - May 2, 2026 =

**Agent Skills v2 (progressive disclosure + skill packs + remote catalogues), Markup Subsystem (Base), MemPalace Capture Framework Phases A + B1, Graphify CPT/CCT integration suite, follow-up fixes**

*Added — Markup Subsystem (Base, PR #4778)*

A new in-the-loop image / document markup system that lets tools pause the agentic loop, surface a Konva canvas widget in the chat UI for the user to draw on, and resume the same tool call with the rasterised mask / crop / region polygon.

* **Loop integration** — `WP_MCP_AI_Markup_Loop_Interceptor` short-circuits any tool that implements `WP_MCP_AI_Markup_Aware_Tool_Interface` and emits a `markup_elicitation` SSE frame instead of the tool result. The chat client persists a `request_id` and resumes the call once the user submits the markup. Master toggle: `wp_mcp_ai_markup_enabled` filter.
* **Chat canvas widget** auto-enqueued whenever the main chat bundle is on the page — supports `mask`, `crop`, and `region` modes against image targets.
* **Markup-aware tools** — `edit_openai_image` (`mask`), `crop_image` (`crop`), `edit_gemini_image` (`region`).
* **REST controller** — `/wp-json/mcp-ai/v1/markup/{request_id}` accepts a W3C Web Annotation envelope, runs `WP_MCP_AI_Markup_Validator` + `WP_MCP_AI_Markup_Rasterizer`, and re-invokes the source tool with the resulting artifacts in the execution context.
* **Settings UI** toggle under **NV oOS → Settings → General**.
* **Telemetry** — bounded option `wp_mcp_ai_markup_telemetry` aggregates per-tool / per-mode counters and last-seen timestamps for seven outcome buckets.
* **Slash command** `/markup-stats` (alias `/markup`) renders the summary as Markdown with `--verbose`, `--json`, and `--reset` flags.
* **Admin dashboard** under **NV oOS → Markup Telemetry** renders the same summary as a server-rendered HTML table with a colour-coded completion-rate card, per-tool / per-mode breakdowns, relative `last_seen` timestamps, and a nonce-protected `Reset counters` form.
* **Hooks** (4 actions, 4 filters): `wp_mcp_ai_markup_request_created`, `wp_mcp_ai_markup_submitted`, `wp_mcp_ai_markup_validated`, `wp_mcp_ai_markup_resolved`, `wp_mcp_ai_markup_enabled`, `wp_mcp_ai_markup_widget_payload`, `wp_mcp_ai_markup_mcp_elicitation`, `wp_mcp_ai_markup_rasterized_artifacts`. Documented in `docs/reference/hooks/hooks-reference.md`.
* **Daily cleanup** cron (`wp_mcp_ai_markup_cleanup`) prunes expired markup transients and orphan mask attachments.
* Reference: `docs/features/markup-subsystem.md`.

*Added — Agent Skills Phases 1–4 (PR #4771)*

* **Phase 1 — Bundled WP-developer skills**: 28+ new `SKILL.md` files curated from the MIT-licensed [Lonsdale201/wp-agent-skills](https://github.com/Lonsdale201/wp-agent-skills) catalogue under `addons/pro/includes/bundled-skills/`, covering WooCommerce (HPOS, payment gateways, REST API v4, shipping, Stripe, variations, customer & sessions, classic emails, coupons, product search/select), WooCommerce Memberships (access discounts, subscriptions linkage, hooks), WooCommerce Subscriptions (renewal scheduler, switching/gifting data model, hooks), JetEngine (dynamic visibility, listings callbacks, query builder custom types), JetFormBuilder (action events, external API, item decorator, messages, form actions, sidebar panels, settings tabs), and WP Rocket (cache invalidation, rejection filters). Base plugin gains a `wp-abilities-api` skill under `includes/bundled-skills/`. New `THIRD_PARTY_NOTICES.md` files in both `bundled-skills/` directories carry attribution and license text.
* **Phase 2 — Remote skill catalogues (Pro)**: new `WP_MCP_AI_Skill_Catalogue_Service` (`addons/pro/includes/services/class-wp-mcp-ai-skill-catalogue-service.php`) discovers `SKILL.md` files in registered public Git repositories using the GitHub trees API, supports `catalogue.json` manifests when present, caches manifests in 24-hour transients, and refreshes them daily via the `wp_mcp_ai_skill_catalogue_refresh` WP-Cron job. Pre-seeded with `Lonsdale201/wp-agent-skills` and `anthropics/skills`. New `WP_MCP_AI_Skill_Catalogue_REST_Controller` exposes admin-only endpoints under the `mcp-ai-pro/v1` namespace (`/catalogues`, `/catalogues/{id}/skills`, `/catalogues/{id}/install`, `/catalogues/{id}/refresh`). All fetches reuse the SSRF-safe HTTPS-only helper, the existing extension allowlist, and the decompression-bomb cap.
* **Phase 3 — Progressive disclosure (`load_skill` tool)**: each assistant gains a "Use progressive disclosure" checkbox on its Skills metabox. When enabled, the system prompt receives only a short `# Available Skills` catalogue (skill name + description), and the model calls the new base-plugin `load_skill({ name })` tool when it decides a skill applies — the full SKILL.md is then returned in the tool result. This dramatically reduces baseline context cost for skill-heavy assistants.
* **Phase 4 — Skill packs**: curated, named collections of related skills addressable as a single unit ("WordPress Developer", "Document Authoring", etc.). The Skill Manager admin UI gains tabs for browsing catalogues, managing packs, and editing individual skills.
* Filters: `wp_mcp_ai_skill_catalogue_manifest_ttl`, `wp_mcp_ai_skill_catalogue_refresh_cadence`.

*Added — MemPalace Capture Framework Phases A + B1*

* **Phase A — foundation** — base capture interface, lifecycle hooks, and shared time-source / tier-logging utilities, with a follow-up review fix for time consistency and tier-logging payload shape.
* **Phase B1 — five highest-leverage capture tools** that write into the durable `ai_agent_memories` Custom Content Type through the Phase 4a/4b bridge shipped in 1.1.13.
* See `docs/features/memory/AGENT-MEMORY-COMPLETE-GUIDE.md` for the unified MemPalace / Letta / Zep / mem0 / Cognee schema rationale.

*Added — Graphify CPT/CCT integration suite*

JetEngine custom post types and Custom Content Types are now first-class citizens across every Graphify surface.

* **Knowledge graph builds (#4779)** — JetEngine CPTs and CCTs are detected, structured (`cct_{slug}` nodes + `AUTHORED_BY` edges), and semantically embedded end-to-end through dedicated cache prefixes and cron actions.
* **Graph Explorer type filter** — JetEngine CPTs and CCTs now appear alongside core post types in the Explorer's type filter.
* **Related-content widget + recommendations** expanded to all CPTs (audit follow-up).
* **Semantic extractor extended to JetEngine CCT items (#4781)**.
* **Re-index All Nodes** button on the embeddings tab now triggers a full re-index of every Graphify node.
* **Per-source detection counts + CCT skip reason** surfaced on the embeddings/diagnostics screens.
* **Settings persistence on tabbed admin page (#4784)** — Graphify settings now persist correctly across tab switches.
* JS escaping fix (#4780): extracted constant, hoisted filter, added a label-field filter for downstream customisation.
* `ucwords` for multi-word post-type slug fallback so `case_study` produces `Case Study` instead of `Case_study`.

*Added — Agent context system (.github/agents/ + examples/agents/)*

* `.github/agents/` is now a layered context surface — each `*.agent.md` carries only role-specific metadata + behavior and links to `AGENTS.md`, `CLAUDE.md`, and `.context/` for shared rules. Slim template at `.context/templates/agent-file-template.md`; copy-ready examples under `examples/agents/`.
* New 10-agent roster covers the full NV oOS surface (REST reviewer, security reviewer, WP.org compliance auditor, PHP-compat reviewer, tool author, slash-command author, chat-UI author, PHPUnit test author, agent-skill curator, addon maintainer, release engineer, docs maintainer). See `examples/agents/README.md`.

*Fixed*

* **Markup subsystem — server-side ownership check on admin fallback page** — a markup `request_id` issued for one user can no longer be opened by another.
* **Markup subsystem — null-safe hex color, best-effort hardening file writes** — review-pass hardening on the rasteriser path.
* **Graphify Memory Bridge stale "not installed" status (#4769)** — the orchestration dashboard's Phase 4a memory-bridge widget could report "not installed" even after the bridge had been activated, due to a stale-cache `bridge_active` recomputation path. Cache invalidation now runs on activation/deactivation and the widget re-reads the live status. Regression covered by `tests/test-orchestration-dashboard-stale-cache.php`.
* **Orchestration dashboard — JetEngine availability recomputed on cache hit** — `get_agent_memory_stats()` caches results for 5 min; both `bridge_active` (Graphify) and `persistent_storage.available` (JetEngine CCT) are now re-checked on cache hit so the dashboard no longer reports "not installed" for up to 5 minutes after the underlying plugin is activated.
* **Pro Mini App Builder — TMA bundle enqueue when `asset.php` is missing** — the Telegram Mini App bundle now enqueues correctly even when the build pipeline does not emit a sibling `asset.php` manifest, so the builder loads on a clean install.
* **cURL SSL error 60 fetching remote skill catalogues (#4772)** — the new catalogue-fetcher (Phase 2) could fail with `cURL error 60: SSL certificate problem` on hosts with outdated CA bundles when reaching `api.github.com` and `raw.githubusercontent.com`. The HTTP layer now uses WordPress's `wp_remote_get()` certificate bundle path consistently and surfaces a structured `WP_Error` instead of a fatal request failure when verification still fails.
* **"Dynamic require of dicom-parser" in Medical Imaging Viewer (#4773)** — the Pro Medical Imaging Viewer bundle could fail at runtime with `Dynamic require of "dicom-parser" is not supported`. The viewer now imports `dicom-parser` statically so the esbuild output no longer relies on a runtime CommonJS shim.
* **Stored embeddings display (#4787)** — the stored-embeddings admin display rendered incorrectly under certain dataset shapes; it now degrades gracefully and surfaces accurate counts.

*Build*

* **All distribution ZIPs rebuilt at v1.1.13 (#4775, #4782)** — `bin/rebuild-all-zips.sh` regenerated the four original (`mcp-ai-wpoos-base|pro|combined|core`) and four WordPress.org (`nvdigital-open-operator-system-oos-*`) packages plus the standalone toolkit add-on ZIPs (19 toolkit ZIPs in the v1.1.13 rebuild pass).
* **Production autoloader reaffirmed (#4774)** — `vendor/composer/installed.json` and the autoload classmap regenerated with `composer install --no-dev --classmap-authoritative` to confirm the production posture established in 1.1.13.

*Documentation*

* `docs/features/markup-subsystem.md` (new) walks through the end-to-end markup flow, REST contract, validator rules, rasteriser output shape, and observability surfaces.
* `docs/reference/hooks/hooks-reference.md` extended with the 4 markup actions + 4 markup filters.
* `docs/features/agent-skills.md` updated end-to-end with the Phases 1–4 narrative.
* `README.md`, `MAINTAINER_MAP.md`, `AGENTS.md`, `CLAUDE.md`, and `.github/copilot-instructions.md` refreshed with v1.1.14 and reconciled tool counts (~195 base / ~635 Pro / ~830 total — the live registry via `WP_MCP_AI_Tool_Registry::get_tools()` remains authoritative).

*Versioning*

* Bumped to 1.1.14 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`.

= 1.1.13 - May 1, 2026 =

**OpenAI `gpt-image-2` (Images 2.0), Phase 4a/4b durable agent-memory bridge (MemPalace-inspired), AI Harmonization sub-toolkit, production-only Composer autoloader**

*Added*

* **OpenAI `gpt-image-2` (Images 2.0)** — first-class support and the new default image model across the base plugin and Pro image tools (was `gpt-image-1.5`). Existing sites with a saved `openai_image_model` setting are unaffected. New 2K aspect-ratio sizes for `gpt-image-2`: `2048x2048` (square 2K), `2048x1152` (16:9 widescreen), `1152x2048` (9:16 vertical). Cost / token-estimation tables and admin model dropdowns ("Images 2.0 (Recommended)") updated to match. Pro tools `generate_architectural_drawing`, `product_actualization`, harmonization base, and `generate_scene_background` default to `gpt-image-2`.
* **Phase 4a/4b — durable agent-memory bridge** — when JetEngine is active, every transient memory write is now mirrored into a durable `ai_agent_memories` Custom Content Type with a schema aligned to industry-standard agent-memory architectures: Letta / MemGPT (memory tier, verbatim immutability flag, expires_at TTL anchor), Zep (bi-temporal validity, source provenance), mem0 (importance, verbatim discipline, source tracking), Cognee, and [MemPalace](https://github.com/MemPalace/mempalace) (hierarchical scope via wing/room, verbatim-storage discipline). Transients remain the primary fast read path. New `wp_mcp_ai_memory_deleted` action; "Persistent (CCT) / Cache only" stat card on the agent-memory dashboard.
* **AI Harmonization sub-toolkit (Pro)** — 14 new Pro tools for cross-model output reconciliation. Admin docs cross-link the Architectural Design and other Pro toolkits.

*Changed*

* **Production-only Composer autoloader** — `composer install --no-dev --classmap-authoritative` (no separate `dump-autoload` invocation) regenerates the autoloader as part of `install`. `vendor/composer/installed.json` now reports `"dev": false` with an empty `dev-package-names` array — no dev references survive in the production tree. `vendor/composer/autoload_real.php` calls `setClassMapAuthoritative(true)`, so PSR-4 filesystem fallback lookups are skipped at runtime. Net classmap diff: −6,761 / +279 lines as `phpunit/`, `phpcs/`, `wp-phpunit/`, and other dev-only packages drop out of `vendor/`. The repo can now be cloned and used as a production WordPress plugin without an extra build step.
* **Source citations to MemPalace** — file headers across the agent-memory subsystem (`class-wp-mcp-ai-tool-store-agent-context.php`, `class-wp-mcp-ai-tool-wake-up-context.php`, `class-wp-mcp-ai-tool-mine-agent-memory.php`, `class-wp-mcp-ai-jetengine-agent-memories-cct.php`, `interface-wp-mcp-ai-embedding-provider.php`, `class-wp-mcp-ai-embedding-provider-openai.php`, `class-wp-mcp-ai-embedding-provider-ollama.php`, `class-wp-mcp-ai-vector-context-service.php`) now cite the upstream project URL so source attribution matches `docs/features/memory/AGENT-MEMORY-COMPLETE-GUIDE.md`.

*Tests*

* `tests/test-openai-image-tool.php` — new `test_gpt_image_2_is_recognized_and_default` covers the default, the `hd → high` quality remap, and the suppression of `response_format` on the wire. `test_image_model_supports_style` extended.
* `tests/test-jetengine-agent-memories-cct.php` (slug/schema/REST args/required fields/field-id ranges) and `tests/test-agent-memory-cct-bridge.php` (tier classifier, record build, filter mutation, delete-event payload). 13 new tests; 24 existing regression tests still pass.

*Version*

* Bumped to 1.1.13 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`.

= 1.1.12 - April 29, 2026 =

**Architectural Design Toolkit (Phases A–E), Graphify Federation/RAG, Tier 4 Browser-AI Runtime, Production Cleanup, Security Patches**

*Added*

* **Architectural Design Toolkit** — five-phase rollout: Phase A foundations refactor; Phase B regional-compliance + analysis tools (with PHPUnit suite and regional fixtures); Phase C EDGE/LEED scoring + Bill-of-Quantities + Value-Engineering options; Phase D IFC / gbXML interop + BIM Execution Plan + RFI / submittal logs; Phase E precedent library + semantic search + curated regional examples.
* **Production Cleanup admin buttons** — new controls under *Settings → Advanced → Data Management* safely clear test/runtime artefacts.
* **`plan_schedules_from_workflow` tool + Research & Add Schedule admin page** — base-plugin workflow-to-schedule planner.
* **Graphify Phases 1–5** — connector foundations + Woo / CSV / Webhook (Phase 1); SaaS connectors HubSpot, GitHub, Slack, Google Drive, Jira, Zendesk, M365/SharePoint, ServiceNow (Phase 3, Pro); Generic GraphQL, Generic SQL (read-only), and S3 remote drivers (Phase 4, Pro); schema.org auto-typing, embeddings-on-ingest, field-mapping admin UI with live validation (Phase 5); remote sources, federation, vector embeddings, and RAG retrieval.
* **Algorave** — safe guest access for the live coder shortcode.
* **Tier 4 browser-AI runtime packages** — `llm-worker`, `model-loader`, and `transformers-client` NPM packages for in-browser AI.
* **`WARRANTY.md`** — formal warranty, liability, and safe-use notice; cross-referenced from `README.md` and `SECURITY.md`.

*Changed*

* **TCPDF extracted into `oos-toolkit-tcpdf` addon** — removed from the combined ZIP with classmap cleanup; vendor-only supplement toolkits require PHP 8.1+.
* **AV-clean deploy tooling** — new `bin/strip-dev-files.sh` and expanded `.gitattributes` `export-ignore` rules; AV-triggering payload literals in nefarious-monitor tests obfuscated to keep regression suites scannable.
* Composer / vendor regenerated as production classmap-authoritative; Pro vendor rebuilt for `phpoffice/phpspreadsheet` 5.7.0 + `symfony/polyfill-mbstring` v1.37.0.

*Fixed*

* **Graphify** — `do_settings_sections_filtered()` calls now correctly prefixed with `self::`.

*Security*

* **`phpoffice/phpspreadsheet` bumped to ^5.7.0** to patch HTML Writer XSS.
* **`uuid` overridden to `>=14.0.0`** to fix `GHSA-w5hq-g745-h8pq`.

*Version*

* Bumped to 1.1.12 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `package-lock.json`, `readme.txt` Stable tag, and `CHANGELOG.md`.

= 1.1.11 - April 27, 2026 =

**WordPress.org Compliance Hardening — readme metadata, slug-aware build pipeline, and verification gates**

*Fixed*

* **Inconsistent tool count in readme** — The headline description and the Base Plugin section now both report `250+ tools`, matching the Tool Registry screenshot caption and the audited `tool-reference.md` figure.
* **Missing canonical `mcp` tag** — `Tags:` line now includes `mcp` alongside `ai assistant`, `openai`, `chatbot`, `automation` (5 tags maximum, per WordPress.org guidelines). The MCP protocol is a primary feature and was previously undiscoverable in plugin search.

*Changed*

* **`bin/build-wordpress-org-from-base.sh`** — Added a per-package readme-normalization step that rewrites the WordPress.org support-forum URL to match each transformed slug (`nvdigital-open-operator-system-oos`, `…-pro`, `…-core`). The build now also runs a verification grep at the end of `transform_package()` and exits non-zero if any legacy `wp-mcp-ai` slug or unrewritten `mcp-ai-wpoos` text-domain reference survives in `readme.txt`. Prevents the metadata regressions silently re-entering future releases.
* **`bin/review-zips.sh`** — Asserts the same readme invariants when auditing already-built `.zip` packages, so a stale build can no longer pass review.

*Documentation*

* **`docs/operations/compliance/WORDPRESS_ORG_PLUGIN_CHECK_REPORT.md`** and **`docs/operations/compliance/WORDPRESS_ORG_COMPLIANCE_FINAL_STATUS.md`** updated with the 1.1.11 status table and a note that source-level identifier prefix migration (`wp_mcp_ai_*` → slug-derived prefix, ~14k identifiers across base + Pro) remains scheduled for v2.0 with a coordinated options/postmeta/cron migration; it is not a WordPress.org submission blocker.

*Version*

* Bumped to 1.1.11 across plugin header (`mcp-ai-wpoos.php`), `WP_MCP_AI_VERSION` constant (`includes/bootstrap/constants.php`), `package.json`, `readme.txt` Stable tag, and `CHANGELOG.md`.

= 1.1.10 - April 27, 2026 =

**April 2026 Security Audit Summary, Production-Ready Vendor Autoload, Veo 3.1 Seed-Parameter Fix**

*Documentation*

* New [`docs/operations/compliance/SECURITY_AUDIT_2026_04.md`](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/operations/compliance/SECURITY_AUDIT_2026_04.md) — published summary of the April 2026 security & compliance code review (base plugin + Pro addon + 6 minor addons). Cross-references the 9 deliverables under `docs/project/audits/2026-04/`. Headline verdict: no Critical findings; 5 High (3 Fixed, 2 Partially Fixed); 14 Medium (all Fixed); 21 Low (14 closed); 10 Informational
* `docs/DOCUMENTATION_INDEX.md`, `docs/operations/compliance/README.md`, `docs/QUICK_REFERENCE.md`, and `docs/project/audits/2026-04/README.md` updated to cross-reference the new audit summary

*Changed*

* **Production-ready vendor autoload (PR #4733)** — `vendor/` regenerated with `composer install --no-dev --classmap-authoritative` (677 production classes); the plugin is now deployable from a clean clone without a separate `composer install` step. Local development still requires `composer install` to pull dev dependencies (PHPUnit, WPCS)

*Fixed*

* **Veo 3.1 `generate_veo_video` `INVALID_ARGUMENT` when `seed` is supplied (PR #4735)** — the `seed` parameter is now sent only to Veo 2.0 (`veo-2.0-generate-001`); Veo 3.1 (`veo-3.1-generate-preview`) rejects the parameter and the tool now silently drops it on that model

*Version*

* Bumped to 1.1.10 across plugin header, `WP_MCP_AI_VERSION` constant, `package.json`, `readme.txt` Stable tag, and CHANGELOG.md

= 1.1.9 - April 25, 2026 =

**Measurement Subsystem GA, PHPUnit 11 Upgrade (CVE Fix), Chart.js Handle Normalization, Graphify Addon Restore**

*Stock Metrics & Persistence*

* Tool-execution, chat-loop, agentic-loop, and SSE/stream metrics emitted through a single `wp_mcp_ai_register_metrics` registry — every signal carries a privacy tier, a direction (higher_is_better / lower_is_better / neutral), and a counter metric so dashboards cannot Goodhart a single dimension
* Persistent metric event store (`{prefix}mcp_ai_metric_events`) with `wp_mcp_ai_metric_retention_days` filter (default 30 days) and table dropped on uninstall when `Delete data on uninstall` is enabled
* Dashboard time-range selector and persisted-metric panel under **Tools → Measurement**

*Eval Harness*

* Suites + cases registered via `wp_mcp_ai_register_eval_suites`; runner enforces verifier-independence against the suite's `generator_context` so a judge cannot share provenance with the candidate
* Pro rubric presets (`prompt_adherence`, `json_schema`, `citation_presence`) and counterfactual runner shipped — `WP_MCP_AI_Eval_Runner::run_counterfactual()` flags measurement invalidity when the verifier fails to prefer the candidate over a degraded variant

*CLI & Regression Alerting*

* `wp mcp-ai measurement run <suite>` — runs a registered suite using a generator callable resolved through the `wp_mcp_ai_cli_measurement_generator` filter; persists the run summary and emits `eval.suite.pass_rate`
* `wp mcp-ai measurement alert-check <suite> [--window=N] [--webhook=<url>]` — exits 2 on regression and emits `eval.suite.regression.count` per offending metric; webhook failures never mask the exit code so CI cannot silently mark a regression as green
* `wp mcp-ai measurement list-runs <suite>` — formatted `table|json|yaml|csv` output of persisted run history
* New stock metrics: `eval.suite.pass_rate` (gauge) and `eval.suite.regression.count` (counter), each tagged with the suite slug and the offending metric

*GA Polish*

* Contextual help tabs on the Measurement dashboard (overview / metrics / privacy / cli) — extensible via the `wp_mcp_ai_measurement_help_tabs` filter
* Reference snippets shipped under `assets/examples/measurement/`: a custom rule verifier, an eval-suite registration, and a CLI generator callable
* Documentation: `docs/reference/measurement/README.md`, `docs/reference/measurement/rollout-plan.md`, and `docs/reference/measurement/goodhart-checklist.md` updated through PR 11

*Security & Tooling*

* **PHPUnit upgraded to 11** with WordPress-compatibility patches to fix argument-injection vulnerability **GHSA-qrr6-mg7r-m243**; `@dataProvider` docblocks migrated to attributes; CI PHP bumped 8.1 → 8.2 (PHPUnit 11 requires PHP ≥ 8.2)
* `patches.lock.json` regenerated to include phpunit and wp-phpunit-phpunit10 patches
* WPCS test-suite cleanup — 83 lint errors resolved in `tests/test-provider-client-adapters.php`
* Production autoload classmap regenerated with `composer install --no-dev --classmap-authoritative`

*Frontend & Addons*

* **Chart.js handle normalization** — every admin screen now enqueues a single `wp-mcp-ai-chartjs` script handle (ECA dashboard, Schedule Manager, Agent Command Center, Measurement dashboard) to avoid duplicate registrations and version drift
* **Graphify addon v0.5.0 restored** — WordPress Knowledge Graph addon, living under `addons/graphify/`, is back in the distribution after a short revert cycle

*Documentation*

* New `docs/reference/orchestration/ORCHESTRATION_REFERENCE.md` — single authoritative reference for the orchestration layer (all 10 workflow presets, 13 resource presets with full settings matrices, PSO algorithm, tool-execution orchestrator, load balancer, reasoning controller, multi-agent system, health monitoring, budget enforcement, hooks / filters, storage keys, admin UI, and service file index)
* Version bumped to 1.1.9 across plugin header, `WP_MCP_AI_VERSION` constant, readme.txt stable tag, and CHANGELOG.md

= 1.1.8 - April 15, 2026 =

**Erlang C Queuing Theory Tools, Full Tool-Reference Audit**

*Erlang C Workforce Management Tools*

* 4 new tools in the base plugin (no Pro addon required) built on the Erlang C formula
* `calculate_erlang_c` — general-purpose staffing solver: given arrival rate, average handle time, and target SLA returns agents needed, probability of waiting, avg wait time, and utilisation
* `erlang_c_concurrency_advisor` — reads plugin session telemetry and returns a data-driven recommendation for the Max Concurrent Sessions setting
* `erlang_c_staffing_advisor` — multi-channel staffing with chat concurrency multiplier, bot-deflection-rate adjustment, and optional NICE WFM / Genesys / Verint / Calabrio endpoint integration
* `erlang_c_queue_health` — real-time SLA monitoring: polls a contact-centre REST endpoint, fires `wp_mcp_ai_queue_alert` action on breach, stores snapshots in JetEngine CCT
* New `wp_mcp_ai_queue_alert` action hook for SLA breach notifications — full parameter schema documented in `docs/reference/hooks/hooks-reference.md`
* Shared helper class `WP_MCP_AI_Erlang_C` with `erlang_c()`, `avg_wait_time()`, `min_agents_for_service_level()`, and `service_level()` static methods

*Documentation*

* `docs/reference/tools/tool-reference.md` fully audited — all 250+ tools in `load_default_tools` (base + extended) now documented
* 14 new sections added to tool-reference.md: OpenAI file/model management, text embeddings & vector stores, multi-agent orchestration, agent memory management, reasoning & code analysis, deep research, browser-native AI (client-side NLP), Yahoo Fantasy Football toolkit, Newsletter plugin integration, WP All Import/Export integration, Flowhub cannabis dispensary, PayHere payment gateway, and Erlang C queuing tools
* New feature guide `docs/features/erlang-c-staffing-tools.md` with industry standards table, usage scenarios, and helper class API reference
* `docs/reference/hooks/hooks-reference.md` — added `wp_mcp_ai_queue_alert` section with full `$snapshot` schema and Slack/webhook usage example
* `docs/QUICK_REFERENCE.md` — updated to v1.1.8 with Erlang C in Recent Updates
* `docs/DOCUMENTATION_INDEX.md` — added April 15 update block and new feature doc entry

*Compliance*

* Full re-audit of base plugin against all 13 WordPress.org Plugin Developer Guidelines — all pass
* New compliance document `docs/operations/compliance/WORDPRESS_ORG_COMPLIANCE_2026_04_15.md` with detailed evidence for each guideline
* Pro Addon External Services (P1–P3: Replicate, ESPN Fantasy, Yahoo Fantasy) documented in readme.txt, clearly marked as not present in base plugin
* Version bumped to 1.1.8 across plugin header, constants, readme.txt, and CHANGELOG.md

= 1.1.7 - April 11, 2026 =

**MCP Protocol Completion, MCP Apps, CRE Debt Toolkit, Pro Professions/Teams, Compliance Hardening**

*MCP Protocol 2024-11-05 Completion (April 14)*

* Full MCP 2024-11-05 spec compliance — all 11 protocol methods now implemented
* `resources/read` — read resource content by URI with MIME-typed responses (text or blob)
* `prompts/get` — get full prompt content with system instructions and argument values
* `ping` — server liveness check
* `completion/complete` — argument autocompletion (enum/boolean for tools, slug matching for prompts)
* `logging/setLevel` — client-controlled log verbosity (8 standard levels, action hook: `wp_mcp_ai_mcp_logging_set_level`)
* `notifications/cancelled` — request cancellation handler (action hook: `wp_mcp_ai_mcp_request_cancelled`)
* JSON-RPC batching — process up to 20 messages per batch (configurable via `wp_mcp_ai_max_batch_size` filter)
* Tool annotations — maps `WP_MCP_AI_Tool_Capability_Flags_Interface` to MCP hints (`readOnlyHint`, `destructiveHint`, `idempotentHint`, `openWorldHint`)
* `Mcp-Session-Id` session management — transient-backed session state with 1 hour TTL
* Comprehensive test suite for all new methods (`test-mcp-protocol-completion.php`)

*New Features*

* MCP Apps (SEP-1865) — Per-assistant remote MCP server connections (up to 10 per assistant) with JSON-RPC 2.0 tool bridging, transient-cached discovery, admin metabox, and REST endpoints
* CRE Debt & Securitization Pro Toolkit — 57 new tools across 5 modules (Originations, Underwriting, CMBS, Debt Fund, Asset Management) with shared financial calculator engine
* CRE Debt CPT/CCT infrastructure with Chart.js admin dashboard
* 36 new pro toolkit professions across 5 knowledge bases (CRE debt, financial services, digital media, business operations, specialized services)
* 17 new team configurations including 7 CRE debt lifecycle teams and 10 cross-functional pro toolkit teams
* Total professions: 296 (was 259). Total teams: 100
* Assistant tool presets updated with new pro toolkit tool slugs

*WordPress.org Compliance (April 9–11)*

* Fixed 2 broken URLs in readme.txt External Services section (Trade.gov, Mailjet)
* Corrected 13 base tool capability flags from `local-only` to `external-api` (tools making external HTTP calls)
* Restricted CLI assistant export to dedicated uploads subdirectory (`uploads/mcp-ai/exports/`)
* Removed sync-docs file write to plugin/theme directories
* AJAX capability checks added — `dismiss_directory_notice` and `dismiss_price_notice` require `manage_options`
* $_POST sanitisation hardened — `sanitize_key()` on keys and `sanitize_text_field( wp_unslash() )` on values
* Missing closing class braces fixed in vision-object-localization and vision-product-search tools
* Full proactive audit passed — ABSPATH guards, text domain, CDN scripts, obfuscation, redirects, nonces, SQL, sanitization

*Algorave Audio Fixes (April 8–11)*

* AudioContext synchronous resume within user-gesture handler before async operations
* channelCount=0 proxy fix — data descriptor for maxChannelCount clamped to [1,32] with eager initializeAudioOutput
* Visualizer AnalyserNode connection timing fixed across 5 PRs
* Async aliasBank CDN redirect and unhandled rejection fixes

*Security*

* nodemailer updated to 8.0.5 (SMTP CRLF injection fix)
* basic-ftp updated to 5.2.1 (CRLF command injection fix)
* mathjs and langsmith updated for security vulnerabilities

*Build*

* Production classmap regenerated via `composer install --no-dev --classmap-authoritative`
* All 30+ distribution ZIPs rebuilt for v1.1.7
* CLAUDE.md excluded from plugin ZIP builds

= 1.1.6 - April 2026 (Updated April 6) =

**A2A Protocol, JetEngine MCP, Agent Command Center, Chat Bubble Widget**

* JetEngine 3.8 MCP Server integration — 7 new Pro tools for CPT/taxonomy/meta field creation via JSON-RPC 2.0
* Agent-to-Agent (A2A) protocol — `/.well-known/agent.json` discovery, task state machine, push notifications
* Agent Command Center dashboard — 7 tabs with KPI cards, analytics, approvals, uptime monitoring
* Floating chat bubble widget for Elementor and Gutenberg — 4 positions, dark mode, WCAG keyboard nav
* Anthropic & Gemini subscription tier support with custom base URLs
* ECA Pro Toolkit — 24 new tools across 8 categories plus 4 upgraded tools
* Image validation tools for product actualization and vehicle estimates (A–F ratings)
* 5 new agent workflow presets (supervisor, pipeline, swarm, hierarchical, review QA)
* Chat UI sub-agent panel with agent cards, workflow tracker, delegation notices
* Enterprise TMA templates — 5 inline templates upgraded to 5-tab architecture
* New Shopify Shop TMA (React SPA) + critical Shopify Jewelry TMA fixes
* Per-connection TMA URL routing for multi-bot Telegram setups
* Schedule preset install overrides for `assistant_id` and `credentials`

**Security**

* SQL query hardening — `$wpdb->prepare()` replacing raw interpolation in 5 files
* Guest token TTL wired to admin setting with absolute max (7 days) enforcement
* Output escaping fix — shortcode content via `wp_kses_post()`
* Removed unsafe `urldecode()` after `sanitize_text_field()`
* Lodash security vulnerability fix in pro addon

**Bug Fixes**

* `execute()` signature compatibility fix for 7 JetEngine MCP tool classes
* Analytics tab wired to actual hooks with real per-agent metrics
* TMA React imports from `react` directly (not `@wordpress/element`)
* Multiple TMA auth, session, and white screen fixes
* Model pricing auto-update for missing CCT models

= 1.1.6 - April 2026 =

**WordPress.org Compliance — Final Pass Before Resubmission**

* Optional component downloads now require explicit opt-in consent (admin notice with Download button)
* All "Powered by" / credit attribution gated behind explicit administrator opt-in setting
* Fixed 3 invalid URLs in External Services section (ReliefWeb, NV Digital Services)
* Updated Symfony packages to 6.4.36 (cache, validator, http-client)
* Added ITA Tariff Rates API to External Services documentation
* CLI export command restricted to WordPress uploads directory (security hardening)
* Field-specific sanitization for `register_setting()` — API keys/secrets preserved correctly
* REST API `/no-sse` endpoint uses correct `permissions_check_assistant_list` callback
* JSON input from `$_POST` now sanitized with `wp_mcp_ai_sanitize_recursive()` after decode
* Cookie names and values sanitized before forwarding in JetEngine tool handlers
* Full 13-guideline compliance audit completed and verified
* NVIDIA NIM added as 8th AI provider in Getting Started wizard

**Security**

* Fixed brace-expansion zero-step sequence DoS (CVE-2026-33750)
* Fixed serialize-javascript CPU exhaustion (CVE-2026-34043)

= 1.1.5 - March 2026 =

**New: NV oOS Canvas Addon**

* New standalone `nvoos-canvas` WordPress plugin distributes the platform-specific canvas npm binary (Linux-only, ~50 MB compressed) as a separate, optional install
* CI builds and commits `nvoos-canvas-linux-x64.zip` and `nvoos-canvas-linux-arm64.zip` to `build/`
* OCR service detects canvas via `NVOOS_CANVAS_PATH` env var; falls back to node_modules if addon absent
* Canvas admin install hint updated to `npm install canvas@2` with EACCES workaround for shared hosts
* New `canvas-service.js` Node.js service supports `generate` (canvas spec) and `chart` (Chart.js) actions

**Embedded LLM (Pro Addon)**

* Moved `WP_MCP_AI_Embedded_Client` and `WP_MCP_AI_Embedded_Model_Ajax` from `includes/` to `addons/pro/includes/`
* Base plugin language model router uses `class_exists()` guard and falls back when Pro is absent
* Added Gemma 2 2B Instruct (`gemma-2-2b-it-q4_k_m`) as 4th server-side GGUF model; set `gemma-2-2b-it-q4f16_1-MLC` as client-side WebLLM default
* `create_soname_symlinks()` creates SONAME symlinks after extraction; falls back to `copy()` when `symlink()` is blocked (e.g., Cloudways)
* `get_shared_libs_status()` calls `create_soname_symlinks()` on every status check to auto-repair missing SONAMEs
* `sanitise_binary_filename()` uses `[A-Za-z0-9._-]` allowlist to preserve `.so.X.Y.Z`-style filenames
* `build_inference_command()` prepends `LD_LIBRARY_PATH` for reliable shared library resolution
* `test_connection()` uses stderr fallback for llama.cpp builds b8479+ that write `--version` to stderr
* Provider diagnostic page now shows resolved binary path and all co-located shared library filenames
* Fixed fatal `E_ERROR` when `symlink()` is in `disable_functions` on provider diagnostic page
* Added Re-install llama.cpp Binary button in embedded provider settings
* Added `WP_MCP_AI_Logger` integration to all key embedded client operations

**Embedded Chat Client — Streaming Fixes**

* `chat.js` now uses native `fetch + ReadableStream` for SSE (bypasses Ky's 30 s AbortController timeout)
* `send_sse_headers()` disables `zlib.output_compression`, calls `ob_end_clean()`, uses `wp_die()` — fixes ERR_HTTP2_PROTOCOL_ERROR on HTTP/2 connections
* `max_tokens` injected from `WP_MCP_AI_Resource_Manager` into shortcode config (no more hardcoded 2048 fallback)
* Elementor widget now always emits `enable_streaming` attribute so disabling streaming takes effect
* `disableForm()` scoped to input area and send button only — message bubble buttons remain clickable during streaming
* `WebLLMFunctionCallingClient` class definition deferred inside `waitForDependencies().then()` for reliable dependency resolution

**New Email Integrations (Pro)**

* New tool `send_mailgun_email` — transactional email via Mailgun API (US/EU regions; tags as array o:tag fields)
* New tools `send_brevo_email`, `manage_brevo_contacts`, `get_brevo_statistics` — Brevo email marketing and CRM via api-key header auth

**New WP-CLI Command Groups (Pro)**

* `wp mcp-ai pro status` — Pro addon version, license, and active toolkit summary
* `wp mcp-ai toolkit list/enable/disable` — manage Pro toolkits from CLI
* `wp mcp-ai connection list/get/test/delete` — manage Chat Channel connections
* `wp mcp-ai project list/get/create/delete` — manage AI project CPT entries
* `wp mcp-ai task list/get/create/complete/delete` — manage AI task CPT entries

**WordPress.org Compliance**

* Telemetry opt-in: activation tracking is now disabled by default; users must explicitly enable it via Settings → NV oOS → General → Enable Activation Tracking (Guideline 7)
* Removed Pro add-on gating from base tool registry; all base plugin tools load without license checks (Guideline 5)
* Improved `sanitize_settings_callback` to recursively sanitize nested array settings using `sanitize_textarea_field()` and `esc_url_raw()` (Guideline 6)
* Fixed 15 broken external service URLs in readme.txt (Guideline 2)
* Confirmed Pro addon is a genuine extension: no base plugin tools are gated behind a license check

**Bug Fixes**

* Fixed "tool_call_id did not have response messages" error: orphaned assistant `tool_calls` messages filtered out before next turn when `max_iterations` is reached
* Fixed DICOM UID filesystem paths: `sanitize_uid_for_path()` used instead of `sanitize_file_name()` to preserve dots in UIDs
* Added `WP_MCP_AI_Logger` to all 5 Ollama client methods — all concrete AI chat clients now fully logged
* Fixed Pro Workflow Builder webpack config (correct output path/entry name) and CI auto-commit of built assets
* Regenerated production classmap autoloader; removed stale gitlinks in `addons/pro/vendor/`

**Dependencies**

* Updated `symfony/cache` from 6.4.34 to 6.4.35
* Updated `symfony/validator` from 6.4.34 to 6.4.35
* Regenerated production classmap autoloader

= 1.1.4 - March 2026 =

**Security Hardening**

* Upgraded AES encryption to AES-256-GCM for stronger encryption of stored credentials
* Fixed finfo MIME detection to fail-closed (deny on detection failure rather than allow)
* Fixed OCR error responses that could expose internal path/stack information
* Fixed Discord webhook replay attack protection
* Enforced HTTPS for all external webhook and remote connections
* Fixed backup file path leak in file export handlers
* Added ZIP bomb protection to file upload handlers

**Chat Channels — Slack**

* Fixed Slack bot not responding to channel @mentions
* Slack auto-reply now uses mrkdwn formatting; channel settings surfaced on connection page
* Enhanced Slack channel type handling per 2025 industry standards

**Chat Channels — Google Chat**

* Fixed Google Chat bot not responding: route conflict, OIDC bypass, DM initial message handling
* Fixed Google Chat channel events not received when connection tests pass
* Fixed Google Chat auto-reply for DMs/mentions and connection test when OIDC is disabled
* Added Google Chat webhook diagnostic log to Settings page for easier connection troubleshooting

**Chat Channels — Microsoft Teams**

* Enhanced Teams webhook with cross-channel consistency improvements (Slack/Telegram parity)
* Extended Teams to support multiple simultaneous connections with per-connection setup guide
* Added Teams declarative agent manifest generation to Chat Channels admin page
* Microsoft OAuth 2.0 one-click connect: Azure AD client ID/secret, auto-refresh token

**Chat Channels — Telegram**

* Added typing indicator and rate-limiting enforcement for Telegram chat channel
* Dynamically integrate mcp-ai-slash-commands plugin into Telegram bot at runtime
* Added /vectorstore to Telegram /start message and admin slash command reference table

**Telegram Mini App**

* TMA doctor tab now uses the assistant assigned to the connection (not a hardcoded default)
* AI replies in TMA doctor and coach chat tabs rendered as formatted HTML via Markdown renderer
* Vitals log import fallback improved for partial-row edge cases

**AI Providers — Gemini**

* Gemini embedding: added gemini-embedding-001 model, output_dimensionality parameter, 9 new task types, per-request model override in batch calls

**Pro Toolkit**

* Product actualization tool: AI-powered provider-agnostic product integration using Gemini (gemini-2.5-flash-image) or OpenAI (gpt-image-1) as default mode; composite mode retained as legacy fallback
* Fixed JetEngine list_types returning null slugs/names when JetEngine returns incomplete type data
* Fixed wp_tempnam() undefined function error in pro tools by requiring wp-admin/includes/file.php
* Fixed consolidate & add page: singleton pattern, init registration, sanitize delegation
* Fixed HTML-to-PDF tool: load wp-admin includes before calling media_handle_sideload
* Fixed PDF generation: pdfkit, cheerio, docx, and exceljs now bundled into generate-*.bundle.js (no runtime node_modules needed)

**WordPress.org Compliance**

* Excluded .gitattributes hidden file from plugin distribution ZIPs
* Included composer.json alongside vendor/ directory in distribution ZIPs (plugin check requirement)
* Created languages/ directory so the Domain Path: /languages plugin header resolves correctly

= 1.1.3 - March 2026 =

**WordPress.org Compliance — Final Audit**

* Added `esc_attr()` escaping to 5 unescaped CSS class attribute echoes in admin pages (profession settings, team settings, slash commands dashboard, orchestration dashboard)
* Added `phpcs:ignore` with documented justification for safe JSON/CSS/script buffer echoes
* Added `ABSPATH` exit guard to 4 PHP files that were missing it (toolkit-metadata-mapping.php, filesystem-service.php, process-service.php, validator-service.php)
* Removed last hardcoded admin menu position (85 → null) from Pro Dashboard `add_menu_page()` call
* Reviewed and confirmed Telegram Mini App media tab changes (PR #4004) are fully compliant: `pathinfo()` cast to string, JS uses `escHtml()`, CSS changes only
* WordPress.org submission compliance status: **100% — READY FOR SUBMISSION**

**Telegram Mini App**

* Media tab now shows file-type extension badge (`.TXT`, `.PDF`, `.DOCX`, etc.) overlaid on file-type icon for non-renderable files
* Adds `ext` field (lowercase extension) to all `handle_media()` REST responses
* New CSS classes: `.tma-media-icon-emoji`, `.tma-media-ext-badge` (monospace pill with WCAG-compliant contrast)
* File icon layout updated to `flex-direction:column` for icon/badge stacking

= 1.1.2 - February 2026 =

**WordPress.org Compliance Fixes**

* Removed hardcoded admin menu positions from 5 locations (Assistant CPT, Team CPT, Profession CPT, AI Peer CPT, Main Admin Menu)
* Changed menu_position values from fixed numbers to null for automatic positioning
* Prevents conflicts with other plugins per WordPress.org guidelines
* Moved pro-only integration settings to pro addon (Mailjet, Google Analytics, Yahoo Fantasy, ESPN Fantasy)
* Base plugin now only includes settings for base tools
* Better architecture: Settings match tool location

**JetEngine CPT/Taxonomy AI Integration**

* AI Assistant Metaboxes: Automatically adds AI assistant metabox to all JetEngine CPT and taxonomy edit screens
* Research & Add Pages: Creates dedicated Research & Add submenu pages for each JetEngine CPT with AI-powered content creation
* Automatic Field Mapping: Dynamically maps all JetEngine meta fields (text, select, media, gallery, repeater, etc.) to form inputs
* Version Compatibility: Full support for JetEngine 3.7+ with compatibility layer for different API versions
* Settings: Two independent toggles - "Enable AI Assistant for JetEngine CPTs" and "Enable Research & Add Pages for JetEngine CPTs"

**Package Pre-Bundling System**

* Enhanced vendor directory pre-bundling for critical npm packages
* Added pdf-lib, puppeteer-core, pdfkit, docx, exceljs, qrcode, turndown, cheerio
* Eliminates need for npm install on production servers
* Faster deployment with packages ready out-of-the-box

**Product Research Page Fixes**

* Fixed admin hook detection pattern causing CSS/JS not to load on Product Consolidate page
* Fixed all workflow tabs displaying simultaneously
* Improved asset enqueuing priority and hook detection
* Removed duplicate "Research & Add" tab

**Pro Workflow Builder Stability**

* Fixed React asset loading and initialization issues
* Fixed double instantiation causing duplicate DOM elements
* Fixed initialization timing race conditions
* Fixed menu placement inconsistencies
* Fixed empty page display issue

**OAuth & API Connection Fixes**

* Fixed Google OAuth approval prompt not displaying to users
* Fixed Yahoo OAuth redirect URL construction issues
* Fixed Mailjet API authentication credential handling

= 1.1.0 - January 2026 =

**New Features**

* **DeepSeek V4 Multi-Agent Orchestration** - Comprehensive multi-agent coordination framework with 4 specialized agent roles (Planner, Executor, Critic, Specialist)
* **Agent Team Orchestrator** - Manages team composition and coordinated workflow execution with 5 aggregation strategies
* **3 New Agent Coordination Tools** - create_agent_team, delegate_to_agent, aggregate_agent_results
* **Social Media Analytics Toolkit** - Added 4 new analytics tools:
  * Get Cross-Platform Analytics - Unified metrics dashboard across Facebook, Instagram, Twitter, LinkedIn, YouTube
  * Track Hashtag Performance - Hashtag analysis with reach and engagement tracking
  * Competitor Analysis - Monitor and benchmark competitor social media metrics
  * Influencer Identification - Discover brand influencers based on reach and engagement criteria
* **Pro Toolkit Memory-Based Tracking** - Replaced hard 5-toolkit limit with transparent memory usage display
* **Cloudflare Image Models** - Added support for Flux-2 Dev, Leonardo Lucid Origin, and Phoenix 1.0 models
* **296 Profession Orchestration** - Intelligent agent role assignment via WP-CLI commands

**Bug Fixes**

* Fixed tool settings not persisting on Token Manager page (triple-sanitization issue)
* Fixed provider API keys being cleared on admin tab navigation (double-sanitization issue)
* Fixed team chat transcript recording for unified team and member chats
* Fixed "Apply Preset" button on Token Manager page
* Fixed HuggingFace Qwen3-Coder token limit errors
* Fixed Gmail OAuth redirect_uri_mismatch errors
* Fixed model dropdown when both base and Pro plugins are active

**Improvements**

* Pro Toolkit Infrastructure Phase 3 complete - All 11 toolkit settings pages implemented
* Social Media toolkit now includes 19 tools (15 publishing/insights + 4 new analytics)
* Multi-agent functionality: Up to 5 concurrent specialized agents (one per active toolkit)
* Documentation consolidation - Menu fixes consolidated, organized subdirectories
* Created 6 detailed fix documentation files
* Production-ready settings management with comprehensive backup and validation

= 1.0.0 =

**Initial Release**

* 74+ built-in tools for content, media, research, and site operations
* Multi-provider support: OpenAI, Gemini, NVIDIA NIM, Ollama, LM Studio
* Full MCP (Model Context Protocol) server implementation
* Modern chat interface with streaming responses
* 296 profession templates across 17 industry categories
* Comprehensive REST API
* SSE (Server-Sent Events) streaming support
* Rate limiting and usage tracking
* Capability-based access control
* WordPress multisite support
* Extensive documentation

= Development History =

This plugin has been in active development since October 2024. See the complete [CHANGELOG.md](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/CHANGELOG.md) for detailed development history.

== Upgrade Notice ==

= 1.1.15 =
**OpenRouter + DeepSeek** added as first-class providers; **Kimi K2.6 + Qwen 3.6** in model catalog. **LM Studio** gains native cURL SSE streaming. **Orchestration Phases 1–7** re-landed with JetEngine CCT init-priority fix: HITL approval queue, prompt-injection guardrail, structured output, OTel, DAG builder, durable runs, triggers/webhooks, sub-agents, Pro vector-store adapter, and team budget manager. **LLM Harnessing Subsystem (Layers A–H)** ships GA. **19 new slash commands** (11 base + 8 Pro). **Chat-client Memory Bridge G-series** complete with site-wide toggle. **Retroactive Transcript Mining** stuck-job root causes fixed. **Graphify NV oOS data-source bridge** with private CPTs, CCT resolvers, and MemPalace edges. Multiple stability fixes (transcript-mining, workflow tab, credential nonces, JetEngine CCT prefix, site-health polyfill). Safe upgrade.

= 1.1.14 =
**Markup Subsystem (Base)** — tools can now pause the agentic loop, surface a Konva canvas in the chat for the user to draw on, and resume with the rasterised mask / crop / region. Three tools (`edit_openai_image`, `crop_image`, `edit_gemini_image`) are markup-aware out of the box. New **NV oOS → Markup Telemetry** dashboard, `/markup-stats` slash command, and 4 actions + 4 filters. **Agent Skills v2** ships progressive disclosure (`load_skill` tool), curated skill packs, and remote skill catalogues (Pro). **MemPalace Capture Framework Phases A + B1** layer five capture tools onto the durable agent-memory bridge from 1.1.13. **Graphify** now treats JetEngine CPTs and CCTs as first-class citizens in the knowledge graph, Graph Explorer, related-content widget, and embeddings re-index path. Plus follow-up fixes to the orchestration dashboard, the Pro Mini App Builder enqueue path, the skill-catalogue cURL fetcher, the Pro Medical Imaging Viewer bundle, and the stored-embeddings admin display. Safe upgrade.

= 1.1.13 =
OpenAI **`gpt-image-2` (Images 2.0)** is now the default image model with native 2K aspect-ratio support. Phase 4a/4b adds a durable agent-memory bridge that mirrors transient memory into a JetEngine `ai_agent_memories` CCT (industry-standard schema; transients still primary read path). New AI Harmonization sub-toolkit (14 Pro tools). Production-only Composer autoloader so the repo can be cloned as a deployable plugin (`composer install --no-dev --classmap-authoritative` — no separate `dump-autoload`). Existing sites with a saved image-model setting are unaffected. Safe upgrade.

= 1.1.9 =
Measurement subsystem ships GA: stock metrics, eval suites, regression alerting, persistent metric store, and `wp mcp-ai measurement` CLI. New `mcp_ai_metric_events` table is dropped on uninstall when `Delete data on uninstall` is enabled. PHPUnit upgraded to 11 to resolve argument-injection CVE GHSA-qrr6-mg7r-m243 (test-suite only; affects CI/dev environments). No breaking changes for runtime plugin users; safe upgrade.

= 1.1.0 =
Major update with DeepSeek V4 multi-agent orchestration, 4 new Social Media Analytics tools, memory-based toolkit tracking, and 7 critical bug fixes. Recommended for all users.

= 1.0.0 =
Initial release. Welcome to Open Operator System!

== External Services ==

**IMPORTANT:** This plugin connects to various third-party services to provide AI functionality and optional features. All external services used by this plugin are documented below.

**📖 Additional Details:** For supplementary documentation about data transmission and legal requirements, see our [External Services Reference](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/docs/reference/EXTERNAL_SERVICES.md).

= AI Provider Services (Required - At Least One Must Be Configured) =

**1. OpenAI API**
* **Purpose:** Core AI functionality (chat, image generation, text-to-speech, embeddings)
* **Data Sent:** Chat messages, system prompts, file attachments, tool results
* **When:** Every time an AI assistant is used with OpenAI as the provider
* **Service URL:** https://api.openai.com
* **Terms of Service:** https://openai.com/policies/terms-of-use
* **Privacy Policy:** https://openai.com/privacy
* **Data Retention:** 30 days for abuse monitoring, then deleted (as of March 2023)

**2. Google Gemini API**
* **Purpose:** Core AI functionality (chat, image generation, embeddings, geospatial queries)
* **Data Sent:** Chat messages, system prompts, file attachments, tool results
* **When:** Every time an AI assistant is used with Gemini as the provider
* **Service URL:** https://generativelanguage.googleapis.com
* **Terms of Service:** https://ai.google.dev/terms
* **Privacy Policy:** https://policies.google.com/privacy

**2a. Google Gemini Semantic Retrieval API (Corpus / RAG)**
* **Purpose:** Native Retrieval-Augmented Generation (RAG) — store and query document corpora for grounded AI responses
* **Data Sent:** Corpus display names, document content uploaded to corpora, natural-language query strings; only transmitted when a corpus is configured for the assistant and the user sends a message
* **When:** Only when a Gemini assistant has a corpus name configured (optional feature, off by default)
* **Service URL:** https://generativelanguage.googleapis.com/v1beta/corpora
* **Terms of Service:** https://ai.google.dev/terms
* **Privacy Policy:** https://policies.google.com/privacy

**3. Anthropic API (Claude)**
* **Purpose:** Core AI functionality (chat, vision, document analysis)
* **Data Sent:** Chat messages, system prompts, file attachments, tool results
* **When:** Every time an AI assistant is used with Anthropic as the provider
* **Service URL:** https://api.anthropic.com/v1/messages
* **Terms of Service:** https://www.anthropic.com/legal/consumer-terms
* **Privacy Policy:** https://www.anthropic.com/legal/privacy
* **Data Usage:** Anthropic does not train models on API data

**4. Ollama (Self-Hosted)**
* **Purpose:** Privacy-focused local AI processing
* **Data Sent:** None (runs entirely on your server)
* **When:** When configured as AI provider
* **Service URL:** Your local server only (default: http://localhost:11434)
* **Terms of Service:** https://github.com/ollama/ollama/blob/main/LICENSE (MIT License)
* **Privacy Policy:** N/A — self-hosted software; no data leaves your server

**5. LM Studio (Self-Hosted)**
* **Purpose:** Local AI with function calling support
* **Data Sent:** None (runs entirely on your computer)
* **When:** When configured as AI provider
* **Service URL:** Your local computer only (default: http://localhost:1234)
* **Terms of Service:** Self-hosted software — see https://github.com/lmstudio-ai
* **Privacy Policy:** N/A — self-hosted software; no data leaves your computer

**6. Cloudflare Workers AI**
* **Purpose:** AI image generation and inference
* **Data Sent:** Image generation prompts, model inference requests
* **When:** When using Cloudflare AI tools
* **Service URL:** https://api.cloudflare.com/client/v4/accounts/{account_id}/ai/run/{model}
* **Terms of Service:** https://www.cloudflare.com/terms/
* **Privacy Policy:** https://www.cloudflare.com/privacypolicy/

**6a. NVIDIA NIM API**
* **Purpose:** Cloud AI inference via NVIDIA's optimized model platform (Llama, Mistral, Nemotron, and more)
* **Data Sent:** Chat messages, system prompts, tool results
* **When:** Every time an AI assistant is used with NVIDIA NIM as the provider
* **Service URL:** https://integrate.api.nvidia.com/v1 (default cloud endpoint; supports custom/self-hosted NIM endpoints)
* **Terms of Service:** https://www.nvidia.com/en-us/data-center/products/nvidia-ai-enterprise/eula/
* **Privacy Policy:** https://www.nvidia.com/en-us/about-nvidia/privacy-policy/

**6b. DeepSeek API**
* **Purpose:** Cloud AI inference via DeepSeek's OpenAI-compatible API (deepseek-chat, deepseek-reasoner, deepseek-coder)
* **Data Sent:** Chat messages, system prompts, tool definitions, and tool results
* **When:** Every time an AI assistant is used with DeepSeek as the provider
* **Service URL:** https://api.deepseek.com (default; supports custom base URL for proxies or regional endpoints)
* **Terms of Service:** https://platform.deepseek.com/terms
* **Privacy Policy:** https://platform.deepseek.com/privacy
* **Data Usage:** See DeepSeek's privacy policy for data handling details

**6c. OpenRouter API**
* **Purpose:** Unified OpenAI-compatible AI gateway routing to 200+ models across providers (OpenAI, Anthropic, Google, Meta, Mistral, and more) via a single API key
* **Data Sent:** Chat messages, system prompts, tool definitions, and tool results
* **When:** Every time an AI assistant is used with OpenRouter as the provider
* **Service URL:** https://openrouter.ai/api/v1
* **Terms of Service:** https://openrouter.ai/terms
* **Privacy Policy:** https://openrouter.ai/privacy
* **Data Usage:** See OpenRouter's privacy policy; requests may be routed to upstream provider APIs

**6d. Kimi (Moonshot AI) API**
* **Purpose:** Cloud AI inference via Moonshot AI's OpenAI-compatible API (Kimi K2.6, K2.5, K2, K2-Thinking, and legacy moonshot-v1-* models)
* **Data Sent:** Chat messages, system prompts, tool definitions, and tool results; token-count estimation requests (messages only, no user-identifying data)
* **When:** Every time an AI assistant is used with Kimi as the provider; token estimation runs before each request when configured
* **Service URL:** https://api.moonshot.cn/v1 (default; supports custom base URL for proxies)
* **Terms of Service:** https://platform.moonshot.cn/docs/policy/service-agreement
* **Privacy Policy:** https://platform.moonshot.cn/docs/policy/privacy-policy
* **Data Usage:** See Moonshot AI's privacy policy for data handling details

**6e. DigitalOcean Serverless Inference API**
* **Purpose:** Cloud AI inference via DigitalOcean's OpenAI-compatible serverless inference platform (Llama, DeepSeek-R1, GTE embeddings, and more)
* **Data Sent:** Chat messages, system prompts, tool definitions, tool results, and embedding requests (text only)
* **When:** Every time an AI assistant is used with DigitalOcean as the provider; embedding requests sent when vector-context features are active and DigitalOcean is the embedding provider
* **Service URL:** https://inference.do-ai.run/v1
* **Terms of Service:** https://www.digitalocean.com/legal/terms-of-service-agreement
* **Privacy Policy:** https://www.digitalocean.com/legal/privacy-policy
* **Data Usage:** See DigitalOcean's privacy policy; processed within DigitalOcean's infrastructure

**6f. Baseten API**
* **Purpose:** AI model inference provider for running open-source models (Llama, Mistral, etc.)
* **Data Sent:** Prompt text, conversation history, tool definitions
* **When:** When the Baseten provider is configured with an API key in plugin settings
* **Service URL:** https://inference.baseten.co/v1
* **Terms of Service:** https://www.baseten.co/terms-and-conditions/
* **Privacy Policy:** https://www.baseten.co/privacy-policy/

= Optional Third-Party Service Integrations =

These services are only contacted when specific tools/features are used:

**7. Hugging Face API**
* **Purpose:** Access to public machine learning datasets and AI model inference (text-to-speech, chat)
* **Data Sent:** Dataset queries and filters; text or chat prompts for model inference
* **When:** When dataset exploration tools or Hugging Face AI inference tools are used
* **Service URL:** https://router.huggingface.co/v1 (Inference Router / chat completions), https://datasets-server.huggingface.co (Datasets Server), https://api-inference.huggingface.co/models/ (legacy inference, if configured)
* **Terms of Service:** https://huggingface.co/terms-of-service
* **Privacy Policy:** https://huggingface.co/privacy

**8. Brave Search API**
* **Purpose:** Web search functionality for AI assistants
* **Data Sent:** Search queries provided by users or AI
* **When:** When the web search tool is called by an assistant
* **Service URL:** https://api.search.brave.com/res/v1/web/search
* **Terms of Service:** https://brave.com/terms-of-use/
* **Privacy Policy:** https://brave.com/privacy/browser/

**9. Open-Meteo Weather API**
* **Purpose:** Weather forecasts and historical weather data
* **Data Sent:** Location coordinates or city names
* **When:** When weather tools are used
* **Service URL:** https://api.open-meteo.com
* **Terms of Service:** https://open-meteo.com/en/terms
* **Privacy Policy:** https://open-meteo.com/en/terms (includes privacy information)

**10. ReliefWeb API**
* **Purpose:** Humanitarian disaster and emergency reports
* **Data Sent:** Search queries for disaster reports
* **When:** When ReliefWeb tools are used
* **Service URL:** https://api.reliefweb.int/v1/reports
* **Terms of Service:** https://reliefweb.int/terms-conditions
* **Privacy Policy:** https://reliefweb.int/terms-conditions

**11. WordPress.org API**
* **Purpose:** PHP version compatibility check for site health
* **Data Sent:** Current PHP version number
* **When:** When site health tools are called
* **Service URL:** https://api.wordpress.org/core/serve-happy/1.0/
* **Terms of Service:** https://wordpress.org/about/privacy/
* **Privacy Policy:** https://wordpress.org/about/privacy/

**12. Chart.js**
* **Purpose:** Chart visualization library for displaying data
* **Data Sent:** None — Chart.js is bundled locally within the plugin; no external CDN is contacted
* **When:** When chart generation tools create visualizations
* **Service URL:** N/A — Chart.js v4.5.1 is included locally in `assets/js/vendor/chart.min.js`
* **Terms of Service:** https://github.com/chartjs/Chart.js/blob/master/LICENSE.md (MIT)
* **Privacy Policy:** N/A — no external connection made

**13. DuckDuckGo Instant Answer API**
* **Purpose:** Fallback web search and instant answers
* **Data Sent:** Search queries
* **When:** When the web search tool uses DuckDuckGo as a search provider
* **Service URL:** https://api.duckduckgo.com/
* **Terms of Service:** https://duckduckgo.com/terms
* **Privacy Policy:** https://duckduckgo.com/privacy

**14. National Hurricane Center (NHC / NOAA)**
* **Purpose:** Active tropical storm and hurricane data
* **Data Sent:** None (read-only public data retrieval)
* **When:** When the NHC active storms tool is used
* **Service URL:** https://www.nhc.noaa.gov/CurrentStorms.json
* **Terms of Service:** https://www.weather.gov/disclaimer
* **Privacy Policy:** https://www.weather.gov/privacy

**15. Cloudflare API (Zone and Cache Management)**
* **Purpose:** CDN cache purging and DNS zone verification
* **Data Sent:** Zone IDs, cache purge requests, bearer token authentication
* **When:** When Cloudflare cache purge tools or zone verification features are used
* **Service URL:** https://api.cloudflare.com/client/v4/zones/
* **Terms of Service:** https://www.cloudflare.com/terms/
* **Privacy Policy:** https://www.cloudflare.com/privacypolicy/

**16. Gmail API & Google OAuth token exchange (Google)**
* **Purpose:** Email search and retrieval for AI assistants; server-side OAuth token exchange during Gmail OAuth setup
* **Data Sent:** OAuth access tokens, search queries, label filters; during OAuth setup: authorisation code and client credentials sent to the token endpoint
* **When:** When Gmail search tools are used after OAuth setup; OAuth code-exchange request is made once during the initial OAuth authorisation flow
* **Service URL:** https://gmail.googleapis.com/gmail/v1/ (Gmail API and profile lookup), https://oauth2.googleapis.com/token (OAuth token exchange)
* **Terms of Service:** https://policies.google.com/terms
* **Privacy Policy:** https://policies.google.com/privacy

**17. remove.bg API**
* **Purpose:** Background removal from images
* **Data Sent:** API key for account verification; images for background removal
* **When:** When the remove background tool is used
* **Service URL:** https://api.remove.bg/v1.0/
* **Terms of Service:** https://www.remove.bg/tos
* **Privacy Policy:** https://www.remove.bg/privacy

**18. Flowhub API**
* **Purpose:** Cannabis dispensary inventory and compliance management
* **Data Sent:** Client ID, API key, inventory queries
* **When:** When Flowhub inventory or compliance tools are used
* **Service URL:** https://api.flowhub.co
* **Terms of Service:** https://flowhub.com/terms-of-service
* **Privacy Policy:** https://flowhub.com/privacy-policy

**19. Plaid API**
* **Purpose:** Financial data integration and bank account connectivity testing
* **Data Sent:** Client ID, secret key, connection test requests
* **When:** When Plaid connection testing or financial tools are used
* **Service URL:** https://sandbox.plaid.com / https://production.plaid.com
* **Terms of Service:** https://plaid.com/legal/
* **Privacy Policy:** https://plaid.com/legal/

**20. PayHere API**
* **Purpose:** Payment processing for Sri Lankan merchants
* **Data Sent:** Merchant credentials, payment data
* **When:** When PayHere payment tools are used
* **Service URL:** https://www.payhere.lk/merchant/v1/
* **Terms of Service:** https://www.payhere.lk/terms
* **Privacy Policy:** https://www.payhere.lk/privacy

**21. Auth0 API**
* **Purpose:** Enterprise authentication and user management via Auth0
* **Data Sent:** OAuth tokens, user subject identifiers; JWKS public keys retrieved for JWT signature verification (no user data transmitted)
* **When:** When Auth0 integration is configured for authentication
* **Service URL:** https://{your-auth0-domain}/oauth/token (server-side POST: client credentials token generation); https://{your-auth0-domain}/.well-known/jwks.json (server-side GET: JWT public-key retrieval for bearer token validation); https://{your-auth0-domain}/api/v2/ (optional: user management API)
* **Terms of Service:** https://auth0.com/web-terms
* **Privacy Policy:** https://auth0.com/privacy

**22. Mubert Music API**
* **Purpose:** AI-generated music and audio track creation
* **Data Sent:** Music generation parameters (tempo, genre, duration), API key
* **When:** When music generation tools are used
* **Service URL:** https://music-api.mubert.com/api/v3/public/tracks
* **Terms of Service:** https://mubert.com/documents/mubert_website_tou.pdf
* **Privacy Policy:** https://mubert.com/render/docs/privacy-policy

**23. GDACS (Global Disaster Alert and Coordination System)**
* **Purpose:** Global disaster and emergency event data retrieval
* **Data Sent:** None (read-only public data retrieval)
* **When:** When the GDACS disaster events tool is used
* **Service URL:** https://www.gdacs.org/gdacsapi/api/events/geteventlist/MAP
* **Terms of Service:** https://www.gdacs.org/About/termofuse.aspx
* **Privacy Policy:** https://www.gdacs.org/About/overview.aspx

**23a. ITA Tariff Rates API (Trade.gov)**
* **Purpose:** Automated tariff rate lookups for international trade compliance (Pro addon feature)
* **Data Sent:** Country codes, product classification codes (HS codes), API key
* **When:** When the import duty lookup tool is used (requires ITA API key configuration)
* **Service URL:** https://api.trade.gov/v1/tariff_rates/search
* **Terms of Service:** https://developer.trade.gov/
* **Privacy Policy:** https://developer.trade.gov/ (ITA Developer Portal — U.S. government data; see site footer for ITA privacy information)

**24. Google Maps Platform API**
* **Purpose:** Geocoding, place search, place details, and autocomplete
* **Data Sent:** Location queries, coordinates, place IDs, API key
* **When:** When location/mapping tools are used
* **Service URL:** https://maps.googleapis.com/maps/api/
* **Terms of Service:** https://cloud.google.com/maps-platform/terms
* **Privacy Policy:** https://policies.google.com/privacy

**25. Meta / Facebook Graph API**
* **Purpose:** OAuth authentication and social media integration
* **Data Sent:** OAuth tokens, user queries, content data
* **When:** When Meta/Facebook integration is configured and used
* **Service URL:** https://graph.facebook.com/v18.0/
* **Terms of Service:** https://www.facebook.com/legal/terms
* **Privacy Policy:** https://www.facebook.com/privacy/policy/

= Plugin Services (NV Digital Solutions) =

**26. NV Digital Solutions Activation Tracking**
* **Purpose:** Anonymous plugin activation/deactivation analytics to understand usage patterns
* **Data Sent:** Hashed site URL (non-reversible SHA-256 HMAC using per-installation WordPress AUTH_KEY salt), plugin version, WordPress version, PHP version, locale, multisite status. No personally identifiable information is collected.
* **When:** Only when a site owner explicitly opts in via Settings → NV oOS → "Enable activation tracking". Tracking is **disabled by default** and requires explicit consent. Tracking is never sent from local/development environments.
* **Service URL:** https://nvdigitalsolutions.com/api/plugin-tracking/activation
* **Terms of Service:** https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/LICENSE (GPLv3)
* **Privacy Policy:** https://nvdigitalsolutions.com/privacy-policy
* **Opt-In:** Enable via Settings → NV oOS → "Enable activation tracking" or return `true` from the `wp_mcp_ai_enable_usage_tracking` filter. Tracking is OFF by default.

**27. NV Digital Solutions License Server & Optional Component Downloads**
* **Purpose:** (a) Optional license validation for future premium add-on support; (b) On-demand download of optional plugin components (profession-playbook knowledge base) hosted on GitHub releases to reduce base plugin ZIP size — downloads only occur after explicit administrator consent via an admin notice
* **Data Sent:** (a) License key, site URL, product identifier — only when a user manually enters and activates a license key; (b) Standard HTTP GET request with no user data — only the plugin version is embedded in the URL path
* **When:** (a) Only when a user manually enters and activates a license key; (b) Only when the site administrator explicitly clicks "Download Optional Components" in the admin notice (opt-in required, never automatic)
* **Service URL:** https://nvdigitalsolutions.com/api/plugin-tracking/activation (license/tracking server); https://github.com/nvdigitalsolutions/mcp-ai-wpoos/releases (optional component ZIP downloads from the plugin's own GitHub releases)
* **Terms of Service:** https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/LICENSE (GPLv3); https://docs.github.com/en/site-policy/github-terms/github-terms-of-service
* **Privacy Policy:** https://nvdigitalsolutions.com/privacy-policy; https://docs.github.com/en/site-policy/privacy-policies/github-privacy-statement

= Optional OAuth/Integration Services =

These services are only used if you explicitly configure OAuth integrations:

**28. GitHub API & GitHub OAuth token exchange**
* **Purpose:** Repository management, code search, issue tracking, and OAuth authorisation flow to connect the GitHub integration
* **Data Sent:** OAuth tokens, repository queries, commit data; during OAuth setup: client ID, client secret (as Basic Auth header), authorisation code, and redirect URI
* **When:** When GitHub tools are used after OAuth setup; the OAuth token exchange endpoint is called once per authorisation when a user connects their GitHub account
* **Service URL:** https://api.github.com (GitHub REST API); https://docs.github.com/en/apps/oauth-apps/building-oauth-apps/authorizing-oauth-apps (OAuth token exchange — server-side POST to exchange the authorisation code for access/refresh tokens)
* **Terms of Service:** https://docs.github.com/en/site-policy/github-terms/github-terms-of-service
* **Privacy Policy:** https://docs.github.com/en/site-policy/privacy-policies/github-privacy-statement

**29. Cloudways API**
* **Purpose:** Server management for Cloudways hosting customers
* **Data Sent:** OAuth tokens, server management commands
* **When:** When Cloudways tools are used after OAuth setup
* **Service URL:** https://api.cloudways.com/api/v1
* **Terms of Service:** https://www.cloudways.com/en/terms-of-service.php
* **Privacy Policy:** https://www.cloudways.com/en/privacy-policy.php

**30. QuickBooks API (Intuit)**
* **Purpose:** Accounting and financial data integration
* **Data Sent:** OAuth tokens, financial queries
* **When:** When QuickBooks tools are used after OAuth setup
* **Service URL:** https://appcenter.intuit.com/connect/oauth2 (OAuth authorize), https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer (OAuth token exchange), https://quickbooks.api.intuit.com/v3 (accounting data API)
* **Terms of Service:** https://accounts.intuit.com/terms-of-service
* **Privacy Policy:** https://www.intuit.com/privacy/statement/

**31. Mailjet API**
* **Purpose:** Email marketing and transactional email
* **Data Sent:** OAuth tokens, email campaign data
* **When:** When Mailjet tools are used after OAuth setup
* **Service URL:** https://app.mailjet.com/oauth/authorize (OAuth authorize), https://api.mailjet.com/v3/REST (email campaign API)
* **Terms of Service:** https://www.mailjet.com/legal/terms/
* **Privacy Policy:** https://www.mailjet.com/privacy-policy/

**32. Tavily Search API**
* **Purpose:** AI-first web search purpose-built for LLM agents and RAG pipelines; returns structured results including page excerpts and publication dates
* **Data Sent:** Search query string; sent only when Tavily is selected as the web search provider
* **When:** When an AI assistant uses the `web_search` tool and the provider setting is set to "Tavily"
* **Service URL:** https://api.tavily.com/search
* **Terms of Service:** https://www.tavily.com/terms
* **Privacy Policy:** https://docs.tavily.com/documentation/privacy

**33. Exa AI Search API**
* **Purpose:** Neural/semantic web search purpose-built for AI agents; returns full-text page content and metadata
* **Data Sent:** Search query string and search parameters (number of results, content type)
* **When:** When an AI assistant uses the `web_search` tool and the provider setting is set to "Exa"
* **Service URL:** https://api.exa.ai/search
* **Terms of Service:** https://trust.exa.ai/
* **Privacy Policy:** https://exa.ai/privacy-policy

**34. Perplexity AI API**
* **Purpose:** AI-powered web search that returns synthesised answers with inline citations
* **Data Sent:** Search query string, model identifier
* **When:** When an AI assistant uses the `web_search` tool and the provider setting is set to "Perplexity"
* **Service URL:** https://api.perplexity.ai/chat/completions
* **Terms of Service:** https://www.perplexity.ai/hub/legal/terms-of-service
* **Privacy Policy:** https://www.perplexity.ai/hub/legal/privacy-policy

**35. Google Cloud Vision API**
* **Purpose:** Image annotation, product visual search, and object localisation using Google's pre-trained Vision models
* **Data Sent:** Base64-encoded image data and API key
* **When:** When the `vision_product_search` or `vision_object_localization` tools are used
* **Service URL:** https://vision.googleapis.com/v1/images:annotate
* **Terms of Service:** https://cloud.google.com/terms/
* **Privacy Policy:** https://policies.google.com/privacy

**36. Google Drive API & Google OAuth (Google)**
* **Purpose:** Search and list files stored in a user's Google Drive; server-side OAuth token exchange and user-profile lookup during Google Drive OAuth setup
* **Data Sent:** OAuth access token and search query parameters; during OAuth setup: authorisation code and client credentials (token exchange), access token (profile lookup to confirm authorised email address)
* **When:** When the `search_drive` tool is used after Google OAuth integration is configured; OAuth code-exchange and profile requests are made once during the initial OAuth authorisation flow
* **Service URL:** https://www.googleapis.com/drive/v3 (Drive API), https://oauth2.googleapis.com/token (OAuth token exchange), https://www.googleapis.com/oauth2/v2/userinfo (Google OAuth profile)
* **Terms of Service:** https://policies.google.com/terms
* **Privacy Policy:** https://policies.google.com/privacy

**37. WordPress.com OAuth2 API (Gravatar)**
* **Purpose:** Validate WordPress.com / Gravatar bearer tokens to authenticate users against their WordPress.com or Gravatar profile
* **Data Sent:** OAuth bearer token (no user content)
* **When:** When the WordPress.com / Gravatar authentication integration is enabled and a bearer token is presented
* **Service URL:** https://public-api.wordpress.com/oauth2/userinfo
* **Terms of Service:** https://wordpress.com/tos/
* **Privacy Policy:** https://automattic.com/privacy/

**38. Yahoo OAuth2 API**
* **Purpose:** OAuth2 authorisation flow for Yahoo Fantasy Sports integration — exchanges an authorisation code for access/refresh tokens
* **Data Sent:** Client ID, client secret (base64-encoded in Authorization header), authorisation code, redirect URI
* **When:** Only when a user completes the Yahoo Fantasy Sports OAuth authorisation flow (optional integration, off by default)
* **Service URL:** https://api.login.yahoo.com/oauth2/get_token
* **Terms of Service:** https://legal.yahoo.com/us/en/yahoo/terms/otos/index.html
* **Privacy Policy:** https://legal.yahoo.com/us/en/yahoo/privacy/index.html

= Optional Browser-Native AI CDN Libraries =

The following libraries are loaded as external CDN connections directly in the visitor's browser (not server-side) when specific optional AI features are enabled. These are external service contacts and are disclosed here in accordance with WordPress.org Plugin Guidelines. No user chat data or personal information is transmitted — the browser only downloads a JavaScript library file.

**39. Transformers.js (jsDelivr CDN)**
* **Purpose:** Browser-native machine learning library enabling in-browser NLP tasks (summarisation, sentiment analysis, entity extraction, translation, semantic search) without sending data to a remote AI provider
* **Data Sent:** None — only the library file itself is downloaded; all inference runs locally in the visitor's browser
* **When:** Only when the "Browser-Native AI Tasks (Transformers.js)" feature is explicitly enabled by the administrator (disabled by default)
* **Service URL:** https://cdn.jsdelivr.net/npm/@huggingface/transformers@3.8.1
* **Terms of Service:** https://www.jsdelivr.com/terms
* **Privacy Policy:** https://www.jsdelivr.com/privacy-policy-jsdelivr-net

**40. WebLLM — MLC AI (esm.run CDN)**
* **Purpose:** Browser-native large language model runner; enables the "Embedded Browser LLM" provider to perform inference entirely within the visitor's browser using WebGPU, with no server-side AI API call
* **Data Sent:** None — only the library file itself is downloaded; all inference runs locally in the visitor's browser
* **When:** Only when the "Embedded (Browser)" AI provider is selected for an assistant and the visitor's browser supports WebGPU (opt-in, off by default)
* **Service URL:** https://esm.run/@mlc-ai/web-llm (ESM CDN proxy for https://github.com/mlc-ai/web-llm)
* **Terms of Service:** https://esm.run/ (re-exports packages under their original licences; Apache 2.0 for web-llm)
* **Privacy Policy:** https://esm.sh/ (esm.run is powered by esm.sh — see https://esm.sh/privacy)

**41. Google Cloud Speech-to-Text API**
* **Purpose:** Convert audio recordings to text transcripts using Google Cloud's speech recognition engine
* **Data Sent:** Audio file data (binary); sent only when the speech-to-text feature is explicitly triggered via an AI assistant tool
* **When:** Only when an AI assistant calls the speech-to-text feature and the Gemini provider is configured with a valid API key
* **Service URL:** https://speech.googleapis.com/v1/speech:recognize
* **Terms of Service:** https://cloud.google.com/terms/
* **Privacy Policy:** https://policies.google.com/privacy

**42. Google Cloud Text-to-Speech API**
* **Purpose:** Convert text to natural-sounding speech audio using Google Cloud's text-to-speech engine
* **Data Sent:** Text content to be synthesised; sent only when the text-to-speech feature is explicitly triggered via an AI assistant tool
* **When:** Only when an AI assistant calls the text-to-speech feature and the Gemini provider is configured with a valid API key
* **Service URL:** https://texttospeech.googleapis.com/v1/text:synthesize
* **Terms of Service:** https://cloud.google.com/terms/
* **Privacy Policy:** https://policies.google.com/privacy

**43. QR Server API (api.qrserver.com)**
* **Purpose:** Generate QR code images for two-factor authentication (TOTP) setup; the QR code encodes the authenticator app enrollment URI
* **Data Sent:** TOTP enrollment URI (contains site name, user e-mail address, and the one-time-password secret); the request is made server-side by WordPress — the user's browser never contacts this service directly
* **When:** Only when the `setup_2fa` tool is used and the TOTP (authenticator app) method is selected
* **Service URL:** https://api.qrserver.com/v1/create-qr-code/
* **Terms of Service:** https://goqr.me/api/
* **Privacy Policy:** https://goqr.me/privacy-safety-security/

**44. Crawl4AI (Self-Hosted or Configurable Endpoint)**
* **Purpose:** Web page crawling and content extraction for AI context ingestion and price lookup
* **Data Sent:** Target URLs to crawl, crawl configuration parameters (extraction strategy, chunking, CSS selectors); site URL included in User-Agent header
* **When:** When the `run_crawl4ai_job` or `crawl4ai_price_lookup` tools are used and a Crawl4AI endpoint is configured
* **Service URL:** Configurable via Settings → NV oOS → Crawl4AI Base URL (no default — must be explicitly configured by the administrator); typically self-hosted (e.g., http://localhost:11235)
* **Terms of Service:** https://github.com/unclecode/crawl4ai/blob/main/LICENSE (Apache 2.0)
* **Privacy Policy:** N/A — self-hosted by default; if using a third-party hosted instance, consult that provider's privacy policy

**45. Varnish Cache Server (Self-Hosted Infrastructure)**
* **Purpose:** HTTP cache purging via PURGE requests to a Varnish reverse-proxy server
* **Data Sent:** HTTP PURGE method request with the URL path to invalidate and an optional X-Purge-Regex header; no user data or credentials are transmitted
* **When:** When the `purge_varnish_cache` tool is used
* **Service URL:** Configurable via the `wp_mcp_ai_varnish_host` filter (default: 127.0.0.1:6081 — localhost)
* **Terms of Service:** https://varnish-cache.org/intro/index.html (BSD-2-Clause)
* **Privacy Policy:** N/A — self-hosted infrastructure; no data leaves your server by default

**46. Workforce Management (WFM) Endpoints (User-Configured)**
* **Purpose:** Optional real-time queue data for Erlang C staffing and queue-health tools (supports NICE WFM, Genesys, Verint, Calabrio, or any contact-centre REST API)
* **Data Sent:** HTTP GET request with optional Bearer token; no user or site data is transmitted
* **When:** When the `erlang_c_staffing_advisor` or `erlang_c_queue_health` tools are used with a WFM endpoint configured
* **Service URL:** User-configured via tool arguments (no default endpoint; disabled unless explicitly provided)
* **Terms of Service:** Per the user's WFM vendor agreement
* **Privacy Policy:** Per the user's WFM vendor agreement

**47. Agent-to-Agent (A2A) Protocol — Remote Agent Discovery & Task Delegation**
* **Purpose:** Discover and communicate with remote A2A-compatible agents via the Google A2A open protocol
* **Data Sent:** HTTP GET to `{agent_url}/.well-known/agent.json` for discovery; JSON-RPC task payloads (task description, context) for delegation
* **When:** When a site administrator configures remote agents and the AI assistant delegates tasks via A2A
* **Service URL:** User-configured remote agent URLs (no default endpoint; disabled unless explicitly configured)
* **Terms of Service:** https://a2aproject.github.io/A2A/ (Apache-2.0 protocol specification)
* **Privacy Policy:** Per the remote agent operator's privacy policy

**48. Mesh Router — Peer-to-Peer Agent Communication**
* **Purpose:** Distribute AI workload across multiple NV oOS instances configured as mesh peers
* **Data Sent:** JSON-RPC requests containing task payloads and routing metadata to configured peer endpoints
* **When:** When mesh routing is enabled and peer endpoints are configured by the site administrator
* **Service URL:** User-configured peer NV oOS instance URLs (no default; disabled unless explicitly configured)
* **Terms of Service:** N/A — communication between self-hosted NV oOS instances operated by the same organisation
* **Privacy Policy:** N/A — data stays within the operator's own infrastructure

= Pro Addon External Services =

The following services are **only** used by the separately installed **NV oOS Pro** addon. They are **not** present in the base plugin. They are documented here for completeness and transparency.

**P1. Replicate API (AI Music Generation)**
* **Purpose:** AI-powered music and audio generation via Replicate's hosted model inference
* **Data Sent:** Music generation parameters (prompt, tempo, duration, genre), API key
* **When:** When the AI music generation tool is used (Algorave addon, requires Pro)
* **Service URL:** https://api.replicate.com/v1/predictions
* **Terms of Service:** https://replicate.com/terms
* **Privacy Policy:** https://replicate.com/privacy

**P2. ESPN Fantasy Football API**
* **Purpose:** Retrieve ESPN Fantasy Football league data, rosters, scores, and standings
* **Data Sent:** League ID, season ID, team ID; SWID and ESPN_S2 authentication cookies for private leagues
* **When:** When ESPN Fantasy Football tools are used (Fantasy Football addon, requires Pro)
* **Service URL:** https://fantasy.espn.com/apis/v3/games/ffl/seasons
* **Terms of Service:** https://www.espn.com/espn/news/story?page=terms-of-use
* **Privacy Policy:** https://privacy.thewaltdisneycompany.com/en/current-privacy-policy/

**P3. Yahoo Fantasy Sports API**
* **Purpose:** Retrieve Yahoo Fantasy Football league data, rosters, player stats, standings, and trade analysis
* **Data Sent:** League key, player keys, OAuth2 access token (obtained via Yahoo OAuth2 — see service #38 above)
* **When:** When Yahoo Fantasy Football tools are used (Fantasy Football addon, requires Pro)
* **Service URL:** https://fantasysports.yahooapis.com/fantasy/v2/
* **Terms of Service:** https://legal.yahoo.com/us/en/yahoo/terms/otos/index.html
* **Privacy Policy:** https://legal.yahoo.com/us/en/yahoo/privacy/index.html

**What is sent to external services:**
* User messages and chat conversations (AI providers only)
* File uploads (AI providers only)
* Search queries (when using search/weather tools)
* OAuth credentials (when using optional integrations)
* Anonymous activation data (opt-in only; see service #26 above)

**What is NOT sent:**
* WordPress admin credentials
* Database contents (unless explicitly requested via tool)
* Site configuration (unless using diagnostic tools)
* Other user data not related to AI requests

**When data is sent:**
* Only when you or your users actively use AI features
* Only to services you have explicitly configured
* Anonymous activation tracking only when explicitly opted in (see service #26 above)

**Your control:**
* You choose which AI provider to use
* You control which tools are enabled
* You can use self-hosted AI (Ollama/LM Studio) for complete privacy
* OAuth integrations are entirely optional

= Recommendations =

1. **Review Provider Policies** - Read the terms and privacy policies of any service you plan to use
2. **Use Local AI for Sensitive Data** - Configure Ollama or LM Studio for maximum privacy
3. **Limit Tool Access** - Only enable tools your site actually needs
4. **Update Your Privacy Policy** - Inform your users about AI processing on your site
5. **Obtain Consent** - Get user consent before processing personal data with AI
6. **Monitor Usage** - Use the built-in token tracking to monitor API calls

== Privacy Policy ==

**Open Operator System** respects your privacy and is committed to transparency about data handling.

= What Data Does This Plugin Collect? =

**Locally Stored (Your WordPress Database):**
* Plugin settings and configuration
* AI assistant definitions and system prompts
* API keys (encrypted, never transmitted except to your configured AI provider)
* Optional: Chat transcripts (if JetEngine integration is enabled)
* Optional: Usage logs (disabled by default, controlled in settings)

**Activation Tracking (Opt-In Only):**
* Anonymous usage data is sent to NV Digital Solutions only when explicitly enabled by the site administrator
* Data collected: hashed site URL (SHA-256 HMAC, non-reversible), plugin version, WordPress version, PHP version, locale, multisite status
* No personally identifiable information (PII) is collected or stored
* No tracking scripts, cookies, or beacons are used
* Tracking is **OFF by default** — enable via Settings → NV oOS → "Enable activation tracking" or the `wp_mcp_ai_enable_usage_tracking` filter
* Tracking is automatically skipped in local/development environments (localhost, .local, .test, .dev)

= What Data is Sent to AI Providers? =

When you use AI features, data is transmitted to your configured AI provider(s):

**Sent to AI Providers:**
* Chat messages and conversation history
* File attachments you upload (images, documents, PDFs)
* System prompts and assistant instructions
* Tool execution results when tools are called

**OpenAI (when configured):**
* Data sent to: https://api.openai.com
* Processed according to: [OpenAI Privacy Policy](https://openai.com/privacy)
* Terms of Service: [OpenAI Terms](https://openai.com/policies/terms-of-use)
* Data Usage: OpenAI does not use API data to train models (as of March 2023)
* Retention: API data retained for 30 days for abuse monitoring, then deleted

**Google Gemini (when configured):**
* Data sent to: https://generativelanguage.googleapis.com
* Processed according to: [Google AI Privacy](https://policies.google.com/privacy)
* Terms of Service: [Google Gemini Terms](https://ai.google.dev/terms)
* Data Usage: Google uses API data as described in their privacy policy
* Review Google's data retention policies before use
* Corpus/RAG feature: When a Gemini assistant has a corpus configured, document content and queries are also sent to https://generativelanguage.googleapis.com/v1beta/corpora (Semantic Retrieval API)

**Anthropic (when configured):**
* Data sent to: https://api.anthropic.com/v1/messages
* Processed according to: [Anthropic Privacy Policy](https://www.anthropic.com/legal/privacy)
* Terms of Service: [Anthropic Terms](https://www.anthropic.com/legal/consumer-terms)
* Data Usage: Anthropic does not train models on API data (Claude API)
* Review Anthropic's data retention policies before use

**Cloudflare Workers AI (when configured):**
* Data sent to: https://api.cloudflare.com
* Processed according to: [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/)
* Terms of Service: [Cloudflare Terms](https://www.cloudflare.com/terms/)
* Used for: Image generation and AI inference
* Review Cloudflare's data handling policies before use

**Hugging Face (when configured):**
* Data sent to: https://router.huggingface.co/v1 (Inference Router), https://datasets-server.huggingface.co (Datasets Server)
* Processed according to: [Hugging Face Privacy](https://huggingface.co/privacy)
* Terms of Service: [Hugging Face Terms](https://huggingface.co/terms-of-service)
* Used for: Dataset access, exploration, and AI model inference (chat, text-to-speech)
* Review Hugging Face's data policies before use

**Ollama (when configured):**
* Data sent to: Your local server only (self-hosted)
* No external data transmission
* Complete data privacy and control
* Recommended for sensitive data

**LM Studio (when configured):**
* Data sent to: Your local computer only (self-hosted)
* No external data transmission
* Complete data privacy and control
* Recommended for sensitive data

**DeepSeek (when configured):**
* Data sent to: https://api.deepseek.com
* Processed according to: [DeepSeek Privacy Policy](https://platform.deepseek.com/privacy)
* Terms of Service: [DeepSeek Terms](https://platform.deepseek.com/terms)
* Used for: Chat completions with deepseek-chat, deepseek-reasoner, and deepseek-coder models

**OpenRouter (when configured):**
* Data sent to: https://openrouter.ai/api/v1
* Processed according to: [OpenRouter Privacy Policy](https://openrouter.ai/privacy)
* Terms of Service: [OpenRouter Terms](https://openrouter.ai/terms)
* Used for: Unified AI gateway routing requests to 200+ upstream models

**Kimi (Moonshot AI) (when configured):**
* Data sent to: https://api.moonshot.cn/v1
* Processed according to: [Moonshot AI Privacy Policy](https://platform.moonshot.cn/docs/policy/privacy-policy)
* Terms of Service: [Moonshot AI Service Agreement](https://platform.moonshot.cn/docs/policy/service-agreement)
* Used for: Chat completions with Kimi K2.6, K2.5, K2, and moonshot-v1 model families; supports 256K context and tool calling

**DigitalOcean Serverless Inference (when configured):**
* Data sent to: https://inference.do-ai.run/v1
* Processed according to: [DigitalOcean Privacy Policy](https://www.digitalocean.com/legal/privacy-policy)
* Terms of Service: [DigitalOcean Terms of Service](https://www.digitalocean.com/legal/terms-of-service-agreement)
* Used for: Chat completions and embeddings via DigitalOcean's cloud AI inference platform

**Web Search Providers (when configured):**
* Brave Search: data sent to https://api.search.brave.com — [Privacy](https://brave.com/privacy/browser/) | [Terms](https://brave.com/terms-of-use/)
* Tavily: data sent to https://api.tavily.com — [Privacy](https://docs.tavily.com/documentation/privacy) | [Terms](https://www.tavily.com/terms)
* Exa AI: data sent to https://api.exa.ai — [Privacy](https://exa.ai/privacy-policy) | [Terms](https://trust.exa.ai/)
* Perplexity: data sent to https://api.perplexity.ai — [Privacy](https://www.perplexity.ai/hub/legal/privacy-policy) | [Terms](https://www.perplexity.ai/hub/legal/terms-of-service)
* DuckDuckGo: data sent to https://api.duckduckgo.com — [Privacy](https://duckduckgo.com/privacy) | [Terms](https://duckduckgo.com/terms)

**Google Cloud Vision API (when vision tools are used):**
* Data sent to: https://vision.googleapis.com
* Processed according to: [Google Privacy Policy](https://policies.google.com/privacy)
* Terms of Service: [Google Cloud Terms](https://cloud.google.com/terms/)
* Used for: Image annotation, product visual search, and object localisation

**Google Drive API (when search_drive tool is used):**
* Data sent to: https://www.googleapis.com/drive/v3
* Processed according to: [Google Privacy Policy](https://policies.google.com/privacy)
* Terms of Service: [Google Terms](https://policies.google.com/terms)
* Used for: Search and listing of files in a user's Google Drive (requires OAuth setup)

**WordPress.com OAuth2 / Gravatar (when configured):**
* Data sent to: https://public-api.wordpress.com/oauth2/userinfo
* Processed according to: [Automattic Privacy Policy](https://automattic.com/privacy/)
* Terms of Service: [WordPress.com Terms](https://wordpress.com/tos/)
* Used for: Validating WordPress.com / Gravatar bearer tokens for user authentication

**Yahoo OAuth2 (when Yahoo Fantasy Sports integration is used):**
* Data sent to: https://api.login.yahoo.com/oauth2/get_token
* Processed according to: [Yahoo Privacy Policy](https://legal.yahoo.com/us/en/yahoo/privacy/index.html)
* Terms of Service: [Yahoo Terms of Service](https://legal.yahoo.com/us/en/yahoo/terms/otos/index.html)
* Used for: Exchanging an authorisation code for Yahoo OAuth2 access/refresh tokens (Fantasy Sports integration only)

**Google Cloud Speech-to-Text and Text-to-Speech APIs (when voice features are used):**
* Data sent to: https://speech.googleapis.com (audio → text), https://texttospeech.googleapis.com (text → audio)
* Processed according to: [Google Privacy Policy](https://policies.google.com/privacy)
* Terms of Service: [Google Cloud Terms](https://cloud.google.com/terms/)
* Used for: Transcribing audio uploads to text and synthesising speech from AI responses; only triggered when the respective tool is called by an AI assistant

**QR Server API (when TOTP two-factor authentication setup is used):**
* Data sent to: https://api.qrserver.com — server-side request made by WordPress (not by the user's browser); the request payload is the TOTP enrollment URI (contains site name, user e-mail address, and the one-time-password secret)
* Processed according to: [goQR.me Privacy Policy](https://goqr.me/privacy-safety-security/)
* Terms of Service: https://goqr.me/api/
* Used for: Generating a QR code image for scanning with an authenticator app during 2FA setup; the returned image is converted to a base64 data URI so the user's browser never contacts api.qrserver.com directly

**Browser-Native AI CDN Libraries (when optional features are enabled, client-side only):**
* Transformers.js (when "Browser-Native AI Tasks" feature is enabled): browser downloads library from https://cdn.jsdelivr.net/npm/@huggingface/transformers@3.8.1 — [jsDelivr Privacy](https://www.jsdelivr.com/privacy-policy-jsdelivr-net) | [Terms](https://www.jsdelivr.com/terms); no user chat data is sent to jsDelivr; all inference runs in the visitor's browser
* WebLLM (when "Embedded Browser LLM" provider is selected): browser downloads library from https://esm.run/@mlc-ai/web-llm — [esm.sh Privacy](https://esm.sh/privacy); no user chat data is sent; all inference runs locally via WebGPU

= GDPR Compliance =

**Your Rights:**
* **Right to Access** - Export your data from WordPress admin
* **Right to Deletion** - Delete plugin data via uninstall (if enabled in settings)
* **Right to Portability** - Chat transcripts stored in standard WordPress format
* **Right to Object** - Disable AI features at any time

**Data Controller:**
* **For Plugin Data** - You (the site owner) are the data controller
* **For AI Processing** - Your chosen AI provider is a data processor
* **Recommendation** - Update your site's privacy policy to inform users about AI processing

**Processing Basis:**
* Legitimate interest for site operations
* User consent when collecting personal data for AI processing
* Review GDPR requirements for your specific use case

= Recommendations for Site Owners =

1. **Update Your Privacy Policy** - Inform users that AI processing is used
2. **Review Provider Terms** - Understand each AI provider's data handling
3. **Use Ollama for Sensitive Data** - Keep sensitive information local
4. **Disable Logging** - Turn off optional logging for maximum privacy
5. **Get Consent** - Obtain user consent before processing personal data with AI
6. **Data Processing Agreements** - Review DPAs with your AI providers

= Third-Party Services =

This plugin may connect to the following external services based on your configuration:

**Required (one must be configured):**
* OpenAI API - [Privacy](https://openai.com/privacy) | [Terms](https://openai.com/policies/terms-of-use)
* Google Gemini API - [Privacy](https://policies.google.com/privacy) | [Terms](https://ai.google.dev/terms)
* Anthropic API - [Privacy](https://www.anthropic.com/legal/privacy) | [Terms](https://www.anthropic.com/legal/consumer-terms)
* DeepSeek API - [Privacy](https://platform.deepseek.com/privacy) | [Terms](https://platform.deepseek.com/terms)
* OpenRouter API - [Privacy](https://openrouter.ai/privacy) | [Terms](https://openrouter.ai/terms)
* Kimi (Moonshot AI) API - [Privacy](https://platform.moonshot.cn/docs/policy/privacy-policy) | [Terms](https://platform.moonshot.cn/docs/policy/service-agreement)
* DigitalOcean Serverless Inference - [Privacy](https://www.digitalocean.com/legal/privacy-policy) | [Terms](https://www.digitalocean.com/legal/terms-of-service-agreement)
* Ollama (self-hosted) - No external service
* LM Studio (self-hosted) - No external service

**Optional (for specific features):**
* Cloudflare Workers AI - [Privacy](https://www.cloudflare.com/privacypolicy/) | [Terms](https://www.cloudflare.com/terms/)
* Hugging Face - [Privacy](https://huggingface.co/privacy) | [Terms](https://huggingface.co/terms-of-service)
* Weather data - Open-Meteo API
* Web search - Brave Search, DuckDuckGo, Tavily, Exa AI, or Perplexity (provider must be configured)
* Image generation - OpenAI, Gemini, or Cloudflare
* Google Cloud Vision API - [Privacy](https://policies.google.com/privacy) | [Terms](https://cloud.google.com/terms/)
* Google Cloud Speech-to-Text API - [Privacy](https://policies.google.com/privacy) | [Terms](https://cloud.google.com/terms/)
* Google Cloud Text-to-Speech API - [Privacy](https://policies.google.com/privacy) | [Terms](https://cloud.google.com/terms/)
* Google Drive API - [Privacy](https://policies.google.com/privacy) | [Terms](https://policies.google.com/terms)
* WordPress.com OAuth2 (Gravatar) - [Privacy](https://automattic.com/privacy/) | [Terms](https://wordpress.com/tos/)
* Yahoo OAuth2 (Fantasy Sports) - [Privacy](https://legal.yahoo.com/us/en/yahoo/privacy/index.html) | [Terms](https://legal.yahoo.com/us/en/yahoo/terms/otos/index.html)
* QR Server API (2FA setup, server-side only) - [Privacy](https://goqr.me/privacy-safety-security/) | [Terms](https://goqr.me/api/)

**Optional browser-native AI CDN libraries (no user data transmitted):**
* Transformers.js (browser-native AI tasks, opt-in) - loaded from jsDelivr CDN - [Privacy](https://www.jsdelivr.com/privacy-policy-jsdelivr-net) | [Terms](https://www.jsdelivr.com/terms)
* WebLLM / MLC AI (embedded browser LLM provider, opt-in) - loaded from esm.run CDN - [Privacy](https://esm.sh/privacy) | [Terms](https://esm.run/)

For complete privacy, configure Ollama or LM Studio for fully local AI processing.

Review your chosen provider's privacy policy before use.

== Credits ==

Open Operator System is developed and maintained by [NV Digital Solutions](https://nvdigitalsolutions.com/).

NV oOS stands on the shoulders of an extraordinary open-source ecosystem. The full, authoritative list of every third-party library, vendored asset, bundled skill, font, and methodology that ships with NV oOS — together with each upstream owner, license, and source URL — is maintained in [CREDITS.md](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/CREDITS.md).

Highlight acknowledgements (non-exhaustive):

* **PHP libraries:** Guzzle (guzzlehttp), Symfony components, PSR interfaces (PHP-FIG), league/oauth2-client, php-http/discovery, Nyholm/psr7, rahul900day/tiktoken-php — all MIT-licensed.
* **Pro addon PHP libraries:** TCPDF (Nicola Asuni), Dompdf, PHPSpreadsheet, PHPWord (PHPOffice), smalot/pdfparser, Masterminds/html5-php, sabberworm/php-css-parser, dvdoug/BoxPacker, maennchen/ZipStream-PHP, thiagoalessio/tesseract-ocr-for-php, MarkBaker/PHPComplex, MarkBaker/PHPMatrix, thecodingmachine/safe, Symfony YAML.
* **JavaScript libraries (base):** Chart.js, jQuery UI Sortable (OpenJS Foundation), DOMPurify (cure53), @microsoft/fetch-event-source, marked (markedjs), React (Meta), reactflow (xyflow), @dnd-kit (Claude Lefebvre), @mlc-ai/web-llm, @neplex/vectorizer, ky (sindresorhus), Konva (konvajs), Zustand (pmndrs), react-error-boundary (Brian Vaughn).
* **JavaScript libraries (Pro / addons):** Sharp (lovell), pdfkit, pdf-lib, exceljs, docx (dolanmiu), tesseract.js (naptha), pdf.js (Mozilla), Cheerio, Stripe, Twitter API v2 (PLhery), Turf.js, KaTeX, mathjs, MJML, axios, validator.js, libphonenumber-js, qrcode (soldair), Tone.js, @strudel/web (TidalCycles / Felix Roos), Tonal, WebMidi, Cytoscape (The Cytoscape Consortium) + cytoscape-fcose / cose-base / layout-base (iVis lab, Bilkent), Cornerstone3D and dicom-parser, Tiptap (ueberdosis), GrapesJS, tldraw, bpmn-js, Mermaid, Radix UI, TanStack Query / Table, React Hook Form, Hono, Express, Helmet, the Model Context Protocol SDK, and libarchive.js.
* **NV oOS products covered by the same index:** Pro addon and Pro SPA v2, Content Graph (GPL + AI/Pro), Astro Bridge / Astro Forge / Astro Velocity, Complete Console, MCP Gateway and mcp-wordpress Gateway, Schedule Anything (platform + SPA + tenant router), Cloudways Dashboard, Comic Reader, LibreChat, Page Agent, Design System, WiFi, Checkout API, Fleet Operator, Media Worker, Cloud Worker, SaaS Controller, NV oOS Cognition (Dictate), the QuickBooks Online/Desktop MCP servers, and the Frappe Bridge.
* **Bundled Agent Skills:** curated from anthropics/skills (© Anthropic, MIT) and Lonsdale201/wp-agent-skills (© Soczó Kristóf, MIT). Per-skill attribution lives in `includes/bundled-skills/THIRD_PARTY_NOTICES.md`, `addons/pro/includes/bundled-skills/THIRD_PARTY_NOTICES.md`, and `plugins/nvoos-content-graph-ai-platform/data/bundled-skills/THIRD_PARTY_NOTICES.md`.
* **Fonts and model weights:** DejaVu Fonts project, GNU FreeFont, KaTeX fonts. NV oOS Cognition downloads model weights at runtime (Parakeet CC-BY-4.0, Whisper MIT, Moonshine MIT, Silero VAD MIT, Ultralytics YOLO AGPL-3.0, RapidOCR Apache-2.0, IBM Granite Apache-2.0, BGE-small MIT, PDFium BSD-3-Clause); they are never bundled.
* **Methodology / inspiration:** MemPalace, Letta/MemGPT, Zep, mem0, Cognee, BMAD-METHOD, ECC, and the broader GSD context-engineering community — see CREDITS.md for full attribution.

If you spot a missing or incorrect attribution, please open an issue with the `credits` label at https://github.com/nvdigitalsolutions/mcp-ai-wpoos/issues — corrections are treated as priority fixes.

Special thanks to every contributor and to the open source community at large.

== Licensing ==

= Base Plugin =

This plugin is licensed under the [GNU General Public License v3 or later](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/main/LICENSE). All source code in the base plugin is open source. You have full freedom to use, study, modify, and redistribute the base plugin under the terms of the GPLv3.

= Pro Addon =

The Pro addon (`addons/pro/`) is a completely separate, optional plugin distributed under a **proprietary license**. It is copyrighted by NV Digital Solutions and all rights are reserved. The Pro addon is not included in the WordPress.org distribution — it is installed separately and is not required for the base plugin to function.

= How They Differ =

* **Base plugin (this plugin):** GPLv3 — open source, freely redistributable, modifiable
* **Pro addon (separate plugin):** Proprietary — requires a license from NV Digital Solutions, not redistributable

The base plugin and the Pro addon are independent codebases. The base plugin does not contain any Pro addon code, and no base plugin features are gated behind the Pro addon's license. The Pro addon adds entirely new tools and capabilities built on PHP 8.1+ features.

= Patent Notice =

NV oOS is the subject of a pending patent application (Application #19/410,504). The patent does not restrict your GPL rights to the base plugin. See the "Is this plugin patented?" FAQ entry above for details.
