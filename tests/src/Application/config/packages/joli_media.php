<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('joli_media', [
        'processors' => [
            'imagine' => [
                'options' => [
                    'jpeg_quality' => 80,
                    'png_quality' => 80,
                    'quality' => 80,
                ],
            ],
        ],
        'post_processors' => [],
        'rasterizers' => [
            'video' => true,
        ],
        'message_bus' => 'messenger.default_bus',
        'libraries' => [
            'default' => [
                'original' => [
                    'flysystem' => 'default.original.storage',
                    'url_generator' => [
                        'path' => '/media/original/',
                    ],
                ],
                'cache' => [
                    'flysystem' => 'default.cache.storage',
                    'must_store_when_generating_url' => false,
                    'url_generator' => [
                        'path' => '/media/cache/',
                    ],
                ],
                'auto_formats' => ['webp'],
                'variations' => [
                    'variation-standard' => [
                        'transformers' => [
                            'resize' => [
                                'width' => 180,
                                'height' => 109,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                    'variation-large' => [
                        'transformers' => [
                            'resize' => [
                                'width' => 800,
                                'height' => 600,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                    'variation-extra-large' => [
                        'transformers' => [
                            'resize' => [
                                'mode' => 'exact',
                                'width' => 1800,
                                'height' => 1200,
                            ],
                        ],
                    ],
                    'variation-retina' => [
                        'pixel_ratios' => [1, 2],
                        'transformers' => [
                            'resize' => [
                                'width' => 100,
                                'height' => 100,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                    'variation-modern' => [
                        'auto_formats' => ['avif', 'webp'],
                        'transformers' => [
                            'resize' => [
                                'width' => 180,
                                'height' => 109,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                    'variation-expanded' => [
                        'transformers' => [
                            'expand' => [
                                'width' => 400,
                                'height' => 400,
                                'background_color' => '#ffffff',
                            ],
                        ],
                    ],
                    // overrides the library-level "must_store_when_generating_url" setting
                    'variation-auto-stored' => [
                        'must_store_when_generating_url' => true,
                        'transformers' => [
                            'resize' => [
                                'width' => 180,
                                'height' => 109,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                ],
            ],

            // This storage is used to test the "must_store_when_generating_url" feature
            'auto_generate' => [
                'original' => [
                    'flysystem' => 'auto_generate.original.storage',
                    'url_generator' => [
                        'path' => '/media-auto-generate/original/',
                    ],
                ],
                'cache' => [
                    'flysystem' => 'auto_generate.cache.storage',
                    'must_store_when_generating_url' => true,
                    'url_generator' => [
                        'path' => '/media-auto-generate/cache/',
                    ],
                ],
                'auto_formats' => ['webp'],
                'placeholder' => 'average_color',
                'variations' => [
                    'variation-standard' => [
                        'transformers' => [
                            'resize' => [
                                'width' => 180,
                                'height' => 109,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                    'variation-large' => [
                        'transformers' => [
                            'resize' => [
                                'width' => 800,
                                'height' => 600,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                    // overrides the library-level "must_store_when_generating_url" setting
                    'variation-never-stored' => [
                        'must_store_when_generating_url' => false,
                        'transformers' => [
                            'resize' => [
                                'width' => 180,
                                'height' => 109,
                                'mode' => 'inside',
                                'allow_upscale' => false,
                            ],
                        ],
                    ],
                ],
            ],

            // This storage is used to test the "must_store_when_creating_media" feature
            'store_on_create' => [
                'original' => [
                    'flysystem' => 'store_on_create.original.storage',
                    'url_generator' => [
                        'path' => '/media-store-on-create/original/',
                    ],
                ],
                'cache' => [
                    'flysystem' => 'store_on_create.cache.storage',
                    'must_store_when_creating_media' => true,
                    'url_generator' => [
                        'path' => '/media-store-on-create/cache/',
                    ],
                ],
                'variations' => [
                    // its clones inherit the library-level setting
                    'variation-stored' => [
                        'enable_auto_webp' => true,
                        'pixel_ratios' => [1, 2],
                    ],
                    // overrides the library-level "must_store_when_creating_media" setting
                    'variation-not-stored' => [
                        'must_store_when_creating_media' => false,
                        'enable_auto_webp' => true,
                        'pixel_ratios' => [1, 2],
                    ],
                ],
            ],

            // This storage is used to test the "generate_asynchronously" feature
            'async_generation' => [
                'original' => [
                    'flysystem' => 'async_generation.original.storage',
                    'url_generator' => [
                        'path' => '/media-async-generation/original/',
                    ],
                ],
                'cache' => [
                    'flysystem' => 'async_generation.cache.storage',
                    'generate_asynchronously' => true,
                    'url_generator' => [
                        'path' => '/media-async-generation/cache/',
                    ],
                ],
                'variations' => [
                    // its clones inherit the library-level setting
                    'variation-deferred' => [
                        'pixel_ratios' => [1, 2],
                    ],
                    // overrides the library-level "generate_asynchronously" setting
                    'variation-immediate' => [
                        'generate_asynchronously' => false,
                    ],
                ],
            ],
        ],
    ]);
};
