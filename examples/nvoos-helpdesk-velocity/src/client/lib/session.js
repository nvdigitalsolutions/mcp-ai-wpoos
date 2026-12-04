// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shared client session state and navigation helpers.
 * Kept separate from app.js so views can import it without cycles.
 */

export const state = {
  user: null,
  csrf: '',
  meta: null,
  demo: false,
  workspace: 'NV oOS Helpdesk',
  aiEnabled: false,
  route: { name: '', params: {}, query: new URLSearchParams() },
  routeToken: 0,
  viewCleanup: null,
  shellAbort: null,
  pendingG: false,
};

export function setSession({ user, csrf }) {
  if (user !== undefined) state.user = user;
  if (csrf !== undefined) state.csrf = csrf;
}

export function setMeta(meta) {
  state.meta = meta;
  state.aiEnabled = Boolean(meta?.aiEnabled);
  state.workspace = meta?.workspaceName || state.workspace;
}

export function isStaff() {
  return Boolean(state.user && (state.user.role === 'agent' || state.user.role === 'admin'));
}

export function isAdmin() {
  return Boolean(state.user && state.user.role === 'admin');
}

export function displayName(user = state.user) {
  return user?.name || user?.email || 'Account';
}

export function navigate(path) {
  const target = path.startsWith('#') ? path : `#${path}`;
  if (window.location.hash === target) {
    window.dispatchEvent(new HashChangeEvent('hashchange'));
    return;
  }
  window.location.hash = target;
}

export function currentToken() {
  return state.routeToken;
}
