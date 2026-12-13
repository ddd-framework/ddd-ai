<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageCallInFlight;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationRequest;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageInput;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use PHPUnit\Framework\TestCase;

/** An exact background removal or a real upscale keeps the pixels: a started call is no redraw, as runImageCall() says */
class AIImageGenerationPixelFaithfulCallTest extends TestCase
{
    protected function buildCall(string $operation, array $capabilities, bool $withInput = true): AIImageCallInFlight
    {
        $aiModel = new AIModel();
        $aiModel->name = 'TEST.IMAGES';
        $aiModel->type = AIModel::TYPE_IMAGE;
        $aiImageModelSetting = new AIImageModelSetting();
        $aiImageModelSetting->imageCapabilities = AIImageModelCapabilities::fromArray($capabilities + ['textToImage' => true]);
        $aiModel->settings = $aiImageModelSetting;
        $aiImageGenerationRequest = new AIImageGenerationRequest();
        $aiImageGenerationRequest->operation = $operation;
        if ($withInput) {
            $aiImageGenerationRequest->inputImages->add(AIImageInput::fromBytes('png', 'image/png', 'in.png', null, 10, 10));
        }
        $aiImageCallInFlight = new AIImageCallInFlight();
        $aiImageCallInFlight->request = $aiImageGenerationRequest;
        $aiImageCallInFlight->aiImageModelOffer = AIImageModelOffer::of($aiModel, 'openAi');
        return $aiImageCallInFlight;
    }

    protected function isPixelFaithful(AIImageCallInFlight $aiImageCallInFlight): bool
    {
        $aiImageGenerationService = new class extends AIImageGenerationService {
            public function __construct()
            {
            }

            public function isPixelFaithfulForTest(AIImageCallInFlight $aiImageCallInFlight): bool
            {
                return $this->isPixelFaithfulImageCall($aiImageCallInFlight);
            }
        };
        return $aiImageGenerationService->isPixelFaithfulForTest($aiImageCallInFlight);
    }

    public function testAnExactBackgroundRemovalAndAnUpscaleAreNoRedraw(): void
    {
        $this->assertTrue($this->isPixelFaithful($this->buildCall(AIImageOperation::REMOVE_BACKGROUND, ['backgroundRemoval' => AIImageModelCapabilities::BACKGROUND_REMOVAL_EXACT])));
        $this->assertTrue($this->isPixelFaithful($this->buildCall(AIImageOperation::ENHANCE, ['upscale' => true])));
    }

    public function testARedrawingEnhanceOrRemovalAndACallWithoutInputAreNotPixelFaithful(): void
    {
        $this->assertFalse($this->isPixelFaithful($this->buildCall(AIImageOperation::ENHANCE, [])));
        $this->assertFalse($this->isPixelFaithful($this->buildCall(AIImageOperation::REMOVE_BACKGROUND, [])));
        $this->assertFalse($this->isPixelFaithful($this->buildCall(AIImageOperation::ENHANCE, ['upscale' => true], false)));
    }
}
