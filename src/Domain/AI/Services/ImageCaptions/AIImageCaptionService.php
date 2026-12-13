<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\ImageCaptions;

use DDD\Domain\AI\Entities\ImageCaptions\AIImageCaption;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\ImageCaptions\ArgusImageCaption;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use Throwable;

/**
 * Machine captions of pictures by the host's vision model: a caption in the asked language, English keywords, the
 * visible text and whether the picture holds text.
 *
 * - **No model is fixed in the package.** The model is the caller's (`$modelName`), else `AI.imageCaption.model`, else
 *   the host's general vision model `AI.vision.defaultModel`; none of them, a name missing from `AI.models` or a model
 *   without `hasVisionCapabilities` = no caption, `failureReason` names the setting ({@see findCaptionsOffReason()}).
 * - **Costs per purpose.** Each call is booked in the AI usage logs under `AI.IMAGE.CAPTION.<INPUT KIND>`
 *   ({@see ArgusImageCaption::AI_USAGE_SCOPE_PREFIX}) with model, tokens and cost, so models and input sizes compare.
 * - **Foreign in, foreign out.** The picture's type is measured from its bytes (JPEG, PNG, GIF, WebP;
 *   `RasterImageDecoder::detectFormat()`), never taken from a caller; larger than `AI.imageCaption.maxImageBytes` is
 *   refused before the call. The answer is cleaned and capped ({@see AIImageCaption::setAnswer()}).
 * - **Never throws for a picture or a model failure:** the result says why there is no caption.
 */
class AIImageCaptionService extends Service
{
    /** @var string[] Picture formats a vision model takes, by the measured format */
    public const array MIME_TYPES_BY_FORMAT = [
        RasterImageDecoder::FORMAT_JPEG => 'image/jpeg',
        RasterImageDecoder::FORMAT_PNG => 'image/png',
        RasterImageDecoder::FORMAT_GIF => 'image/gif',
        RasterImageDecoder::FORMAT_WEBP => 'image/webp',
    ];

    /** @var int Default of `AI.imageCaption.maxImageBytes` */
    public const int DEFAULT_MAX_IMAGE_BYTES = 8388608;

    /** @var string The language of a caption when the caller's code is malformed */
    public const string DEFAULT_LANGUAGE_CODE = 'en';

    /** @var string A language code the prompt takes */
    public const string LANGUAGE_CODE_PATTERN = '/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/';

    /**
     * The caption of one picture.
     *
     * @param string $imageBytes The picture (a preview of the original: the TILE or the PREVIEW)
     * @param string $languageCode The language of the caption (`de`, `en`, …); keywords are English
     * @param string $inputKind {@see AIImageCaption::INPUT_KINDS}: what the picture is, booked in the usage scope
     * @param string|null $modelName An `AI.models` name for this call (a comparison run); null = the host's setting
     * @param Account|null $budgetAccount The account the AI costs are attributed to
     * @param Entity|null $billingEntity The entity within the account the AI costs are billed to (wins over the account)
     */
    public function generateImageCaption(
        string $imageBytes,
        string $languageCode,
        string $inputKind = AIImageCaption::INPUT_KIND_TILE,
        ?string $modelName = null,
        ?Account $budgetAccount = null,
        ?Entity $billingEntity = null
    ): AIImageCaption {
        $inputKind = strtoupper($inputKind);
        if (!in_array($inputKind, AIImageCaption::INPUT_KINDS, true)) {
            return AIImageCaption::notGenerated('unknown input kind "' . $inputKind . '" (TILE or PREVIEW)');
        }
        $offReason = $this->findCaptionsOffReason($modelName);
        $resolvedModelName = $this->resolveCaptionModelName($modelName);
        if ($offReason !== null) {
            return AIImageCaption::notGenerated($offReason, $resolvedModelName, $inputKind);
        }
        $maxImageBytes = $this->getMaxImageBytes();
        if (strlen($imageBytes) > $maxImageBytes) {
            return AIImageCaption::notGenerated('the picture is larger than ' . $maxImageBytes . ' bytes (AI.imageCaption.maxImageBytes)', $resolvedModelName, $inputKind);
        }
        $mimeType = self::MIME_TYPES_BY_FORMAT[RasterImageDecoder::detectFormat($imageBytes) ?? ''] ?? null;
        if ($mimeType === null) {
            return AIImageCaption::notGenerated('the picture is no JPEG, PNG, GIF or WebP', $resolvedModelName, $inputKind);
        }
        $languageCode = preg_match(self::LANGUAGE_CODE_PATTERN, $languageCode) === 1 ? $languageCode : self::DEFAULT_LANGUAGE_CODE;
        try {
            $argusImageCaption = $this->createImageCaption();
            $argusImageCaption->useAIModel($this->findAIModel($resolvedModelName));
            $argusImageCaption->setAIUsageScope(ArgusImageCaption::AI_USAGE_SCOPE_PREFIX . $inputKind);
            $argusImageCaption->imageDataUrl = 'data:' . $mimeType . ';base64,' . base64_encode($imageBytes);
            $argusImageCaption->languageCode = $languageCode;
            $argusImageCaption->budgetAccount = $budgetAccount;
            $argusImageCaption->billingEntity = $billingEntity;
            $argusImageCaption->argusLoad(useArgusEntityCache: false, useApiACallCache: false);
        } catch (Throwable $throwable) {
            return AIImageCaption::notGenerated('the vision model failed: ' . mb_substr($throwable->getMessage(), 0, 300), $resolvedModelName, $inputKind);
        }
        $aiImageCaption = new AIImageCaption();
        $aiImageCaption->model = $resolvedModelName;
        $aiImageCaption->inputKind = $inputKind;
        $aiImageCaption->languageCode = $languageCode;
        $aiImageCaption->inputTokens = $argusImageCaption->getLastInputTokens();
        $aiImageCaption->outputTokens = $argusImageCaption->getLastOutputTokens();
        $aiImageCaption->costInUSD = $argusImageCaption->getLastCostInUSD();
        if (!$argusImageCaption->answered) {
            $aiImageCaption->failureReason = 'the vision model gave no readable answer'
                . ($argusImageCaption->getLastLoadFailureReason() !== null ? ': ' . $argusImageCaption->getLastLoadFailureReason() : '');
            return $aiImageCaption;
        }
        return $aiImageCaption->setAnswer(
            $argusImageCaption->answerCaption,
            $argusImageCaption->answerKeywords,
            $argusImageCaption->answerVisibleText,
            $argusImageCaption->answerContainsText
        );
    }

    /**
     * Why captions are off: switched off, no vision model named, a name unknown to `AI.models`, a model without vision;
     * null when a caption can be made.
     */
    public function findCaptionsOffReason(?string $modelName = null): ?string
    {
        if (Config::getSetting('AI.imageCaption.enabled') === false) {
            return 'captions are switched off (AI.imageCaption.enabled)';
        }
        $resolvedModelName = $this->resolveCaptionModelName($modelName);
        if ($resolvedModelName === null) {
            return 'no vision model is configured: set AI.vision.defaultModel (or AI.imageCaption.model) to a model of AI.models with vision';
        }
        $aiModel = $this->findAIModel($resolvedModelName);
        if ($aiModel === null) {
            return 'the vision model "' . $resolvedModelName . '" is not in AI.models';
        }
        if (!$aiModel->hasVisionCapabilities) {
            return 'the model "' . $resolvedModelName . '" reads no pictures (hasVisionCapabilities is false in AI.models)';
        }
        return null;
    }

    /** The model name of a caption: the caller's, else `AI.imageCaption.model`, else `AI.vision.defaultModel`; null = none */
    public function resolveCaptionModelName(?string $modelName = null): ?string
    {
        foreach ([$modelName, Config::getSetting('AI.imageCaption.model'), Config::getSetting('AI.vision.defaultModel')] as $candidateModelName) {
            if (is_string($candidateModelName) && trim($candidateModelName) !== '') {
                return trim($candidateModelName);
            }
        }
        return null;
    }

    /** `AI.imageCaption.maxImageBytes`, at least 1 */
    public function getMaxImageBytes(): int
    {
        $maxImageBytes = Config::getSetting('AI.imageCaption.maxImageBytes');
        return is_numeric($maxImageBytes) && (int)$maxImageBytes > 0 ? (int)$maxImageBytes : self::DEFAULT_MAX_IMAGE_BYTES;
    }

    /** The catalog model of a name; null when unknown or the catalog cannot be read */
    protected function findAIModel(?string $modelName): ?AIModel
    {
        if ($modelName === null) {
            return null;
        }
        try {
            /** @var AIModelsService $aiModelsService */
            $aiModelsService = DDDService::instance()->getService(AIModelsService::class);
            return $aiModelsService->getAIModelByName($modelName);
        } catch (Throwable) {
            return null;
        }
    }

    /** The Argus op of one caption call (a test or a subclass may hand another one) */
    protected function createImageCaption(): ArgusImageCaption
    {
        return ArgusImageCaption::newInstance();
    }
}
