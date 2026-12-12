<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

/**
 * One image call as a caller states it: what to do ({@see AIImageOperation}), the prompt or instructions, how many
 * images, size (a preset name of the model, `auto` or `WIDTHxHEIGHT`), quality, a transparent background, the output
 * format, the model (null = the default of the configured providers), the input pictures and an optional mask.
 * {@see \DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService} checks it against the model's capabilities
 * before anything is paid.
 *
 * Holds raw binary through its inputs, is never serialized or persisted, and is therefore not a DDD value object.
 */
class AIImageGenerationRequest
{
    /** @var string {@see AIImageOperation::ALL} */
    public string $operation = AIImageOperation::GENERATE;

    /** @var string The prompt (GENERATE) or the instructions (the changing operations); the platform's own words for ENHANCE and REMOVE_BACKGROUND are added by the service */
    public string $prompt = '';

    /** @var int Images to make (1 … the model's maximum) */
    public int $numberOfImages = 1;

    /** @var string|null A preset of the model (`square`, `landscape` …), `auto` or `WIDTHxHEIGHT`; null = the model's default (a changing operation: the input's aspect ratio) */
    public ?string $size = null;

    /** @var string|null A quality of the model; null = its default */
    public ?string $quality = null;

    /** @var bool A transparent background (PNG or WebP) */
    public bool $transparentBackground = false;

    /** @var string|null `png`, `jpeg` or `webp`; null = PNG (a transparent background needs PNG or WebP) */
    public ?string $outputFormat = null;

    /** @var string|null The catalog name of the model (`OPENAI.GPT_IMAGE_2_6_SUNBURST`); null = the default */
    public ?string $modelName = null;

    /** @var AIImageInputs Reference images (GENERATE) or the images to change (the first is the one changed) */
    public AIImageInputs $inputImages;

    /** @var AIImageInput|null A PNG with alpha the size of the first input image: transparent = the region to change */
    public ?AIImageInput $mask = null;

    /** @var int|null ENHANCE: the longest edge of the result (a re-render at a larger size, or the upscale's target) */
    public ?int $targetLongEdgePixels = null;

    /** @var string|null A stable id of the person who asked (hashed), sent to providers that use one for abuse detection */
    public ?string $safetyIdentifier = null;

    public function __construct()
    {
        $this->inputImages = new AIImageInputs();
    }
}
