<?php

namespace JoliCode\MediaBundle\Placeholder;

use JoliCode\MediaBundle\Model\Media;

interface PlaceholderInterface
{
    /**
     * @return string|null the CSS declarations displaying the placeholder, null when none is available for this media
     */
    public function getStyle(Media $media): ?string;
}
