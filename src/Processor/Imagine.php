<?php

namespace JoliCode\MediaBundle\Processor;

use Imagine\Image\ImageInterface;
use Imagine\Image\ImagineInterface;
use Imagine\Image\Palette\RGB;
use Imagine\Image\Point;
use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Transformation\Transformation;
use Psr\Log\LoggerInterface;

readonly class Imagine extends AbstractProcessor implements ProcessorInterface
{
    /**
     * @var array<string, mixed>
     */
    private const DEFAULT_OPTIONS = [
        'jpeg_quality' => 80,
        'png_quality' => 80,
        'quality' => 80,
    ];

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private ImagineInterface $imagine,
        private array $options = [],
        private ?LoggerInterface $logger = null,
        private bool $rasterizeSvg = false,
        private ?string $rsvgConvertBinary = null,
        private ?float $processTimeout = null,
    ) {
    }

    public function getDefaultOutputFormat(): Format
    {
        return Format::JPEG;
    }

    public function getName(): string
    {
        return 'imagine';
    }

    /**
     * @return Format[]
     */
    public function getProcessableInputFormats(): array
    {
        $formats = [Format::AVIF, Format::GIF, Format::HEIF, Format::JPEG, Format::PNG, Format::TIFF, Format::WEBP];

        if ($this->rasterizeSvg) {
            $formats[] = Format::SVG;
        }

        return $formats;
    }

    /**
     * @return Format[]
     */
    public function getProcessableOutputFormats(): array
    {
        $formats = [Format::GIF, Format::JPEG, Format::PNG, Format::WEBP];

        if ($this->supportsAvifOutput()) {
            array_unshift($formats, Format::AVIF);
        }

        return $formats;
    }

    public function process(Binary $binary, Transformation $transformation, array $processingOptions = [], ?string $forceOutputFormat = null): Binary
    {
        $outputFormat = $forceOutputFormat ?? $transformation->getOutputFormat();
        $this->checkOutputFormat($outputFormat);

        if ($transformation->hasEffect() || $outputFormat !== $binary->getFormat()) {
            try {
                $this->logger?->info('Processing image with Imagine', [
                    'original size' => $binary->getContentSize(),
                    'transformation' => $transformation,
                ]);
                $sourceScale = 1.0;

                if (Format::SVG->value === $binary->getFormat()) {
                    [$content, $sourceScale] = $this->renderSvg($binary, $transformation);
                    $image = $this->imagine->load($content);
                } else {
                    $image = $this->imagine->load($binary->getContent());
                }

                $image = $transformation->getAsImagineCallback($sourceScale)($image);

                if (Format::SVG->value === $binary->getFormat() && false === Format::fromName($outputFormat)?->supportsTransparency()) {
                    $image = $this->flattenOnWhite($image);
                }

                $options = $this->parseOptions($processingOptions);

                if (\in_array(Format::fromName($outputFormat), [Format::GIF, Format::WEBP], true)) {
                    $options['animated'] = true;
                }

                $outputMimeType = $binary->getMimeType();

                if ($outputFormat !== $binary->getFormat()) {
                    $outputMimeType = Format::fromName($outputFormat)?->getMimeType() ?? $binary->getMimeType();
                }

                $binary = new Binary(
                    $outputMimeType,
                    $outputFormat,
                    $image->get($outputFormat, $options),
                );
                $this->logger?->info('Processed image with Imagine', [
                    'processed size' => $binary->getContentSize(),
                ]);
            } catch (\Exception $e) {
                $this->logger?->error('Imagine processing failed', ['exception' => $e]);

                throw $e;
            }
        }

        return $binary;
    }

    public function getImagine(): ImagineInterface
    {
        return $this->imagine;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function parseOptions(array $options = []): array
    {
        $options = array_merge(self::DEFAULT_OPTIONS, $this->options, $options);
        $parsedOptions = [];

        foreach ($options as $key => $value) {
            switch ($key) {
                case 'jpeg_quality':
                    $parsedOptions['jpeg_quality'] = (int) $value;

                    break;
                case 'quality':
                    $parsedOptions['quality'] = (int) $value;

                    break;
                case 'png_quality':
                    $parsedOptions['png_compression_level'] = (int) floor($value / 10);
                    $parsedOptions['png_compression_filter'] = (int) $value % 10;

                    break;
            }
        }

        return $parsedOptions;
    }

    protected function getProcessTimeout(): ?float
    {
        return $this->processTimeout;
    }

    /**
     * JPEG has no transparency: the transparent background of a rasterized
     * SVG would otherwise come out black.
     */
    private function flattenOnWhite(ImageInterface $image): ImageInterface
    {
        $canvas = $this->imagine->create($image->getSize(), (new RGB())->color('#ffffff'));

        return $canvas->paste($image, new Point(0, 0));
    }

    /**
     * Renders the SVG binary as a transparent PNG, at a density high enough for
     * the transformation to only downscale it, so that the variation is sharp.
     *
     * @return array{string, float} the PNG content, and its scale relative to the binary
     */
    private function renderSvg(Binary $binary, Transformation $transformation): array
    {
        $scale = 1.0;
        $output = $transformation->getOutputDimensions();

        if (null !== $output) {
            $scale = max(
                $scale,
                $output['width'] / ($transformation->cropWidth ?? $transformation->binaryWidth),
                $output['height'] / ($transformation->cropHeight ?? $transformation->binaryHeight),
            );
        }

        if (null !== $this->rsvgConvertBinary) {
            return $this->renderSvgWithRsvgConvert($binary, $transformation, $scale);
        }

        $imagick = new \Imagick();
        $imagick->setBackgroundColor(new \ImagickPixel('transparent'));
        // 96 dpi is the density at which the SVG pixel units are rendered as is
        $imagick->setResolution(96 * $scale, 96 * $scale);
        $imagick->readImageBlob($binary->getContent());
        $imagick->setImageFormat(Format::PNG->value);

        // the rendered width may slightly differ from the requested one
        $sourceScale = null !== $transformation->binaryWidth ? $imagick->getImageWidth() / $transformation->binaryWidth : 1.0;

        return [$imagick->getImageBlob(), $sourceScale];
    }

    /**
     * Renders the SVG binary with librsvg, which supports the gradients, masks,
     * filters and CSS that the internal renderer of ImageMagick does not. The SVG
     * is given on the standard input: without a base URI, librsvg does not load
     * the files it references.
     *
     * @return array{string, float} the PNG content, and its scale relative to the binary
     */
    private function renderSvgWithRsvgConvert(Binary $binary, Transformation $transformation, float $scale): array
    {
        $arguments = [$this->rsvgConvertBinary, '--format', 'png'];

        if (null !== $transformation->binaryWidth && null !== $transformation->binaryHeight) {
            // the intrinsic size the transformation was computed from, at the scale it needs
            $arguments[] = '--width';
            $arguments[] = (string) max(1, (int) round($transformation->binaryWidth * $scale));
            $arguments[] = '--height';
            $arguments[] = (string) max(1, (int) round($transformation->binaryHeight * $scale));
        }

        $process = $this->createProcess($arguments);
        $process->setInput($binary->getContent());
        $this->logger?->info('Rendering SVG image with rsvg-convert', [
            'command' => $process->getCommandLine(),
        ]);
        $process->mustRun();
        $content = $process->getOutput();

        $sourceScale = 1.0;

        if (null !== $transformation->binaryWidth) {
            $size = getimagesizefromstring($content);

            if (false === $size) {
                throw new \RuntimeException(\sprintf('rsvg-convert did not output a PNG image: %s', $process->getErrorOutput()));
            }

            // the rendered width may slightly differ from the requested one
            $sourceScale = $size[0] / $transformation->binaryWidth;
        }

        return [$content, $sourceScale];
    }

    private function supportsAvifOutput(): bool
    {
        return match (true) {
            $this->imagine instanceof \Imagine\Gd\Imagine => \function_exists('imageavif'),
            $this->imagine instanceof \Imagine\Imagick\Imagine => class_exists(\Imagick::class) && [] !== \Imagick::queryFormats('AVIF'),
            $this->imagine instanceof \Imagine\Gmagick\Imagine => class_exists(\Gmagick::class) && [] !== (new \Gmagick())->queryFormats('AVIF'),
            default => true,
        };
    }
}
