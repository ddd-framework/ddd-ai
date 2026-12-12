<?php

declare(strict_types=1);

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\ImageGeneration\OpenAIImageGenerationProviderAdapter;

/**
 * AI image generation (read as `AI.imageGeneration`, {@see \DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService}).
 * Settings (read per key with Config::getSetting(): an application's file at this path sets only the keys it changes,
 * e.g. `provider.openAi.models`; a new adapter is added by repeating the whole `provider.adapters` map with it). No
 * secret is written here: a provider names the environment variable of its key, and a provider whose key is unset (or
 * an unresolved `op://` reference) is not offered. The default is the provider `provider.default` while it is
 * configured, else the first configured one; its first model is the default model.
 * `app:ai:image-generation:providers` lists what is configured.
 *
 * A further provider (Google Gemini/Imagen, fal.ai) is a subclass of
 * {@see \DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationProviderAdapter} registered under its own name in
 * `provider.adapters`, with its settings under that name and catalog rows (`settings.imageCapabilities`) for its models.
 */
return [
    // false: no model is offered, every image call is refused
    'enabled' => true,
    'provider' => [
        'default' => 'openAi',
        // adapter name => class; one class, one name
        'adapters' => [
            'openAi' => OpenAIImageGenerationProviderAdapter::class,
        ],
        'openAi' => [
            'apiHost' => 'api.openai.com',
            // the one OpenAI key of the AI domain (OpenAIService::API_KEY_ENV_NAME)
            'apiKeyEnvironmentVariable' => 'AI_OPENAI_API_KEY',
            // catalog names, in the order of preference (the first is the default model)
            'models' => [
                AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST,
                AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE,
            ],
            // the total timeout of one call (complex prompts take up to 2 minutes)
            'timeoutSeconds' => 180,
            // auto (standard filtering) or low
            'moderation' => 'auto',
        ],
    ],
    'enhance' => [
        // the longest edge of an enhancement's result (a re-render at a larger size where the model has no upscaler)
        'targetLongEdgePixels' => 2048,
    ],
    'changes' => [
        // the longest edge of an edit or background removal without a named size (the input's aspect ratio)
        'maxLongEdgePixels' => 1536,
    ],
];
