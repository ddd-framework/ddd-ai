<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Repo\Argus\Texts\Rerank;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Texts\Rerank\ArgusPassageRerank;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Tests\AI\Support\ArgusLanguageModelProbe;
use DDD\Tests\AI\Support\ArgusPassageRerankWithRecordedWarnings;
use DDD\Tests\AI\Support\InMemoryTestCache;
use PHPUnit\Framework\TestCase;

/**
 * The passage rerank's model never runs on the Google endpoints that cut its JSON answers, and an answer without a
 * ranking is logged with what tells a cut answer from a wrong one while the input order is kept.
 */
class ArgusPassageRerankTest extends TestCase
{
    protected const array GOOGLE_ENDPOINTS = ['google-vertex', 'google-ai-studio'];

    protected function setUp(): void
    {
        InMemoryTestCache::installForArgusCacheGroups();
    }

    protected function createPassageRerank(): ArgusPassageRerankWithRecordedWarnings
    {
        $passageRerank = new ArgusPassageRerankWithRecordedWarnings();
        $passageRerank->query = 'bicycle';
        $passageRerank->passageTexts = ['a red bicycle', 'a blue car', 'a bicycle shop'];
        return $passageRerank;
    }

    public function testTheGptOss120bCatalogEntryIgnoresTheGoogleEndpoints(): void
    {
        $gptOss120b = (new AIModelsService())->getAIModelByName(AIModel::MODEL_OPENAI_GPT_OSS_120B);

        self::assertNotNull($gptOss120b->providerFilters);
        self::assertSame(self::GOOGLE_ENDPOINTS, $gptOss120b->providerFilters->ignore);
        self::assertSame(['ignore' => self::GOOGLE_ENDPOINTS], $gptOss120b->providerFilters->applyToProviderBlock([]));
    }

    public function testTheRerankRequestIgnoresTheGoogleEndpointsBesideItsSpeedSort(): void
    {
        $providerBlock = $this->createPassageRerank()->useLoadEndpoint('POST:/ai/openRouter/chatCompletions')
            ->buildLoadPayload()['body']['provider'];

        self::assertSame(['sort' => 'throughput', 'ignore' => self::GOOGLE_ENDPOINTS], $providerBlock);
    }

    public function testTheIgnoreMergesWithTheProviderPreferenceOfACall(): void
    {
        $argusLanguageModelProbe = (new ArgusLanguageModelProbe())->useArgusLanguageModel(new ArgusLanguageModel(
            defaultAIModelName: AIModel::MODEL_OPENAI_GPT_OSS_120B,
            providerPrioritizationStrategy: ArgusLanguageModel::PROVIDER_PRIORITIZATION_STRATEGY_SPEED,
            preferredProviders: ['groq', 'cerebras'],
        ));

        self::assertSame(
            ['sort' => 'throughput', 'ignore' => self::GOOGLE_ENDPOINTS, 'order' => ['groq', 'cerebras'], 'allow_fallbacks' => true],
            $argusLanguageModelProbe->buildLoadPayload()['body']['provider']
        );
    }

    public function testACutAnswerKeepsTheInputOrderAndIsLoggedWithItsResponseFacts(): void
    {
        $passageRerank = $this->createPassageRerank();
        $cutAnswer = json_decode(json_encode([
            'id' => 'gen-1',
            'provider' => 'Google',
            'model' => 'openai/gpt-oss-120b',
            'choices' => [[
                'finish_reason' => 'stop',
                'native_finish_reason' => 'STOP',
                'message' => ['role' => 'assistant', 'content' => '{"ranking":["c2","c0"]'],
            ]],
            'usage' => ['prompt_tokens' => 310, 'completion_tokens' => 42, 'completion_tokens_details' => ['reasoning_tokens' => 30]],
        ]));

        $passageRerank->handleLoadResponse($cutAnswer);

        self::assertFalse($passageRerank->reranked);
        self::assertSame([], $passageRerank->rankedIndices);
        self::assertSame([ArgusPassageRerank::UNRANKED_ANSWER_LOG_MESSAGE], $passageRerank->recordedWarningMessages);
        self::assertSame(
            [
                'reason' => ArgusPassageRerank::UNRANKED_ANSWER_REASON_CUT,
                'finishReason' => 'stop',
                'nativeFinishReason' => 'STOP',
                'provider' => 'Google',
                'model' => 'openai/gpt-oss-120b',
                'inputTokens' => 310,
                'outputTokens' => 42,
                'reasoningTokens' => 30,
                'candidateCount' => 3,
                'answerStart' => '{"ranking":["c2","c0"]',
            ],
            $passageRerank->recordedWarningContexts[0]
        );
    }

    public function testAnAnswerCutInsideALabelIsCutAndTheLoggedAnswerIsShortened(): void
    {
        $passageRerank = $this->createPassageRerank();
        $longCutAnswer = '{"ranking":["c0",' . str_repeat(' ', 300) . '"c1';

        $cutAnswer = json_decode(json_encode([
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => $longCutAnswer]]],
        ]));

        $passageRerank->handleLoadResponse($cutAnswer);

        $context = $passageRerank->recordedWarningContexts[0];
        self::assertSame(ArgusPassageRerank::UNRANKED_ANSWER_REASON_CUT, $context['reason']);
        self::assertSame(ArgusPassageRerank::UNRANKED_ANSWER_LOGGED_CHARACTERS, mb_strlen($context['answerStart']));
        self::assertNull($context['provider']);
        self::assertSame(AIModel::MODEL_OPENAI_GPT_OSS_120B, $context['model'], 'without a model in the response: the catalog model');
    }

    public function testACompleteAnswerWithoutARankingIsUnparseableAndABlankOneEmpty(): void
    {
        $passageRerank = $this->createPassageRerank();

        foreach ([
            '{"choices":[{"finish_reason":"stop","message":{"content":"{\"order\":[\"c1\"]}"}}]}',
            '{"choices":[{"finish_reason":"stop","message":{"content":"I think c1 fits best"}}]}',
            '{"choices":[{"finish_reason":"length","message":{"content":"   "}}]}',
        ] as $answerJson) {
            $answer = json_decode($answerJson);
            $passageRerank->handleLoadResponse($answer);
        }

        self::assertSame(
            [
                ArgusPassageRerank::UNRANKED_ANSWER_REASON_UNPARSEABLE,
                ArgusPassageRerank::UNRANKED_ANSWER_REASON_UNPARSEABLE,
                ArgusPassageRerank::UNRANKED_ANSWER_REASON_EMPTY,
            ],
            array_column($passageRerank->recordedWarningContexts, 'reason')
        );
        self::assertSame('length', $passageRerank->recordedWarningContexts[2]['finishReason']);
        self::assertFalse($passageRerank->reranked);
    }

    public function testARankingIsAppliedWithoutAWarning(): void
    {
        $passageRerank = $this->createPassageRerank();

        $answer = json_decode('{"choices":[{"finish_reason":"stop","message":{"content":"{\"ranking\":[\"c2\",\"c0\"]}"}}]}');
        $passageRerank->handleLoadResponse($answer);

        self::assertTrue($passageRerank->reranked);
        self::assertSame([2, 0], $passageRerank->rankedIndices);
        self::assertSame([], $passageRerank->recordedWarningContexts);
    }
}
