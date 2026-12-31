<?php

namespace JoliCode\MediaBundle\Tests\Rasterizer;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Exception\RasterizationTimedOutException;
use JoliCode\MediaBundle\Exception\RasterizerUnavailableException;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Rasterizer\VideoRasterizer;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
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
        self::assertSame(VideoRasterizer::DEFAULT_FORMATS, $rasterizer->getSupportedFormats());
        self::assertTrue($rasterizer->supportsFormat('mp4'));
        self::assertTrue($rasterizer->supportsFormat('MOV'));
        self::assertFalse($rasterizer->supportsFormat('jpeg'));
        // a playlist references other files
        self::assertFalse($rasterizer->supportsFormat('m3u8'));
        self::assertFalse((new VideoRasterizer(formats: ['webm']))->supportsFormat('mp4'));
        self::assertTrue((new VideoRasterizer(formats: ['MP4']))->supportsFormat('mp4'));
        self::assertSame(['mp4'], (new VideoRasterizer(formats: ['MP4', 'mp4']))->getSupportedFormats());
    }

    public function testAFrameIsExtracted(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('cp ' . self::JPEG_FIXTURE_PATH . ' "$last"; echo "$last" > "$0.target"'));

        $binary = $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));

        self::assertSame('image/jpeg', $binary->getMimeType());
        self::assertSame('jpeg', $binary->getFormat());
        self::assertSame('folder/video.mp4', $binary->getPath());
        self::assertSame(self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH), $binary->getContent());
        self::assertSame(1, $this->countCalls());

        // the private temporary directory is removed
        $target = trim((string) file_get_contents($this->fakeBinary . '.target'));
        @unlink($this->fakeBinary . '.target');
        self::assertStringContainsString('joli_media_video_', $target);
        self::assertDirectoryDoesNotExist(\dirname($target));
    }

    public function testFfmpegOnlyReadsTheVideoContainers(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('echo "$@" > "$0.args"; cp ' . self::JPEG_FIXTURE_PATH . ' "$last"'));

        $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
        $arguments = (string) file_get_contents($this->fakeBinary . '.args');
        @unlink($this->fakeBinary . '.args');

        self::assertStringContainsString('-protocol_whitelist file', $arguments);
        self::assertStringContainsString('-format_whitelist ' . implode(',', VideoRasterizer::DEMUXERS), $arguments);
        self::assertStringContainsString('-threads 1', $arguments);
    }

    public function testAVideoShorterThanTheConfiguredPositionGivesItsFirstFrame(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('[ "$position" = "0" ] && cp ' . self::JPEG_FIXTURE_PATH . ' "$last"; exit 0'), 3.5);

        $binary = $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));

        self::assertSame(self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH), $binary->getContent());
        self::assertSame(2, $this->countCalls());
    }

    public function testAVideoShorterThanTheConfiguredPositionMayMakeFfmpegFail(): void
    {
        // as ffmpeg 7 does, when ffmpeg 6 outputs nothing
        $rasterizer = new VideoRasterizer($this->createFakeBinary('[ "$position" = "0" ] || exit 1; cp ' . self::JPEG_FIXTURE_PATH . ' "$last"'));

        $binary = $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));

        self::assertSame(self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH), $binary->getContent());
        self::assertSame(2, $this->countCalls());
    }

    public function testAFfmpegFailureGivesItsExitCodeAndTheEndOfItsErrorOutput(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('i=0; while [ $i -lt 200 ]; do echo "Invalid data found in packet $i" >&2; i=$((i+1)); done; exit 1'));

        try {
            $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
            self::fail('The rasterization should have failed.');
        } catch (RasterizationFailedException $e) {
            self::assertNotInstanceOf(RasterizerUnavailableException::class, $e);
            self::assertStringContainsString('"folder/video.mp4"', $e->getMessage());
            self::assertStringContainsString('exit code 1', $e->getMessage());
            self::assertStringContainsString('Invalid data found in packet 199', $e->getMessage());
            self::assertStringNotContainsString('Invalid data found in packet 0', $e->getMessage());
            self::assertLessThan(1300, \strlen($e->getMessage()));
            self::assertStringNotContainsString("\n", $e->getMessage());
        }
    }

    public function testAnInvalidVideoIsBlamedEvenWithAnExitCodeAbove128(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('echo "moov atom not found" >&2; exit 183'));

        try {
            $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
            self::fail('The rasterization should have failed.');
        } catch (RasterizationFailedException $e) {
            self::assertNotInstanceOf(RasterizerUnavailableException::class, $e);
            self::assertStringContainsString('exit code 183', $e->getMessage());
        }
    }

    public function testAFfmpegKilledBySignalMakesTheRasterizerUnavailable(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('kill -KILL $$'));

        $this->expectException(RasterizerUnavailableException::class);

        $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
    }

    public function testAFullDiskMakesTheRasterizerUnavailable(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('echo "frame.jpeg: No space left on device" >&2; exit 1'));

        $this->expectException(RasterizerUnavailableException::class);
        $this->expectExceptionMessage('No space left on device');

        $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
    }

    public function testAVideoWithoutAnyFrameFails(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('exit 0'), 0.0);

        $this->expectException(RasterizationFailedException::class);
        $this->expectExceptionMessage('no frame could be extracted');

        $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
    }

    public function testAMissingBinaryMakesTheRasterizerUnavailable(): void
    {
        $this->expectException(RasterizerUnavailableException::class);
        $this->expectExceptionMessage('the "/nonexistent/ffmpeg" binary cannot be executed');

        (new VideoRasterizer('/nonexistent/ffmpeg'))->rasterize($this->storeVideo('folder/video.mp4'));
    }

    public function testABinaryTheShellCannotRunMakesTheRasterizerUnavailable(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('exit 127'));

        $this->expectException(RasterizerUnavailableException::class);
        $this->expectExceptionMessage('exit code 127');

        $rasterizer->rasterize($this->storeVideo('folder/video.mp4'));
    }

    public function testATimeoutIsReported(): void
    {
        $rasterizer = new VideoRasterizer($this->createFakeBinary('sleep 5'), processTimeout: 0.2);

        $this->expectException(RasterizationTimedOutException::class);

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
        yield 'shorter than the extraction position' => [self::SHORT_VIDEO_FIXTURE_PATH, 160, 120];
    }

    public function testFfmpegFailsOnAnUnreadableVideo(): void
    {
        $rasterizer = new VideoRasterizer($this->getFfmpegBinary());
        $media = new Media('folder/broken.mp4', $this->originalStorage);
        $media->store(new Binary('video/mp4', 'mp4', 'not a video'));

        $this->expectException(RasterizationFailedException::class);

        $rasterizer->rasterize($media);
    }

    public function testFfmpegRefusesAConcatScriptStoredAsAVideo(): void
    {
        $rasterizer = new VideoRasterizer($this->getFfmpegBinary());
        $media = new Media('folder/script.mp4', $this->originalStorage);
        $media->store(new Binary('video/mp4', 'mp4', "ffconcat version 1.0\nfile video.mp4\n"));

        $this->expectException(RasterizationFailedException::class);
        $this->expectExceptionMessage('not on whitelist');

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
            all="$*"
            while [ $# -gt 1 ]; do [ "$1" = "-ss" ] && position="$2"; shift; done
            set -- $all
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
