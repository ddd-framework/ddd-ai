<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ImageGeneration;

use DDD\Domain\Base\Entities\BaseObject;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The image models the configured providers serve, the default first ({@see AIImageModelOffer}, keyed by the catalog
 * name: a model two providers list is offered once, by the first). Built per request, never stored.
 *
 * @method AIImageModelOffer|null first()
 * @method AIImageModelOffer[] getElements()
 * @property AIImageModelOffer[] $elements
 */
class AIImageModelOffers extends ObjectSet
{
    /** Adds offers; the first offer of the set is the default ({@see AIImageModelOffer::$isDefault}) */
    public function add(?BaseObject &...$elements): void
    {
        foreach ($elements as &$element) {
            if ($element instanceof AIImageModelOffer) {
                $element->isDefault = $this->count() === 0;
            }
            parent::add($element);
        }
    }

    /** The offer of a catalog name or a provider id (`gpt-image-2.6-flare`), case ignored; null when none */
    public function findByModelName(string $modelName): ?AIImageModelOffer
    {
        $modelName = strtolower(trim($modelName));
        foreach ($this->getElements() as $aiImageModelOffer) {
            if (strtolower($aiImageModelOffer->aiModel->name) === $modelName || strtolower((string)$aiImageModelOffer->aiModel->externalId) === $modelName) {
                return $aiImageModelOffer;
            }
        }
        return null;
    }

    /** @return string[] The catalog names, in order */
    public function getModelNames(): array
    {
        $modelNames = [];
        foreach ($this->getElements() as $aiImageModelOffer) {
            $modelNames[] = $aiImageModelOffer->aiModel->name;
        }
        return $modelNames;
    }
}
