<?php

namespace JoliCode\MediaBundle\Placeholder;

use JoliCode\MediaBundle\Model\Media;
use Thumbhash\Thumbhash;

final readonly class ThumbHashPlaceholder implements PlaceholderInterface
{
    public function getStyle(Media $media): ?string
    {
        $hash = $media->getThumbHash();

        if (null === $hash) {
            return null;
        }

        return \sprintf(
            'background-image:url(%s);background-size:cover;background-position:center;background-repeat:no-repeat',
            Thumbhash::toDataURL(Thumbhash::convertStringToHash($hash)),
        );
    }
}
