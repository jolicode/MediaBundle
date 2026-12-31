<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->import('@SyliusShadcnAdminUiBundle/config/app.php');

    $container->extension('sylius_twig_hooks', [
        'hooks' => [
            'sylius_admin.base#javascripts' => [
                // requires an importmap, which the test application does not have
                'javascripts' => [
                    'enabled' => false,
                ],
            ],
        ],
    ]);
};
