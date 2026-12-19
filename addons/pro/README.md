# Open Operator System (NV oOS) - Pro Add-on

**COMMERCIAL PLUGIN** - Premium WordPress AI automation platform with 31 specialized professional toolkits.

---

> **⚠️ PROPRIETARY SOFTWARE**  
> This is commercial software licensed for authorized users only.  
> Patent Pending (Application #19/410,504)  
> © 2025 NV Digital Solutions - All Rights Reserved

---

## Overview

The **Pro Add-on** is a premium commercial extension that transforms the base Open Operator System into a comprehensive enterprise-grade AI automation platform. It adds **31 specialized professional toolkits** with **289+ advanced tools** powered by best-in-class NPM packages.

**This is NOT open-source software.** It is a commercial product available only through authorized channels with proper licensing.

## Pro SPA v2 Shortcode

The Pro SPA v2 (React chat surface) can be embedded on the front end with the
`[nvoos_pro_spa]` shortcode — chat-first "embedded" mode: conversation view,
transcripts sidebar, memory, skills (OKF), tool shortcuts, slash commands, and
HITL approvals. No admin routes are exposed.

```
[nvoos_pro_spa assistant_id="12" theme="dark" height="720px" show_sidebar="1"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `assistant_id` | server default | Assistant post ID to bind the chat to. |
| `mode` | `embedded` | `embedded` (chat-first) or `admin` (full SPA — `manage_options` only). |
| `theme` | `auto` | `auto`, `light`, or `dark`. |
| `height` | `640px` | Optional CSS height for the instance. |
| `guest` | `0` | `1` enables guest access (requires the global "Allow Guest Access" security setting and a valid `assistant_id`). |
| `allow_sensitive_tools` | `0` | `1` forwards `allow_sensitive_tools` to the chat endpoint. |
| `show_sidebar` | `1` | `0` hides the conversations sidebar. |

Guests are authenticated with the base plugin's guest-token machinery
(`X-WP-MCP-AI-Guest` header); transcripts/memory/threads endpoints are omitted
for guests. One embedded instance per page is supported.

A Gutenberg block (**NV oOS Pro SPA v2**, category *NV oOS Toolkits*) wraps the
same attributes. Override rendering with the `nvoos_pro_spa_can_render` filter
(`false` short-circuits to an empty string).

## Professional Toolkits

The Pro Add-on includes **31 specialized professional toolkits** organized into the following categories.

> **Per-toolkit documentation:** every toolkit has a dedicated overview page in
> [`docs/toolkits/`](docs/toolkits/README.md) that covers its activation setting, custom
> post types, admin pages, tool list, and any compliance considerations.

### 📄 Document & Content Management

#### 1. Document Generation Toolkit ✅
**NPM Packages**: `pdfkit`, `docx`, `exceljs`

Professional document creation directly from WordPress:
- **PDF Generation**: Reports, invoices, certificates, portfolios
- **Word Documents**: Rich formatting, templates, mail merge
- **Excel Spreadsheets**: Complex formulas, charts, data exports

**Use Cases**: Automated reporting, invoice generation, business documentation

#### 2. Multilingual Content Toolkit ✅
**NPM Packages**: `i18next`, `franc`, `google-translate-api-x`, `iso-639-1`  
**10 Tools** - Phase 2.4 Complete

AI-powered translation and localization:
- Auto-translate posts, pages, and WooCommerce products
- Translation memory with reuse
- RTL language optimization (Arabic, Hebrew)
- Quality assurance and SEO optimization

**Use Cases**: International businesses, global publishers, multi-country e-commerce

---

### 🎨 Media & Creative Production

#### 3. Media Toolkit ✅
**NPM Package**: `sharp` v0.33.5

High-performance image processing:
- Hardware-accelerated resize, crop, rotate
- Format conversion (JPEG, PNG, WebP, AVIF, TIFF)
- Color manipulation, effects, filters
- Batch processing

**Use Cases**: Image optimization, automated thumbnails, bulk transformations

#### 4. Image Production Toolkit ✅
**Phase 2.8 Complete**

Advanced image creation and manipulation:
- AI-powered image generation
- Template-based designs
- Brand asset management
- Batch production workflows

**Use Cases**: Marketing assets, social media graphics, brand materials

#### 5. Video Production Toolkit ✅
**NPM Packages**: `fluent-ffmpeg`, `ffmpeg-static`, `ffprobe-static`, `subtitle`  
**12 Tools** - Phase 2.3 Complete

Professional video editing and optimization:
- Create videos from images
- Auto-generate captions/subtitles
- Trim, merge, resize, compress
- Platform-specific optimization (YouTube, TikTok, Instagram)

**Use Cases**: Social media content, video marketing, content automation

---

### 💼 Business Management

#### 6. Project Management System ✅
**NPM Package**: `ics` v3.8.1

Complete project workflow management:
- Projects, tasks, and events management
- Calendar integration (.ics exports)
- AI-powered task planning
- Timeline and milestone tracking

**Use Cases**: Team collaboration, project timelines, event coordination

#### 7. CRM & Email Marketing Toolkit ✅
**Phase 2.1 Complete**

Customer relationship management:
- Contact and lead management
- Email campaign automation
- Customer segmentation
- Sales pipeline tracking

**Use Cases**: Sales teams, marketing automation, customer engagement

#### 8. Financial Planner Toolkit ✅
**24 Tools** - Phase 2.5 Complete

Comprehensive financial planning:
- Retirement planning (5 tools)
- Budget & expense tracking (5 tools)
- Investment portfolio management (5 tools)
- Debt & loan calculators (3 tools)
- Savings goal planning (2 tools)
- Financial literacy tools (4 tools)

**Use Cases**: Financial advisors, wealth management, personal finance

---

### 🛒 E-commerce & Sales

#### 9. E-commerce Toolkit ✅
**NPM Packages**: `@woocommerce/woocommerce-rest-api`, `stripe`, `currency.js`  
**20 Tools** - Phase 2.2 Complete

Advanced WooCommerce automation:
- Product management with variations (5 tools)
- Order processing and fulfillment (5 tools)
- Customer segmentation and CLV (3 tools)
- Inventory forecasting (3 tools)
- Marketing campaigns and cart recovery (4 tools)

**Use Cases**: Online stores, marketplaces, B2B commerce, subscriptions

---

### 📱 Social Media & Analytics

#### 10. Social Media Management Toolkit ✅
**NPM Packages**: `twitter-api-v2`, `facebook-node-sdk`, `linkedin-api-client`  
**15 Tools** - Phase 2.3 Complete

Multi-platform social media automation:
- Cross-platform publishing (Facebook, Instagram, Twitter, LinkedIn, TikTok)
- Smart scheduling with optimal timing
- Engagement monitoring and auto-responses
- Unified analytics dashboard

**Use Cases**: Social media managers, agencies, brands, influencers

#### 11. Analytics Toolkit ✅
**NPM Packages**: `d3`, `mathjs`, `regression`, `fast-csv`, `chart.js`  
**12 Tools** - Phase 2.4 Complete

Business intelligence and predictive analytics:
- Custom dashboards and KPI tracking
- Cohort and funnel analysis
- Revenue forecasting with ML
- Churn prediction
- Multi-touch attribution modeling

**Use Cases**: Data-driven businesses, marketing teams, product managers

---

### 🏗️ Development & Architecture

#### 12. Site Creator Toolkit ✅
**Phase 2.10 Complete**

Advanced site creation and management:
- Page and section builders
- Widget creation tools
- Template management
- Architect Agent integration

**Use Cases**: Web agencies, site builders, theme developers

#### 13. Architect Agent Toolkit ✅
**Self-editing AI capabilities**

GitHub Copilot CLI parity for WordPress:
- Code analysis and editing
- Autonomous code improvements
- Plugin development assistance
- Technical documentation

**Use Cases**: Plugin developers, agency developers, technical teams

#### 14. Architectural Design Toolkit ✅
**Phase 2.10 Complete**

Professional architectural design tools:
- Blueprint and drawing management
- Project specifications
- Material calculations
- Client presentations

**Use Cases**: Architects, interior designers, construction firms

#### 15. AI Tool Builder Toolkit
**Phase 2.9 - In Planning**

Meta-toolkit for creating custom AI tools:
- Tool scaffolding and generation
- Code templates and boilerplates
- Testing frameworks
- Documentation automation

**Use Cases**: Plugin developers, AI consultants, custom solutions

---

### 📅 Scheduling & Events

#### 16. Calendar Booking Toolkit ✅
**Phase 2.6 Complete**

Appointment and booking management:
- Online scheduling
- Calendar synchronization
- Automated reminders
- Availability management

**Use Cases**: Service businesses, consultants, healthcare providers

#### 17. DJ Management Toolkit ✅
**Phase 2.7 Complete**

Entertainment and event management:
- Playlist management
- Equipment tracking
- Event scheduling
- Client management

**Use Cases**: DJs, event planners, entertainment businesses

---

### 🏥 Healthcare & Compliance

#### 18. Health & Wellness Management System ✅
**CPT-based management system**

Complete health records management:
- Patient/member management (people & pets)
- Medical records and checkups
- Prescription tracking
- Insurance policy management
- Allergy tracking

**Use Cases**: Healthcare providers, wellness centers, veterinary clinics

#### 19. Healthcare Imaging Toolkit ✅
**DICOM-aware medical imaging viewer**

Imaging studies, DICOM metadata extraction, audit log, and admin viewer page:
- `mcp_ai_imaging_study` CPT
- DICOM metadata extractor (modality, study/series UIDs)
- Append-only audit log
- REST controller + admin viewer

**Use Cases**: Radiology workflow, clinical review, DICOMweb integration
**Activation**: `enable_healthcare_imaging`
**Docs**: [docs/toolkits/healthcare-imaging.md](docs/toolkits/healthcare-imaging.md)

#### 20. Regulatory Registration Toolkit ✅
**Phase 2.11 Complete**

Compliance and registration management:
- License tracking
- Permit management
- Renewal automation
- Compliance reporting

**Use Cases**: Regulated industries, professional services, healthcare
**Activation**: `enable_regulatory_registration_toolkit`
**Docs**: [docs/toolkits/regulatory-registration.md](docs/toolkits/regulatory-registration.md)

---

### ⚖️ Legal & Financial Services

#### 21. Law Firm Toolkit ✅
**64 tools across 7 modules**

Practice management for solo attorneys and firms:
- Matter, Client, Document, Time Entry, Trust Transaction CPTs
- Intake, matter management, document automation, billing & trust
- Litigation support, compliance & ethics, research & analytics
- ABA Model Rules / IOLTA aligned

**Use Cases**: Solo practitioners, boutique and AmLaw firms, legal-tech vendors
**Activation**: `enable_law_firm_toolkit`
**Docs**: [docs/toolkits/law-firm.md](docs/toolkits/law-firm.md)

#### 22. CRE Debt & Securitization Toolkit ✅
**57 tools across 5 modules**

Commercial real-estate debt analytics:
- Originations, Underwriting, Debt Fund, CMBS / CRE CLO, Asset Management
- Aligned with CREFC / MBA / ARGUS / CCIM / CFA standards
- Loan and Property CPTs, Portfolio Dashboard

**Use Cases**: CRE lenders, debt funds, CMBS issuers, special servicers
**Activation**: `enable_cre_debt_toolkit`
**Docs**: [docs/toolkits/cre-debt.md](docs/toolkits/cre-debt.md)

---

### 📍 Location & Geography

#### 23. Places Management System ✅
**NPM Package**: `@turf/turf` v7.3.2

Advanced geospatial management:
- Location database with Google Maps integration
- Distance calculations and routing
- Point-in-polygon queries
- Area measurements and proximity analysis
- Geographic buffering

**Use Cases**: Location-based services, tourism, real estate, delivery services

---

### 🎓 Education & Assessment

#### 24. Quiz System ✅
**NPM Package**: `katex` v0.16.27

Educational assessment with math support:
- LaTeX math equation rendering
- Complex mathematical notation
- Fast server-side rendering
- JetEngine CCT integration

**Use Cases**: Educational institutions, online courses, STEM content

#### 25. ECA Management System ✅
**Extra-Curricular Activities CPT system**

Manage clubs, sports, electives, and student enrolments:
- ECA and Student CPTs with REST API
- Enrolment, attendance, conflicts, timetables
- Notifications and workflow rules
- Participation analytics and Excel export
- iSAMS/SOCS MIS sync
- Google Classroom integration (12 tools): course listing, roster/course sync,
  announcements, coursework, submissions, guardians, analytics, and push watch

**Use Cases**: Schools, universities, after-school programs, membership clubs
**Activation**: `enable_eca_management` (+ `enable_eca_classroom_integration` for Google Classroom)
**Docs**: [docs/toolkits/eca-management.md](docs/toolkits/eca-management.md)

---

### 🔐 Security, Cognition & Communication

#### 26. Password Vault Manager ✅
**Phase 2.11 Complete**

Secure credential management:
- AES-256-GCM encryption
- Password generation
- Multi-factor authentication support
- Secure sharing
- Bitwarden import/export and sync

**Use Cases**: Development teams, IT departments, agencies
**Docs**: [docs/toolkits/password-vault.md](docs/toolkits/password-vault.md)

#### 27. Extended Cognition Toolkit ✅
**Sensor inputs for AI agents**

Camera, microphone, screen and motion capture grounded in Clark & Chalmers (1998)
extended-mind theory. Privacy-first, with explicit per-session consent.

**Use Cases**: Accessibility, field service, hands-free assistants
**Activation**: `enable_extended_cognition_toolkit`
**Docs**: [docs/toolkits/extended-cognition.md](docs/toolkits/extended-cognition.md)

#### 28. Chat Channels Integration Toolkit ✅
**Multi-platform messaging**

Slack, Microsoft Teams, Google Chat, WhatsApp, web chat and webhooks behind a
single Channel Contacts / Channel Messages CPT model, with broadcast tooling.

**Use Cases**: Customer support, omnichannel marketing, internal comms
**Activation**: `enable_chat_channels_toolkit`
**Docs**: [docs/toolkits/chat-channels.md](docs/toolkits/chat-channels.md)

#### 29. Skills Manager ✅
**Agent skills (agentskills.io)**

Pro UI and REST API for portable, file-based agent skills: upload, edit, version,
research and assign skills to assistants.

**Use Cases**: Building reusable AI playbooks across assistants
**Docs**: [docs/toolkits/skills-manager.md](docs/toolkits/skills-manager.md)

#### 30. Vector Storage Pro Tools ✅
**RAG / file_search prep**

Pro extensions over OpenAI vector stores: file preparation, HTML→Markdown
conversion, structured-data extraction, research aggregation.

**Use Cases**: Knowledge-base assistants, RAG pipelines
**Docs**: [docs/toolkits/vector-storage.md](docs/toolkits/vector-storage.md)

#### 31. Vision Analysis Toolkit ✅
**Image object counting**

The `analyze_image_objects` tool detects and counts objects in an image
(attachment, file, URL, or base64) via HuggingFace OWLv2 / Ollama detectors,
VLM counting, or hybrid label normalization; `annotate=true` returns a
GD-drawn labeled bounding-box copy as a media attachment.

**Use Cases**: Inventory checks, quality control, visual analytics
**Activation**: `enable_vision_analysis_toolkit` (off by default; NV oOS → Vision Analysis settings page)
**Docs**: [docs/toolkits/vision-analysis-toolkit.md](docs/toolkits/vision-analysis-toolkit.md)

---

### 📋 Formatting & Code Tools

**Integrated Tools:**
- **Code Formatting**: `prettier` v3.8.0 for JavaScript, PHP, CSS, HTML, JSON, YAML
- **Email Templates**: `mjml` v4.18.0 for responsive email generation
- **Math Rendering**: `katex` for mathematical formulas across toolkits

## Commercial Licensing

### ⚠️ Licensing Requirements

This is **proprietary commercial software** and requires a valid license for use:

- **Not Open Source**: This software is NOT available under GPL or any open-source license
- **License Required**: Each installation requires an active commercial license
- **Patent Pending**: Protected by pending patent (Application #19/410,504)
- **Copyright**: © 2025 NV Digital Solutions - All Rights Reserved
- **No Redistribution**: Unauthorized copying, distribution, or modification is prohibited

**Licence documents:** the scope statement for this add-on is [`LICENSE`](LICENSE)
(SPDX: `LicenseRef-Proprietary`), and the repository-wide map — including the GPL
base plugin and the MIT shared kernels — is [`../../LICENSING.md`](../../LICENSING.md).
Per-file `SPDX-License-Identifier` headers are authoritative.

### License Types

1. **Single Site License** - For individual WordPress installations
2. **Multi-Site License** - For WordPress multisite networks
3. **Agency License** - For web development agencies and consultants
4. **Enterprise License** - For large organizations with custom requirements

**For licensing inquiries**: Contact NV Digital Solutions at https://nvdigitalsolutions.com

---

## Installation

### Production Deployment (Recommended)

⚠️ **IMPORTANT**: Installation requires a valid commercial license.

#### From ZIP File (Distributed Package)

The ZIP distribution includes most dependencies (~35+ NPM packages) pre-packaged in `assets/vendor` for immediate functionality. CDN-loaded packages (chart.js, katex, d3, axios, mathjs, prettier) are loaded automatically from jsDelivr with fallback support.

```bash
# Extract the plugin ZIP file to wp-content/plugins/
# Plugin works immediately - no npm install required!
# Optional: To include CDN packages locally for offline use
cd wp-content/plugins/mcp-ai-wpoos-pro
npm install --production
```

**Note:** The ZIP distribution (~33MB) includes most vendor packages pre-packaged. Six CDN-loaded packages are loaded from jsDelivr for optimal performance. Run `npm install` only if you need these packages locally (offline installations).

#### From Git Clone (Development)

When cloning from the repository, all dependencies are already included:

```bash
# The repo includes fully pre-packaged assets/vendor directory (all 40+ packages)
# No additional setup required - works immediately!
cd addons/pro
# Optional: Update dependencies
npm install
```

**Note:** The Git repository includes the complete pre-packaged `assets/vendor` directory (~80MB with all packages including CDN ones) so the plugin works immediately after cloning without running `npm install`.

### CDN-Loaded Packages (ZIP Distribution)

For performance and size optimization, these packages are loaded from jsDelivr CDN with automatic fallback:
- **chart.js** (~420KB) - Chart rendering
- **katex** (~3.1MB) - LaTeX math rendering  
- **d3** (~864KB) - Data visualization
- **axios** (~1.6MB) - HTTP client
- **mathjs** (~17MB) - Advanced mathematics
- **prettier** (~500KB) - Code formatting

### System-Dependent Packages (Requires npm install)

**canvas** - PDF OCR functionality:
- **Status**: JavaScript lib files included in cloned repo (72KB), excluded from ZIP
- **Native Binaries**: NOT included (must be compiled for your platform)
- **OCR Availability**: 
  - ✅ Image OCR works immediately (uses Tesseract.js)
  - ❌ PDF OCR requires native binaries compilation
- **Installation Required**: 
  ```bash
  cd addons/pro
  npm install canvas@2
  ```
  > **Note**: `canvas@3+` requires Node.js `>=20.9.0`. Use `canvas@2` for compatibility with Node 18.x and Node 20.x (prior to 20.9.0).  
  > **Permission issues on shared hosts (e.g. Cloudways)**: If you get `EACCES: permission denied` creating `node_modules`, run `mkdir node_modules && chmod 775 node_modules` first, then retry `npm install canvas@2`.
- **System Requirements**: 
  - Linux: `libcairo2-dev`, `libpango1.0-dev`, `libjpeg-dev`, `libgif-dev`, `librsvg2-dev`
  - macOS: `cairo`, `pango` (via Homebrew)
  - Windows: Visual Studio Build Tools

**Important**: The canvas JavaScript library files in the repo are incomplete without native binaries. PDF OCR will fail with error: "Canvas module not available. PDF OCR requires canvas for rendering." Install canvas when you need PDF OCR functionality.

**Why Native Binaries Cannot Be Pre-packaged:**

Native binaries are:
- **Platform-specific**: Linux binaries won't work on macOS/Windows
- **Architecture-specific**: x64 binaries won't work on arm64
- **Node version-specific**: Node 18 binaries won't work on Node 20/22/24
- **System library-dependent**: Require matching Cairo/Pango versions

Including pre-compiled binaries would only work for ONE specific configuration (e.g., Ubuntu 22.04 + Node 20 + x64) and fail for all other deployments. The `npm install canvas@2` approach guarantees compatibility by compiling for your exact environment.

To install system-dependent and CDN packages:
1. Set `define( 'WP_MCP_AI_PRO_DISABLE_CDN', true );` in `wp-config.php`, OR
2. Enable "Disable CDN Loading" in plugin settings, OR  
3. Run `npm install --production` after installation

**Note**: Canvas requires system-level libraries (libvips on Linux, Cairo on macOS/Windows) to be installed on the server for PDF OCR functionality.

### Development Setup (Authorized Developers Only)

For authorized development with additional dev dependencies:

```bash
cd addons/pro
npm install
```

### Production Install (Optional)

To reinstall only production dependencies:

```bash
cd addons/pro
npm install --production
```

---

## Toolkit Activation

Toolkits are enabled through WordPress admin settings:

**Settings → NV oOS → Pro Features**

### Available Toolkit Settings:

**Document & Content:**
- `enable_document_generation_toolkit` - PDF/Word/Excel generation
- `enable_multilingual_toolkit` - Translation and localization

**Media & Creative:**
- `enable_media_toolkit` - Image processing with Sharp
- `enable_image_production_toolkit` - Advanced image creation
- `enable_video_production_toolkit` - Video editing and optimization

**Business Management:**
- `enable_project_management` - Projects, tasks, events
- `enable_crm_toolkit` - Customer relationship management
- `enable_financial_planner_toolkit` - Financial planning tools

**E-commerce & Sales:**
- `enable_ecommerce_toolkit` - WooCommerce automation
- `enable_woocommerce_tools` - Additional WooCommerce integration

**Social Media & Analytics:**
- `enable_social_media_toolkit` - Multi-platform social management
- `enable_analytics_toolkit` - Business intelligence
- `enable_chat_channels_toolkit` - Unified Slack/Teams/Google Chat/WhatsApp/web messaging

**Development & Architecture:**
- `enable_site_creator_toolkit` - Site building tools
- `enable_architect_agent_toolkit` - AI code assistance
- `enable_architectural_design_toolkit` - Architectural design
- `enable_ai_tool_builder_toolkit` - Custom tool creation

**Scheduling & Events:**
- `enable_calendar_booking_toolkit` - Appointment scheduling
- `enable_dj_management_toolkit` - DJ and event management

**Healthcare & Compliance:**
- `enable_health_wellness_management` - Health records system
- `enable_healthcare_imaging` - DICOM imaging viewer (PHI)
- `enable_regulatory_registration_toolkit` - Compliance management

**Legal & Financial Services:**
- `enable_law_firm_toolkit` - Practice management for law firms
- `enable_cre_debt_toolkit` - CRE debt and securitization analytics

**Location & Geography:**
- `enable_places_management` - Location management

**Education:**
- `enable_quiz_system` - Quiz management with math support

**Cognition:**
- `enable_extended_cognition_toolkit` - Camera/mic/screen/motion capture (privacy-gated)

**Additional Features:**
- `enable_ai_cpt_management` - AI-enhanced post types
- `enable_eca_management` - Entity-Component-Attribute system
- `enable_jetengine_tools` - JetEngine CCT integration

## Technology Stack

### NPM Packages (31 Total)

All packages are:
- **Actively maintained** (updated in last 6 months)
- **Well-documented** with extensive usage examples
- **MIT or permissive licenses**
- **High download counts** (community trusted)
- **Production-ready** with no critical security vulnerabilities

**Core Packages:**
- `sharp` v0.33.5 - Image processing
- `pdfkit`, `docx`, `exceljs` - Document generation
- `fluent-ffmpeg`, `ffmpeg-static`, `ffprobe-static` - Video processing
- `katex` v0.16.27 - Math rendering
- `@turf/turf` v7.3.2 - Geospatial analysis
- `chart.js` v4.5.1 - Data visualization
- `prettier` v3.8.0 - Code formatting
- `mjml` v4.18.0 - Email templates
- `ics` v3.8.1 - Calendar files

**E-commerce & Business:**
- `@woocommerce/woocommerce-rest-api` - WooCommerce integration
- `stripe` - Payment processing
- `currency.js` - Currency handling

**Social Media:**
- `twitter-api-v2` - Twitter/X integration
- `facebook-node-sdk` - Facebook integration
- `linkedin-api-client` - LinkedIn integration
- `axios` - HTTP client

**Analytics & Data:**
- `d3` - Data visualization
- `mathjs` - Mathematics
- `regression` - Statistical analysis
- `fast-csv` - CSV processing

**Internationalization:**
- `i18next` - Translation framework
- `franc` - Language detection
- `google-translate-api-x` - Translation API
- `iso-639-1` - Language codes

**Video & Media:**
- `gif-encoder` - GIF creation
- `subtitle` - Subtitle processing
- `video-stitch` - Video merging

**Additional Utilities:**
- Various supporting packages for specialized functionality

## Architecture

### Production Dependencies Strategy

The Pro add-on leverages production dependencies from the base plugin's `node_modules/` directory (managed via the root `package.json`). This ensures all Pro addon NPM packages are available without duplicating dependencies:

```json
// Base plugin package.json includes all Pro dependencies:
{
  "dependencies": {
    "@turf/turf": "^7.3.2",
    "sharp": "^0.33.5",
    "katex": "^0.16.11",
    "ics": "^3.8.1",
    "prettier": "^3.4.2",
    "mjml": "^4.18.0",
    "fluent-ffmpeg": "^2.1.3",
    // ... (see package.json for full list)
  }
}
```

This ensures:
- ✅ **Centralized dependency management** - All dependencies in one place
- ✅ **No duplication** - Shared dependencies between base and Pro
- ✅ **Production-ready** - Works immediately in WordPress
- ✅ **Simple updates** - Update versions in one location

### File Size Optimization

Test and documentation files are excluded from tracked packages:
- No test directories
- No example files
- No markdown docs (except README/LICENSE)
- Source files only where needed

## Requirements

- **WordPress**: 6.0 or higher
- **PHP**: 7.4 or higher (8.0+ recommended)
- **Node.js**: 18+ (for development only, not required for production)
- **Valid License**: Commercial license required for all installations

### System Requirements for Specific Packages

- **sharp**: Requires libvips (automatically handled by sharp)
- **fluent-ffmpeg**: Requires FFmpeg installed on server (for video toolkit)
- **WooCommerce**: Required for E-commerce toolkit
- **JetEngine**: Optional, enables CCT features for various toolkits

---

## Feature Comparison

### Base Plugin vs Pro Add-on

| Feature | Base Plugin | Pro Add-on |
|---------|-------------|------------|
| AI Assistants | ✅ | ✅ |
| Basic Tools | ✅ 35 tools | ✅ Same |
| **Pro Toolkits** | ❌ | ✅ **24 toolkits** |
| **Total Tools** | 35 | **249-289 tools** |
| Document Generation | ❌ | ✅ PDF, Word, Excel |
| Video Processing | ❌ | ✅ Full suite |
| E-commerce Automation | ❌ | ✅ 20 tools |
| Social Media Management | ❌ | ✅ 15 tools |
| Financial Planning | ❌ | ✅ 24 tools |
| Multi-language Support | ❌ | ✅ 10 tools |
| Advanced Analytics | ❌ | ✅ 12 tools |
| Project Management | ❌ | ✅ Full system |
| Health Records | ❌ | ✅ Complete |
| Places/Geospatial | ❌ | ✅ Advanced |
| Image Production | ❌ | ✅ Professional |
| Architect Agent | ❌ | ✅ AI coding |
| Site Creator | ❌ | ✅ Advanced |
| Calendar Booking | ❌ | ✅ Complete |
| **License** | GPL-3.0 | **Commercial** |
| **Support** | Community | **Commercial** |
| **Updates** | Public repo | **Licensed access** |

---

## Troubleshooting

For detailed troubleshooting guidance, see [TROUBLESHOOTING.md](./docs/TROUBLESHOOTING.md).

### Common Issues

#### JavaScript/CSS Not Loading in Base+Pro Setup
If the Password Generator & Authenticator page displays but buttons don't work, ensure you're running v1.3.0+ which includes the fix for asset URL detection in separate plugin installations. See [TROUBLESHOOTING.md](./docs/TROUBLESHOOTING.md#javascriptcss-not-loading) for details.

#### sharp Installation Issues

If sharp fails to install, ensure build tools are available:

```bash
# Ubuntu/Debian
sudo apt-get install build-essential libvips-dev

# CentOS/RHEL
sudo yum install gcc-c++ vips-devel

# macOS
brew install vips
```

### fluent-ffmpeg Not Working

Install FFmpeg on your server:

```bash
# Ubuntu/Debian
sudo apt-get install ffmpeg

# CentOS/RHEL
sudo yum install ffmpeg

# macOS
brew install ffmpeg
```

## Documentation

- **Per-Toolkit Documentation**: [`docs/toolkits/`](./docs/toolkits/README.md) — overview page for every toolkit (activation flag, CPTs, admin pages, tool list, compliance notes)
- **Pro Toolkit Documentation**: See [`docs/`](./docs/) directory for deep-dive guides
- **Tool Reference**: Comprehensive documentation in each toolkit's `includes/tools/<toolkit>/README.md`
- **Integration Guides**: Phase implementation documentation
- **NPM Package Details**: [`docs/NPM_PACKAGE_OPPORTUNITIES.md`](./docs/NPM_PACKAGE_OPPORTUNITIES.md)
- **Architecture**: [`docs/TOOLKIT_ARCHITECTURE.md`](./docs/TOOLKIT_ARCHITECTURE.md) and [`docs/TOOLKIT_ARCHITECTURE_PATTERNS.md`](./docs/TOOLKIT_ARCHITECTURE_PATTERNS.md)
- **Base Plugin Docs**: See `/docs/` in main repository

---

## Commercial License & Legal

### License Terms

This is **proprietary software**. See LICENSE file for full terms.

**Key Restrictions:**
- ❌ No redistribution without authorization
- ❌ No modification without license terms
- ❌ No open-source release or GPL conversion
- ✅ Commercial use requires valid license
- ✅ Source code access for licensed users only

**Patent Pending**: Application #19/410,504 - "System and Method for Dynamic AI Orchestration Layer with Real-Time Capability Gating and Resource Budgeting."

### Intellectual Property

All code, documentation, and materials are:
- **Copyright © 2025 NV Digital Solutions**
- **All Rights Reserved**
- **Protected by U.S. and international copyright law**
- **Patent pending on core technologies**

---

## Commercial Support

### Support Channels

- **Commercial Support**: Priority support for licensed users
- **Email**: support@nvdigitalsolutions.com
- **Documentation**: Comprehensive guides included with license
- **Updates**: Automatic updates via WordPress admin (licensed sites only)

### Enterprise Support

Enterprise customers receive:
- ✅ Direct developer access
- ✅ Custom feature development
- ✅ Priority bug fixes
- ✅ Dedicated account management
- ✅ Training and onboarding
- ✅ SLA guarantees

**Contact**: https://nvdigitalsolutions.com/enterprise

---

## Pricing & Purchase

### How to Purchase

This is a **commercial product** available through authorized channels only.

**To purchase a license:**
1. Visit https://nvdigitalsolutions.com
2. Select your license type (Single Site, Multi-Site, Agency, Enterprise)
3. Complete purchase and receive license key
4. Install plugin and activate with license key

**Volume Licensing**: Contact sales team for agency and enterprise pricing.

---

## Frequently Asked Questions

### Is this open source?
**No.** This is commercial proprietary software. It requires a valid license and is not available under GPL or any open-source license.

### Can I use this without a license?
**No.** All installations require an active commercial license. Unauthorized use violates copyright and patent law.

### What's included with my license?
- Full access to all 24 Pro toolkits
- Commercial support
- Regular updates
- Documentation and training materials
- Patent-pending AI orchestration technology

### Can I modify the code?
Licensed users may customize for their own use, but redistribution of modified versions is prohibited without authorization.

### Do you offer refunds?
See our refund policy at https://nvdigitalsolutions.com/refund-policy

### Can I transfer my license?
License transfers may be permitted under certain conditions. Contact support for details.

---

## Copyright & Trademark

**Copyright © 2025 NV Digital Solutions - All Rights Reserved**

Open Operator System (NV oOS) is a trademark of NV Digital Solutions.

**Company Website**: https://nvdigitalsolutions.com  
**Support Email**: support@nvdigitalsolutions.com  
**Sales Inquiries**: sales@nvdigitalsolutions.com

This document and all associated materials are proprietary (source-available); publication grants no license to use them.

---

*Last Updated: February 2026*  
*Version: Pro Add-on 1.0.0*  
*Document Version: 2.0*

## Credits

The Pro addon bundles a substantial set of third-party PHP libraries (under `addons/pro/vendor/`) and Node.js packages (under `addons/pro/assets/vendor/`). Every package keeps its upstream `LICENSE` file in place. The complete attribution index — package · version · license · upstream URL · copyright holder — lives in [`CREDITS.md`](../../CREDITS.md) at the repository root.

The in-product surface for Pro npm packages is the **NV oOS → Pro Packages** admin page, which renders status alongside upstream URL, license, and copyright for every Pro Node.js dependency.

Headline acknowledgements:

- **PHP:** TCPDF (Nicola Asuni), Dompdf, PHPSpreadsheet, PHPWord (PHPOffice), smalot/pdfparser, Masterminds/html5-php, sabberworm/php-css-parser, dvdoug/BoxPacker, maennchen/ZipStream-PHP, thiagoalessio/tesseract-ocr-for-php.
- **JavaScript:** Sharp (lovell), pdfkit, pdf-lib, exceljs, docx (dolanmiu), tesseract.js (naptha), pdf.js (Mozilla), Cheerio, Stripe, Twitter API v2 (PLhery), Turf.js, KaTeX, mathjs, MJML, axios, validator.js, libphonenumber-js, qrcode (soldair), Remotion (custom license — see remotion.dev/license).
- **Bundled Agent Skills:** curated from [`Lonsdale201/wp-agent-skills`](https://github.com/Lonsdale201/wp-agent-skills) (© Soczó Kristóf, MIT) — see `addons/pro/includes/bundled-skills/THIRD_PARTY_NOTICES.md`.
- **Tier 5 — Chat Service Utilities (May 2026):** `@nvdigitalsolutions/nvoos-client-tools`, `nvoos-chat-memory`, `nvoos-attachments`, `nvoos-cron-status`, `nvoos-transcription` — all MIT, © NV Digital Solutions. Surfaced on the **NV oOS → Pro Packages** admin screen.
- **Tier 4 — Browser-AI Runtime (April 2026):** `@nvdigitalsolutions/nvoos-llm-worker`, `nvoos-model-loader`, `nvoos-transformers-client` — all MIT, © NV Digital Solutions.
