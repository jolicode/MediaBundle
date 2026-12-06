<?php

namespace JoliCode\MediaBundle\Tests\Bridge\EasyAdmin\Twig;

use EasyCorp\Bundle\EasyAdminBundle\Twig\Component\Option\ButtonColor;
use JoliCode\MediaBundle\Bridge\EasyAdmin\Twig\JoliMediaEasyAdminExtension;
use PHPUnit\Framework\TestCase;

class JoliMediaEasyAdminExtensionTest extends TestCase
{
    public function testTheButtonColorPropFollowsTheInstalledEasyAdmin(): void
    {
        $expected = enum_exists(ButtonColor::class) ? ['color' => 'danger'] : ['variant' => 'danger'];

        self::assertSame($expected, JoliMediaEasyAdminExtension::getButtonColorProps('danger'));
    }
}
