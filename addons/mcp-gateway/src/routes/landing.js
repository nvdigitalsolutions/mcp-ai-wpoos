// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Landing page (GET /).
 *
 * Human-readable entry point for directory reviewers and prospective users:
 * what the endpoint is, how OAuth sign-in and per-account site reach work,
 * copy-paste client configs, and the optional read-only sandbox credential.
 * No secrets, ever — with one deliberate exception: the operator-published
 * sandbox key (`PUBLIC_DEMO_KEY`), a public-by-design, site-scoped
 * credential. When unset, the sandbox section is omitted.
 */

import express from 'express';

const PAGE = `<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>NV oOS MCP Gateway — WordPress + Laravel</title>
	<meta name="description" content="NV oOS MCP Gateway — one OAuth-secured Model Context Protocol endpoint for NV oOS WordPress and Laravel sites, with namespaced tools, quotas and policy.">
	<link rel="canonical" href="https://mcp.nvoos.pro/">
	<meta property="og:type" content="website">
	<meta property="og:title" content="NV oOS MCP Gateway — WordPress + Laravel">
	<meta property="og:description" content="One OAuth-secured MCP endpoint for NV oOS WordPress and Laravel sites: signed-in accounts reach their bound sites through namespaced tools.">
	<meta property="og:url" content="https://mcp.nvoos.pro/">
	<script type="application/ld+json">
{"@context":"https://schema.org","@type":"SoftwareApplication","name":"NV oOS MCP Gateway","applicationCategory":"DeveloperApplication","operatingSystem":"Cloud","description":"One OAuth-secured MCP endpoint for NV oOS WordPress and Laravel sites, with namespaced tools, quotas and policy.","url":"https://mcp.nvoos.pro/","license":"https://www.gnu.org/licenses/gpl-3.0.html","keywords":"MCP, Model Context Protocol, WordPress, Laravel"}
	</script>
	<link rel="icon" type="image/svg+xml" href="/assets/mcp-gateway.svg">
	<style>
		body { font-family: system-ui, sans-serif; max-width: 720px; margin: 3rem auto; padding: 0 1rem; line-height: 1.6; background: #f6f0de; color: #1b1e2e; }
		code, pre { background: #efe7cd; border-radius: 6px; }
		code { padding: 0.1rem 0.35rem; }
		pre { padding: 1rem; overflow-x: auto; border: 1px solid #e4dabd; }
		h1 { border-bottom: 2px solid #e4dabd; padding-bottom: 0.5rem; }
		a { color: #053c5b; }
		header { display: flex; align-items: center; gap: 1rem; margin: 1rem 0 0.5rem; }
		header img { width: 88px; height: 88px; }
		header h1 { border-bottom: 0; padding-bottom: 0; margin: 0; }
	</style>
</head>
<body>
	<header>
		<img src="/assets/mcp-gateway.svg" alt="NV oOS MCP Gateway icon" width="88" height="88">
		<h1>NV oOS MCP Gateway</h1>
	</header>
	<p>
		A fleet-scoped <strong>Model Context Protocol</strong> endpoint for the
		NV oOS (Open Operator System) <strong>WordPress and Laravel</strong> platform.
		Sign in with OAuth and your MCP client sees the tools of the NV oOS sites
		bound to your account, namespaced as
		<code>&lt;site-slug&gt;_&lt;tool&gt;</code>. NV oOS runs on WordPress
		(GPL-3.0-or-later base plugin) or Laravel (proprietary runtime); the gateway
		speaks MCP to both.
	</p>
	<h2>Endpoint</h2>
	<pre>POST /mcp   (JSON-RPC 2.0 · streamable HTTP · MCP 2026-07-28)
GET  /mcp   (server discovery JSON)</pre>
	<h2>Authentication</h2>
	<h3>OAuth 2.1 (recommended)</h3>
	<p>
		Add <code>https://mcp.nvoos.pro/mcp</code> as a remote MCP server in Claude
		or any OAuth-capable MCP client. The gateway publishes
		<a href="/.well-known/oauth-protected-resource">RFC 9728 protected-resource metadata</a>,
		so the client discovers the authorization server, signs you in with OAuth 2.1
		and PKCE (dynamic client registration supported), and sends bearer access
		tokens. Each signed-in account reaches only the NV oOS sites bound to it;
		tools are namespaced <code>&lt;site-slug&gt;_&lt;tool&gt;</code> and scoped
		by each site's Fleet Operator allowlist.
	</p>
	<h3>API keys</h3>
	<p>
		Requests may also authenticate with a public API key:
		<code>Authorization: Bearer &lt;your-key&gt;</code>.
		Keys are issued by the operator of this gateway and map to a set of
		sites; tool scoping is enforced server-side by each site's Fleet
		Operator allowlist.
	</p>
	<h2>Client examples</h2>
	<p>Claude Code — OAuth sign-in:</p>
	<pre>claude mcp add --transport http nvoos https://mcp.nvoos.pro/mcp
# then run /mcp in Claude Code and authenticate</pre>
	<p>MCP client config — OAuth sign-in:</p>
	<pre>{
	  "mcpServers": {
	    "nvoos": {
	      "type": "http",
	      "url": "https://mcp.nvoos.pro/mcp"
	    }
	  }
	}</pre>
	<p>MCP client config — operator-issued API key:</p>
	<pre>{
	  "mcpServers": {
	    "nvoos": {
	      "type": "http",
	      "url": "https://mcp.nvoos.pro/mcp",
	      "headers": { "Authorization": "Bearer YOUR_KEY" }
	    }
	  }
	}</pre>
	<p>For editors, the <code>nvoos-mcp-bridge</code> npm package provides a stdio relay:</p>
	<pre>npx -y @nvdigitalsolutions/nvoos-mcp-bridge
# env: MCP_AI_BASE_URL=https://mcp.nvoos.pro/mcp
# env: MCP_AI_TOKEN=&lt;your-key&gt;</pre>
	__DEMO_SECTION__
	<h2>Health</h2>
	<p><a href="/health">GET /health</a> — public status (no auth required).</p>
	<footer>
		<p>
			Built on <a href="https://nvdigitalsolutions.com/wpoos">NV oOS</a> ·
			<a href="https://github.com/nvdigitalsolutions/mcp-ai-wpoos">GitHub</a>
		</p>
	</footer>
</body>
</html>
`;

const SANDBOX_SECTION = `<h2>Sandbox — read-only key</h2>
	<p>
		For a quick connectivity check without an account, an operator-published
		read-only key is bound to the sandbox site
		(<a href="https://nvoos.pro">nvoos.pro</a>) and exposes two namespaced
		tools: <code>demo_get_environment_status</code> (live WordPress/PHP/plugin
		report) and <code>demo_deep_research</code> (multi-step web research with
		citations). It is a shared sandbox for evaluation — not an account's sites.
	</p>
	<pre>Authorization: Bearer __DEMO_KEY__</pre>
`;

/**
 * Escape a value for HTML text context. Gateway keys are base64url, but
 * the env value is operator-controlled — escape defensively.
 *
 * @param {string} value Raw value.
 * @return {string} Escaped value.
 */
function escapeHtml( value ) {
	return String( value )
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' )
		.replace( /'/g, '&#39;' );
}

/**
 * Build the landing router. When the config carries `demoKey`
 * (`PUBLIC_DEMO_KEY`), the optional sandbox section is rendered with the
 * escaped key; otherwise that section is omitted. The primary OAuth and
 * API-key docs keep their placeholders.
 *
 * @return {import('express').Router} Router.
 */
export function landingRouter() {
	const router = express.Router();
	router.get( '/', ( req, res ) => {
		const demoKey = req.app.get( 'gatewayConfig' ).demoKey || '';
		const sandbox = demoKey
			? SANDBOX_SECTION.replace( '__DEMO_KEY__', () => escapeHtml( demoKey ) )
			: '';
		const page = PAGE.replace( '__DEMO_SECTION__', () => sandbox );
		res.type( 'html' ).send( page );
	} );
	return router;
}
