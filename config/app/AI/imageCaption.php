<?php

declare(strict_types=1);

/**
 * Machine captions of pictures (read as `AI.imageCaption`, per key with Config::getSetting();
 * {@see \DDD\Domain\AI\Services\ImageCaptions\AIImageCaptionService}). Each caption is booked in the AI usage logs
 * under the scope `AI.IMAGE.CAPTION.<INPUT KIND>` (model, tokens, cost), so models and input sizes can be compared.
 */
return [
    // false: no caption is made, the reason names this setting
    'enabled' => true,
    // the model of captions; null = `AI.vision.defaultModel`; neither set = captions are off (no model is fixed here)
    'model' => null,
    // the reasoning effort of a caption on a reasoning model: none, minimal, low, medium, high, xhigh
    // (ArgusOpenAIReasoningEffort::ALL); null = the model's default; an unknown value is logged once and ignored
    'reasoningEffort' => null,
    // pictures larger than this are refused before the call (the host sends a preview, not the original)
    'maxImageBytes' => 8 * 1024 * 1024,
];
