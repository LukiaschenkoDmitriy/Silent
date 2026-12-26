<?php declare(strict_types=1);

namespace Silent\Core\Setup;

use Silent\Core\DI\Container;
use Silent\Core\DI\ContainerLoader;
use Silent\Core\Env\Env;
use Silent\Core\Project;
use Silent\Core\Session\SessionFactory;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilitiesPatch;
use Silent\Core\Module\ModuleInterface;
use Silent\Core\Module\ModuleRegistry;
use Silent\Core\Registry\RegistryInterface;
use Silent\Core\Setup\Events\ModuleRegisterEvent;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverConnectionInterface;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

abstract class CoreSetup implements SetupInterface {
    private RegistryInterface $moduleRegistry;
    private EventDispatcherInterface $dispatcher;
    private WebDriverInterface $webdriver;
    public function __construct(private ContainerInterface $container) {
        $this->moduleRegistry = new ModuleRegistry();
        $this->dispatcher = $container->get(EventDispatcherInterface::class);
    }

    /** Flags that replace the SetupOptions attribute (core:run --new, --existing, --replace) */
    private static ?int $optionsOverride = null;

    /** Capabilities given for the next sessions of the Setup, on top of its own and its modules' */
    private static ?CapabilitiesPatch $capabilitiesPatch = null;

    /** What the Setup is called where its sessions and modules are kept */
    public static function key(): string
    {
        return static::class;
    }

    /** Flags of SetupOptions: how it gets its session */
    public static function options(): int
    {
        $attributes = (new \ReflectionClass(static::class))->getAttributes(SetupOptions::class);

        return count($attributes) === 1 ? $attributes[0]->newInstance()->flags : 0;
    }

    /** Hub URL: SILENT_HUB (.env), null for http://localhost:4444 */
    public function hub(): ?string
    {
        return Env::get(Env::HUB);
    }

    /** Replaces the flags of the SetupOptions attribute for the next init(); null restores the attribute */
    public static function overrideOptions(?int $flags): void
    {
        self::$optionsOverride = $flags;
    }

    /**
     * Capabilities for the sessions created from now on (a client gave them: POST /sessions), put on top of
     * capabilities() and of the modules; null drops them. A session reused (SetupOptions) keeps its own.
     */
    public static function patchCapabilities(?CapabilitiesPatch $patch): void
    {
        self::$capabilitiesPatch = $patch;
    }

    public function setWebDriver(WebDriverInterface $webdriver): WebDriverInterface
    {
        $this->webdriver = $webdriver;
        return $this->webdriver;
    }

    public function getWebDriver(): WebDriverInterface
    {
        if (isset($this->webdriver)) return $this->webdriver;

        $flags = self::$optionsOverride ?? static::options();

        // only the session this Setup created before: never one of another program on the grid
        $connection = $this->connection();
        $owned = $connection->ownedBy(static::key());
        $own = $owned !== null ? new WebDriver($connection->withSession($owned->session)) : null;

        if ($flags & SetupOptions::ONLY_REUSE) {
            if ($own === null) {
                throw new \RuntimeException(sprintf(
                    'No open session of %s on %s (SetupOptions::ONLY_REUSE): run it once without it, it records the session it creates',
                    static::key(),
                    $connection->hub(),
                ));
            }
            return $this->setWebDriver($own);
        }
        if ($own !== null && $flags & SetupOptions::REUSE_OR_CREATE) {
            return $this->setWebDriver($own);
        }
        if ($own !== null && $flags & SetupOptions::REPLACE) {
            $own->closeSession();
        }

        $webdriver = $this->createSession($connection);
        $webdriver->getConnection()->own(static::key());

        return $this->setWebDriver($webdriver);
    }

    /**
     * The connection the sessions of this Setup go through: WebDriver::connect() to hub(), which keeps
     * them in the database when there is one (else the grid and var/sessions.json)
     */
    protected function connection(): WebDriverConnectionInterface
    {
        if ($this->hub()) WebDriver::setHub($this->hub());

        return WebDriver::connect($this->hub());
    }

    /**
     * Creates a new session with the capabilities of this setup and of its modules, and lets the modules
     * apply what needs a session (AfterCreateSessionEvent). It does not run the modules or run().
     * Also used for a session a command creates "like the project would" (Setup::boot()->newSession()).
     */
    public function newSession(): WebDriverInterface
    {
        return $this->createSession($this->connection());
    }

    private function createSession(WebDriverConnectionInterface $connection): WebDriver
    {
        return (new SessionFactory($this->dispatcher, $connection))->create($this->capabilities(), $this->moduleRegistry->all(), self::$capabilitiesPatch);
    }

    /** Chrome, browserVersion from SILENT_BROWSER_VERSION (picks the node); override to add options */
    public function capabilities(): Capabilities
    {
        return SessionFactory::chromeCapabilities();
    }

    public function listeners(EventDispatcherInterface $dispatcher): void {}

    public function __invoke()
    {
        $webdriver = $this->getWebDriver();
        $webdriver->setEventDispatcher($this->dispatcher);
        
        /** @var ModuleInterface $module */
        foreach ($this->moduleRegistry as $module) {
            $module->run($webdriver, $this->container);
        }

        $this->run($webdriver, $this->container);

        return $webdriver;
    }

    public function run(WebDriverInterface $webdriver, ContainerInterface $container): void { }

    public function setModules(iterable $modules): void
    {
        foreach ($modules as $module) {
            $module = $this->dispatcher->dispatch(new ModuleRegisterEvent($module::class, $module))->module;
            if ($module) {
                $this->moduleRegistry->add($module::class, $module);
            }
        }
    }

    public function getModule(string $moduleClass): ?object
    {
        return $this->moduleRegistry->get($moduleClass);
    }

    public static function modules(ContainerInterface $container): array
    {
        return [];
    }

    /** Loads .env, builds the container and the setup with its modules: no session, nothing runs yet */
    public static function boot(ContainerBuilder $builder = new Container()): static
    {
        Env::load(static::projectDir());
        Project::setDir(static::projectDir());
        ContainerLoader::loadSetup($builder, static::class);

        return $builder->get(static::class);
    }

    /** boot(), then the session (per SetupOptions), the modules and run() */
    public static function init(ContainerBuilder $builder = new Container()): SetupInterface
    {
        $setup = static::boot($builder);
        $setup->__invoke();

        return $setup;
    }

    /** Project root: the Setup class lives in <project>/src/ (the same rule as ContainerLoader::loadSetup) */
    public static function projectDir(): string
    {
        return dirname((string) (new \ReflectionClass(static::class))->getFileName(), 2);
    }
}
