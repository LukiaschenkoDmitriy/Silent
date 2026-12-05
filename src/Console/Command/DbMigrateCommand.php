<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Doctrine\Migrations\MigratorConfiguration;
use Silent\Core\Database\Database;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'db:migrate', description: 'Create or update the tables of Silent (and of modules) in the database')]
final class DbMigrateCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show the migrations that would run');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!Database::reachable($error)) {
            $io->error(sprintf('No database: %s (%s in .env)', $error, Database::ENV));
            return Command::FAILURE;
        }

        $migrations = Database::migrations();
        $migrations->getMetadataStorage()->ensureInitialized();
        $latest = $migrations->getVersionAliasResolver()->resolveVersionAlias('latest');
        $plan = $migrations->getMigrationPlanCalculator()->getPlanUntilVersion($latest);

        if (count($plan) === 0) {
            $io->success('The database is up to date');
            return Command::SUCCESS;
        }

        foreach ($plan->getItems() as $item) {
            $io->text(sprintf(' <info>%s</info> %s', $item->getVersion(), $item->getMigration()->getDescription()));
        }
        if ($input->getOption('dry-run')) {
            $io->note(sprintf('%d migration(s) to run (dry run)', count($plan)));
            return Command::SUCCESS;
        }

        $migrations->getMigrator()->migrate($plan, (new MigratorConfiguration())->setAllOrNothing(true));
        $io->success(sprintf('%d migration(s) done', count($plan)));

        return Command::SUCCESS;
    }
}
