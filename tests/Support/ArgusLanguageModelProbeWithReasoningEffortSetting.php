<?php

declare(strict_types=1);

namespace DDD\Tests\AI\Support;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;

/**
 * A language-model probe whose reasoning effort is the setting {@see self::REASONING_EFFORT_SETTING_PATH} (the class
 * attributes are repeated: PHP attributes are not inherited)
 */
#[ArgusLoad(loadEndpoint: 'POST:/ai/openRouter/chatCompletions', cacheLevel: ArgusCache::CACHELEVEL_NONE)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::MODEL_OPENAI_GPT5_4_MINI,
    temperature: 0.3,
    aiUsageScope: 'TEST.SCOPE',
)]
class ArgusLanguageModelProbeWithReasoningEffortSetting extends ArgusLanguageModelProbe
{
    public const string REASONING_EFFORT_SETTING_PATH = 'Test.probe.reasoningEffort';

    protected function getReasoningEffortSettingPath(): ?string
    {
        return self::REASONING_EFFORT_SETTING_PATH;
    }
}
