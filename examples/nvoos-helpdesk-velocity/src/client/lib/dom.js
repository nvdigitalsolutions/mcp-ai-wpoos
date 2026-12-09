// SPDX-License-Identifier: MIT
/**
 * @fileoverview DOM helpers and presentational primitives.
 * All user-authored text is inserted with textContent unless it has already
 * been escaped by lib/markdown.js.
 */

import { state } from './session.js';

const SVG_NS = 'http://www.w3.org/2000/svg';

const ICONS = {
  inbox: ['M3 13h5l2 3h4l2-3h5', 'M5 5h14l2 8v6H3v-6z'],
  book: ['M4 4h7a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H4z', 'M20 4h-4a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h5z'],
  chart: ['M4 20V10', 'M10 20V4', 'M16 20v-7', 'M22 20H2'],
  sliders: ['M6 4v6', 'M6 14v6', 'M12 4v10', 'M12 18v2', 'M18 4v2', 'M18 10v10', 'M4 10h4', 'M10 14h4', 'M16 6h4'],
  search: ['M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16z', 'M21 21l-4.3-4.3'],
  sun: ['M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10z', 'M12 2v2', 'M12 20v2', 'M4.9 4.9l1.4 1.4', 'M17.7 17.7l1.4 1.4', 'M2 12h2', 'M20 12h2', 'M4.9 19.1l1.4-1.4', 'M17.7 6.3l1.4-1.4'],
  moon: ['M21 12.8A8.5 8.5 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z'],
  plus: ['M12 5v14', 'M5 12h14'],
  check: ['M5 12l4 4L19 6'],
  alert: ['M12 3l9 17H3z', 'M12 9v4', 'M12 17h.01'],
  clock: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M12 7v5l3 2'],
  user: ['M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M4 21a8 8 0 0 1 16 0'],
  users: ['M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M2 21a7 7 0 0 1 14 0', 'M17 4a4 4 0 0 1 0 7', 'M22 21a6 6 0 0 0-4-5.6'],
  logout: ['M9 21H4V3h5', 'M16 17l5-5-5-5', 'M21 12H9'],
  filter: ['M3 5h18l-7 8v6l-4 2v-8z'],
  chevronDown: ['M6 9l6 6 6-6'],
  chevronLeft: ['M15 18l-6-6 6-6'],
  x: ['M6 6l12 12', 'M18 6L6 18'],
  paperclip: ['M21 11l-9 9a5 5 0 0 1-7-7l9-9a3.5 3.5 0 0 1 5 5l-9 9a2 2 0 0 1-3-3l8-8'],
  sparkles: ['M12 3l1.6 4.4L18 9l-4.4 1.6L12 15l-1.6-4.4L6 9l4.4-1.6z', 'M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z'],
  menu: ['M4 7h16', 'M4 12h16', 'M4 17h16'],
  external: ['M14 4h6v6', 'M20 4l-9 9', 'M20 14v6H4V4h6'],
  download: ['M12 3v12', 'M7 10l5 5 5-5', 'M4 21h16'],
  trash: ['M4 7h16', 'M9 7V4h6v3', 'M6 7l1 14h10l1-14'],
  edit: ['M4 20h4l11-11-4-4L4 16z', 'M14 5l4 4'],
  lock: ['M6 11h12v10H6z', 'M9 11V7a3 3 0 0 1 6 0v4'],
  mail: ['M3 5h18v14H3z', 'M3 6l9 7 9-7'],
  tag: ['M3 12V4h8l9 9-8 8z', 'M7.5 8.5h.01'],
  shield: ['M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z'],
  activity: ['M3 12h4l2-7 4 14 2-7h6'],
  home: ['M3 11l9-8 9 8', 'M5 10v10h14V10'],
  message: ['M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z'],
  star: ['M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z'],
  arrowLeft: ['M19 12H5', 'M11 18l-6-6 6-6'],
  arrowRight: ['M5 12h14', 'M13 6l6 6-6 6'],
  eye: ['M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z'],
  help: ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z', 'M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7', 'M12 17h.01'],
  archive: ['M3 7h18v4H3z', 'M5 11v9h14v-9', 'M10 15h4'],
  refresh: ['M20 12a8 8 0 1 1-2.3-5.6', 'M20 4v5h-5'],
  copy: ['M9 9h11v11H9z', 'M5 15H4V4h11v1'],
  more: ['M12 6h.01', 'M12 12h.01', 'M12 18h.01'],
  send: ['M22 2L11 13', 'M22 2l-7 20-4-9-9-4z'],
  calendar: ['M4 6h16v15H4z', 'M8 3v4', 'M16 3v4', 'M4 11h16'],
  card: ['M2 6h20v12H2z', 'M2 10h20'],
};

export function icon(name, size = 16) {
  const svg = document.createElementNS(SVG_NS, 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('width', String(size));
  svg.setAttribute('height', String(size));
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  svg.classList.add('icon');
  const definition = ICONS[name] || ICONS.help;
  const filled = name === 'star';
  for (const d of definition) {
    const path = document.createElementNS(SVG_NS, 'path');
    path.setAttribute('d', d);
    if (filled) {
      path.setAttribute('fill', 'currentColor');
    } else {
      path.setAttribute('fill', 'none');
      path.setAttribute('stroke', 'currentColor');
      path.setAttribute('stroke-width', '1.8');
      path.setAttribute('stroke-linecap', 'round');
      path.setAttribute('stroke-linejoin', 'round');
    }
    svg.append(path);
  }
  return svg;
}

function appendChildren(element, children) {
  for (const child of children) {
    if (child === null || child === undefined || child === false) continue;
    if (Array.isArray(child)) appendChildren(element, child);
    else if (child instanceof Node) element.append(child);
    else element.append(document.createTextNode(String(child)));
  }
}

export function h(tag, props = {}, ...children) {
  const element = document.createElement(tag);
  for (const [key, value] of Object.entries(props || {})) {
    if (value === undefined || value === null || value === false) continue;
    if (key === 'class') {
      element.className = Array.isArray(value) ? value.filter(Boolean).join(' ') : String(value);
    } else if (key === 'text') {
      element.textContent = String(value);
    } else if (key === 'html') {
      element.innerHTML = value;
    } else if (key === 'on') {
      for (const [event, handler] of Object.entries(value)) {
        if (typeof handler === 'function') element.addEventListener(event, handler);
      }
    } else if (key === 'dataset') {
      Object.assign(element.dataset, value);
    } else if (key === 'attrs') {
      for (const [name, attrValue] of Object.entries(value)) {
        if (attrValue === false || attrValue === null || attrValue === undefined) continue;
        element.setAttribute(name, attrValue === true ? '' : String(attrValue));
      }
    } else if (['value', 'checked', 'disabled', 'selected', 'multiple', 'required', 'readOnly'].includes(key)) {
      element[key] = value;
    } else if (key in element) {
      try {
        element[key] = value;
      } catch {
        element.setAttribute(key, String(value));
      }
    } else {
      element.setAttribute(key, String(value));
    }
  }
  appendChildren(element, children);
  return element;
}

export function clear(element) {
  while (element.firstChild) element.removeChild(element.firstChild);
  return element;
}

export function mount(element, ...children) {
  clear(element);
  appendChildren(element, children);
  return element;
}

export function initials(name) {
  const parts = String(name || '?')
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (!parts.length) return '?';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

export function avatarColor(name) {
  let hash = 0;
  for (const character of String(name || '')) hash = (hash * 31 + character.charCodeAt(0)) >>> 0;
  return `avatar--c${(hash % 8) + 1}`;
}

export function avatar(name, { small = false, large = false } = {}) {
  return h(
    'span',
    {
      class: ['avatar', small ? 'avatar--sm' : '', large ? 'avatar--lg' : '', avatarColor(name)],
      title: name || '',
      attrs: { 'aria-hidden': 'true' },
    },
    initials(name),
  );
}

// ---------------------------------------------------------------------------
// Formatting
// ---------------------------------------------------------------------------

const dateTimeFormatter = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
const dateFormatter = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });
const relativeFormatter = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });

export function formatDateTime(value) {
  const date = value instanceof Date ? value : new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : dateTimeFormatter.format(date);
}

export function formatDateTimeInZone(value, timeZone) {
  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) return '—';
  try {
    return new Intl.DateTimeFormat(undefined, {
      month: 'short',
      day: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      timeZoneName: 'short',
      timeZone,
    }).format(date);
  } catch {
    return formatDateTime(date);
  }
}

export function formatDate(value) {
  const date = value instanceof Date ? value : new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : dateFormatter.format(date);
}

export function relativeTime(value) {
  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) return '—';
  const diffSeconds = Math.round((date.getTime() - Date.now()) / 1000);
  const abs = Math.abs(diffSeconds);
  if (abs < 45) return 'just now';
  if (abs < 3600) return relativeFormatter.format(Math.round(diffSeconds / 60), 'minute');
  if (abs < 86400) return relativeFormatter.format(Math.round(diffSeconds / 3600), 'hour');
  if (abs < 604800) return relativeFormatter.format(Math.round(diffSeconds / 86400), 'day');
  if (abs < 2592000) return relativeFormatter.format(Math.round(diffSeconds / 604800), 'week');
  return formatDate(date);
}

export function formatMinutes(minutes) {
  if (minutes === null || minutes === undefined || Number.isNaN(Number(minutes))) return '—';
  const value = Math.abs(Math.round(Number(minutes)));
  if (value < 60) return `${value}m`;
  if (value < 1440) {
    const hours = Math.floor(value / 60);
    const rest = value % 60;
    return rest ? `${hours}h ${rest}m` : `${hours}h`;
  }
  const days = Math.floor(value / 1440);
  const hours = Math.round((value % 1440) / 60);
  return hours ? `${days}d ${hours}h` : `${days}d`;
}

export function remainingLabel(minutes) {
  if (minutes === null || minutes === undefined) return '—';
  return minutes < 0 ? `overdue ${formatMinutes(minutes)}` : `${formatMinutes(minutes)} left`;
}

// ---------------------------------------------------------------------------
// Pills
// ---------------------------------------------------------------------------

export function statusVariant(status) {
  if (status === 'new') return 'new';
  if (status === 'open') return 'open';
  if (status === 'resolved') return 'resolved';
  if (status === 'closed') return 'closed';
  if (String(status).startsWith('pending')) return 'pending';
  return 'neutral';
}

export function statusPill(status, label) {
  return h('span', { class: ['pill', `pill--${statusVariant(status)}`] }, label || status);
}

export function priorityPill(priority, label) {
  return h('span', { class: ['pill', `pill--${priority}`] }, label || priority);
}

export function slaPill(sla) {
  if (!sla) return null;
  if (sla.paused) {
    return h('span', { class: ['pill', 'pill--paused'], title: 'The SLA clock is paused' }, 'SLA paused');
  }
  const labels = { met: 'SLA met', on_track: 'On track', at_risk: 'SLA at risk', breached: 'SLA breached' };
  return h('span', { class: ['pill', `pill--${sla.state}`] }, labels[sla.state] || sla.state);
}

export function tagList(tags) {
  if (!tags || !tags.length) return null;
  return h(
    'div',
    { class: 'tag-list' },
    tags.map((tag) => h('span', { class: 'tag' }, tag)),
  );
}

// ---------------------------------------------------------------------------
// Empty state, toasts, dialogs
// ---------------------------------------------------------------------------

export function emptyState({ iconName = 'inbox', title, body, action }) {
  return h(
    'div',
    { class: 'empty' },
    h('span', { class: 'empty-icon' }, icon(iconName, 24)),
    h('p', { class: 'empty-title', text: title }),
    body ? h('p', { class: 'empty-body', text: body }) : null,
    action || null,
  );
}

export function toast(message, type = 'info') {
  const region = document.getElementById('toast-region');
  if (!region) return;
  const element = h(
    'div',
    { class: ['toast', type === 'error' ? 'toast--error' : type === 'success' ? 'toast--success' : ''] },
    icon(type === 'error' ? 'alert' : 'check', 16),
    h('span', { text: message }),
  );
  element.addEventListener('click', () => element.remove());
  region.append(element);
  setTimeout(() => element.remove(), type === 'error' ? 7000 : 4000);
}

/**
 * Open a modal dialog.
 *
 * @param {object} options
 * @param {string} options.title
 * @param {string} [options.subtitle]
 * @param {Node} options.body
 * @param {Array<{label:string, variant?:string, onClick?:Function, type?:string, left?:boolean}>} [options.actions]
 * @param {boolean} [options.wide]
 * @returns {{dialog: HTMLDialogElement, close: Function}}
 */
export function openModal({ title, subtitle, body, actions = [], wide = false }) {
  const id = `modal-title-${Math.random().toString(36).slice(2, 9)}`;
  const dialog = h('dialog', { class: ['modal', wide ? 'modal--wide' : ''], attrs: { 'aria-labelledby': id } });
  const closeButton = h(
    'button',
    { class: 'icon-btn', attrs: { type: 'button', 'aria-label': 'Close dialog' }, on: { click: () => dialog.close() } },
    icon('x', 18),
  );
  const head = h(
    'div',
    { class: 'modal-head' },
    h(
      'div',
      { class: 'modal-head-main' },
      h('h2', { class: 'modal-title', id, text: title }),
      subtitle ? h('p', { class: 'modal-subtitle', text: subtitle }) : null,
    ),
    closeButton,
  );
  const bodyElement = h('div', { class: 'modal-body' }, body);
  const actionBar = h('div', { class: 'modal-actions' });
  const close = () => {
    if (dialog.open) dialog.close();
  };

  for (const action of actions) {
    if (action.left) actionBar.append(h('span', { class: 'left' }));
    const button = h(
      'button',
      {
        class: ['btn', `btn--${action.variant || 'secondary'}`, action.left ? 'left' : ''],
        attrs: { type: action.type || 'button' },
        on: {
          click: async () => {
            if (!action.onClick) {
              close();
              return;
            }
            try {
              const keepOpen = await action.onClick({ dialog, close });
              if (keepOpen !== false && action.close !== false && action.type !== 'submit') close();
            } catch {
              /* handler reports its own errors */
            }
          },
        },
      },
      action.label,
    );
    actionBar.append(button);
  }

  dialog.append(head, bodyElement);
  if (actions.length) dialog.append(actionBar);
  dialog.addEventListener('close', () => dialog.remove());
  document.getElementById('dialog-root').append(dialog);
  dialog.showModal();

  const focusTarget = dialog.querySelector('input:not([type="hidden"]), textarea, select, button');
  if (focusTarget) setTimeout(() => focusTarget.focus(), 0);

  return { dialog, close };
}

export function confirmAction({ title, message, confirmLabel = 'Confirm', danger = false }) {
  return new Promise((resolve) => {
    let decided = false;
    const { dialog } = openModal({
      title,
      body: h('p', { class: 'muted', text: message }),
      actions: [
        { label: 'Cancel', variant: 'ghost', onClick: () => { decided = true; resolve(false); } },
        {
          label: confirmLabel,
          variant: danger ? 'danger' : 'primary',
          onClick: () => { decided = true; resolve(true); },
        },
      ],
    });
    dialog.addEventListener('close', () => {
      if (!decided) resolve(false);
    });
  });
}

export function copyText(value) {
  const text = String(value ?? '');
  if (navigator.clipboard?.writeText) {
    return navigator.clipboard.writeText(text).then(() => {
      toast('Copied to clipboard.', 'success');
    });
  }
  const area = h('textarea', { class: 'sr-only', value: text });
  document.body.append(area);
  area.select();
  document.execCommand('copy');
  area.remove();
  toast('Copied to clipboard.', 'success');
  return Promise.resolve();
}

export function debounce(fn, wait = 250) {
  let timer = null;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => fn(...args), wait);
  };
}

export function keyIsTyping(event) {
  const target = event.target;
  if (!(target instanceof HTMLElement)) return false;
  return (
    target.isContentEditable ||
    ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)
  );
}

export function starRating(value, onChange, { readonly = false } = {}) {
  const wrapper = h('div', { class: 'rating', attrs: { role: 'group', 'aria-label': 'Satisfaction rating' } });
  for (let score = 1; score <= 5; score += 1) {
    const button = h(
      'button',
      {
        class: ['star', score <= value ? 'is-active' : ''],
        attrs: {
          type: 'button',
          'aria-label': `${score} out of 5`,
          'aria-pressed': score === value ? 'true' : 'false',
          disabled: readonly,
        },
        on: {
          click: () => {
            if (readonly) return;
            onChange?.(score);
          },
        },
      },
      icon('star', 20),
    );
    wrapper.append(button);
  }
  return wrapper;
}

export function pageHeader({ title, subtitle, actions }) {
  return h(
    'header',
    { class: 'page-header' },
    h(
      'div',
      { class: 'page-header-main' },
      h('h1', { class: 'page-title', text: title }),
      subtitle ? h('p', { class: 'page-subtitle', text: subtitle }) : null,
    ),
    actions ? h('div', { class: 'page-actions' }, actions) : null,
  );
}

export function loadingBlock(label = 'Loading…') {
  return h(
    'div',
    { class: 'loading-row', attrs: { role: 'status' } },
    h('span', { class: 'spinner', attrs: { 'aria-hidden': 'true' } }),
    h('span', { text: label }),
  );
}

export function errorBlock(message, { retry } = {}) {
  return h(
    'div',
    { class: 'empty' },
    h('span', { class: 'empty-icon' }, icon('alert', 24)),
    h('p', { class: 'empty-title', text: 'Something went wrong' }),
    h('p', { class: 'empty-body', text: message || 'Please try again.' }),
    retry ? h('button', { class: 'btn btn--secondary', attrs: { type: 'button' }, on: { click: retry } }, 'Retry') : null,
  );
}

export function greeting() {
  const hour = new Date().getHours();
  if (hour < 12) return 'Good morning';
  if (hour < 18) return 'Good afternoon';
  return 'Good evening';
}

export { state };
