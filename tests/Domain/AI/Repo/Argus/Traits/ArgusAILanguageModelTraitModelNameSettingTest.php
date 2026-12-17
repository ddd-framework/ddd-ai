<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Repo\Argus\Traits;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\DDDBundle;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\AI\Support\ArgusLanguageModelProbe;
use DDD\Tests\AI\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The model of an op can be a host setting (`ArgusLanguageModel::$modelNameSettingPath`): no path or an empty setting
 * keeps the attribute's model, a catalog name wins over it, an unknown name is logged once and ignored.
 */
class ArgusAILanguageModelTraitModelNameSettingTest extends TestCase
{
    public const string MODEL_NAME_SETTING_PATH = 'Test.probe.modelName';

    protected RecordingLogger $recordingLogger;

    protected ?object $loggerBeforeTest = null;

    protected function setUp(): void
    {
        $this->recordingLogger = new RecordingLogger();
        $this->loggerBeforeTest = $this->getTestInstances()['logger'] ?? null;
        $this->setTestInstance('logger', $this->recordingLogger);
        (new ReflectionProperty(ArgusLanguageModelProbe::class, 'loggedUnknownModelNameSettings'))->setValue(null, []);
    }

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        $this->setTestInstance('logger', $this->loggerBeforeTest);
        parent::tearDown();
    }

    public function testWithoutTheSettingTheDefaultNameDecides(): void
    {
        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, $this->createProbe(self::MODEL_NAME_SETTING_PATH)->getAIModel()?->name);
        Config::overrideSettingForTest(self::MODEL_NAME_SETTING_PATH, '  ');
        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, $this->createProbe(self::MODEL_NAME_SETTING_PATH)->getAIModel()?->name, 'an empty setting = the default');
    }

    public function testACatalogNameInTheSettingWinsOverTheDefault(): void
    {
        Config::overrideSettingForTest(self::MODEL_NAME_SETTING_PATH, AIModel::MODEL_TYPESAFE_JEV_1_13);

        self::assertSame(AIModel::MODEL_TYPESAFE_JEV_1_13, $this->createProbe(self::MODEL_NAME_SETTING_PATH)->getAIModel()?->name);
    }

    public function testAnUnknownNameIsLoggedOnceAndIgnored(): void
    {
        Config::overrideSettingForTest(self::MODEL_NAME_SETTING_PATH, 'TYPESAFE.JEV_9_99');

        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, $this->createProbe(self::MODEL_NAME_SETTING_PATH)->getAIModel()?->name);
        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, $this->createProbe(self::MODEL_NAME_SETTING_PATH)->getAIModel()?->name);

        $warnings = array_values(array_filter($this->recordingLogger->lines, static fn (string $line): bool => str_contains($line, 'Unknown model')));
        self::assertCount(1, $warnings, 'logged once');
        self::assertStringContainsString(self::MODEL_NAME_SETTING_PATH, $warnings[0]);
    }

    public function testAnOpWithoutASettingPathIgnoresSettings(): void
    {
        Config::overrideSettingForTest(self::MODEL_NAME_SETTING_PATH, AIModel::MODEL_TYPESAFE_JEV_1_13);

        self::assertSame(AIModel::DEFAULT_DECISION_MODEL, $this->createProbe(null)->getAIModel()?->name);
    }

    protected function createProbe(?string $modelNameSettingPath): ArgusLanguageModelProbe
    {
        return (new ArgusLanguageModelProbe())->useArgusLanguageModel(new ArgusLanguageModel(
            defaultAIModelName: AIModel::DEFAULT_DECISION_MODEL,
            modelNameSettingPath: $modelNameSettingPath,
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
