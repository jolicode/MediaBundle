<?php

namespace JoliCode\MediaBundle\Cache;

use Doctrine\Bundle\DoctrineBundle\Registry;
use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;

readonly class MediaEntityMetadataWarmer implements CacheWarmerInterface
{
    public function __construct(
        private Registry $managerRegistry,
        private MediaEntityMetadataProvider $metadataProvider,
    ) {
    }

    public function isOptional(): bool
    {
        return false;
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        $this->metadataProvider->refresh();

        // Reset the managers so that later cache warmers (e.g. DoctrineBundle's optional metadata warmer,
        // which requires a clean metadata factory) are not affected by the getAllMetadata() calls above.
        foreach (array_keys($this->managerRegistry->getManagers()) as $name) {
            $this->managerRegistry->resetManager($name);
        }

        return [];
    }
}
