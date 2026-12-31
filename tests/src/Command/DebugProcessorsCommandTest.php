<?php

namespace JoliCode\MediaBundle\Tests\Command;

use Imagine\Imagick\Imagine as ImagickImagine;
use JoliCode\MediaBundle\Command\Debug\ProcessorsCommand;
use JoliCode\MediaBundle\Inspector\ProcessingChainInspector;
use JoliCode\MediaBundle\PostProcessor\Jpegoptim;
use JoliCode\MediaBundle\PostProcessor\PostProcessorContainer;
use JoliCode\MediaBundle\Processor\Cwebp;
use JoliCode\MediaBundle\Processor\Gifsicle;
use JoliCode\MediaBundle\Processor\Imagine;
use JoliCode\MediaBundle\Processor\ProcessorContainer;
use JoliCode\MediaBundle\Rasterizer\VideoRasterizer;
use JoliCode\MediaBundle\Tests\Rasterizer\StubRasterizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class DebugProcessorsCommandTest extends TestCase
{
    private const DIAGNOSTICS = [
        'cwebp' => ['binaries' => ['cwebp' => \PHP_BINARY], 'unavailabilityReason' => 'it is not configured'],
        'gifsicle' => ['binaries' => ['gifsicle' => \PHP_BINARY], 'unavailabilityReason' => null],
        'imagine' => ['binaries' => [], 'unavailabilityReason' => 'it is disabled in the "joli_media.processors.imagine.options.enabled" configuration'],
    ];

    public function testItWarnsWhenTheImagineProcessorIsNotRegistered(): void
    {
        // only a GIF processor is registered: no JPEG or PNG variation can be produced
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('gifsicle', new Gifsicle());

        $commandTester = $this->createCommandTester($processorContainer, self::DIAGNOSTICS);

        $exitCode = $commandTester->execute([]);
        $display = $commandTester->getDisplay();

        // the binary of the only registered processor exists, so this is a warning, not a failure
        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('gifsicle', $display);
        self::assertStringContainsString('not registered', $display);
        self::assertStringContainsString('joli_media.processors.imagine.options.enabled', $display);
        self::assertStringContainsString('can only output gif files', $display);
        self::assertStringContainsString('Enable the "imagine" processor', $display);
    }

    public function testItSucceedsWhenTheImagineProcessorIsRegistered(): void
    {
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('gifsicle', new Gifsicle());
        $processorContainer->add('imagine', new Imagine(new ImagickImagine()));

        $commandTester = $this->createCommandTester($processorContainer, self::DIAGNOSTICS);

        $exitCode = $commandTester->execute([]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertStringContainsString('avif, gif, jpeg, png, webp', $commandTester->getDisplay());
        self::assertStringNotContainsString('can only output', $commandTester->getDisplay());
        self::assertStringContainsString('Every registered processor has its binaries available', $commandTester->getDisplay());
    }

    public function testItDisplaysTheRasterizers(): void
    {
        $processorContainer = new ProcessorContainer([new VideoRasterizer(\PHP_BINARY), new StubRasterizer(null)]);
        $processorContainer->add('imagine', new Imagine(new ImagickImagine()));

        $commandTester = $this->createCommandTester($processorContainer, self::DIAGNOSTICS, rasterizerDiagnostics: [
            'video' => ['binaries' => ['ffmpeg' => \PHP_BINARY], 'unavailabilityReason' => null],
        ]);

        self::assertSame(Command::SUCCESS, $commandTester->execute([]));
        self::assertStringContainsString('Rasterizers', $commandTester->getDisplay());
        self::assertStringContainsString('ffmpeg: ' . \PHP_BINARY, $commandTester->getDisplay());
        self::assertStringContainsString('stub', $commandTester->getDisplay());
        self::assertStringContainsString('Input formats', $commandTester->getDisplay());
        self::assertStringContainsString('3g2, 3gp, asf', $commandTester->getDisplay());
    }

    public function testItReportsTheVideoRasterizerWhenItIsNotEnabled(): void
    {
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('imagine', new Imagine(new ImagickImagine()));

        $commandTester = $this->createCommandTester($processorContainer, self::DIAGNOSTICS, rasterizerDiagnostics: [
            'video' => ['binaries' => ['ffmpeg' => '/nonexistent/ffmpeg'], 'unavailabilityReason' => 'it is not enabled in the "joli_media.rasterizers.video" configuration'],
        ]);

        // a missing binary only matters once the rasterizer is enabled
        self::assertSame(Command::SUCCESS, $commandTester->execute([]));
        self::assertStringContainsString('joli_media.rasterizers.video', $commandTester->getDisplay());
    }

    public function testItFailsWhenTheVideoRasterizerPointsAtAMissingBinary(): void
    {
        $processorContainer = new ProcessorContainer([new VideoRasterizer('/nonexistent/ffmpeg')]);
        $processorContainer->add('imagine', new Imagine(new ImagickImagine()));

        $commandTester = $this->createCommandTester($processorContainer, self::DIAGNOSTICS, rasterizerDiagnostics: [
            'video' => ['binaries' => ['ffmpeg' => '/nonexistent/ffmpeg'], 'unavailabilityReason' => null],
        ]);

        self::assertSame(Command::FAILURE, $commandTester->execute([]));
        self::assertStringContainsString('rasterizer "video": /nonexistent/ffmpeg', $commandTester->getDisplay());
    }

    public function testItFailsWhenARegisteredProcessorPointsAtAMissingBinary(): void
    {
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('cwebp', new Cwebp());

        $diagnostics = self::DIAGNOSTICS;
        $diagnostics['cwebp']['binaries'] = ['cwebp' => '/nonexistent/cwebp'];
        $commandTester = $this->createCommandTester($processorContainer, $diagnostics);

        $exitCode = $commandTester->execute([]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('/nonexistent/cwebp', $commandTester->getDisplay());
        self::assertStringContainsString('binary missing', $commandTester->getDisplay());
        self::assertStringContainsString('JOLI_MEDIA_*_BINARY', $commandTester->getDisplay());
    }

    public function testTheNoFailOptionKeepsTheCommandInformational(): void
    {
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('cwebp', new Cwebp());

        $diagnostics = self::DIAGNOSTICS;
        $diagnostics['cwebp']['binaries'] = ['cwebp' => '/nonexistent/cwebp'];
        $commandTester = $this->createCommandTester($processorContainer, $diagnostics);

        self::assertSame(Command::SUCCESS, $commandTester->execute(['--no-fail' => true]));
        self::assertStringContainsString('/nonexistent/cwebp', $commandTester->getDisplay());
    }

    public function testItReportsADisabledPostProcessorWithoutFailing(): void
    {
        $processorContainer = new ProcessorContainer();
        $processorContainer->add('imagine', new Imagine(new ImagickImagine()));

        $postProcessorContainer = new PostProcessorContainer();
        $postProcessorContainer->add('jpegoptim', new Jpegoptim('/nonexistent/jpegoptim', ['enabled' => false]));

        $commandTester = $this->createCommandTester($processorContainer, self::DIAGNOSTICS, $postProcessorContainer, [
            'jpegoptim' => [
                'binaries' => ['jpegoptim' => '/nonexistent/jpegoptim'],
                'unavailabilityReason' => null,
                'disabledReason' => 'it is disabled in the "joli_media.post_processors.jpegoptim.options.enabled" configuration',
            ],
        ]);

        self::assertSame(Command::SUCCESS, $commandTester->execute([]));
        self::assertStringContainsString('disabled', $commandTester->getDisplay());
        self::assertStringContainsString('joli_media.post_processors.jpegoptim.options.enabled', $commandTester->getDisplay());
        self::assertStringNotContainsString('binary missing', $commandTester->getDisplay());
    }

    /**
     * @param array<string, array{binaries: array<string, string>, unavailabilityReason: string|null}>                              $diagnostics
     * @param array<string, array{binaries: array<string, string>, unavailabilityReason: string|null, disabledReason: string|null}> $postProcessorDiagnostics
     * @param array<string, array{binaries: array<string, string>, unavailabilityReason: string|null}>                              $rasterizerDiagnostics
     */
    private function createCommandTester(ProcessorContainer $processorContainer, array $diagnostics, PostProcessorContainer $postProcessorContainer = new PostProcessorContainer(), array $postProcessorDiagnostics = [], array $rasterizerDiagnostics = []): CommandTester
    {
        return new CommandTester(new ProcessorsCommand(new ProcessingChainInspector(
            $processorContainer,
            $postProcessorContainer,
            [],
            $diagnostics,
            $postProcessorDiagnostics,
            $rasterizerDiagnostics,
        )));
    }
}
