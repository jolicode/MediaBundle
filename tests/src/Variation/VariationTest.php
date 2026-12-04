<?php

namespace JoliCode\MediaBundle\Tests\Variation;

use Imagine\Imagick\Imagine;
use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\PreProcessor\HeifPreProcessor;
use JoliCode\MediaBundle\PreProcessor\PreProcessorInterface;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Transformer\Resize;
use JoliCode\MediaBundle\Transformer\Resize\Mode;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;
use JoliCode\MediaBundle\Variation\Voter\FormatVoter;
use JoliCode\MediaBundle\Variation\Voter\MimeTypeVoter;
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

    public function testWebpAlternativeVariation(): void
    {
        $webpVariation = new Variation(
            'test_variation_webp',
            Format::WEBP,
            $this->transformerChain,
        );

        $this->variation->setWebpAlternativeVariation($webpVariation);

        self::assertTrue($this->variation->hasWebpAlternativeVariation());
        self::assertSame($webpVariation, $this->variation->getWebpAlternativeVariation());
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
