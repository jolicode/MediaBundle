<?php

namespace JoliCode\MediaBundle\Variation;

use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\PreProcessor\PreProcessorInterface;
use JoliCode\MediaBundle\Processor\ProcessorContainer;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Voter\VoterInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\Slugger\SluggerInterface;

class Variation
{
    /**
     * @param array<string, array<string, mixed>>    $processorsConfiguration
     * @param array<string, array<string, string[]>> $postProcessorsConfiguration
     * @param VoterInterface[]                       $voters
     * @param array<value-of<Format>, self>          $alternativeVariations       keyed by format, in the configured order
     * @param self[]                                 $pixelRatioVariations
     */
    public function __construct(
        private readonly string $name,
        private readonly ?Format $format,
        private readonly TransformerChain $transformerChain,
        private readonly SluggerInterface $slugger = new AsciiSlugger(),
        private readonly ServiceLocator $globalPreProcessors = new ServiceLocator([]),
        private readonly ServiceLocator $preProcessors = new ServiceLocator([]),
        private readonly array $processorsConfiguration = [],
        private readonly array $postProcessorsConfiguration = [],
        private readonly array $voters = [],
        private array $alternativeVariations = [],
        private readonly float $multiplier = 1.0,
        private readonly ?bool $mustStoreWhenGeneratingUrl = null,
        private array $pixelRatioVariations = [],
        private readonly bool $rasterizeSvg = false,
        private readonly ?bool $mustStoreWhenCreatingMedia = null,
        private readonly ?bool $mustGenerateAsynchronously = null,
        private readonly ?ProcessorContainer $processorContainer = null,
    ) {
    }

    public function canBeAppliedTo(Media $media): bool
    {
        // by extension, so that it never reaches the storage: the resolver checks the actual format
        if (!$this->rasterizeSvg && Format::SVG === Format::fromName(pathinfo($media->getPath(), \PATHINFO_EXTENSION))) {
            return false;
        }

        foreach ($this->voters as $voter) {
            if (!$voter->vote($media)) {
                return false;
            }
        }

        return true;
    }

    public function cloneWithOutputFormat(Format $format): self
    {
        return new self(
            $this->name,
            $format,
            $this->transformerChain,
            $this->slugger,
            $this->globalPreProcessors,
            $this->preProcessors,
            $this->processorsConfiguration,
            $this->postProcessorsConfiguration,
            $this->voters,
            $this->alternativeVariations,
            $this->multiplier,
            $this->mustStoreWhenGeneratingUrl,
            $this->pixelRatioVariations,
            $this->rasterizeSvg,
            $this->mustStoreWhenCreatingMedia,
            $this->mustGenerateAsynchronously,
            $this->processorContainer,
        );
    }

    public function getFormat(): ?Format
    {
        return $this->format;
    }

    public function getForMedia(Media $media, ?string $guessedFormat = null): MediaVariation
    {
        if ($media->hasVariation($this->name)) {
            return $media->getVariation($this->name);
        }

        if (!$this->canBeAppliedTo($media)) {
            throw new \RuntimeException(\sprintf('The variation "%s" cannot be applied to the media "%s"', $this->name, $media->getPath()));
        }

        if (!$this->format instanceof Format && null !== $guessedFormat && Format::fromName($guessedFormat) instanceof Format) {
            $outputFormat = Format::fromName($guessedFormat);
        } else {
            $outputFormat = $this->getForcedFormatForMedia($media);
        }

        if ($outputFormat instanceof Format && !$outputFormat->identical($media->getFormat())) {
            $mediaVariation = new MediaVariation($media, $this->cloneWithOutputFormat($outputFormat));
        } else {
            $mediaVariation = new MediaVariation($media, $this);
        }

        $media->addVariation($mediaVariation);

        return $mediaVariation;
    }

    public function getMultiplier(): float
    {
        return $this->multiplier;
    }

    public function mustStoreWhenGeneratingUrl(): ?bool
    {
        return $this->mustStoreWhenGeneratingUrl;
    }

    public function mustStoreWhenCreatingMedia(): ?bool
    {
        return $this->mustStoreWhenCreatingMedia;
    }

    public function mustGenerateAsynchronously(): ?bool
    {
        return $this->mustGenerateAsynchronously;
    }

    public function rasterizesSvg(): bool
    {
        return $this->rasterizeSvg;
    }

    /**
     * @return self[] this variation included, ordered by increasing pixel ratio
     */
    public function getPixelRatioVariations(): array
    {
        return $this->pixelRatioVariations;
    }

    public function setPixelRatioVariations(self ...$pixelRatioVariations): void
    {
        usort($pixelRatioVariations, static fn (self $a, self $b): int => $a->getMultiplier() <=> $b->getMultiplier());

        $this->pixelRatioVariations = $pixelRatioVariations;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, string[]>
     */
    public function getPostProcessorConfiguration(string $postProcessorName): array
    {
        return $this->postProcessorsConfiguration[$postProcessorName] ?? [];
    }

    /**
     * @return \Generator<PreProcessorInterface>
     */
    public function getPreProcessors(): \Generator
    {
        foreach ($this->globalPreProcessors as $id => $service) {
            yield $id => $service;
        }

        foreach ($this->preProcessors as $id => $service) {
            yield $id => $service;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getProcessorConfiguration(string $processorName): array
    {
        return $this->processorsConfiguration[$processorName] ?? [];
    }

    public function isProcessorEnabled(string $processorName): bool
    {
        return false !== ($this->getProcessorConfiguration($processorName)['enabled'] ?? true);
    }

    public function getSlug(): string
    {
        return $this->slugger->slug($this->name)->lower()->toString();
    }

    public function getTransformerChain(): TransformerChain
    {
        return $this->transformerChain;
    }

    public function addAlternativeVariation(self $variation): void
    {
        $format = $variation->getFormat();

        if (!$format instanceof Format || !$format->isAlternativeFormat()) {
            throw new \LogicException(\sprintf('The variation "%s" cannot be an alternative of "%s": an alternative variation must force one of the %s formats.', $variation->getName(), $this->name, implode(', ', array_map(static fn (Format $format): string => $format->value, Format::ALTERNATIVE_FORMATS))));
        }

        $this->alternativeVariations[$format->value] = $variation;
    }

    public function getAlternativeVariation(Format $format): ?self
    {
        return $this->getAlternativeVariations()[$format->value] ?? null;
    }

    /**
     * @return array<value-of<Format>, self> keyed by format, in the configured order, without the formats that no processor can output
     */
    public function getAlternativeVariations(): array
    {
        if (!$this->processorContainer instanceof ProcessorContainer) {
            return $this->alternativeVariations;
        }

        return array_filter(
            $this->alternativeVariations,
            fn (self $variation, string $format): bool => $this->processorContainer->canProcessOutputFormat($format, $variation),
            \ARRAY_FILTER_USE_BOTH,
        );
    }

    public function hasAlternativeVariations(): bool
    {
        return [] !== $this->getAlternativeVariations();
    }

    /**
     * @deprecated since 0.13.0, use getAlternativeVariation(Format::WEBP) instead
     */
    public function getWebpAlternativeVariation(): ?self
    {
        trigger_deprecation('jolicode/media-bundle', '0.13.0', 'The "%s()" method is deprecated, use "getAlternativeVariation(Format::WEBP)" instead.', __METHOD__);

        return $this->getAlternativeVariation(Format::WEBP);
    }

    /**
     * @deprecated since 0.13.0, use getAlternativeVariation(Format::WEBP) instead
     */
    public function hasWebpAlternativeVariation(): bool
    {
        trigger_deprecation('jolicode/media-bundle', '0.13.0', 'The "%s()" method is deprecated, use "getAlternativeVariation(Format::WEBP)" instead.', __METHOD__);

        return $this->getAlternativeVariation(Format::WEBP) instanceof self;
    }

    /**
     * @deprecated since 0.13.0, use addAlternativeVariation() instead
     */
    public function setWebpAlternativeVariation(self $webpAlternativeVariation): void
    {
        trigger_deprecation('jolicode/media-bundle', '0.13.0', 'The "%s()" method is deprecated, use "addAlternativeVariation()" instead.', __METHOD__);

        $this->addAlternativeVariation($webpAlternativeVariation);
    }

    private function getForcedFormatForMedia(Media $media): ?Format
    {
        if (!$this->format instanceof Format) {
            foreach ($this->getPreProcessors() as $preProcessor) {
                if (null !== $preProcessor->getDefaultOutputFormat() && $preProcessor->supports($media->getBinary())) {
                    return $preProcessor->getDefaultOutputFormat();
                }
            }
        }

        return null;
    }
}
