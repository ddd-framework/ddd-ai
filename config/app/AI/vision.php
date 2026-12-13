<?php

declare(strict_types=1);

/**
 * The host's vision models (read as `AI.vision`, per key with Config::getSetting()). No model is fixed by the package:
 * a host names the model it wants pictures sent to, e.g. `'defaultModel' => 'OPENAI.GPT6_LUNA'` (a name of
 * `AI.models` with `hasVisionCapabilities`). Without one, every feature that would send a picture to a model stays off
 * and names this setting as the reason ({@see \DDD\Domain\AI\Services\ImageCaptions\AIImageCaptionService}).
 */
return [
    // the general vision model of the host; a feature may name its own (e.g. `AI.imageCaption.model`)
    'defaultModel' => null,
];
