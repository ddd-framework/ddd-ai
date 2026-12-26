<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ModelCalls;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The configured alternatives to OpenRouter (`AI.modelCalls.providers`), one {@see ModelCallProvider} per name.
 *
 * @method ModelCallProvider|null first()
 * @method ModelCallProvider|null getByUniqueKey(string $uniqueKey)
 * @method ModelCallProvider[] getElements()
 * @property ModelCallProvider[] $elements
 */
class ModelCallProviders extends ObjectSet
{
    /** The provider of a name (blanks around it ignored); null when the config names none */
    public function findByName(string $providerName): ?ModelCallProvider
    {
        return $this->getByUniqueKey(ModelCallProvider::uniqueKeyStatic(trim($providerName)));
    }

    /** @return string[] The configured provider names, in config order */
    public function getProviderNames(): array
    {
        $providerNames = [];
        foreach ($this->getElements() as $modelCallProvider) {
            $providerNames[] = $modelCallProvider->name;
        }
        return $providerNames;
    }
}
