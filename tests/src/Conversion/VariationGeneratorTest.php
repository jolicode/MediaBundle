<?php

namespace JoliCode\MediaBundle\Tests\Conversion;

use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Event\MediaEvents;
use JoliCode\MediaBundle\Event\PostStoreVariationsEvent;
use JoliCode\MediaBundle\Exception\VariationGenerationFailedException;
use JoliCode\MediaBundle\Message\GenerateVariations;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use Psr\Log\LogLevel;
use Symfony\Component\ErrorHandler\BufferingLogger;

class VariationGeneratorTest extends BaseTestCase
{
    use VariationGenerationTestTrait;

    private BufferingLogger $logger;

    /** @var PostStoreVariationsEvent[] */
    private array $events = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->logger = new BufferingLogger();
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

    public function testWithoutABusEveryVariationIsGeneratedRightAway(): void
    {
        $copy = $this->createCopyVariation('copy');
        $this->useVariations(true, $copy);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $result = $this->createGenerator()->generate('test.png');

        self::assertSame(['copy'], $result->stored);
        self::assertSame([], $result->dispatched);
        self::assertTrue($this->cacheStorage->has('test.png', $copy));
    }

    public function testTheAsynchronousVariationsAreDispatchedInASingleMessage(): void
    {
        $bus = $this->createMessageBus();
        $copy = $this->createCopyVariation('copy');
        $deferred = $this->createCopyVariation('deferred', mustGenerateAsynchronously: true);
        $alsoDeferred = $this->createCopyVariation('also-deferred', mustGenerateAsynchronously: true);
        $this->useVariations(false, $copy, $deferred, $alsoDeferred);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $result = $this->createGenerator($bus)->generate('test.png', force: true);

        self::assertSame(['copy'], $result->stored);
        self::assertSame(['deferred', 'also-deferred'], $result->dispatched);
        self::assertTrue($this->cacheStorage->has('test.png', $copy));
        self::assertFalse($this->cacheStorage->has('test.png', $deferred));
        self::assertEquals([
            new GenerateVariations('default', 'test.png', ['deferred', 'also-deferred'], $this->originalStorage->getChecksum('test.png'), true),
        ], $bus->messages);
    }

    public function testAVariationCanBeGeneratedRightAwayInALibraryThatDefersThem(): void
    {
        $bus = $this->createMessageBus();
        $thumbnail = $this->createCopyVariation('thumbnail', mustGenerateAsynchronously: false);
        $this->useVariations(true, $thumbnail, $this->createCopyVariation('large'));
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $result = $this->createGenerator($bus)->generate('test.png');

        self::assertSame(['thumbnail'], $result->stored);
        self::assertSame(['large'], $result->dispatched);
    }

    public function testEveryVariationCanBeGeneratedRightAway(): void
    {
        $bus = $this->createMessageBus();
        $this->useVariations(true, $this->createCopyVariation('copy'));
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $result = $this->createGenerator($bus)->generate('test.png', allowAsynchronous: false);

        self::assertSame(['copy'], $result->stored);
        self::assertSame([], $bus->messages);
    }

    public function testOnlyTheGivenVariationsAreGenerated(): void
    {
        $copy = $this->createCopyVariation('copy');
        $other = $this->createCopyVariation('other');
        $this->useVariations(false, $copy, $other);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $this->createGenerator()->generate('test.png', variationNames: ['other']);

        self::assertFalse($this->cacheStorage->has('test.png', $copy));
        self::assertTrue($this->cacheStorage->has('test.png', $other));
    }

    public function testAnEventListsTheStoredVariations(): void
    {
        $this->useVariations(false, $this->createCopyVariation('copy'), $this->createCopyVariation('deferred', mustGenerateAsynchronously: true));
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $this->createGenerator($this->createMessageBus())->generate('test.png');

        self::assertCount(1, $this->events);
        self::assertSame($this->originalStorage, $this->events[0]->originalStorage);
        self::assertSame('test.png', $this->events[0]->path);
        self::assertSame(['copy'], $this->events[0]->variationNames);
    }

    public function testAVariationAlreadyStoredIsNeitherListedNorAnnouncedUnlessForced(): void
    {
        $this->useVariations(false, $this->createCopyVariation('copy'));
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));
        $generator = $this->createGenerator();
        $generator->generate('test.png');

        $this->events = [];

        self::assertSame([], $generator->generate('test.png')->stored);
        self::assertSame([], $this->events);

        self::assertSame(['copy'], $generator->generate('test.png', force: true)->stored);
        self::assertSame([['copy']], array_map(static fn (PostStoreVariationsEvent $event): array => $event->variationNames, $this->events));
    }

    public function testAFailingVariationIsLoggedAndThrownOnceTheOthersAreGenerated(): void
    {
        $copy = $this->createCopyVariation('copy');
        $failing = $this->createVariation('failing', static function (): void {
            throw new \RuntimeException('The conversion failed.');
        });
        $this->useVariations(false, $failing, $copy);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        try {
            $this->createGenerator()->generate('test.png');
            self::fail('The failure is thrown.');
        } catch (VariationGenerationFailedException $variationGenerationFailedException) {
            self::assertSame(['failing'], array_keys($variationGenerationFailedException->failures));
            self::assertStringContainsString('The conversion failed.', $variationGenerationFailedException->getMessage());
        }

        self::assertTrue($this->cacheStorage->has('test.png', $copy));
        self::assertSame(['copy'], $this->events[0]->variationNames);

        $logs = $this->logger->cleanLogs();
        self::assertCount(1, $logs);
        [$level, , $context] = $logs[0];
        self::assertSame(LogLevel::ERROR, $level);
        self::assertSame(['library' => 'default', 'path' => 'test.png', 'variation' => 'failing'], array_diff_key($context, ['exception' => true]));
    }

    public function testAMediaThatCannotBeProcessedGetsNoVariation(): void
    {
        $bus = $this->createMessageBus();
        $this->useVariations(true, $this->createCopyVariation('copy'));
        $this->originalStorage->createMedia('document.txt', 'not an image');

        $result = $this->createGenerator($bus)->generate('document.txt');

        self::assertSame([], $result->stored);
        self::assertSame([], $result->dispatched);
        self::assertSame([], $bus->messages);
    }

    private function createGenerator(?RecordingMessageBus $bus = null): VariationGenerator
    {
        return new VariationGenerator($this->converter, $this->resolver, $this->eventDispatcher, $bus, $this->logger);
    }
}
