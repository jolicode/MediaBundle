<?php

namespace JoliCode\MediaBundle\Tests\DependencyInjection;

use JoliCode\MediaBundle\Inspector\ProcessingChainInspector;
use JoliCode\MediaBundle\Processor\ProcessorContainer;
use JoliCode\MediaBundle\Rasterizer\VideoRasterizer;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Tests\Application\Kernel;
use JoliCode\MediaBundle\Tests\BaseTestCase;

class RasterizersRegistrationTest extends BaseTestCase
{
    public function testTheEnabledVideoRasterizerIsRegistered(): void
    {
        /** @var ProcessorContainer $processorContainer */
        $processorContainer = static::getContainer()->get('joli_media.processor_container');
        /** @var ProcessingChainInspector $inspector */
        $inspector = static::getContainer()->get('joli_media.processing_chain_inspector');
        /** @var Resolver $resolver */
        $resolver = static::getContainer()->get('joli_media.resolver');

        self::assertInstanceOf(VideoRasterizer::class, $processorContainer->getRasterizer('mp4'));
        self::assertNull($processorContainer->getRasterizer('pdf'));
        self::assertTrue($resolver->isPathProcessable('folder/video.mov'));

        $rasterizers = $inspector->inspect()->rasterizers;

        self::assertCount(1, $rasterizers);
        self::assertSame('video', $rasterizers[0]->name);
        self::assertTrue($rasterizers[0]->registered);
        self::assertSame(['ffmpeg' => '/usr/bin/ffmpeg'], $rasterizers[0]->binaries);
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }
}
