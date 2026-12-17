<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Entities\Models;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\AIModelsService;
use PHPUnit\Framework\TestCase;

/**
 * The Jev decision models are catalog rows that are no chat model, and the package's decision model is ONE pinned
 * constant: an exact version, never the floating alias.
 */
class TypeSafeJevCatalogTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: float}>
     */
    public static function provideJevModels(): array
    {
        return [
            'Jev 1.13' => [AIModel::MODEL_TYPESAFE_JEV_1_13, 'jev-1.13', 0.000042],
            'Jev 1.14' => [AIModel::MODEL_TYPESAFE_JEV_1_14, 'jev-1.14', 0.000042],
            'Jev 1.16' => [AIModel::MODEL_TYPESAFE_JEV_1_16, 'jev-1.16', 0.000021],
        ];
    }

    /** @dataProvider provideJevModels */
    public function testTheJevRowIsADecisionModelWithItsPrice(string $modelName, string $externalId, float $inputPrice): void
    {
        $aIModel = (new AIModelsService())->getAIModelByName($modelName);

        $this->assertNotNull($aIModel);
        $this->assertSame(AIModel::VENDOR_TYPESAFE, $aIModel->vendor);
        $this->assertSame(AIModel::TYPE_LANGUAGE, $aIModel->type);
        $this->assertSame($externalId, $aIModel->externalId);
        $this->assertSame('typesafe/' . $externalId, $aIModel->openRouterExternalId);
        $this->assertFalse($aIModel->isReasoningModel);
        $this->assertSame($inputPrice, $aIModel->settings->costsPer1000KInputTokens->amount);
        $this->assertSame(0.0, $aIModel->settings->costsPer1000KOutputTokens->amount, 'output is free');
        $this->assertNull($aIModel->agentTier ?? null);
    }

    public function testTheDecisionModelIsJev116PinnedToItsVersion(): void
    {
        $this->assertSame(AIModel::MODEL_TYPESAFE_JEV_1_16, AIModel::DEFAULT_DECISION_MODEL);

        $decisionModel = (new AIModelsService())->getAIModelByName(AIModel::DEFAULT_DECISION_MODEL);
        $this->assertNotNull($decisionModel);
        $this->assertStringNotContainsString('latest', (string)$decisionModel->openRouterExternalId, 'never the floating alias');
        $this->assertTrue($decisionModel->hasVisionCapabilities, 'Jev 1.16 takes text and image state');
    }

    public function testTheDecisionModelConstantIsNoCatalogNameOfItsOwn(): void
    {
        $modelNames = AIModel::getModelNames();

        $this->assertSame(count($modelNames), count(array_unique($modelNames)), 'every catalog name is listed once');
    }
}
