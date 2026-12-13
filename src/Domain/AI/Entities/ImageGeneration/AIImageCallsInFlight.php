<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Image calls that run at once ({@see AIImageCallInFlight}), each kept once (by object), in the order they were added.
 *
 * Holds raw binary through its elements, is never serialized or persisted, and is therefore not a DDD object set.
 *
 * @implements IteratorAggregate<int, AIImageCallInFlight>
 */
class AIImageCallsInFlight implements IteratorAggregate, Countable
{
    /** @var array<int, AIImageCallInFlight> by object id; internal state, never serialized or returned as an array of keys */
    protected array $aiImageCallsInFlight = [];

    public function add(AIImageCallInFlight $aiImageCallInFlight): void
    {
        $this->aiImageCallsInFlight[spl_object_id($aiImageCallInFlight)] = $aiImageCallInFlight;
    }

    public function remove(AIImageCallInFlight $aiImageCallInFlight): void
    {
        unset($this->aiImageCallsInFlight[spl_object_id($aiImageCallInFlight)]);
    }

    public function contains(AIImageCallInFlight $aiImageCallInFlight): bool
    {
        return isset($this->aiImageCallsInFlight[spl_object_id($aiImageCallInFlight)]);
    }

    /** @return AIImageCallInFlight[] */
    public function getElements(): array
    {
        return array_values($this->aiImageCallsInFlight);
    }

    /** The calls whose provider answered */
    public function getSettled(): static
    {
        $settledCalls = new static();
        foreach ($this->aiImageCallsInFlight as $aiImageCallInFlight) {
            if ($aiImageCallInFlight->isSettled()) {
                $settledCalls->add($aiImageCallInFlight);
            }
        }
        return $settledCalls;
    }

    /** How many calls still wait for the provider */
    public function countUnsettled(): int
    {
        return count($this->aiImageCallsInFlight) - $this->getSettled()->count();
    }

    public function count(): int
    {
        return count($this->aiImageCallsInFlight);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->getElements());
    }
}
