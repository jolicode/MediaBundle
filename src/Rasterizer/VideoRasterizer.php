<?php

namespace JoliCode\MediaBundle\Rasterizer;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Processor\AbstractProcessCreator;
use JoliCode\MediaBundle\Storage\CacheKeySanitizer;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/**
 * Extracts a frame of a video with ffmpeg.
 */
readonly class VideoRasterizer extends AbstractProcessCreator implements RasterizerInterface
{
    // playlists and other formats that reference further files are left out on purpose
    public const DEFAULT_FORMATS = ['3g2', '3gp', 'asf', 'avi', 'flv', 'm4v', 'mkv', 'mov', 'mp4', 'mpeg', 'mpg', 'ogv', 'webm', 'wmv'];

    private const FAILURE_EXPIRES_AFTER = 86400;

    /**
     * @var \WeakMap<Media, array{int, Binary}>
     */
    private \WeakMap $frames;

    /**
     * @param string[] $formats
     */
    public function __construct(
        private string $binary = '/usr/bin/ffmpeg',
        private float $time = 1.0,
        private array $formats = self::DEFAULT_FORMATS,
        private ?float $processTimeout = null,
        private ?CacheItemPoolInterface $cache = null,
    ) {
        $this->frames = new \WeakMap();
    }

    public function getName(): string
    {
        return 'video';
    }

    public function getOutputFormat(): Format
    {
        return Format::JPEG;
    }

    public function rasterize(Media $media): Binary
    {
        $lastModified = $media->getLastModified()->getTimestamp();

        // the variations of a media are usually generated in a row
        if (isset($this->frames[$media]) && $lastModified === $this->frames[$media][0]) {
            return $this->frames[$media][1];
        }

        // a video that ffmpeg cannot read is not submitted again, until it changes
        $failure = $this->cache?->getItem(CacheKeySanitizer::sanitize(\sprintf('joli_media_rasterizer_failure_%s_%s_%d', $media->getLibrary()->getName(), $media->getPath(), $lastModified)));

        if (true === $failure?->isHit()) {
            throw new RasterizationFailedException($media, $this->getName(), $failure->get());
        }

        try {
            $frame = $this->extractFrame($media);
            $reason = 'no frame could be extracted';
        } catch (ProcessTimedOutException $e) {
            // not remembered, as it may succeed later on
            throw new RasterizationFailedException($media, $this->getName(), $e->getMessage(), $e);
        } catch (ProcessFailedException $e) {
            $frame = null;
            $reason = trim($e->getProcess()->getErrorOutput());
        }

        if (null === $frame) {
            if ($failure instanceof CacheItemInterface) {
                $this->cache->save($failure->set($reason)->expiresAfter(self::FAILURE_EXPIRES_AFTER));
            }

            throw new RasterizationFailedException($media, $this->getName(), $reason);
        }

        $binary = new Binary(Format::JPEG->getMimeType(), Format::JPEG->value, $frame, $media->getPath());
        $this->frames[$media] = [$lastModified, $binary];

        return $binary;
    }

    public function supports(string $format): bool
    {
        return \in_array(strtolower($format), $this->formats, true);
    }

    protected function getProcessTimeout(): ?float
    {
        return $this->processTimeout;
    }

    private function extractFrame(Media $media): ?string
    {
        $source = tempnam(sys_get_temp_dir(), 'video');
        $target = $source . '.jpeg';

        try {
            // ffmpeg needs a seekable file, and the video must not be held in memory
            $stream = $media->getStorage()->readStream($media->getPath());
            file_put_contents($source, $stream);
            fclose($stream);

            // a video shorter than the configured time has no frame there: ffmpeg then fails, or outputs nothing
            foreach (array_unique([$this->time, 0.0]) as $time) {
                $process = $this->createProcess([
                    $this->binary,
                    '-nostdin',
                    '-loglevel', 'error',
                    '-protocol_whitelist', 'file',
                    '-ss', (string) $time,
                    '-i', $source,
                    '-map', '0:v:0',
                    '-frames:v', '1',
                    '-q:v', '2',
                    '-f', 'image2',
                    '-update', '1',
                    '-y', $target,
                ]);
                $process->run();

                if ($process->isSuccessful() && is_file($target) && filesize($target) > 0) {
                    return file_get_contents($target) ?: null;
                }
            }

            if (!$process->isSuccessful()) {
                throw new ProcessFailedException($process);
            }

            return null;
        } finally {
            @unlink($source);
            @unlink($target);
        }
    }
}
