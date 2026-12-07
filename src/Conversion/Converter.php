<?php

namespace JoliCode\MediaBundle\Conversion;

use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Transformation\Transformation;
use JoliCode\MediaBundle\Transformation\TransformationProcessor;
use Psr\Log\LoggerInterface;

readonly class Converter
{
    public function __construct(
        private LibraryContainer $libraries,
        private Resolver $resolver,
        private TransformationProcessor $transformationProcessor,
        private ?LoggerInterface $logger = null,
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

    /**
     * @param (\Closure(MediaVariation): void)|null $beforeStore called once the variation is generated, right
     *                                                           before it is stored: it may throw to prevent the write
     *
     * @return bool whether the variation file was written
     */
    public function convertMediaVariation(MediaVariation $mediaVariation, bool $force = true, ?\Closure $beforeStore = null): bool
    {
        if (!$this->resolver->isMediaProcessable($mediaVariation->getMedia(), $mediaVariation->getVariation())) {
            return false;
        }

        if (!$force && $mediaVariation->isStored()) {
            return false;
        }

        $transformation = new Transformation(
            $mediaVariation->getMedia()->getBinary(),
            $mediaVariation,
        );
        $binary = $this->transformationProcessor->process($transformation);

        if ($beforeStore instanceof \Closure) {
            $beforeStore($mediaVariation);
        }

        $mediaVariation->store($binary);

        return true;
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
