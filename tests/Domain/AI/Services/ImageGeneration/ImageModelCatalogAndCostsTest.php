<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Domain\AI\Services\ImageGeneration;

use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageGenerationResult;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\Common\Entities\Money\MoneyAmount;
use PHPUnit\Framework\TestCase;

/**
 * The GPT Image 2.6 rows carry their capabilities and prices through the hydration, and the image cost estimate scales
 * by the pixel area relative to 1024 × 1024 (before 4.1 it multiplied the price by the raw megabytes of the picture:
 * 1024 × 768 cost 2.25 images). The rows are read from the catalog file itself (no kernel).
 */
class ImageModelCatalogAndCostsTest extends TestCase
{
    protected function hydrateCatalogModel(string $modelName): AIModel
    {
        $catalog = require dirname(__DIR__, 5) . '/config/app/AI/models.php';
        $aiModelsService = new class extends AIModelsService {
            public function hydrate(string $modelName, array $modelConfig): AIModel
            {
                return $this->createAIModelFromConfig($modelName, $modelConfig);
            }
        };
        return $aiModelsService->hydrate($modelName, $catalog[$modelName]);
    }

    public function testSunburstCarriesItsCapabilitiesThroughTheHydration(): void
    {
        $aiModel = $this->hydrateCatalogModel(AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST);
        $this->assertSame('gpt-image-2.6-sunburst', $aiModel->externalId);
        $this->assertInstanceOf(AIImageModelSetting::class, $aiModel->settings);
        $capabilities = $aiModel->settings->imageCapabilities;
        $this->assertInstanceOf(AIImageModelCapabilities::class, $capabilities);
        $this->assertTrue($capabilities->textToImage);
        $this->assertTrue($capabilities->edit);
        $this->assertTrue($capabilities->mask);
        $this->assertTrue($capabilities->transparentBackground);
        $this->assertSame(AIImageModelCapabilities::BACKGROUND_REMOVAL_RERENDER, $capabilities->backgroundRemoval);
        $this->assertFalse($capabilities->upscale);
        $this->assertSame(4, $capabilities->maxImagesPerCall);
        $this->assertSame(10, $capabilities->maxReferenceImages);
        $this->assertSame(['low', 'medium', 'high', 'auto'], $capabilities->qualities);
        $this->assertSame('medium', $capabilities->defaultQuality);
        $this->assertSame('1536x1024', $capabilities->presetSizes->findByName('landscape')?->toSizeString());
    }

    public function testGptImage2HasPricesButNoCapabilitiesSoNoToolOffersIt(): void
    {
        $aiModel = $this->hydrateCatalogModel(AIModel::MODEL_OPENAI_GPT_IMAGE_2);
        $this->assertNull($aiModel->settings->imageCapabilities);
        $this->assertSame(0.211, $aiModel->settings->findEstimatedCostsPerImageInUSD('high'));
    }

    public function testTheEstimateScalesByAreaNotByRawBytes(): void
    {
        $flatPricedModel = $this->hydrateCatalogModel(AIModel::MODEL_OPENAI_DALL_E_3);
        // 1024 × 768 is less than one reference image: one image's price, not 2.25
        $this->assertEqualsWithDelta(0.08, $flatPricedModel->settings->getEstimatedCostsForImages(1, 1024, 768)->amount, 0.000001);
        $sunburst = $this->hydrateCatalogModel(AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST);
        // 2048 × 2048 high = 4 reference areas × 0.10, two images, one input image at 0.01
        $this->assertEqualsWithDelta(0.81, $sunburst->settings->getEstimatedCostsForImages(2, 2048, 2048, 'high', 1)->amount, 0.000001);
        // an unknown quality is estimated with the highest
        $this->assertEqualsWithDelta(0.10, $sunburst->settings->getEstimatedCostsForImages(1, 1024, 1024, 'xhigh')->amount, 0.000001);
    }

    public function testTheBookedCostComesFromTheProvidersTokens(): void
    {
        $sunburst = $this->hydrateCatalogModel(AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST);
        // measured 2026-12-12: medium 1024 × 1024 = 13 text tokens in, 1449 image tokens out
        $this->assertEqualsWithDelta((13 * 5.0 + 1449 * 30.0) / 1000000, $sunburst->settings->getCostsForTokens(13, 0, 1449)->amount, 0.0000001);
        $this->assertEqualsWithDelta((24 * 5.0 + 1024 * 8.0 + 664 * 30.0) / 1000000, $sunburst->settings->getCostsForTokens(24, 1024, 664)->amount, 0.0000001);
    }

    public function testFreeSizesFollowTheModelsRule(): void
    {
        $capabilities = $this->hydrateCatalogModel(AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_FLARE)->settings->imageCapabilities;
        $this->assertNull($capabilities->findSizeRefusal(1536, 864));
        $this->assertNull($capabilities->findSizeRefusal(3840, 2160));
        $this->assertStringContainsString('multiples of 16', (string)$capabilities->findSizeRefusal(1000, 1000));
        $this->assertStringContainsString('longer than 3840', (string)$capabilities->findSizeRefusal(4096, 1024));
        $this->assertStringContainsString('pixels', (string)$capabilities->findSizeRefusal(512, 512));
        $this->assertStringContainsString('aspect ratio', (string)$capabilities->findSizeRefusal(3840, 1024));
        // an enhancement of a 3:2 picture at 2048 on the long edge
        $this->assertSame('2048x1360', $capabilities->findLargestSizeOfAspectRatio(1536, 1024, 2048)?->toSizeString());
        $this->assertSame('1024x1536', $capabilities->findLargestSizeOfAspectRatio(1024, 1536, 1536)?->toSizeString());
    }

    public function testTheOfferNamesThePricePerQualityInTheOrderOfTheQualities(): void
    {
        $aiImageModelOffer = AIImageModelOffer::of($this->hydrateCatalogModel(AIModel::MODEL_OPENAI_GPT_IMAGE_2_6_SUNBURST), 'openAi');
        $aiImageQualityPrices = $aiImageModelOffer->findPricesPerQuality();
        $qualities = [];
        foreach ($aiImageQualityPrices->getElements() as $aiImageQualityPrice) {
            $qualities[$aiImageQualityPrice->quality] = $aiImageQualityPrice->costsPerImageInUSD;
        }
        $this->assertSame(['low' => 0.03, 'medium' => 0.05, 'high' => 0.1, 'auto' => 0.1], $qualities);
    }

    public function testAFlatPricedModelHasOnePriceUnderItsDefaultQuality(): void
    {
        $aiModel = $this->hydrateCatalogModel(AIModel::MODEL_OPENAI_GPT_IMAGE_2);
        // no capabilities: no quality list, the flat estimate falls back to the highest quality price
        $aiImageQualityPrices = AIImageModelOffer::of($aiModel, 'openAi')->findPricesPerQuality();
        $this->assertSame(1, $aiImageQualityPrices->count());
        $this->assertSame(0.211, $aiImageQualityPrices->first()->costsPerImageInUSD);
    }

    public function testTheCostPerImageDividesTheCallsCostByTheImagesDelivered(): void
    {
        $aiImageGenerationResult = new AIImageGenerationResult();
        $this->assertNull($aiImageGenerationResult->getCostsPerImage());
        $aiImageGenerationResult->costs = new MoneyAmount(0.12, 'USD');
        $this->assertNull($aiImageGenerationResult->getCostsPerImage());
        foreach ([1, 2, 3] as $position) {
            $aiGeneratedImage = new AIGeneratedImage();
            $aiGeneratedImage->bytes = 'image ' . $position;
            $aiImageGenerationResult->images->add($aiGeneratedImage);
        }
        $this->assertEqualsWithDelta(0.04, $aiImageGenerationResult->getCostsPerImage()->amount, 0.0000001);
    }
}
