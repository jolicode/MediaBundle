<?php

namespace JoliCode\MediaBundle\Processor;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Exception\RasterizationTimedOutException;
use JoliCode\MediaBundle\Exception\RasterizerUnavailableException;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Rasterizer\RasterizerInterface;
use JoliCode\MediaBundle\Variation\Variation;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\Service\ResetInterface;

class ProcessorContainer implements ResetInterface
{
    /**
     * @var array<string, ProcessorInterface>
     */
    private array $processors = [];

    /**
     * @var array<string, ?RasterizerInterface>
     */
    private array $rasterizersByFormat = [];

    /**
     * The variations of a media are usually generated in a row: its last rasterization is kept.
     *
     * @var array{string, Binary|RasterizationFailedException}|null
     */
    private ?array $lastRasterization = null;

    /**
     * @var array<string, bool>
     */
    private array $knownRasterizationFailures = [];

    /**
     * @param iterable<RasterizerInterface> $rasterizers
     */
    public function __construct(
        private readonly iterable $rasterizers = [],
        private readonly ?CacheItemPoolInterface $rasterizationFailureCache = null,
    ) {
    }

    public function add(string $name, ProcessorInterface $processor): void
    {
        $this->processors[$name] = $processor;
        $this->rasterizersByFormat = [];
    }

    public function canProcessInputFormat(string $inputFormat, ?Variation $variation = null): bool
    {
        if ($this->canReadFormat($inputFormat, $variation)) {
            return true;
        }

        $rasterizer = $this->getRasterizer($inputFormat);

        return $rasterizer instanceof RasterizerInterface && $this->canReadFormat($rasterizer->getOutputFormat()->value, $variation);
    }

    public function canProcessOutputFormat(string $outputFormat, ?Variation $variation = null): bool
    {
        foreach ($this->getEnabledProcessors($variation) as $processor) {
            if ($processor->canProcessOutputFormat($outputFormat)) {
                return true;
            }
        }

        return false;
    }

    public function get(string $name): ProcessorInterface
    {
        if (!$this->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Processor "%s" not found.', $name));
        }

        return $this->processors[$name];
    }

    /**
     * @return Format[]
     */
    public function getProcessableInputFormats(): array
    {
        $formats = [];
        $uniqueFormats = [];

        foreach ($this->processors as $processor) {
            $formats = array_merge($formats, $processor->getProcessableInputFormats());
        }

        foreach ($formats as $format) {
            $uniqueFormats[$format->value] ??= $format;
        }

        return array_values($uniqueFormats);
    }

    /**
     * The format the processors are given for a media of the given format.
     *
     * @internal
     */
    public function getProcessedFormat(string $mediaFormat): string
    {
        return $this->getRasterizer($mediaFormat)?->getOutputFormat()->value ?? $mediaFormat;
    }

    /**
     * The rasterizer of the media of the given format, when no processor reads it.
     */
    public function getRasterizer(string $mediaFormat): ?RasterizerInterface
    {
        if (\array_key_exists($mediaFormat, $this->rasterizersByFormat)) {
            return $this->rasterizersByFormat[$mediaFormat];
        }

        $this->rasterizersByFormat[$mediaFormat] = null;

        if ($this->canReadFormat($mediaFormat)) {
            return null;
        }

        foreach ($this->rasterizers as $rasterizer) {
            if ($rasterizer->supportsFormat($mediaFormat)) {
                return $this->rasterizersByFormat[$mediaFormat] = $rasterizer;
            }
        }

        return null;
    }

    /**
     * @throws RasterizationFailedException remembered until the media changes, for a day or for an hour when it timed out
     */
    public function rasterize(Media $media): Binary
    {
        $rasterizer = $this->getRasterizer($media->getFormat()) ?? throw new \LogicException(\sprintf('No rasterizer handles the media "%s".', $media->getPath()));
        $key = $this->getRasterizationKey($media);

        if ($key === ($this->lastRasterization[0] ?? null)) {
            return $this->lastRasterization[1] instanceof Binary ? $this->lastRasterization[1] : throw $this->lastRasterization[1];
        }

        $failure = $this->rasterizationFailureCache?->getItem('joli_media_rasterization_failure_' . hash('sha256', $key));

        if (true === $failure?->isHit()) {
            throw new RasterizationFailedException($media, $rasterizer->getName(), (string) $failure->get());
        }

        try {
            $binary = $rasterizer->rasterize($media);
        } catch (RasterizationFailedException $rasterizationFailedException) {
            $this->lastRasterization = [$key, $rasterizationFailedException];
            unset($this->knownRasterizationFailures[$key]);

            if ($failure instanceof CacheItemInterface && !$rasterizationFailedException instanceof RasterizerUnavailableException) {
                $this->rasterizationFailureCache->save($failure
                    ->set($rasterizationFailedException->getMessage())
                    ->expiresAfter($rasterizationFailedException instanceof RasterizationTimedOutException ? 3600 : 86400));
            }

            throw $rasterizationFailedException;
        }

        $this->lastRasterization = [$key, $binary];

        return $binary;
    }

    public function reset(): void
    {
        $this->lastRasterization = null;
        $this->knownRasterizationFailures = [];
    }

    public function isRasterized(Media $media): bool
    {
        return $this->getRasterizationKey($media) === ($this->lastRasterization[0] ?? null) && $this->lastRasterization[1] instanceof Binary;
    }

    /**
     * Whether the last rasterization of the media failed, so that it is not submitted again.
     */
    public function hasRasterizationFailed(Media $media): bool
    {
        $key = $this->getRasterizationKey($media);

        if ($key === ($this->lastRasterization[0] ?? null)) {
            return $this->lastRasterization[1] instanceof RasterizationFailedException && !$this->lastRasterization[1] instanceof RasterizerUnavailableException;
        }

        return $this->knownRasterizationFailures[$key] ??= true === $this->rasterizationFailureCache?->hasItem('joli_media_rasterization_failure_' . hash('sha256', $key));
    }

    /**
     * @return iterable<RasterizerInterface>
     */
    public function getRasterizers(): iterable
    {
        return $this->rasterizers;
    }

    /**
     * @return string[]
     */
    public function getPotentiallyProcessableInputExtension(): array
    {
        $extensions = [];

        foreach ($this->getProcessableInputFormats() as $inputFormat) {
            $extensions = array_merge($extensions, $inputFormat->getPossibleExtensions());
        }

        return array_unique($extensions);
    }

    public function getProcessor(string $inputFormat, ?string $variationFormat = null): ProcessorInterface
    {
        return $this->getProcessors($inputFormat, $variationFormat)[0];
    }

    /**
     * @return ProcessorInterface[]
     */
    public function getProcessors(string $inputFormat, ?string $variationFormat = null, ?Variation $variation = null): array
    {
        $outputFormat = $this->getOutputFormat($inputFormat, $variationFormat);
        $enabledProcessors = $this->getEnabledProcessors($variation);
        $processors = [];

        if (isset($enabledProcessors['cwebp'])
            && $this->get('cwebp')->canProcessInputFormat($inputFormat)
            && $this->get('cwebp')->canProcessOutputFormat($outputFormat)
        ) {
            $processors[] = $this->get('cwebp');
        }

        if (isset($enabledProcessors['gif2webp'])
            && $this->get('gif2webp')->canProcessInputFormat($inputFormat)
            && $this->get('gif2webp')->canProcessOutputFormat($outputFormat)
        ) {
            $processors[] = $this->get('gif2webp');
        }

        if (isset($enabledProcessors['gifsicle'])
            && $this->get('gifsicle')->canProcessInputFormat($inputFormat)
            && $this->get('gifsicle')->canProcessOutputFormat($outputFormat)
        ) {
            $processors[] = $this->get('gifsicle');
        }

        if (isset($enabledProcessors['imagine'])
            && $this->get('imagine')->canProcessInputFormat($inputFormat)
            && $this->get('imagine')->canProcessOutputFormat($outputFormat)
        ) {
            $processors[] = $this->get('imagine');
        }

        return $processors;
    }

    public function has(string $name): bool
    {
        return isset($this->processors[$name]);
    }

    /**
     * @return array<string, ProcessorInterface>
     */
    public function list(): array
    {
        return $this->processors;
    }

    public function remove(string $name): void
    {
        if (!$this->has($name)) {
            throw new \InvalidArgumentException(\sprintf('Processor "%s" not found.', $name));
        }

        unset($this->processors[$name]);
    }

    public function removeAll(): void
    {
        $this->processors = [];
        $this->rasterizersByFormat = [];
    }

    private function getRasterizationKey(Media $media): string
    {
        return \sprintf('%s/%s/%d', $media->getLibrary()->getName(), $media->getPath(), $media->getLastModified()->getTimestamp());
    }

    private function canReadFormat(string $format, ?Variation $variation = null): bool
    {
        foreach ($this->getEnabledProcessors($variation) as $processor) {
            if ($processor->canProcessInputFormat($format)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, ProcessorInterface>
     */
    private function getEnabledProcessors(?Variation $variation): array
    {
        if (!$variation instanceof Variation) {
            return $this->processors;
        }

        return array_filter($this->processors, $variation->isProcessorEnabled(...), \ARRAY_FILTER_USE_KEY);
    }

    private function getOutputFormat(string $inputFormat, ?string $variationFormat = null): string
    {
        if (null !== $variationFormat) {
            return $variationFormat;
        }

        return $inputFormat;
    }
}
