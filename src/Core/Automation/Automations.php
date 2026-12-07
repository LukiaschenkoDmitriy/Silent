<?php declare(strict_types=1);

namespace Silent\Core\Automation;

use Silent\Core\Module\ModuleInterface;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * The automations of a set of modules (each lists its own: Module::automations()), by name, and how
 * one runs on a session.
 *
 *   $automations = Automations::of($moduleClasses);
 *   $result = $automations->run('action-replay.play', $webdriver, ['recording' => 'login']);
 */
final class Automations
{
    /** @var array<string, AutomationDefinition> */
    private array $definitions = [];
    /** @var array<class-string, string> module => why its automations are not listed */
    private array $errors = [];

    /** @param iterable<class-string> $modules */
    public static function of(iterable $modules): self
    {
        $automations = new self();
        foreach ($modules as $module) {
            $automations->add($module);
        }

        return $automations;
    }

    /** @param class-string $module */
    public function add(string $module): void
    {
        try {
            if (!is_subclass_of($module, ModuleInterface::class)) {
                return;
            }
            $found = [];
            foreach ($module::automations() as $class) {
                $definition = AutomationDefinition::of($class, $module);
                $other = $this->definitions[$definition->name] ?? $found[$definition->name] ?? null;
                if ($other !== null) {
                    throw new \LogicException(sprintf('automation "%s" is %s and %s too', $definition->name, $other->class, $class));
                }
                $found[$definition->name] = $definition;
            }
            $this->definitions += $found;
        } catch (\Throwable $e) {
            $this->errors[$module] = $e->getMessage();
        }
    }

    /** @return list<AutomationDefinition> by name */
    public function all(): array
    {
        $all = $this->definitions;
        ksort($all);

        return array_values($all);
    }

    /** @return array<class-string, string> module => why its automations are left out */
    public function errors(): array
    {
        return $this->errors;
    }

    public function find(string $name): ?AutomationDefinition
    {
        return $this->definitions[$name] ?? null;
    }

    public function get(string $name): AutomationDefinition
    {
        return $this->find($name) ?? throw new \OutOfBoundsException(sprintf('No automation "%s"%s', $name, $this->definitions === [] ? '' : ' (' . implode(', ', array_keys($this->definitions)) . ')'));
    }

    /**
     * Runs an automation on the session of $webdriver.
     *
     * @throws \Silent\Core\Module\Params\InvalidParamsException params that do not fit, before it runs
     * @throws AutomationFailedException run() threw
     */
    public function run(string|AutomationDefinition $automation, WebDriverInterface $webdriver, mixed $params = null, ?AutomationContext $context = null): AutomationResult
    {
        return self::execute(is_string($automation) ? $this->get($automation) : $automation, $webdriver, $params, $context);
    }

    /** @see run() */
    public static function execute(AutomationDefinition $definition, WebDriverInterface $webdriver, mixed $params = null, ?AutomationContext $context = null): AutomationResult
    {
        $automation = $definition->create();
        $automation->setParams($params);
        $automation->params(); // params that do not fit: InvalidParamsException, before anything runs
        $context ??= new AutomationContext();

        $started = hrtime(true);
        try {
            $result = $automation->run($webdriver, $context);
        } catch (\Throwable $e) {
            throw new AutomationFailedException($definition->name, $context->logs(), intdiv(hrtime(true) - $started, 1_000_000), $e);
        }

        return new AutomationResult($definition->name, AutomationResult::export($result), $context->logs(), intdiv(hrtime(true) - $started, 1_000_000));
    }
}
