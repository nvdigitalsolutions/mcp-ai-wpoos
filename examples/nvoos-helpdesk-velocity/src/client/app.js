// SPDX-License-Identifier: MIT
/**
 * @fileoverview Application boot, shell, hash router and global keyboard shortcuts.
 * Views mount into the shared shell and swap on hash navigation.
 */

import { api, setCsrf } from './lib/api.js';
import { state, setSession, setMeta, isStaff, isAdmin, navigate } from './lib/session.js';
import {
  h,
  mount,
  icon,
  toast,
  openModal,
  emptyState,
  loadingBlock,
  errorBlock,
  keyIsTyping,
  relativeTime,
  avatar,
} from './lib/dom.js';
import { renderLogin } from './views/login.js';
import { renderInbox } from './views/inbox.js';
import { renderTicket } from './views/ticket.js';
import { renderPortal } from './views/portal.js';
import { renderKb } from './views/kb.js';
import { renderDashboard } from './views/dashboard.js';
import { renderSettings } from './views/settings.js';

const THEME_KEY = 'nvoos-helpdesk-theme';

function applyTheme(theme) {
  if (theme === 'light' || theme === 'dark') {
    document.documentElement.dataset.theme = theme;
  } else {
    delete document.documentElement.dataset.theme;
  }
  try {
    if (theme) localStorage.setItem(THEME_KEY, theme);
    else localStorage.removeItem(THEME_KEY);
  } catch {
    /* storage may be disabled */
  }
}

function resolvedTheme() {
  if (document.documentElement.dataset.theme) return document.documentElement.dataset.theme;
  return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function toggleTheme() {
  applyTheme(resolvedTheme() === 'dark' ? 'light' : 'dark');
  const button = document.querySelector('[data-action="theme"]');
  if (button) {
    button.replaceChildren(icon(resolvedTheme() === 'dark' ? 'sun' : 'moon', 18));
    button.setAttribute('aria-label', resolvedTheme() === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
  }
}

try {
  applyTheme(localStorage.getItem(THEME_KEY) || null);
} catch {
  /* ignore */
}

// ---------------------------------------------------------------------------
// Routing
// ---------------------------------------------------------------------------

function parseRoute() {
  const raw = decodeURI(window.location.hash.replace(/^#/, '') || '/');
  const [pathPart, queryPart = ''] = raw.split('?');
  const segments = pathPart.split('/').filter(Boolean);
  const query = new URLSearchParams(queryPart);

  let name = 'notFound';
  const params = {};
  if (!segments.length) {
    name = isStaff() ? 'inbox' : 'portal';
  } else if (segments[0] === 'inbox') {
    name = 'inbox';
  } else if (segments[0] === 'tickets' && segments[1]) {
    name = 'ticket';
    params.ref = decodeURIComponent(segments[1]);
  } else if (segments[0] === 'portal') {
    name = 'portal';
  } else if (segments[0] === 'kb') {
    name = 'kb';
    if (segments[1]) params.slug = decodeURIComponent(segments[1]);
  } else if (segments[0] === 'dashboard') {
    name = 'dashboard';
  } else if (segments[0] === 'settings') {
    name = 'settings';
  } else if (segments[0] === 'login') {
    name = 'login';
  }

  if (!isStaff() && ['inbox', 'dashboard', 'settings'].includes(name)) name = 'portal';
  if (name === 'settings' && !isAdmin()) name = 'dashboard';
  return { name, params, query };
}

const TITLES = {
  inbox: 'Inbox',
  ticket: 'Ticket',
  portal: 'Help center',
  kb: 'Knowledge base',
  dashboard: 'Dashboard',
  settings: 'Settings',
  login: 'Sign in',
  notFound: 'Not found',
};

function updateNav(route) {
  const active = route.name === 'ticket' ? 'inbox' : route.name;
  for (const link of document.querySelectorAll('[data-nav]')) {
    const isActive = link.dataset.nav === active;
    link.classList.toggle('is-active', isActive);
    if (isActive) link.setAttribute('aria-current', 'page');
    else link.removeAttribute('aria-current');
  }
}

async function renderRoute() {
  if (!state.user) return;
  const route = parseRoute();
  state.route = route;
  const token = ++state.routeToken;
  const container = document.getElementById('view');
  if (!container) return;

  updateNav(route);
  document.title = `${TITLES[route.name] || 'Helpdesk'} · ${state.workspace}`;
  if (typeof state.viewCleanup === 'function') {
    try {
      state.viewCleanup();
    } catch {
      /* cleanup is best-effort */
    }
    state.viewCleanup = null;
  }
  mount(container, loadingBlock());
  const ctx = {
    container,
    params: route.params,
    query: route.query,
    token,
    isCurrent: () => state.routeToken === token && state.route === route,
  };

  try {
    if (route.name === 'inbox') await renderInbox(ctx);
    else if (route.name === 'ticket') await renderTicket(ctx);
    else if (route.name === 'portal') await renderPortal(ctx);
    else if (route.name === 'kb') await renderKb(ctx);
    else if (route.name === 'dashboard') await renderDashboard(ctx);
    else if (route.name === 'settings') await renderSettings(ctx);
    else if (route.name === 'login') await boot();
    else {
      mount(
        container,
        emptyState({
          iconName: 'search',
          title: 'Page not found',
          body: 'That link does not match a page in this workspace.',
          action: h(
            'button',
            { class: 'btn btn--secondary', attrs: { type: 'button' }, on: { click: () => navigate('/') } },
            'Go home',
          ),
        }),
      );
    }
    window.scrollTo({ top: 0, behavior: 'auto' });
    container.focus({ preventScroll: true });
  } catch (error) {
    if (ctx.isCurrent()) {
      mount(container, errorBlock(error?.message || 'Failed to load the page.', { retry: renderRoute }));
    }
  }
}

// ---------------------------------------------------------------------------
// Shell
// ---------------------------------------------------------------------------

function navLink(href, label, iconName, key) {
  return h(
    'a',
    { class: 'nav-link', href, dataset: { nav: key }, attrs: { 'aria-label': label } },
    icon(iconName, 17),
    h('span', { text: label }),
  );
}

function menuItem(label, iconName, onClick, { danger = false } = {}) {
  return h(
    'button',
    {
      class: ['menu-item', danger ? 'menu-item--danger' : ''],
      attrs: { type: 'button', role: 'menuitem' },
      on: { click: onClick },
    },
    icon(iconName, 16),
    h('span', { text: label }),
  );
}

function renderShell() {
  if (state.shellAbort) state.shellAbort.abort();
  state.shellAbort = new AbortController();
  const { signal } = state.shellAbort;

  const search = h('input', {
    class: 'input',
    type: 'search',
    placeholder: isStaff() ? 'Search tickets…' : 'Search help articles…',
    attrs: { 'aria-label': isStaff() ? 'Search tickets' : 'Search help articles' },
    id: 'global-search',
  });
  const searchForm = h(
    'form',
    {
      class: 'global-search',
      attrs: { role: 'search' },
      on: {
        submit: (event) => {
          event.preventDefault();
          const query = search.value.trim();
          navigate(`${isStaff() ? '/inbox' : '/kb'}${query ? `?q=${encodeURIComponent(query)}` : ''}`);
        },
      },
    },
    icon('search', 16),
    search,
  );

  const themeButton = h(
    'button',
    {
      class: 'icon-btn',
      attrs: {
        type: 'button',
        'data-action': 'theme',
        'aria-label': resolvedTheme() === 'dark' ? 'Switch to light theme' : 'Switch to dark theme',
      },
      on: { click: toggleTheme },
    },
    icon(resolvedTheme() === 'dark' ? 'sun' : 'moon', 18),
  );

  const menu = h('div', { class: 'menu', attrs: { role: 'menu', hidden: true } });
  menu.append(
    h('div', { class: 'menu-label', text: state.user.email }),
    menuItem('Profile', 'user', () => {
      closeMenu();
      openProfileDialog();
    }),
    menuItem('Change password', 'lock', () => {
      closeMenu();
      openPasswordDialog();
    }),
    menuItem('Keyboard shortcuts', 'help', () => {
      closeMenu();
      openShortcutsDialog();
    }),
    h('div', { class: 'menu-sep' }),
    menuItem('Sign out', 'logout', () => {
      closeMenu();
      signOut();
    }, { danger: true }),
  );

  const userButton = h(
    'button',
    {
      class: 'user-button',
      attrs: { type: 'button', 'aria-haspopup': 'menu', 'aria-expanded': 'false' },
      on: {
        click: () => {
          const hidden = menu.hidden;
          menu.hidden = !hidden;
          userButton.setAttribute('aria-expanded', String(hidden));
        },
      },
    },
    avatar(state.user.name, { small: true }),
    h('span', { class: 'user-name', text: state.user.name }),
    icon('chevronDown', 14),
  );

  const userMenu = h('div', { class: 'user-menu' }, userButton, menu);

  function closeMenu() {
    menu.hidden = true;
    userButton.setAttribute('aria-expanded', 'false');
  }

  document.addEventListener(
    'click',
    (event) => {
      if (!userMenu.contains(event.target)) closeMenu();
    },
    { signal },
  );
  document.addEventListener(
    'keydown',
    (event) => {
      if (event.key === 'Escape') closeMenu();
    },
    { signal },
  );

  const brandHref = isStaff() ? '#/inbox' : '#/portal';
  const nav = h(
    'nav',
    { class: 'topbar-nav', attrs: { 'aria-label': 'Main navigation' } },
    isStaff()
      ? [
          navLink('#/inbox', 'Inbox', 'inbox', 'inbox'),
          navLink('#/kb', 'Knowledge base', 'book', 'kb'),
          navLink('#/dashboard', 'Dashboard', 'chart', 'dashboard'),
          isAdmin() ? navLink('#/settings', 'Settings', 'sliders', 'settings') : null,
        ]
      : [navLink('#/portal', 'Home', 'home', 'portal'), navLink('#/kb', 'Knowledge base', 'book', 'kb')],
  );

  const topbar = h(
    'header',
    { class: 'topbar' },
    h(
      'a',
      { class: 'brand', href: brandHref },
      h('img', { class: 'brand-mark', src: 'favicon.svg', alt: '' }),
      h('span', { class: 'brand-text', text: state.workspace }),
      state.demo ? h('span', { class: 'brand-env', text: 'Demo' }) : null,
    ),
    nav,
    h('div', { class: 'topbar-spacer' }),
    searchForm,
    h('div', { class: 'topbar-actions' }, themeButton, userMenu),
  );

  const view = h('main', { class: 'view', id: 'view', attrs: { tabindex: '-1' } });
  mount(document.getElementById('app'), h('div', { class: 'app-shell' }, topbar, view));

  document.addEventListener(
    'keydown',
    (event) => {
      if (event.metaKey || event.ctrlKey || event.altKey) return;
      if (keyIsTyping(event)) {
        if (event.key === 'Escape') closeMenu();
        return;
      }
      if (event.key === '?') {
        event.preventDefault();
        openShortcutsDialog();
        return;
      }
      if (event.key === '/') {
        event.preventDefault();
        document.getElementById('global-search')?.focus();
        return;
      }
      if (event.key === 'n') {
        event.preventDefault();
        window.dispatchEvent(new CustomEvent('nvoos:new-ticket'));
        return;
      }
      if (event.key === 'g') {
        state.pendingG = true;
        setTimeout(() => {
          state.pendingG = false;
        }, 900);
        return;
      }
      if (state.pendingG) {
        state.pendingG = false;
        const destinations = {
          i: isStaff() ? '/inbox' : '/portal',
          p: '/portal',
          k: '/kb',
          d: isStaff() ? '/dashboard' : '/portal',
          s: isAdmin() ? '/settings' : isStaff() ? '/dashboard' : '/portal',
        };
        if (destinations[event.key]) {
          event.preventDefault();
          navigate(destinations[event.key]);
        }
      }
    },
    { signal },
  );
}

// ---------------------------------------------------------------------------
// Dialogs
// ---------------------------------------------------------------------------

function openProfileDialog() {
  const name = h('input', { class: 'input', value: state.user.name, attrs: { maxlength: '120', required: '' } });
  const title = h('input', {
    class: 'input',
    value: state.user.title || '',
    attrs: { maxlength: '120', placeholder: 'e.g. Support lead' },
  });
  const form = h(
    'form',
    {
      on: {
        submit: async (event) => {
          event.preventDefault();
          try {
            const data = await api.patch('/api/v1/me', { name: name.value.trim(), title: title.value.trim() });
            state.user = { ...state.user, ...data.user };
            toast('Profile updated.', 'success');
            close();
            renderShell();
            renderRoute();
          } catch (error) {
            toast(error.message, 'error');
          }
        },
      },
    },
    h('div', { class: 'field' }, h('label', { class: 'label', text: 'Name' }), name),
    h('div', { class: 'field' }, h('label', { class: 'label', text: 'Job title' }), title),
    h('div', { class: 'row' }, h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, 'Save changes')),
  );
  const { close } = openModal({ title: 'Your profile', body: form });
}

function openPasswordDialog() {
  const current = h('input', {
    class: 'input',
    type: 'password',
    attrs: { autocomplete: 'current-password', required: '' },
  });
  const next = h('input', {
    class: 'input',
    type: 'password',
    attrs: { autocomplete: 'new-password', required: '', minlength: '10' },
  });
  const confirm = h('input', {
    class: 'input',
    type: 'password',
    attrs: { autocomplete: 'new-password', required: '', minlength: '10' },
  });
  const form = h(
    'form',
    {
      on: {
        submit: async (event) => {
          event.preventDefault();
          if (next.value !== confirm.value) {
            toast('New passwords do not match.', 'error');
            return;
          }
          try {
            await api.post('/api/v1/me/password', {
              currentPassword: current.value,
              newPassword: next.value,
            });
            toast('Password changed. Other sessions were signed out.', 'success');
            close();
          } catch (error) {
            toast(error.message, 'error');
          }
        },
      },
    },
    h('div', { class: 'field' }, h('label', { class: 'label', text: 'Current password' }), current),
    h('div', { class: 'field' }, h('label', { class: 'label', text: 'New password' }), next, h('p', { class: 'hint', text: 'At least 10 characters. Length is more important than symbols.' })),
    h('div', { class: 'field' }, h('label', { class: 'label', text: 'Confirm new password' }), confirm),
    h('div', { class: 'row' }, h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, 'Change password')),
  );
  const { close } = openModal({ title: 'Change password', body: form });
}

function openShortcutsDialog() {
  const shortcuts = [
    ['/', 'Focus search'],
    ['n', 'New ticket'],
    ['g then i', 'Go to inbox'],
    ['g then p', 'Go to portal'],
    ['g then k', 'Go to knowledge base'],
    ['g then d', 'Go to dashboard'],
    ['g then s', 'Go to settings'],
    ['?', 'Show this help'],
    ['Esc', 'Close dialogs and menus'],
  ];
  const rows = shortcuts.map(([key, description]) =>
    h('tr', null, h('td', null, h('kbd', { text: key })), h('td', { text: description })),
  );
  const body = h(
    'div',
    null,
    h('table', { class: 'data-table' }, h('tbody', null, rows)),
    h('p', { class: 'hint', text: 'Inside the inbox, use j and k to move between tickets and Enter to open one.' }),
  );
  openModal({ title: 'Keyboard shortcuts', body });
}

// ---------------------------------------------------------------------------
// Auth / boot
// ---------------------------------------------------------------------------

let bootPromise = null;

function showAuth({ setup, demo }) {
  const app = document.getElementById('app');
  mount(
    app,
    renderLogin({
      setup,
      demo,
      onAuthenticated: async ({ user, csrf, workspaceName }) => {
        setSession({ user, csrf });
        setCsrf(csrf);
        if (workspaceName) state.workspace = workspaceName;
        state.demo = demo;
        navigate(isStaff() ? '/inbox' : '/portal');
        await start();
      },
    }),
  );
  document.title = `${setup ? 'Create workspace' : 'Sign in'} · NV oOS Helpdesk`;
}

async function boot() {
  if (bootPromise) return bootPromise;
  bootPromise = (async () => {
    try {
      const data = await api.get('/api/v1/bootstrap');
      setCsrf(data.csrfToken);
      state.csrf = data.csrfToken;
      state.demo = Boolean(data.demoMode);
      state.workspace = data.workspaceName || state.workspace;
      if (data.user) {
        setSession({ user: data.user, csrf: data.csrfToken });
        await start();
      } else {
        showAuth({ setup: data.needsSetup, demo: data.demoMode });
      }
    } catch (error) {
      mount(
        document.getElementById('app'),
        h(
          'div',
          { class: 'page' },
          errorBlock(error.message || 'The helpdesk is unavailable.', {
            retry: () => {
              bootPromise = null;
              boot();
            },
          }),
        ),
      );
    } finally {
      bootPromise = null;
    }
  })();
  return bootPromise;
}

async function start() {
  try {
    const meta = await api.get('/api/v1/meta');
    setMeta(meta);
    setSession({ user: meta.user });
    renderShell();
    if (window.location.hash === '#/login') {
      navigate(isStaff() ? '/inbox' : '/portal');
      return;
    }
    await renderRoute();
  } catch (error) {
    mount(
      document.getElementById('app'),
      h('div', { class: 'page' }, errorBlock(error.message || 'Failed to load your workspace.', { retry: start })),
    );
  }
}

async function signOut() {
  try {
    await api.post('/api/v1/logout');
  } catch {
    /* clearing the session locally is still correct */
  }
  setSession({ user: null, csrf: '' });
  setCsrf('');
  if (state.shellAbort) state.shellAbort.abort();
  state.user = null;
  navigate('/login');
  await boot();
}

let expiryHandled = false;
window.addEventListener('nvoos:session-expired', () => {
  if (!state.user || expiryHandled) return;
  expiryHandled = true;
  setSession({ user: null, csrf: '' });
  setCsrf('');
  boot().then(() => {
    toast('Your session expired. Sign in again.', 'error');
  }).finally(() => {
    expiryHandled = false;
  });
});

window.addEventListener('hashchange', () => {
  if (state.user) renderRoute();
});
window.addEventListener('focus', () => {
  // Keep the "last updated" clocks honest when a tab wakes up.
  if (state.user && state.route.name) {
    const stamp = document.querySelector('[data-live-clock]');
    if (stamp) stamp.textContent = relativeTime(stamp.dataset.liveClock);
  }
});

boot();
