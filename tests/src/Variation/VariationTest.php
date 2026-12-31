<?php

namespace JoliCode\MediaBundle\Tests\Variation;

use Imagine\Imagick\Imagine;
use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\PreProcessor\HeifPreProcessor;
use JoliCode\MediaBundle\PreProcessor\PreProcessorInterface;
use JoliCode\MediaBundle\Processor\ProcessorContainer;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Tests\Rasterizer\StubRasterizer;
use JoliCode\MediaBundle\Tests\Transformation\StubProcessor;
use JoliCode\MediaBundle\Transformer\Resize;
use JoliCode\MediaBundle\Transformer\Resize\Mode;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use JoliCode\MediaBundle\Variation\Voter\FormatVoter;
use JoliCode\MediaBundle\Variation\Voter\MimeTypeVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\DependencyInjection\ServiceLocator;

class VariationTest extends BaseTestCase
{
    private Media $media;

    private TestPreProcessor $preProcessor;

    private TransformerChain $transformerChain;

    protected function setUp(): void
    {
        $this->urlGenerator = $this->createUrlGenerator([
            'default' => [
                'original' => '/media',
                'cache' => '/cache',
            ],
        ]);
        $originalStorage = $this->createOriginalStorage('default', $this->createFilesystem(), '/media', $this->urlGenerator);
        $this->preProcessor = new TestPreProcessor();
        $this->transformerChain = new TransformerChain([
            new Resize(800, 600, Mode::inside),
        ]);

        $this->variation = new Variation(
            'test_variation',
            Format::JPEG,
            $this->transformerChain,
            preProcessors: new ServiceLocator([
                TestPreProcessor::class => fn (): PreProcessorInterface => $this->preProcessor,
            ]),
            postProcessorsConfiguration: ['jpegoptim' => ['options' => ['max_quality' => '80']]],
            voters: [
                new FormatVoter('jpg'),
                new MimeTypeVoter('image/jpeg'),
            ]
        );

        $this->media = new Media('test.jpg', $originalStorage, BaseTestCase::getFixtureBinary(Format::JPEG->value));
    }

    public function testGetName(): void
    {
        self::assertEquals('test_variation', $this->variation->getName());
    }

    public function testGetFormat(): void
    {
        self::assertEquals(Format::JPEG, $this->variation->getFormat());
    }

    public function testGetTransformerChain(): void
    {
        self::assertSame($this->transformerChain, $this->variation->getTransformerChain());
    }

    public function testGetPostProcessingOptions(): void
    {
        self::assertEquals(['options' => ['max_quality' => '80']], $this->variation->getPostProcessorConfiguration('jpegoptim'));
    }

    public function testGetPreProcessors(): void
    {
        self::assertSame($this->preProcessor, $this->variation->getPreProcessors()->current());

        $this->variation = new Variation(
            'test_variation',
            Format::JPEG,
            $this->transformerChain,
            globalPreProcessors: new ServiceLocator([
                HeifPreProcessor::class => static fn (): HeifPreProcessor => new HeifPreProcessor(new Imagine()),
            ]),
            preProcessors: new ServiceLocator([
                TestPreProcessor::class => fn (): PreProcessorInterface => $this->preProcessor,
            ]),
            postProcessorsConfiguration: ['jpegoptim' => ['options' => ['max_quality' => '80']]],
            voters: [
                new FormatVoter('jpg'),
                new MimeTypeVoter('image/jpeg'),
            ]
        );

        $preProcessors = iterator_to_array($this->variation->getPreProcessors());
        self::assertCount(2, $preProcessors);
        self::assertArrayHasKey(HeifPreProcessor::class, $preProcessors);
        self::assertInstanceOf(HeifPreProcessor::class, $preProcessors[HeifPreProcessor::class]);
        self::assertArrayHasKey(TestPreProcessor::class, $preProcessors);
        self::assertSame($this->preProcessor, $preProcessors[TestPreProcessor::class]);
    }

    public function testGetSlug(): void
    {
        self::assertEquals('test-variation', $this->variation->getSlug());
    }

    public function testGetForMediaWithExistingVariation(): void
    {
        $mediaVariation = $this->variation->getForMedia($this->media);
        $this->media->addVariation($mediaVariation);

        $result = $this->variation->getForMedia($this->media);
        self::assertSame($mediaVariation, $result);
    }

    public function testGetForMediaWithRejectedVoter(): void
    {
        $variation = new Variation(
            'test_variation_png',
            Format::PNG,
            $this->transformerChain,
            voters: [new FormatVoter('png')]
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The variation "test_variation_png" cannot be applied to the media "test.jpg"');

        $variation->getForMedia($this->media);
    }

    public function testAnSvgMediaRequiresTheVariationToRasterizeIt(): void
    {
        $originalStorage = $this->createOriginalStorage('default', $this->createFilesystem(), '/media', $this->urlGenerator);
        $svg = new Media('logo.svg', $originalStorage, new Binary('image/svg+xml', Format::SVG->value, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>'));
        $variation = new Variation('test_variation_svg', null, $this->transformerChain);
        $rasterizingVariation = new Variation('test_variation_svg', null, $this->transformerChain, rasterizeSvg: true);

        self::assertFalse($variation->canBeAppliedTo($svg));
        self::assertTrue($variation->canBeAppliedTo($this->media));
        self::assertTrue($rasterizingVariation->canBeAppliedTo($svg));
        self::assertFalse($variation->cloneWithOutputFormat(Format::PNG)->rasterizesSvg());
        self::assertTrue($rasterizingVariation->cloneWithOutputFormat(Format::PNG)->rasterizesSvg());
    }

    public function testCloneWithOutputFormat(): void
    {
        $clonedVariation = $this->variation->cloneWithOutputFormat(Format::PNG);

        self::assertEquals('test_variation', $clonedVariation->getName());
        self::assertEquals(Format::PNG, $clonedVariation->getFormat());
        self::assertSame($this->transformerChain, $clonedVariation->getTransformerChain());
        self::assertEquals(['options' => ['max_quality' => '80']], $clonedVariation->getPostProcessorConfiguration('jpegoptim'));
        self::assertSame($this->preProcessor, $clonedVariation->getPreProcessors()->current());
    }

    public function testCloneWithOutputFormatPreservesMultiplierAndMustStoreWhenGeneratingUrl(): void
    {
        $variation = new Variation(
            'test_variation',
            Format::JPEG,
            $this->transformerChain,
            multiplier: 2.0,
            mustStoreWhenGeneratingUrl: true,
        );

        $clonedVariation = $variation->cloneWithOutputFormat(Format::PNG);

        self::assertSame(2.0, $clonedVariation->getMultiplier());
        self::assertTrue($clonedVariation->mustStoreWhenGeneratingUrl());
    }

    public function testCloneWithOutputFormatPreservesMustStoreWhenCreatingMedia(): void
    {
        $variation = new Variation(
            'test_variation',
            Format::JPEG,
            $this->transformerChain,
            mustStoreWhenCreatingMedia: true,
        );

        self::assertTrue($variation->cloneWithOutputFormat(Format::PNG)->mustStoreWhenCreatingMedia());
        self::assertNull((new Variation('test_variation', Format::JPEG, $this->transformerChain))->mustStoreWhenCreatingMedia());
    }

    public function testCloneWithOutputFormatPreservesMustGenerateAsynchronously(): void
    {
        $variation = new Variation('test_variation', Format::JPEG, $this->transformerChain, mustGenerateAsynchronously: true);

        self::assertTrue($variation->cloneWithOutputFormat(Format::PNG)->mustGenerateAsynchronously());
        self::assertNull((new Variation('test_variation', Format::JPEG, $this->transformerChain))->mustGenerateAsynchronously());
    }

    public function testStorageCandidates(): void
    {
        // a variation that forces a format always stores its media in it
        self::assertSame([$this->variation], $this->variation->getStorageCandidates('tiff'));

        $variation = new Variation('test_variation', null, $this->transformerChain, preProcessors: new ServiceLocator([
            TestPreProcessor::class => static fn (): PreProcessorInterface => new TestPreProcessor(Format::WEBP),
        ]));
        $formatsOf = static fn (array $candidates): array => array_map(static fn (Variation $candidate): ?Format => $candidate->getFormat(), $candidates);

        self::assertSame($variation, $variation->getStorageCandidates('tiff')[0]);
        // the format the media falls back to, then those of the pre-processors
        self::assertSame([null, Format::JPEG, Format::WEBP], $formatsOf($variation->getStorageCandidates('TIFF')));
        self::assertSame([null, Format::PNG, Format::WEBP], $formatsOf($variation->getStorageCandidates('svg')));
        // a pre-processor that outputs the format of the media stores it at the path of the variation
        self::assertSame([null], $formatsOf($variation->getStorageCandidates('webp')));
        self::assertSame($variation->getStorageCandidates('tiff'), $variation->getStorageCandidates('tiff'));
    }

    public function testTheStorageCandidatesOnlyHoldThePreProcessorsThatSupportTheMedia(): void
    {
        $variation = new Variation('test_variation', null, $this->transformerChain, globalPreProcessors: new ServiceLocator([
            HeifPreProcessor::class => static fn (): PreProcessorInterface => new HeifPreProcessor(new Imagine()),
        ]));

        self::assertSame([$variation], $variation->getStorageCandidates('png'));
        self::assertSame([null, Format::JPEG], array_map(static fn (Variation $candidate): ?Format => $candidate->getFormat(), $variation->getStorageCandidates('heic')));
    }

    public function testTheStorageCandidatesOfARasterizedMediaHaveTheFormatOfItsRasterizer(): void
    {
        $processorContainer = new ProcessorContainer([new StubRasterizer(null)]);
        $variation = new Variation('test_variation', null, $this->transformerChain, processorContainer: $processorContainer);

        self::assertSame(
            [null, Format::JPEG],
            array_map(static fn (Variation $candidate): ?Format => $candidate->getFormat(), $variation->getStorageCandidates('mp4')),
        );
        self::assertSame([$variation], $variation->getStorageCandidates('png'));
    }

    public function testAVariationMayNotUseTheRasterizers(): void
    {
        $processorContainer = new ProcessorContainer([new StubRasterizer(null)]);
        $processorContainer->add('imagine', new \JoliCode\MediaBundle\Processor\Imagine(new Imagine()));
        $variation = new Variation('test_variation', null, $this->transformerChain, processorContainer: $processorContainer, useRasterizers: false);

        self::assertFalse($variation->acceptsFormat('mp4'));
        self::assertTrue($variation->acceptsFormat('jpeg'));
        self::assertNull($variation->guessOutputFormat('mp4'));
        self::assertFalse($variation->cloneWithOutputFormat(Format::WEBP)->acceptsFormat('mp4'));
        self::assertTrue((new Variation('test_variation', null, $this->transformerChain, processorContainer: $processorContainer))->acceptsFormat('mp4'));
    }

    public function testGuessOutputFormat(): void
    {
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('imagine', new StubProcessor(
            BaseTestCase::getFixtureBinary('jpeg'),
            outputFormats: [Format::JPEG, Format::WEBP],
        ));
        $variation = new Variation('test_variation', null, $this->transformerChain, processorContainer: $processorContainer);

        self::assertSame('jpeg', $variation->guessOutputFormat('jpeg'));
        self::assertSame('jpeg', $variation->guessOutputFormat('tiff'));
        self::assertNull($variation->guessOutputFormat('png'));
        self::assertNull($variation->guessOutputFormat('svg'));
        self::assertSame('webp', $variation->cloneWithOutputFormat(Format::WEBP)->guessOutputFormat('tiff'));
        // without a processor container, the one of the caller is used
        self::assertNull((new Variation('test_variation', null, $this->transformerChain))->guessOutputFormat('jpeg'));
        self::assertSame('jpeg', (new Variation('test_variation', null, $this->transformerChain))->guessOutputFormat('jpeg', $processorContainer));
    }

    public function testAlternativeVariations(): void
    {
        $webpVariation = new Variation('test_variation.webp', Format::WEBP, $this->transformerChain);
        $avifVariation = new Variation('test_variation.avif', Format::AVIF, $this->transformerChain);

        self::assertFalse($this->variation->hasAlternativeVariations());
        self::assertSame([], $this->variation->getAlternativeVariations());
        self::assertNull($this->variation->getAlternativeVariation(Format::WEBP));

        $this->variation->addAlternativeVariation($avifVariation);
        $this->variation->addAlternativeVariation($webpVariation);

        self::assertTrue($this->variation->hasAlternativeVariations());
        self::assertSame($webpVariation, $this->variation->getAlternativeVariation(Format::WEBP));
        self::assertSame($avifVariation, $this->variation->getAlternativeVariation(Format::AVIF));
        self::assertNull($this->variation->getAlternativeVariation(Format::PNG));
        // the configured order is kept
        self::assertSame(['avif' => $avifVariation, 'webp' => $webpVariation], $this->variation->getAlternativeVariations());
        self::assertSame(['avif' => $avifVariation, 'webp' => $webpVariation], $this->variation->cloneWithOutputFormat(Format::PNG)->getAlternativeVariations());
    }

    public function testAlternativeVariationsThatNoProcessorCanOutputAreLeftOut(): void
    {
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('imagine', new StubProcessor(BaseTestCase::getFixtureBinary('webp'), outputFormats: [Format::JPEG, Format::WEBP]));

        $variation = new Variation('test_variation', Format::JPEG, $this->transformerChain, processorContainer: $processorContainer);
        $webpVariation = new Variation('test_variation.webp', Format::WEBP, $this->transformerChain);

        $variation->addAlternativeVariation(new Variation('test_variation.avif', Format::AVIF, $this->transformerChain));
        $variation->addAlternativeVariation($webpVariation);

        self::assertSame(['webp' => $webpVariation], $variation->getAlternativeVariations());
        self::assertNull($variation->getAlternativeVariation(Format::AVIF));
        self::assertSame(['webp' => $webpVariation], $variation->cloneWithOutputFormat(Format::PNG)->getAlternativeVariations());

        $avifOnly = new Variation('test_variation', Format::JPEG, $this->transformerChain, processorContainer: $processorContainer);
        $avifOnly->addAlternativeVariation(new Variation('test_variation.avif', Format::AVIF, $this->transformerChain));

        self::assertFalse($avifOnly->hasAlternativeVariations());

        $withoutImagine = new Variation('test_variation', Format::JPEG, $this->transformerChain, processorContainer: $processorContainer);
        $withoutImagine->addAlternativeVariation(new Variation('test_variation.webp', Format::WEBP, $this->transformerChain, processorsConfiguration: ['imagine' => ['enabled' => false]]));

        self::assertFalse($withoutImagine->hasAlternativeVariations());
    }

    #[DataProvider('provideNonAlternativeFormats')]
    public function testAnAlternativeVariationMustForceAnAlternativeFormat(?Format $format): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The variation "other" cannot be an alternative of "test_variation": an alternative variation must force one of the avif, webp formats.');

        $this->variation->addAlternativeVariation(new Variation('other', $format, $this->transformerChain));
    }

    /**
     * @return iterable<string, array{Format|null}>
     */
    public static function provideNonAlternativeFormats(): iterable
    {
        yield 'no format' => [null];
        yield 'png' => [Format::PNG];
        yield 'jpeg' => [Format::JPEG];
    }

    #[IgnoreDeprecations]
    public function testWebpAlternativeVariationLegacyMethods(): void
    {
        $webpVariation = new Variation('test_variation.webp', Format::WEBP, $this->transformerChain);

        self::assertFalse($this->variation->hasWebpAlternativeVariation());

        $this->variation->setWebpAlternativeVariation($webpVariation);

        self::assertTrue($this->variation->hasWebpAlternativeVariation());
        self::assertSame($webpVariation, $this->variation->getWebpAlternativeVariation());
        self::assertSame($webpVariation, $this->variation->getAlternativeVariation(Format::WEBP));
    }

    public function testPixelRatioVariations(): void
    {
        $variation2x = new Variation('test_variation@2x', Format::JPEG, $this->transformerChain, multiplier: 2.0);
        $variation3x = new Variation('test_variation@3x', Format::JPEG, $this->transformerChain, multiplier: 3.0);

        self::assertSame([], $this->variation->getPixelRatioVariations());

        $this->variation->setPixelRatioVariations($variation3x, $this->variation, $variation2x);

        self::assertSame([$this->variation, $variation2x, $variation3x], $this->variation->getPixelRatioVariations());
        self::assertSame(
            [$this->variation, $variation2x, $variation3x],
            $this->variation->cloneWithOutputFormat(Format::PNG)->getPixelRatioVariations(),
        );
    }
}
