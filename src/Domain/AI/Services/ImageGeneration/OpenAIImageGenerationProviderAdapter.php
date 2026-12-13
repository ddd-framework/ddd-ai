<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationProviderCall;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\Batch\Services\AI\OpenAIService;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\CurlMultiHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Utils;
use Psr\Http\Message\ResponseInterface;
use stdClass;
use Throwable;

/**
 * OpenAI's Images API (`/v1/images/generations`, `/v1/images/edits`) for the GPT Image models: a new image from a
 * prompt, and every call with input pictures (references, an edit with an optional mask, an enhancement and a
 * background removal as a re-render: OpenAI has no upscaler and no segmentation model, so the models' catalog rows
 * say `upscale: false`, `backgroundRemoval: rerender`).
 *
 * Settings (`AI.imageGeneration.provider.openAi`): `apiHost`, `apiKeyEnvironmentVariable` (default
 * {@see OpenAIService::API_KEY_ENV_NAME}, the one OpenAI key of the AI domain), `models`, `timeoutSeconds`,
 * `moderation` (`auto` | `low`). The key travels only in the Authorization header; no URL or key is ever in an
 * exception text.
 *
 * Every answer is base64 (`data[].b64_json`) with `usage` (text and image input tokens, image output tokens). Each
 * image is probed by the platform's decoder ({@see RasterImageDecoder::probe()}: the type from the magic bytes against
 * its allow-list, width and height from the header; a body that is no allowed raster picture is dropped); its bytes
 * are kept as sent (OpenAI's C2PA manifest stays intact).
 *
 * Several calls at once: {@see startGenerateImages()} / {@see startEditImages()} send the request on a client of their
 * own whose curl multi handle carries every started call of the process ({@see getAsyncGuzzleClient()}),
 * {@see advanceProviderCalls()} drives it and settles each call as its answer arrives. The synchronous calls keep their
 * client ({@see getGuzzleClient()}).
 */
class OpenAIImageGenerationProviderAdapter extends AIImageGenerationProviderAdapter
{
    /** @var string The adapter's name when it is registered under none */
    public const string DEFAULT_PROVIDER_NAME = 'openAi';

    /** @var string The API host when the settings name none */
    public const string DEFAULT_API_HOST = 'api.openai.com';

    /** @var int The total timeout of one call when the settings name none (the guide: complex prompts up to 2 minutes) */
    public const int DEFAULT_TIMEOUT_SECONDS = 180;

    /** @var string[] OpenAI's error codes of a refusal by its safety system */
    public const array CONTENT_POLICY_ERROR_CODES = ['moderation_blocked', 'content_policy_violation', 'safety_violation'];

    /** @var int Characters of the provider's error message kept in an exception text */
    public const int MAX_ERROR_MESSAGE_CHARACTERS = 300;

    /** @var float Seconds one turn of {@see advanceProviderCalls()} waits on the sockets at most */
    public const float ADVANCE_SELECT_TIMEOUT_SECONDS = 0.25;

    protected ?Client $guzzleClient = null;

    protected ?Client $asyncGuzzleClient = null;

    protected ?CurlMultiHandler $curlMultiHandler = null;

    /**
     * @var array<int, AIImageGenerationProviderCall> The started calls that have not settled, by object id: state of
     *      the process (the curl multi handle carries their transfers), never serialized or returned
     */
    protected array $unsettledProviderCalls = [];

    public function getDefaultProviderName(): string
    {
        return static::DEFAULT_PROVIDER_NAME;
    }

    public function getApiKeyEnvironmentVariableName(): ?string
    {
        return parent::getApiKeyEnvironmentVariableName() ?? OpenAIService::API_KEY_ENV_NAME;
    }

    public function generateImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult
    {
        $answer = $this->sendRequest('/v1/images/generations', ['json' => $this->buildGenerationBody($aiImageGenerationRequest, $aiModel, $size, $quality)]);
        return $this->buildResultOfAnswer($answer, $aiModel, $size, $quality);
    }

    public function editImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult
    {
        $answer = $this->sendRequest('/v1/images/edits', ['multipart' => $this->buildEditMultipart($aiImageGenerationRequest, $aiModel, $size, $quality)]);
        return $this->buildResultOfAnswer($answer, $aiModel, $size, $quality);
    }

    public function startGenerateImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationProviderCall
    {
        return $this->startRequest('/v1/images/generations', ['json' => $this->buildGenerationBody($aiImageGenerationRequest, $aiModel, $size, $quality)], $aiModel, $size, $quality);
    }

    public function startEditImages(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationProviderCall
    {
        return $this->startRequest('/v1/images/edits', ['multipart' => $this->buildEditMultipart($aiImageGenerationRequest, $aiModel, $size, $quality)], $aiModel, $size, $quality);
    }

    /**
     * Drives the curl multi handle of the started calls: each turn waits at most
     * {@see ADVANCE_SELECT_TIMEOUT_SECONDS} on the sockets, then the answers that arrived settle their calls. Returns
     * once a call settled, nothing runs any more, or `$maxWaitSeconds` passed.
     */
    public function advanceProviderCalls(float $maxWaitSeconds): void
    {
        $advanceUntil = microtime(true) + max(0.0, $maxWaitSeconds);
        do {
            $unsettledCountBefore = $this->forgetSettledProviderCalls();
            if ($unsettledCountBefore === 0) {
                return;
            }
            $this->getCurlMultiHandler()->tick();
            // the answers' callbacks run in the promise queue: they settle the calls
            Utils::queue()->run();
            if ($this->forgetSettledProviderCalls() < $unsettledCountBefore) {
                return;
            }
        } while (microtime(true) < $advanceUntil);
    }

    /** Forgets the settled calls; the number still running */
    protected function forgetSettledProviderCalls(): int
    {
        foreach ($this->unsettledProviderCalls as $callObjectId => $providerCall) {
            if ($providerCall->isSettled()) {
                unset($this->unsettledProviderCalls[$callObjectId]);
            }
        }
        return count($this->unsettledProviderCalls);
    }

    /**
     * Sends one request without waiting for its answer; the call settles in {@see advanceProviderCalls()} with the
     * result of the answer or the provider's failure (the texts of the synchronous call)
     *
     * @param array<string, mixed> $requestOptions Guzzle options (`json` or `multipart`)
     */
    protected function startRequest(string $path, array $requestOptions, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationProviderCall
    {
        $providerCall = new AIImageGenerationProviderCall();
        $apiKey = $this->getApiKey();
        if ($apiKey === '') {
            $providerCall->settleWithFailure(new AIImageGenerationProviderException(sprintf('Image provider %s is not configured: no key is set.', $this->getProviderName())));
            return $providerCall;
        }
        $requestOptions['headers'] = ['Authorization' => 'Bearer ' . $apiKey];
        try {
            $responsePromise = $this->getAsyncGuzzleClient()->postAsync($path, $requestOptions);
        } catch (Throwable $startFailure) {
            $providerCall->settleWithFailure($this->buildFailureOfRequest($startFailure));
            return $providerCall;
        }
        $this->unsettledProviderCalls[spl_object_id($providerCall)] = $providerCall;
        $responsePromise->then(
            function (ResponseInterface $response) use ($providerCall, $aiModel, $size, $quality): void {
                try {
                    $providerCall->settleWithResult($this->buildResultOfAnswer($this->buildAnswerOfResponse($response), $aiModel, $size, $quality));
                } catch (Throwable $answerFailure) {
                    $providerCall->settleWithFailure($answerFailure);
                }
            },
            function (mixed $rejectionReason) use ($providerCall): void {
                $providerCall->settleWithFailure($this->buildFailureOfRequest($rejectionReason));
            }
        );
        return $providerCall;
    }

    /** The failure of a request that did not deliver an answer: the provider's error answer, or the transport's class */
    protected function buildFailureOfRequest(mixed $rejectionReason): AIImageGenerationProviderException
    {
        return match (true) {
            $rejectionReason instanceof AIImageGenerationProviderException => $rejectionReason,
            $rejectionReason instanceof RequestException => $this->buildProviderException($rejectionReason),
            $rejectionReason instanceof GuzzleException => new AIImageGenerationProviderException('The image provider could not be reached (' . static::describeTransportFailure($rejectionReason) . ').', null, null, false, $rejectionReason),
            $rejectionReason instanceof Throwable => new AIImageGenerationProviderException('The image provider call failed (' . (new \ReflectionClass($rejectionReason))->getShortName() . ').', null, null, false, $rejectionReason),
            default => new AIImageGenerationProviderException('The image provider call failed.'),
        };
    }

    /**
     * The decoded answer of a response
     *
     * @throws AIImageGenerationProviderException the body is no JSON object
     */
    protected function buildAnswerOfResponse(ResponseInterface $response): stdClass
    {
        $answer = json_decode((string)$response->getBody(), false);
        if (!$answer instanceof stdClass) {
            throw new AIImageGenerationProviderException('The image provider answered without a readable body.', $response->getStatusCode());
        }
        return $answer;
    }

    /**
     * The JSON body of a generation
     *
     * @return array<string, mixed>
     */
    public function buildGenerationBody(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): array
    {
        return array_filter([
            'model' => $aiModel->externalId,
            'prompt' => $aiImageGenerationRequest->prompt,
            'n' => max(1, $aiImageGenerationRequest->numberOfImages),
            'size' => $size,
            'quality' => $quality,
            'background' => $aiImageGenerationRequest->transparentBackground ? 'transparent' : null,
            'output_format' => $this->findOutputFormat($aiImageGenerationRequest),
            'moderation' => $this->findModeration(),
            'safety_identifier' => $aiImageGenerationRequest->safetyIdentifier,
        ], static fn(mixed $value): bool => $value !== null);
    }

    /**
     * The form parts of an edit: the fields, every input picture as `image[]` (the first is the one changed), the mask
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildEditMultipart(AIImageGenerationRequest $aiImageGenerationRequest, AIModel $aiModel, string $size, ?string $quality): array
    {
        $multipart = [];
        foreach ($this->buildGenerationBody($aiImageGenerationRequest, $aiModel, $size, $quality) as $fieldName => $fieldValue) {
            $multipart[] = ['name' => $fieldName, 'contents' => (string)$fieldValue];
        }
        foreach ($aiImageGenerationRequest->inputImages->getElements() as $position => $aiImageInput) {
            $multipart[] = [
                'name' => 'image[]',
                'contents' => $aiImageInput->bytes,
                'filename' => 'image-' . ($position + 1) . '.' . static::findExtensionOfContentType($aiImageInput->contentType),
                'headers' => ['Content-Type' => $aiImageInput->contentType],
            ];
        }
        if ($aiImageGenerationRequest->mask !== null) {
            $multipart[] = [
                'name' => 'mask',
                'contents' => $aiImageGenerationRequest->mask->bytes,
                'filename' => 'mask.png',
                'headers' => ['Content-Type' => 'image/png'],
            ];
        }
        return $multipart;
    }

    /** `png` unless the request names `jpeg` or `webp` (a transparent background stays PNG or WebP) */
    protected function findOutputFormat(AIImageGenerationRequest $aiImageGenerationRequest): string
    {
        $outputFormat = strtolower((string)($aiImageGenerationRequest->outputFormat ?? 'png'));
        if ($outputFormat === 'jpg') {
            $outputFormat = 'jpeg';
        }
        if (!in_array($outputFormat, ['png', 'jpeg', 'webp'], true) || ($aiImageGenerationRequest->transparentBackground && $outputFormat === 'jpeg')) {
            return 'png';
        }
        return $outputFormat;
    }

    /** The moderation level of the settings (`auto`, `low`); null = the provider's default */
    protected function findModeration(): ?string
    {
        $moderation = $this->findProviderSetting('moderation');
        return in_array($moderation, ['auto', 'low'], true) ? $moderation : null;
    }

    /**
     * Sends one request and returns the decoded answer
     *
     * @param array<string, mixed> $requestOptions Guzzle options (`json` or `multipart`)
     * @throws AIImageGenerationProviderException
     */
    protected function sendRequest(string $path, array $requestOptions): stdClass
    {
        $apiKey = $this->getApiKey();
        if ($apiKey === '') {
            throw new AIImageGenerationProviderException(sprintf('Image provider %s is not configured: no key is set.', $this->getProviderName()));
        }
        $requestOptions['headers'] = ['Authorization' => 'Bearer ' . $apiKey];
        try {
            $response = $this->getGuzzleClient()->post($path, $requestOptions);
        } catch (RequestException $requestException) {
            throw $this->buildProviderException($requestException);
        } catch (GuzzleException $guzzleException) {
            throw new AIImageGenerationProviderException('The image provider could not be reached (' . static::describeTransportFailure($guzzleException) . ').', null, null, false, $guzzleException);
        }
        return $this->buildAnswerOfResponse($response);
    }

    /** The exception of a provider error answer: its message and code, a content-policy refusal marked */
    protected function buildProviderException(RequestException $requestException): AIImageGenerationProviderException
    {
        $response = $requestException->getResponse();
        if ($response === null) {
            return new AIImageGenerationProviderException('The image provider could not be reached (' . static::describeTransportFailure($requestException) . ').', null, null, false, $requestException);
        }
        $errorBody = json_decode((string)$response->getBody(), false);
        $errorMessage = is_string($errorBody->error->message ?? null) ? $errorBody->error->message : 'no message';
        $errorCode = is_string($errorBody->error->code ?? null) ? $errorBody->error->code : null;
        $isContentPolicyRefusal = in_array($errorCode, static::CONTENT_POLICY_ERROR_CODES, true);
        return new AIImageGenerationProviderException(
            sprintf(
                '%s (HTTP %d%s): %s',
                $isContentPolicyRefusal ? 'The image provider refused the content' : 'The image provider refused the request',
                $response->getStatusCode(),
                $errorCode !== null ? ', ' . $errorCode : '',
                mb_substr($errorMessage, 0, static::MAX_ERROR_MESSAGE_CHARACTERS)
            ),
            $response->getStatusCode(),
            $errorCode,
            $isContentPolicyRefusal,
            $requestException
        );
    }

    /** The class of a transport failure, never its message (it may hold the URL) */
    protected static function describeTransportFailure(GuzzleException $guzzleException): string
    {
        return (new \ReflectionClass($guzzleException))->getShortName();
    }

    /**
     * The result of an answer: every image decoded and measured (a body that is no raster picture is refused), the
     * provider's tokens
     *
     * @throws AIImageGenerationProviderException
     */
    public function buildResultOfAnswer(stdClass $answer, AIModel $aiModel, string $size, ?string $quality): AIImageGenerationResult
    {
        $aiImageGenerationResult = new AIImageGenerationResult();
        $aiImageGenerationResult->aiModel = $aiModel;
        $aiImageGenerationResult->providerName = $this->getProviderName();
        $aiImageGenerationResult->size = $size;
        $aiImageGenerationResult->quality = is_string($answer->quality ?? null) ? $answer->quality : $quality;
        foreach (is_array($answer->data ?? null) ? $answer->data : [] as $imageData) {
            $bytes = is_string($imageData->b64_json ?? null) ? base64_decode($imageData->b64_json, true) : false;
            if ($bytes === false || $bytes === '') {
                continue;
            }
            // foreign bytes: the type and size come from the platform's decoder (magic bytes against its allow-list,
            // header only), never from the provider's words
            try {
                $rasterImageInfo = RasterImageDecoder::probe($bytes);
            } catch (Throwable) {
                continue;
            }
            $aiGeneratedImage = new AIGeneratedImage();
            $aiGeneratedImage->bytes = $bytes;
            $aiGeneratedImage->contentType = $rasterImageInfo->mimeType;
            $aiGeneratedImage->width = $rasterImageInfo->width > 0 ? $rasterImageInfo->width : null;
            $aiGeneratedImage->height = $rasterImageInfo->height > 0 ? $rasterImageInfo->height : null;
            $aiGeneratedImage->revisedPrompt = is_string($imageData->revised_prompt ?? null) && $imageData->revised_prompt !== '' ? $imageData->revised_prompt : null;
            $aiImageGenerationResult->images->add($aiGeneratedImage);
        }
        if ($aiImageGenerationResult->images->count() === 0) {
            throw new AIImageGenerationProviderException('The image provider answered without an image.');
        }
        $usage = $answer->usage ?? null;
        if ($usage instanceof stdClass) {
            $aiImageGenerationResult->hasProviderTokens = true;
            $aiImageGenerationResult->textInputTokens = (int)($usage->input_tokens_details->text_tokens ?? $usage->input_tokens ?? 0);
            $aiImageGenerationResult->imageInputTokens = (int)($usage->input_tokens_details->image_tokens ?? 0);
            $aiImageGenerationResult->imageOutputTokens = (int)($usage->output_tokens_details->image_tokens ?? $usage->output_tokens ?? 0);
        }
        return $aiImageGenerationResult;
    }

    /** The extension of a picture type for the form upload */
    public static function findExtensionOfContentType(string $contentType): string
    {
        return match (strtolower($contentType)) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };
    }

    protected function getGuzzleClient(): Client
    {
        return $this->guzzleClient ??= new Client([
            'base_uri' => 'https://' . (string)$this->findProviderSetting('apiHost', static::DEFAULT_API_HOST),
            'timeout' => (int)$this->findProviderSetting('timeoutSeconds', static::DEFAULT_TIMEOUT_SECONDS),
            'connect_timeout' => 15,
        ]);
    }

    /** The client of the started calls: the same settings, its handler the process's curl multi handle */
    protected function getAsyncGuzzleClient(): Client
    {
        return $this->asyncGuzzleClient ??= new Client([
            'base_uri' => 'https://' . (string)$this->findProviderSetting('apiHost', static::DEFAULT_API_HOST),
            'timeout' => (int)$this->findProviderSetting('timeoutSeconds', static::DEFAULT_TIMEOUT_SECONDS),
            'connect_timeout' => 15,
            'handler' => HandlerStack::create($this->getCurlMultiHandler()),
        ]);
    }

    /** The curl multi handle every started call runs on */
    protected function getCurlMultiHandler(): CurlMultiHandler
    {
        return $this->curlMultiHandler ??= new CurlMultiHandler(['select_timeout' => static::ADVANCE_SELECT_TIMEOUT_SECONDS]);
    }
}
