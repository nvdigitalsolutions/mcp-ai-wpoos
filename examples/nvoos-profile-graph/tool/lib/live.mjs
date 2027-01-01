// SPDX-License-Identifier: MIT
/**
 * @fileoverview Fail-soft live metrics for the profile graph (build-time only).
 *
 * Invariant: every call is public-data, timed out and individually caught —
 * a missing metric is `null`, never a failed build. Runs in GitHub Actions or
 * a developer machine; the explorer itself never calls these endpoints.
 */

const USER_AGENT = 'nvoos-profile-graph/0.1 (+https://github.com/nvdigitalsolutions)';
const TIMEOUT_MS = 15000;

export async function fetchJson(url, { token, headers = {}, timeout = TIMEOUT_MS } = {}) {
  try {
    const response = await fetch(url, {
      headers: {
        Accept: 'application/json',
        'User-Agent': USER_AGENT,
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...headers,
      },
      signal: AbortSignal.timeout(timeout),
    });
    if (!response.ok) return null;
    return await response.json();
  } catch {
    return null;
  }
}

const GH = 'https://api.github.com';

function gh(token) {
  return { token, headers: { Accept: 'application/vnd.github+json', 'X-GitHub-Api-Version': '2022-11-28' } };
}

export async function fetchAccount(owner, token) {
  const data = await fetchJson(`${GH}/users/${owner}`, gh(token));
  if (!data || typeof data !== 'object') return null;
  return {
    login: data.login,
    name: data.name,
    followers: data.followers,
    public_repos: data.public_repos,
    created_at: data.created_at,
    blog: data.blog,
  };
}

/** All public repos of the account (one page, 100 max) mapped to small records. */
export async function fetchRepos(owner, token) {
  const data = await fetchJson(`${GH}/users/${owner}/repos?per_page=100&sort=pushed`, gh(token));
  if (!Array.isArray(data)) return null;
  return data
    .filter((repo) => !repo.archived && !repo.fork)
    .map((repo) => ({
      name: repo.name,
      description: repo.description || '',
      language: repo.language || '',
      stars: repo.stargazers_count || 0,
      forks: repo.forks_count || 0,
      pushed_at: repo.pushed_at,
      created_at: repo.created_at,
      url: repo.html_url,
      topics: Array.isArray(repo.topics) ? repo.topics : [],
    }));
}

export async function fetchRepo(repo, token) {
  const data = await fetchJson(`${GH}/repos/${repo}`, gh(token));
  if (!data || typeof data !== 'object') return null;
  return {
    full_name: data.full_name,
    stars: data.stargazers_count,
    forks: data.forks_count,
    open_issues: data.open_issues_count,
    watchers: data.subscribers_count,
    pushed_at: data.pushed_at,
    created_at: data.created_at,
    default_branch: data.default_branch,
    topics: data.topics || [],
    url: data.html_url,
  };
}

export async function fetchReleases(repo, token) {
  const data = await fetchJson(`${GH}/repos/${repo}/releases?per_page=6`, gh(token));
  if (!Array.isArray(data)) return null;
  return data.map((release) => ({
    tag: release.tag_name,
    name: release.name || release.tag_name,
    published_at: release.published_at,
    url: release.html_url,
    prerelease: Boolean(release.prerelease),
  }));
}

export async function fetchContributors(repo, token) {
  const data = await fetchJson(`${GH}/repos/${repo}/contributors?per_page=12`, gh(token));
  if (!Array.isArray(data)) return null;
  return data
    .filter((c) => c.type !== 'Bot' || c.login.includes('[bot]'))
    .map((c) => ({ login: c.login, contributions: c.contributions }));
}

export async function fetchCommitActivity(repo, token) {
  const data = await fetchJson(`${GH}/repos/${repo}/stats/commit_activity`, gh(token));
  if (!Array.isArray(data)) return null;
  return data.map((week) => week.total);
}

export async function fetchNpmWeekly(packages) {
  const out = {};
  let cursor = 0;
  const workers = Array.from({ length: Math.min(6, packages.length) }, async () => {
    while (cursor < packages.length) {
      const name = packages[cursor++];
      const data = await fetchJson(`https://api.npmjs.org/downloads/point/last-week/${encodeURIComponent(name)}`);
      if (data && typeof data.downloads === 'number') {
        out[name] = data.downloads;
      }
    }
  });
  await Promise.all(workers);
  return out;
}

export async function fetchWpPlugin(slug) {
  const params = new URLSearchParams();
  params.set('action', 'plugin_information');
  params.set('request[slug]', slug);
  params.set('request[fields][active_installs]', '1');
  params.set('request[fields][downloaded]', '1');
  const data = await fetchJson(`https://api.wordpress.org/plugins/info/1.2/?${params.toString()}`);
  if (!data || typeof data !== 'object' || !data.name) return null;
  return {
    slug,
    name: data.name,
    version: data.version,
    active_installs: data.active_installs ?? null,
    downloaded: data.downloaded ?? null,
    rating: data.rating ?? null,
    last_updated: data.last_updated ?? null,
    added: data.added ?? null,
    url: `https://wordpress.org/plugins/${slug}/`,
  };
}
