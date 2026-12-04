// SPDX-License-Identifier: MIT
/**
 * @fileoverview Reporting. Wall-clock metrics for humans (FRT/MTTR/CSAT are normally
 * reported in elapsed time); the SLA engine separately uses business hours.
 */

import { PRIORITIES, STATUS_KEYS } from './constants.mjs';
import { isStaff, policyForTicket } from './domain.mjs';
import { evaluateSla } from './sla.mjs';
import { percent, round1, toDate } from './util.mjs';

const DAY = 86_400_000;
const OPEN_STATUSES = new Set(['new', 'open', 'pending_customer', 'pending_third_party']);

function minutesBetween(start, end) {
  const a = toDate(start);
  const b = toDate(end);
  if (!a || !b) return null;
  return Math.max(0, Math.round((b.getTime() - a.getTime()) / 60_000));
}

export function buildOverview(state, { user, days = 30, now = new Date() } = {}) {
  const start = new Date(now.getTime() - days * DAY);
  const scoped = isStaff(user)
    ? state.tickets
    : state.tickets.filter(
        (ticket) =>
          ticket.requesterId === user.id ||
          String(ticket.requesterEmail || '').toLowerCase() === String(user.email || '').toLowerCase(),
      );

  const tickets = scoped.map((ticket) => {
    const policy = policyForTicket(state, ticket);
    const sla = ticket.sla && policy ? evaluateSla(ticket.sla, ticket, policy, now) : null;
    return { ticket, sla };
  });

  const createdInRange = tickets.filter(({ ticket }) => {
    const created = toDate(ticket.createdAt);
    return created && created >= start;
  });
  const resolvedInRange = tickets.filter(({ ticket }) => {
    const resolved = toDate(ticket.resolvedAt);
    return resolved && resolved >= start;
  });

  const open = tickets.filter(({ ticket }) => OPEN_STATUSES.has(ticket.status));
  const unassigned = open.filter(({ ticket }) => !ticket.assigneeId);
  const breached = open.filter(({ sla }) => sla?.state === 'breached');
  const atRisk = open.filter(({ sla }) => sla?.state === 'at_risk');
  const rated = tickets.filter(({ ticket }) => {
    const at = ticket.satisfaction ? toDate(ticket.satisfaction.at) : null;
    return Boolean(at && at >= start);
  });
  const positive = rated.filter(({ ticket }) => ticket.satisfaction.score >= 4);

  const firstResponses = createdInRange
    .map(({ ticket }) => minutesBetween(ticket.createdAt, ticket.firstResponseAt))
    .filter((value) => value !== null);
  const resolutionTimes = resolvedInRange
    .map(({ ticket }) => minutesBetween(ticket.createdAt, ticket.resolvedAt))
    .filter((value) => value !== null);

  const resolvedWithSla = resolvedInRange.filter(({ sla }) => sla);
  const slaMet = resolvedWithSla.filter(({ sla }) => sla.state === 'met');

  const series = [];
  for (let offset = days - 1; offset >= 0; offset -= 1) {
    const day = new Date(now.getTime() - offset * DAY);
    const key = day.toISOString().slice(0, 10);
    const created = tickets.filter(({ ticket }) => String(ticket.createdAt).slice(0, 10) === key).length;
    const resolved = tickets.filter(({ ticket }) => String(ticket.resolvedAt || '').slice(0, 10) === key).length;
    series.push({ date: key, created, resolved });
  }

  const agentMap = new Map();
  for (const { ticket } of tickets) {
    const key = ticket.assigneeId || 'unassigned';
    if (!agentMap.has(key)) agentMap.set(key, { assigned: 0, open: 0, resolved: 0, resolutionMinutes: [] });
    const bucket = agentMap.get(key);
    bucket.assigned += 1;
    if (OPEN_STATUSES.has(ticket.status)) bucket.open += 1;
    const resolved = toDate(ticket.resolvedAt);
    if (resolved && resolved >= start) {
      bucket.resolved += 1;
      const minutes = minutesBetween(ticket.createdAt, ticket.resolvedAt);
      if (minutes !== null) bucket.resolutionMinutes.push(minutes);
    }
  }
  const byAgent = [...agentMap.entries()]
    .map(([id, bucket]) => {
      const agent = id === 'unassigned' ? null : state.users.find((candidate) => candidate.id === id);
      return {
        id,
        name: agent?.name || 'Unassigned',
        open: bucket.open,
        resolved: bucket.resolved,
        assigned: bucket.assigned,
        avgResolutionMins: bucket.resolutionMinutes.length
          ? round1(bucket.resolutionMinutes.reduce((sum, value) => sum + value, 0) / bucket.resolutionMinutes.length)
          : null,
      };
    })
    .sort((a, b) => b.open - a.open || b.resolved - a.resolved);

  const countBy = (field) => {
    const map = {};
    for (const { ticket } of open) map[ticket[field]] = (map[ticket[field]] || 0) + 1;
    return map;
  };

  const statusCounts = Object.fromEntries(STATUS_KEYS.map((status) => [status, 0]));
  for (const { ticket } of tickets) {
    if (ticket.status in statusCounts) statusCounts[ticket.status] += 1;
  }

  const priorityCounts = Object.fromEntries(PRIORITIES.map((priority) => [priority.key, 0]));
  for (const { ticket } of open) {
    if (ticket.priority in priorityCounts) priorityCounts[ticket.priority] += 1;
  }

  return {
    rangeDays: days,
    generatedAt: now.toISOString(),
    kpis: {
      created: createdInRange.length,
      resolved: resolvedInRange.length,
      open: open.length,
      unassigned: unassigned.length,
      atRisk: atRisk.length,
      breached: breached.length,
      avgFirstResponseMins: firstResponses.length
        ? round1(firstResponses.reduce((sum, value) => sum + value, 0) / firstResponses.length)
        : null,
      avgResolutionMins: resolutionTimes.length
        ? round1(resolutionTimes.reduce((sum, value) => sum + value, 0) / resolutionTimes.length)
        : null,
      csatPercent: rated.length ? percent(positive.length, rated.length) : null,
      csatResponses: rated.length,
      csatAverage: rated.length
        ? round1(rated.reduce((sum, { ticket }) => sum + ticket.satisfaction.score, 0) / rated.length)
        : null,
      slaCompliancePercent: resolvedWithSla.length ? percent(slaMet.length, resolvedWithSla.length) : null,
      slaResolved: resolvedWithSla.length,
    },
    series,
    byStatus: statusCounts,
    byPriority: priorityCounts,
    byCategory: countBy('category'),
    byChannel: countBy('channel'),
    byAgent,
  };
}
