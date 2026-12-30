Twig components
===============

.. meta::
    :description: Display media in Symfony templates with the JoliMediaBundle Twig components: img, picture and video tags, srcset, lazy loading and modern image formats.

The bundle provides a set of Twig components to display media in your templates using HTML best practices.

``<img>`` tag
-------------

The ``img`` tag is the most common way to display images in HTML. The bundle provides a Twig component to generate the ``img`` tag with the correct ``src`` attribute depending on the media and the variation you want to display.

.. code-block:: html+twig

    <twig:joli:Img
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
    />

This outputs an ``img`` tag with the correct ``src`` attribute and default settings:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/example-image.png"
        alt="Alternative text"
        width="200"
        height="200"
        loading="lazy"
        decoding="async"
    >

If the image is stored in the default library, you can omit the ``library`` attribute, the component will use the default library. If, however, the image is stored in a different library, you can specify the library name:

.. code-block:: html+twig

    <twig:joli:Img
        path="example-image.png"
        variation="variation_name"
        library="library_name"
        alt="Alternative text"
    />

As you can see, the image width and height are automatically set to the media file intrinsic dimensions. The ``loading`` and ``decoding`` attributes are also set to ``lazy`` and ``async`` respectively to improve the page loading performance. This behavior can however be customized by passing additional ``loading`` and ``decoding`` attributes to the component:

.. code-block:: html+twig

    <twig:joli:Img
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
        loading="{{ false }}"
        decoding="{{ false }}"
    />

generates:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/example-image.png"
        alt="Alternative text"
        width="200"
        height="200"
    >

Images are lazy-loaded by default, which is right for every image but the ones visible at once when the page opens - typically the largest one, which the `Largest Contentful Paint <https://web.dev/articles/lcp>`_ metric measures. Mark these with the ``priority`` attribute: the image is then loaded eagerly, ahead of the other resources of the page, and it gets no `placeholder <#placeholders>`_:

.. code-block:: html+twig

    <twig:joli:Img
        path="hero-banner.png"
        variation="variation_name"
        alt="Alternative text"
        priority
    />

generates:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/hero-banner.png"
        alt="Alternative text"
        width="1920"
        height="1080"
        loading="eager"
        decoding="async"
        fetchpriority="high"
    >

Use it on one image per page, two at most: if everything is a high priority image, nothing is. The ``loading`` and ``fetchpriority`` attributes can still be set by hand, with or without ``priority``.

The ``skipAutoDimensions`` attribute can be used to prevent the component from setting the ``width`` and ``height`` attributes:

.. code-block:: html+twig

    <twig:joli:Img
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
        skipAutoDimensions
    />

generates:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/example-image.png"
        alt="Alternative text"
        loading="lazy"
        decoding="async"
    >

Alternatively, you can also manually set the ``width`` and/or ``height`` attributes. If one of these attributes is set, ``skipAutoDimensions`` is automatically considered as ``true``:

.. code-block:: html+twig

    <twig:joli:Img
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
        width="100"
    />

generates:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/example-image.png"
        alt="Alternative text"
        width="100"
        loading="lazy"
        decoding="async"
    >

If the provided image is a high pixels density image, the component generates a ``srcset`` attribute with the appropriate width descriptors. Consider the following conditions:

- the original image ``high-density-image.png`` has ``1600x1600`` pixel dimensions
- the variation ``variation_name`` is defined to resize the image to ``200x200`` pixels and it is defined with a ``pixel_ratios`` option set to ``[1,2]``

The following code:

.. code-block:: html+twig

    <twig:joli:Img
        path="high-density-image.png"
        alt="Alternative text"
        variation="variation_name"
    />

generates:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/high-density-image.png"
        srcset="
            /path/to/cache/variation-name/high-density-image.png 200w,
            /path/to/cache/variation-name@2x/high-density-image.png 400w
        "
        sizes="200px"
        alt="Alternative text"
        width="200"
        height="200"
        loading="lazy"
        decoding="async"
    >

The variations of the other pixel ratios are found from the definition of the variation you asked for, so you do not have to name them. Set the ``autoSrcset`` attribute to ``false`` to opt out and render a single URL:

.. code-block:: html+twig

    <twig:joli:Img
        path="high-density-image.png"
        alt="Alternative text"
        variation="variation_name"
        autoSrcset="{{ false }}"
    />

You may also build the ``srcset`` out of an explicit list of variations, which do not have to be the pixel ratios of a single one - this is how you provide several sizes of the same image:

.. code-block:: html+twig

    <twig:joli:Img
        path="high-density-image.png"
        alt="Alternative text"
        variation="{{ ['variation_name', 'variation_name_2x'] }}"
    />

An explicit list is always used as-is: it is never expanded with the pixel ratios of its variations.

.. note::

    The width descriptors are read from the variation files when they have been generated, and computed from the definition of the variations otherwise - so the ``srcset`` is complete even when the variations have not been generated yet. See the `srcset generation <srcset.rst>`_ documentation for the cases where the computation is not possible.

The ``srcset`` and ``sizes`` attributes can be used to provide multiple image sources for different screen sizes and resolutions. The ``srcset`` attribute is a comma-separated list of image URLs and their corresponding pixel widths, while the ``sizes`` attribute specifies the intended display size of the image in different viewport conditions. In the example above, you can see that the ``srcset`` attribute contains two entries: one for the normal density (1x, i.e. a 200px image displayed in a 200px box) and one for the high density (2x, i.e. a 400px image displayed in a 200px box). The ``sizes`` attribute is set to ``200px``, which means that the image will be displayed at 200 pixels wide on all screen sizes. Of course, you can override the ``sizes`` attribute by providing a custom value (which can include media queries):

.. code-block:: html+twig

    <twig:joli:Img
        path="high-density-image.png"
        alt="Alternative text"
        variation="{{ ['variation_name', 'variation_name_2x'] }}"
        sizes="600px"
    />

generates:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/high-density-image.png"
        srcset="
            /path/to/cache/variation-name/high-density-image.png 200w,
            /path/to/cache/variation-name@2x/high-density-image.png 400w
        "
        sizes="600px"
        alt="Alternative text"
        width="200"
        height="200"
        loading="lazy"
        decoding="async"
    >

More complex ``sizes`` attributes can also be defined, for example:

.. code-block:: html+twig

    <twig:joli:Img
        path="high-density-image.png"
        alt="Alternative text"
        variation="{{ ['variation_name', 'variation_name_2x'] }}"
        sizes="(50em <= width <= 60em) 50em, (30em <= width < 50em) 30em, (width < 30em) 20em"
    />

which generates:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/high-density-image.png"
        srcset="
            /path/to/cache/variation-name/high-density-image.png 200w,
            /path/to/cache/variation-name@2x/high-density-image.png 400w
        "
        sizes="(50em <= width <= 60em) 50em, (30em <= width < 50em) 30em, (width < 30em) 20em"
        alt="Alternative text"
        width="200"
        height="200"
        loading="lazy"
        decoding="async"
    >

.. tip::

    It may happen that you wish to use high pixel density images for variations that do not actually resize the image. For example, you may have a variation that only applies a watermark to the image, or changes its format to ``webp`` but you still want to provide a high pixel density version of that variation. In this case, you can define the variation with a ``pixel_ratios`` option set to ``[1,2]`` and add a resize operation with a ``50%`` scale to the variation processing chain.

``<picture>`` tag
-----------------

The ``picture`` tag is used to provide multiple sources for an image, allowing the browser to choose the best one depending on the device's screen size, resolution, and other factors. The bundle provides a Twig component to generate the ``picture`` tag with the correct ``srcset`` attribute depending on the media and the variations you want to display.

.. code-block:: html+twig

    <twig:joli:Picture
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
        picture:class="picture-class"
        img:class="image-class"
    />

generates:

.. code-block:: html

    <picture class="picture-class">
        <source
            srcset="/path/to/cache/variation-name-webp/example-image.3d90ba74.webp"
            type="image/webp"
            width="200"
            height="200"
        >
        <img
            src="/path/to/cache/variation-name/example-image.png"
            class="image-class"
            alt="Alternative text"
            width="200"
            height="200"
            loading="lazy"
            decoding="async"
        >
    </picture>

.. tip::

    Note, in the example above, that a ``source`` tag has been generated for the webp alternative format. This is done automatically for each format listed in the ``auto_formats`` `configuration directive <../variations/variations.rst#auto_formats>`_ of the library or of the variation, in the configured order: with ``auto_formats: [avif, webp]``, an AVIF ``source`` tag comes first, then a WebP one, and browsers pick the first format they support. If you want to disable this behavior, set ``auto_formats`` to an empty list.

    If the variation is configured with several ``pixel_ratios``, these ``source`` tags carry the very same ``srcset`` and ``sizes`` attributes as the ``img`` tag, built out of the alternative format variations.

The ``sources`` attribute can be a bit more fine-grained by providing the precise list of the variations you want to use, for example:

.. code-block:: html+twig

    <twig:joli:Picture
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
        picture:class="picture-class"
        img:class="image-class"
        sources="{{ ['first_variation_name','second_variation_name'] }}"
    />

generates the exact same HTML as the previous example, but with additional ``source`` tags for the variations you specified, each preceded by the ``source`` tags of its alternative formats. Note that these sources come with the right mime-type, and the ``width`` and ``height`` attributes are set to the media file intrinsic dimensions:

.. code-block:: html

    <picture class="picture-class">
        <source
            srcset="/path/to/cache/first-variation-name-webp/example-image.b79a8399.webp"
            type="image/webp"
            width="400"
            height="400"
        >
        <source
            srcset="/path/to/cache/first-variation-name/example-image.png"
            type="image/png"
            width="400"
            height="400"
        >
        <source
            srcset="/path/to/cache/second-variation-name-webp/example-image.b79a8399.webp"
            type="image/webp"
            width="300"
            height="300"
        >
        <source
            srcset="/path/to/cache/second-variation-name/example-image.png"
            type="image/png"
            width="300"
            height="300"
        >
        <source
            srcset="/path/to/cache/variation-name-webp/example-image.3d90ba74.webp"
            type="image/webp"
            width="200"
            height="200"
        >
        <img
            src="/path/to/cache/variation-name/example-image.png"
            class="image-class"
            alt="Alternative text"
            width="200"
            height="200"
            loading="lazy"
            decoding="async"
        >
    </picture>

Going a step further, the ``sources`` attribute can be expressed as a combination of ``media`` and ``srcset`` options. This allows to define responsive images that adapt to different screen sizes and resolutions. See the following example:

.. code-block:: html+twig

    <twig:joli:Picture
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
        picture:class="picture-class"
        img:class="image-class"
        sources="{{ [
            {
                media: '(min-width: 1024px)',
                srcset: 'variation-extra-large',
            }, {
                media: '(max-width: 1023px)',
                srcset: 'variation-large',
            }
        ] }}"
    />

The above code generates the following HTML:

.. code-block:: html

    <picture class="picture-class">
        <source
            media="(min-width: 1024px)"
            srcset="/path/to/cache/variation-extra-large-webp/example-image.3d90ba74.webp"
            type="image/webp"
            width="2560"
            height="2560"
        >
        <source
            media="(min-width: 1024px)"
            srcset="/path/to/cache/variation-extra-large/example-image.png"
            type="image/png"
            width="2560"
            height="2560"
        >
        <source
            media="(max-width: 1023px)"
            srcset="/path/to/cache/variation-large-webp/example-image.3d90ba74.webp"
            type="image/webp"
            width="1920"
            height="1920"
        >
        <source
            media="(max-width: 1023px)"
            srcset="/path/to/cache/variation-large/example-image.png"
            type="image/png"
            width="1920"
            height="1920"
        >
        <source
            srcset="/path/to/cache/variation-name-webp/example-image.3d90ba74.webp"
            type="image/webp"
            width="200"
            height="200"
        >
        <img
            src="/path/to/cache/variation-name/example-image.png"
            class="image-class"
            alt="Alternative text"
            width="200"
            height="200"
            loading="lazy"
            decoding="async"
        >
    </picture>

The HTML ``<img>`` and ``picture`` tags expose a lot of options to customize the output: ``srcset``, ``sizes``, ``type``, ``media``, ``class``, ``style``, etc. The ``joli:Picture`` twig component offers ways to customize all these options to match your requirements. See the example below:

.. code-block:: html+twig

    <twig:joli:Picture
        path="example-image.png"
        variation="variation_name"
        alt="Alternative text"
        picture:class="picture-class"
        img:class="image-class"
        sources="{{ [
            {
                media: '(width > 1024px)',
                sizes: '1920px',
                srcset: {
                    '1920w': 'variation-large',
                    '2560w': 'variation-extra-large'
                }
            },
            {
                media: '(width > 768px)',
                sizes: '1024px',
                srcset: {
                    '1024w': 'variation-medium',
                    '1600w': 'variation-large'
                }
            },
        ] }}"
    />

This will generate the following HTML:

.. code-block:: html

    <picture class="picture-class">
        <source
            media="(width > 1024px)"
            sizes="1920px"
            srcset="
                /path/to/cache/variation-large-webp/example-image.3d90ba74.webp 1920w,
                /path/to/cache/variation-extra-large-webp/example-image.3d90ba74.webp 2560w
            "
            type="image/webp"
            width="1920"
            height="1280"
        >
        <source
            media="(width > 1024px)"
            sizes="1920px"
            srcset="
                /path/to/cache/variation-large/example-image.png 1920w,
                /path/to/cache/variation-extra-large/example-image.png 2560w
            "
            type="image/png"
            width="1920"
            height="1280"
        >
        <source
            media="(width > 768px)"
            sizes="1024px"
            srcset="
                /path/to/cache/variation-medium-webp/example-image.3d90ba74.webp 1024w,
                /path/to/cache/variation-large-webp/example-image.3d90ba74.webp 1600w
            "
            type="image/webp"
            width="1024"
            height="683"
        >
        <source
            media="(width > 768px)"
            sizes="1024px"
            srcset="
                /path/to/cache/variation-medium/example-image.png 1024w,
                /path/to/cache/variation-large/example-image.png 1600w
            "
            type="image/png"
            width="1024"
            height="683"
        >
        <source
            srcset="/path/to/cache/variation-name-webp/example-image.3d90ba74.webp"
            type="image/webp"
            width="200"
            height="200"
        >
        <img
            src="/path/to/cache/variation-name/example-image.png"
            class="image-class"
            alt="Alternative text"
            width="200"
            height="200"
            loading="lazy"
            decoding="async"
        >
    </picture>

``<source>`` tag
----------------

When you need even more control over the ``<picture>`` tag, you can use the ``joli:Source`` component. This component generates a ``<source>`` tag with the correct ``srcset`` attribute, depending on the media and the variations you want to display.

For example, the following code:

.. code-block:: html+twig

    <twig:joli:Source
        media="{{ media }}"
        mediaAttr="(width > 1024px)"
        sizes="1024px"
        srcset="{{ {
            '1920w': 'variation-large',
            '2560w': 'variation-extra-large'
        } }}"
    />

will generate the following HTML:

.. code-block:: html

    <source
        media="(width > 1024px)"
        sizes="1024px"
        srcset="
            /path/to/cache/variation-large/example-image.png 1920w,
            /path/to/cache/variation-extra-large/example-image.png 2560w
        "
        type="image/png"
        width="1920"
        height="1280"
    >

If the list of the variation names provided in the ``srcset`` attribute resolve to multiple different mime types, then the component will throw an exception. This is to ensure that the ``<source>`` tag is valid and that the browser can choose the best source depending on the device's screen size, resolution, and other factors. You can fix such cases by using multiple ``twig:joli:Source`` components, one for each mime type.

If you prefer to output the complete HTML by hand and only let the bundle generate media URLs, have a look at `the Twig filters provided by the bundle to generate URLs <url-generation.rst#twig-extension>`_.

``<video>`` tag
---------------

The ``joli:Video`` component plays a video, with a frame of the video as its poster:

.. code-block:: html+twig

    <twig:joli:Video path="trailers/teaser.mp4" poster="thumbnail"/>

generates:

.. code-block:: html

    <video controls preload="none" poster="/path/to/cache/thumbnail/trailers/teaser.6f0ab1e7.jpeg" width="800" height="450">
        <source src="/path/to/original/trailers/teaser.mp4" type="video/mp4">
    </video>

The ``poster`` attribute is the name of a variation. It needs a `rasterizer <../variations/rasterizers.rst>`_ to extract the frame, and the tag has no poster when the video cannot be rasterized. The ``width`` and ``height`` attributes are the ones of the poster when they are known, which lets the browser reserve the space of the video. Set them yourself, or skip them with ``skipAutoDimensions``, as with the ``joli:Img`` component.

The other attributes are passed to the ``<video>`` tag as they are. The component adds ``controls``, and ``preload="none"`` when there is a poster, ``preload="metadata"`` otherwise. With ``autoplay``, it also adds ``muted`` and ``playsinline``, as browsers only start a video by themselves when it is muted. Set an attribute to ``false`` to remove it:

.. code-block:: html+twig

    <twig:joli:Video media="{{ media }}" poster="thumbnail" autoplay loop controls="{{ false }}" class="hero"/>

The content of the component is displayed by the browsers that cannot play the video:

.. code-block:: html+twig

    <twig:joli:Video media="{{ media }}">
        <a href="{{ media.url }}">Download the video</a>
    </twig:joli:Video>

Placeholders
------------

A placeholder fills the box of an image until the image itself has loaded, so that the page does not look empty while it does. The bundle computes it once per media, from the original image, and keeps it in the same cache as the other media properties. It requires the ``imagine`` processor and the ``srwiez/thumbhash`` package - see the `dependencies documentation <../getting-started/dependencies-and-tooling.rst#the-thumbhash-library>`_:

.. code-block:: bash

    composer require srwiez/thumbhash

Two placeholders are available:

- ``thumbhash``: a tiny blurred preview of the image, encoded with `the ThumbHash algorithm <https://evanw.github.io/thumbhash/>`_ and inlined as a PNG data URL of a few kilobytes. It looks like the image, blurred;
- ``average_color``: the average color of the image, as a ``background-color``. A few bytes, for a plain colored box.

Enable one of them for a whole library with the ``placeholder`` configuration key:

.. code-block:: yaml

    joli_media:
        libraries:
            default:
                placeholder: thumbhash # or average_color

The ``joli:Img`` and ``joli:Picture`` components then output the placeholder as the inline ``style`` of the ``img`` tag:

.. code-block:: html

    <img
        src="/path/to/cache/variation-name/example-image.png"
        alt="Alternative text"
        style="background-image:url(data:image/png;base64,...);background-size:cover;background-position:center;background-repeat:no-repeat"
        width="200"
        height="200"
        loading="lazy"
        decoding="async"
    >

No JavaScript is involved: once the image has loaded, it covers its own background. A ``style`` attribute passed to the component is appended to the placeholder declarations, so it may override them. The ``data-joli-media-placeholder`` attribute names the placeholder applied, so that CSS or JavaScript may target these images - see `Clearing the placeholder`_ below.

The ``placeholder`` attribute of the components overrides the library setting for a single image: ``false`` disables the placeholder, a placeholder name selects one, whatever the library configuration:

.. code-block:: html+twig

    {# no placeholder for this image #}
    <twig:joli:Img path="icon.png" variation="icon" placeholder="{{ false }}"/>

    {# the average color, even if the library is configured with the thumbhash placeholder #}
    <twig:joli:Picture path="example-image.png" variation="variation_name" placeholder="average_color"/>

`Priority images <#img-tag>`_ never get a placeholder: they are displayed at once.

Clearing the placeholder
~~~~~~~~~~~~~~~~~~~~~~~~

The placeholder is a background, and a loaded image does not always cover it entirely: an image with transparent areas (a PNG logo, or any contributed image you know nothing about) shows it through them, and so does the box of an image larger than the image itself (``object-fit: contain`` in a box of a fixed aspect ratio). Clear the background once the image has loaded with a few lines of JavaScript - the ``load`` event of an image does not bubble, so it is captured on the document, which also covers the images inserted after the page has loaded:

.. code-block:: javascript

    const clearPlaceholder = (img) => {
        ['backgroundImage', 'backgroundSize', 'backgroundPosition', 'backgroundRepeat', 'backgroundColor'].forEach((property) => {
            img.style[property] = '';
        });
        delete img.dataset.joliMediaPlaceholder;
    };

    document.addEventListener('load', (event) => {
        if (event.target instanceof HTMLImageElement && event.target.dataset.joliMediaPlaceholder !== undefined) {
            clearPlaceholder(event.target);
        }
    }, true);

    // the images loaded before the listener was installed
    document.querySelectorAll('img[data-joli-media-placeholder]').forEach((img) => {
        if (img.complete && img.naturalWidth > 0) {
            clearPlaceholder(img);
        }
    });

The snippet depends on nothing else, it fits in a Stimulus controller or in the entrypoint of your application alike. An image that fails to load keeps its placeholder. The admin bridges embed this very script, so the thumbnails of the media library are covered as soon as a library configures a placeholder.

When are media variation files generated?
-----------------------------------------

When the ``joli:Img`` or ``joli:Picture`` components are used, the media variation files are by default not generated - only their URL is. This is done to improve the performance of the page loading, as generating the media variation files can be a time-consuming process. Media variation files are usually generated and stored in the cache storage when the variation is requested for the first time (using the ``MediaController`` controller), or on demand using the ``joli:media:convert`` command.

This means that, when using the ``joli:Img`` or ``joli:Picture`` components for displaying a newly created media, that does not yet have variation files, the bundle will not be able to retrieve the mime-type and some other information about the requested media variation files. The pixel dimensions are an exception: they are computed from the definition of the variation whenever possible - see the `srcset generation <srcset.rst#where-the-dimensions-come-from>`_ documentation. By consequence, the ``<picture>`` tags may not be able to set the ``type`` attribute of the sources whose variation does not force a format and, when the dimensions cannot be computed, the ``width``, ``height``, ``sizes`` and ``srcset`` ones.

This could be a problem if you are picky about the HTML attributes or if you do not want media variations to be generated on the fly. In this case, you can set the ``must_store_when_generating_url`` attribute to ``true`` in the cache storage configuration to have the media variation files generated when the URL is generated:

.. code-block:: yaml

    joli_media:
        libraries:
            default:
                cache:
                    must_store_when_generating_url: true

This behavior is not specific to the Twig components: it is implemented by ``MediaVariation::getUrl()`` itself, so *any* URL generation for a media variation (the Twig components and filters, the admin bridges, or your own code - for instance an API Platform normalizer) generates and stores the missing variation file when the setting is enabled. See the `URL generation documentation <url-generation.rst>`_ for more details.

The setting can also be overridden for a single variation, using the ``must_store_when_generating_url`` attribute of the variation configuration - see the `Variations documentation <../variations/variations.rst>`_.
