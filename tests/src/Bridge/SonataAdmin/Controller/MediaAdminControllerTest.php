<?php

namespace JoliCode\MediaBundle\Tests\Bridge\SonataAdmin\Controller;

use JoliCode\MediaBundle\Bridge\SonataAdmin\Controller\MediaAdminController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class MediaAdminControllerTest extends TestCase
{
    public function testFlashMessagesAreEscaped(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);

        $requestStack = new RequestStack([$request]);

        $container = new Container();
        $container->set('request_stack', $requestStack);

        $controller = (new \ReflectionClass(MediaAdminController::class))->newInstanceWithoutConstructor();
        $controller->setContainer($container);
        (fn () => $this->addFlash('sonata_flash_error', 'Failed to list the directory ".trash/<img src=x onerror=alert(1)>"'))->call($controller);

        $this->assertSame(
            ['Failed to list the directory &quot;.trash/&lt;img src=x onerror=alert(1)&gt;&quot;'],
            $session->getFlashBag()->get('sonata_flash_error'),
        );
    }
}
