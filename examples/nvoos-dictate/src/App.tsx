// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Tab shell for the dictation desktop app.
 *
 * Routes the top-level views and owns the transient tab state; all capture,
 * transcription and meeting state lives in Rust behind `lib/ipc`. It performs
 * no transcription or persistence of its own.
 */
import { useCallback, useEffect, useState } from 'react';
import { api, onDictateEvent, windowKind, type DictateEvent, type StatusInfo } from './lib/ipc';
import Home from './views/Home';
import AssistantView from './views/Assistant';
import SettingsView from './views/Settings';
import HistoryView from './views/History';
import MeetingsView from './views/Meetings';
import BuilderView from './views/Builder';
import OverlayView from './views/Overlay';
import SnippetView from './views/Snippet';
import DiagnosticsView from './views/Diagnostics';

type Tab =
  | 'home'
  | 'assistant'
  | 'history'
  | 'meetings'
  | 'builder'
  | 'diagnostics'
  | 'settings';

export default function App() {
  const kind = windowKind();
  const [tab, setTab] = useState<Tab>('home');
  const [status, setStatus] = useState<StatusInfo | null>(null);
  const [dictate, setDictate] = useState<DictateEvent>({ state: 'idle' });
  const [builderAvailable, setBuilderAvailable] = useState(false);

  const refresh = useCallback(async () => {
    try {
      setStatus(await api.getStatus());
    } catch (e) {
      console.error('status failed', e);
    }
  }, []);

  useEffect(() => {
    // The overlay only renders the live dictation capsule — no status polling.
    if (kind !== 'overlay') {
      void refresh();
    }
    const unlisten = onDictateEvent((event) => setDictate(event));
    return () => {
      void unlisten.then((fn) => fn());
    };
  }, [refresh, kind]);

  useEffect(() => {
    if (kind !== 'main') return;
    void api
      .builderAvailable()
      .then(setBuilderAvailable)
      .catch(() => setBuilderAvailable(false));
  }, [kind]);

  if (kind === 'overlay') {
    return <OverlayView event={dictate} />;
  }

  // The snippet selection overlay is self-contained (its own event listener
  // inside SnippetView); it never polls status.
  if (kind === 'snippet') {
    return <SnippetView />;
  }

  return (
    <div className="shell">
      <header className="topbar">
        <div className="brand">
          <span className="brand-dot" aria-hidden />
          NV oOS Cognition
          <span className="version">{status ? `v${status.version}` : ''}</span>
        </div>
        <nav className="tabs" aria-label="Sections">
          <button className={tab === 'home' ? 'tab active' : 'tab'} onClick={() => setTab('home')}>
            Status
          </button>
          				<button
          					className={tab === 'assistant' ? 'tab active' : 'tab'}
          					onClick={() => setTab('assistant')}
          				>
          					NV oOS
          				</button>
          <button
            className={tab === 'history' ? 'tab active' : 'tab'}
            onClick={() => setTab('history')}
          >
            History
          </button>
          <button
            className={tab === 'meetings' ? 'tab active' : 'tab'}
            onClick={() => setTab('meetings')}
          >
            Meetings
          </button>
          {builderAvailable && (
            <button
              className={tab === 'builder' ? 'tab active' : 'tab'}
              onClick={() => setTab('builder')}
            >
              Builder
            </button>
          )}
          <button
            className={tab === 'diagnostics' ? 'tab active' : 'tab'}
            onClick={() => setTab('diagnostics')}
          >
            Diagnostics
          </button>
          <button
            className={tab === 'settings' ? 'tab active' : 'tab'}
            onClick={() => setTab('settings')}
          >
            Settings
          </button>
        </nav>
      </header>
      <main className="content">
        {tab === 'home' && <Home status={status} dictate={dictate} onRefresh={refresh} />}
        {tab === 'assistant' && <AssistantView />}
        {tab === 'history' && <HistoryView />}
        {tab === 'meetings' && (
          <MeetingsView onChanged={refresh} meetingRecording={!!status?.meeting_recording} />
        )}
        {tab === 'builder' && <BuilderView />}
        {tab === 'diagnostics' && <DiagnosticsView />}
        {tab === 'settings' && <SettingsView onChanged={refresh} status={status} />}
      </main>
    </div>
  );
}