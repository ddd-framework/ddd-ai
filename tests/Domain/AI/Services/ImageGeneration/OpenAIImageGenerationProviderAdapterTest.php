<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageInput;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use DDD\Domain\AI\Services\ImageGeneration\OpenAIImageGenerationProviderAdapter;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

/**
 * OpenAI's Images API: the body of a generation and the form of an edit, the answer's images and tokens, a refusal
 * read as a short safe text (a content-policy refusal marked). No network call.
 */
class OpenAIImageGenerationProviderAdapterTest extends TestCase
{
    public const string PNG_BYTES_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function buildAdapter(): OpenAIImageGenerationProviderAdapter
    {
        return new class extends OpenAIImageGenerationProviderAdapter {
            public function getProviderName(): string
            {
                return 'openAi';
            }

            public function findProviderSetting(string $settingKey, mixed $default = null): mixed
            {
                return $settingKey === 'moderation' ? 'auto' : $default;
            }

            public function exposeProviderException(ClientException $clientException): AIImageGenerationProviderException
            {
                return $this->buildProviderException($clientException);
            }
        };
    }

    protected function buildModel(): AIModel
    {
        $aiModel = new AIModel();
        $aiModel->name = AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE;
        $aiModel->externalId = 'gpt-image-2.6-flare';
        return $aiModel;
    }

    public function testAGenerationBodyKeepsATransparentBackgroundOnPng(): void
    {
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->prompt = 'an icon';
        $aiImageGenerationRequest->numberOfImages = 2;
        $aiImageGenerationRequest->transparentBackground = true;
        $aiImageGenerationRequest->outputFormat = 'jpeg';
        $aiImageGenerationRequest->safetyIdentifier = 'abc';
        $body = $this->buildAdapter()->buildGenerationBody($aiImageGenerationRequest, $this->buildModel(), '1024x1024', 'medium');
        $this->assertSame([
            'model' => 'gpt-image-2.6-flare',
            'prompt' => 'an icon',
            'n' => 2,
            'size' => '1024x1024',
            'quality' => 'medium',
            'background' => 'transparent',
            'output_format' => 'png',
            'moderation' => 'auto',
            'safety_identifier' => 'abc',
        ], $body);
    }

    public function testAnEditSendsEveryInputAsImageArrayAndTheMask(): void
    {
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->prompt = 'change it';
        $aiImageGenerationRequest->inputImages->add(AIImageInput::fromBytes('first', 'image/jpeg', 'a.jpg', 'drive/1'));
        $aiImageGenerationRequest->inputImages->add(AIImageInput::fromBytes('second', 'image/png', 'b.png', 'media/2'));
        $aiImageGenerationRequest->mask = AIImageInput::fromBytes('mask', 'image/png', 'm.png', 'drive/3');
        $multipart = $this->buildAdapter()->buildEditMultipart($aiImageGenerationRequest, $this->buildModel(), '1536x1024', null);
        $imageParts = array_values(array_filter($multipart, static fn(array $part): bool => $part['name'] === 'image[]'));
        $this->assertCount(2, $imageParts);
        $this->assertSame('first', $imageParts[0]['contents']);
        $this->assertSame('image-1.jpg', $imageParts[0]['filename']);
        $this->assertSame('image/png', $imageParts[1]['headers']['Content-Type']);
        $maskParts = array_values(array_filter($multipart, static fn(array $part): bool => $part['name'] === 'mask'));
        $this->assertSame('mask', $maskParts[0]['contents']);
        $fieldNames = array_column($multipart, 'name');
        $this->assertNotContains('quality', $fieldNames);
        $this->assertContains('size', $fieldNames);
    }

    public function testTheAnswerGivesMeasuredImagesAndTheProvidersTokens(): void
    {
        $answer = json_decode(json_encode([
            'quality' => 'low',
            'data' => [['b64_json' => self::PNG_BYTES_BASE64], ['b64_json' => base64_encode('no picture')]],
            'usage' => ['input_tokens' => 1048, 'input_tokens_details' => ['text_tokens' => 24, 'image_tokens' => 1024], 'output_tokens' => 664, 'output_tokens_details' => ['image_tokens' => 664]],
        ]));
        $aiImageGenerationResult = $this->buildAdapter()->buildResultOfAnswer($answer, $this->buildModel(), '1024x1024', 'medium');
        $this->assertSame(1, $aiImageGenerationResult->images->count(), 'a body that is no raster picture is dropped');
        $aiGeneratedImage = $aiImageGenerationResult->images->getElements()[0];
        $this->assertSame('image/png', $aiGeneratedImage->contentType);
        $this->assertSame(1, $aiGeneratedImage->width);
        $this->assertSame('low', $aiImageGenerationResult->quality);
        $this->assertTrue($aiImageGenerationResult->hasProviderTokens);
        $this->assertSame([24, 1024, 664], [$aiImageGenerationResult->textInputTokens, $aiImageGenerationResult->imageInputTokens, $aiImageGenerationResult->imageOutputTokens]);
    }

    public function testAnAnswerWithoutAPictureIsAFailure(): void
    {
        $this->expectException(AIImageGenerationProviderException::class);
        $this->buildAdapter()->buildResultOfAnswer(json_decode('{"data": []}'), $this->buildModel(), 'auto', null);
    }

    public function testARefusalIsAShortSafeTextAndAContentPolicyRefusalIsMarked(): void
    {
        $clientException = new ClientException(
            'Client error: POST https://api.openai.com/v1/images/generations resulted in 400',
            new Request('POST', 'https://api.openai.com/v1/images/generations'),
            new Response(400, [], '{"error": {"message": "Your request was rejected by the safety system.", "code": "moderation_blocked"}}')
        );
        $providerException = $this->buildAdapter()->exposeProviderException($clientException);
        $this->assertTrue($providerException->isContentPolicyRefusal);
        $this->assertSame(400, $providerException->providerStatus);
        $this->assertSame('The image provider refused the content (HTTP 400, moderation_blocked): Your request was rejected by the safety system.', $providerException->getMessage());
        $this->assertStringNotContainsString('https://', $providerException->getMessage());
    }
}
