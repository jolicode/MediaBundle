<?php

namespace JoliCode\MediaBundle\Event\Listener;

use JoliCode\MediaBundle\Conversion\Converter;
use JoliCode\MediaBundle\Event\PostCreateMediaEvent;
use JoliCode\MediaBundle\Event\PostMoveMediaEvent;
use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Variation\Variation;
use Psr\Log\LoggerInterface;

/**
 * Generates and stores the variations of a media as soon as it is created or
 * moved, for the variations where the must_store_when_creating_media setting
 * is enabled.
 *
 * A conversion failure never makes the creation or the move fail: the original
 * file is already written when this listener runs, and the other listeners may
 * have committed their own changes, so the failure is logged and the variation
 * is left to be generated on the fly, as it would be without the setting.
 */
readonly class StoreVariationsWhenCreatingMediaEventListener
{
    public function __construct(
        private Converter $converter,
        private Resolver $resolver,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function onMediaPostCreate(PostCreateMediaEvent $event): void
    {
        $this->store($event->originalStorage->getLibrary(), $event->media);
    }

    public function onMediaPostMove(PostMoveMediaEvent $event): void
    {
        $this->store($event->originalStorage->getLibrary(), $event->to);
    }

    private function store(Library $library, Media|string $media): void
    {
        $variations = array_filter(
            iterator_to_array($library->getVariationContainer()->list(), false),
            static fn (Variation $variation): bool => $library->getCacheStorage()->mustStoreWhenCreatingMedia($variation),
        );

        if ([] === $variations) {
            return;
        }

        $path = $media instanceof Media ? $media->getPath() : $media;

        try {
            $media = $media instanceof Media ? $media : $this->resolver->resolveMedia($path, $library->getName());
        } catch (\Throwable $throwable) {
            $this->logger?->error(\sprintf('Unable to resolve the media "%s" of the library "%s" to store its variations: %s', $path, $library->getName(), $throwable->getMessage()), [
                'library' => $library->getName(),
                'path' => $path,
                'exception' => $throwable,
            ]);

            return;
        }

        foreach ($variations as $variation) {
            try {
                // forced: no variation is stored at this path yet - those of a
                // created media are deleted beforehand, those of a moved media
                // stay at its previous path - so checking would only cost a
                // request to the storage backend per variation
                $this->converter->convert($media, $library->getName(), $variation->getName(), force: true);
            } catch (\Throwable $exception) {
                $this->logger?->error(\sprintf('Unable to store the variation "%s" of the media "%s" of the library "%s": %s', $variation->getName(), $path, $library->getName(), $exception->getMessage()), [
                    'library' => $library->getName(),
                    'path' => $path,
                    'variation' => $variation->getName(),
                    'exception' => $exception,
                ]);
            }
        }
    }
}
