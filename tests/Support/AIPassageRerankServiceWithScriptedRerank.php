<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Support;

use DDD\Domain\AI\Repo\Argus\Texts\Rerank\ArgusPassageRerank;
use DDD\Domain\AI\Services\Texts\Rerank\AIPassageRerankService;

/** The passage rerank service with a scripted model answer; records what each call was sent */
class AIPassageRerankServiceWithScriptedRerank extends AIPassageRerankService
{
    /** @var string|null The model text of every call; null = the call throws */
    public ?string $scriptedModelText = null;

    /** @var ScriptedArgusPassageRerank[] The ops created, one per model call */
    public array $createdPassageReranks = [];

    protected function createPassageRerank(): ArgusPassageRerank
    {
        $scriptedPassageRerank = new ScriptedArgusPassageRerank();
        $scriptedPassageRerank->scriptedModelText = $this->scriptedModelText;
        $this->createdPassageReranks[] = $scriptedPassageRerank;
        return $scriptedPassageRerank;
    }
}
