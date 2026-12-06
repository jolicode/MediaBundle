<?php

namespace JoliCode\MediaBundle\Variation;

use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\PreProcessor\PreProcessorInterface;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Voter\VoterInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\String\Slugger\SluggerInterface;

class Variation
{
    /**
     * @param array<string, array<string, string[]>> $processorsConfiguration
     * @param array<string, array<string, string[]>> $postProcessorsConfiguration
     * @param VoterInterface[]                       $voters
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
        private ?self $webpAlternativeVariation = null,
        private readonly float $multiplier = 1.0,
        private readonly ?bool $mustStoreWhenGeneratingUrl = null,
        private array $pixelRatioVariations = [],
        private readonly bool $rasterizeSvg = false,
        private readonly ?bool $mustStoreWhenCreatingMedia = null,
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
            $this->webpAlternativeVariation,
            $this->multiplier,
            $this->mustStoreWhenGeneratingUrl,
            $this->pixelRatioVariations,
            $this->rasterizeSvg,
            $this->mustStoreWhenCreatingMedia,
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

        $outputFormat = null;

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
     * @return array<string, string[]>
     */
    public function getProcessorConfiguration(string $processorName): array
    {
        return $this->processorsConfiguration[$processorName] ?? [];
    }

    public function getSlug(): string
    {
        return $this->slugger->slug($this->name)->lower()->toString();
    }

    public function getTransformerChain(): TransformerChain
    {
        return $this->transformerChain;
    }

    public function getWebpAlternativeVariation(): ?self
    {
        return $this->webpAlternativeVariation;
    }

    public function hasWebpAlternativeVariation(): bool
    {
        return $this->webpAlternativeVariation instanceof self;
    }

    public function setWebpAlternativeVariation(self $webpAlternativeVariation): void
    {
        $this->webpAlternativeVariation = $webpAlternativeVariation;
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
