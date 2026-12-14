<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Repo\Argus\Traits;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusOpenAIReasoningEffort;
use DDD\DDDBundle;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\AI\Support\ArgusLanguageModelProbe;
use DDD\Tests\AI\Support\ArgusLanguageModelProbeWithReasoningEffortSetting;
use DDD\Tests\AI\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The reasoning effort of an op can be a host setting (`getReasoningEffortSettingPath()`): null keeps the attribute's
 * effort or the model default, a known effort (`none` included) wins over the attribute, an unknown value is logged
 * once and ignored.
 */
class ArgusAILanguageModelTraitReasoningEffortSettingTest extends TestCase
{
    protected RecordingLogger $recordingLogger;

    protected ?object $loggerBeforeTest = null;

    protected function setUp(): void
    {
        $this->recordingLogger = new RecordingLogger();
        $this->loggerBeforeTest = $this->getTestInstances()['logger'] ?? null;
        $this->setTestInstance('logger', $this->recordingLogger);
        (new ReflectionProperty(ArgusLanguageModelProbeWithReasoningEffortSetting::class, 'loggedInvalidReasoningEffortSettings'))->setValue(null, []);
    }

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        $this->setTestInstance('logger', $this->loggerBeforeTest);
        parent::tearDown();
    }

    public function testWithoutTheSettingTheAttributeDecides(): void
    {
        self::assertSame(
            ['effort' => ArgusOpenAIReasoningEffort::LOW],
            $this->buildBody(ArgusOpenAIReasoningEffort::LOW)['reasoning']
        );
        self::assertArrayNotHasKey('reasoning', $this->buildBody(null), 'no effort anywhere = the model default');
    }

    public function testNoneFromTheSettingWinsOverTheAttribute(): void
    {
        Config::overrideSettingForTest(ArgusLanguageModelProbeWithReasoningEffortSetting::REASONING_EFFORT_SETTING_PATH, 'none');

        self::assertSame(['effort' => ArgusOpenAIReasoningEffort::NONE], $this->buildBody(ArgusOpenAIReasoningEffort::LOW)['reasoning']);
        self::assertSame(['effort' => ArgusOpenAIReasoningEffort::NONE], $this->buildBody(null)['reasoning']);
    }

    public function testTheSettingReachesTheResponsesAndTheDirectOpenAIWire(): void
    {
        Config::overrideSettingForTest(ArgusLanguageModelProbeWithReasoningEffortSetting::REASONING_EFFORT_SETTING_PATH, ' High ');

        $directProbe = $this->createProbe(null)->useLoadEndpoint('POST:/ai/openAi/chatCompletions');
        self::assertSame(ArgusOpenAIReasoningEffort::HIGH, $directProbe->buildLoadPayload()['body']['reasoning_effort']);
    }

    public function testAnUnknownValueIsLoggedOnceAndIgnored(): void
    {
        Config::overrideSettingForTest(ArgusLanguageModelProbeWithReasoningEffortSetting::REASONING_EFFORT_SETTING_PATH, 'turbo');

        self::assertSame(['effort' => ArgusOpenAIReasoningEffort::LOW], $this->buildBody(ArgusOpenAIReasoningEffort::LOW)['reasoning']);
        self::assertArrayNotHasKey('reasoning', $this->buildBody(null));

        $warnings = array_values(array_filter($this->recordingLogger->lines, static fn (string $line): bool => str_contains($line, 'reasoning effort')));
        self::assertCount(1, $warnings, 'logged once');
        self::assertStringContainsString(ArgusLanguageModelProbeWithReasoningEffortSetting::REASONING_EFFORT_SETTING_PATH, $warnings[0]);
    }

    public function testAnOpWithoutASettingPathIgnoresSettings(): void
    {
        Config::overrideSettingForTest(ArgusLanguageModelProbeWithReasoningEffortSetting::REASONING_EFFORT_SETTING_PATH, 'none');
        $argusLanguageModelProbe = (new ArgusLanguageModelProbe())->useArgusLanguageModel(new ArgusLanguageModel(
            defaultAIModelName: AIModel::MODEL_OPENAI_GPT5_4,
            reasoningEffort: ArgusOpenAIReasoningEffort::MEDIUM,
        ));

        self::assertSame(['effort' => ArgusOpenAIReasoningEffort::MEDIUM], $argusLanguageModelProbe->buildLoadPayload()['body']['reasoning']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildBody(?string $attributeReasoningEffort): array
    {
        return $this->createProbe($attributeReasoningEffort)->buildLoadPayload()['body'];
    }

    protected function createProbe(?string $attributeReasoningEffort): ArgusLanguageModelProbeWithReasoningEffortSetting
    {
        return (new ArgusLanguageModelProbeWithReasoningEffortSetting())->useArgusLanguageModel(new ArgusLanguageModel(
            defaultAIModelName: AIModel::MODEL_OPENAI_GPT5_4,
            reasoningEffort: $attributeReasoningEffort,
        ));
    }

    /**
     * @return array<string, object>
     */
    protected function getTestInstances(): array
    {
        $container = (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
        return (new ReflectionProperty($container, 'testInstances'))->getValue($container);
    }

    protected function setTestInstance(string $serviceId, ?object $instance): void
    {
        $container = (new ReflectionProperty(DDDBundle::class, 'defaultContainer'))->getValue();
        $testInstancesProperty = new ReflectionProperty($container, 'testInstances');
        $testInstances = $testInstancesProperty->getValue($container);
        if ($instance === null) {
            unset($testInstances[$serviceId]);
        } else {
            $testInstances[$serviceId] = $instance;
        }
        $testInstancesProperty->setValue($container, $testInstances);
    }
}
