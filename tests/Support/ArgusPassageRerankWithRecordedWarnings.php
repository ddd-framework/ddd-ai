<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Support;

use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Texts\Rerank\ArgusPassageRerank;
use DDD\Domain\Base\Repo\Argus\ArgusSettings;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Infrastructure\Reflection\ReflectionClass;

/**
 * The passage rerank with its request body readable and its warnings recorded instead of logged. Class attributes are
 * not inherited, so it reads #[ArgusLoad] and #[ArgusLanguageModel] of {@see ArgusPassageRerank}.
 */
class ArgusPassageRerankWithRecordedWarnings extends ArgusPassageRerank
{
    /** @var string[] The messages of the warnings written, in order */
    public array $recordedWarningMessages = [];

    /** @var array<int, array<string, mixed>> The log contexts of the warnings written, in order */
    public array $recordedWarningContexts = [];

    /** @return array<string, mixed>|null The request the op would send */
    public function buildLoadPayload(): ?array
    {
        return $this->getLoadPayload();
    }

    /** Sends through another endpoint than the class declares (a gateway endpoint needs no OpenRouter key in tests) */
    public function useLoadEndpoint(string $loadEndpoint): static
    {
        $this->getArgusSettings()->argusLoad->loadEndpoint = $loadEndpoint;
        return $this;
    }

    public function getArgusLanguageModelInstance(): ?ArgusLanguageModel
    {
        $this->argusLanguageModel ??= ReflectionClass::instance(ArgusPassageRerank::class)
            ->getAttributeInstance(ArgusLanguageModel::class);
        return $this->argusLanguageModel;
    }

    public function getArgusSettings(): ArgusSettings
    {
        if (!($this->argusSettings ?? null)) {
            $this->argusSettings = new ArgusSettings(
                clone ReflectionClass::instance(ArgusPassageRerank::class)->getAttributeInstance(ArgusLoad::class)
            );
        }
        return $this->argusSettings;
    }

    protected function writeUnrankedAnswerWarning(string $message, array $context): void
    {
        $this->recordedWarningMessages[] = $message;
        $this->recordedWarningContexts[] = $context;
    }
}
