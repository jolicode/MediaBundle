<?php

namespace JoliCode\MediaBundle\Tests\Bridge\Sylius\Admin\Controller;

use JoliCode\MediaBundle\Bridge\Sylius\Admin\Controller\MediaAdminController;
use JoliCode\MediaBundle\Tests\Application\Kernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(MediaAdminController::class)]
class MediaAdminControllerTest extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient(['environment' => static::getEnvironment()]);

        if (self::$kernel instanceof Kernel) {
            $application = new Application(self::$kernel);
            $application->setAutoExit(false);
            $application->run(new StringInput('doctrine:fixtures:load --purge-with-truncate --no-interaction --quiet'));
        }
    }

    public function testExplore(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        $this->assertSelectorTextContains('title', 'Media library');

        // Breadcrumbs
        $this->assertSelectorTextContains(static::getFirstBreadcrumbSelector(), 'Dashboard');
        $this->assertSelectorTextContains(static::getActiveBreadcrumbSelector(), 'Media library');

        // List of directories
        $this->assertSame(3, $this->getDirectoryCount($crawler));
        $this->assertSelectorExists('[data-directory=a-folder-with-a-very-long-name-level-1]');
        $this->assertSelectorExists('[data-directory=sub]');

        // List of medias
        $this->assertSame(3, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('tr.item:last-child', 'set_null.pdf');
    }

    public function testFilteringDirectories(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?criteria[search][value]=sub');
        $this->assertResponseIsSuccessful();

        // List of directories
        $this->assertSame(3, $this->getDirectoryCount($crawler));
        $this->assertSelectorExists('[data-directory="sub"]');
        $this->assertSelectorExists('[data-directory="sub/folder"]');
        $this->assertSelectorExists('[data-directory="sub/folder/deep"]');

        // List of medias
        $this->assertSame(2, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('tr.item:last-child', 'sub/folder/deep/test.txt');
    }

    public function testFilteringDirectoriesInChooseMediaModal(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/choose?search=sub');
        $this->assertResponseIsSuccessful();

        // List of directories
        $this->assertSame(3, $this->getDirectoryCount($crawler));

        // List of medias
        $this->assertSame(2, $this->getMediaCount($crawler));
    }

    public function testFilteringMedias(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?criteria[search][value]=test.txt');
        $this->assertResponseIsSuccessful();

        // List of directories
        $this->assertSame(0, $this->getDirectoryCount($crawler));

        // List of medias
        $this->assertSame(2, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('tr.item:first-child', 'a-folder-with-a-very-long-name-level-10/test.txt');
        $this->assertSelectorTextContains('tr.item:last-child', 'sub/folder/deep/test.txt');
    }

    public function testFilteringMediasInTheChooseMediaModal(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/choose?search=test.txt');
        $this->assertResponseIsSuccessful();

        // List of directories
        $this->assertSame(0, $this->getDirectoryCount($crawler));

        // List of medias
        $this->assertSame(2, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('.gallery-grid-item:first-child', 'test.txt');
        $this->assertSelectorTextContains('.gallery-grid-item:last-child', 'test.txt');
    }

    public function testSortingMediasByNameWithAscendingOrder(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?sorting[path]=asc');
        $this->assertResponseIsSuccessful();

        // List of medias
        $this->assertSame(3, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('tr.item:last-child', 'set_null.pdf');
    }

    public function testSortingMediasByNameWithDescendingOrder(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?sorting[path]=desc');
        $this->assertResponseIsSuccessful();

        // List of medias
        $this->assertSame(3, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('tr.item:last-child', 'default.pdf');
    }

    public function testSortingMediasByFileSizeWithAscendingOrder(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?sorting[fileSize]=asc');
        $this->assertResponseIsSuccessful();

        // List of medias
        $this->assertSame(3, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('tr.item:last-child', 'restrict.pdf');
    }

    public function testSortingMediasByFileSizeWithDescendingOrder(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?sorting[fileSize]=desc');
        $this->assertResponseIsSuccessful();

        // List of medias
        $this->assertSame(3, $this->getMediaCount($crawler));
        $this->assertSelectorTextContains('tr.item:last-child', 'default.pdf');
    }

    public function testSortingDirectoriesByNameWithAscendingOrder(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?sorting[path]=asc');
        $this->assertResponseIsSuccessful();

        // List of directories
        $this->assertSame(3, $this->getDirectoryCount($crawler));
        $this->assertSelectorTextContains('tr.item:first-child', 'a-folder-with-a-very-long-name-level-1');
    }

    public function testSortingDirectoriesByNameWithDescendingOrder(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore?sorting[path]=desc');
        $this->assertResponseIsSuccessful();

        // List of directories
        $this->assertSame(3, $this->getDirectoryCount($crawler));
        $this->assertSelectorTextContains('tr.item:first-child', 'sub');
    }

    public function testMediaDetails(): void
    {
        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/show/restrict.pdf');
        $this->assertResponseIsSuccessful();

        $this->assertSelectorTextContains('title', 'restrict.pdf');

        // Breadcrumbs
        $this->assertSelectorTextContains(static::getFirstBreadcrumbSelector(), 'Dashboard');
        $this->assertSelectorTextContains(static::getActiveBreadcrumbSelector(), 'restrict.pdf');

        // URL
        $this->assertSelectorExists('[data-test-media-url]');
        $this->assertSelectorTextContains('[data-test-media-url]', '/media/original/restrict.pdf');

        // File type
        $this->assertSelectorExists('[data-test-media-file-type]');
        $this->assertSelectorTextContains('[data-test-media-file-type]', 'PDF');
    }

    public function testDeleteMedia(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        $previousMediaCount = $this->getMediaCount($crawler);

        $deleteButton = $this->client->getCrawler()->filter('tr.item:last-child [data-test-confirm-button]');

        $this->client->submit($deleteButton->form());

        $this->assertResponseRedirects();

        $crawler = $this->client->request('GET', '/sylius-admin/media/explore');

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'set_null.pdf has been successfully deleted.');

        // One media has been removed
        $this->assertSame($previousMediaCount - 1, $this->getMediaCount($crawler));
    }

    public function testChooseMedia(): void
    {
        $this->client->request(Request::METHOD_GET, '/sylius-admin/pages/new');
        $this->assertResponseIsSuccessful();

        // buttons for the media choice
        $this->assertSelectorExists('a[data-component="media-choice-edit"]');
        $this->assertSelectorTextContains('a[data-component="media-choice-edit"]', 'Choose a file');
        $this->assertSelectorExists('button[data-component="media-choice-delete"]');
        $this->assertSelectorTextContains('button[data-component="media-choice-delete"]', 'Remove');
    }

    public function testDeleteDirectoryNotInUse(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        $previousDirectoryCount = $this->getDirectoryCount($crawler);

        $deleteButton = $this->client->getCrawler()->filter('[data-directory=not_used] [data-test-confirm-button]');

        $this->client->submit($deleteButton->form());

        $this->assertResponseRedirects();

        $crawler = $this->client->request('GET', '/sylius-admin/media/explore');

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'not_used has been successfully deleted.');

        // One directory has been removed
        $this->assertSame($previousDirectoryCount - 1, $this->getDirectoryCount($crawler));
    }

    public function testDeleteDirectoryInUse(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        $previousDirectoryCount = $this->getDirectoryCount($crawler);

        $deleteButton = $this->client->getCrawler()->filter('[data-directory=sub] [data-test-confirm-button]');

        $this->client->submit($deleteButton->form());

        $this->assertResponseRedirects();

        $crawler = $this->client->request('GET', '/sylius-admin/media/explore');

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'The media "sub/folder/circle-pattern.png" is used in the "mediaRestrict" field of the "JoliCode\MediaBundle\Tests\Application\Entity\Page" entity. It cannot be deleted.');

        // No directory should have been created
        $this->assertSame($previousDirectoryCount, $this->getDirectoryCount($crawler));
    }

    public function testRenameMedia(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/show/default.pdf');
        $this->assertResponseIsSuccessful();

        $form = $this->getRenameMediaForm($crawler);

        $phpValues = $form->getPhpValues();
        $phpValues['newPath'] = 'new_name.pdf';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);

        $this->assertResponseRedirects('/sylius-admin/media/show/new_name.pdf');

        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/show/new_name.pdf');
        $this->assertResponseIsSuccessful();

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'The file default.pdf was successfully renamed to new_name.pdf.');
    }

    public function testRenameDirectory(): void
    {
        // Use existing directory from fixtures
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        $form = $this->getDirectoryRenameForm($crawler, 'a-folder-with-a-very-long-name-level-1');

        $phpValues = $form->getPhpValues();
        $phpValues['newPath'] = 'renamed_directory';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);

        $this->assertResponseRedirects();

        // Navigate to the renamed directory to verify
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore/renamed_directory');
        $this->assertResponseIsSuccessful();

        // Verify we're in the renamed directory
        $this->assertSelectorTextContains(static::getActiveBreadcrumbSelector(), 'renamed_directory');

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'The directory "a-folder-with-a-very-long-name-level-1" was successfully renamed to "renamed_directory"');
    }

    public function testRenameDirectoryFailsWhenTargetExists(): void
    {
        // 'sub' directory already exists in fixtures
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        // Create a directory to rename
        $form = $this->getCreateDirectoryForm($crawler);
        $phpValues = $form->getPhpValues();
        $phpValues['name'] = 'dir_to_rename';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);
        $this->assertResponseRedirects();

        // Try to rename to 'sub' which already exists (should fail)
        $crawler = $this->client->followRedirect();
        $form = $this->getDirectoryRenameForm($crawler, 'dir_to_rename');

        $phpValues = $form->getPhpValues();
        $phpValues['newPath'] = 'sub';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);
        $this->assertResponseRedirects();

        // Verify we're still on the explore page and error flash is shown
        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'Error');
    }

    public function testUploadMediaOnRootDirectory(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        $form = $this->getUploadForm($crawler);

        $tmpFile = $this->createTemporaryFile();
        $this->copyFixtureFileContentInTemporaryFile($tmpFile, 'circle-pattern.png');

        $phpValues = $form->getPhpValues();

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues, [
            'upload' => [
                'file' => new UploadedFile(
                    $tmpFile,
                    'circle-pattern.png',
                    'image/png',
                    null,
                    true,
                ),
            ],
        ]);

        $this->assertResponseFormatSame('json');
        $this->assertResponseIsSuccessful();

        $responseContent = $this->client->getResponse()->getContent();
        $this->assertIsString($responseContent);

        $response = json_decode($responseContent, true);
        $this->assertArrayHasKey('files', $response);
        $this->assertCount(1, $response['files']);

        $this->assertArrayHasKey('name', $response['files'][0]);
        $this->assertArrayHasKey('url', $response['files'][0]);
        $this->assertArrayHasKey('size', $response['files'][0]);
        $this->assertArrayHasKey('type', $response['files'][0]);
        $this->assertArrayHasKey('thumbnailUrl', $response['files'][0]);
        $this->assertArrayHasKey('link', $response['files'][0]);

        $this->assertSame('circle-pattern.png', $response['files'][0]['name']);
        $this->assertSame('/media/original/circle-pattern.png', $response['files'][0]['url']);
        $this->assertSame(62563, $response['files'][0]['size']);
        $this->assertSame('image/png', $response['files'][0]['type']);
        $this->assertSame('/media/cache/joli-media-sylius-admin/circle-pattern.png', $response['files'][0]['thumbnailUrl']);
        $this->assertSame('/sylius-admin/media/show/circle-pattern.png', $response['files'][0]['link']);
    }

    public function testUploadMediaOnSubDirectory(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore/sub');
        $this->assertResponseIsSuccessful();

        $form = $this->getUploadForm($crawler);

        $tmpFile = $this->createTemporaryFile();
        $this->copyFixtureFileContentInTemporaryFile($tmpFile, 'circle-pattern.png');

        $phpValues = $form->getPhpValues();

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues, [
            'upload' => [
                'file' => new UploadedFile(
                    $tmpFile,
                    'circle-pattern.png',
                    'image/png',
                    null,
                    true,
                ),
            ],
        ]);

        $this->assertResponseFormatSame('json');
        $this->assertResponseIsSuccessful();

        $responseContent = $this->client->getResponse()->getContent();
        $this->assertIsString($responseContent);

        $response = json_decode($responseContent, true);
        $this->assertArrayHasKey('files', $response);
        $this->assertCount(1, $response['files']);

        $this->assertArrayHasKey('name', $response['files'][0]);
        $this->assertArrayHasKey('url', $response['files'][0]);
        $this->assertArrayHasKey('size', $response['files'][0]);
        $this->assertArrayHasKey('type', $response['files'][0]);
        $this->assertArrayHasKey('thumbnailUrl', $response['files'][0]);
        $this->assertArrayHasKey('link', $response['files'][0]);

        $this->assertSame('circle-pattern.png', $response['files'][0]['name']);
        $this->assertSame('/media/original/sub/circle-pattern.png', $response['files'][0]['url']);
        $this->assertSame(62563, $response['files'][0]['size']);
        $this->assertSame('image/png', $response['files'][0]['type']);
        $this->assertSame('/media/cache/joli-media-sylius-admin/sub/circle-pattern.png', $response['files'][0]['thumbnailUrl']);
        $this->assertSame('/sylius-admin/media/show/sub/circle-pattern.png', $response['files'][0]['link']);
    }

    public function testExploringAFileRedirectsToItsShowPage(): void
    {
        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore/sub/folder/circle-pattern.png');
        $this->assertResponseRedirects('/sylius-admin/media/show/sub/folder/circle-pattern.png');

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testExploringAMissingDirectoryShowsAnEmptyFolder(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore/does-not-exist');
        $this->assertResponseIsSuccessful();

        $this->assertSame(0, $this->getDirectoryCount($crawler));
        $this->assertSame(0, $this->getMediaCount($crawler));
    }

    public function testMoveMediaFromRootToSubdirectory(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/show/default.pdf');
        $this->assertResponseIsSuccessful();

        $form = $this->getMoveMediaForm($crawler);

        $phpValues = $form->getPhpValues();
        $phpValues['to'] = 'sub';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);

        $this->assertResponseRedirects();

        // Media should have been moved in subdirectory
        $this->client->request(Request::METHOD_GET, '/sylius-admin/media/show/sub/default.pdf');
        $this->assertResponseIsSuccessful();

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'The file default.pdf was successfully moved to sub/default.pdf.');
    }

    public function testCreateNewDirectoryInRoot(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $previousDirectoryCount = $this->getDirectoryCount($crawler);

        $this->assertResponseIsSuccessful();

        $form = $this->getCreateDirectoryForm($crawler);

        $phpValues = $form->getPhpValues();
        $phpValues['name'] = 'New directory';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);

        $this->assertResponseRedirects();

        $crawler = $this->client->followRedirect();

        // A new directory should appear
        $this->assertSame($previousDirectoryCount + 1, $this->getDirectoryCount($crawler));

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'Directory "New directory" created successfully');
    }

    public function testCreateDirectoryFailsWhenEmptyName(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore');
        $this->assertResponseIsSuccessful();

        $form = $this->getCreateDirectoryForm($crawler);

        $phpValues = $form->getPhpValues();
        $phpValues['name'] = '';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);

        $this->assertResponseRedirects();

        $crawler = $this->client->followRedirect();

        // Verify error flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'Directory name is required');
    }

    public function testMoveDirectoryFromSubdirectoryToRoot(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/sylius-admin/media/explore/sub/folder');
        $this->assertResponseIsSuccessful();

        $form = $this->getMoveDirectoryForm($crawler);

        $phpValues = $form->getPhpValues();
        $phpValues['to'] = '';

        $this->client->request($form->getMethod(), $form->getUri(), $phpValues);

        $this->assertResponseRedirects('/sylius-admin/media/explore/folder');

        // I should be redirected to the new directory path
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        // Test flash message
        $this->assertSelectorExists('[data-test-sylius-flash-message]');
        $this->assertSelectorTextContains('[data-test-sylius-flash-message]', 'The directory "sub/folder" was successfully moved to "folder".');
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    protected static function getEnvironment(): string
    {
        return 'test';
    }

    protected static function getFirstBreadcrumbSelector(): string
    {
        return 'ol.breadcrumb li.breadcrumb-item:first-child';
    }

    protected static function getActiveBreadcrumbSelector(): string
    {
        return 'ol.breadcrumb li.breadcrumb-item.active';
    }

    private function getUploadForm(Crawler $crawler): Form
    {
        $this->assertSelectorExists('form[name="upload"]');

        return $crawler->filter('form[name="upload"]')->form();
    }

    private function getMoveMediaForm(Crawler $crawler): Form
    {
        $this->assertSelectorExists('form[id="move-form"]');

        return $crawler->filter('form[id="move-form"]')->form();
    }

    private function getRenameMediaForm(Crawler $crawler): Form
    {
        $this->assertSelectorExists('form[name="media-rename-form"]');

        return $crawler->filter('form[name="media-rename-form"]')->form();
    }

    private function getDirectoryRenameForm(Crawler $crawler, string $directoryName): Form
    {
        // Find the row with the directory
        $directoryRow = $crawler->filter(\sprintf('[data-directory="%s"]', $directoryName));
        $this->assertCount(1, $directoryRow, \sprintf('Directory row not found for "%s"', $directoryName));

        // Get the form from that row
        $form = $directoryRow->filter('form[data-component="directory-rename-row-form"]');
        $this->assertCount(1, $form, \sprintf('Directory rename form not found for "%s"', $directoryName));

        return $form->form();
    }

    private function getCreateDirectoryForm(Crawler $crawler): Form
    {
        $this->assertSelectorExists('form[data-component="directory-create-form"]');

        return $crawler->filter('form[data-component="directory-create-form"]')->form();
    }

    private function getMoveDirectoryForm(Crawler $crawler): Form
    {
        $this->assertSelectorExists('form[id="move-form"]');

        return $crawler->filter('form[id="move-form"]')->form();
    }

    private function createTemporaryFile(): string
    {
        return tempnam(sys_get_temp_dir(), 'upload-test');
    }

    private function copyFixtureFileContentInTemporaryFile(string $tmpFile, string $filename): void
    {
        copy(\dirname(__DIR__, 4) . '/fixtures/' . $filename, $tmpFile);
    }

    private function getDirectoryCount(Crawler $crawler): int
    {
        return $crawler->filter('[data-test-directory-row]')->count();
    }

    private function getMediaCount(Crawler $crawler): int
    {
        return $crawler->filter('[data-test-row]')->count();
    }
}
