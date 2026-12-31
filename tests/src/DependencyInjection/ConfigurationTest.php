<?php

namespace JoliCode\MediaBundle\Tests\DependencyInjection;

use JoliCode\MediaBundle\JoliMediaBundle;
use JoliCode\MediaBundle\PreProcessor\ExifRemovalPreProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

class ConfigurationTest extends TestCase
{
    public function testDefaultProcessTimeoutConfiguration(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertSame(60.0, $config['process_timeout']);
        $this->assertNull($config['processors']['cwebp']['process_timeout']);
        $this->assertNull($config['processors']['gif2webp']['process_timeout']);
        $this->assertNull($config['processors']['gifsicle']['process_timeout']);
        $this->assertNull($config['post_processors']['gifsicle']['process_timeout']);
        $this->assertNull($config['post_processors']['jpegoptim']['process_timeout']);
        $this->assertNull($config['post_processors']['mozjpeg']['process_timeout']);
        $this->assertNull($config['post_processors']['oxipng']['process_timeout']);
        $this->assertNull($config['post_processors']['pngquant']['process_timeout']);
        $this->assertNull($config['processors']['imagine']['process_timeout']);
    }

    public function testPostProcessorsCanBeDisabledGlobally(): void
    {
        $config = $this->processConfiguration([
            [
                'post_processors' => [
                    'jpegoptim' => false,
                    'pngquant' => ['options' => false],
                    'oxipng' => ['options' => ['enabled' => false]],
                ],
            ],
        ]);

        $this->assertFalse($config['post_processors']['jpegoptim']['options']['enabled']);
        $this->assertSame('%joli_media.binary.jpegoptim%', $config['post_processors']['jpegoptim']['binary']);
        $this->assertFalse($config['post_processors']['pngquant']['options']['enabled']);
        $this->assertFalse($config['post_processors']['oxipng']['options']['enabled']);
        $this->assertTrue($config['post_processors']['mozjpeg']['options']['enabled']);
    }

    public function testLibrariesAndVariationsDoNotEnableThePostProcessorsByDefault(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'post_processors' => [
                            'pngquant' => ['speed' => 2],
                            'jpegoptim' => ['enabled' => true],
                        ],
                        'variations' => [
                            'thumbnail' => [
                                'post_processors' => [
                                    'oxipng' => ['optimization' => 2],
                                    'jpegoptim' => false,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $library = $config['libraries']['default'];
        $this->assertArrayNotHasKey('enabled', $library['post_processors']['pngquant']);
        $this->assertArrayNotHasKey('enabled', $library['post_processors']['mozjpeg']);
        $this->assertTrue($library['post_processors']['jpegoptim']['enabled']);
        $this->assertArrayNotHasKey('enabled', $library['variations']['thumbnail']['post_processors']['oxipng']);
        $this->assertFalse($library['variations']['thumbnail']['post_processors']['jpegoptim']['enabled']);
    }

    public function testLibrariesAndVariationsDoNotOverrideTheProcessorsActivationByDefault(): void
    {
        $config = $this->processConfiguration([
            [
                'processors' => ['cwebp' => ['options' => ['preset' => 'lossy']]],
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'processors' => ['cwebp' => false],
                        'variations' => [
                            'thumbnail' => ['processors' => ['imagine' => ['quality' => 60]]],
                            'hero' => ['processors' => ['cwebp' => ['enabled' => true, 'preset' => 'auto']]],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertTrue($config['processors']['cwebp']['options']['enabled']);
        $this->assertSame('lossy', $config['processors']['cwebp']['options']['preset']);
        $this->assertTrue($config['processors']['imagine']['options']['enabled']);

        $library = $config['libraries']['default'];
        $this->assertSame(['enabled' => false], $library['processors']['cwebp']);

        foreach (['cwebp', 'gif2webp', 'gifsicle', 'imagine'] as $name) {
            $this->assertArrayNotHasKey('enabled', $library['variations']['thumbnail']['processors'][$name]);
        }

        $this->assertArrayNotHasKey('preset', $library['variations']['thumbnail']['processors']['cwebp']);
        $this->assertSame(['enabled' => true, 'preset' => 'auto'], $library['variations']['hero']['processors']['cwebp']);
    }

    public function testDefaultSvgRendererConfiguration(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertArrayNotHasKey('rasterize_svg', $config['processors']['imagine']);
        $this->assertSame('imagick', $config['processors']['imagine']['svg_renderer']);
        $this->assertSame('%joli_media.binary.rsvg_convert%', $config['processors']['imagine']['rsvg_convert_binary']);
    }

    public function testRsvgConvertSvgRendererConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'processors' => [
                    'imagine' => [
                        'svg_renderer' => 'rsvg-convert',
                        'rsvg_convert_binary' => '/opt/librsvg/bin/rsvg-convert',
                    ],
                ],
            ],
        ]);

        $this->assertSame('rsvg-convert', $config['processors']['imagine']['svg_renderer']);
        $this->assertSame('/opt/librsvg/bin/rsvg-convert', $config['processors']['imagine']['rsvg_convert_binary']);
    }

    public function testRasterizeSvgIsDisabledByDefault(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'thumbnail' => [],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertFalse($config['libraries']['default']['rasterize_svg']);
        // when not set, the value is null and falls back to the library-level setting
        $this->assertNull($config['libraries']['default']['variations']['thumbnail']['rasterize_svg']);
    }

    public function testRasterizeSvgConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'rasterize_svg' => true,
                        'variations' => [
                            'thumbnail' => [
                                'rasterize_svg' => false,
                            ],
                            'email_logo' => [
                                'rasterize_svg' => true,
                            ],
                            'large' => [],
                        ],
                    ],
                ],
            ],
        ]);

        $library = $config['libraries']['default'];

        $this->assertTrue($library['rasterize_svg']);
        $this->assertFalse($library['variations']['thumbnail']['rasterize_svg']);
        $this->assertTrue($library['variations']['email_logo']['rasterize_svg']);
        $this->assertNull($library['variations']['large']['rasterize_svg']);
    }

    public function testUseRasterizersConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'thumbnail' => ['use_rasterizers' => false],
                            'large' => [],
                        ],
                    ],
                ],
            ],
        ]);

        $library = $config['libraries']['default'];

        $this->assertTrue($library['use_rasterizers']);
        $this->assertFalse($library['variations']['thumbnail']['use_rasterizers']);
        $this->assertNull($library['variations']['large']['use_rasterizers']);
    }

    public function testTheSvgFormatIsRejectedForAVariation(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('SVG is an input-only format');

        $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'vector' => [
                                'format' => 'svg',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function testUnknownSvgRendererIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processConfiguration([
            [
                'processors' => [
                    'imagine' => [
                        'svg_renderer' => 'inkscape',
                    ],
                ],
            ],
        ]);
    }

    public function testTheVideoRasterizerIsDisabledByDefault(): void
    {
        $config = $this->processConfiguration([]);

        $this->assertFalse($config['rasterizers']['video']['enabled']);
    }

    public function testVideoRasterizerConfiguration(): void
    {
        $config = $this->processConfiguration([['rasterizers' => ['video' => null]]]);

        $this->assertTrue($config['rasterizers']['video']['enabled']);
        $this->assertSame('%joli_media.binary.ffmpeg%', $config['rasterizers']['video']['binary']);
        $this->assertSame(1.0, $config['rasterizers']['video']['position']);
        $this->assertContains('mp4', $config['rasterizers']['video']['formats']);
        $this->assertNull($config['rasterizers']['video']['process_timeout']);

        $config = $this->processConfiguration([['rasterizers' => ['video' => [
            'binary' => '/opt/ffmpeg',
            'position' => 12.5,
            'formats' => ['mp4'],
            'process_timeout' => 10.5,
        ]]]]);

        $this->assertTrue($config['rasterizers']['video']['enabled']);
        $this->assertSame('/opt/ffmpeg', $config['rasterizers']['video']['binary']);
        $this->assertSame(12.5, $config['rasterizers']['video']['position']);
        $this->assertSame(['mp4'], $config['rasterizers']['video']['formats']);
        $this->assertSame(10.5, $config['rasterizers']['video']['process_timeout']);
    }

    public function testANegativeVideoRasterizerPositionIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processConfiguration([['rasterizers' => ['video' => ['position' => -1]]]]);
    }

    public function testGlobalProcessTimeoutConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'process_timeout' => 120,
            ],
        ]);

        $this->assertSame(120, $config['process_timeout']);
    }

    public function testProcessorProcessTimeoutConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'processors' => [
                    'cwebp' => [
                        'process_timeout' => 120,
                    ],
                ],
                'post_processors' => [
                    'jpegoptim' => [
                        'process_timeout' => 0,
                    ],
                ],
            ],
        ]);

        $this->assertSame(120, $config['processors']['cwebp']['process_timeout']);
        $this->assertSame(0, $config['post_processors']['jpegoptim']['process_timeout']);
        $this->assertNull($config['processors']['gif2webp']['process_timeout']);
    }

    public function testNegativeProcessTimeoutIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processConfiguration([
            [
                'process_timeout' => -1,
            ],
        ]);
    }

    public function testPreProcessorsListConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'pre_processors' => [
                    ExifRemovalPreProcessor::class,
                ],
            ],
        ]);

        $this->assertSame([ExifRemovalPreProcessor::class], array_keys($config['pre_processors']));
        $this->assertNull($config['pre_processors'][ExifRemovalPreProcessor::class]['process_timeout']);
    }

    public function testPreProcessorsMapConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'pre_processors' => [
                    ExifRemovalPreProcessor::class => [
                        'process_timeout' => 120,
                    ],
                    'App\PreProcessor\CustomPreProcessor' => null,
                ],
            ],
        ]);

        $this->assertSame(120, $config['pre_processors'][ExifRemovalPreProcessor::class]['process_timeout']);
        $this->assertNull($config['pre_processors']['App\PreProcessor\CustomPreProcessor']['process_timeout']);
    }

    public function testVariationMustStoreWhenGeneratingUrlConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'thumbnail' => [
                                'must_store_when_generating_url' => true,
                            ],
                            'large' => [],
                        ],
                    ],
                ],
            ],
        ]);

        $variations = $config['libraries']['default']['variations'];

        $this->assertTrue($variations['thumbnail']['must_store_when_generating_url']);
        // when not set, the value is null and falls back to the library-level setting
        $this->assertNull($variations['large']['must_store_when_generating_url']);
    }

    public function testMustStoreWhenCreatingMediaConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'thumbnail' => [
                                'must_store_when_creating_media' => true,
                            ],
                            'large' => [],
                        ],
                    ],
                    'bucket' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => [
                            'flysystem' => 'flysystem.cache',
                            'must_store_when_creating_media' => true,
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertFalse($config['libraries']['default']['cache']['must_store_when_creating_media']);
        $this->assertTrue($config['libraries']['bucket']['cache']['must_store_when_creating_media']);

        $variations = $config['libraries']['default']['variations'];

        $this->assertTrue($variations['thumbnail']['must_store_when_creating_media']);
        // when not set, the value is null and falls back to the library-level setting
        $this->assertNull($variations['large']['must_store_when_creating_media']);
    }

    public function testGenerateAsynchronouslyConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'message_bus' => 'messenger.default_bus',
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'thumbnail' => [
                                'generate_asynchronously' => true,
                            ],
                            'large' => [],
                        ],
                    ],
                    'bucket' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => [
                            'flysystem' => 'flysystem.cache',
                            'generate_asynchronously' => true,
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('messenger.default_bus', $config['message_bus']);
        $this->assertFalse($config['libraries']['default']['cache']['generate_asynchronously']);
        $this->assertTrue($config['libraries']['bucket']['cache']['generate_asynchronously']);
        $this->assertTrue($config['libraries']['default']['variations']['thumbnail']['generate_asynchronously']);
        // when not set, the value is null and falls back to the library-level setting
        $this->assertNull($config['libraries']['default']['variations']['large']['generate_asynchronously']);
    }

    public function testNoMessageBusIsConfiguredByDefault(): void
    {
        $this->assertNull($this->processConfiguration([[]])['message_bus']);
    }

    public function testGeneratingAVariationAsynchronouslyRequiresAMessageBus(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('requires the "message_bus" setting');

        $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'thumbnail' => [
                                'generate_asynchronously' => true,
                            ],
                        ],
                    ],
                ],
            ],
        ]);
    }

    public function testAutoFormatsDefaultConfiguration(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'variations' => [
                            'thumbnail' => [],
                            'large' => ['auto_formats' => []],
                            'modern' => ['auto_formats' => ['avif', 'webp']],
                        ],
                    ],
                ],
            ],
        ]);

        $library = $config['libraries']['default'];

        $this->assertSame([], $library['auto_formats']);
        $this->assertArrayNotHasKey('enable_auto_webp', $library);
        // when not set, the value is null and falls back to the library-level setting
        $this->assertNull($library['variations']['thumbnail']['auto_formats']);
        $this->assertArrayNotHasKey('enable_auto_webp', $library['variations']['thumbnail']);
        $this->assertSame([], $library['variations']['large']['auto_formats']);
        $this->assertSame(['avif', 'webp'], $library['variations']['modern']['auto_formats']);
    }

    #[IgnoreDeprecations]
    public function testEnableAutoWebpIsNormalizedToAutoFormats(): void
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                        'enable_auto_webp' => true,
                        'variations' => [
                            'thumbnail' => [],
                            'large' => ['enable_auto_webp' => false],
                            'modern' => ['enable_auto_webp' => true],
                        ],
                    ],
                ],
            ],
        ]);

        $library = $config['libraries']['default'];

        $this->assertSame(['webp'], $library['auto_formats']);
        $this->assertArrayNotHasKey('enable_auto_webp', $library);
        $this->assertNull($library['variations']['thumbnail']['auto_formats']);
        $this->assertSame([], $library['variations']['large']['auto_formats']);
        $this->assertSame(['webp'], $library['variations']['modern']['auto_formats']);
    }

    /**
     * @param array<string, mixed> $libraryConfig
     */
    #[IgnoreDeprecations]
    #[DataProvider('provideConflictingAutoFormatsConfigurations')]
    public function testEnableAutoWebpAndAutoFormatsCannotBeBothSet(array $libraryConfig): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The "enable_auto_webp" and "auto_formats" options cannot be both set, use "auto_formats" only.');

        $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                    ] + $libraryConfig,
                ],
            ],
        ]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideConflictingAutoFormatsConfigurations(): iterable
    {
        yield 'library' => [['enable_auto_webp' => true, 'auto_formats' => ['webp']]];
        yield 'variation' => [['variations' => ['thumbnail' => ['enable_auto_webp' => false, 'auto_formats' => ['webp']]]]];
    }

    /**
     * @param array<string, mixed> $libraryConfig
     */
    #[DataProvider('provideInvalidAutoFormatsConfigurations')]
    public function testInvalidAutoFormatsAreRejected(array $libraryConfig): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'],
                        'cache' => ['flysystem' => 'flysystem.cache'],
                    ] + $libraryConfig,
                ],
            ],
        ]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideInvalidAutoFormatsConfigurations(): iterable
    {
        yield 'unknown format in the library' => [['auto_formats' => ['png']]];
        yield 'duplicate format in the library' => [['auto_formats' => ['webp', 'webp']]];
        yield 'unknown format in a variation' => [['variations' => ['thumbnail' => ['auto_formats' => ['jpeg']]]]];
        yield 'duplicate format in a variation' => [['variations' => ['thumbnail' => ['auto_formats' => ['avif', 'avif']]]]];
        yield 'string instead of a list in a variation' => [['variations' => ['thumbnail' => ['auto_formats' => 'webp']]]];
        yield 'unknown variation format' => [['variations' => ['thumbnail' => ['format' => 'bmp']]]];
    }

    public function testDefaultTrashPathConfiguration(): void
    {
        // the default value bypasses the normalization, so it must already be normalized
        $this->assertSame('.trash', $this->processOriginalStorageConfiguration([]));
    }

    #[DataProvider('provideTrashPathsToNormalize')]
    public function testTrashPathIsNormalized(string $trashPath, string $expected): void
    {
        $this->assertSame($expected, $this->processOriginalStorageConfiguration(['trash_path' => $trashPath]));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTrashPathsToNormalize(): iterable
    {
        yield 'a trailing slash' => ['trash/', 'trash'];
        yield 'a leading slash' => ['/trash', 'trash'];
        yield 'a leading dot segment' => ['./trash/', 'trash'];
        yield 'duplicated slashes' => ['/.trash//sub/', '.trash/sub'];
    }

    #[DataProvider('provideEmptyTrashPaths')]
    public function testEmptyTrashPathIsRejected(string $trashPath): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processOriginalStorageConfiguration(['trash_path' => $trashPath]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEmptyTrashPaths(): iterable
    {
        yield 'an empty string' => [''];
        // these only become empty once normalized, which proves the normalization
        // runs before the emptiness check
        yield 'a single slash' => ['/'];
        yield 'duplicated slashes' => ['//'];
    }

    #[DataProvider('provideTrashPathsWithADotSegment')]
    public function testTrashPathWithADotSegmentIsRejected(string $trashPath): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processOriginalStorageConfiguration(['trash_path' => $trashPath]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTrashPathsWithADotSegment(): iterable
    {
        yield 'a leading parent segment' => ['../trash'];
        yield 'an inner parent segment' => ['trash/../../etc'];
        // this one normalizes to "." rather than to an empty string, so it escapes
        // the emptiness check while still pointing at the storage root
        yield 'a lone dot segment' => ['/./'];
    }

    /**
     * @param array<string, mixed> $original
     */
    private function processOriginalStorageConfiguration(array $original): string
    {
        $config = $this->processConfiguration([
            [
                'libraries' => [
                    'default' => [
                        'original' => ['flysystem' => 'flysystem.original'] + $original,
                        'cache' => ['flysystem' => 'flysystem.cache'],
                    ],
                ],
            ],
        ]);

        return $config['libraries']['default']['original']['trash_path'];
    }

    /**
     * @param array<array<string, mixed>> $configs
     *
     * @return array<string, mixed>
     */
    private function processConfiguration(array $configs): array
    {
        $bundle = new JoliMediaBundle();
        $treeBuilder = new TreeBuilder('joli_media');

        $configurator = $this->createMock(DefinitionConfigurator::class);
        $configurator->expects($this->once())
            ->method('rootNode')
            ->willReturn($treeBuilder->getRootNode())
        ;

        $bundle->configure($configurator);

        $processor = new Processor();

        return $processor->process($treeBuilder->buildTree(), $configs);
    }
}
