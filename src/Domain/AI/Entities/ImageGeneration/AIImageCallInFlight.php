<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use DDD\Domain\AI\Entities\ModelCalls\AIModelCall;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationProviderAdapter;
use DDD\Domain\Common\Entities\Money\MoneyAmount;

/**
 * An image call that {@see \DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService::startImageCall()} checked,
 * passed through the gates and sent: what its completion needs (the offer's model, the sent size and quality, the
 * estimate, the ledger's call) and the provider call that may still run. Completed once by
 * {@see \DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService::completeImageCall()}, which books the cost.
 *
 * Holds raw binary through its request and result, is never serialized or persisted, and is therefore not a DDD
 * value object.
 */
class AIImageCallInFlight
{
    /** @var AIImageGenerationRequest The request as sent (its prompt composed) */
    public AIImageGenerationRequest $request;

    /** @var AIImageModelOffer The offer that runs it */
    public AIImageModelOffer $aiImageModelOffer;

    /** @var AIModel The model */
    public AIModel $aiModel;

    /** @var AIImageGenerationProviderAdapter The provider's adapter, which advances the call */
    public AIImageGenerationProviderAdapter $providerAdapter;

    /** @var string The size sent */
    public string $size = '';

    /** @var string|null The quality sent */
    public ?string $quality = null;

    /** @var MoneyAmount|null The catalog's estimate (the budget gate's figure, the booked cost without tokens) */
    public ?MoneyAmount $estimatedCosts = null;

    /** @var AIModelCall The ledger's call (who pays, for which record) */
    public AIModelCall $aiModelCall;

    /** @var AIImageGenerationProviderCall The provider call */
    public AIImageGenerationProviderCall $providerCall;

    /** @var bool Whether the cost was booked (the completion books once) */
    public bool $isCompleted = false;

    /** Whether the provider answered (images or a failure) */
    public function isSettled(): bool
    {
        return $this->providerCall->isSettled();
    }
}
