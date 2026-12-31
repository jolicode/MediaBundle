Configuring variations
======================

.. meta::
    :description: Configure media variations in JoliMediaBundle: output format, transformers, pixel ratios, automatic AVIF and WebP formats, SVG rasterization, processors and voters.

Variations describe the multiple versions of a media file. For example, you might want to generate a thumbnail of an image, or a cropped version, or convert the original image to an alternative format. Variations are defined in the configuration file of JoliMediaBundle.

For example:

.. code-block:: yaml

    admin:
        format: webp
        transformers:
            resize:
                width: 200
                height: 150
                mode: outside
            heighten:
                height: 600

The above configuration defines a *variation* that will output WebP files that are 600px tall.

First, it resizes the images in order to generate a new, non distorted image, able to contain a 200x150 box. If the original image is smaller than 200x150, it will be expanded. If the original image is larger than 200x150, it will be downsized to exactly contain the 200x150 box.

The heighten transformer will then ensure that the image is 600 pixels tall, upscaling it if required.

This detailed transformation plan is actually processed in only one step, when possible (i.e., The image is not resized **then** heightened, but resized and heightened in one go). The `debug tooling <../misc-features/debug-tooling.rst>`_ offered by the bundle can provide information about the processing steps that have actually been performed.

Configuration options
---------------------

Variations expose some configuration options that can be used to customize their behavior:

auto_formats
~~~~~~~~~~~~

This is a list of formats (``avif`` and ``webp`` are supported) the variation is automatically duplicated into, in addition to its own format.

For each listed format that differs from the variation format, a new variation is created with the same name as the original one, suffixed with the format: ``thumbnail.webp`` for a variation named ``thumbnail``, whose URLs use the ``thumbnail-webp`` slug. If ``pixel_ratios`` are also configured, the ``@2x`` variations are duplicated as well, as ``thumbnail@2x.webp``.

The `twig:joli:Picture <../misc-features/twig-components.rst>`_ component outputs one ``<source>`` tag per alternative format, in the configured order, so that browsers pick the first format they support. List the most efficient format first: ``[avif, webp]`` serves AVIF to the browsers that support it, WebP to the others, and the variation own format to the rest.

.. code-block:: yaml

    joli_media:
        libraries:
            example_library:
                auto_formats: [avif, webp]
                variations:
                    thumbnail:
                        transformers:
                            thumbnail:
                                width: 100
                                height: 100
                    # opts out of the library-level setting
                    original_format_only:
                        auto_formats: []

If ``auto_formats`` is not defined in a variation, the value of the ``auto_formats`` option defined in the library configuration is used instead. An empty list disables the alternative formats for the variation.

.. caution::

    AVIF variations are produced by the ``imagine`` processor, which needs an AVIF-capable driver: an ``imagick`` extension built with ``libheif`` and an AV1 encoder, or a ``gd`` extension built with ``libavif``. Run the ``joli:media:debug:processors`` `command <../misc-features/commands.rst>`_ to check that AVIF is listed among the output formats of the processor before enabling it: when no processor can output a listed format, the variation has no alternative in this format, and the components output no ``<source>`` tag for it. Encoding AVIF is also several times slower than WebP: consider the `must_store_when_creating_media`_ setting or the ``joli:media:convert`` command to generate the variations ahead of time.

.. note::

    The ``enable_auto_webp`` boolean option, at the library and variation levels, is deprecated since 0.13.0: ``enable_auto_webp: true`` is the same as ``auto_formats: [webp]``, and ``enable_auto_webp: false`` on a variation the same as ``auto_formats: []``.

format
~~~~~~

This is a string that defines the format of the variation. If not set, the original format of the media will be used. If set to "webp", for example, the variation will be generated in WebP format. It cannot be set to "svg": SVG is an input-only format, which the variations `rasterize <processors.rst#rasterizing-svg-images>`_ into PNG when they do not define a format.

.. tip::

    There are chances that, for compatibility reasons, you want to keep the original image format. In this case, you can omit the ``format`` key in the variation configuration. If you wish to generate variations both in the original format and in WebP format, you can define two variations with the same transformers, one without the ``format`` key, and one with the ``format`` key set to ``webp``. A better alternative, however, is to use the ``auto_formats`` configuration directive above, which will automatically generate the additional WebP variation.

must_store_when_generating_url
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

This is a boolean that defines whether the variation file must be generated and stored when its URL is generated - see the `URL generation documentation <../misc-features/url-generation.rst>`_.

If not defined (or set to ``null``), the value of the ``must_store_when_generating_url`` option defined in the library ``cache`` configuration is used instead. Setting it explicitly to ``true`` or ``false`` overrides the library-level value for this variation only. The variation clones (the ``@2x`` pixel-ratio variations and the automatic alternative formats) inherit the value of the variation they are cloned from.

.. code-block:: yaml

    joli_media:
        libraries:
            default:
                cache:
                    # ...
                    must_store_when_generating_url: false
                variations:
                    thumbnail:
                        # this variation is generated as soon as its URL is generated,
                        # even though the library does not enable the setting
                        must_store_when_generating_url: true
                        transformers:
                            # ...

must_store_when_creating_media
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

This is a boolean that defines whether the variation file must be generated and stored as soon as a media is created or moved - see the `URL generation documentation <../misc-features/url-generation.rst#generating-the-variation-files-when-a-media-is-created>`_.

If not defined (or set to ``null``), the value of the ``must_store_when_creating_media`` option defined in the library ``cache`` configuration is used instead. Setting it explicitly to ``true`` or ``false`` overrides the library-level value for this variation only. The variation clones (the ``@2x`` pixel-ratio variations and the automatic alternative formats) inherit the value of the variation they are cloned from.

.. code-block:: yaml

    joli_media:
        libraries:
            default:
                cache:
                    # ...
                    must_store_when_creating_media: false
                variations:
                    hero:
                        # this variation is generated as soon as a media is created,
                        # even though the library does not enable the setting
                        must_store_when_creating_media: true
                        transformers:
                            # ...

generate_asynchronously
~~~~~~~~~~~~~~~~~~~~~~~

This is a boolean that defines whether the variation file is generated in the background, through Symfony Messenger - see the `URL generation documentation <../misc-features/url-generation.rst#generating-the-variation-files-in-the-background>`_.

If not defined (or set to ``null``), the value of the ``generate_asynchronously`` option defined in the library ``cache`` configuration is used instead. Setting it explicitly to ``true`` or ``false`` overrides the library-level value for this variation only. The variation clones (the ``@2x`` pixel-ratio variations and the automatic WebP alternatives) inherit the value of the variation they are cloned from.

pixel_ratios
~~~~~~~~~~~~

This setting is useful to easily generate images that are optimized for high-DPI screens (e.g., Retina displays).

This is an array of integers that defines the pixel ratios for which the variation can be generated. When enabled, the variation will be duplicated for each pixel ratio defined in this array, and it will create new variations with the same name as the original one, suffixed with "``@{ratio}x``".

For example, if you define a variation named "``thumbnail``" and set this option to ``[1, 2]``, it will duplicate the variation for pixel ratios 2x, in addition to the 1x version. Two variations will be available: "``thumbnail``" (for the 1x version) and "``thumbnail@2x``" (for the 2x version). You'll be able to explicitly request either variation. If the ``auto_formats`` option lists ``webp``, the WebP versions will also be generated, resulting in four variations: "``thumbnail``", "``thumbnail@2x``", "``thumbnail.webp``" and "``thumbnail@2x.webp``".

If you use the `twig:joli:Img <../misc-features/twig-components.rst>`_ or `twig:joli:Picture <../misc-features/twig-components.rst>`_ component with this ``thumbnail`` variation, the generated HTML markup will include all the derived variations in a ``srcset`` attribute, so that the correct pixel-ratio version is used by devices with higher pixel-density screens. You do not have to name the derived variations: they are found from the definition of the variation you asked for. Set the ``autoSrcset`` attribute of the component to ``false`` to opt out.

If ``pixel_ratios`` is not defined in a variation, the value of the ``pixel_ratios`` option defined in the library configuration is used instead.

post_processors
~~~~~~~~~~~~~~~

This allows to override the post-processor options for the variation. This is useful if you want to apply different post-processing options to a variation than the ones defined in the library configuration. The post-processor options are defined in the `post-processors <post-processors.rst>`_ documentation.

processors
~~~~~~~~~~

This allows to override the processor options for the variation. This is useful if you want to apply different processing options to a variation than the ones defined in the library configuration. The processor options are defined in the `processors <processors.rst>`_ documentation.

rasterize_svg
~~~~~~~~~~~~~

This is a boolean that defines whether the variation rasterizes the SVG media into PNG, WebP, AVIF, JPEG or GIF images - see the `SVG rasterization documentation <processors.rst#rasterizing-svg-images>`_. When it is ``false``, the variation is not generated for the SVG media, and the Twig components output the original SVG instead.

If not defined (or set to ``null``), the value of the ``rasterize_svg`` option defined in the library configuration is used instead. Setting it explicitly to ``true`` or ``false`` overrides the library-level value for this variation only. The variation clones (the ``@2x`` pixel-ratio variations and the automatic alternative formats) inherit the value of the variation they are cloned from.

.. code-block:: yaml

    joli_media:
        libraries:
            default:
                rasterize_svg: false
                variations:
                    email_logo:
                        # this variation rasterizes the SVG media,
                        # even though the library does not enable the setting
                        rasterize_svg: true
                        format: png
                        transformers:
                            heighten:
                                height: 168

use_rasterizers
~~~~~~~~~~~~~~~

This is a boolean that defines whether the variation applies to the media that a `rasterizer <rasterizers.rst>`_ handles, such as the videos. When it is ``false``, the variation is not generated for these media, and the Twig components output their original file instead.

If not defined (or set to ``null``), the value of the ``use_rasterizers`` option defined in the library configuration, ``true`` by default, is used instead. The variation clones inherit the value of the variation they are cloned from. See `Keeping a variation for the images <rasterizers.rst#keeping-a-variation-for-the-images>`_.

transformers
~~~~~~~~~~~~

This is an array of transformers that will be applied sequentially to the media to generate the variation. Each transformer is defined by its name and its options. Learn more about `the available transformers <transformers.rst>`_ and their options.

voters
~~~~~~

This is an array of voters that will be used to determine if the variation can be applied to a given media. Voters are used to restrict the use of a variation to a subset of media files. Learn more about `the available voters <variation-voters.rst>`_ and their options.

Full example
------------

Here is a full example of a variation configuration:

.. code-block:: yaml

    joli_media:
        libraries:
            example_library:
                variations:
                    profile_picture:
                        auto_formats: [avif, webp]
                        pixel_ratios: [1, 2, 3]
                        post_processors:
                            jpegoptim:
                                options:
                                    strip_all: false
                                    max_quality: 60
                        processors:
                            imagine:
                                options:
                                    jpeg_quality: 99
                        transformers:
                            thumbnail:
                                width: 100
                                height: 100
                        voters:
                            -
                                type: format
                                format: jpg

Here are some explanations about this configuration:

- ``auto_formats: [avif, webp]``: this will generate the variation in AVIF and WebP formats, in addition to the original format. In other words, you can explicitly request the ``profile_picture.avif`` and ``profile_picture.webp`` variations. If you use the `twig:joli:Picture <../misc-features/twig-components.rst>`_ component, the AVIF version will be automatically used by browsers that support it, and the WebP one by the others.
- ``pixel_ratios: [1, 2, 3]``: this will generate the variation for pixel ratios 2x and 3x in addition to the 1x version. In other words, you can explicitly request the ``profile_picture@2x`` and ``profile_picture@3x`` variations. If you use the `twig:joli:Picture <../misc-features/twig-components.rst>`_ component, the correct pixel-ratio version will be automatically used by browsers that support it.
- ``post_processors``: this will optimize the JPEG images using jpegoptim with a maximum quality of 60.
- ``processors``: this will ensure that, if the Imagine processor is used, it will use a JPEG quality of 99.
- ``transformers``: this will crop the images to fit within a 100x100 box at 1x scale (so, the 2x and 3x versions will respectively generate 200x200 and 300x300 images).
- ``voters``: this will ensure that the variation will only be applied to JPEG images, as defined by the "format" voter.
