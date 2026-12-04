// SPDX-License-Identifier: MIT
/**
 * @fileoverview Administration API: saved views, saved replies, SLA policies, assignment
 * rules, users, teams, knowledge-base categories, audit, outbox, reports and
 * self-service profile/password.
 */

import {
  CATEGORY_KEYS,
  CHANNELS,
  PRIORITY_KEYS,
  SLA_STATE_RANK,
  STATUS_KEYS,
} from './constants.mjs';
import {
  audit,
  emitEvent,
  findUser,
  isStaff,
  renderTemplate,
  text,
  oneOf,
  stringList,
} from './domain.mjs';
import { validatePolicy } from './sla.mjs';
import { buildOverview } from './reports.mjs';
import {
  hashPassword,
  normalizeEmail,
  passwordProblem,
  publicUser,
  verifyPassword,
} from './auth.mjs';
import {
  badRequest,
  conflict,
  forbidden,
  newId,
  notFound,
  nowIso,
  unauthorized,
} from './util.mjs';

function requireAuth(ctx) {
  if (!ctx.user) throw unauthorized();
  return ctx.user;
}

function requireStaff(ctx) {
  const user = requireAuth(ctx);
  if (!isStaff(user)) throw forbidden('Support staff only.');
  return user;
}

function requireAdmin(ctx) {
  const user = requireAuth(ctx);
  if (user.role !== 'admin') throw forbidden('Administrators only.');
  return user;
}

function parseRange(url) {
  const raw = String(url.searchParams.get('range') || '30d');
  const match = /^(\d{1,3})d$/.exec(raw);
  const days = match ? Number(match[1]) : 30;
  if (![7, 14, 30, 90, 180, 365].includes(days)) return 30;
  return days;
}

// ---------------------------------------------------------------------------
// Views
// ---------------------------------------------------------------------------

function viewFilters(input = {}) {
  const filters = {};
  const list = (value, allowed) => {
    if (value === undefined) return undefined;
    const items = (Array.isArray(value) ? value : [value]).map(String).filter((item) => allowed.includes(item));
    return items.length ? items : undefined;
  };
  const status = list(input.status, STATUS_KEYS);
  if (status) filters.status = status;
  const priority = list(input.priority, PRIORITY_KEYS);
  if (priority) filters.priority = priority;
  const sla = list(input.sla, Object.keys(SLA_STATE_RANK));
  if (sla) filters.sla = sla;
  if (input.assignee) filters.assignee = String(input.assignee).slice(0, 64);
  if (input.team) filters.team = String(input.team).slice(0, 64);
  if (input.tag) filters.tag = String(input.tag).slice(0, 40);
  if (input.q) filters.q = String(input.q).slice(0, 100);
  return filters;
}

function listViews(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const views = state.views
    .filter((view) => view.builtin || view.shared || view.ownerId === user.id || user.role === 'admin')
    .sort((a, b) => (a.order || 0) - (b.order || 0) || a.name.localeCompare(b.name));
  return {
    data: {
      views: views.map((view) => ({
        id: view.id,
        name: view.name,
        shared: Boolean(view.shared),
        builtin: Boolean(view.builtin),
        ownerId: view.ownerId,
        filters: view.filters || {},
        order: view.order || 0,
      })),
    },
  };
}

function createView(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const name = text(ctx.body.name, { field: 'View name', min: 2, max: 60, required: true });
  const shared = Boolean(ctx.body.shared);
  if (shared && user.role !== 'admin') throw forbidden('Only admins can share a view with everyone.');
  const view = {
    id: newId('view'),
    name,
    ownerId: shared ? null : user.id,
    shared,
    builtin: false,
    filters: viewFilters(ctx.body.filters || {}),
    order: Number.isFinite(Number(ctx.body.order)) ? Math.round(Number(ctx.body.order)) : 100,
    createdAt: nowIso(),
  };
  state.views.push(view);
  audit(state, {
    actorId: user.id,
    action: 'view.created',
    objectType: 'view',
    objectId: view.id,
    detail: { name, shared },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { status: 201, data: { view } };
}

function patchView(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const view = state.views.find((candidate) => candidate.id === ctx.params[0]);
  if (!view) throw notFound('View not found.');
  if (view.builtin) throw conflict('builtin_view', 'Built-in views cannot be edited.');
  if (view.ownerId !== user.id && user.role !== 'admin') throw forbidden('You cannot edit this view.');
  if (ctx.body.name !== undefined) {
    view.name = text(ctx.body.name, { field: 'View name', min: 2, max: 60, required: true });
  }
  if (ctx.body.filters !== undefined) view.filters = viewFilters(ctx.body.filters || {});
  if (ctx.body.shared !== undefined) {
    if (user.role !== 'admin') throw forbidden('Only admins can change sharing.');
    view.shared = Boolean(ctx.body.shared);
    view.ownerId = view.shared ? null : user.id;
  }
  if (ctx.body.order !== undefined) view.order = Math.round(Number(ctx.body.order) || 0);
  ctx.store.mutate(() => {});
  return { data: { view } };
}

function deleteView(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const view = state.views.find((candidate) => candidate.id === ctx.params[0]);
  if (!view) throw notFound('View not found.');
  if (view.builtin) throw conflict('builtin_view', 'Built-in views cannot be deleted.');
  if (view.ownerId !== user.id && user.role !== 'admin') throw forbidden('You cannot delete this view.');
  ctx.store.mutate((draft) => {
    draft.views = draft.views.filter((candidate) => candidate.id !== view.id);
  });
  audit(state, {
    actorId: user.id,
    action: 'view.deleted',
    objectType: 'view',
    objectId: view.id,
    detail: { name: view.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true } };
}

// ---------------------------------------------------------------------------
// Saved replies / macros
// ---------------------------------------------------------------------------

function listSavedReplies(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const replies = state.savedReplies
    .filter((reply) => reply.shared || reply.ownerId === user.id || user.role === 'admin')
    .sort((a, b) => Number(b.shared) - Number(a.shared) || a.title.localeCompare(b.title));
  return {
    data: {
      replies: replies.map((reply) => ({
        id: reply.id,
        title: reply.title,
        body: reply.body,
        shared: Boolean(reply.shared),
        ownerId: reply.ownerId,
        uses: reply.uses || 0,
        updatedAt: reply.updatedAt,
      })),
    },
  };
}

function validateReply(ctx, { partial = false } = {}) {
  const body = ctx.body;
  const title =
    body.title !== undefined
      ? text(body.title, { field: 'Title', min: 2, max: 100, required: true })
      : partial
        ? undefined
        : text('', { field: 'Title', min: 2, max: 100, required: true });
  const replyBody =
    body.body !== undefined
      ? text(body.body, { field: 'Body', min: 1, max: 20_000, required: true })
      : partial
        ? undefined
        : text('', { field: 'Body', min: 1, max: 20_000, required: true });
  return { title, body: replyBody };
}

function createSavedReply(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const { title, body } = validateReply(ctx);
  const shared = Boolean(ctx.body.shared);
  if (shared && user.role !== 'admin') throw forbidden('Only admins can create shared replies.');
  const reply = {
    id: newId('rpl'),
    title,
    body,
    shared,
    ownerId: shared ? null : user.id,
    uses: 0,
    createdAt: nowIso(),
    updatedAt: nowIso(),
  };
  state.savedReplies.push(reply);
  audit(state, {
    actorId: user.id,
    action: 'saved_reply.created',
    objectType: 'saved_reply',
    objectId: reply.id,
    detail: { title, shared },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { status: 201, data: { reply } };
}

function patchSavedReply(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const reply = state.savedReplies.find((candidate) => candidate.id === ctx.params[0]);
  if (!reply) throw notFound('Saved reply not found.');
  if (reply.ownerId !== user.id && user.role !== 'admin') throw forbidden('You cannot edit this saved reply.');
  const { title, body } = validateReply(ctx, { partial: true });
  if (title !== undefined) reply.title = title;
  if (body !== undefined) reply.body = body;
  if (ctx.body.shared !== undefined) {
    if (user.role !== 'admin') throw forbidden('Only admins can change sharing.');
    reply.shared = Boolean(ctx.body.shared);
    reply.ownerId = reply.shared ? null : user.id;
  }
  reply.updatedAt = nowIso();
  ctx.store.mutate(() => {});
  return { data: { reply } };
}

function deleteSavedReply(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const reply = state.savedReplies.find((candidate) => candidate.id === ctx.params[0]);
  if (!reply) throw notFound('Saved reply not found.');
  if (reply.ownerId !== user.id && user.role !== 'admin') throw forbidden('You cannot delete this saved reply.');
  ctx.store.mutate((draft) => {
    draft.savedReplies = draft.savedReplies.filter((candidate) => candidate.id !== reply.id);
  });
  audit(state, {
    actorId: user.id,
    action: 'saved_reply.deleted',
    objectType: 'saved_reply',
    objectId: reply.id,
    detail: { title: reply.title },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true } };
}

function renderSavedReply(ctx) {
  const user = requireStaff(ctx);
  const state = ctx.store.state;
  const reply = state.savedReplies.find((candidate) => candidate.id === ctx.params[0]);
  if (!reply) throw notFound('Saved reply not found.');
  if (!reply.shared && reply.ownerId !== user.id && user.role !== 'admin') {
    throw forbidden('You cannot use this saved reply.');
  }
  const ticket = ctx.url.searchParams.get('ticket')
    ? state.tickets.find((candidate) => candidate.id === ctx.url.searchParams.get('ticket'))
    : null;
  const body = renderTemplate(reply.body, { ticket, user, agent: user });
  reply.uses = (reply.uses || 0) + 1;
  ctx.store.mutate(() => {});
  return { data: { body } };
}

// ---------------------------------------------------------------------------
// SLA policies
// ---------------------------------------------------------------------------

function policyView(policy) {
  return {
    id: policy.id,
    name: policy.name,
    isDefault: Boolean(policy.isDefault),
    timezone: policy.timezone,
    workdays: policy.workdays,
    start: policy.start,
    end: policy.end,
    break: policy.break,
    holidays: policy.holidays,
    targets: policy.targets,
  };
}

function listPolicies(ctx) {
  requireAdmin(ctx);
  return { data: { policies: ctx.store.state.slaPolicies.map(policyView) } };
}

function createPolicy(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const name = text(ctx.body.name, { field: 'Policy name', min: 2, max: 80, required: true });
  const validated = validatePolicy(ctx.body);
  const policy = { id: newId('sla'), name, isDefault: false, ...validated };
  state.slaPolicies.push(policy);
  if (ctx.body.isDefault === true) {
    for (const candidate of state.slaPolicies) candidate.isDefault = candidate.id === policy.id;
  }
  audit(state, {
    actorId: user.id,
    action: 'sla_policy.created',
    objectType: 'sla_policy',
    objectId: policy.id,
    detail: { name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { status: 201, data: { policy: policyView(policy) } };
}

function updatePolicy(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const policy = state.slaPolicies.find((candidate) => candidate.id === ctx.params[0]);
  if (!policy) throw notFound('SLA policy not found.');
  if (ctx.body.name !== undefined) {
    policy.name = text(ctx.body.name, { field: 'Policy name', min: 2, max: 80, required: true });
  }
  const merged = { ...policy, ...ctx.body };
  const validated = validatePolicy(merged);
  Object.assign(policy, validated);
  if (ctx.body.isDefault === true) {
    for (const candidate of state.slaPolicies) candidate.isDefault = candidate.id === policy.id;
  }
  audit(state, {
    actorId: user.id,
    action: 'sla_policy.updated',
    objectType: 'sla_policy',
    objectId: policy.id,
    detail: { name: policy.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { policy: policyView(policy) } };
}

function deletePolicy(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const policy = state.slaPolicies.find((candidate) => candidate.id === ctx.params[0]);
  if (!policy) throw notFound('SLA policy not found.');
  if (state.slaPolicies.length <= 1) throw conflict('last_policy', 'At least one SLA policy is required.');
  if (policy.isDefault) throw conflict('default_policy', 'Choose another default policy before deleting this one.');
  ctx.store.mutate((draft) => {
    draft.slaPolicies = draft.slaPolicies.filter((candidate) => candidate.id !== policy.id);
  });
  audit(state, {
    actorId: user.id,
    action: 'sla_policy.deleted',
    objectType: 'sla_policy',
    objectId: policy.id,
    detail: { name: policy.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true } };
}

// ---------------------------------------------------------------------------
// Assignment rules
// ---------------------------------------------------------------------------

function validateRule(ctx) {
  const body = ctx.body;
  const name = text(body.name, { field: 'Rule name', min: 2, max: 100, required: true });
  const match = body.match || {};
  const matchOut = {};
  for (const key of ['priority', 'category', 'channel']) {
    if (match[key] !== undefined) {
      const allowed = key === 'priority' ? PRIORITY_KEYS : key === 'category' ? CATEGORY_KEYS : CHANNELS;
      const list = (Array.isArray(match[key]) ? match[key] : [match[key]]).filter((value) => allowed.includes(value));
      if (!list.length) throw badRequest('invalid_rule', `Rule match.${key} has no valid values.`);
      matchOut[key] = list;
    }
  }
  if (match.subjectContains) matchOut.subjectContains = text(match.subjectContains, { field: 'Subject contains', max: 100 });
  if (match.tag) matchOut.tag = text(match.tag, { field: 'Tag', max: 40 });

  const action = body.action || {};
  const actionOut = {};
  if (action.assignUserId) {
    const assignee = findUser(ctx.store.state, String(action.assignUserId));
    if (!assignee || assignee.role === 'customer') throw badRequest('invalid_rule', 'Assign user must be an agent.');
    actionOut.assignUserId = assignee.id;
  }
  if (action.assignTeamId) {
    const team = ctx.store.state.teams.find((candidate) => candidate.id === String(action.assignTeamId));
    if (!team) throw badRequest('invalid_rule', 'Assign team does not exist.');
    actionOut.assignTeamId = team.id;
  }
  if (action.setPriority) {
    actionOut.setPriority = oneOf(action.setPriority, PRIORITY_KEYS, { field: 'Set priority' });
  }
  if (action.addTag) actionOut.addTag = text(action.addTag, { field: 'Add tag', max: 40 });
  if (!Object.keys(actionOut).length) throw badRequest('invalid_rule', 'Rule needs at least one action.');

  return {
    name,
    enabled: body.enabled === undefined ? true : Boolean(body.enabled),
    order: Number.isFinite(Number(body.order)) ? Math.round(Number(body.order)) : 100,
    match: matchOut,
    action: actionOut,
  };
}

function listRules(ctx) {
  requireAdmin(ctx);
  const rules = ctx.store.state.assignmentRules
    .slice()
    .sort((a, b) => (a.order || 0) - (b.order || 0));
  return { data: { rules } };
}

function createRule(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const rule = { id: newId('rule'), ...validateRule(ctx), createdAt: nowIso() };
  state.assignmentRules.push(rule);
  audit(state, {
    actorId: user.id,
    action: 'assignment_rule.created',
    objectType: 'assignment_rule',
    objectId: rule.id,
    detail: { name: rule.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { status: 201, data: { rule } };
}

function patchRule(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const rule = state.assignmentRules.find((candidate) => candidate.id === ctx.params[0]);
  if (!rule) throw notFound('Assignment rule not found.');
  const validated = validateRule({ ...ctx, body: { ...rule, ...ctx.body } });
  Object.assign(rule, validated);
  audit(state, {
    actorId: user.id,
    action: 'assignment_rule.updated',
    objectType: 'assignment_rule',
    objectId: rule.id,
    detail: { name: rule.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { rule } };
}

function deleteRule(ctx) {
  const user = requireAdmin(ctx);
  const state = ctx.store.state;
  const rule = state.assignmentRules.find((candidate) => candidate.id === ctx.params[0]);
  if (!rule) throw notFound('Assignment rule not found.');
  ctx.store.mutate((draft) => {
    draft.assignmentRules = draft.assignmentRules.filter((candidate) => candidate.id !== rule.id);
  });
  audit(state, {
    actorId: user.id,
    action: 'assignment_rule.deleted',
    objectType: 'assignment_rule',
    objectId: rule.id,
    detail: { name: rule.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true } };
}

// ---------------------------------------------------------------------------
// Users and teams
// ---------------------------------------------------------------------------

function serializeSettingsUser(state, user) {
  const assigned = state.tickets.filter((ticket) => ticket.assigneeId === user.id);
  const open = assigned.filter((ticket) =>
    ['new', 'open', 'pending_customer', 'pending_third_party'].includes(ticket.status),
  );
  const cutoff = Date.now() - 30 * 86_400_000;
  const resolved = assigned.filter(
    (ticket) => ticket.resolvedAt && Date.parse(ticket.resolvedAt) >= cutoff,
  );
  return {
    ...publicUser(user),
    openTickets: open.length,
    resolved30d: resolved.length,
  };
}

function listUsers(ctx) {
  requireAdmin(ctx);
  const state = ctx.store.state;
  return {
    data: {
      users: state.users
        .slice()
        .sort((a, b) => a.name.localeCompare(b.name))
        .map((user) => serializeSettingsUser(state, user)),
    },
  };
}

function createUser(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const email = normalizeEmail(text(ctx.body.email, { field: 'Email', min: 3, max: 200, required: true }));
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) throw badRequest('invalid_email', 'Enter a valid email.');
  if (state.users.some((user) => normalizeEmail(user.email) === email)) {
    throw conflict('email_exists', 'A user with that email already exists.');
  }
  const role = oneOf(ctx.body.role, ['agent', 'admin', 'customer'], { field: 'Role', fallback: 'agent' });
  const name = text(ctx.body.name, { field: 'Name', min: 2, max: 120, required: true });
  const password = ctx.body.password ? String(ctx.body.password) : null;
  if (password) {
    const problem = passwordProblem(password, email);
    if (problem) throw badRequest('weak_password', problem);
  }
  const teamIds = stringList(ctx.body.teamIds, { field: 'teamIds', max: 20, itemMax: 64 }).filter((id) =>
    state.teams.some((team) => team.id === id),
  );
  const user = {
    id: newId('usr'),
    name,
    email,
    role,
    title: text(ctx.body.title, { field: 'Title', max: 120 }),
    teamIds,
    active: true,
    passwordHash: password ? hashPassword(password) : null,
    createdAt: nowIso(),
  };
  state.users.push(user);
  for (const team of state.teams) {
    if (teamIds.includes(team.id) && !team.memberIds.includes(user.id)) team.memberIds.push(user.id);
  }
  audit(state, {
    actorId: admin.id,
    action: 'user.created',
    objectType: 'user',
    objectId: user.id,
    detail: { email, role },
    ip: ctx.ip,
  });
  emitEvent(state, 'user.created', null, { id: user.id, role });
  ctx.store.mutate(() => {});
  return { status: 201, data: { user: publicUser(user) } };
}

function patchUser(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const user = findUser(state, ctx.params[0]);
  if (!user) throw notFound('User not found.');
  const activeAdmins = state.users.filter((candidate) => candidate.role === 'admin' && candidate.active !== false);

  if (ctx.body.role !== undefined) {
    const role = oneOf(ctx.body.role, ['agent', 'admin', 'customer'], { field: 'Role' });
    if (user.role === 'admin' && role !== 'admin' && activeAdmins.length <= 1) {
      throw conflict('last_admin', 'Promote another admin before changing your own role.');
    }
    user.role = role;
  }
  if (ctx.body.active !== undefined) {
    const active = Boolean(ctx.body.active);
    if (!active && user.role === 'admin' && activeAdmins.length <= 1) {
      throw conflict('last_admin', 'At least one active administrator is required.');
    }
    if (!active && user.id === admin.id) throw conflict('self_disable', 'You cannot disable your own account.');
    user.active = active;
    if (!active) {
      state.sessions = state.sessions.filter((session) => session.userId !== user.id);
    }
  }
  if (ctx.body.name !== undefined) user.name = text(ctx.body.name, { field: 'Name', min: 2, max: 120, required: true });
  if (ctx.body.title !== undefined) user.title = text(ctx.body.title, { field: 'Title', max: 120 });
  if (ctx.body.teamIds !== undefined) {
    const teamIds = stringList(ctx.body.teamIds, { field: 'teamIds', max: 20, itemMax: 64 }).filter((id) =>
      state.teams.some((team) => team.id === id),
    );
    user.teamIds = teamIds;
    for (const team of state.teams) {
      const has = team.memberIds.includes(user.id);
      if (teamIds.includes(team.id) && !has) team.memberIds.push(user.id);
      if (!teamIds.includes(team.id) && has) team.memberIds = team.memberIds.filter((id) => id !== user.id);
    }
  }
  if (ctx.body.password) {
    const problem = passwordProblem(String(ctx.body.password), user.email);
    if (problem) throw badRequest('weak_password', problem);
    user.passwordHash = hashPassword(ctx.body.password);
    state.sessions = state.sessions.filter((session) => session.userId !== user.id || session.id === ctx.session?.id);
  }
  audit(state, {
    actorId: admin.id,
    action: 'user.updated',
    objectType: 'user',
    objectId: user.id,
    detail: { fields: Object.keys(ctx.body) },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { user: serializeSettingsUser(state, user) } };
}

function listTeams(ctx) {
  requireAdmin(ctx);
  const state = ctx.store.state;
  return {
    data: {
      teams: state.teams.map((team) => ({
        id: team.id,
        name: team.name,
        description: team.description || '',
        memberIds: team.memberIds || [],
        members: (team.memberIds || [])
          .map((id) => findUser(state, id))
          .filter(Boolean)
          .map((user) => ({ id: user.id, name: user.name, role: user.role })),
        openTickets: state.tickets.filter(
          (ticket) =>
            ticket.teamId === team.id &&
            ['new', 'open', 'pending_customer', 'pending_third_party'].includes(ticket.status),
        ).length,
      })),
    },
  };
}

function createTeam(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const name = text(ctx.body.name, { field: 'Team name', min: 2, max: 80, required: true });
  if (state.teams.some((team) => team.name.toLowerCase() === name.toLowerCase())) {
    throw conflict('team_exists', 'A team with that name already exists.');
  }
  const memberIds = stringList(ctx.body.memberIds, { field: 'memberIds', max: 100, itemMax: 64 }).filter(
    (id) => {
      const user = findUser(state, id);
      return user && user.role !== 'customer';
    },
  );
  const team = {
    id: newId('team'),
    name,
    description: text(ctx.body.description, { field: 'Description', max: 300 }),
    memberIds,
    assignmentCursor: 0,
  };
  state.teams.push(team);
  for (const id of memberIds) {
    const user = findUser(state, id);
    if (user) {
      user.teamIds = user.teamIds || [];
      if (!user.teamIds.includes(team.id)) user.teamIds.push(team.id);
    }
  }
  audit(state, {
    actorId: admin.id,
    action: 'team.created',
    objectType: 'team',
    objectId: team.id,
    detail: { name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { status: 201, data: { team } };
}

function patchTeam(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const team = state.teams.find((candidate) => candidate.id === ctx.params[0]);
  if (!team) throw notFound('Team not found.');
  if (ctx.body.name !== undefined) {
    team.name = text(ctx.body.name, { field: 'Team name', min: 2, max: 80, required: true });
  }
  if (ctx.body.description !== undefined) {
    team.description = text(ctx.body.description, { field: 'Description', max: 300 });
  }
  if (ctx.body.memberIds !== undefined) {
    const memberIds = stringList(ctx.body.memberIds, { field: 'memberIds', max: 100, itemMax: 64 }).filter(
      (id) => {
        const user = findUser(state, id);
        return user && user.role !== 'customer';
      },
    );
    team.memberIds = memberIds;
    for (const user of state.users) {
      const has = user.teamIds?.includes(team.id);
      if (memberIds.includes(user.id) && !has) user.teamIds = [...(user.teamIds || []), team.id];
      if (!memberIds.includes(user.id) && has) user.teamIds = user.teamIds.filter((id) => id !== team.id);
    }
  }
  audit(state, {
    actorId: admin.id,
    action: 'team.updated',
    objectType: 'team',
    objectId: team.id,
    detail: { fields: Object.keys(ctx.body) },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { team } };
}

function deleteTeam(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const team = state.teams.find((candidate) => candidate.id === ctx.params[0]);
  if (!team) throw notFound('Team not found.');
  for (const ticket of state.tickets) {
    if (ticket.teamId === team.id) ticket.teamId = null;
  }
  for (const user of state.users) {
    if (user.teamIds?.includes(team.id)) user.teamIds = user.teamIds.filter((id) => id !== team.id);
  }
  for (const rule of state.assignmentRules) {
    if (rule.action?.assignTeamId === team.id) rule.action.assignTeamId = null;
  }
  ctx.store.mutate((draft) => {
    draft.teams = draft.teams.filter((candidate) => candidate.id !== team.id);
  });
  audit(state, {
    actorId: admin.id,
    action: 'team.deleted',
    objectType: 'team',
    objectId: team.id,
    detail: { name: team.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true } };
}

// ---------------------------------------------------------------------------
// Knowledge-base categories
// ---------------------------------------------------------------------------

function createCategory(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const name = text(ctx.body.name, { field: 'Category name', min: 2, max: 80, required: true });
  const slug = text(ctx.body.slug, { field: 'Slug', max: 80 }) || name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  if (state.categories.some((category) => category.slug === slug)) {
    throw conflict('slug_exists', 'A category with that slug already exists.');
  }
  const category = {
    id: newId('cat'),
    name,
    slug,
    description: text(ctx.body.description, { field: 'Description', max: 300 }),
    pinned: Boolean(ctx.body.pinned),
    order: Number.isFinite(Number(ctx.body.order)) ? Math.round(Number(ctx.body.order)) : 100,
  };
  state.categories.push(category);
  audit(state, {
    actorId: admin.id,
    action: 'kb_category.created',
    objectType: 'kb_category',
    objectId: category.id,
    detail: { name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { status: 201, data: { category } };
}

function patchCategory(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const category = state.categories.find((candidate) => candidate.id === ctx.params[0]);
  if (!category) throw notFound('Category not found.');
  if (ctx.body.name !== undefined) {
    category.name = text(ctx.body.name, { field: 'Category name', min: 2, max: 80, required: true });
  }
  if (ctx.body.description !== undefined) {
    category.description = text(ctx.body.description, { field: 'Description', max: 300 });
  }
  if (ctx.body.pinned !== undefined) category.pinned = Boolean(ctx.body.pinned);
  if (ctx.body.order !== undefined) category.order = Math.round(Number(ctx.body.order) || 0);
  audit(state, {
    actorId: admin.id,
    action: 'kb_category.updated',
    objectType: 'kb_category',
    objectId: category.id,
    detail: { name: category.name },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { category } };
}

function deleteCategory(ctx) {
  const admin = requireAdmin(ctx);
  const state = ctx.store.state;
  const category = state.categories.find((candidate) => candidate.id === ctx.params[0]);
  if (!category) throw notFound('Category not found.');
  let fallback = state.categories.find((candidate) => candidate.slug === 'general' && candidate.id !== category.id);
  if (!fallback) {
    fallback = { id: newId('cat'), name: 'General', slug: 'general', description: '', pinned: false, order: 999 };
    state.categories.push(fallback);
  }
  for (const article of state.articles) {
    if (article.categoryId === category.id) article.categoryId = fallback.id;
  }
  ctx.store.mutate((draft) => {
    draft.categories = draft.categories.filter((candidate) => candidate.id !== category.id);
  });
  audit(state, {
    actorId: admin.id,
    action: 'kb_category.deleted',
    objectType: 'kb_category',
    objectId: category.id,
    detail: { name: category.name, movedTo: fallback.id },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true, movedTo: fallback.id } };
}

// ---------------------------------------------------------------------------
// Audit, events, reports, self-service
// ---------------------------------------------------------------------------

function auditLog(ctx) {
  requireAdmin(ctx);
  const state = ctx.store.state;
  const limit = Math.min(500, Math.max(1, Number.parseInt(ctx.url.searchParams.get('limit') || '100', 10) || 100));
  const action = ctx.url.searchParams.get('action');
  const objectType = ctx.url.searchParams.get('objectType');
  let entries = state.audit.slice().reverse();
  if (action) entries = entries.filter((entry) => entry.action === action);
  if (objectType) entries = entries.filter((entry) => entry.objectType === objectType);
  entries = entries.slice(0, limit);
  return {
    data: {
      entries: entries.map((entry) => ({
        ...entry,
        actor: entry.actorId ? publicUser(findUser(state, entry.actorId)) : null,
      })),
    },
  };
}

function outbox(ctx) {
  requireAdmin(ctx);
  const state = ctx.store.state;
  const pending = state.events.filter((event) => !event.deliveredAt).length;
  const events = state.events
    .slice()
    .sort((a, b) => Date.parse(b.createdAt) - Date.parse(a.createdAt))
    .slice(0, 100)
    .map((event) => ({
      id: event.id,
      type: event.type,
      ticketId: event.ticketId,
      createdAt: event.createdAt,
      deliveredAt: event.deliveredAt,
      attempts: event.attempts,
      lastError: event.lastError,
    }));
  return { data: { events, pending, webhookConfigured: Boolean(ctx.config.webhook.url && ctx.config.webhook.secret) } };
}

function overview(ctx) {
  const user = requireAuth(ctx);
  const days = parseRange(ctx.url);
  return { data: buildOverview(ctx.store.state, { user, days }) };
}

function updateProfile(ctx) {
  const user = requireAuth(ctx);
  const state = ctx.store.state;
  if (ctx.body.name !== undefined) {
    user.name = text(ctx.body.name, { field: 'Name', min: 2, max: 120, required: true });
  }
  if (ctx.body.title !== undefined) {
    user.title = text(ctx.body.title, { field: 'Title', max: 120 });
  }
  audit(state, {
    actorId: user.id,
    action: 'profile.updated',
    objectType: 'user',
    objectId: user.id,
    detail: { fields: Object.keys(ctx.body) },
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { user: publicUser(user) } };
}

function changePassword(ctx) {
  const user = requireAuth(ctx);
  const state = ctx.store.state;
  const current = String(ctx.body.currentPassword || '');
  const next = String(ctx.body.newPassword || '');
  if (!verifyPassword(current, user.passwordHash)) {
    throw forbidden('Current password is incorrect.');
  }
  const problem = passwordProblem(next, user.email);
  if (problem) throw badRequest('weak_password', problem);
  user.passwordHash = hashPassword(next);
  state.sessions = state.sessions.filter(
    (session) => session.userId !== user.id || session.id === ctx.session?.id,
  );
  audit(state, {
    actorId: user.id,
    action: 'auth.password_changed',
    objectType: 'user',
    objectId: user.id,
    detail: null,
    ip: ctx.ip,
  });
  ctx.store.mutate(() => {});
  return { data: { ok: true } };
}

export const settingsRoutes = [
  { method: 'GET', pattern: /^\/api\/v1\/views$/, csrf: false, handler: listViews },
  { method: 'POST', pattern: /^\/api\/v1\/views$/, csrf: true, handler: createView },
  { method: 'PATCH', pattern: /^\/api\/v1\/views\/([^/]+)$/, csrf: true, handler: patchView },
  { method: 'DELETE', pattern: /^\/api\/v1\/views\/([^/]+)$/, csrf: true, handler: deleteView },

  { method: 'GET', pattern: /^\/api\/v1\/saved-replies$/, csrf: false, handler: listSavedReplies },
  { method: 'POST', pattern: /^\/api\/v1\/saved-replies$/, csrf: true, handler: createSavedReply },
  { method: 'PATCH', pattern: /^\/api\/v1\/saved-replies\/([^/]+)$/, csrf: true, handler: patchSavedReply },
  { method: 'DELETE', pattern: /^\/api\/v1\/saved-replies\/([^/]+)$/, csrf: true, handler: deleteSavedReply },
  { method: 'GET', pattern: /^\/api\/v1\/saved-replies\/([^/]+)\/render$/, csrf: false, handler: renderSavedReply },

  { method: 'GET', pattern: /^\/api\/v1\/settings\/sla$/, csrf: false, handler: listPolicies },
  { method: 'POST', pattern: /^\/api\/v1\/settings\/sla$/, csrf: true, handler: createPolicy },
  { method: 'PATCH', pattern: /^\/api\/v1\/settings\/sla\/([^/]+)$/, csrf: true, handler: updatePolicy },
  { method: 'DELETE', pattern: /^\/api\/v1\/settings\/sla\/([^/]+)$/, csrf: true, handler: deletePolicy },

  { method: 'GET', pattern: /^\/api\/v1\/settings\/assignment-rules$/, csrf: false, handler: listRules },
  { method: 'POST', pattern: /^\/api\/v1\/settings\/assignment-rules$/, csrf: true, handler: createRule },
  { method: 'PATCH', pattern: /^\/api\/v1\/settings\/assignment-rules\/([^/]+)$/, csrf: true, handler: patchRule },
  { method: 'DELETE', pattern: /^\/api\/v1\/settings\/assignment-rules\/([^/]+)$/, csrf: true, handler: deleteRule },

  { method: 'GET', pattern: /^\/api\/v1\/settings\/users$/, csrf: false, handler: listUsers },
  { method: 'POST', pattern: /^\/api\/v1\/settings\/users$/, csrf: true, handler: createUser },
  { method: 'PATCH', pattern: /^\/api\/v1\/settings\/users\/([^/]+)$/, csrf: true, handler: patchUser },

  { method: 'GET', pattern: /^\/api\/v1\/settings\/teams$/, csrf: false, handler: listTeams },
  { method: 'POST', pattern: /^\/api\/v1\/settings\/teams$/, csrf: true, handler: createTeam },
  { method: 'PATCH', pattern: /^\/api\/v1\/settings\/teams\/([^/]+)$/, csrf: true, handler: patchTeam },
  { method: 'DELETE', pattern: /^\/api\/v1\/settings\/teams\/([^/]+)$/, csrf: true, handler: deleteTeam },

  { method: 'POST', pattern: /^\/api\/v1\/settings\/kb-categories$/, csrf: true, handler: createCategory },
  { method: 'PATCH', pattern: /^\/api\/v1\/settings\/kb-categories\/([^/]+)$/, csrf: true, handler: patchCategory },
  { method: 'DELETE', pattern: /^\/api\/v1\/settings\/kb-categories\/([^/]+)$/, csrf: true, handler: deleteCategory },

  { method: 'GET', pattern: /^\/api\/v1\/settings\/audit$/, csrf: false, handler: auditLog },
  { method: 'GET', pattern: /^\/api\/v1\/settings\/outbox$/, csrf: false, handler: outbox },

  { method: 'GET', pattern: /^\/api\/v1\/reports\/overview$/, csrf: false, handler: overview },

  { method: 'PATCH', pattern: /^\/api\/v1\/me$/, csrf: true, handler: updateProfile },
  { method: 'POST', pattern: /^\/api\/v1\/me\/password$/, csrf: true, handler: changePassword },
];
