<?php

namespace JoliCode\MediaBundle\Tests\Command;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Command\ConvertCommand;
use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Tests\Conversion\VariationGenerationTestTrait;
use JoliCode\MediaBundle\Transformer\Resize;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class ConvertCommandTest extends BaseTestCase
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

    public function testConvertContinuesAfterUnprocessableMedia(): void
    {
        $this->storeMedia('test/a.jpeg', self::getFixtureBinary('jpeg'));
        $this->storeMedia('test/broken.jpeg', new Binary('image/jpeg', 'jpeg', ''));
        $this->storeMedia('test/c.jpeg', self::getFixtureBinary('jpeg'));

        $commandTester = new CommandTester(new ConvertCommand(new VariationGenerator($this->converter, $this->resolver), $this->libraries));
        $exitCode = $commandTester->execute([
            'filename' => ['test/a.jpeg', 'test/broken.jpeg', 'test/c.jpeg'],
        ]);

        // the failure is reported, but the other files of the chunk are still converted
        self::assertSame(Command::FAILURE, $exitCode);
        self::assertTrue($this->cacheStorage->has('test/a.jpeg', $this->variation));
        self::assertFalse($this->cacheStorage->has('test/broken.jpeg', $this->variation));
        self::assertTrue($this->cacheStorage->has('test/c.jpeg', $this->variation));
        self::assertStringContainsString('test/broken.jpeg', $commandTester->getDisplay());
        self::assertStringContainsString('default', $commandTester->getDisplay());
    }

    public function testConvertSucceeds(): void
    {
        $this->storeMedia('test/a.jpeg', self::getFixtureBinary('jpeg'));

        $commandTester = new CommandTester(new ConvertCommand(new VariationGenerator($this->converter, $this->resolver), $this->libraries));
        $exitCode = $commandTester->execute([
            'filename' => ['test/a.jpeg'],
        ]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertTrue($this->cacheStorage->has('test/a.jpeg', $this->variation));
    }

    public function testTheAsynchronousVariationsAreDispatched(): void
    {
        $bus = $this->createMessageBus();
        $this->useVariations(true, $this->createCopyVariation('copy'));
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $commandTester = new CommandTester(new ConvertCommand(new VariationGenerator($this->converter, $this->resolver, messageBus: $bus), $this->libraries));
        $exitCode = $commandTester->execute(['filename' => ['test.png']]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertCount(1, $bus->messages);
        // the message wraps at the terminal width
        self::assertMatchesRegularExpression('/1\s+variation\(s\)\s+has\s+been\s+dispatched/', $commandTester->getDisplay());
    }

    public function testTheSyncOptionGeneratesEveryVariationRightAway(): void
    {
        $bus = $this->createMessageBus();
        $copy = $this->createCopyVariation('copy');
        $this->useVariations(true, $copy);
        $this->originalStorage->createMedia('test.png', self::getFixtureBinaryContent(self::PNG_FIXTURE_PATH));

        $commandTester = new CommandTester(new ConvertCommand(new VariationGenerator($this->converter, $this->resolver, messageBus: $bus), $this->libraries));
        $exitCode = $commandTester->execute(['filename' => ['test.png'], '--sync' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame([], $bus->messages);
        self::assertTrue($this->cacheStorage->has('test.png', $copy));
    }

    private function storeMedia(string $path, Binary $binary): void
    {
        $media = new Media($path, $this->originalStorage);
        $media->store($binary);
    }
}
