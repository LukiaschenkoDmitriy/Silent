<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Generator\ModuleGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'module:create',
    description: 'Create a new Silent module skeleton',
)]
final class ModuleCreateCommand extends Command
{
    private const NAME_PATTERN = '/^[A-Z][A-Za-z0-9]*$/';
    private const NAMESPACE_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/';

    public function __construct(private readonly ModuleGenerator $generator = new ModuleGenerator())
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('name', InputArgument::OPTIONAL, 'Module class name in PascalCase, e.g. AuthModule')
            ->addOption('description', 'd', InputOption::VALUE_REQUIRED, 'What the module does, returned by getDescription()')
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Module namespace (default: Modules\\<Name>)')
            ->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Module directory, relative to the current directory (default: modules/<Name>)')
            ->addOption('services', null, InputOption::VALUE_NEGATABLE, 'Create config/services.php')
            ->addOption('load', null, InputOption::VALUE_NEGATABLE, 'Create config/load.php and a load() method')
            ->addOption('hook', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, sprintf('Methods to override: %s', implode(', ', ModuleGenerator::HOOKS)))
            ->addOption('composer', null, InputOption::VALUE_NEGATABLE, 'Create composer.json with psr-4 autoload')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing files');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Create Silent module');

        try {
            $name = $this->resolveName($io, $input->getArgument('name'));
            $description = $this->resolveDescription($io, $input->getOption('description'), $input->isInteractive());
            $namespace = $this->resolveNamespace($io, $input->getOption('namespace'), $name);
            $dir = $this->resolveDir($io, $input->getOption('dir'), $name);
            $services = $input->getOption('services') ?? $io->confirm('Create config/services.php?', true);
            $load = $input->getOption('load') ?? $io->confirm('Create config/load.php with a load() method?', false);
            $hooks = $this->resolveHooks($io, $input->getOption('hook'), $input->isInteractive());
            $composer = $input->getOption('composer') ?? $io->confirm('Create composer.json with psr-4 autoload?', true);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $files = $this->generator->files($name, $namespace, $services, $load, $hooks, $composer, $description);
        $absoluteDir = $this->absolute($dir);

        $existing = array_values(array_filter(
            array_keys($files),
            static fn (string $file): bool => file_exists($absoluteDir . '/' . $file),
        ));

        if ($existing && !$input->getOption('force')) {
            $io->error(sprintf("These files already exist in %s:\n  %s\nUse --force to overwrite.", $dir, implode("\n  ", $existing)));

            return Command::FAILURE;
        }

        $io->section('Summary');
        $io->definitionList(
            ['Class' => $namespace . '\\' . $name],
            ['Description' => $description !== '' ? $description : '-'],
            ['Directory' => $dir],
            ['Files' => implode(', ', array_keys($files))],
        );

        if ($input->isInteractive() && !$io->confirm('Generate?', true)) {
            $io->warning('Aborted');

            return Command::SUCCESS;
        }

        try {
            $written = $this->generator->write($absoluteDir, $files);
        } catch (\RuntimeException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->listing(array_map(fn (string $path): string => $this->relative($path), $written));
        $io->success(sprintf('Module %s created', $name));

        $register = sprintf('Register it in your setup: modules() { return [\\%s\\%s::class]; }', $namespace, $name);

        if ($composer && str_starts_with($dir, 'modules/')) {
            $io->note([
                'Run composer dump-autoload: modules/*/composer.json is merged by wikimedia/composer-merge-plugin.',
                $register,
            ]);
        } else {
            $io->note([
                sprintf('Make sure "%s\\" is autoloaded, e.g. in the root composer.json:', $namespace),
                sprintf('"autoload": {"psr-4": {"%s\\\\": "%s/src/"}}  then run composer dump-autoload', str_replace('\\', '\\\\', $namespace), rtrim($dir, '/')),
                $register,
            ]);
        }

        return Command::SUCCESS;
    }

    private function resolveName(SymfonyStyle $io, ?string $name): string
    {
        if ($name !== null) {
            return $this->validateName($name);
        }

        return $io->ask('Module name (PascalCase)', null, $this->validateName(...));
    }

    private function resolveDescription(SymfonyStyle $io, ?string $description, bool $interactive): string
    {
        if ($description !== null || !$interactive) {
            return trim((string) $description);
        }

        return trim((string) $io->ask('Description (what the module does)', ''));
    }

    private function resolveNamespace(SymfonyStyle $io, ?string $namespace, string $name): string
    {
        if ($namespace !== null) {
            return $this->validateNamespace($namespace);
        }

        return $io->ask('Namespace', 'Modules\\' . $name, $this->validateNamespace(...));
    }

    private function resolveDir(SymfonyStyle $io, ?string $dir, string $name): string
    {
        $validate = static function (?string $value): string {
            $value = trim((string) $value);
            if ($value === '') {
                throw new \InvalidArgumentException('Directory cannot be empty');
            }

            return rtrim($value, '/');
        };

        if ($dir !== null) {
            return $validate($dir);
        }

        return $io->ask('Directory', 'modules/' . $name, $validate);
    }

    /**
     * @param string[] $hooks
     * @return string[]
     */
    private function resolveHooks(SymfonyStyle $io, array $hooks, bool $interactive): array
    {
        if ($hooks !== []) {
            $hooks = array_merge(...array_map(static fn (string $h): array => array_map('trim', explode(',', $h)), $hooks));
            $unknown = array_diff($hooks, ModuleGenerator::HOOKS);
            if ($unknown) {
                throw new \InvalidArgumentException(sprintf('Unknown hook(s): %s. Allowed: %s', implode(', ', $unknown), implode(', ', ModuleGenerator::HOOKS)));
            }

            return array_values(array_unique($hooks));
        }

        if (!$interactive) {
            return [ModuleGenerator::HOOK_RUN];
        }

        $choices = [...ModuleGenerator::HOOKS, 'none'];
        $selected = (array) $io->choice('Which methods to override? (comma separated)', $choices, ModuleGenerator::HOOK_RUN, true);

        return array_values(array_diff($selected, ['none']));
    }

    private function validateName(?string $name): string
    {
        $name = trim((string) $name);
        if (!preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a valid class name, use PascalCase (e.g. AuthModule)', $name));
        }

        return $name;
    }

    private function validateNamespace(?string $namespace): string
    {
        $namespace = trim((string) $namespace, " \\");
        if (!preg_match(self::NAMESPACE_PATTERN, $namespace)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a valid namespace', $namespace));
        }

        return $namespace;
    }

    private function absolute(string $dir): string
    {
        return str_starts_with($dir, '/') ? $dir : getcwd() . '/' . $dir;
    }

    private function relative(string $path): string
    {
        $cwd = getcwd() . '/';

        return str_starts_with($path, $cwd) ? substr($path, strlen($cwd)) : $path;
    }
}
