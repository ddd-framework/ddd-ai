<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageCallsInFlight;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffers;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\AI\Services\AIModelCallGateService;
use DDD\Domain\AI\Services\AIModelCallUsageRecorderService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationProviderAdapter;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Domain\AI\Services\ImageGeneration\OpenAIImageGenerationProviderAdapter;
use DDD\Tests\AI\Support\RecordingAIModelCallGateService;
use DDD\Tests\AI\Support\RecordingAIModelCallUsageRecorderService;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use PHPUnit\Framework\TestCase;

/**
 * Several image calls of one process run at once: `startImageCall()` runs the checks and gates and sends the request,
 * `waitForSettledImageCalls()` lets them progress on one curl multi handle, `completeImageCall()` hands over each result
 * and books its cost once. Measured against a local stand-in of the provider (PHP's built-in server with workers, one
 * second per request): twelve calls overlap instead of running one after the other.
 */
class AIImageGenerationConcurrentCallsTest extends TestCase
{
    /** @var int Requests the stand-in serves at once (its workers) */
    public const int SERVER_WORKERS = 16;

    /** @var float Seconds the stand-in takes per request */
    public const float SERVER_DELAY_SECONDS = 1.0;

    /** @var resource|null */
    protected static $serverProcess = null;

    protected static int $serverPort = 0;

    protected static string $serverLogFile = '';

    public static function setUpBeforeClass(): void
    {
        self::$serverLogFile = tempnam(sys_get_temp_dir(), 'ddd-ai-image-server-');
        self::$serverPort = 20000 + random_int(0, 20000);
        $routerFile = dirname(__DIR__, 4) . '/Fixtures/ImageProviderServer/router.php';
        $environment = getenv() + [
            'PHP_CLI_SERVER_WORKERS' => (string)self::SERVER_WORKERS,
            'IMAGE_SERVER_DELAY_SECONDS' => (string)self::SERVER_DELAY_SECONDS,
            'IMAGE_SERVER_LOG' => self::$serverLogFile,
        ];
        self::$serverProcess = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$serverPort, $routerFile],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            $environment
        );
        // a fatal error or an abort skips tearDownAfterClass()
        register_shutdown_function(static fn() => static::stopServer());
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $socket = @fsockopen('127.0.0.1', self::$serverPort, $errorNumber, $errorText, 0.1);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(100_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        static::stopServer();
        @unlink(self::$serverLogFile);
    }

    /**
     * Stops the stand-in with its workers: `php -S` with PHP_CLI_SERVER_WORKERS forks worker processes that outlive a
     * terminated parent, so the workers are ended first (while they are still its children), then the parent
     */
    protected static function stopServer(): void
    {
        if (!is_resource(self::$serverProcess)) {
            return;
        }
        $serverProcessId = (int)(proc_get_status(self::$serverProcess)['pid'] ?? 0);
        if ($serverProcessId > 0) {
            exec('pkill -TERM -P ' . $serverProcessId . ' 2>/dev/null');
        }
        proc_terminate(self::$serverProcess);
        proc_close(self::$serverProcess);
        self::$serverProcess = null;
    }

    protected function setUp(): void
    {
        $socket = @fsockopen('127.0.0.1', self::$serverPort, $errorNumber, $errorText, 0.2);
        if ($socket === false) {
            $this->markTestSkipped('the local stand-in of the image provider did not start');
        }
        fclose($socket);
        file_put_contents(self::$serverLogFile, '');
    }

    /** The OpenAI adapter, sending to the local stand-in */
    protected function buildAdapter(): OpenAIImageGenerationProviderAdapter
    {
        return new class (self::$serverPort) extends OpenAIImageGenerationProviderAdapter {
            public function __construct(protected int $serverPort)
            {
            }

            public function getProviderName(): string
            {
                return 'openAi';
            }

            public function findProviderSetting(string $settingKey, mixed $default = null): mixed
            {
                return $default;
            }

            protected function getApiKey(): string
            {
                return 'test-key';
            }

            protected function getAsyncGuzzleClient(): Client
            {
                return $this->asyncGuzzleClient ??= new Client([
                    'base_uri' => 'http://127.0.0.1:' . $this->serverPort,
                    'timeout' => 30,
                    'handler' => HandlerStack::create($this->getCurlMultiHandler()),
                ]);
            }
        };
    }

    protected function buildOffer(): AIImageModelOffer
    {
        $aiModel = new AIModel();
        $aiModel->name = 'TEST.IMAGES';
        $aiModel->externalId = 'test-images';
        $aiModel->type = AIModel::TYPE_IMAGE;
        $aiImageModelSetting = new AIImageModelSetting();
        $aiImageModelSetting->imageCapabilities = AIImageModelCapabilities::fromArray([
            'textToImage' => true, 'maxImagesPerCall' => 4, 'qualities' => ['low', 'medium', 'high'], 'defaultQuality' => 'medium',
            'presetSizes' => ['square' => '1024x1024'],
        ]);
        $aiModel->settings = $aiImageModelSetting;
        return AIImageModelOffer::of($aiModel, 'openAi');
    }

    /** A service with the one offer, the adapter, a recording gate and a recording ledger */
    protected function buildService(AIImageGenerationProviderAdapter $providerAdapter): AIImageGenerationService
    {
        $aiImageModelOffers = new AIImageModelOffers();
        $aiImageModelOffer = $this->buildOffer();
        $aiImageModelOffers->add($aiImageModelOffer);
        return new class ($aiImageModelOffers, $providerAdapter) extends AIImageGenerationService {
            public RecordingAIModelCallGateService $recordingGate;

            public RecordingAIModelCallUsageRecorderService $recordingLedger;

            public function __construct(protected AIImageModelOffers $fixedOffers, protected AIImageGenerationProviderAdapter $fixedAdapter)
            {
                $this->recordingGate = new RecordingAIModelCallGateService();
                $this->recordingLedger = new RecordingAIModelCallUsageRecorderService();
            }

            public function findModelOffers(): AIImageModelOffers
            {
                return $this->fixedOffers;
            }

            public function findProviderAdapter(string $providerName): ?AIImageGenerationProviderAdapter
            {
                return $this->fixedAdapter;
            }

            protected function getAIModelCallGateService(): AIModelCallGateService
            {
                return $this->recordingGate;
            }

            protected function getAIModelCallUsageRecorderService(): AIModelCallUsageRecorderService
            {
                return $this->recordingLedger;
            }
        };
    }

    protected function buildRequest(string $prompt): AIImageGenerationRequest
    {
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->operation = AIImageOperation::GENERATE;
        $aiImageGenerationRequest->prompt = $prompt;
        return $aiImageGenerationRequest;
    }

    /**
     * The largest number of requests the stand-in served at the same moment
     *
     * @return array{0: int, 1: int} the measured concurrency and the number of requests served
     */
    protected function measureServedConcurrency(): array
    {
        $events = [];
        foreach (array_filter(explode("\n", (string)file_get_contents(self::$serverLogFile))) as $logLine) {
            [$startedAt, $endedAt] = array_map('floatval', explode(' ', $logLine));
            $events[] = [$startedAt, 1];
            $events[] = [$endedAt, -1];
        }
        usort($events, static fn(array $first, array $second): int => $first[0] <=> $second[0] ?: $first[1] <=> $second[1]);
        $running = 0;
        $maxRunning = 0;
        foreach ($events as [, $change]) {
            $running += $change;
            $maxRunning = max($maxRunning, $running);
        }
        return [$maxRunning, intdiv(count($events), 2)];
    }

    public function testTwelveStartedCallsRunAtOnceAndEachCostIsBookedOnce(): void
    {
        $aiImageGenerationService = $this->buildService($this->buildAdapter());
        $aiImageCallsInFlight = new AIImageCallsInFlight();
        $startedAt = microtime(true);
        for ($callNumber = 1; $callNumber <= 12; $callNumber++) {
            $aiImageCallsInFlight->add($aiImageGenerationService->startImageCall($this->buildRequest('picture ' . $callNumber)));
        }
        $this->assertLessThan(0.5, microtime(true) - $startedAt, 'starting a call must not wait for its answer');
        $results = [];
        while ($aiImageCallsInFlight->count() > 0) {
            foreach ($aiImageGenerationService->waitForSettledImageCalls($aiImageCallsInFlight, 10.0)->getElements() as $settledCall) {
                $results[] = $aiImageGenerationService->completeImageCall($settledCall);
                $aiImageCallsInFlight->remove($settledCall);
            }
        }
        $wallSeconds = microtime(true) - $startedAt;
        [$measuredConcurrency, $servedCount] = $this->measureServedConcurrency();
        fwrite(STDERR, sprintf("\n[concurrent image calls] 12 calls of %.1f s each: wall %.2f s, at most %d at once\n", self::SERVER_DELAY_SECONDS, $wallSeconds, $measuredConcurrency));
        $this->assertSame(12, $servedCount);
        $this->assertGreaterThanOrEqual(10, $measuredConcurrency, 'the calls must overlap at the provider');
        $this->assertLessThan(12 * self::SERVER_DELAY_SECONDS / 2, $wallSeconds, 'twelve calls must not run one after the other');
        $this->assertCount(12, $results);
        foreach ($results as $aiImageGenerationResult) {
            $this->assertInstanceOf(AIImageGenerationResult::class, $aiImageGenerationResult);
            $this->assertSame(1, $aiImageGenerationResult->images->count());
            $this->assertTrue($aiImageGenerationResult->hasProviderTokens);
            $this->assertSame(AIImageOperation::GENERATE, $aiImageGenerationResult->operation);
        }
        $this->assertCount(12, $aiImageGenerationService->recordingLedger->recordedUsages, 'one booking per call');
        // the gates ran per call before its request was sent
        $this->assertSame(12, count(array_keys($aiImageGenerationService->recordingGate->askedStages, 'refuseModelCallForIneligibleBilledScope', true)));
    }

    public function testAProviderRefusalSettlesItsCallAndBooksNothingWhileTheOthersDeliver(): void
    {
        $aiImageGenerationService = $this->buildService($this->buildAdapter());
        $refusedCall = $aiImageGenerationService->startImageCall($this->buildRequest('please refuse this'));
        $deliveredCall = $aiImageGenerationService->startImageCall($this->buildRequest('a lion'));
        $deliveredResult = $aiImageGenerationService->completeImageCall($deliveredCall);
        $this->assertSame(1, $deliveredResult->images->count());
        try {
            $aiImageGenerationService->completeImageCall($refusedCall);
            $this->fail('a refused call must throw at its completion');
        } catch (AIImageGenerationProviderException $providerException) {
            $this->assertTrue($providerException->isContentPolicyRefusal);
            $this->assertSame(400, $providerException->providerStatus);
        }
        $this->assertCount(1, $aiImageGenerationService->recordingLedger->recordedUsages);
        // a second completion books nothing again
        $aiImageGenerationService->completeImageCall($deliveredCall);
        $this->assertCount(1, $aiImageGenerationService->recordingLedger->recordedUsages);
    }

    public function testAGateRefusalThrowsAtTheStartBeforeAnythingIsSent(): void
    {
        $aiImageGenerationService = $this->buildService($this->buildAdapter());
        $aiImageGenerationService->recordingGate->refusingStage = 'refuseModelCallForIneligibleBilledScope';
        try {
            $aiImageGenerationService->startImageCall($this->buildRequest('a zebra'));
            $this->fail('the gate must refuse at the start');
        } catch (\RuntimeException $refusal) {
            $this->assertSame('refused at refuseModelCallForIneligibleBilledScope', $refusal->getMessage());
        }
        usleep(100_000);
        $this->assertSame([0, 0], $this->measureServedConcurrency());
    }

    public function testAnAdapterWithoutConcurrentCallsSettlesAtTheStart(): void
    {
        $synchronousAdapter = new class extends AIImageGenerationProviderAdapter {
            public int $generateCalls = 0;

            public function getDefaultProviderName(): string
            {
                return 'synchronous';
            }

            public function generateImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult
            {
                $this->generateCalls++;
                $aiImageGenerationResult = new AIImageGenerationResult();
                $aiImageGenerationResult->aiModel = $aiModel;
                $aiImageGenerationResult->size = $size;
                return $aiImageGenerationResult;
            }

            public function editImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult
            {
                throw new AIImageGenerationProviderException('no edits');
            }
        };
        $aiImageGenerationService = $this->buildService($synchronousAdapter);
        $aiImageCallInFlight = $aiImageGenerationService->startImageCall($this->buildRequest('a fox'));
        $this->assertTrue($aiImageCallInFlight->isSettled());
        $this->assertSame(1, $synchronousAdapter->generateCalls);
        $this->assertSame('1024x1024', $aiImageGenerationService->completeImageCall($aiImageCallInFlight)->size);
        $this->assertCount(1, $aiImageGenerationService->recordingLedger->recordedUsages);
    }
}
