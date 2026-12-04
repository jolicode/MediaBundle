<?php

namespace JoliCode\MediaBundle\Tests\Storage;

use JoliCode\MediaBundle\Binary\MimeTypeGuesser;
use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\Storage\CacheStorage;
use JoliCode\MediaBundle\Storage\MediaVariationPropertyAccessor;
use JoliCode\MediaBundle\Storage\Strategy\FolderStorageStrategy;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use League\Flysystem\UnableToGenerateTemporaryUrl;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Mime\FileBinaryMimeTypeGuesser;
use Symfony\Component\Mime\MimeTypes;

class CacheStorageTest extends BaseTestCase
{
    public function testMustStoreWhenCreatingMediaFallsBackToTheLibrarySetting(): void
    {
        $enabled = $this->createCacheStorage('default', $this->createFilesystem(), '/cache', $this->urlGenerator, mustStoreWhenCreatingMedia: true);

        $this->assertFalse($this->cacheStorage->mustStoreWhenCreatingMedia($this->variation));
        $this->assertTrue($enabled->mustStoreWhenCreatingMedia($this->variation));
    }

    public function testMustStoreWhenCreatingMediaHonorsTheVariationOverride(): void
    {
        $enabled = $this->createCacheStorage('default', $this->createFilesystem(), '/cache', $this->urlGenerator, mustStoreWhenCreatingMedia: true);

        $this->assertTrue($this->cacheStorage->mustStoreWhenCreatingMedia(new Variation('thumbnail', Format::WEBP, new TransformerChain([]), mustStoreWhenCreatingMedia: true)));
        $this->assertFalse($enabled->mustStoreWhenCreatingMedia(new Variation('thumbnail', Format::WEBP, new TransformerChain([]), mustStoreWhenCreatingMedia: false)));
    }

    public function testStoreMarksTheVariationAsStored(): void
    {
        $filesystem = $this->createFilesystem();
        $cacheStorage = new CacheStorage(
            new FolderStorageStrategy(),
            $filesystem,
            '/cache',
            false,
            $this->urlGenerator,
            new MimeTypeGuesser(new MimeTypes(), new FileBinaryMimeTypeGuesser()),
            new MediaVariationPropertyAccessor('default', new FolderStorageStrategy(), $filesystem, new MimeTypeGuesser(new MimeTypes(), new FileBinaryMimeTypeGuesser()), new ArrayAdapter()),
        );
        new Library('default', $this->originalStorage, $cacheStorage, $this->createVariationContainer($cacheStorage));

        $media = new Media('test.jpg', $this->originalStorage, self::getFixtureBinary('jpeg'));
        (new MediaVariation($media, $this->variation, self::getFixtureBinary('webp')))->store();
        // removed behind the back of the bundle: the cached value is used
        $filesystem->delete($cacheStorage->getPath('test.jpg', $this->variation));

        $this->assertTrue($cacheStorage->isStored('test.jpg', $this->variation));
    }

    public function testMustGenerateAsynchronouslyFallsBackToTheLibrarySetting(): void
    {
        $asynchronous = $this->createCacheStorage('default', $this->createFilesystem(), '/cache', $this->urlGenerator, mustGenerateAsynchronously: true);

        $this->assertFalse($this->cacheStorage->mustGenerateAsynchronously($this->variation));
        $this->assertTrue($asynchronous->mustGenerateAsynchronously($this->variation));
        $this->assertTrue($this->cacheStorage->mustGenerateAsynchronously(new Variation('thumbnail', Format::WEBP, new TransformerChain([]), mustGenerateAsynchronously: true)));
        $this->assertFalse($asynchronous->mustGenerateAsynchronously(new Variation('thumbnail', Format::WEBP, new TransformerChain([]), mustGenerateAsynchronously: false)));
    }

    public function testGetFilesystem(): void
    {
        $this->assertSame($this->cacheFilesystem, $this->cacheStorage->getFilesystem());
    }

    public function testGetTemporaryUrlSignsTheStoragePath(): void
    {
        $temporaryUrlGenerator = new RecordingTemporaryUrlGenerator();
        $cacheStorage = $this->createCacheStorage('default', $this->createFilesystem($temporaryUrlGenerator), '/cache', $this->urlGenerator);

        $url = $cacheStorage->getTemporaryUrl('folder/test.png', $this->variation);

        // the signed path is the storage path (variation folder + hashed file
        // name), not the URL slug nor the /cache URL prefix
        $expectedPath = 'thumbnail/folder/test.' . hash('crc32', 'folder/test.png') . '.webp';
        $this->assertSame($expectedPath, $temporaryUrlGenerator->calls[0]['path']);
        $this->assertStringStartsWith('https://signed.example.com/' . $expectedPath . '?expires=', $url);
    }

    public function testGetTemporaryUrlExpiresInOneHourByDefault(): void
    {
        $temporaryUrlGenerator = new RecordingTemporaryUrlGenerator();
        $cacheStorage = $this->createCacheStorage('default', $this->createFilesystem($temporaryUrlGenerator), '/cache', $this->urlGenerator);

        $cacheStorage->getTemporaryUrl('test.png', $this->variation);

        $this->assertEqualsWithDelta(time() + 3600, $temporaryUrlGenerator->calls[0]['expiresAt']->getTimestamp(), 10);
    }

    public function testGetTemporaryUrlThrowsWhenTheAdapterDoesNotSupportIt(): void
    {
        $this->expectException(UnableToGenerateTemporaryUrl::class);

        $this->cacheStorage->getTemporaryUrl('test.png', $this->variation);
    }

    public function testStoreHonorsTheFilesystemVisibility(): void
    {
        $filesystem = $this->createFilesystem(config: ['visibility' => 'private', 'directory_visibility' => 'private']);
        $cacheStorage = $this->createCacheStorage('default', $filesystem, '/cache', $this->urlGenerator);
        // the Library constructor wires itself into both storages
        new Library('default', $this->originalStorage, $cacheStorage, $this->createVariationContainer($cacheStorage));

        $media = new Media('test.jpg', $this->originalStorage, self::getFixtureBinary('jpeg'));
        $mediaVariation = new MediaVariation($media, $this->variation, self::getFixtureBinary('webp'));
        $mediaVariation->store();

        $this->assertSame('private', $filesystem->visibility($cacheStorage->getPath('test.jpg', $this->variation)));
    }
}
