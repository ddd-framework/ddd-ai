<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Models\Settings\Images;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The estimated price of ONE image of a quality at the reference size of 1024 × 1024 pixels (catalog key
 * `settings.costsPerImageByQualityInUSD`, quality => USD). An estimate for the budget gate before the call: a provider
 * that reports tokens is booked from its tokens afterwards ({@see \DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting::getCostsForTokens()}).
 */
class AIImageQualityPrice extends ValueObject
{
    /** @var string The quality the price is for (`low`, `medium`, `high`, `auto`) */
    public string $quality = '';

    /** @var float USD per image at 1024 × 1024 */
    public float $costsPerImageInUSD = 0.0;

    public function __construct(string $quality = '', float $costsPerImageInUSD = 0.0)
    {
        $this->quality = $quality;
        $this->costsPerImageInUSD = $costsPerImageInUSD;
        parent::__construct();
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->quality);
    }
}
