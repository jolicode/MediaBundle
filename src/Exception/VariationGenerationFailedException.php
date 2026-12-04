<?php

namespace JoliCode\MediaBundle\Exception;

/**
 * Thrown once every variation of a media has been handled, when the
 * generation of some of them failed.
 */
class VariationGenerationFailedException extends \RuntimeException
{
    /**
     * @param array<string, \Throwable> $failures the failures, by variation name
     */
    public function __construct(
        public readonly string $libraryName,
        public readonly string $path,
        public readonly array $failures,
    ) {
        parent::__construct(
            \sprintf(
                'Unable to generate the variation(s) "%s" of the media "%s" in the library "%s": %s',
                implode('", "', array_keys($failures)),
                $path,
                $libraryName,
                implode(' / ', array_map(static fn (\Throwable $failure): string => $failure->getMessage(), $failures)),
            ),
            previous: reset($failures) ?: null,
        );
    }
}
