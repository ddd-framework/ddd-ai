<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Repo\Argus\Traits;

use DDD\Domain\AI\Entities\ModelCalls\ModelCallProvider;
use DDD\Domain\AI\Entities\ModelCalls\ModelCallSettings;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusOpenAIReasoningEffort;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperations;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusTransportRecording;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\AI\Support\ArgusLanguageModelProbe;
use DDD\Tests\AI\Support\InMemoryTestCache;
use DDD\Tests\AI\Support\RecordingAIModelCallUsageRecorderService;
use PHPUnit\Framework\TestCase;

/** Calls of a model a configured alternative to OpenRouter serves (`AI.modelCalls.providers`, catalog `modelCallProvider`) */
class ArgusAILanguageModelTraitModelCallProviderTest extends TestCase
{
    protected const string OPENROUTER_CHAT_COMPLETIONS_ENDPOINT = 'POST:https://openrouter.ai/api/v1/chat/completions';

    protected const string PROVIDER_CHAT_COMPLETIONS_ENDPOINT = 'POST:https://llm.example.com/v1/chat/completions';

    protected const string PROVIDER_API_KEY_ENV_NAME = 'AI_MODEL_CALLS_EXAMPLE_PROVIDER_API_KEY';

    protected function setUp(): void
    {
        InMemoryTestCache::installForArgusCacheGroups();
        $_ENV[self::PROVIDER_API_KEY_ENV_NAME] = 'example-provider-key';
        $_ENV[ModelCallSettings::DEFAULT_OPENROUTER_API_KEY_ENV_NAME] = 'openrouter-key';
        $this->configureProviders([
            'example' => [
                'baseUrl' => 'https://llm.example.com/v1/',
                'apiKeyEnvName' => self::PROVIDER_API_KEY_ENV_NAME,
                'reasoningFormat' => ModelCallProvider::REASONING_FORMAT_REASONING_OBJECT,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        unset($_ENV[self::PROVIDER_API_KEY_ENV_NAME], $_ENV[ModelCallSettings::DEFAULT_OPENROUTER_API_KEY_ENV_NAME]);
        Config::resetSettingOverridesForTest();
        ModelCallSettings::forgetSettingsOfThisProcess();
        ArgusApiOperations::$transportRecording = null;
    }

    /**
     * @param array<string, mixed>|null $providers
     */
    protected function configureProviders(?array $providers): void
    {
        Config::overrideSettingForTest(ModelCallSettings::CONFIG_PATH, $providers === null ? null : ['providers' => $providers]);
        ModelCallSettings::forgetSettingsOfThisProcess();
    }

    protected function createCatalogModel(string $aiModelName, ?string $modelCallProvider = null, ?string $modelCallProviderModelId = null): AIModel
    {
        $aiModel = clone DDDService::instance()->getService(AIModelsService::class)->getAIModelByName($aiModelName);
        $aiModel->modelCallProvider = $modelCallProvider;
        $aiModel->modelCallProviderModelId = $modelCallProviderModelId;
        return $aiModel;
    }

    protected function createProbe(
        ?AIModel $aiModel = null,
        ?ArgusLanguageModel $argusLanguageModel = null,
        string $loadEndpoint = self::OPENROUTER_CHAT_COMPLETIONS_ENDPOINT
    ): ArgusLanguageModelProbe {
        $argusLanguageModelProbe = new ArgusLanguageModelProbe();
        if ($argusLanguageModel !== null) {
            $argusLanguageModelProbe->useArgusLanguageModel($argusLanguageModel);
        }
        $argusLanguageModelProbe->useLoadEndpoint($loadEndpoint);
        $argusLanguageModelProbe->useAIModel($aiModel ?? $this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI, 'example', 'example-model-1'));
        return $argusLanguageModelProbe;
    }

    public function testWithoutAProviderTheRequestStaysByteIdentical(): void
    {
        $this->configureProviders(null);
        $probeWithoutProviders = $this->createProbe($this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI))->prepareLoadEndpoint();
        $this->configureProviders(['example' => ['baseUrl' => 'https://llm.example.com/v1', 'apiKeyEnvName' => self::PROVIDER_API_KEY_ENV_NAME]]);
        $probeWithProvidersConfigured = $this->createProbe($this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI))->prepareLoadEndpoint();

        $loadPayload = $probeWithProvidersConfigured->buildLoadPayload();

        self::assertSame(self::OPENROUTER_CHAT_COMPLETIONS_ENDPOINT, $probeWithProvidersConfigured->getArgusSettings()->getLoadEndpoint());
        self::assertNull($probeWithProvidersConfigured->getModelCallProviderOfLoad());
        self::assertSame($probeWithoutProviders->buildLoadPayload(), $loadPayload);
        self::assertSame('openai/gpt-5.4-mini', $loadPayload['body']['model']);
        self::assertSame('Bearer openrouter-key', $loadPayload['headers']['Authorization']);
    }

    public function testAModelOfAProviderGoesToItsChatCompletionsApiWithItsModelIdAndKey(): void
    {
        $argusLanguageModelProbe = $this->createProbe(argusLanguageModel: new ArgusLanguageModel(
            defaultAIModelName: AIModel::MODEL_OPENAI_GPT5_4_MINI,
            temperature: 0.3,
            preferredProviders: ['provider-a'],
        ))->prepareLoadEndpoint();

        $loadPayload = $argusLanguageModelProbe->buildLoadPayload();

        self::assertSame(self::PROVIDER_CHAT_COMPLETIONS_ENDPOINT, $argusLanguageModelProbe->getArgusSettings()->getLoadEndpoint());
        self::assertSame('example', $argusLanguageModelProbe->getModelCallProviderOfLoad()?->name);
        self::assertSame(
            [
                'body' => [
                    'model' => 'example-model-1',
                    'max_tokens' => $argusLanguageModelProbe->getAIModel()->settings->maxOutputTokens,
                    'temperature' => 0.3,
                    'messages' => [
                        ['role' => 'system', 'content' => 'Classify the text.'],
                        ['role' => 'user', 'content' => 'Some user text.'],
                    ],
                ],
                'headers' => ['Authorization' => 'Bearer example-provider-key'],
            ],
            $loadPayload
        );
    }

    public function testWithoutAModelIdOfItsOwnTheProviderGetsTheExternalId(): void
    {
        $aiModel = $this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI, 'example');
        $argusLanguageModelProbe = $this->createProbe($aiModel)->prepareLoadEndpoint();

        self::assertSame($aiModel->externalId, $argusLanguageModelProbe->buildLoadPayload()['body']['model']);
    }

    public function testToolsAndToolCallsRideTheChatCompletionsShape(): void
    {
        $argusLanguageModelProbe = $this->createProbe()->prepareLoadEndpoint();
        $argusLanguageModelProbe->probeChatCompletionTools = [[
            'type' => 'function',
            'function' => ['name' => 'lookUpWeather', 'parameters' => ['type' => 'object', 'properties' => new \stdClass()]],
        ]];

        $body = $argusLanguageModelProbe->buildLoadPayload()['body'];
        $callResponseData = json_decode('{"choices":[{"message":{"content":null,"tool_calls":[{"id":"call_1","type":"function","function":{"name":"lookUpWeather","arguments":"{}"}}]}}],"usage":{"prompt_tokens":100,"completion_tokens":20}}');
        $argusLanguageModelProbe->handleLoadResponse($callResponseData);

        self::assertSame('lookUpWeather', $body['tools'][0]['function']['name']);
        self::assertTrue($body['parallel_tool_calls']);
        self::assertArrayNotHasKey('provider', $body);
        self::assertSame('lookUpWeather', $argusLanguageModelProbe->getHandledToolCalls()[0]->function->name);
    }

    public function testJsonModeSendsTheResponseFormat(): void
    {
        $argusLanguageModelProbe = $this->createProbe(argusLanguageModel: new ArgusLanguageModel(
            defaultAIModelName: AIModel::MODEL_OPENAI_GPT5_4_MINI,
            responseFormat: ArgusLanguageModel::RESPONSE_FORMAT_JSON_OBJECT,
        ))->prepareLoadEndpoint();

        self::assertSame(['type' => 'json_object'], $argusLanguageModelProbe->buildLoadPayload()['body']['response_format']);
    }

    public function testTheReasoningEffortTakesTheFormatOfTheProvider(): void
    {
        $argusLanguageModel = new ArgusLanguageModel(
            defaultAIModelName: AIModel::MODEL_OPENAI_GPT5_4,
            reasoningEffort: ArgusOpenAIReasoningEffort::LOW,
        );
        $reasoningModel = $this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4, 'example');
        $bodiesByReasoningFormat = [];
        foreach (ModelCallProvider::REASONING_FORMATS as $reasoningFormat) {
            $this->configureProviders(['example' => [
                'baseUrl' => 'https://llm.example.com/v1',
                'apiKeyEnvName' => self::PROVIDER_API_KEY_ENV_NAME,
                'reasoningFormat' => $reasoningFormat,
            ]]);
            $bodiesByReasoningFormat[$reasoningFormat] = $this->createProbe(clone $reasoningModel, clone $argusLanguageModel)
                ->prepareLoadEndpoint()->buildLoadPayload()['body'];
        }

        self::assertSame(['effort' => 'low'], $bodiesByReasoningFormat[ModelCallProvider::REASONING_FORMAT_REASONING_OBJECT]['reasoning']);
        self::assertArrayNotHasKey('reasoning_effort', $bodiesByReasoningFormat[ModelCallProvider::REASONING_FORMAT_REASONING_OBJECT]);
        self::assertSame('low', $bodiesByReasoningFormat[ModelCallProvider::REASONING_FORMAT_REASONING_EFFORT]['reasoning_effort']);
        self::assertArrayNotHasKey('reasoning', $bodiesByReasoningFormat[ModelCallProvider::REASONING_FORMAT_REASONING_EFFORT]);
        self::assertArrayNotHasKey('reasoning', $bodiesByReasoningFormat[ModelCallProvider::REASONING_FORMAT_NONE]);
        self::assertArrayNotHasKey('reasoning_effort', $bodiesByReasoningFormat[ModelCallProvider::REASONING_FORMAT_NONE]);
    }

    public function testAGeminiModelOfAProviderGetsTheChatCompletionsBody(): void
    {
        $argusLanguageModelProbe = $this->createProbe($this->createCatalogModel(AIModel::MODEL_GOOGLE_GEMINI_2_5_FLASH, 'example', 'gemini-on-example'))
            ->prepareLoadEndpoint();

        $body = $argusLanguageModelProbe->buildLoadPayload()['body'];

        self::assertSame('gemini-on-example', $body['model']);
        self::assertArrayHasKey('messages', $body);
        self::assertArrayNotHasKey('contents', $body);
    }

    public function testAMissingKeyStopsTheCallWithItsEnvName(): void
    {
        unset($_ENV[self::PROVIDER_API_KEY_ENV_NAME]);
        $argusLanguageModelProbe = $this->createProbe()->prepareLoadEndpoint();

        $this->expectException(InternalErrorException::class);
        $this->expectExceptionMessage(self::PROVIDER_API_KEY_ENV_NAME);

        $argusLanguageModelProbe->buildLoadPayload();
    }

    public function testAnUnknownProviderStopsTheCallWithTheConfiguredNames(): void
    {
        $argusLanguageModelProbe = $this->createProbe($this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI, 'unknown-provider'));

        $this->expectException(InternalErrorException::class);
        $this->expectExceptionMessage("'unknown-provider', which AI.modelCalls.providers does not configure (configured: example)");

        $argusLanguageModelProbe->prepareLoadEndpoint();
    }

    public function testAnIncompleteProviderEntryStopsTheCallWithTheMissingSetting(): void
    {
        $this->configureProviders(['example' => ['baseUrl' => 'llm.example.com']]);

        $this->expectException(InternalErrorException::class);
        $this->expectExceptionMessage('AI.modelCalls.providers.example.baseUrl');

        $this->createProbe()->prepareLoadEndpoint();
    }

    public function testTheCostTheProviderReportsIsBooked(): void
    {
        $recordingRecorder = new RecordingAIModelCallUsageRecorderService();
        $argusLanguageModelProbe = $this->createProbe()->prepareLoadEndpoint();
        $argusLanguageModelProbe->replacedUsageRecorderService = $recordingRecorder;

        $callResponseData = json_decode('{"choices":[{"message":{"content":"positive"}}],"usage":{"prompt_tokens":1000,"completion_tokens":200,"cost":0.0123}}');
        $argusLanguageModelProbe->handleLoadResponse($callResponseData);

        self::assertSame('positive', $argusLanguageModelProbe->appliedResultText);
        self::assertCount(1, $recordingRecorder->recordedUsages);
        self::assertSame(0.0123, $recordingRecorder->recordedUsages[0]->costs->amount);
        self::assertSame(1000, $recordingRecorder->recordedUsages[0]->inputTokens);
    }

    public function testWithoutAReportedCostTheCatalogPriceIsBooked(): void
    {
        $recordingRecorder = new RecordingAIModelCallUsageRecorderService();
        $argusLanguageModelProbe = $this->createProbe()->prepareLoadEndpoint();
        $argusLanguageModelProbe->replacedUsageRecorderService = $recordingRecorder;
        $expectedCosts = $argusLanguageModelProbe->getAIModel()->getEstimatedCostsForTokens(1000, 200);

        $callResponseData = json_decode('{"choices":[{"message":{"content":"positive"}}],"usage":{"prompt_tokens":1000,"completion_tokens":200}}');
        $argusLanguageModelProbe->handleLoadResponse($callResponseData);

        self::assertCount(1, $recordingRecorder->recordedUsages);
        self::assertEqualsWithDelta($expectedCosts->amount, $recordingRecorder->recordedUsages[0]->costs->amount, 0.0000001);
    }

    public function testAReportedCostIsNotReadForAnOpenRouterCall(): void
    {
        $recordingRecorder = new RecordingAIModelCallUsageRecorderService();
        $argusLanguageModelProbe = $this->createProbe($this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI))->prepareLoadEndpoint();
        $argusLanguageModelProbe->replacedUsageRecorderService = $recordingRecorder;
        $expectedCosts = $argusLanguageModelProbe->getAIModel()->getEstimatedCostsForTokens(1000, 200);

        $callResponseData = json_decode('{"choices":[{"message":{"content":"positive"}}],"usage":{"prompt_tokens":1000,"completion_tokens":200,"cost":0.5}}');
        $argusLanguageModelProbe->handleLoadResponse($callResponseData);

        self::assertEqualsWithDelta($expectedCosts->amount, $recordingRecorder->recordedUsages[0]->costs->amount, 0.0000001);
    }

    public function testAnotherModelOnTheSameInstanceGoesBackToTheDeclaredEndpoint(): void
    {
        $argusLanguageModelProbe = $this->createProbe()->prepareLoadEndpoint();
        self::assertSame(self::PROVIDER_CHAT_COMPLETIONS_ENDPOINT, $argusLanguageModelProbe->getArgusSettings()->getLoadEndpoint());

        $argusLanguageModelProbe->useAIModel($this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI))->prepareLoadEndpoint();

        self::assertSame(self::OPENROUTER_CHAT_COMPLETIONS_ENDPOINT, $argusLanguageModelProbe->getArgusSettings()->getLoadEndpoint());
        self::assertNull($argusLanguageModelProbe->getModelCallProviderOfLoad());
        self::assertSame('openai/gpt-5.4-mini', $argusLanguageModelProbe->buildLoadPayload()['body']['model']);
    }

    public function testOtherEndpointsThanTheOpenRouterChatCompletionsApiAreLeftAlone(): void
    {
        foreach (['POST:https://openrouter.ai/api/v1/responses', 'POST:/ai/openRouter/chatCompletions', 'POST:/ai/openAi/chatCompletions'] as $loadEndpoint) {
            $argusLanguageModelProbe = $this->createProbe(loadEndpoint: $loadEndpoint)->prepareLoadEndpoint();

            self::assertSame($loadEndpoint, $argusLanguageModelProbe->getArgusSettings()->getLoadEndpoint());
            self::assertNull($argusLanguageModelProbe->getModelCallProviderOfLoad());
        }
    }

    public function testAPayloadBuiltBeforeTheLoadAlreadyHasTheShapeOfTheProvider(): void
    {
        $argusLanguageModelProbe = $this->createProbe();

        $loadPayload = $argusLanguageModelProbe->buildLoadPayload();

        self::assertSame(self::OPENROUTER_CHAT_COMPLETIONS_ENDPOINT, $argusLanguageModelProbe->getArgusSettings()->getLoadEndpoint());
        self::assertSame('example', $argusLanguageModelProbe->getModelCallProviderOfLoad()?->name);
        self::assertSame('example-model-1', $loadPayload['body']['model']);
        self::assertSame('Bearer example-provider-key', $loadPayload['headers']['Authorization']);
    }

    public function testABrokenProviderEntryIsReportedByTheLoadNotByTheChecksBeforeIt(): void
    {
        $argusLanguageModelProbe = $this->createProbe($this->createCatalogModel(AIModel::MODEL_OPENAI_GPT5_4_MINI, 'unknown-provider'));

        self::assertNull($argusLanguageModelProbe->getModelCallProviderOfLoad());
    }

    public function testALoadSendsTheRequestToTheProvider(): void
    {
        ArgusApiOperations::$transportRecording = ArgusTransportRecording::forRecording(new MockHandler([
            new Response(200, [], '{"choices":[{"message":{"content":"positive"}}],"usage":{"prompt_tokens":10,"completion_tokens":2,"cost":0.0001}}'),
        ]));
        $argusLanguageModelProbe = $this->createProbe();

        $argusLanguageModelProbe->argusLoad();

        $recordedEntries = array_values(ArgusApiOperations::$transportRecording->entries->getElements());
        self::assertCount(1, $recordedEntries);
        self::assertStringContainsString('llm.example.com/v1/chat/completions', $recordedEntries[0]->endpoint);
        self::assertSame('example-model-1', json_decode($recordedEntries[0]->requestBody)->model);
        self::assertSame('positive', $argusLanguageModelProbe->appliedResultText);
        self::assertSame(0.0001, $argusLanguageModelProbe->getLastCostInUSD());
    }

    public function testTheCatalogReadsTheProviderKeys(): void
    {
        $createAIModelFromConfig = new \ReflectionMethod(AIModelsService::class, 'createAIModelFromConfig');
        $catalogEntry = ['type' => AIModel::TYPE_LANGUAGE, 'vendor' => AIModel::VENDOR_OPENAI, 'externalId' => 'model-x'];

        /** @var AIModel $aiModelOfAProvider */
        $aiModelOfAProvider = $createAIModelFromConfig->invoke(
            DDDService::instance()->getService(AIModelsService::class),
            'TEST_MODEL_OF_A_PROVIDER',
            $catalogEntry + ['modelCallProvider' => ' example ', 'modelCallProviderModelId' => 'vendor/model-x']
        );
        /** @var AIModel $aiModelWithoutProvider */
        $aiModelWithoutProvider = $createAIModelFromConfig->invoke(DDDService::instance()->getService(AIModelsService::class), 'TEST_MODEL', $catalogEntry);

        self::assertSame('example', $aiModelOfAProvider->modelCallProvider);
        self::assertSame('vendor/model-x', $aiModelOfAProvider->getModelCallProviderModelId());
        self::assertTrue($aiModelOfAProvider->isServedByModelCallProvider());
        self::assertNull($aiModelWithoutProvider->modelCallProvider);
        self::assertSame('model-x', $aiModelWithoutProvider->getModelCallProviderModelId());
        self::assertFalse($aiModelWithoutProvider->isServedByModelCallProvider());
    }
}
