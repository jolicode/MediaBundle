<?php

namespace JoliCode\MediaBundle\Tests\Message;

use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Event\MediaEvents;
use JoliCode\MediaBundle\Event\PostStoreVariationsEvent;
use JoliCode\MediaBundle\Exception\UnprocessableMediaException;
use JoliCode\MediaBundle\Exception\VariationGenerationFailedException;
use JoliCode\MediaBundle\Message\GenerateVariations;
use JoliCode\MediaBundle\Message\GenerateVariationsHandler;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Tests\Conversion\RecordingMessageBus;
use JoliCode\MediaBundle\Tests\Conversion\VariationGenerationTestTrait;
use JoliCode\MediaBundle\Variation\Variation;
use Psr\Log\LogLevel;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

class GenerateVariationsHandlerTest extends BaseTestCase
{
    use VariationGenerationTestTrait;

    private BufferingLogger $logger;

    private RecordingMessageBus $bus;

    private Variation $copy;

    /** @var PostStoreVariationsEvent[] */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->logger = new BufferingLogger();
        $this->bus = $this->createMessageBus();
        $this->copy = $this->createCopyVariation('copy');
        $this->eventDispatcher->addListener(MediaEvents::POST_STORE_VARIATIONS, function (PostStoreVariationsEvent $event): void {
            $this->events[] = $event;
        });
    }

    protected function tearDown(): void
    {
        // the BufferingLogger prints the logs it still holds when destructed
        $this->logger->cleanLogs();

        parent::tearDown();
    }

    public function testTheVariationsOfTheMessageAreGenerated(): void
    {
        $other = $this->createCopyVariation('other');
        $this->useVariations(true, $this->copy, $other);
        $message = $this->createMedia(['copy']);

        $this->handle($message);

        self::assertTrue($this->cacheStorage->has('test.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('test.png', $other));
        self::assertCount(1, $this->events);
        self::assertSame(['copy'], $this->events[0]->variationNames);
    }

    public function testAVariationAlreadyStoredIsNotAnnouncedAgainWhenNotForced(): void
    {
        $this->useVariations(true, $this->copy);
        $message = $this->createMedia(['copy']);
        $this->handle($message);
        $this->events = [];

        $this->handle($message);

        self::assertSame([], $this->events);
    }

    public function testADeletedMediaFailsWithoutBeingRetried(): void
    {
        $this->useVariations(true, $this->copy);
        $message = $this->createMedia(['copy']);
        $this->originalStorage->delete('test.png');

        $this->assertUnrecoverable($message, 'was moved or deleted');

        self::assertFalse($this->cacheStorage->has('test.png', $this->copy));
    }

    public function testAMovedMediaFailsWithoutBeingRetried(): void
    {
        $this->useVariations(true, $this->copy);
        $message = $this->createMedia(['copy']);
        $this->originalStorage->move('test.png', 'moved.png');

        $this->assertUnrecoverable($message, 'was moved or deleted');

        self::assertFalse($this->cacheStorage->has('test.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('moved.png', $this->copy));
    }

    public function testAMediaReplacedBeforeTheMessageIsHandledFailsWithoutWritingAnything(): void
    {
        $this->useVariations(true, $this->copy);
        $message = $this->createMedia(['copy']);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));

        $this->assertUnrecoverable($message, 'was replaced');

        self::assertFalse($this->cacheStorage->has('test.png', $this->copy));
        // whatever replaced the media is in charge of generating its variations
        self::assertSame([], $this->bus->messages);
    }

    public function testAMediaReplacedWhileItsVariationsAreGeneratedIsGeneratedAgain(): void
    {
        $replacing = $this->createVariation('replacing', function (): void {
            $this->originalFilesystem->write($this->originalStorage->getStrategy()->getPath('test.png'), self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));
        });
        $this->useVariations(true, $this->copy, $replacing);
        $message = $this->createMedia(['copy', 'replacing']);

        $this->assertUnrecoverable($message, 'was replaced');

        // the variation generated before the replacement is generated again
        self::assertFalse($this->cacheStorage->has('test.png', $replacing));
        self::assertEquals([
            new GenerateVariations('default', 'test.png', ['copy', 'replacing'], $this->originalStorage->getChecksum('test.png'), true),
        ], $this->bus->messages);
        self::assertSame([], $this->events);
    }

    public function testAMediaDeletedWhileItsVariationsAreGeneratedLeavesNoOrphan(): void
    {
        $deleting = $this->createVariation('deleting', function (): void {
            $this->originalFilesystem->delete($this->originalStorage->getStrategy()->getPath('test.png'));
        });
        $this->useVariations(true, $this->copy, $deleting);
        $message = $this->createMedia(['copy', 'deleting']);

        $this->assertUnrecoverable($message, 'was moved or deleted');

        self::assertFalse($this->cacheStorage->has('test.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('test.png', $deleting));
        self::assertSame([], $this->bus->messages);
    }

    public function testAFailingVariationIsLoggedAndTheMessageRetried(): void
    {
        $failing = $this->createVariation('failing', static function (): void {
            throw new \RuntimeException('The storage timed out.');
        });
        $this->useVariations(true, $failing, $this->copy);
        $message = $this->createMedia(['failing', 'copy']);

        try {
            $this->handle($message);
            self::fail('The failure is thrown.');
        } catch (VariationGenerationFailedException $variationGenerationFailedException) {
            self::assertSame(['failing'], array_keys($variationGenerationFailedException->failures));
        }

        self::assertTrue($this->cacheStorage->has('test.png', $this->copy));
        self::assertSame(['copy'], $this->events[0]->variationNames);

        $logs = $this->logger->cleanLogs();
        self::assertCount(1, $logs);
        [$level, , $context] = $logs[0];
        self::assertSame(LogLevel::ERROR, $level);
        self::assertSame(['library' => 'default', 'path' => 'test.png', 'variation' => 'failing'], array_diff_key($context, ['exception' => true]));
    }

    public function testAMediaThatCannotBeProcessedIsNotRetried(): void
    {
        $unprocessable = $this->createVariation('unprocessable', static function (): void {
            throw new UnprocessableMediaException('test.png', 'default', 'unprocessable', 'image/png', 'png', 0, 'no processor can handle it');
        });
        $this->useVariations(true, $unprocessable);
        $message = $this->createMedia(['unprocessable']);

        $this->assertUnrecoverable($message, 'no processor can handle it');
    }

    public function testAVariationRemovedFromTheConfigurationIsSkipped(): void
    {
        $this->useVariations(true, $this->copy);
        $message = $this->createMedia(['removed', 'copy']);

        $this->handle($message);

        self::assertTrue($this->cacheStorage->has('test.png', $this->copy));
        self::assertSame(LogLevel::WARNING, $this->logger->cleanLogs()[0][0]);
    }

    public function testAnUnknownLibraryIsNotRetried(): void
    {
        $this->assertUnrecoverable(new GenerateVariations('unknown', 'test.png', ['copy'], 'checksum'), 'does not exist');
    }

    /**
     * @param string[] $variationNames
     */
    private function createMedia(array $variationNames): GenerateVariations
    {
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        return new GenerateVariations('default', 'test.png', $variationNames, $this->originalStorage->getChecksum('test.png'));
    }

    private function handle(GenerateVariations $message): void
    {
        $handler = new GenerateVariationsHandler(
            $this->converter,
            $this->resolver,
            $this->libraries,
            new VariationGenerator($this->converter, $this->resolver, logger: $this->logger),
            $this->bus,
            $this->eventDispatcher,
            $this->logger,
        );
        $handler($message);
    }

    private function assertUnrecoverable(GenerateVariations $message, string $reason): void
    {
        try {
            $this->handle($message);
            self::fail('The message fails.');
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            self::assertStringContainsString($reason, $unrecoverableMessageHandlingException->getMessage());
        }
    }
}
