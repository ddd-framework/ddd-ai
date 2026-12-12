<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\ImageGeneration\OpenAIImageGenerationProviderAdapter;
use DDD\Infrastructure\Libs\Config;
use PHPUnit\Framework\TestCase;

/**
 * The provider settings are read per key (Config::getSetting()): an application that sets one key keeps the package
 * defaults of the others; a key that is unset or an unresolved `op://` reference leaves the provider unconfigured.
 */
class ImageGenerationProviderSettingsTest extends TestCase
{
    /** @var string The key variable of the OpenAI adapter */
    public const string API_KEY_ENV_NAME = 'AI_OPENAI_API_KEY';

    protected mixed $apiKeyBefore = null;

    protected function setUp(): void
    {
        $this->apiKeyBefore = $_ENV[self::API_KEY_ENV_NAME] ?? null;
    }

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        if ($this->apiKeyBefore === null) {
            unset($_ENV[self::API_KEY_ENV_NAME]);
        } else {
            $_ENV[self::API_KEY_ENV_NAME] = $this->apiKeyBefore;
        }
    }

    public function testThePackageDefaultsNameTheOpenAIKeyAndModels(): void
    {
        $openAIImageGenerationProviderAdapter = new OpenAIImageGenerationProviderAdapter();
        $this->assertSame('openAi', $openAIImageGenerationProviderAdapter->getProviderName());
        $this->assertSame(self::API_KEY_ENV_NAME, $openAIImageGenerationProviderAdapter->getApiKeyEnvironmentVariableName());
        $this->assertSame(
            [AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST, AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE],
            $openAIImageGenerationProviderAdapter->getModelNames()
        );
    }

    public function testAnApplicationValueOfOneKeyKeepsTheOtherDefaults(): void
    {
        Config::overrideSettingForTest('AI.imageGeneration.provider.openAi.models', [AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE]);
        $openAIImageGenerationProviderAdapter = new OpenAIImageGenerationProviderAdapter();
        $this->assertSame([AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE], $openAIImageGenerationProviderAdapter->getModelNames());
        $this->assertSame(self::API_KEY_ENV_NAME, $openAIImageGenerationProviderAdapter->getApiKeyEnvironmentVariableName());
        $this->assertSame('auto', $openAIImageGenerationProviderAdapter->findProviderSetting('moderation'));
    }

    public function testAnUnsetOrUnresolvedKeyLeavesTheProviderUnconfigured(): void
    {
        $openAIImageGenerationProviderAdapter = new OpenAIImageGenerationProviderAdapter();
        unset($_ENV[self::API_KEY_ENV_NAME]);
        $this->assertFalse($openAIImageGenerationProviderAdapter->isConfigured());
        $_ENV[self::API_KEY_ENV_NAME] = 'op://vault/item/field';
        $this->assertFalse($openAIImageGenerationProviderAdapter->isConfigured());
        $_ENV[self::API_KEY_ENV_NAME] = 'sk-test';
        $this->assertTrue($openAIImageGenerationProviderAdapter->isConfigured());
    }
}
