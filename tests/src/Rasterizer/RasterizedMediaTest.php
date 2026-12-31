<?php

namespace JoliCode\MediaBundle\Tests\Rasterizer;

use Imagine\Imagick\Imagine as ImagineImagine;
use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Command\Cache\PruneCommand;
use JoliCode\MediaBundle\Conversion\ConversionResult;
use JoliCode\MediaBundle\Conversion\Converter;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Exception\RasterizationTimedOutException;
use JoliCode\MediaBundle\Exception\RasterizerUnavailableException;
use JoliCode\MediaBundle\Exception\UnprocessableMediaException;
use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\PostProcessor\PostProcessorContainer;
use JoliCode\MediaBundle\Processor\Imagine;
use JoliCode\MediaBundle\Processor\ProcessorContainer;
use JoliCode\MediaBundle\Rasterizer\RasterizerInterface;
use JoliCode\MediaBundle\Rasterizer\VideoRasterizer;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Transformation\TransformationProcessor;
use JoliCode\MediaBundle\Transformer\Resize;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Process\ExecutableFinder;

class RasterizedMediaTest extends BaseTestCase
{
    private const VIDEO_PATH = 'folder/video.mp4';

    // the path of the video ends up in the name of its variations
    private const VARIATION_PATH = 'folder/video.6f0ab1e7.jpeg';

    private StubRasterizer $rasterizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rasterizer = new StubRasterizer(self::getFixtureBinary('jpeg'));
        $this->useRasterizer($this->rasterizer);
        (new Media(self::VIDEO_PATH, $this->originalStorage))->store($this->getVideoBinary());
    }

    public function testAMediaIsOnlyProcessableWithItsRasterizer(): void
    {
        $media = $this->resolver->resolveMedia(self::VIDEO_PATH);

        self::assertSame('mp4', $media->getFormat());
        self::assertTrue($this->resolver->isMediaProcessable($media));
        self::assertTrue($this->resolver->isMediaProcessable($media, 'thumbnail'));
        self::assertTrue($this->resolver->isPathProcessable(self::VIDEO_PATH));
        self::assertFalse($this->resolver->isPathProcessable('folder/document.pdf'));

        $this->useRasterizer();

        self::assertFalse($this->resolver->isMediaProcessable($media));
        self::assertFalse($this->resolver->isPathProcessable(self::VIDEO_PATH));
        self::assertNull($this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail'));
    }

    public function testAProcessorTakesPrecedenceOverARasterizer(): void
    {
        $this->useRasterizer(new StubRasterizer(self::getFixtureBinary('png'), ['jpeg', 'mp4'], Format::PNG));

        self::assertNull($this->processorContainer->getRasterizer('jpeg'));
        self::assertSame('jpeg', $this->processorContainer->getProcessedFormat('jpeg'));
        self::assertInstanceOf(RasterizerInterface::class, $this->processorContainer->getRasterizer('mp4'));
        self::assertSame('png', $this->processorContainer->getProcessedFormat('mp4'));
    }

    public function testTheVariationsAreStoredInTheFormatOfTheRasterizer(): void
    {
        $resolved = $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail');
        $created = (new Media(self::VIDEO_PATH, $this->originalStorage))->createVariation('thumbnail');

        self::assertInstanceOf(MediaVariation::class, $resolved);
        self::assertSame('thumbnail/' . self::VARIATION_PATH, $resolved->getStoragePath());
        self::assertSame('thumbnail/' . self::VARIATION_PATH, $created->getStoragePath());
        self::assertSame(
            'thumbnail-webp/folder/video.6f0ab1e7.webp',
            $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail-webp')?->getStoragePath(),
        );
        // none of this needs the video itself
        self::assertSame([], $this->rasterizer->rasterized);
    }

    public function testTheUrlOfAVariationResolvesToItsMedia(): void
    {
        $mediaVariation = $this->resolver->resolveMediaVariation(self::VARIATION_PATH, 'thumbnail');

        self::assertInstanceOf(MediaVariation::class, $mediaVariation);
        self::assertSame(self::VIDEO_PATH, $mediaVariation->getMedia()->getPath());
        self::assertSame(Format::JPEG, $mediaVariation->getVariation()->getFormat());
    }

    public function testTheVariationsAreGeneratedFromTheRasterizedMedia(): void
    {
        $this->converter->convert(self::VIDEO_PATH);

        $thumbnail = $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail');
        $webpThumbnail = $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail-webp');

        self::assertSame([self::VIDEO_PATH], $this->rasterizer->rasterized);
        self::assertTrue($thumbnail?->isStored());
        self::assertSame('image/jpeg', $thumbnail->getMimeType());
        self::assertSame(['height' => 30, 'width' => 40], $thumbnail->getPixelDimensions());
        self::assertTrue($webpThumbnail?->isStored());
        self::assertSame('image/webp', $webpThumbnail->getMimeType());
    }

    public function testTheVariationsAreDeletedWithTheirMedia(): void
    {
        $this->converter->convert(self::VIDEO_PATH);
        self::assertCount(2, $this->listCacheFiles());

        (new CommandTester(new PruneCommand($this->resolver, $this->libraries)))->execute(['--force' => true]);
        self::assertCount(2, $this->listCacheFiles());

        $this->originalStorage->delete(self::VIDEO_PATH);

        self::assertSame([], $this->listCacheFiles());
    }

    public function testAMediaIsRasterizedOnceForAllItsVariations(): void
    {
        $this->converter->convert(self::VIDEO_PATH);
        $this->converter->convert(self::VIDEO_PATH, force: true);

        self::assertSame([self::VIDEO_PATH], $this->rasterizer->rasterized);
        self::assertTrue($this->processorContainer->isRasterized($this->resolver->resolveMedia(self::VIDEO_PATH)));
    }

    public function testAFailedRasterizationMakesTheMediaUnprocessable(): void
    {
        $cache = new ArrayAdapter();
        $rasterizer = new StubRasterizer(null);
        $this->useRasterizer($rasterizer, cache: $cache);
        $mediaVariation = $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail');
        self::assertInstanceOf(MediaVariation::class, $mediaVariation);

        try {
            $this->converter->convertMediaVariation($mediaVariation);
            self::fail('The conversion should have failed.');
        } catch (UnprocessableMediaException $unprocessableMediaException) {
            self::assertStringContainsString('"folder/video.mp4"', $unprocessableMediaException->getMessage());
            self::assertStringContainsString('"thumbnail"', $unprocessableMediaException->getMessage());
            self::assertInstanceOf(RasterizationFailedException::class, $unprocessableMediaException->getPrevious());
        }

        self::assertSame([], $this->listCacheFiles());
        self::assertTrue($this->processorContainer->hasRasterizationFailed($mediaVariation->getMedia()));
        self::assertFalse($this->resolver->isMediaProcessable($mediaVariation->getMedia(), 'thumbnail'));
        self::assertSame(ConversionResult::NotProcessable, $this->converter->convertMediaVariation($mediaVariation));

        // the failure is remembered by the cache, until the media changes
        $this->useRasterizer($rasterizer, cache: $cache);
        self::assertFalse($this->resolver->isMediaProcessable($this->resolver->resolveMedia(self::VIDEO_PATH)));
        self::assertSame([self::VIDEO_PATH], $rasterizer->rasterized);

        sleep(1);
        (new Media(self::VIDEO_PATH, $this->originalStorage))->store($this->getVideoBinary());
        $this->useRasterizer($rasterizer, cache: $cache);
        self::assertTrue($this->resolver->isMediaProcessable($this->resolver->resolveMedia(self::VIDEO_PATH)));
    }

    public function testATimedOutRasterizationIsRemembered(): void
    {
        $cache = new ArrayAdapter();
        $media = $this->resolver->resolveMedia(self::VIDEO_PATH);
        $this->useRasterizer(new StubRasterizer(new RasterizationTimedOutException($media, 'stub', 'too long')), cache: $cache);

        $this->expectException(UnprocessableMediaException::class);

        try {
            $this->converter->convert(self::VIDEO_PATH);
        } finally {
            $this->useRasterizer($this->rasterizer, cache: $cache);
            self::assertFalse($this->resolver->isMediaProcessable($this->resolver->resolveMedia(self::VIDEO_PATH)));
        }
    }

    public function testAResetForgetsTheFailuresKeptInMemory(): void
    {
        $cache = new ArrayAdapter();
        $this->useRasterizer(new StubRasterizer(null), cache: $cache);
        $media = $this->resolver->resolveMedia(self::VIDEO_PATH);

        try {
            $this->processorContainer->rasterize($media);
            self::fail('The rasterization should have failed.');
        } catch (RasterizationFailedException) {
        }

        $cache->clear();
        self::assertTrue($this->processorContainer->hasRasterizationFailed($media));

        $this->processorContainer->reset();
        self::assertFalse($this->processorContainer->hasRasterizationFailed($media));
    }

    public function testAnUnavailableRasterizerIsNotRemembered(): void
    {
        $cache = new ArrayAdapter();
        $media = $this->resolver->resolveMedia(self::VIDEO_PATH);
        $unavailable = new StubRasterizer(new RasterizerUnavailableException($media, 'stub', 'no binary'));
        $this->useRasterizer($unavailable, cache: $cache);
        $mediaVariation = $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail');
        self::assertInstanceOf(MediaVariation::class, $mediaVariation);

        try {
            $this->converter->convertMediaVariation($mediaVariation);
            self::fail('The conversion should have failed.');
        } catch (RasterizerUnavailableException) {
        }

        // the other variations of the media do not run it again
        self::assertTrue($this->resolver->isMediaProcessable($mediaVariation->getMedia(), 'thumbnail-webp'));
        $this->expectException(RasterizerUnavailableException::class);

        try {
            $this->converter->convert(self::VIDEO_PATH, variationName: 'thumbnail-webp');
        } finally {
            self::assertSame([self::VIDEO_PATH], $unavailable->rasterized);

            $this->useRasterizer($this->rasterizer, cache: $cache);
            $this->converter->convert(self::VIDEO_PATH);
            self::assertSame([self::VIDEO_PATH], $this->rasterizer->rasterized);
        }
    }

    public function testAVariationThatDoesNotUseTheRasterizersIgnoresTheVideos(): void
    {
        $this->useRasterizer($this->rasterizer, useRasterizers: false);
        $media = $this->resolver->resolveMedia(self::VIDEO_PATH);

        self::assertTrue($this->resolver->isMediaProcessable($media));
        self::assertFalse($this->resolver->isMediaProcessable($media, 'thumbnail'));
        self::assertFalse($this->library->getVariation('thumbnail')->canBeAppliedTo($media));
        self::assertNull($this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail'));
        self::assertTrue($this->resolver->isMediaProcessable($media, 'thumbnail-webp'));
    }

    public function testAMediaIsNotRasterizedForAVariationThatCannotBeGenerated(): void
    {
        $this->useRasterizer($this->rasterizer, imagineEnabledForThumbnail: false);
        $media = $this->resolver->resolveMedia(self::VIDEO_PATH);

        self::assertFalse($this->resolver->isMediaProcessable($media, 'thumbnail'));
        self::assertSame(ConversionResult::NotProcessable, $this->converter->convertMediaVariation($this->library->getVariation('thumbnail')->getForMedia($media)));
        self::assertSame([], $this->rasterizer->rasterized);
    }

    public function testTheRasterizationIsLockedWhenALockFactoryIsGiven(): void
    {
        $lockFactory = new LockFactory(new InMemoryStore());
        $converter = new Converter($this->libraries, $this->resolver, new TransformationProcessor($this->processorContainer, new PostProcessorContainer()), lockFactory: $lockFactory, processorContainer: $this->processorContainer);
        $mediaVariation = $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail');
        self::assertInstanceOf(MediaVariation::class, $mediaVariation);

        self::assertSame(ConversionResult::Stored, $converter->convertMediaVariation($mediaVariation, false));
        self::assertTrue($lockFactory->createLock('joli_media_rasterization_' . hash('sha256', 'default/' . self::VIDEO_PATH))->acquire());

        // a variation generated by another request while this one waited is not generated again
        $other = $this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail-webp');
        self::assertInstanceOf(MediaVariation::class, $other);
        self::assertFalse($other->isStored());
        $this->converter->convertMediaVariation($this->resolver->resolveMediaVariation(self::VIDEO_PATH, 'thumbnail-webp') ?? self::fail());
        self::assertSame(ConversionResult::AlreadyStored, $converter->convertMediaVariation($other, false));
    }

    public function testAVideoIsRasterizedWithFfmpeg(): void
    {
        $binary = (new ExecutableFinder())->find('ffmpeg') ?? self::markTestSkipped('ffmpeg is not installed on this system.');
        $this->useRasterizer(new VideoRasterizer($binary));
        $path = 'folder/video-rotated.mp4';
        (new Media($path, $this->originalStorage))->store($this->getVideoBinary(VideoRasterizerTest::ROTATED_VIDEO_FIXTURE_PATH));

        $mediaVariation = $this->resolver->resolveMediaVariation($path, 'thumbnail');
        self::assertInstanceOf(MediaVariation::class, $mediaVariation);

        self::assertSame(ConversionResult::Stored, $this->converter->convertMediaVariation($mediaVariation));
        self::assertSame('image/jpeg', $mediaVariation->getMimeType());
        self::assertSame(['height' => 30, 'width' => 40], $mediaVariation->getPixelDimensions());
    }

    private function useRasterizer(?RasterizerInterface $rasterizer = null, ?CacheItemPoolInterface $cache = null, bool $useRasterizers = true, bool $imagineEnabledForThumbnail = true): void
    {
        $this->processorContainer = new ProcessorContainer(array_filter([$rasterizer]), $cache);
        $this->processorContainer->add('imagine', new Imagine(new ImagineImagine()));

        $transformerChain = new TransformerChain([new Resize(40, 30)]);
        $variations = [
            'thumbnail' => new Variation('thumbnail', null, $transformerChain, processorsConfiguration: ['imagine' => ['enabled' => $imagineEnabledForThumbnail]], processorContainer: $this->processorContainer, useRasterizers: $useRasterizers),
            'thumbnail-webp' => new Variation('thumbnail-webp', Format::WEBP, $transformerChain, processorContainer: $this->processorContainer),
        ];
        $this->library = new Library(
            'default',
            $this->originalStorage,
            $this->cacheStorage,
            $this->createVariationContainer($this->cacheStorage, array_map(
                static fn (Variation $variation): \Closure => static fn (): Variation => $variation,
                $variations,
            )),
        );
        $this->libraries = new LibraryContainer(new ServiceLocator(['default' => fn (): Library => $this->library]), 'default');
        $this->resolver = new Resolver($this->libraries, $this->processorContainer);
        $this->converter = new Converter($this->libraries, $this->resolver, new TransformationProcessor(
            $this->processorContainer,
            new PostProcessorContainer(),
        ));
    }

    private function getVideoBinary(string $fixturePath = VideoRasterizerTest::VIDEO_FIXTURE_PATH): Binary
    {
        return new Binary('video/mp4', 'mp4', self::getFixtureBinaryContent($fixturePath));
    }
}
