# PD-5 — Local model and hardware manifest

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Infrastructure lead; NV oOS eval lead
- **Consulted:** Partner IT
- **Informed:** Pilot squad
- **Scope:** pilot
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

Local eval must make zero paid calls and be reproducible. The harness documents that vLLM can differ from Hugging Face and that GGUF scores match only within quantization noise, so hardware alone is not a sufficient record.

## Decision Drivers

- Zero paid calls in local mode.
- Reproducible across weeks.
- Known nondeterminism, measured rather than assumed.
- A manifest a second engineer can replay.

## Considered Options

1. vLLM on GPU + manifest.
2. Ollama / llama.cpp + manifest.
3. Hosted API only.
4. No manifest.

## Decision Outcome

Chosen option (recommended): **A pinned run manifest, with vLLM when a GPU is available and Ollama/llama.cpp otherwise**, because the manifest, not the backend, is what makes results reproducible; either backend is acceptable when revision, quantization, **backend version**, decoding, **batch size**, and hardware are recorded.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because week-over-week comparisons become defensible.
- Good, because a second engineer can replay the run.
- Bad, because every backend or quantization change requires a new manifest and a fresh baseline.

### Confirmation

Three runs of a 50-item smoke set vary by no more than 2 percentage points; otherwise the configuration is treated as nondeterministic and CIs are reported. The manifest records `runtime.version` and `execution.batch_size`, because reproducibility is scoped to the same backend build and batch configuration.

## Pros and Cons of the Options

### Option 1 — vLLM + manifest

- Good, because throughput and continuous batching are strong.
- Bad, because outputs can differ from the HF reference.

### Option 2 — Ollama / llama.cpp + manifest

- Good, because it is simple and CPU-capable.
- Bad, because quantized scores carry quantization noise.

### Option 3 — Hosted API only

- Good, because it is easy to size.
- Bad, because it violates the zero-paid-call requirement.

### Option 4 — No manifest

- Good, because there is no paperwork.
- Bad, because no result can be defended.

## More Information

**Evidence to attach**

- Run manifest committed to the repo.
- Three smoke runs with pass rate and latency.
- Model digest verified.
- p50/p95 latency for the representative task.

**Sources**

- [EleutherAI lm-evaluation-harness](https://github.com/EleutherAI/lm-evaluation-harness)
