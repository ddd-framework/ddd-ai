<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Models\Settings\Images;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The estimated price per image of each quality of an image model ({@see AIImageQualityPrice}).
 *
 * @method AIImageQualityPrice first()
 * @method AIImageQualityPrice[] getElements()
 * @property AIImageQualityPrice[] $elements
 */
class AIImageQualityPrices extends ObjectSet
{
    /**
     * The set of a catalog map `quality => USD per image`; entries that are no number are skipped.
     *
     * @param array<string, mixed> $costsPerImageByQuality
     */
    public static function fromQualityMap(array $costsPerImageByQuality): static
    {
        $aiImageQualityPrices = new static();
        foreach ($costsPerImageByQuality as $quality => $costsPerImageInUSD) {
            if (!is_string($quality) || !is_numeric($costsPerImageInUSD)) {
                continue;
            }
            $aiImageQualityPrice = new AIImageQualityPrice(strtolower(trim($quality)), (float)$costsPerImageInUSD);
            $aiImageQualityPrices->add($aiImageQualityPrice);
        }
        return $aiImageQualityPrices;
    }

    /** The price of the quality (case ignored); null when the set has none for it */
    public function findCostsPerImageInUSD(string $quality): ?float
    {
        $quality = strtolower(trim($quality));
        foreach ($this->getElements() as $aiImageQualityPrice) {
            if ($aiImageQualityPrice->quality === $quality) {
                return $aiImageQualityPrice->costsPerImageInUSD;
            }
        }
        return null;
    }

    /** The highest price of the set (the estimate of a quality the set does not name); null when empty */
    public function findHighestCostsPerImageInUSD(): ?float
    {
        $highest = null;
        foreach ($this->getElements() as $aiImageQualityPrice) {
            $highest = $highest === null ? $aiImageQualityPrice->costsPerImageInUSD : max($highest, $aiImageQualityPrice->costsPerImageInUSD);
        }
        return $highest;
    }
}
