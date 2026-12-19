<?php

namespace JoliCode\MediaBundle\Rasterizer;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;

/**
 * Turns a media that no processor can read, such as a video, into an image the variations are generated from.
 */
interface RasterizerInterface
{
    public function getName(): string;

    public function getOutputFormat(): Format;

    /**
     * @throws RasterizationFailedException
     */
    public function rasterize(Media $media): Binary;

    /**
     * @param string $format the format of a media, or the extension of its path
     */
    public function supports(string $format): bool;
}
