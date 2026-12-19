<?php

namespace JoliCode\MediaBundle\Tests\Rasterizer;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Rasterizer\VideoRasterizer;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Process\ExecutableFinder;

class VideoRasterizerTest extends BaseTestCase
{
    public const VIDEO_FIXTURE_PATH = __DIR__ . '/../../fixtures/video.mp4';

    public const ROTATED_VIDEO_FIXTURE_PATH = __DIR__ . '/../../fixtures/video-rotated.mp4';

    public const SHORT_VIDEO_FIXTURE_PATH = __DIR__ . '/../../fixtures/video-short.webm';

    private ?string $fakeBinary = null;

    protected function tearDown(): void
    {
        if (null !== $this->fakeBinary) {
            @unlink($this->fakeBinary);
            @unlink($this->fakeBinary . '.calls');
        }

        parent::tearDown();
    }

    public function testItSupportsTheConfiguredFormats(): void
    {
        $rasterizer = new VideoRasterizer();

        self::assertSame(Format::JPEG, $rasterizer->getOutputFormat());
        self::assertTrue($rasterizer->supports('mp4'));
        self::assertTrue($rasterizer->supports('MOV'));
        self::assertFalse($rasterizer->supports('jpeg'));
        // a playlist references other files
        self::assertFalse($rasterizer->supports('m3u8'));
        self::assertFalse((new VideoRasterizer(formats: ['webm']))->supports('mp4'));
    }

    public function testTheFrameOfAMediaIsExtractedOnce(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('cp ' . self::JPEG_FIXTURE_PATH . ' "$last"'));
        $media = $this->storeVideo('folder/video.mp4');

        $binary = $rasterizer->rasterize($media);

        self::assertSame('image/jpeg', $binary->getMimeType());
        self::assertSame('jpeg', $binary->getFormat());
        self::assertSame('folder/video.mp4', $binary->getPath());
        self::assertSame(self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH), $binary->getContent());
        self::assertSame($binary, $rasterizer->rasterize($media));
        self::assertSame(1, $this->countCalls());

        // another media, or the same one once replaced, is extracted again
        $rasterizer->rasterize($this->storeVideo('folder/other.mp4'));
        self::assertSame(2, $this->countCalls());
    }

    public function testAVideoShorterThanTheConfiguredTimeGivesItsFirstFrame(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('[ "$time" = "0" ] && cp ' . self::JPEG_FIXTURE_PATH . ' "$last"; exit 0'), 3.5);

        $binary = $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));

        self::assertSame(self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH), $binary->getContent());
        self::assertSame(2, $this->countCalls());
    }

    public function testAFailureIsRememberedUntilTheVideoChanges(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('echo "Invalid data found" >&2; exit 1'), cache: new ArrayAdapter());
        $media = $this->storeVideo('folder/video.mp4');

        foreach ([1, 2] as $attempt) {
            try {
                $rasterizer->rasterize($media);
                self::fail('The rasterization should have failed.');
            } catch (RasterizationFailedException $e) {
                self::assertStringContainsString('"folder/video.mp4"', $e->getMessage());
                self::assertStringContainsString('Invalid data found', $e->getMessage());
            }
        }

        // once at the configured time, once for the first frame
        self::assertSame(2, $this->countCalls());
    }

    public function testAVideoShorterThanTheConfiguredTimeMayMakeFfmpegFail(): void
    {
        // as ffmpeg 7 does, when ffmpeg 6 outputs nothing
        $rasterizer = new VideoRasterizer($this->createFakeBinary('[ "$time" = "0" ] || exit 1; cp ' . self::JPEG_FIXTURE_PATH . ' "$last"'));

        $binary = $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));

        self::assertSame(self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH), $binary->getContent());
        self::assertSame(2, $this->countCalls());
    }

    public function testAVideoWithoutAnyFrameFails(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('exit 0'), 0.0);

        $this->expectException(RasterizationFailedException::class);
        $this->expectExceptionMessage('no frame could be extracted');

        $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
    }

    #[DataProvider('provideVideos')]
    public function testFfmpegExtractsAFrame(string $fixturePath, int $expectedWidth, int $expectedHeight): void
    {
        $rasterizer = new VideoRasterizer($this->getFfmpegBinary());

        $binary = $rasterizer->rasterize($this->storeVideo('folder/' . basename($fixturePath), $fixturePath));

        self::assertSame(['height' => $expectedHeight, 'width' => $expectedWidth], $binary->getPixelDimensions());
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function provideVideos(): iterable
    {
        yield 'mp4' => [self::VIDEO_FIXTURE_PATH, 160, 120];
        yield 'rotated by its metadata' => [self::ROTATED_VIDEO_FIXTURE_PATH, 120, 160];
        yield 'shorter than the extraction time' => [self::SHORT_VIDEO_FIXTURE_PATH, 160, 120];
    }

    public function testFfmpegFailsOnAnUnreadableVideo(): void
    {
        $rasterizer = new VideoRasterizer($this->getFfmpegBinary());
        $media = new Media('folder/broken.mp4', $this->originalStorage);
        $media->store(new Binary('video/mp4', 'mp4', 'not a video'));

        $this->expectException(RasterizationFailedException::class);

        $rasterizer->rasterize($media);
    }

    private function storeVideo(string $path, string $fixturePath = self::VIDEO_FIXTURE_PATH): Media
    {
        $media = new Media($path, $this->originalStorage);
        $media->store(new Binary('video/' . pathinfo($path, \PATHINFO_EXTENSION), pathinfo($path, \PATHINFO_EXTENSION), self::getFixtureBinaryContent($fixturePath)));

        return $media;
    }

    /**
     * A fake ffmpeg, that records its calls and reads the "-ss" option and the output path.
     */
    private function createFakeBinary(string $script): string
    {
        $this->fakeBinary = tempnam(sys_get_temp_dir(), 'fake-ffmpeg');
        file_put_contents($this->fakeBinary, \sprintf(<<<'SH'
            #!/bin/sh
            echo call >> "$0.calls"
            for last; do :; done
            while [ $# -gt 1 ]; do [ "$1" = "-ss" ] && time="$2"; shift; done
            %s

            SH, $script));
        chmod($this->fakeBinary, 0o755);

        return $this->fakeBinary;
    }

    private function countCalls(): int
    {
        return \count(file($this->fakeBinary . '.calls') ?: []);
    }

    private function getFfmpegBinary(): string
    {
        return (new ExecutableFinder())->find('ffmpeg') ?? self::markTestSkipped('ffmpeg is not installed on this system.');
    }
}
