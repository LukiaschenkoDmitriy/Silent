<?php declare(strict_types=1);

namespace Silent\Console\Command;

use Silent\Console\Module\ModuleFinder;
use Silent\Console\Support\SetupFinder;
use Silent\Core\Database\Database;
use Silent\Core\Database\DatabaseException;
use Silent\Core\Module\ModuleStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Shared parts of the module:* commands that use the database */
abstract class AbstractModuleCommand extends Command
{
    public function __construct(
        protected readonly ModuleFinder $finder,
        #[Autowire(param: 'silent.project_dir')]
        protected readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function store(): ModuleStore
    {
        if (!Database::reachable($error)) {
            throw new DatabaseException(sprintf('No database: %s. Set %s in .env, then bin/silent db:migrate', $error, Database::ENV));
        }

        return ModuleStore::forProject();
    }

    protected function addSetupOption(): static
    {
        return $this->addOption('setup', null, InputOption::VALUE_REQUIRED, 'Setup class (default: the one in src/, a choice when there are several)');
    }

    protected function addParamsOptions(): static
    {
        return $this
            ->addOption('params', null, InputOption::VALUE_REQUIRED, 'Params of the module as JSON, e.g. \'{"size":[1280,900]}\'')
            ->addOption('param', 'p', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'One param: key=value (value as JSON when it parses, e.g. -p required=true)');
    }

    /** @return class-string the Setup the command works on */
    protected function setup(InputInterface $input, SymfonyStyle $io): string
    {
        return SetupFinder::resolve($this->projectDir, $input->getOption('setup'), $input->isInteractive() ? $io : null);
    }

    /** Class of the module an identifier names (class, short name, package, directory) */
    protected function moduleClass(string $identifier): string
    {
        $module = $this->finder->resolve($identifier);
        if ($module !== null) {
            // also when it does not load: it can still be turned off or removed
            return $module->class;
        }

        // installed once, gone from the disk since: still known to the database
        foreach (Database::configured() ? $this->store()->installed() : [] as $installed) {
            if ($installed->class === ltrim($identifier, '\\') || strcasecmp($installed->shortName(), $identifier) === 0 || $installed->package === $identifier) {
                return $installed->class;
            }
        }

        throw new \RuntimeException(sprintf('No module "%s" (bin/silent module:list)', $identifier));
    }

    /** Params from --params and --param; ModuleStore::KEEP when none is given */
    protected function params(InputInterface $input): mixed
    {
        $json = $input->getOption('params');
        $pairs = (array) $input->getOption('param');
        if ($json === null && $pairs === []) {
            return ModuleStore::KEEP;
        }

        $params = $json !== null ? json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR) : [];
        foreach ($pairs as $pair) {
            if (!str_contains($pair, '=')) {
                throw new \InvalidArgumentException("--param $pair: key=value");
            }
            [$key, $value] = explode('=', $pair, 2);
            try {
                $params[$key] = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $params[$key] = $value;
            }
        }

        return $params;
    }

    protected static function short(string $class): string
    {
        return substr((string) strrchr('\\' . $class, '\\'), 1);
    }
}
