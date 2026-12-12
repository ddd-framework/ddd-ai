<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Models\Settings\Images;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What an image model can do, from the catalog (`settings.imageCapabilities`): the source of truth for the offer of an
 * image tool (which model serves a job), the validation of a call before it costs anything, and the advice a caller
 * reads (`listImageModels`). A model without the block can do nothing an image tool offers: it is not offered.
 *
 * Sizes: a request names a preset ({@see self::$presetSizes}), `auto`, or `WIDTHxHEIGHT`; free sizes must meet the
 * rule of the model ({@see self::findSizeRefusal()}): both edges multiples of {@see self::$sizeMultipleOf}, at most
 * {@see self::$maxEdgePixels} per edge, between {@see self::$minPixels} and {@see self::$maxPixels} pixels, an aspect
 * ratio of at most {@see self::$maxAspectRatio}. A model with `$sizeMultipleOf` 0 takes its presets only.
 */
class AIImageModelCapabilities extends ValueObject
{
    /** @var string Removal of a background that keeps the subject's pixels unchanged (a segmentation model; alpha only) */
    public const string BACKGROUND_REMOVAL_EXACT = 'exact';

    /** @var string Removal of a background by a generative edit: the subject is drawn again, details may change */
    public const string BACKGROUND_REMOVAL_RERENDER = 'rerender';

    /** @var string[] The kinds of background removal */
    public const array BACKGROUND_REMOVAL_KINDS = [self::BACKGROUND_REMOVAL_EXACT, self::BACKGROUND_REMOVAL_RERENDER];

    /** @var string The size word that lets the model choose */
    public const string SIZE_AUTO = 'auto';

    /** @var bool Generates images from a text prompt */
    public bool $textToImage = false;

    /** @var bool Changes given images by instructions (also: images as references of a new image) */
    public bool $edit = false;

    /** @var bool Takes a mask (a PNG with alpha, transparent = the region to change) with an edit */
    public bool $mask = false;

    /** @var bool Writes a transparent background (PNG or WebP) */
    public bool $transparentBackground = false;

    /** @var string|null How the model removes a background ({@see self::BACKGROUND_REMOVAL_KINDS}); null = it does not */
    public ?string $backgroundRemoval = null;

    /** @var bool Enlarges an image pixel-faithfully (a real upscaler); false = an enhancement is a re-render at a larger size */
    public bool $upscale = false;

    /** @var int The most images of one call */
    public int $maxImagesPerCall = 1;

    /** @var int The most input images of one edit or generation with references (0 = none) */
    public int $maxReferenceImages = 0;

    /** @var string[] The qualities the model takes (`low`, `medium`, `high`, `auto`); empty = no quality parameter */
    public array $qualities = [];

    /** @var string|null The quality used when the caller names none */
    public ?string $defaultQuality = null;

    /** @var string[] The output formats (`png`, `jpeg`, `webp`) */
    public array $outputFormats = ['png'];

    /** @var AIImageSizePresets The named sizes */
    public AIImageSizePresets $presetSizes;

    /** @var string The preset used when the caller names no size */
    public string $defaultSize = 'square';

    /** @var int Free sizes: both edges a multiple of this (0 = presets only) */
    public int $sizeMultipleOf = 0;

    /** @var int Free sizes: the longest edge */
    public int $maxEdgePixels = 0;

    /** @var int Free sizes: the fewest pixels */
    public int $minPixels = 0;

    /** @var int Free sizes: the most pixels */
    public int $maxPixels = 0;

    /** @var float Free sizes: long edge / short edge at most */
    public float $maxAspectRatio = 1.0;

    /** @var string|null What the model is best at, in one line, for a caller choosing a model */
    public ?string $advice = null;

    public function __construct()
    {
        $this->presetSizes = new AIImageSizePresets();
        parent::__construct();
    }

    /**
     * The capabilities of a catalog block (`settings.imageCapabilities`); unknown keys are ignored, a missing key keeps
     * the safe default (cannot).
     *
     * @param array<string, mixed> $capabilityConfig
     */
    public static function fromArray(array $capabilityConfig): static
    {
        $aiImageModelCapabilities = new static();
        $aiImageModelCapabilities->textToImage = (bool)($capabilityConfig['textToImage'] ?? false);
        $aiImageModelCapabilities->edit = (bool)($capabilityConfig['edit'] ?? false);
        $aiImageModelCapabilities->mask = (bool)($capabilityConfig['mask'] ?? false);
        $aiImageModelCapabilities->transparentBackground = (bool)($capabilityConfig['transparentBackground'] ?? false);
        $backgroundRemoval = $capabilityConfig['backgroundRemoval'] ?? null;
        $aiImageModelCapabilities->backgroundRemoval = in_array($backgroundRemoval, self::BACKGROUND_REMOVAL_KINDS, true) ? $backgroundRemoval : null;
        $aiImageModelCapabilities->upscale = (bool)($capabilityConfig['upscale'] ?? false);
        $aiImageModelCapabilities->maxImagesPerCall = max(1, (int)($capabilityConfig['maxImagesPerCall'] ?? 1));
        $aiImageModelCapabilities->maxReferenceImages = max(0, (int)($capabilityConfig['maxReferenceImages'] ?? 0));
        $aiImageModelCapabilities->qualities = array_values(array_map('strval', (array)($capabilityConfig['qualities'] ?? [])));
        $defaultQuality = $capabilityConfig['defaultQuality'] ?? null;
        $aiImageModelCapabilities->defaultQuality = is_string($defaultQuality) && in_array($defaultQuality, $aiImageModelCapabilities->qualities, true) ? $defaultQuality : null;
        $outputFormats = array_values(array_map('strval', (array)($capabilityConfig['outputFormats'] ?? ['png'])));
        $aiImageModelCapabilities->outputFormats = $outputFormats !== [] ? $outputFormats : ['png'];
        $aiImageModelCapabilities->presetSizes = AIImageSizePresets::fromSizeMap((array)($capabilityConfig['presetSizes'] ?? []));
        $aiImageModelCapabilities->defaultSize = (string)($capabilityConfig['defaultSize'] ?? 'square');
        $aiImageModelCapabilities->sizeMultipleOf = max(0, (int)($capabilityConfig['sizeMultipleOf'] ?? 0));
        $aiImageModelCapabilities->maxEdgePixels = max(0, (int)($capabilityConfig['maxEdgePixels'] ?? 0));
        $aiImageModelCapabilities->minPixels = max(0, (int)($capabilityConfig['minPixels'] ?? 0));
        $aiImageModelCapabilities->maxPixels = max(0, (int)($capabilityConfig['maxPixels'] ?? 0));
        $aiImageModelCapabilities->maxAspectRatio = max(1.0, (float)($capabilityConfig['maxAspectRatio'] ?? 1.0));
        $advice = $capabilityConfig['advice'] ?? null;
        $aiImageModelCapabilities->advice = is_string($advice) && trim($advice) !== '' ? trim($advice) : null;
        return $aiImageModelCapabilities;
    }

    /** Whether free sizes are taken (not only the presets) */
    public function takesFreeSizes(): bool
    {
        return $this->sizeMultipleOf > 0 && $this->maxEdgePixels > 0 && $this->maxPixels > 0;
    }

    /**
     * Why the model does not take `$width` × `$height`; null when it does (a preset's size always does).
     */
    public function findSizeRefusal(int $width, int $height): ?string
    {
        foreach ($this->presetSizes->getElements() as $aiImageSizePreset) {
            if ($aiImageSizePreset->width === $width && $aiImageSizePreset->height === $height) {
                return null;
            }
        }
        if (!$this->takesFreeSizes()) {
            return sprintf('this model takes only the sizes %s', implode(', ', $this->presetSizes->describe()));
        }
        if ($width <= 0 || $height <= 0 || $width % $this->sizeMultipleOf !== 0 || $height % $this->sizeMultipleOf !== 0) {
            return sprintf('both edges must be multiples of %d pixels', $this->sizeMultipleOf);
        }
        if (max($width, $height) > $this->maxEdgePixels) {
            return sprintf('no edge may be longer than %d pixels', $this->maxEdgePixels);
        }
        $pixels = $width * $height;
        if ($pixels < $this->minPixels || $pixels > $this->maxPixels) {
            return sprintf('the image must have between %s and %s pixels', number_format($this->minPixels, 0, '.', ','), number_format($this->maxPixels, 0, '.', ','));
        }
        if (max($width, $height) / min($width, $height) > $this->maxAspectRatio + 0.0001) {
            return sprintf('the aspect ratio may be at most %s:1', rtrim(rtrim(number_format($this->maxAspectRatio, 2, '.', ''), '0'), '.'));
        }
        return null;
    }

    /**
     * The largest free size of the model with the aspect ratio of `$width` × `$height` whose longest edge is at most
     * `$targetLongEdgePixels` (an enhancement's re-render size); null when the model takes no free sizes or no size of
     * that ratio fits its rule.
     */
    public function findLargestSizeOfAspectRatio(int $width, int $height, int $targetLongEdgePixels): ?AIImageSize
    {
        if (!$this->takesFreeSizes() || $width <= 0 || $height <= 0) {
            return null;
        }
        $ratio = min($this->maxAspectRatio, max($width, $height) / min($width, $height));
        $longEdge = min($targetLongEdgePixels, $this->maxEdgePixels);
        for (; $longEdge >= $this->sizeMultipleOf; $longEdge -= $this->sizeMultipleOf) {
            $longEdgeRounded = intdiv($longEdge, $this->sizeMultipleOf) * $this->sizeMultipleOf;
            $shortEdgeRounded = max($this->sizeMultipleOf, (int)round($longEdgeRounded / $ratio / $this->sizeMultipleOf) * $this->sizeMultipleOf);
            $candidateSize = $width >= $height ? new AIImageSize($longEdgeRounded, $shortEdgeRounded) : new AIImageSize($shortEdgeRounded, $longEdgeRounded);
            if ($this->findSizeRefusal($candidateSize->width, $candidateSize->height) === null) {
                return $candidateSize;
            }
            if ($candidateSize->getPixels() < $this->minPixels) {
                return null;
            }
        }
        return null;
    }

    /** @return string[] The capability words of the model, for a tool text (`text-to-image`, `edit`, `mask` …) */
    public function describeCapabilities(): array
    {
        $words = [];
        if ($this->textToImage) {
            $words[] = 'text-to-image';
        }
        if ($this->edit) {
            $words[] = 'edit';
            $words[] = 'enhance (' . ($this->upscale ? 'true upscale' : 're-render at a larger size') . ')';
        }
        if ($this->maxReferenceImages > 0) {
            $words[] = 'reference images (up to ' . $this->maxReferenceImages . ')';
        }
        if ($this->mask) {
            $words[] = 'mask';
        }
        if ($this->transparentBackground) {
            $words[] = 'transparent background';
        }
        if ($this->backgroundRemoval !== null) {
            $words[] = 'background removal (' . $this->backgroundRemoval . ')';
        }
        return $words;
    }
}
