import Encore from '@symfony/webpack-encore';

// keep the manifest.json values relative to the bundle public directory, as
// expected by the Asset\Package classes of the bridges
const relativeManifestValues = (options) => {
    options.publicPath = '';
};

// Encore enables no CSS minifier by default
const minifyWithCssnano = (options, MinimizerPlugin) => {
    options.minify = MinimizerPlugin.cssnanoMinify;
};

// JoliMediaEasyAdminBundle
Encore
    .setOutputPath('./src/Bridge/EasyAdmin/public/')
    .setPublicPath('/bundles/jolimediaeasyadmin')
    .setManifestKeyPrefix('')
    .configureManifestPlugin(relativeManifestValues)
    // postcss-calc cannot parse CSS relative color syntax channels (e.g. calc(s + 3))
    .configureCssMinimizerPlugin((options, MinimizerPlugin) => {
        minifyWithCssnano(options, MinimizerPlugin);
        options.minimizerOptions = {
            disable: ['calc'],
        };
    })
    .cleanupOutputBeforeBuild()
    .enableVersioning(true)
    .disableSingleRuntimeChunk()
    .enableSourceMaps(!Encore.isProduction())
    .addEntry('joli-media-easy-admin', './src/Bridge/EasyAdmin/assets/js/joli-media-easy-admin.js')
;
const easyAdminConfig = await Encore.getWebpackConfig();
easyAdminConfig.name = 'easyAdminConfig';
Encore.reset();

// JoliMediaSonataAdminBundle
Encore
    .setOutputPath('./src/Bridge/SonataAdmin/public/')
    .setPublicPath('/bundles/jolimediasonataadmin')
    .setManifestKeyPrefix('')
    .configureManifestPlugin(relativeManifestValues)
    .configureCssMinimizerPlugin(minifyWithCssnano)
    .cleanupOutputBeforeBuild()
    .enableVersioning(true)
    .disableSingleRuntimeChunk()
    .enableSourceMaps(!Encore.isProduction())
    .addEntry('joli-media-sonata-admin', './src/Bridge/SonataAdmin/assets/js/joli-media-sonata-admin.js')
;
const sonataAdminConfig = await Encore.getWebpackConfig();
sonataAdminConfig.name = 'sonataAdminConfig';
Encore.reset();

// JoliMediaSyliusAdminBundle
Encore
    .setOutputPath('./src/Bridge/Sylius/public/')
    .setPublicPath('/bundles/jolimediasylius')
    .setManifestKeyPrefix('')
    .configureManifestPlugin(relativeManifestValues)
    .configureCssMinimizerPlugin(minifyWithCssnano)
    .cleanupOutputBeforeBuild()
    .enableVersioning(true)
    .disableSingleRuntimeChunk()
    .enableSourceMaps(!Encore.isProduction())
    .addEntry('joli-media-sylius-admin', './src/Bridge/Sylius/assets/js/joli-media-sylius-admin.js')
    .addStyleEntry('joli-media-sylius-admin-shadcn', './src/Bridge/Sylius/assets/styles/shadcn.css')
;
const syliusConfig = await Encore.getWebpackConfig();
syliusConfig.name = 'syliusConfig';
Encore.reset();

export default [easyAdminConfig, sonataAdminConfig, syliusConfig];
