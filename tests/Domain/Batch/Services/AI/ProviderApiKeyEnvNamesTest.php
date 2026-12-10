<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Domain\Batch\Services\AI;

use DDD\Domain\AI\Entities\ModelCalls\ModelCallSettings;
use DDD\Domain\Batch\Services\AI\OpenAIService;
use DDD\Domain\Batch\Services\AI\OpenRouterService;
use DDD\Infrastructure\Libs\Config;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/** The env names of the provider keys: the new names are read, the former ones never */
class ProviderApiKeyEnvNamesTest extends TestCase
{
    protected const array ENV_NAMES = ['AI_OPENAI_API_KEY', 'OPEN_AI_KEY', 'AI_MODEL_CALLS_OPENROUTER_API_KEY', 'OPENROUTER_KEY'];

    protected function tearDown(): void
    {
        foreach (self::ENV_NAMES as $envName) {
            unset($_ENV[$envName]);
        }
        Config::resetSettingOverridesForTest();
        ModelCallSettings::forgetSettingsOfThisProcess();
    }

    protected function readApiKey(object $service): string
    {
        return (string)(new ReflectionProperty($service, 'apiKey'))->getValue($service);
    }

    public function testTheOpenAIServiceReadsOnlyTheNewEnvName(): void
    {
        $_ENV['OPEN_AI_KEY'] = 'former-key';
        self::assertSame('', $this->readApiKey(new OpenAIService()));

        $_ENV['AI_OPENAI_API_KEY'] = 'openai-key';
        self::assertSame('AI_OPENAI_API_KEY', OpenAIService::API_KEY_ENV_NAME);
        self::assertSame('openai-key', $this->readApiKey(new OpenAIService()));
    }

    public function testTheOpenRouterServiceReadsOnlyTheNewEnvName(): void
    {
        $_ENV['OPENROUTER_KEY'] = 'former-key';
        self::assertSame('', $this->readApiKey(new OpenRouterService()));

        $_ENV['AI_MODEL_CALLS_OPENROUTER_API_KEY'] = 'openrouter-key';
        self::assertSame('AI_MODEL_CALLS_OPENROUTER_API_KEY', OpenRouterService::API_KEY_ENV_NAME);
        self::assertSame('openrouter-key', $this->readApiKey(new OpenRouterService()));
    }

    public function testModelCallsNameTheNewOpenRouterEnvNameUnlessTheConfigNamesAnother(): void
    {
        Config::overrideSettingForTest(ModelCallSettings::CONFIG_PATH, null);
        ModelCallSettings::forgetSettingsOfThisProcess();
        self::assertSame('AI_MODEL_CALLS_OPENROUTER_API_KEY', ModelCallSettings::getSettingsOfThisProcess()->getOpenRouterApiKeyEnvName());

        Config::overrideSettingForTest(ModelCallSettings::CONFIG_PATH, ['openRouterApiKeyEnvName' => 'HOST_OPENROUTER_API_KEY']);
        ModelCallSettings::forgetSettingsOfThisProcess();
        self::assertSame('HOST_OPENROUTER_API_KEY', ModelCallSettings::getSettingsOfThisProcess()->getOpenRouterApiKeyEnvName());
    }
}
