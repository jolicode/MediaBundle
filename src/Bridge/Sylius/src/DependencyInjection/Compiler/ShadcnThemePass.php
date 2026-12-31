<?php

namespace JoliCode\MediaBundle\Bridge\Sylius\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Looks for the templates of the bundle in its shadcn theme first, when the admin
 * is built with SyliusShadcnAdminUiBundle.
 *
 * The theme is inserted right before the templates of the bundle, rather than through
 * the "twig.paths" configuration, which would also take over the templates overridden
 * by the application in "templates/bundles/JoliMediaSyliusBundle".
 */
final readonly class ShadcnThemePass implements CompilerPassInterface
{
    public function __construct(
        private string $templatesPath,
        private string $themePath,
    ) {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!isset($container->getParameter('kernel.bundles')['SyliusShadcnAdminUiBundle'])) {
            return;
        }

        $loader = $container->getDefinition('twig.loader.native_filesystem');
        $methodCalls = [];

        foreach ($loader->getMethodCalls() as $methodCall) {
            [$method, $arguments] = $methodCall;

            if ('addPath' === $method && $this->templatesPath === $arguments[0]) {
                $methodCalls[] = [$method, [$this->themePath, ...\array_slice($arguments, 1)]];
            }

            $methodCalls[] = $methodCall;
        }

        $loader->setMethodCalls($methodCalls);

        // lets the cache warmer compile the templates which only exist in the theme
        $iterator = $container->getDefinition('twig.template_iterator');
        $iterator->replaceArgument(1, [...$iterator->getArgument(1), $this->themePath => 'JoliMediaSylius']);
    }
}
