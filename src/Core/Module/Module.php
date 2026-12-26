<?php declare(strict_types=1);

namespace Silent\Core\Module;

use Closure;
use Silent\Core\Module\Params\ParamsMapper;
use Silent\Core\Project;
use Silent\Core\DTO\Capabilities\Capabilities;
use Silent\Core\WebDriver\WebDriverInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Module implements ModuleInterface {
    private mixed $params = null;
    private ?object $typedParams = null;
    public function setParams(mixed $params): void
    {
        $this->params = $params;
        $this->typedParams = null;
    }
    /** The params as stored (Setup::modules(), the database): params() has them typed */
    public function getParams(): mixed
    {
        return $this->params;
    }

    /**
     * The class of the params of the module (see Params\Param): its constructor says each param, its
     * type and default; clients (the API, the CRM) build their forms from it. null: free-form params
     */
    public static function paramsClass(): ?string
    {
        return null;
    }

    /**
     * The params in their class (paramsClass()), the defaults of the class for those not given; null
     * for a module without one. A child may narrow the return type: IsolatedDisplayParams
     *
     * @throws Params\InvalidParamsException
     */
    public function params(): ?object
    {
        $class = static::paramsClass();
        if ($class === null) {
            return null;
        }

        return $this->typedParams ??= ParamsMapper::map($class, $this->params);
    }
    /**
     * The class of the settings of the module (see Params\Param): module-wide, kept in the database
     * (ModuleSettings), unlike params, which each Setup gives. null: none
     */
    public static function settingsClass(): ?string
    {
        return null;
    }

    /**
     * The settings in their class (settingsClass()), the defaults for those not kept; null for a
     * module without settings. A child may narrow the return type
     */
    public static function settings(): ?object
    {
        return ModuleSettings::of(static::class);
    }

    /** @return list<class-string<\Silent\Core\ModuleCollection\ModuleCollection>> none by default */
    public static function collections(): array
    {
        return [];
    }


        /** @return list<class-string<\Silent\Core\ModuleAction\ModuleAction>> none by default */
    public static function actions(): array
    {
        return [];
    }
    public static function getDescription(): string
    {
        return "";
    }
    public function listeners(EventDispatcherInterface $dispatcher): void {}
    public function run(WebDriverInterface $webdriver, ContainerInterface $container): void {  }
    public static function capabilities(Capabilities $capabilities): void { }
    /** <project>/var/<name>: where the module keeps its files (default name: the module class, kebab-case) */
    public static function varDir(?string $name = null, bool $create = false): string
    {
        $name ??= strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', (new \ReflectionClass(static::class))->getShortName()));

        return Project::varDir($name, $create);
    }

    /** varDir() that every space shares: for what the computer has once */
    public static function sharedDir(?string $name = null, bool $create = false): string
    {
        $name ??= strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', (new \ReflectionClass(static::class))->getShortName()));

        return Project::sharedDir($name, $create);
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