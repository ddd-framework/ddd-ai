# Changelog

## 4.9.0 (2026-12-26)

### Added

- **Support configurable alternatives to OpenRouter that follow the same standard.** A host names providers that
  serve the OpenAI-compatible Chat Completions API in `AI/modelCalls.php` (`providers` => name => `baseUrl`,
  `apiKeyEnvName`, `reasoningFormat`: `reasoning` | `reasoning_effort` | `none`), and a catalog row names its provider
  (`modelCallProvider`) and its id there (`modelCallProviderModelId`, default `externalId`). A call of such a model whose
  endpoint is the direct OpenRouter Chat Completions API goes to `<baseUrl>/chat/completions` with `Authorization:
  Bearer` and the provider's model id; no field only OpenRouter knows is sent (`provider` block, OpenRouter id), every
  vendor gets the Chat Completions body. The cost is the provider's `usage.cost`, else the catalog price. A model
  naming an unknown provider, an incomplete entry or a missing key stops the call with an `InternalErrorException` that
  names the setting or env var. New: `ModelCallProvider`, `ModelCallProviders`, `ModelCallSettings::$providers`,
  `AIModel::$modelCallProvider` / `$modelCallProviderModelId`, the trait's `findModelCallProviderOfAIModel()` and
  `getModelCallProviderOfLoad()`. Without `providers` every request is byte-identical to before. Requires
  `mgamadeus/ddd-argus` ^2.1.0 (the hook that sets the endpoint before the load reads it). No host step.

## 4.8.0 (2026-12-24)

### Added

- **Claude Opus 5.6 in the catalog:** `AIModel::MODEL_ANTHROPIC_CLAUDE_OPUS_5_6` (`claude-opus-5-6`, OpenRouter
  `anthropic/claude-opus-5.6`, released 2026-12-21). Anthropic's published prices and limits are those of Opus 5.5:
  $4 / $20 per 1M, cache read $0.20, cache write 1.25x (5 min) / 2x (1 h), 1M context, 128K output. Effort, the carry-over
  of earlier thinking, the refused forced tool choice and the agent wire (`agentWireApi: messages`) are taken over from
  Opus 5.5 — Anthropic states that 5.6 accepts the same thinking, effort and tool choice settings; 5.6 itself is not
  probed yet. No measured speed or benchmark: the model changes no tier pick and is picked by name.
  Differences Anthropic documents for 5.6: it requires 30-day data retention (a zero-data-retention organisation is
  refused on the direct API); a returned thinking block whose earlier history changed is refused ("bound to a different
  conversation"); its thinking blocks are not carried over to another model; nonstandard schema keywords such as
  `nullable` are refused in structured outputs and strict tools.
  Opus 5.5 stays in the catalog: a stored or configured `ANTHROPIC.CLAUDE_OPUS_5_5` keeps resolving to 5.5 and never
  moves by itself. A host that wants 5.6 changes its configured model names.

## 4.7.1 (2026-12-23)

### Fixed

- **gpt-oss-120b never runs on Google's endpoints:** the catalog entry `AIModel::MODEL_OPENAI_GPT_OSS_120B` carries
  `providerFilters` `ignore: ['google-vertex', 'google-ai-studio']`. Those endpoints dropped the last token of a JSON
  answer and still reported `finish_reason` "stop" (`{"ranking":["c0"]` without `}`), so the passage rerank
  (`ArgusPassageRerank`) silently kept the unranked order. The `ignore` merges into the OpenRouter `provider` block
  beside the call's `sort` and `preferredProviders`; every other host stays eligible. A host that wants Google back
  sets its own `providerFilters` on the model in its `config/app/AI/models.php`.
- **An unranked rerank answer is logged:** when `ArgusPassageRerank::applyLoadResult()` finds no ranking, it logs the
  warning `ArgusPassageRerank::UNRANKED_ANSWER_LOG_MESSAGE` with the reason (`cut`, `unparseable`, `empty`), finish
  reason, native finish reason, provider, model, token counts, candidate count and the first 200 characters of the
  answer. The input order is kept as before. Seams: `isCutJsonAnswer()`, `buildUnrankedAnswerLogContext()`,
  `writeUnrankedAnswerWarning()`.

## 4.7.0 (2026-12-17)

### Added

- **GPT-6.1 Terra** (`AIModel::MODEL_OPENAI_GPT6_1_TERRA`): the mid tier of GPT-6.1, below Sol; $1.00/$5.00 per 1M,
  cached input $0.05, above 272K prompt tokens $2.00/$7.50 (OpenRouter list, checked 2026-12-17). No agent tier, no
  verified fast tier.
- **GPT-6 / 6.2 / 6.3 Astra** (`MODEL_OPENAI_GPT6_ASTRA`, `MODEL_OPENAI_GPT6_2_ASTRA`, `MODEL_OPENAI_GPT6_3_ASTRA`):
  6.3 is the current OpenAI flagship ($8/$40, cached $0.40, above 272K $16/$60, like 6.2); GPT-6 Astra $10/$50. No
  agent tier (no weighted agentic benchmark catalogued), no verified fast tier.
- **Jev 1.14 and Jev 1.16** (`MODEL_TYPESAFE_JEV_1_14`, `MODEL_TYPESAFE_JEV_1_16`): decision models with text and
  image state; Jev 1.16 adds bounding boxes and is booked at $0.021 per 1M input (OpenRouter shows a 50 % discount on
  the $0.042 of 1.13 / 1.14, no end date published), output free.
- **`AIModel::DEFAULT_DECISION_MODEL`** = Jev 1.16: the one constant every decision class names. Pinned to the
  version, never `~typesafe/jev-latest`; it moves only with a release.
- **Model as a host setting:** `ArgusLanguageModel::$modelNameSettingPath` (new attribute argument, by name):
  `getAIModel()` takes the catalog model named by that setting ahead of scope, tier and `defaultAIModelName`; an
  unknown name is logged once and ignored.

### Host / operator

- Nothing changes for an existing call: no class of this package sets `modelNameSettingPath`, and no pin or tier
  moved. Code that names `MODEL_TYPESAFE_JEV_1_13` keeps running on 1.13; follow the decision model with
  `AIModel::DEFAULT_DECISION_MODEL` instead.
- A tool that compares the catalog with OpenRouter's model list reads `/api/v1/models?output_modalities=all`: the
  plain list omits the decision models (output modality `decisions`).
- Two prices are assumptions, marked `ASSUMPTION` in `config/app/AI/models.php`: the Jev 1.16 discount (no end date
  published; back to $0.042 when it ends) and the 12h cache-write factor 2.5x of the new GPT-6.x rows (taken from the
  Sol family, not listed for them).

## 4.6.0 (2026-12-14)

### Added

- **Reasoning effort as a host setting** (`ArgusAILanguageModelTrait`): an op overrides the new protected
  `getReasoningEffortSettingPath()` with a dot path; `resolveReasoningEffort()` takes that setting when it holds a known
  effort (`ArgusOpenAIReasoningEffort::ALL`, new, with `ArgusOpenAIReasoningEffort::isKnownReasoningEffort()`; `none`
  included), else the attribute's `reasoningEffort` as before. An unknown value is logged once and ignored, never
  failing the call. Both payload paths (Chat Completions, Responses) read the effort through it.
- **`AI.imageCaption.reasoningEffort`** (default null): the reasoning effort of picture captions
  (`ArgusImageCaption::REASONING_EFFORT_SETTING_PATH`).

### Host / operator

- Nothing changes by default (null = the attribute's effort or the model's default). A host that captions with a
  reasoning model sets e.g. `'reasoningEffort' => 'none'` in its `config/app/AI/imageCaption.php` (or a stage file);
  with `'model' => 'OPENAI.GPT6_LUNA'` beside it, captions run on GPT-6 Luna at the lowest effort. No code, no subclass.

## 4.5.0 (2026-12-13)

### Added

- **Image captions by the host's vision model** (`AIImageCaptionService::generateImageCaption()` →
  `AIImageCaption`): a caption in the asked language, English keywords, the visible text and whether the picture
  holds text, for a picture's bytes (JPEG, PNG, GIF, WebP, measured; at most `AI.imageCaption.maxImageBytes`). No model
  is fixed in the package: the caller's model, else `AI.imageCaption.model`, else the new general vision setting
  `AI.vision.defaultModel`; none = no caption, the reason names the setting. Each call is booked in the AI usage logs
  under `AI.IMAGE.CAPTION.TILE` / `AI.IMAGE.CAPTION.PREVIEW` (model, tokens, cost). Prompt `AI.Images.Caption`. Model
  output is cleaned and capped (control, text-direction and invisible characters). Used by `mgamadeus/ddd-clouddrive`
  for pictures without description.

### Host / operator

- Nothing changes until a host names a vision model: `AI.vision.defaultModel` (e.g. `OPENAI.GPT6_LUNA`, a model of
  `AI.models` with `hasVisionCapabilities`) in `config/app/AI/vision.php`, or `AI.imageCaption.model` for captions
  only. **Once it is set, a drive host with `mgamadeus/ddd-clouddrive` sends pictures without a description to that
  provider by default** (switch off: `AI.imageCaption.enabled: false`, or the drive's per-tenant switches).

### Tests

- test: `AIImageGenerationConcurrentCallsTest` stops the workers of its `php -S` server (PHP_CLI_SERVER_WORKERS) before the parent, also
  from a shutdown function; they outlived every run before.

## 4.4.0

### Host / operator

- **No step needed, no breaking change.** No new setting, right, console option or schema step; floors unchanged.
- **Ships with the package:** the prompt `AI.Search.Rerank` (`config/app/AI/Prompts/AI/Search/Rerank.md`; an
  application's own file at that path still overrides it) and the usage scope `AI.SEARCH.RERANK.RELEVANCE` of the
  rerank's costs. The rerank calls gpt-oss-120b over OpenRouter and is never capped by an AI budget; a host usage gate
  that refuses the call leaves the input order.
- Update together with mgamadeus/ddd-agents (its conversation search reranks through this service and no longer
  ships the prompt file).

- **feat(rerank): a generic passage rerank.** `AIPassageRerankService::rerankPassageIndices(string $query, array
  $passageTexts, ?Account $budgetAccount = null, ?Entity $billingEntity = null): array` returns the indices of the
  passages relevant to a query, best-first, through the new Argus op `ArgusPassageRerank` (gpt-oss-120b, reasoning
  effort `low`, fastest provider, not capped by the AI budget). At most `MAX_RERANK_CANDIDATES` (40) passages of
  `RERANK_PASSAGE_CHARACTERS` (400) characters are sent; a parseable verdict is honoured exactly (drops included), a
  failed call keeps the input order, a verdict is cached for `RERANK_VERDICT_CACHE_TTL_SECONDS` (600). The prompt
  `AI.Search.Rerank` (`config/app/AI/Prompts/AI/Search/Rerank.md`) and the usage scope `AI.SEARCH.RERANK.RELEVANCE`
  now ship with this package (`ArgusPassageRerank::AI_PROMPT_NAME`, `AI_USAGE_SCOPE`); mgamadeus/ddd-agents moves its
  conversation-search rerank onto it and no longer ships the prompt file. No breaking change. Host steps: none (an
  application's own `config/app/AI/Prompts/AI/Search/Rerank.md` still overrides the prompt). — skill
  `ddd-module-ai-specialist` › "Passage rerank (search precision)"; README › "Passage rerank".

## 4.3.0

- **feat: several image calls of one process run at once.** `AIImageGenerationService::startImageCall()` runs the
  checks and gates of `runImageCall()` and sends the request without waiting (`AIImageCallInFlight`),
  `waitForSettledImageCalls()` lets the started calls (`AIImageCallsInFlight`) progress and returns the settled ones,
  `completeImageCall()` hands over a result and books its cost once. Adapters gain `startGenerateImages()`,
  `startEditImages()` and `advanceProviderCalls()` (`AIImageGenerationProviderCall`); the defaults run the call at once,
  so an application's adapter works unchanged. The OpenAI adapter multiplexes the started calls on one curl multi
  handle (`ADVANCE_SELECT_TIMEOUT_SECONDS`); measured against a local stand-in, twelve one-second calls end after about
  one second. `runImageCall()` keeps its signature and behaviour (its checks moved into `prepareImageCall()`).
  No breaking change: the new methods are additions. Host steps: none.

## 4.2.0

- **feat: price per quality of an image model offer** (`AIImageModelOffer::findPricesPerQuality()`, an
  `AIImageQualityPrices` set in the order of the model's qualities, each the estimate of one 1024 × 1024 image), so a
  model list can name every quality's price instead of the default quality's only.
- **feat: cost per image of an image call** (`AIImageGenerationResult::getCostsPerImage()`: the booked cost divided by
  the images delivered).
  Host steps: none.

## 4.1.0

- **feat: image generation with configured providers** (`AIImageGenerationService`, settings `AI.imageGeneration` in
  `config/app/AI/imageGeneration.php`, read per key with `Config::getSetting()`). A provider registry like the agent's
  voice: `provider.default` plus `provider.adapters` (name → class of `AIImageGenerationProviderAdapter`), each provider
  with its `apiKeyEnvironmentVariable`, `models`, host, timeout. Only CONFIGURED providers are offered (key set and not
  an unresolved `op://` reference); the default is the first configured one. Operations (`AIImageOperation`):
  text-to-image (also guided by reference images), edit (several inputs, optional mask), enhance, background removal.
  A request is checked against the chosen model's catalog capabilities before anything is paid; a missing capability
  is refused naming an offered model that has it. Gates (`refuseModelCallForIneligibleBilledScope`, the image budget
  with an estimate) and the usage recorder run like for a language model (usage scope `AI.ImageGeneration`); the
  booked cost comes from the provider's tokens, else the estimate. Offers are `AIImageModelOffer` / `AIImageModelOffers`
  (value object, object set); sizes are `AIImageSize` (`AIImageSizePreset` extends it).
- **feat: OpenAI Images API adapter** (`OpenAIImageGenerationProviderAdapter`, provider `openAi`, key
  `AI_OPENAI_API_KEY`, the existing OpenAI key of the AI domain): `/v1/images/generations` and `/v1/images/edits`
  (multipart `image[]`, mask), size, quality, n 1–4, transparent background (PNG/WebP), output format, moderation,
  `safety_identifier`. Every returned image is probed by Core's `RasterImageDecoder::probe()` (type from the magic
  bytes, size from the header; anything else is dropped), its bytes kept as sent (C2PA intact). Refusals become
  `AIImageGenerationProviderException` (status, code, content-policy flag; no URL or key in the text). Enhance and
  background removal are REDRAWS on this provider (no upscaler, no segmentation model).
- **feat: catalog rows `OPENAI.GPT_IMAGE_2_6_SUNBURST` (default), `OPENAI.GPT_IMAGE_2_6_FLARE`, `OPENAI.GPT_IMAGE_2`**
  (constants on `AIModel`) with token prices, prices per quality and `imageCapabilities` (`AIImageModelCapabilities`).
  GPT Image 2 carries prices only (retiring 2027-02-10, not offered).
- **fix: the image cost estimate scales by the pixel area relative to 1024 × 1024**
  (`AIImageModelSetting::getEstimatedCostsForImages(n, w, h, quality, inputImageCount)`); it multiplied the price by
  the raw megabytes before (1024 × 768 cost 2.25 images). New: prices per quality, token prices, price per input
  image, `getCostsForTokens()`. `ArgusAIImageModelTrait` callers get the corrected estimate.
- **feat: `app:ai:image-generation:providers`** lists the image providers (configured or not, never a key value) and
  the models offered; exit 1 when none is offered.
- Not yet supported: an exact background removal or a pixel-faithful upscaler (a fal.ai adapter; the adapter
  interface has `removeBackgroundExactly()` and `upscaleImage()`, called only for catalog rows that declare
  `backgroundRemoval: exact` / `upscale`), Google image models.
- Host steps: none required. The OpenAI provider is offered as soon as `AI_OPENAI_API_KEY` is in the environment of
  the app and the workers; check with `app:ai:image-generation:providers`. To switch it off set
  `'enabled' => false` in the application's `config/app/AI/imageGeneration.php`; to offer fewer models set
  `provider.openAi.models` there.

## 4.0.0

**BREAKING: major release 4.0.0.** Requires `mgamadeus/ddd` ^4.0 and `mgamadeus/ddd-argus` ^2.0 (their env names and
settings standard). Old env names are not read beside the new ones: no alias, no fallback. The renames ship in
`renames.json`.

| Old | New |
|---|---|
| `OPENROUTER_KEY` | `AI_MODEL_CALLS_OPENROUTER_API_KEY` (`OpenRouterService`, and the default of `AI.modelCalls.openRouterApiKeyEnvName`) |
| `OPEN_AI_KEY` | `AI_OPENAI_API_KEY` (`OpenAIService`; one name for every direct OpenAI caller of the AI domain) |

- **Added:** `OpenAIService::API_KEY_ENV_NAME`, `OpenRouterService::API_KEY_ENV_NAME`,
  `ModelCallSettings::DEFAULT_OPENROUTER_API_KEY_ENV_NAME`.
- **Changed:** an unset key no longer fails while `OpenAIService` / `OpenRouterService` is built (a `TypeError`); the
  call is sent without a key and answers the provider's 401.
- **Host steps:** rename the env variables and their secret-manager entries (`vendor/bin/ddd-renames` finds and
  rewrites them). A host whose `AI/modelCalls.php` names its own `openRouterApiKeyEnvName` keeps that name; one that
  names `OPENROUTER_KEY` there renames it too (a config value, so `ddd-renames` lists it as a hit to check). Argus 2.0
  renames `ARGUS_API_ENDPOINT` to `PLATFORM_ARGUS_API_URL`; the batch auth account is Core's setting
  `Common.Cli.defaultAccountIdForCliOperations`.

## 3.9.2

- Fix: the package ships the Doctrine model of the usage log (`DBAIUsageLogModel`). It was never committed, so an
  application that installs the package without its post-update scripts (an image built with `--no-scripts`) had no
  such class, and every caller that reads the model's table name failed with "Class not found". A test checks that
  every DB repository of the package ships the model it names (`tests/ShippedDoctrineModelsTest.php`).

## 3.9.1

- Fix: `ArgusAIImageModelTrait` reflects on its own. Its property defaults read the trait's constants through `self::`,
  which PHP refuses when the trait itself is reflected ("Cannot access trait constant self::DEFAULT_WIDTH directly");
  Symfony's debug resource tracking does that when the package lies outside the application's vendor directory (a
  path repository, a linked checkout), and the container build died. The defaults are literals now (unchanged values);
  a test reflects every trait of the package.

## 3.9.0

- **AI cost ledger.** New entity `DDD\Domain\AI\Entities\UsageLogs\AIUsageLog` (table `AIUsageLogs`, set `AIUsageLogs`,
  repos `DBAIUsageLog(s)`) and `AIUsageLogsService`: one row per booked cost with the account, feature, usage and
  envelope scope, source, model, prompt, tokens (input, output, cached, cache-write, reasoning), web searches, session
  seconds, cost in USD and initiator. The module's `AIModelCallUsageRecorderService` books into it when the config
  `AI.usageLog.enabled` is true (default false, so nothing changes for an application without the table) and reports
  the cost to the open envelope (`recordBookedCost`). A row the ledger cannot write (table missing, database gone) is
  logged as an error; the model call that caused the cost is never failed by it. `recordFee()` books a cost that is no
  model call. Override points: `attributeUsageLog()` (more columns with a same-path entity subclass, same table),
  `findFeature()`, `findAccountIdConfiningTheReader()` (default: an admin with access to all resources reads every
  row, any other account its own). Run `app:generate-doctrine-models-for-entities` for `DBAIUsageLogModel` and create
  the table before switching it on.
- **`AIModelCall::$subjectEntity`**: the record a call works for (a conversation, a voice call), for the usage record
  only; the gate never reads it. A repo names it with `ArgusAILanguageModelTrait::getSubjectEntityForUsageRecording()`
  (default none), whoever builds a call (a voice session) passes it to the constructor.
- Tests: the ledger off by default, every priced call booked when on and a call without costs not, a ledger that
  cannot write logged without failing the call, the feature default. Module skill: "The AI cost ledger".

## 3.8.3

- **GPT-Live in the catalog.** `AIModel::MODEL_OPENAI_GPT_LIVE_1_1` (`OPENAI.GPT_LIVE_1_1`, wire id `gpt-live-1.1`) and
  `MODEL_OPENAI_GPT_LIVE_1` (`OPENAI.GPT_LIVE_1`, `gpt-live-1`): `AUDIO`, priced by session second
  (`costsPerSessionSecondInUSD` 0.05 / 60), no `agentTier`, so never a candidate of the automatic model choice.
  `gpt-live-1` stays only so sessions run on it keep their price. An application that carried its own `gpt-live-*`
  entries may drop them.
- **New: `AIModelsService::getAIModelByExternalId(string $externalId, ?string $type = null): ?AIModel`** — the catalog
  entry a provider knows by its wire id (first match in catalog order), so a caller holding a provider's model id
  finds the entry and its price without the catalog's own name.
- Tests.

## 3.8.2

- **The price per session second is read for every model type.** `settings.costsPerSessionSecondInUSD` of an `AUDIO`
  (or `EMBEDDINGS`) catalog entry is hydrated (an `AILanguageModelSetting` carrying only the price), so a session-only
  model such as a realtime voice model is priced by `AISessionUsageService::recordSessionSeconds()`. Before, only
  `LANGUAGE` and `IMAGE` entries kept it, and an application restored it with an override. File a session-only model
  as `AUDIO`: only `LANGUAGE` models are candidates of the automatic model choice, so it never answers a text turn. An
  entry of another type without the key keeps no settings, as before. Tests.

## 3.8.1

- Catalog: GPT-6 Luna and GPT-6.2 Sol state their reasoning carry-over (`capped` at 1,000) under
  `agenticUseCase.previousReasoningByWireApi` for `AIModel::AGENT_WIRE_API_RESPONSES` instead of model-wide. Luna was
  measured on the Responses API (the comparison arm ran over Chat Completions with carry-over off); Sol takes the same
  value by decision without a measurement of its own. On Chat Completions (also the catalog default wire of both) the
  agent's defaults now apply. Kimi K3.1 Pro stays model-wide. A host that wants the old behaviour sets
  `previousReasoning` in its own `models.php` copy.

## 3.8.0

- The carry-over of a model's own earlier reasoning per wire API, additive: `agenticUseCase.previousReasoningByWireApi`
  (`'<wire api>' => <same shape as agenticUseCase.previousReasoning>`, keys `AIModel::AGENT_WIRE_API_*`; value objects
  `AIModelWireApiPreviousReasoningCarryOver` in the set `AIModelWireApiPreviousReasoningCarryOvers` on
  `AIModelAgenticUseCaseConfig::$previousReasoningByWireApi`). For a value measured on one wire only: on a call over that
  wire it replaces the model-wide `previousReasoning` as a whole; on every other wire the model-wide value applies. An
  entry without the key behaves as before.
- The one resolver: `AIModel::getAgenticPreviousReasoningCarryOver(?string $agentWireApi = null)` (also
  `AIModelAgenticUseCaseConfig::getPreviousReasoningForAgentWireApi()`). An agent passes the wire API the call speaks
  after any fallback; without an argument the model's catalog `agentWireApi` decides, so existing callers keep working.
- Catalog load: a known wire key counts in any case; an unknown key is kept as written (a wire a newer agent speaks)
  and logged as a warning; a key that is no string, a value that is no array or one without a valid field is skipped.
  Nothing throws.
- Catalog: Claude Opus 5.5 `all` moved under `messages` (measured on the Messages API only); on another wire the
  agent's defaults apply. Kimi K3.1 Pro (`currentTurn`), GPT-6 Luna and GPT-6.2 Sol (`capped` at 1,000) stay model-wide:
  the catalog does not record the wire they were measured on. A host that knows it states them per wire in its own
  `models.php` copy.

## 3.7.0

- Booking of session seconds (a realtime voice session billed by time), additive: `AISessionUsageService::recordSessionSeconds(AIModelCall, float $seconds, ?MoneyAmount $costsPerSessionSecond)`
  hands the usage to `AIModelCallUsageRecorderService` like a priced token answer; `AIModelCallUsage::$sessionSeconds`
  (0 for token calls), the catalog key `settings.costsPerSessionSecondInUSD` for language and image models
  (`AIModelSetting::$costsPerSessionSecond`, `getEstimatedCostsForSessionSeconds()`). A session without a price books
  nothing. A host recorder that books into budget pots reads `sessionSeconds` and `costs` as it reads tokens.

## 3.6.0

- **Changed:** the carry-over of a model's own earlier reasoning moved into the agentic block of the catalog:
  `agenticUseCase.previousReasoning`, the value object `AIModelPreviousReasoningCarryOver` on
  `AIModelAgenticUseCaseConfig::$previousReasoning` (`AIModel::getAgenticPreviousReasoningCarryOver()`). Fields, all
  optional (null = the agent's next source decides): `carryOver` (`off`, `currentTurn`, `capped`, `all`; constants
  `AIModelPreviousReasoningCarryOver::CARRY_OVER_*`), and for `capped` `capTokens` (max), `keptTokensAtCut` (min: at a
  cut, whole steps are kept from the newest back until at least this many reasoning tokens), `keptStepsAtCut` and
  `headroomTokensAfterCut` (after a cut, the next one waits until the carried sum exceeds max(cap, kept + headroom)).
  An invalid value reads as unset. The top-level key `previousReasoningCarryOver`, `AIModel::$previousReasoningCarryOver`,
  `AIModel::getPreviousReasoningCarryOver()` and `AIModel::PREVIOUS_REASONING_CARRY_OVER*` are removed, without an alias.
- Catalog: Kimi K3.1 Pro keeps `currentTurn` (moved); GPT-6 Luna and GPT-6.2 Sol `capped` at 1,000 reasoning tokens
  (measured on Luna: the more of its own earlier reasoning it sees, the more it reasons per call and the slower it
  answers; a cap of 1,000 instead of 4,000 kept the first call of a turn short at equal quality); Claude Opus 5.5 `all`
  (with its earlier thinking replayed it thinks less per call; the replay is read from the prompt cache, a cut rewrites
  the cache from the first removed step).
- **Host steps:** update `mgamadeus/ddd-agents` to 0.3.3 or newer together with this release (older versions call the
  removed getter; the package declares the conflict). A host catalog that sets `previousReasoningCarryOver` on a model
  moves it to `'agenticUseCase' => ['previousReasoning' => ['carryOver' => …]]` — the old key is no longer read.

## 3.5.0

- Agent wire API `messages` (`AIModel::AGENT_WIRE_API_MESSAGES`, in `CATALOG_AGENT_WIRE_APIS`): the Anthropic Messages
  API as a third value of the catalog's `settings.agentWireApi`. The key names the wire a model works best on:
  `messages` for the Claude models probed on it (Opus 5.5, Sonnet 5.5, Haiku 5.5, Fable 5.1, Fable 5.2), `responses`
  where a host sets it for an OpenAI model, absent = Chat Completions. Claude Sonnet 5 (refuses mid-conversation tool
  additions) and Claude Haiku 4.5 (no adaptive thinking) stay on Chat Completions. Host-overridable per model.
- **Changed:** `AIModel::getAgentWireApi()` returns the catalog's `settings.agentWireApi` as written (absent or empty
  = Chat Completions). It no longer maps the value onto `CATALOG_AGENT_WIRE_APIS` and no longer logs and replaces an
  unknown one: this package stores the facts an agent reads and checks none of them. The agent that reads the value
  decides what it speaks (mgamadeus/ddd-agents 0.2.0 speaks Chat Completions for a value it does not know and logs
  it), so a later wire API needs no release of this package. A caller that compared the result with a constant and
  wrote the catalog value in another case or with blanks uses `AIModel::canonicalAgentWireApi()`.
- Hooks for an answer shape of another wire API on the language-model trait: `isAnswerObjectWithoutEnvelope()`
  (asked by `unwrapAIModelResponse()`; default: an object with `choices`), `extractAnswerText()` and
  `extractAnswerUsage()` (defaults: the Responses readers). A repo that speaks a wire API the trait does not compose
  (the agent egress on the Messages API) overrides them together with `extractToolCallsFromResponse()`; the trait
  itself reads no Messages answer.
- **Changed:** the Responses readers (`extractOpenAIResponsesText()`, `extractOpenAIResponsesUsage()`) read only a
  Responses answer (`isOpenAIResponsesAnswer()`: `object: "response"`, an `output` list without `choices`, or
  `output_text`). Before, any answer with `usage.input_tokens` was booked as Responses usage; an answer of another
  wire API names its usage with the same keys and counts it differently (Messages: the uncached remainder only).
- Model catalog: Claude Sonnet 5.5 (`MODEL_ANTHROPIC_CLAUDE_SONNET_5_5`, $2 / $10 per 1M, cache read $0.10), Claude
  Haiku 5.5 (`MODEL_ANTHROPIC_CLAUDE_HAIKU_5_5`, $0.10 / $0.50 per 1M up to 100K prompt tokens, $0.50 / $2.50 above,
  cache read $0.01) and Claude Fable 5.2 (`MODEL_ANTHROPIC_CLAUDE_FABLE_5_2`, $8 / $40 per 1M, cache read $0.20), each
  with 1M context, 128K output, Anthropic cache markers and no invented speed or benchmark row.
  `supportsForcedToolChoice` is false for Sonnet 5.5 and Fable 5.2 and true for Haiku 5.5 (probed).
- **Host step:** update `mgamadeus/ddd-agents` to 0.2.0 or newer together with this release. Older agent versions
  refuse a conversation on a model whose catalog entry names `messages`; Composer blocks that pair
  (`conflict: mgamadeus/ddd-agents <0.2.0`). A host that stays on ddd-agents 0.1.x stays on ddd-ai 3.4.x.

## 3.4.8

- Model catalog `supportsForcedToolChoice` (?bool, explicit on every tool model, host-overridable):
  `AIModel::acceptsForcedToolChoice()` is false for Claude Opus 5.5 and Claude Fable 5.1, which answer a forced
  `tool_choice` (`required` or a named function; Messages API `any` / a named tool) with a 400 (`tool_choice: type
  "tool" and "any" are not supported for this model.`); null = not decided (forced as before).

## 3.4.7

- Model catalog `previousReasoningCarryOver` (`AIModel::PREVIOUS_REASONING_CARRY_OVERS`: off, currentTurn, capped, all;
  host-overridable): whether an agent sends the model's own reasoning items of earlier calls back
  (`AIModel::getPreviousReasoningCarryOver()`, null = the caller's default). Kimi K3.1 Pro: `currentTurn` (it keeps its
  verdicts in its reasoning, not in its visible text).

## 3.4.6

- Model catalog: `transportTimeoutSeconds` (int, optional, overridable per model in the host's
  `config/app/AI/models.php`): the total time one HTTP attempt to the model may take (`AIModel::getTransportTimeoutSeconds()`,
  default `DEFAULT_TRANSPORT_TIMEOUT_SECONDS` 300). Kimi K3.1 Pro: 120 s — a hanging host behind OpenRouter held the
  connection for 300 s with padding bytes, so only a total timeout per attempt fires.
- Language-model repos: `$providerOrderRotation` rotates the OpenRouter `order` of a request
  (`AIModelProviderFilters::rotateOrderOfProviderBlock()`, only `order` changes — `only`, `ignore`, `quantizations`,
  `data_collection` and `allow_fallbacks` stay; never on a console pin), for a retry that should ask the next host
  first; `$lastResponseStatusCode` and `getLastResponseHeaders()` describe the last response.

## 3.4.5

- Model catalog: `supportsParallelToolCalls` (bool, explicit per language model, overridable per model in the host's
  `config/app/AI/models.php`; read through `AIModel::sendsParallelToolCalls()`). A request with tools carries
  `parallel_tool_calls: true` only when it is not false. Kimi K3.1 Pro: false — none of its OpenRouter endpoints accepts
  the parameter, and with its catalog `requireParameters` OpenRouter answered every tool call with 404 "No endpoints found
  that can handle the requested parameters". Every other language model with tools: true (as sent until now). Undecided
  (null, sent as before): Perplexity Sonar and Typesafe JEV 1.13 (no tools), GPT-5 Search API (no OpenRouter route),
  o3-mini, o4-mini and Grok 4.1 Fast (no longer listed on OpenRouter).

## 3.4.4

- Model catalog: Moonshot AI Kimi K3.1 Pro (`AIModel::MODEL_MOONSHOT_KIMI_K3_1_PRO`, OpenRouter
  `moonshotai/kimi-k3.1-pro`): reasoning + vision, 1M context, output capped at 128K (the lowest allowed host);
  $2.00 / $10.00 per 1M, cached input $0.20, automatic prefix caching. No agent tier. Its catalog routing sends it only
  to US/EU full-precision hosts (DeepInfra, Fireworks, Together, Amazon Bedrock; never Moonshot AI or Alibaba), without
  fallback, `data_collection: deny`, `require_parameters: true`, quantizations fp16 / bf16 / fp8.
- Provider routing per model: the catalog's `providerFilters` also take `only`, `dataCollection`, `requireParameters`
  and `quantizations` (written as OpenRouter's `only`, `data_collection`, `require_parameters`, `quantizations`). A
  host overrides them per model in its own `config/app/AI/models.php`. The OpenAI Responses body towards OpenRouter or
  the LiteLLM proxy now carries the same `provider` block as the Chat Completions body (it carried none).
- Prompt caching: the Claude models (Opus 5.5, Sonnet 5, Fable 5.1, Haiku 4.5) declare `anthropicCacheControl` with
  write prices 1.25x (default 5 min) and 2x (`AIModel::PROMPT_CACHE_WRITE_TTL_ONE_HOUR`).

## 3.4.3

- Model catalog: OpenAI GPT-6.2 Sol (`AIModel::MODEL_OPENAI_GPT6_2_SOL`, OpenRouter `openai/gpt-6.2-sol`), released
  2026-11-17: reasoning + vision, 1.05M context, 128K output; $2.00 / $10.00 per 1M, cached input $0.10, above 272K
  prompt tokens $4.00 / $15.00 (same as GPT-6.1 Sol, which stays). No agent tier (no weighted agentic benchmark
  catalogued) and no fast mode (not verified).

## 3.4.1

- `ArgusAILanguageModelTrait::$lastRequestPayload` holds the payload of the last call on every request shape: the
  Perplexity, Gemini (`generation_config`) and OpenAI Responses API bodies set it like the Chat Completions body. Before,
  those three left it unset, so it read null or the payload of an earlier Chat Completions call of the same object.

## 3.4.0

- Console commands in `DDD\Symfony\Commands\AI\`, registered without configuration; an application replaces one by a
  subclass that repeats `#[AsCommand]` with the same name (`FrameworkCommandsYieldPass` of `mgamadeus/ddd`):
  - `app:ai-model:tier-picks [--vendor=…]`: the AIModelsService pick per tier and per scope and the Pareto frontier.
    A scope with a pinned default (AGENTIC, COMPACTION, ORCHESTRATOR) is printed as "pinned default of the scope"
    without a cost; `getModelForScope()` records no decision for it, so the decision of the previous selection is not
    shown in its row. An unknown `--vendor` fails the command.
  - `app:ai-models:provider-endpoints <model>`: the OpenRouter providers serving a catalog model or a raw
    `author/model` id (tool support, uptime, price, quantization), cheapest first; `--tools-only`, `--min-uptime`,
    `--json`. A raw id of another shape is refused before any request.
- `ModelTierOptionTrait`: `--model`, `--tier`, `--vendor` for a command that runs a language model, and
  `resolveEffectiveModelName()` (explicit model, else the tier's pick with the vendor as soft preference, else null).
  `addModelTierOptions()` keeps a `--model` the command declared before; an unknown tier or vendor throws
  `InvalidOptionException`.
- `ModelSelectionContext::uniqueKey()` includes `appliesAgentLoopClassification` and `requiresAgentEligible`: two
  contexts that differ only there no longer share a cached pick.
- Skill: the default compaction threshold per context window (`effectiveContextTokens`) and the console commands.

## 3.3.0

- Model catalog: OpenAI GPT-6.1 Sol (`AIModel::MODEL_OPENAI_GPT6_1_SOL`, OpenRouter `openai/gpt-6.1-sol`): reasoning +
  vision, 1.05M context, 128K output; $2.00 / $10.00 per 1M, cached input $0.10, above 272K prompt tokens
  $4.00 / $15.00. No agent tier (no weighted agentic benchmark catalogued yet) and no fast mode (not verified).

## 3.2.1

- The model catalog's `settings.agentWireApi` and `settings.agentReasoningContext` reach the model: `AIModelsService`
  did not read them, so `AIModel::getAgentWireApi()` answered Chat Completions and `getAgentReasoningContext()` null
  for every model.

## 3.2.0

Requires mgamadeus/ddd ^3.19.

- `AIUsageEnvelopesService`: the open AI usage envelopes of the process (nesting, `openEnvelope()` /
  `closeEnvelope()`), the AI-budget bypass grants riding on them (`AIBudgetBypassGrant`, restore as
  `AIBudgetBypassGrantRestore`) and recordings of booked costs (`startRecordingBookedCosts()`, `AIUsageBookedCosts`
  with one `AIUsageScopeBookedCost` per usage scope). The base keeps everything in memory; an application persists
  envelopes by overriding `persistEnvelopeOpening()` / `persistEnvelopeClosing()`, and decides `isEnvelopeScope()` /
  `isBookedCostCountedElsewhere()` (config `AI.usageScopesCountedElsewhere`). The service is a worker state resetter:
  a Messenger worker empties it before every consumed job.
- `AIUsageEnvelopeContext`, `AIUsageInitiator`, the `WithAIEnvelope` attribute (declares the envelope scope of a class
  or method; the application or a module opens the envelope from it).
- Exceptions: `MissingAIEnvelopeException`, `MissingAIScopeException`, `AIScopeNotEligibleException` (wire code
  `AI_SCOPE_NOT_ELIGIBLE`), `AIModelCallFailedException`, `AIModelCallTransportFailedException`.
- Model catalog: `settings.agentWireApi` (`chatCompletions` / `responses`) and `settings.agentReasoningContext`
  (`all_turns` / `current_turn` / `auto`) on `AILanguageModelSetting`, read through `AIModel::getAgentWireApi()` and
  `getAgentReasoningContext()` (an unknown value is logged and answers the default).

## 3.1.2

- The repository moved to the ddd-framework organisation: github.com/ddd-framework. Links updated; no code changes.

## 3.1.1

- `getLastLoadFailureReason()` keeps the upstream error message when a gateway answers an upstream error with HTTP 2xx
  and an `error` / `message` body (`no parseable answer: <message>`); 3.1.0 returned only `no parseable answer`.

## 3.1.0

Requires `mgamadeus/ddd-argus` ^1.3.2.

- `getLastLoadFailureReason(): ?string` on the language-model trait: why the last load failed (the transport
  rejection, the upstream HTTP status and message, or an answer without text); null after a successful load. A load
  never throws for a failed answer; check this (or `getArgusSettings()->isLoadedSuccessfully`) before using the result.

## 3.0.0

Requires `mgamadeus/ddd` ^3.14.3 and `mgamadeus/ddd-argus` ^1.3.1. A major release: the language-model and image-model
Argus traits are rebuilt; check every repo class that uses them before upgrading.

### Breaking / consumer-visible

- **Request shape (Chat Completions):** every request sends `max_tokens` and `temperature`, reasoning models included;
  `max_completion_tokens` is gone. A class without its own `temperature` now sends the trait default `0.8` (2.x sent
  none, so the provider used its own default). Body key order: `model`, `max_tokens`, `temperature`, `messages`, then
  the optional keys.
- **A Gemini model towards an OpenRouter-bound endpoint** gets the Chat Completions body; the Gemini-native body is
  built only for a Gemini endpoint.
- **Failed loads are not cached:** an answer without text (and without tool calls) clears its Argus cache entry.
- **Timeout:** `DEFAULT_ARGUS_TIMEOUT = 300` s applies when `#[ArgusLoad]` declares no timeout (2.x: none).
- **Recorded runs:** `getArgusCallKind()` returns the usage scope (`ddd-argus` adds the class name).
- **Pricing:** every answer with usage is priced from the catalog (or the provider-reported cost) and handed to the
  usage recorder; a model used by a repo must carry prices and an `openRouterExternalId` in the catalog.
- **Removed:** `isAIBudgetSufficientForOperation()` (replaced by the gate service, below).
- **`billAICostsTo(?Account $account, ?Entity $entityWithinAccount)`:** replaces the 2.x budget-owner setters; read the
  result with `getAccountBilledForAICosts()` / `getEntityWithinAccountBilledForAICosts()`.
- **Lookups:** a model or prompt lookup of the trait no longer leaves `throwErrors` switched on.

### New

- **`AIModelCallGateService`** (default: lets every call through) — staged checks before a call goes out:
  `refuseModelCallWithoutUsageScopeOrEnvelope`, `refuseModelCallForIneligibleBilledScope`,
  `needsCostEstimateForBudgetCheck`, `refuseModelCallWithoutBilledAccount`, `loadBudgetSettingsOfBilledAccount`,
  `refuseModelCallOverBudget`, `refuseImageModelCallOverBudget`.
- **`AIModelCallUsageRecorderService`** (default: records nothing) — `recordModelCallUsage(AIModelCall, AIModelCallUsage)`
  once per priced answer.
- An application overrides either with a subclass of the same name in `App\Domain\AI\Services`; the framework's service
  lookup returns the subclass.
- Value objects `AIModelCall`, `AIModelCallUsage`, `ModelCallSettings` (egress settings from the optional application
  config `AI/modelCalls.php`: `liteLlmHost`, `liteLlmApiKeyEnvName`, `openRouterApiKeyEnvName`,
  `openRouterPassthroughApiKeyEnvName`, `mandatedRefusalPrefix`; defaults in code).
- `#[ArgusLanguageModel]` keeps its 2.x parameters in place and adds `aiUsageScope`, `fallbackAIModelName`, `apiMode`
  (`ArgusOpenAIApiMode`), `reasoningEffort` (`ArgusOpenAIReasoningEffort`), `preferredModelTier`,
  `preferredModelVendor`, `maxModelBlendedCostPer1MUsd`, `modelScope`, `enforceBudget`,
  `providerPrioritizationStrategy`, `fastMode`.
- OpenAI Responses API mode, reasoning effort (`reasoning: {effort}` towards OpenRouter), provider routing (`provider`
  block), service tier for fast-mode models, tool calls, a declared system prompt in the `system` role with the task
  prompt leading the user content (`<user-data>` envelope), a 503 fallback model, image parts given as data URLs.
- `AIImageModelSetting::getEstimatedCostsForImages()`.
- PHPUnit tests for payload shapes, gate stages and usage recording.
