Rasterizers
===========

.. meta::
    :description: Generate image variations from the media that no processor can read with the JoliMediaBundle rasterizers: video thumbnails with ffmpeg, and your own rasterizers.

The `processors <processors.rst>`_ only read images. A *rasterizer* turns a media that none of them can read, such as a video, into an image. The `variations <variations.rst>`_ of the media are then generated from this image, as they are for any picture: prepared by the `pre-processors <pre-processors.rst>`_, resized and cropped by the `transformers <transformers.rst>`_, converted by the processors and optimized by the `post-processors <post-processors.rst>`_.

The bundle provides a rasterizer for the videos, which is disabled by default. You can also `write your own <#writing-a-rasterizer>`_, for the PDF documents for instance.

.. note::

    The SVG images are not handled by a rasterizer: the ``imagine`` processor reads them itself, for the variations that enable the ``rasterize_svg`` setting - see `Rasterizing SVG images <processors.rst#rasterizing-svg-images>`_. A rasterizer is only used for the formats that no processor reads.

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
                position: 1.0
                formats: [3g2, 3gp, asf, avi, flv, m4v, mkv, mov, mp4, mpeg, mpg, ogv, webm, wmv]
                process_timeout: ~

- ``binary`` is the path of the ffmpeg binary. It defaults to the ``JOLI_MEDIA_FFMPEG_BINARY`` environment variable, which is ``/usr/bin/ffmpeg`` when it is not set. See the `dependencies documentation <../getting-started/dependencies-and-tooling.rst>`_ to install ffmpeg.
- ``position`` is the position of the extracted frame, in seconds. The first frames of a video are often black or a fade-in, hence the default of one second. The first frame is used for the videos that are shorter than this position.
- ``formats`` lists the formats of the videos to rasterize, as extensions. The format of a media is the extension that matches its MIME type, and the playlist formats are left out on purpose - see the `security considerations <#security>`_.
- ``process_timeout`` is the timeout of each ffmpeg run, in seconds. It defaults to the global ``joli_media.process_timeout`` setting, and ``0`` disables it. A video shorter than ``position`` is submitted twice, so its rasterization may take up to twice this timeout. Copying the video to the temporary directory is not subject to it.

The frame is extracted from the first video track, at the size of the video, as a JPEG image of high quality. It honors the rotation stored in the metadata of the video: a video shot in portrait with a phone gives a portrait image. The codecs that can be read (H.264, HEVC, VP9, AV1...) are those of the installed ffmpeg build.

What a rasterizer changes
-------------------------

A media handled by a rasterizer has variations, like an image:

- every variation of the library applies to it, unless the variation sets ``use_rasterizers: false`` (see below) or its `voters <variation-voters.rst>`_ tell otherwise. A variation that sets no ``format`` outputs the format of the rasterizer - JPEG for the videos - and the other ones convert the image to their own format;
- ``Resolver::isMediaProcessable()`` and ``Resolver::isPathProcessable()`` answer ``true`` for it - see the `URL generation documentation <../misc-features/url-generation.rst#knowing-whether-a-media-has-variations>`_;
- the ``joli_media_url`` Twig filter and the ``joli:Img`` and ``joli:Picture`` `Twig components <../misc-features/twig-components.rst>`_ output the URL of the variation when they are given a variation, instead of the URL of the original file;
- the `admin bridges <../bridges/index.rst>`_ display its thumbnail in the media library and in the media picker, instead of an icon, and use it as the poster of the video players.

The original file is left untouched, and its own URL still points at it.

.. caution::

    Enabling a rasterizer changes the URL that the ``joli_media_url`` filter returns for a variation of these media: a template that used it as the ``src`` of a ``<video>`` tag now receives an image. Use the URL of the media itself, ``joli_media_url`` without a variation, for the video file.

The following template displays the thumbnail of a video, then plays the video with its frame as a poster:

.. code-block:: html+twig

    <twig:joli:Img path="{{ product.video }}" variation="thumbnail" alt="{{ product.name }}"/>

    <video controls preload="none" poster="{{ product.video|joli_media_url('thumbnail') }}">
        <source src="{{ product.video|joli_media_url }}" type="{{ (product.video|joli_media).mimeType }}">
    </video>

With the default storage strategy, the file of a video variation is named after the path of the video and the format of the variation, as the variation of a video is not a video: the ``thumbnail`` variation of ``trailers/teaser.mp4`` is stored as ``thumbnail/trailers/teaser.<hash>.jpeg``. This is also how the bundle names the variations of the images it converts to another format.

Keeping a variation for the images
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

The ``use_rasterizers`` setting, on a library or on a variation, tells whether the variations apply to the media that a rasterizer handles. It is ``true`` by default, and a variation can override the value of its library. The variations that the `admin bridges <../bridges/index.rst>`_ add to the library always apply to the videos, to display their thumbnail:

.. code-block:: yaml

    joli_media:
        libraries:
            default:
                use_rasterizers: false
                variations:
                    # applies to the images only
                    large:
                        transformers:
                            resize: { width: 1920 }
                    # applies to the videos too
                    thumbnail:
                        use_rasterizers: true
                        transformers:
                            thumbnail: { width: 300, height: 200 }

The `auto_formats <variations.rst#auto-formats>`_ and `pixel ratios <../misc-features/srcset.rst>`_ multiply the files generated for each video too: keeping the variations that do not need a video thumbnail away from them saves storage and generation time.

A variation can also be restricted to some formats with a `variation voter <variation-voters.rst>`_. The following one only applies to the MP4, QuickTime and WebM videos:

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
                                    - { type: format, format: mov }
                                    - { type: format, format: webm }

Performance
-----------

ffmpeg needs a file it can seek into, so the rasterizer copies the video from the storage of the library to a private folder of the temporary directory of the system, without loading it in memory, and removes this copy when it is done. With a remote storage, this is a download of the whole video. Each variation generated on demand, when its URL is first requested, is a separate request: it downloads the video and runs ffmpeg again. Hence the following advice:

- generate the variations of the videos when they are uploaded, with the ``must_store_when_creating_media`` setting, and `in the background <../misc-features/url-generation.rst#generating-the-variation-files-in-the-background>`_ with ``generate_asynchronously``. This is the recommended setup for the videos, not a mere optimization: the variations generated in a row, as these settings do, share a single extraction, and no web request waits for ffmpeg;
- after enabling the rasterizer on a library that already holds videos, generate their variations with the ``joli:media:batch-convert`` `command <../misc-features/commands.rst>`_, before the pages display them;
- install the `symfony/lock <https://symfony.com/doc/current/components/lock.html>`_ component: the variations of a video are then generated one at a time, and the requests that ask for its other variations wait rather than copying the video and running ffmpeg too. With several servers, configure a lock store that they share, such as Redis or a database, in the ``framework.lock`` setting. Without this component, nothing limits the number of ffmpeg processes that concurrent requests start;
- keep the variations that do not need a video thumbnail away from the videos, with ``use_rasterizers: false``;
- the temporary directory must have room for the largest video. A ``filesize`` `voter <variation-voters.rst>`_ keeps the larger videos away from a variation.

ffmpeg runs on a single thread, so that a rasterization does not take all the cores of the server.

.. note::

    The bundle reads the uploaded files in memory when they are stored, whatever their type. Uploading large videos through the admin bridges needs a PHP ``memory_limit`` in proportion, even though generating their variations does not.

The pixel dimensions of a video are not known before its frame is extracted. The ``joli:Img`` component therefore outputs the ``width`` and ``height`` attributes of a video variation only once this variation is stored. The ``average_color`` and ``thumbhash`` `placeholders <../misc-features/twig-components.rst>`_ are not computed for the videos.

When a rasterization fails
--------------------------

A media that cannot be rasterized - a corrupted video, a file holding no video track, or a video that ffmpeg takes too long to read - is remembered, so that it is not copied and submitted to ffmpeg again each time its thumbnail is displayed:

- ``Resolver::isMediaProcessable()`` then answers ``false`` for it: the admin bridges display an icon instead of its thumbnail, its variations are no longer generated, and their URLs answer a 404;
- the failure is remembered until the media is replaced, for a day, or for an hour when ffmpeg timed out. The failures are stored in the ``joli_media.rasterization_failure_cache`` pool: clear it to submit the media again sooner, with ``php bin/console cache:pool:clear joli_media.rasterization_failure_cache``;
- the failure is logged as an error, and the conversion throws an ``UnprocessableMediaException``, which `Messenger <../misc-features/url-generation.rst#generating-the-variation-files-in-the-background>`_ does not retry.

A failure that does not depend on the media, such as a missing ffmpeg binary, a full temporary directory, or an ffmpeg process killed by the system, is not remembered: the media is submitted again on the next attempt, and Messenger retries the message. Run the ``joli:media:debug:processors`` command to check that ffmpeg can be executed.

A thumbnail displayed before its first attempt shows a broken image if the video cannot be read: it is displayed as an icon from then on.

Security
--------

The rasterizer runs ffmpeg on the files your users upload, and decoding a video is a complex operation: keep ffmpeg up to date, as you do for the other image processing tools.

The rasterizer limits what ffmpeg is allowed to do:

- it only reads the copy of the video, through the ``file`` protocol alone, and it never receives the name the user gave to the file;
- ffmpeg guesses the format of a file from its content, not from its extension or MIME type: a file stored as ``video.mp4`` may be a list of other files to read. The rasterizer therefore only lets ffmpeg read the video containers listed in ``VideoRasterizer::DEMUXERS`` (MP4 and QuickTime, Matroska and WebM, AVI, FLV, ASF, MPEG program and transport streams, Ogg), whatever the ``formats`` setting;
- the default ``formats`` hold no playlist format, such as ``m3u8``. Do not add them to this list.

Writing a rasterizer
--------------------

A rasterizer is a service that implements the ``JoliCode\MediaBundle\Rasterizer\RasterizerInterface`` interface. With the autoconfiguration of Symfony, there is nothing else to register: the service is tagged ``joli_media.rasterizer``, and used for the media it supports. Without autoconfiguration, tag the service with ``joli_media.rasterizer``.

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

        public function getSupportedFormats(): array
        {
            return ['pdf'];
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

        public function supportsFormat(string $format): bool
        {
            return 'pdf' === $format;
        }

        private function renderFirstPage(string $pdf): string
        {
            // render the page with Ghostscript, pdftoppm, the Imagick extension...
            throw new \LogicException('Not implemented yet.');
        }
    }

- ``supportsFormat()`` receives the format of a media - the extension that matches its MIME type - or the extension of a path, when the bundle must answer without reaching the storage. It must not read the media. ``getSupportedFormats()`` lists the same formats, for the debug tooling.
- ``getOutputFormat()`` is the format of the image ``rasterize()`` returns. The variations that set no ``format`` are stored in this format.
- ``rasterize()`` returns the image. For large files, read the media with ``$media->readStream()`` rather than with ``getBinary()``, which loads the file in memory.

The bundle calls ``rasterize()`` once for all the variations of a media generated in a row, and remembers its failures as it does for the videos. Throw the exception that matches the failure:

- a ``RasterizationFailedException`` when the media cannot be read: it is remembered for a day;
- a ``RasterizationTimedOutException`` when it takes too long: it is remembered for an hour;
- a ``RasterizerUnavailableException`` when the rasterizer cannot run at all, whatever the media: it is not remembered.

The processors come first: a rasterizer is only used for the media that no processor can read. When several rasterizers support the same format, the one with the highest priority is used: give yours a priority with the ``#[AsTaggedItem(priority: 10)]`` attribute, or the ``priority`` attribute of its tag, to take over the formats of the ``video`` rasterizer.

The ``joli:media:debug:processors`` `command <../misc-features/commands.rst>`_ and the `profiler panel <../misc-features/debug-tooling.rst>`_ list the rasterizers and the formats they read, and tell whether the ffmpeg binary can be executed. Your own rasterizers are listed too, without a check of the binaries they may use.
