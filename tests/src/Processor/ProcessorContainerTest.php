<?php

namespace JoliCode\MediaBundle\Tests\Processor;

use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Processor\ProcessorContainer;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Tests\Transformation\StubProcessor;
use JoliCode\MediaBundle\Transformer\TransformerChain;
use JoliCode\MediaBundle\Variation\Variation;

class ProcessorContainerTest extends BaseTestCase
{
    public function testListReturnsTheRegisteredProcessors(): void
    {
        $container = new ProcessorContainer();
        self::assertSame([], $container->list());

        $imagine = new StubProcessor(self::getFixtureBinary('webp'));
        $container->add('imagine', $imagine);

        self::assertSame(['imagine' => $imagine], $container->list());
    }

    public function testProcessorsAreTriedInPriorityOrderWhateverTheRegistrationOrder(): void
    {
        $container = new ProcessorContainer();
        $processors = [];

        // register them in reverse order: the priority must not depend on it
        foreach (['imagine', 'gifsicle', 'gif2webp', 'cwebp'] as $name) {
            $processors[$name] = new StubProcessor(self::getFixtureBinary('webp'));
            $container->add($name, $processors[$name]);
        }

        self::assertSame(
            [$processors['cwebp'], $processors['gif2webp'], $processors['gifsicle'], $processors['imagine']],
            $container->getProcessors('jpeg', 'webp'),
        );
    }

    public function testTheProcessorsDisabledByTheVariationAreLeftOut(): void
    {
        $container = new ProcessorContainer();
        $cwebp = new StubProcessor(self::getFixtureBinary('webp'), outputFormats: [Format::WEBP]);
        $imagine = new StubProcessor(self::getFixtureBinary('webp'));
        $container->add('cwebp', $cwebp);
        $container->add('imagine', $imagine);

        $withoutCwebp = new Variation('test', null, new TransformerChain([]), processorsConfiguration: ['cwebp' => ['enabled' => false]]);
        $withoutImagine = new Variation('test', null, new TransformerChain([]), processorsConfiguration: ['imagine' => ['enabled' => false]]);
        $withoutAny = new Variation('test', null, new TransformerChain([]), processorsConfiguration: ['cwebp' => ['enabled' => false], 'imagine' => ['enabled' => false]]);

        self::assertSame([$imagine], $container->getProcessors('jpeg', 'webp', $withoutCwebp));
        self::assertSame([$cwebp], $container->getProcessors('jpeg', 'webp', $withoutImagine));
        self::assertTrue($container->canProcessOutputFormat('avif', $withoutCwebp));
        self::assertFalse($container->canProcessOutputFormat('avif', $withoutImagine));
        self::assertTrue($container->canProcessInputFormat('jpeg', $withoutImagine));
        self::assertFalse($container->canProcessInputFormat('jpeg', $withoutAny));
    }

    public function testCanProcessOutputFormat(): void
    {
        $container = new ProcessorContainer();
        self::assertFalse($container->canProcessOutputFormat('webp'));

        $container->add('imagine', new StubProcessor(self::getFixtureBinary('webp'), outputFormats: [Format::JPEG, Format::WEBP]));

        self::assertTrue($container->canProcessOutputFormat('webp'));
        self::assertFalse($container->canProcessOutputFormat('avif'));
    }

    public function testAProcessorRegisteredUnderAnUnknownNameIsIgnored(): void
    {
        // third-party processors have no place in the priority order yet
        $container = new ProcessorContainer();
        $container->add('third_party', new StubProcessor(self::getFixtureBinary('webp')));

        self::assertSame([], $container->getProcessors('jpeg', 'webp'));
        self::assertArrayHasKey('third_party', $container->list());
    }
}
