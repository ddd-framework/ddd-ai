<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * The images of one call, in the provider's order.
 *
 * Holds raw binary through its elements, is never serialized or persisted, and is therefore not a DDD object set.
 *
 * @implements IteratorAggregate<int, AIGeneratedImage>
 */
class AIGeneratedImages implements IteratorAggregate, Countable
{
    /** @var AIGeneratedImage[] */
    protected array $aiGeneratedImages = [];

    public function add(AIGeneratedImage $aiGeneratedImage): void
    {
        $this->aiGeneratedImages[] = $aiGeneratedImage;
    }

    /** @return AIGeneratedImage[] */
    public function getElements(): array
    {
        return $this->aiGeneratedImages;
    }

    public function count(): int
    {
        return count($this->aiGeneratedImages);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->aiGeneratedImages);
    }
}
