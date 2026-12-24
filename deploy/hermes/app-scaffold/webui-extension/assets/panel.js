// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview NV oOS Hello — minimal Hermes WebUI extension scaffold.
 * Injects a small badge into the WebUI shell and (optionally) calls a WebUI API.
 * Copy this bundle to define a real NV oOS extension.
 *
 * The WebUI injects this script before </body> when the bundle is listed in
 * its manifest (see ~/.hermes/webui/extensions/ or HERMES_WEBUI_EXTENSION_DIR).
 * Extensions run with the browser session's authority — keep them minimal and
 * review any real extension against docs/EXTENSIONS.md on the host.
 * To call a WebUI API from here use the normal same-origin endpoints
 * (e.g. fetch('/api/extensions/status')) — they follow the session auth.
 */
(() => {
  'use strict';

  const EXT_ID = 'nv-oos-hello';
  if (window.__nvOosHelloLoaded) return;
  window.__nvOosHelloLoaded = true;

  function mount() {
    if (document.getElementById('nvOosHelloBadge')) return;
    const el = document.createElement('div');
    el.id = 'nvOosHelloBadge';
    el.className = 'nv-oos-hello-badge';
    el.textContent = 'NV oOS extension loaded';
    document.body.appendChild(el);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
  } else {
    mount();
  }
})();
