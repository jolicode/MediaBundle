<?php

namespace JoliCode\MediaBundle\Bridge\EasyAdmin;

use EasyCorp\Bundle\EasyAdminBundle\Factory\FieldFactory;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Field\MediaChoiceField;
use JoliCode\MediaBundle\Doctrine\Types;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class JoliMediaEasyAdminBundle extends AbstractBundle
{
    public function boot(): void
    {
        $reflection = new \ReflectionClass(FieldFactory::class);;
        $doctrineTypes = array_merge($reflection->getStaticPropertyValue('doctrineTypeToFieldFqcn'), [
            Types::MEDIA => MediaChoiceField::class,
            Types::MEDIA_LONG => MediaChoiceField::class,
        ]);
        $reflection->setStaticPropertyValue('doctrineTypeToFieldFqcn', $doctrineTypes);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('path_prefix')
                    ->defaultValue('media')
                    ->info('Path of the media library, appended to the path of the EasyAdmin dashboard (e.g. "media" makes it available at /admin/media/explore).')
                    ->beforeNormalization()
                        ->ifString()
                        ->then(static fn (string $value): string => trim($value, '/'))
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (mixed $value): bool => !\is_string($value) || '' === $value)
                        ->thenInvalid('The "joli_media_easy_admin.path_prefix" option must be a non-empty string.')
                    ->end()
                ->end()
                ->arrayNode('pagination')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('per_page')
                            ->defaultValue(20)
                            ->info('Number of media items to display per page.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('text_editor')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('variation')
                            ->defaultNull()
                            ->info('Name of the variation to insert when a media is picked from a TextEditorField. Leave empty to insert the original media.')
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => null !== $value && (!\is_string($value) || '' === $value))
                                ->thenInvalid('The "joli_media_easy_admin.text_editor.variation" option must be a non-empty string or null.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('upload')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_files')
                            ->defaultValue(null)
                            ->info('Maximum number of files that can be uploaded at once.')
                        ->end()
                        ->integerNode('max_file_size')
                            ->defaultValue(20)
                            ->info('Maximum file size for uploads, in Megabytes.')
                        ->end()
                        ->arrayNode('accepted_files')
                            ->defaultValue([])
                            ->scalarPrototype()->end()
                            ->info('List of accepted file mime types, e.g. image/png, image/*. Leave empty to allow any file type.')
                        ->end()
                        ->arrayNode('accepted_extensions')
                            ->defaultValue([])
                            ->scalarPrototype()->end()
                            ->info('List of the extensions a file may have when it is uploaded or renamed, e.g. png, jpg. Leave empty to allow any extension.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('visibility')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('show_markdown_code')
                            ->defaultFalse()
                            ->info('If true, shows the media Markdown code on the media show page.')
                        ->end()
                        ->booleanNode('show_html_code')
                            ->defaultFalse()
                            ->info('If true, shows the media HTML code on the media show page.')
                        ->end()
                        ->booleanNode('show_variations_action_regenerate')
                            ->defaultFalse()
                            ->info('If true, shows the action to regenerate variations on the media show page.')
                        ->end()
                        ->booleanNode('show_variations_list')
                            ->defaultTrue()
                            ->info('If true, shows the list of variations in a dedicated tab on the media show page.')
                        ->end()
                        ->booleanNode('show_variations_list_admin_variations')
                            ->defaultFalse()
                            ->info('If true, shows the variations defined in by the admin bridge in the variations list tab.')
                        ->end()
                        ->booleanNode('show_variations_stored')
                            ->defaultFalse()
                            ->info('If true, shows wether a variation is already stored in the media library or not.')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $bundles = $builder->getParameter('kernel.bundles');

        if (!isset($bundles['JoliMediaBundle'])) {
            throw new \RuntimeException('The bundle "JoliMediaBundle" needs to be registered in order to use JoliMediaEasyAdminBundle.');
        }

        if (!isset($bundles['EasyAdminBundle'])) {
            throw new \RuntimeException('The bundle "EasyAdminBundle" needs to be registered in order to use JoliMediaEasyAdminBundle.');
        }

        $container->import('../config/services.php');

        $container->services()
            ->get('joli_media_easy_admin.config')
            ->arg('$visibility', $config['visibility'])
            ->arg('$acceptedFiles', $config['upload']['accepted_files'])
            ->arg('$acceptedExtensions', $config['upload']['accepted_extensions'])
            ->arg('$maxFiles', $config['upload']['max_files'])
            ->arg('$maxFileSize', $config['upload']['max_file_size'])
            ->arg('$paginationSize', $config['pagination']['per_page'])
            ->arg('$textEditorVariation', $config['text_editor']['variation'])
        ;

        $container->services()
            ->get('joli_media_easy_admin.route_loader')
            ->arg('$pathPrefix', $config['path_prefix'])
        ;
    }

    public function prependExtension(ContainerConfigurator $containerConfigurator, ContainerBuilder $containerBuilder): void
    {
        $joliMediaConfig = $containerBuilder->getExtensionConfig('joli_media');

        $containerBuilder->prependExtensionConfig('twig', [
            'form_themes' => [
                '@JoliMediaEasyAdmin/form/form_theme.html.twig',
            ],
        ]);

        if (isset($joliMediaConfig[0]['default_library'])) {
            $joliMediaDefaultLibrary = $joliMediaConfig[0]['default_library'];
        } elseif (isset($joliMediaConfig[0]['libraries']) && \count($joliMediaConfig[0]['libraries']) > 0) {
            $joliMediaDefaultLibrary = array_key_first($joliMediaConfig[0]['libraries']);
        } else {
            throw new \RuntimeException('It is required to define a library in the JoliMediaBundle configuration before using the JoliMediaEasyAdminBundle.');
        }

        $containerBuilder->prependExtensionConfig('joli_media', [
            'libraries' => [
                $joliMediaDefaultLibrary => [
                    'variations' => [
                        'joli_media_easy_admin' => [
                            'auto_formats' => [],
                            'use_rasterizers' => true,
                            'pixel_ratios' => [1],
                            'transformers' => [
                                'resize' => [
                                    'width' => 180,
                                    'height' => 109,
                                    'mode' => 'inside',
                                    'allow_upscale' => false,
                                ],
                            ],
                        ],
                        'joli_media_easy_admin_large' => [
                            'auto_formats' => [],
                            'use_rasterizers' => true,
                            'pixel_ratios' => [1],
                            'transformers' => [
                                'resize' => [
                                    'width' => 800,
                                    'height' => 600,
                                    'mode' => 'inside',
                                    'allow_upscale' => false,
                                ],
                            ],
                        ],
                        'joli_media_easy_admin_small' => [
                            'auto_formats' => [],
                            'use_rasterizers' => true,
                            'pixel_ratios' => [1],
                            'transformers' => [
                                'thumbnail' => [
                                    'width' => 20,
                                    'height' => 24,
                                    'allow_upscale' => true,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
    }
}
