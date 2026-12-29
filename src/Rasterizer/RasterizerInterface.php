<?php

namespace JoliCode\MediaBundle\Rasterizer;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Exception\RasterizationTimedOutException;
use JoliCode\MediaBundle\Exception\RasterizerUnavailableException;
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
     * @return string[] the formats of the media this rasterizer reads, as extensions
     */
    public function getSupportedFormats(): array;

    /**
     * Called once for all the variations of a media generated in a row: the bundle remembers the failures.
     *
     * @throws RasterizationFailedException   when the media cannot be read, remembered for a day
     * @throws RasterizationTimedOutException when it takes too long, remembered for an hour
     * @throws RasterizerUnavailableException when the rasterizer cannot run at all, not remembered
     */
    public function rasterize(Media $media): Binary;

    /**
     * @param string $format the format of a media, or the extension of its path
     */
    public function supportsFormat(string $format): bool;
}
