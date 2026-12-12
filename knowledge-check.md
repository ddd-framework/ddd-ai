# Knowledge check 4.1.0

Version: 4.1.0
Since: v4.0.0

## Changelog entries

- **feat: image generation with configured providers** (`AIImageGenerationService`, settings `AI.imageGeneration` in `config/app/AI/imageGeneration.php`, read per key with `Config::getSetting()`). A provider registry like the agent's voice: `provider.default` plus `provider.adapters` (name → class of `AIImageGenerationProviderAdapter`), each provider with its `apiKeyEnvironmentVariable`, `models`, host, timeout. Only CONFIGURED providers are offered (key set and not an unresolved `op://` reference); the default is the first configured one. Operations (`AIImageOperation`): text-to-image (also guided by reference images), edit (several inputs, optional mask), enhance, background removal. A request is checked against the chosen model's catalog capabilities before anything is paid; a missing capability is refused naming an offered model that has it. Gates (`refuseModelCallForIneligibleBilledScope`, the image budget with an estimate) and the usage recorder run like for a language model (usage scope `AI.ImageGeneration`); the booked cost comes from the provider's tokens, else the estimate. Offers are `AIImageModelOffer` / `AIImageModelOffers` (value object, object set); sizes are `AIImageSize` (`AIImageSizePreset` extends it). — .claude/skills/ddd-module-ai-specialist/references/image-generation.md (Settings, The call, Value objects and carriers), .claude/skills/ddd-module-ai-specialist/SKILL.md (Image Generation), README.md (Image generation), AGENTS.md (Image generation)
- **feat: OpenAI Images API adapter** (`OpenAIImageGenerationProviderAdapter`, provider `openAi`, key `AI_OPENAI_API_KEY`, the existing OpenAI key of the AI domain): `/v1/images/generations` and `/v1/images/edits` (multipart `image[]`, mask), size, quality, n 1–4, transparent background (PNG/WebP), output format, moderation, `safety_identifier`. Every returned image is probed by Core's `RasterImageDecoder::probe()` (type from the magic bytes, size from the header; anything else is dropped), its bytes kept as sent (C2PA intact). Refusals become `AIImageGenerationProviderException` (status, code, content-policy flag; no URL or key in the text). Enhance and background removal are REDRAWS on this provider (no upscaler, no segmentation model). — .claude/skills/ddd-module-ai-specialist/references/image-generation.md (Providers), .claude/skills/ddd-module-ai-specialist/SKILL.md (Image Generation), README.md (Environment Variables, Image generation), AGENTS.md (Environment Variables)
- **feat: catalog rows `OPENAI.GPT_IMAGE_2_6_SUNBURST` (default), `OPENAI.GPT_IMAGE_2_6_FLARE`, `OPENAI.GPT_IMAGE_2`** (constants on `AIModel`) with token prices, prices per quality and `imageCapabilities` (`AIImageModelCapabilities`). GPT Image 2 carries prices only (retiring 2027-02-10, not offered). — .claude/skills/ddd-module-ai-specialist/references/image-generation.md (The catalog: rows and `imageCapabilities`)
- **fix: the image cost estimate scales by the pixel area relative to 1024 × 1024** (`AIImageModelSetting::getEstimatedCostsForImages(n, w, h, quality, inputImageCount)`); it multiplied the price by the raw megabytes before (1024 × 768 cost 2.25 images). New: prices per quality, token prices, price per input image, `getCostsForTokens()`. `ArgusAIImageModelTrait` callers get the corrected estimate. — .claude/skills/ddd-module-ai-specialist/references/image-generation.md (The catalog: `getEstimatedCostsForImages()`, before 4.1)
- **feat: `app:ai:image-generation:providers`** lists the image providers (configured or not, never a key value) and the models offered; exit 1 when none is offered. — .claude/skills/ddd-module-ai-specialist/references/image-generation.md (Settings), .claude/skills/ddd-module-ai-specialist/SKILL.md (Image Generation), AGENTS.md (Console Commands), README.md (Image generation)
- Not yet supported: an exact background removal or a pixel-faithful upscaler (a fal.ai adapter; the adapter interface has `removeBackgroundExactly()` and `upscaleImage()`, called only for catalog rows that declare `backgroundRemoval: exact` / `upscale`), Google image models. — .claude/skills/ddd-module-ai-specialist/references/image-generation.md (Not yet supported), README.md, AGENTS.md (Image generation)
- Host steps: none required. The OpenAI provider is offered as soon as `AI_OPENAI_API_KEY` is in the environment of the app and the workers; check with `app:ai:image-generation:providers`. To switch it off set `'enabled' => false` in the application's `config/app/AI/imageGeneration.php`; to offer fewer models set `provider.openAi.models` there. — CHANGELOG.md, .claude/skills/ddd-module-ai-specialist/references/image-generation.md (Settings: `enabled`, `provider.<name>.models`, `app:ai:image-generation:providers`), README.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIGeneratedImage` | src/Domain/AI/Entities/ImageGeneration/AIGeneratedImage.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIGeneratedImages` | src/Domain/AI/Entities/ImageGeneration/AIGeneratedImages.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationProviderAdapter` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationProviderAdapter.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationProviderException` | src/Domain/AI/Exceptions/AIImageGenerationProviderException.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationRequest` | src/Domain/AI/Entities/ImageGeneration/AIImageGenerationRequest.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageGenerationResult` | src/Domain/AI/Entities/ImageGeneration/AIImageGenerationResult.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationService` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageInput` | src/Domain/AI/Entities/ImageGeneration/AIImageInput.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageInputs` | src/Domain/AI/Entities/ImageGeneration/AIImageInputs.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelCapabilities` | src/Domain/AI/Entities/Models/Settings/Images/AIImageModelCapabilities.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelOffer` | src/Domain/AI/Entities/ImageGeneration/AIImageModelOffer.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelOffers` | src/Domain/AI/Entities/ImageGeneration/AIImageModelOffers.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::$costsPerImageByQuality` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::$costsPerInputImage` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::$costsPerMillionImageInputTokens` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::$costsPerMillionImageOutputTokens` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::$costsPerMillionTextInputTokens` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::$imageCapabilities` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::REFERENCE_IMAGE_PIXELS` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::findEstimatedCostsPerImageInUSD()` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelSetting::getCostsForTokens()` | src/Domain/AI/Entities/Models/Settings/AIImageModelSetting.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageOperation` | src/Domain/AI/Entities/ImageGeneration/AIImageOperation.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageQualityPrice` | src/Domain/AI/Entities/Models/Settings/Images/AIImageQualityPrice.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageQualityPrices` | src/Domain/AI/Entities/Models/Settings/Images/AIImageQualityPrices.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageSize` | src/Domain/AI/Entities/Models/Settings/Images/AIImageSize.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageSizePreset` | src/Domain/AI/Entities/Models/Settings/Images/AIImageSizePreset.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageSizePresets` | src/Domain/AI/Entities/Models/Settings/Images/AIImageSizePresets.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIModel::MODEL_OPENAI_GPT_IMAGE_2` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `OpenAIImageGenerationProviderAdapter` | src/Domain/AI/Services/ImageGeneration/OpenAIImageGenerationProviderAdapter.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `app:ai:image-generation:providers` | src/Symfony/Commands/AI/ImageGenerationProvidersCommand.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` updated — the description now names
  "image generation over configured providers (AIImageGenerationService)" and the trigger "generating or editing images"
  (1012 characters, under the 1,024 limit, no hash character); the section "Image Generation" leads with the provider
  path and keeps the Argus trait path. New reference `references/image-generation.md` (settings, the call's six steps,
  carriers, catalog keys, capabilities, providers, not yet supported). Every new public symbol is named there or in the
  skill (coverage 32 of 32). The skill's `metadata.version` still says 4.0.0: bump with the release.
- References and READMEs updated: README.md (the OpenAI key also serves the image provider; section "Image
  generation"), AGENTS.md (tree, "Image generation", the command in "Console Commands", the env comment). Checked
  against the code: `runImageCall()` order (`findModelOfferOfRequest()`, `findMissingCapability()`, `composePrompt()`,
  `resolveSize()`, gates, `callProvider()`, `bookCosts()`), `USAGE_SCOPE`, `ENHANCE_INSTRUCTIONS`,
  `REMOVE_BACKGROUND_INSTRUCTIONS`, `UNRESOLVED_SECRET_PREFIX`, the settings defaults (2048, 1536, 180) match.
  Standards: the key is a secret read from env (`AI_OPENAI_API_KEY`, the existing name), every other value a setting
  read per key with `Config::getSetting()`; no own token format; returned images are probed by `RasterImageDecoder`
  (untrusted input), the Guzzle client is an allowlisted fixed-host sink.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or
  removed. The old megabyte-based estimate was documented nowhere; `ArgusAIImageModelTrait` (the only other caller of
  `getEstimatedCostsForImages()`) keeps its call and gets the corrected estimate, as the changelog says. ddd-agents
  2.7.0 (its image tools) names `AIImageGenerationService` in its tools skill.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Generate an image with the agent / from code — which service do I call?" → `ddd-module-ai-specialist`
    (Image Generation → `references/image-generation.md`; the agent's tools themselves: the ddd-agents skill).
  - "Which image providers are configured on this deployment?" → `ddd-module-ai-specialist`
    (`app:ai:image-generation:providers`).
  - "How much does a 1024 × 768 image cost / where are image prices set?" → `ddd-module-ai-specialist`
    (references/image-generation.md › The catalog).
  - "How do I add another image provider (e.g. fal.ai)?" → `ddd-module-ai-specialist` (references/image-generation.md
    › Providers).
