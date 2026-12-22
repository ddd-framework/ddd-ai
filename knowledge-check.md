# Knowledge check 4.7.1

Version: 4.7.1
Since: v4.7.0

## Changelog entries

- **gpt-oss-120b never runs on Google's endpoints:** the catalog entry `AIModel::MODEL_OPENAI_GPT_OSS_120B` carries `providerFilters` `ignore: ['google-vertex', 'google-ai-studio']`. Those endpoints dropped the last token of a JSON answer and still reported `finish_reason` "stop" (`{"ranking":["c0"]` without `}`), so the passage rerank (`ArgusPassageRerank`) silently kept the unranked order. The `ignore` merges into the OpenRouter `provider` block beside the call's `sort` and `preferredProviders`; every other host stays eligible. A host that wants Google back sets its own `providerFilters` on the model in its `config/app/AI/models.php`. — skill `ddd-module-ai-specialist` › "Catalog `providerFilters`" (request shapes, merge into the `provider` block, gpt-oss-120b listed) and › "Passage rerank" (why gpt-oss-120b ignores the Google hosts)
- **An unranked rerank answer is logged:** when `ArgusPassageRerank::applyLoadResult()` finds no ranking, it logs the warning `ArgusPassageRerank::UNRANKED_ANSWER_LOG_MESSAGE` with the reason (`cut`, `unparseable`, `empty`), finish reason, native finish reason, provider, model, token counts, candidate count and the first 200 characters of the answer. The input order is kept as before. Seams: `isCutJsonAnswer()`, `buildUnrankedAnswerLogContext()`, `writeUnrankedAnswerWarning()`. — skill `ddd-module-ai-specialist` › "Passage rerank" (warning constant, every context key, `writeUnrankedAnswerWarning()` seam); class docblock of `ArgusPassageRerank`

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIImageCaption` | src/Domain/AI/Entities/ImageCaptions/AIImageCaption.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageCaptionService` | src/Domain/AI/Services/ImageCaptions/AIImageCaptionService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::DEFAULT_DECISION_MODEL` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_1_TERRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_2_ASTRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_3_ASTRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_ASTRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_TYPESAFE_JEV_1_14` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_TYPESAFE_JEV_1_16` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIPassageRerankService` | src/Domain/AI/Services/Texts/Rerank/AIPassageRerankService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusImageCaption` | src/Domain/AI/Repo/Argus/ImageCaptions/ArgusImageCaption.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusLanguageModel::$modelNameSettingPath` | src/Domain/AI/Repo/Argus/Attributes/ArgusLanguageModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusOpenAIReasoningEffort::ALL` | src/Domain/AI/Repo/Argus/Attributes/ArgusOpenAIReasoningEffort.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusOpenAIReasoningEffort::isKnownReasoningEffort()` | src/Domain/AI/Repo/Argus/Attributes/ArgusOpenAIReasoningEffort.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusPassageRerank` | src/Domain/AI/Repo/Argus/Texts/Rerank/ArgusPassageRerank.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` updated (catalog `providerFilters`
  paragraph, passage-rerank bullet); the description already names "provider routing", "passage rerank" and "reranking
  search hits", no change needed.
- References and READMEs updated: none needed; README › "Passage rerank" (input order kept on failure) and AGENTS.md
  still hold.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or
  removed; no contradiction found in README, AGENTS.md or the skill. Docs match the code (filter merged by
  `AIModelProviderFilters::applyToProviderBlock()` beside `sort`; `preferredProviders` still sets `order` when the
  filter sets none; a console order pin replaces the filters, as the skill says).
- Standards (`ddd-standards`): no own token, secret or setting format in the diff.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The passage rerank silently returns the unranked order — why, and where do I see it?" → `ddd-module-ai-specialist`
  - "How do I keep one OpenRouter provider away from a single catalog model?" → `ddd-module-ai-specialist`
