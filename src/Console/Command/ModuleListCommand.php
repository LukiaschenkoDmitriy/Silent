<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'module:list',
    description: 'List modules available to the project',
)]
final class ModuleListCommand extends Command
{
    public function __construct(private readonly ModuleFinder $finder)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('path', 'p', InputOption::VALUE_NONE, 'Show the module directory');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $modules = $this->finder->find();

        if ($modules === []) {
            $io->note(sprintf(
                'No modules found in %s/ or in composer packages of type "%s". Create one with module:create.',
                ModuleFinder::MODULES_DIR,
                ModuleFinder::COMPOSER_TYPE,
            ));

            return Command::SUCCESS;
        }

        $withPath = (bool) $input->getOption('path');
        $cwd = getcwd() . '/';

        $headers = ['Module', 'Class', 'Source', 'Description'];
        if ($withPath) {
            $headers[] = 'Path';
        }

        $rows = array_map(static function (ModuleInfo $m) use ($withPath, $cwd): array {
            $description = $m->error !== null
                ? sprintf('<error>%s</error>', $m->error)
                : ($m->description !== '' ? $m->description : '<comment>-</comment>');

            $row = [$m->shortName(), $m->class, $m->source, $description];
            if ($withPath) {
                $row[] = str_starts_with($m->dir, $cwd) ? substr($m->dir, strlen($cwd)) : $m->dir;
            }

            return $row;
        }, $modules);

        $io->table($headers, $rows);

        $broken = count(array_filter($modules, static fn (ModuleInfo $m): bool => $m->error !== null));
        if ($broken > 0) {
            $io->warning(sprintf('%d module(s) cannot be loaded, check composer autoload and run composer dump-autoload.', $broken));
        }

        return Command::SUCCESS;
    }
}
