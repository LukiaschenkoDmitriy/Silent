<?php declare(strict_types=1);

namespace Silent\Core\Automation;

use Silent\Core\Module\Params\ParamsMapper;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Something a module can do in a session that is already open, when a client asks for it: a step of
 * a scenario of the CRM, POST /api/sessions/{id}/automations/{name}, bin/silent automation:run.
 * Unlike Module::run(), which runs once when the Setup creates the session, an automation runs any
 * number of times, on any session, and a module may have several (Module::automations()).
 *
 *   #[AsAutomation('action-replay.play', label: 'Replay a recording')]
 *   final class PlayRecording extends Automation
 *   {
 *       public static function paramsClass(): ?string { return PlayParams::class; }
 *       public function params(): PlayParams { return parent::params(); }
 *
 *       public function run(WebDriverInterface $webdriver, AutomationContext $context): mixed
 *       {
 *           $context->log('playing ' . $this->params()->recording);
 *           return ...; // what the step returns: scalars, arrays, objects with public properties
 *       }
 *   }
 *
 * Params are typed as those of modules (Module\Params\Param): the client builds a form from them.
 */
abstract class Automation
{
    private mixed $params = null;
    private ?object $typed = null;

    /** @return ?class-string the class of the params (Module\Params\ParamsSchema), null: none or free-form */
    public static function paramsClass(): ?string
    {
        return null;
    }

    /**
     * The class run() returns, when it always returns one: its public properties are the outputs a
     * later step of a scenario can take as params (ResultSchema). Null: the result is not described.
     *
     * @return ?class-string
     */
    public static function resultClass(): ?string
    {
        return null;
    }

    abstract public function run(WebDriverInterface $webdriver, AutomationContext $context): mixed;

    public function setParams(mixed $params): void
    {
        $this->params = $params;
        $this->typed = null;
    }

    /** The params as given */
    public function getParams(): mixed
    {
        return $this->params;
    }

    /**
     * The params in their class (paramsClass()), the defaults for those not given; null without a class.
     *
     * @throws \Silent\Core\Module\Params\InvalidParamsException
     */
    public function params(): ?object
    {
        $class = static::paramsClass();
        if ($class === null) {
            return null;
        }

        return $this->typed ??= ParamsMapper::map($class, $this->params);
    }
}
