<?php

namespace JoliCode\MediaBundle\Command;

use JoliCode\MediaBundle\Conversion\VariationGenerator;
use JoliCode\MediaBundle\Library\LibraryContainer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'joli:media:convert',
    description: 'Generate media cache files for specific files in a library',
)]
class ConvertCommand extends Command
{
    public function __construct(
        private readonly VariationGenerator $variationGenerator,
        private readonly LibraryContainer $libraries,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'filename',
                InputArgument::IS_ARRAY | InputArgument::REQUIRED,
                'Pass a specific filename to generate cache for. Only this file will be converted',
            )
            ->addOption(
                'library',
                null,
                InputOption::VALUE_REQUIRED,
                'Pass a specific library to generate cache for',
                $this->libraries->getDefaultName(),
            )
            ->addOption(
                'variation',
                null,
                InputOption::VALUE_REQUIRED,
                'Pass a specific variation name to generate cache for'
            )
            ->addOption(
                'force',
                null,
                InputOption::VALUE_NONE,
                'Force the generation of the cache file, even if it already exists',
            )
            ->addOption(
                'sync',
                null,
                InputOption::VALUE_NONE,
                'Generate every variation right away, including those configured to be generated asynchronously',
            )
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ioStyle = new SymfonyStyle($input, $output);
        $failures = [];

        foreach ($input->getArgument('filename') as $filename) {
            try {
                $variation = $input->getOption('variation');
                $result = $this->variationGenerator->generate(
                    $filename,
                    $input->getOption('library'),
                    null === $variation ? null : [$variation],
                    $input->getOption('force'),
                    !$input->getOption('sync'),
                );
            } catch (\Throwable $e) {
                $failures[] = $filename;
                $ioStyle->error(\sprintf('There was an exception during the conversion of the file "%s" from the library "%s"',
                    $filename,
                    $input->getOption('library'),
                ));
                $ioStyle->error(
                    $e->getMessage(),
                );

                continue;
            }

            if ([] !== $result->dispatched) {
                $ioStyle->success(\sprintf('The file "%s" from the library "%s" has been converted successfully, and the generation of %d variation(s) has been dispatched to the message bus.',
                    $filename,
                    $input->getOption('library'),
                    \count($result->dispatched),
                ));

                continue;
            }

            $ioStyle->success(\sprintf('The file "%s" from the library "%s" has been converted successfully.',
                $filename,
                $input->getOption('library'),
            ));
        }

        if ([] !== $failures) {
            $ioStyle->error(\sprintf(
                "%d of %d files could not be converted from the library \"%s\":\n - %s",
                \count($failures),
                \count($input->getArgument('filename')),
                $input->getOption('library'),
                implode("\n - ", $failures),
            ));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
