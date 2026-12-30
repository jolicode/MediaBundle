<?php

namespace JoliCode\MediaBundle\Rasterizer;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Exception\RasterizationFailedException;
use JoliCode\MediaBundle\Exception\RasterizationTimedOutException;
use JoliCode\MediaBundle\Exception\RasterizerUnavailableException;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Processor\AbstractProcessCreator;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Extracts a frame of a video with ffmpeg.
 */
readonly class VideoRasterizer extends AbstractProcessCreator implements RasterizerInterface
{
    // playlists and other formats that reference further files are left out on purpose
    public const DEFAULT_FORMATS = ['3g2', '3gp', 'asf', 'avi', 'flv', 'm4v', 'mkv', 'mov', 'mp4', 'mpeg', 'mpg', 'ogv', 'webm', 'wmv'];

    // ffmpeg guesses the format from the content: a file stored as a video may be a concat script
    public const DEMUXERS = ['mov', 'mp4', 'm4a', '3gp', '3g2', 'mj2', 'matroska', 'webm', 'avi', 'flv', 'asf', 'mpeg', 'mpegts', 'ogg'];

    private const MAX_REASON_LENGTH = 1000;

    /**
     * @var string[]
     */
    private array $formats;

    /**
     * @param string[] $formats
     */
    public function __construct(
        private string $binary = '/usr/bin/ffmpeg',
        private float $position = 1.0,
        array $formats = self::DEFAULT_FORMATS,
        private ?float $processTimeout = null,
    ) {
        $this->formats = array_values(array_unique(array_map(strtolower(...), $formats)));
    }

    public function getName(): string
    {
        return 'video';
    }

    public function getOutputFormat(): Format
    {
        return Format::JPEG;
    }

    public function getSupportedFormats(): array
    {
        return $this->formats;
    }

    public function rasterize(Media $media): Binary
    {
        if (str_contains($this->binary, '/') && !is_executable($this->binary)) {
            throw new RasterizerUnavailableException($media, $this->getName(), \sprintf('the "%s" binary cannot be executed', $this->binary));
        }

        $directory = $this->createTemporaryDirectory($media);
        $source = $directory . '/video';
        $target = $directory . '/frame.jpeg';

        try {
            $this->copyVideo($media, $source);

            // a video shorter than the configured position has no frame there: ffmpeg then fails, or outputs nothing
            foreach (array_unique([$this->position, 0.0]) as $position) {
                $process = $this->createProcess([
                    $this->binary,
                    '-nostdin',
                    '-loglevel', 'error',
                    '-protocol_whitelist', 'file',
                    '-format_whitelist', implode(',', self::DEMUXERS),
                    '-threads', '1',
                    '-ss', (string) $position,
                    '-i', $source,
                    '-map', '0:v:0',
                    '-frames:v', '1',
                    '-q:v', '2',
                    '-f', 'image2',
                    '-update', '1',
                    '-y', $target,
                ]);

                try {
                    $process->run();
                } catch (ProcessTimedOutException $e) {
                    throw new RasterizationTimedOutException($media, $this->getName(), $e->getMessage(), $e);
                } catch (ProcessSignaledException $e) {
                    throw new RasterizerUnavailableException($media, $this->getName(), $e->getMessage(), $e);
                }

                if ($process->isSuccessful() && is_file($target) && filesize($target) > 0) {
                    return new Binary(Format::JPEG->getMimeType(), Format::JPEG->value, (string) file_get_contents($target), $media->getPath());
                }
            }

            throw $this->createFailure($media, $process);
        } finally {
            @unlink($source);
            @unlink($target);
            @rmdir($directory);
        }
    }

    public function supportsFormat(string $format): bool
    {
        return \in_array(strtolower($format), $this->formats, true);
    }

    protected function getProcessTimeout(): ?float
    {
        return $this->processTimeout;
    }

    private function createFailure(Media $media, Process $process): RasterizationFailedException
    {
        // the shell cannot find or execute the binary
        if (\in_array($process->getExitCode(), [126, 127], true)) {
            return new RasterizerUnavailableException($media, $this->getName(), \sprintf('the "%s" binary cannot be executed (exit code %d)', $this->binary, $process->getExitCode()));
        }

        if ($process->isSuccessful()) {
            return new RasterizationFailedException($media, $this->getName(), 'no frame could be extracted');
        }

        // an unreadable video may output an error per packet
        $errorOutput = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $process->getErrorOutput()));

        // killed by a signal, such as the OOM killer, or out of disk space: the video is not to blame
        // ffmpeg itself exits with codes above 128, 183 for an invalid video
        if ($process->hasBeenSignaled() || str_contains($errorOutput, 'No space left on device')) {
            return new RasterizerUnavailableException($media, $this->getName(), \sprintf('ffmpeg was interrupted (exit code %s): %s', $process->getExitCode() ?? 'none', substr($errorOutput, -self::MAX_REASON_LENGTH)));
        }

        if (\strlen($errorOutput) > self::MAX_REASON_LENGTH) {
            $errorOutput = '...' . substr($errorOutput, -self::MAX_REASON_LENGTH);
        }

        return new RasterizationFailedException($media, $this->getName(), \sprintf('ffmpeg failed with the exit code %d: %s', $process->getExitCode(), $errorOutput));
    }

    private function createTemporaryDirectory(Media $media): string
    {
        $directory = \sprintf('%s/joli_media_video_%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));

        if (!@mkdir($directory, 0o700)) {
            throw new RasterizerUnavailableException($media, $this->getName(), \sprintf('the temporary directory "%s" cannot be created', $directory));
        }

        return $directory;
    }

    private function copyVideo(Media $media, string $source): void
    {
        // ffmpeg needs a seekable file, and the video must not be held in memory
        $stream = $media->readStream();

        try {
            $written = file_put_contents($source, $stream);
        } finally {
            fclose($stream);
        }

        if ($written !== $media->getFileSize()) {
            throw new RasterizerUnavailableException($media, $this->getName(), \sprintf('the video could not be copied to "%s" (%d bytes written out of %d)', $source, (int) $written, $media->getFileSize()));
        }
    }
}
