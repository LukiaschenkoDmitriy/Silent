<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Support\SetupFinder;
use Silent\Core\Env\Env;
use Silent\Core\Setup\SetupOptions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'core:run', description: 'Run a Setup of the project: session, modules, then run()')]
final class CoreRunCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('setup', InputArgument::OPTIONAL, 'Setup class (default: the CoreSetup subclass found in src/)')
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Hub URL (overrides SILENT_HUB)')
            ->addOption('browser-version', 'b', InputOption::VALUE_REQUIRED, 'browserVersion of a new session, picks the node (overrides SILENT_BROWSER_VERSION)')
            ->addOption('new', null, InputOption::VALUE_NONE, 'Always create a new session')
            ->addOption('existing', null, InputOption::VALUE_NONE, 'Only reuse the session this Setup created before, fail without one')
            ->addOption('replace', null, InputOption::VALUE_NONE, 'Close the session this Setup created before, then create a new one')
            ->addOption('close', 'c', InputOption::VALUE_NONE, 'Close the session when the setup is done')
            ->setHelp(<<<'HELP'
                Without options the session follows the #[SetupOptions] attribute of the Setup class.
                Only a session the Setup created itself (the sessions table, else var/sessions.json) is
                reused or closed, never another one of the grid.

                  <info>bin/silent core:run</info>
                  <info>bin/silent core:run App\\Setup --new --close</info>     a clean run, nothing left open
                  <info>bin/silent core:run -b 155</info>                       on the docker node
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = (string) getcwd();

        $modes = array_filter(['new', 'existing', 'replace'], static fn (string $o): bool => (bool) $input->getOption($o));
        if (count($modes) > 1) {
            $io->error('Use only one of --new, --existing, --replace');
            return Command::FAILURE;
        }

        try {
            $class = SetupFinder::resolve($dir, $input->getArgument('setup'), $input->isInteractive() ? $io : null);
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        foreach ([Env::HUB => $input->getOption('hub'), Env::BROWSER_VERSION => $input->getOption('browser-version')] as $name => $value) {
            if ($value !== null) {
                Env::set($name, (string) $value);
            }
        }

        $flags = match (array_values($modes)[0] ?? null) {
            'new' => 0,
            'existing' => SetupOptions::ONLY_REUSE,
            'replace' => SetupOptions::REPLACE,
            default => null,
        };
        $class::overrideOptions($flags);

        $io->text(sprintf('Running <info>%s</info> on %s', $class, Env::get(Env::HUB, 'http://localhost:4444')));
        $started = microtime(true);
        $setup = null;

        try {
            $setup = $class::init();
            $session = $setup->getWebDriver()->getSession();
            $io->success(sprintf('Done in %.1fs, session %s', microtime(true) - $started, $session->sessionId));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $io->error(sprintf('%s: %s', $e::class, $e->getMessage()));
            if ($output->isVerbose()) {
                $io->writeln($e->getTraceAsString());
            } else {
                $io->text(sprintf('at %s:%d (-v for the trace)', $e->getFile(), $e->getLine()));
            }

            return Command::FAILURE;
        } finally {
            if ($input->getOption('close') && $setup !== null) {
                try {
                    $setup->getWebDriver()->closeSession();
                    $io->text('Session closed.');
                } catch (\Throwable $e) {
                    $io->warning('Cannot close the session: ' . $e->getMessage());
                }
            }
        }
    }
}
