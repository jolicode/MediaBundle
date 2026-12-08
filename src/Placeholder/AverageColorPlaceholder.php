<?php

namespace JoliCode\MediaBundle\Placeholder;

use JoliCode\MediaBundle\Model\Media;
use Thumbhash\Thumbhash;

final readonly class AverageColorPlaceholder implements PlaceholderInterface
{
    public function getStyle(Media $media): ?string
    {
        $hash = $media->getThumbHash();

        if (null === $hash) {
            return null;
        }

        $rgba = (new Thumbhash())->toAverageRGBA(Thumbhash::convertStringToHash($hash));

        return \sprintf(
            'background-color:#%02x%02x%02x',
            (int) round($rgba['r'] * 255),
            (int) round($rgba['g'] * 255),
            (int) round($rgba['b'] * 255),
        );
    }
}
