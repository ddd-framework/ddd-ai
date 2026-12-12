<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

/**
 * One input picture of an image call: a reference that guides a new image, the image an edit changes, or a mask
 * (a PNG with alpha). The bytes are a raster picture the caller decoded and re-encoded already (no metadata, upright).
 *
 * Holds raw binary, is never serialized or persisted, and is therefore not a DDD value object.
 */
class AIImageInput
{
    /** @var string The picture's bytes */
    public string $bytes = '';

    /** @var string Its type (`image/png`, `image/jpeg`, `image/webp`) */
    public string $contentType = 'image/png';

    /** @var string A file name for the provider's form upload */
    public string $fileName = 'image.png';

    /** @var string|null Where the picture came from (`drive/812`, `media/901`), named in the result's metadata */
    public ?string $sourceReference = null;

    /** @var int|null Width in pixels, when measured */
    public ?int $width = null;

    /** @var int|null Height in pixels, when measured */
    public ?int $height = null;

    public static function fromBytes(string $bytes, string $contentType, string $fileName, ?string $sourceReference = null, ?int $width = null, ?int $height = null): static
    {
        $aiImageInput = new static();
        $aiImageInput->bytes = $bytes;
        $aiImageInput->contentType = $contentType;
        $aiImageInput->fileName = $fileName;
        $aiImageInput->sourceReference = $sourceReference;
        $aiImageInput->width = $width;
        $aiImageInput->height = $height;
        return $aiImageInput;
    }
}
