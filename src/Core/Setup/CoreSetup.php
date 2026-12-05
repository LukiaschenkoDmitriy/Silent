<?php declare(strict_types=1);

namespace Silent\Core\Setup;

use Silent\Core\DI\Container;
use Silent\Core\DI\ContainerLoader;
use Silent\Core\Env\Env;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilityMatch;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\DTO\Capabilities\Enum\BrowserName;
use Silent\Core\Module\ModuleInterface;
use Silent\Core\Module\ModuleRegistry;
use Silent\Core\Registry\RegistryInterface;
use Silent\Core\Setup\Events\ModuleRegisterEvent;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Silent\Core\WebDriver\WebDriver;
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

    /** Flags that replace the SetupOptions attribute (core:run --close-all, --new, ...) */
    private static ?int $optionsOverride = null;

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

    public function setWebDriver(WebDriverInterface $webdriver): WebDriverInterface
    {
        $this->webdriver = $webdriver;
        return $this->webdriver;
    }

    public function getWebDriver(): WebDriverInterface
    {
        if (isset($this->webdriver)) return $this->webdriver;

        if ($this->hub()) WebDriver::setHub($this->hub());

        $class = new \ReflectionClass(static::class);
        $attributes = $class->getAttributes(SetupOptions::class);
        $flags = self::$optionsOverride ?? (count($attributes) === 1 ? $attributes[0]->newInstance()->flags : null);

        if ($flags !== null) {
            if ($flags & SetupOptions::GET_EXISTED_SESSION_OR_CREATE) {
                $session = WebDriver::getFirstSession();
                if ($session)
                    return $this->setWebDriver($session);
                else {
                    return $this->setWebDriver($this->getWebDriverWithCapabilitites());
                }
            }

            if ($flags & SetupOptions::ONLY_GET_EXISTED) {
                $session = WebDriver::getFirstSession();
                if (!$session) {
                    throw new \RuntimeException("No existing session found (SetupOptions::ONLY_GET_EXISTED)");
                }
                return $this->setWebDriver($session);
            }

            if ($flags & SetupOptions::CLOSE_ALL_AND_CREATE_NEW) {
                WebDriver::closeAllSessions();
                return $this->setWebDriver($this->getWebDriverWithCapabilitites());
            }
        }

        return $this->setWebDriver($this->getWebDriverWithCapabilitites());
    }

    private function getWebDriverWithCapabilitites(): WebDriver {
        $capabilities = $this->capabilities();

        /** @var ModuleInterface $module */
        foreach ($this->moduleRegistry as $module) {
            $module::capabilities($capabilities, $capabilities->alwaysMatch->chromeOptions);
        }

        if (isset($this->dispatcher)) {
            $this->dispatcher->dispatch(new BeforeCreateSessionEvent($capabilities, $capabilities->alwaysMatch->chromeOptions));
        }

        $webdriver = WebDriver::createSession($capabilities);

        $webdriver->init();

        if (isset($this->dispatcher)) {
            $this->dispatcher->dispatch(new AfterCreateSessionEvent($webdriver->getSession(), $webdriver));
        }

        return $webdriver;
    }

    public function capabilities(): Capabilities
    {
        $match = new CapabilityMatch(BrowserName::CHROME, new ChromeOptions());
        // picks the node: host nodes register with their Chrome milestone (node:install)
        $match->browserVersion = Env::get(Env::BROWSER_VERSION);

        return new Capabilities($match);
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

    public static function init(ContainerBuilder $builder = new Container()): SetupInterface
    {
        Env::load(static::projectDir());
        ContainerLoader::loadSetup($builder, static::class);
        
        $setup = $builder->get(static::class);
        $setup->__invoke();

        return $setup;
    }

    /** Project root: the Setup class lives in <project>/src/ (the same rule as ContainerLoader::loadSetup) */
    public static function projectDir(): string
    {
        return dirname((string) (new \ReflectionClass(static::class))->getFileName(), 2);
    }
}
