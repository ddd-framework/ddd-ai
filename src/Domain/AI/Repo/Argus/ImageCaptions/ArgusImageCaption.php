<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\ImageCaptions;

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
 * One caption call of a vision model: the picture (a data URL of bytes the caller measured) and the language of the
 * caption; the answer is `{"caption", "keywords", "visibleText", "containsText"}`. Called through
 * {@see \DDD\Domain\AI\Services\ImageCaptions\AIImageCaptionService::generateImageCaption()}, which resolves the model
 * (never fixed here: the caller sets it with {@see useAIModel()}), the usage scope per input kind and the cleaning of the
 * answer. Prompt {@see self::AI_PROMPT_NAME} (`config/app/AI/Prompts/AI/Images/Caption.md`). The reasoning effort is the
 * setting `AI.imageCaption.reasoningEffort` (null = the model's default).
 */
#[ArgusLoad(
    loadEndpoint: 'POST:https://openrouter.ai/api/v1/chat/completions',
    cacheLevel: ArgusCache::CACHELEVEL_NONE,
    cacheTtl: ArgusCache::CACHELEVEL_NONE
)]
#[ArgusLanguageModel(
    defaultAIPromptName: self::AI_PROMPT_NAME,
    temperature: 0.2,
    responseFormat: ArgusLanguageModel::RESPONSE_FORMAT_JSON_OBJECT,
    aiUsageScope: self::AI_USAGE_SCOPE_PREFIX . 'TILE',
    providerPrioritizationStrategy: ArgusLanguageModel::PROVIDER_PRIORITIZATION_STRATEGY_PRICE,
)]
class ArgusImageCaption extends ValueObject
{
    use ArgusTrait, ArgusAILanguageModelTrait;

    /** @var string The prompt of a caption */
    public const string AI_PROMPT_NAME = 'AI.Images.Caption';

    /** @var string The usage scope of a caption is this prefix plus the input kind (`AI.IMAGE.CAPTION.TILE`) */
    public const string AI_USAGE_SCOPE_PREFIX = 'AI.IMAGE.CAPTION.';

    /** @var string The setting of the reasoning effort of a caption (null = the model's default) */
    public const string REASONING_EFFORT_SETTING_PATH = 'AI.imageCaption.reasoningEffort';

    /** @var string The picture as a data URL (`data:image/webp;base64,…`) */
    public string $imageDataUrl = '';

    /** @var string The language code of the caption */
    public string $languageCode = 'en';

    /** @var Account|null The account the AI costs of this call are attributed to */
    public ?Account $budgetAccount = null;

    /** @var Entity|null The entity within the account the AI costs of this call are billed to (wins over the account) */
    public ?Entity $billingEntity = null;

    /** @var bool True once the model returned a parseable answer */
    public bool $answered = false;

    /** @var string The caption of the answer (raw: the service cleans it) */
    public string $answerCaption = '';

    /** @var string[] The keywords of the answer (raw) */
    public array $answerKeywords = [];

    /** @var string|null The visible text of the answer (raw) */
    public ?string $answerVisibleText = null;

    /** @var bool The answer says the picture holds text */
    public bool $answerContainsText = false;

    /** The model of this call (the service resolves it from the host's settings; the package names none) */
    public function useAIModel(AIModel $aiModel): void
    {
        $this->aiModel = $aiModel;
    }

    /** The effort of a caption is the host's setting {@see self::REASONING_EFFORT_SETTING_PATH} */
    protected function getReasoningEffortSettingPath(): ?string
    {
        return self::REASONING_EFFORT_SETTING_PATH;
    }

    public function getAIPromptWithParametersApplied(): AIPrompt
    {
        if ($this->billingEntity) {
            $this->billAICostsTo(entityWithinAccount: $this->billingEntity);
        } elseif ($this->budgetAccount) {
            $this->billAICostsTo(account: $this->budgetAccount);
        }
        $aiPrompt = $this->getAIPrompt();
        $aiPrompt->setParameter('languageCode', $this->languageCode);
        return $aiPrompt;
    }

    public function getUserContent(): string|array
    {
        return [
            ['type' => 'text', 'text' => 'Describe this picture.'],
            ['type' => 'image_url', 'image_url' => ['url' => $this->imageDataUrl]],
        ];
    }

    protected function applyLoadResult(string $resultText): void
    {
        $answerWithoutCodeFence = (string)preg_replace(['/^```[a-zA-Z]*\s*/', '/\s*```$/'], '', trim($resultText));
        $decodedAnswer = json_decode($answerWithoutCodeFence, true);
        if (!is_array($decodedAnswer) || !is_string($decodedAnswer['caption'] ?? null)) {
            return;
        }
        $this->answered = true;
        $this->answerCaption = $decodedAnswer['caption'];
        $this->answerKeywords = array_values(array_filter(
            is_array($decodedAnswer['keywords'] ?? null) ? $decodedAnswer['keywords'] : [],
            static fn (mixed $keyword): bool => is_string($keyword)
        ));
        $this->answerVisibleText = is_string($decodedAnswer['visibleText'] ?? null) ? $decodedAnswer['visibleText'] : null;
        $this->answerContainsText = ($decodedAnswer['containsText'] ?? false) === true;
    }
}
