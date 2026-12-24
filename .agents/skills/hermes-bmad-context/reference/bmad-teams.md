# BMAD team (from `.bmad/teams/feature-development.yaml`)

- **Team:** NV oOS Feature Development Team — GSD × BMAD, Phases 0–9.
- **Pattern:** orchestrator (supervisor delegates to specialized workers).
- **Config version:** 1.0.

## Members

| Role | Agent | Assistant | Model | Phases | Breaks down to |
|---|---|---|---|---|---|
| orchestrator | `nv-oos-scrum-master` | the-orchestrator | GPT-4o | 0, 4, 7, 9 | load `.context/active/[feature].md`; route via `delegate_to_agent`; `check_workflow_health`; enforce gates; release (7); archive + learnings (9) |
| researcher | `nv-oos-analyst` | the-research-operative | GPT-4o-mini | 1 | `deep_research` + `generate_research_report`; `verify_information` before the brief |
| product_manager | `nv-oos-product-manager` | the-content-drafter | GPT-4o | 2 | formalise brief → PRD |

> Remaining members (architect, developer, qa) follow the same shape in
> `.bmad/teams/feature-development.yaml`; read the YAML for the authoritative
> responsibilities + model per member.

## Orchestration rules

- Orchestrator routes each phase to the correct specialist agent.
- A phase **gate** must pass before advancing (see each role's handoff
  criteria).
- Context is loaded from `.context/active/[feature].md` at Phase 0 and
  archived at Phase 9.
- Artifacts persist across sessions (structured artefacts, not chat history).
