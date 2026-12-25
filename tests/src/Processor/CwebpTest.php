<?php

namespace JoliCode\MediaBundle\Tests\Processor;

use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Processor\Cwebp;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Transformation\Transformation;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Exception\ProcessFailedException;

class CwebpTest extends BaseTestCase
{
    /**
     * The "identify" binary is only needed to choose between the presets: when
     * it is missing, the processor fails unless it always uses the lossy one.
     *
     * @param array<string, mixed> $globalOptions
     * @param array<string, mixed> $processingOptions
     */
    #[DataProvider('provideOptions')]
    public function testTheLossyPresetCanBeForced(array $globalOptions, array $processingOptions, bool $isLossy): void
    {
        $binary = self::getFixtureBinary('png');
        $media = new Media('circle-pattern.png', $this->originalStorage, $binary);
        $variation = new Variation('test', Format::WEBP, new TransformerChain([]));
        $processor = new Cwebp(identifyBinary: '/nonexistent/identify', options: $globalOptions);

        if (!$isLossy) {
            $this->expectException(ProcessFailedException::class);
        }

        $result = $processor->process($binary, new Transformation($binary, $media->createVariation($variation)), $processingOptions);

        // "VP8L" is the chunk of the lossless files
        self::assertStringNotContainsString('VP8L', substr($result->getContent(), 0, 64));
    }

    public static function provideOptions(): \Generator
    {
        yield 'auto by default' => [[], [], false];
        yield 'forced globally' => [['preset' => 'lossy'], [], true];
        yield 'forced by the variation' => [['preset' => 'auto'], ['preset' => 'lossy'], true];
        yield 'forced globally, auto for the variation' => [['preset' => 'lossy'], ['preset' => 'auto'], false];
    }
}
