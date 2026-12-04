// SPDX-License-Identifier: MIT
/**
 * @fileoverview Knowledge base: browse, search, read, vote and (for staff) author articles.
 * Article bodies render through the safe Markdown subset in lib/markdown.js.
 */

import { api } from '../lib/api.js';
import { state, isStaff, isAdmin, navigate } from '../lib/session.js';
import {
  h,
  mount,
  icon,
  loadingBlock,
  errorBlock,
  emptyState,
  formatDateTime,
  toast,
  openModal,
  confirmAction,
} from '../lib/dom.js';
import { markdownElement } from '../lib/markdown.js';

const ACCESS_LABELS = { public: 'Public', customers: 'Signed-in customers', private: 'Staff only' };
const STATUS_LABELS = { draft: 'Draft', published: 'Published', archived: 'Archived' };

export async function renderKb(ctx) {
  if (ctx.params.slug) return renderArticle(ctx);

  const container = ctx.container;
  const query = ctx.query;
  const filters = {
    q: query.get('q') || '',
    category: query.get('category') || '',
    status: isStaff() ? query.get('status') || 'published' : 'published',
  };

  let categories = [];
  let articles = [];
  let loading = true;
  let error = null;

  const searchInput = h('input', {
    class: 'input',
    type: 'search',
    value: filters.q,
    placeholder: 'Search articles…',
    attrs: { 'aria-label': 'Search articles' },
  });
  const searchForm = h(
    'form',
    {
      class: 'search-box',
      on: {
        submit: (event) => {
          event.preventDefault();
          applyFilters();
        },
      },
    },
    icon('search', 16),
    searchInput,
  );

  const categorySelect = h(
    'select',
    { class: 'select filter-select', attrs: { 'aria-label': 'Filter by category' } },
    h('option', { value: '', text: 'All categories' }),
    [],
  );
  categorySelect.addEventListener('change', () => {
    filters.category = categorySelect.value;
    applyFilters();
  });

  const statusSelect = isStaff()
    ? h(
        'select',
        { class: 'select filter-select', attrs: { 'aria-label': 'Filter by status' } },
        [
          ['published', 'Published'],
          ['draft', 'Drafts'],
          ['archived', 'Archived'],
          ['', 'All statuses'],
        ].map(([value, label]) => h('option', { value, text: label, selected: filters.status === value })),
      )
    : null;
  if (statusSelect) {
    statusSelect.addEventListener('change', () => {
      filters.status = statusSelect.value;
      applyFilters();
    });
  }

  function applyFilters() {
    const params = new URLSearchParams();
    if (searchInput.value.trim()) params.set('q', searchInput.value.trim());
    if (filters.category) params.set('category', filters.category);
    if (isStaff() && filters.status) params.set('status', filters.status);
    navigate(`/kb${params.toString() ? `?${params.toString()}` : ''}`);
  }

  const listSlot = h('div');
  const newArticleButton = isStaff()
    ? h(
        'button',
        { class: 'btn btn--primary', attrs: { type: 'button' }, on: { click: () => openEditor(null, categories) } },
        icon('plus', 16),
        'New article',
      )
    : null;

  mount(
    container,
    h(
      'div',
      { class: 'kb-page' },
      h(
        'div',
        { class: 'page-header' },
        h(
          'div',
          { class: 'page-header-main' },
          h('h1', { class: 'page-title', text: 'Knowledge base' }),
          h('p', { class: 'page-subtitle', text: 'Answers for customers, and the source of truth for the support team.' }),
        ),
        h('div', { class: 'page-actions' }, newArticleButton),
      ),
      h('div', { class: 'kb-toolbar' }, searchForm, categorySelect, statusSelect),
      h(
        'div',
        { class: 'kb-category-grid', attrs: { 'aria-label': 'Categories' } },
        h(
          'button',
          {
            class: ['kb-category-card', filters.category === '' ? 'is-active' : ''],
            attrs: { type: 'button' },
            on: {
              click: () => {
                filters.category = '';
                categorySelect.value = '';
                applyFilters();
              },
            },
          },
          h('span', { text: 'All articles' }),
        ),
      ),
      listSlot,
    ),
  );

  const categoryGrid = container.querySelector('.kb-category-grid');

  async function load() {
    loading = true;
    mount(listSlot, h('div', { class: 'card' }, loadingBlock('Loading articles…')));
    try {
      const params = new URLSearchParams();
      if (filters.q) params.set('q', filters.q);
      if (filters.category) params.set('category', filters.category);
      if (isStaff() && filters.status) params.set('status', filters.status);
      params.set('limit', '100');
      const [categoryData, articleData] = await Promise.all([
        api.get('/api/v1/kb/categories'),
        api.get(`/api/v1/kb/articles?${params.toString()}`),
      ]);
      if (!ctx.isCurrent()) return;
      categories = categoryData.categories || [];
      articles = articleData.articles || [];

      mount(
        categoryGrid,
        h(
          'button',
          {
            class: ['kb-category-card', filters.category === '' ? 'is-active' : ''],
            attrs: { type: 'button' },
            on: { click: () => { filters.category = ''; categorySelect.value = ''; applyFilters(); } },
          },
          h('span', { text: 'All articles' }),
          h('span', { class: 'kb-category-count', text: `${articles.length} showing` }),
        ),
        categories.map((category) =>
          h(
            'button',
            {
              class: ['kb-category-card', filters.category === category.id ? 'is-active' : ''],
              attrs: { type: 'button' },
              on: {
                click: () => {
                  filters.category = category.id;
                  categorySelect.value = category.id;
                  applyFilters();
                },
              },
            },
            h('span', { text: category.name }),
            h('span', { class: 'kb-category-count', text: `${category.articleCount} article${category.articleCount === 1 ? '' : 's'}` }),
          ),
        ),
      );
      mount(
        categorySelect,
        h('option', { value: '', text: 'All categories' }),
        categories.map((category) => h('option', { value: category.id, text: category.name, selected: filters.category === category.id })),
      );

      loading = false;
      renderList();
    } catch (requestError) {
      if (!ctx.isCurrent()) return;
      loading = false;
      error = requestError.message;
      mount(listSlot, errorBlock(error, { retry: load }));
    }
  }

  function renderList() {
    if (!articles.length) {
      mount(
        listSlot,
        emptyState({
          iconName: 'book',
          title: filters.q ? 'No articles match that search' : 'No articles yet',
          body: filters.q
            ? 'Try a different phrase, or browse a category instead.'
            : 'Publish a few answers to deflect the most common requests.',
          action: isStaff()
            ? h('button', { class: 'btn btn--primary', attrs: { type: 'button' }, on: { click: () => openEditor(null, categories) } }, 'Write the first article')
            : null,
        }),
      );
      return;
    }
    mount(
      listSlot,
      h(
        'div',
        { class: 'article-list' },
        articles.map((article) =>
          h(
            'a',
            { class: 'article-row', href: `#/kb/${article.slug}` },
            h('span', { class: 'article-row-title', text: article.title }),
            h('span', { class: 'article-row-excerpt', text: article.excerpt }),
            h(
              'span',
              { class: 'article-row-meta' },
              h('span', { class: 'tag', text: article.categoryName }),
              h('span', { text: ACCESS_LABELS[article.access] || article.access }),
              isStaff() ? h('span', { text: STATUS_LABELS[article.status] || article.status }) : null,
              h('span', { text: `${article.views} view${article.views === 1 ? '' : 's'}` }),
            ),
          ),
        ),
      ),
    );
  }

  // Article editing is defined at module scope so a direct article link can
  // open the editor even when the list view was never rendered.

  kbCategoriesCache = categories;
  await load();
}

let kbCategoriesCache = [];

function openEditor(existing = null, categories = kbCategoriesCache) {
  const title = h('input', { class: 'input', value: existing?.title || '', attrs: { maxlength: '160', required: '' } });
  const category = h(
    'select',
    { class: 'select' },
    h('option', { value: '', text: 'Uncategorized' }),
    categories.map((entry) => h('option', { value: entry.id, text: entry.name, selected: existing?.categoryId === entry.id })),
  );
  const access = h(
    'select',
    { class: 'select' },
    ['public', 'customers', 'private'].map((key) =>
      h('option', { value: key, text: ACCESS_LABELS[key], selected: (existing?.access || 'public') === key }),
    ),
  );
  const status = h(
    'select',
    { class: 'select' },
    ['draft', 'published'].map((key) =>
      h('option', { value: key, text: STATUS_LABELS[key], selected: (existing?.status || 'draft') === key }),
    ),
  );
  const weight = h('input', { class: 'input', type: 'number', value: String(existing?.weight || 0) });
  const pinned = h('input', { type: 'checkbox', checked: Boolean(existing?.pinned) });
  const body = h('textarea', {
    class: 'textarea',
    value: existing?.body || '',
    attrs: { rows: '14', required: '', placeholder: 'Markdown supported: **bold**, *italic*, lists, tables, code blocks and links.' },
  });
  const errorBox = h('div', { class: 'form-error', attrs: { role: 'alert', hidden: true } });

  const form = h(
    'form',
    {
      on: {
        submit: async (event) => {
          event.preventDefault();
          errorBox.hidden = true;
          const payload = {
            title: title.value.trim(),
            body: body.value,
            categoryId: category.value || null,
            access: access.value,
            status: status.value,
            weight: Number(weight.value) || 0,
            pinned: pinned.checked,
          };
          try {
            const data = existing
              ? await api.patch(`/api/v1/kb/articles/${encodeURIComponent(existing.id)}`, payload)
              : await api.post('/api/v1/kb/articles', payload);
            toast(existing ? 'Article updated.' : 'Article created.', 'success');
            close();
            if (data.article) navigate(`/kb/${data.article.slug}`);
            else navigate('/kb');
          } catch (requestError) {
            errorBox.textContent = requestError.message;
            errorBox.hidden = false;
          }
        },
      },
    },
    h('div', { class: 'form-grid' },
      h('div', { class: 'field field--full' }, h('label', { class: 'label', text: 'Title' }), title),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Category' }), category),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Access' }), access),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Status' }), status),
      h('div', { class: 'field' }, h('label', { class: 'label', text: 'Weight' }), weight, h('p', { class: 'hint', text: 'Heavier articles sort first within a category.' })),
      h('div', { class: 'field' }, h('label', { class: 'checkbox' }, pinned, 'Pin on the knowledge-base home')),
    ),
    h('div', { class: 'field' }, h('label', { class: 'label', text: 'Body' }), body),
    errorBox,
    h(
      'div',
      { class: 'row' },
      h('button', { class: 'btn btn--primary', attrs: { type: 'submit' } }, existing ? 'Save changes' : 'Create article'),
      h('button', { class: 'btn btn--ghost', attrs: { type: 'button' }, on: { click: () => close() } }, 'Cancel'),
    ),
  );

  const { close } = openModal({
    title: existing ? 'Edit article' : 'New article',
    subtitle: 'Customers see published articles matching the access tier.',
    body: form,
    wide: true,
  });
}

async function renderArticle(ctx) {
  const container = ctx.container;
  mount(container, loadingBlock('Loading article…'));
  let article;
  try {
    const data = await api.get(`/api/v1/kb/articles/${encodeURIComponent(ctx.params.slug)}`);
    article = data.article;
  } catch (error) {
    if (!ctx.isCurrent()) return;
    mount(
      container,
      h(
        'div',
        { class: 'kb-page' },
        h('a', { class: 'ticket-back', href: '#/kb' }, icon('arrowLeft', 16), 'Back to knowledge base'),
        errorBlock(error.message, { retry: () => renderArticle(ctx) }),
      ),
    );
    return;
  }
  if (!ctx.isCurrent()) return;

  const voteSlot = h('div', { class: 'vote-row' });

  function renderVotes() {
    mount(
      voteSlot,
      h('span', { class: 'muted small', text: 'Was this helpful?' }),
      h(
        'button',
        {
          class: 'btn btn--secondary btn--sm',
          attrs: { type: 'button' },
          on: { click: () => vote(true) },
        },
        icon('check', 14),
        `Yes (${article.helpfulYes})`,
      ),
      h(
        'button',
        {
          class: 'btn btn--secondary btn--sm',
          attrs: { type: 'button' },
          on: { click: () => vote(false) },
        },
        icon('x', 14),
        `No (${article.helpfulNo})`,
      ),
    );
  }

  async function vote(helpful) {
    try {
      const data = await api.post(`/api/v1/kb/articles/${encodeURIComponent(article.id)}/vote`, { helpful });
      article.helpfulYes = data.helpfulYes;
      article.helpfulNo = data.helpfulNo;
      renderVotes();
      toast('Thanks for the feedback.', 'success');
    } catch (error) {
      toast(error.message, 'error');
    }
  }

  renderVotes();

  const actions = h(
    'div',
    { class: 'article-actions' },
    h('a', { class: 'btn btn--ghost btn--sm', href: '#/kb' }, icon('arrowLeft', 14), 'Back'),
    isStaff()
      ? h(
          'button',
          {
            class: 'btn btn--secondary btn--sm',
            attrs: { type: 'button' },
            on: {
              click: async () => {
                let options = kbCategoriesCache;
                if (!options.length) {
                  try {
                    options = (await api.get('/api/v1/kb/categories')).categories || [];
                    kbCategoriesCache = options;
                  } catch {
                    options = [];
                  }
                }
                openEditor(article, options);
              },
            },
          },
          icon('edit', 14),
          'Edit',
        )
      : null,
    isAdmin() && article.status !== 'archived'
      ? h(
          'button',
          {
            class: 'btn btn--ghost btn--sm',
            attrs: { type: 'button' },
            on: {
              click: async () => {
                if (!(await confirmAction({ title: 'Archive article', message: 'The article disappears from the knowledge base but keeps its links in old tickets.', confirmLabel: 'Archive', danger: true }))) return;
                try {
                  await api.del(`/api/v1/kb/articles/${encodeURIComponent(article.id)}`);
                  toast('Article archived.', 'success');
                  navigate('/kb');
                } catch (error) {
                  toast(error.message, 'error');
                }
              },
            },
          },
          icon('archive', 14),
          'Archive',
        )
      : null,
    voteSlot,
  );

  mount(
    container,
    h(
      'div',
      { class: 'kb-page' },
      h(
        'article',
        { class: 'article' },
        h(
          'header',
          { class: 'article-header' },
          h(
            'div',
            { class: 'article-meta' },
            h('span', { class: 'tag', text: article.categoryName }),
            h('span', { text: ACCESS_LABELS[article.access] || article.access }),
            isStaff() ? h('span', { class: 'pill pill--neutral', text: STATUS_LABELS[article.status] || article.status }) : null,
          ),
          h('h1', { class: 'article-title', text: article.title }),
          h(
            'div',
            { class: 'article-meta' },
            h('span', { text: `Updated ${formatDateTime(article.updatedAt)}` }),
            h('span', { class: 'dot', text: `${article.views} view${article.views === 1 ? '' : 's'}` }),
            article.author ? h('span', { class: 'dot', text: `By ${article.author.name}` }) : null,
          ),
        ),
        markdownElement(article.body),
        actions,
      ),
    ),
  );
}
