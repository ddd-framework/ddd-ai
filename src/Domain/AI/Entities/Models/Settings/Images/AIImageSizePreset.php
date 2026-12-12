<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Models\Settings\Images;

/**
 * A named size an image model takes (`square` = 1024 × 1024, `landscape` = 1536 × 1024): the words a caller (an agent)
 * uses instead of pixel numbers. Catalog key `settings.imageCapabilities.presetSizes` (name => `WIDTHxHEIGHT`).
 */
class AIImageSizePreset extends AIImageSize
{
    /** @var string The preset's name (`square`, `landscape`, `portrait`, `wide`, `tall`, `squareLarge` …) */
    public string $name = '';

    public function __construct(string $name = '', int $width = 0, int $height = 0)
    {
        $this->name = $name;
        parent::__construct($width, $height);
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->name);
    }
}
