<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Attributes;

class ArgusOpenAIReasoningEffort
{
    public const string NONE    = 'none';
    public const string MINIMAL = 'minimal';
    public const string LOW     = 'low';
    public const string MEDIUM  = 'medium';
    public const string HIGH    = 'high';
    public const string XHIGH   = 'xhigh';

    /** @var string[] Every effort a request may carry (the `reasoningEffort` choices of {@see ArgusLanguageModel}) */
    public const array ALL = [
        self::NONE,
        self::MINIMAL,
        self::LOW,
        self::MEDIUM,
        self::HIGH,
        self::XHIGH,
    ];

    /** Whether a value is one of {@see self::ALL} (exact, lower case) */
    public static function isKnownReasoningEffort(mixed $reasoningEffort): bool
    {
        return is_string($reasoningEffort) && in_array($reasoningEffort, self::ALL, true);
    }
}
