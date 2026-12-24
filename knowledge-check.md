# Knowledge check 4.8.0

Version: 4.8.0
Since: v4.7.1

## Changelog entries

- **Claude Opus 5.6 in the catalog:** `AIModel::MODEL_ANTHROPIC_CLAUDE_OPUS_5_6` (`claude-opus-5-6`, OpenRouter `anthropic/claude-opus-5.6`, released 2026-12-21). Anthropic's published prices and limits are those of Opus 5.5: $4 / $20 per 1M, cache read $0.20, cache write 1.25x (5 min) / 2x (1 h), 1M context, 128K output. Effort, the carry-over of earlier thinking, the refused forced tool choice and the agent wire (`agentWireApi: messages`) are taken over from Opus 5.5 — Anthropic states that 5.6 accepts the same thinking, effort and tool choice settings; 5.6 itself is not probed yet. No measured speed or benchmark: the model changes no tier pick and is picked by name. Differences Anthropic documents for 5.6: it requires 30-day data retention (a zero-data-retention organisation is refused on the direct API); a returned thinking block whose earlier history changed is refused ("bound to a different conversation"); its thinking blocks are not carried over to another model; nonstandard schema keywords such as `nullable` are refused in structured outputs and strict tools. Opus 5.5 stays in the catalog: a stored or configured `ANTHROPIC.CLAUDE_OPUS_5_5` keeps resolving to 5.5 and never moves by itself. A host that wants 5.6 changes its configured model names. — skill `ddd-module-ai-specialist` (SKILL.md, key model constants); `AIModel` docblock of the constant

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIModel::MODEL_ANTHROPIC_CLAUDE_OPUS_5_6` | src/Domain/AI/Entities/Models/AIModel.php | `.claude/skills/ddd-module-ai-specialist/SKILL.md` (key model constants) |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` — the Opus 5.6 bullet now names the constant with its class (`AIModel::MODEL_ANTHROPIC_CLAUDE_OPUS_5_6`) and states that the package sends no strict schema (JSON mode is `json_object`, tools without `strict`), so the `nullable` refusal does not hit it; the forced-tool-choice list and the per-wire reasoning carry-over list name Opus 5.6. The description needs no new trigger: it already routes model catalog and model choice questions.
- References and READMEs updated: none needed — the README names no single model, the only reference (`image-generation.md`) is about image models. `AIModel` docblocks: `$supportsForcedToolChoice` says Opus 5.5+, Opus 5.5's `@usage` no longer calls it THE premium model and names 5.6 as successor.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the skill's forced-tool-choice list (only Opus 5.5 and Fable 5.1, missing Sonnet 5.5 and Fable 5.2 too) completed; Opus 5.5 `@usage` "The Anthropic PREMIUM-tier model" corrected. No symbol renamed or removed; Opus 5.5 is not retired (`RETIRED_MODEL_SUCCESSORS` unchanged), so packages that name it keep working. Catalog row checked against Opus 5.5: identical except ids, description and comments.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Which constant do I configure to run the agent on Claude Opus 5.6, and does it accept a forced tool choice?" → `ddd-module-ai-specialist`; "Does my stored Opus 5.5 model name move to 5.6 after the update?" → `ddd-module-ai-specialist` (no, it keeps resolving to 5.5).
