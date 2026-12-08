<?php declare(strict_types=1);

namespace Silent\Core\ModuleAction;

use Silent\Core\Module\ModuleInterface;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * The actions of a set of modules (each lists its own: Module::actions()), by name, and how
 * one runs on a session.
 *
 *   $actions = ModuleActions::of($moduleClasses);
 *   $result = $actions->run('action-replay.play', $webdriver, ['recording' => 'login']);
 */
final class ModuleActions
{
    /** @var array<string, ActionDefinition> */
    private array $definitions = [];
    /** @var array<class-string, string> module => why its actions are not listed */
    private array $errors = [];

    /** @param iterable<class-string> $modules */
    public static function of(iterable $modules): self
    {
        $actions = new self();
        foreach ($modules as $module) {
            $actions->add($module);
        }

        return $actions;
    }

    /** @param class-string $module */
    public function add(string $module): void
    {
        try {
            if (!is_subclass_of($module, ModuleInterface::class)) {
                return;
            }
            $found = [];
            foreach ($module::actions() as $class) {
                $definition = ActionDefinition::of($class, $module);
                $other = $this->definitions[$definition->name] ?? $found[$definition->name] ?? null;
                if ($other !== null) {
                    throw new \LogicException(sprintf('action "%s" is %s and %s too', $definition->name, $other->class, $class));
                }
                $found[$definition->name] = $definition;
            }
            $this->definitions += $found;
        } catch (\Throwable $e) {
            $this->errors[$module] = $e->getMessage();
        }
    }

    /** @return list<ActionDefinition> by name */
    public function all(): array
    {
        $all = $this->definitions;
        ksort($all);

        return array_values($all);
    }

    /** @return array<class-string, string> module => why its actions are left out */
    public function errors(): array
    {
        return $this->errors;
    }

    public function find(string $name): ?ActionDefinition
    {
        return $this->definitions[$name] ?? null;
    }

    public function get(string $name): ActionDefinition
    {
        return $this->find($name) ?? throw new \OutOfBoundsException(sprintf('No action "%s"%s', $name, $this->definitions === [] ? '' : ' (' . implode(', ', array_keys($this->definitions)) . ')'));
    }

    /**
     * Runs an action on the session of $webdriver.
     *
     * @throws \Silent\Core\Module\Params\InvalidParamsException params that do not fit, before it runs
     * @throws ActionFailedException run() threw
     */
    public function run(string|ActionDefinition $action, WebDriverInterface $webdriver, mixed $params = null, ?ActionContext $context = null): ActionResult
    {
        return self::execute(is_string($action) ? $this->get($action) : $action, $webdriver, $params, $context);
    }

    /** @see run() */
    public static function execute(ActionDefinition $definition, WebDriverInterface $webdriver, mixed $params = null, ?ActionContext $context = null): ActionResult
    {
        $action = $definition->create();
        $action->setParams($params);
        $action->params(); // params that do not fit: InvalidParamsException, before anything runs
        $context ??= new ActionContext();

        $started = hrtime(true);
        try {
            $result = $action->run($webdriver, $context);
        } catch (\Throwable $e) {
            throw new ActionFailedException($definition->name, $context->logs(), intdiv(hrtime(true) - $started, 1_000_000), $e);
        }

        return new ActionResult($definition->name, ActionResult::export($result), $context->logs(), intdiv(hrtime(true) - $started, 1_000_000));
    }
}
