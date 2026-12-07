# Playwright against a real Frappe site

## Three projects in one config

```ts
import { defineConfig } from '@playwright/test';

const BENCH_URL = process.env.PLAYWRIGHT_BENCH_URL || 'http://localhost:8090';

export default defineConfig({
  testDir: './e2e',
  timeout: 30_000,
  // The static harness switchboard and the site session are shared state.
  workers: 1,
  use: { headless: true },
  webServer: {
    command: 'node ../scripts/serve-harness.mjs',
    url: 'http://127.0.0.1:4320/health',
    reuseExistingServer: true,
  },
  projects: [
    { name: 'harness', testIgnore: /(auth\.setup|bench\.spec)\.ts/,
      use: { baseURL: 'http://127.0.0.1:4320' } },
    { name: 'bench-auth', testMatch: /auth\.setup\.ts/,
      use: { baseURL: BENCH_URL } },
    { name: 'bench', testMatch: /(smoke|bench)\.spec\.ts/,
      dependencies: ['bench-auth'],
      use: { baseURL: BENCH_URL, storageState: '.auth/administrator.json' } },
  ],
});
```

Scripts: `test:e2e` → `playwright test --project=harness` (CI, no site);
`test:e2e:bench` → `--project=bench --workers=1`.

## Sign in once, and warm the CSRF token

Frappe mints the CSRF token lazily and persists it. Two pages booting at once on
a cold session receive different tokens; the loser gets `HTTP 400`.

```ts
import fs from 'node:fs/promises';
import { expect, test as setup } from '@playwright/test';

setup('authenticate', async ({ request }) => {
  const usr = process.env.PLAYWRIGHT_BENCH_USER || 'Administrator';
  const pwd = process.env.PLAYWRIGHT_BENCH_PASS || 'admin';
  const login = await request.post('/api/method/login', { form: { usr, pwd } });
  expect(login.ok()).toBeTruthy();
  // Warm the token so the first page load does not race another worker.
  const boot = await request.get('/api/method/<app>.api.boot');
  expect(boot.ok()).toBeTruthy();
  await fs.mkdir('.auth', { recursive: true });
  await request.storageState({ path: '.auth/administrator.json' });
});
```

Add `.auth/` to `.gitignore`.

## Spec patterns that survive a real site

**Project-aware expectations.** The static harness can echo the prompt; the real
API returns its own text.

```ts
function expectedReply(project: string, message: string): string {
  return project === 'bench' ? 'Fixture reply' : `Harness reply to "${message}"`;
}
```

**Layout-aware navigation.** A manager shell and a user shell differ: tabs and a
conversation `<select>` vs a rail and "New chat".

```ts
const rail = page.getByRole('complementary', { name: 'Conversations' });
const select = page.getByRole('combobox', { name: 'Conversation' });
const hasRail = (await rail.count()) > 0;
if (hasRail) await rail.getByRole('button', { name: /^remember me/ }).click();
else await select.selectOption({ label: 'remember me' });
```

**CSRF header on the real POST.**

```ts
const pending = page.waitForRequest(
  (request) => request.url().includes('api.chat') && request.method() === 'POST'
);
await page.getByRole('button', { name: 'Send' }).click();
const headers = await (await pending).allHeaders();
expect(headers['x-frappe-csrf-token']).toBeTruthy();
```

**No-secret sweep.** Collect JSON response bodies and console text, then assert
the seeded credential is absent from HTML, every body and the console.

**Transport error.** `page.route('**/api/method/<app>.api.chat', route =>
route.fulfill({ status: 502, contentType: 'application/json', body: ... }))`; the
UI must render the retry banner and the mapped code, never a traceback.

**Keyboard path.** Loop `Tab` (≤ 25) until the composer is `document.activeElement`,
type, press `Enter`, expect the reply.

**axe.**

```ts
import AxeBuilder from '@axe-core/playwright';
const results = await new AxeBuilder({ page }).analyze();
const blocking = results.violations.filter((v) => ['serious', 'critical'].includes(v.impact!));
expect(blocking).toEqual([]);
```

If the only violation is the website footer, override `{% block footer %}` on
that page rather than darkening a shared theme.

## Bundle hygiene

```sh
npm ls react react-dom            # every edge must say "deduped"
find ../<app>/public -name '*.map' | wc -l   # 0
gzip -c ../<app>/public/.../assets/index-*.js | wc -c
```

## Gotchas

- `webServer` starts for both projects; keep it cheap and reuse an existing one.
- Screenshots/reports are run artefacts: gitignore `test-results/`,
  `playwright-report/`, `blob-report/`.
- A single test file can still run in parallel with another file; `workers: 1`
  is the reliable fix for shared harness state.
