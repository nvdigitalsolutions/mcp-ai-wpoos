// SPDX-License-Identifier: MIT
/**
 * @fileoverview Domain layer: validation, ticket lifecycle, assignment, serialization,
 * knowledge-base access, and the audit/event trail.
 *
 * Routes stay thin; every invariant that matters (status pauses, first
 * response, reopen semantics, RBAC scoping) lives here and is unit-testable.
 */

import {
  ARTICLE_STATUS,
  CATEGORY_KEYS,
  CHANNELS,
  PRIORITY_KEYS,
  PRIORITY_MAP,
  RESOLUTION_TYPE_KEYS,
  SLA_STATE_RANK,
  STATUSES,
  STATUS_KEYS,
  STATUS_MAP,
  worstSlaState,
} from './constants.mjs';
import {
  ApiError,
  badRequest,
  conflict,
  forbidden,
  newId,
  nowIso,
  notFound,
  slugify,
  toDate,
} from './util.mjs';
import { createSlaState, evaluateSla, pauseSla, resumeSla, statusPausesSla } from './sla.mjs';
import { normalizeEmail } from './auth.mjs';

const MAX_TAGS = 12;
const TAG_RE = /^[\p{L}\p{N} _.\-+#]+$/u;

// ---------------------------------------------------------------------------
// Small validators
// ---------------------------------------------------------------------------

export function text(value, { field, min = 0, max = 10_000, required = false }) {
  const raw = typeof value === 'string' ? value : value == null ? '' : String(value);
  const trimmed = raw.trim();
  if (required && !trimmed) throw badRequest('invalid_field', `${field} is required.`, { field });
  if (trimmed.length < min) {
    throw badRequest('invalid_field', `${field} must be at least ${min} characters.`, { field });
  }
  if (trimmed.length > max) {
    throw badRequest('invalid_field', `${field} must be at most ${max} characters.`, { field });
  }
  return trimmed;
}

export function oneOf(value, allowed, { field, fallback = null }) {
  if (value === undefined || value === null || value === '') {
    if (fallback !== null) return fallback;
    throw badRequest('invalid_field', `${field} is required.`, { field, allowed });
  }
  const key = String(value);
  if (!allowed.includes(key)) {
    throw badRequest('invalid_field', `${field} has an unsupported value.`, { field, allowed });
  }
  return key;
}

export function stringList(value, { field, max = 12, itemMax = 40 }) {
  if (value === undefined || value === null) return [];
  if (!Array.isArray(value)) throw badRequest('invalid_field', `${field} must be an array.`, { field });
  const out = [];
  const seen = new Set();
  for (const item of value) {
    const tag = String(item || '').trim();
    if (!tag) continue;
    if (tag.length > itemMax) throw badRequest('invalid_field', `${field} entries are too long.`, { field });
    if (field === 'tags' && !TAG_RE.test(tag)) {
      throw badRequest('invalid_field', 'Tags may contain letters, numbers, spaces and . _ - + #.', { field });
    }
    const key = tag.toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);
    out.push(tag);
    if (out.length >= max) break;
  }
  return out;
}

// ---------------------------------------------------------------------------
// Lookups and access control
// ---------------------------------------------------------------------------

export function findTicket(state, reference) {
  const raw = String(reference || '').trim();
  if (!raw) return null;
  const direct = state.tickets.find((ticket) => ticket.id === raw);
  if (direct) return direct;
  const numberMatch = /^(?:t-?)?(\d{1,9})$/i.exec(raw);
  if (numberMatch) {
    const number = Number(numberMatch[1]);
    return state.tickets.find((ticket) => Number(ticket.number) === number) || null;
  }
  return null;
}

export function ticketRef(ticket) {
  return `T-${ticket.number}`;
}

export function canAccessTicket(user, ticket) {
  if (!user) return false;
  if (user.role === 'agent' || user.role === 'admin') return true;
  if (ticket.requesterId && ticket.requesterId === user.id) return true;
  const userEmail = normalizeEmail(user.email);
  return Boolean(
    userEmail && normalizeEmail(ticket.requesterEmail) === userEmail,
  );
}

export function assertTicketAccess(user, ticket) {
  if (!ticket) throw notFound('Ticket not found.');
  if (!canAccessTicket(user, ticket)) throw notFound('Ticket not found.');
  return ticket;
}

export function isStaff(user) {
  return Boolean(user && (user.role === 'agent' || user.role === 'admin'));
}

export function policyForTicket(state, ticket) {
  const policies = state.slaPolicies || [];
  return (
    policies.find((policy) => policy.id === ticket?.sla?.policyId) ||
    policies.find((policy) => policy.isDefault) ||
    policies[0]
  );
}

export function defaultPolicyFor(state) {
  return state.slaPolicies.find((policy) => policy.isDefault) || state.slaPolicies[0];
}

// ---------------------------------------------------------------------------
// Audit + events
// ---------------------------------------------------------------------------

export function audit(state, { actorId, action, objectType, objectId, detail, ip }) {
  state.counters.audit = (state.counters.audit || 0) + 1;
  const entry = {
    id: `aud_${state.counters.audit}`,
    at: nowIso(),
    actorId: actorId || null,
    action,
    objectType,
    objectId: objectId || null,
    detail: detail || null,
    ip: ip || '',
  };
  state.audit.push(entry);
  // Bound the trail so the JSON store cannot grow without limit. Export is
  // available before rotation; 20k mutations is far beyond a demo workspace.
  if (state.audit.length > 20_000) state.audit.splice(0, state.audit.length - 20_000);
  return entry;
}

export function emitEvent(state, type, ticketId, payload) {
  state.counters.event = (state.counters.event || 0) + 1;
  const event = {
    id: `evt_${state.counters.event}`,
    type,
    ticketId: ticketId || null,
    payload: payload || null,
    createdAt: nowIso(),
    deliveredAt: null,
    attempts: 0,
    lastError: null,
  };
  state.events.push(event);
  // Bound the outbox. Delivered events are the safe ones to drop first.
  if (state.events.length > 20_000) {
    const undelivered = state.events.filter((candidate) => !candidate.deliveredAt);
    const delivered = state.events.filter((candidate) => candidate.deliveredAt);
    state.events = [...delivered.slice(-10_000), ...undelivered].slice(-20_000);
  }
  return event;
}

// ---------------------------------------------------------------------------
// Users
// ---------------------------------------------------------------------------

export function findUser(state, id) {
  return state.users.find((user) => user.id === id) || null;
}

export function ensureCustomer(state, { email, name }) {
  const normalized = normalizeEmail(email);
  if (!normalized) throw badRequest('invalid_email', 'A requester email is required.');
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(normalized)) {
    throw badRequest('invalid_email', 'Requester email is not valid.');
  }
  const existing = state.users.find((user) => normalizeEmail(user.email) === normalized);
  if (existing) return existing;
  const user = {
    id: newId('usr'),
    name: text(name, { field: 'Requester name', max: 120 }) || normalized.split('@')[0],
    email: normalized,
    role: 'customer',
    title: '',
    teamIds: [],
    active: true,
    passwordHash: null,
    createdAt: nowIso(),
  };
  state.users.push(user);
  return user;
}

// ---------------------------------------------------------------------------
// Assignment rules
// ---------------------------------------------------------------------------

function ruleMatches(rule, ticket) {
  const match = rule.match || {};
  if (match.priority?.length && !match.priority.includes(ticket.priority)) return false;
  if (match.category?.length && !match.category.includes(ticket.category)) return false;
  if (match.channel?.length && !match.channel.includes(ticket.channel)) return false;
  if (match.subjectContains) {
    const needle = String(match.subjectContains).toLowerCase();
    if (!ticket.subject.toLowerCase().includes(needle)) return false;
  }
  if (match.tag && !(ticket.tags || []).some((tag) => tag.toLowerCase() === String(match.tag).toLowerCase())) {
    return false;
  }
  return true;
}

function nextTeamMember(state, team) {
  const members = (team.memberIds || [])
    .map((id) => findUser(state, id))
    .filter((user) => user && user.active !== false && user.role !== 'customer');
  if (!members.length) return null;
  const cursor = Number(team.assignmentCursor || 0) % members.length;
  team.assignmentCursor = (cursor + 1) % members.length;
  return members[cursor];
}

/**
 * Apply enabled rules in order. The first ownership assignment wins; later
 * rules may still add tags or raise priority. Returns the applied rule ids.
 */
export function applyAssignmentRules(state, ticket) {
  const rules = (state.assignmentRules || [])
    .filter((rule) => rule.enabled !== false)
    .sort((a, b) => (a.order || 0) - (b.order || 0));
  const applied = [];
  let assigned = Boolean(ticket.assigneeId || ticket.teamId);

  for (const rule of rules) {
    if (!ruleMatches(rule, ticket)) continue;
    const action = rule.action || {};
    let touched = false;

    if (action.setPriority && PRIORITY_KEYS.includes(action.setPriority)) {
      ticket.priority = action.setPriority;
      touched = true;
    }
    if (action.addTag) {
      ticket.tags = stringList([...(ticket.tags || []), action.addTag], { field: 'tags', max: MAX_TAGS });
      touched = true;
    }
    if (!assigned && action.assignUserId) {
      const user = findUser(state, action.assignUserId);
      if (user && user.active !== false) {
        ticket.assigneeId = user.id;
        ticket.teamId = user.teamIds?.[0] || ticket.teamId || null;
        assigned = true;
        touched = true;
      }
    }
    if (!assigned && action.assignTeamId) {
      const team = state.teams.find((candidate) => candidate.id === action.assignTeamId);
      if (team) {
        ticket.teamId = team.id;
        const member = nextTeamMember(state, team);
        if (member) ticket.assigneeId = member.id;
        assigned = true;
        touched = true;
      }
    }
    if (touched) applied.push(rule.id);
  }

  return applied;
}

// ---------------------------------------------------------------------------
// Serialization
// ---------------------------------------------------------------------------

function messagePreview(body, max = 160) {
  const flat = String(body || '')
    .replace(/\s+/g, ' ')
    .trim();
  return flat.length > max ? `${flat.slice(0, max - 1)}…` : flat;
}

function markdownExcerpt(body, max = 180) {
  const plain = String(body || '')
    .replace(/```[\s\S]*?```/g, ' ')
    .replace(/`([^`]+)`/g, '$1')
    .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
    .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
    .replace(/^#{1,6}\s+/gm, '')
    .replace(/^\s*[-*]\s+/gm, '')
    .replace(/^\s*\d+[.)]\s+/gm, '')
    .replace(/^&gt;\s?/gm, '')
    .replace(/^\s*\|?[\s:|-]+\|?\s*$/gm, '')
    .replace(/\|/g, ' ')
    .replace(/[*_~]/g, '')
    .replace(/\s+/g, ' ')
    .trim();
  return plain.length > max ? `${plain.slice(0, max - 1)}…` : plain;
}

export function serializeMessage(state, message, { user }) {
  const author = message.authorId ? findUser(state, message.authorId) : null;
  return {
    id: message.id,
    ticketId: message.ticketId,
    body: message.body,
    direction: message.direction,
    visibility: message.visibility,
    via: message.via || 'web',
    createdAt: message.createdAt,
    author: author
      ? {
          id: author.id,
          name: author.name,
          role: author.role,
        }
      : {
          id: null,
          name: message.authorName || 'System',
          role: message.authorRole || 'system',
        },
    attachments: (message.attachments || [])
      .map((id) => state.attachments.find((attachment) => attachment.id === id))
      .filter(Boolean)
      .map((attachment) => ({
        id: attachment.id,
        filename: attachment.filename,
        contentType: attachment.contentType,
        size: attachment.size,
      })),
  };
}

export function canSeeInternal(user) {
  return isStaff(user);
}

export function serializeTicket(state, ticket, { user, includeComputed = true } = {}) {
  const requester = ticket.requesterId ? findUser(state, ticket.requesterId) : null;
  const assignee = ticket.assigneeId ? findUser(state, ticket.assigneeId) : null;
  const team = ticket.teamId ? state.teams.find((candidate) => candidate.id === ticket.teamId) : null;
  const policy = policyForTicket(state, ticket);
  const sla = includeComputed && ticket.sla ? evaluateSla(ticket.sla, ticket, policy) : null;
  const staffViewer = canSeeInternal(user);
  const ticketMessages = state.messages.filter(
    (message) =>
      message.ticketId === ticket.id && (staffViewer || message.visibility !== 'internal'),
  );
  const last = ticketMessages[ticketMessages.length - 1];

  return {
    id: ticket.id,
    number: ticket.number,
    ref: ticketRef(ticket),
    subject: ticket.subject,
    description: ticket.description || '',
    status: ticket.status,
    statusLabel: STATUS_MAP[ticket.status]?.label || ticket.status,
    priority: ticket.priority,
    priorityLabel: PRIORITY_MAP[ticket.priority]?.label || ticket.priority,
    category: ticket.category,
    channel: ticket.channel,
    tags: ticket.tags || [],
    requester: {
      id: requester?.id || null,
      name: requester?.name || ticket.requesterName || 'Unknown requester',
      email: requester?.email || ticket.requesterEmail || '',
    },
    assignee: assignee
      ? { id: assignee.id, name: assignee.name, email: assignee.email, role: assignee.role }
      : null,
    team: team ? { id: team.id, name: team.name } : null,
    createdAt: ticket.createdAt,
    updatedAt: ticket.updatedAt,
    firstResponseAt: ticket.firstResponseAt || null,
    resolvedAt: ticket.resolvedAt || null,
    closedAt: ticket.closedAt || null,
    resolution: ticket.resolution
      ? staffViewer
        ? ticket.resolution
        : { type: ticket.resolution.type, at: ticket.resolution.at }
      : null,
    satisfaction: ticket.satisfaction || null,
    sla,
    messageCount: ticketMessages.length,
    lastMessageAt: last?.createdAt || null,
    lastMessagePreview: last ? messagePreview(last.body) : '',
    mergedInto: ticket.mergedInto || null,
  };
}

/** Full ticket payload for the detail endpoint. */
export function serializeTicketDetail(state, ticket, { user } = {}) {
  const base = serializeTicket(state, ticket, { user });
  const messages = state.messages
    .filter((message) => message.ticketId === ticket.id)
    .filter((message) => message.visibility !== 'internal' || canSeeInternal(user))
    .map((message) => serializeMessage(state, message, { user }));
  const events = canSeeInternal(user)
    ? (ticket.timeline || []).slice(-100).map((entry) => ({ ...entry }))
    : [];
  return { ...base, messages, timeline: events };
}

// ---------------------------------------------------------------------------
// Ticket lifecycle
// ---------------------------------------------------------------------------

function resolveRequester(state, user, input) {
  if (!isStaff(user)) {
    return {
      requesterId: user.id,
      requesterName: user.name,
      requesterEmail: user.email,
    };
  }

  if (input.requesterId) {
    const existing = findUser(state, String(input.requesterId));
    if (!existing) throw badRequest('invalid_requester', 'Requester does not exist.');
    return { requesterId: existing.id, requesterName: existing.name, requesterEmail: existing.email };
  }

  const email = normalizeEmail(input.requesterEmail);
  if (!email) {
    throw badRequest('invalid_requester', 'Agent-created tickets require requesterEmail.');
  }
  const customer = ensureCustomer(state, { email, name: input.requesterName });
  return { requesterId: customer.id, requesterName: customer.name, requesterEmail: customer.email };
}

export function createTicket(state, input, { user, now = new Date() }) {
  assertAccountActive(user);
  const subject = text(input.subject, { field: 'Subject', min: 3, max: 200, required: true });
  const description = text(input.description, {
    field: 'Description',
    min: 1,
    max: 20_000,
    required: true,
  });
  const category = oneOf(input.category, CATEGORY_KEYS, { field: 'Category', fallback: 'question' });
  const channel = isStaff(user)
    ? oneOf(input.channel, CHANNELS, { field: 'Channel', fallback: 'portal' })
    : 'portal';
  const priority = oneOf(input.priority, PRIORITY_KEYS, {
    field: 'Priority',
    fallback: 'normal',
  });
  if (!isStaff(user) && priority === 'urgent') {
    throw forbidden('Urgent priority is reserved for support staff.');
  }
  const tags = stringList(input.tags, { field: 'tags', max: MAX_TAGS });
  const requester = resolveRequester(state, user, input);
  const policy = defaultPolicyFor(state);
  const createdAt = now.toISOString();
  const number = Number(state.meta.lastTicketNumber || 1000) + 1;
  state.meta.lastTicketNumber = number;

  const ticket = {
    id: newId('tkt'),
    number,
    subject,
    description,
    status: 'new',
    priority,
    category,
    channel,
    tags,
    ...requester,
    assigneeId: null,
    teamId: null,
    createdAt,
    updatedAt: createdAt,
    firstResponseAt: null,
    resolvedAt: null,
    closedAt: null,
    resolution: null,
    satisfaction: null,
    sla: createSlaState(policy, priority, createdAt),
    timeline: [
      {
        id: newId('tle'),
        at: createdAt,
        type: 'created',
        actorId: user.id,
        actorName: user.name,
        text: `Ticket created via ${channel}.`,
      },
    ],
  };

  const appliedRules = applyAssignmentRules(state, ticket);
  if (ticket.priority !== priority) {
    // A rule may raise priority (or lower it). Rebuild the SLA from the
    // original creation instant so the recorded targets match the final
    // priority rather than the pre-rule default.
    ticket.sla = createSlaState(policy, ticket.priority, createdAt);
  }
  if (appliedRules.length) {
    ticket.timeline.push({
      id: newId('tle'),
      at: nowIso(),
      type: 'assigned',
      actorId: null,
      actorName: 'Automation',
      text: `Assignment rules applied: ${appliedRules.join(', ')}.`,
    });
  }

  state.tickets.push(ticket);

  const message = {
    id: newId('msg'),
    ticketId: ticket.id,
    authorId: user.id,
    authorName: user.name,
    authorRole: user.role,
    direction: 'inbound',
    visibility: 'public',
    via: 'web',
    body: description,
    attachments: [],
    createdAt,
  };
  state.messages.push(message);

  audit(state, {
    actorId: user.id,
    action: 'ticket.created',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { ref: ticketRef(ticket), priority, category, channel },
  });
  emitEvent(state, 'ticket.created', ticket.id, serializeTicket(state, ticket, { user }));

  return { ticket, message };
}

export function assertAccountActive(user) {
  if (!user) throw new ApiError(401, 'unauthorized', 'Authentication required.');
  if (user.active === false) throw forbidden('This account is disabled.');
}

function describeStatus(status) {
  return STATUS_MAP[status]?.label || status;
}

/**
 * Change status with pause/resume and terminal timestamp semantics.
 * Returns a list of timeline entries added.
 */
export function setTicketStatus(state, ticket, nextStatus, { actor, note = '', now = new Date() }) {
  const prev = ticket.status;
  if (!STATUS_KEYS.includes(nextStatus)) {
    throw badRequest('invalid_status', 'Unsupported ticket status.');
  }
  if (prev === nextStatus) return [];

  const policy = policyForTicket(state, ticket);
  const at = now.toISOString();
  const wasPaused = statusPausesSla(prev, STATUS_MAP);
  const willPause = statusPausesSla(nextStatus, STATUS_MAP);

  if (willPause && !wasPaused && ticket.sla) pauseSla(ticket.sla, at);
  if (!willPause && wasPaused && ticket.sla) resumeSla(ticket.sla, at, {
    timezone: policy.timezone,
    workdays: policy.workdays,
    start: policy.start,
    end: policy.end,
    break: policy.break,
    holidays: policy.holidays,
  });

  if (nextStatus === 'resolved' || nextStatus === 'closed') {
    ticket.resolvedAt = ticket.resolvedAt || at;
    if (nextStatus === 'closed') ticket.closedAt = ticket.closedAt || at;
  }
  if (nextStatus !== 'closed') ticket.closedAt = null;
  if ((prev === 'resolved' || prev === 'closed') && (nextStatus === 'open' || nextStatus === 'new')) {
    ticket.resolvedAt = null;
    ticket.closedAt = null;
    ticket.resolution = null;
    ticket.satisfaction = null;
  }

  ticket.status = nextStatus;
  ticket.updatedAt = at;

  const entry = {
    id: newId('tle'),
    at,
    type: 'status',
    actorId: actor?.id || null,
    actorName: actor?.name || 'System',
    text: note ? `${describeStatus(prev)} → ${describeStatus(nextStatus)}: ${note}` : `${describeStatus(prev)} → ${describeStatus(nextStatus)}`,
  };
  ticket.timeline = ticket.timeline || [];
  ticket.timeline.push(entry);

  audit(state, {
    actorId: actor?.id || null,
    action: 'ticket.status_changed',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { from: prev, to: nextStatus, note },
  });
  emitEvent(state, `ticket.${nextStatus}`, ticket.id, {
    ref: ticketRef(ticket),
    from: prev,
    to: nextStatus,
  });

  return [entry];
}

/**
 * Add a message. Enforces visibility rules and first-response/reopen
 * semantics, then returns the serialized message.
 */
export function addMessage(state, ticket, input, { user, now = new Date() }) {
  assertAccountActive(user);
  assertTicketAccess(user, ticket);
  const body = text(input.body, {
    field: 'Message',
    min: 0,
    max: 20_000,
    required: false,
  });
  const attachmentIds = stringList(input.attachments, { field: 'attachments', max: 10, itemMax: 64 });
  if (!body && !attachmentIds.length) {
    throw badRequest('empty_message', 'Write a message or attach a file.');
  }
  if (ticket.mergedInto) throw conflict('ticket_merged', 'This ticket was merged into another ticket.');

  const isStaffMessage = isStaff(user);
  const visibility = isStaffMessage
    ? oneOf(input.visibility, ['public', 'internal'], { field: 'Visibility', fallback: 'public' })
    : 'public';
  const at = now.toISOString();

  const attachments = [];
  for (const id of attachmentIds) {
    const attachment = state.attachments.find((candidate) => candidate.id === id);
    if (!attachment) throw badRequest('invalid_attachment', 'One or more attachments were not found.');
    if (attachment.ticketId !== ticket.id) {
      throw badRequest('invalid_attachment', 'Attachment belongs to a different ticket.');
    }
    if (attachment.messageId) throw badRequest('invalid_attachment', 'Attachment is already linked to a message.');
    if (attachment.uploadedBy !== user.id && !isStaff(user)) {
      throw forbidden('You cannot attach another user’s file.');
    }
    attachments.push(attachment);
  }

  const message = {
    id: newId('msg'),
    ticketId: ticket.id,
    authorId: user.id,
    authorName: user.name,
    authorRole: user.role,
    direction: isStaffMessage ? 'outbound' : 'inbound',
    visibility,
    via: 'web',
    body,
    attachments: attachments.map((attachment) => attachment.id),
    createdAt: at,
  };
  state.messages.push(message);
  for (const attachment of attachments) attachment.messageId = message.id;

  if (isStaffMessage && visibility === 'public' && !ticket.firstResponseAt) {
    ticket.firstResponseAt = at;
    ticket.timeline.push({
      id: newId('tle'),
      at,
      type: 'first_response',
      actorId: user.id,
      actorName: user.name,
      text: 'First public response sent.',
    });
  }

  if (!isStaffMessage) {
    if (ticket.status === 'pending_customer') {
      setTicketStatus(state, ticket, 'open', { actor: user, note: 'Customer replied.', now });
    } else if (ticket.status === 'resolved' || ticket.status === 'closed') {
      ticket.resolvedAt = null;
      ticket.closedAt = null;
      setTicketStatus(state, ticket, 'open', { actor: user, note: 'Reopened by customer reply.', now });
    }
    emitEvent(state, 'ticket.customer_replied', ticket.id, { ref: ticketRef(ticket) });
  } else {
    emitEvent(state, visibility === 'internal' ? 'ticket.note_added' : 'ticket.replied', ticket.id, {
      ref: ticketRef(ticket),
      visibility,
    });
  }

  ticket.updatedAt = at;
  audit(state, {
    actorId: user.id,
    action: visibility === 'internal' ? 'ticket.internal_note' : 'ticket.replied',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { messageId: message.id, attachments: attachments.length },
  });

  return serializeMessage(state, message, { user });
}

export function resolveTicket(state, ticket, input, { user, now = new Date() }) {
  if (!isStaff(user)) throw forbidden('Only support staff can resolve tickets.');
  if (ticket.status === 'closed') throw conflict('ticket_closed', 'Ticket is already closed.');
  const resolutionType = oneOf(input.resolutionType, RESOLUTION_TYPE_KEYS, {
    field: 'Resolution type',
    fallback: 'solved',
  });
  const note = text(input.note, { field: 'Resolution note', max: 2_000 });
  ticket.resolution = {
    type: resolutionType,
    note,
    byId: user.id,
    at: now.toISOString(),
  };
  const entries = setTicketStatus(state, ticket, 'resolved', {
    actor: user,
    note: note || 'Resolved.',
    now,
  });
  emitEvent(state, 'ticket.resolved', ticket.id, {
    ref: ticketRef(ticket),
    resolutionType,
  });
  return entries;
}

export function recordSatisfaction(state, ticket, input, { user, now = new Date() }) {
  assertTicketAccess(user, ticket);
  if (isStaff(user)) throw forbidden('Satisfaction is recorded by the requester.');
  if (!['resolved', 'closed'].includes(ticket.status)) {
    throw conflict('not_resolved', 'You can rate a ticket after it is resolved.');
  }
  if (ticket.satisfaction) throw conflict('already_rated', 'This ticket already has a rating.');
  const score = Number(input.score);
  if (!Number.isInteger(score) || score < 1 || score > 5) {
    throw badRequest('invalid_score', 'Score must be an integer from 1 to 5.');
  }
  const comment = text(input.comment, { field: 'Comment', max: 1_000 });
  ticket.satisfaction = { score, comment, at: now.toISOString(), byId: user.id };
  ticket.updatedAt = now.toISOString();
  audit(state, {
    actorId: user.id,
    action: 'ticket.satisfaction',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { score },
  });
  emitEvent(state, 'ticket.satisfaction', ticket.id, { ref: ticketRef(ticket), score });
  return ticket.satisfaction;
}

export function escalateTicket(state, ticket, { user, now = new Date(), reason = '' }) {
  if (!isStaff(user)) throw forbidden('Only support staff can escalate tickets.');
  const order = ['low', 'normal', 'high', 'urgent'];
  const index = order.indexOf(ticket.priority);
  if (index < 0 || index >= order.length - 1) {
    throw conflict('already_highest', 'Ticket is already at the highest priority.');
  }
  const from = ticket.priority;
  ticket.priority = order[index + 1];
  ticket.updatedAt = now.toISOString();
  ticket.timeline = ticket.timeline || [];
  ticket.timeline.push({
    id: newId('tle'),
    at: now.toISOString(),
    type: 'escalated',
    actorId: user.id,
    actorName: user.name,
    text: `Priority raised from ${from} to ${ticket.priority}.${reason ? ` ${reason}` : ''}`,
  });
  audit(state, {
    actorId: user.id,
    action: 'ticket.escalated',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { from, to: ticket.priority, reason },
  });
  emitEvent(state, 'ticket.escalated', ticket.id, { ref: ticketRef(ticket), from, to: ticket.priority });
  return ticket;
}

export function mergeTickets(state, source, target, { user, now = new Date() }) {
  if (!isStaff(user)) throw forbidden('Only support staff can merge tickets.');
  if (source.id === target.id) throw badRequest('invalid_merge', 'A ticket cannot be merged into itself.');
  if (source.mergedInto || target.mergedInto) {
    throw conflict('ticket_merged', 'One of the tickets is already merged.');
  }
  const at = now.toISOString();
  for (const message of state.messages) {
    if (message.ticketId === source.id) {
      message.ticketId = target.id;
      message.mergedFrom = source.id;
    }
  }
  for (const attachment of state.attachments) {
    if (attachment.ticketId === source.id) attachment.ticketId = target.id;
  }
  source.mergedInto = target.id;
  source.timeline = source.timeline || [];
  source.timeline.push({
    id: newId('tle'),
    at,
    type: 'merged',
    actorId: user.id,
    actorName: user.name,
    text: `Merged into ${ticketRef(target)}.`,
  });
  setTicketStatus(state, source, 'closed', { actor: user, note: `Merged into ${ticketRef(target)}.`, now });
  target.timeline = target.timeline || [];
  target.timeline.push({
    id: newId('tle'),
    at,
    type: 'merged',
    actorId: user.id,
    actorName: user.name,
    text: `Received messages from ${ticketRef(source)}.`,
  });
  audit(state, {
    actorId: user.id,
    action: 'ticket.merged',
    objectType: 'ticket',
    objectId: source.id,
    detail: { into: target.id },
  });
  emitEvent(state, 'ticket.merged', target.id, { source: ticketRef(source), target: ticketRef(target) });
  return target;
}

// ---------------------------------------------------------------------------
// Knowledge base
// ---------------------------------------------------------------------------

export function canReadArticle(user, article) {
  if (!article) return false;
  const staff = isStaff(user);
  if (staff) return true;
  if (article.status !== 'published') return false;
  if (article.access === 'public') return true;
  if (article.access === 'customers') return Boolean(user);
  return false;
}

export function articleRef(article) {
  return article.slug || article.id;
}

export function serializeArticle(state, article) {
  const author = article.authorId ? findUser(state, article.authorId) : null;
  const category = article.categoryId
    ? state.categories.find((candidate) => candidate.id === article.categoryId)
    : null;
  return {
    id: article.id,
    slug: article.slug,
    title: article.title,
    body: article.body,
    excerpt: markdownExcerpt(article.body, 180),
    categoryId: article.categoryId || null,
    categoryName: category?.name || 'Uncategorized',
    access: article.access,
    status: article.status,
    pinned: Boolean(article.pinned),
    weight: article.weight || 0,
    views: article.views || 0,
    helpfulYes: article.helpfulYes || 0,
    helpfulNo: article.helpfulNo || 0,
    author: author ? { id: author.id, name: author.name } : null,
    createdAt: article.createdAt,
    updatedAt: article.updatedAt,
  };
}

const STOPWORDS = new Set([
  'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'can', 'do', 'does', 'for', 'from', 'how',
  'i', 'in', 'is', 'it', 'my', 'of', 'on', 'or', 'our', 'the', 'to', 'we', 'what', 'when',
  'where', 'which', 'who', 'why', 'with', 'you', 'your', 'not', 'no', 'yes',
]);

function tokens(input) {
  return String(input || '')
    .toLowerCase()
    .split(/[^\p{L}\p{N}]+/u)
    .filter((token) => token.length > 1 && !STOPWORDS.has(token));
}

/** Token-overlap scoring; intentionally dependency-free and predictable. */
export function searchArticles(state, query, { user = null, limit = 8, categoryId = null } = {}) {
  const terms = tokens(query);
  const candidates = state.articles.filter(
    (article) =>
      canReadArticle(user, article) &&
      (!categoryId || article.categoryId === categoryId) &&
      article.status !== 'archived',
  );
  if (!terms.length) {
    return candidates
      .sort((a, b) => Number(b.pinned) - Number(a.pinned) || (b.views || 0) - (a.views || 0))
      .slice(0, limit)
      .map((article) => serializeArticle(state, article));
  }
  const scored = [];
  for (const article of candidates) {
    const title = tokens(article.title);
    const body = tokens(article.body);
    const category = state.categories.find((candidate) => candidate.id === article.categoryId);
    const categoryTerms = tokens(category?.name || '');
    let score = 0;
    for (const term of terms) {
      if (title.some((token) => token === term)) score += 6;
      else if (title.some((token) => token.startsWith(term))) score += 3;
      if (body.includes(term)) score += 1;
      if (categoryTerms.includes(term)) score += 2;
    }
    if (score > 0) scored.push({ article, score });
  }
  return scored
    .sort((a, b) => b.score - a.score || (b.article.views || 0) - (a.article.views || 0))
    .slice(0, limit)
    .map(({ article }) => serializeArticle(state, article));
}

export function slugForArticle(state, title, currentId = null) {
  const base = slugify(title, 'article');
  let candidate = base;
  let suffix = 2;
  while (state.articles.some((article) => article.slug === candidate && article.id !== currentId)) {
    candidate = `${base}-${suffix}`;
    suffix += 1;
  }
  return candidate;
}

export function validateArticleInput(input, state, { current = null, user }) {
  const title = text(input.title, { field: 'Title', min: 3, max: 160, required: true });
  const body = text(input.body, { field: 'Body', min: 10, max: 100_000, required: true });
  const access = oneOf(input.access, ['public', 'customers', 'private'], {
    field: 'Access',
    fallback: 'public',
  });
  const status = oneOf(input.status, ARTICLE_STATUS, { field: 'Status', fallback: 'draft' });
  if (status === 'published' && !isStaff(user)) throw forbidden('Only support staff can publish articles.');
  if (status === 'archived' && user?.role !== 'admin') {
    throw forbidden('Only administrators can archive articles.');
  }
  const categoryId = input.categoryId ? String(input.categoryId) : null;
  if (categoryId && !state.categories.some((category) => category.id === categoryId)) {
    throw badRequest('invalid_category', 'Knowledge-base category does not exist.');
  }
  return {
    title,
    body,
    access,
    status,
    categoryId,
    pinned: Boolean(input.pinned),
    weight: Number.isFinite(Number(input.weight)) ? Math.round(Number(input.weight)) : 0,
    slug: current && current.slug ? current.slug : slugForArticle(state, title, current?.id),
  };
}

// ---------------------------------------------------------------------------
// Template variables for saved replies
// ---------------------------------------------------------------------------

export function renderTemplate(body, { ticket, user, agent }) {
  const requester = ticket?.requesterName || '';
  const firstName = requester.split(' ')[0] || requester;
  const values = {
    'ticket.ref': ticket ? ticketRef(ticket) : '',
    'ticket.subject': ticket?.subject || '',
    'ticket.status': ticket?.status || '',
    'requester.name': requester,
    'requester.first_name': firstName,
    'requester.email': ticket?.requesterEmail || '',
    'agent.name': agent?.name || '',
    'agent.first_name': (agent?.name || '').split(' ')[0] || '',
    'user.name': user?.name || '',
  };
  return String(body || '').replace(/\{\{\s*([a-z_.]+)\s*\}\}/gi, (match, key) => {
    return Object.hasOwn(values, key) ? values[key] : match;
  });
}

export function slaRank(state) {
  return SLA_STATE_RANK;
}

export { STATUSES, worstSlaState, toDate };
