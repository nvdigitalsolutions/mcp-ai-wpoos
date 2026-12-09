// SPDX-License-Identifier: MIT
/**
 * @fileoverview Sign-in and first-run setup. The same screen handles both so a fresh
 * workspace has a single obvious entry point.
 */

import { api, setCsrf } from '../lib/api.js';
import { state } from '../lib/session.js';
import { h, icon, toast } from '../lib/dom.js';

const DEMO = [
  { label: 'Admin — Avery Morgan', email: 'admin@demo.nvoos.local', password: 'demo-admin-123' },
  { label: 'Agent — Maya Chen', email: 'maya@demo.nvoos.local', password: 'demo-agent-123' },
  { label: 'Customer — Jordan Lee', email: 'jordan@demo.nvoos.local', password: 'demo-customer-123' },
];

export function renderLogin({ setup = false, demo = false, onAuthenticated }) {
  setCsrf(state.csrf);
  const errorBox = h('div', { class: 'form-error', attrs: { role: 'alert', hidden: true } });
  const submitButton = h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, setup ? 'Create workspace' : 'Sign in');

  const field = (label, input, hint) =>
    h('div', { class: 'field' }, h('label', { class: 'label', text: label }), input, hint ? h('p', { class: 'hint', text: hint }) : null);

  const workspaceInput = h('input', {
    class: 'input',
    name: 'workspaceName',
    attrs: { autocomplete: 'organization', placeholder: 'Northwind Cloud Support', maxlength: '80' },
  });
  const nameInput = h('input', {
    class: 'input',
    name: 'name',
    attrs: { autocomplete: 'name', placeholder: 'Avery Morgan', required: '', maxlength: '120' },
  });
  const emailInput = h('input', {
    class: 'input',
    name: 'email',
    type: 'email',
    attrs: { autocomplete: 'username', placeholder: 'you@company.com', required: '' },
  });
  const passwordInput = h('input', {
    class: 'input',
    name: 'password',
    type: 'password',
    attrs: {
      autocomplete: setup ? 'new-password' : 'current-password',
      placeholder: setup ? 'At least 10 characters' : 'Your password',
      required: '',
      minlength: setup ? '10' : undefined,
    },
  });

  const demoBox =
    !setup && demo
      ? h(
          'div',
          { class: 'demo-box' },
          h('p', { class: 'demo-box-title', text: 'Demo workspaces' }),
          DEMO.map((account) =>
            h(
              'button',
              {
                class: 'demo-account',
                attrs: { type: 'button' },
                on: {
                  click: () => {
                    emailInput.value = account.email;
                    passwordInput.value = account.password;
                    passwordInput.focus();
                    toast(`Filled credentials for ${account.label}.`, 'success');
                  },
                },
              },
              h('span', { text: account.label }),
              h('code', { text: account.email }),
            ),
          ),
          h('p', { class: 'hint', text: 'Passwords are seeded only when NVOOS_HELPDESK_DEMO is enabled.' }),
        )
      : null;

  const form = h(
    'form',
    {
      class: 'auth-form',
      on: {
        submit: async (event) => {
          event.preventDefault();
          errorBox.hidden = true;
          submitButton.disabled = true;
          submitButton.textContent = setup ? 'Creating…' : 'Signing in…';
          try {
            const payload = setup
              ? {
                  workspaceName: workspaceInput.value.trim() || 'NV oOS Helpdesk',
                  name: nameInput.value.trim(),
                  email: emailInput.value.trim(),
                  password: passwordInput.value,
                }
              : {
                  email: emailInput.value.trim(),
                  password: passwordInput.value,
                };
            const data = await api.post(setup ? '/api/v1/setup' : '/api/v1/login', payload);
            setCsrf(data.csrfToken);
            onAuthenticated({
              user: data.user,
              csrf: data.csrfToken,
              workspaceName: data.workspaceName,
            });
          } catch (error) {
            errorBox.textContent = error.message || 'Sign-in failed.';
            errorBox.hidden = false;
            passwordInput.focus();
            passwordInput.select();
          } finally {
            submitButton.disabled = false;
            submitButton.textContent = setup ? 'Create workspace' : 'Sign in';
          }
        },
      },
    },
    setup ? field('Workspace name', workspaceInput, 'Shown in the app header. You can change it later.') : null,
    setup ? field('Your name', nameInput) : null,
    field(setup ? 'Admin email' : 'Email', emailInput),
    field(
      'Password',
      passwordInput,
      setup ? 'Use a passphrase of at least 10 characters. Length beats complexity.' : null,
    ),
    errorBox,
    h('div', { class: 'row' }, submitButton),
    setup ? h('p', { class: 'hint', text: 'You can add agents, teams, SLA policies and articles after signing in.' }) : null,
    demoBox,
  );

  const aside = h(
    'aside',
    { class: 'auth-aside' },
    h(
      'div',
      null,
      h(
        'div',
        { class: 'auth-brand' },
        h('img', { class: 'brand-mark', src: 'favicon.svg', alt: '' }),
        h('span', { text: 'NV oOS Helpdesk' }),
      ),
      h('h1', { class: 'auth-headline', text: 'Support that stays accountable.' }),
      h('p', {
        class: 'auth-copy',
        text: 'An agent inbox, customer portal and knowledge base built around real business-hours SLAs — not vanity dashboards.',
      }),
      h(
        'ul',
        { class: 'auth-features' },
        h('li', null, icon('clock', 18), h('span', { text: 'First-response and resolution targets per priority, with holidays, breaks and pause states.' })),
        h('li', null, icon('users', 18), h('span', { text: 'Round-robin assignment rules, teams, saved replies and private internal notes.' })),
        h('li', null, icon('book', 18), h('span', { text: 'A customer-facing knowledge base with public, signed-in and private access tiers.' })),
        h('li', null, icon('shield', 18), h('span', { text: 'Role-scoped data, CSRF protection, audit trail and no third-party trackers.' })),
      ),
    ),
    h('p', { class: 'auth-foot', text: 'Self-hosted on Cloudways Velocity · zero runtime dependencies' }),
  );

  return h(
    'div',
    { class: 'auth' },
    aside,
    h(
      'main',
      { class: 'auth-main' },
      h(
        'div',
        { class: 'auth-card' },
        h('h1', { text: setup ? 'Create your workspace' : 'Sign in' }),
        h('p', {
          class: 'hint',
          text: setup
            ? 'This first account becomes the workspace administrator.'
            : 'Use your helpdesk account. Customers see only their own tickets.',
        }),
        form,
      ),
    ),
  );
}
