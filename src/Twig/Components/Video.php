<?php

namespace JoliCode\MediaBundle\Twig\Components;

use JoliCode\MediaBundle\Exception\MediaNotFoundException;
use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\NullMedia;
use JoliCode\MediaBundle\Resolver\Resolver;
use Psr\Log\LoggerInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

#[AsTwigComponent(
    template: '@JoliMediaBundle/templates/components/Video.html.twig',
)]
class Video
{
    public string $path;

    public ?string $type = null;

    public ?string $poster = null;

    public ?int $width = null;

    public ?int $height = null;

    public function __construct(
        private readonly Resolver $resolver,
        private readonly LibraryContainer $libraries,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return array<string, bool|string>
     */
    public function getAttributeDefaults(): array
    {
        return [
            'controls' => true,
            'preload' => null !== $this->poster ? 'none' : 'metadata',
        ];
    }

    public function mount(
        ?Media $media = null,
        ?string $path = null,
        ?string $library = null,
        ?string $poster = null,
        ?string $width = null,
        ?string $height = null,
        bool $skipAutoDimensions = false,
    ): void {
        if ($media instanceof NullMedia) {
            $this->logger?->error(\sprintf(
                'The media "%s" could not be resolved in the library "%s", and it will be rendered as a <video> tag with a non-existent source.',
                $media->getPath(),
                $media->getLibrary()->getName(),
            ));
            $path = $media->getPath();
            $library ??= $media->getLibrary()->getName();
            $media = null;
        } elseif ($media instanceof Media) {
            if (null !== $path) {
                throw new \InvalidArgumentException('You must provide either a media or a path, not both');
            }
        } else {
            if (null === $path) {
                throw new \InvalidArgumentException('You must provide either a media or a path');
            }

            try {
                $media = $this->resolver->resolveMedia($path, $library);
            } catch (MediaNotFoundException) {
                $this->logger?->warning(\sprintf(
                    'The media "%s" could not be resolved%s',
                    $path,
                    null !== $library ? \sprintf(' in the library "%s"', $library) : '',
                ));
                $media = null;
            }
        }

        $this->width = null !== $width ? (int) $width : null;
        $this->height = null !== $height ? (int) $height : null;

        if (!$media instanceof Media) {
            $this->path = $this->libraries->get($library)->getOriginalStorage()->getUrl($path);

            return;
        }

        $this->path = $media->getUrl();
        $this->type = $media->getMimeType();

        if ('video' !== $media->getFileType()) {
            $this->logger?->warning(\sprintf('The media "%s" is not a video', $media->getPath()));
        }

        if (null === $poster || !$this->resolver->isMediaProcessable($media, $poster)) {
            return;
        }

        $posterVariation = $media->createVariation($poster);
        $this->poster = $posterVariation->getUrl();

        if (null !== $width || null !== $height || $skipAutoDimensions) {
            return;
        }

        $dimensions = $posterVariation->isStored() ? $posterVariation->getPixelDimensions() : false;

        if (\is_array($dimensions)) {
            $this->width = $dimensions['width'];
            $this->height = $dimensions['height'];
        }
    }
}
