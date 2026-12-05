<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Core\Database\Database;
use Silent\Core\Project;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'db:status', description: 'Database of the project: connection and migrations')]
final class DbStatusCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $url = Database::url();
        if ($url === null) {
            $io->text(sprintf('<comment>No database</comment>: set %s in .env, e.g. %s=postgresql://silent:silent@localhost:5432/silent', Database::ENV, Database::ENV));
            return Command::SUCCESS;
        }

        $safeUrl = (string) preg_replace('#//([^:/@]+):[^@]*@#', '//$1:***@', $url);
        if (!Database::reachable($error)) {
            $io->definitionList(['Database' => $safeUrl], ['Status' => "<error>unreachable</error>: $error"]);
            return Command::FAILURE;
        }

        $migrations = Database::migrations();
        $migrations->getMetadataStorage()->ensureInitialized();
        $available = $migrations->getMigrationRepository()->getMigrations()->getItems();
        $executed = $migrations->getMetadataStorage()->getExecutedMigrations();
        $pending = array_filter($available, static fn ($m): bool => !$executed->hasMigration($m->getVersion()));

        $io->definitionList(
            ['Database' => $safeUrl],
            ['Project' => Project::key()],
            ['Migrations' => sprintf('%d done, %d pending%s', count($executed->getItems()), count($pending), $pending !== [] ? ' (bin/silent db:migrate)' : '')],
        );

        return count($pending) > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
