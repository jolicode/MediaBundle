<?php

namespace JoliCode\MediaBundle\Message;

/**
 * The media a GenerateVariations message targets was moved, deleted or
 * replaced since the message was dispatched.
 *
 * @internal
 */
final class StaleMediaException extends \RuntimeException
{
    /**
     * @param string|null $checksum the checksum of the original file now at the path, null when there is none
     */
    public function __construct(
        GenerateVariations $message,
        public readonly ?string $checksum,
    ) {
        parent::__construct(null === $checksum
            ? \sprintf('The media "%s" of the library "%s" was moved or deleted since its variations were asked for.', $message->path, $message->libraryName)
            : \sprintf('The media "%s" of the library "%s" was replaced since its variations were asked for.', $message->path, $message->libraryName));
    }
}
