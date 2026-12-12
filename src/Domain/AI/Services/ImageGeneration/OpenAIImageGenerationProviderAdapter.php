<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\Batch\Services\AI\OpenAIService;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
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

    protected ?Client $guzzleClient = null;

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
        $answer = json_decode((string)$response->getBody(), false);
        if (!$answer instanceof stdClass) {
            throw new AIImageGenerationProviderException('The image provider answered without a readable body.', $response->getStatusCode());
        }
        return $answer;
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
}
