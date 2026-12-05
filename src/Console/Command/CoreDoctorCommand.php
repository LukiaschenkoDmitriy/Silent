<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Console\Node\BinaryVersion;
use Silent\Console\Node\ChromedriverPatcher;
use Silent\Console\Node\NodeManifest;
use Silent\Console\Node\NodeProcesses;
use Silent\Console\Node\SeleniumReleases;
use Silent\Console\Session\GridSessions;
use Silent\Console\Support\PhpClass;
use Silent\Console\Support\ProjectAutoload;
use Silent\Core\Env\Env;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'core:doctor', description: 'Check PHP, the project, docker, the hub, the nodes and session routing')]
final class CoreDoctorCommand extends Command
{
    private const OK = 'ok';
    private const WARN = 'warn';
    private const ERROR = 'error';

    /** @var list<array{0: string, 1: string, 2: string}> section, status, message */
    private array $results = [];
    private string $section = '';

    public function __construct(
        private readonly GridSessions $grid,
        private readonly SeleniumReleases $selenium,
        private readonly NodeProcesses $processes,
        private readonly ChromedriverPatcher $patcher,
        private readonly ModuleFinder $modules,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('hub', null, InputOption::VALUE_REQUIRED, 'Hub URL (default: SILENT_HUB, else http://localhost:4444)')
            ->addOption('dir', 'd', InputOption::VALUE_REQUIRED, 'Install directory of node:install', NodeManifest::DEFAULT_DIR);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = (string) getcwd();
        $hub = GridSessions::hubUrl($input->getOption('hub'));
        $this->results = [];

        $this->php();
        $this->project($dir);
        $this->docker();
        $status = $this->hub($hub);
        $manifest = $this->nodes(NodeManifest::resolveDir((string) $input->getOption('dir')), $status);
        $this->routing($status, $manifest);

        $icons = [self::OK => '<info>✔</info>', self::WARN => '<comment>!</comment>', self::ERROR => '<error>✖</error>'];
        $section = null;
        foreach ($this->results as [$name, $result, $message]) {
            if ($name !== $section) {
                $io->section($name);
                $section = $name;
            }
            $io->writeln(sprintf(' %s %s', $icons[$result], $message));
        }

        $errors = count(array_filter($this->results, static fn (array $r): bool => $r[1] === self::ERROR));
        $warnings = count(array_filter($this->results, static fn (array $r): bool => $r[1] === self::WARN));
        $io->newLine();
        if ($errors > 0) {
            $io->error(sprintf('%d problem(s), %d warning(s)', $errors, $warnings));
            return Command::FAILURE;
        }
        $warnings > 0 ? $io->warning("Everything works, $warnings warning(s)") : $io->success('Everything is fine');

        return Command::SUCCESS;
    }

    private function php(): void
    {
        $this->section = 'PHP';
        $this->check(PHP_VERSION_ID >= 80400, 'PHP ' . PHP_VERSION, 'PHP ' . PHP_VERSION . ': Silent needs 8.4 or newer');

        foreach (['zip' => 'node:install unpacks chromedriver', 'posix' => 'node:start and node:stop manage processes', 'curl' => 'faster HTTP to the hub'] as $extension => $why) {
            $this->check(extension_loaded($extension), "ext-$extension", "ext-$extension is missing: $why", self::WARN);
        }
    }

    private function project(string $dir): void
    {
        $this->section = 'Project';

        if (!is_file("$dir/composer.json")) {
            $this->add(self::WARN, "No composer.json in $dir: run the commands in the project root");
            return;
        }

        $this->add(is_file("$dir/.env") ? self::OK : self::WARN, is_file("$dir/.env")
            ? '.env' . (is_file("$dir/.env.local") ? ' and .env.local' : '') . ' loaded'
            : 'No .env: SILENT_HUB and SILENT_BROWSER_VERSION use their defaults (core:install --env creates one)');

        ProjectAutoload::register($dir);
        $setups = [];
        foreach (is_dir("$dir/src") ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$dir/src", \FilesystemIterator::SKIP_DOTS)) : [] as $file) {
            $code = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
            if (str_contains($code, 'CoreSetup') && ($class = PhpClass::nameInFile($file->getPathname())) !== null) {
                $setups[] = $class;
            }
        }
        if ($setups === []) {
            $this->add(self::WARN, 'No Setup class in src/ (core:install creates one)');
        }
        foreach ($setups as $class) {
            $this->check(class_exists($class), "Setup $class", "Setup $class is not autoloaded: check composer.json and run composer dump-autoload");
        }

        foreach ($this->modules->find() as $module) {
            $this->check($module->error === null, "Module {$module->shortName()}", "Module {$module->shortName()}: {$module->error}");
        }
    }

    private function docker(): void
    {
        $this->section = 'Docker';

        $containers = @shell_exec("docker ps --format '{{.Names}} {{.Image}}' 2>/dev/null");
        if (!is_string($containers)) {
            $this->add(self::WARN, 'docker is not available (fine if the hub runs elsewhere)');
            return;
        }

        $hubs = array_values(array_filter(explode("\n", trim($containers)), static fn (string $l): bool => str_contains($l, 'selenium/hub')));
        $this->add($hubs !== [] ? self::OK : self::WARN, $hubs !== []
            ? 'Hub container: ' . $hubs[0]
            : 'No selenium/hub container is running (docker compose up -d)');
    }

    /** @return array<string, mixed>|null hub /status value */
    private function hub(string $hub): ?array
    {
        $this->section = 'Hub';

        try {
            $status = $this->grid->status($hub);
        } catch (\RuntimeException $e) {
            $this->add(self::ERROR, $e->getMessage());
            return null;
        }

        $version = $this->selenium->gridVersion($hub);
        $nodes = $status['nodes'] ?? [];
        $up = count(array_filter($nodes, static fn (array $n): bool => ($n['availability'] ?? '') === 'UP'));
        $this->add(self::OK, sprintf('%s, Selenium %s', $hub, $version ?? '?'));
        $this->add($up > 0 ? self::OK : self::ERROR, $up > 0
            ? sprintf('%d node(s) up, %d session(s) open', $up, count($this->grid->list($hub)))
            : 'No node is up: sessions cannot start (node:start)');

        foreach ($nodes as $node) {
            $nodeVersion = preg_match('/^(\d+\.\d+\.\d+)/', $node['version'] ?? '', $m) ? $m[1] : null;
            if ($version !== null && $nodeVersion !== null && $nodeVersion !== $version) {
                $this->add(self::WARN, sprintf('Node %s runs Selenium %s, the hub %s', $node['uri'] ?? '?', $nodeVersion, $version));
            }
        }

        return $status;
    }

    /** @param array<string, mixed>|null $status */
    private function nodes(string $dir, ?array $status): ?NodeManifest
    {
        $this->section = 'Host nodes';

        if (!NodeManifest::exists($dir)) {
            $this->add(self::WARN, "No host nodes in $dir (node:install)");
            return null;
        }

        $manifest = NodeManifest::load($dir);
        $chrome = BinaryVersion::of($manifest->binary);
        $driver = BinaryVersion::of($manifest->driver);

        $this->check($chrome !== null, "Chrome $chrome", "Chrome not found at {$manifest->binary}");
        $this->check($driver !== null, "chromedriver $driver", "chromedriver not found at {$manifest->driver}: node:update");
        if ($chrome !== null && $driver !== null) {
            $this->check(
                BinaryVersion::major($chrome) === BinaryVersion::major($driver) && BinaryVersion::major($chrome) === $manifest->milestone,
                sprintf('Chrome, chromedriver and the nodes are on %d', $manifest->milestone),
                sprintf('Chrome %s, chromedriver %s, nodes set up for %d: node:update', $chrome, $driver, $manifest->milestone),
            );
        }
        if ($manifest->patched && $driver !== null) {
            $this->check($this->patcher->isPatched($manifest->driver), 'chromedriver is patched', 'chromedriver lost its patch: node:update --patch', self::WARN);
        }

        $hubVersion = $status !== null ? $this->selenium->gridVersion($manifest->hub) : null;
        if ($hubVersion !== null && $hubVersion !== $manifest->seleniumVersion) {
            $this->add(self::WARN, sprintf('Nodes use Selenium %s, the hub %s: node:update --selenium=%s', $manifest->seleniumVersion, $hubVersion, $hubVersion));
        }

        $state = $this->processes->hubState($manifest) ?? [];
        foreach ($manifest->nodePorts() as $node => $port) {
            $pid = $this->processes->pid($manifest, $node);
            $url = $manifest->nodeUrl($node);
            $this->add(match (true) {
                $pid !== null && ($state[$node]['availability'] ?? '') === 'UP' => self::OK,
                $pid === null && !$this->processes->isPortInUse($manifest->nodeHost, $port) => self::WARN,
                default => self::ERROR,
            }, match (true) {
                $pid !== null && isset($state[$node]) => "$node $url: running, {$state[$node]['availability']} in the hub",
                $pid !== null => "$node $url: running but not in the hub, see logs/$node.log",
                $this->processes->isPortInUse($manifest->nodeHost, $port) => "$node $url: stopped, and another process holds the port",
                default => "$node $url: stopped (node:start)",
            });
        }

        return $manifest;
    }

    /** @param array<string, mixed>|null $status */
    private function routing(?array $status, ?NodeManifest $manifest): void
    {
        $this->section = 'Session routing';
        if ($status === null) {
            return;
        }

        $versions = [];
        foreach ($status['nodes'] ?? [] as $node) {
            if (($node['availability'] ?? '') !== 'UP') {
                continue;
            }
            foreach ($node['slots'] ?? [] as $slot) {
                $versions[(string) ($slot['stereotype']['browserVersion'] ?? '')][] = $node['uri'] ?? '?';
            }
        }

        $wanted = Env::get(Env::BROWSER_VERSION);
        if ($wanted === null) {
            $this->add(count($versions) > 1 ? self::WARN : self::OK, count($versions) > 1
                ? sprintf('SILENT_BROWSER_VERSION is not set: sessions go to any of the Chrome versions %s', implode(', ', array_keys($versions)))
                : 'SILENT_BROWSER_VERSION is not set, there is one kind of node');
        } else {
            $matching = array_filter($versions, static fn (string $v): bool => $v === $wanted || str_starts_with($v, "$wanted."), ARRAY_FILTER_USE_KEY);
            $this->check($matching !== [], sprintf(
                "browserVersion '%s' goes to %s",
                $wanted,
                implode(', ', array_unique(array_merge(...array_values($matching ?: [[]])))),
            ), sprintf("No node offers browserVersion '%s' (nodes: %s)", $wanted, implode(', ', array_keys($versions)) ?: 'none'));
        }

        if ($manifest !== null && $wanted !== null && $wanted !== (string) $manifest->milestone) {
            $this->add(self::WARN, sprintf("The host nodes are on %d but SILENT_BROWSER_VERSION is '%s'", $manifest->milestone, $wanted));
        }
    }

    private function check(bool $ok, string $okMessage, string $failMessage, string $failStatus = self::ERROR): void
    {
        $this->add($ok ? self::OK : $failStatus, $ok ? $okMessage : $failMessage);
    }

    private function add(string $status, string $message): void
    {
        $this->results[] = [$this->section, $status, $message];
    }
}
