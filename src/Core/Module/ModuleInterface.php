<?php declare(strict_types=1);

namespace Silent\Core\Module;

use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

interface ModuleInterface {
    /**
     * Short human readable description of what the module does, shown by module:list.
     * Static so a module can be described without building it (and its dependencies).
     */
    public static function getDescription(): string;
    /** Adjusts the capabilities of a new session; Chrome options: $capabilities->chromeOptions() */
    public static function capabilities(Capabilities $capabilities): void;
    /**
     * Summary of load
     * @return \Closure(ContainerBuilder, FileLocator): void;
     */
    public static function load(): \Closure;
    public function run(WebDriverInterface $webdriver, ContainerInterface $container): void;
    public function listeners(EventDispatcherInterface $dispatcher): void;
    public function setParams(mixed $params): void;
    /** @return ?class-string the class of the params (Params\ParamsSchema), null: free-form */
    public static function paramsClass(): ?string;
    public function getParams(): mixed;
    /**
     * What the module can do in an open session when a client asks (ModuleAction\ModuleAction): any
     * number of times, unlike run(), which runs once when the Setup creates the session.
     *
     * @return list<class-string<\Silent\Core\ModuleAction\ModuleAction>>
     */
    public static function actions(): array;
    /** @return ?class-string the class of the module-wide settings (ModuleSettings), null: none */
    public static function settingsClass(): ?string;
    /**
     * Lists of things the module keeps (its recordings, ...) that a client shows and acts on
     *
     * @return list<class-string<\Silent\Core\ModuleCollection\ModuleCollection>>
     */
    public static function collections(): array;
}
