<?php

namespace JoliCode\MediaBundle\Tests\Conversion;

use JoliCode\MediaBundle\Library\Library;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Transformation\Transformation;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Transformer\TransformerInterface;
use JoliCode\MediaBundle\Variation\Variation;

/**
 * Variations that are generated without any processor, so that the tests do
 * not depend on the binaries, and a message bus recording what it is given.
 *
 * @mixin BaseTestCase
 */
trait VariationGenerationTestTrait
{
    private function createCopyVariation(string $name, ?bool $mustGenerateAsynchronously = null): Variation
    {
        return new Variation($name, null, new TransformerChain([]), mustGenerateAsynchronously: $mustGenerateAsynchronously);
    }

    /**
     * @param \Closure(Transformation): void $transform
     */
    private function createVariation(string $name, \Closure $transform, ?bool $mustGenerateAsynchronously = null): Variation
    {
        return new Variation($name, null, new TransformerChain([
            new class($transform) implements TransformerInterface {
                public function __construct(
                    private readonly \Closure $transform,
                ) {
                }

                public function transform(Transformation $transformation): void
                {
                    ($this->transform)($transformation);
                }
            },
        ]), mustGenerateAsynchronously: $mustGenerateAsynchronously);
    }

    private function useVariations(bool $mustGenerateAsynchronously, Variation ...$variations): void
    {
        $this->cacheStorage = $this->createCacheStorage('default', $this->cacheFilesystem, '/cache', $this->urlGenerator, mustGenerateAsynchronously: $mustGenerateAsynchronously);
        $this->library = new Library(
            'default',
            $this->originalStorage,
            $this->cacheStorage,
            $this->createVariationContainer($this->cacheStorage, array_combine(
                array_map(static fn (Variation $variation): string => $variation->getName(), $variations),
                array_map(static fn (Variation $variation): \Closure => static fn (): Variation => $variation, $variations),
            )),
        );
    }

    private function createMessageBus(): RecordingMessageBus
    {
        return new RecordingMessageBus();
    }
}
