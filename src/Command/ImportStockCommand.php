<?php declare(strict_types=1);

namespace ActStockImporter\Command;

use ActStockImporter\Service\ImportRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'act:stock:import',
    description: 'Import stock levels from CSV file'
)]
class ImportStockCommand extends Command
{
    private ImportRunner $importRunner;

    public function __construct(ImportRunner $importRunner)
    {
        parent::__construct();
        $this->importRunner = $importRunner;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('Starting stock import...');
        
        try {
            $this->importRunner->run();
            $output->writeln('Stock import completed successfully.');
            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln('<error>Error during import: ' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
    }
}
