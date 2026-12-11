// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * ConsoleShell — SA-format host shell for the NV oOS Complete Console.
 *
 * Replaces the previous mount-the-whole-spa-v2-App approach: instead of
 * spa-v2's three-column admin layout, the console now provides its own
 * Schedule Anything-style shell — a collapsible left nav, per-addon pages in
 * a padded content area, a Dashboard home page, and a persistent chat dock
 * that follows the user across every page (global toggle).
 *
 * Wiring notes (mirrors spa-v2's Layout.tsx):
 *   - One `useTranscripts` result is instantiated here and shared by the
 *     dock sidebar, the docked ChatPage, and the /chat full-page breakout,
 *     so there is a single source of truth for the active conversation.
 *   - The assistant store is synced exactly like spa-v2's Layout (assistant
 *     switch → fresh conversation; opening a session moves the selector).
 *   - The chat surface is rendered ONCE (ChatDock) and moved between dock
 *     and full-page purely via CSS classes — no remount, so the chat
 *     transport and stream state survive navigation and dock toggles.
 */

import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState, type JSX } from 'react';
import { HashRouter, Route, Routes, useLocation } from 'react-router-dom';

import { readProSpaConfig } from '@nvoos/pro-spa-v2/api/config';
import { useBootstrap } from '@nvoos/pro-spa-v2/hooks/useBootstrap';
import { useCommandPalette } from '@nvoos/pro-spa-v2/hooks/useCommandPalette';
import { useTranscripts } from '@nvoos/pro-spa-v2/hooks/useTranscripts';
import { useAssistantStore } from '@nvoos/pro-spa-v2/stores/assistantStore';
import { useUIStore } from '@nvoos/pro-spa-v2/stores/uiStore';
import { CommandPalette } from '@nvoos/pro-spa-v2/components/shared/CommandPalette';
import { StatusBar } from '@nvoos/pro-spa-v2/components/layout/StatusBar';
import { ToastContainer } from '@nvoos/pro-spa-v2/components/shared/Toast';

import { ConsoleSidebar } from './ConsoleSidebar';
import { RouteErrorBoundary } from './RouteErrorBoundary';
import { DashboardPage } from './DashboardPage';
import { ChatDock } from './ChatDock';
import { EndpointMapProvider, RequireGate, gateForPath, labelForPath } from './nav-features';
import { NotFoundPage } from './NotFoundPage';
import type { ConsoleRuntimeConfig } from '../runtime-config';

const OrgTeamsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/org-teams/OrgTeamsPage').then((m) => ({
    default: m.OrgTeamsPage,
  })),
);

// Route-based code splitting, same recipe as spa-v2's router. Each addon is
// its own page in the SA-format content area.
const AssistantsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/assistants/AssistantsPage').then((m) => ({
    default: m.AssistantsPage,
  })),
);
const ToolsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/tools/ToolsPage').then((m) => ({ default: m.ToolsPage })),
);
const WorkflowsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/workflows/WorkflowsPage').then((m) => ({
    default: m.WorkflowsPage,
  })),
);
const AnalyticsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/analytics/AnalyticsPage').then((m) => ({
    default: m.AnalyticsPage,
  })),
);
const KnowledgeGraphPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/knowledge-graph/KnowledgeGraphPage').then((m) => ({
    default: m.KnowledgeGraphPage,
  })),
);
const DocsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/docs-hub/DocsPage').then((m) => ({ default: m.DocsPage })),
);
const MediaStudioPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/media-studio/MediaStudioPage').then((m) => ({
    default: m.MediaStudioPage,
  })),
);
const DocumentEditorPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/document-editor/DocumentEditorPage').then((m) => ({
    default: m.DocumentEditorPage,
  })),
);
const SettingsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/settings/SettingsPage').then((m) => ({
    default: m.SettingsPage,
  })),
);
const ApprovalsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/approvals/ApprovalsPage').then((m) => ({
    default: m.ApprovalsPage,
  })),
);
const SlashCommandsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/slash-commands/SlashCommandsPage').then((m) => ({
    default: m.SlashCommandsPage,
  })),
);
const TriggersPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/triggers/TriggersPage').then((m) => ({
    default: m.TriggersPage,
  })),
);
const TeamsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/teams/TeamsPage').then((m) => ({
    default: m.TeamsPage,
  })),
);
const PortabilityPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/portability/PortabilityPage').then((m) => ({
    default: m.PortabilityPage,
  })),
);
const SecurityCenterPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/security-center/SecurityCenterPage').then((m) => ({
    default: m.SecurityCenterPage,
  })),
);
const OperationsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/operations/OperationsPage').then((m) => ({
    default: m.OperationsPage,
  })),
);
const DiagnosticsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/diagnostics/DiagnosticsPage').then((m) => ({
    default: m.DiagnosticsPage,
  })),
);
const TokenManagerPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/token-manager/TokenManagerPage').then((m) => ({
    default: m.TokenManagerPage,
  })),
);

// Host-local page (Proposal 094, Phase 5) — fleet gateway catalog + policy.
const GatewayPage = lazy(() => import('./GatewayPage').then((m) => ({ default: m.GatewayPage })));
const OrchestrationStatsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/orchestration-stats/OrchestrationStatsPage').then((m) => ({
    default: m.OrchestrationStatsPage,
  })),
);
const ProOpsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/pro-ops/ProOpsPage').then((m) => ({
    default: m.ProOpsPage,
  })),
);
const ScheduleManagerPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/schedule-manager/ScheduleManagerPage').then((m) => ({
    default: m.ScheduleManagerPage,
  })),
);
const PaperStorePage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/paper-store/PaperStorePage').then((m) => ({
    default: m.PaperStorePage,
  })),
);
const ToolkitsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/toolkits/ToolkitsPage').then((m) => ({
    default: m.ToolkitsPage,
  })),
);
const ToolkitPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/toolkits/ToolkitPage').then((m) => ({
    default: m.ToolkitPage,
  })),
);
const RecordsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/records/RecordsPage').then((m) => ({
    default: m.RecordsPage,
  })),
);
// CRM workspace (Proposal 195). The shell mounts the same nested route tree as
// the WP admin SPA, so a console deep link is the spa-v2 deep link.
const CrmShell = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/CrmShell').then((m) => ({
    default: m.CrmShell,
  })),
);
const CrmHomePage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/HomePage').then((m) => ({
    default: m.HomePage,
  })),
);
const CrmContactsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/ContactsPage').then((m) => ({
    default: m.ContactsPage,
  })),
);
const CrmCompaniesPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/CompaniesPage').then((m) => ({
    default: m.CompaniesPage,
  })),
);
const CrmContactPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/ContactPage').then((m) => ({
    default: m.ContactPage,
  })),
);
const CrmDealsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/DealsPage').then((m) => ({
    default: m.DealsPage,
  })),
);
const CrmDealDetail = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/DealDetail').then((m) => ({
    default: m.DealDetail,
  })),
);
const CrmInboxPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/InboxPage').then((m) => ({
    default: m.InboxPage,
  })),
);
const CrmThreadPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/ThreadPage').then((m) => ({
    default: m.ThreadPage,
  })),
);
const CrmSegmentsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/SegmentsPage').then((m) => ({
    default: m.SegmentsPage,
  })),
);
const CrmCampaignsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/CampaignsPage').then((m) => ({
    default: m.CampaignsPage,
  })),
);
const CrmCampaignDetailPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/CampaignDetailPage').then((m) => ({
    default: m.CampaignDetailPage,
  })),
);
const CrmInsightsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/InsightsPage').then((m) => ({
    default: m.InsightsPage,
  })),
);
const CrmWorkspacePage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/crm/pages/WorkspacePage').then((m) => ({
    default: m.WorkspacePage,
  })),
);
const DashboardsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/dashboards/DashboardsPage').then((m) => ({
    default: m.DashboardsPage,
  })),
);
const ChatChannelsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/chat-channels/ChatChannelsPage').then((m) => ({
    default: m.ChatChannelsPage,
  })),
);
const RemoteSitesPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/remote-sites/RemoteSitesPage').then((m) => ({
    default: m.RemoteSitesPage,
  })),
);
const MediaOpsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/media-ops/MediaOpsPage').then((m) => ({
    default: m.MediaOpsPage,
  })),
);
const BlueprintsPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/blueprints/BlueprintsPage').then((m) => ({
    default: m.BlueprintsPage,
  })),
);
const CommerceToolkitPage = lazy(() =>
  import('@nvoos/pro-spa-v2/features/commerce/CommerceToolkitPage').then((m) => ({
    default: m.CommerceToolkitPage,
  })),
);

const DOCK_PREF_KEY = 'nvoos-complete-console.dock-open';

/** The dock defaults to open; the last choice is remembered per browser. */
function readDockPref(): boolean {
  try {
    const stored = window.localStorage.getItem(DOCK_PREF_KEY);
    return stored === null ? true : stored === '1';
  } catch {
    return true;
  }
}

function persistDockPref(open: boolean): void {
  try {
    window.localStorage.setItem(DOCK_PREF_KEY, open ? '1' : '0');
  } catch {
    // localStorage unavailable — the preference is session-only.
  }
}

function PageSkeleton(): JSX.Element {
  return (
    <div className="nvoos-pro-spa-page-skeleton" role="status" aria-label="Loading page">
      <div className="nvoos-pro-spa-page-skeleton__spinner" aria-hidden="true" />
    </div>
  );
}

function MissingConfigScreen(): JSX.Element {
  return (
    <div className="nvoos-console-error" role="alert">
      <h2>Unable to start the NV oOS Console</h2>
      <p>Runtime configuration not found. Please refresh the page or contact an administrator.</p>
    </div>
  );
}

/**
 * Inner component — rendered inside HashRouter so it can read the location.
 */
function ConsoleApp({ onSignOut }: ConsoleShellProps): JSX.Element {
  const location = useLocation();
  const isChatRoute = location.pathname === '/chat';

  // A hash-router SPA does not move focus on navigation: keyboard and screen
  // reader users stay parked on the sidebar link they clicked. Focus the main
  // landmark and announce the destination label on every route change. The
  // first render is skipped so a fresh load keeps the browser's own focus.
  const mainRef = useRef<HTMLElement>(null);
  const firstRender = useRef(true);
  const [routeAnnouncement, setRouteAnnouncement] = useState('');

  useEffect(() => {
    setRouteAnnouncement(labelForPath(location.pathname));
    if (firstRender.current) {
      firstRender.current = false;
      return;
    }
    mainRef.current?.focus();
  }, [location.pathname]);

  const runtime = useMemo(
    () => readProSpaConfig() as ConsoleRuntimeConfig | null,
    [],
  );
  if (!runtime) {
    return <MissingConfigScreen />;
  }

  const {
    endpoints: {
      transcripts: transcriptsEndpoint,
      assistants: assistantsEndpoint,
      upload: mediaEndpoint,
    },
    nonce,
    config: { assistantId },
    apiUrl,
  } = runtime;

  // Server-reported feature availability — gates nav + optional routes.
  const features = runtime.features ?? {};
  // Supply class per endpoint key — operator copy for the dashboard card.
  const endpointReasons = runtime.endpointReasons ?? {};

  // Same fallback chain as spa-v2's Layout so the transcript hook and the
  // chat transport bind to the same assistant.
  const defaultAssistantId = assistantId ?? runtime.user?.assistant_id ?? 0;

  // ---- active assistant (sidebar selector owns it) — mirrors Layout.tsx ----
  const storedAssistantId = useAssistantStore((s) => s.assistantId);
  const setActiveAssistant = useAssistantStore((s) => s.setActiveAssistant);
  const assistants = useAssistantStore((s) => s.assistants);
  const activeAssistantId = storedAssistantId > 0 ? storedAssistantId : defaultAssistantId;

  // Opening a conversation moves the selector to the assistant that owns it.
  const handleSessionAssistantChange = useCallback(
    (nextAssistantId: number) => {
      if (assistants.length > 0 && !assistants.some((a) => a.id === nextAssistantId)) {
        return;
      }
      setActiveAssistant(nextAssistantId);
    },
    [assistants, setActiveAssistant],
  );

  // ---- transcripts — single source of truth for dock + full page ----
  const transcripts = useTranscripts({
    endpoint: transcriptsEndpoint,
    nonce,
    assistantId: activeAssistantId,
    onSessionAssistantChange: handleSessionAssistantChange,
  });

  // ---- theme (spa-v2 UI store drives data-theme + tokens) ----
  const theme = useUIStore((s) => s.theme);

  // ---- global chat-dock toggle (host-owned, persisted) ----
  const [dockOpen, setDockOpen] = useState(readDockPref);
  useEffect(() => {
    persistDockPref(dockOpen);
  }, [dockOpen]);

  const toggleDock = useCallback(() => {
    setDockOpen((prev) => !prev);
  }, []);

  // The dock is always mounted; its visibility and position are CSS-only.
  // /chat turns the dock into the page itself (full-page breakout); the
  // toggle only applies off /chat.
  const dockMode: 'docked' | 'fullpage' = isChatRoute ? 'fullpage' : 'docked';
  const dockHidden = !isChatRoute && !dockOpen;

  const shellClasses = [
    'nvoos-pro-spa-layout',
    'nvoos-console-shell',
    isChatRoute ? 'nvoos-console-shell--chat-fullpage' : '',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div className={shellClasses} data-theme={theme}>
      <a className="nvoos-console-skip-link" href="#nvoos-console-main-content">
        Skip to content
      </a>
      <ConsoleSidebar
        dockOpen={dockOpen}
        onToggleDock={toggleDock}
        isChatRoute={isChatRoute}
        user={runtime.user}
        features={features}
        endpoints={runtime.endpoints}
        tenantId={runtime.tenantId}
        estates={runtime.estates}
        onSignOut={onSignOut}
      />

      <main
        ref={mainRef}
        className="nvoos-console-content"
        id="nvoos-console-main-content"
        tabIndex={-1}
        aria-label="Console content"
      >
        <div className="nvoos-console-page">
          <Suspense fallback={<PageSkeleton />}>
            {/*
              * A page that throws must degrade on its own — without this the
              * whole console unmounts and the operator loses every route. The
              * `key` remounts the boundary on navigation so a caught error does
              * not stick to the next route.
              */}
            <RouteErrorBoundary key={location.pathname}>
              <EndpointMapProvider value={runtime.endpoints}>
                <Routes>
              <Route
                path="/"
                element={
                  <DashboardPage
                    transcripts={transcripts}
                    user={runtime.user}
                    dockOpen={dockOpen}
                    onToggleDock={toggleDock}
                    features={features}
                    endpoints={runtime.endpoints}
                    endpointReasons={endpointReasons}
                    commandCenterEndpoint={runtime.endpoints.commandCenter ?? ''}
                    nonce={runtime.nonce}
                  />
                }
              />
              <Route path="/assistants" element={<AssistantsPage />} />
              <Route path="/tools" element={<ToolsPage />} />
              <Route
                path="/workflows"
                element={
                  <RequireGate
                    gate={gateForPath('/workflows')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <WorkflowsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/analytics"
                element={
                  <RequireGate
                    gate={gateForPath('/analytics')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <AnalyticsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/knowledge-graph"
                element={
                  <RequireGate
                    gate={gateForPath('/knowledge-graph')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <KnowledgeGraphPage />
                  </RequireGate>
                }
              />
              <Route
                path="/docs"
                element={
                  <RequireGate
                    gate={gateForPath('/docs')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <DocsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/media"
                element={
                  <RequireGate
                    gate={gateForPath('/media')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <MediaStudioPage />
                  </RequireGate>
                }
              />
              <Route
                path="/documents"
                element={
                  <RequireGate
                    gate={gateForPath('/documents')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <DocumentEditorPage />
                  </RequireGate>
                }
              />
              <Route
                path="/settings"
                element={
                  <RequireGate
                    gate={gateForPath('/settings')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <SettingsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/approvals"
                element={
                  <RequireGate
                    gate={gateForPath('/approvals')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <ApprovalsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/slash-commands"
                element={
                  <RequireGate
                    gate={gateForPath('/slash-commands')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <SlashCommandsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/triggers"
                element={
                  <RequireGate
                    gate={gateForPath('/triggers')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <TriggersPage />
                  </RequireGate>
                }
              />
              <Route
                path="/teams"
                element={
                  <RequireGate
                    gate={gateForPath('/teams')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <TeamsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/crm"
                element={
                  <RequireGate
                    gate={gateForPath('/crm')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <CrmShell />
                  </RequireGate>
                }
              >
                <Route index element={<CrmHomePage />} />
                <Route path="contacts" element={<CrmContactsPage />} />
                <Route path="companies" element={<CrmCompaniesPage />} />
                <Route path="contacts/:id" element={<CrmContactPage />} />
                <Route path="deals" element={<CrmDealsPage />} />
                <Route path="deals/:id" element={<CrmDealDetail />} />
                <Route path="inbox" element={<CrmInboxPage />} />
                <Route path="inbox/:id" element={<CrmThreadPage />} />
                <Route path="segments" element={<CrmSegmentsPage />} />
                <Route path="campaigns" element={<CrmCampaignsPage />} />
                <Route path="campaigns/:id" element={<CrmCampaignDetailPage />} />
                <Route path="insights" element={<CrmInsightsPage />} />
                <Route path="workspace" element={<CrmWorkspacePage />} />
                <Route path="records" element={<RecordsPage group="crm" allowRemote />} />
              </Route>
              <Route
                path="/pm"
                element={
                  <RequireGate
                    gate={gateForPath('/pm')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <RecordsPage group="pm" allowRemote />
                  </RequireGate>
                }
              />
              <Route
                path="/professions"
                element={
                  <RequireGate
                    gate={gateForPath('/professions')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <RecordsPage group="professions" allowRemote />
                  </RequireGate>
                }
              />
              <Route
                path="/calendar"
                element={
                  <RequireGate
                    gate={gateForPath('/calendar')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <RecordsPage group="calendar" allowRemote />
                  </RequireGate>
                }
              />
              <Route
                path="/fnb"
                element={
                  <RequireGate
                    gate={gateForPath('/fnb')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <RecordsPage group="fnb" allowRemote />
                  </RequireGate>
                }
              />
              <Route
                path="/dashboards"
                element={
                  <RequireGate
                    gate={gateForPath('/dashboards')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <DashboardsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/chat-channels"
                element={
                  <RequireGate
                    gate={gateForPath('/chat-channels')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <ChatChannelsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/connections"
                element={
                  <RequireGate
                    gate={gateForPath('/connections')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <RemoteSitesPage />
                  </RequireGate>
                }
              />
              <Route
                path="/media-ops"
                element={
                  <RequireGate
                    gate={gateForPath('/media-ops')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <MediaOpsPage />
                  </RequireGate>
                }
              />
              {/* Proposal 089 — the four commerce toolkit pages share one
                  parameterized page component (tabs: Overview, Settings,
                  Sync Runs). */}
              <Route
                path="/ecommerce"
                element={
                  <RequireGate
                    gate={gateForPath('/ecommerce')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <CommerceToolkitPage toolkit="ecommerce" />
                  </RequireGate>
                }
              />
              <Route
                path="/ezuite"
                element={
                  <RequireGate
                    gate={gateForPath('/ezuite')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <CommerceToolkitPage toolkit="ezuite" />
                  </RequireGate>
                }
              />
              <Route
                path="/shopify-sync"
                element={
                  <RequireGate
                    gate={gateForPath('/shopify-sync')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <CommerceToolkitPage toolkit="shopify_sync" />
                  </RequireGate>
                }
              />
              <Route
                path="/flowhub"
                element={
                  <RequireGate
                    gate={gateForPath('/flowhub')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <CommerceToolkitPage toolkit="flowhub" />
                  </RequireGate>
                }
              />
              <Route
                path="/products"
                element={
                  <RequireGate
                    gate={gateForPath('/products')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    									<RecordsPage group="commerce" allowRemote />
                    								</RequireGate>
                    							}
                    						/>
                    						<Route
                    							path="/content"
                    							element={
                    								<RequireGate
                    									gate={gateForPath('/content')}
                    									features={features}
                    									capabilities={runtime.user.capabilities}
                    								>
                    									<RecordsPage group="content" allowRemote />
                    								</RequireGate>
                    							}
                    						/>
              				<Route
              					path="/blueprints"
              					element={
              						<RequireGate
              							gate={ gateForPath( '/blueprints' ) }
              							features={ features }
              							capabilities={ runtime.user.capabilities }
              						>
              							<BlueprintsPage />
              						</RequireGate>
              					}
              				/>
              				<Route
              					path="/paper-store"
              					element={
              						<RequireGate
              							gate={ gateForPath( '/paper-store' ) }
              							features={ features }
              							capabilities={ runtime.user.capabilities }
              						>
              							<PaperStorePage />
              						</RequireGate>
              					}
              				/>
              <Route
                path="/toolkits"
                element={
                  <RequireGate
                    gate={gateForPath('/toolkits')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <ToolkitsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/toolkits/:slug"
                element={
                  <RequireGate
                    gate={gateForPath('/toolkits')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <ToolkitPage />
                  </RequireGate>
                }
              />
              <Route
                path="/portability"
                element={
                  <RequireGate
                    gate={gateForPath('/portability')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <PortabilityPage />
                  </RequireGate>
                }
              />
              <Route
                path="/security-center"
                element={
                  <RequireGate
                    gate={gateForPath('/security-center')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <SecurityCenterPage />
                  </RequireGate>
                }
              />
              <Route
                path="/operations"
                element={
                  <RequireGate
                    gate={gateForPath('/operations')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <OperationsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/diagnostics"
                element={
                  <RequireGate
                    gate={gateForPath('/diagnostics')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <DiagnosticsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/token-manager"
                element={
                  <RequireGate
                    gate={gateForPath('/token-manager')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <TokenManagerPage />
                  </RequireGate>
                }
              />
              <Route
                path="/gateway"
                element={
                  <RequireGate
                    gate={gateForPath('/gateway')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <GatewayPage />
                  </RequireGate>
                }
              />
              <Route
                path="/orchestration-stats"
                element={
                  <RequireGate
                    gate={gateForPath('/orchestration-stats')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <OrchestrationStatsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/pro-ops"
                element={
                  <RequireGate
                    gate={gateForPath('/pro-ops')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <ProOpsPage />
                  </RequireGate>
                }
              />
              <Route
                path="/schedule-manager"
                element={
                  <RequireGate
                    gate={gateForPath('/schedule-manager')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <ScheduleManagerPage />
                  </RequireGate>
                }
              />
              {/* /chat renders through ChatDock's full-page mode. */}
              <Route path="/chat" element={null} />
              <Route
                path="/org-teams"
                element={
                  <RequireGate
                    gate={gateForPath('/org-teams')}
                    features={features}
                    capabilities={runtime.user.capabilities}
                  >
                    <OrgTeamsPage />
                  </RequireGate>
                }
              />
              <Route path="*" element={<NotFoundPage />} />
            </Routes>
              </EndpointMapProvider>
            </RouteErrorBoundary>
          </Suspense>
        </div>
      </main>

      <ChatDock
        transcripts={transcripts}
        mode={dockMode}
        hidden={dockHidden}
        nonce={nonce}
        assistantsEndpoint={assistantsEndpoint}
        apiRoot={apiUrl}
        mediaEndpoint={mediaEndpoint ?? ''}
        onClose={() => setDockOpen(false)}
      />

      <StatusBar transcriptsEndpoint={transcriptsEndpoint} nonce={nonce} />
      <div className="nvoos-console-sr-only" aria-live="polite" aria-atomic="true">
        {routeAnnouncement}
      </div>
      <ToastContainer />
      <CommandPaletteGate />
    </div>
  );
}

/**
 * Command palette overlay — same open/close wiring as spa-v2's App root.
 * The hook instance here owns the Ctrl+K listener and decides visibility;
 * the CommandPalette component's own instance drives input + selection.
 */
function CommandPaletteGate(): JSX.Element | null {
  const { isOpen } = useCommandPalette();
  return isOpen ? <CommandPalette /> : null;
}

export interface ConsoleShellProps {
  /** End the WordPress session and return to the sign-in screen. */
  onSignOut: () => Promise<void> | void;
}

/**
 * Public shell — bootstrap gate, then the HashRouter'd console.
 */
export function ConsoleShell({ onSignOut }: ConsoleShellProps): JSX.Element {
  const { loading, error } = useBootstrap();

  if (loading) {
    return (
      <div className="nvoos-surface-loading" role="status" aria-label="Loading NV oOS Console">
        <div className="nvoos-console-loading__spinner" aria-hidden="true" />
        <p>Loading NV oOS Console…</p>
      </div>
    );
  }

  if (error) {
    return (
      <div className="nvoos-console-error" role="alert">
        <h2>Unable to start the NV oOS Console</h2>
        <p>{error}</p>
      </div>
    );
  }

  return (
    <HashRouter>
      <ConsoleApp onSignOut={onSignOut} />
    </HashRouter>
  );
}
