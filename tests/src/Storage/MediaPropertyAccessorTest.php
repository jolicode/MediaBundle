<?php

namespace JoliCode\MediaBundle\Tests\Storage;

use JoliCode\MediaBundle\Binary\MimeTypeGuesser;
use JoliCode\MediaBundle\Placeholder\ThumbHashEncoder;
use JoliCode\MediaBundle\Storage\MediaPropertyAccessor;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mime\FileBinaryMimeTypeGuesser;
use Symfony\Component\Mime\MimeTypes;

class MediaPropertyAccessorTest extends BaseTestCase
{
    private Filesystem $filesystem;

    private ThumbHashEncoder&MockObject $encoder;

    private MediaPropertyAccessor $accessor;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem(new InMemoryFilesystemAdapter());
        $this->encoder = $this->createMock(ThumbHashEncoder::class);
        $this->accessor = $this->createAccessor($this->encoder);
    }

    public function testTheThumbHashIsComputedOnceAndCached(): void
    {
        $this->filesystem->write('test.jpg', self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));
        $this->encoder->expects(self::once())->method('encode')->willReturn('hash');

        $thumbHashes = [
            $this->accessor->getThumbHash('test.jpg'),
            $this->accessor->getThumbHash('test.jpg'),
        ];

        self::assertSame(['hash', 'hash'], $thumbHashes);
    }

    public function testClearCacheForgetsTheThumbHash(): void
    {
        $this->filesystem->write('test.jpg', self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));
        $this->encoder->expects(self::exactly(2))->method('encode')->willReturn('hash');

        self::assertSame('hash', $this->accessor->getThumbHash('test.jpg'));
        $this->accessor->clearCache('test.jpg');
        self::assertSame('hash', $this->accessor->getThumbHash('test.jpg'));
    }

    public function testNoThumbHashWithoutAnEncoder(): void
    {
        $this->filesystem->write('test.jpg', self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));

        self::assertNull($this->createAccessor(null)->getThumbHash('test.jpg'));
    }

    public function testNoThumbHashForANonImage(): void
    {
        $this->filesystem->write('test.txt', 'not an image');
        $this->encoder->expects(self::never())->method('encode');

        self::assertNull($this->accessor->getThumbHash('test.txt'));
    }

    public function testNoThumbHashForAMissingFile(): void
    {
        $this->encoder->expects(self::never())->method('encode');

        self::assertNull($this->accessor->getThumbHash('missing.jpg'));
    }

    public function testAnUndecodableImageHasNoThumbHash(): void
    {
        $this->filesystem->write('test.jpg', self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));
        $this->encoder->expects(self::once())->method('encode')->willThrowException(new \RuntimeException('Unable to decode'));

        self::assertNull($this->accessor->getThumbHash('test.jpg'));
    }

    public function testAMissingLibraryIsNotCached(): void
    {
        $this->filesystem->write('test.jpg', self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));
        $this->encoder->expects(self::exactly(2))->method('encode')->willThrowException(new \LogicException('Missing package'));

        foreach ([1, 2] as $attempt) {
            try {
                $this->accessor->getThumbHash('test.jpg');
                self::fail('The exception should propagate');
            } catch (\LogicException) {
            }
        }
    }

    private function createAccessor(?ThumbHashEncoder $encoder): MediaPropertyAccessor
    {
        return new MediaPropertyAccessor(
            'default',
            $this->filesystem,
            new MimeTypeGuesser(new MimeTypes(), new FileBinaryMimeTypeGuesser()),
            new ArrayAdapter(),
            thumbHashEncoder: $encoder,
        );
    }
}
