<?php declare(strict_types=1);

namespace Silent\Core\Module;

use Closure;
use Silent\Core\Project;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\DTO\Capabilities\Chrome\ChromeOptions;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Module implements ModuleInterface {
    private mixed $params = null;
    public function setParams(mixed $params): void
    {
        $this->params = $params;
    }
    public function getParams(): mixed
    {
        return $this->params;
    }
    public static function getDescription(): string
    {
        return "";
    }
    public function listeners(EventDispatcherInterface $dispatcher): void {}
    public function run(WebDriverInterface $webdriver, ContainerInterface $container): void {  }
    public static function capabilities(Capabilities $capabilities, ChromeOptions $options): void { }
    /** <project>/var/<name>: where the module keeps its files (default name: the module class, kebab-case) */
    public static function varDir(?string $name = null, bool $create = false): string
    {
        $name ??= strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', (new \ReflectionClass(static::class))->getShortName()));

        return Project::varDir($name, $create);
    }

    /** A line on stderr, prefixed with the module name: stdout stays free for the output of the setup */
    protected static function log(string $message): void
    {
        fwrite(STDERR, sprintf('[%s] %s%s', (new \ReflectionClass(static::class))->getShortName(), $message, PHP_EOL));
    }

    public static function load(): Closure
    {
        return function (ContainerBuilder $builder, FileLocator $locator) {
            return;
        };
    }
}