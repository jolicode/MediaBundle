<?php

namespace JoliCode\MediaBundle\Exception;

use JoliCode\MediaBundle\Model\Media;

class RasterizationFailedException extends \RuntimeException
{
    public function __construct(Media $media, string $rasterizerName, string $reason, ?\Throwable $previous = null)
    {
        parent::__construct(\sprintf(
            'The media "%s" from the library "%s" could not be rasterized by the "%s" rasterizer: %s',
            $media->getPath(),
            $media->getLibrary()->getName(),
            $rasterizerName,
            $reason,
        ), previous: $previous);
    }
}
