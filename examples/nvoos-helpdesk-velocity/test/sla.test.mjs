// SPDX-License-Identifier: MIT
/**
 * @fileoverview SLA engine tests: business calendars, DST edges, holidays and pauses.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import {
  addBusinessMinutes,
  businessMinutesBetween,
  createSlaState,
  evaluateSla,
  localDateKey,
  pauseSla,
  resumeSla,
  validatePolicy,
  zonedParts,
  zonedTimeToUtc,
} from '../src/server/sla.mjs';

const UTC_CALENDAR = {
  timezone: 'UTC',
  workdays: [1, 2, 3, 4, 5],
  start: '09:00',
  end: '17:00',
  break: { start: '12:00', end: '13:00' },
  holidays: [],
};

function utc(value) {
  return new Date(value);
}

test('business minutes within one morning', () => {
  assert.equal(
    businessMinutesBetween(utc('2026-12-07T09:00:00Z'), utc('2026-12-07T10:00:00Z'), UTC_CALENDAR),
    60,
  );
});

test('lunch break is not working time', () => {
  assert.equal(
    businessMinutesBetween(utc('2026-12-07T11:30:00Z'), utc('2026-12-07T13:30:00Z'), UTC_CALENDAR),
    60,
  );
});

test('weekend is skipped when adding business minutes', () => {
  const result = addBusinessMinutes(utc('2026-12-11T16:30:00Z'), 60, UTC_CALENDAR);
  assert.equal(result.toISOString(), '2026-12-14T09:30:00.000Z');
});

test('holidays are skipped', () => {
  const calendar = { ...UTC_CALENDAR, holidays: ['2026-12-25'] };
  const result = addBusinessMinutes(utc('2026-12-24T16:30:00Z'), 60, calendar);
  assert.equal(result.toISOString(), '2026-12-28T09:30:00.000Z');
});

test('DST boundary is handled in the policy timezone', () => {
  const calendar = {
    ...UTC_CALENDAR,
    timezone: 'America/New_York',
  };
  const friday = zonedTimeToUtc(2026, 3, 6, 16, 30, 'America/New_York');
  const result = addBusinessMinutes(friday, 60, calendar);
  const parts = zonedParts(result, 'America/New_York');
  assert.deepEqual(
    { year: parts.year, month: parts.month, day: parts.day, hour: parts.hour, minute: parts.minute },
    { year: 2026, month: 3, day: 9, hour: 9, minute: 30 },
  );
});

test('nonexistent wall time resolves to a valid instant', () => {
  const result = zonedTimeToUtc(2026, 3, 8, 2, 30, 'America/New_York');
  const parts = zonedParts(result, 'America/New_York');
  assert.equal(parts.day, 8);
  assert.ok(parts.hour === 1 || parts.hour === 3, `unexpected hour ${parts.hour}`);
});

test('pausing stops the clock and resuming extends unmet deadlines', () => {
  const policy = validatePolicy({
    timezone: 'UTC',
    workdays: [1, 2, 3, 4, 5],
    start: '09:00',
    end: '17:00',
    break: { start: '12:00', end: '13:00' },
    targets: {
      urgent: { responseMins: 60, resolutionMins: 240 },
      high: { responseMins: 60, resolutionMins: 240 },
      normal: { responseMins: 60, resolutionMins: 240 },
      low: { responseMins: 60, resolutionMins: 240 },
    },
  });
  const sla = createSlaState(policy, 'normal', '2026-12-07T09:00:00Z');
  assert.equal(sla.responseDueAt, '2026-12-07T10:00:00.000Z');
  assert.equal(sla.resolutionDueAt, '2026-12-07T14:00:00.000Z');

  pauseSla(sla, '2026-12-07T09:10:00Z');
  assert.equal(sla.pausedAt, '2026-12-07T09:10:00.000Z');
  const calendar = {
    timezone: policy.timezone,
    workdays: policy.workdays,
    start: policy.start,
    end: policy.end,
    break: policy.break,
    holidays: policy.holidays,
  };
  resumeSla(sla, '2026-12-07T11:10:00Z', calendar);
  assert.equal(sla.pausedAt, null);
  assert.equal(sla.pausedMinutes, 120);
  assert.equal(sla.responseDueAt, '2026-12-07T12:00:00.000Z');
  assert.equal(sla.resolutionDueAt, '2026-12-07T16:00:00.000Z');
});

test('at-risk and breached states use business minutes remaining', () => {
  const policy = validatePolicy({
    timezone: 'UTC',
    workdays: [1, 2, 3, 4, 5],
    start: '09:00',
    end: '17:00',
    break: { start: '12:00', end: '13:00' },
    targets: {
      urgent: { responseMins: 60, resolutionMins: 240 },
      high: { responseMins: 60, resolutionMins: 240 },
      normal: { responseMins: 60, resolutionMins: 240 },
      low: { responseMins: 60, resolutionMins: 240 },
    },
  });
  const sla = createSlaState(policy, 'normal', '2026-12-07T09:00:00Z');
  const ticket = { firstResponseAt: null, resolvedAt: null, status: 'open' };

  const atRisk = evaluateSla(sla, ticket, policy, utc('2026-12-07T09:50:00Z'));
  assert.equal(atRisk.response.state, 'at_risk');

  const breached = evaluateSla(sla, ticket, policy, utc('2026-12-07T10:01:00Z'));
  assert.equal(breached.response.state, 'breached');
  assert.equal(breached.state, 'breached');
});

test('met targets are reported as met', () => {
  const policy = validatePolicy({
    timezone: 'UTC',
    workdays: [1, 2, 3, 4, 5],
    start: '09:00',
    end: '17:00',
    targets: {
      urgent: { responseMins: 60, resolutionMins: 240 },
      high: { responseMins: 60, resolutionMins: 240 },
      normal: { responseMins: 60, resolutionMins: 240 },
      low: { responseMins: 60, resolutionMins: 240 },
    },
  });
  const sla = createSlaState(policy, 'normal', '2026-12-07T09:00:00Z');
  const result = evaluateSla(
    sla,
    { firstResponseAt: '2026-12-07T09:30:00Z', resolvedAt: '2026-12-07T11:00:00Z', status: 'resolved' },
    policy,
    utc('2026-12-08T09:00:00Z'),
  );
  assert.equal(result.response.state, 'met');
  assert.equal(result.resolution.state, 'met');
  assert.equal(result.state, 'met');
});

test('policy validation rejects inverted targets and invalid breaks', () => {
  assert.throws(() =>
    validatePolicy({
      timezone: 'UTC',
      start: '09:00',
      end: '17:00',
      targets: {
        urgent: { responseMins: 240, resolutionMins: 60 },
        high: { responseMins: 60, resolutionMins: 240 },
        normal: { responseMins: 60, resolutionMins: 240 },
        low: { responseMins: 60, resolutionMins: 240 },
      },
    }),
  );
  assert.throws(() =>
    validatePolicy({
      timezone: 'UTC',
      start: '09:00',
      end: '17:00',
      break: { start: '08:00', end: '09:30' },
    }),
  );
});

test('local date key follows the policy timezone', () => {
  assert.equal(localDateKey(new Date('2026-12-07T02:00:00Z'), 'America/New_York'), '2026-12-06');
});
