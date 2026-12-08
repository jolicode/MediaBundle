<?php

namespace JoliCode\MediaBundle\Tests\Message;

use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Message\GenerateVariations;
use JoliCode\MediaBundle\Tests\Application\Kernel;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

class AsynchronousGenerationWiringTest extends KernelTestCase
{
    public function testTheVariationsAreGeneratedThroughTheConfiguredBus(): void
    {
        $container = static::getContainer();
        /** @var LibraryContainer $libraries */
        $libraries = $container->get('joli_media.library_container');
        $library = $libraries->get('async_generation');
        /** @var VariationGenerator $generator */
        $generator = $container->get(VariationGenerator::class);
        /** @var InMemoryTransport $transport */
        $transport = $container->get('messenger.transport.async');

        $library->getOriginalStorage()->createMedia('test.png', BaseTestCase::getFixtureBinaryContent(BaseTestCase::PNG_FIXTURE_PATH));
        $result = $generator->generate('test.png', 'async_generation');

        self::assertSame(['variation-immediate'], $result->stored);
        self::assertEqualsCanonicalizing(['variation-deferred', 'variation-deferred-2x'], $result->dispatched);
        self::assertTrue($library->getCacheStorage()->has('test.png', $library->getVariation('variation-immediate')));
        self::assertFalse($library->getCacheStorage()->has('test.png', $library->getVariation('variation-deferred')));

        $envelopes = $transport->getSent();
        self::assertCount(1, $envelopes);
        self::assertInstanceOf(GenerateVariations::class, $envelopes[0]->getMessage());

        // handled as a worker would
        /** @var MessageBusInterface $bus */
        $bus = $container->get('messenger.default_bus');
        $bus->dispatch((new Envelope($envelopes[0]->getMessage()))->with(new ReceivedStamp('async')));

        self::assertTrue($library->getCacheStorage()->has('test.png', $library->getVariation('variation-deferred')));
        self::assertTrue($library->getCacheStorage()->has('test.png', $library->getVariation('variation-deferred-2x')));
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }
}
