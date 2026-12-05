<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'module:off', description: 'Turn a module off for a Setup, even if Setup::modules() lists it')]
final class ModuleOffCommand extends AbstractModuleCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('module', InputArgument::REQUIRED, 'Module class, short name or package')
            ->addSetupOption()
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Forget what the database says about it: Setup::modules() decides again');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $store = $this->store();
        $class = $this->moduleClass((string) $input->getArgument('module'));
        $setup = $this->setup($input, $io);

        if ($input->getOption('reset')) {
            $io->success($store->reset($setup, $class)
                ? sprintf('%s: %s decides again (Setup::modules())', self::short($class), self::short($setup))
                : sprintf('Nothing stored for %s in %s', self::short($class), self::short($setup)));

            return Command::SUCCESS;
        }

        $store->turn($setup, $class, false);
        $io->success(sprintf('%s off for %s', self::short($class), self::short($setup)));

        return Command::SUCCESS;
    }
}
