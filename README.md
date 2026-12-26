# mgamadeus/ddd-ai

AI model management, prompt system, and Argus AI integration traits for the [mgamadeus/ddd](https://github.com/ddd-framework/ddd) framework.

## Installation

```bash
composer require mgamadeus/ddd-ai
```

## What it does

Provides the infrastructure for AI-powered features:

- **AIModel** — catalog of 60+ AI models (OpenAI GPT-4o through GPT-5.4, o3/o4 reasoning, Meta Llama, image models FLUX/Imagen, audio, embeddings) with pricing and capability metadata
- **AIPrompt** — template system with `{%parameter%}` substitution and token estimation
- **Argus AI traits** — plug into any Argus repo entity to add LLM-powered loading via OpenAI/Google Gemini APIs
- **Batch services** — OpenAI and OpenRouter server-side integration (batch controllers for Argus endpoints)
- **Cost tracking** — per-operation cost estimation and budget enforcement

## Configuration

### AI Models

Models are loaded from `config/app/AI/models.php` (ships with 60+ model definitions). Override by placing your own `config/app/AI/models.php` in your project — project config takes priority.

### AI Prompts

Prompts are markdown files loaded from `config/app/AI/Prompts/` using dot-notation paths:

```php
$prompt = AIPrompt::getService()->getAIPromptByName('Common.Texts.DetectedLanguage');
// Loads: config/app/AI/Prompts/Common/Texts/DetectedLanguage.md
```

Override any prompt by placing a file at the same path in your project's `config/app/AI/Prompts/`.

### Environment Variables

The underlying Argus module needs its base URL: env `PLATFORM_ARGUS_API_URL` (a platform value, set per deployment),
else the committed `Base.Repo.argus.microservices.baseUrl` as the default (see
[ddd-argus](https://github.com/ddd-framework/ddd-argus)).

The batch services that call the providers directly read their keys from the environment (secrets):

```env
AI_OPENAI_API_KEY=sk-...                        # OpenAIService: every direct OpenAI caller of the AI domain
AI_MODEL_CALLS_OPENROUTER_API_KEY=sk-or-...     # OpenRouterService, and model calls sent to openrouter.ai directly
```

The OpenAI image provider of the image generation reads the same `AI_OPENAI_API_KEY` (the variable is named by the
setting `AI.imageGeneration.provider.openAi.apiKeyEnvironmentVariable`).

### Image generation

`AIImageGenerationService` generates images (also from reference pictures), edits them (optional mask), enhances them
and cuts out a subject, through the providers configured in `config/app/AI/imageGeneration.php` (read per key: an
application's file at that path sets only the keys it changes). A provider is offered only while its key variable is
set and resolved; OpenAI (`OpenAIImageGenerationProviderAdapter`, GPT Image 2.6 Sunburst and Flare) ships. A request is
checked against the model's catalog capabilities and passes the budget gate before anything is paid; the cost is booked
from the provider's tokens under the usage scope `AI.ImageGeneration`. `php bin/console app:ai:image-generation:providers`
lists what a deployment offers. One process runs many image calls at once: `startImageCall()` sends each call,
`waitForSettledImageCalls()` returns the answered ones, `completeImageCall()` hands over each result and books its cost
(the OpenAI adapter multiplexes them on one curl multi handle). Not yet supported: an exact background removal or upscaler (a fal.ai adapter; the
adapter interface has `removeBackgroundExactly()` and `upscaleImage()`), Google image models.

The model calls name their key variables in the config `AI/modelCalls.php` (`openRouterApiKeyEnvName`, default
`AI_MODEL_CALLS_OPENROUTER_API_KEY`; `liteLlmApiKeyEnvName`, `openRouterPassthroughApiKeyEnvName`, default none).

**Alternatives to OpenRouter:** a model can be served by another provider that follows the same standard (the
OpenAI-compatible Chat Completions API). The host names the provider in `AI/modelCalls.php` (`'providers' => ['<name>'
=> ['baseUrl' => 'https://llm.example.com/v1', 'apiKeyEnvName' => '<ENV_VAR_WITH_ITS_KEY>', 'reasoningFormat' =>
'reasoning']]`) and the model's catalog row names it (`'modelCallProvider' => '<name>'`, `'modelCallProviderModelId' =>
'<id at the provider>'`). Calls of that model then go to the provider instead of openrouter.ai, without the fields only
OpenRouter knows; the cost is the provider's `usage.cost`, else the catalog price. Without `providers` nothing changes.
Details: skill `ddd-module-ai-specialist` › "Alternatives to OpenRouter".

### Passage rerank

`AIPassageRerankService::rerankPassageIndices($query, $passageTexts, $budgetAccount, $billingEntity)` returns the
indices of the passages relevant to a search query, best-first (at most 40 passages of 400 characters, verdict cached
for 600 s, input order kept when the call fails) through the Argus op `ArgusPassageRerank` (prompt `AI.Search.Rerank`,
usage scope `AI.SEARCH.RERANK.RELEVANCE`). Details: skill `ddd-module-ai-specialist` › "Passage rerank".

### Image captions (vision)

> **Pictures go to your vision provider.** Once a host names a vision model, every caller of the caption service (a
> drive host with `mgamadeus/ddd-clouddrive`: every picture without a description, by default) sends picture bytes to
> that model's provider. Choose the model with that in mind; `AI.imageCaption.enabled: false` stops it.

`AIImageCaptionService::generateImageCaption($imageBytes, $languageCode, $inputKind)` returns an `AIImageCaption`
(caption in the asked language, English keywords, visible text, `containsText`, tokens and cost) through the Argus op
`ArgusImageCaption` (prompt `AI.Images.Caption`, usage scope `AI.IMAGE.CAPTION.TILE` / `AI.IMAGE.CAPTION.PREVIEW`).
The package fixes no model: the caller's, else `AI.imageCaption.model`, else the host's general vision model
`AI.vision.defaultModel` (`config/app/AI/vision.php`, null by default); none = no caption, the result names the
setting. The reasoning effort is `AI.imageCaption.reasoningEffort` (`none` … `xhigh`; null = the model's default).
The bytes' type is measured (JPEG, PNG, GIF, WebP), larger than `AI.imageCaption.maxImageBytes` (8 MB) is refused, the model's answer is cleaned and capped; the call never throws. Details: skill `ddd-module-ai-specialist` ›
"Image captions (vision)".

## Service registration

Add to your project's `services.yaml`:

```yaml
# DDD Module: ddd-ai
DDD\Domain\AI\Services\:
    resource: '%kernel.project_dir%/vendor/mgamadeus/ddd-ai/src/Domain/AI/Services/*'
    public: true

DDD\Domain\Batch\Services\AI\:
    resource: '%kernel.project_dir%/vendor/mgamadeus/ddd-ai/src/Domain/Batch/Services/AI/*'
    public: true
```

## Usage

### Adding AI to an Argus repo entity

```php
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Traits\ArgusAILanguageModelTrait;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;

#[ArgusLoad(
    loadEndpoint: 'POST:/ai/openRouter/chatCompletions',
    cacheLevel: ArgusCache::CACHELEVEL_MEMORY_AND_DB,
    cacheTtl: ArgusCache::CACHELEVEL_NONE
)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::MODEL_OPENAI_GPT5_2,
    defaultAIPromptName: 'My.Custom.Prompt',
)]
class ArgusMyAIEntity extends MyEntity
{
    use ArgusTrait, ArgusAILanguageModelTrait;

    public function getAIPromptWithParametersApplied(): AIPrompt
    {
        $prompt = $this->getAIPrompt();
        $prompt->setParameter('locale', 'de-DE');
        return $prompt;
    }

    public function getUserContent(): string|array
    {
        return 'The text to process';
    }

    protected function applyLoadResult(string $resultText): void
    {
        $this->result = $resultText;
    }
}
```

**Reasoning effort:** `#[ArgusLanguageModel(reasoningEffort: ArgusOpenAIReasoningEffort::LOW)]` fixes it in code. To let
the host choose it, override the protected `getReasoningEffortSettingPath()` with a dot path (e.g.
`'My.Feature.reasoningEffort'`) and ship that key with a null default in your config: `resolveReasoningEffort()` takes
the setting when it holds one of `ArgusOpenAIReasoningEffort::ALL` (`none` … `xhigh`), else the attribute's value; an
unknown value is logged once and ignored. The effort is sent only to a model with `isReasoningModel`.

**Model as a host setting:** `#[ArgusLanguageModel(defaultAIModelName: …, modelNameSettingPath: 'My.Feature.model')]`
lets the host name the model in its config: `getAIModel()` takes the catalog model named by that setting ahead of the
scope, the tier and the default name; null or empty = the attribute's choice, an unknown name is logged once and
ignored. The decision model of the packages is `AIModel::DEFAULT_DECISION_MODEL` (pinned, moves only with a release).

### Supported vendors

- **OpenAI** (default) — chat completions, embeddings, audio, image
- **Google Gemini** — alternative payload format, auto-detected by vendor
- **Fal.ai** — image generation models (FLUX, Sana, etc.)
- **OpenRouter** — multi-model gateway

## Batch controllers

The module ships `BatchAIController` with endpoints for:
- `/ai/openRouter/chatCompletions` — LLM chat completions
- `/ai/openRouter/embeddings` — text embeddings

Import in your project's `routes.yaml` to activate:

```yaml
batch_ai:
    resource: '%kernel.project_dir%/vendor/mgamadeus/ddd-ai/src/Presentation/Api/Batch/AI'
    type: annotation
    prefix: '/api/batch'
```

Or extend the controller in your app to customize behavior.

### Security

Batch endpoints must be secured with ROLE_SUPER_ADMIN. Ensure your `security.yaml` includes:

```yaml
# config/symfony/default/packages/security.yaml
security:
    access_control:
        - { path: ^/api/batch, roles: ROLE_SUPER_ADMIN }
```

Argus clients authenticate automatically using the account named by the Core setting
`Common.Cli.defaultAccountIdForCliOperations`:

```php
// config/app/Common/Cli.php — must have SUPER_ADMIN role; its bearer token is sent with every Argus API call
return ['defaultAccountIdForCliOperations' => 1];
```

See [ddd-argus](https://github.com/ddd-framework/ddd-argus) for the full security configuration example.
