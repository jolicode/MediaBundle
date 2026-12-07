<?php

namespace JoliCode\MediaBundle\Tests\Event\Listener;

use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Event\Listener\StoreVariationsWhenCreatingMediaEventListener;
use JoliCode\MediaBundle\Event\MediaEvents;
use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Message\GenerateVariations;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Tests\Conversion\RecordingMessageBus;
use JoliCode\MediaBundle\Transformation\Transformation;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Transformer\TransformerInterface;
use JoliCode\MediaBundle\Variation\Variation;
use Psr\Log\LogLevel;
use Symfony\Component\ErrorHandler\BufferingLogger;

class StoreVariationsWhenCreatingMediaEventListenerTest extends BaseTestCase
{
    private BufferingLogger $logger;

    private RecordingMessageBus $bus;

    private Variation $copy;

    private Variation $failing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logger = new BufferingLogger();
        $this->bus = new RecordingMessageBus();
        // generated without any processor, so that the test does not depend on the binaries
        $this->copy = new Variation('copy', null, new TransformerChain([]));
        $this->failing = new Variation('failing', null, new TransformerChain([
            new class implements TransformerInterface {
                public function transform(Transformation $transformation): void
                {
                    throw new \RuntimeException('The conversion failed.');
                }
            },
        ]));

        $listener = new StoreVariationsWhenCreatingMediaEventListener(
            new VariationGenerator($this->converter, $this->resolver, $this->eventDispatcher, $this->bus, $this->logger),
            $this->logger,
        );
        $this->eventDispatcher->addListener(MediaEvents::POST_CREATE_MEDIA, $listener->onMediaPostCreate(...));
        $this->eventDispatcher->addListener(MediaEvents::POST_MOVE_MEDIA, $listener->onMediaPostMove(...));
        $this->eventDispatcher->addListener(MediaEvents::POST_MOVE_FOLDER, $listener->onFolderPostMove(...));
    }

    public function testNoVariationIsStoredByDefault(): void
    {
        $this->useVariations(false, $this->copy);

        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        self::assertFalse($this->cacheStorage->has('test.png', $this->copy));
    }

    public function testTheVariationsAreStoredOnCreate(): void
    {
        $this->useVariations(true, $this->copy);

        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        self::assertTrue($this->cacheStorage->has('test.png', $this->copy));
        self::assertSame([], $this->logger->cleanLogs());
    }

    public function testTheVariationsAreStoredAtTheNewPathOnMove(): void
    {
        $this->useVariations(true, $this->copy);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $this->originalStorage->move('test.png', 'folder/moved.png');

        self::assertTrue($this->cacheStorage->has('folder/moved.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('test.png', $this->copy));
    }

    public function testTheVariationsAreStoredAtTheNewPathsOnFolderMove(): void
    {
        $this->useVariations(true, $this->copy);
        $this->originalStorage->createMedia('folder/a.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));
        $this->originalStorage->createMedia('folder/sub/b.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $this->originalStorage->moveFolder('folder', 'moved');

        self::assertTrue($this->cacheStorage->has('moved/a.png', $this->copy));
        self::assertTrue($this->cacheStorage->has('moved/sub/b.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('folder/a.png', $this->copy));
    }

    public function testTheAsynchronousVariationsAreDispatched(): void
    {
        $deferred = new Variation('deferred', null, new TransformerChain([]), mustGenerateAsynchronously: true);
        $this->useVariations(true, $this->copy, $deferred);

        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        self::assertTrue($this->cacheStorage->has('test.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('test.png', $deferred));
        self::assertEquals([
            new GenerateVariations('default', 'test.png', ['deferred'], $this->originalStorage->getChecksum('test.png'), true),
        ], $this->bus->messages);
    }

    public function testAVariationCanEnableTheSettingThatTheLibraryDisables(): void
    {
        $enabled = new Variation('enabled', null, new TransformerChain([]), mustStoreWhenCreatingMedia: true);
        $this->useVariations(false, $this->copy, $enabled);

        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        self::assertTrue($this->cacheStorage->has('test.png', $enabled));
        self::assertFalse($this->cacheStorage->has('test.png', $this->copy));
    }

    public function testAVariationCanDisableTheSettingThatTheLibraryEnables(): void
    {
        $disabled = new Variation('disabled', null, new TransformerChain([]), mustStoreWhenCreatingMedia: false);
        $this->useVariations(true, $this->copy, $disabled);

        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        self::assertTrue($this->cacheStorage->has('test.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('test.png', $disabled));
    }

    public function testAFailingVariationIsLoggedAndDoesNotPreventTheOthersNorTheCreation(): void
    {
        $this->useVariations(true, $this->failing, $this->copy);

        $media = $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        self::assertSame('test.png', $media->getPath());
        self::assertTrue($this->originalStorage->has('test.png'));
        self::assertTrue($this->cacheStorage->has('test.png', $this->copy));
        self::assertFalse($this->cacheStorage->has('test.png', $this->failing));
        $this->assertFailureIsLogged('test.png');
    }

    public function testAFailingVariationIsLoggedAndDoesNotRollBackTheMove(): void
    {
        $this->useVariations(true, $this->failing, $this->copy);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));
        $this->logger->cleanLogs();

        $this->originalStorage->move('test.png', 'folder/moved.png');

        self::assertTrue($this->originalStorage->has('folder/moved.png'));
        self::assertFalse($this->originalStorage->has('test.png'));
        self::assertTrue($this->cacheStorage->has('folder/moved.png', $this->copy));
        $this->assertFailureIsLogged('folder/moved.png');
    }

    public function testAFailingVariationIsLoggedAndDoesNotRollBackTheFolderMove(): void
    {
        $this->useVariations(true, $this->failing, $this->copy);
        $this->originalStorage->createMedia('folder/test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));
        $this->logger->cleanLogs();

        $this->originalStorage->moveFolder('folder', 'moved');

        self::assertTrue($this->originalStorage->has('moved/test.png'));
        self::assertTrue($this->cacheStorage->has('moved/test.png', $this->copy));
        $this->assertFailureIsLogged('moved/test.png');
    }

    public function testAMediaThatCannotBeProcessedIsCreatedWithoutVariations(): void
    {
        $this->useVariations(true, $this->copy);

        $this->originalStorage->createMedia('document.txt', 'not an image');

        self::assertTrue($this->originalStorage->has('document.txt'));
        self::assertFalse($this->cacheStorage->has('document.txt', $this->copy));
    }

    private function useVariations(bool $mustStoreWhenCreatingMedia, Variation ...$variations): void
    {
        $this->cacheStorage = $this->createCacheStorage('default', $this->cacheFilesystem, '/cache', $this->urlGenerator, mustStoreWhenCreatingMedia: $mustStoreWhenCreatingMedia);
        $this->library = new Library(
            'default',
            $this->originalStorage,
            $this->cacheStorage,
            $this->createVariationContainer($this->cacheStorage, array_combine(
                array_map(static fn (Variation $variation): string => $variation->getName(), $variations),
                array_map(static fn (Variation $variation): \Closure => static fn (): Variation => $variation, $variations),
            )),
        );
    }

    private function assertFailureIsLogged(string $path): void
    {
        $logs = $this->logger->cleanLogs();

        self::assertCount(1, $logs);
        [$level, $message, $context] = $logs[0];
        self::assertSame(LogLevel::ERROR, $level);
        self::assertStringContainsString('The conversion failed.', $message);
        self::assertSame('default', $context['library']);
        self::assertSame($path, $context['path']);
        self::assertSame('failing', $context['variation']);
        self::assertInstanceOf(\RuntimeException::class, $context['exception']);
    }
}
