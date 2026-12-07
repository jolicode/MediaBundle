<?php

namespace JoliCode\MediaBundle\Tests\Placeholder;

use Imagine\Imagick\Imagine;
use JoliCode\MediaBundle\Placeholder\ThumbHashEncoder;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Thumbhash\Thumbhash;

class ThumbHashEncoderTest extends BaseTestCase
{
    private ThumbHashEncoder $encoder;

    protected function setUp(): void
    {
        $this->encoder = new ThumbHashEncoder(new Imagine());
    }

    #[DataProvider('provideFixtures')]
    public function testEncode(string $path): void
    {
        $hash = $this->encoder->encode(self::getFixtureBinaryContent($path));

        self::assertNotSame('', $hash);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9+\/]+$/', $hash);
        self::assertSame($hash, $this->encoder->encode(self::getFixtureBinaryContent($path)));

        $decoded = Thumbhash::hashToRGBA(Thumbhash::convertStringToHash($hash));

        self::assertGreaterThan(0, $decoded['w']);
        self::assertGreaterThan(0, $decoded['h']);
        self::assertCount($decoded['w'] * $decoded['h'] * 4, $decoded['rgba']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideFixtures(): iterable
    {
        yield 'jpeg' => [self::JPEG_FIXTURE_PATH];
        yield 'png' => [self::PNG_FIXTURE_PATH];
    }

    public function testTheHashIsAtMost64PixelsWide(): void
    {
        $hash = $this->encoder->encode(self::getFixtureBinaryContent(self::JPEG_FIXTURE_PATH));
        $decoded = Thumbhash::hashToRGBA(Thumbhash::convertStringToHash($hash));

        // a ThumbHash decodes to at most 32 pixels on its longest side
        self::assertLessThanOrEqual(32, max($decoded['w'], $decoded['h']));
    }

    public function testAnUndecodableImageCannotBeEncoded(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->encoder->encode(self::getFixtureBinaryContent(__DIR__ . '/../../fixtures/truncated.jpeg'));
    }
}
