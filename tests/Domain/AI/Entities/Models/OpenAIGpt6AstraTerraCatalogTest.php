<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Entities\Models;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\AIModelsService;
use PHPUnit\Framework\TestCase;

/** GPT-6 / 6.2 / 6.3 Astra and GPT-6.1 Terra reach the catalog with their ids and prices; none is an agent model. */
class OpenAIGpt6AstraTerraCatalogTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: float, 3: float, 4: float, 5: float, 6: float}>
     */
    public static function provideModels(): array
    {
        return [
            'GPT-6.1 Terra' => [AIModel::MODEL_OPENAI_GPT6_1_TERRA, 'gpt-6.1-terra', 0.001, 0.005, 0.00005, 0.002, 0.0075],
            'GPT-6 Astra' => [AIModel::MODEL_OPENAI_GPT6_ASTRA, 'gpt-6-astra', 0.01, 0.05, 0.001, 0.02, 0.075],
            'GPT-6.2 Astra' => [AIModel::MODEL_OPENAI_GPT6_2_ASTRA, 'gpt-6.2-astra', 0.008, 0.04, 0.0004, 0.016, 0.06],
            'GPT-6.3 Astra' => [AIModel::MODEL_OPENAI_GPT6_3_ASTRA, 'gpt-6.3-astra', 0.008, 0.04, 0.0004, 0.016, 0.06],
        ];
    }

    /** @dataProvider provideModels */
    public function testTheModelCarriesItsIdsCapabilitiesAndPrices(
        string $modelName,
        string $externalId,
        float $inputPrice,
        float $outputPrice,
        float $cachedInputPrice,
        float $inputPriceAboveThreshold,
        float $outputPriceAboveThreshold,
    ): void {
        $aIModel = (new AIModelsService())->getAIModelByName($modelName);

        $this->assertNotNull($aIModel);
        $this->assertSame(AIModel::VENDOR_OPENAI, $aIModel->vendor);
        $this->assertSame($externalId, $aIModel->externalId);
        $this->assertSame('openai/' . $externalId, $aIModel->openRouterExternalId);
        $this->assertTrue($aIModel->isReasoningModel);
        $this->assertTrue($aIModel->hasVisionCapabilities);
        $this->assertFalse($aIModel->supportsFastMode, 'no verified fast tier');
        $this->assertSame(1050000, $aIModel->settings->maxInputTokens);
        $this->assertSame(128000, $aIModel->settings->maxOutputTokens);
        $this->assertSame($inputPrice, $aIModel->settings->costsPer1000KInputTokens->amount);
        $this->assertSame($outputPrice, $aIModel->settings->costsPer1000KOutputTokens->amount);
        $this->assertSame($cachedInputPrice, $aIModel->settings->costsPer1000KCachedInputTokens->amount);
        $this->assertSame(272000, $aIModel->settings->inputTierThresholdTokens);
        $this->assertSame($inputPriceAboveThreshold, $aIModel->settings->costsPer1000InputTokensAboveThreshold->amount);
        $this->assertSame($outputPriceAboveThreshold, $aIModel->settings->costsPer1000OutputTokensAboveThreshold->amount);
        $this->assertNull($aIModel->agentTier ?? null, 'no weighted agentic benchmark is catalogued');
    }

    public function testNoneOfThemIsOfferedAsAnAgentModel(): void
    {
        $agentEligibleModelNames = [];
        foreach ((new AIModelsService())->getAgentEligibleModels()->getElements() as $agentEligibleModel) {
            $agentEligibleModelNames[] = $agentEligibleModel->name;
        }
        foreach (array_column(self::provideModels(), 0) as $modelName) {
            $this->assertNotContains($modelName, $agentEligibleModelNames);
        }
    }
}
