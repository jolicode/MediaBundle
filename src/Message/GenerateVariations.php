<?php

namespace JoliCode\MediaBundle\Message;

/**
 * Asks for some variations of a media to be generated and stored by a worker.
 *
 * It targets the variations to generate in the background only, so that the
 * handler does not redo those already generated synchronously, and carries
 * the checksum of the original file at the time it was dispatched, so that
 * the handler can tell whether the media was replaced in the meantime.
 */
final readonly class GenerateVariations
{
    /**
     * @param string[] $variationNames
     */
    public function __construct(
        public string $libraryName,
        public string $path,
        public array $variationNames,
        public string $checksum,
        public bool $force = false,
    ) {
    }
}
