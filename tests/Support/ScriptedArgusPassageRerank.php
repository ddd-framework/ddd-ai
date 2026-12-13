<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Support;

use DDD\Domain\AI\Repo\Argus\Texts\Rerank\ArgusPassageRerank;
use RuntimeException;

/** A passage rerank that answers with a scripted model text instead of calling a provider */
class ScriptedArgusPassageRerank extends ArgusPassageRerank
{
    /** @var string|null The model text the load applies; null = the call throws */
    public ?string $scriptedModelText = null;

    public function argusLoad(
        bool $useArgusEntityCache = true,
        bool $useApiACallCache = true,
        bool $displayCall = false,
        bool $displayResponse = false,
        bool $autoloadCurrentObject = true,
        ?int $apiCallCacheLifetime = null
    ): void {
        if ($this->scriptedModelText === null) {
            throw new RuntimeException('The provider is not reachable');
        }
        $this->applyLoadResult($this->scriptedModelText);
    }
}
