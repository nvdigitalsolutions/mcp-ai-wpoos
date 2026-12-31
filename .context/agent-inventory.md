# Agent Inventory & Coordination Reference

> Load-on-demand detail extracted from [`AGENTS.md`](../AGENTS.md) on 2026-12-28.
> The root `AGENTS.md` is a router (kept ≤ 150 lines and under Codex's 32 KiB
> `project_doc_max_bytes` cap); load this file when you need the full agent
> roster, the coding-time skill catalogue, coordination gates, or the full
> "when to update which file" checklist.

---

## 1. External AI Coding Agents

| Agent | Provider | Context File | Trigger | Scope |
|-------|----------|-------------|---------|-------|
| **Claude Code** | Anthropic | [`CLAUDE.md`](../CLAUDE.md) | Manual / Copilot Coding Agent | Full codebase — code generation, review, refactoring, docs |
| **GitHub Copilot** | GitHub / OpenAI | [`.github/copilot-instructions.md`](../.github/copilot-instructions.md) | IDE completions, Copilot Chat, PR reviews | Inline suggestions, chat Q&A, PR summaries |
| **GitHub Custom Agents** | GitHub | [`.github/agents/*.agent.md`](../.github/agents/) | Auto-discovered by GitHub Copilot Coding Agent and compatible runtimes | Role-specific agents (14 in this repo — reviewers, writers per subsystem, plus `addon-maintainer`, `toolkit-spa-maintainer` parameterised per addon, and `acp` for Agent Client Protocol). See each `*.agent.md` for scope. |
| **Zed Agent Profiles** | Zed Industries | [`.zed/settings.json`](../.zed/settings.json) + [`.zed/README.md`](../.zed/README.md) | Selected from the Agent Panel profile picker | Native Zed mirror of the `examples/agents/` roster (14 profiles) — same scopes, mapped to Zed's tool registry |
| **Zed Agent Skills** | Zed Industries | [`.agents/skills/`](../.agents/skills/) | Auto-discovered by Zed agent panel | 103 coding-time agent skills — see the generated index in §5 |
| **OpenAI Codex** | OpenAI | [`.codex/startup.sh`](../.codex/startup.sh) | Codex sandbox tasks | Sandbox-based code generation and testing |
| **Hermes Console** | Hermes agent (WebUI) | [`.zed/settings.json`](../.zed/settings.json) (Hermes Console profile) + [`bin/hermes-mcp-server.js`](../bin/hermes-mcp-server.js) | Manual (Zed profile) | Drive a remote Hermes agent from Zed: list sessions, async submit/poll chat, session detail, and repo skill sync (`hermes_sync_skills`) via a stdio MCP bridge. SSH variant: [`bin/mcp-bridge-ssh.js`](../bin/mcp-bridge-ssh.js) |

### Agent capabilities and limitations

#### Claude Code

| Aspect | Details |
|--------|---------|
| **Strengths** | Full codebase reasoning, multi-file refactoring, test generation, architecture analysis |
| **Context file** | `CLAUDE.md` — loaded automatically every turn |
| **Limitations** | Cannot push to git directly; uses `report_progress` tool. Cannot access `.github/agents/` directory |
| **PHP compat** | Must target PHP 8.1+ for the base plugin and the Pro addon (single floor) |
| **Security** | Must follow all rules in `.context/security-checklist.md` |

#### GitHub Copilot

| Aspect | Details |
|--------|---------|
| **Strengths** | Fast inline completions, Copilot Chat for Q&A, PR review summaries |
| **Context file** | `.github/copilot-instructions.md` — loaded per Copilot session |
| **Limitations** | Shorter context window; best for single-file or small-scope changes |
| **Configuration** | Follows `@wordpress/eslint-plugin` for JS, WPCS for PHP |

#### OpenAI Codex

| Aspect | Details |
|--------|---------|
| **Strengths** | Sandboxed execution, can run builds and tests autonomously |
| **Context file** | `.codex/startup.sh` — bootstrap script for Codex sandbox; reads `AGENTS.md` (nearest file wins, 32 KiB combined cap via `project_doc_max_bytes`) |
| **Limitations** | Ephemeral sandbox; no persistent state between runs |

#### BMAD Agents

| Aspect | Details |
|--------|---------|
| **Strengths** | Structured 10-phase workflow with phase gates; specialized per role |
| **Context files** | Each agent loads role-specific context from `.bmad/agents/*.yaml` |
| **Limitations** | Require NV oOS Pro tools for orchestration; depend on active NV oOS assistants |
| **Coordination** | Orchestrator (Scrum Master) delegates to specialists via `delegate_to_agent` tool |

---

## 2. Internal BMAD Agents (GSD × BMAD Workflow)

The NV oOS plugin itself includes an agentic multi-agent system for structured feature development. These agents run **inside** NV oOS assistants and follow the 10-phase GSD × BMAD methodology documented in [`CONTRIBUTING.md`](../CONTRIBUTING.md).

> The GSD half of the methodology is now standardised upstream in [`open-gsd/gsd-core`](https://github.com/open-gsd/gsd-core) (`npx @opengsd/gsd-core@latest`) — NV oOS was an early adopter and proving ground. The `.bmad/` agent definitions and `.context/` files below are the NV oOS-specific instantiations.

| Agent ID | BMAD Role | NV oOS Assistant | Phases | YAML Definition |
|----------|-----------|-----------------|--------|-----------------|
| `nv-oos-analyst` | Analyst (Mary) | The Research Operative | 1 | [`.bmad/agents/nv-oos-analyst.yaml`](../.bmad/agents/nv-oos-analyst.yaml) |
| `nv-oos-product-manager` | Product Manager (John) | The Content Drafter | 2 | [`.bmad/agents/nv-oos-product-manager.yaml`](../.bmad/agents/nv-oos-product-manager.yaml) |
| `nv-oos-architect` | Architect (Winston) | The Unstructured Parser | 3 | [`.bmad/agents/nv-oos-architect.yaml`](../.bmad/agents/nv-oos-architect.yaml) |
| `nv-oos-scrum-master` | Scrum Master (Bob) | The Orchestrator | 0, 4, 7, 9 | [`.bmad/agents/nv-oos-scrum-master.yaml`](../.bmad/agents/nv-oos-scrum-master.yaml) |
| `nv-oos-developer` | Developer (Amelia) | The Publisher | 5 | [`.bmad/agents/nv-oos-developer.yaml`](../.bmad/agents/nv-oos-developer.yaml) |
| `nv-oos-qa-engineer` | QA Engineer (Quinn) | The SEO & Compliance Auditor | 6, 8 | [`.bmad/agents/nv-oos-qa-engineer.yaml`](../.bmad/agents/nv-oos-qa-engineer.yaml) |

Team composition and scale-adaptive usage are defined in [`.bmad/teams/feature-development.yaml`](../.bmad/teams/feature-development.yaml).

### Handoff protocol (phase gates)

| Transition | Gate Criteria |
|------------|---------------|
| Phase 0 → 1 | Base context loaded, feature context initialized |
| Phase 1 → 2 | Project Brief complete and approved |
| Phase 2 → 3 | PRD approved with all acceptance criteria |
| Phase 3 → 4 | Architecture Specification reviewed |
| Phase 4 → 5 | All stories broken down and sequenced |
| Phase 5 → 6 | All story code committed with atomic commits |
| Phase 6 → 7 | All acceptance criteria verified; lint + test + CodeQL pass |
| Phase 7 → 8 | Version bumped, CHANGELOG updated, Git tag + Release published |
| Phase 8 → 9 | No new errors in first 48 hours |

### Scale-adaptive usage

| Change Size | Agents Involved | Phases |
|------------|----------------|--------|
| **Patch / Bug Fix** | Developer + QA | 5, 6, 7 |
| **Small Feature** | Orchestrator, Developer, QA | 0, 4, 5, 6, 7, 9 |
| **Medium Feature** | Orchestrator, Researcher, Developer, QA | 0, 1–7, 9 |
| **Major Feature** | Full 6-agent team | 0–9 |

### Parallel implementation clusters (the 105/106 pattern)

When one proposal spans several surfaces (e.g. Proposals 105 + 106 across the bridge addon, the velocity storefront, and the forge), run **parallel sub-agents on disjoint write scopes** with a coordinator integrating at the end. Verified 2026-11-03 (PR #7400: 4 cluster commits, all gates green). The rules:

1. **The coordinator fixes the contract first.** Exact envelope shapes, file inventories, validation commands, and pitfalls go into the implementation-plan doc(s) BEFORE spawning — every agent implements against the same frozen contract, so cross-surface parity (fixture server ↔ bridge REST, template copies ↔ storefront modules) holds by construction.
2. **Split write scopes by surface, not by proposal.** Proposals share files within a surface (`Plugin.php`, `client.ts`, `content.config.ts`), so splitting by proposal causes conflicts. Disjoint surface scopes (bridge / velocity / forge) make parallel editing in the shared worktree safe; the coordinator alone touches shared files (docs, skills, workflows).
3. **Prompts must be fully self-contained.** Sub-agents see no conversation history — include: repo path, the plan-doc file paths to read first, the exact write scope, the baseline test counts to preserve, the repo pitfalls that apply, an explicit "do NOT run git" instruction, and "ignore the foreign uncommitted files in the worktree".
4. **Each agent validates its own gates; the coordinator re-validates the seams.** Agents run their full suites and report exact numbers. The coordinator then checks what tests cannot see: the fixture/golden parity, generated-artifact drift gates, canonical twin files (e.g. the two `policy.ts` copies), and the cross-cluster bundles (e.g. `public/manage-assets/` must be regenerated from a changed bridge SPA — commit source + bundle together).
5. **The coordinator owns the git work.** Explicit-path staging per cluster, commits ordered so each leaves the tree coherent — contract first (bridge), then consumers (velocity), then the generator (forge), then docs — one branch, one PR against `alpha-working`. Foreign in-flight files are never staged.
6. **Deviation reports are fed back into skills.** Every agent reports files changed, exact validation output, anything not run, and deviations with justification; the coordinator folds the reusable gotchas into the ops skills as a follow-up commit — otherwise they die in the session transcript.
7. **Unassigned plan items are the coordinator's.** Phase items not delegated to any surface agent (e.g. 105's MCP preview semantics) are implemented and validated by the coordinator before committing, never dropped silently.

---

## 3. Agent Skills (runtime — distinct from coding agents)

Independent of the coding-time agents above, the plugin also exposes **Agent Skills** (per the [agentskills.io](https://agentskills.io/specification) specification) as a runtime mechanism. These are not AI agents themselves — they are portable behaviour packages (`SKILL.md` files) that any NV oOS assistant can load on demand. They are mentioned here so coding agents do not confuse them with the BMAD or external agent ecosystem.

| Aspect | Details |
|--------|---------|
| **Format** | A single `SKILL.md` per skill — Markdown body with a small YAML frontmatter (`name`, `description`, optional metadata). Stored on disk under `wp-content/uploads/mcp-ai-skills/{slug}/SKILL.md` after install. All bundled skills are **OKF v0.1-conformant** — they include `type: Skill` in frontmatter, making them navigable as Open Knowledge Format concepts (see [`docs/features/okf-integration.md`](../docs/features/okf-integration.md)). |
| **Bundled with base** | `includes/bundled-skills/` — **77** general-purpose skills (up from 67 in v1.1.54): 32 design-* skills (analytics-reporting through web-research), mcp-ai-wpoos-plugin operational guide, plus existing Anthropic-authored skills (document handling, design, testing) + WordPress-developer skills (security, APIs, plugin patterns) + ui-ux-pro-max design system skill. |
| **Bundled with Pro** | `addons/pro/includes/bundled-skills/` — **41** WordPress-developer skills curated from [`Lonsdale201/wp-agent-skills`](https://github.com/Lonsdale201/wp-agent-skills) (Google Workspace, WooCommerce, JetEngine, JetFormBuilder, WP Rocket, etc.) plus a `THIRD_PARTY_NOTICES.md`. |
| **Addon skill packs** | `addons/fleet-operator/skills/nvoos/` — 3 Hermes operator skills (`nvoos-approvals`, `nvoos-operations`, `nvoos-site-context`) shipped with the Fleet Operator addon. |
| **Remote catalogues (Pro)** | [`WP_MCP_AI_Skill_Catalogue_Service`](../addons/pro/includes/services/class-wp-mcp-ai-skill-catalogue-service.php) and [`WP_MCP_AI_Skill_Catalogue_REST_Controller`](../addons/pro/includes/rest/class-wp-mcp-ai-skill-catalogue-rest-controller.php) (`mcp-ai-pro/v1/catalogues/*`) install skills directly from registered public GitHub repos. SSRF-safe HTTPS-only fetcher. Pre-seeded with `Lonsdale201/wp-agent-skills` and `anthropics/skills`. |
| **Progressive disclosure** | Each assistant has a "Use progressive disclosure" checkbox; when on, the system prompt sees only `# Available Skills` (name + description) and the model calls the base-plugin `load_skill({ name })` tool to retrieve the full SKILL.md only when needed. |
| **Skill packs** | Curated, named bundles of related skills (e.g. "WordPress Developer") addressable as a single install unit via the Skill Manager admin UI. |
| **Reference** | [`docs/features/agent-skills.md`](../docs/features/agent-skills.md) (full Phases 1–4 narrative) and [`docs/features/okf-integration.md`](../docs/features/okf-integration.md) (OKF skill conformance). |

---

## 4. Context-loading map (full table)

The root `AGENTS.md` links [`.context/README.md`](README.md) for the subsystem table. This section also lists the `docs/` reference files loaded per task that are not covered by `.context/`.

| File | Load When |
|------|-----------|
| [`docs/developer/file-header-convention.md`](../docs/developer/file-header-convention.md) | Adding or editing TS/JS/Astro/Rust source files |
| [`docs/features/llm-harness.md`](../docs/features/llm-harness.md) | Working on LLM Harnessing (Layers A–J) |
| [`docs/features/meta-harness-auto-optimization.md`](../docs/features/meta-harness-auto-optimization.md) | Working on Meta-Harness trace capture, search, proposals, or auto-deploy |
| [`docs/features/agent-delegation-system.md`](../docs/features/agent-delegation-system.md) | Working on agent delegation, cron resilience, or tasks drawer |
| [`docs/features/tool-presets-system.md`](../docs/features/tool-presets-system.md) | Working on tool presets, essentials layers, or auto-upgrade |
| [`docs/features/memory/chat-client-integration.md`](../docs/features/memory/chat-client-integration.md) | Working on the Chat-client Memory Bridge or Memory Drawer |
| [`docs/features/context-window-management.md`](../docs/features/context-window-management.md) | Working on context-window validation, tiktoken, or token-budget capping |
| [`docs/features/pro-toolkit-optimization.md`](../docs/features/pro-toolkit-optimization.md) | Working on Pro toolkit performance optimization classes |
| [`docs/features/dietpi-pro-toolkit.md`](../docs/features/dietpi-pro-toolkit.md) | Working on DietPi server management tools |
| [`docs/features/layer-i-guardrails.md`](../docs/features/layer-i-guardrails.md) | Working on jailbreak prevention or capability boundaries |
| [`docs/operations/production-hardening-guide.md`](../docs/operations/production-hardening-guide.md) | Working on production security hardening (WAF, OAuth, DICOM, maintenance) |
| [`docs/developer/api-key-encryption.md`](../docs/developer/api-key-encryption.md) | Working on API key storage and encryption |
| [`lib/core/README.md`](../lib/core/README.md) | Working on the framework-agnostic nvoos/core engine |

---

## 5. Coding-time skill index (`.agents/skills/`)

Generated from `.agents/skills/*/SKILL.md` frontmatter on 2026-12-28 — **103 skills**. Source of truth is the directory; Zed discovers them at runtime.

- `astro-add-integration` — Add Astro integrations, adapters, and UI frameworks with correct config and hydration.
- `astro-best-practices` — Apply performant, accessible, maintainable defaults to Astro work: islands, hydration, styling, a11y. Use for Astro site builds and reviews.
- `astro-code-review` — Review an Astro pull request for merge-relevant correctness, security, and compatibility. Use when reviewing Astro PRs.
- `astro-content-collection` — Set up Astro content collections with Content Layer loaders, Zod schemas, references, and typed queries.
- `astro-create-component` — Scaffold Astro components, pages, and layouts with typed props, slots, and accessible markup. Use when writing .astro files.
- `astro-developer` — Guide for developing in the Astro monorepo: architecture, execution contexts, constraints, debugging, and testing. Use when working on Astro core, integrations, or tests.
- `astro-docs-lookup` — Look up official Astro docs for version-sensitive APIs, config keys, and upgrade paths before coding.
- `astro-migrate` — Plan and execute migrations to Astro or between Astro versions with minimal regressions, including Astro 7 breakpoints.
- `astro-triage` — Triage an Astro bug report: reproduce, diagnose, verify intent, and attempt a fix. Use when asked to triage an Astro issue.
- `astro-writing-comments` — Write JSDoc and inline comments in Astro source for contributors. Use when editing .ts/.js in the Astro codebase.
- `design-ai-assistant-admin` — Manage AI assistant configurations and peer-to-peer mesh network connections in the NV oOS Pro Toolkit. Detects from a coding-agent session (Zed) which NV oOS assistants / MCP servers are enabled. Use when creating or editing AI assistants, configuring model providers, setting up peer connections, managing mesh network topology, debugging assistant behavior, or answering "is agent X available" / "what tools does this MCP have".
- `design-analytics-reporting` — Produces marketing performance reports and data-driven recommendations from WooCommerce sales data, social media metrics, and campaign analytics. Use when the task asks for "campaign performance", "ROI analysis", "monthly report", "sales trends", "product velocity", "audience insights", or "KPI tracking". Covers metric definition, reporting templates, slow-mover detection, and insight-to-action frameworks.
- `design-brand-assistant-provisioning` — Provision a client-brand AI assistant in the NV oOS Pro Toolkit — brand intake, system-prompt authoring, tool selection, an idempotent provisioning script, credentials and end-to-end verification. Use when creating a brand manager or social assistant for a client brand, onboarding a new brand into the Design Stack, or updating a brand assistant's prompt, tools or campaign copy.
- `design-brand-kit` — Produces complete brand identity systems — logos (AI-generated via Gemini), color palettes, typography, imagery guidelines, and WordPress-based brand asset libraries. Use when the task asks for "brand kit", "logo design", "brand guidelines", "brand identity", "visual identity", "brand colors", or "brand assets". Covers AI-assisted logo generation, asset sizing, brand archetypes, and WordPress brand page structure.
- `design-campaign-orchestration` — Produces complete monthly marketing campaign plans — themes, product selection, weekly content structures, recurring posts, promotions, and presentation decks. Use when the task asks to "plan this month's content", "orchestrate a campaign", "build a marketing plan", "select products for promotion", "create a campaign calendar", or "monthly SOP". Covers the full 7-step campaign lifecycle from theme selection to presentation delivery.
- `design-chart-recipes` — Author and validate nvoos-chart fenced-JSON blocks for NV oOS chat surfaces: 29 chart types across distribution, part-to-whole, ranking, change, special and grid families. Covers type selection, the v2 schema, data-shape rules, the create_chart_fence validator and a11y. Use when writing chart fences or picking nvoos-chart/create_chart/generate_mermaid.
- `design-color-systems` — Produces accessible color palettes and CSS design-token implementations for brands and websites. Use when the task asks for "color palette", "brand colors", "color scheme", "WCAG contrast", "dark mode colors", "design tokens", or "CSS custom properties for colors". Covers color theory, WCAG 2.2 contrast compliance, dark mode, AI palette extraction, and color psychology.
- `design-communications` — Manage multi-channel communications — SMS, email, WhatsApp messages and contacts. Covers message tracking, contact management, delivery status, and media attachments. Use when working with channel messages, managing contacts, tracking communication threads, or troubleshooting message delivery.
- `design-content-calendar` — Produces structured content calendars with platform-specific posting schedules, content pillars, and batch publishing plans. Use when the task asks to "plan content", "schedule posts", "create a content calendar", "editorial calendar", "posting schedule", or "content strategy". Covers content pillars, posting cadence, multi-site calendars, seasonal hooks, and content repurposing matrices.
- `design-content-research` — Produces WordPress draft posts from research findings — converts Paper Store research records or raw research data into publishable blog posts, buying guides, brand spotlights, and how-to articles. Use when the task asks to "turn research into a post", "create a blog post from findings", "publish my research", "research to content", or "write up the findings". Covers the full research-to-post pipeline with Paper Store integration.
- `design-crm` — Manage the NV oOS Pro Toolkit CRM — leads, deals, companies, contacts, customers, activities, support tickets. Covers the sales pipeline from lead capture through qualification, deal management, post-conversion tracking with BANT/MEDDIC scoring, activity logging, workflow automation. Use when working with CRM records, managing pipeline stages, qualifying leads, creating company profiles, logging calls/emails/meetings, or troubleshooting CRM data.
- `design-deep-research` — Perform comprehensive, multi-source research on any topic using AI-powered web search and analysis. Covers deep_research for broad discovery and semantic_content_search for site-specific knowledge retrieval. Use when you need to research brands, markets, competitors, or trends with citations — before creating content, planning campaigns, or making strategic decisions.
- `design-document-generation` — Generate professional documents — PDF, Word (.docx), Excel (.xlsx), invoices — from natural language or structured data. Covers AI-powered and simple creation, HTML-to-PDF conversion, PDF extraction/OCR, merging, watermarking, data export. Use when you need to create campaign decks, reports, proposals, invoices, spreadsheets, or any shareable document — especially Step 7 monthly presentations, campaign briefs, and analytics reports.
- `design-elementor-mcp-connection` — Connect and manage Elementor MCP servers as MCP Apps on NV oOS assistants: official Elementor MCP (application passwords), the Pro MCP Apps metabox and /mcp-app surfaces, the Remote Sites MCP Server connection type, auth-type mapping (basic/header/oauth), the host allowlist, and troubleshooting (403s, restricted hosts, missing connection_ref). Use when connecting an assistant to Elementor MCP or fixing Test Connection / Discover Tools failures.
- `design-elementor-template-kits` — Designs, generates and packages Elementor template kits that import correctly: Envato Template Kit Import, Elementor native Kit, and raw _elementor_data. Use when building or exporting template kits, fixing import errors (newer Kit warning, nothing imports, broken images), migrating a design into Elementor Pro, or packaging zips. Covers manifest schemas, doc_type/template_type values, image sideloading, zip constraints and kit site-settings.
- `design-email-marketing` — Design and write email marketing campaigns — newsletters, promotional sequences, abandoned cart recovery, welcome flows, and SMS reminders. Covers copywriting, segmentation, timing, and monthly campaign calendar integration. Use when you need to write newsletter copy, plan email sequences, design abandoned cart recovery, segment subscriber lists, or schedule promotional sends aligned with your marketing calendar.
- `design-figma-to-elementor` — Agentic design-to-build pipeline: a Figma design → a WordPress site via Figma MCP (read) and Elementor MCP (write). Covers 7 stages (Scope through Handoff), stage rules (get_design_context first, drafts only, never publish), build-manifest/design-file contracts and troubleshooting. Use when building a site from a Figma design, wiring Figma or Elementor MCP, or debugging a failed design-to-build run.
- `design-image-generation` — Generate images using AI models — Gemini, DALL·E, Stable Diffusion, Midjourney, Flux, Leonardo, Ideogram. MCP bridge tools are primary; the Design Stack media worker is the fallback for advanced providers. Covers prompt engineering, model/size selection, style parameters, batch generation, multi-site awareness, WordPress integration. Use for hero images, social graphics, product mockups or brand illustrations.
- `design-image-optimization` — Optimize images for web performance — WebP/AVIF conversion, responsive sizing, compression, background removal, lazy loading, WordPress media library. MCP bridge tools primary; Design Stack media worker fallback. Use to resize, convert formats, remove backgrounds, write alt text or batch-process.
- `design-media-workflow` — End-to-end media pipeline automation: from AI generation through optimization to social publishing. Covers workflow design, WordPress integration, Redis job queuing, batch processing, multi-site pipelines, and orchestration. Use when automating image generation → optimization → publishing chains, setting up cross-site media sync, designing batch pipelines, or orchestrating multi-step workflows triggered by post publish or cron.
- `design-performance-audit` — Analyze GTmetrix (and PageSpeed) reports for WordPress sites: a prioritized optimization plan, a WPCode-ready PHP snippet and a self-contained HTML summary report. Covers PDF extraction with pypdf, live-page cross-referencing, WordPress fix mapping (Elementor, WooCommerce, Breeze, reCAPTCHA, duplicate Google tags, WebP) and staging-test discipline. Use to review GTmetrix reports or optimize page speed.
- `design-pro-schedule-manager` — Manage NV oOS Pro Schedules — create, update, delete, list, dry-run, view run history, and plan schedules from workflows. Covers all 7 Pro Schedule Manager MCP tools with usage patterns, cross-references, and operational troubleshooting. Use when creating recurring tasks, debugging schedule failures, pausing vs deleting schedules, converting Action Scheduler jobs to managed schedules, or bridging workflow outputs to timed execution.
- `design-pro-workflow-builder` — Design and execute DAG-based automation workflows with the NV oOS Pro Workflow Builder, chaining tool calls, agent runs and actions into repeatable pipelines. Covers the builder UI, preset categories, node types, Kahn execution, scheduling via Pro Schedule Manager, template syntax. Use when designing workflows, debugging DAG execution failures, or building CRM/PM automation with toolkit_cpt nodes.
- `design-product-photography` — Define product photography standards for e-commerce — shot types, composition, lighting, consistency rules, AI-assisted generation and platform-specific variants. Covers the product imagery pipeline from concept to published asset. Use when planning photoshoots, creating photography briefs, setting image standards for a catalog, or ensuring visual consistency across products.
- `design-product-research` — Research products via AI tools, cross-reference live stock, generate WooCommerce-ready copy, and extract marketing angles. Covers the full research-to-copy pipeline with remote_wp_connection stock checks and paper_store persistence. Use when researching products by SKU/name/category, generating WooCommerce descriptions, preparing product data for campaigns, or cross-referencing catalog files against live inventory.
- `design-project-management` — Manage the NV oOS Pro Toolkit Project Management system — projects, tasks, events, sprints, task plans, task templates, and PM workflow rules. Tracks the full lifecycle with priorities, effort estimation, attendees, and template-driven plans. Use when managing projects, creating or tracking tasks, planning sprints, scheduling events, generating task plans from templates, assigning work to team members, or troubleshooting project management data.
- `design-security-ops` — Manage the NV oOS Pro Toolkit Security Operations system — audit events, security training, maintenance windows and incident records. Covers audit logging, incident detection/response, maintenance scheduling and compliance training tracking. Use for security audit trails, incident investigation, maintenance windows or security training programs.
- `design-seo-content` — Optimize WooCommerce product pages, category pages, and site content for search engines. Covers keyword research, meta tags, product descriptions, schema markup, internal linking, and local SEO. Use when writing product titles/descriptions, conducting keyword research, auditing pages for SEO gaps, setting up internal linking, adding schema markup, or optimizing for local search visibility.
- `design-services` — Manage service components and approval workflows in the NV oOS Pro Toolkit. Covers service component registration, dependency tracking, approval request lifecycle, and workflow approval gates. Use when registering service components, tracking service dependencies, managing approval requests, or configuring workflow approval nodes.
- `design-social-content` — Create platform-optimized social media content — captions, hashtags, headlines, calls-to-action. Covers tone-of-voice, character limits, hook writing, A/B testing variants, and content repurposing across platforms. Use when writing captions, generating hashtags, crafting hooks, creating A/B test variants, adapting content per platform, or setting up an editorial voice.
- `design-social-publishing` — Publish and schedule social media content (Twitter/X, Facebook, Instagram, LinkedIn) via the MCP bridge schedule_social_post tool as primary. Design Stack media worker is the fallback for advanced management. Covers platform formatting, media attachment, scheduling, and WordPress-to-social publishing. Use when posting to social platforms, scheduling future posts, attaching media to posts, checking optimal timing, or debugging API delivery failures.
- `design-stitch-design-framework` — Generates a first-pass design framework (tokens, typography, spacing, component inventory) with Google Stitch instead of hand-building one. Covers the DESIGN.md-first workflow, Stitch MCP sequence, prompt patterns, and handoff to the design-system and Figma/Elementor skills.
- `design-team-management` — Manage organizational teams and professional roles in the NV oOS Pro Toolkit. Covers team creation, profession definitions, role assignments, and organizational structure. Use when setting up teams, defining professional roles, assigning users to teams, or managing organizational hierarchy.
- `design-typography` — Design and implement typography systems for web and brand projects. Covers font pairing, type scales, variable fonts, web font loading strategies (font-display, subsetting), CSS typography best practices, and WordPress theme typography integration. Use when selecting fonts, building type scales, loading web fonts, configuring theme.json typography, or fixing font performance issues.
- `design-vault` — Manage encrypted vault storage for sensitive information — passwords, secure notes, payment cards, digital identities, and folder organization. Use when storing, retrieving, or organizing credentials, managing secrets, or working with encrypted data.
- `design-video-creation` — Create and process videos using AI generation (Runway, Pika, Replicate, Sora, Veo) and FFmpeg. MCP bridge provides frame extraction (extract_video_frames); the Design Stack media worker handles FFmpeg processing (resize, trim, compress, GIF, format conversion). Use when generating AI videos, extracting frames/thumbnails, transcoding, creating GIFs from clips, or preparing video for social platforms.
- `design-web-research` — Perform quick web searches, local business lookups, and URL content extraction. Covers web_search for general queries, brave_local_search for location-based discovery, and run_crawl4ai_job for deep page crawling. Use when fact-checking, trend spotting, doing competitor analysis, looking up local businesses, extracting page content, or performing content research that doesn't need multi-step deep research.
- `flowhub-order-ahead` — Flowhub Order Ahead REST API: OAuth2/Auth0 order create, status, postback, Orders v1, MCP limits, proxy. Use when wiring Flowhub orders.
- `frappe-bench-validation` — Frappe bench validation and hardening: verify modules, permission/settings matrices, secrets, cache/CSRF, backup/rotation drills, Playwright parity, MCP proxy hardening.
- `hermes-bmad-context` — Run GSD x BMAD on the Hermes host: pick a role, run its phase (0-9), load the matching .bmad/.context files.
- `hermes-mcp-orchestration` — MCP-first routing on the Hermes host: pick the right MCP server, tools/list then tools/call, honour the allowlist, confirm before writes.
- `mcp-ai-artcraft-ops` — Operational guide for the ArtCraft MCP integration: the community Python rebuild (%USERPROFILE%/artcraft-mcp-py), the api.storyteller.ai/v1 API map, reverse-engineering playbook (browser capture, cookie injection, schema fishing, handshake replay), and generic MCP debugging (snake_case servers, the shim pattern, missing protocolVersion). Use on ArtCraft MCP tools, connection failures, or third-party MCP handshake debugging.
- `mcp-ai-frappe-flow-provider` — Wire NV oOS into Frappe Flow as an OpenAI-compatible provider: LiteLLM provider/model contracts, the closed provider list, custom_provider_map registration, raw vs assistant tool loops, and streaming/tool pitfalls.
- `mcp-ai-schedule-anything-ops` — Operational guide for the Schedule Anything SaaS stack: the 3-plugin WordPress stack and tenant SPA, the presets/toolkits/sa-tools REST contract, the WP 6.9 nonce cookie-auth pitfall, SPA↔REST contract alignment, and the Cloudways Velocity deploy + mirror-sync loop. Use for the SPA or platform plugin, its REST/auth surface, E2E stack, Velocity deploy, presets/toolkits, a missing SPA route or a Velocity nonce failure (WAF).
- `mcp-ai-sdk-v2-server-ops` — Operational playbook for MCP HTTP servers on the @modelcontextprotocol/server v2 SDK: dual-era wire model (2026-07-28 modern dialect vs the 2025-era stateless fallback), modern request shape (params._meta envelope, SEP-2243 headers, server/discover), createMcpHandler + toNodeHandler, and the node:http conformance recipe. Use when serving MCP over Streamable HTTP with SDK v2 or debugging 400/-32020/-32602/500.
- `mcp-ai-wpoos-assistant-portability` — Operational guide for the NV oOS assistant export/import track: the canonical nvoos-assistant bundle (v1), the shared portability engine and its five surfaces (WP-CLI, REST, admin UI, AI tools, backup provider), the Pro blueprint exporter, credential redaction, legacy import compatibility, Content Graph port checklist. Use when extending or debugging assistant export/import, adding a surface, or changing the bundle schema.
- `mcp-ai-wpoos-astro-forge` — Ops guide for the NV oOS Astro Forge: the WP→Astro frontend generator in examples/nvoos-astro-forge (scaffold CLI, templates, loaders, sanitizer, CI gate). Use when forging a frontend, adding a template or collection, debugging the e2e gate, extending the wc/v3 Woo loader and MCP tools, running the design-rebuild loop (design block, contrast audit, verify), working the forms bridge, or curating CMS media (media manifest, EditorialBand, imagery).
- `mcp-ai-wpoos-astro-storefront` — NV-authored headless storefront: the nvoos-astro-bridge commerce contract (nvoos-commerce/v1), the examples/nvoos-astro-velocity app, dev/test loop, deployment, the ADS design system (DTCG tokens, drift gate, theming), the nvoos-astro-mcp control surface at /mcp (dual-era Streamable HTTP, fail-closed write auth), and the native→Woo catalog migration. Use on the storefront, bridge contract, tokens/themes, MCP mount, or catalog migration.
- `mcp-ai-wpoos-checkout-integration` — Integrate the NV oOS Complete purchase flow (vendor checkout API client) into standalone WordPress plugins: the vendor API contract (session/verify/health, 424/502 passthrough), the five-class client stack, the purchase-modal JS/CSS port recipe, wp.org commerce compliance and checkout test conventions. Use when adding the Get NV oOS Complete upsell or porting the commerce stack.
- `mcp-ai-wpoos-content-graph-spa` — Operational guide for the NV oOS Content Graph ↔ Pro SPA surface — the
- `mcp-ai-wpoos-dependabot-loop` — NV oOS Dependabot triage-and-remediation loop: querying open alerts via gh api, separating stale from genuinely vulnerable lockfile entries, choosing in-major override bumps, scoped overrides or deferred majors (npm pack signature diffing), regenerating the lockfile tree, rebuilding stale tracked bundles, dismissing alerts with the right reason. Use when fixing dependabot alerts or resuming a session.
- `mcp-ai-wpoos-dictation-app` — NV oOS Cognition desktop app (Tauri v2 + Rust, examples/nvoos-dictate): local-first engines (parakeet/whisper/fastconformer/moonshine/silero-vad), Stage-2 polish providers (openai_compat/nvoos, LM Studio, Ollama), camera detection + VLM relabeling, screen/document OCR (pdfium-render, DeepSeek-OCR), CDP browser agent, test/clippy gates. Use when building/debugging the app or adding engines, providers, vision/OCR or the browser agent.
- `mcp-ai-wpoos-ecosystem-port` — Operational guide for the base+pro → Content Graph ecosystem port loop — porting Pro addon files byte-identical into plugins/nvoos-content-graph-pro cluster-by-cluster (transform rules, byte-identity verifier, standalone-only wiring, dual-matrix validation, tracker updates, PR + self-merge). Use when the user asks to "continue the loop", "do the next cluster", "port <toolkit> to CG Pro", or resumes a Wave E/F port session.
- `mcp-ai-wpoos-gateway-ops` — NV oOS MCP Gateway (addons/mcp-gateway → nvoos-mcp-gateway mirror → Cloudways Velocity at mcp.nvoos.pro): public-key management, the upstream-401 token re-mint loop, deploy verification, the OAuth 2.1 / ChatGPT connector track (Auth0, DCR, PKCE), registry publishing via mcp-publisher, and directory submissions. Use when operating the gateway, debugging auth/upstream errors, deploying to Velocity, or continuing MCP directory submissions.
- `mcp-ai-wpoos-git-ops` — Git/GitHub workflow for mcp-ai-wpoos: PRs against alpha-working, staged commits (no git add -A), stacked-PR rebase, alpha-working → main squash-sync, shared-worktree discipline (no reset --hard over other agents' edits, --autostash), worktree cleanup, gh CLI gotchas. Use when creating or fixing PRs, syncing alpha-working to main, or pruning merged worktrees.
- `mcp-ai-wpoos-laravel-runtime` — Operational guide for the NV oOS Laravel runtime — docker/laravel/app-skeleton vs the gitignored app/ bind mount, the oos-laravel-* containers (vendor is a volume symlinked into lib/), the three PHPUnit suites and their baselines, WordPress probing without WP-CLI, the WP-role authorization model, and the Laravel gotchas. Use when changing docker/laravel/**, lib/laravel-adapter/**, or lib/core/**, or when a Laravel route, migration, or test fails.
- `mcp-ai-wpoos-model-foundry` — Operational guide for the NV oOS Model Foundry (Proposal 067): the Phase 1 Corpus Foundry (addons/pro/includes/model-foundry/) with consent-gated, deduplicated, PII-scrubbed exporters (trajectory_v1, preference_v1, docs_v1), the governance contract, row schemas, filter seams, tool-slice registration, and the test/validation gates. Use when extending the Corpus Foundry, debugging exports, wiring a data source, or continuing Phases 2-6.
- `mcp-ai-wpoos-playground-demos` — Operational guide for the NV oOS WordPress Playground demo blueprints (Content Graph Project Asteria, Complete × Ollama, Docs Hub Live Preview): blueprint authoring with runPHP seeds and generators, the CI Plugin Check gate, Playground worker crash modes, local Ollama integration (OLLAMA_ORIGINS, browser policy), and the CLI validation harness. Use when extending or debugging demos, adding a Playground demo, or triaging a crashing instance.
- `mcp-ai-wpoos-plugin` — Operational guide for the NV oOS (Open Operator System) WordPress plugin in Docker/WSL2 — setup, assistant creation, credential tokens, MCP tool calling, API key auto-detection, env bridging, common fixes, and IGCSE study setup. Use when setting up the plugin, creating assistants, generating MCP bridge tokens, troubleshooting Docker paths, bridging API keys, calling tools via JSON-RPC, or tuning bootstrap/autoload cost.
- `mcp-ai-wpoos-polyglot-boundary` — Polyglot boundary doctrine (Proposal 174): why lib/core stays PHP and other languages join as clients, gateways or sidecars over the MCP wire. The three licence tiers, the shared conformance-vector workflow, and the boundary gate commands.
- `mcp-ai-wpoos-public-chat-bubble` — Launch or clean up an NV oOS public chat bubble: dedicated public assistant, guest-safe settings, light mode, brand gradients, removing Jobs/attachments, and closing the three guest 401s. Use when the bubble must be simple and console-clean.
- `mcp-ai-wpoos-qb-desktop` — Operate the QuickBooks Desktop MCP server (Proposal 113) in examples/qb-desktop-mcp — read tools, the safe write tier (customer/item/vendor adds), the two-step confirm + revert flow, and the QBBRIDGE_WRITE_MODE gate. Use when working with QuickBooks Desktop data, booking to a company file, or re-enabling writes after owner sign-off.
- `mcp-ai-wpoos-service-exchange` — Operational guide for the NV oOS Service Exchange: Vite wizard + zero-dependency control plane in examples/nvoos-service-exchange deploying an expert's MCP SaaS estate on Cloudways. Covers Service Blueprint v1, the estate state machine, api→ssh→manual tiers, the Cloudways API v2 contract, probes and security invariants. Use when working on the Exchange app, blueprints/seeds, provisioning or Cloudways route verification.
- `mcp-ai-wpoos-spa-rest-contract` — Audit NV oOS console SPA clients (spa-v2/src/api/*.ts) against their REST controllers and fix contract drift: phantom fields, ignored params, missing routes/methods, admin-gated routes, envelope/field-name mismatches, route collisions, wp/v2 meta stripping. Use when a console page shows blank or wrong data, or when adding a console surface.
- `mcp-ai-wpoos-spa-ui` — UI stack, build and test conventions for NV oOS React SPA addons — the three sanctioned build patterns; Pro SPA and Complete Console apps with the spa-v2 ↔ console wiring map and two-bundle rule; island-embed pattern (087) with host token bridge; NDS tokens, Tailwind v4, @xyflow/react v12, vitest/jsdom and TS-shadows-JS gotchas. Use when building SPA addon UI, writing SPA JS tests or rebuilding JS.
- `mcp-ai-wpoos-test-suite` — Repair and triage guide for the NV oOS PHPUnit suite: Docker test env, CI log triage, PR new-file gates, and 103 recurring root-cause patterns (hook resets, singleton interference, WP_Error drift, static-registry leaks, fallback-autoloader masking, queue-worker contracts). Use when fixing PHPUnit tests, triaging CI logs, repairing test drift, or deciding production vs test fixes.
- `mcp-ai-wpoos-toolkit-audit` — Per-toolkit hardening audit loop for NV oOS Pro tools: scan addons/pro/includes/tools/<toolkit> (and its Content Graph Pro mirror) for unguarded shell calls, nonexistent client methods, string-assumed provider responses, enum/service mismatches, column drift, denominator gaps and silent import truncation; then fix, test (Docker PHPUnit), phpcs-validate. Use to audit a toolkit or continue the audit loop.
- `mcp-ai-wpoos-toolkit-creation` — End-to-end playbook for a new NV oOS Pro toolkit under addons/pro/includes/tools/<toolkit> — folder layout, tool class conventions (canonical envelope, two-gate sanitisation), the eleven registration surfaces, fixture/oracle testing, phpcs gotchas. Use to build a Pro toolkit, scaffold tools, register presets/toggles, or debug missing tools/menu. Complements mcp-ai-wpoos-toolkit-audit and mcp-ai-wpoos-test-suite.
- `mcp-ai-wpoos-toolkit-ingestion` — Open-format data ingestion for NV oOS Pro toolkits (Proposal 078): structural header matching over filename mapping, the table_map + header-matcher + name-guess resolution order, the multi-format loader (CSV/JSON/XLSX/ODS/PDF/photo), dedupe/retention banding, resumable imports, and the read-only ingest-review dashboard. Use when adding ingestion to a toolkit, ingesting owner files, or debugging partial or truncated imports.
- `mcp-ai-wpoos-toolkit-universalisation` — Rework an NV oOS Pro toolkit from a single-tenant demo into a universal product: currency-neutral schema with legacy aliases, Tenant Profile + token renderer, single-folder ingestor, CSV/PDF report export, add-a-tool drift checklist, re-seed-on-settings-save gotcha. Use to universalise, de-demo, multi-tenant, drop legacy venue/currency hardcoding, point at one Drive folder, export CSV/PDF reports, or avoid re-installing assistants on save.
- `mcp-ai-wpoos-updates` — Operational guide for NV oOS maintenance tracks: (1) Docs & Release Catch-Up — plan-first per-version docs, changelog, version bumps; (2) Model Catalog & Config Updates — the monthly model-config refresh (catalog + derived files); (3) PR Deferred-Item Sweep — review merged/closed PRs for deferred work and file GitHub issues. Use for 'catch up docs', 'update the model configs', 'review the week's PRs'.
- `mcp-ai-wpoos-wporg-submission` — WordPress.org submission readiness for NV oOS standalone plugins: the 18 guidelines, Plugin Check (PCP) CI/Docker gate, finding triage, recurring runtime-bug sweep, reviewer replies, readme/listing assets, packaging tri-sync and checkout disclosures. Use when preparing a submission, fixing plugin-check, triaging PCP findings, or auditing a plugin that works on activation but misbehaves later.
- `nvoos-forge-deploy` — Deploy forged Astro sites on Cloudways Velocity — mirror-branch contract (site/<name>, artifact at repo root, force-pushed), static vs managed tiers and deploy.json, app settings (output dir, build command, Entry server.js), pull-after-mirror-push, and WAF/shell-safe build traps. Use when a forge deploy fails, a site serves a stale artifact, or you are wiring a Velocity app to a mirror branch.
- `wp-abilities-api` — Register WordPress Abilities: machine-readable plugin operations with JSON Schema contracts, permission callbacks, optional REST exposure and AI/MCP-friendly discovery. Covers categories, wp_register_ability, WP_Ability::execute, REST run endpoints, meta.show_in_rest, annotations, Ability vs REST route vs custom hook. Use when exposing plugin features to agents, admin JS or external tools.
- `wp-action-scheduler` — Design and review Action Scheduler jobs (WP 3.9.x APIs): async, single, recurring and cron-expression actions; action_scheduler_init load timing; hook/args/group naming; unique/priority; idempotent callbacks; chunked workloads; activation/deactivation cleanup; WP-CLI debugging. Use when scheduling jobs with as_enqueue_async_action, as_schedule_single_action, as_schedule_recurring_action, as_schedule_cron_action or as_get_scheduled_actions.
- `wp-html-api` — Use WordPress' HTML API for safe HTML inspection/mutation instead of regex or DOMDocument. Covers WP_HTML_Tag_Processor, WP_HTML_Processor, set_attribute, remove_attribute, add_class, remove_class, set_modifiable_text, serialize_token, custom data attribute mapping and WP 6.9 setter escaping. Use when modifying rendered HTML, block output, shortcodes, filters, widget markup, email fragments or user-provided HTML.
- `wp-i18n-audit` — Audits WordPress plugin/theme PHP for i18n: text-domain consistency, escaped helpers (esc_html__, esc_attr__, esc_html_e), placeholder helpers (sprintf with translator comments, _n plurals, _x context), no variable text domains, no concatenation inside __(), load_plugin_textdomain, matching Text Domain header. Use before release, when reviewing PRs, adding strings or migrating text domains.
- `wp-plugin-architecture` — Designs and reviews the internal architecture of a WordPress plugin — folder layout, PSR-4 one-class-per-file discipline, Schema/Constants placement, composition-root vs singleton decisions, conditional asset enqueueing, script config via wp_add_inline_script, and prefixed custom-hook naming. Use when scaffolding includes/src, reviewing class organization, asset enqueue code, repeated strings, or "should I make this a singleton" decisions.
- `wp-plugin-assets-loading` — Register and enqueue WordPress plugin scripts/styles: WP 6.9 fetchpriority, script module args, footer placement, inline style limits, and removal of legacy IE conditional assets. Covers wp_enqueue_script args strategy/in_footer/fetchpriority, wp_register_script_module, wp_script_add_data, wp_style_add_data, dependency handles, conditional enqueueing, and avoiding asset bloat. Use when adding or reviewing plugin JS/CSS enqueue code.
- `wp-plugin-bootstrap` — Scaffolds and reviews a WordPress plugin's main PHP file: header (Requires Plugins for 6.5+), ABSPATH guard, path/url/version constants, Composer + PSR-4 with manual autoload fallback, activation requirements check, Plugin instantiation on plugins_loaded, WP 6.7+ translations not before after_setup_theme. Use when scaffolding or reviewing the main file; triggers: Plugin Name, register_activation_hook, Requires Plugins, composer.json.
- `wp-plugin-cron` — Design and review scheduled/background work in WordPress plugins: wp_schedule_event, wp_schedule_single_event, cron_schedules, wp_next_scheduled guards, activation scheduling, deactivation cleanup, WP-Cron pseudo-cron timing, DISABLE_WP_CRON/system cron, multisite per-blog cron, idempotent callbacks, chunking, Action Scheduler graduation. Use when adding scheduled jobs, debugging late/duplicate cron events, or choosing WP cron vs Action Scheduler.
- `wp-plugin-dto` — Design native DTOs in WordPress plugins without better-data: immutable data carriers, explicit from_array hydration, strict coercion over unchecked casts, WP_Error validation failures, sensitive-field discipline, nested DTO arrays, repositories/controllers/presenters separation. Use when adding FooDto, request/settings DTOs or admin-row shapes, or reviewing code that passes raw arrays, stdClass, WP_Post, WC_Order, $_POST or post meta through layers.
- `wp-plugin-hooks` — Design custom action/filter hooks emitted by a plugin: action vs filter semantics, prefixed names, docblocks, parameter stability, *_ref_array forwarding, and deprecated hook migration. Use when adding, reviewing, evolving, or deprecating a public hook surface. Triggers on do_action, apply_filters, apply_filters_deprecated, do_action_deprecated, apply_filters_ref_array, do_action_ref_array, did_action, did_filter, or hook @since docblocks.
- `wp-plugin-lifecycle` — Design and review WordPress plugin lifecycle events: activation (dbDelta, option/cron/cap seeding), deactivation (reversible cleanup, wp_unschedule_hook, never delete user data), uninstall.php (WP_UNINSTALL_PLUGIN guard, full removal). Multisite-aware; prefer uninstall.php over register_uninstall_hook. Use when scaffolding a plugin or debugging ghost cron events or orphan options.
- `wp-plugin-options-storage` — Picks the right WordPress storage primitive for plugin data: options, user/post/term/comment meta, transients, site options/site transients, custom tables. Covers grouped settings, autoload management, transient TTL rules, blob trade-offs, multisite caveats, naming conventions. Use when scaffolding settings, choosing persistence for plugin data, or auditing update_option/get_option/set_transient usage.
- `wp-plugin-presenter` — Design and review native presenter classes in WordPress plugins: DTOs/domain objects into REST arrays, admin rows, JS config, email variables and view models with allowlisted fields, redaction by default, formatting and escaping. Use when adding FooPresenter, response mappers, wp_send_json or rest_ensure_response data, or when code returns raw DTOs, WP_Post, WC_Order or get_object_vars.
- `wp-plugin-rewrite-rules` — Design and review custom WordPress URL rewrites: add_rewrite_rule, add_rewrite_tag, query_vars, CPT/taxonomy rewrite slugs, add_rewrite_endpoint, soft vs hard flushes, rewrite_rules cache behavior, and the rule that flush_rewrite_rules() must not run on every request. Use for custom pretty URLs, CPT permalink 404s, endpoint rewrites, and code containing flush_rewrite_rules or add_rewrite_rule.
- `wp-query-cache` — Review and implement WordPress query-cache usage on WP 6.9+ (salted query-cache helpers). Covers wp_cache_get_salted, wp_cache_set_salted, wp_cache_get_multiple_salted, wp_cache_get_last_changed, affected groups (post-queries, term-queries, user-queries, comment-queries, site-queries), and why plugins should use WP_Query APIs, not direct query-cache writes. Use when optimizing expensive reads, object-cache behavior, or cache invalidation bugs.
- `wp-rest-api` — Scaffolds and reviews WordPress REST endpoints: namespace/version, permission_callback (never __return_true on writes), args validate/sanitize, object-level current_user_can, WP_REST_Response/WP_Error envelopes, no sensitive columns, X-WP-Nonce cookie auth, REST vs admin-ajax. Use when adding or reviewing endpoints; triggers: register_rest_route, register_rest_field.
- `wp-security-audit` — Audits WordPress plugin or theme PHP for common security mistakes — missing nonce or capability checks, input sanitization, output escaping, unslashing, SQL preparation, AJAX nopriv exposure, file/path traversal, unsafe redirects. Use for PR review, pre-release checks, "is this secure", or code touching $_GET / $_POST / $_REQUEST / $_COOKIE / $_FILES / $_SERVER, admin-ajax / admin-post, REST, options, user meta, DB queries, or uploads.
- `wp-security-deep` — Deep security audit for WordPress plugin/theme PHP beyond sanitize/escape/nonce: PHP object injection (unserialize), SSRF in remote requests, CSRF on state-changing GET, mass assignment via $_POST loops, file include/template injection, mail header injection, ZipSlip, type-juggling in auth, TOCTOU races in option/meta locks. Use with wp-security-audit for complex plugins, REST APIs, remote fetchers, uploads, archives, or custom auth tokens.
- `wp-security-secrets` — Audits WordPress plugin/theme code for secrets and credentials: hardcoded API keys, DB credentials, signing secrets; weak randomness (rand, mt_rand, uniqid) for tokens, reset links, nonces, session IDs; md5/sha1/crypt instead of password_hash; insecure cookie flags (Secure, HttpOnly, SameSite); secrets in error_log/var_dump. Use before release, for auth/login/registration review, API-key or token work.
- `wp-utf8-text` — Handle UTF-8 and text encoding safely in WordPress plugins, especially WP 6.9+ wp_is_valid_utf8()/wp_scrub_utf8() replacing seems_utf8 checks. Covers when to validate, scrub or preserve invalid bytes; XML/JSON/feed/export boundaries; avoiding data loss from premature replacement. Use when processing imported text, CSV, XML, feeds, email, REST payloads, AI prompts, logs or filenames.

---

## 6. "When to update which file" — full checklist

| Change | Files to Update |
|--------|----------------|
| New naming convention or security rule | `CLAUDE.md`, `.github/copilot-instructions.md`, `.context/conventions.md` |
| New tool, hook, or REST endpoint | `CLAUDE.md` (architecture summary) or `docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md` (detail) |
| New BMAD agent or workflow change | `.bmad/agents/*.yaml`, `AGENTS.md`, `.bmad/teams/feature-development.yaml` |
| New subsystem context | `.context/`, `.context/README.md` (files table), `AGENTS.md` (context-loading pointer table) |
| New external AI agent | `AGENTS.md` (roster summary), this file (full inventory), `MAINTAINER_MAP.md` (AI coordination section) |
| New `includes/`, `addons/pro/includes/`, or `lib/<package>/src/` subdirectory | Add `README.md` per [folder README convention](../docs/developer/folder-readme-convention.md); run the matching `docs:check-folder-readmes` script |
| New or changed GitHub Custom Agent | `.github/agents/*.agent.md` (per layering rule in `AGENTS.md`), `AGENTS.md` (roster summary), this file (full inventory) — must be in the same PR. If a matching agent also exists in [`examples/agents/`](../examples/agents/), update `.zed/settings.json` so the Zed profile's tool block stays in sync. |
| New or upgraded third-party dependency | [`CREDITS.md`](../CREDITS.md); declare a new manifest in [`credits.scope.json`](../credits.scope.json); update the addon `README.md` Credits section; run `npm run credits:check:versions` and `npm run credits:licenses` |
| New bundled skill or skill pack | Add `SKILL.md` under `includes/bundled-skills/` (base) or `addons/pro/includes/bundled-skills/` (Pro); update the corresponding `THIRD_PARTY_NOTICES.md` if curated from an upstream catalogue; document in `docs/features/agent-skills.md` |
| New coding-time agent skill | Add `SKILL.md` under `.agents/skills/{slug}/`; update `.context/agent-inventory.md` §5 (index); run `npm run validate:skills` from the repo root |
| New `bin/` tool or MCP bridge | Update [`bin/README.md`](../bin/README.md) (tool tables + env vars); update `AGENTS.md` (roster summary if it drives a new agent profile) |
| New security infrastructure class | `CLAUDE.md` (security table row), `docs/developer/architecture/CLAUDE_ARCHITECTURE_PATTERNS.md` (detail), `.context/security-checklist.md`, `README.md` (features list), `docs/features/security-infrastructure.md` |

### Review cadence

These files should be reviewed whenever:

- A new AI coding agent is adopted
- The project's coding standards change materially
- A major version is released
- Quarterly, at minimum
