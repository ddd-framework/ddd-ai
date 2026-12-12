<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

/**
 * What an image call does. Holds constants only, is never serialized or persisted, and is therefore not a DDD value
 * object.
 */
class AIImageOperation
{
    /** @var string A new image from a prompt, optionally guided by reference images */
    public const string GENERATE = 'GENERATE';

    /** @var string Given images changed by instructions (background, objects, colours, text, a combination), optionally within a mask */
    public const string EDIT = 'EDIT';

    /** @var string An image improved (sharper, better light, cleaner, larger): a true upscale where the model has one, else a faithful re-render at a larger size */
    public const string ENHANCE = 'ENHANCE';

    /** @var string The subject of an image kept on a transparent background */
    public const string REMOVE_BACKGROUND = 'REMOVE_BACKGROUND';

    /** @var string[] Every operation */
    public const array ALL = [self::GENERATE, self::EDIT, self::ENHANCE, self::REMOVE_BACKGROUND];

    /** @var string[] The operations that change given images (the first input image is the one changed) */
    public const array CHANGING_OPERATIONS = [self::EDIT, self::ENHANCE, self::REMOVE_BACKGROUND];
}
