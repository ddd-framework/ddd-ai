# mgamadeus/ddd-ai -- AI Module

AI model management, prompt system, and Argus AI integration traits for the `mgamadeus/ddd` framework.

**Package:** `mgamadeus/ddd-ai` (v4.0.x)
**Namespace:** `DDD\`
**Depends on:** `mgamadeus/ddd` (^4.0), `mgamadeus/ddd-argus` (^2.0), `mgamadeus/ddd-common-money` (^1.0)

> **This module follows all DDD Core conventions.** For base patterns, see `vendor/mgamadeus/ddd/AGENTS.md` and skills in `vendor/mgamadeus/ddd`. For Argus patterns, see `vendor/mgamadeus/ddd-argus`.

## Untrusted Input (mandatory)

No byte or string from outside (uploads, URLs and their responses, third-party API bodies, model output, a client's
claims about a file) is ever executed or interpreted as code. Use the helpers of `DDD\Infrastructure\Untrusted` in
`mgamadeus/ddd` (`RasterImageDecoder`, `GuardedHttpFetchService`, `SafeXml`, `ContainedPath`, `IsolatedProcess`,
`ArchiveInspector`, `UntrustedContentResponseDto`). Any other raw sink call needs an entry with its reason in
`config/untrusted-sinks-allowlist.php`; `tests/UntrustedSinkScanTest.php` enforces it. Rule, helpers and traps: Core
skill `ddd-untrusted-input-specialist`.

## Architecture

```
src/
+-- Domain/AI/
|   +-- Entities/
|   |   +-- Models/AIModel.php, AIModels.php          [60+ AI models with pricing]
|   |   +-- Models/Settings/AILanguageModelSetting.php [Token limits, costs]
|   |   +-- Prompts/AIPrompt.php, AIPrompts.php       [Template system with parameters]
|   +-- Repo/Argus/
|   |   +-- Attributes/ArgusLanguageModel.php          [#[ArgusLanguageModel] attribute]
|   |   +-- Traits/ArgusAILanguageModelTrait.php       [LLM integration trait]
|   |   +-- Traits/ArgusAIImageModelTrait.php          [Image generation trait]
|   +-- Services/AIModelsService.php, AIPromptsService.php
|   +-- Services/ImageGeneration/                    [AIImageGenerationService, provider adapters (OpenAI)]
|   +-- Services/Texts/Rerank/AIPassageRerankService.php [passage rerank of a search: indices best-first]
|   +-- Repo/Argus/Texts/Rerank/ArgusPassageRerank.php   [its language-model op, prompt AI.Search.Rerank]
|   +-- Services/ImageCaptions/AIImageCaptionService.php [captions of pictures by the host's vision model]
|   +-- Repo/Argus/ImageCaptions/ArgusImageCaption.php   [its vision op, prompt AI.Images.Caption]
|   +-- Entities/ImageCaptions/AIImageCaption.php        [caption, keywords, visible text, tokens, cost]
|   +-- Entities/ImageGeneration/                    [request, result, inputs, model offers]
|   +-- Exceptions/AiBudgetExceededException.php
+-- Domain/Batch/Services/AI/
|   +-- OpenAIService.php                              [Direct OpenAI HTTP client]
|   +-- OpenRouterService.php                          [Multi-vendor gateway client]
+-- Presentation/Api/Batch/AI/BatchAIController.php    [4 batch endpoints]
+-- Symfony/Commands/AI/
|   +-- ModelTierOptionTrait.php                       [--model / --tier / --vendor and the model they select]
|   +-- ModelTierPicksCommand.php                      [app:ai-model:tier-picks]
|   +-- AIModelProviderEndpointsCommand.php            [app:ai-models:provider-endpoints]
+-- Modules/AI/AIModule.php
config/app/AI/
+-- models.php                                         [60+ model definitions with pricing]
+-- Prompts/                                           [Markdown prompt templates]
```

## Core Concepts

### AIModel (60+ Models)

Catalog of AI models across vendors with capability metadata and pricing:

**Vendors:** OpenAI, Google Gemini, Meta, Black Forest Labs, Fal.ai
**Types:** LANGUAGE, IMAGE, AUDIO, EMBEDDINGS
**Flags:** `isReasoningModel`, `hasVisionCapabilities`

Key models: `MODEL_OPENAI_GPT5_4` (current flagship), `MODEL_OPENAI_GPT5_4_MINI` (fast), `MODEL_OPENAI_O3` (reasoning), `MODEL_GOOGLE_GEMINI_2_5_PRO`, `MODEL_OPENAI_TEXT_EMBEDDING_3_SMALL`

### AIPrompt (Template System)

Markdown prompts with `{%parameter%}` substitution, loaded from `config/app/AI/Prompts/` via dot-notation:

```php
$prompt = AIPrompt::getService()->getAIPromptByName('Common.Texts.DetectedLanguage');
// Loads: config/app/AI/Prompts/Common/Texts/DetectedLanguage.md
$prompt->setParameter('locale', 'de-DE');
$tokens = $prompt->getEstimatedInputTokens();
```

### ArgusAILanguageModelTrait

Plug LLM capabilities into any Argus entity. The trait handles:
- Model/prompt resolution from attributes
- Vendor-specific payload formatting (OpenAI chat messages vs Gemini parts)
- Image handling (base64 data URLs for multimodal)
- Response parsing from both API formats
- Token counting and cost tracking
- Gates and usage recording through `AIModelCallGateService` / `AIModelCallUsageRecorderService` (module defaults:
  allow everything, record nothing; an application overrides them with a same-name subclass in `App\Domain\AI\Services`)
- Responses API mode, reasoning effort, provider routing, fast-mode service tier, tool calls, 503 fallback model
- Egress authentication from `ModelCallSettings` (optional application config `AI/modelCalls.php`)
- Alternatives to OpenRouter: configured OpenAI-compatible providers (`AI.modelCalls.providers`, catalog
  `modelCallProvider` / `modelCallProviderModelId`), routed in `prepareLoadEndpointInternal()`

**Three abstract methods to implement:** `getUserContent()`, `getAIPromptWithParametersApplied()`, `applyLoadResult(string)`

Every Chat Completions request sends `max_tokens` and `temperature` (default 0.8); `DEFAULT_ARGUS_TIMEOUT` is 300 s.
See CHANGELOG.md for the 3.0.0 changes.

### Cost Tracking

```php
$model = AIModelsService::instance()->getAIModelByName(AIModel::MODEL_OPENAI_GPT5_4);
$costs = $model->getEstimatedCostsForPrompt($prompt, $userContent);  // MoneyAmount
$costs = $model->getEstimatedCostsForTokens(1000, 500);              // MoneyAmount
```

Tiered pricing supported (e.g., Gemini: different rates above 200K tokens).

### Image generation

`AIImageGenerationService` makes, edits, enhances and cuts out images through the CONFIGURED providers of
`AI.imageGeneration` (`config/app/AI/imageGeneration.php`, read per key): a provider whose key variable is unset or an
unresolved `op://` reference is not offered. Capability check against the catalog's `imageCapabilities`, gates and
budget before the call, cost from the provider's tokens (usage scope `AI.ImageGeneration`). Skill reference:
`.claude/skills/ddd-module-ai-specialist/references/image-generation.md`. Not yet supported: an exact background
removal or upscaler (a fal.ai adapter), Google image models.

## Batch Endpoints

`BatchAIController` at `/api/batch/ai/`:

| Endpoint | Purpose |
|----------|---------|
| `POST /ai/openAi/chatCompletions` | OpenAI chat completions |
| `POST /ai/openAi/embeddings` | OpenAI embeddings |
| `POST /ai/openRouter/chatCompletions` | OpenRouter multi-vendor chat |
| `POST /ai/openRouter/embeddings` | OpenRouter embeddings |

Secured with `ROLE_SUPER_ADMIN`.

## Console Commands

The commands live in `DDD\Symfony\Commands\AI\` and are registered without configuration (the module's classes are
autoconfigured services; `#[AsCommand]` tags them). They read the model catalog and the configuration only; none touches a database.

| Command | Purpose |
|---------|---------|
| `app:ai-model:tier-picks [--vendor=GOOGLE]` | The AIModelsService pick per tier, per scope (a pinned scope default is named as such) and the Pareto frontier. Run it before and after a catalog change and compare. |
| `app:ai-models:provider-endpoints <catalog name\|author/model> [--tools-only] [--min-uptime=99] [--json]` | The OpenRouter providers serving a model (tool support, uptime, price, quantization), cheapest first, from OpenRouter's public endpoints API. |
| `app:ai:image-generation:providers` | The image providers of `AI.imageGeneration`: each adapter, whether its key is set (never the value), its models, and the models offered (the default marked). Exit 1 when none is offered. Reads configuration and environment only. |

`ModelTierOptionTrait` gives a command that runs a language model `--model`, `--tier` and `--vendor`:
`addModelTierOptions()` in `configure()` (it keeps a `--model` the command declared before), then
`resolveEffectiveModelName($input)` — an explicit `--model` wins, else `--tier` selects through
`AIModelsService::selectModel()` with `--vendor` as soft preference, else null (the caller's default). An unknown tier
or vendor throws `InvalidOptionException`. `writeModelSelection()` prints the source and the decision.

**Replacing a command in an application:** subclass it and **repeat** `#[AsCommand(name: …)]` with the same name (an
attribute is not inherited). `FrameworkCommandsYieldPass` of `mgamadeus/ddd` then removes the module's service for that
name. Override points: `getAIModelsService()`, `getTiers()`, `getScopes()` (tier picks); `fetchProviderEndpointsJson()`,
`writeProviderProbeHint()` (provider endpoints, the hint prints nothing by default); `createTierSelectionPolicy()`,
`describeDefaultModelSource()` (trait).

## Environment Variables

```env
PLATFORM_ARGUS_API_URL=https://...              # Argus base URL; wins over Base.Repo.argus.microservices.baseUrl
AI_OPENAI_API_KEY=sk-...                        # OpenAIService and the OpenAI image provider: every direct OpenAI caller (OpenAIService::API_KEY_ENV_NAME)
AI_MODEL_CALLS_OPENROUTER_API_KEY=sk-or-...     # OpenRouterService and direct openrouter.ai model calls
```

The batch auth account (SUPER_ADMIN) is the Core setting `Common.Cli.defaultAccountIdForCliOperations`. The model
calls' key names are settings in `AI/modelCalls.php` (`ModelCallSettings::DEFAULT_OPENROUTER_API_KEY_ENV_NAME`).

## Contributing: versions and commit messages

- **A pull request never sets a version.** Leave `version` in `composer.json` and in `package.json` as it is, and add
  no version heading to `CHANGELOG.md`. Write the changelog entry under `## Unreleased` at the top of the changelog
  (add the heading when it is missing).
- **The maintainer assigns the version at release:** bumps `composer.json` / `package.json`, renames `## Unreleased` to
  the new version and tags it. Versions are regular only (no pre-release suffixes).
- **Commit messages follow [Conventional Commits](https://www.conventionalcommits.org/):** `feat: …`, `fix: …`,
  `docs: …`, `refactor: …`, `test: …`, `chore: …`, optionally with a scope (`fix(chat): …`); a breaking change carries
  `!` after the type or a `BREAKING CHANGE:` footer.
- **Merging a pull request that still carries a version:** keep the version fields of `main`, move its changelog entry
  under `## Unreleased`, then release as usual.
- **Rebase on the current `main` before the merge,** so that only real code conflicts remain.
- **A breaking change is named.** Its changelog entry says what an application must change. The release makes it a
  major version (a package at 1.0 or above) or a minor version (a package still at 0.x).
- **No application terms in a package:** no application's name, and no logic that only one application has (its own
  posts, its own media screens, its own country rules). A package offers hooks; the application individualises
  through them. Review checks this.
- **Tags are never moved or deleted.** A mistake in a release is fixed by a new patch version.
