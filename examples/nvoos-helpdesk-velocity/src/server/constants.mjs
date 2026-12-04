// SPDX-License-Identifier: MIT
/**
 * @fileoverview Canonical enums. These match the NV oOS Pro support-ticket CPT where it
 * makes sense (7-stage lifecycle, P1–P4 priorities) so a future WordPress
 * bridge can map fields one-to-one.
 */

export const STATUSES = [
  { key: 'new', label: 'New', kind: 'active', pausesSla: false },
  { key: 'open', label: 'Open', kind: 'active', pausesSla: false },
  { key: 'pending_customer', label: 'Waiting on customer', kind: 'pending', pausesSla: true },
  { key: 'pending_third_party', label: 'Waiting on 3rd party', kind: 'pending', pausesSla: true },
  { key: 'resolved', label: 'Resolved', kind: 'resolved', pausesSla: false },
  { key: 'closed', label: 'Closed', kind: 'closed', pausesSla: false },
];

export const STATUS_KEYS = STATUSES.map((status) => status.key);
export const STATUS_MAP = Object.fromEntries(STATUSES.map((status) => [status.key, status]));

export const PRIORITIES = [
  { key: 'urgent', label: 'Urgent', p: 'P1', order: 0 },
  { key: 'high', label: 'High', p: 'P2', order: 1 },
  { key: 'normal', label: 'Normal', p: 'P3', order: 2 },
  { key: 'low', label: 'Low', p: 'P4', order: 3 },
];

export const PRIORITY_KEYS = PRIORITIES.map((priority) => priority.key);
export const PRIORITY_MAP = Object.fromEntries(PRIORITIES.map((priority) => [priority.key, priority]));

export const CHANNELS = ['portal', 'email', 'chat', 'phone', 'api', 'other'];

export const CATEGORIES = [
  { key: 'question', label: 'Question' },
  { key: 'bug', label: 'Bug' },
  { key: 'feature_request', label: 'Feature request' },
  { key: 'account', label: 'Account' },
  { key: 'billing', label: 'Billing' },
  { key: 'other', label: 'Other' },
];

export const CATEGORY_KEYS = CATEGORIES.map((category) => category.key);

export const RESOLUTION_TYPES = [
  { key: 'solved', label: 'Solved' },
  { key: 'not_reproducible', label: 'Not reproducible' },
  { key: 'wont_fix', label: "Won't fix" },
  { key: 'duplicate', label: 'Duplicate' },
  { key: 'third_party', label: 'Third party' },
];

export const RESOLUTION_TYPE_KEYS = RESOLUTION_TYPES.map((type) => type.key);

export const ARTICLE_ACCESS = ['public', 'customers', 'private'];
export const ARTICLE_STATUS = ['draft', 'published', 'archived'];

export const ROLES = ['customer', 'agent', 'admin'];
export const ROLE_RANK = { customer: 1, agent: 2, admin: 3 };

export const SLA_STATE_RANK = { met: 0, on_track: 1, at_risk: 2, breached: 3 };

/** Worst-of merge for SLA component states. */
export function worstSlaState(...states) {
  let worst = 'met';
  for (const state of states) {
    if ((SLA_STATE_RANK[state] ?? 0) > (SLA_STATE_RANK[worst] ?? 0)) worst = state;
  }
  return worst;
}
