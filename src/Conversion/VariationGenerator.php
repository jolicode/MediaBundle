<?php

namespace JoliCode\MediaBundle\Conversion;

use JoliCode\MediaBundle\Event\MediaEvents;
use JoliCode\MediaBundle\Event\PostStoreVariationsEvent;
use JoliCode\MediaBundle\Exception\VariationGenerationFailedException;
use JoliCode\MediaBundle\Message\GenerateVariations;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Variation\Variation;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The single entry point deciding, for each variation of a media, whether it
 * is generated right away or handed over to the Messenger bus, following the
 * generate_asynchronously setting of the library and of the variation.
 */
readonly class VariationGenerator
{
    public function __construct(
        private Converter $converter,
        private Resolver $resolver,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ?MessageBusInterface $messageBus = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Generates the variations of a media, each one on its own: a failure is
     * logged, and thrown once every other variation has been handled.
     *
     * @param string[]|null $variationNames    the variations to generate, all those of the library when null
     * @param bool          $force             whether to generate the variations that are already stored
     * @param bool          $allowAsynchronous false to generate every variation right away, whatever the settings
     *
     * @throws VariationGenerationFailedException
     */
    public function generate(
        Media|string $media,
        ?string $libraryName = null,
        ?array $variationNames = null,
        bool $force = false,
        bool $allowAsynchronous = true,
    ): VariationGenerationResult {
        $media = $this->resolver->resolveMedia($media, $libraryName);
        $library = $media->getLibrary();
        $libraryName = $library->getName();
        $variationContainer = $library->getVariationContainer();
        $variations = null === $variationNames
            ? iterator_to_array($variationContainer->list(), false)
            : array_map($variationContainer->get(...), $variationNames);
        // the variations that would never be generated, such as those of a PDF file, are left out
        $variations = array_filter(
            $variations,
            fn (Variation $variation): bool => $variation->canBeAppliedTo($media) && $this->resolver->isMediaProcessable($media, $variation),
        );

        $asynchronous = [];
        $synchronous = [];

        foreach ($variations as $variation) {
            if ($allowAsynchronous && $this->messageBus instanceof MessageBusInterface && $library->getCacheStorage()->mustGenerateAsynchronously($variation)) {
                $asynchronous[] = $variation->getName();
            } else {
                $synchronous[] = $variation;
            }
        }

        if ([] !== $asynchronous) {
            $this->messageBus?->dispatch(new GenerateVariations(
                $libraryName,
                $media->getPath(),
                $asynchronous,
                $library->getOriginalStorage()->getChecksum($media->getPath()),
                $force,
            ));
        }

        $stored = [];
        $failures = [];

        foreach ($synchronous as $variation) {
            try {
                $mediaVariation = $variation->getForMedia($media, $this->resolver->guessMediaVariationFormat($media, $variation, $libraryName));

                if (ConversionResult::Stored === $this->converter->convertMediaVariation($mediaVariation, $force)) {
                    $stored[] = $variation->getName();
                }
            } catch (\Throwable $exception) {
                $failures[$variation->getName()] = $exception;
                $this->logFailure($libraryName, $media->getPath(), $variation->getName(), $exception);
            }
        }

        if ([] !== $stored) {
            $this->eventDispatcher?->dispatch(
                new PostStoreVariationsEvent($library->getOriginalStorage(), $media->getPath(), $stored),
                MediaEvents::POST_STORE_VARIATIONS,
            );
        }

        if ([] !== $failures) {
            throw new VariationGenerationFailedException($libraryName, $media->getPath(), $failures);
        }

        return new VariationGenerationResult($stored, $asynchronous);
    }

    /**
     * The failures are logged the same way, whether the variation is generated
     * right away or by a worker, so that the logs are the one place to look for
     * them.
     */
    public function logFailure(string $libraryName, string $path, string $variationName, \Throwable $exception): void
    {
        $this->logger?->error(\sprintf('Unable to generate the variation "%s" of the media "%s" in the library "%s": %s', $variationName, $path, $libraryName, $exception->getMessage()), [
            'library' => $libraryName,
            'path' => $path,
            'variation' => $variationName,
            'exception' => $exception,
        ]);
    }
}
