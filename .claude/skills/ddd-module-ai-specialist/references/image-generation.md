# Image generation over configured providers

`AIImageGenerationService` (`DDD\Domain\AI\Services\ImageGeneration`) makes, edits, enhances and cuts out images
through every CONFIGURED provider. It is the service a caller uses (the agent's image tools of ddd-agents are one);
the older `ArgusAIImageModelTrait` stays for Argus entities that load an image through an Argus endpoint.

## Settings (`AI.imageGeneration`, `config/app/AI/imageGeneration.php`)

Read per key with `Config::getSetting()`: an application's file at the same path sets only the keys it changes.

| Key | Meaning |
|---|---|
| `enabled` | false: no model is offered, every call is refused (default true) |
| `provider.default` | the provider tried first (`openAi`) |
| `provider.adapters` | adapter name => class of `AIImageGenerationProviderAdapter`; an application that adds one repeats the whole map |
| `provider.<name>.apiKeyEnvironmentVariable` | the env variable of the provider's key (a secret; the setting only names it). OpenAI: `AI_OPENAI_API_KEY`, the one OpenAI key of the AI domain (`OpenAIService::API_KEY_ENV_NAME`) |
| `provider.<name>.models` | catalog names the provider serves, in the order of preference (the first offered is the default model) |
| `provider.<name>.apiHost`, `timeoutSeconds`, `moderation` | OpenAI: `api.openai.com`, 180, `auto` (or `low`) |
| `enhance.targetLongEdgePixels` | the long edge of an enhancement (2048) |
| `changes.maxLongEdgePixels` | the long edge of an edit or a cut-out without a named size (1536; the input's aspect ratio) |

A provider is offered only while its key is set and resolved: an empty value or an unresolved `op://` reference counts
as none (`AIImageGenerationProviderAdapter::isConfigured()`, `UNRESOLVED_SECRET_PREFIX`). Check a deployment with
`app:ai:image-generation:providers` (each adapter, configured or not, its models, the offered models with the default
marked; never a key value; exit 1 when no model is offered).

## The call

```php
/** @var AIImageGenerationService $aiImageGenerationService */
$aiImageGenerationService = DDDService::instance()->getService(AIImageGenerationService::class);
$aiImageGenerationRequest = new AIImageGenerationRequest();
$aiImageGenerationRequest->operation = AIImageOperation::GENERATE;   // EDIT, ENHANCE, REMOVE_BACKGROUND
$aiImageGenerationRequest->prompt = 'A cyclist in a yellow rain jacket at dusk, cinematic photo';
$aiImageGenerationRequest->size = 'landscape';                       // a preset, `auto` or `WIDTHxHEIGHT`
$aiImageGenerationResult = $aiImageGenerationService->runImageCall($aiImageGenerationRequest, $billedAccount, $conversation);
foreach ($aiImageGenerationResult->images->getElements() as $aiGeneratedImage) {
    // $aiGeneratedImage->bytes, ->contentType (measured), ->width, ->height
}
```

`runImageCall()` in this order, nothing paid before step 5 (steps 1–4 are `prepareImageCall()`):

1. `findModelOfferOfRequest()`: the named model (catalog name or provider id) or the first offer that can do the job;
   `findMissingCapability()` against its catalog capabilities. A named model that lacks one is refused with an offered
   model that has it (`BadRequestException`, "Use OPENAI.… or leave the model out").
2. `composePrompt()`: the caller's prompt (GENERATE, EDIT: required); for ENHANCE and REMOVE_BACKGROUND the platform's
   words (`ENHANCE_INSTRUCTIONS`, `REMOVE_BACKGROUND_INSTRUCTIONS`) plus the caller's.
3. `resolveSize()`: a preset, `auto`, or a free size checked with `AIImageModelCapabilities::findSizeRefusal()`;
   without a size the model's default, for a changing operation the first input's aspect ratio
   (`findLargestSizeOfAspectRatio()`, an `AIImageSize`).
4. The gates of `AIModelCallGateService` as for a language model: `refuseModelCallForIneligibleBilledScope()`, the image
   budget with `estimateCosts()` (`AIImageModelSetting::getEstimatedCostsForImages()`).
5. The provider call (`callProvider()`): `removeBackgroundExactly()` for a model whose capabilities say
   `backgroundRemoval: exact`, `upscaleImage()` for `upscale: true`, else `editImages()` (input pictures) or
   `generateImages()`. ENHANCE and REMOVE_BACKGROUND by edit set `AIImageGenerationResult::$isRerender`: the model drew
   the picture again.
6. `bookCosts()`: from the provider's tokens (`AIImageModelSetting::getCostsForTokens()`), else the estimate
   (`$isCostEstimated`); recorded once through `AIModelCallUsageRecorderService` under the usage scope
   `AIImageGenerationService::USAGE_SCOPE` (`AI.ImageGeneration`).

A provider that refuses or fails throws `AIImageGenerationProviderException` (`providerStatus`, `providerErrorCode`,
`isContentPolicyRefusal`); its message is short and safe to show (no URL, no key).

## Several calls at once

One process runs several image calls side by side (a picture set in one worker message) with three steps instead of
`runImageCall()`:

```php
$aiImageCallsInFlight = new AIImageCallsInFlight();
foreach ($aiImageGenerationRequests as $aiImageGenerationRequest) {
    // steps 1–4 of runImageCall() (a refusal throws here, nothing paid), then the request is SENT, not awaited
    $aiImageCallsInFlight->add($aiImageGenerationService->startImageCall($aiImageGenerationRequest, $billedAccount, $conversation));
}
while ($aiImageCallsInFlight->count() > 0) {
    foreach ($aiImageGenerationService->waitForSettledImageCalls($aiImageCallsInFlight, 5.0)->getElements() as $settledCall) {
        $aiImageCallsInFlight->remove($settledCall);
        $aiImageGenerationResult = $aiImageGenerationService->completeImageCall($settledCall);   // books the cost; throws the provider's failure
    }
}
```

- `AIImageGenerationService::startImageCall()` returns an `AIImageCallInFlight` (the offer, `size`, `quality`, `estimatedCosts`, the ledger's
  `AIModelCall`, the `AIImageGenerationProviderCall`); the gates ran before the request left.
- `AIImageGenerationService::waitForSettledImageCalls()` (the calls, the longest wait) lets every adapter of the calls advance its transfers
  (`AIImageGenerationProviderAdapter::advanceProviderCalls()`) until at least one call settled, none is left or the time
  passed; it returns the settled ones (`AIImageCallsInFlight::getSettled()`, `countUnsettled()`).
- `AIImageGenerationService::completeImageCall()` waits for that one call (at most `AIImageGenerationService::COMPLETE_MAX_WAIT_SECONDS` after
  its start, in steps of `AIImageGenerationService::COMPLETE_WAIT_STEP_SECONDS`), sets the operation and the redraw
  mark and books the cost exactly as `runImageCall()` does, once (`AIImageCallInFlight::$isCompleted`). Complete every
  started call, also one whose pictures are thrown away: the provider charged it. A failed call books nothing.
- Adapters: `AIImageGenerationProviderAdapter::startGenerateImages()` / `AIImageGenerationProviderAdapter::startEditImages()` default to the synchronous call, settled at once
  (`AIImageGenerationProviderCall::settledWithResult()` / `settledWithFailure()`), so every adapter works in this mode.
  The OpenAI adapter sends on a client of its own over one curl multi handle (`getAsyncGuzzleClient()`,
  `getCurlMultiHandler()`, each turn waits at most `OpenAIImageGenerationProviderAdapter::ADVANCE_SELECT_TIMEOUT_SECONDS`
  on the sockets) and settles each call from its answer with the texts of the synchronous call. An exact background
  removal and an upscale run at their start.
- `AIImageGenerationProviderCall`: `isSettled()`, `hasFailed()`, `getResult()` (throws the failure),
  `getFailure()`, `settleWithResult()`, `settleWithFailure()` (a settled call stays as it is), `startedAt`,
  `settledAt`.
- Measured (`tests/Domain/AI/Services/ImageGeneration/AIImageGenerationConcurrentCallsTest.php`, a local stand-in of
  the provider at one second per request): twelve started calls end after about one second, twelve at once.

## Value objects and carriers (`DDD\Domain\AI\Entities\ImageGeneration`)

- `AIImageGenerationRequest`: `operation` (`AIImageOperation::ALL`, `CHANGING_OPERATIONS`), `prompt`,
  `numberOfImages`, `size`, `quality`, `transparentBackground`, `outputFormat`, `modelName`, `inputImages`
  (`AIImageInputs`; the first is the one changed), `mask` (`AIImageInput`, a PNG with alpha the size of the first
  input), `targetLongEdgePixels`, `safetyIdentifier` (a hashed id of the person, for the provider's abuse detection).
- `AIImageInput::fromBytes()`: a picture the caller decoded and re-encoded already (upright, no metadata), its
  `sourceReference` (`drive/812`) for the result's description.
- `AIImageGenerationResult`: `images` (`AIGeneratedImages` of `AIGeneratedImage`: bytes as the provider sent them, a
  C2PA manifest intact, `getFileExtension()`), `aiModel`, `providerName`, `size`, `quality`, `usage`, `costs`,
  `isCostEstimated`, the provider's tokens, `isRerender`. `AIImageGenerationResult::getCostsPerImage()` divides the
  booked cost by the images delivered (the figure a tool shows per image).
- `AIImageModelOffer` / `AIImageModelOffers` (value object and object set, built per request by `findModelOffers()`):
  the catalog model, the provider's name, `isDefault`; `getCapabilities()`, `findByModelName()`, `getModelNames()`.

The request, result and input carriers hold raw binary and are never serialized: plain classes, not value objects
(like Core's `ImageMetadata`).

## The catalog (`config/app/AI/models.php`, `AIImageModelSetting`)

| Key of `settings` | Property |
|---|---|
| `costsPerImageInUSD` | the flat price of one image at 1024 × 1024 (`AIImageModelSetting::REFERENCE_IMAGE_PIXELS`) |
| `costsPerImageByQualityInUSD` | `AIImageModelSetting::$costsPerImageByQuality` (`AIImageQualityPrices` of `AIImageQualityPrice`): the estimate per quality |
| `costsPerMillionTextInputTokensInUSD`, `…ImageInputTokens…`, `…ImageOutputTokens…` | `AIImageModelSetting::$costsPerMillionTextInputTokens`, `AIImageModelSetting::$costsPerMillionImageInputTokens`, `AIImageModelSetting::$costsPerMillionImageOutputTokens`: book the real cost |
| `costsPerInputImageInUSD` | `AIImageModelSetting::$costsPerInputImage`: the estimate of one input picture |
| `imageCapabilities` | `AIImageModelSetting::$imageCapabilities` (`AIImageModelCapabilities::fromArray()`): null = no image tool offers the model |

`getEstimatedCostsForImages($count, $width, $height, $quality, $inputImageCount)` scales the price of the quality
(`AIImageModelSetting::findEstimatedCostsPerImageInUSD()`: an unknown quality takes the highest) by the area relative to 1024 × 1024, never
below one image. Before 4.1 it multiplied by the raw megabytes (1024 × 768 cost 2.25 images).

The price list a caller shows BEFORE it picks a quality: `AIImageModelOffer::findPricesPerQuality()` (an
`AIImageQualityPrices` set, one `AIImageQualityPrice` per quality of the model's capabilities, in their order, each the
estimate of one 1024 × 1024 image; a quality without its own price gets the budget gate's figure, the highest price).

`AIImageModelCapabilities`: `textToImage`, `edit`, `mask`, `transparentBackground`, `backgroundRemoval`
(`BACKGROUND_REMOVAL_EXACT` | `BACKGROUND_REMOVAL_RERENDER` | null), `upscale`, `maxImagesPerCall`,
`maxReferenceImages`, `qualities`, `defaultQuality`, `outputFormats`, `presetSizes` (`AIImageSizePresets` of
`AIImageSizePreset`, an `AIImageSize` with a name; `findByName()`, `describe()`), `defaultSize`, the free-size rule
(`sizeMultipleOf`, `maxEdgePixels`, `minPixels`, `maxPixels`, `maxAspectRatio`; `takesFreeSizes()`), `advice`;
`describeCapabilities()` for a tool text. `AIImageSize::fromSizeText()` reads `WIDTHxHEIGHT`.

Rows: `AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST` (the default), `AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE` (the
fast sibling, same token prices), `AIModel::MODEL_OPENAI_GPT_IMAGE_2` (prices only, no capabilities: kept for stored
rows, retiring at OpenAI 2027-02-10, offered by no provider).

## Providers

`AIImageGenerationProviderAdapter` (abstract service): `getProviderName()` (the name it is registered under),
`findProviderSetting()`, `getApiKeyEnvironmentVariableName()`, `isConfigured()`, `getModelNames()`, abstract
`generateImages()` and `editImages()`; `upscaleImage()` and `removeBackgroundExactly()` throw by default and are called
only for a model whose catalog row declares the capability. For several calls at once an adapter may override
`startGenerateImages()`, `startEditImages()` (send, return an unsettled `AIImageGenerationProviderCall`, never throw)
and `advanceProviderCalls()` (drive its transfers, settle what arrived); without them its calls run one by one at their
start ([Several calls at once](#several-calls-at-once)).

`OpenAIImageGenerationProviderAdapter` (`openAi`): `/v1/images/generations` (JSON) and `/v1/images/edits` (multipart
`image[]`, `mask`), `background=transparent` with PNG or WebP, `output_format`, `moderation`, `safety_identifier`.
Every answer is `b64_json`: each image is probed by Core's `RasterImageDecoder::probe()` (type from the magic bytes,
size from the header; anything else is dropped), its bytes kept as sent. OpenAI has no upscaler and no segmentation
model: its rows say `upscale: false`, `backgroundRemoval: rerender`. Its Guzzle clients (the synchronous one and the
one of the started calls, same host and timeouts) are a fixed-host sink in `config/untrusted-sinks-allowlist.php`.

A further provider: a subclass of the adapter, registered in `provider.adapters` with its settings under its name and
catalog rows with `imageCapabilities`; an application may also bind a subclass at the path of a shipped adapter.

## Not yet supported

- No exact background removal and no upscaler ship: a fal.ai adapter (BiRefNet / Bria, `backgroundRemoval: exact`)
  is not built; the interface (`removeBackgroundExactly()`, `upscaleImage()`) is ready for it.
- No Google Gemini / Imagen adapter.
