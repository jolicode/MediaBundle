<?php

namespace JoliCode\MediaBundle\Tests\Twig\Component;

use JoliCode\MediaBundle\Binary\Binary;
use JoliCode\MediaBundle\Conversion\Converter;
use JoliCode\MediaBundle\Library\LibraryContainer;
use JoliCode\MediaBundle\Model\Format;
use JoliCode\MediaBundle\Model\Media;
use JoliCode\MediaBundle\Model\NullMedia;
use JoliCode\MediaBundle\Tests\Application\Kernel;
use JoliCode\MediaBundle\Tests\BaseTestCase;
use JoliCode\MediaBundle\Twig\Components\Img;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\TwigComponent\Test\InteractsWithTwigComponents;

class ImgTest extends BaseTestCase
{
    use InteractsWithTwigComponents;

    private const COMPLETELY_STORED_MEDIA = 'circle-pattern.jpg';

    private const PARTIALLY_STORED_MEDIA = 'partially-stored-media.jpg';

    private const TIFF_MEDIA = 'tiff-media.tiff';

    private const BROKEN_FILENAME = 'some\ filename.jpg';

    private const NON_EXISTING_FILENAME = 'some\ filename\ that\ does\ not\ exist.jpg';

    // the ThumbHash of the JPEG fixture, decoded to a PNG data URL by the components
    private const THUMBHASH_DATA_URL = 'data:image/png;base64,' . self::THUMBHASH_PNG;

    private const THUMBHASH_PNG = 'iVBORw0KGgoAAAANSUhEUgAAACAAAAAXCAYAAABqBU3hAAAMEElEQVR4AQCBAH7/AIeblv+HmpX/hZiS/4SWkP+ElY//hZWO/4iXj/+LmZD/j5uR/5Gckf+Sm5D/kJiN/46Uif+LkIX/iIyB/4eKgP+IioH/i4yE/4+PiP+SkYz/lJOQ/5STkf+SkJH/j4yP/4uIjf+IhYz/hoSN/4eFj/+KiJT/joyZ/5KQnf+UkqD/AIEAfv8Ah5qW/4aZlP+Fl5L/hJWQ/4OUjv+ElI3/h5aO/4qYj/+OmpD/kJqQ/5Gaj/+Pl4z/jZOI/4qPhP+Ii4H/h4l//4iJgP+Li4P/jo6I/5KRjP+Uko//lJKR/5GPkf+OjI//ioiN/4eFjP+GhI3/h4WQ/4qIlP+OjJn/kpCe/5SSoP8AgQB+/wCHmpX/hpiU/4SWkf+ClI//gpKN/4OSjP+Fk4z/iJWN/4uXjv+OmI//j5eN/46Vi/+LkYf/iY2D/4aKgP+GiH//h4iA/4mKg/+NjIf/kI+L/5KQjv+SkJD/kI6P/4yKjv+Jhoz/hoOL/4WDjP+HhJD/ioiU/46Mmv+SkJ//lZKh/wCBAH7/AIaYlf+Fl5P/g5SQ/4GSjf+AkIv/gI+J/4KQif+FkYr/iJOL/4qUjP+LlIv/i5KI/4mOhf+GioH/hId+/4SFff+FhX7/h4eB/4uKhf+OjIn/j42M/4+Njf+Nio3/iYeM/4aDiv+DgYr/g4GL/4WDj/+Jh5T/joua/5KQn/+UkqL/AIEAfv8AhZaU/4SVkv+Cko//f4+L/32MiP99i4b/fouG/4GMhv+Ejof/ho+H/4ePh/+HjYT/hYqB/4OGfv+Bg3v/gIJ6/4GCe/+Eg37/h4WC/4qIhv+LiYj/ioiK/4iFif+Fgoj/gn+H/4B9h/+AfYn/goCN/4eEk/+MiZn/kI6f/5ORov8AgQB+/wCFlJP/g5KR/4CPjf99i4n/eoiF/3mGg/96hoH/fIeC/3+Igv+BiYL/gomC/4KHgP+AhH3/foF6/31+d/98fHb/fXx3/39+ev+CgH3/hIKB/4WCg/+EgYT/gn+E/398g/98eYL/eneC/3t4hf9+e4n/g4CQ/4mGl/+Oi53/kI6g/wCBAH7/AISSkv+CkJD/foyL/3qIhv93hIL/doF+/3aAff93gHz/eYF8/3uCff99gnz/fIB6/3t+d/95e3T/d3hy/3d2cf93dnL/eXd0/3t5d/99enr/fnt9/316fv97d33/d3R8/3Vxe/9zcHz/dXF//3h1hf9+e4z/hIGT/4mHmf+Mip3/AIEAfv8Ag5CQ/4GNjv99iYn/eISD/3R/fv9yfHr/cXp3/3J6dv90enb/dnt2/3d7dv92eXT/dXdx/3N0bv9xcWz/cW9r/3FvbP9zcG7/dXFx/3Zyc/93c3X/dXF2/3Nvdv9wbHX/bWl0/2xodf9uann/cm9//3h1h/9/fI7/hIGV/4iFmP8AgQB+/wCCjY//gIuM/3uGh/92gID/cnt6/252df9tdHL/bXNx/290cP9wdHD/cXRv/3Fybf9vcGv/bW1o/2xqZv9raGX/a2hl/2xoZ/9uamr/b2ts/29rbv9uaW//a2du/2hkbf9mYm3/ZmFv/2hjc/9saHn/c2+B/3l2if9/fJD/g3+U/wCBAH7/AIKLjf9/iIr/e4OE/3V9ff9wd3f/bHJx/2pvbv9qbmz/a25r/2xuav9sbWn/bGxn/2tpZf9pZmL/Z2Rg/2ZiX/9mYV//Z2Jh/2hjY/9qZGb/amRo/2hjaf9mYGj/Y15o/2FcaP9hXGr/Y15u/2hjdf9uan3/dnKG/3x4jP9/e5D/AIEAfv8AgomL/3+Gh/96gYL/dHp7/290dP9qb27/aGtq/2dqZ/9oaWb/aWlm/2lpZP9pZ2P/Z2Rg/2VhXf9jX1v/Yl1a/2JdWv9jXVz/ZV9f/2ZgYv9nYGT/ZV9l/2NdZf9hWmT/X1ll/19ZZ/9hXGz/ZmFz/21oe/90b4P/enaK/315jv8AgQB+/wCDiIn/gIWF/3t/f/91eHj/b3Jx/2psa/9naWf/Z2dk/2dnY/9oZmL/aGZh/2hkX/9mYVz/ZF5a/2JcV/9hWlb/YVpX/2JbWf9kXVz/Zl5g/2ZfYv9mXmT/ZF1k/2FbZP9gWWX/YFpn/2JcbP9nYnP/bml7/3Vwg/97dor/fnqO/wCBAH7/AISHh/+BhIP/fH5+/3Z3dv9wcW//a2xp/2loZf9oZmP/aGZh/2lmYf9pZV//aGNd/2dhW/9kXlj/YltW/2JaVf9iWlb/ZFtZ/2ZdXP9oYGD/amFj/2lhZv9oYGb/Zl5n/2RdaP9lXmr/Z2Bv/2xldv9ybH7/eXOG/355jP+CfJD/AIEAfv8AhoaF/4ODgv9+fnz/eHh1/3Nxbv9ubGn/bGll/2toY/9sZ2H/bGdh/2xmX/9rZF3/amJb/2dfWP9lXFb/ZVtV/2VcV/9nXlr/amFe/21kY/9vZmf/cGdq/29ma/9uZWz/bGRu/2xkcP9uZ3T/cmx7/3hygv9/eIr/hH6Q/4eBlP8AgQB+/wCJh4T/hoSB/4F/e/98eXX/dnNu/3Nuaf9wbGb/cGpk/3FqY/9xamL/cWlh/3BnX/9uZVz/bGJZ/2pfV/9pXlf/al9Z/21iXP9xZmL/dGln/3dtbP95bnD/eG5y/3dtc/92bXX/dW13/3dve/97c4D/gHmH/4V/jv+KhJT/jYaX/wCBAH7/AIyIg/+JhYD/hYB7/4B7df97dm//eHJq/3ZvZ/92b2b/d29l/3hvZf94bmP/dmxh/3RpXv9xZlv/b2NZ/29iWf9wZFv/c2dg/3hsZv98cGz/gHRy/4J3dv+Cd3n/gXd7/4B2fP9/dn7/gHeB/4N6hv+Hf4z/jISS/5CJl/+Si5r/AIEAfv8Aj4mC/42Gf/+Jgnv/hH11/4B5cP9+dmz/fXRq/310af9+dGn/f3Ro/35zZv99cWT/em1h/3dqXf91aFv/dGdb/3ZoXv96bGP/f3Fp/4R3cf+IfHf/i398/4yAgP+Lf4H/iX6C/4h+hP+Ifob/iYGK/42Ej/+RiJT/lIyZ/5aOm/8AgQB+/wCSi4H/kIh//42Fe/+JgHb/hn1y/4R6b/+DeW3/hHls/4V6bP+Gemv/hXhq/4N2Z/+AcmP/fW5g/3psXf96a13/e21g/39xZf+Fdmz/i310/5CCfP+ThYH/k4eF/5KGhv+QhYf/joSI/42Dif+OhIz/kIeQ/5OKlP+WjZj/l4+a/wCBAH7/AJaMgf+Uin//kYd8/46Ed/+LgHT/in5x/4p+cP+LfnD/jH9v/41/b/+MfW3/iXpq/4Z2Zf+CcmH/f29f/35uXv+AcGH/hHRn/4p6bv+QgXf/lYZ+/5iKhP+ZjIj/mIuJ/5WJif+Th4n/kYaK/5CGi/+Rh47/k4qS/5WMlP+WjZb/AIEAfv8AmY6B/5eMf/+Vinz/koZ5/5CEdf+Pg3P/j4Jz/5GDc/+ShHP/koRy/5GCb/+Ofmz/inpn/4Z1Yv+CcV//gXBf/4NyYf+Hdmf/jXxv/5ODd/+ZiX//nI2F/52Pif+bjor/mIyK/5WJif+Shon/kIWJ/5CGi/+Rh43/komP/5OKkf8AgQB+/wCbkIH/mo6A/5iMff+ViXr/lId3/5OGdf+UhnX/lYd1/5eIdf+Xh3T/lYVx/5KBbf+NfGj/iHdj/4RzYP+DcV//hHNh/4h3Z/+Pfm//lYV3/5uLf/+ej4b/n5CJ/52Piv+ZjIn/lYmI/5GGhv+PhIb/joOH/46EiP+OhIr/j4WL/wCBAH7/AJ2Rgv+cj4D/mo19/5iLev+WiXj/loh3/5eJdv+Zinf/mop3/5qKdv+YiHP/lYNu/49+af+KeGP/hnRf/4RyXv+Fc2H/iXhm/49+bv+WhXf/nIt//5+Qhf+gkYn/no+J/5qMiP+ViIb/kISE/42Cg/+LgIP/i4CE/4uBhf+LgYb/AYEAfv8AnpGC/52QgP+bjn7/mYx7/5iKef+YiXf/mYp3/5uLeP+cjHj/nIt2/5qJc/+WhG//kH9p/4t5Y/+HdF//hXJe/4Z0YP+KeGb/kH5u/5aFd/+cjH//n5CF/6CRiP+ej4n/mYyH/5SHhf+Pg4P/jICB/4p/gf+JfoL/iX+D/4l/g/+LMxNxpORy2gAAAABJRU5ErkJggg==';

    public static function setUpBeforeClass(): void
    {
        $container = static::getContainer();

        /** @var Converter */
        $converter = $container->get('joli_media.converter');

        /** @var LibraryContainer */
        $libraries = $container->get('joli_media.library_container');

        // store the self::COMPLETELY_STORED_MEDIA media and all its variations
        $binary = new Binary('image/jpeg', Format::JPEG->value, BaseTestCase::getFixtureBinaryContent(BaseTestCase::JPEG_FIXTURE_PATH));
        $media = new Media(self::COMPLETELY_STORED_MEDIA, $libraries->getDefault()->getOriginalStorage(), $binary);
        $media->store();

        $converter->convert($media, 'default', 'variation-standard');
        $converter->convert($media, 'default', 'variation-standard-webp');
        $converter->convert($media, 'default', 'variation-large');
        $converter->convert($media, 'default', 'variation-large-webp');
        $converter->convert($media, 'default', 'variation-extra-large');
        $converter->convert($media, 'default', 'variation-extra-large-webp');
        $converter->convert($media, 'default', 'variation-retina');
        $converter->convert($media, 'default', 'variation-retina-2x');

        // store the self::PARTIALLY_STORED_MEDIA media but none of its variations
        $binary = new Binary('image/jpeg', Format::JPEG->value, BaseTestCase::getFixtureBinaryContent(BaseTestCase::JPEG_FIXTURE_PATH));
        $media = new Media(self::PARTIALLY_STORED_MEDIA, $libraries->getDefault()->getOriginalStorage(), $binary);
        $media->store();
        $libraries->getDefault()->deleteAllVariations(self::PARTIALLY_STORED_MEDIA);

        // store the self::PARTIALLY_STORED_MEDIA media in the "auto_generate" library, but none of its variations
        $binary = new Binary('image/jpeg', Format::JPEG->value, BaseTestCase::getFixtureBinaryContent(BaseTestCase::JPEG_FIXTURE_PATH));
        $media = new Media(self::PARTIALLY_STORED_MEDIA, $libraries->get('auto_generate')->getOriginalStorage(), $binary);
        $media->store();
        $libraries->get('auto_generate')->deleteAllVariations(self::PARTIALLY_STORED_MEDIA);

        // store the self::TIFF_MEDIA media
        $binary = new Binary('image/tiff', Format::TIFF->value, BaseTestCase::getFixtureBinaryContent(BaseTestCase::TIFF_FIXTURE_PATH));
        $media = new Media(self::TIFF_MEDIA, $libraries->getDefault()->getOriginalStorage(), $binary);
        $media->store();

        $converter->convert($media, 'default', 'variation-standard');

        // store the self::BROKEN_FILENAME media but none of its variations
        $binary = new Binary('image/jpeg', Format::JPEG->value, BaseTestCase::getFixtureBinaryContent(BaseTestCase::JPEG_FIXTURE_PATH));
        $media = new Media(self::BROKEN_FILENAME, $libraries->getDefault()->getOriginalStorage(), $binary);
        $media->store();
        $libraries->getDefault()->deleteAllVariations(self::BROKEN_FILENAME);
    }

    public static function tearDownAfterClass(): void
    {
        $container = static::getContainer();

        /** @var LibraryContainer */
        $libraries = $container->get('joli_media.library_container');
        $library = $libraries->getDefault();
        $library->getOriginalStorage()->delete(self::COMPLETELY_STORED_MEDIA);
        $library->getOriginalStorage()->delete(self::PARTIALLY_STORED_MEDIA);
        $library->deleteAllVariations(self::PARTIALLY_STORED_MEDIA);
        $library->getOriginalStorage()->delete(self::BROKEN_FILENAME);
        $library->deleteAllVariations(self::BROKEN_FILENAME);

        $library = $libraries->get('auto_generate');
        $library->getOriginalStorage()->delete(self::PARTIALLY_STORED_MEDIA);
        $library->deleteAllVariations(self::PARTIALLY_STORED_MEDIA);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[DataProvider('provideComponentsData')]
    public function testComponents(string $component, array $configuration, string $expected): void
    {
        $rendered = $this->renderTwigComponent(
            name: $component,
            data: $configuration,
        );
        $crawler = new Crawler(\sprintf('<!DOCTYPE html><html><body>%s</body></html>', $rendered));
        $img = $crawler->filterXPath('//body/*')->first();
        $html = preg_replace(['/(\n\s*)+/', '/\s+/'], ['', ' '], $img->outerHtml());

        if ($expected !== $html) {
            echo "\n\n" . $html . "\n\n";
        }

        $this->assertEquals(
            $expected,
            $html,
        );
    }

    public static function provideComponentsData(): \Generator
    {
        yield 'unresolved-media' => [
            Img::class,
            [
                'path' => 'mire.png',
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
            ],
            '<img src="/media/cache/variation-standard/mire.png" loading="lazy" decoding="async" alt="Alternative text">',
        ];
        yield 'existing-media' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-srcset' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => ['variation-standard'],
                'alt' => 'Alternative text',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-srcset-multiple' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => ['variation-standard', 'variation-large', 'variation-extra-large'],
                'alt' => 'Alternative text',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" srcset="/media/cache/variation-standard/circle-pattern.jpg 145w, /media/cache/variation-large/circle-pattern.jpg 800w, /media/cache/variation-extra-large/circle-pattern.jpg 1800w" sizes="145px" width="145" height="109">',
        ];
        yield 'existing-media-auto-srcset' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-retina',
                'alt' => 'Alternative text',
            ],
            '<img src="/media/cache/variation-retina/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" srcset="/media/cache/variation-retina/circle-pattern.jpg 100w, /media/cache/variation-retina-2x/circle-pattern.jpg 200w" sizes="100px" width="100" height="75">',
        ];
        yield 'existing-media-auto-srcset-disabled' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-retina',
                'alt' => 'Alternative text',
                'autoSrcset' => false,
            ],
            '<img src="/media/cache/variation-retina/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" width="100" height="75">',
        ];
        yield 'existing-media-auto-srcset-not-configured' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-auto-srcset-with-skip-auto-dimensions' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-retina',
                'alt' => 'Alternative text',
                'skipAutoDimensions' => true,
            ],
            '<img src="/media/cache/variation-retina/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" srcset="/media/cache/variation-retina/circle-pattern.jpg 100w, /media/cache/variation-retina-2x/circle-pattern.jpg 200w" sizes="100px">',
        ];
        yield 'existing-media-tiff' => [
            Img::class,
            [
                'path' => self::TIFF_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
            ],
            '<img src="/media/cache/variation-standard/tiff-media.26258f1a.jpeg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'partial-existing-media' => [
            Img::class,
            [
                'path' => self::PARTIALLY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
            ],
            // the dimensions are computed from the variation definition
            '<img src="/media/cache/variation-standard/partially-stored-media.jpg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'partial-existing-media-srcset' => [
            Img::class,
            [
                'path' => self::PARTIALLY_STORED_MEDIA,
                'variation' => ['variation-standard'],
                'alt' => 'Alternative text',
            ],
            // the dimensions are computed from the variation definition
            '<img src="/media/cache/variation-standard/partially-stored-media.jpg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'partial-existing-media-srcset-multiple' => [
            Img::class,
            [
                'path' => self::PARTIALLY_STORED_MEDIA,
                'variation' => ['variation-standard', 'variation-large', 'variation-extra-large'],
                'alt' => 'Alternative text',
            ],
            // the srcset variations are not eagerly generated anymore, as the
            // library does not enable must_store_when_generating_url
            '<img src="/media/cache/variation-standard/partially-stored-media.jpg" loading="lazy" decoding="async" alt="Alternative text" srcset="/media/cache/variation-standard/partially-stored-media.jpg 145w, /media/cache/variation-large/partially-stored-media.jpg 800w, /media/cache/variation-extra-large/partially-stored-media.jpg 1800w" sizes="145px" width="145" height="109">',
        ];
        yield 'auto-generate-partial-media-srcset-multiple' => [
            Img::class,
            [
                'path' => self::PARTIALLY_STORED_MEDIA,
                'library' => 'auto_generate',
                'variation' => ['variation-standard', 'variation-large'],
                'alt' => 'Alternative text',
            ],
            // the library enables must_store_when_generating_url, so the srcset
            // variations are generated when their URL is generated
            // the library enables the average_color placeholder
            '<img src="/media-auto-generate/cache/variation-standard/partially-stored-media.jpg" loading="lazy" decoding="async" alt="Alternative text" data-joli-media-placeholder="average_color" style="background-color:#817d7b" srcset="/media-auto-generate/cache/variation-standard/partially-stored-media.jpg 145w, /media-auto-generate/cache/variation-large/partially-stored-media.jpg 800w" sizes="145px" width="145" height="109">',
        ];
        yield 'auto-generate-placeholder-disabled' => [
            Img::class,
            [
                'path' => self::PARTIALLY_STORED_MEDIA,
                'library' => 'auto_generate',
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'placeholder' => false,
            ],
            '<img src="/media-auto-generate/cache/variation-standard/partially-stored-media.jpg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-priority' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'priority' => true,
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="eager" decoding="async" fetchpriority="high" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-priority-with-explicit-attributes' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'priority' => true,
                'loading' => 'lazy',
                'fetchpriority' => 'low',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" fetchpriority="low" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-placeholder-thumbhash' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'placeholder' => 'thumbhash',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" data-joli-media-placeholder="thumbhash" style="background-image:url(' . self::THUMBHASH_DATA_URL . ');background-size:cover;background-position:center;background-repeat:no-repeat" width="145" height="109">',
        ];
        yield 'existing-media-placeholder-average-color' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'placeholder' => 'average_color',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" data-joli-media-placeholder="average_color" style="background-color:#817d7b" width="145" height="109">',
        ];
        yield 'existing-media-placeholder-with-style' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'placeholder' => 'average_color',
                'style' => 'aspect-ratio: calc(30 / 10)',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" data-joli-media-placeholder="average_color" style="background-color:#817d7b;aspect-ratio: calc(30 / 10)" width="145" height="109">',
        ];
        yield 'existing-media-placeholder-skipped-by-priority' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'placeholder' => 'thumbhash',
                'priority' => true,
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="eager" decoding="async" fetchpriority="high" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-placeholder-not-configured' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'placeholder' => true,
            ],
            // the "default" library has no placeholder
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-with-skip-auto-dimensions' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'skipAutoDimensions' => true,
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async">',
        ];
        yield 'existing-media-with-class' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'class' => 'img-class',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" class="img-class" width="145" height="109">',
        ];
        yield 'existing-media-with-width' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'width' => 200,
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" width="200">',
        ];
        yield 'existing-media-with-width-height' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'width' => 200,
                'height' => 200,
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" width="200" height="200">',
        ];
        yield 'existing-media-with-loading-decoding' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'loading' => false,
                'decoding' => false,
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" alt="Alternative text" width="145" height="109">',
        ];
        yield 'existing-media-with-aspect-ratio' => [
            Img::class,
            [
                'path' => self::COMPLETELY_STORED_MEDIA,
                'variation' => 'variation-standard',
                'alt' => 'Alternative text',
                'style' => 'aspect-ratio: calc(30 / 10)',
            ],
            '<img src="/media/cache/variation-standard/circle-pattern.jpg" loading="lazy" decoding="async" alt="Alternative text" style="aspect-ratio: calc(30 / 10)" width="145" height="109">',
        ];
        yield 'existing-media-variation-cannot-be-read' => [
            Img::class,
            [
                'path' => self::BROKEN_FILENAME,
                'variation' => 'variation-standard',
            ],
            '<img src="/media/cache/variation-standard/some/%20filename.jpg" loading="lazy" decoding="async" width="145" height="109">',
        ];
        yield 'existing-media-variation-cannot-be-read-srcset' => [
            Img::class,
            [
                'path' => self::BROKEN_FILENAME,
                'variation' => ['variation-standard'],
            ],
            '<img src="/media/cache/variation-standard/some/%20filename.jpg" loading="lazy" decoding="async" width="145" height="109">',
        ];
        yield 'existing-media-variation-cannot-be-read-srcset-multiple' => [
            Img::class,
            [
                'path' => self::BROKEN_FILENAME,
                'variation' => ['variation-standard', 'variation-large', 'variation-extra-large'],
            ],
            // the srcset variations are not eagerly generated anymore, as the
            // library does not enable must_store_when_generating_url
            '<img src="/media/cache/variation-standard/some/%20filename.jpg" loading="lazy" decoding="async" srcset="/media/cache/variation-standard/some/%20filename.jpg 145w, /media/cache/variation-large/some/%20filename.jpg 800w, /media/cache/variation-extra-large/some/%20filename.jpg 1800w" sizes="145px" width="145" height="109">',
        ];
        yield 'non-existing-media-variation' => [
            Img::class,
            [
                'path' => self::NON_EXISTING_FILENAME,
                'variation' => 'variation-standard',
            ],
            '<img src="/media/cache/variation-standard/some%5C%20filename%5C%20that%5C%20does%5C%20not%5C%20exist.jpg" loading="lazy" decoding="async">',
        ];
        yield 'non-existing-media-srcset' => [
            Img::class,
            [
                'path' => self::NON_EXISTING_FILENAME,
                'variation' => ['variation-standard'],
            ],
            '<img src="/media/cache/variation-standard/some%5C%20filename%5C%20that%5C%20does%5C%20not%5C%20exist.jpg" loading="lazy" decoding="async">',
        ];
        yield 'non-existing-media-srcset-multiple' => [
            Img::class,
            [
                'path' => self::NON_EXISTING_FILENAME,
                'variation' => ['variation-standard', 'variation-large', 'variation-extra-large'],
            ],
            '<img src="/media/cache/variation-standard/some%5C%20filename%5C%20that%5C%20does%5C%20not%5C%20exist.jpg" loading="lazy" decoding="async">',
        ];
    }

    public function testNonResolvedMedia(): void
    {
        $nonResolvedMedia = new NullMedia(
            self::NON_EXISTING_FILENAME,
            $this->originalStorage
        );
        $cases = [
            'non-resolved-media' => [
                [
                    'media' => $nonResolvedMedia,
                ],
                '<img src="/media/original/some/%20filename/%20that/%20does/%20not/%20exist.jpg" loading="lazy" decoding="async">',
            ],
            'non-resolved-media-variation' => [
                [
                    'media' => $nonResolvedMedia,
                    'variation' => 'variation-standard',
                ],
                '<img src="/media/cache/variation-standard/some%5C%20filename%5C%20that%5C%20does%5C%20not%5C%20exist.jpg" loading="lazy" decoding="async">',
            ],
        ];

        foreach ($cases as [$configuration, $expected]) {
            $this->testComponents(Img::class, $configuration, $expected);
        }
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }
}
