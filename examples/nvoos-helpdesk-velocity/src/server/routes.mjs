// SPDX-License-Identifier: MIT
/**
 * @fileoverview Core API routes: bootstrap/auth, meta, tickets, messages, uploads, and the
 * public knowledge-base read surface.
 *
 * Success responses are `{ data }`. Failures throw ApiError and are rendered
 * as `{ error: { code, message, details? } }` by the HTTP shell.
 */

import { readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { createHash, randomUUID } from 'node:crypto';
import {
  assertTicketAccess,
  audit,
  canReadArticle,
  createTicket,
  emitEvent,
  findTicket,
  findUser,
  isStaff,
  mergeTickets,
  policyForTicket,
  recordSatisfaction,
  escalateTicket,
  resolveTicket,
  searchArticles,
  serializeArticle,
  serializeTicket,
  serializeTicketDetail,
  setTicketStatus,
  addMessage,
  text,
  validateArticleInput,
  oneOf,
} from './domain.mjs';
import {
  CATEGORY_KEYS,
  CHANNELS,
  PRIORITIES,
  PRIORITY_KEYS,
  RESOLUTION_TYPES,
  SLA_STATE_RANK,
  STATUSES,
  STATUS_KEYS,
} from './constants.mjs';
import {
  ApiError,
  badRequest,
  conflict,
  csvCell,
  forbidden,
  newId,
  notFound,
  nowIso,
  unauthorized,
} from './util.mjs';
import {
  createSession,
  findUserByEmail,
  hashPassword,
  normalizeEmail,
  passwordProblem,
  publicUser,
  readSession,
  requireRole,
  rotateCsrf,
  sessionCookiesCleared,
  verifyPassword,
} from './auth.mjs';
import { addBusinessMinutes, createSlaState } from './sla.mjs';
import { suggestDraft } from './ai.mjs';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function requireAuth(ctx) {
  if (!ctx.user) throw unauthorized();
  return ctx.user;
}

function requireStaff(ctx) {
  requireAuth(ctx);
  if (!isStaff(ctx.user)) throw forbidden('Support staff only.');
  return ctx.user;
}

function requireAdmin(ctx) {
  requireRole(ctx.user, 'admin');
  return ctx.user;
}

function pageParams(url, defaultLimit = 25) {
  const page = Math.max(1, Number.parseInt(url.searchParams.get('page') || '1', 10) || 1);
  const limitRaw = Number.parseInt(url.searchParams.get('limit') || String(defaultLimit), 10) || defaultLimit;
  const limit = Math.min(100, Math.max(1, limitRaw));
  return { page, limit };
}

function listParam(url, key) {
  const values = url.searchParams.getAll(key).flatMap((value) => value.split(','));
  return values.map((value) => value.trim()).filter(Boolean);
}

function accessibleTickets(state, user) {
  if (isStaff(user)) return state.tickets;
  return state.tickets.filter((ticket) => {
    if (ticket.requesterId === user.id) return true;
    return normalizeEmail(ticket.requesterEmail) === normalizeEmail(user.email);
  });
}

function resolveView(state, user, viewParam) {
  if (!viewParam) return {};
  if (viewParam === 'my_open') {
    return { assignee: 'me', status: ['new', 'open', 'pending_customer', 'pending_third_party'] };
  }
  if (viewParam === 'all_open') {
    return { status: ['new', 'open', 'pending_customer', 'pending_third_party'] };
  }
  if (viewParam === 'unassigned') {
    return { assignee: 'unassigned', status: ['new', 'open', 'pending_customer', 'pending_third_party'] };
  }
  const view =
    state.views.find((candidate) => candidate.id === viewParam) ||
    state.views.find((candidate) => candidate.name.toLowerCase() === String(viewParam).toLowerCase());
  if (!view) return {};
  if (view.ownerId && view.ownerId !== user.id && !view.shared) return {};
  return view.filters || {};
}

function statusFilterFrom(filters) {
  if (!filters.status || filters.status === 'all') return null;
  const list = Array.isArray(filters.status) ? filters.status : [filters.status];
  return list.filter((status) => STATUS_KEYS.includes(status));
}


/**
 * GET /tickets
 * Filters: view, status, priority, assignee, team, sla, tag, q, requester,
 * sort, page, limit.
 */
function listTickets(ctx) {
  const user = requireAuth(ctx);
  const { store, url } = ctx;
  const state = store.state;
  const now = ctx.now();
  const viewFilters = resolveView(state, user, url.searchParams.get('view'));
  const filters = { ...viewFilters };
  const statusParam = listParam(url, 'status');
  if (statusParam.length) filters.status = statusParam;
  const priorityParam = listParam(url, 'priority');
  if (priorityParam.length) filters.priority = priorityParam;
  const assigneeParam = url.searchParams.get('assignee');
  if (assigneeParam) filters.assignee = assigneeParam;
  const teamParam = url.searchParams.get('team');
  if (teamParam) filters.team = teamParam;
  const slaParam = listParam(url, 'sla');
  if (slaParam.length) filters.sla = slaParam;
  const tagParam = url.searchParams.get('tag');
  if (tagParam) filters.tag = tagParam;
  const q = (url.searchParams.get('q') || '').trim().toLowerCase();
  const requester = url.searchParams.get('requester');
  const sort = url.searchParams.get('sort') || 'updated';
  const { page, limit } = pageParams(url);

  let tickets = accessibleTickets(state, user);

  if (isStaff(user) && requester) {
    tickets = tickets.filter(
      (ticket) =>
        ticket.requesterId === requester ||
        normalizeEmail(ticket.requesterEmail) === normalizeEmail(requester),
    );
  }

  const statusList = statusFilterFrom(filters);
  if (statusList) {
    if (!statusList.length) throw badRequest('invalid_status', 'No valid status filter supplied.');
    tickets = tickets.filter((ticket) => statusList.includes(ticket.status));
  }

  if (filters.priority) {
    const list = Array.isArray(filters.priority) ? filters.priority : [filters.priority];
    const invalid = list.filter((priority) => !PRIORITY_KEYS.includes(priority));
    if (invalid.length) throw badRequest('invalid_priority', 'Unsupported priority filter.');
    tickets = tickets.filter((ticket) => list.includes(ticket.priority));
  }

  if (filters.assignee) {
    if (filters.assignee === 'me') tickets = tickets.filter((ticket) => ticket.assigneeId === user.id);
    else if (filters.assignee === 'unassigned') tickets = tickets.filter((ticket) => !ticket.assigneeId);
    else tickets = tickets.filter((ticket) => ticket.assigneeId === filters.assignee);
  }

  if (filters.team) {
    tickets = tickets.filter((ticket) => ticket.teamId === filters.team);
  }

  if (filters.tag) {
    const tag = String(filters.tag).toLowerCase();
    tickets = tickets.filter((ticket) => (ticket.tags || []).some((candidate) => candidate.toLowerCase() === tag));
  }

  if (q) {
    tickets = tickets.filter((ticket) => {
      const haystack = [
        ticket.subject,
        ticket.description,
        ticket.requesterName,
        ticket.requesterEmail,
        `T-${ticket.number}`,
        ...(ticket.tags || []),
      ]
        .join(' ')
        .toLowerCase();
      return haystack.includes(q);
    });
  }

  let computed = tickets.map((ticket) => ({
    ticket,
    sla: ticket.sla ? ctx.evaluateSla(ticket) : null,
  }));

  if (filters.sla && filters.sla.length) {
    const allowed = filters.sla.filter((value) => Object.hasOwn(SLA_STATE_RANK, value));
    if (!allowed.length) throw badRequest('invalid_sla', 'Unsupported SLA filter.');
    computed = computed.filter((entry) => entry.sla && allowed.includes(entry.sla.state));
  }

  const priorityOrder = Object.fromEntries(PRIORITIES.map((priority) => [priority.key, priority.order]));
  computed.sort((a, b) => {
    if (sort === 'priority') {
      return (
        (priorityOrder[a.ticket.priority] ?? 9) - (priorityOrder[b.ticket.priority] ?? 9) ||
        Date.parse(b.ticket.updatedAt) - Date.parse(a.ticket.updatedAt)
      );
    }
    if (sort === 'sla') {
      const rankA = a.sla ? SLA_STATE_RANK[a.sla.state] : -1;
      const rankB = b.sla ? SLA_STATE_RANK[b.sla.state] : -1;
      return rankB - rankA || Date.parse(b.ticket.updatedAt) - Date.parse(a.ticket.updatedAt);
    }
    if (sort === 'oldest') return Date.parse(a.ticket.createdAt) - Date.parse(b.ticket.createdAt);
    return Date.parse(b.ticket.updatedAt) - Date.parse(a.ticket.updatedAt);
  });

  const total = computed.length;
  const start = (page - 1) * limit;
  const slice = computed.slice(start, start + limit);

  const statusCounts = Object.fromEntries(STATUS_KEYS.map((status) => [status, 0]));
  for (const ticket of accessibleTickets(state, user)) {
    if (ticket.status in statusCounts) statusCounts[ticket.status] += 1;
  }

  return {
    data: {
      tickets: slice.map(({ ticket }) => serializeTicket(state, ticket, { user })),
      total,
      page,
      limit,
      counts: statusCounts,
      sort,
    },
  };
}

function ticketPayload(ctx, reference) {
  const state = ctx.store.state;
  const ticket = findTicket(state, reference);
  assertTicketAccess(ctx.user, ticket);
  return serializeTicketDetail(state, ticket, { user: ctx.user });
}

// ---------------------------------------------------------------------------
// Auth handlers
// ---------------------------------------------------------------------------

function preauthCsrf(ctx) {
  const cookies = ctx.cookies();
  const existing = cookies[ctx.config.session.csrfCookie];
  if (existing) return existing;
  const token = randomUUID().replaceAll('-', '');
  ctx.setPreauthCsrf(token);
  return token;
}

function bootstrap(ctx) {
  const state = ctx.store.state;
  const removed = ctx.pruneSessions();
  const resolved = readSession(state, ctx.req, ctx.config);
  const needsSetup = state.users.length === 0;

  if (resolved) {
    // Return the existing session anti-forgery token so other open tabs keep
    // working. Rotate only if an older session record lacks one.
    let csrfToken = resolved.session.csrf;
    let cookies = [];
    if (!csrfToken) {
      const rotated = rotateCsrf(state, resolved.session, ctx.config, ctx.requestSecure);
      csrfToken = rotated.csrfToken;
      cookies = rotated.cookies;
      ctx.store.mutate(() => {});
    }
    const payload = {
      needsSetup,
      demoMode: ctx.config.demo,
      workspaceName: state.meta.workspaceName || 'NV oOS Helpdesk',
      user: publicUser(resolved.user),
      csrfToken,
      version: ctx.config.version,
      aiEnabled: ctx.config.ai.enabled,
      retentionDays: ctx.config.retentionDays,
    };
    return { data: payload, cookies };
  }

  if (removed) ctx.store.mutate(() => {});
  const csrfToken = preauthCsrf(ctx);
  return {
    data: {
      needsSetup,
      demoMode: ctx.config.demo,
      workspaceName: state.meta.workspaceName || 'NV oOS Helpdesk',
      user: null,
      csrfToken,
      version: ctx.config.version,
      aiEnabled: ctx.config.ai.enabled,
      retentionDays: ctx.config.retentionDays,
    },
  };
}

function setup(ctx) {
  const state = ctx.store.state;
  if (state.users.length > 0) throw conflict('already_setup', 'This workspace is already set up.');
  const body = ctx.body;
  const name = text(body.name, { field: 'Name', min: 2, max: 120, required: true });
  const email = normalizeEmail(text(body.email, { field: 'Email', min: 3, max: 200, required: true }));
  if (!EMAIL_RE.test(email)) throw badRequest('invalid_email', 'Enter a valid email address.');
  const problem = passwordProblem(body.password, email);
  if (problem) throw badRequest('weak_password', problem);
  const workspaceName = text(body.workspaceName, { field: 'Workspace name', max: 80 }) || 'NV oOS Helpdesk';

  const user = {
    id: newId('usr'),
    name,
    email,
    role: 'admin',
    title: 'Workspace admin',
    teamIds: [],
    active: true,
    passwordHash: hashPassword(body.password),
    createdAt: nowIso(),
  };
  const team = {
    id: newId('team'),
    name: 'Support',
    description: 'Default support team',
    memberIds: [user.id],
    assignmentCursor: 0,
  };
  user.teamIds = [team.id];
  const category = {
    id: newId('cat'),
    name: 'General',
    slug: 'general',
    description: 'General help articles',
    pinned: true,
    order: 10,
  };

  ctx.store.mutate((draft) => {
    draft.users.push(user);
    draft.teams.push(team);
    draft.categories.push(category);
    draft.meta.workspaceName = workspaceName;
    draft.meta.bootstrapped = true;
  });

  audit(state, {
    actorId: user.id,
    action: 'workspace.setup',
    objectType: 'workspace',
    objectId: null,
    detail: { workspaceName },
    ip: ctx.ip,
  });

  const session = createSession(state, user, {
    config: ctx.config,
    ip: ctx.ip,
    userAgent: ctx.req.headers['user-agent'],
    requestSecure: ctx.requestSecure,
  });
  ctx.store.mutate(() => {});
  return {
    data: {
      user: publicUser(user),
      csrfToken: session.csrfToken,
      workspaceName,
      needsSetup: false,
    },
    cookies: session.cookies,
  };
}

function login(ctx) {
  const state = ctx.store.state;
  ctx.pruneSessions();
  const email = normalizeEmail(ctx.body.email);
  const password = String(ctx.body.password || '');
  const rateIp = ctx.rate(`login:ip:${ctx.ip}`, 30, 15 * 60_000);
  if (!rateIp.allowed) throw new ApiError(429, 'rate_limited', 'Too many sign-in attempts. Try again later.');
  const rateEmail = ctx.rate(`login:account:${email}`, 8, 15 * 60_000);
  if (!rateEmail.allowed) throw new ApiError(429, 'rate_limited', 'Too many sign-in attempts. Try again later.');

  const user = findUserByEmail(state, email);
  const ok = user && user.active !== false && verifyPassword(password, user.passwordHash);
  if (!ok) {
    audit(state, {
      actorId: user?.id || null,
      action: 'auth.login_failed',
      objectType: 'user',
      objectId: user?.id || null,
      detail: { email },
      ip: ctx.ip,
    });
    ctx.store.mutate(() => {});
    throw unauthorized('Invalid email or password.');
  }

  const session = createSession(state, user, {
    config: ctx.config,
    ip: ctx.ip,
    userAgent: ctx.req.headers['user-agent'],
    requestSecure: ctx.requestSecure,
  });
  audit(state, {
    actorId: user.id,
    action: 'auth.login',
    objectType: 'user',
    objectId: user.id,
    detail: null,
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return {
    data: { user: publicUser(user), csrfToken: session.csrfToken },
    cookies: session.cookies,
  };
}

function logout(ctx) {
  const resolved = ctx.resolved;
  if (resolved) {
    ctx.store.mutate((state) => {
      state.sessions = state.sessions.filter((session) => session.id !== resolved.session.id);
    });
    audit(ctx.store.state, {
      actorId: resolved.user.id,
      action: 'auth.logout',
      objectType: 'user',
      objectId: resolved.user.id,
      detail: null,
      ip: ctx.ip,
    });
    ctx.store.mutate(() => {});
  }
  return { data: { ok: true }, cookies: sessionCookiesCleared(ctx.config, ctx.requestSecure) };
}

function me(ctx) {
  const user = requireAuth(ctx);
  return {
    data: {
      user: publicUser(user),
      capabilities: capabilitiesFor(user),
      aiEnabled: ctx.config.ai.enabled,
    },
  };
}

function capabilitiesFor(user) {
  return {
    staff: isStaff(user),
    admin: user.role === 'admin',
    manageSettings: user.role === 'admin',
    exportData: user.role === 'admin',
    writeKb: isStaff(user),
    internalNotes: isStaff(user),
    changeTicket: isStaff(user),
    aiDraft: isStaff(user),
  };
}

function meta(ctx) {
  const state = ctx.store.state;
  const user = requireAuth(ctx);
  return {
    data: {
      version: ctx.config.version,
      demoMode: ctx.config.demo,
      workspaceName: state.meta.workspaceName || 'NV oOS Helpdesk',
      user: publicUser(user),
      capabilities: capabilitiesFor(user),
      aiEnabled: ctx.config.ai.enabled,
      retentionDays: ctx.config.retentionDays,
      enums: {
        statuses: STATUSES,
        priorities: PRIORITIES,
        categories: CATEGORY_KEYS,
        channels: CHANNELS,
        resolutionTypes: RESOLUTION_TYPES,
      },
      teams: isStaff(user) ? state.teams.map((team) => ({ id: team.id, name: team.name })) : [],
      agents: isStaff(user)
        ? state.users
            .filter((candidate) => candidate.role !== 'customer' && candidate.active !== false)
            .map((candidate) => ({ id: candidate.id, name: candidate.name, role: candidate.role }))
        : [],
    },
  };
}

// ---------------------------------------------------------------------------
// Ticket handlers
// ---------------------------------------------------------------------------

function createTicketHandler(ctx) {
  const user = requireAuth(ctx);
  const { ticket } = createTicket(ctx.store.state, ctx.body, { user });
  ctx.store.mutate(() => {});
  return { status: 201, data: serializeTicketDetail(ctx.store.state, ticket, { user }) };
}

function getTicket(ctx) {
  requireAuth(ctx);
  return { data: ticketPayload(ctx, ctx.params[0]) };
}

function patchTicket(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const ticket = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, ticket);
  const body = ctx.body;
  const changes = [];
  let slaChanged = false;

  if (body.subject !== undefined) {
    const subject = text(body.subject, { field: 'Subject', min: 3, max: 200, required: true });
    if (subject !== ticket.subject) {
      changes.push(`Subject changed to “${subject}”.`);
      ticket.subject = subject;
    }
  }
  if (body.category !== undefined) {
    ticket.category = oneOf(body.category, CATEGORY_KEYS, { field: 'Category' });
    changes.push(`Category set to ${ticket.category}.`);
  }
  if (body.priority !== undefined) {
    const priority = oneOf(body.priority, PRIORITY_KEYS, { field: 'Priority' });
    if (priority !== ticket.priority) {
      const from = ticket.priority;
      ticket.priority = priority;
      const policy = policyForTicket(state, ticket);
      const refreshed = createSlaState(policy, priority, ticket.createdAt);
      refreshed.pausedMinutes = ticket.sla?.pausedMinutes || 0;
      if (refreshed.pausedMinutes) {
        // Preserve prior pause extensions.
        const calendar = {
          timezone: policy.timezone,
          workdays: policy.workdays,
          start: policy.start,
          end: policy.end,
          break: policy.break,
          holidays: policy.holidays,
        };
        refreshed.responseDueAt = addBusinessMinutes(
          refreshed.responseDueAt,
          refreshed.pausedMinutes,
          calendar,
        ).toISOString();
        refreshed.resolutionDueAt = addBusinessMinutes(
          refreshed.resolutionDueAt,
          refreshed.pausedMinutes,
          calendar,
        ).toISOString();
      }
      refreshed.pausedAt = ticket.sla?.pausedAt || null;
      ticket.sla = refreshed;
      slaChanged = true;
      changes.push(`Priority changed from ${from} to ${priority}; SLA recalculated.`);
    }
  }
  if (body.tags !== undefined) {
    ticket.tags = stringList(body.tags, { field: 'tags', max: 12 });
    changes.push('Tags updated.');
  }
  if (body.assigneeId !== undefined) {
    const assigneeId = body.assigneeId ? String(body.assigneeId) : null;
    if (assigneeId) {
      const assignee = findUser(state, assigneeId);
      if (!assignee || assignee.role === 'customer' || assignee.active === false) {
        throw badRequest('invalid_assignee', 'Choose an active support agent.');
      }
      ticket.assigneeId = assignee.id;
      changes.push(`Assigned to ${assignee.name}.`);
    } else {
      ticket.assigneeId = null;
      changes.push('Unassigned.');
    }
  }
  if (body.teamId !== undefined) {
    const teamId = body.teamId ? String(body.teamId) : null;
    if (teamId) {
      const team = state.teams.find((candidate) => candidate.id === teamId);
      if (!team) throw badRequest('invalid_team', 'Team does not exist.');
      ticket.teamId = team.id;
      changes.push(`Team set to ${team.name}.`);
    } else {
      ticket.teamId = null;
      changes.push('Team cleared.');
    }
  }

  let statusChanged = false;
  if (body.status !== undefined && body.status !== ticket.status) {
    oneOf(body.status, STATUS_KEYS, { field: 'Status' });
    setTicketStatus(state, ticket, body.status, {
      actor: user,
      note: text(body.statusNote, { field: 'Status note', max: 500 }),
    });
    statusChanged = true;
  }

  ticket.updatedAt = nowIso();
  ticket.timeline = ticket.timeline || [];
  if (changes.length) {
    ticket.timeline.push({
      id: newId('tle'),
      at: ticket.updatedAt,
      type: 'updated',
      actorId: user.id,
      actorName: user.name,
      text: changes.join(' '),
    });
  }
  audit(state, {
    actorId: user.id,
    action: 'ticket.updated',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { fields: Object.keys(body), slaChanged, statusChanged },
  });
  emitEvent(state, 'ticket.updated', ticket.id, { ref: `T-${ticket.number}`, fields: Object.keys(body) });
  ctx.store.mutate(() => {});
  return { data: serializeTicketDetail(state, ticket, { user }) };
}

function messageHandler(ctx) {
  const user = requireAuth(ctx);
  const state = ctx.store.state;
  const ticket = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, ticket);
  const message = addMessage(state, ticket, ctx.body, { user });
  ctx.store.mutate(() => {});
  return { status: 201, data: message };
}

function resolveHandler(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const ticket = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, ticket);
  resolveTicket(state, ticket, ctx.body, { user });
  ctx.store.mutate(() => {});
  return { data: serializeTicketDetail(state, ticket, { user }) };
}

function reopenHandler(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const ticket = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, ticket);
  if (!ticket.resolution && ticket.status !== 'resolved' && ticket.status !== 'closed') {
    throw conflict('not_resolved', 'Only resolved or closed tickets can be reopened.');
  }
  ticket.resolution = null;
  setTicketStatus(state, ticket, 'open', {
    actor: user,
    note: text(ctx.body.note, { field: 'Note', max: 500 }) || 'Reopened by support.',
  });
  ctx.store.mutate(() => {});
  return { data: serializeTicketDetail(state, ticket, { user }) };
}

function escalateHandler(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const ticket = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, ticket);
  escalateTicket(state, ticket, {
    user,
    reason: text(ctx.body.reason, { field: 'Reason', max: 500 }),
  });
  ctx.store.mutate(() => {});
  return { data: serializeTicketDetail(state, ticket, { user }) };
}

function mergeHandler(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const source = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, source);
  const target = findTicket(state, ctx.body.target);
  if (!target) throw badRequest('invalid_target', 'Target ticket was not found.');
  assertTicketAccess(user, target);
  mergeTickets(state, source, target, { user });
  ctx.store.mutate(() => {});
  return { data: serializeTicketDetail(state, target, { user }) };
}

function satisfactionHandler(ctx) {
  const user = requireAuth(ctx);
  const state = ctx.store.state;
  const ticket = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, ticket);
  const satisfaction = recordSatisfaction(state, ticket, ctx.body, { user });
  ctx.store.mutate(() => {});
  return { data: satisfaction };
}

async function aiDraftHandler(ctx) {
  const user = requireStaff(ctx);
  if (!ctx.config.ai.enabled) {
    throw new ApiError(501, 'ai_not_configured', 'AI drafting is not configured for this deployment.');
  }
  const limited = ctx.rate(`ai:${user.id}`, 10, 60_000);
  if (!limited.allowed) throw new ApiError(429, 'rate_limited', 'AI drafting is rate limited. Try again shortly.');
  const state = ctx.store.state;
  const ticket = findTicket(state, ctx.params[0]);
  assertTicketAccess(user, ticket);
  const messages = state.messages
    .filter((message) => message.ticketId === ticket.id && message.visibility === 'public')
    .slice(-12);
  const draft = await suggestDraft({ config: ctx.config, ticket, messages });
  audit(state, {
    actorId: user.id,
    action: 'ticket.ai_draft',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { model: ctx.config.ai.model },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: draft };
}

function bulkHandler(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const ids = Array.isArray(ctx.body.ids) ? ctx.body.ids.slice(0, 100) : [];
  if (!ids.length) throw badRequest('invalid_bulk', 'Select at least one ticket.');
  const action = oneOf(ctx.body.action, ['assign', 'status', 'priority', 'add_tag'], { field: 'Action' });
  const value = ctx.body.value;
  const results = { updated: 0, skipped: 0, errors: [] };

  for (const id of ids) {
    const ticket = findTicket(state, id);
    if (!ticket) {
      results.errors.push({ id, error: 'not_found' });
      continue;
    }
    try {
      if (action === 'assign') {
        if (value === null || value === '' || value === 'unassigned') {
          ticket.assigneeId = null;
        } else {
          const assignee = findUser(state, String(value));
          if (!assignee || assignee.role === 'customer') throw new Error('invalid_assignee');
          ticket.assigneeId = assignee.id;
        }
      } else if (action === 'status') {
        oneOf(value, STATUS_KEYS, { field: 'Status' });
        setTicketStatus(state, ticket, value, { actor: user, note: 'Bulk update.' });
      } else if (action === 'priority') {
        oneOf(value, PRIORITY_KEYS, { field: 'Priority' });
        ticket.priority = value;
      } else if (action === 'add_tag') {
        const tag = String(value || '').trim();
        if (!tag) throw new Error('invalid_tag');
        if (!(ticket.tags || []).some((existing) => existing.toLowerCase() === tag.toLowerCase())) {
          ticket.tags = [...(ticket.tags || []), tag].slice(0, 12);
        }
      }
      ticket.updatedAt = nowIso();
      audit(state, {
        actorId: user.id,
        action: `ticket.bulk_${action}`,
        objectType: 'ticket',
        objectId: ticket.id,
        detail: { value },
      });
      results.updated += 1;
    } catch {
      results.skipped += 1;
    }
  }
  emitEvent(state, 'ticket.bulk_updated', null, { action, updated: results.updated });
  ctx.store.mutate(() => {});
  return { data: results };
}

function exportCsv(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const tickets = state.tickets.slice().sort((a, b) => b.number - a.number);
  const header = [
    'ref',
    'subject',
    'status',
    'priority',
    'category',
    'channel',
    'requester_name',
    'requester_email',
    'assignee',
    'team',
    'created_at',
    'first_response_at',
    'resolved_at',
    'sla_state',
    'sla_response_state',
    'sla_resolution_state',
    'tags',
    'resolution_type',
    'resolution_note',
    'csat_score',
    'csat_comment',
  ];
  const rows = [header.map(csvCell).join(',')];
  for (const ticket of tickets) {
    const sla = ticket.sla ? ctx.evaluateSla(ticket) : null;
    const assignee = ticket.assigneeId ? findUser(state, ticket.assigneeId) : null;
    const team = ticket.teamId ? state.teams.find((candidate) => candidate.id === ticket.teamId) : null;
    rows.push(
      [
        `T-${ticket.number}`,
        ticket.subject,
        ticket.status,
        ticket.priority,
        ticket.category,
        ticket.channel,
        ticket.requesterName,
        ticket.requesterEmail,
        assignee?.name || '',
        team?.name || '',
        ticket.createdAt,
        ticket.firstResponseAt || '',
        ticket.resolvedAt || '',
        sla?.state || '',
        sla?.response.state || '',
        sla?.resolution.state || '',
        (ticket.tags || []).join('; '),
        ticket.resolution?.type || '',
        ticket.resolution?.note || '',
        ticket.satisfaction?.score ?? '',
        ticket.satisfaction?.comment || '',
      ]
        .map(csvCell)
        .join(','),
    );
  }
  audit(state, {
    actorId: user.id,
    action: 'tickets.exported',
    objectType: 'workspace',
    objectId: null,
    detail: { tickets: tickets.length },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  const stamp = new Date().toISOString().slice(0, 10).replaceAll('-', '');
  return {
    raw: `\uFEFF${rows.join('\r\n')}\r\n`,
    contentType: 'text/csv; charset=utf-8',
    headers: { 'Content-Disposition': `attachment; filename="helpdesk-tickets-${stamp}.csv"` },
  };
}

// ---------------------------------------------------------------------------
// Uploads
// ---------------------------------------------------------------------------

const UPLOAD_RULES = [
  { type: 'image/png', ext: '.png', magic: [0x89, 0x50, 0x4e, 0x47] },
  { type: 'image/jpeg', ext: '.jpg', magic: [0xff, 0xd8, 0xff] },
  { type: 'image/gif', ext: '.gif', magic: [0x47, 0x49, 0x46, 0x38] },
  { type: 'application/pdf', ext: '.pdf', magic: [0x25, 0x50, 0x44, 0x46] },
  { type: 'application/zip', ext: '.zip', magic: [0x50, 0x4b, 0x03, 0x04] },
];

function sniffUpload(buffer, declaredType) {
  for (const rule of UPLOAD_RULES) {
    if (rule.magic.every((byte, index) => buffer[index] === byte)) return rule;
  }
  if (declaredType === 'image/webp' && buffer.subarray(0, 4).toString() === 'RIFF' && buffer.subarray(8, 12).toString() === 'WEBP') {
    return { type: 'image/webp', ext: '.webp' };
  }
  if (['text/plain', 'text/csv'].includes(declaredType)) {
    const sample = buffer.subarray(0, 4096);
    if (!sample.includes(0)) return { type: declaredType, ext: declaredType === 'text/csv' ? '.csv' : '.txt' };
  }
  return null;
}

async function uploadHandler(ctx) {
  const user = requireAuth(ctx);
  const limited = ctx.rate(`upload:${user.id}`, 20, 60_000);
  if (!limited.allowed) throw new ApiError(429, 'rate_limited', 'Upload limit reached. Try again shortly.');
  const state = ctx.store.state;
  const ticketId = String(ctx.body.ticketId || '');
  const ticket = findTicket(state, ticketId);
  if (!ticket) throw badRequest('invalid_ticket', 'Upload must target a ticket.');
  assertTicketAccess(user, ticket);

  const filename = text(ctx.body.filename, { field: 'Filename', min: 1, max: 200, required: true });
  const declaredType = String(ctx.body.contentType || 'application/octet-stream');
  const encoded = String(ctx.body.dataBase64 || '');
  if (!encoded) throw badRequest('invalid_upload', 'File data is required.');
  let buffer;
  try {
    buffer = Buffer.from(encoded, 'base64');
  } catch {
    throw badRequest('invalid_upload', 'File data is not valid base64.');
  }
  if (buffer.length === 0) throw badRequest('invalid_upload', 'File is empty.');
  if (buffer.length > ctx.config.limits.uploadBytes) {
    throw new ApiError(413, 'payload_too_large', 'Attachment exceeds the 5 MB limit.');
  }
  const rule = sniffUpload(buffer, declaredType);
  if (!rule) {
    throw badRequest('unsupported_file', 'Allowed attachments: PNG, JPEG, GIF, WebP, PDF, ZIP, TXT and CSV.');
  }

  const id = newId('att');
  const storedName = `${id}${rule.ext}`;
  const absolute = join(ctx.store.uploadsDir, storedName);
  await writeFile(absolute, buffer, { mode: 0o600 });

  const attachment = {
    id,
    ticketId: ticket.id,
    messageId: null,
    filename: filename.replace(/[\\/:*?"<>|]/g, '_'),
    contentType: rule.type,
    size: buffer.length,
    sha256: createHash('sha256').update(buffer).digest('hex'),
    storedName,
    uploadedBy: user.id,
    createdAt: nowIso(),
  };
  state.attachments.push(attachment);

  if (ctx.body.linkTo === 'description') {
    const first = state.messages.find((message) => message.ticketId === ticket.id);
    if (first) {
      first.attachments = [...(first.attachments || []), attachment.id];
      attachment.messageId = first.id;
    }
  }

  audit(state, {
    actorId: user.id,
    action: 'attachment.uploaded',
    objectType: 'ticket',
    objectId: ticket.id,
    detail: { attachmentId: id, size: buffer.length, type: rule.type },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return {
    status: 201,
    data: { id, filename: attachment.filename, contentType: rule.type, size: buffer.length },
  };
}

async function downloadUpload(ctx) {
  const user = requireAuth(ctx);
  const state = ctx.store.state;
  const attachment = state.attachments.find((candidate) => candidate.id === ctx.params[0]);
  if (!attachment) throw notFound('Attachment not found.');
  const ticket = findTicket(state, attachment.ticketId);
  if (!ticket) throw notFound('Attachment not found.');
  assertTicketAccess(user, ticket);
  if (attachment.messageId) {
    const message = state.messages.find((candidate) => candidate.id === attachment.messageId);
    if (message?.visibility === 'internal' && !isStaff(user)) {
      throw notFound('Attachment not found.');
    }
  }
  const absolute = join(ctx.store.uploadsDir, attachment.storedName);
  let buffer;
  try {
    buffer = await readFile(absolute);
  } catch {
    throw notFound('Attachment file is missing.');
  }
  return {
    raw: buffer,
    contentType: attachment.contentType,
    headers: {
      'Content-Disposition': `attachment; filename="${encodeURIComponent(attachment.filename)}"`,
      'Cache-Control': 'private, no-store',
      'X-Content-Type-Options': 'nosniff',
    },
  };
}

// ---------------------------------------------------------------------------
// Knowledge base (read + write)
// ---------------------------------------------------------------------------

function kbCategories(ctx) {
  const state = ctx.store.state;
  const user = ctx.user;
  const categories = state.categories
    .slice()
    .sort((a, b) => (a.order || 0) - (b.order || 0))
    .map((category) => {
      const articles = state.articles.filter(
        (article) => article.categoryId === category.id && canReadArticle(user, article),
      );
      return {
        id: category.id,
        name: category.name,
        slug: category.slug,
        description: category.description || '',
        pinned: Boolean(category.pinned),
        order: category.order || 0,
        articleCount: articles.length,
      };
    });
  return { data: { categories } };
}

function kbArticles(ctx) {
  const state = ctx.store.state;
  const user = ctx.user;
  const q = ctx.url.searchParams.get('q') || '';
  const categoryId = ctx.url.searchParams.get('category') || null;
  const status = ctx.url.searchParams.get('status') || null;
  const access = ctx.url.searchParams.get('access') || null;
  const { limit } = pageParams(ctx.url, 50);

  if (q) {
    return { data: { articles: searchArticles(state, q, { user, limit, categoryId }) } };
  }

  let articles = state.articles.filter((article) => canReadArticle(user, article));
  if (categoryId) articles = articles.filter((article) => article.categoryId === categoryId);
  if (status && isStaff(user)) articles = articles.filter((article) => article.status === status);
  if (access && isStaff(user)) articles = articles.filter((article) => article.access === access);
  articles = articles
    .sort((a, b) => Number(b.pinned) - Number(a.pinned) || (b.weight || 0) - (a.weight || 0) || (b.views || 0) - (a.views || 0))
    .slice(0, limit);
  return { data: { articles: articles.map((article) => serializeArticle(state, article)) } };
}

function kbArticle(ctx) {
  const state = ctx.store.state;
  const user = ctx.user;
  const reference = ctx.params[0];
  const article = state.articles.find(
    (candidate) => candidate.id === reference || candidate.slug === reference,
  );
  if (!article || !canReadArticle(user, article)) throw notFound('Article not found.');
  if (user) {
    article.views = (article.views || 0) + 1;
    ctx.store.mutate(() => {});
  }
  return { data: { article: serializeArticle(state, article) } };
}

function kbSuggest(ctx) {
  const state = ctx.store.state;
  const q = ctx.url.searchParams.get('q') || '';
  const limit = Math.min(8, Math.max(1, Number.parseInt(ctx.url.searchParams.get('limit') || '5', 10) || 5));
  return { data: { articles: searchArticles(state, q, { user: ctx.user, limit }) } };
}

function kbVote(ctx) {
  const user = requireAuth(ctx);
  const state = ctx.store.state;
  const article = state.articles.find((candidate) => candidate.id === ctx.params[0]);
  if (!article || !canReadArticle(user, article)) throw notFound('Article not found.');
  const helpful = Boolean(ctx.body.helpful);
  article.votes = article.votes || {};
  const previous = article.votes[user.id];
  if (previous === 'yes') article.helpfulYes = Math.max(0, (article.helpfulYes || 0) - 1);
  if (previous === 'no') article.helpfulNo = Math.max(0, (article.helpfulNo || 0) - 1);
  article.votes[user.id] = helpful ? 'yes' : 'no';
  if (helpful) article.helpfulYes = (article.helpfulYes || 0) + 1;
  else article.helpfulNo = (article.helpfulNo || 0) + 1;
  ctx.store.mutate(() => {});
  return { data: { helpfulYes: article.helpfulYes, helpfulNo: article.helpfulNo } };
}

function kbCreate(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const validated = validateArticleInput(ctx.body, state, { user });
  const article = {
    id: newId('art'),
    ...validated,
    views: 0,
    helpfulYes: 0,
    helpfulNo: 0,
    votes: {},
    authorId: user.id,
    createdAt: nowIso(),
    updatedAt: nowIso(),
  };
  if (!validated.categoryId) {
    const general = state.categories.find((category) => category.slug === 'general') || state.categories[0];
    article.categoryId = general?.id || null;
  }
  state.articles.push(article);
  audit(state, {
    actorId: user.id,
    action: 'article.created',
    objectType: 'article',
    objectId: article.id,
    detail: { title: article.title, status: article.status },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { status: 201, data: { article: serializeArticle(state, article) } };
}

function kbUpdate(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const article = state.articles.find((candidate) => candidate.id === ctx.params[0]);
  if (!article) throw notFound('Article not found.');
  const validated = validateArticleInput({ ...article, ...ctx.body }, state, { current: article, user });
  Object.assign(article, validated, { updatedAt: nowIso() });
  audit(state, {
    actorId: user.id,
    action: 'article.updated',
    objectType: 'article',
    objectId: article.id,
    detail: { title: article.title, status: article.status },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { article: serializeArticle(state, article) } };
}

function kbArchive(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const article = state.articles.find((candidate) => candidate.id === ctx.params[0]);
  if (!article) throw notFound('Article not found.');
  article.status = 'archived';
  article.pinned = false;
  article.updatedAt = nowIso();
  audit(state, {
    actorId: user.id,
    action: 'article.archived',
    objectType: 'article',
    objectId: article.id,
    detail: { title: article.title },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true } };
}

// ---------------------------------------------------------------------------
// Route table
// ---------------------------------------------------------------------------

export const coreRoutes = [
  { method: 'GET', pattern: /^\/api\/v1\/bootstrap$/, csrf: false, handler: bootstrap },
  { method: 'POST', pattern: /^\/api\/v1\/setup$/, csrf: 'preauth', handler: setup },
  { method: 'POST', pattern: /^\/api\/v1\/login$/, csrf: 'preauth', handler: login },
  { method: 'POST', pattern: /^\/api\/v1\/logout$/, csrf: true, handler: logout },
  { method: 'GET', pattern: /^\/api\/v1\/me$/, csrf: false, handler: me },
  { method: 'GET', pattern: /^\/api\/v1\/meta$/, csrf: false, handler: meta },

  { method: 'GET', pattern: /^\/api\/v1\/tickets$/, csrf: false, handler: listTickets },
  { method: 'GET', pattern: /^\/api\/v1\/tickets\/export\.csv$/, csrf: false, handler: exportCsv },
  { method: 'POST', pattern: /^\/api\/v1\/tickets$/, csrf: true, handler: createTicketHandler },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/bulk$/, csrf: true, handler: bulkHandler },
  { method: 'GET', pattern: /^\/api\/v1\/tickets\/([^/]+)$/, csrf: false, handler: getTicket },
  { method: 'PATCH', pattern: /^\/api\/v1\/tickets\/([^/]+)$/, csrf: true, handler: patchTicket },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/([^/]+)\/messages$/, csrf: true, handler: messageHandler },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/([^/]+)\/resolve$/, csrf: true, handler: resolveHandler },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/([^/]+)\/reopen$/, csrf: true, handler: reopenHandler },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/([^/]+)\/escalate$/, csrf: true, handler: escalateHandler },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/([^/]+)\/merge$/, csrf: true, handler: mergeHandler },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/([^/]+)\/satisfaction$/, csrf: true, handler: satisfactionHandler },
  { method: 'POST', pattern: /^\/api\/v1\/tickets\/([^/]+)\/ai\/draft$/, csrf: true, handler: aiDraftHandler },

  { method: 'POST', pattern: /^\/api\/v1\/uploads$/, csrf: true, handler: uploadHandler },
  { method: 'GET', pattern: /^\/api\/v1\/uploads\/([^/]+)$/, csrf: false, handler: downloadUpload },

  { method: 'GET', pattern: /^\/api\/v1\/kb\/categories$/, csrf: false, handler: kbCategories },
  { method: 'GET', pattern: /^\/api\/v1\/kb\/articles$/, csrf: false, handler: kbArticles },
  { method: 'GET', pattern: /^\/api\/v1\/kb\/suggest$/, csrf: false, handler: kbSuggest },
  { method: 'GET', pattern: /^\/api\/v1\/kb\/articles\/([^/]+)$/, csrf: false, handler: kbArticle },
  { method: 'POST', pattern: /^\/api\/v1\/kb\/articles$/, csrf: true, handler: kbCreate },
  { method: 'PATCH', pattern: /^\/api\/v1\/kb\/articles\/([^/]+)$/, csrf: true, handler: kbUpdate },
  { method: 'DELETE', pattern: /^\/api\/v1\/kb\/articles\/([^/]+)$/, csrf: true, handler: kbArchive },
  { method: 'POST', pattern: /^\/api\/v1\/kb\/articles\/([^/]+)\/vote$/, csrf: true, handler: kbVote },
];
