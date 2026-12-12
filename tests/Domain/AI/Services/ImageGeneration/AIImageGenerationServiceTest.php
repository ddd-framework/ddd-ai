<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageInput;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffers;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use PHPUnit\Framework\TestCase;

/**
 * A request is checked against the chosen model before anything is paid: a model that lacks what the request needs is
 * refused with the name of an offered model that has it; sizes, prompts and the default model follow the capabilities.
 */
class AIImageGenerationServiceTest extends TestCase
{
    /** A service whose offers are fixed (no configuration, no provider) */
    protected function buildService(AIImageModelOffers $aiImageModelOffers): AIImageGenerationService
    {
        return new class ($aiImageModelOffers) extends AIImageGenerationService {
            public function __construct(protected AIImageModelOffers $fixedOffers)
            {
            }

            public function findModelOffers(): AIImageModelOffers
            {
                return $this->fixedOffers;
            }

            public function findChangeMaxLongEdgePixels(): int
            {
                return 1536;
            }
        };
    }

    protected function buildOffer(string $modelName, array $capabilityConfig): AIImageModelOffer
    {
        $aiModel = new AIModel();
        $aiModel->name = $modelName;
        $aiModel->externalId = strtolower($modelName);
        $aiModel->type = AIModel::TYPE_IMAGE;
        $aiImageModelSetting = new AIImageModelSetting();
        $aiImageModelSetting->imageCapabilities = AIImageModelCapabilities::fromArray($capabilityConfig);
        $aiModel->settings = $aiImageModelSetting;
        return AIImageModelOffer::of($aiModel, 'testProvider');
    }

    protected function buildTwoOffers(): AIImageModelOffers
    {
        $aiImageModelOffers = new AIImageModelOffers();
        $textOnly = $this->buildOffer('TEST.TEXT_ONLY', ['textToImage' => true, 'maxImagesPerCall' => 2, 'presetSizes' => ['square' => '1024x1024']]);
        $aiImageModelOffers->add($textOnly);
        $full = $this->buildOffer('TEST.FULL', [
            'textToImage' => true, 'edit' => true, 'mask' => true, 'transparentBackground' => true, 'backgroundRemoval' => 'rerender',
            'maxImagesPerCall' => 4, 'maxReferenceImages' => 10, 'qualities' => ['low', 'medium', 'high'], 'defaultQuality' => 'medium',
            'presetSizes' => ['square' => '1024x1024', 'landscape' => '1536x1024'], 'sizeMultipleOf' => 16, 'maxEdgePixels' => 3840,
            'minPixels' => 655360, 'maxPixels' => 8294400, 'maxAspectRatio' => 3.0,
        ]);
        $aiImageModelOffers->add($full);
        return $aiImageModelOffers;
    }

    protected function buildRequest(string $operation, int $inputCount = 0): AIImageGenerationRequest
    {
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->operation = $operation;
        $aiImageGenerationRequest->prompt = 'a bike';
        for ($inputNumber = 1; $inputNumber <= $inputCount; $inputNumber++) {
            $aiImageGenerationRequest->inputImages->add(AIImageInput::fromBytes('x', 'image/png', 'image.png', 'drive/' . $inputNumber, 1536, 1024));
        }
        return $aiImageGenerationRequest;
    }

    public function testTheDefaultIsTheFirstOfferThatCan(): void
    {
        $service = $this->buildService($this->buildTwoOffers());
        $this->assertSame('TEST.TEXT_ONLY', $service->findModelOfferOfRequest($this->buildRequest(AIImageOperation::GENERATE))->aiModel->name);
        // references need an edit-capable model: the first that can
        $this->assertSame('TEST.FULL', $service->findModelOfferOfRequest($this->buildRequest(AIImageOperation::GENERATE, 2))->aiModel->name);
        $this->assertSame('TEST.FULL', $service->findModelOfferOfRequest($this->buildRequest(AIImageOperation::REMOVE_BACKGROUND, 1))->aiModel->name);
    }

    public function testANamedModelWithoutTheCapabilityIsRefusedNamingOneThatHasIt(): void
    {
        $service = $this->buildService($this->buildTwoOffers());
        $aiImageGenerationRequest = $this->buildRequest(AIImageOperation::EDIT, 1);
        $aiImageGenerationRequest->modelName = 'test.text_only';
        try {
            $service->findModelOfferOfRequest($aiImageGenerationRequest);
            $this->fail('the text-only model must refuse an edit');
        } catch (BadRequestException $refusal) {
            $this->assertStringContainsString('cannot do this: it does not edit images', $refusal->getMessage());
            $this->assertStringContainsString('Use TEST.FULL', $refusal->getMessage());
        }
    }

    public function testAnUnofferedModelIsRefusedWithTheOfferedOnes(): void
    {
        $service = $this->buildService($this->buildTwoOffers());
        $aiImageGenerationRequest = $this->buildRequest(AIImageOperation::GENERATE);
        $aiImageGenerationRequest->modelName = 'gpt-image-1';
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('Offered: TEST.TEXT_ONLY, TEST.FULL');
        $service->findModelOfferOfRequest($aiImageGenerationRequest);
    }

    public function testNoOfferMeansNotAvailable(): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('no image provider is configured');
        $this->buildService(new AIImageModelOffers())->findModelOfferOfRequest($this->buildRequest(AIImageOperation::GENERATE));
    }

    public function testMissingCapabilitiesAreNamed(): void
    {
        $service = $this->buildService($this->buildTwoOffers());
        $full = $this->buildTwoOffers()->findByModelName('TEST.FULL')->getCapabilities();
        $tooMany = $this->buildRequest(AIImageOperation::GENERATE);
        $tooMany->numberOfImages = 5;
        $this->assertSame('it makes at most 4 images per call', $service->findMissingCapability($full, $tooMany));
        $badQuality = $this->buildRequest(AIImageOperation::GENERATE);
        $badQuality->quality = 'max';
        $this->assertStringContainsString('no quality "max"', (string)$service->findMissingCapability($full, $badQuality));
        $tooManyInputs = $this->buildRequest(AIImageOperation::EDIT, 11);
        $this->assertSame('it takes at most 10 input images, 11 were given', $service->findMissingCapability($full, $tooManyInputs));
    }

    public function testSizesFollowPresetsRulesAndTheInputsAspectRatio(): void
    {
        $service = $this->buildService($this->buildTwoOffers());
        $full = $this->buildTwoOffers()->findByModelName('TEST.FULL')->getCapabilities();
        $named = $this->buildRequest(AIImageOperation::GENERATE);
        $named->size = 'Landscape';
        $this->assertSame('1536x1024', $service->resolveSize($full, $named));
        $named->size = '1536x864';
        $this->assertSame('1536x864', $service->resolveSize($full, $named));
        $this->assertSame('1024x1024', $service->resolveSize($full, $this->buildRequest(AIImageOperation::GENERATE)));
        $this->assertSame('1536x1024', $service->resolveSize($full, $this->buildRequest(AIImageOperation::EDIT, 1)));
        $enhance = $this->buildRequest(AIImageOperation::ENHANCE, 1);
        $enhance->targetLongEdgePixels = 2048;
        $this->assertSame('2048x1360', $service->resolveSize($full, $enhance));
        $named->size = '1000x1000';
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('multiples of 16');
        $service->resolveSize($full, $named);
    }

    public function testThePlatformWordsLeadAnEnhancementAndACutOut(): void
    {
        $service = $this->buildService($this->buildTwoOffers());
        $enhance = $this->buildRequest(AIImageOperation::ENHANCE, 1);
        $enhance->prompt = 'warmer light';
        $this->assertStringStartsWith(AIImageGenerationService::ENHANCE_INSTRUCTIONS, $service->composePrompt($enhance));
        $this->assertStringEndsWith('Also: warmer light', $service->composePrompt($enhance));
        $cutOut = $this->buildRequest(AIImageOperation::REMOVE_BACKGROUND, 1);
        $cutOut->prompt = '';
        $this->assertSame(AIImageGenerationService::REMOVE_BACKGROUND_INSTRUCTIONS, $service->composePrompt($cutOut));
        $emptyGenerate = $this->buildRequest(AIImageOperation::GENERATE);
        $emptyGenerate->prompt = '  ';
        $this->expectException(BadRequestException::class);
        $service->composePrompt($emptyGenerate);
    }
}
