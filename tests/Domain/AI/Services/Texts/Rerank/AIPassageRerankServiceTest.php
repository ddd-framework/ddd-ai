<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Services\Texts\Rerank;

use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Texts\Rerank\ArgusPassageRerank;
use DDD\Domain\AI\Services\AIPromptsService;
use DDD\Domain\AI\Services\Texts\Rerank\AIPassageRerankService;
use DDD\Infrastructure\Reflection\ReflectionClass;
use DDD\Tests\AI\Support\AIPassageRerankServiceWithScriptedRerank;
use DDD\Tests\AI\Support\InMemoryTestCache;
use PHPUnit\Framework\TestCase;

/**
 * The generic passage rerank: the input is capped and cut, a parseable verdict is honoured exactly (drops included,
 * out-of-range and repeated indices ignored), a failed call keeps the input order, a verdict is reused from the cache.
 */
class AIPassageRerankServiceTest extends TestCase
{
    protected function setUp(): void
    {
        InMemoryTestCache::installForArgusCacheGroups();
    }

    public function testAtMostFortyPassagesAreSentEachCutToFourHundredCharacters(): void
    {
        $passageRerankService = new AIPassageRerankServiceWithScriptedRerank();
        $passageRerankService->scriptedModelText = '{"ranking":["c41","c39","c0"]}';
        $passageTexts = [];
        for ($passageIndex = 0; $passageIndex < 45; $passageIndex++) {
            $passageTexts[] = str_repeat('ä', 500) . $passageIndex;
        }

        $rankedIndices = $passageRerankService->rerankPassageIndices('bicycle', $passageTexts);

        $sentPassageTexts = $passageRerankService->createdPassageReranks[0]->passageTexts;
        self::assertCount(AIPassageRerankService::MAX_RERANK_CANDIDATES, $sentPassageTexts);
        self::assertSame(AIPassageRerankService::RERANK_PASSAGE_CHARACTERS, mb_strlen($sentPassageTexts[0]));
        self::assertSame([39, 0], $rankedIndices, 'index 41 lies beyond the sent passages');
    }

    public function testAFailedCallKeepsTheInputOrderOfTheSentPassages(): void
    {
        $passageRerankService = new AIPassageRerankServiceWithScriptedRerank();
        $passageRerankService->scriptedModelText = null;

        self::assertSame(range(0, 39), $passageRerankService->rerankPassageIndices('bicycle', array_fill(0, 50, 'text')));
    }

    public function testAnUnparseableAnswerKeepsTheInputOrderAndIsNotCached(): void
    {
        $passageRerankService = new AIPassageRerankServiceWithScriptedRerank();
        $passageRerankService->scriptedModelText = 'I think c1 fits best';

        self::assertSame([0, 1, 2], $passageRerankService->rerankPassageIndices('bicycle', ['a', 'b', 'c']));
        self::assertSame([0, 1, 2], $passageRerankService->rerankPassageIndices('bicycle', ['a', 'b', 'c']));
        self::assertCount(2, $passageRerankService->createdPassageReranks);
    }

    public function testAVerdictIsHonouredExactlyWithDropsAndWithoutOutOfRangeOrRepeatedIndices(): void
    {
        $passageRerankService = new AIPassageRerankServiceWithScriptedRerank();
        $passageRerankService->scriptedModelText = "```json\n{\"ranking\":[\"c2\",\"c9\",\"c2\",\"c0\",3]}\n```";

        self::assertSame([2, 0, 3], $passageRerankService->rerankPassageIndices('bicycle', ['a', 'b', 'c', 'd', 'e']));
    }

    public function testAnEmptyVerdictReturnsNoIndex(): void
    {
        $passageRerankService = new AIPassageRerankServiceWithScriptedRerank();
        $passageRerankService->scriptedModelText = '{"ranking":[]}';

        self::assertSame([], $passageRerankService->rerankPassageIndices('bicycle', ['a', 'b']));
    }

    public function testOneOrNoPassageIsReturnedWithoutAModelCall(): void
    {
        $passageRerankService = new AIPassageRerankServiceWithScriptedRerank();

        self::assertSame([0], $passageRerankService->rerankPassageIndices('bicycle', ['a']));
        self::assertSame([], $passageRerankService->rerankPassageIndices('bicycle', []));
        self::assertSame([], $passageRerankService->createdPassageReranks);
    }

    public function testASecondCallWithTheSameQueryAndPassagesUsesTheCachedVerdict(): void
    {
        $passageRerankService = new AIPassageRerankServiceWithScriptedRerank();
        $passageRerankService->scriptedModelText = '{"ranking":["c1"]}';

        self::assertSame([1], $passageRerankService->rerankPassageIndices('bicycle', ['a', 'b']));
        $passageRerankService->scriptedModelText = '{"ranking":["c0"]}';
        self::assertSame([1], $passageRerankService->rerankPassageIndices(' bicycle ', ['a', 'b']));
        self::assertCount(1, $passageRerankService->createdPassageReranks);

        self::assertSame([0], $passageRerankService->rerankPassageIndices('bicycle', ['b', 'a']), 'other texts are another key');
        self::assertCount(2, $passageRerankService->createdPassageReranks);
    }

    public function testTheOpLabelsThePassagesAndCarriesTheMeasuredModelSettings(): void
    {
        $passageRerank = new ArgusPassageRerank();
        $passageRerank->query = 'bicycle';
        $passageRerank->passageTexts = [' first ', 'second'];

        self::assertSame("QUERY: bicycle\n\nCANDIDATES:\n[c0] first\n[c1] second\n", $passageRerank->getUserContent());

        /** @var ArgusLanguageModel $argusLanguageModel */
        $argusLanguageModel = ReflectionClass::instance(ArgusPassageRerank::class)->getAttributeInstance(ArgusLanguageModel::class);
        self::assertSame('low', $argusLanguageModel->reasoningEffort);
        self::assertSame(ArgusPassageRerank::AI_PROMPT_NAME, $argusLanguageModel->defaultAIPromptName);
        self::assertSame('AI.Search.Rerank', ArgusPassageRerank::AI_PROMPT_NAME);
        self::assertSame('AI.SEARCH.RERANK.RELEVANCE', $argusLanguageModel->aiUsageScope);
        self::assertSame(ArgusLanguageModel::PROVIDER_PRIORITIZATION_STRATEGY_SPEED, $argusLanguageModel->providerPrioritizationStrategy);
        self::assertFalse($argusLanguageModel->enforceBudget);
        $rerankPrompt = (new AIPromptsService())->getAIPromptByName(ArgusPassageRerank::AI_PROMPT_NAME);
        self::assertNotNull($rerankPrompt);
        self::assertStringContainsString('{"ranking": []}', $rerankPrompt->promptText);
    }
}
