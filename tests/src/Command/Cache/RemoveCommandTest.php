<?php

namespace JoliCode\MediaBundle\Tests\Command\Cache;

use Imagine\Imagick\Imagine as ImagineImagine;
use JoliCode\MediaBundle\Command\Cache\PruneCommand;
use JoliCode\MediaBundle\Command\Cache\RemoveCommand;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Processor\Imagine;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Transformer\Resize;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use Symfony\Component\Console\Tester\CommandTester;

class RemoveCommandTest extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->processorContainer->add('imagine', new Imagine(new ImagineImagine()));
        $this->variation = new Variation(
            'thumbnail',
            null,
            new TransformerChain([new Resize(40, 30)]),
            processorContainer: $this->processorContainer,
        );

        foreach (['jpeg', 'tiff'] as $format) {
            $path = 'folder/test.' . $format;
            (new Media($path, $this->originalStorage))->store(self::getFixtureBinary($format));
            $this->converter->convert($path);
        }
    }

    public function testTheVariationsStoredInAnotherFormatAreRemoved(): void
    {
        $commandTester = new CommandTester(new RemoveCommand($this->libraries));
        $commandTester->execute(['--library' => 'default']);

        self::assertStringContainsString('thumbnail/folder/test.jpeg', $commandTester->getDisplay());
        self::assertStringContainsString('thumbnail/folder/test.c0aa05b5.jpeg', $commandTester->getDisplay());
        self::assertCount(2, $this->listCacheFiles());

        $commandTester->execute(['--library' => 'default', '--force' => true]);

        self::assertSame([], $this->listCacheFiles());
    }

    public function testTheVariationsStoredInAnotherFormatAreNotPruned(): void
    {
        $commandTester = new CommandTester(new PruneCommand($this->resolver, $this->libraries));
        $commandTester->execute(['--library' => 'default', '--force' => true]);

        self::assertCount(2, $this->listCacheFiles());
    }
}
