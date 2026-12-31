<?php

namespace JoliCode\MediaBundle\Tests\Twig\Component;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Conversion\Converter;
use JoliCode\MediaBundle\Exception\UnprocessableMediaException;
use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\NullMedia;
use JoliCode\MediaBundle\Tests\Application\Kernel;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Twig\Components\Video;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\TwigComponent\Test\InteractsWithTwigComponents;

class VideoTest extends BaseTestCase
{
    use InteractsWithTwigComponents;

    private const VIDEO_FIXTURE_PATH = __DIR__ . '/../../../fixtures/video.mp4';

    private const STORED_POSTER_VIDEO = 'videos/stored-poster.mp4';

    private const PENDING_POSTER_VIDEO = 'videos/pending-poster.mp4';

    private const BROKEN_VIDEO = 'videos/broken.mp4';

    public static function setUpBeforeClass(): void
    {
        $container = static::getContainer();

        /** @var Converter */
        $converter = $container->get('joli_media.converter');

        /** @var LibraryContainer */
        $libraries = $container->get('joli_media.library_container');
        $library = $libraries->getDefault();

        $video = BaseTestCase::getFixtureBinaryContent(self::VIDEO_FIXTURE_PATH);

        $media = new Media(self::STORED_POSTER_VIDEO, $library->getOriginalStorage(), new Binary('video/mp4', 'mp4', $video));
        $media->store();
        $converter->convert($media, 'default', 'variation-large');

        $media = new Media(self::PENDING_POSTER_VIDEO, $library->getOriginalStorage(), new Binary('video/mp4', 'mp4', $video));
        $media->store();
        $library->deleteAllVariations(self::PENDING_POSTER_VIDEO);

        $media = new Media(self::BROKEN_VIDEO, $library->getOriginalStorage(), new Binary('video/mp4', 'mp4', substr($video, 0, 64)));
        $media->store();

        try {
            $converter->convert($media, 'default', 'variation-large');
        } catch (UnprocessableMediaException) {
        }
    }

    public static function tearDownAfterClass(): void
    {
        /** @var LibraryContainer */
        $libraries = static::getContainer()->get('joli_media.library_container');
        $library = $libraries->getDefault();

        foreach ([self::STORED_POSTER_VIDEO, self::PENDING_POSTER_VIDEO, self::BROKEN_VIDEO] as $path) {
            $library->getOriginalStorage()->delete($path);
            $library->deleteAllVariations($path);
        }
    }

    public function testAVideoWithAStoredPoster(): void
    {
        $video = $this->render(['path' => self::STORED_POSTER_VIDEO, 'poster' => 'variation-large']);

        self::assertNotNull($video->attr('controls'));
        self::assertSame('none', $video->attr('preload'));
        self::assertStringStartsWith('/media/cache/variation-large/videos/stored-poster.', (string) $video->attr('poster'));
        self::assertMatchesRegularExpression('/^\d+$/', (string) $video->attr('width'));
        self::assertMatchesRegularExpression('/^\d+$/', (string) $video->attr('height'));
        self::assertSame('/media/original/videos/stored-poster.mp4', $video->filter('source')->attr('src'));
        self::assertSame('video/mp4', $video->filter('source')->attr('type'));
    }

    public function testAVideoWithAPosterNotGeneratedYet(): void
    {
        $video = $this->render(['path' => self::PENDING_POSTER_VIDEO, 'poster' => 'variation-large']);

        self::assertStringStartsWith('/media/cache/variation-large/videos/pending-poster.', (string) $video->attr('poster'));
        self::assertSame('none', $video->attr('preload'));
    }

    public function testAVideoWithoutPoster(): void
    {
        $video = $this->render(['path' => self::STORED_POSTER_VIDEO]);

        self::assertNull($video->attr('poster'));
        self::assertNull($video->attr('width'));
        self::assertSame('metadata', $video->attr('preload'));
    }

    public function testAFailedRasterizationGivesNoPoster(): void
    {
        $video = $this->render(['path' => self::BROKEN_VIDEO, 'poster' => 'variation-large']);

        self::assertNull($video->attr('poster'));
        self::assertSame('/media/original/videos/broken.mp4', $video->filter('source')->attr('src'));
    }

    public function testAMissingVideoKeepsItsUrl(): void
    {
        $video = $this->render(['path' => 'videos/missing.mp4', 'poster' => 'variation-large']);

        self::assertNull($video->attr('poster'));
        self::assertSame('/media/original/videos/missing.mp4', $video->filter('source')->attr('src'));
        self::assertNull($video->filter('source')->attr('type'));
    }

    public function testANullMediaKeepsItsUrl(): void
    {
        $video = $this->render(['media' => new NullMedia('videos/missing.mp4', $this->originalStorage), 'poster' => 'variation-large']);

        self::assertNull($video->attr('poster'));
        self::assertSame('/media/original/videos/missing.mp4', $video->filter('source')->attr('src'));
    }

    public function testTheHtmlAttributesArePassedThrough(): void
    {
        $video = $this->render([
            'path' => self::STORED_POSTER_VIDEO,
            'poster' => 'variation-large',
            'loop' => true,
            'class' => 'hero',
            'preload' => 'auto',
            'controls' => false,
        ]);

        self::assertNotNull($video->attr('loop'));
        self::assertSame('hero', $video->attr('class'));
        self::assertSame('auto', $video->attr('preload'));
        self::assertNull($video->attr('controls'));
    }

    public function testAutoplayMutesTheVideo(): void
    {
        $video = $this->render(['path' => self::STORED_POSTER_VIDEO, 'autoplay' => true]);

        self::assertNotNull($video->attr('autoplay'));
        self::assertNotNull($video->attr('muted'));
        self::assertNotNull($video->attr('playsinline'));

        $video = $this->render(['path' => self::STORED_POSTER_VIDEO, 'autoplay' => true, 'muted' => false]);

        self::assertNull($video->attr('muted'));
    }

    public function testTheDimensionsCanBeSetOrSkipped(): void
    {
        $video = $this->render(['path' => self::STORED_POSTER_VIDEO, 'poster' => 'variation-large', 'width' => '640', 'height' => '360']);

        self::assertSame('640', $video->attr('width'));
        self::assertSame('360', $video->attr('height'));

        $video = $this->render(['path' => self::STORED_POSTER_VIDEO, 'poster' => 'variation-large', 'skipAutoDimensions' => true]);

        self::assertNull($video->attr('width'));
        self::assertNull($video->attr('height'));
    }

    public function testTheContentIsTheFallback(): void
    {
        $video = $this->render(['path' => self::STORED_POSTER_VIDEO], '<a href="/download">Download</a>');

        self::assertSame('/download', $video->filter('a')->attr('href'));
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function render(array $data, ?string $content = null): Crawler
    {
        $rendered = (string) $this->renderTwigComponent(name: Video::class, data: $data, content: $content);

        return (new Crawler(\sprintf('<!DOCTYPE html><html><body>%s</body></html>', $rendered)))->filter('video');
    }
}
