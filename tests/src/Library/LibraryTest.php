<?php

namespace JoliCode\MediaBundle\Tests\Library;

use Imagine\Imagick\Imagine as ImagineImagine;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\PreProcessor\HeifPreProcessor;
use JoliCode\MediaBundle\Processor\Imagine;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Transformer\Resize;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ServiceLocator;

class LibraryTest extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->processorContainer->add('imagine', new Imagine(new ImagineImagine()));
        $this->variation = new Variation(
            'thumbnail',
            null,
            new TransformerChain([new Resize(40, 30)]),
            preProcessors: new ServiceLocator([
                HeifPreProcessor::class => static fn (): HeifPreProcessor => new HeifPreProcessor(new ImagineImagine()),
            ]),
            processorContainer: $this->processorContainer,
        );
    }

    #[DataProvider('provideFormats')]
    public function testDeleteAllVariationsDeletesTheVariationsStoredInAnotherFormat(string $format): void
    {
        $path = 'folder/test.' . $format;
        (new Media($path, $this->originalStorage))->store(self::getFixtureBinary($format));
        $mediaVariation = $this->resolver->resolveMediaVariation($path, 'thumbnail');
        self::assertInstanceOf(MediaVariation::class, $mediaVariation);
        $this->converter->convertMediaVariation($mediaVariation);
        self::assertCount(1, $this->listCacheFiles());

        $this->library->deleteAllVariations($path);

        self::assertSame([], $this->listCacheFiles());
    }

    #[DataProvider('provideFormats')]
    public function testAVariationIsStoredAtTheSamePathHoweverItIsCreated(string $format): void
    {
        $path = 'folder/test.' . $format;
        (new Media($path, $this->originalStorage))->store(self::getFixtureBinary($format));

        $resolved = $this->resolver->resolveMediaVariation($path, 'thumbnail');
        self::assertInstanceOf(MediaVariation::class, $resolved);

        self::assertSame(
            $resolved->getStoragePath(),
            (new Media($path, $this->originalStorage))->createVariation('thumbnail')->getStoragePath(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideFormats(): iterable
    {
        yield 'heif' => ['heif'];
        yield 'jpeg' => ['jpeg'];
        yield 'tiff' => ['tiff'];
    }
}
