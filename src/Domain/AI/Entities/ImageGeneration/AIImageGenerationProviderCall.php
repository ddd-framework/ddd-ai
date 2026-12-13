<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use DDD\Domain\AI\Exceptions\AIImageGenerationProviderException;
use Throwable;

/**
 * One provider call that may still run: started by an adapter's `startGenerateImages()` / `startEditImages()`
 * ({@see \DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationProviderAdapter}) and settled by the adapter's
 * `advanceProviderCalls()` — with the result or with the provider's failure. An adapter without concurrent calls
 * settles it at the start ({@see settledWithResult()}, {@see settledWithFailure()}).
 *
 * Holds raw binary through its result, is never serialized or persisted, and is therefore not a DDD value object.
 */
class AIImageGenerationProviderCall
{
    /** @var AIImageGenerationResult|null The result, once the provider answered with images */
    protected ?AIImageGenerationResult $result = null;

    /** @var AIImageGenerationProviderException|null The failure, once the provider refused or could not be reached */
    protected ?AIImageGenerationProviderException $failure = null;

    /** @var float When the call was sent (`microtime(true)`) */
    public float $startedAt;

    /** @var float|null When it settled (`microtime(true)`) */
    public ?float $settledAt = null;

    public function __construct()
    {
        $this->startedAt = microtime(true);
    }

    /** A call that ended at its start with this result (an adapter without concurrent calls) */
    public static function settledWithResult(AIImageGenerationResult $aiImageGenerationResult): static
    {
        $providerCall = new static();
        $providerCall->settleWithResult($aiImageGenerationResult);
        return $providerCall;
    }

    /** A call that failed at its start */
    public static function settledWithFailure(AIImageGenerationProviderException $providerException): static
    {
        $providerCall = new static();
        $providerCall->settleWithFailure($providerException);
        return $providerCall;
    }

    /** Settles the call with the provider's result; a settled call stays as it is */
    public function settleWithResult(AIImageGenerationResult $aiImageGenerationResult): void
    {
        if ($this->isSettled()) {
            return;
        }
        $this->result = $aiImageGenerationResult;
        $this->settledAt = microtime(true);
    }

    /** Settles the call with a failure (any other throwable is wrapped); a settled call stays as it is */
    public function settleWithFailure(Throwable $throwable): void
    {
        if ($this->isSettled()) {
            return;
        }
        $this->failure = $throwable instanceof AIImageGenerationProviderException
            ? $throwable
            : new AIImageGenerationProviderException('The image provider call failed (' . (new \ReflectionClass($throwable))->getShortName() . ').', null, null, false, $throwable);
        $this->settledAt = microtime(true);
    }

    /** Whether the provider answered (images or a failure) */
    public function isSettled(): bool
    {
        return $this->result !== null || $this->failure !== null;
    }

    /** Whether the call settled with a failure */
    public function hasFailed(): bool
    {
        return $this->failure !== null;
    }

    /**
     * The provider's result
     *
     * @throws AIImageGenerationProviderException the provider refused or failed
     * @throws \LogicException the call has not settled yet
     */
    public function getResult(): AIImageGenerationResult
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        if ($this->result === null) {
            throw new \LogicException('The image provider call has not settled yet.');
        }
        return $this->result;
    }

    /** The failure of a failed call; null otherwise */
    public function getFailure(): ?AIImageGenerationProviderException
    {
        return $this->failure;
    }
}
