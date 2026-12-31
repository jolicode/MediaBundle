<?php

namespace JoliCode\MediaBundle\Tests\Bridge\Sylius\Admin\Controller;

use JoliCode\MediaBundle\Bridge\Sylius\Admin\Controller\MediaAdminController;
use JoliCode\MediaBundle\Bridge\Sylius\DependencyInjection\Compiler\ShadcnThemePass;
use JoliCode\MediaBundle\Bridge\Sylius\JoliMediaSyliusBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;

/**
 * Runs the tests of the media library with the shadcn theme.
 */
#[CoversClass(MediaAdminController::class)]
#[CoversClass(JoliMediaSyliusBundle::class)]
#[CoversClass(ShadcnThemePass::class)]
final class ShadcnMediaAdminControllerTest extends MediaAdminControllerTest
{
    public function testExploreUsesTheShadcnTheme(): void
    {
        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore/sub/folder');
        $this->assertResponseIsSuccessful();

        $this->assertSelectorExists('[data-controller="admin--tabs"] [role="tab"][aria-controls="tabs-list-view"]');
        $this->assertSelectorExists('dialog#modal-folder-choice[data-component="modal"] [data-component="modal-close"]');
        $this->assertSelectorExists('link[href*="joli-media-sylius-admin-shadcn"]');
        $this->assertSelectorNotExists('.btn, .modal, .nav-tabs');
    }

    public function testTheLibraryIsNotNavigatedWithTurbo(): void
    {
        foreach (['explore', 'show/default.pdf'] as $page) {
            $this->client->request(Request::METHOD_GET, '/sylius-admin/media/' . $page);

            $this->assertSelectorExists('head meta[name="turbo-visit-control"][content="reload"]');
            $this->assertSelectorExists('[data-turbo="false"] main');
        }

        $this->client->request(Request::METHOD_GET, '/sylius-admin/');

        $this->assertSelectorNotExists('meta[name="turbo-visit-control"]');
    }

    public function testMediaDetailsUseTheShadcnTheme(): void
    {
        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/show/sub/folder/circle-pattern.png');
        $this->assertResponseIsSuccessful();

        $this->assertSelectorExists('dialog#modal-folder-choice');
        $this->assertSelectorExists('#tabs-general[role="tabpanel"][aria-labelledby="tabs-general-tab"]');
        $this->assertSelectorExists('#tabs-variations[role="tabpanel"][hidden] table');
        $this->assertSelectorNotExists('.btn, .modal, .nav-tabs');
    }

    public function testMediaDetailsWithoutTabs(): void
    {
        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/show/default.pdf');
        $this->assertResponseIsSuccessful();

        $this->assertSelectorExists('#tabs-general');
        $this->assertSelectorNotExists('[role="tab"], [role="tabpanel"]');
    }

    public function testChooseMediaUsesTheShadcnTheme(): void
    {
        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/choose');
        $this->assertResponseIsSuccessful();

        $this->assertSelectorExists('form[data-component="media-search"] [data-slot="input"]');
        $this->assertSelectorNotExists('.btn, .modal, .nav-tabs');
    }

    public function testTheApplicationCanStillOverrideTheTemplates(): void
    {
        $loader = self::getContainer()->get('twig.loader.native_filesystem');
        $paths = $loader->getPaths('JoliMediaSylius');

        $this->assertStringEndsWith('/templates/bundles/JoliMediaSyliusBundle', $paths[0]);
        $this->assertStringEndsWith('/themes/shadcn', $paths[1]);
        $this->assertStringEndsWith('/Sylius/templates', $paths[2]);
    }

    protected static function getEnvironment(): string
    {
        return 'test_shadcn';
    }

    protected static function getFirstBreadcrumbSelector(): string
    {
        return '[data-slot="breadcrumb-list"] li:first-child';
    }

    protected static function getActiveBreadcrumbSelector(): string
    {
        return '[data-slot="breadcrumb-page"]';
    }
}
