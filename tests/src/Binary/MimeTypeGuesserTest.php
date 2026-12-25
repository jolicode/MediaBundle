<?php

namespace JoliCode\MediaBundle\Tests\Binary;

use JoliCode\MediaBundle\Tests\Application\Kernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\MimeTypes;

class MimeTypeGuesserTest extends KernelTestCase
{
    public function testTheFileCommandIsOnlyAFallback(): void
    {
        // MimeTypes uses the fileinfo extension first, then the "file" command
        self::assertInstanceOf(MimeTypes::class, static::getContainer()->get('joli_media.mime_type_guesser.inner'));
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }
}
