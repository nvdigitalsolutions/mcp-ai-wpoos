// SPDX-License-Identifier: MIT
/**
 * @fileoverview Demo workspace seeder.
 *
 * Runs only when NVOOS_HELPDESK_DEMO is enabled and the store is empty.
 * The data is intentionally realistic (mixed statuses, one breached SLA,
 * CSAT, internal notes, pending pauses) so every screen has something to
 * show on first boot.
 */

import { createSlaState } from './sla.mjs';
import { newId, nowIso, slugify } from './util.mjs';
import { hashPassword } from './auth.mjs';

const MINUTE = 60_000;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

function at(now, msAgo) {
  return new Date(now - msAgo).toISOString();
}

export function seedDemo(state, config) {
  const now = Date.now();
  const policy = state.slaPolicies[0];
  policy.name = 'Standard support (US business hours)';
  policy.holidays = ['2026-12-25', '2027-01-01'];

  state.meta.workspaceName = 'Northwind Cloud Support';

  const user = ({ key, name, email, role, title, password, teamIds = [], daysAgo = 120 }) => ({
    id: newId('usr'),
    name,
    email,
    role,
    title,
    teamIds,
    active: true,
    passwordHash: password ? hashPassword(password) : null,
    createdAt: at(now, daysAgo * DAY),
  });

  const admin = user({
    name: 'Avery Morgan',
    email: config.demoAccounts.admin.email,
    role: 'admin',
    title: 'Support lead',
    password: config.demoAccounts.admin.password,
    daysAgo: 180,
  });
  const maya = user({
    name: 'Maya Chen',
    email: 'maya@demo.nvoos.local',
    role: 'agent',
    title: 'Support engineer',
    password: config.demoAccounts.agent.password,
    daysAgo: 150,
  });
  const liam = user({
    name: 'Liam Patel',
    email: 'liam@demo.nvoos.local',
    role: 'agent',
    title: 'Billing specialist',
    password: 'demo-agent-123',
    daysAgo: 140,
  });
  const sofia = user({
    name: 'Sofia Rossi',
    email: 'sofia@demo.nvoos.local',
    role: 'agent',
    title: 'Integrations engineer',
    password: 'demo-agent-123',
    daysAgo: 90,
  });
  const jordan = user({
    name: 'Jordan Lee',
    email: config.demoAccounts.customer.email,
    role: 'customer',
    title: 'Operations manager',
    password: config.demoAccounts.customer.password,
    daysAgo: 100,
  });
  const priya = user({
    name: 'Priya Nair',
    email: 'priya@acme.example',
    role: 'customer',
    title: '',
    password: null,
    daysAgo: 80,
  });
  const tom = user({
    name: 'Tom Becker',
    email: 'tom@northstar.example',
    role: 'customer',
    title: '',
    password: null,
    daysAgo: 60,
  });

  state.users.push(admin, maya, liam, sofia, jordan, priya, tom);

  const teams = [
    { id: newId('team'), name: 'Support', description: 'Front-line triage and product questions', memberIds: [maya.id, sofia.id, admin.id], assignmentCursor: 0 },
    { id: newId('team'), name: 'Billing', description: 'Invoices, payments and refunds', memberIds: [liam.id, admin.id], assignmentCursor: 0 },
    { id: newId('team'), name: 'Engineering', description: 'Bugs and platform incidents', memberIds: [maya.id, sofia.id], assignmentCursor: 0 },
  ];
  state.teams.push(...teams);
  const [supportTeam, billingTeam, engineeringTeam] = teams;
  maya.teamIds = [supportTeam.id, engineeringTeam.id];
  sofia.teamIds = [supportTeam.id, engineeringTeam.id];
  liam.teamIds = [billingTeam.id];
  admin.teamIds = teams.map((team) => team.id);

  const categories = [
    { id: newId('cat'), name: 'Getting started', slug: 'getting-started', description: 'Set up your workspace and invite your team.', pinned: true, order: 10 },
    { id: newId('cat'), name: 'Account & billing', slug: 'account-billing', description: 'Invoices, plans and payment methods.', pinned: true, order: 20 },
    { id: newId('cat'), name: 'Troubleshooting', slug: 'troubleshooting', description: 'Fix common problems fast.', pinned: false, order: 30 },
    { id: newId('cat'), name: 'Integrations', slug: 'integrations', description: 'Slack, Zapier, webhooks and the API.', pinned: false, order: 40 },
  ];
  state.categories.push(...categories);
  const [catStart, catBilling, catTrouble, catIntegrations] = categories;

  const article = ({ title, body, category, access = 'public', status = 'published', pinned = false, weight = 0, views = 0, helpfulYes = 0, helpfulNo = 0, daysAgo = 30 }) => ({
    id: newId('art'),
    slug: slugify(title, 'article'),
    title,
    body,
    categoryId: category.id,
    access,
    status,
    pinned,
    weight,
    views,
    helpfulYes,
    helpfulNo,
    authorId: admin.id,
    createdAt: at(now, daysAgo * DAY),
    updatedAt: at(now, Math.max(1, daysAgo - 2) * DAY),
  });

  state.articles.push(
    article({
      title: 'Getting started with your workspace',
      category: catStart,
      pinned: true,
      weight: 100,
      views: 1842,
      helpfulYes: 96,
      helpfulNo: 4,
      body: `Welcome to Northwind Cloud Support. This guide walks you through the first ten minutes.

## 1. Invite your team
Open **Settings → Teams & agents** and invite everyone who answers tickets. Choose *agent* for people who reply and *admin* for people who manage policies.

## 2. Set your support hours
Your SLA clock only runs during working hours. Configure the timezone, weekdays, daily hours and holidays in **Settings → SLA policy**.

## 3. Publish a few articles
Even three good articles deflect a surprising number of tickets. Start with sign-in help, billing, and your most common integration question.

## 4. Watch the inbox for a week
Use the **Urgent & high** and **SLA at risk** views to build a feel for volume before you add automation.`,
    }),
    article({
      title: 'Invite your team and assign roles',
      category: catStart,
      views: 940,
      helpfulYes: 41,
      helpfulNo: 2,
      body: `Admins can add people from **Settings → Teams & agents**.

- **Agents** can read every ticket, reply, add internal notes, change status and assignment, and draft knowledge-base articles.
- **Admins** additionally manage users, teams, SLA policies, assignment rules, saved replies and data export.
- **Customers** only see their own tickets in the portal.

Role changes take effect on the next request. Disable an account instead of deleting it so ticket history stays intact.`,
    }),
    article({
      title: 'How billing and invoices work',
      category: catBilling,
      access: 'customers',
      views: 611,
      helpfulYes: 33,
      helpfulNo: 5,
      body: `Invoices are issued on the first day of each billing period and emailed to the billing contact.

## Where to find invoices
Open **Account → Billing → Invoices**. Every invoice can be downloaded as a PDF.

## Updating a payment method
An admin can replace the card on file at any time. The change applies to the next charge; the current period is not re-billed.

## Failed payments
We retry a failed charge three times over seven days and email the billing contact each time. Support cannot see full card numbers — only the last four digits and the decline reason.`,
    }),
    article({
      title: 'Update your payment method',
      category: catBilling,
      access: 'customers',
      views: 388,
      helpfulYes: 19,
      helpfulNo: 1,
      body: `1. Open **Account → Billing**.
2. Choose **Payment method → Replace**.
3. Enter the new card and confirm with your bank if prompted.

The new card is used for the next charge. If a charge is already pending, wait for it to settle before replacing the card, or you may see two authorizations for a few days.`,
    }),
    article({
      title: 'Troubleshooting sign-in issues',
      category: catTrouble,
      pinned: true,
      weight: 90,
      views: 2104,
      helpfulYes: 121,
      helpfulNo: 9,
      body: `Most sign-in problems are one of four causes.

## The reset email never arrives
Check spam, then ask your admin to confirm your email address. Corporate mail filters sometimes quarantine reset messages.

## "Invalid email or password"
Passwords are case-sensitive. If you use a password manager, make sure it fills the right entry.

## SSO loops back to the login page
Your identity provider may not have the workspace enabled for you. Ask your admin to check the app assignment.

## Still stuck?
Open a ticket and include the exact time of the attempt and any error code shown. Never send your password.`,
    }),
    article({
      title: 'Reset a forgotten password',
      category: catTrouble,
      views: 733,
      helpfulYes: 28,
      helpfulNo: 3,
      body: `Use the **Forgot password** link on the sign-in page. The reset link is valid for 60 minutes and can be used once.

If your account was created by an agent and you have never set a password, ask an admin to send an invitation from **Settings → Teams & agents**.`,
    }),
    article({
      title: 'Connect Slack notifications',
      category: catIntegrations,
      views: 507,
      helpfulYes: 22,
      helpfulNo: 4,
      body: `1. Open **Settings → Integrations → Slack**.
2. Choose **Connect workspace** and approve the requested scopes.
3. Pick the channel that should receive new-ticket notifications.

We post a compact card for each new ticket with its reference, priority and requester. Replies stay in the helpdesk so the audit trail remains complete.`,
    }),
    article({
      title: 'Understanding SLA targets',
      category: catBilling,
      access: 'customers',
      views: 455,
      helpfulYes: 26,
      helpfulNo: 2,
      body: `Our standard support policy measures two clocks:

- **First response** — the time until a support agent sends a public reply.
- **Resolution** — the time until the ticket is marked resolved.

Both clocks run only during business hours (Monday–Friday, 09:00–17:00 US Eastern, excluding a one-hour lunch break and public holidays). While we are waiting on you or a third party, the clock pauses.

Targets by priority:

| Priority | First response | Resolution |
|---|---|---|
| Urgent (P1) | 30 min | 4 hours |
| High (P2) | 1 hour | 8 hours |
| Normal (P3) | 4 hours | 1 business day |
| Low (P4) | 8 hours | 2 business days |`,
    }),
    article({
      title: 'Export your ticket data',
      category: catBilling,
      access: 'customers',
      views: 201,
      helpfulYes: 11,
      helpfulNo: 0,
      body: `Admins can export a CSV of tickets from **Settings → Data export**. The export includes status, priority, requester, assignee, timestamps, SLA state and satisfaction.

The CSV is generated live and never cached. Spreadsheet formula injection is neutralised, so values beginning with =, +, - or @ are prefixed with an apostrophe.`,
    }),
    article({
      title: 'Service status and incident communication',
      category: catStart,
      views: 322,
      helpfulYes: 9,
      helpfulNo: 1,
      body: `During a confirmed incident we update the status page within 30 minutes and then at least every 60 minutes until resolution.

Priority-1 tickets that are symptoms of the same incident are linked to a single parent ticket so customers receive one accurate update rather than several partial ones.`,
    }),
  );

  state.savedReplies.push(
    {
      id: newId('rpl'),
      title: 'Acknowledge and set expectations',
      body: `Hi {{requester.first_name}},

Thanks for reaching out — I’m looking into this now. I’ll update you within one business day, and sooner if I find the cause.

Ticket: {{ticket.ref}}

— {{agent.first_name}}`,
      ownerId: null,
      shared: true,
      uses: 128,
      createdAt: at(now, 100 * DAY),
      updatedAt: at(now, 20 * DAY),
    },
    {
      id: newId('rpl'),
      title: 'Request more information',
      body: `Hi {{requester.first_name}},

To reproduce this on our side, could you share:

1. The exact steps you took
2. The time it happened (with timezone)
3. Any error message or screenshot

Once I have those I’ll pick this straight back up.

— {{agent.first_name}}`,
      ownerId: null,
      shared: true,
      uses: 96,
      createdAt: at(now, 95 * DAY),
      updatedAt: at(now, 18 * DAY),
    },
    {
      id: newId('rpl'),
      title: 'Billing: invoice copy',
      body: `Hi {{requester.first_name}},

I’ve attached a copy of the invoice for your records. It is also available any time under **Account → Billing → Invoices**.

If the billing details need to change for future invoices, let me know the company name, address and tax ID and I’ll update them.

— {{agent.first_name}}`,
      ownerId: null,
      shared: true,
      uses: 61,
      createdAt: at(now, 90 * DAY),
      updatedAt: at(now, 30 * DAY),
    },
    {
      id: newId('rpl'),
      title: 'Resolved — confirm and close',
      body: `Hi {{requester.first_name}},

I believe this is resolved: the change is live and I’ve verified it on our side. I’ll leave the ticket open for two business days in case anything else comes up, then close it automatically.

If the problem returns, just reply here and it will reopen.

— {{agent.first_name}}`,
      ownerId: null,
      shared: true,
      uses: 204,
      createdAt: at(now, 100 * DAY),
      updatedAt: at(now, 10 * DAY),
    },
    {
      id: newId('rpl'),
      title: 'Escalation update',
      body: `Hi {{requester.first_name}},

Quick update: I’ve escalated this to our engineering team and linked it to an open incident. I don’t have a fix ETA yet, but I’ll update you within the hour even if there is no change.

— {{agent.first_name}}`,
      ownerId: null,
      shared: true,
      uses: 47,
      createdAt: at(now, 70 * DAY),
      updatedAt: at(now, 12 * DAY),
    },
  );

  state.assignmentRules.push(
    {
      id: newId('rule'),
      name: 'Billing keywords → Billing team',
      enabled: true,
      order: 10,
      match: { subjectContains: 'invoice' },
      action: { assignTeamId: billingTeam.id },
      createdAt: at(now, 150 * DAY),
    },
    {
      id: newId('rule'),
      name: 'Urgent → Maya Chen',
      enabled: true,
      order: 20,
      match: { priority: ['urgent'] },
      action: { assignUserId: maya.id },
      createdAt: at(now, 150 * DAY),
    },
    {
      id: newId('rule'),
      name: 'Email bug reports → Engineering',
      enabled: true,
      order: 30,
      match: { category: ['bug'], channel: ['email'] },
      action: { assignTeamId: engineeringTeam.id, addTag: 'engineer-review' },
      createdAt: at(now, 120 * DAY),
    },
  );

  state.views.push({
    id: newId('view'),
    name: 'Recently resolved',
    ownerId: null,
    shared: true,
    builtin: false,
    filters: { status: ['resolved', 'closed'] },
    order: 50,
    createdAt: at(now, 60 * DAY),
  });

  const tickets = [];
  const messages = [];
  let number = state.meta.lastTicketNumber;

  function ticket(spec) {
    number += 1;
    const createdAt = at(now, spec.createdMsAgo);
    const sla = createSlaState(policy, spec.priority, createdAt);
    const requester = spec.requester;
    const assignee = spec.assignee || null;
    const team = spec.team || null;
    const firstResponseAt =
      spec.firstResponseMinsAfter != null
        ? new Date(Date.parse(createdAt) + spec.firstResponseMinsAfter * MINUTE).toISOString()
        : null;
    const resolvedAt = spec.resolvedMinsAgo != null ? at(now, spec.resolvedMinsAgo) : null;
    const ticketId = newId('tkt');
    const timeline = [
      {
        id: newId('tle'),
        at: createdAt,
        type: 'created',
        actorId: requester.id,
        actorName: requester.name,
        text: `Ticket created via ${spec.channel}.`,
      },
    ];
    if (firstResponseAt) {
      timeline.push({
        id: newId('tle'),
        at: firstResponseAt,
        type: 'first_response',
        actorId: assignee?.id || null,
        actorName: assignee?.name || 'Support',
        text: 'First public response sent.',
      });
    }
    if (spec.status === 'pending_customer' || spec.status === 'pending_third_party') {
      timeline.push({
        id: newId('tle'),
        at: at(now, spec.pausedMinsAgo || 60),
        type: 'status',
        actorId: assignee?.id || null,
        actorName: assignee?.name || 'Support',
        text: `Open → ${spec.status === 'pending_customer' ? 'Waiting on customer' : 'Waiting on 3rd party'}.`,
      });
      sla.pausedAt = at(now, spec.pausedMinsAgo || 60);
    }
    if (spec.status === 'resolved' || spec.status === 'closed') {
      timeline.push({
        id: newId('tle'),
        at: resolvedAt,
        type: 'status',
        actorId: assignee?.id || null,
        actorName: assignee?.name || 'Support',
        text: 'Resolved.',
      });
    }

    const created = new Date(createdAt).getTime();
    const ticketMessages = spec.messages.map((message, index) => {
      const author = message.from === 'customer' ? requester : message.from === 'internal' ? assignee || admin : assignee || admin;
      const atMs = message.atMsAgo != null ? now - message.atMsAgo : created + (index + 1) * 23 * MINUTE;
      return {
        id: newId('msg'),
        ticketId,
        authorId: author?.id || requester.id,
        authorName: author?.name || 'Support',
        authorRole: author?.role || 'agent',
        direction: message.from === 'customer' ? 'inbound' : 'outbound',
        visibility: message.from === 'internal' ? 'internal' : 'public',
        via: message.via || 'web',
        body: message.body,
        attachments: [],
        createdAt: new Date(Math.min(atMs, now - 2 * MINUTE)).toISOString(),
      };
    });

    // The description doubles as the first inbound message when the caller
    // did not supply one.
    if (!ticketMessages.length || spec.messages[0]?.from !== 'customer') {
      ticketMessages.unshift({
        id: newId('msg'),
        ticketId,
        authorId: requester.id,
        authorName: requester.name,
        authorRole: 'customer',
        direction: 'inbound',
        visibility: 'public',
        via: 'web',
        body: spec.description,
        attachments: [],
        createdAt,
      });
    }

    const updatedAt = ticketMessages[ticketMessages.length - 1].createdAt;

    const record = {
      id: ticketId,
      number,
      subject: spec.subject,
      description: spec.description,
      status: spec.status,
      priority: spec.priority,
      category: spec.category,
      channel: spec.channel,
      tags: spec.tags || [],
      requesterId: requester.id,
      requesterName: requester.name,
      requesterEmail: requester.email,
      assigneeId: assignee?.id || null,
      teamId: team?.id || null,
      createdAt,
      updatedAt,
      firstResponseAt,
      resolvedAt,
      closedAt: spec.status === 'closed' ? resolvedAt : null,
      resolution: resolvedAt
        ? { type: spec.resolutionType || 'solved', note: spec.resolutionNote || '', byId: assignee?.id || admin.id, at: resolvedAt }
        : null,
      satisfaction: spec.csat
        ? { score: spec.csat.score, comment: spec.csat.comment || '', at: at(now, (spec.resolvedMinsAgo || 0) - 30 * MINUTE), byId: requester.id }
        : null,
      sla,
      timeline,
    };

    tickets.push(record);
    messages.push(...ticketMessages);
    return record;
  }

  ticket({
    subject: 'Cannot connect Slack integration — OAuth window closes immediately',
    description:
      'When I click “Connect Slack” the popup opens and closes before I can approve anything. Tried Chrome and Firefox, and disabled my popup blocker. Workspace is northwind-ops.',
    requester: jordan,
    assignee: maya,
    team: supportTeam,
    status: 'open',
    priority: 'high',
    category: 'bug',
    channel: 'portal',
    createdMsAgo: 2 * DAY + 3 * HOUR,
    firstResponseMinsAfter: 42,
    tags: ['slack', 'oauth'],
    messages: [
      { from: 'customer', body: 'When I click “Connect Slack” the popup opens and closes before I can approve anything. Tried Chrome and Firefox, and disabled my popup blocker. Workspace is northwind-ops.', atMsAgo: 2 * DAY + 3 * HOUR },
      { from: 'agent', body: 'Thanks Jordan — I can see the failed OAuth attempt on our side; Slack is rejecting the redirect because the saved app manifest still points at our staging host. I’m correcting it and will confirm once the change propagates.', atMsAgo: 2 * DAY + 2 * HOUR },
      { from: 'customer', body: 'Appreciated. Is there anything I need to do on my end, or just retry later?', atMsAgo: 8 * HOUR },
      { from: 'internal', body: 'Manifest updated in prod (app A0X4). Cache invalidated at 14:12 UTC. Ask Jordan to retry after 15:00 UTC and confirm the channel picker appears.', atMsAgo: 4 * HOUR },
      { from: 'agent', body: 'Nothing needed from you — just retry after 15:00 UTC and you should see the channel picker. I’ll keep the ticket open until you confirm.', atMsAgo: 3 * HOUR },
    ],
  });

  ticket({
    subject: 'November invoice includes two seats we removed',
    description:
      'We removed two seats on 3 November but the invoice dated 1 December still charges for five seats. Can you correct it and reissue?',
    requester: priya,
    assignee: liam,
    team: billingTeam,
    status: 'open',
    priority: 'high',
    category: 'billing',
    channel: 'email',
    createdMsAgo: 1 * DAY + 5 * HOUR,
    firstResponseMinsAfter: 55,
    tags: ['invoice', 'seats'],
    messages: [
      { from: 'customer', body: 'We removed two seats on 3 November but the invoice dated 1 December still charges for five seats. Can you correct it and reissue?', atMsAgo: 1 * DAY + 5 * HOUR },
      { from: 'agent', body: 'Thanks Priya. I can see the seat reduction landed after the billing cutoff, which is why the invoice still shows five. I’ve issued a credit note for the two seats and a corrected invoice; both should arrive within the hour.', atMsAgo: 1 * DAY + 2 * HOUR },
      { from: 'customer', body: 'Got the credit note, thanks. Please confirm the corrected invoice will show the new billing address as well.', atMsAgo: 6 * HOUR },
    ],
  });

  ticket({
    subject: 'Password reset email never arrives',
    description:
      'I requested a password reset three times this morning and nothing arrives. I checked spam. My email is tom@northstar.example.',
    requester: tom,
    assignee: sofia,
    team: supportTeam,
    status: 'pending_customer',
    priority: 'normal',
    category: 'account',
    channel: 'portal',
    createdMsAgo: 3 * DAY,
    firstResponseMinsAfter: 90,
    pausedMinsAgo: 2 * HOUR,
    tags: ['password-reset'],
    messages: [
      { from: 'customer', body: 'I requested a password reset three times this morning and nothing arrives. I checked spam. My email is tom@northstar.example.', atMsAgo: 3 * DAY },
      { from: 'agent', body: 'I’ve checked our mail log and the reset messages were accepted by your mail provider, then bounced by a filter on their side. I’ve switched your account to a one-time invitation link. Can you confirm whether that one arrives?', atMsAgo: 2 * HOUR },
    ],
  });

  ticket({
    subject: 'Production API returning 502 for all /v1/events calls',
    description:
      'Since 09:14 UTC every call to /v1/events returns 502 from our load balancer. Health checks are green. This is blocking our nightly reconciliation job.',
    requester: priya,
    assignee: maya,
    team: engineeringTeam,
    status: 'open',
    priority: 'urgent',
    category: 'bug',
    channel: 'email',
    createdMsAgo: 3 * DAY + 4 * HOUR,
    firstResponseMinsAfter: null,
    tags: ['incident', 'api'],
    messages: [
      { from: 'customer', body: 'Since 09:14 UTC every call to /v1/events returns 502 from our load balancer. Health checks are green. This is blocking our nightly reconciliation job.', atMsAgo: 3 * DAY + 4 * HOUR },
      { from: 'customer', body: 'Adding a request id from the latest failure: req_7f3a91c2. Still failing.', atMsAgo: 2 * DAY + 6 * HOUR },
    ],
  });

  ticket({
    subject: 'How do I export all tickets for an audit?',
    description:
      'Our compliance team needs a CSV of all tickets from the last 12 months, including resolution notes and satisfaction scores. Is that possible in the UI?',
    requester: jordan,
    assignee: sofia,
    team: supportTeam,
    status: 'resolved',
    priority: 'low',
    category: 'question',
    channel: 'portal',
    createdMsAgo: 9 * DAY,
    firstResponseMinsAfter: 120,
    resolvedMinsAgo: 8 * DAY,
    resolutionNote: 'Pointed to Settings → Data export and confirmed the column list.',
    csat: { score: 5, comment: 'Fast and exactly what I needed.' },
    tags: ['export', 'audit'],
    messages: [
      { from: 'customer', body: 'Our compliance team needs a CSV of all tickets from the last 12 months, including resolution notes and satisfaction scores. Is that possible in the UI?', atMsAgo: 9 * DAY },
      { from: 'agent', body: 'Yes — an admin can open **Settings → Data export** and download a live CSV. It includes status, priority, requester, assignee, timestamps, SLA state and satisfaction, with formula injection neutralised for Excel. I’ve attached a sample of the header row in the portal.', atMsAgo: 8 * DAY + 6 * HOUR },
      { from: 'customer', body: 'Perfect, that covers the requirement. You can close this.', atMsAgo: 8 * DAY + 2 * HOUR },
    ],
  });

  ticket({
    subject: 'Feature request: bulk assign tickets from the list view',
    description:
      'We triage 60–80 tickets on Mondays. It would save a lot of time to select multiple rows and assign them to one agent or team in a single action.',
    requester: jordan,
    assignee: null,
    team: null,
    status: 'new',
    priority: 'normal',
    category: 'feature_request',
    channel: 'portal',
    createdMsAgo: 12 * HOUR,
    tags: ['triage', 'ux'],
    messages: [
      { from: 'customer', body: 'We triage 60–80 tickets on Mondays. It would save a lot of time to select multiple rows and assign them to one agent or team in a single action.', atMsAgo: 12 * HOUR },
    ],
  });

  ticket({
    subject: 'Charged twice for the November subscription',
    description:
      'Our card statement shows two charges of $249 on 2 November. Only one invoice exists in the billing area. Please refund the duplicate.',
    requester: tom,
    assignee: liam,
    team: billingTeam,
    status: 'pending_third_party',
    priority: 'urgent',
    category: 'billing',
    channel: 'email',
    createdMsAgo: 4 * DAY,
    firstResponseMinsAfter: 18,
    pausedMinsAgo: 5 * HOUR,
    tags: ['refund', 'duplicate-charge'],
    messages: [
      { from: 'customer', body: 'Our card statement shows two charges of $249 on 2 November. Only one invoice exists in the billing area. Please refund the duplicate.', atMsAgo: 4 * DAY },
      { from: 'agent', body: 'I can confirm one capture and one authorization on 2 November. The second is a temporary authorization from a retry — your bank should release it, but I’ve opened a case with our processor to force the release and will update you as soon as they respond.', atMsAgo: 5 * HOUR },
    ],
  });

  ticket({
    subject: 'SAML SSO with Okta — metadata URL rejected',
    description:
      'We are setting up Okta SAML and the metadata URL is rejected with “issuer mismatch”. The IdP entity ID is northwind.okta.com. Can you confirm the expected audience value?',
    requester: priya,
    assignee: sofia,
    team: supportTeam,
    status: 'open',
    priority: 'high',
    category: 'account',
    channel: 'email',
    createdMsAgo: 1 * DAY,
    firstResponseMinsAfter: 65,
    tags: ['sso', 'okta'],
    messages: [
      { from: 'customer', body: 'We are setting up Okta SAML and the metadata URL is rejected with “issuer mismatch”. The IdP entity ID is northwind.okta.com. Can you confirm the expected audience value?', atMsAgo: 1 * DAY },
      { from: 'agent', body: 'The audience must be `https://northwind.nvoos.example/saml/metadata` exactly. Your issuer can stay as the Okta entity ID. I’ve attached the metadata XML from our side so you can compare the two values.', atMsAgo: 20 * HOUR },
      { from: 'customer', body: 'That fixed the issuer check. Now Okta shows a signature validation error — I’ll send the new error details in a moment.', atMsAgo: 3 * HOUR },
    ],
  });

  ticket({
    subject: 'Webhook deliveries delayed by 10–20 minutes',
    description:
      'Webhook events for ticket.created are arriving 10–20 minutes late since Monday. We use them to trigger a PagerDuty alert, so the delay matters.',
    requester: priya,
    assignee: maya,
    team: engineeringTeam,
    status: 'resolved',
    priority: 'normal',
    category: 'bug',
    channel: 'email',
    createdMsAgo: 7 * DAY,
    firstResponseMinsAfter: 35,
    resolvedMinsAgo: 6 * DAY,
    resolutionNote: 'Worker queue was backed up by a retry storm; dead-letter handling fixed and backlog drained.',
    csat: { score: 4, comment: 'Clear communication, though the initial delay was frustrating.' },
    tags: ['webhooks', 'queue'],
    messages: [
      { from: 'customer', body: 'Webhook events for ticket.created are arriving 10–20 minutes late since Monday. We use them to trigger a PagerDuty alert, so the delay matters.', atMsAgo: 7 * DAY },
      { from: 'agent', body: 'Confirmed: a downstream retry storm filled the delivery queue. We’ve drained the backlog, added a dead-letter path and are replaying your failed deliveries. You should see a burst of events shortly — they carry the original event ids, so deduplicate by id.', atMsAgo: 6 * DAY + 3 * HOUR },
      { from: 'customer', body: 'Replay received and dedupe worked. Latency has been under 20 seconds all afternoon. Thanks.', atMsAgo: 6 * DAY },
    ],
  });

  ticket({
    subject: 'Cannot upload CSV larger than 5 MB',
    description:
      'Importing a contact CSV fails at 5 MB with “payload too large”. The file is 7.2 MB and under our plan limit according to the docs.',
    requester: jordan,
    assignee: null,
    team: null,
    status: 'open',
    priority: 'low',
    category: 'bug',
    channel: 'portal',
    createdMsAgo: 5 * HOUR,
    tags: ['upload', 'import'],
    messages: [
      { from: 'customer', body: 'Importing a contact CSV fails at 5 MB with “payload too large”. The file is 7.2 MB and under our plan limit according to the docs.', atMsAgo: 5 * HOUR },
    ],
  });

  ticket({
    subject: 'What is the data retention policy for closed tickets?',
    description:
      'Our legal team is reviewing vendor contracts. How long do you retain closed tickets, attachments and customer contact details?',
    requester: priya,
    assignee: admin,
    team: supportTeam,
    status: 'pending_customer',
    priority: 'normal',
    category: 'question',
    channel: 'portal',
    createdMsAgo: 6 * DAY,
    firstResponseMinsAfter: 240,
    pausedMinsAgo: 1 * DAY,
    tags: ['legal', 'retention'],
    messages: [
      { from: 'customer', body: 'Our legal team is reviewing vendor contracts. How long do you retain closed tickets, attachments and customer contact details?', atMsAgo: 6 * DAY },
      { from: 'agent', body: 'Our default retention is 730 days after closure for tickets, messages and attachments, and contact details are deleted with the ticket. An admin can shorten this. I’ve attached the data-processing addendum; can you confirm whether 730 days matches your policy or you need a shorter window?', atMsAgo: 1 * DAY },
    ],
  });

  ticket({
    subject: 'Mobile app crashes on launch after the 4.8 update',
    description:
      'The iOS app crashes immediately after the splash screen since updating to 4.8. Reinstalling did not help. iPhone 15, iOS 18.2.',
    requester: tom,
    assignee: maya,
    team: supportTeam,
    status: 'open',
    priority: 'urgent',
    category: 'bug',
    channel: 'portal',
    createdMsAgo: 6 * HOUR,
    firstResponseMinsAfter: 22,
    tags: ['mobile', 'ios', 'crash'],
    messages: [
      { from: 'customer', body: 'The iOS app crashes immediately after the splash screen since updating to 4.8. Reinstalling did not help. iPhone 15, iOS 18.2.', atMsAgo: 6 * HOUR },
      { from: 'agent', body: 'Thanks for the detail. We have two crash reports matching this build and a fix is in review. Could you confirm whether the app was installed via the App Store or TestFlight? That determines which build we roll the fix to first.', atMsAgo: 5 * HOUR },
      { from: 'customer', body: 'App Store. Happy to test a TestFlight build if that speeds it up.', atMsAgo: 40 * MINUTE },
    ],
  });

  ticket({
    subject: 'Refund status for duplicate charge',
    description: 'Following up on the duplicate charge case from last week — has the processor released the authorization yet?',
    requester: tom,
    assignee: liam,
    team: billingTeam,
    status: 'pending_third_party',
    priority: 'high',
    category: 'billing',
    channel: 'portal',
    createdMsAgo: 2 * DAY,
    firstResponseMinsAfter: 40,
    pausedMinsAgo: 20 * HOUR,
    tags: ['refund', 'follow-up'],
    messages: [
      { from: 'customer', body: 'Following up on the duplicate charge case from last week — has the processor released the authorization yet?', atMsAgo: 2 * DAY },
      { from: 'agent', body: 'Not yet. The processor quoted 3–5 business days and we are on day three. I’ve escalated the case with them and will notify you the moment it clears.', atMsAgo: 20 * HOUR },
    ],
  });

  ticket({
    subject: 'Need an invoice with our VAT number',
    description: 'Please add VAT number NL842190331B01 to all future invoices and reissue the November invoice.',
    requester: priya,
    assignee: liam,
    team: billingTeam,
    status: 'resolved',
    priority: 'normal',
    category: 'billing',
    channel: 'email',
    createdMsAgo: 14 * DAY,
    firstResponseMinsAfter: 75,
    resolvedMinsAgo: 13 * DAY,
    resolutionNote: 'VAT number added to the billing profile; November invoice reissued.',
    csat: { score: 5, comment: '' },
    tags: ['invoice', 'vat'],
    messages: [
      { from: 'customer', body: 'Please add VAT number NL842190331B01 to all future invoices and reissue the November invoice.', atMsAgo: 14 * DAY },
      { from: 'agent', body: 'Added to the billing profile and reissued November with the VAT number shown. The PDF is in your billing area now.', atMsAgo: 13 * DAY },
    ],
  });

  ticket({
    subject: 'What are the API rate limits for the events endpoint?',
    description: 'We are planning a backfill and need to know the per-minute and daily limits for GET /v1/events.',
    requester: priya,
    assignee: sofia,
    team: supportTeam,
    status: 'closed',
    priority: 'normal',
    category: 'question',
    channel: 'email',
    createdMsAgo: 21 * DAY,
    firstResponseMinsAfter: 60,
    resolvedMinsAgo: 20 * DAY,
    resolutionNote: 'Shared limits and recommended backfill pattern.',
    csat: { score: 4, comment: 'Useful, though I had to ask twice for the burst limit.' },
    tags: ['api', 'rate-limits'],
    messages: [
      { from: 'customer', body: 'We are planning a backfill and need to know the per-minute and daily limits for GET /v1/events.', atMsAgo: 21 * DAY },
      { from: 'agent', body: 'Standard plan: 600 requests/minute and 250,000/day, with a burst of 50 concurrent connections. For backfills use cursor pagination with a 200 ms delay between pages; the cursor is stable for 24 hours.', atMsAgo: 20 * DAY + 2 * HOUR },
    ],
  });

  ticket({
    subject: 'Feature request: saved views shared with a team',
    description: 'We would like to share a filtered view with the billing team only, not the whole workspace.',
    requester: jordan,
    assignee: null,
    team: null,
    status: 'new',
    priority: 'low',
    category: 'feature_request',
    channel: 'portal',
    createdMsAgo: 3 * DAY,
    tags: ['views', 'teams'],
    messages: [
      { from: 'customer', body: 'We would like to share a filtered view with the billing team only, not the whole workspace.', atMsAgo: 3 * DAY },
    ],
  });

  ticket({
    subject: 'Email notifications stopped after changing our domain',
    description:
      'Since we changed our sending domain on Friday, agents no longer receive new-ticket emails. Portal notifications still work.',
    requester: priya,
    assignee: sofia,
    team: supportTeam,
    status: 'open',
    priority: 'high',
    category: 'bug',
    channel: 'email',
    createdMsAgo: 2 * DAY + 8 * HOUR,
    firstResponseMinsAfter: 110,
    tags: ['email', 'notifications', 'dns'],
    messages: [
      { from: 'customer', body: 'Since we changed our sending domain on Friday, agents no longer receive new-ticket emails. Portal notifications still work.', atMsAgo: 2 * DAY + 8 * HOUR },
      { from: 'agent', body: 'The new domain’s SPF record is missing our mail provider, so the messages are being rejected at the recipient gateway. I’ve sent the exact DNS records to add. Once they propagate, I’ll replay the failed notifications.', atMsAgo: 1 * DAY + 4 * HOUR },
      { from: 'customer', body: 'DNS updated about an hour ago. Should we expect the replay automatically?', atMsAgo: 2 * HOUR },
    ],
  });

  ticket({
    subject: 'Change workspace timezone to Asia/Singapore',
    description: 'Our support team is now based in Singapore. Please switch the workspace default timezone and business hours.',
    requester: jordan,
    assignee: admin,
    team: supportTeam,
    status: 'resolved',
    priority: 'normal',
    category: 'account',
    channel: 'portal',
    createdMsAgo: 18 * DAY,
    firstResponseMinsAfter: 30,
    resolvedMinsAgo: 17 * DAY,
    resolutionNote: 'Created a Singapore business-hours policy and made it the default.',
    csat: { score: 5, comment: 'Very quick.' },
    tags: ['timezone', 'business-hours'],
    messages: [
      { from: 'customer', body: 'Our support team is now based in Singapore. Please switch the workspace default timezone and business hours.', atMsAgo: 18 * DAY },
      { from: 'agent', body: 'Done — the default policy now uses Asia/Singapore, Monday–Friday 09:00–18:00 with a 12:30–13:30 break. Existing open tickets keep their original policy until they are reopened, which keeps historical SLA reporting accurate.', atMsAgo: 17 * DAY },
    ],
  });

  ticket({
    subject: 'Zapier trigger not firing for new tickets',
    description: 'Our Zapier “New ticket” trigger has not fired since we rotated the API key. Is there a reconnect step?',
    requester: priya,
    assignee: maya,
    team: engineeringTeam,
    status: 'open',
    priority: 'normal',
    category: 'integrations',
    channel: 'email',
    createdMsAgo: 10 * HOUR,
    firstResponseMinsAfter: 48,
    tags: ['zapier', 'api-key'],
    messages: [
      { from: 'customer', body: 'Our Zapier “New ticket” trigger has not fired since we rotated the API key. Is there a reconnect step?', atMsAgo: 10 * HOUR },
      { from: 'agent', body: 'Yes — in Zapier open the connection, choose **Reconnect**, and paste the new key. Triggers created before the rotation keep the old credential until reconnected. I’ve verified your new key has the events:read scope.', atMsAgo: 9 * HOUR },
    ],
  });

  ticket({
    subject: 'Refund request for annual plan downgrade',
    description:
      'We downgraded from Enterprise to Growth mid-term. Finance is asking whether the unused portion is refunded pro rata.',
    requester: jordan,
    assignee: liam,
    team: billingTeam,
    status: 'pending_customer',
    priority: 'high',
    category: 'billing',
    channel: 'portal',
    createdMsAgo: 8 * DAY,
    firstResponseMinsAfter: 50,
    pausedMinsAgo: 3 * DAY,
    tags: ['refund', 'downgrade'],
    messages: [
      { from: 'customer', body: 'We downgraded from Enterprise to Growth mid-term. Finance is asking whether the unused portion is refunded pro rata.', atMsAgo: 8 * DAY },
      { from: 'agent', body: 'Annual plans are refunded pro rata only within the first 30 days; after that the downgrade takes effect at renewal. Your renewal date is 14 March. If finance needs an exception, I can pass it to our billing lead — can you confirm the amount you expected?', atMsAgo: 3 * DAY },
    ],
  });

  ticket({
    subject: 'Weekly summary report missing resolved count',
    description: 'The Monday email report shows created and open counts but the resolved column is always blank.',
    requester: priya,
    assignee: maya,
    team: supportTeam,
    status: 'resolved',
    priority: 'low',
    category: 'bug',
    channel: 'email',
    createdMsAgo: 25 * DAY,
    firstResponseMinsAfter: 180,
    resolvedMinsAgo: 24 * DAY,
    resolutionNote: 'Report query fixed; resolved count now included.',
    csat: { score: 4, comment: '' },
    tags: ['reports'],
    messages: [
      { from: 'customer', body: 'The Monday email report shows created and open counts but the resolved column is always blank.', atMsAgo: 25 * DAY },
      { from: 'agent', body: 'The report was filtering on a deprecated status value. Fixed and backfilled; this Monday’s email will include resolved counts for the current period.', atMsAgo: 24 * DAY },
    ],
  });

  ticket({
    subject: 'Security questionnaire for procurement review',
    description:
      'Our procurement team needs a completed security questionnaire (CAIQ) and a copy of your SOC 2 Type II report before renewal.',
    requester: priya,
    assignee: admin,
    team: supportTeam,
    status: 'open',
    priority: 'high',
    category: 'account',
    channel: 'email',
    createdMsAgo: 1 * DAY + 10 * HOUR,
    firstResponseMinsAfter: 95,
    tags: ['security', 'compliance', 'soc2'],
    messages: [
      { from: 'customer', body: 'Our procurement team needs a completed security questionnaire (CAIQ) and a copy of your SOC 2 Type II report before renewal.', atMsAgo: 1 * DAY + 10 * HOUR },
      { from: 'agent', body: 'I’ve attached the completed CAIQ and the latest SOC 2 Type II under NDA. The report covers the period ending 30 September. If procurement needs the bridge letter for the current period, tell me and I’ll request it.', atMsAgo: 1 * DAY + 4 * HOUR },
      { from: 'internal', body: 'Bridge letter request sent to compliance (ticket SEC-4412). Typical turnaround two business days.', atMsAgo: 20 * HOUR },
    ],
  });

  ticket({
    subject: 'CSV export fails with a 500 error',
    description:
      'Clicking “Export CSV” in settings returns a 500 after about 30 seconds. We have around 40,000 tickets in the workspace.',
    requester: jordan,
    assignee: maya,
    team: engineeringTeam,
    status: 'open',
    priority: 'urgent',
    category: 'bug',
    channel: 'portal',
    createdMsAgo: 90 * MINUTE,
    firstResponseMinsAfter: 15,
    tags: ['export', '500', 'performance'],
    messages: [
      { from: 'customer', body: 'Clicking “Export CSV” in settings returns a 500 after about 30 seconds. We have around 40,000 tickets in the workspace.', atMsAgo: 90 * MINUTE },
      { from: 'agent', body: 'Reproduced. The export is timing out while loading message previews for the whole account. I’ve filed it as a performance bug and asked engineering to stream the CSV instead of buffering. Workaround for today: filter by date range and export in monthly chunks.', atMsAgo: 70 * MINUTE },
    ],
  });

  ticket({
    subject: 'How do I invite a customer to the portal?',
    description: 'We want a customer to track a ticket without creating an agent account. What is the right flow?',
    requester: jordan,
    assignee: sofia,
    team: supportTeam,
    status: 'closed',
    priority: 'low',
    category: 'question',
    channel: 'portal',
    createdMsAgo: 30 * DAY,
    firstResponseMinsAfter: 45,
    resolvedMinsAgo: 29 * DAY,
    resolutionNote: 'Explained portal invitation flow.',
    csat: { score: 5, comment: '' },
    tags: ['portal', 'invite'],
    messages: [
      { from: 'customer', body: 'We want a customer to track a ticket without creating an agent account. What is the right flow?', atMsAgo: 30 * DAY },
      { from: 'agent', body: 'Create the ticket with their email as the requester. The portal sends a secure invitation link the first time they visit; they set a password and then see only their own tickets. You never create an agent account for them.', atMsAgo: 29 * DAY },
    ],
  });

  state.tickets.push(...tickets);
  state.messages.push(...messages);
  state.meta.lastTicketNumber = number;

  state.audit.push({
    id: `aud_${++state.counters.audit}`,
    at: nowIso(),
    actorId: admin.id,
    action: 'workspace.seeded',
    objectType: 'workspace',
    objectId: null,
    detail: { tickets: tickets.length, articles: state.articles.length },
    ip: '127.0.0.1',
  });
}
