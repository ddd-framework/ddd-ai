<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * The input pictures of one image call, in the order the caller named them (the first is the image an edit changes).
 *
 * Holds raw binary through its elements, is never serialized or persisted, and is therefore not a DDD object set.
 *
 * @implements IteratorAggregate<int, AIImageInput>
 */
class AIImageInputs implements IteratorAggregate, Countable
{
    /** @var AIImageInput[] */
    protected array $aiImageInputs = [];

    public function add(AIImageInput $aiImageInput): void
    {
        $this->aiImageInputs[] = $aiImageInput;
    }

    /** @return AIImageInput[] */
    public function getElements(): array
    {
        return $this->aiImageInputs;
    }

    public function first(): ?AIImageInput
    {
        return $this->aiImageInputs[0] ?? null;
    }

    /** @return string[] The source references of the inputs that name one */
    public function getSourceReferences(): array
    {
        $sourceReferences = [];
        foreach ($this->aiImageInputs as $aiImageInput) {
            if ($aiImageInput->sourceReference !== null && $aiImageInput->sourceReference !== '') {
                $sourceReferences[] = $aiImageInput->sourceReference;
            }
        }
        return $sourceReferences;
    }

    public function count(): int
    {
        return count($this->aiImageInputs);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->aiImageInputs);
    }
}
