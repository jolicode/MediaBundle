<?php

namespace JoliCode\MediaBundle\Tests\Rasterizer;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Rasterizer\RasterizerInterface;

class StubRasterizer implements RasterizerInterface
{
    /**
     * @var string[] the path of the rasterized media
     */
    public array $rasterized = [];

    /**
     * @param string[] $formats
     */
    public function __construct(
        private readonly Binary|RasterizationFailedException|null $result,
        private readonly array $formats = ['mp4'],
        private readonly Format $outputFormat = Format::JPEG,
    ) {
    }

    public function getName(): string
    {
        return 'stub';
    }

    public function getOutputFormat(): Format
    {
        return $this->outputFormat;
    }

    public function rasterize(Media $media): Binary
    {
        $this->rasterized[] = $media->getPath();

        if ($this->result instanceof RasterizationFailedException) {
            throw $this->result;
        }

        return $this->result ?? throw new RasterizationFailedException($media, $this->getName(), 'it is a stub');
    }

    public function getSupportedFormats(): array
    {
        return $this->formats;
    }

    public function supportsFormat(string $format): bool
    {
        return \in_array($format, $this->formats, true);
    }
}
