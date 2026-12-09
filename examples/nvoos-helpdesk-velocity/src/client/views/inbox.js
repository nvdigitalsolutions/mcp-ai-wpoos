// SPDX-License-Identifier: MIT
/**
 * @fileoverview Agent inbox: saved views, filters, ticket list, bulk actions and the
 * new-ticket dialog. Customers are redirected to the portal by the router.
 */

import { api } from '../lib/api.js';
import { state, isStaff, navigate } from '../lib/session.js';
import {
  h,
  mount,
  icon,
  loadingBlock,
  errorBlock,
  emptyState,
  statusPill,
  priorityPill,
  slaPill,
  avatar,
  relativeTime,
  toast,
  openModal,
  debounce,
  keyIsTyping,
} from '../lib/dom.js';

export async function renderInbox(ctx) {
  const query = ctx.query;
  const filters = {
    view: query.get('view') || (query.get('q') ? 'all_open' : 'my_open'),
    q: query.get('q') || '',
    status: '',
    priority: '',
    assignee: '',
    sla: '',
    sort: 'updated',
    page: 1,
    limit: 25,
  };

  let views = [];
  let loaded = null;
  let selected = new Set();
  let focusedIndex = -1;
  let loading = true;
  let error = null;

  const rail = h('aside', { class: 'inbox-views', attrs: { 'aria-label': 'Ticket views' } });
  const countRow = h('div', { class: 'row', attrs: { 'aria-label': 'Status counts' } });
  const list = h('div', { class: 'ticket-list', attrs: { role: 'list' } });
  const summary = h('span', { class: 'muted', text: '' });
  const pager = h('div', { class: 'pagination', hidden: true });
  const bulkBar = h('div', { class: 'bulk-bar', hidden: true });

  const searchInput = h('input', {
    class: 'input',
    type: 'search',
    value: filters.q,
    placeholder: 'Search subject, requester, tag or reference…',
    attrs: { 'aria-label': 'Search tickets', id: 'inbox-search' },
  });
  searchInput.addEventListener(
    'input',
    debounce(() => {
      filters.q = searchInput.value.trim();
      filters.page = 1;
      load();
    }, 280),
  );

  const statusSelect = selectControl('All statuses', state.meta.enums.statuses.map((status) => [status.key, status.label]));
  statusSelect.addEventListener('change', () => {
    filters.status = statusSelect.value;
    filters.page = 1;
    load();
  });

  const prioritySelect = selectControl(
    'All priorities',
    state.meta.enums.priorities.map((priority) => [priority.key, `${priority.p} · ${priority.label}`]),
  );
  prioritySelect.addEventListener('change', () => {
    filters.priority = prioritySelect.value;
    filters.page = 1;
    load();
  });

  const assigneeSelect = selectControl('Anyone', [
    ['me', 'Assigned to me'],
    ['unassigned', 'Unassigned'],
    ...(state.meta.agents || []).map((agent) => [agent.id, agent.name]),
  ]);
  assigneeSelect.addEventListener('change', () => {
    filters.assignee = assigneeSelect.value;
    filters.page = 1;
    load();
  });

  const slaSelect = selectControl('Any SLA', [
    ['on_track', 'On track'],
    ['at_risk', 'At risk'],
    ['breached', 'Breached'],
    ['met', 'Met'],
  ]);
  slaSelect.addEventListener('change', () => {
    filters.sla = slaSelect.value;
    filters.page = 1;
    load();
  });

  const sortSelect = selectControl('Recently updated', [
    ['updated', 'Recently updated'],
    ['created', 'Newest'],
    ['oldest', 'Oldest'],
    ['priority', 'Priority'],
    ['sla', 'SLA urgency'],
  ]);
  sortSelect.value = filters.sort;
  sortSelect.addEventListener('change', () => {
    filters.sort = sortSelect.value;
    load();
  });

  const newTicketButton = h(
    'button',
    { class: 'btn btn--primary', attrs: { type: 'button' }, on: { click: () => openNewTicket() } },
    icon('plus', 16),
    'New ticket',
  );

  const toolbar = h(
    'div',
    { class: 'inbox-toolbar' },
    h('div', { class: 'search-box' }, icon('search', 16), searchInput),
    statusSelect,
    prioritySelect,
    isStaff() ? assigneeSelect : null,
    slaSelect,
    sortSelect,
  );

  const refreshButton = h(
    'button',
    {
      class: 'btn btn--secondary btn--sm',
      attrs: { type: 'button' },
      on: { click: () => load() },
    },
    icon('refresh', 14),
    'Refresh',
  );

  const header = h(
    'div',
    { class: 'page-header' },
    h(
      'div',
      { class: 'page-header-main' },
      h('h1', { class: 'page-title', text: 'Inbox' }),
      h('p', { class: 'page-subtitle', text: 'Triage requests, keep SLA commitments and close the loop.' }),
    ),
    h('div', { class: 'page-actions' }, refreshButton, isStaff() ? newTicketButton : null),
  );

  const view = h(
    'div',
    { class: 'inbox' },
    rail,
    h(
      'section',
      { class: 'inbox-main', attrs: { 'aria-label': 'Tickets' } },
      header,
      countRow,
      toolbar,
      list,
      pager,
      bulkBar,
    ),
  );

  mount(ctx.container, view);

  function selectControl(placeholder, options) {
    return h(
      'select',
      { class: 'select filter-select', attrs: { 'aria-label': placeholder } },
      h('option', { value: '', text: placeholder }),
      options.map(([value, label]) => h('option', { value, text: label })),
    );
  }

  function viewButton({ id, label, iconName, count }) {
    const active = filters.view === id;
    return h(
      'button',
      {
        class: ['view-link', active ? 'is-active' : ''],
        attrs: { type: 'button', 'aria-pressed': active ? 'true' : 'false' },
        on: {
          click: () => {
            filters.view = id;
            filters.status = '';
            filters.priority = '';
            filters.assignee = '';
            filters.sla = '';
            filters.page = 1;
            statusSelect.value = '';
            prioritySelect.value = '';
            assigneeSelect.value = '';
            slaSelect.value = '';
            renderRail();
            load();
          },
        },
      },
      icon(iconName, 16),
      h('span', { text: label }),
      count ? h('span', { class: 'view-count', text: String(count) }) : null,
    );
  }

  function renderRail() {
    const openCount = loaded
      ? ['new', 'open', 'pending_customer', 'pending_third_party'].reduce(
          (sum, key) => sum + (loaded.counts?.[key] || 0),
          0,
        )
      : null;
    const saved = views.filter((entry) => !entry.builtin);
    mount(
      rail,
      h('p', { class: 'inbox-views-title', text: 'Views' }),
      viewButton({ id: 'my_open', label: 'My open', iconName: 'inbox', count: null }),
      viewButton({ id: 'all_open', label: 'All open', iconName: 'message', count: openCount }),
      viewButton({ id: 'unassigned', label: 'Unassigned', iconName: 'user', count: null }),
      h('div', { class: 'view-sep' }),
      saved.length ? h('p', { class: 'inbox-views-title', text: 'Saved' }) : null,
      saved.map((entry) =>
        viewButton({
          id: entry.id,
          label: entry.name,
          iconName: 'filter',
          count: null,
        }),
      ),
    );
  }

  function renderCounts() {
    if (!loaded) return;
    const chips = [
      ['new', 'New', loaded.counts?.new || 0],
      ['open', 'Open', loaded.counts?.open || 0],
      ['pending_customer', 'Waiting on customer', loaded.counts?.pending_customer || 0],
      ['resolved', 'Resolved', loaded.counts?.resolved || 0],
    ];
    mount(
      countRow,
      chips.map(([status, label, count]) =>
        h(
          'button',
          {
            class: ['pill', `pill--${status === 'pending_customer' ? 'pending' : status}`],
            attrs: { type: 'button', title: `Filter by ${label.toLowerCase()}` },
            on: {
              click: () => {
                filters.status = filters.status === status ? '' : status;
                statusSelect.value = filters.status;
                filters.page = 1;
                load();
              },
            },
          },
          `${label} ${count}`,
        ),
      ),
    );
  }

  function rowFor(ticket, index) {
    const checkbox =
      isStaff() &&
      h('input', {
        class: 'ticket-check',
        type: 'checkbox',
        checked: selected.has(ticket.id),
        attrs: { 'aria-label': `Select ${ticket.ref}` },
        on: {
          click: (event) => event.stopPropagation(),
          change: (event) => {
            if (event.target.checked) selected.add(ticket.id);
            else selected.delete(ticket.id);
            renderBulk();
          },
        },
      });

    const row = h(
      'article',
      {
        class: ['ticket-row', focusedIndex === index ? 'is-focused' : ''],
        dataset: { index: String(index), ref: ticket.ref },
        attrs: {
          role: 'listitem',
          tabindex: '0',
          'aria-label': `${ticket.ref}: ${ticket.subject}`,
        },
        on: {
          click: (event) => {
            if (event.target.closest('input, button, a, label')) return;
            navigate(`/tickets/${ticket.ref}`);
          },
          keydown: (event) => {
            if (event.key === 'Enter') {
              event.preventDefault();
              navigate(`/tickets/${ticket.ref}`);
            }
          },
        },
      },
      checkbox || h('span', { class: 'priority-dot', attrs: { 'aria-hidden': 'true' } }),
      h(
        'div',
        { class: 'ticket-main' },
        h(
          'div',
          { class: 'ticket-topline' },
          h('span', { class: 'ticket-ref', text: ticket.ref }),
          h('span', { class: 'ticket-subject', text: ticket.subject }),
        ),
        h('p', { class: 'ticket-preview', text: ticket.lastMessagePreview || ticket.description || 'No messages yet.' }),
        h(
          'div',
          { class: 'ticket-meta' },
          h('span', { text: ticket.requester.name }),
          h('span', { class: 'dot', text: ticket.category.replaceAll('_', ' ') }),
          ticket.team ? h('span', { class: 'dot', text: ticket.team.name }) : null,
          h('span', { class: 'dot', text: relativeTime(ticket.updatedAt) }),
        ),
      ),
      h(
        'div',
        { class: 'ticket-side' },
        h('div', { class: 'ticket-side-row' }, priorityPill(ticket.priority, ticket.priorityLabel), statusPill(ticket.status, ticket.statusLabel)),
        h('div', { class: 'ticket-side-row' }, slaPill(ticket.sla)),
        h(
          'div',
          { class: 'ticket-side-row' },
          ticket.assignee ? avatar(ticket.assignee.name, { small: true }) : h('span', { class: 'faint small', text: 'Unassigned' }),
        ),
      ),
    );
    return row;
  }

  function renderList() {
    if (loading) {
      mount(list, h('div', { class: 'card' }, loadingBlock('Loading tickets…')));
      return;
    }
    if (error) {
      mount(list, errorBlock(error, { retry: load }));
      return;
    }
    if (!loaded || !loaded.tickets.length) {
      mount(
        list,
        emptyState({
          iconName: 'inbox',
          title: filters.q ? 'No tickets match that search' : 'No tickets in this view',
          body: filters.q
            ? 'Try a broader search, or clear the filters to see everything.'
            : 'When a customer submits a request, it appears here. You can also create one on their behalf.',
          action: isStaff()
            ? h('button', { class: 'btn btn--primary', attrs: { type: 'button' }, on: { click: () => openNewTicket() } }, icon('plus', 16), 'New ticket')
            : null,
        }),
      );
      return;
    }

    mount(list, loaded.tickets.map((ticket, index) => rowFor(ticket, index)));

    const first = (loaded.page - 1) * loaded.limit + 1;
    const last = Math.min(loaded.total, loaded.page * loaded.limit);
    summary.textContent = `${first}–${last} of ${loaded.total} ticket${loaded.total === 1 ? '' : 's'}`;
    pager.hidden = false;
    mount(
      pager,
      summary,
      h(
        'div',
        { class: 'row' },
        h(
          'button',
          {
            class: 'btn btn--secondary btn--sm',
            attrs: { type: 'button', disabled: loaded.page <= 1 },
            on: { click: () => { filters.page -= 1; load(); } },
          },
          'Previous',
        ),
        h(
          'button',
          {
            class: 'btn btn--secondary btn--sm',
            attrs: { type: 'button', disabled: loaded.page * loaded.limit >= loaded.total },
            on: { click: () => { filters.page += 1; load(); } },
          },
          'Next',
        ),
      ),
    );
    renderBulk();
  }

  function renderBulk() {
    if (!isStaff() || !selected.size) {
      bulkBar.hidden = true;
      return;
    }
    bulkBar.hidden = false;
    const assignee = selectControl('Assign to…', [
      ['unassigned', 'Unassigned'],
      ...(state.meta.agents || []).map((agent) => [agent.id, agent.name]),
    ]);
    const status = selectControl('Set status…', state.meta.enums.statuses.map((entry) => [entry.key, entry.label]));
    const tag = h('input', { class: 'input', placeholder: 'Add tag', attrs: { maxlength: '40' } });
    mount(
      bulkBar,
      h('span', { class: 'count', text: `${selected.size} selected` }),
      assignee,
      h('button', { class: 'btn btn--secondary btn--sm', attrs: { type: 'button' }, on: { click: () => bulk('assign', assignee.value) } }, 'Assign'),
      status,
      h('button', { class: 'btn btn--secondary btn--sm', attrs: { type: 'button' }, on: { click: () => bulk('status', status.value) } }, 'Set status'),
      tag,
      h('button', { class: 'btn btn--secondary btn--sm', attrs: { type: 'button' }, on: { click: () => bulk('add_tag', tag.value) } }, 'Add tag'),
      h(
        'button',
        {
          class: 'btn btn--ghost btn--sm',
          attrs: { type: 'button' },
          on: {
            click: () => {
              selected.clear();
              renderList();
              renderBulk();
            },
          },
        },
        'Clear',
      ),
    );
  }

  async function bulk(action, value) {
    if (!value) {
      toast('Choose a value first.', 'error');
      return;
    }
    try {
      const result = await api.post('/api/v1/tickets/bulk', {
        ids: [...selected],
        action,
        value,
      });
      toast(`${result.updated} ticket${result.updated === 1 ? '' : 's'} updated.`, 'success');
      selected.clear();
      await load();
    } catch (requestError) {
      toast(requestError.message, 'error');
    }
  }

  async function load() {
    loading = true;
    error = null;
    pager.hidden = true;
    renderList();
    const params = new URLSearchParams();
    if (filters.view) params.set('view', filters.view);
    if (filters.q) params.set('q', filters.q);
    if (filters.status) params.set('status', filters.status);
    if (filters.priority) params.set('priority', filters.priority);
    if (filters.assignee) params.set('assignee', filters.assignee);
    if (filters.sla) params.set('sla', filters.sla);
    params.set('sort', filters.sort);
    params.set('page', String(filters.page));
    params.set('limit', String(filters.limit));
    try {
      loaded = await api.get(`/api/v1/tickets?${params.toString()}`);
      if (!ctx.isCurrent()) return;
      loading = false;
      focusedIndex = -1;
      renderCounts();
      renderRail();
      renderList();
    } catch (requestError) {
      if (!ctx.isCurrent()) return;
      loading = false;
      error = requestError.message;
      renderList();
    }
  }

  function openNewTicket() {
    const requesterEmail = h('input', {
      class: 'input',
      type: 'email',
      placeholder: 'customer@company.com',
      attrs: { required: '', autocomplete: 'off' },
    });
    const requesterName = h('input', { class: 'input', placeholder: 'Customer name (optional)' });
    const subject = h('input', {
      class: 'input',
      placeholder: 'Short summary of the request',
      attrs: { required: '', maxlength: '200' },
    });
    const description = h('textarea', {
      class: 'textarea',
      placeholder: 'What happened, and what have they already tried?',
      attrs: { required: '' },
    });
    const priority = h(
      'select',
      { class: 'select' },
      state.meta.enums.priorities.map((entry) => h('option', { value: entry.key, text: `${entry.p} · ${entry.label}`, selected: entry.key === 'normal' })),
    );
    const category = h(
      'select',
      { class: 'select' },
      state.meta.enums.categories.map((entry) => h('option', { value: entry, text: entry.replaceAll('_', ' ') })),
    );
    const channel = h(
      'select',
      { class: 'select' },
      state.meta.enums.channels.map((entry) => h('option', { value: entry, text: entry.replaceAll('_', ' ') })),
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
                requesterEmail: requesterEmail.value.trim(),
                requesterName: requesterName.value.trim(),
                subject: subject.value.trim(),
                description: description.value.trim(),
                priority: priority.value,
                category: category.value,
                channel: channel.value,
              });
              toast(`Ticket ${data.ref} created.`, 'success');
              close();
              navigate(`/tickets/${data.ref}`);
            } catch (requestError) {
              errorBox.textContent = requestError.message;
              errorBox.hidden = false;
            }
          },
        },
      },
      h(
        'div',
        { class: 'form-grid' },
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Requester email' }), requesterEmail),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Requester name' }), requesterName),
        h('div', { class: 'field field--full' }, h('label', { class: 'label', text: 'Subject' }), subject),
        h('div', { class: 'field field--full' }, h('label', { class: 'label', text: 'Description' }), description),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Priority' }), priority),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Category' }), category),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Channel' }), channel),
      ),
      errorBox,
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, 'Create ticket'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );

    const { close } = openModal({
      title: 'New ticket',
      subtitle: 'Create a request on behalf of a customer. Assignment rules and SLA targets apply automatically.',
      body: form,
      wide: true,
    });
  }

  const onKeydown = (event) => {
    if (!ctx.isCurrent() || keyIsTyping(event)) return;
    if (!loaded?.tickets?.length) return;
    if (event.key === 'j' || event.key === 'k') {
      event.preventDefault();
      const delta = event.key === 'j' ? 1 : -1;
      focusedIndex = Math.max(0, Math.min(loaded.tickets.length - 1, focusedIndex + delta));
      const rows = list.querySelectorAll('.ticket-row');
      rows.forEach((row, index) => row.classList.toggle('is-focused', index === focusedIndex));
      rows[focusedIndex]?.scrollIntoView({ block: 'nearest' });
    } else if (event.key === 'Enter' && focusedIndex >= 0) {
      event.preventDefault();
      navigate(`/tickets/${loaded.tickets[focusedIndex].ref}`);
    } else if (event.key === 'x' && isStaff() && focusedIndex >= 0) {
      event.preventDefault();
      const ticket = loaded.tickets[focusedIndex];
      if (selected.has(ticket.id)) selected.delete(ticket.id);
      else selected.add(ticket.id);
      renderList();
    }
  };
  document.addEventListener('keydown', onKeydown);
  const onNewTicket = () => openNewTicket();
  window.addEventListener('nvoos:new-ticket', onNewTicket);
  state.viewCleanup = () => {
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('nvoos:new-ticket', onNewTicket);
  };

  renderRail();
  await load();
}
