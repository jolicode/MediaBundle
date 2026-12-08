<?php

namespace JoliCode\MediaBundle\Storage;

use JoliCode\MediaBundle\Binary\ImageDimensionsGuesser;
use JoliCode\MediaBundle\Binary\MimeTypeGuesser;
use JoliCode\MediaBundle\Placeholder\ThumbHashEncoder;
use JoliCode\MediaBundle\Resolver\Resolver;
use League\Flysystem\Filesystem;
use League\Flysystem\UnableToRetrieveMetadata;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class MediaPropertyAccessor
{
    use MissingFileCacheTrait;

    public function __construct(
        private readonly string $libraryName,
        private readonly Filesystem $filesystem,
        private readonly MimeTypeGuesser $mimeTypeGuesser,
        private readonly CacheInterface $cache,
        private readonly int $expiresAfter = 3600 * 24,
        private readonly ?ThumbHashEncoder $thumbHashEncoder = null,
    ) {
    }

    public function clearCache(string $path): void
    {
        $this->cache->delete($this->getCacheKey($path, 'filesize'));
        $this->cache->delete($this->getCacheKey($path, 'format'));
        $this->cache->delete($this->getCacheKey($path, 'mime_type'));
        $this->cache->delete($this->getCacheKey($path, 'pixel_dimensions'));
        $this->cache->delete($this->getCacheKey($path, 'thumbhash'));
        $this->cache->delete($this->getLastModifiedCacheKey($path));
    }

    public function getMimeType(string $path): string
    {
        return $this->cache->get(
            $this->getCacheKey($path, 'mime_type'),
            function (ItemInterface $item) use ($path): string {
                $this->expireEarlyWhenMissing($item, $path);

                return $this->guessMimeType($path);
            },
        );
    }

    public function getFormat(string $path): string
    {
        return $this->cache->get(
            $this->getCacheKey($path, 'format'),
            function (ItemInterface $item) use ($path): string {
                $this->expireEarlyWhenMissing($item, $path);

                return $this->guessFormat($path);
            },
        );
    }

    public function getFileSize(string $path): int
    {
        return $this->cache->get(
            $this->getCacheKey($path, 'filesize'),
            function (ItemInterface $item) use ($path): int {
                $this->expireEarlyWhenMissing($item, $path);

                return $this->guessFilesize($path);
            },
        );
    }

    /**
     * @return false|array{height: int, width: int}
     */
    public function getPixelDimensions(string $path): array|false
    {
        return $this->cache->get(
            $this->getCacheKey($path, 'pixel_dimensions'),
            /**
             * @return false|array{height: int, width: int}
             */
            function (ItemInterface $item) use ($path): array|false {
                $this->expireEarlyWhenMissing($item, $path);

                return $this->guessPixelDimensions($path);
            },
        );
    }

    public function getThumbHash(string $path): ?string
    {
        return $this->cache->get(
            $this->getCacheKey($path, 'thumbhash'),
            function (ItemInterface $item) use ($path): ?string {
                $this->expireEarlyWhenMissing($item, $path);

                return $this->guessThumbHash($path);
            },
        );
    }

    public function getLastModified(string $path): int
    {
        return $this->cache->get(
            $this->getLastModifiedCacheKey($path),
            function (ItemInterface $item) use ($path): int {
                $item->expiresAfter($this->expiresAfter);

                try {
                    return $this->filesystem->lastModified($path);
                } catch (UnableToRetrieveMetadata) {
                    $item->expiresAfter(self::MISSING_FILE_EXPIRES_AFTER);

                    return $this->getMissingFileTimestamp();
                }
            },
        );
    }

    private function getCacheKey(string $path, string $property): string
    {
        return CacheKeySanitizer::sanitize(\sprintf(
            'joli_media_property_%s_%s_%s_%s',
            $this->libraryName,
            Resolver::normalizePath($path),
            $this->getLastModified($path),
            $property,
        ));
    }

    private function getLastModifiedCacheKey(string $path): string
    {
        return CacheKeySanitizer::sanitize(\sprintf(
            'joli_media_property_%s_%s_lastModified',
            $this->libraryName,
            Resolver::normalizePath($path),
        ));
    }

    private function guessFilesize(string $path): int
    {
        try {
            return $this->filesystem->fileSize($path);
        } catch (UnableToRetrieveMetadata) {
            return 0;
        }
    }

    private function guessFormat(string $path): string
    {
        $mimeType = $this->getMimeType($path);

        return $this->mimeTypeGuesser->getPossibleExtension($mimeType);
    }

    private function guessMimeType(string $path): string
    {
        try {
            $mimeType = $this->filesystem->mimeType($path);
        } catch (UnableToRetrieveMetadata) {
            if (!$this->filesystem->has($path)) {
                return 'application/octet-stream';
            }

            // try to guess the mime type from the content
            $mimeType = $this->mimeTypeGuesser->guessMimeTypeFromContent(
                $this->filesystem->read($path),
            );
        }

        return $mimeType;
    }

    private function guessThumbHash(string $path): ?string
    {
        if (!$this->thumbHashEncoder instanceof ThumbHashEncoder) {
            return null;
        }

        if (!str_starts_with($this->getMimeType($path), 'image/')) {
            return null;
        }

        if (!$this->filesystem->has($path)) {
            return null;
        }

        try {
            return $this->thumbHashEncoder->encode($this->filesystem->read($path));
        } catch (\RuntimeException) {
            // the image cannot be decoded
            return null;
        }
    }

    /**
     * @return false|array{height: int, width: int}
     */
    private function guessPixelDimensions(string $path): array|false
    {
        if (!str_starts_with($this->getMimeType($path), 'image/')) {
            return false;
        }

        if (!$this->filesystem->has($path)) {
            return false;
        }

        return ImageDimensionsGuesser::guess($this->filesystem->read($path));
    }
}
