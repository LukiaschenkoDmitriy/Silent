<?php declare(strict_types=1);

namespace Silent\Core\Session;

use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\CapabilitiesPatch;
use Silent\Core\Env\Env;
use Silent\Core\EventDispatcher\SEventDispatcher;
use Silent\Core\Module\ModuleInterface;
use Silent\Core\WebDriver\Events\AfterCreateSessionEvent;
use Silent\Core\WebDriver\Events\BeforeCreateSessionEvent;
use Silent\Core\WebDriver\Events\SessionNotCreatedEvent;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverConnectionInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Creates a session the way a Setup does, without a Setup:
 *
 *   1. every module adds its capabilities (ModuleInterface::capabilities)
 *   2. the patch, if one is given (capabilities a client gave for this session: they win)
 *   3. BeforeCreateSessionEvent
 *   4. the session is created
 *   5. AfterCreateSessionEvent: modules apply what needs a session (CDP overrides, scripts)
 *
 *   $webdriver = (new SessionFactory())->create(SessionFactory::chromeCapabilities(), [FingerprintSync::class]);
 *
 * A module given as a class name is built with `new` and gets the listeners() call on the dispatcher;
 * pass an instance for modules with constructor dependencies (its listeners must be registered already).
 */
final class SessionFactory
{
    public function __construct(
        private readonly ?EventDispatcherInterface $dispatcher = null,
        /** The hub (default WebDriver::hub()) or the connection to create the session through */
        private readonly string|WebDriverConnectionInterface|null $hub = null,
    ) {}

    /** Chrome, with browserVersion from $browserVersion or SILENT_BROWSER_VERSION (picks the node) */
    public static function chromeCapabilities(?string $browserVersion = null): Capabilities
    {
        return Capabilities::chrome($browserVersion ?? Env::get(Env::BROWSER_VERSION));
    }

    /** @param iterable<ModuleInterface|class-string<ModuleInterface>> $modules */
    public function create(Capabilities $capabilities, iterable $modules = [], ?CapabilitiesPatch $patch = null): WebDriver
    {
        $dispatcher = $this->dispatcher ?? new SEventDispatcher();

        foreach ($modules as $module) {
            if (is_string($module)) {
                if (!is_subclass_of($module, ModuleInterface::class)) {
                    throw new \InvalidArgumentException("$module does not implement " . ModuleInterface::class);
                }
                $module = new $module();
                $module->listeners($dispatcher);
            }
            $module::capabilities($capabilities);
        }
        $patch?->applyTo($capabilities);

        $dispatcher->dispatch(new BeforeCreateSessionEvent($capabilities));

        try {
            $connection = $this->hub instanceof WebDriverConnectionInterface ? $this->hub : WebDriver::connect($this->hub);
            $webdriver = (new WebDriver($connection, $capabilities))->init();
        } catch (\Throwable $e) {
            $dispatcher->dispatch(new SessionNotCreatedEvent($capabilities, $e));
            throw $e;
        }
        $webdriver->setEventDispatcher($dispatcher);

        try {
            $dispatcher->dispatch(new AfterCreateSessionEvent($webdriver->getSession(), $webdriver));
        } catch (\Throwable $e) {
            // a module failed on the new session: close it, nobody else knows it is there
            try {
                $webdriver->closeSession();
            } catch (\Throwable) {
            }
            $dispatcher->dispatch(new SessionNotCreatedEvent($capabilities, $e));
            throw $e;
        }

        return $webdriver;
    }
}
