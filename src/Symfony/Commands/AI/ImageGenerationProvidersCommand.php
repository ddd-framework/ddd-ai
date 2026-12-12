<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\AI;

use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the image providers of `AI.imageGeneration`: each registered adapter, whether it is configured (its key
 * variable set and resolved; the value is never printed), its models, and the models offered (the default first).
 *
 *   php bin/console app:ai:image-generation:providers
 *
 * Reads the configuration and the environment only: no network call. Exit 1 when no model is offered.
 */
#[AsCommand(
    name: 'app:ai:image-generation:providers',
    description: 'List the AI image providers, whether each is configured, and the image models offered.',
)]
class ImageGenerationProvidersCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var AIImageGenerationService $aiImageGenerationService */
        $aiImageGenerationService = DDDService::instance()->getService(AIImageGenerationService::class);
        $output->writeln('Image generation: ' . ($aiImageGenerationService->isEnabled() ? 'enabled' : 'switched off (AI.imageGeneration.enabled)'));
        foreach ($aiImageGenerationService->findProviderAdapters(false) as $providerName => $providerAdapter) {
            $output->writeln(sprintf(
                '- provider %s (%s): %s; models: %s',
                $providerName,
                $providerAdapter::class,
                $providerAdapter->isConfigured() ? 'configured' : 'NOT configured (' . ($providerAdapter->getApiKeyEnvironmentVariableName() ?? 'no key variable') . ' unset or an unresolved op:// reference)',
                implode(', ', $providerAdapter->getModelNames()) ?: 'none'
            ));
        }
        $aiImageModelOffers = $aiImageGenerationService->findModelOffers();
        foreach ($aiImageModelOffers->getElements() as $aiImageModelOffer) {
            $output->writeln(sprintf(
                '  offered: %s%s (%s, %s): %s',
                $aiImageModelOffer->aiModel->name,
                $aiImageModelOffer->isDefault ? ' [default]' : '',
                $aiImageModelOffer->aiModel->externalId,
                $aiImageModelOffer->providerName,
                implode(', ', $aiImageModelOffer->getCapabilities()->describeCapabilities())
            ));
        }
        if ($aiImageModelOffers->count() === 0) {
            $output->writeln('No image model is offered.');
            return Command::FAILURE;
        }
        return Command::SUCCESS;
    }
}
