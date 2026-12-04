// SPDX-License-Identifier: MIT
/**
 * @fileoverview Business-hours SLA engine.
 *
 * Design notes (documented further in docs/sla-model.md):
 * - A policy owns a business calendar: IANA timezone, working weekdays,
 *   daily opening hours, at most one break per day, and holiday dates.
 * - Response and resolution targets are configured per priority in business
 *   minutes. Wall-clock time outside working hours never consumes the clock.
 * - Pending statuses stop the clock. Resuming shifts the unmet deadlines by
 *   the business minutes spent paused, so recorded due dates stay auditable.
 * - Evaluation is pure and computed on every read; persisted state is a
 *   cache for filtering and breach notifications, never the source of truth.
 */

import { PRIORITY_KEYS, worstSlaState } from './constants.mjs';
import { ApiError, toDate } from './util.mjs';

const MINUTE_MS = 60_000;
const DAY_MS = 86_400_000;
const MAX_DAYS = 3_660;
const AT_RISK_FRACTION = 0.2;
const AT_RISK_MIN_MINUTES = 30;

const formatterCache = new Map();

function formatterFor(timeZone) {
  let formatter = formatterCache.get(timeZone);
  if (!formatter) {
    formatter = new Intl.DateTimeFormat('en-US', {
      timeZone,
      hourCycle: 'h23',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
    });
    formatterCache.set(timeZone, formatter);
  }
  return formatter;
}

/** Civil date/time parts for an instant in an IANA timezone. */
export function zonedParts(date, timeZone) {
  const parts = formatterFor(timeZone).formatToParts(date);
  const map = {};
  for (const part of parts) {
    if (part.type !== 'literal') map[part.type] = part.value;
  }
  return {
    year: Number(map.year),
    month: Number(map.month),
    day: Number(map.day),
    hour: Number(map.hour),
    minute: Number(map.minute),
    second: Number(map.second),
  };
}

function offsetMs(date, timeZone) {
  const parts = zonedParts(date, timeZone);
  const asUtc = Date.UTC(parts.year, parts.month - 1, parts.day, parts.hour, parts.minute, parts.second);
  const wholeSecond = date.getTime() - (date.getTime() % 1000);
  return asUtc - wholeSecond;
}

/**
 * Convert a civil date/time in `timeZone` to a UTC instant.
 * Handles DST gaps (returns the first valid instant after the gap) and
 * overlaps (returns the earlier of the two instants) deterministically.
 */
export function zonedTimeToUtc(year, month, day, hour, minute, timeZone) {
  const wall = Date.UTC(year, month - 1, day, hour, minute, 0);
  let guess = wall;
  for (let i = 0; i < 4; i += 1) {
    const next = wall - offsetMs(new Date(guess), timeZone);
    if (next === guess) break;
    guess = next;
  }
  const matches = (instant) => {
    const parts = zonedParts(new Date(instant), timeZone);
    return (
      parts.year === year &&
      parts.month === month &&
      parts.day === day &&
      parts.hour === hour &&
      parts.minute === minute
    );
  };
  if (matches(guess)) return new Date(guess);
  // Ambiguous or nonexistent wall time: scan a three-hour window.
  for (let delta = -180; delta <= 180; delta += 1) {
    const candidate = guess + delta * MINUTE_MS;
    if (matches(candidate)) return new Date(candidate);
  }
  return new Date(guess);
}

function pad(value) {
  return String(value).padStart(2, '0');
}

export function localDateKey(date, timeZone) {
  const parts = zonedParts(date, timeZone);
  return `${parts.year}-${pad(parts.month)}-${pad(parts.day)}`;
}

function parseDateKey(key) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(key || ''));
  if (!match) return null;
  return { year: Number(match[1]), month: Number(match[2]), day: Number(match[3]) };
}

function nextDateKey(key) {
  const parts = parseDateKey(key);
  const next = new Date(Date.UTC(parts.year, parts.month - 1, parts.day + 1));
  return `${next.getUTCFullYear()}-${pad(next.getUTCMonth() + 1)}-${pad(next.getUTCDate())}`;
}

function weekdayForDateKey(key) {
  const parts = parseDateKey(key);
  return new Date(Date.UTC(parts.year, parts.month - 1, parts.day)).getUTCDay();
}

function parseHhMm(value) {
  const match = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(String(value || ''));
  if (!match) return null;
  return { h: Number(match[1]), m: Number(match[2]), minutes: Number(match[1]) * 60 + Number(match[2]) };
}

/** Working intervals (UTC instants) for one civil date. */
export function businessIntervals(dateKey, calendar) {
  const key = parseDateKey(dateKey);
  if (!key) return [];
  if (!calendar.workdays.includes(weekdayForDateKey(dateKey))) return [];
  if (calendar.holidays.includes(dateKey)) return [];

  const start = parseHhMm(calendar.start);
  const end = parseHhMm(calendar.end);
  if (!start || !end || end.minutes <= start.minutes) return [];

  const dayStart = zonedTimeToUtc(key.year, key.month, key.day, start.h, start.m, calendar.timezone);
  const dayEnd = zonedTimeToUtc(key.year, key.month, key.day, end.h, end.m, calendar.timezone);

  if (!calendar.break) return dayEnd > dayStart ? [[dayStart, dayEnd]] : [];

  const breakStart = parseHhMm(calendar.break.start);
  const breakEnd = parseHhMm(calendar.break.end);
  if (
    !breakStart ||
    !breakEnd ||
    breakEnd.minutes <= breakStart.minutes ||
    breakStart.minutes < start.minutes ||
    breakEnd.minutes > end.minutes
  ) {
    return dayEnd > dayStart ? [[dayStart, dayEnd]] : [];
  }

  const pauseStart = zonedTimeToUtc(key.year, key.month, key.day, breakStart.h, breakStart.m, calendar.timezone);
  const pauseEnd = zonedTimeToUtc(key.year, key.month, key.day, breakEnd.h, breakEnd.m, calendar.timezone);

  const intervals = [];
  if (pauseStart > dayStart) intervals.push([dayStart, pauseStart]);
  if (pauseEnd < dayEnd) intervals.push([pauseEnd, dayEnd]);
  return intervals.filter(([from, to]) => to > from);
}

/** Business minutes between two instants (0 when end <= start). */
export function businessMinutesBetween(startInput, endInput, calendar) {
  const start = toDate(startInput);
  const end = toDate(endInput);
  if (!start || !end || end <= start) return 0;

  let key = localDateKey(start, calendar.timezone);
  const lastKey = localDateKey(end, calendar.timezone);
  let totalMs = 0;
  let guard = 0;

  while (key <= lastKey && guard < MAX_DAYS) {
    for (const [from, to] of businessIntervals(key, calendar)) {
      const clipStart = Math.max(from.getTime(), start.getTime());
      const clipEnd = Math.min(to.getTime(), end.getTime());
      if (clipEnd > clipStart) totalMs += clipEnd - clipStart;
    }
    if (key === lastKey) break;
    key = nextDateKey(key);
    guard += 1;
  }

  return Math.round(totalMs / MINUTE_MS);
}

/** Add business minutes to an instant, rolling over non-working time. */
export function addBusinessMinutes(startInput, minutes, calendar) {
  const start = toDate(startInput);
  if (!start) throw new ApiError(500, 'invalid_date', 'Invalid SLA start date.');
  const amount = Math.max(0, Number(minutes) || 0);
  if (amount === 0) return new Date(start);

  let remaining = amount;
  let cursor = new Date(start);
  let key = localDateKey(start, calendar.timezone);

  for (let guard = 0; guard < MAX_DAYS; guard += 1) {
    for (const [from, to] of businessIntervals(key, calendar)) {
      if (to <= cursor) continue;
      const begin = new Date(Math.max(from.getTime(), cursor.getTime()));
      const available = (to.getTime() - begin.getTime()) / MINUTE_MS;
      if (remaining <= available) {
        return new Date(begin.getTime() + remaining * MINUTE_MS);
      }
      remaining -= available;
      cursor = new Date(to);
    }
    key = nextDateKey(key);
  }

  throw new ApiError(500, 'sla_calendar_exhausted', 'SLA calendar exceeded the maximum horizon.');
}

export const DEFAULT_CALENDAR = {
  timezone: 'UTC',
  workdays: [1, 2, 3, 4, 5],
  start: '09:00',
  end: '17:00',
  break: { start: '12:00', end: '13:00' },
  holidays: [],
};

export const DEFAULT_TARGETS = {
  urgent: { responseMins: 30, resolutionMins: 240 },
  high: { responseMins: 60, resolutionMins: 480 },
  normal: { responseMins: 240, resolutionMins: 1_440 },
  low: { responseMins: 480, resolutionMins: 2_880 },
};

/**
 * Validate and normalize a policy. Throws ApiError(400) on bad input so the
 * settings API returns actionable messages.
 */
export function validatePolicy(input) {
  const policy = input || {};
  const timezone = String(policy.timezone || 'UTC');
  try {
    formatterFor(timezone).format(new Date());
  } catch {
    throw new ApiError(400, 'invalid_timezone', 'Unknown IANA timezone.');
  }

  const workdays = Array.isArray(policy.workdays)
    ? [...new Set(policy.workdays.map(Number))].filter((day) => Number.isInteger(day) && day >= 0 && day <= 6).sort()
    : [1, 2, 3, 4, 5];
  if (!workdays.length) {
    throw new ApiError(400, 'invalid_workdays', 'At least one working day is required.');
  }

  const start = parseHhMm(policy.start);
  const end = parseHhMm(policy.end);
  if (!start || !end || end.minutes <= start.minutes) {
    throw new ApiError(400, 'invalid_work_hours', 'Working hours must be HH:MM with end after start.');
  }

  let breakWindow = null;
  if (policy.break && policy.break.start && policy.break.end) {
    const breakStart = parseHhMm(policy.break.start);
    const breakEnd = parseHhMm(policy.break.end);
    if (
      !breakStart ||
      !breakEnd ||
      breakEnd.minutes <= breakStart.minutes ||
      breakStart.minutes < start.minutes ||
      breakEnd.minutes > end.minutes
    ) {
      throw new ApiError(400, 'invalid_break', 'The break must sit inside working hours.');
    }
    breakWindow = { start: policy.break.start, end: policy.break.end };
  }

  const holidays = Array.isArray(policy.holidays)
    ? [...new Set(policy.holidays.filter((day) => parseDateKey(day)))].sort()
    : [];

  const source = policy.targets || DEFAULT_TARGETS;
  const targets = {};
  for (const priority of PRIORITY_KEYS) {
    const target = source[priority] || DEFAULT_TARGETS[priority];
    const responseMins = Math.round(Number(target.responseMins));
    const resolutionMins = Math.round(Number(target.resolutionMins));
    if (!(responseMins > 0) || !(resolutionMins > 0) || responseMins > 525_600 || resolutionMins > 525_600) {
      throw new ApiError(
        400,
        'invalid_sla_targets',
        `Targets for ${priority} must be between 1 and 525600 minutes.`,
      );
    }
    if (resolutionMins < responseMins) {
      throw new ApiError(400, 'invalid_sla_targets', 'Resolution targets must not be shorter than response targets.');
    }
    targets[priority] = { responseMins, resolutionMins };
  }

  return {
    timezone,
    workdays,
    start: policy.start,
    end: policy.end,
    break: breakWindow,
    holidays,
    targets,
  };
}

export function defaultPolicy() {
  return {
    id: 'sla_default',
    name: 'Default support policy',
    isDefault: true,
    ...validatePolicy({
      timezone: 'America/New_York',
      workdays: [1, 2, 3, 4, 5],
      start: '09:00',
      end: '17:00',
      break: { start: '12:00', end: '13:00' },
      holidays: [],
      targets: DEFAULT_TARGETS,
    }),
  };
}

function calendarOf(policy) {
  return {
    timezone: policy.timezone,
    workdays: policy.workdays,
    start: policy.start,
    end: policy.end,
    break: policy.break,
    holidays: policy.holidays,
  };
}

/** Build the SLA record for a new ticket. */
export function createSlaState(policy, priority, createdAtInput) {
  const createdAt = toDate(createdAtInput) || new Date();
  const calendar = calendarOf(policy);
  const target = (policy.targets && policy.targets[priority]) || DEFAULT_TARGETS[priority];

  return {
    policyId: policy.id,
    policyName: policy.name,
    priority,
    startedAt: createdAt.toISOString(),
    responseDueAt: addBusinessMinutes(createdAt, target.responseMins, calendar).toISOString(),
    resolutionDueAt: addBusinessMinutes(createdAt, target.resolutionMins, calendar).toISOString(),
    responseTargetMins: target.responseMins,
    resolutionTargetMins: target.resolutionMins,
    pausedAt: null,
    pausedMinutes: 0,
    lastState: 'on_track',
    lastEvaluatedAt: null,
  };
}

/** Stop the clock. Idempotent. */
export function pauseSla(sla, atInput) {
  if (!sla || sla.pausedAt) return sla;
  const at = toDate(atInput) || new Date();
  sla.pausedAt = at.toISOString();
  return sla;
}

/**
 * Resume the clock and extend unmet deadlines by the business minutes spent
 * paused. `calendar` comes from the policy that owns the ticket.
 */
export function resumeSla(sla, atInput, calendar) {
  if (!sla || !sla.pausedAt) return sla;
  const at = toDate(atInput) || new Date();
  const pausedAt = toDate(sla.pausedAt);
  const pausedMinutes = businessMinutesBetween(pausedAt, at, calendar);
  if (pausedMinutes > 0) {
    sla.responseDueAt = addBusinessMinutes(sla.responseDueAt, pausedMinutes, calendar).toISOString();
    sla.resolutionDueAt = addBusinessMinutes(sla.resolutionDueAt, pausedMinutes, calendar).toISOString();
    sla.pausedMinutes = (sla.pausedMinutes || 0) + pausedMinutes;
  }
  sla.pausedAt = null;
  return sla;
}

function componentState({ dueAt, metAt, targetMins, effectiveNow, calendar }) {
  const due = toDate(dueAt);
  const met = metAt ? toDate(metAt) : null;
  if (!due) return { state: 'on_track', dueAt, remainingMins: null, metAt: metAt || null };
  if (met) {
    return {
      state: met <= due ? 'met' : 'breached',
      dueAt: due.toISOString(),
      remainingMins: Math.round((due.getTime() - met.getTime()) / MINUTE_MS),
      metAt: met.toISOString(),
    };
  }
  if (effectiveNow > due) {
    return {
      state: 'breached',
      dueAt: due.toISOString(),
      remainingMins: Math.round((due.getTime() - effectiveNow.getTime()) / MINUTE_MS),
      metAt: null,
    };
  }
  const remaining = businessMinutesBetween(effectiveNow, due, calendar);
  const threshold = Math.max(AT_RISK_MIN_MINUTES, Math.round(targetMins * AT_RISK_FRACTION));
  return {
    state: remaining <= threshold ? 'at_risk' : 'on_track',
    dueAt: due.toISOString(),
    remainingMins: remaining,
    metAt: null,
  };
}

/**
 * Evaluate a ticket's SLA.
 *
 * @param {object} sla persisted SLA record
 * @param {{ firstResponseAt?: string|null, resolvedAt?: string|null, status?: string }} ticket
 * @param {object} policy policy owning the SLA
 * @param {Date} [now]
 */
export function evaluateSla(sla, ticket, policy, now = new Date()) {
  if (!sla) return null;
  const calendar = calendarOf(policy);
  const pausedAt = sla.pausedAt ? toDate(sla.pausedAt) : null;
  const effectiveNow = pausedAt || now;

  const response = componentState({
    dueAt: sla.responseDueAt,
    metAt: ticket.firstResponseAt || null,
    targetMins: sla.responseTargetMins,
    effectiveNow,
    calendar,
  });
  const resolution = componentState({
    dueAt: sla.resolutionDueAt,
    metAt: ticket.resolvedAt || null,
    targetMins: sla.resolutionTargetMins,
    effectiveNow,
    calendar,
  });

  const state = worstSlaState(response.state, resolution.state);
  return {
    policyId: sla.policyId,
    policyName: sla.policyName || policy.name,
    priority: sla.priority,
    timezone: policy.timezone,
    state,
    paused: Boolean(pausedAt),
    pausedAt: sla.pausedAt || null,
    pausedMinutes: sla.pausedMinutes || 0,
    startedAt: sla.startedAt,
    response: { ...response, targetMins: sla.responseTargetMins },
    resolution: { ...resolution, targetMins: sla.resolutionTargetMins },
    evaluatedAt: now.toISOString(),
  };
}

/** True when the ticket's current status stops the SLA clock. */
export function statusPausesSla(status, statusMap) {
  return Boolean(statusMap[status] && statusMap[status].pausesSla);
}

export { DAY_MS };
