<?php

namespace JoliCode\MediaBundle\Tests\Placeholder;

use Imagine\Imagick\Imagine;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Placeholder\AverageColorPlaceholder;
use JoliCode\MediaBundle\Placeholder\PlaceholderContainer;
use JoliCode\MediaBundle\Placeholder\PlaceholderInterface;
use JoliCode\MediaBundle\Placeholder\ThumbHashEncoder;
use JoliCode\MediaBundle\Placeholder\ThumbHashPlaceholder;
use JoliCode\MediaBundle\Storage\OriginalStorage;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;

class PlaceholderTest extends BaseTestCase
{
    private OriginalStorage $storage;

    protected function setUp(): void
    {
        $this->urlGenerator = $this->createUrlGenerator([
            'default' => ['original' => '/media', 'cache' => '/cache'],
        ]);
        $this->storage = $this->createOriginalStorage(
            'default',
            $this->createFilesystem(),
            '/media',
            $this->urlGenerator,
            thumbHashEncoder: new ThumbHashEncoder(new Imagine()),
        );
    }

    public function testThumbHashPlaceholder(): void
    {
        $style = (new ThumbHashPlaceholder())->getStyle($this->createMedia('test.jpg', Format::JPEG));

        self::assertNotNull($style);
        self::assertStringStartsWith('background-image:url(data:image/png;base64,', $style);
        self::assertStringEndsWith(');background-size:cover;background-position:center;background-repeat:no-repeat', $style);
    }

    public function testAverageColorPlaceholder(): void
    {
        $style = (new AverageColorPlaceholder())->getStyle($this->createMedia('test.jpg', Format::JPEG));

        self::assertNotNull($style);
        self::assertMatchesRegularExpression('/^background-color:#[0-9a-f]{6}$/', $style);
    }

    public function testNoPlaceholderForANonImageMedia(): void
    {
        $media = new Media('test.txt', $this->storage);
        $this->storage->getFilesystem()->write('test.txt', 'not an image');

        self::assertNull((new ThumbHashPlaceholder())->getStyle($media));
        self::assertNull((new AverageColorPlaceholder())->getStyle($media));
    }

    public function testNoPlaceholderForAMissingMedia(): void
    {
        $media = new Media('missing.jpg', $this->storage);

        self::assertNull((new ThumbHashPlaceholder())->getStyle($media));
    }

    public function testContainer(): void
    {
        $placeholder = $this->createMock(PlaceholderInterface::class);
        $container = new PlaceholderContainer(new ServiceLocator([
            'thumbhash' => static fn (): PlaceholderInterface => $placeholder,
        ]));

        self::assertTrue($container->has('thumbhash'));
        self::assertFalse($container->has('blurhash'));
        self::assertSame($placeholder, $container->get('thumbhash'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The placeholder "blurhash" does not exist. Available placeholders: thumbhash.');

        $container->get('blurhash');
    }

    private function createMedia(string $path, Format $format): Media
    {
        $this->storage->getFilesystem()->write($path, self::getFixtureBinary($format->value)->getContent());

        return new Media($path, $this->storage);
    }
}
