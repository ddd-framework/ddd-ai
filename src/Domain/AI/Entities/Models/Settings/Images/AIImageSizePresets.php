<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Models\Settings\Images;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The named sizes of an image model ({@see AIImageSizePreset}).
 *
 * @method AIImageSizePreset first()
 * @method AIImageSizePreset[] getElements()
 * @property AIImageSizePreset[] $elements
 */
class AIImageSizePresets extends ObjectSet
{
    /**
     * The set of a catalog map `name => WIDTHxHEIGHT`; an entry that is no size is skipped.
     *
     * @param array<string, mixed> $sizesByName
     */
    public static function fromSizeMap(array $sizesByName): static
    {
        $aiImageSizePresets = new static();
        foreach ($sizesByName as $name => $sizeText) {
            $aiImageSize = is_string($name) && is_string($sizeText) ? AIImageSize::fromSizeText($sizeText) : null;
            if ($aiImageSize === null) {
                continue;
            }
            $aiImageSizePreset = new AIImageSizePreset($name, $aiImageSize->width, $aiImageSize->height);
            $aiImageSizePresets->add($aiImageSizePreset);
        }
        return $aiImageSizePresets;
    }

    /** The preset of the name (case ignored); null when none */
    public function findByName(string $name): ?AIImageSizePreset
    {
        $name = strtolower(trim($name));
        foreach ($this->getElements() as $aiImageSizePreset) {
            if (strtolower($aiImageSizePreset->name) === $name) {
                return $aiImageSizePreset;
            }
        }
        return null;
    }

    /** @return string[] `name (WxH)` per preset, for a tool text */
    public function describe(): array
    {
        $descriptions = [];
        foreach ($this->getElements() as $aiImageSizePreset) {
            $descriptions[] = $aiImageSizePreset->name . ' (' . $aiImageSizePreset->toSizeString() . ')';
        }
        return $descriptions;
    }
}
