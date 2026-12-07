<?php

namespace JoliCode\MediaBundle\Message;

use JoliCode\MediaBundle\Conversion\Converter;
use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Event\MediaEvents;
use JoliCode\MediaBundle\Event\PostStoreVariationsEvent;
use JoliCode\MediaBundle\Exception\MediaNotFoundException;
use JoliCode\MediaBundle\Exception\UnprocessableMediaException;
use JoliCode\MediaBundle\Exception\VariationGenerationFailedException;
use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Variation\Variation;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Generates the variations a GenerateVariations message asks for.
 *
 * The media may be moved, deleted or replaced while the message waits in the
 * transport or while it is being handled. The handler checks the original file
 * against the checksum the message carries before generating the variations,
 * before writing each of them, and once the last one is written, as the
 * storage backend cannot compare and write in a single operation:
 *
 * - when the media is stale before anything is written, nothing is written;
 * - when it was moved or deleted after some variations were written, they are
 *   deleted, as they would be left orphaned at the previous path;
 * - when it was replaced after some variations were written, a new message is
 *   dispatched for the replacing media, so that the last write matches it.
 *
 * In every case, the message fails without being retried.
 */
readonly class GenerateVariationsHandler
{
    public function __construct(
        private Converter $converter,
        private Resolver $resolver,
        private LibraryContainer $libraries,
        private VariationGenerator $variationGenerator,
        private MessageBusInterface $messageBus,
        private ?EventDispatcherInterface $eventDispatcher = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(GenerateVariations $message): void
    {
        if (!$this->libraries->has($message->libraryName)) {
            throw new UnrecoverableMessageHandlingException(\sprintf('The library "%s" does not exist.', $message->libraryName));
        }

        $library = $this->libraries->get($message->libraryName);

        try {
            $this->assertNotStale($library, $message);
        } catch (StaleMediaException $staleMediaException) {
            throw new UnrecoverableMessageHandlingException($staleMediaException->getMessage(), $staleMediaException->getCode(), previous: $staleMediaException);
        }

        $media = $this->resolver->resolveMedia($message->path, $message->libraryName);
        $stored = [];
        $failures = [];

        try {
            foreach ($message->variationNames as $variationName) {
                $variation = $this->getVariation($library, $variationName);

                if (!$variation instanceof Variation || !$variation->canBeAppliedTo($media)) {
                    continue;
                }

                try {
                    $written = $this->converter->convertMediaVariation(
                        $variation->getForMedia($media, $this->resolver->guessMediaVariationFormat($media, $variation, $message->libraryName)),
                        $message->force,
                        fn (): null => $this->assertNotStale($library, $message),
                    );

                    if ($written) {
                        $stored[] = $variationName;
                    }
                } catch (StaleMediaException $exception) {
                    throw $exception;
                } catch (\Exception $exception) {
                    $failures[$variationName] = $exception;
                    $this->variationGenerator->logFailure($message->libraryName, $message->path, $variationName, $exception);
                }
            }

            // the media may have changed between the last check and the last write
            $this->assertNotStale($library, $message);
        } catch (StaleMediaException $staleMediaException) {
            $this->discardStaleVariations($library, $message, $stored, $staleMediaException);

            throw new UnrecoverableMessageHandlingException($staleMediaException->getMessage(), $staleMediaException->getCode(), previous: $staleMediaException);
        }

        if ([] !== $stored) {
            $this->eventDispatcher?->dispatch(
                new PostStoreVariationsEvent($library->getOriginalStorage(), $message->path, $stored),
                MediaEvents::POST_STORE_VARIATIONS,
            );
        }

        if ([] === $failures) {
            return;
        }

        $variationGenerationFailedException = new VariationGenerationFailedException($message->libraryName, $message->path, $failures);

        // a media that no processor can handle would fail the same way on every retry
        if ([] === array_filter($failures, static fn (\Throwable $failure): bool => !$failure instanceof UnprocessableMediaException)) {
            throw new UnrecoverableMessageHandlingException($variationGenerationFailedException->getMessage(), $variationGenerationFailedException->getCode(), previous: $variationGenerationFailedException);
        }

        throw $variationGenerationFailedException;
    }

    /**
     * @throws StaleMediaException
     */
    private function assertNotStale(Library $library, GenerateVariations $message): null
    {
        try {
            $checksum = $library->getOriginalStorage()->getChecksum($message->path);
        } catch (MediaNotFoundException) {
            throw new StaleMediaException($message, null);
        }

        if ($checksum !== $message->checksum) {
            throw new StaleMediaException($message, $checksum);
        }

        return null;
    }

    /**
     * @param string[] $stored the variations this message has written
     */
    private function discardStaleVariations(Library $library, GenerateVariations $message, array $stored, StaleMediaException $exception): void
    {
        if ([] === $stored) {
            return;
        }

        if (null === $exception->checksum) {
            // nothing else targets the previous path of a moved or deleted media
            foreach ($stored as $variationName) {
                $variation = $this->getVariation($library, $variationName);

                if ($variation instanceof Variation) {
                    $library->getCacheStorage()->delete($message->path, $variation);
                }
            }

            return;
        }

        // the variations written may have overwritten those of the replacing
        // media, so they are generated again from it
        $this->messageBus->dispatch(new GenerateVariations(
            $message->libraryName,
            $message->path,
            $message->variationNames,
            $exception->checksum,
            true,
        ));
        $this->logger?->info(\sprintf('The media "%s" of the library "%s" was replaced while its variations were generated: they are generated again.', $message->path, $message->libraryName));
    }

    private function getVariation(Library $library, string $variationName): ?Variation
    {
        if (!$library->getVariationContainer()->has($variationName)) {
            // removed from the configuration since the message was dispatched
            $this->logger?->warning(\sprintf('The variation "%s" of the library "%s" does not exist anymore.', $variationName, $library->getName()));

            return null;
        }

        return $library->getVariationContainer()->get($variationName);
    }
}
