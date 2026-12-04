// SPDX-License-Identifier: MIT
/**
 * @fileoverview Workspace administration: SLA policy, assignment rules, people/teams,
 * saved replies, saved views, audit/outbox and data export.
 */

import { api, download } from '../lib/api.js';
import { state, navigate } from '../lib/session.js';
import {
  h,
  mount,
  icon,
  loadingBlock,
  errorBlock,
  avatar,
  toast,
  openModal,
  confirmAction,
  formatDateTime,
  formatMinutes,
} from '../lib/dom.js';

const DAY_LABELS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const TABS = [
  ['general', 'General', 'sliders'],
  ['sla', 'SLA policy', 'clock'],
  ['rules', 'Assignment rules', 'filter'],
  ['people', 'People & teams', 'users'],
  ['replies', 'Saved replies', 'message'],
  ['views', 'Saved views', 'eye'],
  ['audit', 'Audit & outbox', 'activity'],
  ['data', 'Data export', 'download'],
];

function field(label, input, hint) {
  return h(
    'div',
    { class: 'field' },
    h('label', { class: 'label', text: label }),
    input,
    hint ? h('p', { class: 'hint', text: hint }) : null,
  );
}

function multiSelect(options, selected = []) {
  return h(
    'select',
    { class: 'select', multiple: true, size: Math.min(8, Math.max(3, options.length)) },
    options.map(([value, label]) => h('option', { value, text: label, selected: selected.includes(value) })),
  );
}

function selectedValues(select) {
  return [...select.selectedOptions].map((option) => option.value);
}

function section(title, description, actions, body) {
  return h(
    'section',
    { class: 'settings-section' },
    h(
      'div',
      { class: 'settings-section-head' },
      h('div', null, h('h2', { class: 'section-title', text: title }), description ? h('p', { class: 'page-subtitle', text: description }) : null),
      actions || null,
    ),
    body,
  );
}

export async function renderSettings(ctx) {
  const requested = ctx.query.get('tab') || 'general';
  const tab = TABS.some(([key]) => key === requested) ? requested : 'general';
  const panel = h('div', { class: 'settings-panel' });

  const tabs = h(
    'nav',
    { class: 'tabs', attrs: { 'aria-label': 'Settings sections' } },
    TABS.map(([key, label, iconName]) =>
      h(
        'button',
        {
          class: ['tab', key === tab ? 'is-active' : ''],
          attrs: { type: 'button', 'aria-current': key === tab ? 'page' : undefined },
          on: { click: () => navigate(`/settings?tab=${key}`) },
        },
        icon(iconName, 15),
        ' ',
        label,
      ),
    ),
  );

  mount(
    ctx.container,
    h(
      'div',
      { class: 'settings-layout' },
      tabs,
      panel,
    ),
  );

  const renderers = {
    general: renderGeneral,
    sla: renderSla,
    rules: renderRules,
    people: renderPeople,
    replies: renderReplies,
    views: renderViews,
    audit: renderAudit,
    data: renderData,
  };

  async function render() {
    mount(panel, h('div', { class: 'card' }, loadingBlock('Loading settings…')));
    try {
      await renderers[tab](panel);
    } catch (error) {
      mount(panel, errorBlock(error.message, { retry: render }));
    }
  }

  // ------------------------------------------------------------------ general

  async function renderGeneral(slot) {
    let outbox = null;
    try {
      outbox = await api.get('/api/v1/settings/outbox');
    } catch {
      outbox = null;
    }
    mount(
      slot,
      section(
        state.workspace,
        'Workspace identity and runtime posture.',
        h(
          'a',
          { class: 'btn btn--secondary btn--sm', href: '#/portal' },
          icon('external', 14),
          'Open customer portal',
        ),
        h(
          'div',
          { class: 'card' },
          h(
            'div',
            { class: 'card-body property-list' },
            h('div', { class: 'property' }, h('span', { class: 'property-label', text: 'Version' }), h('span', { class: 'mono', text: state.meta?.version || '—' })),
            h('div', { class: 'property' }, h('span', { class: 'property-label', text: 'Demo mode' }), h('span', { text: state.demo ? 'Enabled — seeded demo data' : 'Disabled' })),
            h('div', { class: 'property' }, h('span', { class: 'property-label', text: 'AI drafting' }), h('span', { text: state.aiEnabled ? 'Configured' : 'Not configured (set NVOOS_HELPDESK_AI_BASE_URL and API key)' })),
            h('div', { class: 'property' }, h('span', { class: 'property-label', text: 'Webhook' }), h('span', { text: outbox?.webhookConfigured ? `Configured · ${outbox.pending} pending event${outbox.pending === 1 ? '' : 's'}` : 'Not configured' })),
            h('div', { class: 'property' }, h('span', { class: 'property-label', text: 'Retention' }), h('span', { text: `${state.meta?.retentionDays || 730} days after closure (documented policy)` })),
          ),
        ),
      ),
      section(
        'Security checklist',
        'Defaults in this deployment.',
        null,
        h(
          'div',
          { class: 'card' },
          h(
            'ul',
            { class: 'card-body stack stack--tight small muted' },
            h('li', { text: 'Sessions are server-side, HttpOnly and expire after 12 hours idle or 7 days absolute.' }),
            h('li', { text: 'Every state-changing request requires a session-bound CSRF token and a same-origin Origin header.' }),
            h('li', { text: 'Customers can only read their own tickets; internal notes never leave the staff surface.' }),
            h('li', { text: 'Passwords use scrypt with per-user salts; tokens are stored only as SHA-256 hashes.' }),
            h('li', { text: 'Uploads are type-sniffed, capped at 5 MB and served with Content-Disposition: attachment.' }),
            h('li', { text: 'Strict CSP, no third-party scripts, no inline styles and no CORS surface.' }),
          ),
        ),
      ),
      section(
        'Demo accounts',
        state.demo ? 'Seeded only when demo mode is enabled. Disable before production.' : 'Demo seeding is disabled.',
        null,
        h(
          'div',
          { class: 'card' },
          h(
            'div',
            { class: 'card-body stack stack--tight small' },
            state.demo
              ? [
                  h('p', null, h('code', { text: 'admin@demo.nvoos.local' }), ' · demo-admin-123'),
                  h('p', null, h('code', { text: 'maya@demo.nvoos.local' }), ' · demo-agent-123'),
                  h('p', null, h('code', { text: 'jordan@demo.nvoos.local' }), ' · demo-customer-123'),
                ]
              : h('p', { class: 'muted', text: 'Create real users under People & teams and delete any demo data before launch.' }),
          ),
        ),
      ),
    );
  }

  // ------------------------------------------------------------------ SLA

  async function renderSla(slot) {
    const data = await api.get('/api/v1/settings/sla');
    mount(
      slot,
      section(
        'SLA policies',
        'Business-hours clocks per priority. Existing tickets keep the policy they started with.',
        h(
          'button',
          { class: 'btn btn--primary btn--sm', attrs: { type: 'button' }, on: { click: () => openPolicyEditor(null) } },
          icon('plus', 14),
          'New policy',
        ),
        h(
          'div',
          { class: 'stack' },
          data.policies.map((policy) =>
            h(
              'article',
              { class: 'card' },
              h(
                'div',
                { class: 'card-header' },
                h('span', { class: 'card-title', text: policy.name }),
                policy.isDefault ? h('span', { class: 'pill pill--open', text: 'Default' }) : null,
                h('span', { class: 'grow' }),
                h(
                  'button',
                  { class: 'btn btn--secondary btn--sm', attrs: { type: 'button' }, on: { click: () => openPolicyEditor(policy) } },
                  icon('edit', 14),
                  'Edit',
                ),
                !policy.isDefault
                  ? h(
                      'button',
                      {
                        class: 'btn btn--ghost btn--sm',
                        attrs: { type: 'button' },
                        on: {
                          click: async () => {
                            if (!(await confirmAction({ title: 'Delete policy', message: 'Tickets already using it keep their SLA record.', confirmLabel: 'Delete', danger: true }))) return;
                            try {
                              await api.del(`/api/v1/settings/sla/${encodeURIComponent(policy.id)}`);
                              toast('Policy deleted.', 'success');
                              render();
                            } catch (error) {
                              toast(error.message, 'error');
                            }
                          },
                        },
                      },
                      icon('trash', 14),
                    )
                  : null,
              ),
              h(
                'div',
                { class: 'card-body' },
                h('p', { class: 'card-muted', text: `${policy.timezone} · ${policy.workdays.map((day) => DAY_LABELS[day]).join(', ')} · ${policy.start}–${policy.end}${policy.break ? ` (break ${policy.break.start}–${policy.break.end})` : ''}` }),
                h(
                  'table',
                  { class: 'data-table' },
                  h('thead', null, h('tr', null, h('th', { text: 'Priority' }), h('th', { class: 'num', text: 'First response' }), h('th', { class: 'num', text: 'Resolution' }))),
                  h(
                    'tbody',
                    null,
                    ['urgent', 'high', 'normal', 'low'].map((priority) =>
                      h(
                        'tr',
                        null,
                        h('td', { text: priority }),
                        h('td', { class: 'num', text: formatMinutes(policy.targets[priority].responseMins) }),
                        h('td', { class: 'num', text: formatMinutes(policy.targets[priority].resolutionMins) }),
                      ),
                    ),
                  ),
                ),
                policy.holidays.length
                  ? h('p', { class: 'hint', text: `Holidays: ${policy.holidays.join(', ')}` })
                  : null,
              ),
            ),
          ),
        ),
      ),
    );
  }

  function openPolicyEditor(policy) {
    const isNew = !policy;
    const base = policy || {
      name: '',
      timezone: 'America/New_York',
      workdays: [1, 2, 3, 4, 5],
      start: '09:00',
      end: '17:00',
      break: { start: '12:00', end: '13:00' },
      holidays: [],
      targets: state.meta?.enums?.priorities?.length
        ? { urgent: { responseMins: 30, resolutionMins: 240 }, high: { responseMins: 60, resolutionMins: 480 }, normal: { responseMins: 240, resolutionMins: 1440 }, low: { responseMins: 480, resolutionMins: 2880 } }
        : {},
      isDefault: false,
    };

    const name = h('input', { class: 'input', value: base.name, attrs: { maxlength: '80', required: '' } });
    const timezone = h('input', { class: 'input', value: base.timezone, attrs: { list: 'tz-options', required: '' } });
    const datalist = h(
      'datalist',
      { id: 'tz-options' },
      ['UTC', 'America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles', 'Europe/London', 'Europe/Berlin', 'Asia/Singapore', 'Asia/Tokyo', 'Australia/Sydney'].map((zone) =>
        h('option', { value: zone }),
      ),
    );
    const workdays = h(
      'div',
      { class: 'checkbox-grid' },
      DAY_LABELS.map((label, day) =>
        h('label', { class: 'checkbox' }, h('input', { type: 'checkbox', value: String(day), checked: base.workdays.includes(day) }), label),
      ),
    );
    const start = h('input', { class: 'input', value: base.start, attrs: { placeholder: '09:00', required: '' } });
    const end = h('input', { class: 'input', value: base.end, attrs: { placeholder: '17:00', required: '' } });
    const breakStart = h('input', { class: 'input', value: base.break?.start || '', attrs: { placeholder: '12:00' } });
    const breakEnd = h('input', { class: 'input', value: base.break?.end || '', attrs: { placeholder: '13:00' } });
    const holidays = h('textarea', {
      class: 'textarea',
      value: (base.holidays || []).join('\n'),
      attrs: { rows: '4', placeholder: '2026-12-25\n2027-01-01' },
    });
    const isDefault = h('input', { type: 'checkbox', checked: Boolean(base.isDefault) });

    const targetInputs = {};
    const targetRows = ['urgent', 'high', 'normal', 'low'].map((priority) => {
      const response = h('input', { class: 'input', type: 'number', min: '1', value: String(base.targets?.[priority]?.responseMins ?? 60) });
      const resolution = h('input', { class: 'input', type: 'number', min: '1', value: String(base.targets?.[priority]?.resolutionMins ?? 240) });
      targetInputs[priority] = { response, resolution };
      return h(
        'div',
        { class: 'target-grid' },
        h('span', { class: 'small', text: priority }),
        response,
        resolution,
      );
    });

    const form = h(
      'form',
      {
        on: {
          submit: async (event) => {
            event.preventDefault();
            const payload = {
              name: name.value.trim(),
              timezone: timezone.value.trim(),
              workdays: [...workdays.querySelectorAll('input:checked')].map((input) => Number(input.value)),
              start: start.value.trim(),
              end: end.value.trim(),
              break: breakStart.value && breakEnd.value ? { start: breakStart.value.trim(), end: breakEnd.value.trim() } : null,
              holidays: holidays.value
                .split(/[\n,]+/)
                .map((line) => line.trim())
                .filter(Boolean),
              isDefault: isDefault.checked,
              targets: Object.fromEntries(
                Object.entries(targetInputs).map(([priority, inputs]) => [
                  priority,
                  { responseMins: Number(inputs.response.value), resolutionMins: Number(inputs.resolution.value) },
                ]),
              ),
            };
            try {
              if (isNew) await api.post('/api/v1/settings/sla', payload);
              else await api.patch(`/api/v1/settings/sla/${encodeURIComponent(base.id)}`, payload);
              toast(isNew ? 'Policy created.' : 'Policy saved.', 'success');
              close();
              render();
            } catch (error) {
              toast(error.message, 'error');
            }
          },
        },
      },
      h('div', { class: 'form-grid' },
        h('div', { class: 'field field--full' }, h('label', { class: 'label', text: 'Policy name' }), name),
        field('Timezone (IANA)', timezone, 'Business hours are evaluated in this timezone, including DST.'),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Default policy' }), h('label', { class: 'checkbox' }, isDefault, 'Use for new tickets')),
      ),
      datalist,
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Working days' }), workdays),
      h('div', { class: 'form-grid' }, field('Opens', start), field('Closes', end), field('Break starts (optional)', breakStart), field('Break ends', breakEnd)),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Holidays' }), holidays, h('p', { class: 'hint', text: 'One YYYY-MM-DD date per line. Holidays are skipped entirely.' })),
      h(
        'div',
        { class: 'field' },
        h('label', { class: 'label', text: 'Targets (business minutes)' }),
        h(
          'div',
          { class: 'target-grid' },
          h('span', { class: 'target-grid-head', text: 'Priority' }),
          h('span', { class: 'target-grid-head', text: 'First response' }),
          h('span', { class: 'target-grid-head', text: 'Resolution' }),
        ),
        targetRows,
      ),
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, isNew ? 'Create policy' : 'Save policy'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );

    const { close } = openModal({ title: isNew ? 'New SLA policy' : 'Edit SLA policy', body: form, wide: true });
  }

  // ------------------------------------------------------------------ rules

  async function renderRules(slot) {
    const [data, people] = await Promise.all([api.get('/api/v1/settings/assignment-rules'), api.get('/api/v1/settings/users')]);
    const names = Object.fromEntries((people.users || []).map((user) => [user.id, user.name]));
    const teamNames = Object.fromEntries((state.meta.teams || []).map((team) => [team.id, team.name]));

    const describe = (rule) => {
      const match = rule.match || {};
      const parts = [];
      if (match.priority?.length) parts.push(`priority ${match.priority.join('/')}`);
      if (match.category?.length) parts.push(`category ${match.category.join('/')}`);
      if (match.channel?.length) parts.push(`channel ${match.channel.join('/')}`);
      if (match.subjectContains) parts.push(`subject contains “${match.subjectContains}”`);
      if (match.tag) parts.push(`tag ${match.tag}`);
      const action = rule.action || {};
      const actions = [];
      if (action.assignUserId) actions.push(`assign ${names[action.assignUserId] || 'an agent'}`);
      if (action.assignTeamId) actions.push(`assign ${teamNames[action.assignTeamId] || 'a team'} (round-robin)`);
      if (action.setPriority) actions.push(`set priority ${action.setPriority}`);
      if (action.addTag) actions.push(`add tag ${action.addTag}`);
      return `${parts.length ? `When ${parts.join(' and ')}` : 'Always'} → ${actions.join(', ') || 'no action'}`;
    };

    mount(
      slot,
      section(
        'Assignment rules',
        'Rules run in order on ticket creation. The first ownership assignment wins; later rules may still add tags or raise priority.',
        h(
          'button',
          { class: 'btn btn--primary btn--sm', attrs: { type: 'button' }, on: { click: () => openRuleEditor(null, people.users || []) } },
          icon('plus', 14),
          'New rule',
        ),
        h(
          'div',
          { class: 'card' },
          data.rules.length
            ? data.rules.map((rule) =>
                h(
                  'div',
                  { class: 'rule-row' },
                  h(
                    'label',
                    { class: 'switch', attrs: { title: rule.enabled ? 'Disable rule' : 'Enable rule' } },
                    h('input', {
                      type: 'checkbox',
                      checked: rule.enabled !== false,
                      on: {
                        change: async (event) => {
                          try {
                            await api.patch(`/api/v1/settings/assignment-rules/${encodeURIComponent(rule.id)}`, {
                              enabled: event.target.checked,
                            });
                            toast('Rule updated.', 'success');
                          } catch (error) {
                            toast(error.message, 'error');
                            event.target.checked = !event.target.checked;
                          }
                        },
                      },
                    }),
                    h('span', { class: 'switch-track' }),
                  ),
                  h(
                    'div',
                    { class: 'rule-main' },
                    h('p', { class: 'rule-name', text: rule.name }),
                    h('p', { class: 'rule-summary', text: describe(rule) }),
                  ),
                  h(
                    'div',
                    { class: 'rule-actions' },
                    h(
                      'button',
                      { class: 'btn btn--ghost btn--sm', attrs: { type: 'button' }, on: { click: () => openRuleEditor(rule, people.users || []) } },
                      icon('edit', 14),
                    ),
                    h(
                      'button',
                      {
                        class: 'btn btn--ghost btn--sm',
                        attrs: { type: 'button' },
                        on: {
                          click: async () => {
                            if (!(await confirmAction({ title: 'Delete rule', message: 'New tickets will no longer match it.', confirmLabel: 'Delete', danger: true }))) return;
                            try {
                              await api.del(`/api/v1/settings/assignment-rules/${encodeURIComponent(rule.id)}`);
                              toast('Rule deleted.', 'success');
                              render();
                            } catch (error) {
                              toast(error.message, 'error');
                            }
                          },
                        },
                      },
                      icon('trash', 14),
                    ),
                  ),
                ),
              )
            : h('div', { class: 'card-body muted small', text: 'No rules yet. Tickets stay unassigned until an agent picks them up.' }),
        ),
      ),
    );
  }

  function openRuleEditor(rule, users) {
    const isNew = !rule;
    const base = rule || { name: '', enabled: true, order: 100, match: {}, action: {} };
    const name = h('input', { class: 'input', value: base.name, attrs: { required: '', maxlength: '100' } });
    const order = h('input', { class: 'input', type: 'number', value: String(base.order || 100) });
    const enabled = h('input', { type: 'checkbox', checked: base.enabled !== false });
    const priorities = multiSelect(
      state.meta.enums.priorities.map((entry) => [entry.key, `${entry.p} · ${entry.label}`]),
      base.match?.priority || [],
    );
    const categories = multiSelect(
      state.meta.enums.categories.map((entry) => [entry, entry.replaceAll('_', ' ')]),
      base.match?.category || [],
    );
    const channels = multiSelect(
      state.meta.enums.channels.map((entry) => [entry, entry.replaceAll('_', ' ')]),
      base.match?.channel || [],
    );
    const subjectContains = h('input', { class: 'input', value: base.match?.subjectContains || '', attrs: { maxlength: '100' } });
    const tagMatch = h('input', { class: 'input', value: base.match?.tag || '', attrs: { maxlength: '40' } });

    const assignee = h(
      'select',
      { class: 'select' },
      h('option', { value: '', text: 'Do not assign a person' }),
      users
        .filter((user) => user.role !== 'customer' && user.active !== false)
        .map((user) => h('option', { value: user.id, text: user.name, selected: base.action?.assignUserId === user.id })),
    );
    const team = h(
      'select',
      { class: 'select' },
      h('option', { value: '', text: 'Do not assign a team' }),
      (state.meta.teams || []).map((entry) => h('option', { value: entry.id, text: entry.name, selected: base.action?.assignTeamId === entry.id })),
    );
    const setPriority = h(
      'select',
      { class: 'select' },
      h('option', { value: '', text: 'Leave priority' }),
      state.meta.enums.priorities.map((entry) => h('option', { value: entry.key, text: entry.label, selected: base.action?.setPriority === entry.key })),
    );
    const addTag = h('input', { class: 'input', value: base.action?.addTag || '', attrs: { maxlength: '40' } });

    const form = h(
      'form',
      {
        on: {
          submit: async (event) => {
            event.preventDefault();
            const payload = {
              name: name.value.trim(),
              order: Number(order.value) || 100,
              enabled: enabled.checked,
              match: {
                priority: selectedValues(priorities),
                category: selectedValues(categories),
                channel: selectedValues(channels),
                subjectContains: subjectContains.value.trim(),
                tag: tagMatch.value.trim(),
              },
              action: {
                assignUserId: assignee.value || null,
                assignTeamId: team.value || null,
                setPriority: setPriority.value || null,
                addTag: addTag.value.trim() || null,
              },
            };
            try {
              if (isNew) await api.post('/api/v1/settings/assignment-rules', payload);
              else await api.patch(`/api/v1/settings/assignment-rules/${encodeURIComponent(base.id)}`, payload);
              toast(isNew ? 'Rule created.' : 'Rule saved.', 'success');
              close();
              render();
            } catch (error) {
              toast(error.message, 'error');
            }
          },
        },
      },
      h('div', { class: 'form-grid' },
        h('div', { class: 'field field--full' }, h('label', { class: 'label', text: 'Rule name' }), name),
        field('Order', order, 'Lower numbers run first.'),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Enabled' }), h('label', { class: 'checkbox' }, enabled, 'Rule is active')),
      ),
      h('h3', { class: 'section-title', text: 'Match' }),
      h('div', { class: 'form-grid' },
        field('Priority', priorities),
        field('Category', categories),
        field('Channel', channels),
        field('Subject contains', subjectContains),
        field('Has tag', tagMatch),
      ),
      h('h3', { class: 'section-title', text: 'Action' }),
      h('div', { class: 'form-grid' },
        field('Assign person', assignee),
        field('Assign team (round-robin)', team),
        field('Set priority', setPriority),
        field('Add tag', addTag),
      ),
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, isNew ? 'Create rule' : 'Save rule'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );

    const { close } = openModal({ title: isNew ? 'New assignment rule' : 'Edit assignment rule', body: form, wide: true });
  }

  // ------------------------------------------------------------------ people

  async function renderPeople(slot) {
    const [userData, teamData] = await Promise.all([
      api.get('/api/v1/settings/users'),
      api.get('/api/v1/settings/teams'),
    ]);
    const teamsById = Object.fromEntries((teamData.teams || []).map((team) => [team.id, team.name]));

    mount(
      slot,
      section(
        'Agents and customers',
        'Roles are enforced server-side. Customers only see their own tickets.',
        h(
          'button',
          { class: 'btn btn--primary btn--sm', attrs: { type: 'button' }, on: { click: () => openUserEditor(null, teamData.teams || []) } },
          icon('plus', 14),
          'New person',
        ),
        h(
          'div',
          { class: 'card table-scroll' },
          h(
            'table',
            { class: 'data-table' },
            h(
              'thead',
              null,
              h(
                'tr',
                null,
                h('th', { text: 'Person' }),
                h('th', { text: 'Role' }),
                h('th', { text: 'Teams' }),
                h('th', { class: 'num', text: 'Open' }),
                h('th', { class: 'num', text: 'Resolved 30d' }),
                h('th', { text: '' }),
              ),
            ),
            h(
              'tbody',
              null,
              (userData.users || []).map((user) =>
                h(
                  'tr',
                  null,
                  h(
                    'td',
                    null,
                    h(
                      'div',
                      { class: 'row' },
                      avatar(user.name, { small: true }),
                      h(
                        'div',
                        null,
                        h('p', { text: user.name }),
                        h('p', { class: 'card-muted', text: user.email }),
                      ),
                    ),
                  ),
                  h('td', null, h('span', { class: 'pill pill--neutral', text: user.role })),
                  h('td', { class: 'small muted', text: (user.teamIds || []).map((id) => teamsById[id]).filter(Boolean).join(', ') || '—' }),
                  h('td', { class: 'num', text: String(user.openTickets || 0) }),
                  h('td', { class: 'num', text: String(user.resolved30d || 0) }),
                  h(
                    'td',
                    { class: 'num' },
                    h(
                      'button',
                      { class: 'btn btn--ghost btn--sm', attrs: { type: 'button' }, on: { click: () => openUserEditor(user, teamData.teams || []) } },
                      'Edit',
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
      section(
        'Teams',
        'Teams power round-robin assignment and let you group replies by specialty.',
        h(
          'button',
          { class: 'btn btn--secondary btn--sm', attrs: { type: 'button' }, on: { click: () => openTeamEditor(null, userData.users || []) } },
          icon('plus', 14),
          'New team',
        ),
        h(
          'div',
          { class: 'card' },
          (teamData.teams || []).length
            ? teamData.teams.map((team) =>
                h(
                  'div',
                  { class: 'team-row' },
                  h(
                    'div',
                    { class: 'team-main' },
                    h('p', { class: 'team-name', text: team.name }),
                    h('p', { class: 'team-meta', text: `${team.members.length} member${team.members.length === 1 ? '' : 's'} · ${team.openTickets} open ticket${team.openTickets === 1 ? '' : 's'}${team.description ? ` · ${team.description}` : ''}` }),
                  ),
                  h(
                    'div',
                    { class: 'team-actions' },
                    h(
                      'button',
                      { class: 'btn btn--ghost btn--sm', attrs: { type: 'button' }, on: { click: () => openTeamEditor(team, userData.users || []) } },
                      icon('edit', 14),
                    ),
                    h(
                      'button',
                      {
                        class: 'btn btn--ghost btn--sm',
                        attrs: { type: 'button' },
                        on: {
                          click: async () => {
                            if (!(await confirmAction({ title: 'Delete team', message: 'Tickets keep their history; the team assignment is cleared.', confirmLabel: 'Delete', danger: true }))) return;
                            try {
                              await api.del(`/api/v1/settings/teams/${encodeURIComponent(team.id)}`);
                              toast('Team deleted.', 'success');
                              render();
                            } catch (error) {
                              toast(error.message, 'error');
                            }
                          },
                        },
                      },
                      icon('trash', 14),
                    ),
                  ),
                ),
              )
            : h('div', { class: 'card-body muted small', text: 'No teams yet.' }),
        ),
      ),
    );
  }

  function openUserEditor(user, teams) {
    const isNew = !user;
    const name = h('input', { class: 'input', value: user?.name || '', attrs: { required: '', maxlength: '120' } });
    const email = h('input', { class: 'input', type: 'email', value: user?.email || '', attrs: { required: '', autocomplete: 'off' } });
    const title = h('input', { class: 'input', value: user?.title || '', attrs: { maxlength: '120' } });
    const role = h(
      'select',
      { class: 'select' },
      ['agent', 'admin', 'customer'].map((key) => h('option', { value: key, text: key, selected: (user?.role || 'agent') === key })),
    );
    const active = h('input', { type: 'checkbox', checked: user ? user.active !== false : true });
    const password = h('input', {
      class: 'input',
      type: 'password',
      attrs: { autocomplete: 'new-password', minlength: '10', placeholder: isNew ? 'Optional — user cannot sign in until set' : 'Leave blank to keep current password' },
    });
    const teamSelect = multiSelect(
      teams.map((team) => [team.id, team.name]),
      user?.teamIds || [],
    );

    const form = h(
      'form',
      {
        on: {
          submit: async (event) => {
            event.preventDefault();
            const payload = {
              name: name.value.trim(),
              role: role.value,
              title: title.value.trim(),
              teamIds: selectedValues(teamSelect),
              active: active.checked,
            };
            if (isNew) {
              payload.email = email.value.trim();
              if (password.value) payload.password = password.value;
            } else if (password.value) {
              payload.password = password.value;
            }
            try {
              if (isNew) await api.post('/api/v1/settings/users', payload);
              else await api.patch(`/api/v1/settings/users/${encodeURIComponent(user.id)}`, payload);
              toast(isNew ? 'Person added.' : 'Person updated.', 'success');
              close();
              render();
            } catch (error) {
              toast(error.message, 'error');
            }
          },
        },
      },
      h('div', { class: 'form-grid' },
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Name' }), name),
        isNew ? h('div', { class: 'field' }, h('label', { class: 'label', text: 'Email' }), email) : h('div', { class: 'field' }, h('label', { class: 'label', text: 'Email' }), h('input', { class: 'input', value: user.email, disabled: true })),
        field('Job title', title),
        field('Role', role),
        h('div', { class: 'field' }, h('label', { class: 'label', text: 'Active' }), h('label', { class: 'checkbox' }, active, 'Can sign in')),
        field(isNew ? 'Temporary password' : 'Reset password', password),
      ),
      field('Teams', teamSelect),
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, isNew ? 'Add person' : 'Save changes'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );

    const { close } = openModal({ title: isNew ? 'Add a person' : 'Edit person', body: form, wide: true });
  }

  function openTeamEditor(team, users) {
    const isNew = !team;
    const name = h('input', { class: 'input', value: team?.name || '', attrs: { required: '', maxlength: '80' } });
    const description = h('input', { class: 'input', value: team?.description || '', attrs: { maxlength: '300' } });
    const members = multiSelect(
      users.filter((user) => user.role !== 'customer').map((user) => [user.id, `${user.name} (${user.role})`]),
      team?.memberIds || [],
    );
    const form = h(
      'form',
      {
        on: {
          submit: async (event) => {
            event.preventDefault();
            const payload = { name: name.value.trim(), description: description.value.trim(), memberIds: selectedValues(members) };
            try {
              if (isNew) await api.post('/api/v1/settings/teams', payload);
              else await api.patch(`/api/v1/settings/teams/${encodeURIComponent(team.id)}`, payload);
              toast(isNew ? 'Team created.' : 'Team saved.', 'success');
              close();
              render();
            } catch (error) {
              toast(error.message, 'error');
            }
          },
        },
      },
      field('Team name', name),
      field('Description', description),
      field('Members', members),
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, isNew ? 'Create team' : 'Save team'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );
    const { close } = openModal({ title: isNew ? 'New team' : 'Edit team', body: form });
  }

  // ------------------------------------------------------------------ replies

  async function renderReplies(slot) {
    const data = await api.get('/api/v1/saved-replies');
    mount(
      slot,
      section(
        'Saved replies',
        'Reusable responses with {{requester.first_name}}, {{ticket.ref}} and {{agent.first_name}} variables.',
        h(
          'button',
          { class: 'btn btn--primary btn--sm', attrs: { type: 'button' }, on: { click: () => openReplyEditor(null) } },
          icon('plus', 14),
          'New reply',
        ),
        h(
          'div',
          { class: 'card' },
          (data.replies || []).length
            ? data.replies.map((reply) =>
                h(
                  'div',
                  { class: 'rule-row' },
                  h(
                    'div',
                    { class: 'rule-main' },
                    h('p', { class: 'rule-name', text: reply.title }),
                    h('p', { class: 'rule-summary', text: `${reply.shared ? 'Shared' : 'Personal'} · ${reply.uses} use${reply.uses === 1 ? '' : 's'} · updated ${formatDateTime(reply.updatedAt)}` }),
                  ),
                  h(
                    'div',
                    { class: 'rule-actions' },
                    h(
                      'button',
                      { class: 'btn btn--ghost btn--sm', attrs: { type: 'button' }, on: { click: () => openReplyEditor(reply) } },
                      icon('edit', 14),
                    ),
                    h(
                      'button',
                      {
                        class: 'btn btn--ghost btn--sm',
                        attrs: { type: 'button' },
                        on: {
                          click: async () => {
                            if (!(await confirmAction({ title: 'Delete saved reply', message: 'This cannot be undone.', confirmLabel: 'Delete', danger: true }))) return;
                            try {
                              await api.del(`/api/v1/saved-replies/${encodeURIComponent(reply.id)}`);
                              toast('Saved reply deleted.', 'success');
                              render();
                            } catch (error) {
                              toast(error.message, 'error');
                            }
                          },
                        },
                      },
                      icon('trash', 14),
                    ),
                  ),
                ),
              )
            : h('div', { class: 'card-body muted small', text: 'No saved replies yet.' }),
        ),
      ),
    );
  }

  function openReplyEditor(reply) {
    const isNew = !reply;
    const title = h('input', { class: 'input', value: reply?.title || '', attrs: { required: '', maxlength: '100' } });
    const body = h('textarea', { class: 'textarea', value: reply?.body || '', attrs: { required: '', rows: '10' } });
    const shared = h('input', { type: 'checkbox', checked: reply ? reply.shared : true });
    const form = h(
      'form',
      {
        on: {
          submit: async (event) => {
            event.preventDefault();
            const payload = { title: title.value.trim(), body: body.value, shared: shared.checked };
            try {
              if (isNew) await api.post('/api/v1/saved-replies', payload);
              else await api.patch(`/api/v1/saved-replies/${encodeURIComponent(reply.id)}`, payload);
              toast(isNew ? 'Saved reply created.' : 'Saved reply saved.', 'success');
              close();
              render();
            } catch (error) {
              toast(error.message, 'error');
            }
          },
        },
      },
      field('Title', title),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Template' }), body, h('p', { class: 'hint', text: 'Available: {{ticket.ref}}, {{ticket.subject}}, {{requester.first_name}}, {{requester.name}}, {{requester.email}}, {{agent.first_name}}.' })),
      h('div', { class: 'field' }, h('label', { class: 'checkbox' }, shared, 'Share with every agent')),
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, isNew ? 'Create reply' : 'Save reply'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );
    const { close } = openModal({ title: isNew ? 'New saved reply' : 'Edit saved reply', body: form, wide: true });
  }

  // ------------------------------------------------------------------ views

  async function renderViews(slot) {
    const data = await api.get('/api/v1/views');
    mount(
      slot,
      section(
        'Saved views',
        'Shared views appear for every agent. Personal views are private to you.',
        h(
          'button',
          { class: 'btn btn--primary btn--sm', attrs: { type: 'button' }, on: { click: () => openViewEditor() } },
          icon('plus', 14),
          'New view',
        ),
        h(
          'div',
          { class: 'card' },
          data.views.map((view) =>
            h(
              'div',
              { class: 'rule-row' },
              h(
                'div',
                { class: 'rule-main' },
                h('p', { class: 'rule-name', text: view.name }),
                h('p', { class: 'rule-summary', text: `${view.builtin ? 'Built-in' : view.shared ? 'Shared' : 'Personal'} · ${JSON.stringify(view.filters || {})}` }),
              ),
              h(
                'div',
                { class: 'rule-actions' },
                !view.builtin
                  ? h(
                      'button',
                      {
                        class: 'btn btn--ghost btn--sm',
                        attrs: { type: 'button' },
                        on: {
                          click: async () => {
                            if (!(await confirmAction({ title: 'Delete view', message: 'The view will disappear for everyone it is shared with.', confirmLabel: 'Delete', danger: true }))) return;
                            try {
                              await api.del(`/api/v1/views/${encodeURIComponent(view.id)}`);
                              toast('View deleted.', 'success');
                              render();
                            } catch (error) {
                              toast(error.message, 'error');
                            }
                          },
                        },
                      },
                      icon('trash', 14),
                    )
                  : null,
              ),
            ),
          ),
        ),
      ),
    );
  }

  function openViewEditor() {
    const name = h('input', { class: 'input', attrs: { required: '', maxlength: '60', placeholder: 'e.g. Billing escalations' } });
    const shared = h('input', { type: 'checkbox', checked: true });
    const statuses = multiSelect(state.meta.enums.statuses.map((entry) => [entry.key, entry.label]), ['new', 'open']);
    const priorities = multiSelect(state.meta.enums.priorities.map((entry) => [entry.key, entry.label]), []);
    const sla = multiSelect([['at_risk', 'At risk'], ['breached', 'Breached'], ['on_track', 'On track'], ['met', 'Met']], []);
    const assignee = h('select', { class: 'select' }, h('option', { value: '', text: 'Anyone' }), h('option', { value: 'me', text: 'Me' }), h('option', { value: 'unassigned', text: 'Unassigned' }));
    const team = h(
      'select',
      { class: 'select' },
      h('option', { value: '', text: 'Any team' }),
      (state.meta.teams || []).map((entry) => h('option', { value: entry.id, text: entry.name })),
    );
    const tag = h('input', { class: 'input', attrs: { maxlength: '40', placeholder: 'Optional tag' } });
    const q = h('input', { class: 'input', attrs: { maxlength: '100', placeholder: 'Optional text filter' } });

    const form = h(
      'form',
      {
        on: {
          submit: async (event) => {
            event.preventDefault();
            try {
              await api.post('/api/v1/views', {
                name: name.value.trim(),
                shared: shared.checked,
                filters: {
                  status: selectedValues(statuses),
                  priority: selectedValues(priorities),
                  sla: selectedValues(sla),
                  assignee: assignee.value,
                  team: team.value,
                  tag: tag.value.trim(),
                  q: q.value.trim(),
                },
              });
              toast('View created.', 'success');
              close();
              render();
            } catch (error) {
              toast(error.message, 'error');
            }
          },
        },
      },
      field('View name', name),
      h('div', { class: 'field' }, h('label', { class: 'checkbox' }, shared, 'Share with every agent')),
      h('div', { class: 'form-grid' },
        field('Statuses', statuses),
        field('Priorities', priorities),
        field('SLA states', sla),
        field('Assignee', assignee),
        field('Team', team),
        field('Tag', tag),
        field('Text contains', q),
      ),
      h(
        'div',
        { class: 'row' },
        h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, 'Create view'),
        h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
      ),
    );
    const { close } = openModal({ title: 'New saved view', body: form, wide: true });
  }

  // ------------------------------------------------------------------ audit

  async function renderAudit(slot) {
    const [auditData, outbox] = await Promise.all([
      api.get('/api/v1/settings/audit?limit=200'),
      api.get('/api/v1/settings/outbox'),
    ]);
    mount(
      slot,
      section(
        'Audit trail',
        'Every state change, login and export is recorded with actor and IP.',
        null,
        h(
          'div',
          { class: 'card table-scroll' },
          h(
            'table',
            { class: 'data-table' },
            h('thead', null, h('tr', null, h('th', { text: 'When' }), h('th', { text: 'Actor' }), h('th', { text: 'Action' }), h('th', { text: 'Object' }), h('th', { text: 'Detail' }))),
            h(
              'tbody',
              null,
              (auditData.entries || []).map((entry) =>
                h(
                  'tr',
                  null,
                  h('td', { class: 'nowrap', text: formatDateTime(entry.at) }),
                  h('td', { text: entry.actor?.name || 'System' }),
                  h('td', null, h('code', { text: entry.action })),
                  h('td', { class: 'small muted', text: `${entry.objectType || ''}${entry.objectId ? ` · ${entry.objectId.slice(0, 12)}` : ''}` }),
                  h('td', { class: 'small muted', text: entry.detail ? JSON.stringify(entry.detail).slice(0, 160) : '' }),
                ),
              ),
            ),
          ),
        ),
      ),
      section(
        'Outbox',
        outbox.webhookConfigured
          ? `${outbox.pending} pending event${outbox.pending === 1 ? '' : 's'}. Deliveries are HMAC-SHA256 signed.`
          : 'No webhook configured. Events are kept locally for inspection.',
        null,
        h(
          'div',
          { class: 'card table-scroll' },
          (outbox.events || []).length
            ? h(
                'table',
                { class: 'data-table' },
                h('thead', null, h('tr', null, h('th', { text: 'Event' }), h('th', { text: 'Ticket' }), h('th', { text: 'Created' }), h('th', { text: 'Delivery' }))),
                h(
                  'tbody',
                  null,
                  outbox.events.slice(0, 30).map((event) =>
                    h(
                      'tr',
                      null,
                      h('td', null, h('code', { text: event.type })),
                      h('td', { class: 'small muted', text: event.ticketId || '—' }),
                      h('td', { class: 'nowrap', text: formatDateTime(event.createdAt) }),
                      h('td', {
                        class: 'small',
                        text: event.deliveredAt ? `Delivered ${formatDateTime(event.deliveredAt)}` : event.attempts ? `Retry ${event.attempts} · ${event.lastError || ''}` : 'Pending',
                      }),
                    ),
                  ),
                ),
              )
            : h('div', { class: 'card-body muted small', text: 'No events yet.' }),
        ),
      ),
    );
  }

  // ------------------------------------------------------------------ data

  async function renderData(slot) {
    mount(
      slot,
      section(
        'Export tickets',
        'A live CSV of every ticket, including SLA state, resolution and satisfaction. Formula injection is neutralised.',
        null,
        h(
          'div',
          { class: 'card' },
          h(
            'div',
            { class: 'card-body stack' },
            h(
              'button',
              {
                class: 'btn btn--primary',
                attrs: { type: 'button' },
                on: {
                  click: async () => {
                    try {
                      await download('/api/v1/tickets/export.csv');
                      toast('Export downloaded.', 'success');
                    } catch (error) {
                      toast(error.message, 'error');
                    }
                  },
                },
              },
              icon('download', 16),
              'Download tickets.csv',
            ),
            h('p', { class: 'hint', text: 'Exports are audited. Customer PII is included, so store the file securely.' }),
          ),
        ),
      ),
      section(
        'Retention',
        'A documented policy, not an automatic deleter.',
        null,
        h(
          'div',
          { class: 'card' },
          h(
            'div',
            { class: 'card-body stack' },
            h('p', { text: `Default: ${state.meta?.retentionDays || 730} days after closure for tickets, messages and attachments.` }),
            h('p', { class: 'hint', text: 'To enforce a shorter window, schedule a reviewed purge job or ask your data protection officer. Automatic deletion is deliberately not enabled.' }),
          ),
        ),
      ),
      section(
        'Backups',
        'The JSON store and uploads live in the app data directory.',
        null,
        h(
          'div',
          { class: 'card' },
          h(
            'div',
            { class: 'card-body stack small muted' },
            h('p', { text: 'Back up the data directory (store.json + uploads/) before upgrades or infrastructure changes.' }),
            h('p', { text: 'Run exactly one Node process per data directory. For horizontal scale, swap the store for Postgres behind the same domain layer.' }),
          ),
        ),
      ),
    );
  }

  await render();
}
