<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Core\Module\ModuleInterface;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Module\SessionHooks;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\Module\Params\ParamsMapper;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'module:on', description: 'Turn a module on for a Setup (stored in the database, over Setup::modules())')]
final class ModuleOnCommand extends AbstractModuleCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('module', InputArgument::REQUIRED, 'Module class, short name or package')
            ->addSetupOption()
            ->addParamsOptions()
            ->addOption('position', null, InputOption::VALUE_REQUIRED, 'Order among the modules the database adds (they run after those of the code)')
            ->setHelp(<<<'HELP'
                  <info>bin/silent module:on HideWindow</info>
                  <info>bin/silent module:on HideWindow -p display=:3 -p required=true</info>
                  <info>bin/silent module:on ActionReplay --params '{"recording":"login"}' --setup 'App\LoginSetup'</info>

                Only an installed module (module:install) can be turned on, also one Setup::modules() lists,
                and only one that does something when a session starts (run, listeners, capabilities, load).
                Params given here replace those of Setup::modules() for the module; without any, those
                stored before (or of the code) stay.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $store = $this->store();
        $class = $this->moduleClass((string) $input->getArgument('module'));
        $setup = $this->setup($input, $io);
        $position = $input->getOption('position');

        if ($store->findInstalled($class) === null) {
            $io->error(sprintf('%s is not installed: bin/silent module:install %s --on (or module:install, then module:on)', self::short($class), self::short($class)));

            return Command::FAILURE;
        }

        if (class_exists($class) && !SessionHooks::of($class)) {
            $io->error(sprintf('%s does nothing when a session starts (no run, listeners, capabilities or load): it is installed and used as it is, through its automations and commands, never turned on', self::short($class)));

            return Command::FAILURE;
        }

        $params = $this->params($input);
        $paramsClass = class_exists($class) && is_subclass_of($class, ModuleInterface::class) ? $class::paramsClass() : null;
        if ($params !== ModuleStore::KEEP && $paramsClass !== null) {
            try {
                $unknown = ParamsMapper::unknown($paramsClass, $params);
                // checked and in their types ("1280" a number): what the module gets
                $params = ParamsMapper::normalize($paramsClass, $params);
            } catch (InvalidParamsException $e) {
                $io->error(array_merge(['Params that do not fit ' . self::short($class) . ' (bin/silent module:params ' . self::short($class) . '):'], array_map(
                    static fn (string $path, string $message): string => ($path !== '' ? "$path: " : '') . $message,
                    array_keys($e->errors),
                    $e->errors,
                )));

                return Command::FAILURE;
            }
            if ($unknown !== []) {
                $io->warning(sprintf('%s has no param %s: left out', self::short($class), implode(', ', $unknown)));
            }
        }

        $row = $store->turn($setup, $class, true, $params, $position !== null ? (int) $position : null);
        if (!class_exists($class)) {
            $io->warning(sprintf('%s does not load (composer dump-autoload?): the Setup skips it until it does', $class));
        }
        $io->success(sprintf('%s on for %s%s', self::short($class), self::short($setup), $row->params !== null ? ' with ' . json_encode($row->params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : ''));

        return Command::SUCCESS;
    }
}
