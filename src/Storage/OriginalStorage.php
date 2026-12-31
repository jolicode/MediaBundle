<?php

namespace JoliCode\MediaBundle\Storage;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Binary\MimeTypeGuesser;
use JoliCode\MediaBundle\Event\MediaEvents;
use JoliCode\MediaBundle\Event\PostCreateFolderEvent;
use JoliCode\MediaBundle\Event\PostCreateMediaEvent;
use JoliCode\MediaBundle\Event\PostDeleteFolderEvent;
use JoliCode\MediaBundle\Event\PostDeleteMediaEvent;
use JoliCode\MediaBundle\Event\PostMoveFolderEvent;
use JoliCode\MediaBundle\Event\PostMoveMediaEvent;
use JoliCode\MediaBundle\Event\PreCreateFolderEvent;
use JoliCode\MediaBundle\Event\PreCreateMediaEvent;
use JoliCode\MediaBundle\Event\PreDeleteFolderEvent;
use JoliCode\MediaBundle\Event\PreDeleteMediaEvent;
use JoliCode\MediaBundle\Event\PreMoveFolderEvent;
use JoliCode\MediaBundle\Event\PreMoveMediaEvent;
use JoliCode\MediaBundle\Event\PreResolveMediaEvent;
use JoliCode\MediaBundle\Exception\ForbiddenPathException;
use JoliCode\MediaBundle\Exception\MediaNotFoundException;
use JoliCode\MediaBundle\Exception\PathAlreadyExistsException;
use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Storage\Strategy\StorageStrategyInterface;
use League\Flysystem\DirectoryListing;
use League\Flysystem\Filesystem;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToGenerateTemporaryUrl;
use League\Flysystem\UnableToMoveFile;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class OriginalStorage
{
    private Library $library;

    private readonly string $trashPath;

    public function __construct(
        private readonly StorageStrategyInterface $strategy,
        private readonly Filesystem $filesystem,
        private readonly string $urlPath,
        private readonly bool $enableServeUsingPhp,
        string $trashPath,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly MimeTypeGuesser $mimeTypeGuesser,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly MediaPropertyAccessor $mediaPropertyAccessor,
    ) {
        $this->trashPath = Resolver::normalizePath($trashPath);

        if ('' === $this->trashPath) {
            throw new \InvalidArgumentException('The trash path cannot be empty.');
        }
    }

    public function __serialize(): array
    {
        throw new \LogicException(\sprintf('A "%s" is a service and must not be serialized. Serialize the media it holds instead.', self::class));
    }

    public function assertPathIsNotTrash(string $path): void
    {
        if ($this->isTrashPath($path)) {
            throw new ForbiddenPathException($this->trashPath);
        }
    }

    public function createDirectory(string $path): void
    {
        $path = Resolver::normalizePath($path);
        $this->assertPathIsNotTrash($path);

        if ($this->dispatcher->hasListeners(MediaEvents::PRE_CREATE_FOLDER)) {
            $event = new PreCreateFolderEvent($this, $path);
            $this->dispatcher->dispatch($event, MediaEvents::PRE_CREATE_FOLDER);
        }

        $this->filesystem->createDirectory($path);

        if ($this->dispatcher->hasListeners(MediaEvents::POST_CREATE_FOLDER)) {
            $event = new PostCreateFolderEvent($this, $path);
            $this->dispatcher->dispatch($event, MediaEvents::POST_CREATE_FOLDER);
        }
    }

    public function createMedia(string $path, string $content): Media
    {
        $mimeType = $this->mimeTypeGuesser->guessMimeTypeFromContent($content);
        $format = $this->mimeTypeGuesser->getPossibleExtension($mimeType);
        $binary = new Binary(
            $mimeType,
            $format,
            $content,
            $path,
        );

        return $this->createMediaFromBinary($path, $binary);
    }

    public function createMediaFromBinary(string $path, Binary $binary): Media
    {
        $path = Resolver::normalizePath($path);
        $this->assertPathIsNotTrash($path);

        if ($this->dispatcher->hasListeners(MediaEvents::PRE_CREATE_MEDIA)) {
            $event = new PreCreateMediaEvent($this, $path, $binary);
            $this->dispatcher->dispatch($event, MediaEvents::PRE_CREATE_MEDIA);
            $binary = $event->binary;
        }

        $this->getLibrary()->deleteAllVariations($path);
        $this->filesystem->write($path, $binary->getContent());
        $this->mediaPropertyAccessor->clearCache($path);
        $media = new Media($path, $this, $binary);

        if ($this->dispatcher->hasListeners(MediaEvents::POST_CREATE_MEDIA)) {
            $event = new PostCreateMediaEvent($this, $media);
            $this->dispatcher->dispatch($event, MediaEvents::POST_CREATE_MEDIA);
        }

        return $media;
    }

    public function delete(string $path): void
    {
        $path = Resolver::normalizePath($path);
        $this->assertPathIsNotTrash($path);

        $this->doDelete($path);
    }

    public function deleteDirectory(string $path): void
    {
        $path = Resolver::normalizePath($path);
        $this->assertPathIsNotTrash($path);

        if ('' === $path) {
            throw new ForbiddenPathException($path);
        }

        if ($this->dispatcher->hasListeners(MediaEvents::PRE_DELETE_FOLDER)) {
            $event = new PreDeleteFolderEvent($this, $path);
            $this->dispatcher->dispatch($event, MediaEvents::PRE_DELETE_FOLDER);
        }

        if ($this->dispatcher->hasListeners(MediaEvents::POST_DELETE_FOLDER)) {
            // create a temporary path to avoid deleting the directory
            $trashDirectory = \sprintf('%s/%s', $this->trashPath, uniqid());
            $this->filesystem->createDirectory($trashDirectory);
            $trashPath = \sprintf('%s/%s', $trashDirectory, $path);
            $this->moveDirectory($path, $trashPath);

            try {
                $event = new PostDeleteFolderEvent($this, $path);
                $this->dispatcher->dispatch($event, MediaEvents::POST_DELETE_FOLDER);
            } catch (\Throwable $e) {
                // if an exception is thrown, we rollback the deletion
                $this->moveDirectory($trashPath, $path);
                $this->filesystem->deleteDirectory($trashDirectory);

                throw $e;
            }

            // if no exception was thrown, perform the deletion
            foreach ($this->listTrashedMedias($trashPath) as $media) {
                $this->doDelete($media->getPath());
                $realPath = substr($media->getPath(), \strlen($trashDirectory) + 1);
                $this->mediaPropertyAccessor->clearCache($realPath);
                $this->library->deleteAllVariations($realPath);
            }

            $this->filesystem->deleteDirectory($trashDirectory);
        } else {
            // if no event listeners, just delete the directory
            foreach ($this->listMedias($path, recursive: true) as $media) {
                $this->delete($media->getPath());
                $this->library->deleteAllVariations($media->getPath());
            }

            $this->filesystem->deleteDirectory($path);
        }
    }

    /**
     * The checksum of the original file, read from the storage backend and
     * never cached, so that it tells whether the media was replaced.
     *
     * @throws MediaNotFoundException
     */
    public function getChecksum(string $path): string
    {
        $path = Resolver::normalizePath($path);

        if (!$this->has($path)) {
            throw new MediaNotFoundException(\sprintf('The media "%s" does not exist in the library "%s".', $path, $this->getLibrary()->getName()));
        }

        return $this->filesystem->checksum($this->strategy->getPath($path));
    }

    public function get(string $path): Binary
    {
        $path = $this->strategy->getPath($path);
        $mimeType = $this->getMimeType($path);
        $format = $this->mimeTypeGuesser->getPossibleExtension($mimeType);

        return new Binary(
            $mimeType,
            $format,
            $this->filesystem->read($path),
            $path,
        );
    }

    public function getFileSize(string $path): int
    {
        return $this->mediaPropertyAccessor->getFileSize($path);
    }

    public function getFilesystem(): Filesystem
    {
        return $this->filesystem;
    }

    public function getFormat(string $path): string
    {
        return $this->mediaPropertyAccessor->getFormat($path);
    }

    public function getMimeType(string $path): string
    {
        return $this->mediaPropertyAccessor->getMimeType($path);
    }

    /**
     * @return false|array{height: int, width: int}
     */
    public function getPixelDimensions(string $path): array|false
    {
        return $this->mediaPropertyAccessor->getPixelDimensions($path);
    }

    public function getLastModified(string $path): int
    {
        return $this->mediaPropertyAccessor->getLastModified($path);
    }

    public function getThumbHash(string $path): ?string
    {
        return $this->mediaPropertyAccessor->getThumbHash($path);
    }

    public function getLibrary(): Library
    {
        return $this->library;
    }

    public function getMediaPropertyAccessor(): MediaPropertyAccessor
    {
        return $this->mediaPropertyAccessor;
    }

    public function getStrategy(): StorageStrategyInterface
    {
        return $this->strategy;
    }

    /**
     * Generates a pre-signed URL pointing directly at the storage backend, valid
     * until the given expiration date (one hour by default).
     *
     * @param array<string, mixed> $config extra options forwarded to the filesystem adapter
     *
     * @throws UnableToGenerateTemporaryUrl when unsupported by the configured filesystem adapter
     */
    public function getTemporaryUrl(
        string $path,
        \DateTimeInterface|\DateInterval|null $expiresAt = null,
        array $config = [],
    ): string {
        return $this->filesystem->temporaryUrl(
            $this->strategy->getPath(Resolver::normalizePath($path)),
            TemporaryUrlExpiration::resolve($expiresAt),
            $config,
        );
    }

    public function getTrashPath(): string
    {
        return $this->trashPath;
    }

    public function getUrl(
        string $path,
        int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH,
    ): string {
        $parameters = [
            'slug' => $this->strategy->getFilePath(Resolver::normalizePath($path)),
        ];

        return $this->urlGenerator->generate(
            $this->getRouteName(),
            $parameters,
            $referenceType,
        );
    }

    public function getUrlPath(): string
    {
        return $this->urlPath;
    }

    public function has(string $path): bool
    {
        return $this->filesystem->fileExists($this->strategy->getPath($path));
    }

    public function hasDirectory(string $path): bool
    {
        return $this->filesystem->directoryExists($this->strategy->getPath($path));
    }

    public function isServeUsingPhpEnabled(): bool
    {
        return $this->enableServeUsingPhp;
    }

    public function isTrashPath(string $path): bool
    {
        $path = Resolver::normalizePath($path);

        return $this->trashPath === $path || str_starts_with($path, $this->trashPath . '/');
    }

    /**
     * @return string[]
     */
    public function listDirectories(
        ?string $path = null,
        ?string $contains = null,
        bool $recursive = true,
        ?callable $filter = null,
        ?callable $sort = null,
    ): array {
        if ($recursive) {
            $listing = $this->listDirectoriesRecursively($path, $contains);
        } else {
            $listing = $this->list($path, $contains, 'dir', false)
                ->sortByPath()
                ->map(static fn (StorageAttributes $attributes): string => $attributes->path())
                ->toArray()
            ;
        }

        if (null !== $filter) {
            $listing = array_values(array_filter($listing, $filter));
        }

        if (null !== $sort) {
            usort($listing, $sort);
        }

        return $listing;
    }

    /**
     * @return string[]
     */
    public function listFiles(
        ?string $path = null,
        ?string $contains = null,
        bool $recursive = true,
        ?callable $filter = null,
        ?callable $sort = null,
    ): array {
        $listing = $this->list($path, $contains, 'file', $recursive)
            ->sortByPath()
            ->map(static fn (StorageAttributes $attributes): string => $attributes->path())
            ->toArray()
        ;

        if (null !== $filter) {
            $listing = array_values(array_filter($listing, $filter));
        }

        if (null !== $sort) {
            usort($listing, $sort);
        }

        return $listing;
    }

    /**
     * @return Media[]
     */
    public function listMedias(
        ?string $path = null,
        ?string $contains = null,
        bool $recursive = true,
        ?callable $filter = null,
        ?callable $sort = null,
    ): array {
        $listing = $this->list($path, $contains, 'file', $recursive)
            ->map(fn (StorageAttributes $attributes): Media => new Media(Resolver::normalizePath($attributes->path()), $this))
            ->toArray()
        ;

        if (!$recursive) {
            usort($listing, static fn (Media $a, Media $b): int => strtolower($a->getPath()) <=> strtolower($b->getPath()));
        }

        if (null !== $filter) {
            $listing = array_values(array_filter($listing, $filter));
        }

        if (null !== $sort) {
            usort($listing, $sort);
        }

        return $listing;
    }

    /**
     * @return array{items: Media[], total: int, page: int, perPage: int, totalPages: int}
     */
    public function listMediasPaginated(
        ?string $path = null,
        ?string $contains = null,
        bool $recursive = false,
        int $page = 1,
        int $perPage = 50,
        ?callable $filter = null,
        ?callable $sort = null,
    ): array {
        $allMedias = $this->listMedias($path, $contains, $recursive, $filter, $sort);

        $total = \count($allMedias);
        $totalPages = max(1, (int) ceil($total / $perPage));

        if ($page < 1 || $page > $totalPages) {
            throw new \OutOfRangeException('The requested page number is out of range.');
        }

        $offset = ($page - 1) * $perPage;
        $items = \array_slice($allMedias, $offset, $perPage);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
        ];
    }

    public function move(string $from, string $to): void
    {
        $from = Resolver::normalizePath($from);
        $to = Resolver::normalizePath($to);

        $this->assertPathIsNotTrash($from);
        $this->assertPathIsNotTrash($to);

        if ($this->has($to)) {
            throw new PathAlreadyExistsException($this, $to);
        }

        if ($this->dispatcher->hasListeners(MediaEvents::PRE_MOVE_MEDIA)) {
            $event = new PreMoveMediaEvent($this, $from, $to);
            $this->dispatcher->dispatch($event, MediaEvents::PRE_MOVE_MEDIA);
        }

        $this->filesystem->move($from, $to);

        if ($this->dispatcher->hasListeners(MediaEvents::POST_MOVE_MEDIA)) {
            try {
                $event = new PostMoveMediaEvent($this, $from, $to);
                $this->dispatcher->dispatch($event, MediaEvents::POST_MOVE_MEDIA);
            } catch (\Throwable $e) {
                // if an exception is thrown, we rollback the move
                $this->filesystem->move($to, $from);

                throw $e;
            }
        }

        $this->mediaPropertyAccessor->clearCache($from);
        $this->getLibrary()->deleteAllVariations($from);
    }

    public function moveFolder(string $from, string $to): void
    {
        $from = Resolver::normalizePath($from);
        $to = Resolver::normalizePath($to);

        $this->assertPathIsNotTrash($from);
        $this->assertPathIsNotTrash($to);

        if ($this->hasDirectory($to)) {
            throw new PathAlreadyExistsException($this, $to);
        }

        if ($this->dispatcher->hasListeners(MediaEvents::PRE_MOVE_FOLDER)) {
            $event = new PreMoveFolderEvent($this, $from, $to);
            $this->dispatcher->dispatch($event, MediaEvents::PRE_MOVE_FOLDER);
        }

        $this->moveDirectory($from, $to);

        if ($this->dispatcher->hasListeners(MediaEvents::POST_MOVE_FOLDER)) {
            try {
                $event = new PostMoveFolderEvent($this, $from, $to);
                $this->dispatcher->dispatch($event, MediaEvents::POST_MOVE_FOLDER);

                // if no exception was thrown, cleanup metadata and variations for all moved medias
                foreach ($this->listMedias($to, recursive: true) as $media) {
                    $realPath = \sprintf('%s/%s', $from, substr($media->getPath(), \strlen($to) + 1));
                    $this->mediaPropertyAccessor->clearCache($realPath);
                    $this->library->deleteAllVariations($realPath);
                }
            } catch (\Throwable $e) {
                // if an exception is thrown, we rollback the move
                $this->moveDirectory($to, $from);

                throw $e;
            }
        }
    }

    public function resolve(string $path): ?Media
    {
        $path = Resolver::normalizePath($path);

        if ($this->dispatcher->hasListeners(MediaEvents::PRE_RESOLVE_MEDIA)) {
            $event = new PreResolveMediaEvent($this, $path);
            $this->dispatcher->dispatch($event, MediaEvents::PRE_RESOLVE_MEDIA);
            $path = $event->path;
        }

        if ($this->has($path)) {
            return new Media($path, $this);
        }

        $urlPath = Resolver::normalizePath($this->urlPath) . '/';

        if (str_starts_with($path, $urlPath)) {
            // in many occasions, the provided path is the full URL path,
            // so we try to remove the URL path prefix
            $path = substr($path, \strlen($urlPath));

            if ($this->has($path)) {
                return new Media($path, $this);
            }
        }

        return null;
    }

    /**
     * @return resource
     */
    public function readStream(string $path)
    {
        return $this->filesystem->readStream($this->strategy->getPath($path));
    }

    public function setLibrary(Library $library): void
    {
        $this->library = $library;
    }

    /**
     * Deletes a media without checking that it lives outside of the trash: the folder
     * deletion below has to delete the medias it has just moved into the trash.
     */
    private function doDelete(string $path): void
    {
        if ($this->dispatcher->hasListeners(MediaEvents::PRE_DELETE_MEDIA)) {
            $event = new PreDeleteMediaEvent($this, $path);
            $this->dispatcher->dispatch($event, MediaEvents::PRE_DELETE_MEDIA);
        }

        if ($this->dispatcher->hasListeners(MediaEvents::POST_DELETE_MEDIA)) {
            // create a temporary path to avoid deleting the directory
            $trashDirectory = \sprintf('%s/%s', $this->trashPath, uniqid());
            $this->filesystem->createDirectory($trashDirectory);
            $trashPath = \sprintf('%s/%s', $trashDirectory, $path);
            $this->filesystem->move($path, $trashPath);

            try {
                $event = new PostDeleteMediaEvent($this, $path);
                $this->dispatcher->dispatch($event, MediaEvents::POST_DELETE_MEDIA);
            } catch (\Throwable $e) {
                // if an exception is thrown, we rollback the deletion
                $this->filesystem->move($trashPath, $path);
                $this->filesystem->deleteDirectory($trashDirectory);

                throw $e;
            }

            // if no exception was thrown, perform the deletion
            $this->filesystem->delete($trashPath);
            $this->mediaPropertyAccessor->clearCache($path);
            $this->library->deleteAllVariations(substr($trashPath, \strlen($trashDirectory) + 1));
            $this->filesystem->deleteDirectory($trashDirectory);
        } else {
            // if no event listeners, just delete the file and its variations
            $this->filesystem->delete($path);
            $this->mediaPropertyAccessor->clearCache($path);
            $this->library->deleteAllVariations($path);
        }
    }

    private function getRouteName(): string
    {
        return 'joli_media_original_' . $this->getLibrary()->getName();
    }

    private function list(
        ?string $path = null,
        ?string $contains = null,
        ?string $type = null,
        bool $recursive = true,
        bool $includeTrash = false,
    ): DirectoryListing {
        $listing = $this->filesystem->listContents($this->strategy->getPath($path ?? ''), $recursive);

        if (!$includeTrash) {
            // the trash and everything it holds is an implementation detail of the
            // deletion, and must never leak through the listing API
            $listing = $listing->filter(fn (StorageAttributes $attributes): bool => !$this->isTrashPath($attributes->path()));
        }

        if (null !== $type) {
            if ('file' === $type) {
                $listing = $listing->filter(static fn (StorageAttributes $attributes): bool => $attributes->isFile());
            } elseif ('dir' === $type) {
                $listing = $listing->filter(static fn (StorageAttributes $attributes): bool => $attributes->isDir());
            } else {
                throw new \InvalidArgumentException('Invalid type');
            }
        }

        if (null !== $path && '.' !== $path) {
            // @TODO check rather using the withPath() method
            $listing = $listing->filter(fn (StorageAttributes $attributes): bool => (bool) preg_match(
                '/^' . preg_quote($this->strategy->getPath($path), '/') . '/',
                $attributes->path(),
            ));
        }

        if (null !== $contains) {
            $listing = $listing->filter(static fn (StorageAttributes $attributes): bool => (bool) preg_match(
                '/' . preg_quote($contains, '/') . '/',
                $attributes->path(),
            ));
        }

        return $listing;
    }

    /**
     * A bucket only lists the folders created explicitly, the others are derived from the file paths.
     *
     * @return string[]
     */
    private function listDirectoriesRecursively(?string $path, ?string $contains): array
    {
        $base = null !== $path && '.' !== $path ? $this->strategy->getPath($path) : '';
        $directories = [];

        foreach ($this->list($path) as $attributes) {
            $directory = $attributes->isDir() ? $attributes->path() : \dirname((string) $attributes->path());

            while ('.' !== $directory && '' !== $directory && $directory !== $base) {
                $directories[$directory] = true;
                $directory = \dirname((string) $directory);
            }
        }

        $directories = array_map(strval(...), array_keys($directories));

        if (null !== $contains) {
            $directories = array_values(array_filter($directories, static fn (string $directory): bool => (bool) preg_match(
                '/' . preg_quote($contains, '/') . '/',
                $directory,
            )));
        }

        usort($directories, static fn (string $a, string $b): int => $a <=> $b);

        return $directories;
    }

    /**
     * The trash is hidden from the public listings, but the folder deletion has to
     * iterate over the medias it has just moved into it.
     *
     * @return Media[]
     */
    private function listTrashedMedias(string $path): array
    {
        return $this->list($path, null, 'file', true, includeTrash: true)
            ->map(fn (StorageAttributes $attributes): Media => new Media(Resolver::normalizePath($attributes->path()), $this))
            ->toArray()
        ;
    }

    /**
     * A bucket has no directory to rename, so the files are moved one by one.
     */
    private function moveDirectory(string $from, string $to): void
    {
        if ('' === $from || str_starts_with($to . '/', $from . '/')) {
            throw UnableToMoveFile::fromLocationTo($from, $to);
        }

        $this->filesystem->createDirectory($to);

        foreach ($this->filesystem->listContents($from, true)->toArray() as $attributes) {
            $destination = $to . substr($attributes->path(), \strlen($from));

            if ($attributes->isDir()) {
                $this->filesystem->createDirectory($destination);
            } else {
                $this->filesystem->move($attributes->path(), $destination);
            }
        }

        $this->filesystem->deleteDirectory($from);
    }
}
