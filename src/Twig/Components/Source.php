<?php

namespace JoliCode\MediaBundle\Twig\Components;

use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\Srcset;
use JoliCode\MediaBundle\Model\SrcsetCandidate;
use JoliCode\MediaBundle\Srcset\SrcsetBuilder;
use League\Flysystem\UnableToReadFile;
use Psr\Log\LoggerInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent(
    template: '@JoliMediaBundle/templates/components/Source.html.twig',
)]
class Source
{
    public Media $media;

    public Srcset $srcset;

    public ?string $type = null;

    public ?int $height = null;

    public ?int $width = null;

    /**
     * @var array<value-of<Format>, array<string, string>> format => [descriptor => variation name]
     */
    public array $alternativeSrcsets = [];

    public function __construct(
        private readonly SrcsetBuilder $srcsetBuilder,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->srcset = new Srcset();
    }

    /**
     * @param array<string, string>|string|null $srcset
     */
    public function mount(
        Media $media,
        ?string $variation = null,
        array|string|null $srcset = null,
        bool $skipAutoDimensions = false,
    ): void {
        $this->media = $media;

        if (null !== $variation) {
            $srcset = ['' => $variation];
        } elseif (null === $srcset) {
            throw new \InvalidArgumentException('You must provide either a srcset or a variation name');
        } elseif (\is_string($srcset)) {
            $srcset = ['' => $srcset];
        }

        $candidates = [];
        $types = [];
        $alternativeSrcsets = [];

        foreach ($srcset as $descriptor => $name) {
            try {
                $candidate = $this->srcsetBuilder->createCandidate($media, $name, (string) $descriptor, skipDimensions: $skipAutoDimensions);
            } catch (UnableToReadFile $e) {
                $this->logger?->warning('Could not resolve media variation', [
                    'exception' => $e,
                    'media' => $media,
                    'variation' => $name,
                ]);

                continue;
            }

            if (!$candidate instanceof SrcsetCandidate) {
                throw new \InvalidArgumentException(\sprintf('Media variation "%s" not found for the media "%s".', $name, $media->getPath()));
            }

            $candidates[] = $candidate;
            $mediaVariation = $candidate->mediaVariation;

            if (null === $this->height) {
                $this->width = $candidate->width;
                $this->height = $candidate->height;
            }

            if (null !== $candidate->mimeType) {
                $types[] = $candidate->mimeType;
            }

            foreach ($mediaVariation->getVariation()->getAlternativeVariations() as $format => $alternativeVariation) {
                $alternativeSrcsets[$format][$descriptor] = $alternativeVariation->getName();
            }
        }

        if (\count(array_unique($types)) > 1) {
            $variationNames = array_unique(array_values($srcset));
            sort($variationNames);
            $mimeTypes = array_unique($types);
            sort($mimeTypes);

            throw new \InvalidArgumentException(\sprintf("When defining a picture's source, you must provide the same mime type for all variations. The following variations have different mime types: %s (%s)", implode(', ', $variationNames), implode(', ', $mimeTypes)));
        }

        if ([] !== $types) {
            $this->type = $types[0];
        }

        $this->srcset = new Srcset(...$candidates);

        foreach ($alternativeSrcsets as $format => $alternativeSrcset) {
            if (Format::from($format)->getMimeType() !== $this->type) {
                $this->alternativeSrcsets[$format] = $alternativeSrcset;
            }
        }
    }
}
