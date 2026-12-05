<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Generator\ProjectGenerator;
use Silent\Console\Node\NodeManifest;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'core:install',
    description: 'Set up a project for Silent: docker-compose.yml, config/services.php, an example Setup and index.php',
)]
final class CoreInstallCommand extends Command
{
    private bool $interactive = true;

    public function __construct(private readonly ProjectGenerator $generator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Project namespace (default: the psr-4 namespace of src/ in composer.json, else App)')
            ->addOption('docker', null, InputOption::VALUE_NEGATABLE, 'Create docker-compose.yml with the Selenium hub')
            ->addOption('docker-node', null, InputOption::VALUE_NEGATABLE, 'Add a Chrome node in docker (off by default, docker-node profile)')
            ->addOption('postgres', null, InputOption::VALUE_NEGATABLE, 'Add a PostgreSQL service')
            ->addOption('services', null, InputOption::VALUE_NEGATABLE, 'Create config/services.php')
            ->addOption('setup', null, InputOption::VALUE_NEGATABLE, 'Create the example src/Setup.php')
            ->addOption('index', null, InputOption::VALUE_NEGATABLE, 'Create index.php that runs the setup')
            ->addOption('env', null, InputOption::VALUE_NEGATABLE, 'Create .env with SILENT_HUB and SILENT_BROWSER_VERSION')
            ->addOption('composer', null, InputOption::VALUE_NEGATABLE, 'Add the psr-4 autoload and the modules merge to composer.json')
            ->addOption('gitignore', null, InputOption::VALUE_NEGATABLE, 'Add /vendor, /var and /.env.local to .gitignore')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing files')
            ->setHelp(<<<'HELP'
                Run it in the root of a project that requires avangward/silent:

                  <info>vendor/bin/silent core:install</info>
                  <info>vendor/bin/silent core:install -n --no-postgres</info>

                Existing files are kept unless --force is given.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->interactive = $input->isInteractive();
        $dir = (string) getcwd();
        $force = (bool) $input->getOption('force');

        if (realpath($dir) === realpath(dirname(__DIR__, 3))) {
            $io->error('This is the Silent library itself: run core:install in the root of your project.');
            return Command::FAILURE;
        }

        $io->title('Silent project install');

        $composer = $this->readComposer($dir);
        $autoloaded = $this->srcNamespace($composer);
        $namespace = $this->namespace($io, $input, $autoloaded);

        $docker = $this->flag($io, $input, 'docker', 'Create docker-compose.yml with the Selenium hub?', true);
        $dockerNode = $docker && $this->flag($io, $input, 'docker-node', 'Also add a Chrome node in docker (no GPU, off by default)?', false);
        $postgres = $docker && $this->flag($io, $input, 'postgres', 'Add PostgreSQL to docker-compose.yml?', false);
        $services = $this->flag($io, $input, 'services', 'Create config/services.php for your own services and commands?', true);
        $setup = $this->flag($io, $input, 'setup', 'Create an example setup in src/Setup.php?', true);
        $index = $setup && $this->flag($io, $input, 'index', 'Create index.php that runs it?', true);
        $env = $this->flag($io, $input, 'env', 'Create .env (hub URL, browser version)?', true);
        $updateComposer = $composer !== null && $this->needsComposer($composer, $namespace)
            && $this->flag($io, $input, 'composer', sprintf('Add "%s\\\\": "src/" autoload and the modules merge to composer.json?', $namespace), true);
        $gitignore = $this->flag($io, $input, 'gitignore', 'Add /vendor, /var and /.env.local to .gitignore?', true);

        $milestone = NodeManifest::exists("$dir/" . NodeManifest::DEFAULT_DIR)
            ? NodeManifest::load("$dir/" . NodeManifest::DEFAULT_DIR)->milestone
            : null;

        $files = [];
        if ($docker) {
            $files['docker-compose.yml'] = $this->generator->dockerCompose($dockerNode, $postgres);
        }
        if ($services) {
            $files['config/services.php'] = $this->generator->servicesConfig($namespace);
        }
        if ($setup) {
            $files['src/Setup.php'] = $this->generator->setupClass($namespace);
        }
        if ($index) {
            $files['index.php'] = $this->generator->indexFile($namespace);
        }
        if ($env) {
            $files['.env'] = $this->generator->envFile($milestone, $postgres);
        }

        $rows = [];
        foreach ($files as $relative => $content) {
            $path = "$dir/$relative";
            $exists = file_exists($path);
            if ($exists && !$force) {
                $rows[] = [$relative, '<comment>exists, kept</comment> (--force to overwrite)'];
                continue;
            }
            $this->write($path, $content);
            $rows[] = [$relative, $exists ? '<info>overwritten</info>' : '<info>created</info>'];
        }

        if ($updateComposer) {
            $this->updateComposer($dir, $composer, $namespace);
            $rows[] = ['composer.json', '<info>autoload added</info>'];
        }
        if ($gitignore && ($added = $this->updateGitignore($dir, ['/vendor', '/var', '/.env.local'])) !== []) {
            $rows[] = ['.gitignore', '<info>added ' . implode(', ', $added) . '</info>'];
        }

        $io->table(['File', 'Result'], $rows);

        $next = [];
        if ($updateComposer || ($setup && $autoloaded !== $namespace)) {
            $next[] = '<info>composer dump-autoload</info>   load the new namespace';
        }
        if ($docker) {
            $next[] = '<info>docker compose up -d</info>      start the Selenium hub';
        }
        if ($milestone === null) {
            $next[] = '<info>vendor/bin/silent node:install</info>   browser nodes on this machine';
        }
        $next[] = '<info>vendor/bin/silent node:start</info>';
        $next[] = '<info>vendor/bin/silent core:doctor</info>     check that everything fits together';
        $next[] = '<info>vendor/bin/silent module:create</info>   your first module';
        if ($setup) {
            $next[] = '<info>vendor/bin/silent core:run</info>' . ($index ? '        (or php index.php)' : '') . '   run the setup';
        }

        $io->success('Project is set up.');
        $io->listing($next);

        if ($env && $milestone === null) {
            $io->note('SILENT_BROWSER_VERSION in .env is empty: node:install fills it with the Chrome milestone of the host nodes.');
        }

        return Command::SUCCESS;
    }

    private function namespace(SymfonyStyle $io, InputInterface $input, ?string $autoloaded): string
    {
        $namespace = $input->getOption('namespace') ?? $autoloaded ?? 'App';
        if ($this->interactive && $input->getOption('namespace') === null) {
            $namespace = $io->ask('Project namespace (src/)', $namespace, static function (?string $answer): string {
                $answer = trim((string) $answer, '\\ ');
                if (!preg_match('/^[A-Z][A-Za-z0-9_]*(\\\\[A-Z][A-Za-z0-9_]*)*$/', $answer)) {
                    throw new \InvalidArgumentException('Enter a namespace like App or Acme\\Scraper');
                }

                return $answer;
            });
        }

        return trim((string) $namespace, '\\');
    }

    private function flag(SymfonyStyle $io, InputInterface $input, string $option, string $question, bool $default): bool
    {
        $value = $input->getOption($option);
        if ($value !== null) {
            return (bool) $value;
        }

        return $this->interactive ? $io->confirm($question, $default) : $default;
    }

    /** @return array<string, mixed>|null */
    private function readComposer(string $dir): ?array
    {
        $path = "$dir/composer.json";
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    /** @param array<string, mixed>|null $composer */
    private function srcNamespace(?array $composer): ?string
    {
        foreach ($composer['autoload']['psr-4'] ?? [] as $namespace => $paths) {
            foreach ((array) $paths as $path) {
                if (rtrim((string) $path, '/') === 'src') {
                    return trim((string) $namespace, '\\');
                }
            }
        }

        return null;
    }

    /** @param array<string, mixed> $composer */
    private function needsComposer(array $composer, string $namespace): bool
    {
        return !isset($composer['autoload']['psr-4'][$namespace . '\\'])
            || !in_array('modules/*/composer.json', $composer['extra']['merge-plugin']['include'] ?? [], true);
    }

    /** @param array<string, mixed> $composer */
    private function updateComposer(string $dir, array $composer, string $namespace): void
    {
        $composer['autoload']['psr-4'][$namespace . '\\'] ??= 'src/';

        // modules/<Name>/composer.json declare their own namespaces (module:create --composer)
        $include = $composer['extra']['merge-plugin']['include'] ?? [];
        if (!in_array('modules/*/composer.json', $include, true)) {
            $include[] = 'modules/*/composer.json';
        }
        $composer['extra']['merge-plugin']['include'] = $include;
        $composer['config']['allow-plugins']['wikimedia/composer-merge-plugin'] ??= true;

        $json = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->write("$dir/composer.json", $json . "\n");
    }

    /**
     * @param list<string> $entries
     * @return list<string> the entries that were added
     */
    private function updateGitignore(string $dir, array $entries): array
    {
        $path = "$dir/.gitignore";
        $content = is_file($path) ? (string) file_get_contents($path) : '';
        $lines = array_map('trim', explode("\n", $content));

        $added = array_values(array_filter($entries, static fn (string $e): bool => !in_array($e, $lines, true) && !in_array(ltrim($e, '/'), $lines, true)));
        if ($added !== []) {
            $prefix = $content === '' || str_ends_with($content, "\n") ? '' : "\n";
            file_put_contents($path, $content . $prefix . implode("\n", $added) . "\n");
        }

        return $added;
    }

    private function write(string $path, string $content): void
    {
        $parent = dirname($path);
        if (!is_dir($parent) && !mkdir($parent, 0775, true) && !is_dir($parent)) {
            throw new \RuntimeException("Unable to create directory $parent");
        }
        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException("Unable to write $path");
        }
    }
}
