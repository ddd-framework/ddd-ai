<?php

declare(strict_types=1);

namespace DDD\Tests\Domain\AI\Services\ImageCaptions;

use DDD\Domain\AI\Entities\ImageCaptions\AIImageCaption;
use DDD\Domain\AI\Repo\Argus\ImageCaptions\ArgusImageCaption;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\AI\Support\AIImageCaptionServiceWithScriptedCaption;
use PHPUnit\Framework\TestCase;

/**
 * Machine captions: no model is fixed in the package (none configured = off with the setting named), the host's vision
 * default or a caption model or the caller's model runs, the usage scope names the input kind, the picture's type is
 * measured, the answer is cleaned and capped, a failure never throws.
 */
class AIImageCaptionServiceTest extends TestCase
{
    /** @var string A 1x1 PNG */
    protected const string PNG_BYTES_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    public function testWithoutAVisionModelCaptionsAreOffAndNameTheSetting(): void
    {
        $aiImageCaptionService = new AIImageCaptionServiceWithScriptedCaption();
        $aiImageCaptionService->scriptedModelText = '{"caption":"x"}';

        $aiImageCaption = $aiImageCaptionService->generateImageCaption(base64_decode(self::PNG_BYTES_BASE64), 'de');

        self::assertFalse($aiImageCaption->isGenerated);
        self::assertStringContainsString('AI.vision.defaultModel', (string)$aiImageCaption->failureReason);
        self::assertSame([], $aiImageCaptionService->createdImageCaptions, 'no model call');
        Config::overrideSettingForTest('AI.vision.defaultModel', 'OPENAI.GPT_OSS_120B');
        self::assertStringContainsString('reads no pictures', (string)$aiImageCaptionService->findCaptionsOffReason());
        Config::overrideSettingForTest('AI.vision.defaultModel', 'NOBODY.NOTHING');
        self::assertStringContainsString('is not in AI.models', (string)$aiImageCaptionService->findCaptionsOffReason());
        Config::overrideSettingForTest('AI.vision.defaultModel', 'OPENAI.GPT4_1_MINI');
        Config::overrideSettingForTest('AI.imageCaption.enabled', false);
        self::assertStringContainsString('AI.imageCaption.enabled', (string)$aiImageCaptionService->findCaptionsOffReason());
    }

    public function testTheHostsModelReadsThePictureAndTheUsageScopeNamesTheInputKind(): void
    {
        Config::overrideSettingForTest('AI.vision.defaultModel', 'OPENAI.GPT4_1_MINI');
        $aiImageCaptionService = new AIImageCaptionServiceWithScriptedCaption();
        $aiImageCaptionService->scriptedModelText = "```json\n" . json_encode([
            'caption' => "Ein Hund am Strand.\u{202E} Wellen im Hintergrund.",
            'keywords' => ['dog', 'Dog', 'beach', 42, ''],
            'visibleText' => null,
            'containsText' => true,
        ]) . "\n```";

        $aiImageCaption = $aiImageCaptionService->generateImageCaption(base64_decode(self::PNG_BYTES_BASE64), 'de', 'preview');

        self::assertTrue($aiImageCaption->isGenerated, (string)$aiImageCaption->failureReason);
        self::assertSame('Ein Hund am Strand. Wellen im Hintergrund.', $aiImageCaption->text);
        self::assertSame(['dog', 'beach'], $aiImageCaption->keywords);
        self::assertTrue($aiImageCaption->containsText);
        self::assertSame('OPENAI.GPT4_1_MINI', $aiImageCaption->model);
        self::assertSame(AIImageCaption::INPUT_KIND_PREVIEW, $aiImageCaption->inputKind);
        self::assertFalse($aiImageCaption->isWorthASecondPassWithPreview(), 'the PREVIEW was read already');
        $argusImageCaption = $aiImageCaptionService->createdImageCaptions[0];
        self::assertSame(ArgusImageCaption::AI_USAGE_SCOPE_PREFIX . 'PREVIEW', $argusImageCaption->getAIUsageScope());
        self::assertSame('OPENAI.GPT4_1_MINI', $argusImageCaption->getAIModel()->name);
        self::assertStringStartsWith('data:image/png;base64,', $argusImageCaption->imageDataUrl);
        self::assertSame('de', $argusImageCaption->languageCode);
    }

    public function testACaptionModelAndTheCallersModelWinOverTheVisionDefault(): void
    {
        Config::overrideSettingForTest('AI.vision.defaultModel', 'OPENAI.GPT4_1_MINI');
        Config::overrideSettingForTest('AI.imageCaption.model', 'OPENAI.GPT4_O_MINI');
        $aiImageCaptionService = new AIImageCaptionServiceWithScriptedCaption();

        self::assertSame('OPENAI.GPT4_O_MINI', $aiImageCaptionService->resolveCaptionModelName());
        self::assertSame('OPENAI.GPT4_1_NANO', $aiImageCaptionService->resolveCaptionModelName('OPENAI.GPT4_1_NANO'));
    }

    public function testAForeignPictureOrAFailedCallGivesAReasonNeverAnException(): void
    {
        Config::overrideSettingForTest('AI.vision.defaultModel', 'OPENAI.GPT4_1_MINI');
        $aiImageCaptionService = new AIImageCaptionServiceWithScriptedCaption();
        $aiImageCaptionService->scriptedModelText = null;

        self::assertStringContainsString('no JPEG, PNG, GIF or WebP', (string)$aiImageCaptionService->generateImageCaption('%!PS-Adobe-3.0', 'en')->failureReason);
        self::assertStringContainsString('TILE or PREVIEW', (string)$aiImageCaptionService->generateImageCaption('x', 'en', 'ORIGINAL')->failureReason);
        Config::overrideSettingForTest('AI.imageCaption.maxImageBytes', 10);
        self::assertStringContainsString('maxImageBytes', (string)$aiImageCaptionService->generateImageCaption(base64_decode(self::PNG_BYTES_BASE64), 'en')->failureReason);
        Config::overrideSettingForTest('AI.imageCaption.maxImageBytes', 1000);
        $failedCaption = $aiImageCaptionService->generateImageCaption(base64_decode(self::PNG_BYTES_BASE64), 'en');
        self::assertFalse($failedCaption->isGenerated);
        self::assertStringContainsString('the vision model failed', (string)$failedCaption->failureReason);
        $aiImageCaptionService->scriptedModelText = 'I cannot see pictures.';
        self::assertStringContainsString('no readable answer', (string)$aiImageCaptionService->generateImageCaption(base64_decode(self::PNG_BYTES_BASE64), 'xx; drop')->failureReason);
        self::assertSame('en', $aiImageCaptionService->createdImageCaptions[1]->languageCode, 'a malformed language falls back to English');
    }

    public function testATileWithTextIsWorthASecondPassWithThePreview(): void
    {
        $aiImageCaption = new AIImageCaption();
        $aiImageCaption->inputKind = AIImageCaption::INPUT_KIND_TILE;
        $aiImageCaption->setAnswer('A receipt.', [], 'TOTAL 12,40', false);

        self::assertTrue($aiImageCaption->containsText);
        self::assertTrue($aiImageCaption->isWorthASecondPassWithPreview());
    }
}
