<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use EasyCorp\Bundle\EasyAdminBundle\Provider\AdminContextProvider;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminRouteGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminRouteLoader;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Asset\AssetRegistrar;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Asset\Package;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Config\Config;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Controller\MediaAdminController;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Form\Type\MediaChoiceType;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Paginator\MediaPaginator;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Router\MediaAdminRouter;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Routing\MediaAdminRouteLoader;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Twig\JoliMediaEasyAdminExtension;
use JoliCode\MediaBundle\Bridge\Form\DataTransformer\MediaTransformer;
use JoliCode\MediaBundle\Bridge\Security\Voter\MediaVoter;
use JoliCode\MediaBundle\Bridge\Twig\JoliMediaAdminExtension;

return static function (ContainerConfigurator $container): void {
    $container->services()

        // assets
        ->set('joli_media_easy_admin.asset.package', Package::class)
        ->args([
            '$requestStack' => service('request_stack'),
        ])
        ->tag('assets.package', ['package' => Package::NAME])
        ->set('joli_media_easy_admin.asset.registrar', AssetRegistrar::class)

        // config
        ->set('joli_media_easy_admin.config', Config::class)
        ->args([
            '$visibility' => param('joli_media_easy_admin.visibility'),
            '$acceptedFiles' => param('joli_media_easy_admin.upload.accepted_files'),
            '$acceptedExtensions' => param('joli_media_easy_admin.upload.accepted_extensions'),
            '$maxFiles' => param('joli_media_easy_admin.upload.max_files'),
            '$maxFileSize' => param('joli_media_easy_admin.upload.max_file_size'),
            '$translator' => service('translator')->ignoreOnInvalid(),
        ])

        // routing
        ->set('joli_media_easy_admin.route_loader', MediaAdminRouteLoader::class)
        ->decorate(AdminRouteLoader::class)
        ->args([
            '$decorated' => service('joli_media_easy_admin.route_loader.inner'),
            '$pathPrefix' => 'media',
        ])

        // router
        ->set('joli_media_easy_admin.router', MediaAdminRouter::class)
        ->args([
            '$adminUrlGenerator' => service(AdminUrlGenerator::class),
            '$adminRouteGenerator' => service(AdminRouteGenerator::class),
            // the concrete classes are referenced because EasyAdmin 4.x does not alias
            // their interfaces
            '$adminContextProvider' => service(AdminContextProvider::class),
        ])
        ->alias(MediaAdminRouter::class, 'joli_media_easy_admin.router')

        // paginator
        ->set('joli_media_easy_admin.paginator', MediaPaginator::class)
        ->args([
            '$mediaAdminRouter' => service('joli_media_easy_admin.router'),
        ])

        // controller
        ->set('joli_media_easy_admin.controller.admin', MediaAdminController::class)
        ->args([
            '$libraries' => service('joli_media.library_container'),
            '$config' => service('joli_media_easy_admin.config'),
            '$resolver' => service('joli_media.resolver'),
            '$converter' => service('joli_media.converter'),
            '$translator' => service('translator')->ignoreOnInvalid(),
            '$twig' => service('twig'),
            '$formFactory' => service('form.factory'),
            '$mediaAdminRouter' => service('joli_media_easy_admin.router'),
            '$mediaPaginator' => service('joli_media_easy_admin.paginator'),
            '$assetRegistrar' => service('joli_media_easy_admin.asset.registrar'),
            '$authorizationChecker' => service('security.authorization_checker')->ignoreOnInvalid(),
        ])
        ->call('setContainer', [service('service_container')])
        ->tag('controller.service_arguments')
        // let EasyAdmin generate the routes declared with the #[AdminRoute] attributes,
        // so that the media library is browsable through pretty URLs
        ->tag('ea.admin_route_controller')
        ->alias(MediaAdminController::class, 'joli_media_easy_admin.controller.admin')
        ->public()

        // form
        ->set('joli_media_admin.form.data_transformer.media', MediaTransformer::class)
        ->args([
            '$resolver' => service('joli_media.resolver'),
        ])
        ->set('joli_media_easy_admin.form.type.media_choice', MediaChoiceType::class)
        ->args([
            '$resolver' => service('joli_media.resolver'),
            '$libraries' => service('joli_media.library_container'),
            '$transformer' => service('joli_media_admin.form.data_transformer.media'),
            '$assetRegistrar' => service('joli_media_easy_admin.asset.registrar'),
            '$adminContextProvider' => service(AdminContextProvider::class)->ignoreOnInvalid(),
        ])
        ->tag('form.type')

        // security
        ->set('joli_media_admin.security.voter', MediaVoter::class)
        ->tag('security.voter')

        // twig
        ->set('joli_media_admin.twig_extension', JoliMediaAdminExtension::class)
        ->args([
            '$libraries' => service('joli_media.library_container'),
            '$authorizationChecker' => service('security.authorization_checker')->ignoreOnInvalid(),
            '$resolver' => service('joli_media.resolver'),
        ])
        ->tag('twig.extension')
        ->set('joli_media_easy_admin.twig_extension', JoliMediaEasyAdminExtension::class)
        ->args([
            '$mediaAdminRouter' => service('joli_media_easy_admin.router'),
            '$config' => service('joli_media_easy_admin.config'),
        ])
        ->tag('twig.extension')
    ;
};
