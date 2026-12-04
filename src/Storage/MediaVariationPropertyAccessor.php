<?php

namespace JoliCode\MediaBundle\Storage;

use JoliCode\MediaBundle\Binary\ImageDimensionsGuesser;
use JoliCode\MediaBundle\Binary\MimeTypeGuesser;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Storage\Strategy\StorageStrategyInterface;
use JoliCode\MediaBundle\Variation\Variation;
use League\Flysystem\Filesystem;
use League\Flysystem\UnableToRetrieveMetadata;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class MediaVariationPropertyAccessor
{
    use MissingFileCacheTrait;

    public function __construct(
        private readonly string $libraryName,
        private readonly StorageStrategyInterface $strategy,
        private readonly Filesystem $filesystem,
        private readonly MimeTypeGuesser $mimeTypeGuesser,
        private readonly CacheInterface $cache,
        private readonly int $expiresAfter = 3600 * 24,
    ) {
    }

    public function clearCache(string $path, Variation $variation): void
    {
        $this->cache->delete($this->getCacheKey($path, $variation, 'filesize'));
        $this->cache->delete($this->getCacheKey($path, $variation, 'format'));
        $this->cache->delete($this->getCacheKey($path, $variation, 'mime_type'));
        $this->cache->delete($this->getCacheKey($path, $variation, 'pixel_dimensions'));
        $this->cache->delete($this->getLastModifiedCacheKey($path, $variation));
        $this->cache->delete($this->getStoredCacheKey($path, $variation));
    }

    /**
     * Records that the variation file has just been written, so that the next
     * isStored() call does not have to reach the storage backend.
     */
    public function markAsStored(string $path, Variation $variation): void
    {
        $key = $this->getStoredCacheKey($path, $variation);
        $this->cache->delete($key);
        $this->cache->get($key, function (ItemInterface $item): bool {
            $item->expiresAfter($this->expiresAfter);

            return true;
        });
    }

    public function isStored(string $path, Variation $variation): bool
    {
        return $this->cache->get(
            $this->getStoredCacheKey($path, $variation),
            function (ItemInterface $item, bool &$save = true) use ($path, $variation): bool {
                $item->expiresAfter($this->expiresAfter);

                // a missing variation may be generated at any time, so only its presence is cached
                return $save = $this->filesystem->has($this->strategy->getPath($path, $variation));
            },
        );
    }

    public function getMimeType(string $path, Variation $variation): string
    {
        return $this->cache->get(
            $this->getCacheKey($path, $variation, 'mime_type'),
            function (ItemInterface $item) use ($path, $variation): string {
                $this->expireEarlyWhenMissing($item, $this->strategy->getPath($path, $variation));

                return $this->guessMimeType($path, $variation);
            },
        );
    }

    public function getFormat(string $path, Variation $variation): string
    {
        return $this->cache->get(
            $this->getCacheKey($path, $variation, 'format'),
            function (ItemInterface $item) use ($path, $variation): string {
                $this->expireEarlyWhenMissing($item, $this->strategy->getPath($path, $variation));

                return $this->guessFormat($path, $variation);
            },
        );
    }

    public function getFileSize(string $path, Variation $variation): int
    {
        return $this->cache->get(
            $this->getCacheKey($path, $variation, 'filesize'),
            function (ItemInterface $item) use ($path, $variation): int {
                $this->expireEarlyWhenMissing($item, $this->strategy->getPath($path, $variation));

                return $this->guessFilesize($path, $variation);
            },
        );
    }

    /**
     * @return false|array{height: int, width: int}
     */
    public function getPixelDimensions(string $path, Variation $variation): array|false
    {
        return $this->cache->get(
            $this->getCacheKey($path, $variation, 'pixel_dimensions'),
            function (ItemInterface $item) use ($path, $variation): array|false {
                $this->expireEarlyWhenMissing($item, $this->strategy->getPath($path, $variation));

                return $this->guessPixelDimensions($path, $variation);
            },
        );
    }

    public function getLastModified(string $path, Variation $variation): int
    {
        return $this->cache->get(
            $this->getLastModifiedCacheKey($path, $variation),
            function (ItemInterface $item) use ($path, $variation): int {
                $item->expiresAfter($this->expiresAfter);

                try {
                    return $this->filesystem->lastModified($this->strategy->getPath($path, $variation));
                } catch (UnableToRetrieveMetadata) {
                    $item->expiresAfter(self::MISSING_FILE_EXPIRES_AFTER);

                    return $this->getMissingFileTimestamp();
                }
            },
        );
    }

    private function getCacheKey(string $path, Variation $variation, string $property): string
    {
        return CacheKeySanitizer::sanitize(\sprintf(
            'joli_media_property_%s_%s_%s_%s_%s',
            $this->libraryName,
            $variation->getName(),
            Resolver::normalizePath($path),
            $this->getLastModified($path, $variation),
            $property,
        ));
    }

    private function getLastModifiedCacheKey(string $path, Variation $variation): string
    {
        return CacheKeySanitizer::sanitize(\sprintf(
            'joli_media_property_%s_%s_%s_lastModified',
            $this->libraryName,
            $variation->getName(),
            Resolver::normalizePath($path),
        ));
    }

    private function getStoredCacheKey(string $path, Variation $variation): string
    {
        return CacheKeySanitizer::sanitize(\sprintf(
            'joli_media_property_%s_%s_%s_stored',
            $this->libraryName,
            $variation->getName(),
            Resolver::normalizePath($path),
        ));
    }

    private function guessFilesize(string $path, Variation $variation): int
    {
        try {
            return $this->filesystem->fileSize($this->strategy->getPath($path, $variation));
        } catch (UnableToRetrieveMetadata) {
            return 0;
        }
    }

    private function guessFormat(string $path, Variation $variation): string
    {
        $mimeType = $this->getMimeType($path, $variation);

        return $this->mimeTypeGuesser->getPossibleExtension($mimeType);
    }

    private function guessMimeType(string $path, Variation $variation): string
    {
        $path = $this->strategy->getPath($path, $variation);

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

    /**
     * @return false|array{height: int, width: int}
     */
    private function guessPixelDimensions(string $path, Variation $variation): array|false
    {
        if (!str_starts_with($this->getMimeType($path, $variation), 'image/')) {
            return false;
        }

        $path = $this->strategy->getPath($path, $variation);

        if (!$this->filesystem->has($path)) {
            return false;
        }

        return ImageDimensionsGuesser::guess($this->filesystem->read($path));
    }
}
