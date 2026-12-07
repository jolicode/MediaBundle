<?php

namespace JoliCode\MediaBundle\Event\Listener;

use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Event\PostCreateMediaEvent;
use JoliCode\MediaBundle\Event\PostMoveFolderEvent;
use JoliCode\MediaBundle\Event\PostMoveMediaEvent;
use JoliCode\MediaBundle\Exception\VariationGenerationFailedException;
use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Model\Media;
use Psr\Log\LoggerInterface;

/**
 * Generates and stores the variations of a media as soon as it is created or
 * moved, for the variations where the must_store_when_creating_media setting
 * is enabled, through the VariationGenerator, so that those configured to be
 * generated asynchronously are handed over to the Messenger bus.
 *
 * A conversion failure never makes the creation or the move fail: the original
 * file is already written when this listener runs, and the other listeners may
 * have committed their own changes, so the failure is logged and the variation
 * is left to be generated on the fly, as it would be without the setting.
 */
readonly class StoreVariationsWhenCreatingMediaEventListener
{
    public function __construct(
        private VariationGenerator $variationGenerator,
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

    public function onFolderPostMove(PostMoveFolderEvent $event): void
    {
        $library = $event->originalStorage->getLibrary();

        if ([] === $this->getVariationNames($library)) {
            return;
        }

        try {
            $medias = $event->originalStorage->listMedias($event->to, recursive: true);
        } catch (\Throwable $throwable) {
            $this->logger?->error(\sprintf('Unable to list the media of the folder "%s" of the library "%s" to store their variations: %s', $event->to, $library->getName(), $throwable->getMessage()), [
                'library' => $library->getName(),
                'path' => $event->to,
                'exception' => $throwable,
            ]);

            return;
        }

        foreach ($medias as $media) {
            $this->store($library, $media);
        }
    }

    private function store(Library $library, Media|string $media): void
    {
        $variationNames = $this->getVariationNames($library);

        if ([] === $variationNames) {
            return;
        }

        $path = $media instanceof Media ? $media->getPath() : $media;

        try {
            // forced: no variation is stored at this path yet - those of a
            // created media are deleted beforehand, those of a moved media
            // stay at its previous path - so checking would only cost a
            // request to the storage backend per variation
            $this->variationGenerator->generate($media, $library->getName(), $variationNames, force: true);
        } catch (VariationGenerationFailedException) {
            // each failure is already logged by the generator
        } catch (\Throwable $throwable) {
            $this->logger?->error(\sprintf('Unable to store the variations of the media "%s" of the library "%s": %s', $path, $library->getName(), $throwable->getMessage()), [
                'library' => $library->getName(),
                'path' => $path,
                'exception' => $throwable,
            ]);
        }
    }

    /**
     * @return string[]
     */
    private function getVariationNames(Library $library): array
    {
        $variationNames = [];

        foreach ($library->getVariationContainer()->list() as $variation) {
            if ($library->getCacheStorage()->mustStoreWhenCreatingMedia($variation)) {
                $variationNames[] = $variation->getName();
            }
        }

        return $variationNames;
    }
}
