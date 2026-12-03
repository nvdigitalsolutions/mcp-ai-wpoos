// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pure presentation model for the Builder Profile panel (Proposal 180).
 *
 * It computes nothing. Every number arrives from the Rust engine through
 * `nvoos.builder.stats/1`; this module only groups, labels, and formats. The
 * metric catalogue is iterated generically, so a metric added in Rust appears
 * here without a code change — and cannot silently disappear.
 */

export interface BuilderSourceInfo {
  kind: string;
  label: string;
  /** Local display only. Never written to an artifact. */
  path: string | null;
  status: 'ok' | 'no_store' | 'unsupported_schema' | 'error' | string;
  records: number;
  analyzed: number;
}

export interface BuilderNarrativeInfo {
  provider: string;
  model: string;
  local: boolean;
  structured_output: string;
  validation: string;
  error: string | null;
}

export interface BuilderRunSummary {
  out_dir: string;
  elapsed_ms: number;
  sessions_analyzed: number;
  sessions_total: number;
  sources: BuilderSourceInfo[];
  artifacts: string[];
  partial: boolean;
  narrative: BuilderNarrativeInfo | null;
  /** Rendered `narrative.md`, if the run produced one. */
  narrative_text: string | null;
  stats: BuilderStats;
}

export interface BuilderFacts {
  /**
   * Fractions 0..1. Present for completeness; the panel renders
   * `metrics.capability_coverage` (percentages 0..100) and must never
   * re-normalise, or 0.75 becomes "0.75%".
   */
  capability_coverage?: Record<string, number>;
  metrics?: Record<string, unknown>;
}

export interface BuilderStats {
  contract?: string;
  metrics_version?: string;
  generated_at?: string;
  range?: { since?: string | null; until?: string | null };
  data_quality?: {
    sessions_total?: number;
    sessions_analyzed?: number;
    skips?: Record<string, number>;
    unknown_variants?: number;
  };
  facts?: {
    by_source?: Record<string, BuilderFacts>;
    union?: BuilderFacts;
  };
  suppressed?: Array<{
    key: string;
    source?: string | null;
    n: number;
    minimum: number;
    reason: string;
  }>;
  observations?: Array<{
    key: string;
    source?: string | null;
    statement: string;
    value: number;
    threshold: number;
    n: number;
  }>;
}

export interface BuilderRunRequest {
  sources: string[];
  since: string | null;
  project: string | null;
  include_subagents: boolean;
  narrative: { provider: string; model: string; allow_remote: boolean } | null;
  out_dir: string | null;
}

export type MetricValue =
  | { kind: 'scalar'; text: string }
  | { kind: 'ratio'; text: string; percent: number }
  | {
      kind: 'counts';
      entries: Array<{ key: string; count: number; percent: number }>;
      more: number;
    }
  | { kind: 'coverage'; entries: Array<{ key: string; percent: number }> };

export interface MetricRow {
  key: string;
  label: string;
  category: string;
  value: MetricValue;
}

export interface BuilderScope {
  key: string;
  label: string;
  metrics: MetricRow[];
}

export interface BuilderViewModel {
  scopes: BuilderScope[];
  suppressed: Array<{
    key: string;
    label: string;
    source: string | null;
    n: number;
    minimum: number;
    reason: string;
  }>;
  observations: Array<{ statement: string; source: string | null; n: number }>;
  generatedAt: string | null;
  range: { since: string | null; until: string | null };
  partial: boolean;
  unknownVariants: number;
}

const SOURCE_ORDER = ['zed', 'codex', 'claude_code'];

export function sourceLabel(kind: string): string {
  switch (kind) {
    case 'zed':
      return 'Zed';
    case 'codex':
      return 'Codex CLI';
    case 'claude_code':
      return 'Claude Code';
    case 'union':
      return 'Union';
    default:
      return kind;
  }
}

/** Human labels for the catalogue; unknown keys fall back to the raw key. */
const LABELS: Record<string, string> = {
  sessions_total: 'Sessions',
  messages_total: 'Messages',
  user_turns: 'User turns',
  agent_turns: 'Agent turns',
  tokens_input: 'Input tokens',
  tokens_output: 'Output tokens',
  active_days: 'Active days',
  session_span_minutes: 'Session span (min)',
  source_mix: 'Source mix',
  capability_coverage: 'Capability coverage',
  tool_calls_total: 'Tool calls',
  tool_counts: 'Tool counts',
  tool_diversity: 'Tool diversity',
  tool_error_rate: 'Tool error rate',
  read_edit_ratio: 'Read : edit ratio',
  terminal_share: 'Terminal share',
  turns_per_session: 'Turns per session',
  agent_turns_per_user_turn: 'Agent turns per user turn',
  subagent_dispatches: 'Subagent dispatches',
  explore_before_edit_share: 'Explore before edit',
  thinking_session_share: 'Thinking session share',
  ask_profile_share: 'Ask-profile share',
  plan_mode_share: 'Plan-mode share',
  edits_total: 'Edits',
  distinct_files_edited: 'Distinct files edited',
  edits_per_file: 'Edits per file',
  write_vs_edit_ratio: 'Write : edit ratio',
  error_recovery_share: 'Error recovery',
  diagnostics_calls: 'Diagnostics calls',
  model_counts: 'Model counts',
  token_share_by_model: 'Token share by model',
  sessions_by_hour: 'Sessions by hour',
  sessions_by_weekday: 'Sessions by weekday',
};

const CATEGORIES: Record<string, string> = {
  sessions_total: 'Volume',
  messages_total: 'Volume',
  user_turns: 'Volume',
  agent_turns: 'Volume',
  tokens_input: 'Volume',
  tokens_output: 'Volume',
  active_days: 'Volume',
  session_span_minutes: 'Volume',
  source_mix: 'Sources',
  capability_coverage: 'Sources',
  tool_calls_total: 'Tools',
  tool_counts: 'Tools',
  tool_diversity: 'Tools',
  tool_error_rate: 'Tools',
  read_edit_ratio: 'Tools',
  terminal_share: 'Tools',
  turns_per_session: 'Steering',
  agent_turns_per_user_turn: 'Steering',
  subagent_dispatches: 'Steering',
  explore_before_edit_share: 'Planning proxies',
  thinking_session_share: 'Planning proxies',
  ask_profile_share: 'Planning proxies',
  plan_mode_share: 'Planning proxies',
  edits_total: 'Engineering proxies',
  distinct_files_edited: 'Engineering proxies',
  edits_per_file: 'Engineering proxies',
  write_vs_edit_ratio: 'Engineering proxies',
  error_recovery_share: 'Engineering proxies',
  diagnostics_calls: 'Engineering proxies',
  model_counts: 'Models',
  token_share_by_model: 'Models',
  sessions_by_hour: 'Temporal',
  sessions_by_weekday: 'Temporal',
};

export const CATEGORY_ORDER = [
  'Volume',
  'Sources',
  'Tools',
  'Steering',
  'Planning proxies',
  'Engineering proxies',
  'Models',
  'Temporal',
  'Other',
];

function labelFor(key: string): string {
  return LABELS[key] ?? key.replace(/_/g, ' ');
}

function categoryFor(key: string): string {
  return CATEGORIES[key] ?? 'Other';
}

const integer = new Intl.NumberFormat(undefined, { maximumFractionDigits: 0 });

function isNumber(value: unknown): value is number {
  return typeof value === 'number' && Number.isFinite(value);
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function percent(numerator: number, denominator: number): number {
  if (denominator <= 0) return 0;
  return Math.round((numerator / denominator) * 100);
}

/** Presentation-only transform. Percentages the engine already computed are
 *  rendered as-is; ratios are rendered from their two counts. */
export function formatValue(key: string, value: unknown): MetricValue {
  if (isNumber(value)) {
    return { kind: 'scalar', text: integer.format(value) };
  }

  if (isRecord(value)) {
    if (isNumber(value.numerator) && isNumber(value.denominator)) {
      const pct = percent(value.numerator, value.denominator);
      return {
        kind: 'ratio',
        percent: pct,
        text: `${pct}% (${integer.format(value.numerator)}/${integer.format(value.denominator)})`,
      };
    }

    const entries = Object.entries(value).filter((entry): entry is [string, number] =>
      isNumber(entry[1]),
    );

    if (key === 'capability_coverage') {
      // Values are already 0..100 in `metrics`. Never re-normalise.
      return {
        kind: 'coverage',
        entries: entries.map(([name, pct]) => ({ key: name, percent: Math.round(pct) })),
      };
    }

    const total = entries.reduce((sum, [, count]) => sum + count, 0);
    const sorted = [...entries].sort((a, b) => b[1] - a[1]);
    const shown = sorted.slice(0, 8);

    return {
      kind: 'counts',
      entries: shown.map(([name, count]) => ({
        key: name,
        count,
        percent: percent(count, total),
      })),
      more: sorted.length - shown.length,
    };
  }

  if (typeof value === 'string') {
    return { kind: 'scalar', text: value };
  }

  return { kind: 'scalar', text: '—' };
}

function metricsFor(facts: BuilderFacts | undefined): MetricRow[] {
  const metrics = facts?.metrics;
  if (!metrics) return [];

  const rows = Object.entries(metrics).map(([key, value]) => ({
    key,
    label: labelFor(key),
    category: categoryFor(key),
    value: formatValue(key, value),
  }));

  return rows.sort((a, b) => {
    const category =
      CATEGORY_ORDER.indexOf(a.category) - CATEGORY_ORDER.indexOf(b.category);
    if (category !== 0) return category;
    return a.key.localeCompare(b.key);
  });
}

function scopeEntries(facts: BuilderStats['facts'] | undefined): Array<[string, BuilderFacts]> {
  const bySource = facts?.by_source;
  if (!bySource) return [];
  const known = SOURCE_ORDER.filter((key) => key in bySource);
  const extra = Object.keys(bySource).filter((key) => !SOURCE_ORDER.includes(key));
  return [...known, ...extra].map((key) => [key, bySource[key]] as [string, BuilderFacts]);
}

export function buildViewModel(stats: BuilderStats | null | undefined): BuilderViewModel {
  if (!stats) {
    return {
      scopes: [],
      suppressed: [],
      observations: [],
      generatedAt: null,
      range: { since: null, until: null },
      partial: false,
      unknownVariants: 0,
    };
  }

  const scopes: BuilderScope[] = scopeEntries(stats.facts).map(([key, facts]) => ({
    key,
    label: sourceLabel(key),
    metrics: metricsFor(facts),
  }));

  if (stats.facts?.union) {
    scopes.push({
      key: 'union',
      label: 'Union (labelled)',
      metrics: metricsFor(stats.facts.union),
    });
  }

  const skips = stats.data_quality?.skips ?? {};

  return {
    scopes,
    suppressed: (stats.suppressed ?? []).map((row) => ({
      key: row.key,
      label: labelFor(row.key),
      source: row.source ?? null,
      n: row.n,
      minimum: row.minimum,
      reason: row.reason,
    })),
    observations: (stats.observations ?? []).map((row) => ({
      statement: row.statement,
      source: row.source ?? null,
      n: row.n,
    })),
    generatedAt: stats.generated_at ?? null,
    range: {
      since: stats.range?.since ?? null,
      until: stats.range?.until ?? null,
    },
    partial: Object.values(skips).some((count) => count > 0),
    unknownVariants: stats.data_quality?.unknown_variants ?? 0,
  };
}
