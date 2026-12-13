<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationProviderCall;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageInput;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\Service;

/**
 * The seam between an image call and the provider that runs it (OpenAI today; Google Gemini/Imagen, fal.ai and others
 * later), registered by name in `AI.imageGeneration.provider.adapters` and read with the settings of that name
 * (`AI.imageGeneration.provider.<name>`). The pattern is the one of the agent's voice providers.
 *
 * A provider is OFFERED only while it is configured ({@see isConfigured()}: the key its settings name is set and
 * resolved; an empty value or an unresolved `op://` reference counts as none). Its models are the catalog names its
 * settings list (`models`), in the order of preference.
 *
 * What a provider must answer: a new image from a prompt ({@see generateImages()}) and a call with input pictures
 * ({@see editImages()}: references of a new image, an edit with or without mask, an enhancement as a re-render, a
 * background removal as a re-render). What only some providers have is optional with a refusing default: a
 * pixel-faithful upscale ({@see upscaleImage()}, a model whose capabilities say `upscale`) and an exact background
 * removal by segmentation ({@see removeBackgroundExactly()}, a model whose capabilities say `backgroundRemoval: exact`,
 * e.g. fal.ai BiRefNet). The service calls them only for a model whose catalog row declares the capability.
 *
 * An adapter fills the images and the provider's tokens of the result; pricing, the gates and the usage record are the
 * service's ({@see AIImageGenerationService}).
 *
 * Override points: an application registers further adapters in its copy of the config file, or binds a subclass at
 * the path of a shipped adapter.
 */
abstract class AIImageGenerationProviderAdapter extends Service
{
    /** @var string The config of the providers */
    public const string PROVIDER_SETTINGS_PATH = 'AI.imageGeneration.provider';

    /** @var string The prefix of a 1Password reference that was not resolved into the environment */
    public const string UNRESOLVED_SECRET_PREFIX = 'op://';

    /** The name the adapter is registered under (`AI.imageGeneration.provider.adapters`); its class first, then a parent class */
    public function getProviderName(): string
    {
        $adapterClassNames = (array)(Config::getSetting(static::PROVIDER_SETTINGS_PATH . '.adapters') ?? []);
        foreach ($adapterClassNames as $providerName => $adapterClassName) {
            if ($adapterClassName === static::class) {
                return (string)$providerName;
            }
        }
        foreach ($adapterClassNames as $providerName => $adapterClassName) {
            if (is_string($adapterClassName) && is_a($this, $adapterClassName)) {
                return (string)$providerName;
            }
        }
        return $this->getDefaultProviderName();
    }

    /** The name of an adapter that is registered under none */
    abstract public function getDefaultProviderName(): string;

    /**
     * A value of the adapter's settings (`AI.imageGeneration.provider.<name>.<key>`, read per key: the application's
     * value, else the package default); `$default` when unset
     */
    public function findProviderSetting(string $settingKey, mixed $default = null): mixed
    {
        return Config::getSetting(static::PROVIDER_SETTINGS_PATH . '.' . $this->getProviderName() . '.' . $settingKey) ?? $default;
    }

    /** The environment variable of the provider's key (`apiKeyEnvironmentVariable`); null when the settings name none */
    public function getApiKeyEnvironmentVariableName(): ?string
    {
        $environmentVariableName = $this->findProviderSetting('apiKeyEnvironmentVariable');
        return is_string($environmentVariableName) && trim($environmentVariableName) !== '' ? trim($environmentVariableName) : null;
    }

    /** The provider's key; '' when unset or an unresolved `op://` reference */
    protected function getApiKey(): string
    {
        $environmentVariableName = $this->getApiKeyEnvironmentVariableName();
        if ($environmentVariableName === null) {
            return '';
        }
        $apiKey = trim((string)(Config::getEnv($environmentVariableName) ?? ''));
        return str_starts_with($apiKey, static::UNRESOLVED_SECRET_PREFIX) ? '' : $apiKey;
    }

    /** Whether the provider can be called: its key is set and resolved */
    public function isConfigured(): bool
    {
        return $this->getApiKey() !== '';
    }

    /**
     * The catalog names of the models the provider serves, in the order of preference (`models`)
     *
     * @return string[]
     */
    public function getModelNames(): array
    {
        return array_values(array_filter(array_map('strval', (array)$this->findProviderSetting('models', [])), static fn(string $modelName): bool => $modelName !== ''));
    }

    /**
     * New images from the request's prompt (operation GENERATE without input pictures).
     *
     * @param string $size `WIDTHxHEIGHT` or `auto`, checked against the model by the service
     * @throws AIImageGenerationProviderException
     */
    abstract public function generateImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult;

    /**
     * A call with the request's input pictures: references of a new image, an edit (with the mask, when given), an
     * enhancement or a background removal as a re-render. The service has composed the prompt.
     *
     * @throws AIImageGenerationProviderException
     */
    abstract public function editImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult;

    /**
     * Starts {@see generateImages()} as a call that may still run, so several calls of one process run at once
     * ({@see AIImageGenerationService::startImageCall()}). The default runs the call at once and returns it settled; an
     * adapter whose HTTP client multiplexes sends the request and returns it unsettled, and settles it in
     * {@see advanceProviderCalls()}. Never throws: a failure settles the call.
     */
    public function startGenerateImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationProviderCall
    {
        try {
            return AIImageGenerationProviderCall::settledWithResult($this->generateImages($aiImageGenerationRequest, $aiModel, $size, $quality));
        } catch (AIImageGenerationProviderException $providerException) {
            return AIImageGenerationProviderCall::settledWithFailure($providerException);
        }
    }

    /** {@see startGenerateImages()} for {@see editImages()} */
    public function startEditImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationProviderCall
    {
        try {
            return AIImageGenerationProviderCall::settledWithResult($this->editImages($aiImageGenerationRequest, $aiModel, $size, $quality));
        } catch (AIImageGenerationProviderException $providerException) {
            return AIImageGenerationProviderCall::settledWithFailure($providerException);
        }
    }

    /**
     * Lets the adapter's started calls progress for at most `$maxWaitSeconds` (it returns earlier once a call settled
     * or nothing runs) and settles those the provider answered. The default has nothing to advance: its calls settle at
     * their start.
     */
    public function advanceProviderCalls(float $maxWaitSeconds): void
    {
    }

    /**
     * A pixel-faithful enlargement of `$aiImageInput` to `$targetLongEdgePixels` (a real upscaler). Only called for a
     * model whose capabilities say `upscale`.
     *
     * @throws AIImageGenerationProviderException
     */
    public function upscaleImage(AIImageInput $aiImageInput, AIModel $aiModel, int $targetLongEdgePixels): AIImageGenerationResult
    {
        throw new AIImageGenerationProviderException(sprintf('The provider %s has no upscaler.', $this->getProviderName()));
    }

    /**
     * The subject of `$aiImageInput` with an alpha mask, its pixels unchanged (a segmentation model). Only called for
     * a model whose capabilities say `backgroundRemoval: exact`.
     *
     * @throws AIImageGenerationProviderException
     */
    public function removeBackgroundExactly(AIImageInput $aiImageInput, AIModel $aiModel): AIImageGenerationResult
    {
        throw new AIImageGenerationProviderException(sprintf('The provider %s has no exact background removal.', $this->getProviderName()));
    }
}
