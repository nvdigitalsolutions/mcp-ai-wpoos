# Proposal 196 — Console CRM Workspace Parity

**Status:** implemented
**Depends on:** Proposal 195 (CRM surface parity, loops 1–10)
**Touches:** `examples/nvoos-complete-velocity/src/console/ConsoleShell.tsx`,
`examples/nvoos-complete-velocity/src/__tests__/route-parity.test.tsx`,
console `dist/`

## 1. Problem

The Complete Console (Cloudways Velocity, `examples/nvoos-complete-velocity`)
is documented as serving "the full NV oOS Pro SPA (spa-v2) surface", but its
`/crm` route is the generic Records browser:

```tsx
<Route path="/crm" element={<RecordsPage group="crm" allowRemote />} />
```

The WP admin SPA mounts the Proposal 195 CRM workspace at the same address — a
layout shell with nine tabs and thirteen nested routes (Home, Contacts,
Companies, contact detail, Deals, deal detail, Inbox, thread, Segments,
Campaigns, campaign detail, Insights, Records).

Consequences:

- Operators on the console cannot reach the cockpit (unread, tasks due,
  campaigns to run, failed sends, stalled deals, pipeline), Contact 360, the
  deal board, the gated inbox, segments, campaigns, or Insights at all. The
  features ship in the plugin bundle and in the standalone app, not in the
  console.
- The same product shows different navigation depending on which host it is
  served from, and console deep links (`#/crm/...`) do not exist.
- The two-bundle rule is one-sided: the console aliases
  `addons/pro/assets/spa-v2/src`, so the workspace is compiled in whether or
  not it is routed.

## 2. Research — what the standards say

### 2.1 Focus and route changes in a client-side app

A client-side route change does not move focus or announce a new page; the
screen-reader user stays parked on the nav link they activated. The
established pattern is to move focus to the new view's heading and/or announce
the destination in a polite live region on every route change.

- A11yFlow, "Focus Management in SPAs" — focus the new view's heading on each
  route change: <https://www.a11yflow.dev/blog/focus-management-spa-accessibility>
- Accessible Data Interfaces — a polite `aria-live` region announces the page
  title independently of focus:
  <https://www.accessible-data-interfaces.com/core-aria-keyboard-navigation-for-data-uis/focus-management-in-single-page-apps/>
- University of Arizona — route-change patterns: focus the H1 or announce:
  <https://accessibility.arizona.edu/web-apps/focus-management>

**Applied:** the console already focuses its `<main>` landmark and announces
the destination label on every `location.pathname` change. Nested CRM routes
change the pathname, so the existing mechanism covers tabs and detail pages
without new code. No duplicate announcement is added.

### 2.2 Nested routes as layout composition

The canonical React Router mechanism for "shared chrome stays, content
changes" is a parent route whose element renders `<Outlet />`, with child
routes matching the URL hierarchy. The most common failure is forgetting the
`<Outlet />`.

- CoreUI — nested routes with `Outlet` for shared layouts:
  <https://coreui.io/answers/how-to-create-nested-routes-in-react-router/>
- OneUptime — parent routes define layouts, children define page content:
  <https://oneuptime.com/blog/post/2026-01-24-configure-react-router-nested-routes/view>
- luisllamas — without `Outlet` the child routes never render:
  <https://www.luisllamas.es/en/react-router-nested-routes/>

**Applied:** `/crm` becomes a layout route rendering `CrmShell` (which already
ends in `<Outlet />`), with the same child paths as spa-v2's router. The
console does not fork the shell or the pages.

### 2.3 Information architecture — do not deepen the global sidebar

Admin navigation stops working past roughly 12–15 top-level items; the fix is
grouping and a command palette, not more nesting. Operators should be able to
act from the primary workspace without digging through nested menus. Small
sidebars work best at about eight items without nesting.

- semicolonweb, "Admin Dashboard UI Layout Patterns That Scale":
  <https://semicolonweb.com/blog/admin-dashboard-ui-layout-patterns>
- Bolder Apps, admin portal design — act from the primary workspace:
  <https://www.bolderapps.com/blog-posts/admin-portal-design>
- Setproduct, sidebar patterns — up to ~8 items, no headers, no nesting:
  <https://www.setproduct.com/blog/sidebar-navigation-ui-design>

**Applied:** the console sidebar keeps exactly one CRM entry. The nine
surfaces live in the workspace's own tab strip (already shipped and
WCAG-audited in Proposal 195), rather than adding nine global nav items. This
also keeps the nav catalogue's one-entry-per-path invariant.

### 2.4 URL as state — deep links, refresh, back button

Shareable state belongs in the URL: it survives refresh, deep links and the
back button. A router path is the unit of addressability.

- bestpractic.org, "The URL Is Your Best State Manager":
  <https://bestpractic.org/blog/url-as-state-manager>
- Stanford CS142, Single Page Applications — maintain context state in the URL:
  <https://web.stanford.edu/class/cs142/lectures/SPA.pdf>
- Ahmad Alfy, "Your URL Is Your State":
  <https://alfy.blog/2025/10/31/your-url-is-your-state.html>

**Applied:** every surface is addressable at `/crm/<surface>` (plus
`/crm/contacts/:id`, `/crm/deals/:id`, `/crm/inbox/:id`,
`/crm/campaigns/:id`) and the S6 filters already live in the query string
(`?view=`, `?attention=`). Console and WP admin now share the same URL
contract below `/crm`.

### 2.5 Unavailable surfaces — hide, do not fake

For features that are permanently unavailable (role, plan, missing route) the
guidance is to hide them; for temporarily unavailable controls, keep them
visible but disabled with a reason.

- Smashing Magazine, "Hidden vs. Disabled In UX":
  <https://www.smashingmagazine.com/2024/05/hidden-vs-disabled-ux/>
- NN/g (Jakob Nielsen), "Inactive GUI Controls: Show, Disable, or Hide?":
  <https://www.uxtigers.com/post/inactive-buttons>

**Applied:** unchanged. The sidebar catalogue hides a gated workspace
(`isNavItemVisible`), `RequireGate` redirects a gated deep link to the
dashboard, and `CrmShell` renders the shared `CapabilityNotice` when the
server reports no CRM endpoint. No new disabled nav item is invented.

## 3. Decisions

| # | Decision | Rationale |
|---|---|---|
| D1 | Mount `CrmShell` at `/crm` as a **layout route** with the 13 spa-v2 child routes | §2.2; one source, no fork |
| D2 | Keep one global CRM nav entry; workspace tabs stay in `CrmShell` | §2.3 |
| D3 | `/crm/records` keeps `allowRemote` | The console's Records surface has remote-estate browsing today; dropping it would be a regression. spa-v2 passes no `allowRemote`; this is the one intentional console delta and is documented in the README |
| D4 | Apply `RequireGate` to the layout route only | Children inherit the gate; no gate surface can drift per tab |
| D5 | One `React.lazy` import per page | Route-level chunks, same pattern as every other console page; budgets still gate total size |
| D6 | `/crm` remains valid and lands on **Home**; the old landing moves to `/crm/records` | The cockpit is the intended landing (Proposal 195 goal). `/crm` is not redirected — a redirect would defeat the change — and the Records tab is one click away |
| D7 | No **behavioural** spa-v2 edits | The console aliases spa-v2; the workspace already exists. The only spa-v2 edits are purpose-header comments required by the docs contract, and the plugin `pro-spa.js` rebuilds byte-identically, so the two-bundle rule applies to the **console** bundle only |
| D8 | Parity is enforced in tests, not by review | The `/org-teams` dead link is the precedent: a source-reading test asserts the mounted routes, and a second test asserts every `CrmShell` tab target has a route |

## 4. Implementation

`examples/nvoos-complete-velocity/src/console/ConsoleShell.tsx`

- Lazy imports for `CrmShell`, `HomePage`, `ContactsPage`, `CompaniesPage`,
  `ContactPage`, `DealsPage`, `DealDetail`, `InboxPage`, `ThreadPage`,
  `SegmentsPage`, `CampaignsPage`, `CampaignDetailPage`, `InsightsPage`.
- `/crm` becomes a layout route rendering `CrmShell` inside the existing
  `RequireGate`, with children: `index`, `contacts`, `companies`,
  `contacts/:id`, `deals`, `deals/:id`, `inbox`, `inbox/:id`, `segments`,
  `campaigns`, `campaigns/:id`, `insights`, `records`.
- `/crm/records` renders `RecordsPage group="crm" allowRemote` (D3).

`examples/nvoos-complete-velocity/src/__tests__/route-parity.test.tsx`

- Asserts every CRM child route is declared (mirrors spa-v2's router).
- Reads `CrmShell.tsx` via Vite `?raw`, extracts the tab targets, and asserts
  each maps to a declared route. The match count is asserted (≥ 9) so a source
  format change cannot turn the test into a vacuous pass.

Docs: console README route note, this proposal, `CHANGELOG.md`.

## 5. Validation

| Gate | Command | Expected |
|---|---|---|
| Types | `npm run typecheck` | clean (full spa-v2 import graph) |
| Unit | `npm test` | all suites green, including the two new parity tests |
| A11y lint | `npm run lint:a11y` | zero warnings |
| Build + budgets | `npm run build` | `tsc`, Vite, `check-budgets.mjs` satisfied |
| Dist freshness | `npm run check:dist` | committed `dist/` newer than `src/` + spa-v2 |
| Docs contract | `php bin/check-file-docs.php --strict` | `ts:addons` within budget (855 ≤ 856) |
| Bundle contents | grep the built CRM chunk for a stable UI literal | present |
| Browser | Playwright/console e2e | local/pre-release gate; not run here |

## 6. Risks

| Risk | Impact | Mitigation |
|---|---|---|
| `/crm` landing changes for existing bookmarks | Low | `/crm` stays valid; `/crm/records` is the previous surface and the Records tab is visible |
| Keyed `RouteErrorBoundary` remounts the shell per tab | Low | Existing console-wide pattern; `CrmShell` is cheap and the unread badge re-seeds from one request |
| Bundle growth from 13 new lazy chunks | Medium | Entry stays lazy; `check-budgets.mjs` gates entry/largest/total |
| Console/Records `allowRemote` divergence from the WP SPA | Low | Documented delta; replaces an existing console capability rather than adding one |
| Non-admin editors see the CRM endpoint (`edit_posts`) but not the nav entry (`manage_options`) | Low | Pre-existing gate matrix; recorded as a follow-up, not changed here |

## 7. Deliberately not changed

- The spa-v2 CRM pages, router, or styles — only purpose-header comments
  were added, and the plugin bundle rebuilds byte-identically.
- The console nav catalogue, command palette, or gate matrix.
- The WP admin SPA behaviour; this proposal only brings the console up to it.
