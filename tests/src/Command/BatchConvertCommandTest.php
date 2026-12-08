<?php

namespace JoliCode\MediaBundle\Tests\Command;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Command\BatchConvertCommand;
use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Message\GenerateVariations;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Tests\Conversion\RecordingMessageBus;
use JoliCode\MediaBundle\Tests\Conversion\VariationGenerationTestTrait;
use JoliCode\MediaBundle\Transformer\Resize;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class BatchConvertCommandTest extends BaseTestCase
{
    use VariationGenerationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        // use a variation with a transformer, so unmeasurable medias are rejected
        $this->variation = new Variation(
            'thumbnail',
            Format::WEBP,
            new TransformerChain([new Resize(400, 300)]),
        );
    }

    public function testBatchConvertReportsFailuresAndContinues(): void
    {
        $this->storeMedia('test/a.jpeg', self::getFixtureBinary('jpeg'));
        $this->storeMedia('test/broken.jpeg', new Binary('image/jpeg', 'jpeg', ''));
        $this->storeMedia('test/c.jpeg', self::getFixtureBinary('jpeg'));

        $commandTester = new CommandTester($this->createCommand());
        $exitCode = $commandTester->execute([
            '--library' => 'default',
        ]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertTrue($this->cacheStorage->has('test/a.jpeg', $this->variation));
        self::assertFalse($this->cacheStorage->has('test/broken.jpeg', $this->variation));
        self::assertTrue($this->cacheStorage->has('test/c.jpeg', $this->variation));
        self::assertStringContainsString('test/broken.jpeg', $commandTester->getDisplay());
        self::assertStringContainsString('Some files could not be converted', $commandTester->getDisplay());
    }

    public function testBatchConvertSucceeds(): void
    {
        $this->storeMedia('test/a.jpeg', self::getFixtureBinary('jpeg'));

        $commandTester = new CommandTester($this->createCommand());
        $exitCode = $commandTester->execute([
            '--library' => 'default',
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertTrue($this->cacheStorage->has('test/a.jpeg', $this->variation));
        self::assertStringContainsString('All the processable files have been converted', $commandTester->getDisplay());
    }

    public function testBatchConvertDispatchesTheAsynchronousVariations(): void
    {
        $bus = $this->createMessageBus();
        $copy = $this->createCopyVariation('copy');
        $this->useVariations(true, $copy);
        $this->storeMedia('test/a.png', self::getFixtureBinary('png'));

        $exitCode = (new CommandTester($this->createCommand($bus)))->execute(['--library' => 'default']);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertFalse($this->cacheStorage->has('test/a.png', $copy));
        self::assertEquals([
            new GenerateVariations('default', 'test/a.png', ['copy'], $this->originalStorage->getChecksum('test/a.png'), false),
        ], $bus->messages);
    }

    public function testBatchConvertGeneratesEveryVariationRightAwayWithTheSyncOption(): void
    {
        $bus = $this->createMessageBus();
        $copy = $this->createCopyVariation('copy');
        $this->useVariations(true, $copy);
        $this->storeMedia('test/a.png', self::getFixtureBinary('png'));

        $exitCode = (new CommandTester($this->createCommand($bus)))->execute(['--library' => 'default', '--sync' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertTrue($this->cacheStorage->has('test/a.png', $copy));
        self::assertSame([], $bus->messages);
    }

    private function createCommand(?RecordingMessageBus $bus = null): BatchConvertCommand
    {
        return new BatchConvertCommand(new VariationGenerator($this->converter, $this->resolver, messageBus: $bus), $this->libraries);
    }

    private function storeMedia(string $path, Binary $binary): void
    {
        $media = new Media($path, $this->originalStorage);
        $media->store($binary);
    }
}
