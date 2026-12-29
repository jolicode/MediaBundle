<?php

namespace JoliCode\MediaBundle\Conversion;

use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Transformation\TransformationProcessor;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;

readonly class Converter
{
    public function __construct(
        private LibraryContainer $libraries,
        private Resolver $resolver,
        private TransformationProcessor $transformationProcessor,
        private ?LoggerInterface $logger = null,
        private ?LockFactory $lockFactory = null,
    ) {
    }

    public function convert(Media|string $media, ?string $libraryName = null, ?string $variationName = null, bool $force = false): void
    {
        if ($media instanceof Media) {
            if (null !== $libraryName && $libraryName !== $media->getLibrary()->getName()) {
                throw new \InvalidArgumentException(\sprintf('The media "%s" is stored in the library "%s", not in "%s"', $media->getPath(), $media->getLibrary()->getName(), $libraryName));
            }

            $path = $media->getPath();
            $libraryName = $media->getLibrary()->getName();
        } else {
            $path = $media;
            $media = $this->resolver->resolveMedia($path, $libraryName);
        }

        $variationContainer = $this->libraries->get($libraryName)->getVariationContainer();

        $variations = null === $variationName ? $variationContainer->list() : [$variationContainer->get($variationName)];

        foreach ($variations as $variation) {
            if (!$variation->canBeAppliedTo($media)) {
                $this->logger?->info(\sprintf(
                    'Variation "%s" cannot be applied to media "%s"',
                    $variation->getName(),
                    $media->getPath(),
                ));

                continue;
            }

            $mediaVariation = $variation->getForMedia(
                $media,
                $this->resolver->guessMediaVariationFormat($media, $variation, $libraryName),
            );
            $this->convertMediaVariation($mediaVariation, $force);
        }
    }

    public function convertMediaVariation(MediaVariation $mediaVariation, bool $force = true): ConversionResult
    {
        if (!$this->resolver->isMediaProcessable($mediaVariation->getMedia(), $mediaVariation->getVariation())) {
            return ConversionResult::NotProcessable;
        }

        if (!$force && $mediaVariation->isStored()) {
            return ConversionResult::AlreadyStored;
        }

        // another request may be generating the same variation
        $lock = $this->lockFactory?->createLock('joli_media_conversion_' . hash('xxh128', $mediaVariation->getMedia()->getLibrary()->getName() . '/' . $mediaVariation->getStoragePath()));
        $lock?->acquire(true);

        try {
            // a missing variation is remembered by the media variation, not by the storage
            if (!$force && $lock instanceof SharedLockInterface && $mediaVariation->getStorage()->isStored($mediaVariation->getMedia()->getPath(), $mediaVariation->getVariation())) {
                return ConversionResult::AlreadyStored;
            }

            $mediaVariation->store(
                $this->transformationProcessor->processMediaVariation($mediaVariation),
            );
        } finally {
            $lock?->release();
        }

        return ConversionResult::Stored;
    }

    public function convertIfMustStoreWhenGeneratingUrl(MediaVariation $mediaVariation): void
    {
        if ($mediaVariation->getStorage()->mustStoreWhenGeneratingUrl($mediaVariation)) {
            try {
                $this->convertMediaVariation($mediaVariation, false);
            } catch (\Exception $e) {
                // conversion failures must never make URL generation fatal
                $this->logger?->warning($e->getMessage(), ['exception' => $e]);
            }
        }
    }

    public function getMediaVariation(string $path, string $variationName, ?string $libraryName = null): ?MediaVariation
    {
        return $this->resolver->resolveMediaVariation($path, $variationName, $libraryName);
    }
}
