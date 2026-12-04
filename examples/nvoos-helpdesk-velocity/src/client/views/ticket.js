// SPDX-License-Identifier: MIT
/**
 * @fileoverview Ticket detail: conversation, internal notes, SLA clocks, properties,
 * satisfaction and the composer.
 */

import { api } from '../lib/api.js';
import { state, isStaff, navigate } from '../lib/session.js';
import {
  h,
  mount,
  icon,
  loadingBlock,
  errorBlock,
  statusPill,
  priorityPill,
  slaPill,
  avatar,
  relativeTime,
  formatDateTime,
  formatDateTimeInZone,
  formatMinutes,
  remainingLabel,
  toast,
  openModal,
  confirmAction,
  starRating,
  tagList,
} from '../lib/dom.js';
import { markdownElement } from '../lib/markdown.js';

const STAFF = () => isStaff();

function formatBytes(bytes) {
  if (!bytes) return '0 B';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function fileToBase64(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => {
      const result = String(reader.result || '');
      resolve(result.includes(',') ? result.split(',')[1] : '');
    };
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(file);
  });
}

export async function renderTicket(ctx) {
  const ref = ctx.params.ref;
  const container = ctx.container;

  mount(container, loadingBlock('Loading ticket…'));

  let ticket;
  try {
    ticket = await api.get(`/api/v1/tickets/${encodeURIComponent(ref)}`);
  } catch (error) {
    if (!ctx.isCurrent()) return;
    mount(
      container,
      h(
        'div',
        { class: 'ticket-page' },
        h('a', { class: 'ticket-back', href: STAFF() ? '#/inbox' : '#/portal' }, icon('arrowLeft', 16), 'Back'),
        errorBlock(error.message, { retry: () => renderTicket(ctx) }),
      ),
    );
    return;
  }
  if (!ctx.isCurrent()) return;

  let savedReplies = [];
  if (STAFF()) {
    try {
      const data = await api.get('/api/v1/saved-replies');
      savedReplies = data.replies || [];
    } catch {
      savedReplies = [];
    }
  }

  const headerSlot = h('div');
  const messagesSlot = h('div', { class: 'conversation' });
  const composerSlot = h('div');
  const sideSlot = h('aside', { class: 'ticket-side', attrs: { 'aria-label': 'Ticket properties' } });

  const page = h(
    'div',
    { class: 'ticket-page' },
    headerSlot,
    h('div', { class: 'ticket-layout' }, h('div', { class: 'ticket-main' }, h('div', null, messagesSlot), composerSlot), sideSlot),
  );
  mount(container, page);

  function backHref() {
    return STAFF() ? '#/inbox' : '#/portal';
  }

  function renderHeader() {
    const actions = h('div', { class: 'page-actions' });
    if (STAFF()) {
      if (ticket.status !== 'resolved' && ticket.status !== 'closed') {
        actions.append(
          h(
            'button',
            { class: 'btn btn--primary btn--sm', attrs: { type: 'button' }, on: { click: openResolveDialog } },
            icon('check', 15),
            'Resolve',
          ),
        );
      } else {
        actions.append(
          h(
            'button',
            { class: 'btn btn--secondary btn--sm', attrs: { type: 'button' }, on: { click: reopenTicket } },
            icon('refresh', 15),
            'Reopen',
          ),
        );
      }
      if (ticket.priority !== 'urgent') {
        actions.append(
          h(
            'button',
            { class: 'btn btn--secondary btn--sm', attrs: { type: 'button' }, on: { click: openEscalateDialog } },
            icon('alert', 15),
            'Escalate',
          ),
        );
      }
      actions.append(
        h(
          'button',
          { class: 'btn btn--ghost btn--sm', attrs: { type: 'button' }, on: { click: openMergeDialog } },
          icon('copy', 15),
          'Merge',
        ),
        h(
          'button',
          { class: 'btn btn--ghost btn--sm', attrs: { type: 'button', title: 'Edit subject' }, on: { click: editSubject } },
          icon('edit', 15),
          'Edit',
        ),
      );
    }
    actions.append(
      h(
        'button',
        { class: 'btn btn--ghost btn--sm', attrs: { type: 'button', title: 'Print ticket' }, on: { click: () => window.print() } },
        icon('download', 15),
        'Print',
      ),
      h(
        'button',
        { class: 'btn btn--ghost btn--sm', attrs: { type: 'button', title: 'Refresh ticket' }, on: { click: () => refresh() } },
        icon('refresh', 15),
        'Refresh',
      ),
    );

    mount(
      headerSlot,
      h('a', { class: 'ticket-back', href: backHref() }, icon('arrowLeft', 16), STAFF() ? 'Back to inbox' : 'Back to my requests'),
      h(
        'header',
        { class: 'ticket-header' },
        h(
          'div',
          { class: 'ticket-header-main' },
          h(
            'div',
            { class: 'ticket-title-row' },
            h('span', { class: 'ticket-ref mono', text: ticket.ref }),
            statusPill(ticket.status, ticket.statusLabel),
            priorityPill(ticket.priority, ticket.priorityLabel),
            slaPill(ticket.sla),
          ),
          h('h1', { class: 'ticket-title', text: ticket.subject }),
          h(
            'div',
            { class: 'ticket-subline' },
            h('span', { text: `Opened by ${ticket.requester.name}` }),
            h('span', { class: 'dot', text: ticket.channel.replaceAll('_', ' ') }),
            h('span', { class: 'dot', text: formatDateTime(ticket.createdAt) }),
            ticket.assignee ? h('span', { class: 'dot', text: `Assigned to ${ticket.assignee.name}` }) : h('span', { class: 'dot', text: 'Unassigned' }),
            ticket.team ? h('span', { class: 'dot', text: ticket.team.name }) : null,
          ),
        ),
        actions,
      ),
      ticket.mergedInto
        ? h('div', { class: 'notice' }, 'This ticket was merged into another ticket. Its messages are still visible here for the audit trail.')
        : null,
    );
  }

  function renderMessages() {
    const messages = ticket.messages || [];
    if (!messages.length) {
      mount(messagesSlot, h('div', { class: 'card card-body muted', text: 'No messages yet.' }));
      return;
    }
    mount(
      messagesSlot,
      messages.map((message) => {
        const isInternal = message.visibility === 'internal';
        const isCustomer = message.author.role === 'customer';
        const roleLabel = isInternal ? 'Internal note' : isCustomer ? 'Customer' : 'Support';
        return h(
          'article',
          { class: ['message', isInternal ? 'message--internal' : isCustomer ? 'message--customer' : ''], attrs: { 'aria-label': `${roleLabel} message` } },
          h(
            'div',
            { class: 'message-head' },
            avatar(message.author.name, { small: true }),
            h('span', { class: 'message-author', text: message.author.name }),
            h('span', { class: 'message-role', text: roleLabel }),
            h('span', { class: 'message-time', title: relativeTime(message.createdAt), text: formatDateTime(message.createdAt) }),
          ),
          markdownElement(message.body || ''),
          message.attachments?.length
            ? h(
                'div',
                { class: 'message-attachments' },
                message.attachments.map((attachment) =>
                  h(
                    'a',
                    {
                      class: 'attachment-link',
                      href: `/api/v1/uploads/${encodeURIComponent(attachment.id)}`,
                      attrs: { rel: 'noopener' },
                    },
                    icon('paperclip', 14),
                    h('span', { text: attachment.filename }),
                    h('span', { class: 'faint', text: formatBytes(attachment.size) }),
                  ),
                ),
              )
            : null,
        );
      }),
    );
  }

  function slaLine(label, component, targetMins) {
    const met = component.state === 'met';
    const paused = ticket.sla?.paused;
    const remaining = component.remainingMins;
    const used = met ? targetMins : Math.min(targetMins, Math.max(0, targetMins - (remaining ?? targetMins)));
    const barClass = met ? 'is-success' : component.state === 'breached' ? 'is-danger' : component.state === 'at_risk' ? 'is-warning' : '';
    const zone = ticket.sla?.timezone;
    const valueText = met
      ? `Met ${formatDateTimeInZone(component.metAt, zone)}`
      : paused
        ? `Paused · ${remainingLabel(remaining)}`
        : remainingLabel(remaining);
    return h(
      'div',
      { class: 'sla-line' },
      h(
        'div',
        { class: 'sla-line-head' },
        h('span', { class: 'sla-line-label', text: label }),
        h('span', { class: 'sla-line-value', text: valueText }),
      ),
      h('progress', {
        class: ['sla-bar', barClass],
        value: used,
        max: targetMins,
        attrs: { 'aria-label': `${label} progress` },
      }),
      h('p', {
        class: 'hint',
        text: `${formatMinutes(targetMins)} target · due ${formatDateTimeInZone(component.dueAt, zone)}`,
      }),
    );
  }

  function renderSide() {
    const property = (label, child) => h('div', { class: 'property' }, h('span', { class: 'property-label', text: label }), child);

    const slaCard = ticket.sla
      ? h(
          'section',
          { class: 'card sla-card' },
          h(
            'div',
            { class: 'card-header' },
            h('span', { class: 'card-title' }, 'SLA'),
            h('span', { class: 'grow' }),
            ticket.sla.paused
              ? h('span', { class: 'pill pill--paused', text: 'Paused' })
              : h('span', { class: ['pill', `pill--${ticket.sla.state}`], text: ticket.sla.state.replaceAll('_', ' ') }),
          ),
          h(
            'div',
            { class: 'card-body' },
            h('p', { class: 'card-muted', text: `${ticket.sla.policyName} · ${ticket.sla.priority} priority · ${ticket.sla.timezone}` }),
            slaLine('First response', ticket.sla.response, ticket.sla.response.targetMins),
            slaLine('Resolution', ticket.sla.resolution, ticket.sla.resolution.targetMins),
            h('p', { class: 'hint', text: `SLA due times are shown in ${ticket.sla.timezone}, the policy's business timezone.` }),
            ticket.sla.paused
              ? h('p', { class: 'notice', text: 'The clock is stopped while the ticket is waiting on the customer or a third party.' })
              : null,
          ),
        )
      : null;

    const props = [];
    if (STAFF()) {
      const status = h(
        'select',
        { class: 'select', attrs: { 'aria-label': 'Status' }, on: { change: () => patch({ status: status.value }) } },
        state.meta.enums.statuses.map((entry) =>
          h('option', { value: entry.key, text: entry.label, selected: entry.key === ticket.status }),
        ),
      );
      const priority = h(
        'select',
        { class: 'select', attrs: { 'aria-label': 'Priority' }, on: { change: () => patch({ priority: priority.value }) } },
        state.meta.enums.priorities.map((entry) =>
          h('option', { value: entry.key, text: `${entry.p} · ${entry.label}`, selected: entry.key === ticket.priority }),
        ),
      );
      const assignee = h(
        'select',
        { class: 'select', attrs: { 'aria-label': 'Assignee' }, on: { change: () => patch({ assigneeId: assignee.value || null }) } },
        h('option', { value: '', text: 'Unassigned', selected: !ticket.assignee }),
        (state.meta.agents || []).map((agent) =>
          h('option', { value: agent.id, text: agent.name, selected: ticket.assignee?.id === agent.id }),
        ),
      );
      const team = h(
        'select',
        { class: 'select', attrs: { 'aria-label': 'Team' }, on: { change: () => patch({ teamId: team.value || null }) } },
        h('option', { value: '', text: 'No team', selected: !ticket.team }),
        (state.meta.teams || []).map((entry) =>
          h('option', { value: entry.id, text: entry.name, selected: ticket.team?.id === entry.id }),
        ),
      );
      const category = h(
        'select',
        { class: 'select', attrs: { 'aria-label': 'Category' }, on: { change: () => patch({ category: category.value }) } },
        state.meta.enums.categories.map((entry) =>
          h('option', { value: entry, text: entry.replaceAll('_', ' '), selected: entry === ticket.category }),
        ),
      );
      const tags = h('input', {
        class: 'input',
        value: (ticket.tags || []).join(', '),
        placeholder: 'tag-one, tag-two',
        attrs: { 'aria-label': 'Tags' },
      });
      const tagSave = h(
        'button',
        {
          class: 'btn btn--secondary btn--sm',
          attrs: { type: 'button' },
          on: {
            click: () =>
              patch({
                tags: tags.value
                  .split(',')
                  .map((tag) => tag.trim())
                  .filter(Boolean),
              }),
          },
        },
        'Save tags',
      );

      props.push(
        h(
          'section',
          { class: 'card' },
          h('div', { class: 'card-header' }, h('span', { class: 'card-title' }, 'Properties')),
          h(
            'div',
            { class: 'card-body property-list' },
            property('Status', status),
            property('Priority', priority),
            property('Assignee', assignee),
            property('Team', team),
            property('Category', category),
            property('Tags', h('div', { class: 'stack stack--tight' }, tags, h('div', { class: 'row' }, tagSave))),
            tagList(ticket.tags),
          ),
        ),
      );
    } else {
      props.push(
        h(
          'section',
          { class: 'card' },
          h('div', { class: 'card-header' }, h('span', { class: 'card-title' }, 'Details')),
          h(
            'div',
            { class: 'card-body property-list' },
            property('Status', statusPill(ticket.status, ticket.statusLabel)),
            property('Priority', priorityPill(ticket.priority, ticket.priorityLabel)),
            property('Category', h('span', { text: ticket.category.replaceAll('_', ' ') })),
            property('Assigned to', h('span', { text: ticket.assignee?.name || 'Support team' })),
            property('Opened', h('span', { text: formatDateTime(ticket.createdAt) })),
            ticket.tags?.length ? property('Tags', tagList(ticket.tags)) : null,
          ),
        ),
      );
    }

    const requesterCard = h(
      'section',
      { class: 'card' },
      h('div', { class: 'card-header' }, h('span', { class: 'card-title' }, 'Requester')),
      h(
        'div',
        { class: 'card-body stack' },
        h(
          'div',
          { class: 'row' },
          avatar(ticket.requester.name, { large: true }),
          h('div', null, h('p', { text: ticket.requester.name }), h('p', { class: 'card-muted', text: ticket.requester.email })),
        ),
        h(
          'p',
          { class: 'card-muted', text: `${ticket.channel.replaceAll('_', ' ')} · opened ${relativeTime(ticket.createdAt)}` },
        ),
        STAFF()
          ? h(
              'a',
              {
                class: 'btn btn--ghost btn--sm',
                href: `#/inbox?view=all_open&q=${encodeURIComponent(ticket.requester.email)}`,
              },
              icon('search', 14),
              'Tickets from this requester',
            )
          : null,
      ),
    );

    const detailsCard = h(
      'section',
      { class: 'card' },
      h('div', { class: 'card-header' }, h('span', { class: 'card-title' }, 'Timestamps')),
      h(
        'div',
        { class: 'card-body property-list' },
        property('Created', h('span', { text: formatDateTime(ticket.createdAt) })),
        property('First response', h('span', { text: ticket.firstResponseAt ? formatDateTime(ticket.firstResponseAt) : 'Not yet' })),
        property('Resolved', h('span', { text: ticket.resolvedAt ? formatDateTime(ticket.resolvedAt) : 'Not yet' })),
        ticket.resolution
          ? property(
              'Resolution',
              h(
                'span',
                { text: `${ticket.resolution.type.replaceAll('_', ' ')}${ticket.resolution.note ? ` — ${ticket.resolution.note}` : ''}` },
              ),
            )
          : null,
      ),
    );

    const satisfactionCard = buildSatisfaction();

    const timelineCard =
      STAFF() && ticket.timeline?.length
        ? h(
            'details',
            { class: 'card' },
            h('summary', { class: 'card-header' }, h('span', { class: 'card-title', text: `Activity (${ticket.timeline.length})` })),
            h(
              'ul',
              { class: 'card-body timeline' },
              ticket.timeline
                .slice()
                .reverse()
                .slice(0, 40)
                .map((entry) =>
                  h(
                    'li',
                    { class: 'timeline-item' },
                    h('span', { class: 'timeline-dot', attrs: { 'aria-hidden': 'true' } }),
                    h(
                      'div',
                      null,
                      h('strong', { text: entry.actorName || 'System' }),
                      ' ',
                      h('span', { text: entry.text }),
                      h('div', { class: 'faint', text: formatDateTime(entry.at) }),
                    ),
                  ),
                ),
            ),
          )
        : null;

    mount(
      sideSlot,
      slaCard,
      ...props,
      requesterCard,
      detailsCard,
      satisfactionCard,
      timelineCard,
    );
  }

  // ------------------------------------------------------------------ composer

  let visibility = 'public';
  let pendingFiles = [];

  const noteInput = h('textarea', {
    class: 'textarea',
    placeholder: 'Write a reply…',
    attrs: { 'aria-label': 'Message body' },
  });
  const filesSlot = h('div', { class: 'composer-files' });
  const sendButton = h('button', { class: 'btn btn--primary', attrs: { type: 'button' } }, icon('send', 15), 'Send reply');
  const noticeSlot = h('div');
  const replyTab = h('button', { class: 'composer-tab is-active', attrs: { type: 'button' }, on: { click: () => setVisibility('public') } }, 'Reply');
  const noteTab = h('button', { class: 'composer-tab', attrs: { type: 'button' }, on: { click: () => setVisibility('internal') } }, 'Internal note');
  const tabs = STAFF() ? h('div', { class: 'composer-tabs', attrs: { role: 'tablist' } }, replyTab, noteTab) : null;

  const fileInput = h('input', {
    type: 'file',
    multiple: true,
    hidden: true,
    attrs: { accept: '.png,.jpg,.jpeg,.gif,.webp,.pdf,.zip,.txt,.csv' },
    on: {
      change: () => {
        for (const file of fileInput.files || []) {
          if (file.size > 5 * 1024 * 1024) {
            toast(`${file.name} is larger than 5 MB.`, 'error');
            continue;
          }
          pendingFiles.push(file);
        }
        fileInput.value = '';
        renderFiles();
      },
    },
  });

  const savedReplySelect = STAFF()
    ? h(
        'select',
        { class: 'select filter-select', attrs: { 'aria-label': 'Insert a saved reply' } },
        h('option', { value: '', text: 'Saved replies…' }),
        savedReplies.map((reply) => h('option', { value: reply.id, text: reply.title })),
      )
    : null;
  if (savedReplySelect) {
    savedReplySelect.addEventListener('change', async () => {
      const id = savedReplySelect.value;
      savedReplySelect.value = '';
      if (!id) return;
      try {
        const data = await api.get(`/api/v1/saved-replies/${encodeURIComponent(id)}/render?ticket=${encodeURIComponent(ticket.id)}`);
        noteInput.value = data.body;
        noteInput.focus();
      } catch (error) {
        toast(error.message, 'error');
      }
    });
  }

  const aiButton =
    STAFF() && state.aiEnabled
      ? h(
          'button',
          {
            class: 'btn btn--secondary btn--sm',
            attrs: { type: 'button', title: 'Draft a reply with AI' },
            on: {
              click: async () => {
                aiButton.disabled = true;
                aiButton.textContent = 'Drafting…';
                try {
                  const data = await api.post(`/api/v1/tickets/${encodeURIComponent(ticket.id)}/ai/draft`, {});
                  noteInput.value = data.draft;
                  noteInput.focus();
                  toast('AI draft inserted. Review it before sending.', 'success');
                } catch (error) {
                  toast(error.message, 'error');
                } finally {
                  aiButton.disabled = false;
                  mount(aiButton, icon('sparkles', 15), 'Draft with AI');
                }
              },
            },
          },
          icon('sparkles', 15),
          'Draft with AI',
        )
      : null;

  sendButton.addEventListener('click', send);

  const composer = h(
    'section',
    { class: 'composer', attrs: { 'aria-label': 'Reply composer' } },
    tabs,
    h(
      'div',
      { class: 'composer-body' },
      noteInput,
      noticeSlot,
      filesSlot,
      h(
        'div',
        { class: 'composer-options' },
        h(
          'button',
          { class: 'btn btn--ghost btn--sm', attrs: { type: 'button' }, on: { click: () => fileInput.click() } },
          icon('paperclip', 15),
          'Attach',
        ),
        fileInput,
        savedReplySelect,
        aiButton,
        h('span', { class: 'composer-hint', text: 'Markdown supported · Ctrl/⌘+Enter to send' }),
      ),
    ),
    h('div', { class: 'composer-actions' }, h('span', { class: 'composer-hint', text: STAFF() ? 'Internal notes are never visible to the customer.' : 'Our team is notified when you reply.' }), sendButton),
  );

  function setVisibility(next) {
    visibility = next;
    replyTab.classList.toggle('is-active', next === 'public');
    noteTab.classList.toggle('is-active', next === 'internal');
    noteInput.placeholder = next === 'internal' ? 'Add an internal note (staff only)…' : 'Write a reply…';
    updateComposerState();
  }

  function updateComposerState() {
    mount(noticeSlot);
    let disabled = false;
    if (!STAFF() && ['resolved', 'closed'].includes(ticket.status)) {
      mount(noticeSlot, h('p', { class: 'notice', text: 'Replying will reopen this ticket.' }));
    }
    if (STAFF() && ticket.status === 'closed' && visibility === 'public') {
      mount(
        noticeSlot,
        h('p', { class: 'notice notice--warning', text: 'This ticket is closed. Reopen it before sending a public reply, or switch to an internal note.' }),
      );
      disabled = true;
    }
    if (ticket.mergedInto) {
      mount(noticeSlot, h('p', { class: 'notice notice--danger', text: 'This ticket was merged. Reply on the target ticket instead.' }));
      disabled = true;
    }
    sendButton.disabled = disabled;
    mount(sendButton, icon('send', 15), visibility === 'internal' ? 'Add note' : 'Send reply');
  }

  function renderFiles() {
    mount(
      filesSlot,
      pendingFiles.map((file, index) =>
        h(
          'span',
          { class: 'file-chip' },
          icon('paperclip', 13),
          h('span', { text: `${file.name} (${formatBytes(file.size)})` }),
          h(
            'button',
            {
              attrs: { type: 'button', 'aria-label': `Remove ${file.name}` },
              on: {
                click: () => {
                  pendingFiles.splice(index, 1);
                  renderFiles();
                },
              },
            },
            icon('x', 13),
          ),
        ),
      ),
    );
  }

  async function send() {
    const body = noteInput.value.trim();
    if (!body && !pendingFiles.length) {
      toast('Write a message or attach a file first.', 'error');
      return;
    }
    sendButton.disabled = true;
    sendButton.textContent = pendingFiles.length ? 'Uploading…' : 'Sending…';
    try {
      const attachments = [];
      for (const file of pendingFiles) {
        const dataBase64 = await fileToBase64(file);
        const uploaded = await api.post('/api/v1/uploads', {
          ticketId: ticket.id,
          filename: file.name,
          contentType: file.type || 'application/octet-stream',
          dataBase64,
        });
        attachments.push(uploaded.id);
      }
      await api.post(`/api/v1/tickets/${encodeURIComponent(ticket.id)}/messages`, {
        body,
        visibility,
        attachments,
      });
      noteInput.value = '';
      pendingFiles = [];
      renderFiles();
      toast(visibility === 'internal' ? 'Internal note added.' : 'Reply sent.', 'success');
      await refresh();
    } catch (error) {
      toast(error.message, 'error');
    } finally {
      updateComposerState();
    }
  }

  noteInput.addEventListener('keydown', (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') {
      event.preventDefault();
      send();
    }
  });

  mount(composerSlot, composer);
  updateComposerState();
  renderFiles();

  // ------------------------------------------------------------------ actions

  async function refresh() {
    try {
      const fresh = await api.get(`/api/v1/tickets/${encodeURIComponent(ticket.id)}`);
      if (!ctx.isCurrent()) return;
      if (fresh.updatedAt === ticket.updatedAt && fresh.messageCount === ticket.messageCount) {
        ticket = fresh;
        return;
      }
      ticket = fresh;
      renderHeader();
      renderMessages();
      renderSide();
      updateComposerState();
    } catch (error) {
      toast(error.message, 'error');
    }
  }

  async function patch(fields) {
    try {
      ticket = await api.patch(`/api/v1/tickets/${encodeURIComponent(ticket.id)}`, fields);
      renderHeader();
      renderMessages();
      renderSide();
      updateComposerState();
      toast('Ticket updated.', 'success');
    } catch (error) {
      toast(error.message, 'error');
      renderSide();
    }
  }

  function openResolveDialog() {
    const type = h(
      'select',
      { class: 'select' },
      state.meta.enums.resolutionTypes.map((entry) => h('option', { value: entry.key, text: entry.label })),
    );
    const note = h('textarea', { class: 'textarea', placeholder: 'What fixed it? This is kept on the ticket.' });
    const form = h(
      'div',
      { class: 'stack' },
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Resolution type' }), type),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Resolution note' }), note),
    );
    openModal({
      title: 'Resolve ticket',
      subtitle: 'The requester will be able to rate the support they received.',
      body: form,
      actions: [
        { label: 'Cancel', variant: 'ghost' },
        {
          label: 'Resolve',
          variant: 'primary',
          onClick: async () => {
            try {
              ticket = await api.post(`/api/v1/tickets/${encodeURIComponent(ticket.id)}/resolve`, {
                resolutionType: type.value,
                note: note.value.trim(),
              });
              renderHeader();
              renderMessages();
              renderSide();
              updateComposerState();
              toast('Ticket resolved.', 'success');
            } catch (error) {
              toast(error.message, 'error');
              return false;
            }
          },
        },
      ],
    });
  }

  async function reopenTicket() {
    if (!(await confirmAction({ title: 'Reopen ticket', message: 'The SLA clock resumes from its original due date.', confirmLabel: 'Reopen' }))) return;
    try {
      ticket = await api.post(`/api/v1/tickets/${encodeURIComponent(ticket.id)}/reopen`, {});
      renderHeader();
      renderMessages();
      renderSide();
      updateComposerState();
      toast('Ticket reopened.', 'success');
    } catch (error) {
      toast(error.message, 'error');
    }
  }

  function openEscalateDialog() {
    const reason = h('input', { class: 'input', placeholder: 'Reason (optional)', attrs: { maxlength: '500' } });
    openModal({
      title: 'Escalate priority',
      subtitle: 'Raises the priority by one level and recalculates the SLA.',
      body: h('div', { class: 'field' }, h('label', { class: 'label', text: 'Reason' }), reason),
      actions: [
        { label: 'Cancel', variant: 'ghost' },
        {
          label: 'Escalate',
          variant: 'primary',
          onClick: async () => {
            try {
              ticket = await api.post(`/api/v1/tickets/${encodeURIComponent(ticket.id)}/escalate`, {
                reason: reason.value.trim(),
              });
              renderHeader();
              renderSide();
              toast('Priority escalated.', 'success');
            } catch (error) {
              toast(error.message, 'error');
              return false;
            }
          },
        },
      ],
    });
  }

  function openMergeDialog() {
    const target = h('input', { class: 'input', placeholder: 'Target reference, e.g. T-1004', attrs: { required: '' } });
    openModal({
      title: 'Merge ticket',
      subtitle: 'Messages and attachments move to the target ticket; this one is closed.',
      body: h('div', { class: 'field' }, h('label', { class: 'label', text: 'Merge into' }), target),
      actions: [
        { label: 'Cancel', variant: 'ghost' },
        {
          label: 'Merge',
          variant: 'danger',
          onClick: async () => {
            try {
              const merged = await api.post(`/api/v1/tickets/${encodeURIComponent(ticket.id)}/merge`, {
                target: target.value.trim(),
              });
              toast(`Merged into ${merged.ref}.`, 'success');
              navigate(`/tickets/${merged.ref}`);
            } catch (error) {
              toast(error.message, 'error');
              return false;
            }
          },
        },
      ],
    });
  }

  function editSubject() {
    const subject = h('input', { class: 'input', value: ticket.subject, attrs: { maxlength: '200', required: '' } });
    openModal({
      title: 'Edit subject',
      body: h('div', { class: 'field' }, h('label', { class: 'label', text: 'Subject' }), subject),
      actions: [
        { label: 'Cancel', variant: 'ghost' },
        {
          label: 'Save',
          variant: 'primary',
          onClick: async () => {
            await patch({ subject: subject.value.trim() });
          },
        },
      ],
    });
  }

  function buildSatisfaction() {
    const rated = ticket.satisfaction;
    if (rated) {
      return h(
        'section',
        { class: 'card' },
        h('div', { class: 'card-header' }, h('span', { class: 'card-title' }, 'Satisfaction')),
        h(
          'div',
          { class: 'card-body satisfaction' },
          h('p', { class: 'muted small', text: 'Rated by the requester' }),
          starRating(rated.score, null, { readonly: true }),
          h('p', { class: 'satisfaction-score', text: `${rated.score} / 5` }),
          rated.comment ? h('p', { class: 'muted', text: rated.comment }) : null,
        ),
      );
    }
    if (STAFF() || !['resolved', 'closed'].includes(ticket.status)) return null;

    let score = 0;
    const ratingSlot = h('div');
    const comment = h('textarea', { class: 'textarea', placeholder: 'Anything we could do better? (optional)' });
    const draw = () => {
      mount(
        ratingSlot,
        starRating(score, (value) => {
          score = value;
          draw();
        }),
      );
    };
    draw();
    const submit = h(
      'button',
      {
        class: 'btn btn--primary btn--sm',
        attrs: { type: 'button' },
        on: {
          click: async () => {
            if (!score) {
              toast('Choose a rating first.', 'error');
              return;
            }
            try {
              await api.post(`/api/v1/tickets/${encodeURIComponent(ticket.id)}/satisfaction`, {
                score,
                comment: comment.value.trim(),
              });
              toast('Thanks for the feedback.', 'success');
              await refresh();
            } catch (error) {
              toast(error.message, 'error');
            }
          },
        },
      },
      'Submit rating',
    );
    return h(
      'section',
      { class: 'card' },
      h('div', { class: 'card-header' }, h('span', { class: 'card-title' }, 'How did we do?')),
      h(
        'div',
        { class: 'card-body stack' },
        h('p', { class: 'card-muted', text: 'Your rating helps the team improve.' }),
        ratingSlot,
        comment,
        h('div', { class: 'row' }, submit),
      ),
    );
  }

  renderHeader();
  renderMessages();
  renderSide();

  // Light polling keeps SLA clocks and new replies current without a socket.
  const timer = setInterval(() => {
    if (!ctx.isCurrent() || document.visibilityState !== 'visible') return;
    if (document.querySelector('dialog[open]')) return;
    refresh();
  }, 30_000);
  state.viewCleanup = () => clearInterval(timer);
}
