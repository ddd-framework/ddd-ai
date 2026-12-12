<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use DDD\Domain\AI\Entities\ModelCalls\AIModelCallUsage;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\Common\Entities\Money\MoneyAmount;

/**
 * What one image call delivered: the images, the model and provider that made them, the size and quality used, and
 * what it cost (booked from the provider's tokens where it names them, else the catalog's estimate,
 * {@see self::$isCostEstimated}).
 *
 * Holds raw binary through its images, is never serialized or persisted, and is therefore not a DDD value object.
 */
class AIImageGenerationResult
{
    public AIGeneratedImages $images;

    public AIModel $aiModel;

    /** @var string The provider adapter's name (`openAi`) */
    public string $providerName = '';

    /** @var string The operation ({@see AIImageOperation}) */
    public string $operation = AIImageOperation::GENERATE;

    /** @var string The size sent (`1536x1024`, `auto`) */
    public string $size = '';

    /** @var string|null The quality sent */
    public ?string $quality = null;

    /** @var AIModelCallUsage|null The tokens and the cost as booked */
    public ?AIModelCallUsage $usage = null;

    /** @var MoneyAmount|null The cost of the call */
    public ?MoneyAmount $costs = null;

    /** @var bool The cost is the catalog's estimate (the provider named no tokens) */
    public bool $isCostEstimated = false;

    /** @var int Text input tokens the provider named (0 = none named) */
    public int $textInputTokens = 0;

    /** @var int Image input tokens the provider named */
    public int $imageInputTokens = 0;

    /** @var int Image output tokens the provider named */
    public int $imageOutputTokens = 0;

    /** @var bool The provider named its tokens (the cost is booked from them) */
    public bool $hasProviderTokens = false;

    /** @var bool The enhancement re-rendered the image instead of a pixel-faithful upscale */
    public bool $isRerender = false;

    public function __construct()
    {
        $this->images = new AIGeneratedImages();
    }

    /**
     * The cost of ONE image of the call: the booked cost divided by the images delivered (the provider names its tokens
     * per call, not per image); null when the cost is unknown or no image came back
     */
    public function getCostsPerImage(): ?MoneyAmount
    {
        $imageCount = $this->images->count();
        if ($this->costs === null || $imageCount === 0) {
            return null;
        }
        return new MoneyAmount((float)$this->costs->amount / $imageCount, $this->costs->currency ?? 'USD');
    }
}
