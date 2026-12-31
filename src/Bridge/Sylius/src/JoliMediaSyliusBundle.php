<?php

declare(strict_types=1);

namespace JoliCode\MediaBundle\Bridge\Sylius;

use JoliCode\MediaBundle\Bridge\Sylius\DependencyInjection\Compiler\ShadcnThemePass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class JoliMediaSyliusBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('pagination')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('per_page')
                            ->defaultValue([10, 25, 50])
                            ->scalarPrototype()->end()
                            ->info('Number of media items to display per page.')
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
                            ->info('If true, shows whether a variation is already stored in the media library or not.')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ShadcnThemePass(
            $this->getPath() . '/templates',
            $this->getPath() . '/themes/shadcn',
        ));
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $bundles = $builder->getParameter('kernel.bundles');

        if (!isset($bundles['JoliMediaBundle'])) {
            throw new \RuntimeException('The "JoliMediaBundle" bundle needs to be registered in order to use JoliMediaSyliusBundle.');
        }

        if (!isset($bundles['SyliusBootstrapAdminUiBundle']) && !isset($bundles['SyliusShadcnAdminUiBundle']) && !isset($bundles['SyliusAdminBundle'])) {
            throw new \RuntimeException('The "SyliusBootstrapAdminUiBundle", the "SyliusShadcnAdminUiBundle" or the "SyliusAdminBundle" bundle needs to be registered in order to use JoliMediaSyliusBundle.');
        }

        $container->import('../config/services.php');

        $container->services()
            ->get('joli_media_sylius_admin.config')
            ->arg('$visibility', $config['visibility'])
            ->arg('$acceptedFiles', $config['upload']['accepted_files'])
            ->arg('$acceptedExtensions', $config['upload']['accepted_extensions'])
            ->arg('$maxFiles', $config['upload']['max_files'])
            ->arg('$maxFileSize', $config['upload']['max_file_size'])
            ->arg('$paginationSizes', $config['pagination']['per_page'])
        ;
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $joliMediaConfig = $builder->getExtensionConfig('joli_media');

        if (isset($joliMediaConfig[0]['default_library'])) {
            $joliMediaDefaultLibrary = $joliMediaConfig[0]['default_library'];
        } elseif (isset($joliMediaConfig[0]['libraries']) && \count($joliMediaConfig[0]['libraries']) > 0) {
            $joliMediaDefaultLibrary = array_key_first($joliMediaConfig[0]['libraries']);
        } else {
            throw new \RuntimeException('It is required to define a library in the JoliMediaBundle configuration before using the JoliMediaSyliusBundle.');
        }

        $builder->prependExtensionConfig('twig', [
            'form_themes' => [
                '@JoliMediaSylius/admin/form/form_theme.html.twig',
            ],
        ]);

        // Twig anonymous components
        if ($builder->hasExtension('sylius_ui')) {
            $builder->prependExtensionConfig('sylius_ui', [
                'twig_ux' => [
                    'anonymous_component_template_prefixes' => [
                        'joli_media_sylius' => '@JoliMediaSylius/components/',
                    ],
                ],
            ]);
        }

        $builder->prependExtensionConfig('joli_media', [
            'libraries' => [
                $joliMediaDefaultLibrary => [
                    'variations' => [
                        'joli_media_sylius_admin' => [
                            'auto_formats' => [],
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
                        'joli_media_sylius_admin_large' => [
                            'auto_formats' => [],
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
                        'joli_media_sylius_admin_small' => [
                            'auto_formats' => [],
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

        $builder->prependExtensionConfig('sylius_twig_hooks', [
            'enable_autoprefixing' => true,
            'hook_name_section_separator' => '#',
        ]);

        $builder->prependExtensionConfig('framework', [
            'assets' => [
                'packages' => [
                    'joli_media_sylius_admin' => [
                        'base_path' => '/bundles/JoliMediaSylius',
                    ],
                ],
            ],
        ]);

        if ($builder->hasExtension('sylius_admin')) {
            $builder->prependExtensionConfig('joli_media', [
                'libraries' => [
                    $joliMediaDefaultLibrary => [
                        'variations' => [
                            'sylius_admin_avatar' => [
                                'format' => 'webp',
                                'transformers' => [
                                    'thumbnail' => [
                                        'width' => 200,
                                        'height' => 200,
                                    ],
                                ],
                            ],
                            'sylius_admin_product_thumbnail' => [
                                'format' => 'webp',
                                'transformers' => [
                                    'thumbnail' => [
                                        'width' => 200,
                                        'height' => 200,
                                    ],
                                ],
                            ],
                            'sylius_admin_product_large_thumbnail' => [
                                'format' => 'webp',
                                'transformers' => [
                                    'thumbnail' => [
                                        'width' => 600,
                                        'height' => 800,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);
        }

        if ($builder->hasExtension('sylius_shop')) {
            $builder->prependExtensionConfig('joli_media', [
                'libraries' => [
                    $joliMediaDefaultLibrary => [
                        'variations' => [
                            'sylius_shop_product_small_thumbnail' => [
                                'format' => 'webp',
                                'transformers' => [
                                    'thumbnail' => [
                                        'width' => 300,
                                        'height' => 400,
                                    ],
                                ],
                            ],
                            'sylius_shop_product_thumbnail' => [
                                'format' => 'webp',
                                'transformers' => [
                                    'thumbnail' => [
                                        'width' => 600,
                                        'height' => 800,
                                    ],
                                ],
                            ],
                            'sylius_shop_product_large_thumbnail' => [
                                'format' => 'webp',
                                'transformers' => [
                                    'thumbnail' => [
                                        'width' => 1200,
                                        'height' => 1600,
                                    ],
                                ],
                            ],
                            'sylius_shop_taxon_thumbnail' => [
                                'format' => 'webp',
                                'transformers' => [
                                    'thumbnail' => [
                                        'width' => 1200,
                                        'height' => 300,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]);
        }
    }
}
