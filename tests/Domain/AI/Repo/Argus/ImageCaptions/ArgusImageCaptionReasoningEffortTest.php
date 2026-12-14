<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Repo\Argus\ImageCaptions;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusOpenAIReasoningEffort;
use DDD\Domain\AI\Repo\Argus\ImageCaptions\ArgusImageCaption;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Infrastructure\Libs\Config;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/** The reasoning effort of a caption is the setting `AI.imageCaption.reasoningEffort`; null = the model's default */
class ArgusImageCaptionReasoningEffortTest extends TestCase
{
    /** @var string The env name of the OpenRouter key the caption's endpoint needs (a dummy value here, no call is made) */
    protected const string OPENROUTER_API_KEY_ENV_NAME = 'AI_MODEL_CALLS_OPENROUTER_API_KEY';

    protected mixed $openRouterApiKeyBeforeTest = null;

    protected function setUp(): void
    {
        $this->openRouterApiKeyBeforeTest = $_ENV[self::OPENROUTER_API_KEY_ENV_NAME] ?? null;
        $_ENV[self::OPENROUTER_API_KEY_ENV_NAME] = 'test-openrouter-key';
    }

    protected function tearDown(): void
    {
        if ($this->openRouterApiKeyBeforeTest === null) {
            unset($_ENV[self::OPENROUTER_API_KEY_ENV_NAME]);
        } else {
            $_ENV[self::OPENROUTER_API_KEY_ENV_NAME] = $this->openRouterApiKeyBeforeTest;
        }
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testThePackageDefaultSendsNoEffort(): void
    {
        self::assertNull(Config::getSetting(ArgusImageCaption::REASONING_EFFORT_SETTING_PATH));
        self::assertArrayNotHasKey('reasoning', $this->buildCaptionBody());
    }

    public function testNoneReachesTheCaptionRequest(): void
    {
        Config::overrideSettingForTest(ArgusImageCaption::REASONING_EFFORT_SETTING_PATH, ArgusOpenAIReasoningEffort::NONE);

        self::assertSame(['effort' => ArgusOpenAIReasoningEffort::NONE], $this->buildCaptionBody()['reasoning']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildCaptionBody(): array
    {
        $argusImageCaption = new ArgusImageCaption();
        $argusImageCaption->useAIModel((new AIModelsService())->getAIModelByName(AIModel::MODEL_OPENAI_GPT6_LUNA));
        $argusImageCaption->imageDataUrl = 'data:image/png;base64,iVBORw0KGgo=';
        return (new ReflectionMethod($argusImageCaption, 'getLoadPayload'))->invoke($argusImageCaption)['body'];
    }
}
