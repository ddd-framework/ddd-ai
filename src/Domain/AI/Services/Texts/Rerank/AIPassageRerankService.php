<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Texts\Rerank;

use DDD\Domain\AI\Repo\Argus\Texts\Rerank\ArgusPassageRerank;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * Generic passage rerank: the language-model precision stage after a retrieval (vector, keyword, recency). Given a
 * query and the passage texts, it returns the indices of the passages the model judges relevant, best-first, through
 * {@see ArgusPassageRerank}.
 *
 * - At most {@see MAX_RERANK_CANDIDATES} passages are sent (the head of the list: pass them best-first), each cut to
 *   {@see RERANK_PASSAGE_CHARACTERS} characters (window the text around the query hit before, if it is long).
 * - A parseable verdict is honoured exactly: the passages it leaves out are dropped, an empty verdict returns no index.
 *   Out-of-range and repeated indices of the answer are ignored.
 * - A failed or unparseable call returns every sent index in input order, so a broken rerank never empties a search.
 * - A verdict is cached for {@see RERANK_VERDICT_CACHE_TTL_SECONDS} under a hash of the query and the sent texts; a
 *   failure is not cached.
 */
class AIPassageRerankService extends Service
{
    /** @var int At most this many passages are sent to the model; the rest of the list is left out */
    public const int MAX_RERANK_CANDIDATES = 40;

    /** @var int Each passage is cut to this many characters before it is sent */
    public const int RERANK_PASSAGE_CHARACTERS = 400;

    /** @var int How long a verdict is reused for the same query over the same passage texts */
    public const int RERANK_VERDICT_CACHE_TTL_SECONDS = 600;

    /** @var string The key prefix of the cached verdicts (the rest is a hash of the query and the passage texts) */
    public const string RERANK_VERDICT_CACHE_KEY_PREFIX = 'ai.passageRerankVerdict.';

    /**
     * The indices of the passages relevant to the query, best-first.
     *
     * @param string $query The search query
     * @param string[] $passageTexts The passages, index-aligned with the caller's list, best-first
     * @param Account|null $budgetAccount The account the AI costs are attributed to
     * @param Entity|null $billingEntity The entity within the account the AI costs are billed to (wins over the account)
     * @return int[] Indices into $passageTexts, best-first: only the relevant ones on a verdict; every index
     *     0..min(n, MAX_RERANK_CANDIDATES)-1 in input order when the call fails or n ≤ 1
     */
    public function rerankPassageIndices(
        string $query,
        array $passageTexts,
        ?Account $budgetAccount = null,
        ?Entity $billingEntity = null
    ): array {
        $sentPassageTexts = $this->buildSentPassageTexts($passageTexts);
        $passageCount = count($sentPassageTexts);
        if ($passageCount <= 1) {
            return array_keys($sentPassageTexts);
        }
        $cachedVerdict = $this->findCachedRerankVerdict($query, $sentPassageTexts);
        if ($cachedVerdict !== null) {
            return $cachedVerdict;
        }
        try {
            $passageRerank = $this->createPassageRerank();
            $passageRerank->query = $query;
            $passageRerank->passageTexts = $sentPassageTexts;
            $passageRerank->budgetAccount = $budgetAccount;
            $passageRerank->billingEntity = $billingEntity;
            $passageRerank->argusLoad(useArgusEntityCache: false, useApiACallCache: false);
            if (!$passageRerank->reranked) {
                return range(0, $passageCount - 1);
            }
            $verdict = $this->buildVerdictFromRankedIndices($passageRerank->rankedIndices, $passageCount);
            $this->storeRerankVerdict($query, $sentPassageTexts, $verdict);
            return $verdict;
        } catch (Throwable) {
            return range(0, $passageCount - 1);
        }
    }

    /**
     * The texts sent to the model: the first {@see MAX_RERANK_CANDIDATES}, each cut to
     * {@see RERANK_PASSAGE_CHARACTERS} characters.
     *
     * @param string[] $passageTexts
     * @return string[]
     */
    protected function buildSentPassageTexts(array $passageTexts): array
    {
        return array_map(
            static fn (mixed $passageText): string => mb_substr((string)$passageText, 0, static::RERANK_PASSAGE_CHARACTERS),
            array_slice(array_values($passageTexts), 0, static::MAX_RERANK_CANDIDATES)
        );
    }

    /** The Argus op of one rerank call (a test or a subclass may hand another one) */
    protected function createPassageRerank(): ArgusPassageRerank
    {
        return ArgusPassageRerank::newInstance();
    }

    /**
     * The model's indices, best-first, without out-of-range and repeated ones.
     *
     * @param int[] $rankedIndices
     * @return int[]
     */
    protected function buildVerdictFromRankedIndices(array $rankedIndices, int $passageCount): array
    {
        $verdict = [];
        $takenIndices = [];
        foreach ($rankedIndices as $passageIndex) {
            if (is_int($passageIndex) && $passageIndex >= 0 && $passageIndex < $passageCount && !isset($takenIndices[$passageIndex])) {
                $verdict[] = $passageIndex;
                $takenIndices[$passageIndex] = true;
            }
        }
        return $verdict;
    }

    /**
     * The verdict stored for the same query over the same passage texts within
     * {@see RERANK_VERDICT_CACHE_TTL_SECONDS}; null when none is stored, it does not fit the texts or the cache is not
     * reachable.
     *
     * @param string[] $sentPassageTexts
     * @return int[]|null
     */
    protected function findCachedRerankVerdict(string $query, array $sentPassageTexts): ?array
    {
        try {
            $cachedVerdict = $this->getRerankVerdictCache()->get($this->buildRerankVerdictCacheKey($query, $sentPassageTexts));
        } catch (Throwable) {
            return null;
        }
        if (!is_array($cachedVerdict)) {
            return null;
        }
        $passageCount = count($sentPassageTexts);
        $verdict = [];
        foreach ($cachedVerdict as $passageIndex) {
            if (!is_int($passageIndex) || $passageIndex < 0 || $passageIndex >= $passageCount) {
                return null;
            }
            $verdict[] = $passageIndex;
        }
        return $verdict;
    }

    /**
     * Stores a verdict for {@see findCachedRerankVerdict()}; a cache that is not reachable stores nothing.
     *
     * @param string[] $sentPassageTexts
     * @param int[] $verdict
     */
    protected function storeRerankVerdict(string $query, array $sentPassageTexts, array $verdict): void
    {
        try {
            $this->getRerankVerdictCache()->set(
                $this->buildRerankVerdictCacheKey($query, $sentPassageTexts),
                $verdict,
                static::RERANK_VERDICT_CACHE_TTL_SECONDS
            );
        } catch (Throwable) {
            // no cache: the rerank works, a repeated search asks the model again
        }
    }

    /** @param string[] $sentPassageTexts */
    protected function buildRerankVerdictCacheKey(string $query, array $sentPassageTexts): string
    {
        return static::RERANK_VERDICT_CACHE_KEY_PREFIX . hash(
            'sha256',
            (string)json_encode([trim($query), array_values($sentPassageTexts)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
        );
    }

    protected function getRerankVerdictCache(): Cache
    {
        return Cache::instance();
    }
}
