<?php

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\If_\RemoveAlwaysTrueIfConditionRector;
use Rector\Doctrine\Set\DoctrineSetList;
use Rector\Symfony\Configs\Rector\Closure\FromServicePublicToDefaultsPublicRector;
use Rector\Symfony\Configs\Rector\Closure\ServiceArgsToServiceNamedArgRector;
use Rector\Symfony\Configs\Rector\Closure\ServiceTagsToDefaultsAutoconfigureRector;
use Rector\Symfony\Set\SymfonySetList;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;

return RectorConfig::configure()
    ->withCache('./tools/rector/var/cache/bundle', FileCacheStorage::class)
    ->withPaths([
        __DIR__ . '/config',
        __DIR__ . '/src',
        __DIR__ . '/tests/src',
    ])
    ->withImportNames(importShortClasses: false, removeUnusedImports: true)
    ->withParallel(120, 4, 16)
    ->withPhpSets()
    ->withComposerBased(twig: true, symfony: true)
    ->withPreparedSets(
        codeQuality: true,
        deadCode: true,
        codingStyle: true,
        earlyReturn: false,
        naming: false,
        typeDeclarations: true,
    )
    ->withSets([
        DoctrineSetList::DOCTRINE_CODE_QUALITY,
        SymfonySetList::CONFIGS,
        SymfonySetList::SYMFONY_CODE_QUALITY,
        SymfonySetList::SYMFONY_CONSTRUCTOR_INJECTION,
    ])
    ->withSkip([
        RemoveAlwaysTrueIfConditionRector::class => [
            __DIR__ . '/tests/src/Twig/Component/PictureTest.php',
        ],
        // crashes on string-keyed args() arrays ('$name' => ...): its
        // resolveParameterPosition() is typed int but returns the string key
        ServiceArgsToServiceNamedArgRector::class,
        ServiceTagsToDefaultsAutoconfigureRector::class,
        FromServicePublicToDefaultsPublicRector::class,
        SafeDeclareStrictTypesRector::class,
    ])
;
