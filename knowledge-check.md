# Knowledge check 4.9.0

Version: 4.9.0
Since: v4.8.0

## Changelog entries

- **Support configurable alternatives to OpenRouter that follow the same standard.** A host names providers that serve the OpenAI-compatible Chat Completions API in `AI/modelCalls.php` (`providers` => name => `baseUrl`, `apiKeyEnvName`, `reasoningFormat`: `reasoning` | `reasoning_effort` | `none`), and a catalog row names its provider (`modelCallProvider`) and its id there (`modelCallProviderModelId`, default `externalId`). A call of such a model whose endpoint is the direct OpenRouter Chat Completions API goes to `<baseUrl>/chat/completions` with `Authorization: Bearer` and the provider's model id; no field only OpenRouter knows is sent (`provider` block, OpenRouter id), every vendor gets the Chat Completions body. The cost is the provider's `usage.cost`, else the catalog price. A model naming an unknown provider, an incomplete entry or a missing key stops the call with an `InternalErrorException` that names the setting or env var. New: `ModelCallProvider`, `ModelCallProviders`, `ModelCallSettings::$providers`, `AIModel::$modelCallProvider` / `$modelCallProviderModelId`, the trait's `findModelCallProviderOfAIModel()` and `getModelCallProviderOfLoad()`. Without `providers` every request is byte-identical to before. Requires `mgamadeus/ddd-argus` ^2.1.0 (the hook that sets the endpoint before the load reads it). No host step. — skill `ddd-module-ai-specialist` › "Alternatives to OpenRouter (configured providers)" (config shape, catalog keys, routing, reasoning formats, cost, errors, what does not change, code symbols); README › "Alternatives to OpenRouter"; AGENTS.md trait capability list. The follow-up commit of the same release (`getModelCallProviderOfLoad()` answers already before the load for a resolved model) is part of this entry and is taught in the same skill section.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIModel::$modelCallProvider` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::$modelCallProviderModelId` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::getModelCallProviderModelId()` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::isServedByModelCallProvider()` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusAILanguageModelTrait::findModelCallProviderOfAIModel()` | src/Domain/AI/Repo/Argus/Traits/ArgusAILanguageModelTrait.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusAILanguageModelTrait::getModelCallProviderOfLoad()` | src/Domain/AI/Repo/Argus/Traits/ArgusAILanguageModelTrait.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ModelCallProvider` | src/Domain/AI/Entities/ModelCalls/ModelCallProvider.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ModelCallProviders` | src/Domain/AI/Entities/ModelCalls/ModelCallProviders.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ModelCallSettings::$providers` | src/Domain/AI/Entities/ModelCalls/ModelCallSettings.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ModelCallSettings::findModelCallProvider()` | src/Domain/AI/Entities/ModelCalls/ModelCallSettings.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` — new section "Alternatives to OpenRouter (configured providers)"; the pass qualified the two trait methods (`ArgusAILanguageModelTrait::…`) and added the before-the-load behaviour of `getModelCallProviderOfLoad()`. Description names "alternatives to OpenRouter (AI.modelCalls.providers, catalog modelCallProvider)" and the trigger "serving a model over a non-OpenRouter provider"; the pass restored the "generating/editing images" trigger the change had dropped to fit the 1,024-character limit (1,014 now).
- References and READMEs updated: README › "Alternatives to OpenRouter" (config and catalog keys, link to the skill section); AGENTS.md trait capability list. No reference file needed.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or removed. The description of the change dropped some wording (`agentEligible`, "project overrides", "also per host setting"); the capabilities stay in the body, only the routing words are shorter. No contradiction found: the existing statements on OpenRouter routing, `reasoning` vs `reasoning_effort` and the Gemini/Perplexity paths now carry the exception for a configured provider in the new section. Downstream: the endpoint hook it relies on is taught in ddd-argus 2.1.0 (`ddd-module-argus-specialist`).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "How do I route one catalog model to our own OpenAI-compatible endpoint instead of OpenRouter?" → `ddd-module-ai-specialist` (description: "alternatives to OpenRouter (AI.modelCalls.providers …)", "serving a model over a non-OpenRouter provider").
  - "A model call throws 'names the model call provider …, which AI.modelCalls.providers does not configure' — what is missing?" → `ddd-module-ai-specialist` (section "Errors"; description names `AI.modelCalls.providers`).
