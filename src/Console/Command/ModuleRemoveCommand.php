<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleDependencies;
use Silent\Console\Module\ModuleInstaller;
use Silent\Core\Database\Entity\InstalledModule;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'module:remove', description: 'Uninstall a module: composer remove (packages), forget it in every Setup')]
final class ModuleRemoveCommand extends AbstractModuleCommand
{
    public function __construct(
        ModuleFinder $finder,
        private readonly ModuleInstaller $installer,
        #[Autowire(param: 'silent.project_dir')]
        string $projectDir,
    ) {
        parent::__construct($finder, $projectDir);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('module', InputArgument::REQUIRED, 'Module class, short name or package')
            ->addOption('delete', null, InputOption::VALUE_NONE, 'git/local modules: delete the directory in modules/ too')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $store = $this->store();
        $class = $this->moduleClass((string) $input->getArgument('module'));
        $installed = $store->findInstalled($class);
        $delete = (bool) $input->getOption('delete');

        // an installed module that needs it (extra.silent.requires): that one goes first
        $others = [];
        foreach ($store->installed() as $other) {
            if ($other->class !== $class && ($info = $this->finder->resolve($other->class)) !== null) {
                $others[] = $info;
            }
        }
        $dependents = ModuleDependencies::dependents($class, $others);
        if ($dependents !== []) {
            $io->error(sprintf('%s is needed by %s: remove %s first', self::short($class), implode(', ', $dependents), count($dependents) > 1 ? 'them' : 'it'));

            return Command::FAILURE;
        }

        $what = match (true) {
            $installed === null => 'it is not registered: only its state in the Setups is dropped',
            $installed->source === InstalledModule::SOURCE_COMPOSER => "composer remove {$installed->package}",
            $delete => "its directory {$installed->path} is deleted",
            default => "its files stay in {$installed->path} (--delete to remove them)",
        };
        if (!$input->getOption('force') && $input->isInteractive() && !$io->confirm(sprintf('Remove %s: %s?', self::short($class), $what), false)) {
            return Command::SUCCESS;
        }

        if ($installed !== null) {
            $this->installer->uninstall($installed, $delete, $output);
        }
        $store->removeInstalled($class);
        $io->success(sprintf('%s removed (%s)', self::short($class), $what));
        $io->note('A Setup that lists it in its code (Setup::modules()) still needs it: take it out there.');

        return Command::SUCCESS;
    }
}
