<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageQualityPrice;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageQualityPrices;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * An image model a CONFIGURED provider serves: the catalog model, its capabilities, and the provider adapter's name.
 * Built per request from the live configuration ({@see \DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService::findModelOffers()}),
 * never stored.
 */
class AIImageModelOffer extends ValueObject
{
    public AIModel $aiModel;

    /** @var string The provider adapter's name (`openAi`) */
    public string $providerName = '';

    /** @var bool The first offer: the model used when the caller names none */
    public bool $isDefault = false;

    public static function of(AIModel $aiModel, string $providerName): static
    {
        $aiImageModelOffer = new static();
        $aiImageModelOffer->aiModel = $aiModel;
        $aiImageModelOffer->providerName = $providerName;
        return $aiImageModelOffer;
    }

    public function getCapabilities(): AIImageModelCapabilities
    {
        $settings = $this->aiModel->settings ?? null;
        return $settings instanceof AIImageModelSetting && $settings->imageCapabilities !== null
            ? $settings->imageCapabilities
            : new AIImageModelCapabilities();
    }

    public function getImageModelSetting(): ?AIImageModelSetting
    {
        $settings = $this->aiModel->settings ?? null;
        return $settings instanceof AIImageModelSetting ? $settings : null;
    }

    /**
     * The estimated price of one 1024 × 1024 image per quality the model offers, in the order of its capabilities'
     * qualities (a quality without its own price is estimated like the budget gate does: the highest price, else the flat
     * price); a model without qualities gets one entry under its default quality (or `standard`). Empty when the model
     * carries no price. The figure a caller shows before it picks a quality (`listImageModels`).
     */
    public function findPricesPerQuality(): AIImageQualityPrices
    {
        $aiImageQualityPrices = new AIImageQualityPrices();
        $aiImageModelSetting = $this->getImageModelSetting();
        if ($aiImageModelSetting === null) {
            return $aiImageQualityPrices;
        }
        $capabilities = $this->getCapabilities();
        $qualities = $capabilities->qualities !== [] ? $capabilities->qualities : [$capabilities->defaultQuality ?? 'standard'];
        foreach ($qualities as $quality) {
            $costsPerImageInUSD = $aiImageModelSetting->findEstimatedCostsPerImageInUSD($capabilities->qualities !== [] ? $quality : null);
            if ($costsPerImageInUSD !== null) {
                $aiImageQualityPrice = new AIImageQualityPrice((string)$quality, $costsPerImageInUSD);
                $aiImageQualityPrices->add($aiImageQualityPrice);
            }
        }
        return $aiImageQualityPrices;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->aiModel->name ?? (string)spl_object_id($this));
    }
}
