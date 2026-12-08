<?php

namespace JoliCode\MediaBundle\Placeholder;

use Imagine\Image\Box;
use Imagine\Image\ImageInterface;
use Imagine\Image\ImagineInterface;
use Imagine\Image\Palette\Color\ColorInterface;
use Imagine\Image\Palette\RGB;
use Imagine\Image\Point;
use Thumbhash\Thumbhash;

readonly class ThumbHashEncoder
{
    public function __construct(
        private ImagineInterface $imagine,
        private int $maxSize = 64,
    ) {
    }

    public static function isAvailable(): bool
    {
        return class_exists(Thumbhash::class);
    }

    /**
     * @return string the ThumbHash of the image, as a base64 string
     */
    public function encode(string $content): string
    {
        if (!self::isAvailable()) {
            throw new \LogicException('The ThumbHash placeholders require the "srwiez/thumbhash" package, run "composer require srwiez/thumbhash".');
        }

        $image = $this->imagine
            ->load($content)
            ->usePalette(new RGB())
            ->thumbnail(new Box($this->maxSize, $this->maxSize), ImageInterface::THUMBNAIL_INSET)
        ;
        $size = $image->getSize();
        $width = $size->getWidth();
        $height = $size->getHeight();
        $pixels = [];

        for ($y = 0; $y < $height; ++$y) {
            for ($x = 0; $x < $width; ++$x) {
                $color = $image->getColorAt(new Point($x, $y));
                $pixels[] = $color->getValue(ColorInterface::COLOR_RED);
                $pixels[] = $color->getValue(ColorInterface::COLOR_GREEN);
                $pixels[] = $color->getValue(ColorInterface::COLOR_BLUE);
                $pixels[] = (int) round($color->getAlpha() * 255 / 100);
            }
        }

        return Thumbhash::convertHashToString(Thumbhash::RGBAToHash($width, $height, $pixels));
    }
}
