<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Models\Settings;

use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageQualityPrices;
use DDD\Domain\Common\Entities\Money\MoneyAmount;

/**
 * Settings for image generation models (e.g. FALAI, DALL-E, FluxAI, Gemini and GPT Image models).
 *
 * Prices:
 * - `costsPerImageInUSD`: the flat price of one image at the reference size (1024 × 1024), the estimate of a model
 *   without a price per quality;
 * - `costsPerImageByQualityInUSD` (quality => USD per image at 1024 × 1024): the estimate per quality;
 * - `costsPerMillionTextInputTokensInUSD`, `costsPerMillionImageInputTokensInUSD`,
 *   `costsPerMillionImageOutputTokensInUSD`: the provider's token prices, which book the real cost of a call whose
 *   answer names its tokens ({@see self::getCostsForTokens()}).
 *
 * What the model can do (sizes, edit, mask, references, transparency, background removal): `imageCapabilities`
 * ({@see AIImageModelCapabilities}); null = no image tool offers the model.
 */
class AIImageModelSetting extends AIModelSetting
{
    /** @var int The pixels of the reference size the per-image prices are for (1024 × 1024) */
    public const int REFERENCE_IMAGE_PIXELS = 1048576;

    /** @var MoneyAmount|null Cost per generated image at the reference size */
    public ?MoneyAmount $costsPerImageInUSD = null;

    /** @var AIImageQualityPrices|null The estimated cost per image of each quality at the reference size */
    public ?AIImageQualityPrices $costsPerImageByQuality = null;

    /** @var MoneyAmount|null USD per one million text input tokens (the prompt) */
    public ?MoneyAmount $costsPerMillionTextInputTokens = null;

    /** @var MoneyAmount|null USD per one million image input tokens (references, the image to edit, a mask) */
    public ?MoneyAmount $costsPerMillionImageInputTokens = null;

    /** @var MoneyAmount|null USD per one million image output tokens */
    public ?MoneyAmount $costsPerMillionImageOutputTokens = null;

    /** @var MoneyAmount|null The estimated cost of one input image (a reference, the image to edit) before the call */
    public ?MoneyAmount $costsPerInputImage = null;

    /** @var AIImageModelCapabilities|null What the model can do; null = not offered to image tools */
    public ?AIImageModelCapabilities $imageCapabilities = null;

    /**
     * The estimated cost of generating `$numberOfImages` images of `$width` × `$height` pixels: the price per image
     * (of `$quality` when the model has prices per quality, else the flat price; a quality the model has no price for
     * is estimated with its highest) scaled by the pixel area relative to the reference size of 1024 × 1024 (never
     * below one reference image), plus `$inputImageCount` times the price of an input image. Null when the model
     * carries no per-image price.
     *
     * Before 4.1 the area was taken as raw bytes (3 bytes per pixel, in megabytes): a 1024 × 768 image was estimated at
     * 2.25 images and every larger one far above its price.
     */
    public function getEstimatedCostsForImages(
        int $numberOfImages,
        int $width,
        int $height,
        ?string $quality = null,
        int $inputImageCount = 0
    ): ?MoneyAmount {
        $costsPerImageInUSD = $this->findEstimatedCostsPerImageInUSD($quality);
        if ($costsPerImageInUSD === null) {
            return null;
        }
        $areaFactor = $width > 0 && $height > 0 ? max(1.0, ($width * $height) / self::REFERENCE_IMAGE_PIXELS) : 1.0;
        $inputImagesCostsInUSD = max(0, $inputImageCount) * (float)($this->costsPerInputImage?->amount ?? 0.0);
        return new MoneyAmount(max(0, $numberOfImages) * $areaFactor * $costsPerImageInUSD + $inputImagesCostsInUSD, 'USD');
    }

    /**
     * The estimated USD of one reference-size image of the quality: the quality's price, else the highest quality
     * price (an unknown or `auto` quality), else the flat price; null when the model has no price.
     */
    public function findEstimatedCostsPerImageInUSD(?string $quality): ?float
    {
        if ($this->costsPerImageByQuality !== null && $this->costsPerImageByQuality->count() > 0) {
            $qualityCosts = $quality !== null ? $this->costsPerImageByQuality->findCostsPerImageInUSD($quality) : null;
            return $qualityCosts ?? $this->costsPerImageByQuality->findHighestCostsPerImageInUSD();
        }
        return $this->costsPerImageInUSD !== null ? (float)$this->costsPerImageInUSD->amount : null;
    }

    /**
     * The cost of a call by the tokens its answer named; null when the model has no token prices (the caller books its
     * estimate then).
     */
    public function getCostsForTokens(int $textInputTokens, int $imageInputTokens, int $imageOutputTokens): ?MoneyAmount
    {
        if ($this->costsPerMillionImageOutputTokens === null) {
            return null;
        }
        $costsInUSD = max(0, $textInputTokens) * (float)($this->costsPerMillionTextInputTokens?->amount ?? 0.0)
            + max(0, $imageInputTokens) * (float)($this->costsPerMillionImageInputTokens?->amount ?? 0.0)
            + max(0, $imageOutputTokens) * (float)$this->costsPerMillionImageOutputTokens->amount;
        return new MoneyAmount($costsInUSD / 1000000, 'USD');
    }
}
