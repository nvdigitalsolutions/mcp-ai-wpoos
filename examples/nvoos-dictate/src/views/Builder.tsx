// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Builder Profile panel (Proposal 180).
 *
 * A pure consumer of the engine's `nvoos.builder.stats/1` output: it starts a
 * run, renders progress, and displays the stats the Rust core computed. It
 * performs no analysis of its own and has no path to transcript text.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  api,
  onBuilderProgress,
  type BuilderProgress,
  type Settings,
} from '../lib/ipc';
import {
  buildViewModel,
  sourceLabel,
  type BuilderRunSummary,
  type BuilderScope,
  type BuilderSourceInfo,
  type MetricRow,
  type MetricValue,
} from '../lib/builderModel';

type ViewState =
  | 'checking'
  | 'idle'
  | 'running'
  | 'done'
  | 'cancelled'
  | 'error'
  | 'unavailable';

const fmt = new Intl.NumberFormat(undefined, { maximumFractionDigits: 0 });

const REMOTE_PROVIDERS = ['openai', 'anthropic'];

function statusText(status: string, records: number): string {
  switch (status) {
    case 'ok':
      return `${fmt.format(records)} sessions`;
    case 'no_store':
      return 'not found on this machine';
    case 'unsupported_schema':
      return 'unrecognised storage format';
    default:
      return 'could not be read';
  }
}

function progressLabel(progress: BuilderProgress): string {
  switch (progress.phase) {
    case 'discover':
      return 'Finding session stores…';
    case 'probe':
      return `Inspecting ${sourceLabel(progress.source ?? '')}…`;
    case 'read':
      return `Reading ${sourceLabel(progress.source ?? '')}…`;
    case 'metrics':
      return 'Computing metrics…';
    case 'narrative':
      return 'Writing the narrative…';
    case 'write':
      return 'Writing the report…';
    case 'done':
      return 'Done.';
  }
}

function renderValue(value: MetricValue) {
  switch (value.kind) {
    case 'scalar':
    case 'ratio':
      return value.text;
    case 'coverage':
      return (
        <ul className="builder-inline-list">
          {value.entries.map((entry) => (
            <li key={entry.key}>
              {entry.key.replace(/_/g, ' ')} <strong>{entry.percent}%</strong>
            </li>
          ))}
        </ul>
      );
    case 'counts':
      return (
        <>
          <ul className="builder-inline-list">
            {value.entries.map((entry) => (
              <li key={entry.key}>
                <code>{entry.key}</code> {entry.percent}% ({fmt.format(entry.count)})
              </li>
            ))}
          </ul>
          {value.more > 0 && <span className="muted small">and {value.more} more</span>}
        </>
      );
  }
}

function MetricTable({ scope }: { scope: BuilderScope }) {
  const groups = useMemo(() => {
    const map = new Map<string, MetricRow[]>();
    for (const row of scope.metrics) {
      const list = map.get(row.category) ?? [];
      list.push(row);
      map.set(row.category, list);
    }
    return [...map.entries()];
  }, [scope]);

  if (scope.metrics.length === 0) {
    return <p className="muted">No metrics were computed for this scope.</p>;
  }

  return (
    <table className="builder-table">
      <caption>
        {scope.label} — {fmt.format(scope.metrics.length)} metrics. Ratios carry their own
        numerator and denominator; suppressed metrics are listed below with their sample size.
      </caption>
      <thead>
        <tr>
          <th scope="col">Metric</th>
          <th scope="col">Value</th>
        </tr>
      </thead>
      {groups.map(([category, rows]) => (
        <tbody key={category}>
          <tr className="builder-group">
            <th scope="colgroup" colSpan={2}>
              {category}
            </th>
          </tr>
          {rows.map((row) => (
            <tr key={row.key}>
              <th scope="row">{row.label}</th>
              <td>{renderValue(row.value)}</td>
            </tr>
          ))}
        </tbody>
      ))}
    </table>
  );
}

export default function BuilderView() {
  const [state, setState] = useState<ViewState>('checking');
  const [sources, setSources] = useState<BuilderSourceInfo[]>([]);
  const [settings, setSettings] = useState<Settings | null>(null);

  const [selected, setSelected] = useState<string[]>([]);
  const [since, setSince] = useState('');
  const [project, setProject] = useState('');
  const [subagents, setSubagents] = useState(false);
  const [narrativeOn, setNarrativeOn] = useState(false);
  const [provider, setProvider] = useState('ollama');
  const [model, setModel] = useState('');
  const [allowRemote, setAllowRemote] = useState(false);
  const [outDir, setOutDir] = useState('');

  const [progress, setProgress] = useState<BuilderProgress | null>(null);
  const [report, setReport] = useState<BuilderRunSummary | null>(null);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [confirmPurge, setConfirmPurge] = useState(false);
  const [activeScope, setActiveScope] = useState(0);

  const resultsRef = useRef<HTMLHeadingElement>(null);

  const busy = state === 'running';
  const isRemote = REMOTE_PROVIDERS.includes(provider);
  const view = useMemo(() => buildViewModel(report?.stats), [report]);
  const scope = view.scopes[activeScope] ?? view.scopes[0] ?? null;

  useEffect(() => {
    let cancelled = false;

    void (async () => {
      try {
        const available = await api.builderAvailable();
        if (cancelled) return;
        if (!available) {
          setState('unavailable');
          return;
        }

        const [found, loaded] = await Promise.all([api.builderSources(), api.getSettings()]);
        if (cancelled) return;

        setSources(found);
        setSettings(loaded);

        const builder = loaded.builder;
        const usable = found.filter((source) => source.status === 'ok').map((s) => s.kind);
        const preferred = builder.sources.filter((kind) => usable.includes(kind));
        setSelected(preferred.length > 0 ? preferred : usable);

        setSubagents(builder.include_subagents);
        setNarrativeOn(builder.narrative_enabled);
        setProvider(builder.provider);
        setModel(builder.model);
        setAllowRemote(builder.allow_remote);
        setOutDir(builder.out_dir ?? '');

        if (builder.last_report) {
          try {
            const previous = await api.builderLoad(builder.last_report);
            if (!cancelled) {
              setReport(previous);
              setState('idle');
              return;
            }
          } catch {
            // A deleted report is not an error: fall through to the empty state.
          }
        }
        if (!cancelled) setState('idle');
      } catch (e) {
        if (!cancelled) {
          setError(String(e));
          setState('error');
        }
      }
    })();

    return () => {
      cancelled = true;
    };
  }, []);

  useEffect(() => {
    const unlisten = onBuilderProgress((event) => setProgress(event));
    return () => {
      void unlisten.then((fn) => fn());
    };
  }, []);

  useEffect(() => {
    if (state === 'done') resultsRef.current?.focus();
  }, [state]);

  const toggleSource = (kind: string) => {
    setSelected((current) =>
      current.includes(kind) ? current.filter((value) => value !== kind) : [...current, kind],
    );
  };

  const persist = useCallback(
    async (lastReport: string | null) => {
      if (!settings) return;
      const next: Settings = {
        ...settings,
        builder: {
          ...settings.builder,
          sources: selected,
          include_subagents: subagents,
          narrative_enabled: narrativeOn,
          provider,
          model,
          allow_remote: allowRemote,
          out_dir: outDir.trim() || null,
          last_report: lastReport ?? settings.builder.last_report,
        },
      };
      try {
        const saved = await api.updateSettings(next);
        setSettings(saved);
      } catch {
        // Defaults are a convenience; a failed save must not fail the run.
      }
    },
    [settings, selected, subagents, narrativeOn, provider, model, allowRemote, outDir],
  );

  const run = async () => {
    setError('');
    setMessage('');
    setProgress(null);
    setConfirmPurge(false);
    setActiveScope(0);
    setState('running');

    try {
      const summary = await api.builderRun({
        sources: selected,
        since: since.trim() || null,
        project: project.trim() || null,
        include_subagents: subagents,
        narrative: narrativeOn
          ? { provider, model: model.trim(), allow_remote: allowRemote }
          : null,
        out_dir: outDir.trim() || null,
      });
      setReport(summary);
      setState('done');
      await persist(summary.out_dir);
    } catch (e) {
      const text = String(e);
      if (/cancel/i.test(text)) {
        setState('cancelled');
      } else {
        setError(text);
        setState('error');
      }
    } finally {
      setProgress(null);
    }
  };

  const cancel = async () => {
    try {
      await api.builderCancel();
    } catch (e) {
      setError(String(e));
    }
  };

  const open = async (kind: 'html' | 'folder' | 'stats') => {
    if (!report) return;
    try {
      await api.builderOpen(report.out_dir, kind);
    } catch (e) {
      setError(String(e));
    }
  };

  const copyPath = async () => {
    if (!report) return;
    try {
      await navigator.clipboard.writeText(report.out_dir);
      setMessage('Path copied to the clipboard.');
    } catch (e) {
      setError(String(e));
    }
  };

  const purge = async () => {
    if (!report) return;
    if (!confirmPurge) {
      setConfirmPurge(true);
      return;
    }
    try {
      const removed = await api.builderPurge(report.out_dir);
      setMessage(`Removed ${removed} file(s).`);
      setReport(null);
      setConfirmPurge(false);
      setState('idle');
      await persist(null);
    } catch (e) {
      setError(String(e));
      setConfirmPurge(false);
    }
  };

  if (state === 'unavailable') return null;

  if (state === 'checking') {
    return (
      <section className="card">
        <p className="muted">Checking the builder engine…</p>
      </section>
    );
  }

  const canRun =
    !busy &&
    selected.length > 0 &&
    (!narrativeOn || (model.trim().length > 0 && (!isRemote || allowRemote)));

  return (
    <section className="card builder">
      <header className="builder-header">
        <h2>Builder profile</h2>
        <p className="muted">
          A descriptive mirror of your local agent sessions: counts, distributions, and
          ratios, each with its sample size. It is not a score, a grade, or a comparison.
          Sources are read-only and nothing is uploaded.
        </p>
      </header>

      <fieldset className="builder-sources" disabled={busy}>
        <legend>Sources</legend>
        {sources.length === 0 && (
          <p className="muted">No session stores were found on this machine.</p>
        )}
        {sources.map((source) => {
          const usable = source.status === 'ok';
          return (
            <label key={source.kind} className={`builder-source${usable ? '' : ' disabled'}`}>
              <input
                type="checkbox"
                checked={selected.includes(source.kind)}
                disabled={!usable || busy}
                onChange={() => toggleSource(source.kind)}
              />
              <span className="builder-source-body">
                <span className="builder-source-name">{source.label}</span>
                <span className="muted small">
                  {statusText(source.status, source.records)}
                </span>
                {source.path && (
                  <span className="muted small builder-path" title={source.path}>
                    {source.path}
                  </span>
                )}
              </span>
            </label>
          );
        })}
      </fieldset>

      <div className="builder-options">
        <label>
          <span>Since</span>
          <input
            type="date"
            value={since}
            disabled={busy}
            onChange={(e) => setSince(e.target.value)}
          />
        </label>
        <label>
          <span>Project contains</span>
          <input
            type="text"
            value={project}
            placeholder="any workspace"
            disabled={busy}
            onChange={(e) => setProject(e.target.value)}
          />
        </label>
        <label className="builder-check">
          <input
            type="checkbox"
            checked={subagents}
            disabled={busy}
            onChange={(e) => setSubagents(e.target.checked)}
          />
          <span>Include subagent sessions</span>
        </label>
        <label>
          <span>Output directory</span>
          <input
            type="text"
            value={outDir}
            placeholder="default (app data / builder / timestamp)"
            disabled={busy}
            onChange={(e) => setOutDir(e.target.value)}
          />
        </label>
      </div>

      <fieldset className="builder-narrative" disabled={busy}>
        <legend>Narrative (optional)</legend>
        <label className="builder-check">
          <input
            type="checkbox"
            checked={narrativeOn}
            disabled={busy}
            onChange={(e) => setNarrativeOn(e.target.checked)}
          />
          <span>Ask a model to summarise the computed facts</span>
        </label>

        {narrativeOn && (
          <div className="builder-options">
            <label>
              <span>Provider</span>
              <select
                value={provider}
                disabled={busy}
                onChange={(e) => setProvider(e.target.value)}
              >
                <option value="ollama">Ollama (local)</option>
                <option value="lmstudio">LM Studio (local)</option>
                <option value="openai">OpenAI (remote)</option>
                <option value="anthropic">Anthropic (remote)</option>
              </select>
            </label>
            <label>
              <span>Model</span>
              <input
                type="text"
                value={model}
                placeholder="required"
                disabled={busy}
                onChange={(e) => setModel(e.target.value)}
              />
            </label>
            {isRemote && (
              <label className="builder-check builder-warn">
                <input
                  type="checkbox"
                  checked={allowRemote}
                  disabled={busy}
                  onChange={(e) => setAllowRemote(e.target.checked)}
                />
                <span>
                  Send the aggregate facts block to <strong>{provider}</strong>. No
                  prompt, tool output, or file path is included.
                </span>
              </label>
            )}
          </div>
        )}
      </fieldset>

      <div className="btn-row">
        {!busy ? (
          <button className="btn" disabled={!canRun} onClick={() => void run()}>
            {state === 'done' ? 'Run again' : 'Generate report'}
          </button>
        ) : (
          <button className="btn ghost danger" onClick={() => void cancel()}>
            Cancel
          </button>
        )}
        {selected.length === 0 && !busy && (
          <span className="muted small">Select at least one source.</span>
        )}
        {narrativeOn && model.trim().length === 0 && !busy && (
          <span className="muted small">A narrative needs a model id.</span>
        )}
        {narrativeOn && isRemote && !allowRemote && !busy && (
          <span className="muted small">Tick the remote consent box to continue.</span>
        )}
      </div>

      {busy && progress && (
        <div className="builder-progress">
          <p aria-live="polite">{progressLabel(progress)}</p>
          <div
            className="meter"
            role="progressbar"
            aria-valuemin={0}
            aria-valuemax={progress.total ?? 1}
            aria-valuenow={progress.done}
            aria-valuetext={progressLabel(progress)}
          >
            <div
              className="meter-fill"
              style={{
                width:
                  (progress.phase === 'probe' || progress.phase === 'read') &&
                  progress.total
                    ? `${Math.round((progress.done / progress.total) * 100)}%`
                    : '100%',
              }}
            />
          </div>
          <p className="muted small">
            {(progress.phase === 'probe' || progress.phase === 'read') && progress.total
              ? `Source ${Math.min(progress.done + 1, progress.total)} of ${progress.total}`
              : 'This can take a minute on a large store.'}
          </p>
        </div>
      )}

      {state === 'cancelled' && (
        <p className="muted" role="status">
          Cancelled — nothing was written.
        </p>
      )}

      {error && (
        <p className="builder-error" role="alert">
          {error}
        </p>
      )}

      {message && <p className="muted small">{message}</p>}

      {report && state !== 'running' && (
        <section className="builder-results" aria-labelledby="builder-results-heading">
          <h2 id="builder-results-heading" tabIndex={-1} ref={resultsRef}>
            Report — {report.sessions_analyzed} of {report.sessions_total} sessions analysed
          </h2>

          <dl className="builder-cards">
            <div>
              <dt>Sessions analysed</dt>
              <dd>{fmt.format(report.sessions_analyzed)}</dd>
            </div>
            <div>
              <dt>Sessions present</dt>
              <dd>{fmt.format(report.sessions_total)}</dd>
            </div>
            <div>
              <dt>Date range</dt>
              <dd>
                {view.range.since ?? '—'} → {view.range.until ?? '—'}
              </dd>
            </div>
            <div>
              <dt>Generated</dt>
              <dd>{view.generatedAt ?? '—'}</dd>
            </div>
            <div>
              <dt>Elapsed</dt>
              <dd>
                {report.elapsed_ms > 0
                  ? `${(report.elapsed_ms / 1000).toFixed(1)} s`
                  : 'loaded from disk'}
              </dd>
            </div>
            <div>
              <dt>Sources</dt>
              <dd>{report.sources.map((s) => s.label).join(', ') || '—'}</dd>
            </div>
          </dl>

          {report.partial && (
            <p className="muted small">
              This run skipped some records ({view.unknownVariants} unrecognised variants).
              Skipped records are excluded from every metric and listed in the report.
            </p>
          )}

          {view.scopes.length > 1 && (
            <div className="toolbar" role="tablist" aria-label="Scopes">
              {view.scopes.map((entry, index) => (
                <button
                  key={entry.key}
                  role="tab"
                  aria-selected={index === activeScope}
                  className={`btn ghost${index === activeScope ? ' active' : ''}`}
                  onClick={() => setActiveScope(index)}
                >
                  {entry.label}
                </button>
              ))}
            </div>
          )}

          {scope && <MetricTable scope={scope} />}

          {view.observations.length > 0 && (
            <details>
              <summary>Observations ({view.observations.length})</summary>
              <ul className="builder-notes">
                {view.observations.map((entry, index) => (
                  <li key={`${entry.statement}-${index}`}>{entry.statement}</li>
                ))}
              </ul>
            </details>
          )}

          <details>
            <summary>
              Suppressed metrics ({view.suppressed.length}) — insufficient data
            </summary>
            {view.suppressed.length === 0 ? (
              <p className="muted small">Every metric had enough data.</p>
            ) : (
              <table className="builder-table">
                <caption>
                  Metrics withheld because their sample was below the minimum. A withheld
                  number is better than a confident one from too few cases.
                </caption>
                <thead>
                  <tr>
                    <th scope="col">Metric</th>
                    <th scope="col">Source</th>
                    <th scope="col">N</th>
                    <th scope="col">Minimum</th>
                    <th scope="col">Reason</th>
                  </tr>
                </thead>
                <tbody>
                  {view.suppressed.map((row, index) => (
                    <tr key={`${row.key}-${row.source ?? 'union'}-${index}`}>
                      <th scope="row">{row.label}</th>
                      <td>{row.source ? sourceLabel(row.source) : 'Union'}</td>
                      <td>{fmt.format(row.n)}</td>
                      <td>{fmt.format(row.minimum)}</td>
                      <td>
                        <code>{row.reason}</code>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </details>

          {report.narrative && (
            <section className="builder-narrative-block" aria-labelledby="builder-narrative-heading">
              <h3 id="builder-narrative-heading">Narrative</h3>
              <p className="muted small">
                {report.narrative.provider}/{report.narrative.model} ·{' '}
                {report.narrative.local ? 'local' : 'remote'} · structured output:{' '}
                {report.narrative.structured_output} · validation:{' '}
                {report.narrative.validation}
              </p>
              {report.narrative.error && (
                <p className="builder-error" role="alert">
                  {report.narrative.error}
                </p>
              )}
              {report.narrative_text && <pre className="builder-prose">{report.narrative_text}</pre>}
            </section>
          )}

          <div className="btn-row">
            <button className="btn" onClick={() => void open('html')}>
              Open report
            </button>
            <button className="btn ghost" onClick={() => void open('folder')}>
              Reveal folder
            </button>
            <button className="btn ghost" onClick={() => void copyPath()}>
              Copy path
            </button>
            <button className="btn ghost danger" onClick={() => void purge()}>
              {confirmPurge ? 'Confirm purge' : 'Purge'}
            </button>
            {confirmPurge && (
              <button className="btn ghost" onClick={() => setConfirmPurge(false)}>
                Keep
              </button>
            )}
          </div>

          <p className="muted small builder-path" title={report.out_dir}>
            {report.out_dir}
          </p>
        </section>
      )}
    </section>
  );
}
