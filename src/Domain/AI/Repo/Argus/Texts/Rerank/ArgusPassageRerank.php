<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Texts\Rerank;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Prompts\AIPrompt;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Traits\ArgusAILanguageModelTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * The language-model precision stage of a search: given a query and N short passages (already retrieved, e.g. by a
 * vector or keyword search), the model returns the indices of the passages that match the query, best-first, and
 * drops the others. Retrieval gives recall, this call gives precision. Called through
 * {@see \DDD\Domain\AI\Services\Texts\Rerank\AIPassageRerankService::rerankPassageIndices()}, which caps the input,
 * caches the verdict and keeps the input order when the call fails.
 *
 * The model is gpt-oss-120b at reasoning effort `low`, named here rather than resolved from a scope: measured at the
 * size of a production call (40 passages) it was right in 47 of 48 runs with a median of 0.49 s and no call above a
 * second; without the effort it spent about 270 reasoning tokens per call (0.78 s). Naming the model keeps a later
 * change of a scope's speed pick from changing the rerank unmeasured. Routed to the fastest provider (the user waits
 * on the search) and never capped by an account's AI budget (search precision is infrastructure, not a billable
 * deliverable); the usage is still recorded.
 *
 * Prompt {@see self::AI_PROMPT_NAME} (`config/app/AI/Prompts/AI/Search/Rerank.md`), usage scope
 * {@see self::AI_USAGE_SCOPE}. The passages are labelled `c0`, `c1`, … and the answer is `{"ranking": ["c2","c0"]}`.
 */
#[ArgusLoad(
    loadEndpoint: 'POST:https://openrouter.ai/api/v1/chat/completions',
    cacheLevel: ArgusCache::CACHELEVEL_NONE,
    cacheTtl: ArgusCache::CACHELEVEL_NONE
)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::MODEL_OPENAI_GPT_OSS_120B,
    reasoningEffort: 'low',
    defaultAIPromptName: self::AI_PROMPT_NAME,
    temperature: 0.0,
    responseFormat: ArgusLanguageModel::RESPONSE_FORMAT_JSON_OBJECT,
    aiUsageScope: self::AI_USAGE_SCOPE,
    providerPrioritizationStrategy: ArgusLanguageModel::PROVIDER_PRIORITIZATION_STRATEGY_SPEED,
    enforceBudget: false,
)]
class ArgusPassageRerank extends ValueObject
{
    use ArgusTrait, ArgusAILanguageModelTrait;

    /** @var string The prompt of the rerank: the instruction alone, the same for every call */
    public const string AI_PROMPT_NAME = 'AI.Search.Rerank';

    /** @var string The usage scope the rerank's costs are recorded under */
    public const string AI_USAGE_SCOPE = 'AI.SEARCH.RERANK.RELEVANCE';

    /** @var string The search query the passages are ranked against */
    public string $query = '';

    /** @var string[] The passage texts, index-aligned with the caller's list (the model answers with their labels) */
    public array $passageTexts = [];

    /** @var Account|null The account the AI costs of this call are attributed to */
    public ?Account $budgetAccount = null;

    /** @var Entity|null The entity within the account the AI costs of this call are billed to (wins over the account) */
    public ?Entity $billingEntity = null;

    /** @var int[] The passage indices the model judged relevant, best-first (set by {@see applyLoadResult()}) */
    public array $rankedIndices = [];

    /**
     * @var bool True once the model returned a parseable ranking, also an empty one ("none of the passages is
     * relevant"); false after a failed or unparseable call. A caller honours {@see $rankedIndices} only when true.
     */
    public bool $reranked = false;

    public function getAIPromptWithParametersApplied(): AIPrompt
    {
        if ($this->billingEntity) {
            $this->billAICostsTo(entityWithinAccount: $this->billingEntity);
        } elseif ($this->budgetAccount) {
            $this->billAICostsTo(account: $this->budgetAccount);
        }
        // the query and the passages travel once, in the user message
        return $this->getAIPrompt();
    }

    public function getUserContent(): string|array
    {
        return 'QUERY: ' . $this->query . "\n\nCANDIDATES:\n" . $this->renderLabelledPassages();
    }

    /**
     * The passages, one per line, each behind its label `[c<index>]`. A non-numeric label keeps a cheap model from
     * fusing single- and double-digit indices into one number in its JSON answer (it once answered [2013] for the
     * order 2, 0, 1, 3).
     */
    protected function renderLabelledPassages(): string
    {
        $renderedLines = '';
        foreach ($this->passageTexts as $passageIndex => $passageText) {
            $renderedLines .= '[c' . $passageIndex . '] ' . trim((string)$passageText) . "\n";
        }
        return $renderedLines === '' ? '(none)' : $renderedLines;
    }

    protected function applyLoadResult(string $resultText): void
    {
        if (trim($resultText) === '') {
            return;
        }
        $answerWithoutCodeFence = (string)preg_replace(['/^```[a-zA-Z]*\s*/', '/\s*```$/'], '', trim($resultText));
        $decodedAnswer = json_decode($answerWithoutCodeFence, true);
        $ranking = is_array($decodedAnswer) ? ($decodedAnswer['ranking'] ?? null) : null;
        if (!is_array($ranking)) {
            return;
        }
        // a parseable ranking is a verdict, an empty one included
        $this->reranked = true;
        $rankedIndices = [];
        foreach ($ranking as $rankLabel) {
            if (!is_scalar($rankLabel)) {
                continue;
            }
            // "c2" → 2; a bare integer parses too; a fused "c2013" becomes one out-of-range index the caller drops
            $indexDigits = preg_replace('/\D+/', '', (string)$rankLabel);
            if ($indexDigits !== '' && $indexDigits !== null) {
                $rankedIndices[] = (int)$indexDigits;
            }
        }
        $this->rankedIndices = $rankedIndices;
    }
}
