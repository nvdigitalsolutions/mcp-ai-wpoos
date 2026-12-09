// SPDX-License-Identifier: MIT
/**
 * @fileoverview Support dashboard: volume, SLA compliance, CSAT and workload.
 * Charts are dependency-free SVG; every chart also exposes its data as a table.
 */

import { api } from '../lib/api.js';
import { navigate } from '../lib/session.js';
import {
  h,
  mount,
  loadingBlock,
  errorBlock,
  emptyState,
  pageHeader,
  formatMinutes,
  priorityPill,
} from '../lib/dom.js';

const SVG_NS = 'http://www.w3.org/2000/svg';

function svg(tag, attrs = {}, ...children) {
  const element = document.createElementNS(SVG_NS, tag);
  for (const [key, value] of Object.entries(attrs)) {
    if (value === undefined || value === null) continue;
    element.setAttribute(key, String(value));
  }
  for (const child of children) {
    if (child === null || child === undefined) continue;
    if (child instanceof Node) element.append(child);
    else element.append(document.createTextNode(String(child)));
  }
  return element;
}

function kpiCard({ label, value, foot, tone = '' }) {
  return h(
    'article',
    { class: ['kpi', tone ? `kpi--${tone}` : ''] },
    h('p', { class: 'kpi-label', text: label }),
    h('p', { class: 'kpi-value', text: value }),
    foot ? h('p', { class: 'kpi-foot', text: foot }) : null,
  );
}

function chart(series) {
  const width = 760;
  const height = 250;
  const padding = 34;
  const values = series.flatMap((point) => [point.created, point.resolved]);
  const max = Math.max(1, ...values);
  const x = (index) => (series.length <= 1 ? width / 2 : padding + (index * (width - padding * 2)) / (series.length - 1));
  const y = (value) => height - padding - (value / max) * (height - padding * 2);
  const line = (key) =>
    series.map((point, index) => `${index === 0 ? 'M' : 'L'}${x(index).toFixed(1)},${y(point[key]).toFixed(1)}`).join(' ');
  const area = (key) =>
    `${line(key)} L${x(series.length - 1).toFixed(1)},${height - padding} L${x(0).toFixed(1)},${height - padding} Z`;

  const totalCreated = series.reduce((sum, point) => sum + point.created, 0);
  const totalResolved = series.reduce((sum, point) => sum + point.resolved, 0);
  const summary = `${totalCreated} created and ${totalResolved} resolved over ${series.length} days.`;

  const grid = [0, 0.25, 0.5, 0.75, 1].flatMap((fraction) => {
    const lineY = height - padding - fraction * (height - padding * 2);
    return [
      svg('line', { x1: padding, x2: width - padding, y1: lineY, y2: lineY, class: 'chart-grid' }),
      svg(
        'text',
        { x: padding - 6, y: lineY + 3, 'text-anchor': 'end', class: 'chart-axis' },
        String(Math.round(max * fraction)),
      ),
    ];
  });

  const labels = series
    .filter((_, index) => index === 0 || index === series.length - 1 || index % Math.ceil(series.length / 6) === 0)
    .map((point) => {
      const index = series.indexOf(point);
      return svg(
        'text',
        { x: x(index), y: height - 10, 'text-anchor': index === 0 ? 'start' : index === series.length - 1 ? 'end' : 'middle', class: 'chart-axis' },
        point.date.slice(5),
      );
    });

  const element = svg(
    'svg',
    { viewBox: `0 0 ${width} ${height}`, class: 'chart', role: 'img', 'aria-label': summary },
    svg('title', {}, summary),
    ...grid,
    svg('path', { d: area('created'), class: 'chart-area chart-area--created' }),
    svg('path', { d: line('resolved'), class: 'chart-line chart-line--resolved' }),
    svg('path', { d: line('created'), class: 'chart-line chart-line--created' }),
    ...labels,
  );
  return element;
}

function breakdown(title, counts, labels, renderLabel) {
  const entries = Object.entries(counts || {}).sort((a, b) => b[1] - a[1]);
  const max = Math.max(1, ...entries.map(([, value]) => value));
  return h(
    'section',
    { class: 'card' },
    h('div', { class: 'card-header' }, h('span', { class: 'card-title', text: title })),
    h(
      'div',
      { class: 'card-body stack stack--tight' },
      entries.length
        ? entries.map(([key, value]) =>
            h(
              'div',
              { class: 'stack stack--tight' },
              h(
                'div',
                { class: 'row' },
                renderLabel ? renderLabel(key) : h('span', { class: 'small', text: labels?.[key] || key.replaceAll('_', ' ') }),
                h('span', { class: 'grow' }),
                h('span', { class: 'small muted', text: String(value) }),
              ),
              h('progress', {
                class: 'sla-bar',
                value,
                max,
                attrs: { 'aria-label': `${title}: ${key} ${value}` },
              }),
            ),
          )
        : h('p', { class: 'muted small', text: 'No open tickets.' }),
    ),
  );
}

export async function renderDashboard(ctx) {
  let range = ctx.query.get('range') || '30d';
  if (!['7d', '30d', '90d'].includes(range)) range = '30d';
  const container = ctx.container;
  const bodySlot = h('div', { class: 'stack' });

  const rangeButtons = ['7d', '30d', '90d'].map((value) =>
    h(
      'button',
      {
        class: ['btn', value === range ? 'btn--primary' : 'btn--secondary', 'btn--sm'],
        attrs: { type: 'button' },
        dataset: { range: value },
        on: {
          click: () => {
            range = value;
            navigate(`/dashboard?range=${value}`);
          },
        },
      },
      value.replace('d', ' days'),
    ),
  );

  mount(
    container,
    h(
      'div',
      { class: 'dashboard' },
      pageHeader({
        title: 'Support dashboard',
        subtitle: 'Operational health, service-level performance and workload. Times use wall-clock elapsed time; SLA compliance uses business hours.',
        actions: rangeButtons,
      }),
      bodySlot,
    ),
  );

  mount(bodySlot, h('div', { class: 'card' }, loadingBlock('Building your dashboard…')));

  let data;
  try {
    data = await api.get(`/api/v1/reports/overview?range=${range}`);
  } catch (error) {
    if (!ctx.isCurrent()) return;
    mount(bodySlot, errorBlock(error.message, { retry: () => renderDashboard(ctx) }));
    return;
  }
  if (!ctx.isCurrent()) return;

  const kpis = data.kpis;
  if (!kpis.created && !kpis.open && !kpis.resolved) {
    mount(
      bodySlot,
      emptyState({
        iconName: 'chart',
        title: 'No support activity yet',
        body: 'Once tickets start flowing, this dashboard will show volume, SLA compliance and satisfaction.',
        action: h('a', { class: 'btn btn--primary', href: '#/inbox' }, 'Open the inbox'),
      }),
    );
    return;
  }

  const byAgentRows = (data.byAgent || []).map((agent) =>
    h(
      'tr',
      null,
      h('td', null, agent.name),
      h('td', { class: 'num', text: String(agent.open) }),
      h('td', { class: 'num', text: String(agent.resolved) }),
      h('td', { class: 'num', text: agent.avgResolutionMins === null ? '—' : formatMinutes(agent.avgResolutionMins) }),
    ),
  );

  mount(
    bodySlot,
    h(
      'div',
      { class: 'kpi-grid' },
      kpiCard({ label: 'Created', value: String(kpis.created), foot: `in the last ${data.rangeDays} days` }),
      kpiCard({ label: 'Resolved', value: String(kpis.resolved), foot: 'within the same window' }),
      kpiCard({ label: 'Open now', value: String(kpis.open), foot: `${kpis.unassigned} unassigned`, tone: kpis.open > 0 ? '' : 'success' }),
      kpiCard({
        label: 'Breached now',
        value: String(kpis.breached),
        foot: `${kpis.atRisk} at risk`,
        tone: kpis.breached > 0 ? 'danger' : 'success',
      }),
      kpiCard({
        label: 'Avg first response',
        value: kpis.avgFirstResponseMins === null ? '—' : formatMinutes(kpis.avgFirstResponseMins),
        foot: 'wall-clock, created in range',
      }),
      kpiCard({
        label: 'Avg resolution',
        value: kpis.avgResolutionMins === null ? '—' : formatMinutes(kpis.avgResolutionMins),
        foot: 'created → resolved',
      }),
      kpiCard({
        label: 'CSAT',
        value: kpis.csatPercent === null ? '—' : `${kpis.csatPercent}%`,
        foot: kpis.csatResponses ? `${kpis.csatResponses} responses · ${kpis.csatAverage}/5` : 'no ratings yet',
        tone: kpis.csatPercent !== null && kpis.csatPercent < 80 ? 'warning' : 'success',
      }),
      kpiCard({
        label: 'SLA compliance (resolved)',
        value: kpis.slaCompliancePercent === null ? '—' : `${kpis.slaCompliancePercent}%`,
        foot: `${kpis.slaResolved} resolved with an SLA`,
        tone: kpis.slaCompliancePercent !== null && kpis.slaCompliancePercent < 90 ? 'warning' : 'success',
      }),
    ),
    h(
      'div',
      { class: 'dashboard-grid' },
      h(
        'section',
        { class: 'card' },
        h('div', { class: 'card-header' }, h('span', { class: 'card-title', text: 'Volume' })),
        h('div', { class: 'chart-wrap' }, chart(data.series)),
        h(
          'div',
          { class: 'chart-legend' },
          h('span', null, h('span', { class: 'legend-dot legend-dot--created' }), 'Created'),
          h('span', null, h('span', { class: 'legend-dot legend-dot--resolved' }), 'Resolved'),
        ),
      ),
      h(
        'section',
        { class: 'card' },
        h('div', { class: 'card-header' }, h('span', { class: 'card-title', text: 'Open by priority' })),
        h(
          'div',
          { class: 'table-scroll' },
          h(
            'table',
            { class: 'data-table' },
            h('thead', null, h('tr', null, h('th', { text: 'Priority' }), h('th', { class: 'num', text: 'Open' }))),
            h(
              'tbody',
              null,
              Object.entries(data.byPriority || {}).map(([key, value]) =>
                h('tr', null, h('td', null, priorityPill(key, key)), h('td', { class: 'num', text: String(value) })),
              ),
            ),
          ),
        ),
      ),
    ),
    h(
      'div',
      { class: 'dashboard-grid' },
      breakdown('Open by category', data.byCategory),
      breakdown('Open by channel', data.byChannel),
    ),
    h(
      'section',
      { class: 'card' },
      h('div', { class: 'card-header' }, h('span', { class: 'card-title', text: 'Workload by agent' })),
      h(
        'div',
        { class: 'table-scroll' },
        h(
          'table',
          { class: 'data-table' },
          h(
            'thead',
            null,
            h(
              'tr',
              null,
              h('th', { text: 'Agent' }),
              h('th', { class: 'num', text: 'Open' }),
              h('th', { class: 'num', text: 'Resolved' }),
              h('th', { class: 'num', text: 'Avg resolution' }),
            ),
          ),
          h('tbody', null, byAgentRows),
        ),
      ),
    ),
    h(
      'p',
      { class: 'hint' },
      'CSAT is the share of 4–5 ratings out of all ratings. SLA compliance counts resolved tickets whose resolution target was met. ',
      h('a', { href: '#/settings' }, 'Adjust the SLA policy'),
      ' to change targets; existing open tickets keep the policy they started with.',
    ),
  );
}
