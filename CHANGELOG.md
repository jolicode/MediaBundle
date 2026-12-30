# Changelog

## [Unreleased]

- fix - Searching in the media picker opened from the toolbar of an EasyAdmin text editor no longer fails with a 405 error
- fix - The HTML code of an image in the admin bridges points to the original file instead of the admin thumbnail
- feature - Rasterizers turn the media that no processor can read into an image, from which their variations are generated. The new `video` rasterizer, enabled with the `joli_media.rasterizers.video` setting, extracts a frame of the videos with ffmpeg: a video then has variations, like an image. Once it is enabled, the variation URLs of a video point at an image, no longer at the video. Your own rasterizers implement the `RasterizerInterface` - see the [documentation](doc/variations/rasterizers.rst)
- feature - Add a `use_rasterizers` setting, on a library or on a variation, to keep variations away from the media that a rasterizer handles, such as the videos - see the [documentation](doc/variations/rasterizers.rst#keeping-a-variation-for-the-images)
- feature - A media that cannot be rasterized is remembered until it changes, for a day, or for an hour when the rasterization timed out, in the `joli_media.rasterization_failure_cache` pool: `Resolver::isMediaProcessable()` then answers `false` for it, and its conversion throws an `UnprocessableMediaException`, which Messenger does not retry - see the [documentation](doc/variations/rasterizers.rst#when-a-rasterization-fails)
- feature - When the `symfony/lock` component is installed, the variations of a video are generated one at a time, the other requests waiting for them rather than running ffmpeg too
- feature - Add a `joli:Video` Twig component, with a poster taken from a variation - see the [documentation](doc/misc-features/twig-components.rst#video-tag)
- feature - The EasyAdmin, SonataAdmin and Sylius bridges display the thumbnail of the videos, instead of an icon, when the `video` rasterizer is enabled, use it as the poster of their video players, and no longer preload the videos
- feature - The `joli:media:debug:processors` command and the profiler list the rasterizers and the formats they read, and tell whether the ffmpeg binary can be executed
- feature - Add `Media::readStream()`, to read a media without loading it in memory
- fix - The variations stored in another format than their media (those of the HEIC and TIFF images, and of the rasterized SVG ones, when the variation sets no `format`) were left in the cache storage when the media was deleted, moved or replaced, and the `joli:media:cache:remove` command ignored them
- fix - `Media::createVariation()` now picks the same format as the resolver for a variation that sets no `format`: the variation of a TIFF image was given a path at which it is never stored, which made the `joli:media:cache:prune` command delete it
- improvement - `Media::createVariation()` no longer reads the original file to pick the format of a variation

## [0.14.0] - 2026-12-28

- fix - The `RESTRICT` and `SET_NULL` deletion behaviors, and the update of the entities when a media or a folder is moved, still apply after the `cache.app` pool has been cleared: they were silently ignored until the next cache warmup
- fix - Moving a folder no longer stores paths with a double slash in the entities, which made the `RESTRICT` and `SET_NULL` deletion behaviors ignore the moved media, and no longer truncates the paths when the name of the folder has accented characters
- fix - Disabling a processor for a library or a variation, with `processors: { cwebp: false }`, is now taken into account - see the [documentation](doc/variations/processors.rst#disabling-a-processor)
- fix - The MIME types are detected with the `fileinfo` PHP extension, as documented: the `file` command is only a fallback, and is no longer required
- fix - A conversion no longer opens a Stopwatch section when the profiler is enabled, which broke the Stopwatch events of the code running it, such as API Platform's `Event "api_platform.provider.read" is not started.` error
- improvement - Each conversion shows in the Performance panel of the profiler, as a `JoliMediaBundle <library>-<path>-<variation>` event
- feature - Add a `preset` option to the `cwebp` processor, to always use its `lossy` preset - see the [documentation](doc/variations/processors.rst#cwebp-processor-options)
- improvement - The `lossy` preset of the `cwebp` processor no longer sets `pass: 10`, which only applies to the `-size` and `-psnr` options: the output is the same, for 57 to 74 % less CPU time
- improvement - The `cwebp` processor keeps the ICC profile of the images (`metadata: [icc]`), so that the colors of wide-gamut images, like Display P3 screenshots, no longer shift
- improvement - The `oxipng` post-processor uses the optimization level 2 by default instead of 4, 5 to 7 times faster for 1 to 2 % larger files
- bc break - The `DeleteMediaEventListener`, `DeleteFolderEventListener`, `MoveMediaEventListener`, `MoveFolderEventListener` and `MediaEntityMetadataWarmer` constructors take a `MediaEntityMetadataProvider` instead of a `CacheInterface`, and the cache key constants of `MediaEntityMetadataWarmer` are removed

## [0.13.0] - 2026-12-08

- feature - Add a `must_store_when_creating_media` cache setting, on the library or on a variation, to generate the variations as soon as a media is created or moved - see the [documentation](doc/misc-features/url-generation.rst#generating-the-variation-files-when-a-media-is-created)
- improvement - A variation file is known to be stored as soon as it is written, so that checking its existence afterwards no longer reaches the storage backend
- feature - Generate the variations in the background through Symfony Messenger, with the new `message_bus` and `generate_asynchronously` settings, the `VariationGenerator` service and the `PostStoreVariationsEvent` event - see the [documentation](doc/misc-features/url-generation.rst#generating-the-variation-files-in-the-background)
- feature - Add a `--sync` option to the `joli:media:convert` and `joli:media:batch-convert` commands, to generate every variation right away
- feature - Add the `joli_media_pixel_dimensions` Twig filter, returning the pixel dimensions of a media or of a variation, even one not generated yet - see the [documentation](doc/misc-features/url-generation.rst#twig-extension)
- fix - The `joli_media`, `joli_media_url` and `joli_media_absolute_url` Twig filters now return `null` and log a warning when the media cannot be found, instead of throwing a `MediaNotFoundException` that a template cannot catch
- fix - A `joli:Source` component given a single `variation` now carries the `type` attribute of the format the variation forces, even when the variation file has not been generated yet
- fix - The buttons of the EasyAdmin bridge no longer trigger the deprecation of the `variant` prop of the `ea:Button` component introduced by EasyAdmin 5.9: the new `joli_media_easy_admin_button_color()` Twig function gives them the `color` prop when the installed EasyAdmin knows it, the `variant` one otherwise
- bc break - `Format::getAlternativeFormat()` and `Transformation::getAlternativeOutputFormat()` are renamed `getFallbackOutputFormat()`: they give the format a conversion falls back to when no processor outputs the current one, not an alternative format such as the AVIF and WebP ones of `auto_formats`
- bc break - The `Variation` constructor takes an `$alternativeVariations` array instead of the `$webpAlternativeVariation` argument
- bc break - The `webpAlternativeSource` and `webpAlternativeSrcset` properties of the `joli:Img` component are replaced by `alternativeSources`, the `webpAlternativeSrcset` property of the `joli:Source` component by `alternativeSrcsets`, the `appendWebpAlternativeSource` property of the `joli:Picture` component by `hasAlternativeSources`, and the `allowAppendWebpAlternativeSource` mount argument of `joli:Img` by `allowAppendAlternativeSources`
- bc break - The `sources` of the `joli:Picture` component given by variation name now come with the `<source>` tags of their alternative formats, like the sources given as a `srcset` map already did
- deprecation - The `enable_auto_webp` option, at the library and variation levels, is deprecated in favour of `auto_formats`: `enable_auto_webp: true` is the same as `auto_formats: [webp]`, and `enable_auto_webp: false` on a variation the same as `auto_formats: []`
- deprecation - `Variation::getWebpAlternativeVariation()`, `hasWebpAlternativeVariation()` and `setWebpAlternativeVariation()` are deprecated in favour of `getAlternativeVariation(Format::WEBP)`, `hasAlternativeVariations()` and `addAlternativeVariation()`
- feature - The `auto_formats` option lists the formats (`avif`, `webp`) the variations are automatically duplicated into: the `joli:Picture` component outputs one `<source>` tag per format, in the configured order, so that AVIF can be served to the browsers supporting it and WebP to the others - see the [variations documentation](doc/variations/variations.rst)
- improvement - The `imagine` processor only announces the AVIF output format when its driver supports it, so the `joli:media:debug:processors` command and the profiler tell whether AVIF variations can be generated
- fix - The `auto_formats` that no processor can output, such as AVIF with a `gd` built without `libavif`, no longer get a `<source>` tag answering a 404
- feature - The `priority` attribute of the `joli:Img` and `joli:Picture` components outputs `loading="eager"` and `fetchpriority="high"`, for the images visible when the page opens
- bc break - The `Img` constructor takes a new `PlaceholderContainer` argument, and the `Library` constructor a new `$placeholder` argument
- feature - Placeholders: the `placeholder` library setting (`thumbhash` or `average_color`) gives the `<img>` tags of the `joli:Img` and `joli:Picture` components a background displayed while the image loads. The `placeholder` component attribute overrides it for one image. Requires the `srwiez/thumbhash` package - see the [Twig components documentation](doc/misc-features/twig-components.rst)
- feature - `Media::getThumbHash()` returns the ThumbHash of an image, cached with the other media properties
- improvement - The admin bridges clear the placeholder of the media thumbnails once loaded, so that it does not show through transparent images

## [0.12.0] - 2026-11-30

- feature - The EasyAdmin, SonataAdmin and Sylius bridges have a new `accepted_extensions` upload option, listing the extensions a file may have when it is uploaded or renamed. It is empty by default, which accepts any extension. The [storage documentation](doc/storage/storage.rst) explains why a web server may serve a file whose extension does not match its content as another type
- feature - Add German, Romanian and Russian translations to the EasyAdmin and SonataAdmin bridges
- fix - Add the missing English translations of the EasyAdmin and SonataAdmin bridges (the "General" tab, and the media deletion confirmation and renaming messages of SonataAdmin), the missing French translation of the EasyAdmin media field error, and the missing French translation of the Sylius directory name
- fix - The assets of the Sonata Admin bridge are now found when the application runs in a subfolder: their URLs lacked its base path
- fix - Moving or deleting a media or a folder of a library other than the default one no longer updates, nullifies or protects the Doctrine `media` columns referencing the file at the same path in the default library
- fix - A post-processor can be disabled in the global `joli_media.post_processors` configuration, with `enabled: false` or `jpegoptim: false` as a shortcut, and a library or a variation can enable it again. The `joli:media:debug:processors` command reports it as disabled, and no longer fails when its binary is missing
- fix - Remove the Symfony 8.2 deprecations triggered by the route loader, which implemented `RouteLoaderInterface`, and by the original storage, which received the event dispatcher through its deprecated class alias
- security - The flash messages of the EasyAdmin and SonataAdmin bridges are now escaped: both admins render them as raw HTML, so a crafted path or file name could run a script in the browser of an administrator
- security - A path containing a `..` segment, such as `folder/..`, could get past the checks of the admin bridges and of the storage (the library root, the trash directory, the voter) and delete or move the whole library. `Resolver::normalizePath()` now normalizes the paths like Flysystem does: it resolves the `.` and `..` segments, turns backslashes into slashes, and throws a `PathTraversalDetected` exception for a path going above the root


## [0.11.0] - 2026-11-26

- bc break - The `Format` enum has a new `SVG` case: an exhaustive `match` on it without a `default` arm must handle it
- bc break - `Resolver::isMediaProcessable()` takes an optional variation, and `Variation::canBeAppliedTo()` refuses the SVG media unless the variation rasterizes them. The `Converter` and the `Variation` messages about a variation that cannot be applied to a media no longer mention the voters
- feature - SVG media can be rasterized into PNG, WebP, AVIF, JPEG or GIF variations by the libraries and variations that enable the new `rasterize_svg` setting: it is `false` by default on a library, and each variation can override it. The variations that do not rasterize SVG leave the SVG media as they are, and the Twig components output the original SVG. Rasterizing requires the `imagine` processor with the `imagick` driver and an ImageMagick built with SVG support, which is checked when the container is compiled. A variation cannot set `format: svg`, as SVG is an input-only format, and a JPEG variation of a SVG media is flattened on a white background - see the [processors documentation](doc/variations/processors.rst)
- feature - SVG media can be rasterized with librsvg's `rsvg-convert` binary rather than with ImageMagick, by setting the `svg_renderer` setting of the `imagine` processor to `rsvg-convert`. It renders the gradients, masks, filters and CSS that the internal SVG renderer of ImageMagick does not, and works with any Imagine driver. Its path is set by the `rsvg_convert_binary` setting, or the `JOLI_MEDIA_RSVG_CONVERT_BINARY` environment variable (default: `/usr/bin/rsvg-convert`), and the `process_timeout` setting of the `imagine` processor applies to it
- improvement - The pixel dimensions of the SVG media are now read from their `width`, `height` or `viewBox` attributes, whether the rasterization is enabled or not. The dimensions cached for SVG media before this change stay unknown until the cache pool is cleared
- fix - The admin bridges no longer display an error with recent versions of symfony/routing (7.4.24, 8.1.12) when renaming a media stored at the root of the library (EasyAdmin, SonataAdmin), when deleting a media or a folder stored at the root (SonataAdmin, Sylius), and when browsing a top-level folder (SonataAdmin)

## [0.10.0] - 2026-10-05

- bc break - The bundle no longer forces a `public` visibility when writing media and variation files: the visibility configured on the Flysystem storage now applies. On Amazon S3, the forced visibility made every file public through a `public-read` ACL, and failed on the buckets where ACLs are disabled. Declare `visibility: public` on your Flysystem storage if you relied on the forced visibility
- bc break - `league/flysystem` 3.10 or newer is now required
- bc break - The `imagine/imagine` package is now required, instead of suggested: the default configuration needs it to output JPEG and PNG variations
- bc break - The markup generated by the `joli:Img` component changed for the variations configured with several `pixel_ratios`: it now carries a `srcset` and a `sizes` attribute. Set `autoSrcset` to `false` to restore the previous markup
- bc break - The markup generated by the `joli:Img` and `joli:Source` components now carries the `width` and `height` attributes of a variation which has not been generated yet, and their `srcset` keeps the candidates which have not been generated yet, or whose conversion failed: the URL is now always output, and the variation is served on the fly when requested
- bc break - The extra `srcset` variations of the `joli:Img` component are no longer generated unconditionally when the component is rendered: they now follow the `must_store_when_generating_url` setting, like every other variation. Enable the setting (at the library or variation level), or pre-generate the variations with the `joli:media:convert` command, to keep the previous markup
- bc break - The `srcset` property of the `joli:Img` and `joli:Source` components is now a `Srcset` object instead of an array of URLs indexed by width, respectively a string
- bc break - The `Source` constructor takes a `SrcsetBuilder` argument instead of a `Resolver` one, the `Img` and `JoliMediaExtension` constructors take an additional `SrcsetBuilder` argument, and none of these three constructors takes a `Converter` argument anymore
- bc break - `PreProcessorInterface` has a new `preservesPixelDimensions()` method, telling whether the pre-processor may change the pixel dimensions of the binary it is given. Pre-processors extending `AbstractPreProcessor` inherit a conservative `false` - see the [pre-processors documentation](doc/variations/pre-processors.rst)
- bc break - `AbstractConfig::getUploadOptions()` no longer returns the Dropzone-flavoured `dictDefaultMessage`, `dictFileTooBig`, `dictInvalidFileType`, `dictMaxFilesExceeded` and `maxFilesize` keys, but a `messages` array (`default`, `fileTooBig`, `invalidFileType`, `maxFilesExceeded`) and a `maxFileSize` key. The `dictFallbackMessage` and `dictFallbackText` keys are gone, along with the browser fallback they configured
- bc break - The Sylius `dropzone` twig hookable of `joli_media_sylius_admin.media.index.content.header` was renamed to `uploader`
- feature - `Media`, `MediaVariation`, `OriginalStorage` and `CacheStorage` now expose a `getTemporaryUrl()` method, generating pre-signed URLs on the Flysystem adapters that support them, with a per-call expiration (one hour by default) - see the [URL generation documentation](doc/misc-features/url-generation.rst)
- feature - Add `Resolver::isPathProcessable()`, telling from the extension of a path alone whether the media can be processed, without reaching the storage backend like `Resolver::isMediaProcessable()` does - see the [URL generation documentation](doc/misc-features/url-generation.rst)
- feature - Add `CacheStorage::getFilesystem()`, for parity with `OriginalStorage::getFilesystem()`
- feature - The `must_store_when_generating_url` setting can now be defined per variation, overriding the library-level `cache` setting - see the [variations documentation](doc/variations/variations.rst)
- feature - The `srcset` generation moved out of the Twig components into a `SrcsetBuilder` service, so that it can be used from anywhere - an API Platform normalizer, a JSON endpoint, or your own templating - along with a `joli_media_srcset` Twig filter and the `Srcset` / `SrcsetCandidate` models - see the [srcset generation documentation](doc/misc-features/srcset.rst)
- feature - The `joli:Img` component now builds the `srcset` of a variation configured with several `pixel_ratios` out of its name alone, instead of requiring the derivated variations to be listed by hand - set its new `autoSrcset` attribute to `false` to opt out. Within a `joli:Picture` component, the WebP alternative `source` tag carries the matching `srcset` - see the [Twig components documentation](doc/misc-features/twig-components.rst)
- feature - The pixel dimensions of a variation which has not been generated yet are now computed from the variation definition, instead of being left out: the `srcset` carries its width descriptors, and the `img` and `source` tags their `width` and `height`, even on a cold cache - see the [srcset generation documentation](doc/misc-features/srcset.rst)
- feature - Add a `joli:media:debug:processors` command, which lists the processors and checks that their binaries can be executed - see the [commands documentation](doc/misc-features/commands.rst)
- feature - The profiler panel has a new "Processors" tab, and warns when a binary is missing or when only WebP and GIF files can be output
- improvement - The "generate the variation file when its URL is generated" behavior moved from the Twig layer into `MediaVariation::getUrl()` itself: every URL generation (Twig components and filters, admin bridges, or custom code such as an API Platform normalizer) now honors the `must_store_when_generating_url` setting - see the [URL generation documentation](doc/misc-features/url-generation.rst)
- improvement - The existence of a variation file is cached once it is known to be stored, so that rendering a variation, or signing its temporary URL, no longer reaches the storage backend on every call
- improvement - The Twig components no longer read the whole variation file to get its pixel dimensions and mime type, but use the cached property accessors instead
- improvement - The pre-processors registered by the bundle (`HeifPreProcessor`, `AutoOrientPreProcessor`) now always run before the ones defined in the configuration, through a `priority` on the `joli_media.pre_processor` tag
- improvement - The trash directory is better isolated: the `trash_path` configuration directive is now normalized and validated at configuration time, `OriginalStorage::listDirectories()`, `listFiles()`, `listMedias()` and `listMediasPaginated()` now hide the trash directory and all of its contents, and the new `OriginalStorage::isTrashPath()` and `OriginalStorage::assertPathIsNotTrash()` methods tell whether a path belongs to it
- improvement - The media upload is now handled by an internal uploader, and the bundle now ships without any runtime JavaScript dependency
- improvement - The JavaScript shared by the admin bridges now lives in a single place instead of being duplicated in each bridge
- improvement - Exploring a path that is a file now redirects to the page of this media, in the three admin bridges
- improvement - The EasyAdmin bridge templates now use the generic `fa` icon class instead of `fas`, `far`, `fa-solid` or `fa-regular`, leaving the choice of the Font Awesome style to the host application
- improvement - The demo application now uses `castor-php/docker` for its development environment
- fix - Moving a folder, and deleting a folder when a `POST_DELETE_FOLDER` listener is registered, failed on S3-compatible storages, which cannot move a directory in one operation: the files are now moved one by one. Moving a folder into itself or moving the root folder is refused before anything is written
- fix - The recursive folder listing now includes, on S3-compatible storages, the folders that only exist through the files they contain
- fix - The pixel dimensions, mime type, format and file size guessed for a missing file are no longer cached for a whole day, and the timestamp they are keyed on is floored to the current hour, so that a missing file does not fill the cache pool with unreachable entries
- fix - When several candidates of the `srcset` of the `joli:Img` component have the very same width, the first one is kept instead of the last one
- fix - `Variation::cloneWithOutputFormat()` no longer drops the pixel-ratio multiplier of the variation it clones
- fix - Photos carrying an EXIF `Orientation` tag (e.g. portrait shots from phones) were processed on their side: the new `AutoOrientPreProcessor`, registered by default, now rotates them before any transformer runs, and the pixel dimensions reported for the originals account for the tag - see the [pre-processors documentation](doc/variations/pre-processors.rst). Variations generated before this fix stay as they are until they are regenerated (e.g. with `joli:media:convert --force`), and the cached pixel dimensions of the originals until the cache pool is cleared
- fix - The `HeifPreProcessor` now really produces a JPEG intermediate binary: it used to label a PNG content as `image/jpeg`
- fix - A variation that cannot be processed now reports which processors are registered, or which ones failed and why, instead of "no processor worked for this variation"
- fix - Disabling the `imagine` processor no longer breaks the container compilation
- fix - Deleting the trash directory no longer moves it into itself and fails with an `UnableToMoveFile` error: a `ForbiddenPathException` is thrown instead, even when the `trash_path` is configured with a trailing slash
- fix - Deleting a media stored in the trash directory now throws a `ForbiddenPathException`, consistently with the folder deletion, creation and move APIs
- fix - The EasyAdmin, Sonata and Sylius bridges no longer return a 500 error when the trash directory, or one of the medias it holds, is listed or deleted through a crafted URL
- fix - In the Sylius bridge, the thumbnail displayed after an upload now links to the page of the media instead of the explore page of its path
- fix - The upload status icons of the Sonata and Sylius bridges, and the buttons of the Sylius media widget, are rendered again: the Sylius bridge now uses `ux_icon()` instead of Font Awesome, which its admin does not load

## [0.9.0] - 2026-08-18

- feature - The media picked from an EasyAdmin `TextEditorField` toolbar can now be inserted as one of its variations, configured field by field with the new `MediaTextEditorField`, or for the whole project with the `joli_media_easy_admin.text_editor.variation` directive - see the [EasyAdmin bridge documentation](doc/bridges/easy-admin.rst)
- feature - The `binary` property of the `PreCreateMediaEvent` is now writable, so that a listener can sanitize or replace an uploaded content before it is stored - see the [events documentation](doc/misc-features/events.rst)
- feature - The EasyAdmin media library is now browsed through pretty URLs whenever the application uses EasyAdmin pretty URLs - see the [EasyAdmin bridge documentation](doc/bridges/easy-admin.rst)
- improvement - The admin bridges JavaScript no longer relies on UI classes to find or toggle elements: behavior is hooked on `data-component` attributes, and state on `data-active`, `data-empty`, `data-copied` or the `hidden` attribute
- improvement - Allow `symfony/ux-twig-component` 3.x in addition to 2.x
- improvement - Add a `Binary::withContent()` method, which builds a copy of a binary holding a different content
- fix - Creating a media inside the trash directory now throws a `ForbiddenPathException`, consistently with the folder creation, move and deletion APIs
- fix - `Media` objects are now correctly restored when unserialized, for instance when they are read from the Doctrine second level cache
- fix - The EasyAdmin media selector widget is now rendered when the `MediaChoiceType` is used outside of a `MediaChoiceField`, for instance when it is nested into another form type such as the A2lix `TranslationsType` - see the [EasyAdmin bridge documentation](doc/bridges/easy-admin.rst)

## [0.8.0] - 2026-07-30

- feature - Mutualize the admin bridges duplicated code into the shared `JoliCode\MediaBundle\Bridge` namespace
- fix - The Sylius bridge admin templates no longer hardcode versioned asset filenames
- improvement - The EasyAdmin bridge templates now render every button using the `<twig:ea:Button>` component

## [0.7.0] - 2026-07-29

- feature - Add a global `process_timeout` configuration directive to control the timeout of the external binary processes, with per processor, pre-processor and post-processor overrides
- fix - Fix a `DivisionByZeroError` when applying transformers to a media whose pixel dimensions cannot be determined (e.g. an empty or truncated image file): a typed `UnprocessableMediaException` carrying the media path, library, variation, mime type, format and content size is now thrown instead
- fix - The `joli:media:convert` and `joli:media:batch-convert` commands now continue with the remaining files when the conversion of a file fails, report the failed files and exit with a failure status (previously, a parallelized `batch-convert` silently ignored crashed child processes and reported success)
- fix - The `Imagine` processor now performs the format conversion when a variation has a target format but no dimension change, instead of storing the source bytes untouched under the variation path
- fix - A failing pre-processor no longer prevents the remaining pre-processors of the chain from running
- fix - `Transformation::setBinary()` no longer keeps the dimensions of the previously set binary when the new binary cannot be measured
- fix - The `Expand` transformer now throws an `UnprocessableMediaException` instead of silently skipping the transformation when the binary dimensions are unknown
- fix - `Binary::getPixelDimensions()` now memoizes a failed dimension detection and no longer leaks temporary files on error
- feature - Add `Transformation::hasKnownDimensions()` and `Transformation::hasTransformers()`
- feature - `ConversionPool` now checks the exit code of the child processes and exposes their failures; it also lives in its own autoloadable class file
- fix - Transformer dimension options (`width`, `height`, `start_x`, `start_y`, `position_x`, `position_y`) are now validated and normalized at container compile time: numeric values are cast to integers, and invalid or missing values raise a clear configuration error. The transformer constructors are now typed `int|string` instead of `mixed` (minor BC break for subclasses or float config values)

## [0.6.1] - 2026-07-27

- fix - Allow to use pre-processors defined outside the bundle at the global state

## [0.6.0] - 2026-07-19

- doc - Add a note about the Sylius bridge integration
- feature - Add German, Romanian and Russian translations
- feature - Auto register the EasyAdmin media field to work with the media custom doctrine types
- feature - Allow to search media in the EasyAdmin and Sonata Admin bridges
- fix - Fix production cache:clear crash when DoctrineBundle's metadata warmer runs

## [0.5.0] - 2026-06-09

- feat(Sylius): Decorate the Sylius image uploader
- feat(Sylius): Search in the choose media modal
- fix(Sylius): Fix responsive in choose media modal
- feat(Sylius): Move a directory
- fix(Sylius): Fix media get path

## [0.4.1] - 2026-05-15

- fix - Fix rename directory when there are no media
- fix - Fix create directory action when choosing a media

## [0.4.0] - 2026-05-13

- feature - Filtering and sorting medias & directories
- feature - Add a bridge for a Joli Media Sylius Admin & Shop
- feature - Customize the product images in the Sylius shop
- feature - Allow to use the media on Sylius image resources
- fix - Fix delete modal on Sylius bridge
- docs - Upgrade the database for the sylius resource medias
- docs - Fix a php code block in the Sylius bridge
- docs - Add links to the new Sylius bridge docs
- docs - Customize the product images in the Sylius shop
- docs - Upgrade the database for the sylius resource medias
- docs - Customize the Sylius product grid in the admin panel

## [0.3.2] - 2026-04-10

- fix - Fix move media modal with Easy admin 5

## [0.3.1] - 2026-04-09

- fix - Fix choose modal on Easy admin bridge

## [0.3.0] - 2026-04-09

- feature - Add support for Easy admin 5
- feature - updated frontend deps and compiled public assets
- fix - Restrict Easy admin bundle version
- fix - Fix media removal in EasyAdmin show page

## [0.2.1] - 2025-12-07

- fix - even when the boolean `must_store_when_generating_url` option is set to `true`, the media is not stored when generating a URL using the twig `joli_media_url` filter

## [0.2.0] - 2025-12-01

- feature - added pagination to admin bridges media lists
- fix - Symfony 8.0 compatibility

## [0.1.4] - 2025-11-23

- fix - do not trigger an error when no library is defined

## [0.1.3] - 2025-11-23

- fix - `Request::get()` deprecation
- fix - no exception when rendering a non resolved media
- fix - view mode switch in EA bridge
- fix - have the bundle work correctly when optional dependencies are not installed

## [0.1.2] - 2025-11-20

- feature - support for Symfony 8.0
- feature - demo application to showcase the bundle features
- fix - remove useless ext-json requirement
- fix - support php 8.2 and test it
- fix - sanitize cache keys to avoid reserved characters validation error
- fix - improve dark mode styles for easyadmin

## [0.1.1] - 2025-11-12

### Added

- Support for AVIF and HEIF image formats

### Fixed

- Fixed the URL of variations displayed in the admin bridges when the image format has an alternative format defined (e.g., tiff or heic to jpeg)

## [0.1.0] - 2025-11-03

This is the initial release of the bundle.

### Added

- EasyAdmin and SonataAdmin integrations
- abstract media storage using Flysystem
- processors to transform media (crop / resize / etc.)
- post processors to optimize the media size
- Twig components to output `<img>` and `<picture>` tags
- CLI commands to generate and inspect media variations that are high quality yet lightweight
- the ability to generate URLs for media and their variations
- events to allow you to hook into the media processing pipeline
- an integration with Doctrine entities, so you can easily manage media in your entities
- debug toolbar and profiler panel to monitor media processing in your application

[0.1.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.1.0
[0.1.1]: https://github.com/jolicode/mediabundle/releases/tag/v0.1.1
[0.1.2]: https://github.com/jolicode/mediabundle/releases/tag/v0.1.2
[0.1.3]: https://github.com/jolicode/mediabundle/releases/tag/v0.1.3
[0.1.4]: https://github.com/jolicode/mediabundle/releases/tag/v0.1.4
[0.2.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.2.0
[0.2.1]: https://github.com/jolicode/mediabundle/releases/tag/v0.2.1
[0.3.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.3.0
[0.3.1]: https://github.com/jolicode/mediabundle/releases/tag/v0.3.1
[0.3.2]: https://github.com/jolicode/mediabundle/releases/tag/v0.3.2
[0.4.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.4.0
[0.4.1]: https://github.com/jolicode/mediabundle/releases/tag/v0.4.1
[0.5.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.5.0
[0.6.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.6.0
[0.6.1]: https://github.com/jolicode/mediabundle/releases/tag/v0.6.1
[0.7.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.7.0
[0.8.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.8.0
[0.9.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.9.0
[0.10.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.10.0
[0.11.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.11.0
[0.12.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.12.0
[0.13.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.13.0
[0.14.0]: https://github.com/jolicode/mediabundle/releases/tag/v0.14.0
