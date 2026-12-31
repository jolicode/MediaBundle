Configuration
=============

.. meta::
    :description: Configure JoliMediaBundle in joli_media.yaml: media libraries, default library, pre-processors, processors, post-processors and process timeout.

The bundle can be configured in the ``config/packages/joli_media.yaml`` file with directives under the ``joli_media`` key:

- ``libraries``: defines the media libraries configuration
- ``default_library``: defines the library to use by default
- ``rasterizers``: enables the `rasterizers <../variations/rasterizers.rst>`_, which give variations to the videos
- ``pre_processors``: defines the media pre-processors configuration
- ``processors``: defines the media processors configuration
- ``post_processors``: defines the media post processors configuration
- ``process_timeout``: defines the default timeout of the external processes ran by the processors

Libraries configuration
-----------------------

The ``libraries`` configuration defines where and how the media files are stored. The ``libraries`` configuration node contains the definition of multiple libraries, as there might be in your application several locations where media can be stored - for example, user uploaded profile pictures, product images provided by your internal `Digital asset management <https://en.wikipedia.org/wiki/Digital_asset_management>`_ platform, etc.

.. tip::

    Read more about how JoliMediaBundle stores media files in the `Storage documentation <../storage/storage.rst>`_.

Each library can have its own configuration for the original media and the cache media, as well as the variations that can be created from the original media.

A library is defined by a name and contains the multiple information:

- ``original``: the configuration of the original media storage:

  - the ``flysystem`` key contains the id of a Flysystem service that addresses the location where original media are stored. Flysystem is a filesystem abstraction library that allows you to easily swap out a local filesystem for a remote one. The Flysystem service must be defined in the Symfony configuration. You can either define it by yourself, or use the `league/flysystem-bundle <https://github.com/thephpleague/flysystem-bundle>`_ or `oneup/flysystem-bundle <https://github.com/1up-lab/OneupFlysystemBundle>`_ to ease up the configuration.
  - its ``url_generator``: the configuration of the way URLs should be generated for the media

    - ``strategy``: the strategy to use to generate the URL.
    - ``path``: the path prefix to use for media URLs. Use a trailing slash to have the media URLs generated correctly.

  - ``enable_serve_using_php`` is a boolean (default: ``false``) that enables the ability to serve media files using PHP. By default, for performance reasons, the bundle will not allow serving original media files using PHP. Instead, it is advised to correctly configure the Web server to have media files served as static files. However, there are situations that require media files to be served using PHP (for example, to apply access control). In this case, you can enable this option.
  - ``trash_path``: the path where media files are temporary moved when they are being deleted. If the deletion is not possible (for example, if a listener prevents the deletion), the media file will be restored to its original location. This path is located in the storage and will be hidden in the admin bridges. The path is normalized (leading, trailing and duplicated slashes are removed), and it cannot be empty nor contain a ``.`` or ``..`` segment.

- ``cache``: the configuration of the cache media storage:

  - the ``flysystem`` key contains the id of a Flysystem service that addresses the location where cache media are stored.
  - its ``url_generator``: the configuration of the way URLs should be generated for the media variations
  - ``must_store_when_generating_url`` is a boolean (default: ``false``) that defines whether the media variation must be generated and stored when its URL is generated. If set to ``false``, the media variation will be generated on-the-fly when accessed for the first time. This setting can be overridden for a single variation, using the ``must_store_when_generating_url`` attribute of the variation configuration - the variations that leave it to ``null`` (the default) fall back to this library-level value. Variation clones (the ``@2x`` pixel-ratio variations and the automatic alternative formats) inherit the value of the variation they are cloned from.
  - ``must_store_when_creating_media`` is a boolean (default: ``false``) that defines whether the media variations must be generated and stored as soon as a media is created or moved, instead of on the fly or when their URL is generated - see `Generating the variation files when a media is created <../misc-features/url-generation.rst#generating-the-variation-files-when-a-media-is-created>`_. Like ``must_store_when_generating_url``, it can be overridden for a single variation, and the variation clones inherit the value of the variation they are cloned from.
  - ``generate_asynchronously`` is a boolean (default: ``false``) that defines whether the media variations are generated in the background, through the Messenger bus named in the root-level ``message_bus`` setting - see `Generating the variation files in the background <../misc-features/url-generation.rst#generating-the-variation-files-in-the-background>`_. Like ``must_store_when_generating_url``, it can be overridden for a single variation, and the variation clones inherit the value of the variation they are cloned from.

- ``variations`` that can be created from the original media. See the `Variation configuration <../variations/variations.rst>`_ section for more information
- ``auto_formats`` is a list of formats (default: ``[]``, ``avif`` and ``webp`` are supported) the variations are automatically duplicated into, in addition to their own format. The Twig components output one ``<source>`` tag per format, in this order. See the `Variation configuration <../variations/variations.rst#auto_formats>`_ section for more information. It replaces the ``enable_auto_webp`` boolean, deprecated since 0.13.0
- ``placeholder`` (default: ``none``) enables a placeholder displayed by the Twig components while an image loads: ``average_color`` fills the image box with the average color of the image, ``thumbhash`` with a tiny blurred preview of it. See the `Twig components documentation <../misc-features/twig-components.rst#placeholders>`_
- ``rasterize_svg`` is a boolean (default: ``false``) that lets the variations of the library rasterize the SVG media into PNG, WebP, AVIF, JPEG or GIF images - see the `SVG rasterization documentation <../variations/processors.rst#rasterizing-svg-images>`_. Each variation can override it with its own ``rasterize_svg`` attribute.
- ``use_rasterizers`` is a boolean (default: ``true``) that tells whether the variations of the library apply to the media that a `rasterizer <../variations/rasterizers.rst>`_ handles, such as the videos. Each variation can override it with its own ``use_rasterizers`` attribute.
- ``pixel_ratios``: an array of pixel ratios (default: ``[1]``) that will be applied by default to all variations. For example, if you define a variation named ``thumbnail`` with a width of ``100px``, and the pixel ratios ``[1, 2]``, two variations will be generated: ``thumbnail`` (100px width) and ``thumbnail@2x`` (200px width). You can override this configuration on each variation.

Processors configuration
------------------------

Processors are responsible to apply transformations to the media files. Read the `Processors documentation <../variations/processors.rst>`_ to learn more about how to configure them.

Post-processors configuration
-----------------------------

Post-processors can be used to optimize the media after the transformation. Read the `Post-processors documentation <../variations/post-processors.rst>`_ to learn more about how to configure them.

External processes timeout
--------------------------

Most processors, pre-processors and post-processors call external binaries (``cwebp``, ``gifsicle``, ``exiftool``, etc.) in dedicated processes. The ``process_timeout`` directive defines the default timeout, in seconds, applied to these processes. It defaults to ``60`` seconds, and can be set to ``0`` to disable the timeout:

.. code-block:: yaml

    joli_media:
        process_timeout: 120

This value can be overridden for each processor, pre-processor or post-processor that uses an external binary - see the `Processors <../variations/processors.rst>`_, `Pre-processors <../variations/pre-processors.rst>`_ and `Post-processors <../variations/post-processors.rst>`_ documentation pages.

The configured value is also exposed as the ``joli_media.process_timeout`` container parameter, so it can be re-used in your own service definitions.

Example minimal configuration
-----------------------------

Here is an example minimal configuration that defines one library and one variation. The ``default.original.storage`` and ``default.cache.storage`` Flysystem services must be defined in your application: the `quick start <quick-start.rst>`_ shows how to declare them with ``league/flysystem-bundle``.

.. code-block:: yaml

    joli_media:
        default_library: default
        libraries:
            default:
                original:
                    flysystem: default.original.storage
                    url_generator:
                        path: /media/original/
                cache:
                    flysystem: default.cache.storage
                    url_generator:
                        path: /media/cache/
                    must_store_when_generating_url: false
                variations:
                    product:
                        transformers:
                            resize:
                                width: 200
                                height: 200
                                mode: inside
                                allow_downscale: true
                                allow_upscale: true

To configure the bundle to your needs, you can explore the following configuration sections:

- `Post-processors configuration <../variations/post-processors.rst>`_
- `Processors configuration <../variations/processors.rst>`_
- `Variations configuration <../variations/variations.rst>`_
