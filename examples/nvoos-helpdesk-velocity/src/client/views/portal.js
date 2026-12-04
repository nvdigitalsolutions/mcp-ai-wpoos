// SPDX-License-Identifier: MIT
/**
 * @fileoverview Customer portal: self-service search, request submission, own ticket list
 * and knowledge-base browsing.
 */

import { api } from '../lib/api.js';
import { state, navigate } from '../lib/session.js';
import {
  h,
  mount,
  icon,
  loadingBlock,
  errorBlock,
  emptyState,
  statusPill,
  slaPill,
  relativeTime,
  toast,
  openModal,
  debounce,
} from '../lib/dom.js';

const OPEN_STATUSES = ['new', 'open', 'pending_customer', 'pending_third_party'];

export async function renderPortal(ctx) {
  const container = ctx.container;
  mount(container, loadingBlock('Loading your help center…'));

  let tickets = [];
  let categories = [];
  let suggestions = [];

  const heroSearch = h('input', {
    class: 'input',
    type: 'search',
    placeholder: 'Search the knowledge base…',
    value: ctx.query.get('q') || '',
    attrs: { 'aria-label': 'Search help articles' },
  });
  const suggestionBox = h('div', { class: 'suggestions', hidden: true });

  const runSearch = debounce(async () => {
    const query = heroSearch.value.trim();
    if (!query) {
      suggestions = [];
      suggestionBox.hidden = true;
      return;
    }
    try {
      const data = await api.get(`/api/v1/kb/suggest?q=${encodeURIComponent(query)}&limit=6`);
      if (!ctx.isCurrent()) return;
      suggestions = data.articles || [];
      renderSuggestions();
    } catch {
      suggestions = [];
      renderSuggestions();
    }
  }, 240);

  heroSearch.addEventListener('input', runSearch);
  heroSearch.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && heroSearch.value.trim()) {
      event.preventDefault();
      navigate(`/kb?q=${encodeURIComponent(heroSearch.value.trim())}`);
    }
  });
  heroSearch.addEventListener('focus', () => {
    if (suggestions.length) suggestionBox.hidden = false;
  });
  const closeSuggestions = (event) => {
    if (!suggestionBox.contains(event.target) && event.target !== heroSearch) suggestionBox.hidden = true;
  };
  document.addEventListener('click', closeSuggestions);

  function renderSuggestions() {
    if (!suggestions.length) {
      suggestionBox.hidden = true;
      return;
    }
    mount(
      suggestionBox,
      suggestions.map((article) =>
        h(
          'button',
          {
            class: 'suggestion',
            attrs: { type: 'button' },
            on: { click: () => navigate(`/kb/${article.slug}`) },
          },
          h('p', { class: 'suggestion-title', text: article.title }),
          h('p', { class: 'suggestion-excerpt', text: article.excerpt }),
        ),
      ),
    );
    suggestionBox.hidden = false;
  }

  const makeNewRequestButton = () =>
    h(
      'button',
      { class: 'btn btn--primary', attrs: { type: 'button' }, on: { click: () => openNewRequest() } },
      icon('plus', 16),
      'Submit a request',
    );
  const newRequestButton = makeNewRequestButton();

  const hero = h(
    'section',
    { class: 'portal-hero' },
    h(
      'div',
      { class: 'portal-hero-inner' },
      h('p', { class: 'portal-eyebrow', text: state.workspace }),
      h('h1', { class: 'portal-title', text: 'How can we help?' }),
      h('p', {
        class: 'portal-subtitle',
        text: 'Search for an answer, track your requests, or talk to a human. We reply during business hours.',
      }),
      h(
        'div',
        { class: 'portal-search' },
        icon('search', 20),
        heroSearch,
        suggestionBox,
      ),
      h('div', { class: 'row' }, newRequestButton),
    ),
  );

  mount(container, hero);

  const body = h('div', { class: 'portal-body' });
  container.append(body);

  function openNewRequest() {
    const subject = h('input', {
      class: 'input',
      placeholder: 'A short summary, e.g. “Cannot reset my password”',
      attrs: { required: '', maxlength: '200' },
    });
    const description = h('textarea', {
      class: 'textarea',
      placeholder: 'Tell us what happened, what you expected, and anything you already tried.',
      attrs: { required: '' },
    });
    const category = h(
      'select',
      { class: 'select' },
      state.meta.enums.categories.map((entry) => h('option', { value: entry, text: entry.replaceAll('_', ' ') })),
    );
    const priority = h(
      'select',
      { class: 'select' },
      ['low', 'normal', 'high'].map((key) => {
        const entry = state.meta.enums.priorities.find((candidate) => candidate.key === key);
        return h('option', { value: key, text: entry ? `${entry.p} · ${entry.label}` : key, selected: key === 'normal' });
      }),
    );
    const errorBox = h('div', { class: 'form-error', attrs: { role: 'alert', hidden: true } });
    const form = h(
      'form',
      {
        on: {
          submit: async (event) => {
            event.preventDefault();
            errorBox.hidden = true;
            try {
              const data = await api.post('/api/v1/tickets', {
                subject: subject.value.trim(),
                description: description.value.trim(),
                category: category.value,
                priority: priority.value,
              });
              toast(`Request ${data.ref} submitted.`, 'success');
              close();
              navigate(`/tickets/${data.ref}`);
            } catch (error) {
              errorBox.textContent = error.message;
              errorBox.hidden = false;
            }
          },
        },
      },
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Subject' }), subject),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Description' }), description),
      h(
        'div',
        { class: 'form-grid' },
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Category' }), category),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Priority' }), priority),
      ),
      h('p', { class: 'hint', text: 'Urgent priority is reserved for support staff so the queue stays fair.' }),
      errorBox,
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, 'Submit request'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );
    const { close } = openModal({
      title: 'Submit a request',
      subtitle: 'A confirmation and a reference number will appear immediately.',
      body: form,
      wide: true,
    });
  }

  const onNewTicket = () => openNewRequest();
  window.addEventListener('nvoos:new-ticket', onNewTicket);
  state.viewCleanup = () => {
    window.removeEventListener('nvoos:new-ticket', onNewTicket);
    document.removeEventListener('click', closeSuggestions);
  };

  try {
    const [ticketData, categoryData] = await Promise.all([
      api.get('/api/v1/tickets?limit=60&sort=updated'),
      api.get('/api/v1/kb/categories'),
    ]);
    if (!ctx.isCurrent()) return;
    tickets = ticketData.tickets || [];
    categories = (categoryData.categories || []).filter((category) => category.articleCount > 0);
  } catch (error) {
    if (!ctx.isCurrent()) return;
    mount(body, errorBlock(error.message, { retry: () => renderPortal(ctx) }));
    return;
  }

  const openTickets = tickets.filter((ticket) => OPEN_STATUSES.includes(ticket.status));
  const closedTickets = tickets.filter((ticket) => !OPEN_STATUSES.includes(ticket.status));

  const tbody = h(
    'tbody',
    null,
    closedTickets.slice(0, 10).map((ticket) =>
      h(
        'tr',
        null,
        h('td', null, h('a', { href: `#/tickets/${ticket.ref}`, class: 'mono', text: ticket.ref })),
        h('td', null, h('a', { href: `#/tickets/${ticket.ref}`, text: ticket.subject })),
        h('td', null, statusPill(ticket.status, ticket.statusLabel)),
        h('td', { class: 'num muted', text: relativeTime(ticket.updatedAt) }),
      ),
    ),
  );

  mount(
    body,
    h(
      'section',
      null,
      h('div', { class: 'section-head' }, h('h2', { class: 'section-title', text: 'Your open requests' }), h('span', { class: 'grow' }), makeNewRequestButton()),
      openTickets.length
        ? h(
            'div',
            { class: 'ticket-cards' },
            openTickets.map((ticket) =>
              h(
                'a',
                { class: 'ticket-card', href: `#/tickets/${ticket.ref}` },
                h(
                  'div',
                  { class: 'ticket-card-top' },
                  h('span', { class: 'mono faint small', text: ticket.ref }),
                  statusPill(ticket.status, ticket.statusLabel),
                  slaPill(ticket.sla),
                ),
                h('span', { class: 'ticket-card-title', text: ticket.subject }),
                h('span', { class: 'ticket-card-meta', text: `Updated ${relativeTime(ticket.updatedAt)}` }),
              ),
            ),
          )
        : emptyState({
            iconName: 'message',
            title: 'No open requests',
            body: 'When you submit a request it appears here with its SLA status.',
            action: h('button', { class: 'btn btn--primary', attrs: { type: 'button' }, on: { click: () => openNewRequest() } }, 'Submit a request'),
          }),
    ),
    categories.length
      ? h(
          'section',
          null,
          h(
            'div',
            { class: 'section-head' },
            h('h2', { class: 'section-title', text: 'Browse help articles' }),
            h('a', { class: 'btn btn--ghost btn--sm', href: '#/kb' }, 'View all', icon('arrowRight', 14)),
          ),
          h(
            'div',
            { class: 'kb-category-grid' },
            categories.map((category) =>
              h(
                'a',
                { class: 'kb-category-card', href: `#/kb?category=${encodeURIComponent(category.id)}` },
                h('span', { text: category.name }),
                h('span', { class: 'kb-category-count', text: `${category.articleCount} article${category.articleCount === 1 ? '' : 's'}` }),
              ),
            ),
          ),
        )
      : null,
    closedTickets.length
      ? h(
          'section',
          null,
          h('div', { class: 'section-head' }, h('h2', { class: 'section-title', text: 'Recent history' })),
          h(
            'div',
            { class: 'card table-scroll' },
            h(
              'table',
              { class: 'data-table' },
              h('thead', null, h('tr', null, h('th', { text: 'Reference' }), h('th', { text: 'Subject' }), h('th', { text: 'Status' }), h('th', { class: 'num', text: 'Updated' }))),
              tbody,
            ),
          ),
        )
      : null,
  );

  // The hero search fed from ?q= starts with an immediate suggestion pass.
  if (ctx.query.get('q')) runSearch();
}
