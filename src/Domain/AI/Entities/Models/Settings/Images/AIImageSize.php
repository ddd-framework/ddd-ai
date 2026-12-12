<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Models\Settings\Images;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A size of an image in pixels (`1536x1024`), the wire form of the providers. A named size of a model is an
 * {@see AIImageSizePreset}.
 */
class AIImageSize extends ValueObject
{
    /** @var string The pattern of a size text: `WIDTHxHEIGHT`, also `1024×1024` and `1024 x 1024` */
    public const string SIZE_TEXT_PATTERN = '/^\s*(\d{2,5})\s*[x×*]\s*(\d{2,5})\s*$/u';

    /** @var int Width in pixels */
    public int $width = 0;

    /** @var int Height in pixels */
    public int $height = 0;

    public function __construct(int $width = 0, int $height = 0)
    {
        $this->width = $width;
        $this->height = $height;
        parent::__construct();
    }

    /** The size of `WIDTHxHEIGHT` (also `1024×1024`, `1024 x 1024`); null when the text is no size */
    public static function fromSizeText(string $sizeText): ?static
    {
        if (preg_match(static::SIZE_TEXT_PATTERN, $sizeText, $matches) !== 1) {
            return null;
        }
        return new static((int)$matches[1], (int)$matches[2]);
    }

    /** `WIDTHxHEIGHT`, the wire form of the providers */
    public function toSizeString(): string
    {
        return $this->width . 'x' . $this->height;
    }

    /** The pixels of the size */
    public function getPixels(): int
    {
        return $this->width * $this->height;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->toSizeString());
    }
}
