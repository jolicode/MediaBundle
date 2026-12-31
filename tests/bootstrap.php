<?php

use JoliCode\MediaBundle\Tests\Application\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Filesystem\Filesystem;

// needed to avoid encoding issues when running tests on different platforms
setlocale(\LC_ALL, 'en_US.UTF-8');

// needed to avoid failed tests when other timezones than UTC are configured for PHP
date_default_timezone_set('UTC');

$file = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($file)) {
    throw new RuntimeException('Install dependencies using Composer to run the test suite.');
}
$autoload = require $file;

foreach (['test', 'test_shadcn'] as $environment) {
    $kernel = new Kernel($environment);

    // delete the existing cache directory to avoid issues
    (new Filesystem())->remove($kernel->getCacheDir());

    $application = new Application($kernel);
    $application->setAutoExit(false);

    $input = new ArrayInput(['command' => 'doctrine:database:drop', '--no-interaction' => true, '--force' => true]);
    $application->run($input, new ConsoleOutput());

    $input = new ArrayInput(['command' => 'doctrine:schema:create']);
    $application->run($input, new ConsoleOutput());

    $input = new ArrayInput(['command' => 'doctrine:fixtures:load', '--no-interaction' => true]);
    $application->run($input, new ConsoleOutput());
}

unset($input, $application);
