<?php

namespace JoliCode\MediaBundle\Tests\DependencyInjection;

use JoliCode\MediaBundle\Event\Listener\StoreVariationsWhenCreatingMediaEventListener;
use JoliCode\MediaBundle\Event\MediaEvents;
use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Tests\Application\Kernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class MustStoreWhenCreatingMediaWiringTest extends KernelTestCase
{
    public function testTheSettingIsWiredToTheLibrariesAndTheVariations(): void
    {
        self::assertNotContains(true, $this->getSettings('default'), 'The setting is disabled by default.');
        self::assertSame([
            'variation-not-stored' => false,
            'variation-not-stored-2x' => false,
            'variation-not-stored-2x-webp' => false,
            'variation-not-stored-webp' => false,
            'variation-stored' => true,
            'variation-stored-2x' => true,
            'variation-stored-2x-webp' => true,
            'variation-stored-webp' => true,
        ], $this->getSettings('store_on_create'));
    }

    public function testTheListenerRunsAfterTheOtherListeners(): void
    {
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get('event_dispatcher');

        foreach ([MediaEvents::POST_CREATE_MEDIA, MediaEvents::POST_MOVE_MEDIA] as $eventName) {
            $listeners = $dispatcher->getListeners($eventName);
            $listener = end($listeners);

            self::assertIsArray($listener, $eventName);
            self::assertInstanceOf(StoreVariationsWhenCreatingMediaEventListener::class, $listener[0], $eventName);
            self::assertIsCallable($listener);
            self::assertSame(-128, $dispatcher->getListenerPriority($eventName, $listener));
        }
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    /**
     * @return array<string, bool> the setting of each variation of the library, by variation name
     */
    private function getSettings(string $libraryName): array
    {
        /** @var LibraryContainer $libraries */
        $libraries = static::getContainer()->get('joli_media.library_container');
        $library = $libraries->get($libraryName);
        $settings = [];

        foreach ($library->getVariationContainer()->list() as $variation) {
            $settings[$variation->getName()] = $library->getCacheStorage()->mustStoreWhenCreatingMedia($variation);
        }

        ksort($settings);

        return $settings;
    }
}
