<?php

namespace JoliCode\MediaBundle;

use Doctrine\DBAL\Types\StringType;
use Imagine\Image\Metadata\ExifMetadataReader;
use Imagine\Gd\Imagine as GdImagine;
use Imagine\Gmagick\Imagine as GmagickImagine;
use Imagine\Imagick\Imagine as ImagickImagine;
use JoliCode\MediaBundle\DependencyInjection\Compiler\CollectorPass;
use JoliCode\MediaBundle\DependencyInjection\Compiler\DoctrinePass;
use JoliCode\MediaBundle\DependencyInjection\Compiler\MessageBusPass;
use JoliCode\MediaBundle\DependencyInjection\Compiler\SvgRasterizationPass;
use JoliCode\MediaBundle\Doctrine\Type\MediaLongType;
use JoliCode\MediaBundle\Doctrine\Type\MediaType;
use JoliCode\MediaBundle\Doctrine\Types;
use JoliCode\MediaBundle\Message\GenerateVariationsHandler;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\MediaVariation;
use JoliCode\MediaBundle\PreProcessor\AutoOrientPreProcessor;
use JoliCode\MediaBundle\PreProcessor\HeifPreProcessor;
use JoliCode\MediaBundle\Placeholder\ThumbHashEncoder;
use JoliCode\MediaBundle\Processor\Imagine;
use JoliCode\MediaBundle\Rasterizer\RasterizerInterface;
use JoliCode\MediaBundle\Rasterizer\VideoRasterizer;
use JoliCode\MediaBundle\Resolver\Resolver;
use JoliCode\MediaBundle\Transformer\Resize\Mode;
use League\Flysystem\PathTraversalDetected;
use Symfony\Component\Config\Definition\Builder\FloatNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\ServiceLocatorArgument;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\String\Slugger\AsciiSlugger;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

class JoliMediaBundle extends AbstractBundle
{
    /**
     * Imagine-based, registered by default: the HEIF conversion must run before the orientation.
     */
    private const PRE_PROCESSOR_PRIORITIES = [
        HeifPreProcessor::class => 20,
        AutoOrientPreProcessor::class => 10,
    ];

    /**
     * Whether the "imagine" processor is enabled.
     */
    private bool $imagineProcessorEnabled = false;

    /**
     * Whether a library or a variation rasterizes the SVG media.
     */
    private bool $svgRasterizationEnabled = false;

    public function boot(): void
    {
        // media unserialization does not depend on Doctrine: this must be set
        // before the Doctrine check below
        Media::$libraryContainerInitializer = fn (): ?object => $this->container->get('joli_media.library_container');
        MediaVariation::$converterInitializer = fn (): ?object => $this->container->get('joli_media.converter');

        if (!class_exists(StringType::class)) {
            return;
        }

        // doctrine media type
        $resolverInitializer = fn (): ?object => $this->container->get('joli_media.resolver');
        MediaType::$resolverInitializer = $resolverInitializer;
        MediaLongType::$resolverInitializer = $resolverInitializer;
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new CollectorPass());
        $container->addCompilerPass(new DoctrinePass());
        $container->addCompilerPass(new SvgRasterizationPass());
        $container->addCompilerPass(new MessageBusPass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('default_library')
                    ->defaultValue(null)
                ->end()
                ->floatNode('process_timeout')
                    ->min(0)
                    ->defaultValue(60.0)
                    ->info('Default timeout, in seconds, of the external binary processes created by the processors, pre-processors and post-processors. Use 0 to disable the timeout.')
                ->end()
                ->scalarNode('message_bus')
                    ->defaultNull()
                    ->info('The id of the Messenger bus (e.g. "messenger.default_bus") to which the generation of the variations where generate_asynchronously is enabled is dispatched.')
                ->end()
                ->append($this->addLibrariesNode())
                ->append($this->addPreProcessorsNode())
                ->append($this->addProcessorsNode())
                ->append($this->addPostProcessorsNode())
                ->append($this->addRasterizersNode())
            ->end()
            ->validate()
                ->ifTrue(static fn (array $config): bool => null === $config['message_bus'] && self::generatesAsynchronously($config))
                ->thenInvalid('The "generate_asynchronously" setting is enabled, which requires the "message_bus" setting to name a Messenger bus.')
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function generatesAsynchronously(array $config): bool
    {
        foreach ($config['libraries'] ?? [] as $libraryConfig) {
            if ($libraryConfig['cache']['generate_asynchronously'] ?? false) {
                return true;
            }

            foreach ($libraryConfig['variations'] ?? [] as $variationConfig) {
                if ($variationConfig['generate_asynchronously'] ?? false) {
                    return true;
                }
            }
        }

        return false;
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');

        $builder->setParameter('env(JOLI_MEDIA_CWEBP_BINARY)', '/usr/local/bin/cwebp');
        $builder->setParameter('env(JOLI_MEDIA_EXIFTOOL_BINARY)', '/usr/local/bin/exiftool');
        $builder->setParameter('env(JOLI_MEDIA_FFMPEG_BINARY)', '/usr/bin/ffmpeg');
        $builder->setParameter('env(JOLI_MEDIA_GIF2WEBP_BINARY)', '/usr/local/bin/gif2webp');
        $builder->setParameter('env(JOLI_MEDIA_GIFSICLE_BINARY)', '/usr/local/bin/gifsicle');
        $builder->setParameter('env(JOLI_MEDIA_IDENTIFY_BINARY)', '/usr/local/bin/identify');
        $builder->setParameter('env(JOLI_MEDIA_JPEGOPTIM_BINARY)', '/usr/local/bin/jpegoptim');
        $builder->setParameter('env(JOLI_MEDIA_MOZJPEG_BINARY)', '/usr/local/bin/mozjpeg');
        $builder->setParameter('env(JOLI_MEDIA_OXIPNG_BINARY)', '/usr/local/bin/oxipng');
        $builder->setParameter('env(JOLI_MEDIA_PNGQUANT_BINARY)', '/usr/local/bin/pngquant');
        $builder->setParameter('env(JOLI_MEDIA_RSVG_CONVERT_BINARY)', '/usr/bin/rsvg-convert');

        $builder->setParameter('joli_media.binary.cwebp', '%env(JOLI_MEDIA_CWEBP_BINARY)%');
        $builder->setParameter('joli_media.binary.exiftool', '%env(JOLI_MEDIA_EXIFTOOL_BINARY)%');
        $builder->setParameter('joli_media.binary.ffmpeg', '%env(JOLI_MEDIA_FFMPEG_BINARY)%');
        $builder->setParameter('joli_media.binary.gif2webp', '%env(JOLI_MEDIA_GIF2WEBP_BINARY)%');
        $builder->setParameter('joli_media.binary.gifsicle', '%env(JOLI_MEDIA_GIFSICLE_BINARY)%');
        $builder->setParameter('joli_media.binary.identify', '%env(JOLI_MEDIA_IDENTIFY_BINARY)%');
        $builder->setParameter('joli_media.binary.jpegoptim', '%env(JOLI_MEDIA_JPEGOPTIM_BINARY)%');
        $builder->setParameter('joli_media.binary.mozjpeg', '%env(JOLI_MEDIA_MOZJPEG_BINARY)%');
        $builder->setParameter('joli_media.binary.oxipng', '%env(JOLI_MEDIA_OXIPNG_BINARY)%');
        $builder->setParameter('joli_media.binary.pngquant', '%env(JOLI_MEDIA_PNGQUANT_BINARY)%');
        $builder->setParameter('joli_media.binary.rsvg_convert', '%env(JOLI_MEDIA_RSVG_CONVERT_BINARY)%');

        $builder->setParameter('joli_media.process_timeout', $config['process_timeout']);

        if (null !== $config['message_bus']) {
            $container->services()->get('joli_media.variation_generator')
                ->arg('$messageBus', service($config['message_bus']))
            ;
            $container->services()
                ->set('joli_media.message_handler.generate_variations', GenerateVariationsHandler::class)
                ->args([
                    '$converter' => service('joli_media.converter'),
                    '$resolver' => service('joli_media.resolver'),
                    '$libraries' => service('joli_media.library_container'),
                    '$variationGenerator' => service('joli_media.variation_generator'),
                    '$messageBus' => service($config['message_bus']),
                    '$eventDispatcher' => service('event_dispatcher')->ignoreOnInvalid(),
                    '$logger' => service('logger')->ignoreOnInvalid(),
                ])
                ->tag('messenger.message_handler')
            ;
        }

        $this->imagineProcessorEnabled = isset($config['processors']['imagine']) && $config['processors']['imagine']['options']['enabled'];

        // libraries
        foreach ($config['libraries'] as $libraryName => $libraryConfig) {
            $this->createLibraryService($container, $builder, $libraryName, $libraryConfig);
        }

        // define the default library name
        $builder->getDefinition('joli_media.library_container')
            ->setArgument('$defaultLibraryName', $config['default_library'])
        ;

        if ($this->svgRasterizationEnabled && !$this->imagineProcessorEnabled) {
            throw new \LogicException('The "rasterize_svg" setting of a library or a variation requires the "imagine" processor to be enabled.');
        }

        // pre-processors
        if ($this->imagineProcessorEnabled) {
            foreach (array_keys(self::PRE_PROCESSOR_PRIORITIES) as $preProcessorClass) {
                if (!\array_key_exists($preProcessorClass, $config['pre_processors'])) {
                    $config['pre_processors'] = [$preProcessorClass => []] + $config['pre_processors'];
                }
            }
        }

        $this->createPreProcessorServices($container, $builder, $config['pre_processors']);

        // processors
        $this->createProcessorServices($container, $config['processors'], $config['process_timeout']);

        // post-processors
        $this->createPostProcessorServices($container, $config['post_processors'], $config['process_timeout']);

        // rasterizers
        $builder->registerForAutoconfiguration(RasterizerInterface::class)->addTag('joli_media.rasterizer');
        $videoRasterizerConfig = $config['rasterizers']['video'];

        if ($videoRasterizerConfig['enabled']) {
            $container->services()
                ->set('.joli_media.rasterizer.video', VideoRasterizer::class)
                ->args([
                    '$binary' => $videoRasterizerConfig['binary'],
                    '$position' => $videoRasterizerConfig['position'],
                    '$formats' => $videoRasterizerConfig['formats'],
                    '$processTimeout' => $videoRasterizerConfig['process_timeout'] ?? $config['process_timeout'],
                ])
                ->tag('joli_media.rasterizer')
            ;
        }

        $container->services()
            ->get('joli_media.processing_chain_inspector')
            ->arg('$processorDiagnostics', $this->buildProcessorDiagnostics($config['processors']))
            ->arg('$postProcessorDiagnostics', $this->buildPostProcessorDiagnostics($config['post_processors']))
            ->arg('$rasterizerDiagnostics', [
                'video' => [
                    'binaries' => ['ffmpeg' => $videoRasterizerConfig['binary']],
                    'unavailabilityReason' => $videoRasterizerConfig['enabled'] ? null : 'it is not enabled in the "joli_media.rasterizers.video" configuration',
                ],
            ])
        ;
    }

    /**
     * Why each processor is, or is not, registered: only the extension knows it.
     *
     * @param array<string, mixed> $processorsConfig
     *
     * @return array<string, array{binaries: array<string, string>, unavailabilityReason: string|null}>
     */
    private function buildProcessorDiagnostics(array $processorsConfig): array
    {
        $binaries = [
            'cwebp' => ['cwebp' => 'binary', 'identify' => 'identify_binary'],
            'gif2webp' => ['gif2webp' => 'binary'],
            'gifsicle' => ['gifsicle' => 'binary'],
            'imagine' => $this->usesRsvgConvert($processorsConfig) ? ['rsvg-convert' => 'rsvg_convert_binary'] : [],
        ];
        $diagnostics = [];

        foreach ($binaries as $name => $binaryKeys) {
            $processorConfig = $processorsConfig[$name] ?? null;
            $reason = null;

            if (null === $processorConfig) {
                $reason = 'it is not configured';
            } elseif (true !== ($processorConfig['options']['enabled'] ?? false)) {
                $reason = \sprintf('it is disabled in the "joli_media.processors.%s.options.enabled" configuration', $name);
            }

            $paths = [];

            foreach ($binaryKeys as $binaryName => $configKey) {
                if (isset($processorConfig[$configKey])) {
                    $paths[$binaryName] = $processorConfig[$configKey];
                }
            }

            $diagnostics[$name] = [
                'binaries' => $paths,
                'unavailabilityReason' => $reason,
            ];
        }

        return $diagnostics;
    }

    /**
     * Whether the imagine processor renders the SVG media with rsvg-convert,
     * rather than with the SVG support of ImageMagick.
     *
     * @param array<string, mixed> $processorsConfig
     */
    private function usesRsvgConvert(array $processorsConfig): bool
    {
        return $this->svgRasterizationEnabled
            && 'rsvg-convert' === ($processorsConfig['imagine']['svg_renderer'] ?? null);
    }

    /**
     * @param array<string, mixed> $postProcessorsConfig
     *
     * @return array<string, array{binaries: array<string, string>, unavailabilityReason: string|null, disabledReason: string|null}>
     */
    private function buildPostProcessorDiagnostics(array $postProcessorsConfig): array
    {
        $diagnostics = [];

        foreach (['gifsicle', 'jpegoptim', 'mozjpeg', 'oxipng', 'pngquant'] as $name) {
            $postProcessorConfig = $postProcessorsConfig[$name] ?? null;

            $diagnostics[$name] = [
                'binaries' => isset($postProcessorConfig['binary']) ? [$name => $postProcessorConfig['binary']] : [],
                'unavailabilityReason' => null === $postProcessorConfig ? 'it is not configured' : null,
                'disabledReason' => false === ($postProcessorConfig['options']['enabled'] ?? true)
                    ? \sprintf('it is disabled in the "joli_media.post_processors.%s.options.enabled" configuration, a library or a variation can enable it again', $name)
                    : null,
            ];
        }

        return $diagnostics;
    }

    public function prependExtension(ContainerConfigurator $containerConfigurator, ContainerBuilder $containerBuilder): void
    {
        if ($containerBuilder->hasExtension('twig_component')) {
            // twig components
            $containerBuilder->prependExtensionConfig('twig_component', [
                'defaults' => [
                    'JoliCode\\MediaBundle\\Twig\\Components\\' => [
                        'template_directory' => '@JoliMedia/components/',
                        'name_prefix' => 'joli',
                    ],
                ],
            ]);
        }

        if ($containerBuilder->hasExtension('doctrine')) {
            // doctrine types
            $containerBuilder->prependExtensionConfig('doctrine', [
                'dbal' => [
                    'types' => [
                        Types::MEDIA => MediaType::class,
                        Types::MEDIA_LONG => MediaLongType::class,
                    ],
                ],
            ]);
        }
    }

    private function addLibrariesNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('libraries');

        return $treeBuilder->getRootNode()
            ->useAttributeAsKey('name')
            ->arrayPrototype()
                ->children()
                    ->append($this->addOriginalStorageNode('original'))
                    ->append($this->addCacheStorageNode('cache'))
                    ->booleanNode('enable_auto_webp')
                        ->defaultNull()
                        ->setDeprecated('jolicode/media-bundle', '0.13.0', 'The "%node%" option is deprecated, use "auto_formats: [webp]" instead.')
                        ->info('Deprecated, use "auto_formats: [webp]" instead.')
                    ->end()
                    ->arrayNode('auto_formats')
                        ->enumPrototype()->values($this->getAlternativeFormatNames())->end()
                        ->defaultValue([])
                        ->info('Formats the variations are automatically duplicated into, in addition to their own format. One <source> tag per format is output by the Twig components, in this order: "avif" first, then "webp" is the recommended order.')
                        ->validate()
                            ->ifTrue(fn ($v): bool => count($v) !== count(array_unique($v)))
                            ->thenInvalid('The auto_formats list cannot contain duplicate values.')
                        ->end()
                    ->end()
                    ->enumNode('placeholder')
                        ->values(['none', 'average_color', 'thumbhash'])
                        ->defaultValue('none')
                        ->info('Placeholder displayed by the Twig components while an image loads: "average_color" (a background color) or "thumbhash" (a tiny blurred preview). Both require the "imagine" processor and the "srwiez/thumbhash" package.')
                    ->end()
                    ->booleanNode('rasterize_svg')
                        ->defaultFalse()
                        ->info('If true, the variations rasterize the SVG media into PNG, WebP, AVIF, JPEG or GIF images. Requires the "imagine" processor, with the "imagick" driver and the SVG support of ImageMagick, or its "svg_renderer" setting set to "rsvg-convert". Each variation can override this value.')
                    ->end()
                    ->booleanNode('use_rasterizers')
                        ->defaultTrue()
                        ->info('If false, the variations do not apply to the media that a rasterizer handles, such as the videos with the "video" rasterizer. Each variation can override this value. Unrelated to "rasterize_svg": the SVG media are read by the "imagine" processor, not by a rasterizer.')
                    ->end()
                    ->append($this->addPixelRatiosNode())
                    ->append($this->addVariationsNode())
                    ->append($this->addPostProcessorOptionsNode())
                    ->append($this->addProcessorOptionsNode())
                ->end()
                ->validate()
                    ->always(function (array $v): array {
                        if (null !== $v['enable_auto_webp'] && [] !== $v['auto_formats']) {
                            throw new InvalidConfigurationException('The "enable_auto_webp" and "auto_formats" options cannot be both set, use "auto_formats" only.');
                        }

                        if (true === $v['enable_auto_webp']) {
                            $v['auto_formats'] = ['webp'];
                        }

                        unset($v['enable_auto_webp']);

                        return $v;
                    })
                ->end()
            ->end()
        ;
    }

    private function addOriginalStorageNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('original');
        return $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('flysystem')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('The Flysystem service id for the original storage.')
                ->end()
                ->booleanNode('enable_serve_using_php')
                    ->defaultFalse()
                    ->info('If true, the original files may be served using PHP if the web server cannot serve it. This might be useful for private files.')
                ->end()
                ->scalarNode('trash_path')
                    // the default value bypasses the normalization and the validation below, so it must be given already normalized
                    ->defaultValue('.trash')
                    ->cannotBeEmpty()
                    ->info('Path to the trash directory where deleted files are moved. This path is relative to the original storage root and is hidden when listing files using the bridges.')
                    ->beforeNormalization()
                        ->ifString()
                        ->then(static function (string $value): string {
                            try {
                                return Resolver::normalizePath($value);
                            } catch (PathTraversalDetected) {
                                // kept as is, so that the validation below rejects it
                                return $value;
                            }
                        })
                    ->end()
                    ->validate()
                        // a "." segment resolves to the storage root and a ".." one escapes
                        // it: either would silently defeat every trash protection
                        ->ifTrue(static fn ($value): bool => [] !== array_intersect(['.', '..'], explode('/', (string) $value)))
                        ->thenInvalid('The "trash_path" configuration cannot contain a "." or ".." segment, got %s.')
                    ->end()
                ->end()
                ->arrayNode('url_generator')
                    ->children()
                        ->scalarNode('path')
                            ->defaultValue('/media/' . $name)
                        ->end()
                        ->scalarNode('strategy')
                            ->defaultValue('folder')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addCacheStorageNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('cache');
        return $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('flysystem')
                    ->isRequired()
                    ->cannotBeEmpty()
                    ->info('The Flysystem service id for the cache storage.')
                ->end()
                ->booleanNode('must_store_when_generating_url')
                    ->defaultFalse()
                    ->info('If true, variation files will be generated, if missing, when their URL is generated.')
                ->end()
                ->booleanNode('must_store_when_creating_media')
                    ->defaultFalse()
                    ->info('If true, variation files will be generated and stored as soon as a media is created or moved.')
                ->end()
                ->booleanNode('generate_asynchronously')
                    ->defaultFalse()
                    ->info('If true, the variation files are generated in the background, through the Messenger bus named in the message_bus setting.')
                ->end()
                ->arrayNode('url_generator')
                    ->children()
                        ->scalarNode('path')
                            ->defaultValue('/media/' . $name)
                        ->end()
                        ->scalarNode('strategy')
                            ->defaultValue('folder')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addVariationsNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('variations');
        return $treeBuilder->getRootNode()
            ->useAttributeAsKey('name')
            ->arrayPrototype()
                ->children()
                    ->scalarNode('format')
                        ->validate()
                            ->ifTrue(static fn (mixed $value): bool => \is_string($value) && !Format::fromName($value) instanceof Format)
                            ->thenInvalid('Invalid format "%s". Valid formats are: '.implode(', ', array_map(fn (Format $format): string => $format->value, Format::cases())).'.')
                        ->end()
                        ->validate()
                            ->ifTrue(static fn (mixed $value): bool => \is_string($value) && Format::SVG === Format::fromName($value))
                            ->thenInvalid('Invalid variation format %s: SVG is an input-only format, no variation can output it.')
                        ->end()
                    ->end()
                    ->booleanNode('enable_auto_webp')
                        ->setDeprecated('jolicode/media-bundle', '0.13.0', 'The "%node%" option is deprecated, use "auto_formats: [webp]" instead.')
                        ->info('Deprecated, use "auto_formats: [webp]" instead.')
                    ->end()
                    ->variableNode('auto_formats')
                        ->defaultNull()
                        ->info('Formats this variation is automatically duplicated into, in addition to its own format. Null inherits the library-level auto_formats, an empty list disables them for this variation.')
                        ->validate()
                            ->ifTrue(fn ($v): bool => null !== $v && (!is_array($v) || [] !== array_diff($v, $this->getAlternativeFormatNames()) || count($v) !== count(array_unique($v))))
                            ->thenInvalid('Invalid auto_formats value %s. It must be a list of distinct formats among: '.implode(', ', $this->getAlternativeFormatNames()).'.')
                        ->end()
                    ->end()
                    ->booleanNode('rasterize_svg')
                        ->defaultNull()
                        ->info('If true, this variation rasterizes the SVG media. Overrides the library-level rasterize_svg setting; when null, falls back to it.')
                    ->end()
                    ->booleanNode('use_rasterizers')
                        ->defaultNull()
                        ->info('If false, this variation does not apply to the media that a rasterizer handles, such as the videos. Overrides the library-level use_rasterizers setting; when null, falls back to it.')
                    ->end()
                    ->booleanNode('must_store_when_generating_url')
                        ->defaultNull()
                        ->info('If true, this variation file will be generated, if missing, when its URL is generated. Overrides the library-level cache.must_store_when_generating_url setting; when null, falls back to it.')
                    ->end()
                    ->booleanNode('must_store_when_creating_media')
                        ->defaultNull()
                        ->info('If true, this variation file will be generated and stored as soon as a media is created or moved. Overrides the library-level cache.must_store_when_creating_media setting; when null, falls back to it.')
                    ->end()
                    ->booleanNode('generate_asynchronously')
                        ->defaultNull()
                        ->info('If true, this variation file is generated in the background, through the Messenger bus named in the message_bus setting. Overrides the library-level cache.generate_asynchronously setting; when null, falls back to it.')
                    ->end()
                    ->append($this->addPixelRatiosNode())
                    ->arrayNode('transformers')
                        ->arrayPrototype()
                            ->children()
                                ->scalarNode('type')
                                    ->defaultNull()
                                    ->validate()
                                        ->ifNotInArray(['crop', 'expand', 'heighten', 'resize', 'thumbnail', 'widen'])
                                        ->thenInvalid('Invalid transformer type "%s". Valid types are "crop", "expand", "heighten", "resize", "thumbnail", "widen".')
                                    ->end()
                                ->end()
                                ->booleanNode('allow_downscale')
                                    ->defaultTrue()
                                ->end()
                                ->booleanNode('allow_upscale')
                                    ->defaultTrue()
                                ->end()
                                ->scalarNode('background_color')->end()
                                ->scalarNode('crop_position')
                                    ->defaultNull()
                                    ->validate()
                                        ->ifTrue(fn ($value): bool => null !== $value && in_array(preg_match('/^\d+%$/', $value), [0, false], true) && !in_array($value, ['start', 'center', 'end']))
                                        ->thenInvalid('Invalid crop_position value "%s". Valid positions are "start", "center", "end" or a percentage (e.g. "50%%").')
                                    ->end()
                                ->end()
                                ->scalarNode('height')
                                    ->validate()
                                        ->ifTrue(fn ($value): bool => null !== $value && (!is_numeric($value) || $value <= 0) && in_array(preg_match('/^\d+%$/', (string) $value), [0, false], true))
                                        ->thenInvalid('Invalid height value "%s".')
                                    ->end()
                                ->end()
                                ->scalarNode('width')
                                    ->validate()
                                        ->ifTrue(fn ($value): bool => null !== $value && (!is_numeric($value) || $value <= 0) && in_array(preg_match('/^\d+%$/', (string) $value), [0, false], true))
                                        ->thenInvalid('Invalid width value "%s".')
                                    ->end()
                                ->end()
                                ->scalarNode('mode')->end()
                                ->scalarNode('position_x')
                                    ->validate()
                                        ->ifTrue(fn ($value): bool => null !== $value && (!is_numeric($value) || $value < 0) && in_array(preg_match('/^\d+%$/', (string) $value), [0, false], true) && !in_array($value, ['start', 'center', 'end']))
                                        ->thenInvalid('Invalid position_x value "%s". It must be a number, a percentage (e.g. "50%%") or one of "start", "center", "end".')
                                    ->end()
                                ->end()
                                ->scalarNode('position_y')
                                    ->validate()
                                        ->ifTrue(fn ($value): bool => null !== $value && (!is_numeric($value) || $value < 0) && in_array(preg_match('/^\d+%$/', (string) $value), [0, false], true) && !in_array($value, ['start', 'center', 'end']))
                                        ->thenInvalid('Invalid position_y value "%s". It must be a number, a percentage (e.g. "50%%") or one of "start", "center", "end".')
                                    ->end()
                                ->end()
                                ->scalarNode('start_x')
                                    ->validate()
                                        ->ifTrue(fn ($value): bool => null !== $value && (!is_numeric($value) || $value < 0) && in_array(preg_match('/^\d+%$/', (string) $value), [0, false], true))
                                        ->thenInvalid('Invalid start_x value "%s". It must be a number or a percentage (e.g. "50%%").')
                                    ->end()
                                ->end()
                                ->scalarNode('start_y')
                                    ->validate()
                                        ->ifTrue(fn ($value): bool => null !== $value && (!is_numeric($value) || $value < 0) && in_array(preg_match('/^\d+%$/', (string) $value), [0, false], true))
                                        ->thenInvalid('Invalid start_y value "%s". It must be a number or a percentage (e.g. "50%%").')
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->append($this->addPostProcessorOptionsNode())
                    ->append($this->addVariationPreProcessorsNode())
                    ->append($this->addProcessorOptionsNode())
                    ->append($this->addVotersNode())
                ->end()
                ->validate()
                    ->always(function (array $v): array {
                        if (isset($v['enable_auto_webp']) && null !== $v['auto_formats']) {
                            throw new InvalidConfigurationException('The "enable_auto_webp" and "auto_formats" options cannot be both set, use "auto_formats" only.');
                        }

                        if (isset($v['enable_auto_webp'])) {
                            $v['auto_formats'] = $v['enable_auto_webp'] ? ['webp'] : [];
                        }

                        unset($v['enable_auto_webp']);

                        return $v;
                    })
                ->end()
            ->end()
        ;
    }

    /**
     * @return string[]
     */
    private function getAlternativeFormatNames(): array
    {
        return array_map(static fn (Format $format): string => $format->value, Format::ALTERNATIVE_FORMATS);
    }

    private function addPixelRatiosNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('pixel_ratios');

        return $treeBuilder->getRootNode()
            ->floatPrototype()->end()
            ->defaultValue([])
            ->info('List of pixel ratios to generate variations for. The value 1 must be included in the list.')
            ->validate()
                ->ifTrue(fn ($v): bool => !in_array(1, $v, true))
                ->thenInvalid('The pixel_ratios array must contain the value 1.')
            ->end()
            ->validate()
                ->ifTrue(fn ($v): bool => count($v) !== count(array_unique($v)))
                ->thenInvalid('The pixel_ratios array cannot contain duplicate values.')
            ->end()
        ;
    }

    private function addPostProcessorsNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('post_processors');
        $node = $treeBuilder->getRootNode();

        return $node
            ->addDefaultsIfNotSet()
            ->children()
                ->append($this->addGifsiclePostProcessorNode())
                ->append($this->addJpegoptimPostProcessorNode())
                ->append($this->addMozjpegPostProcessorNode())
                ->append($this->addOxipngPostProcessorNode())
                ->append($this->addPngquantPostProcessorNode())
            ->end()
        ;
    }

    private function addPostProcessorOptionsNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('post_processors');
        $node = $treeBuilder->getRootNode();

        return $node
            ->children()
                ->append($this->addGifsiclePostProcessorOptionsNode('gifsicle'))
                ->append($this->addJpegoptimPostProcessorOptionsNode('jpegoptim'))
                ->append($this->addMozjpegPostProcessorOptionsNode('mozjpeg'))
                ->append($this->addOxipngPostProcessorOptionsNode('oxipng'))
                ->append($this->addPngquantPostProcessorOptionsNode('pngquant'))
            ->end()
        ;
    }

    private function addPreProcessorsNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('pre_processors');
        $node = $treeBuilder->getRootNode();

        return $node
            ->info('Pre-processors to register, indexed by their class name. A plain list of class names is also allowed.')
            ->useAttributeAsKey('class')
            ->beforeNormalization()
                ->ifArray()
                ->then(static function (array $values): array {
                    $preProcessors = [];

                    foreach ($values as $class => $preProcessorConfig) {
                        if (\is_int($class) && \is_string($preProcessorConfig)) {
                            $preProcessors[$preProcessorConfig] = [];
                        } else {
                            $preProcessors[$class] = $preProcessorConfig ?? [];
                        }
                    }

                    return $preProcessors;
                })
            ->end()
            ->arrayPrototype()
                ->children()
                    ->append($this->addProcessTimeoutNode())
                ->end()
            ->end()
        ;
    }

    private function addRasterizersNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('rasterizers');
        $node = $treeBuilder->getRootNode();

        return $node
            ->info('Rasterizers turn the media that no processor can read into an image, which their variations are generated from.')
            ->addDefaultsIfNotSet()
            ->children()
                ->arrayNode('video')
                    ->info('Extracts a frame of the videos with ffmpeg.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('binary')
                            ->defaultValue('%joli_media.binary.ffmpeg%')
                        ->end()
                        ->floatNode('position')
                            ->min(0)
                            ->defaultValue(1.0)
                            ->info('Position of the extracted frame, in seconds. The first frame is used for the videos that are shorter.')
                        ->end()
                        ->arrayNode('formats')
                            ->info('Extensions of the videos to rasterize. ffmpeg only reads the containers it lists in "'.VideoRasterizer::class.'::DEMUXERS", whatever their extension.')
                            ->scalarPrototype()->end()
                            ->defaultValue(VideoRasterizer::DEFAULT_FORMATS)
                        ->end()
                        ->append($this->addProcessTimeoutNode())
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addProcessTimeoutNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('process_timeout', 'float');
        /** @var FloatNodeDefinition $node */
        $node = $treeBuilder->getRootNode();

        return $node
            ->min(0)
            ->defaultNull()
            ->info('Overrides the global "process_timeout" configuration, in seconds, for the external binary processes created by this processor. Use 0 to disable the timeout.')
        ;
    }

    private function addEnabledNode(string $label, bool $global): NodeDefinition
    {
        $node = (new TreeBuilder('enabled', 'boolean'))->getRootNode()
            ->info(sprintf('Enable the %s', $label))
        ;

        // without a default value in the libraries and variations, the global value applies
        if ($global) {
            $node->defaultTrue();
        }

        return $node;
    }

    private function addCwebpPresetNode(bool $global): NodeDefinition
    {
        $node = (new TreeBuilder('preset', 'enum'))->getRootNode()
            ->values(['auto', 'lossy'])
            ->info('"auto" picks the "near_lossless" or the "lossy" preset depending on the image, "lossy" always uses the "lossy" one')
        ;

        // without a default value in the libraries and variations, the global value applies
        if ($global) {
            $node->defaultValue('auto');
        }

        return $node;
    }

    private function addVariationPreProcessorsNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('pre_processors');
        $node = $treeBuilder->getRootNode();

        return $node
            ->scalarPrototype()
        ->end();
    }

    private function addProcessorsNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('processors');
        $node = $treeBuilder->getRootNode();

        return $node
            ->addDefaultsIfNotSet()
            ->children()
                ->append($this->addCwebpProcessorNode())
                ->append($this->addGif2webpProcessorNode())
                ->append($this->addGifsicleProcessorNode())
                ->append($this->addImagineProcessorNode())
                ->arrayNode('imagick')
                    ->setDeprecated('jolicode/media-bundle', '0.0.1', 'The "%node%" processor is deprecated, use the "imagine" processor with the "imagick" driver instead.')
                    ->children()
                        ->append($this->addImagineProcessorOptionsNode('options'))
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addProcessorOptionsNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('processors');
        $node = $treeBuilder->getRootNode();

        return $node
            ->children()
                ->append($this->addCwebpProcessorOptionsNode('cwebp'))
                ->append($this->addGif2webpProcessorOptionsNode('gif2webp'))
                ->append($this->addGifsicleProcessorOptionsNode('gifsicle'))
                ->append($this->addImagineProcessorOptionsNode('imagine'))
            ->end()
        ;
    }

    private function addVotersNode(int $level = 0): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('voters');
        $node = $treeBuilder->getRootNode();
        $maxDepth = 3;

        if ($level >= $maxDepth) {
            // allow up to 3 levels of nested voters
            return $node
                ->validate()
                    ->always(fn (): never => throw new \LogicException(sprintf('The voters cannot be nested more than %d level.', $maxDepth)))
                ->end()
            ;
        }

        return $node
            ->arrayPrototype()
                ->children()
                    ->scalarNode('type')
                        ->isRequired()
                        ->validate()
                            ->ifNotInArray(['allOf', 'filesize', 'folder', 'format', 'mimeType', 'oneOf'])
                            ->thenInvalid('Invalid voter type %s')
                        ->end()
                    ->end()
                    ->scalarNode('format')->end()
                    ->scalarNode('path')->end()
                    ->scalarNode('mime_type')->end()
                    ->scalarNode('max')->end()
                    ->scalarNode('min')->end()
                    ->append($this->addVotersNode(++$level))
                ->end()
            ->end()
        ;
    }

    private function addCwebpProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('cwebp');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.cwebp%')
                ->end()
                ->scalarNode('identify_binary')
                    ->defaultValue('%joli_media.binary.identify%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addCwebpProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addCwebpProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('cwebp processor', 'options' === $name))
                ->append($this->addCwebpPresetNode('options' === $name))
                ->arrayNode('near_lossless')
                    ->children()
                        ->integerNode('quality')
                            ->defaultValue(40)
                            ->min(0)
                            ->max(100)
                            ->info('Specify the compression factor for RGB channels between 0 and 100')
                        ->end()
                        ->integerNode('method')
                            ->defaultValue(6)
                            ->min(1)
                            ->max(6)
                            ->info('Specify the compression method to use. This parameter controls the trade off between encoding speed and the compressed file size and quality')
                        ->end()
                        ->arrayNode('metadata')
                            ->requiresAtLeastOneElement()
                            ->defaultValue(['icc'])
                            ->enumPrototype()
                                ->values(['none', 'all', 'icc', 'exif', 'xmp'])
                            ->end()
                            ->info('A list of metadata to copy from the input to the output if present')
                        ->end()
                        ->integerNode('near_lossless')
                            ->defaultValue(0)
                            ->min(0)
                            ->max(100)
                            ->info('Specify the level of near-lossless image preprocessing')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('lossy')
                    ->children()
                        ->integerNode('quality')
                            ->defaultValue(75)
                            ->min(0)
                            ->max(100)
                            ->info('Specify the compression factor for RGB channels between 0 and 100')
                        ->end()
                        ->integerNode('method')
                            ->defaultValue(6)
                            ->min(1)
                            ->max(6)
                            ->info('Specify the compression method to use. This parameter controls the trade off between encoding speed and the compressed file size and quality')
                        ->end()
                        ->booleanNode('af')
                            ->defaultValue(true)
                            ->info('Turns auto-filter on. This algorithm will spend additional time optimizing the filtering strength to reach a well-balanced quality')
                        ->end()
                        ->arrayNode('metadata')
                            ->requiresAtLeastOneElement()
                            ->defaultValue(['icc'])
                            ->enumPrototype()
                                ->values(['none', 'all', 'icc', 'exif', 'xmp'])
                            ->end()
                            ->info('A list of metadata to copy from the input to the output if present')
                        ->end()
                        ->integerNode('pass')
                            ->min(1)
                            ->max(10)
                            ->info('Set a maximum number of passes to use during the dichotomy used by options -size or -psnr')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    private function addGif2webpProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('gif2webp');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.gif2webp%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addGif2webpProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addGif2webpProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('gif2webp processor', 'options' === $name))
                ->booleanNode('lossy')
                    ->defaultValue(true)
                    ->info('Encode the image using lossy compression')
                ->end()
                ->booleanNode('min_size')
                    ->defaultValue(true)
                    ->info('Encode image to achieve smallest size. This disables key frame insertion and picks the dispose method resulting in the smallest output for each frame')
                ->end()
                ->arrayNode('metadata')
                    ->requiresAtLeastOneElement()
                    ->defaultValue(['none'])
                    ->enumPrototype()
                        ->values(['none', 'all', 'icc', 'xmp'])
                    ->end()
                    ->info('A list of metadata to copy from the input to the output if present')
                ->end()
            ->end()
        ;
    }

    private function addGifsicleProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('gifsicle');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.gifsicle%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addGifsicleProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addGifsicleProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('gifsicle processor', 'options' === $name))
                ->integerNode('optimize')
                    ->defaultValue(3)
                    ->min(1)
                    ->max(3)
                    ->info('Attempt to shrink the file sizes of GIF animations. Level determines how much optimization is done; higher levels take longer, but may have better results')
                ->end()
                ->integerNode('lossy')
                    ->defaultValue(20)
                    ->min(0)
                    ->info('Alter image colors to shrink output file size at the cost of artifacts and noise. Lossiness determines how many artifacts are allowed; higher values can result in smaller file sizes, but cause more artifacts')
                ->end()
                ->integerNode('colors')
                    ->defaultValue(256)
                    ->min(1)
                    ->info('Reduce the number of colors to N')
                ->end()
            ->end()
        ;
    }

    private function addImagineProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('imagine');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->children()
                ->enumNode('driver')
                    ->values(['gd', 'gmagick', 'imagick'])
                    ->defaultValue('imagick')
                    ->info('The Imagine driver to use for image processing. Available options: "gd", "gmagick", "imagick".')
                ->end()
                ->enumNode('svg_renderer')
                    ->values(['imagick', 'rsvg-convert'])
                    ->defaultValue('imagick')
                    ->info('How the SVG media are rendered by the libraries and variations that enable "rasterize_svg": "imagick" uses the SVG support of ImageMagick, and requires the "imagick" driver, "rsvg-convert" the librsvg binary, which renders the gradients, masks, filters and CSS that the ImageMagick internal renderer does not, with any Imagine driver.')
                ->end()
                ->scalarNode('rsvg_convert_binary')
                    ->defaultValue('%joli_media.binary.rsvg_convert%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addImagineProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addImagineProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('imagine processor', 'options' === $name))
                ->integerNode('quality')
                    ->defaultValue(80)
                    ->min(0)
                    ->max(100)
                    ->info('Sets the default image compression quality')
                ->end()
                ->integerNode('jpeg_quality')
                    ->defaultValue(80)
                    ->min(0)
                    ->max(100)
                    ->info('Sets the image compression quality for JPEG images')
                ->end()
                ->integerNode('png_quality')
                    ->defaultValue(80)
                    ->min(0)
                    ->max(99)
                    ->info('Sets the image compression quality for PNG images')
                ->end()
            ->end()
        ;
    }

    private function addGifsiclePostProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('gifsicle');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['options' => ['enabled' => false]])
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.gifsicle%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addGifsiclePostProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addGifsiclePostProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('gifsicle post-processor', 'options' === $name))
                ->integerNode('optimize')
                    ->defaultValue(3)
                    ->min(1)
                    ->max(3)
                    ->info('Attempt to shrink the file sizes of GIF animations. Level determines how much optimization is done; higher levels take longer, but may have better results')
                ->end()
                ->integerNode('lossy')
                    ->defaultValue(20)
                    ->min(0)
                    ->info('Alter image colors to shrink output file size at the cost of artifacts and noise. Lossiness determines how many artifacts are allowed; higher values can result in smaller file sizes, but cause more artifacts')
                ->end()
                ->integerNode('colors')
                    ->defaultValue(256)
                    ->min(1)
                    ->info('Reduce the number of colors to N')
                ->end()
            ->end()
        ;
    }

    private function addJpegoptimPostProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('jpegoptim');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['options' => ['enabled' => false]])
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.jpegoptim%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addJpegoptimPostProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addJpegoptimPostProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('jpegoptim post-processor', 'options' === $name))
                ->booleanNode('strip_all')
                    ->defaultValue(true)
                    ->info('Strip  all (Comment & Exif) markers from output file')
                ->end()
                ->booleanNode('progressive')
                    ->defaultValue(true)
                    ->info('Force all output files to be progressive')
                ->end()
                ->integerNode('max_quality')
                    ->defaultValue(80)
                    ->min(0)
                    ->max(100)
                    ->info('Sets the maximum image quality factor')
                ->end()
            ->end()
        ;
    }

    private function addMozjpegPostProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('mozjpeg');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['options' => ['enabled' => false]])
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.mozjpeg%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addMozjpegPostProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addMozjpegPostProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('mozjpeg post-processor', 'options' === $name))
                ->booleanNode('optimize')
                    ->defaultValue(false)
                    ->info('Optimize Huffman table')
                ->end()
                ->booleanNode('progressive')
                    ->defaultValue(false)
                    ->info('Create progressive JPEG file')
                ->end()
                ->integerNode('quality')
                    ->defaultValue(80)
                    ->min(0)
                    ->max(100)
                    ->info('Compression quality')
                ->end()
            ->end()
        ;
    }

    private function addOxipngPostProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('oxipng');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['options' => ['enabled' => false]])
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.oxipng%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addOxipngPostProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addOxipngPostProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('oxipng post-processor', 'options' === $name))
                ->integerNode('optimization')
                    ->defaultValue(2)
                    ->min(0)
                    ->max(6)
                    ->info('Optimization level. A higher level means slower, but better compression')
                ->end()
                ->arrayNode('strip')
                    ->requiresAtLeastOneElement()
                    ->defaultValue(['all'])
                    ->enumPrototype()
                        ->values(['safe', 'all'])
                    ->end()
                    ->info('Strip metadata objects')
                ->end()
                ->booleanNode('zopfli')
                    ->defaultValue(false)
                    ->info('Use the slower but better compressing Zopfli algorithm')
                ->end()
            ->end()
        ;
    }

    private function addPngquantPostProcessorNode(): NodeDefinition
    {
        $treeBuilder = new TreeBuilder('pngquant');

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['options' => ['enabled' => false]])
            ->children()
                ->scalarNode('binary')
                    ->defaultValue('%joli_media.binary.pngquant%')
                ->end()
                ->append($this->addProcessTimeoutNode())
                ->append($this->addPngquantPostProcessorOptionsNode('options'))
            ->end()
        ;
    }

    private function addPngquantPostProcessorOptionsNode(string $name): NodeDefinition
    {
        $treeBuilder = new TreeBuilder($name);

        return $treeBuilder->getRootNode()
            ->addDefaultsIfNotSet()
            ->treatFalseLike(['enabled' => false])
            ->children()
                ->append($this->addEnabledNode('pngquant post-processor', 'options' === $name))
                ->scalarNode('quality')
                    ->defaultValue('75-85')
                    ->info("Don't save below min, use fewer colors below max")
                ->end()
                ->integerNode('speed')
                    ->defaultValue(4)
                    ->min(1)
                    ->max(11)
                    ->info('Speed/quality trade-off. 1=slow, 4=default, 11=fast & rough')
                ->end()
            ->end()
        ;
    }

    private function createPostProcessorServices(ContainerConfigurator $container, array $postProcessorsConfig, float $defaultProcessTimeout): void
    {
        $postProcessorContainerService = $container->services()
            ->get('joli_media.post_processor_container')
        ;

        if (isset($postProcessorsConfig['gifsicle'])) {
            $container->services()
                ->get('.joli_media.post_processor.gifsicle')
                ->arg('$binary', $postProcessorsConfig['gifsicle']['binary'])
                ->arg('$options', $postProcessorsConfig['gifsicle']['options'])
                ->arg('$processTimeout', $postProcessorsConfig['gifsicle']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $postProcessorContainerService->call('add', ['gifsicle', service('.joli_media.post_processor.gifsicle')]);
        }

        if (isset($postProcessorsConfig['jpegoptim'])) {
            $container->services()
                ->get('.joli_media.post_processor.jpegoptim')
                ->arg('$binary', $postProcessorsConfig['jpegoptim']['binary'])
                ->arg('$options', $postProcessorsConfig['jpegoptim']['options'])
                ->arg('$processTimeout', $postProcessorsConfig['jpegoptim']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $postProcessorContainerService->call('add', ['jpegoptim', service('.joli_media.post_processor.jpegoptim')]);
        }

        if (isset($postProcessorsConfig['mozjpeg'])) {
            $container->services()
                ->get('.joli_media.post_processor.mozjpeg')
                ->arg('$binary', $postProcessorsConfig['mozjpeg']['binary'])
                ->arg('$options', $postProcessorsConfig['mozjpeg']['options'])
                ->arg('$processTimeout', $postProcessorsConfig['mozjpeg']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $postProcessorContainerService->call('add', ['mozjpeg', service('.joli_media.post_processor.mozjpeg')]);
        }

        if (isset($postProcessorsConfig['pngquant'])) {
            $container->services()
                ->get('.joli_media.post_processor.pngquant')
                ->arg('$binary', $postProcessorsConfig['pngquant']['binary'])
                ->arg('$options', $postProcessorsConfig['pngquant']['options'])
                ->arg('$processTimeout', $postProcessorsConfig['pngquant']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $postProcessorContainerService->call('add', ['pngquant', service('.joli_media.post_processor.pngquant')]);
        }

        if (isset($postProcessorsConfig['oxipng'])) {
            $container->services()
                ->get('.joli_media.post_processor.oxipng')
                ->arg('$binary', $postProcessorsConfig['oxipng']['binary'])
                ->arg('$options', $postProcessorsConfig['oxipng']['options'])
                ->arg('$processTimeout', $postProcessorsConfig['oxipng']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $postProcessorContainerService->call('add', ['oxipng', service('.joli_media.post_processor.oxipng')]);
        }
    }

    private function createPreProcessorServices(ContainerConfigurator $container, ContainerBuilder $builder, array $preProcessorsConfig): void
    {
        foreach (array_keys(self::PRE_PROCESSOR_PRIORITIES) as $preProcessorClass) {
            if (\array_key_exists($preProcessorClass, $preProcessorsConfig)) {
                if (!$this->imagineProcessorEnabled) {
                    throw new \LogicException(\sprintf('The %s requires the "imagine" processor to be enabled.', substr($preProcessorClass, strrpos($preProcessorClass, '\\') + 1)));
                }

                $container->services()
                    ->get($preProcessorClass)
                    ->arg('$imagine', service('.joli_media.imagine.imagine'))
                ;
            }
        }

        foreach ($preProcessorsConfig as $preProcessorClass => $preProcessorConfig) {
            $processTimeout = $preProcessorConfig['process_timeout'] ?? null;

            if ($builder->hasDefinition($preProcessorClass)) {
                $preProcessorService = $container->services()
                    ->get($preProcessorClass)
                    ->tag('joli_media.pre_processor', [
                        'name' => $preProcessorClass,
                        'priority' => self::PRE_PROCESSOR_PRIORITIES[$preProcessorClass] ?? 0,
                    ])
                ;

                if (null !== $processTimeout) {
                    $preProcessorService->arg('$processTimeout', $processTimeout);
                }
            } else {
                // pre-processors defined outside the bundle are not visible from the
                // extension, tag them through autoconfiguration instead
                $autoconfiguration = $builder->registerForAutoconfiguration($preProcessorClass)
                    ->addTag('joli_media.pre_processor', ['name' => $preProcessorClass])
                ;

                if (null !== $processTimeout) {
                    // the pre-processor class must declare a $processTimeout constructor argument
                    $autoconfiguration->setBindings(['$processTimeout' => $processTimeout]);
                }
            }
        }
    }

    private function createProcessorServices(ContainerConfigurator $container, array $processorsConfig, float $defaultProcessTimeout): void
    {
        $processorContainerService = $container->services()->get('joli_media.processor_container');

        if (isset($processorsConfig['cwebp']) && $processorsConfig['cwebp']['options']['enabled']) {
            $container->services()
                ->get('.joli_media.processor.cwebp')
                ->arg('$cwebpBinary', $processorsConfig['cwebp']['binary'])
                ->arg('$options', $processorsConfig['cwebp']['options'])
                ->arg('$identifyBinary', $processorsConfig['cwebp']['identify_binary'])
                ->arg('$processTimeout', $processorsConfig['cwebp']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $processorContainerService->call('add', ['cwebp', service('.joli_media.processor.cwebp')]);
        }

        if (isset($processorsConfig['gif2webp']) && $processorsConfig['gif2webp']['options']['enabled']) {
            $container->services()
                ->get('.joli_media.processor.gif2webp')
                ->arg('$gif2webpBinary', $processorsConfig['gif2webp']['binary'])
                ->arg('$options', $processorsConfig['gif2webp']['options'])
                ->arg('$processTimeout', $processorsConfig['gif2webp']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $processorContainerService->call('add', ['gif2webp', service('.joli_media.processor.gif2webp')]);
        }

        if (isset($processorsConfig['gifsicle']) && $processorsConfig['gifsicle']['options']['enabled']) {
            $container->services()
                ->get('.joli_media.processor.gifsicle')
                ->arg('$binary', $processorsConfig['gifsicle']['binary'])
                ->arg('$options', $processorsConfig['gifsicle']['options'])
                ->arg('$processTimeout', $processorsConfig['gifsicle']['process_timeout'] ?? $defaultProcessTimeout)
            ;

            $processorContainerService->call('add', ['gifsicle', service('.joli_media.processor.gifsicle')]);
        }

        if ($this->imagineProcessorEnabled) {
            $container->services()
                ->set('.joli_media.imagine.metadata_reader', ExifMetadataReader::class)
            ;

            $imagineDriverClass = match ($processorsConfig['imagine']['driver']) {
                'gd' => GdImagine::class,
                'gmagick' => GmagickImagine::class,
                default => ImagickImagine::class,
            };

            $container->services()
                ->set('.joli_media.imagine.imagine', $imagineDriverClass)
                ->call('setMetadataReader', [service('.joli_media.imagine.metadata_reader')])
            ;

            $container->services()
                ->set('.joli_media.processor.imagine', Imagine::class)
                ->args([
                    '$imagine' => service('.joli_media.imagine.imagine'),
                    '$options' => $processorsConfig['imagine']['options'],
                    '$logger' => service('logger')->ignoreOnInvalid(),
                    '$rasterizeSvg' => $this->svgRasterizationEnabled,
                    '$rsvgConvertBinary' => $this->usesRsvgConvert($processorsConfig) ? $processorsConfig['imagine']['rsvg_convert_binary'] : null,
                    '$processTimeout' => $processorsConfig['imagine']['process_timeout'] ?? $defaultProcessTimeout,
                ])
            ;
            $processorContainerService->call('add', ['imagine', service('.joli_media.processor.imagine')]);

            $container->services()
                ->set('joli_media.placeholder.thumbhash_encoder', ThumbHashEncoder::class)
                ->args([
                    '$imagine' => service('.joli_media.imagine.imagine'),
                ])
            ;
        }
    }

    private function createLibraryService(ContainerConfigurator $container, ContainerBuilder $builder, string $libraryName, array $libraryConfig): void
    {
        $libraryServiceId = '.joli_media.library.'.$libraryName;
        $originalStorageServiceId = $libraryServiceId.'.storage.original';
        $cacheStorageServiceId = $libraryServiceId.'.storage.cache';
        $mediaPropertyAccessorServiceId = $libraryServiceId.'.media_property_accessor';
        $mediaVariationPropertyAccessorServiceId = $libraryServiceId.'.media_variation_property_accessor';
        $container->services()
            ->set($mediaPropertyAccessorServiceId)
            ->parent('.joli_media.media_property_accessor.abstract')
            ->arg('$libraryName', $libraryName)
            ->arg('$filesystem', service($libraryConfig['original']['flysystem']))
        ;
        $container->services()
            ->set($mediaVariationPropertyAccessorServiceId)
            ->parent('.joli_media.media_variation_property_accessor.abstract')
            ->arg('$libraryName', $libraryName)
            ->arg('$filesystem', service($libraryConfig['cache']['flysystem']))
            ->arg('$strategy', service(sprintf('.joli_media.storage.strategy.%s', $libraryConfig['cache']['url_generator']['strategy'])))
        ;

        $container->services()
            ->set($originalStorageServiceId)
            ->parent('.joli_media.storage.original.abstract')
            ->arg('$filesystem', service($libraryConfig['original']['flysystem']))
            ->arg('$strategy', service(sprintf('.joli_media.storage.strategy.%s', $libraryConfig['original']['url_generator']['strategy'])))
            ->arg('$urlPath', $libraryConfig['original']['url_generator']['path'])
            ->arg('$enableServeUsingPhp', $libraryConfig['original']['enable_serve_using_php'])
            ->arg('$trashPath', $libraryConfig['original']['trash_path'])
            ->arg('$mediaPropertyAccessor', service($mediaPropertyAccessorServiceId))
        ;
        $container->services()
            ->set($cacheStorageServiceId)
            ->parent('.joli_media.storage.cache.abstract')
            ->arg('$filesystem', service($libraryConfig['cache']['flysystem']))
            ->arg('$strategy', service(sprintf('.joli_media.storage.strategy.%s', $libraryConfig['cache']['url_generator']['strategy'])))
            ->arg('$urlPath', $libraryConfig['cache']['url_generator']['path'])
            ->arg('$mustStoreWhenGeneratingUrl', $libraryConfig['cache']['must_store_when_generating_url'])
            ->arg('$mediaVariationPropertyAccessor', service($mediaVariationPropertyAccessorServiceId))
            ->arg('$mustStoreWhenCreatingMedia', $libraryConfig['cache']['must_store_when_creating_media'])
            ->arg('$mustGenerateAsynchronously', $libraryConfig['cache']['generate_asynchronously'])
        ;

        // variations
        $variationContainerServiceId = '.joli_media.variation_container.'.$libraryName;
        $container->services()
            ->set($variationContainerServiceId)
            ->parent('.joli_media.variation_container.abstract')
            ->args([
                '$storage' => service($cacheStorageServiceId),
                '$variations' => new ServiceLocatorArgument(new TaggedIteratorArgument(sprintf('joli_media.%s.variation', $libraryName), indexAttribute: 'name', needsIndexes: true)),
            ]);

        foreach ($libraryConfig['variations'] as $variationName => $variationConfig) {
            $ownFormat = isset($variationConfig['format']) ? Format::fromName($variationConfig['format']) : null;
            $autoFormats = array_values(array_filter(
                $variationConfig['auto_formats'] ?? $libraryConfig['auto_formats'],
                fn (string $format): bool => Format::fromName($format) !== $ownFormat,
            ));
            $pixelRatios = count($variationConfig['pixel_ratios']) > 0 ? $variationConfig['pixel_ratios'] : (count($libraryConfig['pixel_ratios']) > 0 ? $libraryConfig['pixel_ratios'] : [1]);

            $ratioVariationServiceIds = [];
            $ratioAlternativeServiceIds = array_fill_keys($autoFormats, []);

            foreach ($pixelRatios as $pixelRatio) {
                $ratioVariationName = $variationName;
                $ratioVariationConfig = $variationConfig;

                if (1.0 !== (float) $pixelRatio) {
                    $ratioVariationName .= '@'.$pixelRatio.'x';
                }

                $ratioVariationConfig['pixel_ratio'] = $pixelRatio;
                $variationServiceId = $this->createVariationService($container, $builder, $libraryName, $libraryConfig, $ratioVariationName, $ratioVariationConfig);
                $ratioVariationServiceIds[] = $variationServiceId;

                foreach ($autoFormats as $format) {
                    $ratioVariationConfig['format'] = $format;
                    $alternativeVariationServiceId = $this->createVariationService($container, $builder, $libraryName, $libraryConfig, $ratioVariationName.'.'.$format, $ratioVariationConfig);
                    $ratioAlternativeServiceIds[$format][] = $alternativeVariationServiceId;
                    $container->services()
                        ->get($variationServiceId)
                        ->call('addAlternativeVariation', [service($alternativeVariationServiceId)])
                    ;
                }
            }

            // link the variations of the different pixel ratios together
            if (count($ratioVariationServiceIds) > 1) {
                foreach ([$ratioVariationServiceIds, ...array_values($ratioAlternativeServiceIds)] as $siblingServiceIds) {
                    foreach ($siblingServiceIds as $siblingServiceId) {
                        $container->services()
                            ->get($siblingServiceId)
                            ->call('setPixelRatioVariations', array_map(service(...), $siblingServiceIds))
                        ;
                    }
                }
            }
        }

        $placeholder = 'none' === $libraryConfig['placeholder'] ? null : $libraryConfig['placeholder'];

        if (null !== $placeholder) {
            if (!$this->imagineProcessorEnabled) {
                throw new \LogicException(\sprintf('The "%s" placeholder of the "%s" library requires the "imagine" processor to be enabled.', $placeholder, $libraryName));
            }

            if (!ThumbHashEncoder::isAvailable()) {
                throw new \LogicException(\sprintf('The "%s" placeholder of the "%s" library requires the "srwiez/thumbhash" package, run "composer require srwiez/thumbhash".', $placeholder, $libraryName));
            }
        }

        $container->services()
            ->set($libraryServiceId)
            ->parent('.joli_media.library.abstract')
            ->args([
                '$name' => $libraryName,
                '$originalStorage' => service($originalStorageServiceId),
                '$cacheStorage' => service($cacheStorageServiceId),
                '$variationContainer' => service($variationContainerServiceId),
                '$placeholder' => $placeholder,
            ])
            ->tag('joli_media.library', ['name' => $libraryName])
        ;
    }

    private function createTransformerService(ContainerConfigurator $container, string $libraryName, string $variationName, string $transformerName, array $transformerConfig): string
    {
        $transformerType = $transformerConfig['type'] ?? $transformerName;
        $transformerServiceId = sprintf(
            '.joli_media.variation.%s.%s.transformer.%s',
            $libraryName,
            $variationName,
            $transformerName
        );

        $normalizeDimension = fn (string $option): int|string => $this->normalizeTransformerDimension(
            $transformerConfig[$option] ?? null,
            $option,
            $transformerName,
            $variationName,
            $libraryName,
        );
        $normalizePosition = fn (string $option): int|string|null => $this->normalizeTransformerPosition(
            $transformerConfig[$option] ?? null,
            $option,
            $transformerName,
            $variationName,
            $libraryName,
        );

        if ('crop' === $transformerType) {
            $container->services()
                ->set($transformerServiceId)
                ->parent('.joli_media.transformer.crop.abstract')
                ->private()
                ->args([
                    '$startX' => $normalizePosition('start_x'),
                    '$startY' => $normalizePosition('start_y'),
                    '$height' => $normalizeDimension('height'),
                    '$width' => $normalizeDimension('width'),
                ]);
        } elseif ('expand' === $transformerType) {
            if (!$this->imagineProcessorEnabled) {
                throw new \LogicException('The "expand" transformer requires the "imagine" processor to be enabled.');
            }

            $container->services()
                ->set($transformerServiceId)
                ->parent('.joli_media.transformer.expand.abstract')
                ->private()
                ->args([
                    '$imagineProcessor' => service('.joli_media.processor.imagine'),
                    '$width' => $normalizeDimension('width'),
                    '$height' => $normalizeDimension('height'),
                    '$positionX' => $normalizePosition('position_x'),
                    '$positionY' => $normalizePosition('position_y'),
                    '$backgroundColor' => $transformerConfig['background_color'] ?? null,
                    '$logger' => service('logger')->ignoreOnInvalid(),
                ]);
        } elseif ('heighten' === $transformerType) {
            $container->services()
                ->set($transformerServiceId)
                ->parent('.joli_media.transformer.heighten.abstract')
                ->private()
                ->args([
                    '$height' => $normalizeDimension('height'),
                    '$allowDownscale' => $transformerConfig['allow_downscale']
                ]);
        } elseif ('resize' === $transformerType) {
            $mode = $transformerConfig['mode'] ?? Mode::exact->value;

            $container->services()
                ->set($transformerServiceId)
                ->parent('.joli_media.transformer.resize.abstract')
                ->private()
                ->args([
                    '$width' => $normalizeDimension('width'),
                    '$height' => $normalizeDimension('height'),
                    '$mode' => Mode::from($mode),
                    '$allowUpscale' => $transformerConfig['allow_upscale'],
                    '$allowDownscale' => $transformerConfig['allow_downscale'],
                ]);
        } elseif ('thumbnail' === $transformerType) {
            $container->services()
                ->set($transformerServiceId)
                ->parent('.joli_media.transformer.thumbnail.abstract')
                ->private()
                ->args([
                    '$width' => $normalizeDimension('width'),
                    '$height' => $normalizeDimension('height'),
                    '$allowUpscale' => $transformerConfig['allow_upscale'],
                    '$cropPosition' => $transformerConfig['crop_position'] ?? null,
                ]);
        } elseif ('widen' === $transformerType) {
            $container->services()
                ->set($transformerServiceId)
                ->parent('.joli_media.transformer.widen.abstract')
                ->private()
                ->args([
                    '$width' => $normalizeDimension('width'),
                    '$allowDownscale' => $transformerConfig['allow_downscale']
                ]);
        } else {
            throw new \InvalidArgumentException(sprintf(
                'The transformer "%s" does not exist (referenced in the variation "%s" of the library "%s").',
                $transformerType,
                $variationName,
                $libraryName,
            ));
        }

        return $transformerServiceId;
    }

    private function normalizeTransformerDimension(mixed $value, string $option, string $transformerName, string $variationName, string $libraryName): int|string
    {
        if (\is_string($value) && 1 === preg_match('/^\d+%$/', $value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        throw new \InvalidArgumentException(sprintf(
            'Invalid value %s for the option "%s" of the transformer "%s" (variation "%s" of the library "%s"). Expected a positive number or a percentage value such as "50%%".',
            json_encode($value),
            $option,
            $transformerName,
            $variationName,
            $libraryName,
        ));
    }

    private function normalizeTransformerPosition(mixed $value, string $option, string $transformerName, string $variationName, string $libraryName): int|string|null
    {
        if (null === $value) {
            return null;
        }

        if (\is_string($value) && (\in_array($value, ['start', 'center', 'end'], true) || 1 === preg_match('/^\d+%$/', $value))) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value;
        }

        throw new \InvalidArgumentException(sprintf(
            'Invalid value %s for the option "%s" of the transformer "%s" (variation "%s" of the library "%s"). Expected a number, a percentage value such as "50%%", "start", "center" or "end".',
            json_encode($value),
            $option,
            $transformerName,
            $variationName,
            $libraryName,
        ));
    }

    private function createVariationService(ContainerConfigurator $container, ContainerBuilder $builder, string $libraryName, array $libraryConfig, string $variationName, array $variationConfig): string
    {
        $variationServiceId = sprintf(
            '.joli_media.variation.%s.%s',
            $libraryName,
            $variationName
        );
        $variationServiceTag = sprintf('joli_media.%s.variation', $libraryName);
        $preProcessServiceTag = sprintf(
            'joli_media.%s.%s.pre_processor',
            $libraryName,
            $variationName
        );

        $rasterizeSvg = $variationConfig['rasterize_svg'] ?? $libraryConfig['rasterize_svg'];
        $this->svgRasterizationEnabled = $this->svgRasterizationEnabled || $rasterizeSvg;

        $transformerIds = [];

        foreach ($variationConfig['transformers'] as $transformerName => $transformerConfig) {
            $transformerIds[] = $this->createTransformerService($container, $libraryName, $variationName, $transformerName, $transformerConfig);
        }

        $transformerChainServiceId = $variationServiceId.'.transformer_chain';
        $container->services()->set($transformerChainServiceId)
            ->parent('.joli_media.transformer.transformer_chain.abstract')
            ->private()
            ->arg('$transformers', array_map(service(...), $transformerIds))
        ;

        $voterServiceIds = [];

        if (isset($variationConfig['voters'])) {
            foreach ($variationConfig['voters'] as $key => $voterConfig) {
                $voterServiceId = $variationServiceId . '.voter.' . $key;
                $this->createVoterService($container, $voterServiceId, $voterConfig);
                $voterServiceIds[] = $voterServiceId;
            }
        }

        foreach ($variationConfig['pre_processors'] as $preProcessorServiceId) {
            $builder->registerForAutoconfiguration($preProcessorServiceId)
                ->addTag($preProcessServiceTag)
            ;
        }

        $slugger = new AsciiSlugger();
        $container->services()->set($variationServiceId)
            ->parent('.joli_media.variation.abstract')
            ->private()
            ->args([
                '$name' => $slugger->slug($variationName)->lower()->toString(),
                '$format' => isset($variationConfig['format']) ? Format::fromName($variationConfig['format']) : null,
                '$transformerChain' => service($transformerChainServiceId),
                '$globalPreProcessors' => new ServiceLocatorArgument(new TaggedIteratorArgument('joli_media.pre_processor', indexAttribute: 'name', needsIndexes: true)),
                '$preProcessors' => new ServiceLocatorArgument(new TaggedIteratorArgument($preProcessServiceTag, indexAttribute: 'name', needsIndexes: true)),
                '$processorsConfiguration' => array_replace_recursive($libraryConfig['processors'] ?? [], $variationConfig['processors'] ?? []),
                '$postProcessorsConfiguration' => array_replace_recursive($libraryConfig['post_processors'] ?? [], $variationConfig['post_processors'] ?? []),
                '$voters' => array_map(service(...), $voterServiceIds),
                '$multiplier' => $variationConfig['pixel_ratio'],
                '$mustStoreWhenGeneratingUrl' => $variationConfig['must_store_when_generating_url'] ?? null,
                '$rasterizeSvg' => $rasterizeSvg,
                '$useRasterizers' => $variationConfig['use_rasterizers'] ?? $libraryConfig['use_rasterizers'],
                '$mustStoreWhenCreatingMedia' => $variationConfig['must_store_when_creating_media'] ?? null,
                '$mustGenerateAsynchronously' => $variationConfig['generate_asynchronously'] ?? null,
            ])
            ->tag($variationServiceTag, ['name' => $slugger->slug($variationName)->lower()->toString()])
        ;

        return $variationServiceId;
    }

    private function createVoterService(ContainerConfigurator $container, string $voterServiceId, array $voterConfig): void
    {
        if ('allOf' === $voterConfig['type']) {
            $subVoterServiceIds = [];
            foreach ($voterConfig['voters'] as $key => $voter) {
                $subVoterServiceId = $voterServiceId.'.voter.'.$key;
                $this->createVoterService($container, $subVoterServiceId, $voter);
                $subVoterServiceIds[] = $subVoterServiceId;
            }

            $container->services()->set($voterServiceId)
                ->parent('.joli_media.variation_voter.all_of.abstract')
                ->private()
                ->args([
                    '$voters' => array_map(service(...), $subVoterServiceIds),
                ])
            ;
        } elseif ('filesize' === $voterConfig['type']) {
            if (!isset($voterConfig['max']) && !isset($voterConfig['min'])) {
                throw new \InvalidArgumentException('The "max" or "min" keys is required for the "filesize" voter.');
            }

            $container->services()->set($voterServiceId)
                ->parent('.joli_media.variation_voter.filesize.abstract')
                ->private()
                ->args([
                    '$maxSize' => $voterConfig['max'],
                    '$minSize' => $voterConfig['min'],
                ])
            ;
        } elseif ('folder' === $voterConfig['type']) {
            if (!isset($voterConfig['path'])) {
                throw new \InvalidArgumentException('The "path" key is required for the "folder" voter.');
            }

            $container->services()->set($voterServiceId)
                ->parent('.joli_media.variation_voter.folder.abstract')
                ->private()
                ->args([
                    '$folder' => $voterConfig['path'],
                ])
            ;
        } elseif ('format' === $voterConfig['type']) {
            if (!isset($voterConfig['format'])) {
                throw new \InvalidArgumentException('The "format" key is required for the "format" voter.');
            }

            $container->services()->set($voterServiceId)
                ->parent('.joli_media.variation_voter.format.abstract')
                ->private()
                ->args([
                    '$format' => $voterConfig['format'],
                ])
            ;
        } elseif ('mimeType' === $voterConfig['type']) {
            if (!isset($voterConfig['mime_type'])) {
                throw new \InvalidArgumentException('The "mime_type" key is required for the "mimeType" voter.');
            }

            $container->services()->set($voterServiceId)
                ->parent('.joli_media.variation_voter.mime_type.abstract')
                ->private()
                ->args([
                    '$mimeType' => $voterConfig['mime_type'],
                ])
            ;
        } elseif ('oneOf' === $voterConfig['type']) {
            $subVoterServiceIds = [];
            foreach ($voterConfig['voters'] as $key => $voter) {
                $subVoterServiceId = $voterServiceId.'.voter.'.$key;
                $this->createVoterService($container, $subVoterServiceId, $voter);
                $subVoterServiceIds[] = $subVoterServiceId;
            }

            $container->services()->set($voterServiceId)
                ->parent('.joli_media.variation_voter.one_of.abstract')
                ->private()
                ->args([
                    '$voters' => array_map(service(...), $subVoterServiceIds),
                ])
            ;
        } else {
            throw new \InvalidArgumentException(sprintf('The voter type "%s" is not supported.', $voterConfig['type']));
        }
    }
}
