// SPDX-License-Identifier: LicenseRef-Proprietary
// SPDX-FileCopyrightText: NV Digital Solutions
/**
 * @fileoverview NV oOS WebUI Ops — operator panel and skin for the Hermes WebUI.
 * Adds an "NV oOS" rail button + overlay panel showing live agent/WebUI health,
 * MCP server and tool counts, the active profile and model, a draft-a-tool-prompt
 * sheet (never auto-runs), and registers the "NV oOS" skin.
 *
 * Contract (docs/EXTENSIONS.md on the host):
 *   - same-origin fetches use ABSOLUTE paths (`/api/...`) with
 *     `credentials: 'same-origin'` — never route-relative (breaks on
 *     /session/<id>);
 *   - every upstream value is rendered with textContent / createElement
 *     (no innerHTML with untrusted data);
 *   - settings go through HermesExtensionSettings (settings_schema), with a
 *     guarded fallback for cores without settings support;
 *   - no sidecar, no network_external, no filesystem.
 */
(() => {
  'use strict';

  const EXT = 'nv-oos-webui-ops';
  if (window.__nvOosWebuiOpsLoaded) return;
  window.__nvOosWebuiOpsLoaded = true;

  const RAIL_ID = 'nvOosOpsRailBtn';
  const OVERLAY_ID = 'nvOosOpsOverlay';
  const STYLE_ID = 'nvOosOpsStyles';
  const LEGACY_CFG_KEY = 'hermes-ext-nv-oos-webui-ops';

  // ── settings ───────────────────────────────────────────────────────────────
  function settingsAccessor() {
    try {
      const api = window.HermesExtensionSettings;
      if (api && typeof api.settingsForExtension === 'function') {
        const s = api.settingsForExtension(EXT);
        if (s && s.supported) return s;
      }
    } catch (_) {}
    return null;
  }
  function readCfg() {
    const s = settingsAccessor();
    if (s) {
      return {
        show_badge: s.get('show_badge') !== false,
        poll_seconds: clampInt(s.get('poll_seconds'), 5, 600, 30),
        default_tab: pickTab(s.get('default_tab')),
      };
    }
    return legacyCfg();
  }
  function legacyCfg() {
    try {
      const raw = localStorage.getItem(LEGACY_CFG_KEY);
      if (!raw) return { show_badge: true, poll_seconds: 30, default_tab: 'overview' };
      const c = JSON.parse(raw);
      return {
        show_badge: c.show_badge !== false,
        poll_seconds: clampInt(c.poll_seconds, 5, 600, 30),
        default_tab: pickTab(c.default_tab),
      };
    } catch (_) {
      return { show_badge: true, poll_seconds: 30, default_tab: 'overview' };
    }
  }
  function clampInt(v, min, max, dflt) {
    const n = typeof v === 'number' && Number.isFinite(v) ? Math.round(v) : dflt;
    return Math.min(max, Math.max(min, n));
  }
  function pickTab(v) {
    return (v === 'tools' || v === 'health' || v === 'overview') ? v : 'overview';
  }

  // ── small DOM helpers (escape-by-construction) ─────────────────────────────
  function el(tag, cls, text) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text != null) node.textContent = String(text);
    return node;
  }
  function clear(node) {
    while (node.firstChild) node.removeChild(node.firstChild);
  }
  function fmtBytes(n) {
    if (typeof n !== 'number' || !Number.isFinite(n)) return '—';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let i = 0;
    let v = n;
    while (v >= 1024 && i < units.length - 1) { v /= 1024; i += 1; }
    return (i === 0 ? Math.round(v) : v.toFixed(1)) + ' ' + units[i];
  }

  // ── absolute same-origin fetch (never route-relative) ──────────────────────
  function getJson(path) {
    return fetch(path, { credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : null))
      .catch(() => null);
  }

  // ── data model ─────────────────────────────────────────────────────────────
  const state = {
    health: null,
    sys: null,
    tools: [],
    servers: null,
    profile: null,
    activeProfile: null,
    models: null,
    fetchedAt: 0,
    lastError: null,
  };

  function refresh() {
    const jobs = [
      getJson('/api/health/agent').then((v) => { state.health = v; }),
      getJson('/api/system/health').then((v) => { state.sys = v; }),
      getJson('/api/mcp/tools').then((v) => {
        state.tools = (v && Array.isArray(v.tools)) ? v.tools : [];
      }),
      getJson('/api/mcp/servers').then((v) => { state.servers = v; }),
      getJson('/api/profiles').then((v) => { state.profile = v; }),
      getJson('/api/profile/active').then((v) => { state.activeProfile = v; }),
      getJson('/api/models').then((v) => { state.models = v; }),
    ];
    return Promise.all(jobs).then(() => {
      state.fetchedAt = Date.now();
      state.lastError = null;
      renderIfOpen();
    });
  }

  // ── derived summaries ──────────────────────────────────────────────────────
  function agentAlive() {
    const h = state.health;
    if (!h) return null;
    if (typeof h.alive === 'boolean') return h.alive;
    return null;
  }
  function toolCount() { return state.tools.length; }
  function serverCount() {
    const s = state.servers;
    if (Array.isArray(s)) return s.length;
    if (s && Array.isArray(s.servers)) return s.servers.length;
    if (s && typeof s === 'object') return Object.keys(s).length;
    return null;
  }
  function activeProfileName() {
    const a = state.activeProfile;
    if (a && typeof a === 'object') {
      return a.name || a.profile || a.active || (typeof a.profile === 'string' ? a.profile : null);
    }
    if (typeof a === 'string') return a;
    const p = state.profile;
    if (p && typeof p === 'object') return p.active || p.current || null;
    return null;
  }
  function activeModel() {
    const m = state.models;
    if (!m) return null;
    return m.active || m.default || m.current || (m.model ? m.model : null);
  }

  // ── skin (allowlisted tokens only) ─────────────────────────────────────────
  function registerSkin() {
    if (typeof window.registerHermesSkin !== 'function') return;
    try {
      window.registerHermesSkin({
        name: 'NV oOS',
        value: 'nv-oos',
        label: 'NV oOS',
        scheme: 'dark',
        colors: ['#0b1220', '#2f6fed', '#9ec5ff'],
        tokens: {
          '--bg': '#0b1220',
          '--surface': '#111a2e',
          '--surface2': '#16213a',
          '--text': '#e8eefc',
          '--text2': '#b9c6e0',
          '--muted': '#8a9bbd',
          '--accent': '#2f6fed',
          '--accent2': '#9ec5ff',
          '--accent-rgb': '47, 111, 237',
          '--accent-text': '#ffffff',
          '--border': '#24324f',
          '--border2': '#31426a',
          '--sidebar': '#0e1628',
          '--sidebar-text': '#dbe5f7',
          '--code-bg': '#0d1729',
          '--code-text': '#cfe0ff',
          '--link': '#7fb2ff',
        },
      });
    } catch (_) {}
  }

  // ── rail button ────────────────────────────────────────────────────────────
  function ensureRailButton() {
    if (!readCfg().show_badge) {
      const existing = document.getElementById(RAIL_ID);
      if (existing) existing.remove();
      return null;
    }
    if (document.getElementById(RAIL_ID)) return document.getElementById(RAIL_ID);
    const rail = document.querySelector('.rail');
    if (!rail) return null;
    const btn = document.createElement('button');
    btn.id = RAIL_ID;
    btn.type = 'button';
    btn.className = 'rail-btn nav-tab has-tooltip nv-oos-ops-rail';
    btn.dataset.tooltip = 'NV oOS';
    btn.setAttribute('aria-label', 'NV oOS operator panel');
    // static, trusted SVG (no upstream data)
    btn.innerHTML =
      '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
      '<circle cx="12" cy="12" r="9"/><path d="M12 3v18"/><path d="M3 12h18"/></svg>';
    btn.addEventListener('click', (ev) => { ev.preventDefault(); toggleOverlay(); });
    const spacer = rail.querySelector('.rail-spacer');
    if (spacer) rail.insertBefore(btn, spacer);
    else rail.appendChild(btn);
    return btn;
  }

  // ── overlay ────────────────────────────────────────────────────────────────
  let overlayOpen = false;
  let currentTab = 'overview';
  let pollTimer = null;

  function buildOverlay() {
    let ov = document.getElementById(OVERLAY_ID);
    if (ov) return ov;
    ov = document.createElement('div');
    ov.id = OVERLAY_ID;
    ov.className = 'nv-oos-ops-overlay';
    ov.style.display = 'none';

    const bar = el('div', 'nv-oos-ops-bar');
    bar.appendChild(el('span', 'nv-oos-ops-title', 'NV oOS'));
    bar.appendChild(el('span', 'nv-oos-ops-spacer'));

    const tabs = el('div', 'nv-oos-ops-tabs');
    ['overview', 'tools', 'health'].forEach((t) => {
      const b = el('button', 'nv-oos-ops-tab', t.charAt(0).toUpperCase() + t.slice(1));
      b.type = 'button';
      b.dataset.tab = t;
      b.addEventListener('click', () => { currentTab = t; renderOverlay(); });
      tabs.appendChild(b);
    });
    bar.appendChild(tabs);

    const refreshBtn = el('button', 'nv-oos-ops-btn', 'Refresh');
    refreshBtn.type = 'button';
    refreshBtn.addEventListener('click', () => refresh());
    bar.appendChild(refreshBtn);

    const closeBtn = el('button', 'nv-oos-ops-btn', '✕');
    closeBtn.type = 'button';
    closeBtn.setAttribute('aria-label', 'Close');
    closeBtn.addEventListener('click', () => closeOverlay());
    bar.appendChild(closeBtn);

    ov.appendChild(bar);
    const body = el('div', 'nv-oos-ops-body');
    ov.appendChild(body);
    document.body.appendChild(ov);
    return ov;
  }

  function renderIfOpen() {
    if (overlayOpen) renderOverlay();
  }

  function renderOverlay() {
    const ov = buildOverlay();
    const body = ov.querySelector('.nv-oos-ops-body');
    clear(body);

    ov.querySelectorAll('.nv-oos-ops-tab').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === currentTab);
    });

    if (currentTab === 'overview') renderOverview(body);
    else if (currentTab === 'tools') renderTools(body);
    else renderHealth(body);

    const meta = el('div', 'nv-oos-ops-meta',
      state.fetchedAt ? ('Updated ' + new Date(state.fetchedAt).toLocaleTimeString()) : 'Not refreshed yet');
    body.appendChild(meta);
  }

  function statCard(label, value, sub) {
    const card = el('div', 'nv-oos-ops-card');
    card.appendChild(el('div', 'nv-oos-ops-card-label', label));
    card.appendChild(el('div', 'nv-oos-ops-card-value', value));
    if (sub) card.appendChild(el('div', 'nv-oos-ops-card-sub', sub));
    return card;
  }

  function renderOverview(body) {
    const grid = el('div', 'nv-oos-ops-grid');
    const alive = agentAlive();
    const aliveLabel = alive === true ? 'Online' : alive === false ? 'Offline' : 'Unknown';
    const aliveCls = alive === true ? 'is-ok' : alive === false ? 'is-bad' : 'is-unk';
    grid.appendChild(statCard('Agent', aliveLabel, alive === null ? 'no gateway signal' : 'gateway health'))
      .classList.add(aliveCls);
    grid.appendChild(statCard('MCP tools', String(toolCount())));
    const sc = serverCount();
    grid.appendChild(statCard('MCP servers', sc === null ? '—' : String(sc)));
    grid.appendChild(statCard('Profile', activeProfileName() || '—'));
    grid.appendChild(statCard('Model', activeModel() || '—'));
    const sys = state.sys;
    if (sys && sys.metrics) {
      const cpu = sys.metrics.cpu && typeof sys.metrics.cpu.percent === 'number'
        ? Math.round(sys.metrics.cpu.percent) + '%' : '—';
      grid.appendChild(statCard('CPU', cpu));
      const mem = sys.metrics.memory;
      if (mem && typeof mem.percent === 'number') {
        grid.appendChild(statCard('Memory', Math.round(mem.percent) + '%',
          fmtBytes(mem.used_bytes) + ' / ' + fmtBytes(mem.total_bytes)));
      }
    }
    body.appendChild(grid);
  }

  function renderTools(body) {
    if (!state.tools.length) {
      body.appendChild(el('div', 'nv-oos-ops-empty', 'No MCP tools reported (or not signed in).'));
      return;
    }
    const list = el('div', 'nv-oos-ops-list');
    state.tools.slice(0, 200).forEach((t) => {
      const row = el('div', 'nv-oos-ops-row');
      const info = el('div', 'nv-oos-ops-row-main');
      info.appendChild(el('div', 'nv-oos-ops-row-name', t.name || '(unnamed tool)'));
      info.appendChild(el('div', 'nv-oos-ops-row-sub',
        (t.server ? t.server : 'unknown server') + (t.description ? ' — ' + t.description : '')));
      row.appendChild(info);
      const btn = el('button', 'nv-oos-ops-btn', 'Draft');
      btn.type = 'button';
      btn.title = 'Drafts a prompt into the composer (does not run the tool)';
      btn.addEventListener('click', () => draftPrompt(t));
      row.appendChild(btn);
      list.appendChild(row);
    });
    body.appendChild(list);
  }

  function renderHealth(body) {
    const pre = el('pre', 'nv-oos-ops-pre');
    const h = state.health || {};
    const s = state.sys || {};
    const snapshot = {
      agent: {
        alive: h.alive,
        checked_at: h.checked_at,
        details: h.details,
      },
      system: {
        metrics: s.metrics,
        errors: s.errors,
        runtime: s.runtime,
      },
    };
    pre.textContent = JSON.stringify(snapshot, null, 2);
    body.appendChild(pre);
  }

  // ── draft a prompt into the composer (NEVER execute) ───────────────────────
  function draftPrompt(tool) {
    const input = document.getElementById('msg');
    if (!input) {
      toast('Composer not found');
      return;
    }
    const server = tool.server ? ' (on the ' + tool.server + ' server)' : '';
    const draft = 'Use the ' + (tool.name || 'tool') + ' tool' + server + ' to: ';
    if (typeof window.switchPanel === 'function') {
      try { window.switchPanel('chat'); } catch (_) {}
    }
    input.value = draft;
    input.focus();
    try { input.selectionStart = input.selectionEnd = input.value.length; } catch (_) {}
    input.dispatchEvent(new Event('input', { bubbles: true }));
    toast('Drafted a request for "' + (tool.name || 'tool') + '" — review and send');
  }

  function toast(msg) {
    const node = el('div', 'nv-oos-ops-toast', msg);
    document.body.appendChild(node);
    setTimeout(() => { try { node.remove(); } catch (_) {} }, 2600);
  }

  // ── open / close / poll ────────────────────────────────────────────────────
  function toggleOverlay() { overlayOpen ? closeOverlay() : openOverlay(); }

  function openOverlay() {
    const cfg = readCfg();
    currentTab = cfg.default_tab;
    buildOverlay();
    const ov = document.getElementById(OVERLAY_ID);
    ov.style.display = 'flex';
    overlayOpen = true;
    const btn = document.getElementById(RAIL_ID);
    if (btn) btn.classList.add('active');
    document.addEventListener('keydown', escClose, true);
    refresh();
    startPolling(cfg.poll_seconds);
  }
  function closeOverlay() {
    const ov = document.getElementById(OVERLAY_ID);
    if (ov) ov.style.display = 'none';
    overlayOpen = false;
    const btn = document.getElementById(RAIL_ID);
    if (btn) btn.classList.remove('active');
    document.removeEventListener('keydown', escClose, true);
    stopPolling();
  }
  function escClose(ev) { if (ev.key === 'Escape') closeOverlay(); }

  function startPolling(seconds) {
    stopPolling();
    pollTimer = setInterval(() => {
      if (document.hidden || !overlayOpen) return;
      refresh();
    }, seconds * 1000);
  }
  function stopPolling() {
    if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
  }

  // ── boot ───────────────────────────────────────────────────────────────────
  function boot(attempt) {
    attempt = attempt || 0;
    if (document.querySelector('.rail')) {
      ensureRailButton();
      registerSkin();
      window.HermesNvOosWebuiOpsExtension = {
        version: '0.1.0',
        open: openOverlay,
        close: closeOverlay,
        refresh,
        getState: () => state,
      };
      return true;
    }
    if (attempt < 80) { setTimeout(() => boot(attempt + 1), 150); return false; }
    console.warn('[' + EXT + '] rail not found; not installed');
    return false;
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => boot(), { once: true });
  } else {
    boot();
  }
})();
