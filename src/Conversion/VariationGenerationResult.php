<?php

namespace JoliCode\MediaBundle\Conversion;

final readonly class VariationGenerationResult
{
    /**
     * @param string[] $stored     the names of the variations generated and stored right away
     * @param string[] $dispatched the names of the variations handed over to the Messenger bus
     */
    public function __construct(
        public array $stored = [],
        public array $dispatched = [],
    ) {
    }
}
