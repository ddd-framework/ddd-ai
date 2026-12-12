<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffers;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Entities\ModelCalls\AIModelCall;
use DDD\Domain\AI\Entities\ModelCalls\AIModelCallUsage;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageSize;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\AI\Services\AIModelCallGateService;
use DDD\Domain\AI\Services\AIModelCallUsageRecorderService;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Money\MoneyAmount;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * AI image generation over every CONFIGURED provider ({@see AIImageGenerationProviderAdapter}): which models are offered
 * ({@see findModelOffers()}: the models of the providers whose key is set, the default provider's first), the check of a
 * request against the chosen model's catalog capabilities BEFORE anything is paid ({@see prepareImageCall()}: a model
 * that lacks a capability is refused with the name of an offered model that has it), the gates of `AIModelCallGateService`
 * (eligibility, the image budget with the catalog's estimate), the provider call, the cost (from the provider's tokens,
 * else the estimate) and its record through `AIModelCallUsageRecorderService` ({@see runImageCall()}).
 *
 * Config `AI.imageGeneration` (config/app/AI/imageGeneration.php): `enabled`, `provider.default`, `provider.adapters`
 * (name => class), per provider its settings (key variable, models, host, timeout), `enhance.targetLongEdgePixels`,
 * `changes.maxLongEdgePixels` (the size of an edit or background removal without a named size).
 *
 * The platform's words of the operations ENHANCE and REMOVE_BACKGROUND are {@see ENHANCE_INSTRUCTIONS} and
 * {@see REMOVE_BACKGROUND_INSTRUCTIONS}; a caller's own words are added after them.
 */
class AIImageGenerationService extends Service
{
    /** @var string The config of the feature */
    public const string SETTINGS_PATH = 'AI.imageGeneration';

    /** @var string The usage scope the ledger books an image call under */
    public const string USAGE_SCOPE = 'AI.ImageGeneration';

    /** @var int The longest edge of an enhancement's result when the config names none */
    public const int DEFAULT_ENHANCE_TARGET_LONG_EDGE_PIXELS = 2048;

    /** @var int The longest edge of an edit or background removal without a named size, when the config names none */
    public const int DEFAULT_CHANGE_MAX_LONG_EDGE_PIXELS = 1536;

    /** @var string The platform's words of an enhancement by re-render */
    public const string ENHANCE_INSTRUCTIONS = 'Enhance this photo. Keep everything that is in it exactly as it is: the composition, '
        . 'the people and their faces, objects, text, logos, colours and style. Only improve the image quality: sharpness, fine '
        . 'detail, lighting and exposure, noise and compression artefacts; render it at the higher resolution. Do not add, remove, '
        . 'move or restyle anything.';

    /** @var string The platform's words of a background removal by re-render */
    public const string REMOVE_BACKGROUND_INSTRUCTIONS = 'Cut out the main subject of this image and place it on a fully transparent '
        . 'background. Keep the subject exactly as it is: the same shape, pose, proportions, colours, details, text and logos; do '
        . 'not redraw, restyle or complete it. Remove everything else, including the background and shadows on the ground.';

    /** Whether the feature is switched on (`AI.imageGeneration.enabled`, default true) */
    public function isEnabled(): bool
    {
        return (bool)(Config::getSetting(static::SETTINGS_PATH . '.enabled') ?? true);
    }

    /**
     * The registered adapters, name => class, the default first
     *
     * @return array<string, string>
     */
    public function findProviderAdapterClassNames(): array
    {
        $adapterClassNames = [];
        foreach ((array)(Config::getSetting(AIImageGenerationProviderAdapter::PROVIDER_SETTINGS_PATH . '.adapters') ?? []) as $providerName => $adapterClassName) {
            if (is_string($providerName) && is_string($adapterClassName) && is_a($adapterClassName, AIImageGenerationProviderAdapter::class, true)) {
                $adapterClassNames[$providerName] = $adapterClassName;
            }
        }
        $defaultProviderName = (string)(Config::getSetting(AIImageGenerationProviderAdapter::PROVIDER_SETTINGS_PATH . '.default') ?? '');
        if (isset($adapterClassNames[$defaultProviderName])) {
            $adapterClassNames = [$defaultProviderName => $adapterClassNames[$defaultProviderName]] + $adapterClassNames;
        }
        return $adapterClassNames;
    }

    /** The adapter registered under the name (the container's service, so an application's same-path subclass answers); null when none */
    public function findProviderAdapter(string $providerName): ?AIImageGenerationProviderAdapter
    {
        $adapterClassName = $this->findProviderAdapterClassNames()[$providerName] ?? null;
        if ($adapterClassName === null) {
            return null;
        }
        $adapter = DDDService::instance()->getService($adapterClassName);
        return $adapter instanceof AIImageGenerationProviderAdapter ? $adapter : null;
    }

    /**
     * Every registered adapter, the default first; `$configuredOnly` keeps those whose key is set
     *
     * @return AIImageGenerationProviderAdapter[] provider name => adapter
     */
    public function findProviderAdapters(bool $configuredOnly = true): array
    {
        $providerAdapters = [];
        foreach (array_keys($this->findProviderAdapterClassNames()) as $providerName) {
            $providerAdapter = $this->findProviderAdapter($providerName);
            if ($providerAdapter !== null && (!$configuredOnly || $providerAdapter->isConfigured())) {
                $providerAdapters[$providerName] = $providerAdapter;
            }
        }
        return $providerAdapters;
    }

    /**
     * The models the configured providers serve, the default provider's first, each in its provider's order; a model
     * without capabilities in the catalog, or of another type, is left out. Empty while the feature is off.
     */
    public function findModelOffers(): AIImageModelOffers
    {
        $aiImageModelOffers = new AIImageModelOffers();
        if (!$this->isEnabled()) {
            return $aiImageModelOffers;
        }
        $aiModelsService = $this->getAIModelsService();
        foreach ($this->findProviderAdapters() as $providerName => $providerAdapter) {
            foreach ($providerAdapter->getModelNames() as $modelName) {
                $aiModel = $aiModelsService->getAIModelByName($modelName);
                if ($aiModel === null || $aiModel->type !== AIModel::TYPE_IMAGE) {
                    continue;
                }
                $aiImageModelOffer = AIImageModelOffer::of($aiModel, $providerName);
                if ($aiImageModelOffer->getImageModelSetting()?->imageCapabilities === null) {
                    continue;
                }
                $aiImageModelOffers->add($aiImageModelOffer);
            }
        }
        return $aiImageModelOffers;
    }

    /** Whether at least one model is offered (the feature is on and a provider is configured) */
    public function isAvailable(): bool
    {
        return $this->findModelOffers()->count() > 0;
    }

    /**
     * The offer that runs the request: the named model (a catalog name or the provider's id) or the first offer that
     * can do what the request needs; the request is checked against its capabilities.
     *
     * @throws BadRequestException no model is offered, the named one is not, or it lacks what the request needs (the
     *     text names an offered model that has it)
     */
    public function findModelOfferOfRequest(AIImageGenerationRequest $aiImageGenerationRequest): AIImageModelOffer
    {
        $aiImageModelOffers = $this->findModelOffers();
        if ($aiImageModelOffers->count() === 0) {
            throw new BadRequestException('Image generation is not available here: no image provider is configured. Nothing was generated.');
        }
        $modelName = trim((string)($aiImageGenerationRequest->modelName ?? ''));
        if ($modelName !== '') {
            $aiImageModelOffer = $aiImageModelOffers->findByModelName($modelName);
            if ($aiImageModelOffer === null) {
                throw new BadRequestException(sprintf(
                    'The image model %s is not offered here. Offered: %s. Nothing was generated.',
                    $modelName,
                    implode(', ', $aiImageModelOffers->getModelNames())
                ));
            }
            $missingCapability = $this->findMissingCapability($aiImageModelOffer->getCapabilities(), $aiImageGenerationRequest);
            if ($missingCapability !== null) {
                $capableOffer = $this->findFirstCapableOffer($aiImageModelOffers, $aiImageGenerationRequest);
                throw new BadRequestException(sprintf(
                    'The image model %s cannot do this: %s. %s Nothing was generated.',
                    $aiImageModelOffer->aiModel->name,
                    $missingCapability,
                    $capableOffer !== null ? 'Use ' . $capableOffer->aiModel->name . ', or leave the model out.' : 'No offered model can.'
                ));
            }
            return $aiImageModelOffer;
        }
        $capableOffer = $this->findFirstCapableOffer($aiImageModelOffers, $aiImageGenerationRequest);
        if ($capableOffer === null) {
            throw new BadRequestException(sprintf(
                'No offered image model can do this: %s. Nothing was generated.',
                (string)$this->findMissingCapability($aiImageModelOffers->first()->getCapabilities(), $aiImageGenerationRequest)
            ));
        }
        return $capableOffer;
    }

    /** The first offer whose capabilities cover the request; null when none */
    public function findFirstCapableOffer(AIImageModelOffers $aiImageModelOffers, AIImageGenerationRequest $aiImageGenerationRequest): ?AIImageModelOffer
    {
        foreach ($aiImageModelOffers->getElements() as $aiImageModelOffer) {
            if ($this->findMissingCapability($aiImageModelOffer->getCapabilities(), $aiImageGenerationRequest) === null) {
                return $aiImageModelOffer;
            }
        }
        return null;
    }

    /**
     * What the model lacks for the request, in words for the caller; null when it can do it. Checks the operation, the
     * number of input pictures and images, the mask, the transparent background, the quality.
     */
    public function findMissingCapability(AIImageModelCapabilities $capabilities, AIImageGenerationRequest $aiImageGenerationRequest): ?string
    {
        $inputCount = $aiImageGenerationRequest->inputImages->count();
        switch ($aiImageGenerationRequest->operation) {
            case AIImageOperation::GENERATE:
                if ($inputCount === 0 && !$capabilities->textToImage) {
                    return 'it does not generate images from text';
                }
                if ($inputCount > 0 && (!$capabilities->edit || $capabilities->maxReferenceImages === 0)) {
                    return 'it takes no reference images';
                }
                break;
            case AIImageOperation::EDIT:
                if (!$capabilities->edit) {
                    return 'it does not edit images';
                }
                break;
            case AIImageOperation::ENHANCE:
                if (!$capabilities->upscale && !$capabilities->edit) {
                    return 'it neither upscales nor edits images';
                }
                break;
            case AIImageOperation::REMOVE_BACKGROUND:
                if ($capabilities->backgroundRemoval === null) {
                    return 'it does not remove backgrounds';
                }
                break;
            default:
                return 'the operation ' . $aiImageGenerationRequest->operation . ' is unknown';
        }
        if ($inputCount > max(1, $capabilities->maxReferenceImages)) {
            return sprintf('it takes at most %d input images, %d were given', max(1, $capabilities->maxReferenceImages), $inputCount);
        }
        if ($aiImageGenerationRequest->mask !== null && !$capabilities->mask) {
            return 'it takes no mask';
        }
        if ($aiImageGenerationRequest->transparentBackground && !$capabilities->transparentBackground && $aiImageGenerationRequest->operation !== AIImageOperation::REMOVE_BACKGROUND) {
            return 'it makes no transparent backgrounds';
        }
        if ($aiImageGenerationRequest->numberOfImages > $capabilities->maxImagesPerCall) {
            return sprintf('it makes at most %d images per call', $capabilities->maxImagesPerCall);
        }
        $quality = $aiImageGenerationRequest->quality;
        if ($quality !== null && $quality !== '' && $capabilities->qualities !== [] && !in_array(strtolower($quality), $capabilities->qualities, true)) {
            return sprintf('it has no quality "%s" (it has: %s)', $quality, implode(', ', $capabilities->qualities));
        }
        return null;
    }

    /**
     * The size sent for the request: a preset name, `auto` or `WIDTHxHEIGHT` checked against the model; without a size
     * the model's default, for a changing operation the first input's aspect ratio (an enhancement at its target edge).
     *
     * @throws BadRequestException the size is no preset of the model and breaks its size rule
     */
    public function resolveSize(AIImageModelCapabilities $capabilities, AIImageGenerationRequest $aiImageGenerationRequest): string
    {
        $sizeText = trim((string)($aiImageGenerationRequest->size ?? ''));
        if ($sizeText !== '') {
            if (strtolower($sizeText) === AIImageModelCapabilities::SIZE_AUTO) {
                return AIImageModelCapabilities::SIZE_AUTO;
            }
            $aiImageSizePreset = $capabilities->presetSizes->findByName($sizeText);
            if ($aiImageSizePreset !== null) {
                return $aiImageSizePreset->toSizeString();
            }
            $requestedSize = AIImageSize::fromSizeText($sizeText);
            if ($requestedSize === null) {
                throw new BadRequestException(sprintf('Unknown size "%s": name one of %s, auto, or WIDTHxHEIGHT. Nothing was generated.', $sizeText, implode(', ', $capabilities->presetSizes->describe())));
            }
            $sizeRefusal = $capabilities->findSizeRefusal($requestedSize->width, $requestedSize->height);
            if ($sizeRefusal !== null) {
                throw new BadRequestException(sprintf('The size %s does not work: %s. Nothing was generated.', $requestedSize->toSizeString(), $sizeRefusal));
            }
            return $requestedSize->toSizeString();
        }
        $firstInput = $aiImageGenerationRequest->inputImages->first();
        if (in_array($aiImageGenerationRequest->operation, AIImageOperation::CHANGING_OPERATIONS, true) && $firstInput !== null && (int)$firstInput->width > 0 && (int)$firstInput->height > 0) {
            $targetLongEdge = $aiImageGenerationRequest->operation === AIImageOperation::ENHANCE
                ? $this->findEnhanceTargetLongEdgePixels($aiImageGenerationRequest)
                : min(max((int)$firstInput->width, (int)$firstInput->height), $this->findChangeMaxLongEdgePixels());
            $inputAspectSize = $capabilities->findLargestSizeOfAspectRatio((int)$firstInput->width, (int)$firstInput->height, $targetLongEdge);
            if ($inputAspectSize !== null) {
                return $inputAspectSize->toSizeString();
            }
        }
        $defaultPreset = $capabilities->presetSizes->findByName($capabilities->defaultSize) ?? $capabilities->presetSizes->first();
        return $defaultPreset !== null ? $defaultPreset->toSizeString() : AIImageModelCapabilities::SIZE_AUTO;
    }

    /** The longest edge of an enhancement: the request's, else `enhance.targetLongEdgePixels` */
    public function findEnhanceTargetLongEdgePixels(AIImageGenerationRequest $aiImageGenerationRequest): int
    {
        $targetLongEdge = (int)($aiImageGenerationRequest->targetLongEdgePixels ?? 0);
        if ($targetLongEdge > 0) {
            return $targetLongEdge;
        }
        return (int)(Config::getSetting(static::SETTINGS_PATH . '.enhance.targetLongEdgePixels') ?? static::DEFAULT_ENHANCE_TARGET_LONG_EDGE_PIXELS);
    }

    /** The longest edge of an edit or background removal without a named size (`changes.maxLongEdgePixels`) */
    public function findChangeMaxLongEdgePixels(): int
    {
        return (int)(Config::getSetting(static::SETTINGS_PATH . '.changes.maxLongEdgePixels') ?? static::DEFAULT_CHANGE_MAX_LONG_EDGE_PIXELS);
    }

    /**
     * The prompt sent: the caller's for GENERATE and EDIT (required), the platform's words plus the caller's for
     * ENHANCE and REMOVE_BACKGROUND
     *
     * @throws BadRequestException a GENERATE or EDIT without words
     */
    public function composePrompt(AIImageGenerationRequest $aiImageGenerationRequest): string
    {
        $callerWords = trim($aiImageGenerationRequest->prompt);
        return match ($aiImageGenerationRequest->operation) {
            AIImageOperation::ENHANCE => trim(static::ENHANCE_INSTRUCTIONS . ($callerWords !== '' ? "\nAlso: " . $callerWords : '')),
            AIImageOperation::REMOVE_BACKGROUND => trim(static::REMOVE_BACKGROUND_INSTRUCTIONS . ($callerWords !== '' ? "\nThe subject: " . $callerWords : '')),
            default => $callerWords !== '' ? $callerWords : throw new BadRequestException('A prompt is needed: describe the image (or the change) in full. Nothing was generated.'),
        };
    }

    /**
     * Runs one image call: the model and size are resolved and checked, the gates run (eligibility, the image budget
     * with the estimate), the provider runs, the cost is booked from its tokens (else the estimate) and recorded.
     *
     * @param Account|null $billedAccount Who pays (the ledger falls back to the envelope's account)
     * @param Entity|null $subjectEntity The record the call works for (a conversation), for the ledger
     * @throws BadRequestException the request does not fit the offered models
     * @throws AIImageGenerationProviderException the provider refused or failed
     */
    public function runImageCall(AIImageGenerationRequest $aiImageGenerationRequest, ?Account $billedAccount = null, ?Entity $subjectEntity = null): AIImageGenerationResult
    {
        $aiImageModelOffer = $this->findModelOfferOfRequest($aiImageGenerationRequest);
        $capabilities = $aiImageModelOffer->getCapabilities();
        $aiModel = $aiImageModelOffer->aiModel;
        $providerAdapter = $this->findProviderAdapter($aiImageModelOffer->providerName);
        if ($providerAdapter === null) {
            throw new BadRequestException('The image provider ' . $aiImageModelOffer->providerName . ' is not registered. Nothing was generated.');
        }
        $aiImageGenerationRequest->prompt = $this->composePrompt($aiImageGenerationRequest);
        if ($aiImageGenerationRequest->operation === AIImageOperation::REMOVE_BACKGROUND) {
            $aiImageGenerationRequest->transparentBackground = true;
            $aiImageGenerationRequest->numberOfImages = 1;
            if (!in_array(strtolower((string)$aiImageGenerationRequest->outputFormat), ['png', 'webp'], true)) {
                $aiImageGenerationRequest->outputFormat = 'png';
            }
        }
        $size = $this->resolveSize($capabilities, $aiImageGenerationRequest);
        $quality = $aiImageGenerationRequest->quality !== null && $aiImageGenerationRequest->quality !== ''
            ? strtolower($aiImageGenerationRequest->quality)
            : $capabilities->defaultQuality;
        $aiModelCall = new AIModelCall(
            argusClass: $providerAdapter::class,
            aiUsageScope: static::USAGE_SCOPE,
            aiModel: $aiModel,
            accountBilledForAICosts: $billedAccount,
            subjectEntity: $subjectEntity,
        );
        $estimatedCosts = $this->estimateCosts($aiImageModelOffer, $aiImageGenerationRequest, $size, $quality);
        $aiModelCallGateService = $this->getAIModelCallGateService();
        $aiModelCallGateService->refuseModelCallForIneligibleBilledScope($aiModelCall);
        if ($aiModelCallGateService->needsCostEstimateForBudgetCheck($aiModelCall)) {
            $aiModelCallGateService->refuseImageModelCallOverBudget($aiModelCall, $estimatedCosts);
        }
        $aiImageGenerationResult = $this->callProvider($providerAdapter, $aiImageGenerationRequest, $aiModel, $capabilities, $size, $quality);
        $aiImageGenerationResult->operation = $aiImageGenerationRequest->operation;
        $this->bookCosts($aiImageGenerationResult, $aiImageModelOffer, $estimatedCosts, $aiModelCall);
        return $aiImageGenerationResult;
    }

    /** The provider call of the operation: an exact removal or a true upscale where the model has one, else the edit or generation */
    protected function callProvider(
        AIImageGenerationProviderAdapter $providerAdapter,
        AIImageGenerationRequest $aiImageGenerationRequest,
        AIModel $aiModel,
        AIImageModelCapabilities $capabilities,
        string $size,
        ?string $quality
    ): AIImageGenerationResult {
        $firstInput = $aiImageGenerationRequest->inputImages->first();
        if ($aiImageGenerationRequest->operation === AIImageOperation::REMOVE_BACKGROUND && $capabilities->backgroundRemoval === AIImageModelCapabilities::BACKGROUND_REMOVAL_EXACT && $firstInput !== null) {
            return $providerAdapter->removeBackgroundExactly($firstInput, $aiModel);
        }
        if ($aiImageGenerationRequest->operation === AIImageOperation::ENHANCE && $capabilities->upscale && $firstInput !== null) {
            return $providerAdapter->upscaleImage($firstInput, $aiModel, $this->findEnhanceTargetLongEdgePixels($aiImageGenerationRequest));
        }
        $aiImageGenerationResult = $aiImageGenerationRequest->inputImages->count() > 0
            ? $providerAdapter->editImages($aiImageGenerationRequest, $aiModel, $size, $quality)
            : $providerAdapter->generateImages($aiImageGenerationRequest, $aiModel, $size, $quality);
        $aiImageGenerationResult->isRerender = in_array($aiImageGenerationRequest->operation, [AIImageOperation::ENHANCE, AIImageOperation::REMOVE_BACKGROUND], true);
        return $aiImageGenerationResult;
    }

    /** The catalog's estimate of the call (the budget gate's figure, and the booked cost of a provider that names no tokens) */
    public function estimateCosts(AIImageModelOffer $aiImageModelOffer, AIImageGenerationRequest $aiImageGenerationRequest, string $size, ?string $quality): ?MoneyAmount
    {
        $sentSize = AIImageSize::fromSizeText($size) ?? new AIImageSize();
        return $aiImageModelOffer->getImageModelSetting()?->getEstimatedCostsForImages(
            max(1, $aiImageGenerationRequest->numberOfImages),
            $sentSize->width,
            $sentSize->height,
            $quality,
            $aiImageGenerationRequest->inputImages->count() + ($aiImageGenerationRequest->mask !== null ? 1 : 0)
        );
    }

    /** Books the cost: from the provider's tokens and the catalog's token prices, else the estimate; recorded once */
    protected function bookCosts(AIImageGenerationResult $aiImageGenerationResult, AIImageModelOffer $aiImageModelOffer, ?MoneyAmount $estimatedCosts, AIModelCall $aiModelCall): void
    {
        $tokenCosts = $aiImageGenerationResult->hasProviderTokens
            ? $aiImageModelOffer->getImageModelSetting()?->getCostsForTokens(
                $aiImageGenerationResult->textInputTokens,
                $aiImageGenerationResult->imageInputTokens,
                $aiImageGenerationResult->imageOutputTokens
            )
            : null;
        $aiImageGenerationResult->costs = $tokenCosts ?? $estimatedCosts;
        $aiImageGenerationResult->isCostEstimated = $tokenCosts === null;
        $aiImageGenerationResult->usage = new AIModelCallUsage(
            inputTokens: $aiImageGenerationResult->hasProviderTokens ? $aiImageGenerationResult->textInputTokens + $aiImageGenerationResult->imageInputTokens : null,
            outputTokens: $aiImageGenerationResult->hasProviderTokens ? $aiImageGenerationResult->imageOutputTokens : null,
            costs: $aiImageGenerationResult->costs,
        );
        // the recorder logs a ledger it cannot write and never fails the call that caused the cost
        $this->getAIModelCallUsageRecorderService()->recordModelCallUsage($aiModelCall, $aiImageGenerationResult->usage);
    }

    protected function getAIModelsService(): AIModelsService
    {
        /** @var AIModelsService $aiModelsService */
        $aiModelsService = DDDService::instance()->getService(AIModelsService::class);
        return $aiModelsService;
    }

    protected function getAIModelCallGateService(): AIModelCallGateService
    {
        /** @var AIModelCallGateService $aiModelCallGateService */
        $aiModelCallGateService = DDDService::instance()->getService(AIModelCallGateService::class);
        return $aiModelCallGateService;
    }

    protected function getAIModelCallUsageRecorderService(): AIModelCallUsageRecorderService
    {
        /** @var AIModelCallUsageRecorderService $aiModelCallUsageRecorderService */
        $aiModelCallUsageRecorderService = DDDService::instance()->getService(AIModelCallUsageRecorderService::class);
        return $aiModelCallUsageRecorderService;
    }
}
