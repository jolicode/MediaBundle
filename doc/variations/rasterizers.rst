Rasterizers
===========

.. meta::
    :description: Generate image variations from the media that no processor can read with the JoliMediaBundle rasterizers: video thumbnails with ffmpeg, and your own rasterizers.

The `processors <processors.rst>`_ only read images. A *rasterizer* turns a media that none of them can read, such as a video, into an image. The `variations <variations.rst>`_ of the media are then generated from this image, as they are for any picture: resized and cropped by the `transformers <transformers.rst>`_, converted by the processors and optimized by the `post-processors <post-processors.rst>`_.

The bundle provides a rasterizer for the videos, which is disabled by default. You can also `write your own <#writing-a-rasterizer>`_, for the PDF documents for instance.

The video rasterizer
--------------------

The ``video`` rasterizer extracts a frame of the videos with `ffmpeg <https://ffmpeg.org/>`_. Enable it in the ``rasterizers`` key of the ``joli_media`` configuration:

.. code-block:: yaml

    joli_media:
        rasterizers:
            video: ~

It has the following options, shown here with their default values:

.. code-block:: yaml

    joli_media:
        rasterizers:
            video:
                binary: '%joli_media.binary.ffmpeg%'
                time: 1.0
                formats: [3g2, 3gp, asf, avi, flv, m4v, mkv, mov, mp4, mpeg, mpg, ogv, webm, wmv]
                process_timeout: ~

- ``binary`` is the path of the ffmpeg binary. It defaults to the ``JOLI_MEDIA_FFMPEG_BINARY`` environment variable, which is ``/usr/bin/ffmpeg`` when it is not set. See the `dependencies documentation <../getting-started/dependencies-and-tooling.rst>`_ to install ffmpeg.
- ``time`` is the position of the extracted frame, in seconds. The very first frame of a video is often black, hence the default value. The first frame is used for the videos that are shorter than this position.
- ``formats`` lists the formats of the videos to rasterize. The format of a media is the extension that matches its MIME type, and the playlist formats are left out on purpose - see the `security considerations <#security>`_.
- ``process_timeout`` is the timeout of the ffmpeg process, in seconds. It defaults to the global ``joli_media.process_timeout`` setting, and ``0`` disables it.

The frame is extracted at the size of the video, as a JPEG image, and honors the rotation stored in the metadata of the video: a video shot in portrait with a phone gives a portrait image.

What a rasterizer changes
-------------------------

Once a rasterizer handles a media, this media has variations, like an image:

- every variation of the library applies to it, unless its `voters <variation-voters.rst>`_ tell otherwise. A variation that sets no ``format`` outputs the format of the rasterizer - JPEG for the videos - and the other ones convert the image to their own format;
- ``Resolver::isMediaProcessable()`` and ``Resolver::isPathProcessable()`` answer ``true`` for it - see the `URL generation documentation <../misc-features/url-generation.rst#knowing-whether-a-media-has-variations>`_;
- the ``joli_media_url`` Twig filter and the ``joli:Img`` and ``joli:Picture`` `Twig components <../misc-features/twig-components.rst>`_ output the URL of the variation when they are given one, instead of the URL of the original file;
- the `admin bridges <../bridges/index.rst>`_ display its thumbnail in the media library and in the media picker, instead of an icon, and use it as the poster of the video players.

The original file is left untouched, and its own URL still points at it.

As the variation of a video is not a video, its file is named after the path of the video and the format of the variation: the ``thumbnail`` variation of ``trailers/teaser.mp4`` is stored as ``thumbnail/trailers/teaser.<hash>.jpeg``. This is also how the bundle names the variations of the images it converts to another format.

A variation can be restricted to the videos, or kept for the images, with a `variation voter <variation-voters.rst>`_:

.. code-block:: yaml

    joli_media:
        libraries:
            default:
                variations:
                    video_poster:
                        transformers:
                            resize:
                                width: 1280
                                height: 720
                                mode: inside
                        voters:
                            -
                                type: oneOf
                                voters:
                                    - { type: format, format: mp4 }
                                    - { type: format, format: webm }

Performance
-----------

ffmpeg needs a file it can seek into, so the rasterizer copies the video from the storage of the library to the temporary directory of the system, without loading it in memory, and removes this copy when it is done. With a remote storage, this is a download of the whole video. Several consequences follow:

- generate the variations of the videos ahead of the first display, with the ``must_store_when_creating_media`` setting, preferably `in the background <../misc-features/url-generation.rst#generating-the-variation-files-in-the-background>`_ with ``generate_asynchronously``. The variations that are generated in a row, as these settings do, share a single extraction;
- the temporary directory must have room for the largest video. A ``filesize`` `voter <variation-voters.rst>`_ keeps the larger videos away from a variation;
- a video that ffmpeg cannot read is remembered for a day, or until the file changes, so that it is not copied and submitted to ffmpeg again each time its thumbnail is displayed. A timeout is not remembered.

.. note::

    The bundle reads the uploaded files in memory when they are stored, whatever their type. Uploading large videos through the admin bridges needs a PHP ``memory_limit`` in proportion, even though generating their variations does not.

The pixel dimensions of a video are not known before its frame is extracted. The ``joli:Img`` component therefore outputs the ``width`` and ``height`` attributes of a video variation only once this variation is stored.

Security
--------

The rasterizer runs ffmpeg on the files your users upload, and decoding a video is a complex operation: keep ffmpeg up to date, as you do for the other image processing tools.

The rasterizer limits what ffmpeg is allowed to do: it only reads the copy of the video, through the ``file`` protocol alone, and it never receives the name the user gave to the file. Some media formats are lists of other files or URLs rather than videos, which ffmpeg would read in turn: this is why the default ``formats`` hold no playlist format (``m3u8``, ``mxu``...). Do not add them to this list.

Writing a rasterizer
--------------------

A rasterizer is a service that implements the ``JoliCode\MediaBundle\Rasterizer\RasterizerInterface`` interface. With the autoconfiguration of Symfony, there is nothing else to register: the service is tagged ``joli_media.rasterizer``, and used for the media it supports.

The following rasterizer makes the first page of the PDF documents the image their variations are generated from::

    namespace App\Media\Rasterizer;

    use JoliCode\MediaBundle\Binary\Binary;
    use JoliCode\MediaBundle\Exception\RasterizationFailedException;
    use JoliCode\MediaBundle\Model\Format;
    use JoliCode\MediaBundle\Model\Media;
    use JoliCode\MediaBundle\Rasterizer\RasterizerInterface;

    class PdfRasterizer implements RasterizerInterface
    {
        public function getName(): string
        {
            return 'pdf';
        }

        public function getOutputFormat(): Format
        {
            return Format::PNG;
        }

        public function rasterize(Media $media): Binary
        {
            try {
                $image = $this->renderFirstPage($media->getBinary()->getContent());
            } catch (\Throwable $e) {
                throw new RasterizationFailedException($media, $this->getName(), $e->getMessage(), $e);
            }

            return new Binary('image/png', 'png', $image, $media->getPath());
        }

        public function supports(string $format): bool
        {
            return 'pdf' === $format;
        }

        private function renderFirstPage(string $pdf): string
        {
            // with Ghostscript, pdftoppm, the Imagick extension...
        }
    }

- ``supports()`` receives the format of a media - the extension that matches its MIME type - or the extension of a path, when the bundle must answer without reaching the storage. It must not read the media.
- ``getOutputFormat()`` is the format of the image ``rasterize()`` returns. The variations that set no ``format`` are stored in this format.
- ``rasterize()`` returns the image, and throws a ``RasterizationFailedException`` when it cannot: the variation is then not generated, and its URL answers a 404. For large files, read the media with ``$media->getStorage()->readStream($media->getPath())`` rather than with ``getBinary()``, which loads the file in memory.

The processors come first: a rasterizer is only used for the media that no processor can read. When several rasterizers support the same format, the first one registered is used.

The ``joli:media:debug:processors`` `command <../misc-features/commands.rst>`_ and the `profiler panel <../misc-features/debug-tooling.rst>`_ list the rasterizers, and tell whether the ffmpeg binary can be executed.
