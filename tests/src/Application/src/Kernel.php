<?php

namespace JoliCode\MediaBundle\Tests\Application;

use BabDev\PagerfantaBundle\BabDevPagerfantaBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\FixturesBundle\DoctrineFixturesBundle;
use EasyCorp\Bundle\EasyAdminBundle\EasyAdminBundle;
use JoliCode\MediaBundle\Bridge\EasyAdmin\JoliMediaEasyAdminBundle;
use JoliCode\MediaBundle\Bridge\Sylius\JoliMediaSyliusBundle;
use JoliCode\MediaBundle\JoliMediaBundle;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use League\FlysystemBundle\FlysystemBundle;
use Sylius\AdminUi\Symfony\SyliusAdminUiBundle;
use Sylius\BootstrapAdminUi\Symfony\SyliusBootstrapAdminUiBundle;
use Sylius\Bundle\GridBundle\SyliusGridBundle;
use Sylius\Bundle\ResourceBundle\SyliusResourceBundle;
use Sylius\ShadcnAdminUi\Symfony\SyliusShadcnAdminUiBundle;
use Sylius\TwigExtra\Symfony\SyliusTwigExtraBundle;
use Sylius\TwigHooks\SyliusTwigHooksBundle;
use Sylius\UiTranslations\Symfony\SyliusUiTranslationsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as SymfonyKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\Icons\UXIconsBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Symfonycasts\TailwindBundle\SymfonycastsTailwindBundle;
use TalesFromADev\Twig\Extra\Tailwind\Bridge\Symfony\Bundle\TalesFromADevTwigExtraTailwindBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

final class Kernel extends SymfonyKernel
{
    use MicroKernelTrait;

    /**
     * The Sylius bridge is tested with SyliusBootstrapAdminUiBundle, or with SyliusShadcnAdminUiBundle
     * in the "test_shadcn" environment, as both bundles cannot be registered together.
     */
    public function __construct(string $environment = 'test')
    {
        parent::__construct($environment, false);
    }

    public function registerBundles(): iterable
    {
        $bundles = [
            new DoctrineBundle(),
            new DoctrineFixturesBundle(),
            new EasyAdminBundle(),
            new FlysystemBundle(),
            new FrameworkBundle(),
            new JoliMediaBundle(),
            new JoliMediaEasyAdminBundle(),
            new JoliMediaSyliusBundle(),
            new KnpMenuBundle(),
            new MonologBundle(),
            new SecurityBundle(),
            new BabDevPagerfantaBundle(),
            new SyliusAdminUiBundle(),
            new SyliusGridBundle(),
            new SyliusResourceBundle(),
            new SyliusTwigHooksBundle(),
            new SyliusTwigExtraBundle(),
            new SyliusUiTranslationsBundle(),
            new StimulusBundle(),
            new TwigBundle(),
            new TwigComponentBundle(),
            new TwigExtraBundle(),
            new UXIconsBundle(),
        ];

        if ('test_shadcn' === $this->environment) {
            return [
                ...$bundles,
                new SyliusShadcnAdminUiBundle(),
                new SymfonycastsTailwindBundle(),
                new TalesFromADevTwigExtraTailwindBundle(),
            ];
        }

        return [
            ...$bundles,
            new SyliusBootstrapAdminUiBundle(),
        ];
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/com.github.jolicode.mediabundle/tests/var/' . $this->environment . '/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/com.github.jolicode.mediabundle/tests/var/' . $this->environment . '/log';
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import($this->getProjectDir() . '/config/routes.php');
    }

    protected function configureContainer(ContainerBuilder $containerBuilder, LoaderInterface $loader): void
    {
        $loader->load($this->getProjectDir() . '/config/{packages}/*.php', 'glob');
        $loader->load($this->getProjectDir() . '/config/{packages}/' . $this->environment . '/*.php', 'glob');
        $loader->load($this->getProjectDir() . '/config/{services}.php', 'glob');
        $loader->load($this->getProjectDir() . '/config/{services}_' . $this->environment . '.php', 'glob');
    }
}
