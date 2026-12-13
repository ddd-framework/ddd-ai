<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageCaptions;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

/**
 * A machine caption of one picture, made by a vision model ({@see \DDD\Domain\AI\Services\ImageCaptions\AIImageCaptionService}).
 * Model output is foreign text: every field is cleaned (valid UTF-8, no control, text-direction or invisible character,
 * white space collapsed) and capped before it is set; a reader still shows it as text, never as markup.
 *
 * `isGenerated` false: no caption was made, `failureReason` says why (captions off, no vision model, a refused
 * picture, a failed or unreadable answer).
 */
class AIImageCaption extends ValueObject
{
    /** @var string The picture as the drive's TILE (about 960 px) */
    public const string INPUT_KIND_TILE = 'TILE';

    /** @var string The picture as the drive's PREVIEW (about 2048 px) */
    public const string INPUT_KIND_PREVIEW = 'PREVIEW';

    /** @var string[] Every input kind */
    public const array INPUT_KINDS = [self::INPUT_KIND_TILE, self::INPUT_KIND_PREVIEW];

    /** @var int Characters of the caption kept */
    public const int MAX_CAPTION_CHARACTERS = 1000;

    /** @var int Characters of the visible text kept */
    public const int MAX_VISIBLE_TEXT_CHARACTERS = 1000;

    /** @var int Keywords kept */
    public const int MAX_KEYWORDS = 24;

    /** @var int Characters of one keyword kept */
    public const int MAX_KEYWORD_CHARACTERS = 48;

    /** @var bool A caption was made */
    public bool $isGenerated = false;

    /** @var string|null Why no caption was made; null when one was */
    public ?string $failureReason = null;

    /** @var string The caption, in the asked language */
    public string $text = '';

    /** @var string[] English keywords, deduplicated */
    public array $keywords = [];

    /** @var string|null Text visible in the picture */
    public ?string $visibleText = null;

    /** @var bool The picture holds text (a sharper input may read more of it) */
    public bool $containsText = false;

    /** @var string|null The language the caption was asked in */
    public ?string $languageCode = null;

    /** @var string|null The model that made it (`AI.models` name) */
    public ?string $model = null;

    /** @var string|null TILE or PREVIEW ({@see INPUT_KINDS}) */
    public ?string $inputKind = null;

    /** @var int|null Input tokens of the call */
    public ?int $inputTokens = null;

    /** @var int|null Output tokens of the call */
    public ?int $outputTokens = null;

    /** @var float|null Cost of the call in USD (also booked in the AI usage logs) */
    public ?float $costInUSD = null;

    /** A result without caption */
    public static function notGenerated(string $failureReason, ?string $model = null, ?string $inputKind = null): static
    {
        $aiImageCaption = new static();
        $aiImageCaption->failureReason = $failureReason;
        $aiImageCaption->model = $model;
        $aiImageCaption->inputKind = $inputKind;
        return $aiImageCaption;
    }

    /**
     * Sets the model's answer, cleaned and capped; keywords deduplicated case-folded.
     *
     * @param string[] $keywords
     */
    public function setAnswer(string $text, array $keywords, ?string $visibleText, bool $containsText): static
    {
        $this->text = static::cleanText($text, self::MAX_CAPTION_CHARACTERS);
        $this->keywords = [];
        $foldedKeywords = [];
        foreach ($keywords as $keyword) {
            $cleanKeyword = static::cleanText(is_scalar($keyword) ? (string)$keyword : '', self::MAX_KEYWORD_CHARACTERS);
            $foldedKeyword = mb_strtolower($cleanKeyword);
            if ($cleanKeyword === '' || isset($foldedKeywords[$foldedKeyword])) {
                continue;
            }
            $foldedKeywords[$foldedKeyword] = true;
            $this->keywords[] = $cleanKeyword;
            if (count($this->keywords) >= self::MAX_KEYWORDS) {
                break;
            }
        }
        $cleanVisibleText = $visibleText !== null ? static::cleanText($visibleText, self::MAX_VISIBLE_TEXT_CHARACTERS) : '';
        $this->visibleText = $cleanVisibleText !== '' ? $cleanVisibleText : null;
        $this->containsText = $containsText || $this->visibleText !== null;
        $this->isGenerated = $this->text !== '';
        $this->failureReason = $this->isGenerated ? null : 'the model answered without a caption';
        return $this;
    }

    /** One line of foreign text: valid UTF-8, no control, text-direction or invisible character, white space collapsed, capped */
    public static function cleanText(string $text, int $maxCharacters): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = (string)preg_replace(UnsafeNameCharacters::UNSAFE_NAME_CHARACTERS_PATTERN, ' ', $text);
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        return mb_substr($text, 0, $maxCharacters);
    }

    /** Whether a second look at the larger picture may read more: the picture holds text and the TILE was read */
    public function isWorthASecondPassWithPreview(): bool
    {
        return $this->isGenerated && $this->containsText && $this->inputKind === self::INPUT_KIND_TILE;
    }
}
