<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

/**
 * One image a provider delivered: its bytes as the provider sent them (its own provenance, e.g. a C2PA manifest,
 * untouched), type and measured size.
 *
 * Holds raw binary, is never serialized or persisted, and is therefore not a DDD value object.
 */
class AIGeneratedImage
{
    /** @var string The image's bytes */
    public string $bytes = '';

    /** @var string Its type, measured from the bytes */
    public string $contentType = 'image/png';

    /** @var int|null Width in pixels */
    public ?int $width = null;

    /** @var int|null Height in pixels */
    public ?int $height = null;

    /** @var string|null The prompt as the provider rewrote it, when it says */
    public ?string $revisedPrompt = null;

    /** The extension of the type (`png`, `jpg`, `webp`) */
    public function getFileExtension(): string
    {
        return match ($this->contentType) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'png',
        };
    }
}
