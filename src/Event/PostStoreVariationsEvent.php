<?php

namespace JoliCode\MediaBundle\Event;

use JoliCode\MediaBundle\Storage\OriginalStorage;

/**
 * Dispatched once some variations of a media have been generated and stored,
 * so that an application can, for instance, wait for them before publishing
 * the content, refreshing a preview or purging its CDN.
 *
 * When a media has variations generated synchronously and others in the
 * background, it is dispatched once for each: right away for the former, and
 * by the worker for the latter.
 */
final class PostStoreVariationsEvent extends MediaEvent
{
    /**
     * @param string[] $variationNames the names of the variations that have been stored
     */
    public function __construct(
        public readonly OriginalStorage $originalStorage,
        public readonly string $path,
        public readonly array $variationNames,
    ) {
    }
}
