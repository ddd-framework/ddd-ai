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
use DDD\Infrastructure\Services\DDDService;
use Throwable;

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
 *
 * An answer that yields no ranking keeps the input order and is logged as a warning
 * ({@see self::UNRANKED_ANSWER_LOG_MESSAGE}) with its reason (`cut`, `unparseable`, `empty`), the finish reasons, the
 * provider, the model, the token counts, the candidate count and the start of the answer.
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

    /** @var string The message of the warning logged for an answer that yields no ranking */
    public const string UNRANKED_ANSWER_LOG_MESSAGE = '[ArgusPassageRerank] The model answer yields no ranking; the passages keep their input order';

    /** @var string Reason: the answer is JSON that ends before its last bracket or string is closed (a cut answer) */
    public const string UNRANKED_ANSWER_REASON_CUT = 'cut';

    /** @var string Reason: the answer is complete but no JSON object with a `ranking` list */
    public const string UNRANKED_ANSWER_REASON_UNPARSEABLE = 'unparseable';

    /** @var string Reason: the answer is blank */
    public const string UNRANKED_ANSWER_REASON_EMPTY = 'empty';

    /** @var int How many characters of the answer the warning carries */
    public const int UNRANKED_ANSWER_LOGGED_CHARACTERS = 200;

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
            $this->logUnrankedAnswer(self::UNRANKED_ANSWER_REASON_EMPTY, $resultText);
            return;
        }
        $answerWithoutCodeFence = (string)preg_replace(['/^```[a-zA-Z]*\s*/', '/\s*```$/'], '', trim($resultText));
        $decodedAnswer = json_decode($answerWithoutCodeFence, true);
        $ranking = is_array($decodedAnswer) ? ($decodedAnswer['ranking'] ?? null) : null;
        if (!is_array($ranking)) {
            $this->logUnrankedAnswer(
                $this->isCutJsonAnswer($answerWithoutCodeFence)
                    ? self::UNRANKED_ANSWER_REASON_CUT
                    : self::UNRANKED_ANSWER_REASON_UNPARSEABLE,
                $resultText
            );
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

    /**
     * Whether the answer is JSON that stops before it is closed: it starts with `{` or `[` and ends inside a string or
     * with a bracket still open. Some provider endpoints drop the last token of a JSON answer and still report
     * `finish_reason` "stop" (`{"ranking":["c0"]` without `}`).
     */
    protected function isCutJsonAnswer(string $answer): bool
    {
        $answer = trim($answer);
        if ($answer === '' || ($answer[0] !== '{' && $answer[0] !== '[')) {
            return false;
        }
        $openBracketCount = 0;
        $isInsideString = false;
        $isEscaped = false;
        $answerLength = strlen($answer);
        for ($characterPosition = 0; $characterPosition < $answerLength; $characterPosition++) {
            $character = $answer[$characterPosition];
            if ($isInsideString) {
                if ($isEscaped) {
                    $isEscaped = false;
                } elseif ($character === '\\') {
                    $isEscaped = true;
                } elseif ($character === '"') {
                    $isInsideString = false;
                }
                continue;
            }
            if ($character === '"') {
                $isInsideString = true;
            } elseif ($character === '{' || $character === '[') {
                $openBracketCount++;
            } elseif ($character === '}' || $character === ']') {
                $openBracketCount--;
            }
        }
        return $isInsideString || $openBracketCount > 0;
    }

    /**
     * Logs an answer that yields no ranking (the caller keeps the input order). Diagnostic only: a failure here never
     * changes the fallback.
     *
     * @param string $reason One of the `UNRANKED_ANSWER_REASON_*` constants
     */
    protected function logUnrankedAnswer(string $reason, string $resultText): void
    {
        try {
            $this->writeUnrankedAnswerWarning(
                self::UNRANKED_ANSWER_LOG_MESSAGE,
                $this->buildUnrankedAnswerLogContext($reason, $resultText)
            );
        } catch (Throwable) {
            // diagnostics never interrupt the fallback
        }
    }

    /**
     * The log context of an answer without a ranking: the reason, finish reason and native finish reason, provider and
     * model of the answer (null when the response does not name them), the token counts of the call, the candidate
     * count and the first {@see self::UNRANKED_ANSWER_LOGGED_CHARACTERS} characters of the answer.
     *
     * @return array<string, mixed>
     */
    protected function buildUnrankedAnswerLogContext(string $reason, string $resultText): array
    {
        try {
            $responseObject = $this->lastRawResponse !== null ? $this->unwrapAIModelResponse($this->lastRawResponse) : null;
        } catch (Throwable) {
            $responseObject = null;
        }
        $responseObject = is_object($responseObject) ? $responseObject : null;
        $firstChoice = $responseObject?->choices[0] ?? null;
        $firstChoice = is_object($firstChoice) ? $firstChoice : null;
        $readScalarText = static fn (mixed $value): ?string => is_scalar($value) ? (string)$value : null;
        $reasoningTokens = $responseObject?->usage->completion_tokens_details->reasoning_tokens ?? null;
        try {
            $catalogModelName = $this->getAIModel()?->name;
        } catch (Throwable) {
            $catalogModelName = null;
        }

        return [
            'reason' => $reason,
            'finishReason' => $readScalarText($firstChoice?->finish_reason ?? null),
            'nativeFinishReason' => $readScalarText($firstChoice?->native_finish_reason ?? null),
            'provider' => $readScalarText($responseObject?->provider ?? null),
            'model' => $readScalarText($responseObject?->model ?? null) ?? $catalogModelName,
            'inputTokens' => $this->getLastInputTokens(),
            'outputTokens' => $this->getLastOutputTokens(),
            'reasoningTokens' => is_numeric($reasoningTokens) ? (int)$reasoningTokens : null,
            'candidateCount' => count($this->passageTexts),
            'answerStart' => mb_substr($resultText, 0, self::UNRANKED_ANSWER_LOGGED_CHARACTERS),
        ];
    }

    /**
     * Writes the warning of an answer without a ranking; a seam of its own so a test or a subclass can capture it.
     *
     * @param array<string, mixed> $context
     */
    protected function writeUnrankedAnswerWarning(string $message, array $context): void
    {
        DDDService::instance()->getLogger()->warning($message, $context);
    }
}
