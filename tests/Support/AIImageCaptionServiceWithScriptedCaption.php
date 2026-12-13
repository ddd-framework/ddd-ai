<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Support;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\ImageCaptions\ArgusImageCaption;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\AI\Services\ImageCaptions\AIImageCaptionService;

/** The caption service with a scripted model answer and the catalog read without a container */
class AIImageCaptionServiceWithScriptedCaption extends AIImageCaptionService
{
    /** @var string|null The model text of every call; null = the call throws */
    public ?string $scriptedModelText = null;

    /** @var ScriptedArgusImageCaption[] The ops created, one per model call */
    public array $createdImageCaptions = [];

    protected function createImageCaption(): ArgusImageCaption
    {
        $scriptedImageCaption = new ScriptedArgusImageCaption();
        $scriptedImageCaption->scriptedModelText = $this->scriptedModelText;
        $this->createdImageCaptions[] = $scriptedImageCaption;
        return $scriptedImageCaption;
    }

    protected function findAIModel(?string $modelName): ?AIModel
    {
        return $modelName !== null ? (new AIModelsService())->getAIModelByName($modelName) : null;
    }
}
