<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An image provider did not deliver: it refused the request (its content policy, a parameter), failed, or could not be
 * reached. The message is short and safe to show to a caller (an agent's tool reads it): what the provider said, no
 * key, no URL. A plain RuntimeException; a tool turns it into its own refusal text.
 */
class AIImageGenerationProviderException extends RuntimeException
{
    /** @var int|null The provider's HTTP status; null = not reached */
    public ?int $providerStatus = null;

    /** @var string|null The provider's error code (`moderation_blocked`, `invalid_value` …) */
    public ?string $providerErrorCode = null;

    /** @var bool The provider refused the content (its safety system), not the form of the request */
    public bool $isContentPolicyRefusal = false;

    public function __construct(
        string $message,
        ?int $providerStatus = null,
        ?string $providerErrorCode = null,
        bool $isContentPolicyRefusal = false,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->providerStatus = $providerStatus;
        $this->providerErrorCode = $providerErrorCode;
        $this->isContentPolicyRefusal = $isContentPolicyRefusal;
    }
}
